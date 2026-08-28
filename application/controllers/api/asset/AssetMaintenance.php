<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetMaintenance extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AssetMaintenanceModel');
        $this->load->library('AssetMaintenanceService');
        $this->load->helper('asset_helper');
    }

    // POST /api/asset/AssetMaintenance/add
    public function add()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetmaintenanceservice->create($branchID, $user['id'], $user['type'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/asset/AssetMaintenance/complete
    public function complete()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetmaintenanceservice->complete($branchID, $user['id'], $user['type'], (int) ($params['id'] ?? 0), $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetMaintenance/list?page=1&per_page=10&asset_id=&status=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $filters = [
                'asset_id' => $this->input->get('asset_id'),
                'status' => $this->input->get('status'),
            ];

            $totalRows = $this->AssetMaintenanceModel->countReport($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->AssetMaintenanceModel->report($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Maintenance list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
