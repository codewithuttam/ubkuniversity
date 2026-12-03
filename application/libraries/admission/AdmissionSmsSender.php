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
     * @param array<string,scalar|null> $vars replaces {{name}} / {{$var}} placeholders
     * @return array{sent:bool, reason:?string, message:?string}
     */
    public function send(string $mobile, string $templateName, array $vars, ?int $branchID = null): array
    {
        $template = $this->ci->db->select('template_body')->from('sms_template')
            ->where('name', $templateName)->where('status', 'Active')->limit(1)->get()->row_array();
        if (!$template) {
            return ['sent' => false, 'reason' => 'template_missing', 'message' => null];
        }
        $message = preg_replace_callback(
            '/\{\{\s*(\$?[a-z_]+)\s*\}\}/i',
            static fn (array $m) => (string) ($vars[$m[1]] ?? ''),
            (string) $template['template_body']
        );

        if ($this->driver === 'log') {
            $line = date('Y-m-d H:i:s') . "\t" . $mobile . "\t" . $templateName . "\t" . str_replace(["\r", "\n"], ' ', $message) . PHP_EOL;
            @file_put_contents(APPPATH . 'logs/admission-sms-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
            return ['sent' => true, 'reason' => 'logged', 'message' => $message];
        }

        $gateway = $this->gateway($branchID);
        if ($gateway === null) {
            return ['sent' => false, 'reason' => 'gateway_missing', 'message' => null];
        }

        $url = rtrim($gateway['url'], '?&') . (strpos($gateway['url'], '?') === false ? '?' : '&') . http_build_query([
            'username' => $gateway['username'],
            'message' => $message,
            'sendername' => $gateway['header_key'],
            'smstype' => 'TRANS',
            'numbers' => $mobile,
            'apikey' => $gateway['api_key'],
        ]);

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
        ]);
        $gatewayResponse = curl_exec($curl);
        $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);

        $maskedMobile = substr($mobile, 0, 2) . '******' . substr($mobile, -2);
        if ($gatewayResponse === false || $httpCode >= 400) {
            log_message('error', 'AdmissionSmsSender: ' . $templateName . ' to ' . $maskedMobile . ' failed http=' . $httpCode . ' ' . $curlError);
            return ['sent' => false, 'reason' => 'gateway_error', 'message' => null];
        }
        log_message('info', 'AdmissionSmsSender: ' . $templateName . ' to ' . $maskedMobile . ' gateway=' . substr((string) $gatewayResponse, 0, 200));
        return ['sent' => true, 'reason' => null, 'message' => null];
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
