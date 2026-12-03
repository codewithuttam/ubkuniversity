<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionException.php';
require_once __DIR__ . '/AdmissionSmsSender.php';

/**
 * Applicant identity for the public admission form: OTP by SMS ->
 * short-lived applicant token (school database).
 *
 * - OTP: 6 digits, stored as SHA-256(salt + code), valid otp_ttl_minutes,
 *   at most otp_max_attempts wrong tries, one active code per mobile.
 * - Rate limits: otp_resend_seconds between sends, otp_max_per_mobile_15min
 *   per mobile, otp_max_per_ip_hour per IP.
 * - Token: 32 random bytes (hex) given to the browser once; only its
 *   SHA-256 is stored. Sent back in the X-Applicant-Token header (never
 *   Authorization, so it can't be used on ERP APIs).
 */
final class AdmissionOtpService
{
    private CI_Controller $ci;
    private array $config;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->config->load('admission', true);
        $this->config = (array) $this->ci->config->item('admission', 'admission');
    }

    /** Indian 10-digit mobile; accepts +91 / 91 / 0 prefixes, spaces and dashes. */
    public static function normalizeMobile($mobile): string
    {
        $digits = preg_replace('/[\s-]/', '', is_scalar($mobile) ? (string) $mobile : '');
        $digits = preg_replace('/^(\+91|91|0)(?=[6-9][0-9]{9}$)/', '', $digits);
        if (!preg_match('/^[6-9][0-9]{9}$/', $digits)) {
            throw new AdmissionException(400, 'Please enter a valid 10-digit mobile number');
        }
        return $digits;
    }

    /** @return array{mobile:string, expires_in_seconds:int, resend_after_seconds:int, dev_otp?:string} */
    public function send(int $branchID, $mobileInput, string $purpose, string $ip, string $schoolName): array
    {
        $mobile = self::normalizeMobile($mobileInput);
        $purpose = in_array($purpose, ['apply', 'track'], true) ? $purpose : 'apply';
        $db = $this->db();

        $resend = (int) $this->config['otp_resend_seconds'];
        $last = $db->query(
            'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age FROM admission_otps WHERE fk_branchID = ? AND mobile = ? ORDER BY id DESC LIMIT 1',
            [$branchID, $mobile]
        )->row_array();
        if ($last && (int) $last['age'] < $resend) {
            throw new AdmissionException(429, 'Please wait ' . ($resend - (int) $last['age']) . ' seconds before requesting another OTP');
        }
        $perMobile = (int) $db->query(
            'SELECT COUNT(*) AS c FROM admission_otps WHERE fk_branchID = ? AND mobile = ? AND created_at > (NOW() - INTERVAL 15 MINUTE)',
            [$branchID, $mobile]
        )->row()->c;
        if ($perMobile >= (int) $this->config['otp_max_per_mobile_15min']) {
            $this->securityLog('admission_otp_mobile_limit', $branchID, $mobile, $ip);
            throw new AdmissionException(429, 'Too many OTP requests for this number. Please try again after 15 minutes.');
        }
        $perIp = (int) $db->query(
            'SELECT COUNT(*) AS c FROM admission_otps WHERE ip = ? AND created_at > (NOW() - INTERVAL 1 HOUR)',
            [$ip]
        )->row()->c;
        if ($perIp >= (int) $this->config['otp_max_per_ip_hour']) {
            $this->securityLog('admission_otp_ip_limit', $branchID, $mobile, $ip);
            throw new AdmissionException(429, 'Too many OTP requests. Please try again later.');
        }

        $code = (string) random_int(100000, 999999);
        $salt = bin2hex(random_bytes(16));
        $ttl = (int) $this->config['otp_ttl_minutes'];

        // Only the newest code for a mobile works.
        $db->query('UPDATE admission_otps SET expires_at = NOW() WHERE fk_branchID = ? AND mobile = ? AND verified_at IS NULL AND expires_at > NOW()', [$branchID, $mobile]);
        $db->query(
            'INSERT INTO admission_otps (fk_branchID, mobile, purpose, salt, code_hash, expires_at, ip) VALUES (?, ?, ?, ?, ?, NOW() + INTERVAL ? MINUTE, ?)',
            [$branchID, $mobile, $purpose, $salt, hash('sha256', $salt . $code), $ttl, $ip]
        );

        $sms = (new AdmissionSmsSender())->send($mobile, 'Admission OTP', ['otp' => $code, '$var' => $code, 'school_name' => $schoolName], $branchID);
        // config sms_debug: show what the gateway answered (no API key, OTP blanked).
        $debug = !empty($this->config['sms_debug']) ? ['sms_debug' => $sms['debug'] ?? null] : [];
        if (!$sms['sent']) {
            log_message('error', 'AdmissionOtpService: OTP SMS not sent (' . $sms['reason'] . ') for branch ' . $branchID);
            throw new AdmissionException(503, 'We could not send the OTP right now. Please try again later or contact the school.', $debug);
        }

        $result = ['mobile' => $mobile, 'expires_in_seconds' => $ttl * 60, 'resend_after_seconds' => $resend] + $debug;
        if ($sms['reason'] === 'logged') {
            // Development only (the log driver is impossible in production).
            $result['dev_otp'] = $code;
        }
        return $result;
    }

    /** @return array{token:string, expires_at:string, mobile:string} */
    public function verify(int $branchID, $mobileInput, $codeInput, string $ip, string $userAgent): array
    {
        $mobile = self::normalizeMobile($mobileInput);
        $code = preg_replace('/\D/', '', is_scalar($codeInput) ? (string) $codeInput : '');
        if (strlen($code) !== 6) {
            throw new AdmissionException(400, 'Please enter the 6-digit OTP');
        }
        $db = $this->db();
        $otp = $db->query(
            'SELECT * FROM admission_otps WHERE fk_branchID = ? AND mobile = ? AND verified_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1',
            [$branchID, $mobile]
        )->row_array();
        if (!$otp) {
            throw new AdmissionException(400, 'OTP expired or not requested. Please request a new OTP.');
        }
        $max = (int) $this->config['otp_max_attempts'];
        if ((int) $otp['attempts'] >= $max) {
            $db->query('UPDATE admission_otps SET expires_at = NOW() WHERE id = ?', [(int) $otp['id']]);
            throw new AdmissionException(429, 'Too many wrong attempts. Please request a new OTP.');
        }
        if (!hash_equals((string) $otp['code_hash'], hash('sha256', $otp['salt'] . $code))) {
            $db->query('UPDATE admission_otps SET attempts = attempts + 1 WHERE id = ?', [(int) $otp['id']]);
            $left = $max - (int) $otp['attempts'] - 1;
            if ($left <= 0) {
                $db->query('UPDATE admission_otps SET expires_at = NOW() WHERE id = ?', [(int) $otp['id']]);
                $this->securityLog('admission_otp_locked', $branchID, $mobile, $ip);
                throw new AdmissionException(429, 'Too many wrong attempts. Please request a new OTP.');
            }
            throw new AdmissionException(400, 'Incorrect OTP. ' . $left . ' attempt(s) left.');
        }

        $db->query('UPDATE admission_otps SET verified_at = NOW() WHERE id = ?', [(int) $otp['id']]);
        $token = bin2hex(random_bytes(32));
        $ttl = (int) $this->config['token_ttl_minutes'];
        $db->query(
            'INSERT INTO admission_applicant_tokens (fk_branchID, mobile, token_hash, expires_at, ip, user_agent) VALUES (?, ?, ?, NOW() + INTERVAL ? MINUTE, ?, ?)',
            [$branchID, $mobile, hash('sha256', $token), $ttl, $ip, mb_substr($userAgent, 0, 255)]
        );
        $expires = $db->query('SELECT expires_at FROM admission_applicant_tokens WHERE token_hash = ?', [hash('sha256', $token)])->row()->expires_at;

        return ['token' => $token, 'expires_at' => $expires, 'mobile' => $mobile];
    }

    /** @return array{mobile:string, token_id:int} */
    public function authenticate(int $branchID, ?string $token): array
    {
        $token = trim((string) $token);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            throw new AdmissionException(401, 'Please verify your mobile number with OTP to continue');
        }
        $row = $this->db()->query(
            'SELECT id, mobile FROM admission_applicant_tokens WHERE token_hash = ? AND fk_branchID = ? AND revoked_at IS NULL AND expires_at > NOW() LIMIT 1',
            [hash('sha256', $token), $branchID]
        )->row_array();
        if (!$row) {
            throw new AdmissionException(401, 'Your session has expired. Please verify your mobile number with OTP again.');
        }
        $this->db()->query('UPDATE admission_applicant_tokens SET last_used_at = NOW() WHERE id = ?', [(int) $row['id']]);
        return ['mobile' => (string) $row['mobile'], 'token_id' => (int) $row['id']];
    }

    public function revoke(int $tokenID): void
    {
        $this->db()->query('UPDATE admission_applicant_tokens SET revoked_at = NOW() WHERE id = ?', [$tokenID]);
    }

    private function securityLog(string $event, int $branchID, string $mobile, string $ip): void
    {
        if (class_exists('SecurityLog') && method_exists('SecurityLog', 'write')) {
            SecurityLog::write($event, ['branch_id' => $branchID, 'mobile' => substr($mobile, 0, 2) . '******' . substr($mobile, -2), 'ip' => $ip]);
        }
    }

    /** @return CI_DB_query_builder */
    private function db()
    {
        return $this->ci->db;
    }
}
