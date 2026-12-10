<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetPurchase extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AssetPurchaseModel');
        $this->load->library('AssetPurchaseService');
        $this->load->helper('asset_helper');
    }

    // POST /api/asset/AssetPurchase/add
    public function add()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $this->load->helper('university_usage');
            if (university_assets_live($this->db, (int) $branchID)) {
                $this->response(409, 'University fixed assets are live: capital goods come in through purchase orders and goods receipts (asset queue), not asset purchases.');
                return;
            }
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetpurchaseservice->createPurchase($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/asset/AssetPurchase/registerAssets
    public function registerAssets()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $this->load->helper('university_usage');
            if (university_assets_live($this->db, (int) $branchID)) {
                $this->response(409, 'University fixed assets are live: capital goods come in through purchase orders and goods receipts (asset queue), not asset purchases.');
                return;
            }
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetpurchaseservice->registerAssetsFromItem(
                $branchID,
                $user['id'],
                $user['type'],
                (int) ($params['item_id'] ?? 0),
                (int) ($params['quantity'] ?? 0),
                $params['asset_defaults'] ?? []
            );
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetPurchase/items?purchase_id=
    public function items()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $purchaseID = (int) $this->input->get('purchase_id');

            $data = $this->AssetPurchaseModel->itemsForPurchase($branchID, $purchaseID);
            $this->response(200, 'Purchase items', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetPurchase/list?page=1&per_page=10
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);

            $totalRows = $this->AssetPurchaseModel->countAll($branchID);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->AssetPurchaseModel->search($branchID, $offset, $perPage);
            $this->response(200, 'Purchase list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
