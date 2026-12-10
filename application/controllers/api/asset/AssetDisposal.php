<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetDisposal extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AssetDisposalModel');
        $this->load->library('AssetDisposalService');
        $this->load->helper('asset_helper');
    }

    // POST /api/asset/AssetDisposal/dispose
    public function dispose()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $this->load->helper('university_usage');
            if (university_assets_live($this->db, (int) $branchID)) {
                $this->response(409, 'University fixed assets are live: assets are disposed through condemnation and api/university/asset-disposals.');
                return;
            }
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetdisposalservice->dispose($branchID, $user['id'], $user['type'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetDisposal/list?page=1&per_page=10
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);

            $totalRows = $this->AssetDisposalModel->countAll($branchID);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->AssetDisposalModel->report($branchID, $offset, $perPage);
            $this->response(200, 'Disposal list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
