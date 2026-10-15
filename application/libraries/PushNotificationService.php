<?php
defined('BASEPATH') || exit('No direct script access allowed');

use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Auth\HttpHandler\HttpHandlerFactory;

/**
 * Single place that delivers push notifications through Firebase Cloud
 * Messaging (HTTP v1). Used by the notification.push background job handler
 * and by the synchronous fallback in PushNotificationQueue, and delegated to
 * by the legacy pushnotificationCommunicationNew() helper.
 *
 * The FCM message shape, the per-branch service-account lookup
 * (settings.json_file under uploads/firebase-token/) and the recipient
 * queries are exactly the ones the controllers used before - this class only
 * centralises them. Recipients are resolved from an "audience" descriptor so
 * queued jobs carry identifiers instead of device tokens wherever possible;
 * every audience type maps to the NotificationModel query the original call
 * site already used.
 */
class PushNotificationService
{
    private const FCM_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const CREDENTIAL_DIR = 'uploads/firebase-token/';
    private const LOG_FILE = 'push_notifications.log';

    /** FCM v1 error statuses that mean "this device token will never work". */
    private const INVALID_TOKEN_STATUSES = ['INVALID_ARGUMENT', 'UNREGISTERED', 'NOT_FOUND', 'SENDER_ID_MISMATCH'];

    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->model('CommonModel');
        $this->ci->load->model('NotificationModel');
    }

    /**
     * Resolves an audience descriptor to a de-duplicated list of non-empty
     * device tokens.
     *
     * @param array<string,mixed> $audience
     * @return array<int,string>
     * @throws InvalidArgumentException for an unknown or malformed audience
     */
    public function resolveTokens(int $branchId, array $audience): array
    {
        $type = (string) ($audience['type'] ?? '');
        $model = $this->ci->NotificationModel;

        switch ($type) {
            case 'branch_students':
                $tokens = $model->getpushNotificationStudent($branchId);
                break;
            case 'student_ids':
                $tokens = array_column($model->getpushNotificationByStudentIds($branchId, $this->ids($audience, 'ids')), 'device_token');
                break;
            case 'class_sections':
                $classId = (int) ($audience['class_id'] ?? 0);
                if ($classId <= 0) {
                    throw new InvalidArgumentException('Audience class_sections requires class_id.');
                }
                $tokens = array_column(
                    $model->getpushNotificationBydeviceTokenByClassSection($branchId, $classId, $this->ids($audience, 'section_ids')),
                    'device_token'
                );
                break;
            case 'staff_ids':
                $tokens = $model->pushNotificationByStaffIds($branchId, $this->ids($audience, 'ids'));
                break;
            case 'staff_roles':
                $tokens = $model->pushNotificationStaff($branchId, $this->ids($audience, 'role_ids'));
                break;
            case 'tokens':
                $tokens = is_array($audience['tokens'] ?? null) ? $audience['tokens'] : [];
                break;
            default:
                throw new InvalidArgumentException(sprintf('Unknown push audience type "%s".', $type));
        }

        return $this->cleanTokens($tokens);
    }

    /**
     * Sends one notification to every token. Credentials and the OAuth access
     * token are loaded once per call and one HTTP connection is reused for all
     * recipients. Transient per-token failures (429/5xx/network) are retried
     * once in-process; invalid tokens are reported, never retried.
     *
     * Throws only before the first message has been sent (missing credentials,
     * OAuth failure), so a caller can retry the whole send without ever
     * delivering a duplicate.
     *
     * @param array<int,string> $tokens
     * @return array{recipients:int, sent:int, invalid:array<int,string>, invalid_400:array<int,string>, failed:array<int,string>, errors:array<string,int>}
     * @throws PushNotificationConfigException when the branch has no usable Firebase credentials
     * @throws PushNotificationTransientException when an access token cannot be obtained
     */
    public function sendToTokens(int $branchId, string $title, string $body, string $path, array $tokens): array
    {
        $tokens = $this->cleanTokens($tokens);
        $result = ['recipients' => count($tokens), 'sent' => 0, 'invalid' => [], 'invalid_400' => [], 'failed' => [], 'errors' => []];
        if ($tokens === []) {
            return $result;
        }

        $credentials = $this->loadCredentials($branchId);
        $accessToken = $this->fetchAccessToken($credentials);
        $url = rtrim((string) config_item('fcm_api_base_url'), '/') . '/v1/projects/' . rawurlencode((string) $credentials['project_id']) . '/messages:send';

        $curl = curl_init();
        try {
            $retry = [];
            foreach ($tokens as $token) {
                $outcome = $this->sendOne($curl, $url, $accessToken, $title, $body, $path, $token);
                $this->collect($result, $retry, $token, $outcome);
            }

            if ($retry !== []) {
                usleep(1000000);
                $ignored = [];
                foreach ($retry as $token) {
                    $this->collect($result, $ignored, $token, $this->sendOne($curl, $url, $accessToken, $title, $body, $path, $token), true);
                }
            }
        } finally {
            curl_close($curl);
        }

        return $result;
    }

    /**
     * Appends one line to <log_path>/push_notifications.log. Device tokens
     * are never written - only counts and error codes.
     *
     * @param array<string,mixed> $context
     */
    public function log(string $level, string $message, array $context = []): void
    {
        $directory = (string) config_item('log_path');
        if ($directory === '' || (!is_dir($directory) && !@mkdir($directory, 0755, true))) {
            return;
        }

        $line = sprintf('[%s] %s %s', date('Y-m-d H:i:s'), strtoupper($level), $message);
        if ($context !== []) {
            $line .= ' ' . json_encode($context, JSON_UNESCAPED_SLASHES);
        }
        @file_put_contents($directory . self::LOG_FILE, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /**
     * @param resource|\CurlHandle $curl
     * @return array{status:string, http:int, code:string}
     */
    private function sendOne($curl, string $url, string $accessToken, string $title, string $body, string $path, string $token): array
    {
        $fields = [
            'message' => [
                'notification' => ['body' => $body, 'title' => $title],
                'data' => ['path' => $path],
                'token' => $token,
                'webpush' => ['fcm_options' => ['link' => 'https://google.com']],
            ],
        ];

        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $accessToken],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => max(1, (int) config_item('push_notification_http_timeout')),
            CURLOPT_POSTFIELDS => json_encode($fields),
        ]);

        $raw = curl_exec($curl);
        if ($raw === false) {
            return ['status' => 'transient', 'http' => 0, 'code' => 'NETWORK_' . curl_errno($curl)];
        }

        $http = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if ($http >= 200 && $http < 300) {
            return ['status' => 'sent', 'http' => $http, 'code' => 'OK'];
        }

        $decoded = json_decode((string) $raw, true);
        $code = (string) ($decoded['error']['status'] ?? ('HTTP_' . $http));
        foreach ((array) ($decoded['error']['details'] ?? []) as $detail) {
            if (!empty($detail['errorCode'])) {
                $code = (string) $detail['errorCode'];
                break;
            }
        }

        if ($http === 429 || $http >= 500) {
            return ['status' => 'transient', 'http' => $http, 'code' => $code];
        }
        if (in_array($code, self::INVALID_TOKEN_STATUSES, true) || $http === 400 || $http === 404) {
            return ['status' => 'invalid', 'http' => $http, 'code' => $code];
        }

        return ['status' => 'failed', 'http' => $http, 'code' => $code];
    }

    /**
     * @param array<string,mixed> $result
     * @param array<int,string> $retry
     * @param array{status:string, http:int, code:string} $outcome
     */
    private function collect(array &$result, array &$retry, string $token, array $outcome, bool $finalPass = false): void
    {
        if ($outcome['status'] === 'sent') {
            $result['sent']++;
            return;
        }

        if ($outcome['status'] === 'transient' && !$finalPass) {
            $retry[] = $token;
            return;
        }

        $result['errors'][$outcome['code']] = ($result['errors'][$outcome['code']] ?? 0) + 1;
        if ($outcome['status'] === 'invalid') {
            $result['invalid'][] = $token;
            if ($outcome['http'] === 400) {
                $result['invalid_400'][] = $token;
            }
            return;
        }

        $result['failed'][] = $token;
    }

    /**
     * @return array<string,mixed> decoded service-account JSON
     * @throws PushNotificationConfigException
     */
    private function loadCredentials(int $branchId): array
    {
        $settings = $this->ci->CommonModel->fetch_all_table_new('settings', ['fk_branchId' => $branchId]);
        $fileName = basename((string) ($settings[0]['json_file'] ?? ''));
        if ($fileName === '') {
            throw new PushNotificationConfigException('Firebase JSON file not uploaded for this branch.');
        }

        $filePath = FCPATH . self::CREDENTIAL_DIR . $fileName;
        if (!is_file($filePath)) {
            throw new PushNotificationConfigException('Firebase JSON file not found.');
        }

        $credentials = json_decode((string) file_get_contents($filePath), true);
        if (!is_array($credentials) || empty($credentials['project_id'])) {
            throw new PushNotificationConfigException('Firebase JSON file is invalid.');
        }

        return $credentials;
    }

    /**
     * @param array<string,mixed> $credentials
     * @throws PushNotificationConfigException|PushNotificationTransientException
     */
    private function fetchAccessToken(array $credentials): string
    {
        $httpHandler = HttpHandlerFactory::build();
        $tokenUriOverride = (string) config_item('fcm_oauth_token_uri');
        if ($tokenUriOverride !== '') {
            $inner = $httpHandler;
            $httpHandler = static function ($request, array $options = []) use ($inner, $tokenUriOverride) {
                return $inner($request->withUri(new \GuzzleHttp\Psr7\Uri($tokenUriOverride)), $options);
            };
        }

        try {
            $credential = new ServiceAccountCredentials(self::FCM_SCOPE, $credentials);
            $token = $credential->fetchAuthToken($httpHandler);
        } catch (InvalidArgumentException|DomainException|\GuzzleHttp\Exception\ClientException $exception) {
            // Malformed key or a 4xx from the token endpoint (e.g. invalid_grant): retrying cannot help.
            throw new PushNotificationConfigException('Firebase credentials rejected: ' . $exception->getMessage(), 0, $exception);
        } catch (Throwable $throwable) {
            throw new PushNotificationTransientException('Unable to obtain FCM access token: ' . $throwable->getMessage(), 0, $throwable);
        }

        if (empty($token['access_token'])) {
            throw new PushNotificationTransientException('FCM access token response did not contain a token.');
        }

        return (string) $token['access_token'];
    }

    /**
     * @param array<string,mixed> $audience
     * @return array<int,int>
     */
    private function ids(array $audience, string $key): array
    {
        $ids = array_values(array_filter(array_map('intval', (array) ($audience[$key] ?? [])), static function (int $id): bool {
            return $id > 0;
        }));
        if ($ids === []) {
            throw new InvalidArgumentException(sprintf('Audience requires a non-empty %s list.', $key));
        }

        return $ids;
    }

    /**
     * @param mixed $tokens
     * @return array<int,string>
     */
    private function cleanTokens($tokens): array
    {
        $clean = [];
        foreach ((array) $tokens as $token) {
            if (is_string($token) && trim($token) !== '') {
                $clean[trim($token)] = true;
            }
        }

        return array_keys($clean);
    }
}

/** The branch has no usable Firebase configuration - retrying cannot help. */
class PushNotificationConfigException extends RuntimeException
{
}

/** Nothing was sent and the cause is temporary (OAuth/network) - safe to retry. */
class PushNotificationTransientException extends RuntimeException
{
}
