<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Sends admission SMS through the EXISTING setup: the text comes from the
 * shared `sms_template` table (Communication -> SMS, matched by name, must
 * be Active) and is sent with the existing sendSms() helper.
 *
 * sendSms() echoes the gateway response, which would corrupt an API's JSON
 * output, so it is called inside output buffering. In non-production the
 * 'log' driver writes the SMS to application/logs instead of sending it.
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
     * @param array<string,scalar|null> $vars replaces {{name}} placeholders
     * @return array{sent:bool, reason:?string, message:?string}
     */
    public function send(string $mobile, string $templateName, array $vars): array
    {
        $template = $this->ci->db->select('template_body')->from('sms_template')
            ->where('name', $templateName)->where('status', 'Active')->limit(1)->get()->row_array();
        if (!$template) {
            return ['sent' => false, 'reason' => 'template_missing', 'message' => null];
        }
        $message = preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', static fn (array $m) => (string) ($vars[$m[1]] ?? ''), (string) $template['template_body']);

        if ($this->driver === 'log') {
            $line = date('Y-m-d H:i:s') . "\t" . $mobile . "\t" . $templateName . "\t" . str_replace(["\r", "\n"], ' ', $message) . PHP_EOL;
            @file_put_contents(APPPATH . 'logs/admission-sms-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
            return ['sent' => true, 'reason' => 'logged', 'message' => $message];
        }

        if (!function_exists('sendSms')) {
            $this->ci->load->helper('main_helper');
        }
        try {
            ob_start();
            sendSms($message, $mobile, '', '');
            $gatewayResponse = (string) ob_get_clean();
        } catch (Throwable $throwable) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            log_message('error', 'AdmissionSmsSender: ' . $throwable->getMessage());
            return ['sent' => false, 'reason' => 'gateway_error', 'message' => null];
        }
        log_message('info', 'AdmissionSmsSender: ' . $templateName . ' to ' . substr($mobile, 0, 2) . '******' . substr($mobile, -2) . ' gateway=' . substr($gatewayResponse, 0, 200));
        return ['sent' => true, 'reason' => null, 'message' => null];
    }
}
