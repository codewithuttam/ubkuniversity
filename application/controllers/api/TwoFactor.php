<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/

/**
 * Google Authenticator management for the school admin account.
 * Routes: api/two-factor/* (application/config/routes.php).
 * Docs: docs/api/two-factor-authentication.md
 *
 * Every state-changing call re-checks the admin's master password, so a
 * staff token for the same branch cannot enrol or remove the authenticator.
 */
class TwoFactor extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        header('Content-Type: application/json');
        $this->load->library('TwoFactorService');
    }

    /** GET api/two-factor/status */
    public function status()
    {
        $this->validateRequest('GET');
        $schoolId = $this->requireSchoolId();

        $this->response(200, 'Two-factor status', $this->twofactorservice->status($schoolId));
    }

    /** POST api/two-factor/setup {password} */
    public function setup()
    {
        $params = $this->validateRequest('POST');
        $schoolId = $this->requireSchoolId();
        $school = $this->requireAdminPassword($schoolId, $params);

        try {
            $data = $this->twofactorservice->beginSetup($schoolId, (string) $school['schema_name'], (string) $school['email']);
        } catch (DomainException $e) {
            $this->response(409, $e->getMessage());
            return;
        } catch (Throwable $throwable) {
            $errorId = uniqid('2fa_', true);
            $this->logApiError('TwoFactor::setup', $errorId, $throwable);
            $this->response(500, 'Unable to start two-factor setup (ref ' . $errorId . ')');
            return;
        }

        $this->response(200, 'Scan the QR code in Google Authenticator, then call enable with the 6-digit code', $data);
    }

    /** POST api/two-factor/enable {otp_code} */
    public function enable()
    {
        $params = $this->validateRequest('POST');
        $schoolId = $this->requireSchoolId();
        $otp = $this->stringParam($params, 'otp_code');
        if ($otp === '') {
            $this->response(400, 'otp_code is required');
            return;
        }

        try {
            $codes = $this->twofactorservice->enable($schoolId, $otp);
        } catch (InvalidArgumentException $e) {
            $this->response(403, $e->getMessage());
            return;
        } catch (DomainException $e) {
            $this->response(409, $e->getMessage());
            return;
        } catch (Throwable $throwable) {
            $errorId = uniqid('2fa_', true);
            $this->logApiError('TwoFactor::enable', $errorId, $throwable);
            $this->response(500, 'Unable to enable two-factor authentication (ref ' . $errorId . ')');
            return;
        }

        $this->auditLog($schoolId, 'TWO_FACTOR_ENABLED', 'Google Authenticator enabled');
        $this->response(200, 'Google Authenticator enabled. Store the recovery codes safely - they are shown only once.', array(
            'enabled'        => true,
            'recovery_codes' => $codes,
        ));
    }

    /** POST api/two-factor/disable {password, otp_code | recovery_code} */
    public function disable()
    {
        $params = $this->validateRequest('POST');
        $schoolId = $this->requireSchoolId();
        $this->requireAdminPassword($schoolId, $params);
        $this->requireSecondFactor($schoolId, $params, true);

        $this->twofactorservice->disable($schoolId);
        $this->auditLog($schoolId, 'TWO_FACTOR_DISABLED', 'Google Authenticator disabled');
        $this->response(200, 'Google Authenticator disabled', array('enabled' => false));
    }

    /** POST api/two-factor/recovery-codes {password, otp_code} */
    public function regenerateRecoveryCodes()
    {
        $params = $this->validateRequest('POST');
        $schoolId = $this->requireSchoolId();
        $this->requireAdminPassword($schoolId, $params);
        $this->requireSecondFactor($schoolId, $params, false);

        $codes = $this->twofactorservice->regenerateRecoveryCodes($schoolId);
        $this->auditLog($schoolId, 'TWO_FACTOR_RECOVERY_CODES', 'Recovery codes regenerated');
        $this->response(200, 'New recovery codes generated. Previous codes no longer work.', array(
            'recovery_codes' => $codes,
        ));
    }

    private function requireSchoolId(): int
    {
        $jwtData = $this->requireJwtData();
        $schoolId = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? (int) $jwtData['branchID'] : 0;
        if ($schoolId <= 0) {
            $this->response(401, 'Unauthorized');
        }

        return $schoolId;
    }

    private function requireAdminPassword(int $schoolId, array $params): array
    {
        $password = isset($params['password']) && is_string($params['password']) ? $params['password'] : '';
        if ($password === '' || strlen($password) > 128) {
            $this->response(400, 'password is required');
        }
        if (!$this->twofactorservice->verifySchoolPassword($schoolId, $password)) {
            $this->response(403, 'Incorrect admin password');
        }

        return (array) $this->twofactorservice->findSchool($schoolId);
    }

    private function requireSecondFactor(int $schoolId, array $params, bool $allowRecoveryCode): void
    {
        $otp = $this->stringParam($params, 'otp_code');
        $recoveryCode = $allowRecoveryCode ? $this->stringParam($params, 'recovery_code') : '';
        if ($otp === '' && $recoveryCode === '') {
            $this->response(400, $allowRecoveryCode ? 'otp_code or recovery_code is required' : 'otp_code is required');
        }

        try {
            $this->twofactorservice->verify($schoolId, $otp, false, $allowRecoveryCode, $recoveryCode);
        } catch (InvalidArgumentException $e) {
            $this->response(403, $e->getMessage());
        } catch (DomainException $e) {
            $this->response(409, $e->getMessage());
        }
    }

    private function stringParam(array $params, string $key): string
    {
        return isset($params[$key]) && is_scalar($params[$key]) ? trim((string) $params[$key]) : '';
    }

    private function auditLog(int $schoolId, string $action, string $remarks): void
    {
        try {
            $this->activitylog->save(array(
                'user_id'     => $schoolId,
                'user_type'   => 'admin',
                'module'      => 'TwoFactor',
                'action_type' => $action,
                'record_id'   => null,
                'old_data'    => array(),
                'new_data'    => array(),
                'remarks'     => $remarks,
            ));
        } catch (Throwable $throwable) {
            $this->logApiError('TwoFactor::auditLog', uniqid('2fa_', true), $throwable);
        }
    }
}
