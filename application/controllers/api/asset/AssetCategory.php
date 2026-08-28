<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetCategory extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AssetCategoryModel');
        $this->load->library('AssetService');
        $this->load->helper('asset_helper');
    }

    // POST /api/asset/AssetCategory/add
    public function add()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetservice->createCategory($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/asset/AssetCategory/edit
    public function edit()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $params = $this->getJsonBody();
            $id = (int) ($params['id'] ?? 0);

            $result = $this->assetservice->updateCategory($branchID, $id, $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/asset/AssetCategory/status
    public function status()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetservice->toggleCategoryStatus($branchID, (int) ($params['id'] ?? 0), (string) ($params['status'] ?? ''));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // DELETE /api/asset/AssetCategory/delete/:id
    public function delete(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);

            $result = $this->assetservice->deleteCategory($branchID, $id);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetCategory/list?page=1&per_page=10&keyword=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $keyword = (string) ($this->input->get('keyword') ?: '');

            $totalRows = $this->AssetCategoryModel->countSearch($branchID, $keyword);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->AssetCategoryModel->search($branchID, $keyword, $offset, $perPage);
            $this->response(200, 'Category list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetCategory/dropdown
    public function dropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $this->load->model('CommonModel');
            $data = $this->CommonModel->getdropdown('asset_categories', $branchID, 'id', 'name');
            $this->response(200, 'Category dropdown', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
