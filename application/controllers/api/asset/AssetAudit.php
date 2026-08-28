<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetAudit extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AssetAuditModel');
        $this->load->library('AssetAuditService');
        $this->load->helper('asset_helper');
    }

    // POST /api/asset/AssetAudit/start
    public function start()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetauditservice->startAudit($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/asset/AssetAudit/recordItem
    public function recordItem()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetauditservice->recordItem($branchID, $user['id'], $user['type'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/asset/AssetAudit/complete
    public function complete()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetauditservice->completeAudit($branchID, (int) ($params['id'] ?? 0), $user['id']);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetAudit/items?audit_id=
    public function items()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $auditID = (int) $this->input->get('audit_id');

            $data = $this->AssetAuditModel->itemsForAudit($branchID, $auditID);
            $this->response(200, 'Audit items', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetAudit/list?page=1&per_page=10
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);

            $totalRows = $this->AssetAuditModel->countAll($branchID);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->AssetAuditModel->search($branchID, $offset, $perPage);
            $this->response(200, 'Audit list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
