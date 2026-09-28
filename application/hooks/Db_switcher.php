<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class Db_switcher {

    public function initialize() {
        $CI =& get_instance();
        $CI->load->helper('jwt_auth');

        $authorizationHeader = jwt_get_authorization_header();
        // Basic auth is never a JWT - it's how server-to-server webhooks
        // (e.g. HDFC SmartGateway -> PaymentWebhook::hdfcwebhook()) authenticate,
        // and those endpoints resolve their own tenant DB.
        if ($authorizationHeader === null || stripos(trim($authorizationHeader), 'Basic ') === 0) {
            return;
        }

        try {
            $decoded = jwt_validate_token($authorizationHeader, array('branchID'));
            $branchID = $this->normalizeBranchId($decoded['branchID']);
            $schemaName = isset($decoded['schema_name']) ? trim((string) $decoded['schema_name']) : '';

            if ($branchID === null) {
                throw new UnexpectedValueException('Invalid branch identifier in token');
            }

            if ($schemaName === '' || !$this->isValidSchemaName($schemaName)) {
                throw new UnexpectedValueException('Tenant schema missing from token');
            }

            $CI->load->library('TenantDbSwitcher');
            $CI->tenantdbswitcher->activate($CI, $schemaName);
            $this->markTenantConnectionActive();
        } catch (Exception $e) {
            log_message('error', 'Db_switcher error: ' . $e->getMessage());
            $this->respondUnauthorized($CI, $e->getMessage());
        }
    }

    private function normalizeBranchId($branchID)
    {
        if (!is_numeric($branchID)) {
            return null;
        }

        $branchID = (int) $branchID;
        return $branchID > 0 ? $branchID : null;
    }

    private function isValidSchemaName($schemaName)
    {
        return is_string($schemaName) && $schemaName !== '' && preg_match('/^[a-zA-Z0-9_\-]+$/', $schemaName);
    }

    private function markTenantConnectionActive()
    {
        if (!defined('TENANT_DB_ACTIVE')) {
            define('TENANT_DB_ACTIVE', true);
        }
    }

    private function respondUnauthorized($CI, $message)
    {
        if (!$this->isApiRequest($CI)) {
            show_error('Unauthorized: ' . $message, 401);
        }

        $CI->output
            ->set_status_header(401)
            ->set_content_type('application/json')
            ->set_output(json_encode(array(
                'status' => 401,
                'message' => 'Unauthorized',
                'error' => $message
            )));

        exit;
    }

    private function isApiRequest($CI)
    {
        $segment = method_exists($CI->uri, 'segment') ? $CI->uri->segment(1) : '';
        return strtolower((string) $segment) === 'api';
    }
}
