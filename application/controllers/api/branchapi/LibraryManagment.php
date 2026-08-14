<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require_once APPPATH . '/libraries/CreatorJwt.php';

class LibraryManagment extends MY_Controller
{
     public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('CommonModel');
        $this->load->model('LibraryModel');
        $this->load->model('StudentModel');
        $this->load->model('LibraryManagmentModel');
    }

    /**
     * Insert-or-update the tenant's library settings. One settings row is
     * kept per branch (library_settings.fk_branch_id) - a second call with
     * the same branch updates that row instead of creating a duplicate.
     */
    public function getLibrarySettings()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $result = $this->CommonModel->fetch_all('library_settings');
            $this->response(200, 'library settings', $result);
        } catch (Exception $e) {
            $this->response(400, 'Profile picture upload failed: ' . $e->getMessage(), $result['filename']);
        }
    }
    public function saveLibrarySettings()
    {
        $post_data = $this->validateRequest('POST');
        $params = (array) ($post_data['arg'] ?? []);
        if (empty($params)) {
            return;
        }

        $validationError = $this->validateLibrarySettingsPayload($params);
        if ($validationError !== null) {
            $this->response(400, $validationError, []);
        }

        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['branchID'] ?? 0);
        $userID = (int) ($jwtData['ID'] ?? 0);

        if ($branchID <= 0) {
            $this->response(401, 'Unauthorized', []);
            return;
        }

        $settings = [
            'fk_branch_id' => $branchID,
            'maximum_renewal' => (int) $params['maximum_renewal'],
            'allow_renewal_with_fine' => $this->normalizeBooleanFlag($params['allow_renewal_with_fine']),
            'allow_renewal_if_reserved' => $this->normalizeBooleanFlag($params['allow_renewal_if_reserved']),
            'renewal_duration' => (int) $params['renewal_duration'],
            'created_by' => $userID,
        ];

        try {
            $result = $this->LibraryManagmentModel->saveLibrarySettings($settings);
        } catch (Throwable $throwable) {
            $this->logApiError('LibraryManagment::saveLibrarySettings', uniqid('lib_settings_', true), $throwable);
            $this->response(500, PLEASE_TRY_AGAIN, []);
            return;
        }

        if (!$result['status']) {
            $this->response(500, PLEASE_TRY_AGAIN, []);
        }

        $message = $result['action'] === 'update'
            ? 'Library settings updated Successfully'
            : 'Library settings added Successfully';

        unset($settings['fk_branch_id'], $settings['created_by']);

        $this->response(200, $message, array_merge(
            ['id' => $result['id'], 'action' => $result['action']],
            $settings
        ));
    }

    /**
     * @param array<string,mixed> $params
     */
    private function validateLibrarySettingsPayload(array $params): ?string
    {
        $requiredFields = [
            'maximum_renewal',
            'allow_renewal_with_fine',
            'allow_renewal_if_reserved',
            'renewal_duration',
        ];

        foreach ($requiredFields as $field) {
            if (!array_key_exists($field, $params) || $params[$field] === '' || $params[$field] === null) {
                return REQUIRED_FIELD;
            }
        }

        if (filter_var($params['maximum_renewal'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) {
            return 'maximum_renewal must be a non-negative integer';
        }

        if (filter_var($params['renewal_duration'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            return 'renewal_duration must be a positive integer';
        }

        if ($this->normalizeBooleanFlag($params['allow_renewal_with_fine']) === null) {
            return 'allow_renewal_with_fine must be a boolean value';
        }

        if ($this->normalizeBooleanFlag($params['allow_renewal_if_reserved']) === null) {
            return 'allow_renewal_if_reserved must be a boolean value';
        }

        return null;
    }

    /**
     * Accepts the application's common boolean representations
     * (1/0, true/false, "yes"/"no") and normalizes them to 1/0.
     *
     * @param mixed $value
     */
    private function normalizeBooleanFlag($value): ?int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        if (is_int($value) && in_array($value, [0, 1], true)) {
            return $value;
        }

        if (is_string($value)) {
            $normalized = strtolower(trim($value));

            if (in_array($normalized, ['1', 'yes', 'true'], true)) {
                return 1;
            }

            if (in_array($normalized, ['0', 'no', 'false'], true)) {
                return 0;
            }
        }

        return null;
    }
}