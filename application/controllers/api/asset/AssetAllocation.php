<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetAllocation extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AssetAllocationModel');
        $this->load->model('AssetTransferModel');
        $this->load->library('AssetAllocationService');
        $this->load->library('AssetTransferService');
        $this->load->helper('asset_helper');
    }

    // POST /api/asset/AssetAllocation/allocate
    public function allocate()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetallocationservice->allocate($branchID, $user['id'], $user['type'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/asset/AssetAllocation/reallocate
    public function reallocate()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetallocationservice->reallocate($branchID, $user['id'], $user['type'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/asset/AssetAllocation/return
    public function returnAsset()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assetallocationservice->returnAsset($branchID, $user['id'], $user['type'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/asset/AssetAllocation/transfer
    public function transfer()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $user = resolveAssetUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->assettransferservice->transfer($branchID, $user['id'], $user['type'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetAllocation/history?asset_id=
    public function history()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $assetID = (int) $this->input->get('asset_id');

            $data = $this->AssetAllocationModel->historyForAsset($branchID, $assetID);
            $this->response(200, 'Allocation history', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetAllocation/transferHistory?asset_id=
    public function transferHistory()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            $assetID = (int) $this->input->get('asset_id');

            $data = $this->AssetTransferModel->historyForAsset($branchID, $assetID);
            $this->response(200, 'Transfer history', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
