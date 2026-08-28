<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetType extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AssetTypeModel');
        $this->load->library('AssetService');
        $this->load->helper('asset_helper');
    }

    // POST /api/asset/AssetType/add
    public function add()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetservice->createType($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/asset/AssetType/edit
    public function edit()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetservice->updateType($branchID, (int) ($params['id'] ?? 0), $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/asset/AssetType/status
    public function status()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetservice->toggleTypeStatus($branchID, (int) ($params['id'] ?? 0), (string) ($params['status'] ?? ''));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // DELETE /api/asset/AssetType/delete/:id
    public function delete(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);

            $result = $this->assetservice->deleteType($branchID, $id);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetType/list?page=1&per_page=10&category_id=&keyword=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $categoryID = $this->input->get('category_id') ? (int) $this->input->get('category_id') : null;
            $keyword = (string) ($this->input->get('keyword') ?: '');

            $totalRows = $this->AssetTypeModel->countSearch($branchID, $categoryID, $keyword);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->AssetTypeModel->search($branchID, $categoryID, $keyword, $offset, $perPage);
            $this->response(200, 'Asset type list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetType/dropdown?category_id=
    public function dropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $categoryID = (int) $this->input->get('category_id');
            if ($categoryID <= 0) {
                $this->response(400, REQUIRED_FIELD, []);
            }
            $data = $this->AssetTypeModel->listByCategory($branchID, $categoryID);
            $this->response(200, 'Asset type dropdown', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
