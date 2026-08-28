<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function nextCodeSequence(int $branchID): int
    {
        $this->db->select("MAX(CAST(SUBSTRING(asset_code, 5) AS UNSIGNED)) as max_num");
        $this->db->from('assets');
        $this->db->where('fk_branchID', $branchID);
        $this->db->like('asset_code', 'AST-', 'after');
        $row = $this->db->get()->row_array();
        return (int) ($row['max_num'] ?? 0) + 1;
    }

    public function codeExists(int $branchID, string $code): bool
    {
        $this->db->select('id');
        $this->db->from('assets');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('asset_code', $code);
        return $this->db->get()->num_rows() > 0;
    }

    public function serialNumberExists(int $branchID, string $serialNumber, ?int $excludeID = null): bool
    {
        $this->db->select('id');
        $this->db->from('assets');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('serial_number', $serialNumber);
        if ($excludeID !== null) {
            $this->db->where('id !=', $excludeID);
        }
        return $this->db->get()->num_rows() > 0;
    }

    public function getStatus(int $branchID, int $assetID): ?string
    {
        $this->db->select('status');
        $this->db->from('assets');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('id', $assetID);
        $row = $this->db->get()->row_array();
        return $row['status'] ?? null;
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage)
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('assets.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, array $filters): int
    {
        $this->applyFilters($branchID, $filters);
        return $this->db->get()->num_rows();
    }

    public function detail(int $branchID, int $assetID): ?array
    {
        $this->applyFilters($branchID, []);
        $this->db->where('assets.id', $assetID);
        $row = $this->db->get()->row_array();
        return $row ?: null;
    }

    private function applyFilters(int $branchID, array $filters): void
    {
        $this->db->select(
            'assets.*, asset_categories.name as category_name, asset_types.name as type_name, ' .
            'asset_locations.name as location_name'
        );
        $this->db->from('assets');
        $this->db->join('asset_categories', 'asset_categories.id = assets.asset_category_id', 'left');
        $this->db->join('asset_types', 'asset_types.id = assets.asset_type_id', 'left');
        $this->db->join('asset_locations', 'asset_locations.id = assets.location_id', 'left');
        $this->db->where('assets.fk_branchID', $branchID);

        if (!empty($filters['category_id'])) {
            $this->db->where('assets.asset_category_id', (int) $filters['category_id']);
        }
        if (!empty($filters['type_id'])) {
            $this->db->where('assets.asset_type_id', (int) $filters['type_id']);
        }
        if (!empty($filters['location_id'])) {
            $this->db->where('assets.location_id', (int) $filters['location_id']);
        }
        if (!empty($filters['department_id'])) {
            $this->db->where('assets.department_id', (int) $filters['department_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('assets.status', $filters['status']);
        }
        if (!empty($filters['from_date'])) {
            $this->db->where('assets.purchase_date >=', $filters['from_date']);
        }
        if (!empty($filters['to_date'])) {
            $this->db->where('assets.purchase_date <=', $filters['to_date']);
        }
        if (!empty($filters['keyword'])) {
            $keyword = $filters['keyword'];
            $this->db->group_start();
            $this->db->like('assets.asset_name', $keyword);
            $this->db->or_like('assets.asset_code', $keyword);
            $this->db->or_like('assets.serial_number', $keyword);
            $this->db->group_end();
        }
    }

    public function dashboardCounts(int $branchID): array
    {
        $this->db->select('status, COUNT(*) as total');
        $this->db->from('assets');
        $this->db->where('fk_branchID', $branchID);
        $this->db->group_by('status');
        $rows = $this->db->get()->result_array();

        $counts = [
            'available' => 0, 'allocated' => 0, 'under_maintenance' => 0,
            'disposed' => 0, 'missing' => 0, 'damaged' => 0,
        ];
        foreach ($rows as $row) {
            $counts[$row['status']] = (int) $row['total'];
        }

        $this->db->select('COALESCE(SUM(purchase_price),0) as total_purchase_value, COALESCE(SUM(current_value),0) as total_current_value');
        $this->db->from('assets');
        $this->db->where('fk_branchID', $branchID);
        $valueRow = $this->db->get()->row_array();

        $totalAssets = array_sum($counts);

        return [
            'total_assets' => $totalAssets,
            'active_assets' => $totalAssets - $counts['disposed'],
            'allocated_assets' => $counts['allocated'],
            'available_assets' => $counts['available'],
            'under_maintenance_assets' => $counts['under_maintenance'],
            'missing_assets' => $counts['missing'],
            'damaged_assets' => $counts['damaged'],
            'disposed_assets' => $counts['disposed'],
            'total_purchase_value' => (float) $valueRow['total_purchase_value'],
            'current_asset_value' => (float) $valueRow['total_current_value'],
        ];
    }

    public function currentMonthDepreciation(int $branchID): float
    {
        $this->db->select('COALESCE(SUM(depreciation_amount),0) as total');
        $this->db->from('asset_depreciation');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('MONTH(depreciation_date)', date('n'));
        $this->db->where('YEAR(depreciation_date)', date('Y'));
        $row = $this->db->get()->row_array();
        return (float) $row['total'];
    }
}
