<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetReport extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AssetModel');
        $this->load->model('AssetReportModel');
        $this->load->model('AssetAllocationModel');
        $this->load->model('AssetMaintenanceModel');
        $this->load->model('AssetDepreciationModel');
        $this->load->model('AssetDisposalModel');
        $this->load->helper('asset_helper');
    }

    // GET /api/asset/AssetReport/dashboard
    public function dashboard()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);

            $counts = $this->AssetModel->dashboardCounts($branchID);
            $counts['current_month_depreciation'] = $this->AssetModel->currentMonthDepreciation($branchID);

            $this->response(200, 'Asset dashboard', $counts);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetReport/register?page=1&per_page=10&category_id=&status=&from_date=&to_date=
    public function register()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            [$page, $perPage, $offset] = $this->pagingParams();
            $filters = [
                'category_id' => $this->input->get('category_id'),
                'status' => $this->input->get('status'),
                'from_date' => $this->input->get('from_date'),
                'to_date' => $this->input->get('to_date'),
            ];

            $total = $this->AssetReportModel->countAssetRegister($branchID, $filters);
            $data = $total > 0 ? $this->AssetReportModel->assetRegister($branchID, $filters, $offset, $perPage) : [];
            $this->respondReport('Asset register report', $data, $page, $perPage, $total);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetReport/allocation?page=1&per_page=10&asset_id=&status=&from_date=&to_date=
    public function allocation()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            [$page, $perPage, $offset] = $this->pagingParams();
            $filters = [
                'asset_id' => $this->input->get('asset_id'),
                'status' => $this->input->get('status'),
                'from_date' => $this->input->get('from_date'),
                'to_date' => $this->input->get('to_date'),
            ];

            $total = $this->AssetAllocationModel->countReport($branchID, $filters);
            $data = $total > 0 ? $this->AssetAllocationModel->report($branchID, $filters, $offset, $perPage) : [];
            $this->respondReport('Asset allocation report', $data, $page, $perPage, $total);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetReport/maintenance?page=1&per_page=10&asset_id=&status=
    public function maintenance()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            [$page, $perPage, $offset] = $this->pagingParams();
            $filters = [
                'asset_id' => $this->input->get('asset_id'),
                'status' => $this->input->get('status'),
            ];

            $total = $this->AssetMaintenanceModel->countReport($branchID, $filters);
            $data = $total > 0 ? $this->AssetMaintenanceModel->report($branchID, $filters, $offset, $perPage) : [];
            $this->respondReport('Asset maintenance report', $data, $page, $perPage, $total);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetReport/depreciation?page=1&per_page=10&asset_id=&financial_year_id=
    public function depreciation()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            [$page, $perPage, $offset] = $this->pagingParams();
            $filters = [
                'asset_id' => $this->input->get('asset_id'),
                'financial_year_id' => $this->input->get('financial_year_id'),
            ];

            $total = $this->AssetDepreciationModel->countReport($branchID, $filters);
            $data = $total > 0 ? $this->AssetDepreciationModel->report($branchID, $filters, $offset, $perPage) : [];
            $this->respondReport('Asset depreciation report', $data, $page, $perPage, $total);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetReport/audit?page=1&per_page=10&audit_id=&audit_status=
    public function audit()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            [$page, $perPage, $offset] = $this->pagingParams();
            $filters = [
                'audit_id' => $this->input->get('audit_id'),
                'audit_status' => $this->input->get('audit_status'),
            ];

            $total = $this->AssetReportModel->countAuditReport($branchID, $filters);
            $data = $total > 0 ? $this->AssetReportModel->auditReport($branchID, $filters, $offset, $perPage) : [];
            $this->respondReport('Asset audit report', $data, $page, $perPage, $total);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/asset/AssetReport/disposal?page=1&per_page=10
    public function disposal()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveAssetBranchID($jwtData);
            [$page, $perPage, $offset] = $this->pagingParams();

            $total = $this->AssetDisposalModel->countAll($branchID);
            $data = $total > 0 ? $this->AssetDisposalModel->report($branchID, $offset, $perPage) : [];
            $this->respondReport('Asset disposal report', $data, $page, $perPage, $total);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    private function pagingParams(): array
    {
        $page = (int) ($this->input->get('page') ?: 1);
        $perPage = (int) ($this->input->get('per_page') ?: 10);
        $offset = ($page - 1) * $perPage;
        return [$page, $perPage, $offset];
    }

    private function respondReport(string $message, array $data, int $page, int $perPage, int $total): void
    {
        $this->response(200, $message, [
            'data' => $data,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $total > 0 ? (int) ceil($total / $perPage) : 1,
                'total_rows' => $total,
            ],
        ]);
    }
}
