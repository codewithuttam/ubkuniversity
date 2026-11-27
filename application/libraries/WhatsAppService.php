<?php

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Single place that delivers WhatsApp messages through the UBK WhatsApp
 * gateway (docs/Whatsapp-API.md). Used by the notification.whatsapp
 * background job handler and by the synchronous fallback in
 * WhatsAppNotificationQueue.
 *
 * WhatsApp is a paid add-on: a branch gets messages only while superadmin
 * has assigned it the WhatsApp service (tenant tables services /
 * branch_service). Recipients are resolved from the same audience
 * descriptors push notifications use, but to phone numbers instead of
 * device tokens, so parents without the app are reached too.
 */
class WhatsAppService
{
    private const LOG_FILE = 'whatsapp_notifications.log';

    /** services.service_name / services.icons value that identifies the add-on. */
    private const SERVICE_KEY = 'whatsapp';

    /** @var array<int,bool> per-process cache of isEnabled() */
    private static array $enabledCache = [];

    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
    }

    /**
     * Whether superadmin has enabled the WhatsApp add-on for the branch.
     */
    public function isEnabled(int $branchId): bool
    {
        if ($branchId <= 0 || !(bool) config_item('whatsapp_enabled')) {
            return false;
        }
        if (isset(self::$enabledCache[$branchId])) {
            return self::$enabledCache[$branchId];
        }

        $enabled = false;
        /** @var CI_DB_query_builder $db */
        $db = $this->ci->db;
        try {
            if ($db->table_exists('branch_service') && $db->table_exists('services')) {
                $enabled = $db->select('branch_service.id')
                    ->from('branch_service')
                    ->join('services', 'services.id = branch_service.service_id')
                    ->where('branch_service.branch_id', $branchId)
                    ->group_start()
                        ->where('services.icons', self::SERVICE_KEY)
                        ->or_like('services.service_name', self::SERVICE_KEY)
                    ->group_end()
                    ->limit(1)
                    ->get()
                    ->num_rows() > 0;
            }
        } catch (Throwable $throwable) {
            $this->log('error', 'Service lookup failed', ['branch_id' => $branchId, 'error' => $throwable->getMessage()]);
        }

        return self::$enabledCache[$branchId] = $enabled;
    }

    /**
     * Whether an event is allowed by config whatsapp_disabled_events.
     */
    public function isEventEnabled(string $event): bool
    {
        return !in_array($event, (array) config_item('whatsapp_disabled_events'), true);
    }

    /**
     * Resolves an audience descriptor to a de-duplicated list of normalised
     * phone numbers (91XXXXXXXXXX). Students are reached on the guardian
     * phone, falling back to father phone and the student mobile.
     *
     * Audience types: branch_students, student_ids, class_sections,
     * staff_ids, staff_roles, phones.
     *
     * @param array<string,mixed> $audience
     * @return array<int,string>
     * @throws InvalidArgumentException for an unknown or malformed audience
     */
    public function resolvePhones(int $branchId, array $audience): array
    {
        $type = (string) ($audience['type'] ?? '');
        /** @var CI_DB_query_builder $db */
        $db = $this->ci->db;
        $studentPhone = "COALESCE(NULLIF(TRIM(students.guardian_phone), ''), NULLIF(TRIM(students.father_phone), ''), NULLIF(TRIM(students.mobileno), '')) AS phone";

        switch ($type) {
            case 'branch_students':
                $rows = $db->select($studentPhone, false)
                    ->from('students')
                    ->where('students.created_by', $branchId)
                    ->where('students.Profile_status', 'Completed')
                    ->where('students.is_active', 'yes')
                    ->get()->result_array();
                break;
            case 'student_ids':
                $rows = $db->select($studentPhone, false)
                    ->from('students')
                    ->where('students.created_by', $branchId)
                    ->where_in('students.id', $this->ids($audience, 'ids'))
                    ->get()->result_array();
                break;
            case 'class_sections':
                $classId = (int) ($audience['class_id'] ?? 0);
                if ($classId <= 0) {
                    throw new InvalidArgumentException('Audience class_sections requires class_id.');
                }
                $db->distinct()
                    ->select($studentPhone, false)
                    ->from('students')
                    ->join('student_session', 'student_session.student_id = students.id')
                    ->where('students.created_by', $branchId)
                    ->where('students.Profile_status', 'Completed')
                    ->where('students.is_active', 'yes')
                    ->where('student_session.class_id', $classId)
                    ->where_in('student_session.section_id', $this->ids($audience, 'section_ids'));
                if (!empty($audience['session_id'])) {
                    $db->where('student_session.session_id', (int) $audience['session_id']);
                }
                $rows = $db->get()->result_array();
                break;
            case 'staff_ids':
                $rows = $db->select('contact_no AS phone')
                    ->from('staff')
                    ->where('fk_branchID', $branchId)
                    ->where_in('id', $this->ids($audience, 'ids'))
                    ->get()->result_array();
                break;
            case 'staff_roles':
                $rows = $db->select('contact_no AS phone')
                    ->from('staff')
                    ->where('fk_branchID', $branchId)
                    ->where('steps', 3)
                    ->where_in('fk_roleid', $this->ids($audience, 'role_ids'))
                    ->get()->result_array();
                break;
            case 'phones':
                $rows = array_map(static function ($phone): array {
                    return ['phone' => $phone];
                }, (array) ($audience['phones'] ?? []));
                break;
            default:
                throw new InvalidArgumentException(sprintf('Unknown WhatsApp audience type "%s".', $type));
        }

        return $this->cleanPhones(array_column($rows, 'phone'));
    }

    /**
     * Sends one message to every phone. A transient failure (network, 429,
     * 5xx) is retried once in-process.
     *
     * @param array<int,string> $phones normalised numbers
     * @param array{type:string, url:string, mimetype:string, fileName:string}|null $media
     * @return array{recipients:int, sent:int, failed:array<int,string>, rejected:array<int,string>, errors:array<string,int>}
     * @throws WhatsAppConfigException when no gateway URL is configured
     */
    public function sendToPhones(int $branchId, string $text, array $phones, ?array $media = null): array
    {
        $phones = $this->cleanPhones($phones);
        $result = ['recipients' => count($phones), 'sent' => 0, 'failed' => [], 'rejected' => [], 'errors' => []];
        if ($phones === []) {
            return $result;
        }

        $url = trim((string) config_item('whatsapp_api_url'));
        if ($url === '') {
            throw new WhatsAppConfigException('whatsapp_api_url is not configured.');
        }

        $curl = curl_init();
        try {
            $retry = [];
            foreach ($phones as $phone) {
                $this->collect($result, $retry, $phone, $this->sendOne($curl, $url, $branchId, $phone, $text, $media), false);
            }
            if ($retry !== []) {
                usleep(1000000);
                $ignored = [];
                foreach ($retry as $phone) {
                    $this->collect($result, $ignored, $phone, $this->sendOne($curl, $url, $branchId, $phone, $text, $media), true);
                }
            }
        } finally {
            curl_close($curl);
        }

        return $result;
    }

    /**
     * Message text as WhatsApp shows it: bold title, blank line, body.
     */
    public function formatText(string $title, string $message): string
    {
        $title = trim($title);
        $message = trim($message);

        return $title === '' ? $message : '*' . $title . "*\n\n" . $message;
    }

    /**
     * Document/image attachment for a file stored on the image server
     * ({image_base_url}/uploads/{folder}/{file}), or null when there is none.
     *
     * @return array{type:string, url:string, mimetype:string, fileName:string}|null
     */
    public function mediaFromUpload(string $folder, ?string $fileName): ?array
    {
        $fileName = basename(trim((string) $fileName));
        if ($fileName === '' || $fileName === '.') {
            return null;
        }

        $mimeTypes = [
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'txt' => 'text/plain',
        ];
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $mimeType = $mimeTypes[$extension] ?? 'application/octet-stream';

        return [
            'type' => strpos($mimeType, 'image/') === 0 ? 'image' : 'document',
            'url' => rtrim((string) config_item('image_base_url'), '/') . '/uploads/' . trim($folder, '/') . '/' . rawurlencode($fileName),
            'mimetype' => $mimeType,
            'fileName' => $fileName,
        ];
    }

    /**
     * Normalises an Indian mobile number to 91XXXXXXXXXX, or null when it
     * cannot be one.
     *
     * @param mixed $phone
     */
    public function normalizePhone($phone): ?string
    {
        if (!is_scalar($phone)) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (!is_string($digits)) {
            return null;
        }
        $digits = ltrim($digits, '0');
        if (strlen($digits) === 12 && strpos($digits, '91') === 0) {
            $digits = substr($digits, 2);
        }

        return preg_match('/^[6-9]\d{9}$/', $digits) === 1 ? '91' . $digits : null;
    }

    /**
     * Appends one line to <log_path>/whatsapp_notifications.log. Phone
     * numbers and message bodies are never written - only counts and codes.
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
     * @param array<string,string>|null $media
     * @return array{status:string, http:int, code:string}
     */
    private function sendOne($curl, string $url, int $branchId, string $phone, string $text, ?array $media): array
    {
        $payload = [
            'schoolCode' => (string) $branchId,
            'phone' => $phone,
            'text' => $text,
        ];
        if ($media !== null) {
            $payload['media'] = $media;
        }

        $timeout = max(1, (int) config_item('whatsapp_http_timeout'));
        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_TIMEOUT => $timeout,
        ]);

        $body = curl_exec($curl);
        if ($body === false) {
            return ['status' => 'retry', 'http' => 0, 'code' => 'CURL_' . curl_errno($curl)];
        }

        $http = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if ($http >= 200 && $http < 300) {
            $decoded = json_decode((string) $body, true);
            if (is_array($decoded) && (($decoded['success'] ?? true) === false || ($decoded['status'] ?? null) === false)) {
                return ['status' => 'rejected', 'http' => $http, 'code' => 'API_REJECTED'];
            }

            return ['status' => 'sent', 'http' => $http, 'code' => ''];
        }
        if ($http === 429 || $http >= 500) {
            return ['status' => 'retry', 'http' => $http, 'code' => 'HTTP_' . $http];
        }

        return ['status' => 'rejected', 'http' => $http, 'code' => 'HTTP_' . $http];
    }

    /**
     * @param array<string,mixed> $result
     * @param array<int,string> $retry
     * @param array{status:string, http:int, code:string} $outcome
     */
    private function collect(array &$result, array &$retry, string $phone, array $outcome, bool $finalPass): void
    {
        if ($outcome['status'] === 'sent') {
            $result['sent']++;
            return;
        }

        $code = $outcome['code'] !== '' ? $outcome['code'] : 'UNKNOWN';
        if ($outcome['status'] === 'retry' && !$finalPass) {
            $retry[] = $phone;
            return;
        }

        $result['errors'][$code] = ($result['errors'][$code] ?? 0) + 1;
        if ($outcome['status'] === 'rejected') {
            $result['rejected'][] = $phone;
        } else {
            $result['failed'][] = $phone;
        }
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
     * @param mixed $phones
     * @return array<int,string>
     */
    private function cleanPhones($phones): array
    {
        $clean = [];
        foreach ((array) $phones as $phone) {
            $normalized = $this->normalizePhone($phone);
            if ($normalized !== null) {
                $clean[$normalized] = true;
            }
        }

        return array_keys($clean);
    }
}

/** WhatsApp delivery is not configured - retrying cannot help. */
class WhatsAppConfigException extends RuntimeException
{
}
