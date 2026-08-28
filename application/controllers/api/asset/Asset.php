<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class Asset extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AssetModel');
        $this->load->model('AssetHistoryModel');
        $this->load->library('AssetService');
        $this->load->library('ImageUploadService');
        $this->load->helper('asset_helper');
    }

    // POST /api/asset/Asset/add
    public function add()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetservice->createAsset($branchID, $user['id'], $user['type'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/asset/Asset/edit
    public function edit()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetservice->updateAsset($branchID, (int) ($params['id'] ?? 0), $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/Asset/detail?id=
    public function detail()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $id = (int) $this->input->get('id');

            $data = $this->AssetModel->detail($branchID, $id);
            if (!$data) {
                $this->response(404, NO_DATA_FOUND, []);
            }
            $this->response(200, 'Asset detail', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/Asset/list?page=1&per_page=10&category_id=&type_id=&location_id=&department_id=&status=&keyword=&from_date=&to_date=
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $filters = $this->collectFilters();

            $totalRows = $this->AssetModel->countSearch($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->AssetModel->search($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Asset list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/Asset/history?id=
    public function history()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $id = (int) $this->input->get('id');

            $data = $this->AssetHistoryModel->listByAsset($branchID, $id);
            $this->response(200, 'Asset history', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/asset/Asset/uploadDocument (multipart/form-data: file, asset_id, document_type)
    public function uploadDocument()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $user = resolveAssetUserContext($jwtData);
            $assetID = (int) $this->input->post('asset_id');

            $folderPath = 'school_' . $branchID . '/assets';
            $uploadResult = $this->imageuploadservice->uploadRequestFile($folderPath);
            if (empty($uploadResult['success'])) {
                $this->response((int) $uploadResult['status_code'], 'Upload failed: ' . $uploadResult['message'], []);
            }

            $result = $this->assetservice->addDocument($branchID, $user['id'], [
                'asset_id' => $assetID,
                'document_type' => $this->input->post('document_type'),
                'file_name' => $uploadResult['filename'],
                'file_url' => $uploadResult['filename'],
            ]);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/Asset/documents?id=
    public function documents()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $id = (int) $this->input->get('id');

            $data = $this->assetservice->listDocuments($branchID, $id);
            $this->response(200, 'Asset documents', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    private function collectFilters(): array
    {
        return [
            'category_id' => $this->input->get('category_id'),
            'type_id' => $this->input->get('type_id'),
            'location_id' => $this->input->get('location_id'),
            'department_id' => $this->input->get('department_id'),
            'status' => $this->input->get('status'),
            'keyword' => $this->input->get('keyword'),
            'from_date' => $this->input->get('from_date'),
            'to_date' => $this->input->get('to_date'),
        ];
    }
}
