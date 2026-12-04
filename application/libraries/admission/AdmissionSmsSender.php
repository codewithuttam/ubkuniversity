<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Sends admission SMS through the school's own setup: the text comes from the
 * tenant `sms_template` table (Communication -> SMS, matched by name, must be
 * Active) and the gateway (url, username, sender name, api key) from the
 * tenant `sms_setting` table (General Settings -> SMS).
 *
 * Placeholders: {{name}} is replaced from $vars['name']; the DLT-style
 * {{$var}} is replaced from $vars['$var'] (e.g. the OTP).
 *
 * In non-production the 'log' driver writes the SMS to application/logs
 * instead of sending it.
 */
final class AdmissionSmsSender
{
    private CI_Controller $ci;
    private string $driver;

    /** @var array<string,mixed> unredacted details for the SMS LOG file (url, api key, response) */
    private array $fullLog = [];

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->config->load('admission', true);
        $config = (array) $this->ci->config->item('admission', 'admission');
        $driver = (string) ($config['sms_driver'] ?? 'sms');
        // The log driver must never be active in production.
        $this->driver = (defined('ENVIRONMENT') && ENVIRONMENT === 'production') ? 'sms' : $driver;
    }

    public function driver(): string
    {
        return $this->driver;
    }

    /**
     * $result['debug'] describes what happened (gateway HTTP code, curl error,
     * response body) with the API key left out and the $vars values (OTP)
     * blanked. It is also appended to logs/admission-sms-gateway-YYYY-MM-DD.log.
     *
     * @param array<string,scalar|null> $vars replaces {{name}} / {{$var}} placeholders
     * @return array{sent:bool, reason:?string, message:?string, debug:array<string,mixed>}
     */
    public function send(string $mobile, string $templateName, array $vars, ?int $branchID = null): array
    {
        $maskedMobile = substr($mobile, 0, 2) . '******' . substr($mobile, -2);
        $debug = [
            'driver' => $this->driver,
            'template' => $templateName,
            'mobile' => $maskedMobile,
            'branch_id' => $branchID,
        ];
        $this->fullLog = [
            'mobile' => $mobile,
            'template' => $templateName,
            'branch_id' => $branchID,
            'driver' => $this->driver,
        ];

        $template = $this->ci->db->select('template_body')->from('sms_template')
            ->where('name', $templateName)->where('status', 'Active')->limit(1)->get()->row_array();
        if (!$template) {
            return $this->result(false, 'template_missing', null, $debug + [
                'hint' => 'No Active SMS template named "' . $templateName . '" (Communication -> SMS)'
                    . ' in this school database',
            ]);
        }
        $message = preg_replace_callback(
            '/\{\{\s*(\$?[a-z_]+)\s*\}\}/i',
            static fn (array $m) => (string) ($vars[$m[1]] ?? ''),
            (string) $template['template_body']
        );
        $this->fullLog['template_body'] = (string) $template['template_body'];
        $this->fullLog['message'] = $message;

        if ($this->driver === 'log') {
            $line = date('Y-m-d H:i:s') . "\t" . $mobile . "\t" . $templateName . "\t" . str_replace(["\r", "\n"], ' ', $message) . PHP_EOL;
            @file_put_contents(APPPATH . 'logs/admission-sms-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
            return ['sent' => true, 'reason' => 'logged', 'message' => $message, 'debug' => $debug];
        }

        $gateway = $this->gateway($branchID);
        if ($gateway === null) {
            return $this->result(false, 'gateway_missing', null, $debug + [
                'hint' => 'No sms_setting row with url and api_key (General Settings -> SMS) in this school database',
            ]);
        }

        // Schools often save only the host ("http://sms.hspsms.com"); without
        // the /sendSMS path the gateway redirects to its login page.
        $endpoint = rtrim($gateway['url'], '?&');
        $endpointPath = (string) parse_url($endpoint, PHP_URL_PATH);
        if ($endpointPath === '' || $endpointPath === '/') {
            $endpoint = rtrim($endpoint, '/') . '/sendSMS';
        }
        $url = $endpoint . (strpos($endpoint, '?') === false ? '?' : '&') . http_build_query([
            'username' => $gateway['username'],
            'message' => $message,
            'sendername' => $gateway['header_key'],
            'smstype' => 'TRANS',
            'numbers' => $mobile,
            'apikey' => $gateway['api_key'],
        ]);

        $this->fullLog += [
            'gateway_row' => $gateway,
            'request_url' => $url,
        ];

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
        ]);
        $gatewayResponse = curl_exec($curl);
        $info = curl_getinfo($curl);
        $httpCode = (int) ($info['http_code'] ?? 0);
        $curlErrno = curl_errno($curl);
        $curlError = curl_error($curl);
        curl_close($curl);

        $this->fullLog += [
            'http_code' => $httpCode,
            'curl_errno' => $curlErrno,
            'curl_error' => $curlError,
            'curl_info' => $info,
            'response_raw' => $gatewayResponse === false ? null : (string) $gatewayResponse,
        ];

        $parts = parse_url($gateway['url']);
        $response = $gatewayResponse === false ? null : $this->redact(mb_substr((string) $gatewayResponse, 0, 1000), $vars);
        $debug += [
            // Scheme, host and path only: the query string may hold credentials.
            'gateway' => ($parts['scheme'] ?? '') . '://' . ($parts['host'] ?? '')
                . (isset($parts['port']) ? ':' . $parts['port'] : '') . ($parts['path'] ?? ''),
            'gateway_ip' => $info['primary_ip'] ?? null,
            'username' => $gateway['username'],
            'sendername' => $gateway['header_key'],
            'message_length' => mb_strlen((string) $message),
            'http_code' => $httpCode,
            'curl_errno' => $curlErrno,
            'curl_error' => $curlError !== '' ? $curlError : null,
            'connect_seconds' => isset($info['connect_time']) ? round((float) $info['connect_time'], 3) : null,
            'total_seconds' => isset($info['total_time']) ? round((float) $info['total_time'], 3) : null,
            'response' => $response,
        ];

        // Only a 2xx counts as sent: a 3xx (e.g. redirect to /login) means the
        // gateway rejected the request without sending anything.
        if ($gatewayResponse === false || $httpCode < 200 || $httpCode >= 300) {
            return $this->result(false, 'gateway_error', null, $debug + [
                'redirect_url' => isset($info['redirect_url']) && $info['redirect_url'] !== ''
                    ? strtok((string) $info['redirect_url'], '?') : null,
            ]);
        }
        return $this->result(true, null, null, $debug);
    }

    /**
     * Builds the send() result and appends $debug to the gateway log, which is
     * written even when CI logging is off (log_threshold = 0).
     *
     * @param array<string,mixed> $debug
     * @return array{sent:bool, reason:?string, message:?string, debug:array<string,mixed>}
     */
    private function result(bool $sent, ?string $reason, ?string $message, array $debug): array
    {
        $debug = ['time' => date('Y-m-d H:i:s'), 'sent' => $sent, 'reason' => $reason] + $debug;
        @file_put_contents(
            APPPATH . 'logs/admission-sms-gateway-' . date('Y-m-d') . '.log',
            json_encode($debug, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );

        // Full, unredacted record (request url incl. api key, raw response) in
        // <log_path>/custom/SMS LOG-YYYY-MM-DD.log, outside the web root.
        $this->ci->load->helper('logs');
        writeLogFile('SMS LOG', [
            'module' => 'Admission',
            'action_type' => 'SMS_SEND',
            'sent' => $sent,
            'reason' => $reason,
        ] + $this->fullLog, $sent ? 'INFO' : 'ERROR');

        return ['sent' => $sent, 'reason' => $reason, 'message' => $message, 'debug' => $debug];
    }

    /**
     * Blanks every placeholder value (e.g. the OTP) a gateway might echo back.
     *
     * @param array<string,scalar|null> $vars
     */
    private function redact(string $text, array $vars): string
    {
        foreach ($vars as $value) {
            $value = trim((string) $value);
            if (strlen($value) >= 4) {
                $text = str_replace($value, str_repeat('*', strlen($value)), $text);
            }
        }

        return $text;
    }

    /**
     * The tenant's SMS gateway row: the branch's own row first, else the
     * newest row in the tenant DB.
     *
     * @return array{url:string, username:string, header_key:string, api_key:string}|null
     */
    private function gateway(?int $branchID): ?array
    {
        $query = $this->ci->db->select('url, username, header_key, api_key')->from('sms_setting')
            ->where('url !=', '')->where('api_key !=', '');
        if ($branchID !== null && $branchID > 0) {
            $query->order_by('fk_branchID = ' . $branchID, 'DESC', false);
        }
        $row = $query->order_by('id', 'DESC')->limit(1)->get()->row_array();
        if (!$row || trim((string) $row['url']) === '') {
            return null;
        }
        return [
            'url' => trim((string) $row['url']),
            'username' => trim((string) $row['username']),
            'header_key' => trim((string) $row['header_key']),
            'api_key' => trim((string) $row['api_key']),
        ];
    }
}
