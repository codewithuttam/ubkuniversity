<?php
defined('BASEPATH') || exit('No direct script access allowed');

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use PragmaRX\Google2FA\Google2FA;

require_once APPPATH . 'libraries/CreatorJwt.php';
require_once APPPATH . 'libraries/PaymentCredentialEncryption.php';

/**
 * Google Authenticator (TOTP) two-factor authentication for school admins.
 *
 * State lives in the master DB table `admin_two_factor`
 * (database/two_factor_auth_module.sql), one row per schools.id. The JWT's
 * `branchID` is schools.id (see BranchModel::changeBranchPassword), so the
 * same row serves the admin login and every protected fees action of that
 * school. Settings: application/config/two_factor.php.
 *
 * API docs: docs/api/two-factor-authentication.md
 */
class TwoFactorService
{
    public const LOGIN_CHALLENGE_SCOPE = '2fa_login';

    private const TABLE = 'admin_two_factor';

    private $ci;

    /** @var CI_DB_query_builder */
    private $masterdb;

    private Google2FA $google2fa;

    private CreatorJwt $jwt;

    private ?PaymentCredentialEncryption $encryption = null;

    public function __construct()
    {
        $this->ci =& get_instance();
        $this->ci->config->load('two_factor', true);
        $this->masterdb = $this->ci->load->database('master', true);
        $this->google2fa = new Google2FA();
        $this->google2fa->setWindow((int) $this->config('window', 1));
        $this->jwt = new CreatorJwt();
    }

    public function config(string $key, $default = null)
    {
        $value = $this->ci->config->item($key, 'two_factor');

        return $value === null ? $default : $value;
    }

    // ------------------------------------------------------------------
    // Lookups
    // ------------------------------------------------------------------

    public function findBySchool(int $schoolId): ?array
    {
        if ($schoolId <= 0) {
            return null;
        }
        $row = $this->masterdb->get_where(self::TABLE, array('school_id' => $schoolId), 1)->row_array();

        return $row ?: null;
    }

    public function isEnabledForSchool(int $schoolId): bool
    {
        $row = $this->findBySchool($schoolId);

        return $row !== null && (int) $row['is_enabled'] === 1;
    }

    public function findSchool(int $schoolId): ?array
    {
        if ($schoolId <= 0) {
            return null;
        }
        $row = $this->masterdb->select('id, email, schema_name, password')
            ->get_where('schools', array('id' => $schoolId), 1)
            ->row_array();

        return $row ?: null;
    }

    public function findSchoolBySchema(string $schemaName): ?array
    {
        if ($schemaName === '') {
            return null;
        }
        $row = $this->masterdb->select('id, email, schema_name, password')
            ->get_where('schools', array('schema_name' => $schemaName), 1)
            ->row_array();

        return $row ?: null;
    }

    public function verifySchoolPassword(int $schoolId, string $password): bool
    {
        $school = $this->findSchool($schoolId);

        return $school !== null
            && $password !== ''
            && is_string($school['password'])
            && password_verify($password, $school['password']);
    }

    public function status(int $schoolId): array
    {
        $row = $this->findBySchool($schoolId);
        $enabled = $row !== null && (int) $row['is_enabled'] === 1;

        return array(
            'enabled'                   => $enabled,
            'enabled_at'                => $enabled ? $row['enabled_at'] : null,
            'setup_pending'             => $row !== null && !$enabled && !empty($row['pending_secret_encrypted']),
            'recovery_codes_remaining'  => $enabled ? count($this->decodeRecoveryCodes($row)) : 0,
            'locked_until'              => $row !== null && $this->isLocked($row) ? $row['locked_until'] : null,
            'enforced_for_fee_actions'  => (bool) $this->config('enforce_protected_actions', false),
        );
    }

    // ------------------------------------------------------------------
    // Setup / enable / disable
    // ------------------------------------------------------------------

    /**
     * Issue a new (pending) secret. It only becomes active after enable().
     */
    public function beginSetup(int $schoolId, string $schemaName, string $accountLabel): array
    {
        $row = $this->findBySchool($schoolId);
        if ($row !== null && (int) $row['is_enabled'] === 1) {
            throw new DomainException('Two-factor authentication is already enabled. Disable it first to re-register.');
        }

        $secret = $this->google2fa->generateSecretKey(32);
        $issuer = (string) $this->config('issuer', 'Easy ERP');
        $otpauthUrl = $this->google2fa->getQRCodeUrl($issuer, $accountLabel, $secret);
        $now = date('Y-m-d H:i:s');

        $data = array(
            'schema_name'              => $schemaName,
            'pending_secret_encrypted' => $this->encryption()->encrypt($secret),
            'pending_created_at'       => $now,
            'updated_at'               => $now,
        );
        if ($row === null) {
            $data['school_id'] = $schoolId;
            $data['is_enabled'] = 0;
            $data['created_at'] = $now;
            $this->masterdb->insert(self::TABLE, $data);
        } else {
            $this->masterdb->where('school_id', $schoolId)->update(self::TABLE, $data);
        }

        return array(
            'secret'          => $secret,
            'otpauth_url'     => $otpauthUrl,
            'qr_code_svg'     => 'data:image/svg+xml;base64,' . base64_encode($this->renderQrSvg($otpauthUrl)),
            'issuer'          => $issuer,
            'account'         => $accountLabel,
            'expires_in'      => (int) $this->config('setup_ttl_minutes', 15) * 60,
        );
    }

    /**
     * Confirm the pending secret with a code from the app and turn 2FA on.
     *
     * @return string[] Plain recovery codes (shown once).
     */
    public function enable(int $schoolId, string $otp): array
    {
        $row = $this->findBySchool($schoolId);
        if ($row === null || empty($row['pending_secret_encrypted'])) {
            throw new DomainException('No pending setup found. Call setup first.');
        }
        if ((int) $row['is_enabled'] === 1) {
            throw new DomainException('Two-factor authentication is already enabled.');
        }
        $this->assertNotLocked($row);

        $ttl = (int) $this->config('setup_ttl_minutes', 15) * 60;
        if (strtotime((string) $row['pending_created_at']) + $ttl < time()) {
            throw new DomainException('Setup expired. Call setup again and scan the new QR code.');
        }

        $secret = $this->encryption()->decrypt($row['pending_secret_encrypted']);
        $timestep = $this->matchTimestep($secret, $otp, 0);
        if ($timestep === null) {
            $this->registerFailure($row);
            throw new InvalidArgumentException('Invalid authenticator code.');
        }

        $codes = $this->generateRecoveryCodes();
        $now = date('Y-m-d H:i:s');
        $this->masterdb->where('school_id', $schoolId)->update(self::TABLE, array(
            'secret_encrypted'         => $row['pending_secret_encrypted'],
            'pending_secret_encrypted' => null,
            'pending_created_at'       => null,
            'is_enabled'               => 1,
            'recovery_codes'           => $this->hashRecoveryCodes($codes),
            'last_used_timestep'       => $timestep,
            'failed_attempts'          => 0,
            'locked_until'             => null,
            'enabled_at'               => $now,
            'updated_at'               => $now,
        ));

        return $codes;
    }

    public function disable(int $schoolId): void
    {
        $this->masterdb->where('school_id', $schoolId)->update(self::TABLE, array(
            'secret_encrypted'         => null,
            'pending_secret_encrypted' => null,
            'pending_created_at'       => null,
            'is_enabled'               => 0,
            'recovery_codes'           => null,
            'last_used_timestep'       => null,
            'failed_attempts'          => 0,
            'locked_until'             => null,
            'enabled_at'               => null,
            'updated_at'               => date('Y-m-d H:i:s'),
        ));
    }

    /**
     * @return string[] New plain recovery codes; the old ones stop working.
     */
    public function regenerateRecoveryCodes(int $schoolId): array
    {
        $codes = $this->generateRecoveryCodes();
        $this->masterdb->where('school_id', $schoolId)->update(self::TABLE, array(
            'recovery_codes' => $this->hashRecoveryCodes($codes),
            'updated_at'     => date('Y-m-d H:i:s'),
        ));

        return $codes;
    }

    // ------------------------------------------------------------------
    // Verification
    // ------------------------------------------------------------------

    /**
     * Verify a code (or, when $allowRecoveryCode, a recovery code) against an
     * enabled school. Counts failures towards the lockout.
     *
     * $preventReplay: the same 6-digit code is accepted only once (used at
     * login). Protected fee actions allow re-use inside its 30s window so an
     * admin can run several deletes back to back.
     *
     * @throws DomainException          2FA not enabled / locked (message is user-safe)
     * @throws InvalidArgumentException wrong code
     */
    public function verify(int $schoolId, string $otp, bool $preventReplay, bool $allowRecoveryCode = false, string $recoveryCode = ''): void
    {
        $row = $this->findBySchool($schoolId);
        if ($row === null || (int) $row['is_enabled'] !== 1) {
            throw new DomainException('Two-factor authentication is not enabled.');
        }
        $this->assertNotLocked($row);

        if ($allowRecoveryCode && trim($recoveryCode) !== '') {
            if ($this->consumeRecoveryCode($row, $recoveryCode)) {
                return;
            }
            $this->registerFailure($row);
            throw new InvalidArgumentException('Invalid recovery code.');
        }

        $secret = $this->encryption()->decrypt((string) $row['secret_encrypted']);
        $oldTimestep = $preventReplay ? (int) ($row['last_used_timestep'] ?? 0) : null;
        $timestep = $this->matchTimestep($secret, $otp, $oldTimestep);
        if ($timestep === null) {
            $this->registerFailure($row);
            throw new InvalidArgumentException('Invalid or expired authenticator code.');
        }

        $update = array('failed_attempts' => 0, 'locked_until' => null);
        if ($preventReplay) {
            $update['last_used_timestep'] = $timestep;
        }
        $this->masterdb->where('school_id', $schoolId)->update(self::TABLE, $update);
    }

    /**
     * Policy check for a protected (fees modify/delete) action.
     *
     * @return array{allowed:bool,code:int,message:string,error_code:string}
     */
    public function authorizeProtectedAction(array $jwtData, string $otp): array
    {
        $schoolId = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? (int) $jwtData['branchID'] : 0;
        $row = $this->findBySchool($schoolId);
        $enabled = $row !== null && (int) $row['is_enabled'] === 1;

        if (!$enabled) {
            if ($this->config('enforce_protected_actions', false)) {
                return $this->deny(403, 'TWO_FACTOR_NOT_CONFIGURED', 'Google Authenticator must be enabled by the school admin before fees records can be modified or deleted.');
            }

            return array('allowed' => true, 'code' => 200, 'message' => '', 'error_code' => '');
        }

        if (trim($otp) === '') {
            return $this->deny(403, 'TWO_FACTOR_REQUIRED', 'Google Authenticator code is required. Send it in the ' . $this->config('otp_header', 'X-OTP-Code') . ' header.');
        }

        try {
            $this->verify($schoolId, $otp, false);
        } catch (InvalidArgumentException $e) {
            return $this->deny(403, 'TWO_FACTOR_INVALID', $e->getMessage());
        } catch (DomainException $e) {
            return $this->deny(429, 'TWO_FACTOR_LOCKED', $e->getMessage());
        }

        return array('allowed' => true, 'code' => 200, 'message' => '', 'error_code' => '');
    }

    // ------------------------------------------------------------------
    // Login challenge
    // ------------------------------------------------------------------

    /**
     * Response for a correct password when 2FA is on: no access token yet,
     * only a short-lived challenge token for /verify-login.
     */
    public function loginChallengeResponse(int $schoolId, string $schemaName, string $loginIdentifier): array
    {
        $ttl = (int) $this->config('login_challenge_ttl', 300);
        $token = $this->jwt->GenerateScopedToken(array(
            'school_id'   => $schoolId,
            'schema_name' => $schemaName,
            'login'       => $loginIdentifier,
        ), self::LOGIN_CHALLENGE_SCOPE, $ttl);

        return array(
            'Status'              => 'TwoFactorRequired',
            'two_factor_required' => true,
            'tfa_token'           => $token,
            'expires_in'          => $ttl,
            'data'                => array(),
            'msg'                 => 'Enter the 6-digit code from Google Authenticator',
        );
    }

    /**
     * @return array{school_id:int,schema_name:string,login:string}
     */
    public function decodeLoginChallenge(string $token): array
    {
        $decoded = $this->jwt->DecodeScopedToken($token, self::LOGIN_CHALLENGE_SCOPE);

        return array(
            'school_id'   => (int) ($decoded['school_id'] ?? 0),
            'schema_name' => (string) ($decoded['schema_name'] ?? ''),
            'login'       => (string) ($decoded['login'] ?? ''),
        );
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    private function deny(int $code, string $errorCode, string $message): array
    {
        return array('allowed' => false, 'code' => $code, 'message' => $message, 'error_code' => $errorCode);
    }

    /**
     * @return int|null Matched TOTP time-step, or null when the code is wrong.
     */
    private function matchTimestep(string $secret, string $otp, ?int $oldTimestep): ?int
    {
        $otp = preg_replace('/\s+/', '', $otp);
        if (!preg_match('/^\d{6}$/', (string) $otp)) {
            return null;
        }

        $result = $this->google2fa->verifyKeyNewer($secret, $otp, $oldTimestep);
        if ($result === false) {
            return null;
        }

        return is_int($result) ? $result : (int) floor(time() / 30);
    }

    private function isLocked(array $row): bool
    {
        return !empty($row['locked_until']) && strtotime((string) $row['locked_until']) > time();
    }

    private function assertNotLocked(array $row): void
    {
        if ($this->isLocked($row)) {
            throw new DomainException('Too many wrong codes. Try again after ' . $row['locked_until'] . '.');
        }
    }

    private function registerFailure(array $row): void
    {
        $attempts = (int) $row['failed_attempts'] + 1;
        $update = array('failed_attempts' => $attempts);
        if ($attempts >= (int) $this->config('max_failed_attempts', 5)) {
            $update['failed_attempts'] = 0;
            $update['locked_until'] = date('Y-m-d H:i:s', time() + (int) $this->config('lockout_minutes', 15) * 60);
        }
        $this->masterdb->where('school_id', (int) $row['school_id'])->update(self::TABLE, $update);
    }

    /**
     * @return string[]
     */
    private function generateRecoveryCodes(): array
    {
        $codes = array();
        $count = (int) $this->config('recovery_code_count', 8);
        for ($i = 0; $i < $count; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(5)));
            $codes[] = substr($raw, 0, 5) . '-' . substr($raw, 5, 5);
        }

        return $codes;
    }

    private function hashRecoveryCodes(array $codes): string
    {
        return json_encode(array_map(function ($code) {
            return password_hash($this->normalizeRecoveryCode($code), PASSWORD_DEFAULT);
        }, $codes));
    }

    private function decodeRecoveryCodes(array $row): array
    {
        $hashes = json_decode((string) ($row['recovery_codes'] ?? ''), true);

        return is_array($hashes) ? array_values($hashes) : array();
    }

    private function consumeRecoveryCode(array $row, string $code): bool
    {
        $normalized = $this->normalizeRecoveryCode($code);
        $hashes = $this->decodeRecoveryCodes($row);
        foreach ($hashes as $index => $hash) {
            if (is_string($hash) && password_verify($normalized, $hash)) {
                unset($hashes[$index]);
                $this->masterdb->where('school_id', (int) $row['school_id'])->update(self::TABLE, array(
                    'recovery_codes'  => json_encode(array_values($hashes)),
                    'failed_attempts' => 0,
                    'locked_until'    => null,
                    'updated_at'      => date('Y-m-d H:i:s'),
                ));

                return true;
            }
        }

        return false;
    }

    private function normalizeRecoveryCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    private function renderQrSvg(string $content): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(240), new SvgImageBackEnd()));

        return $writer->writeString($content);
    }

    private function encryption(): PaymentCredentialEncryption
    {
        if ($this->encryption === null) {
            $this->encryption = new PaymentCredentialEncryption('TWO_FACTOR_ENCRYPTION_KEY');
        }

        return $this->encryption;
    }
}
