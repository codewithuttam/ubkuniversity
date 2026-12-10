<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Tenant-DB access for UniversityScopeService (uni_positions,
 * uni_user_scopes; tenant migration 20261205_003_uni_user_scopes).
 * Every scope query is limited to the caller's branch.
 */
class UniversityScopeModel extends CI_Model
{
    private const POSITIONS = 'uni_positions';
    private const SCOPES = 'uni_user_scopes';
    private const UNITS = 'uni_org_units';

    public function isAvailable(): bool
    {
        return $this->db->table_exists(self::POSITIONS) && $this->db->table_exists(self::SCOPES) && $this->db->table_exists(self::UNITS);
    }

    public function institutionType(int $branchId): string
    {
        $row = $this->db->select('erp_type')->where('branch_id', $branchId)->limit(1)->get('branch')->row_array();

        return $row ? (string) $row['erp_type'] : '';
    }

    // ------------------------------------------------------------ positions

    public function positions(): array
    {
        return $this->db->order_by('sort_order', 'ASC')->order_by('name', 'ASC')->get(self::POSITIONS)->result_array();
    }

    public function findPosition(string $code): ?array
    {
        $row = $this->db->where('code', $code)->get(self::POSITIONS)->row_array();

        return $row ?: null;
    }

    public function insertPosition(array $row): void
    {
        $this->db->insert(self::POSITIONS, $row);
    }

    public function updatePosition(string $code, array $row): void
    {
        $this->db->where('code', $code)->update(self::POSITIONS, $row);
    }

    public function positionInUse(string $code): bool
    {
        return $this->db->where('position_code', $code)->where('status', 'active')->count_all_results(self::SCOPES) > 0;
    }

    // --------------------------------------------------------------- scopes

    private function scopeQuery(): void
    {
        $this->db->select('sc.*, CONCAT_WS(\' \', s.name, s.surname) AS staff_name, u.code AS org_unit_code, u.name AS org_unit_name, p.name AS position_name', false)
            ->from(self::SCOPES . ' sc')
            ->join('staff s', 's.id = sc.staff_id', 'left')
            ->join(self::UNITS . ' u', 'u.id = sc.org_unit_id', 'left')
            ->join(self::POSITIONS . ' p', 'p.code = sc.position_code', 'left');
    }

    public function scopes(int $branchId, array $filters): array
    {
        $this->scopeQuery();
        $this->db->where('sc.fk_branchID', $branchId);
        foreach (['org_unit_id', 'staff_id', 'position_code'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('sc.' . $key, $filters[$key]);
            }
        }
        if (($filters['status'] ?? 'active') !== 'all') {
            $this->db->where('sc.status', $filters['status'] ?? 'active');
        }

        return $this->db->order_by('u.path', 'ASC')->order_by('p.sort_order', 'ASC')->get()->result_array();
    }

    public function findScope(int $branchId, int $id): ?array
    {
        $this->scopeQuery();
        $row = $this->db->where('sc.fk_branchID', $branchId)->where('sc.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function scopeExists(int $staffId, int $unitId, string $code): bool
    {
        return $this->db->where(['staff_id' => $staffId, 'org_unit_id' => $unitId, 'position_code' => $code])->count_all_results(self::SCOPES) > 0;
    }

    public function insertScope(array $row): int
    {
        $this->db->insert(self::SCOPES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateScope(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::SCOPES, $row);
    }

    public function clearPrimary(int $branchId, int $staffId): void
    {
        $this->db->where('fk_branchID', $branchId)->where('staff_id', $staffId)->update(self::SCOPES, ['is_primary' => 0]);
    }

    public function staffActive(int $branchId, int $staffId): bool
    {
        return $this->db->where('id', $staffId)->where('fk_branchID', $branchId)->where('status', 'Active')->count_all_results('staff') > 0;
    }

    public function findUnit(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, path, status')->where('fk_branchID', $branchId)->where('id', $id)->get(self::UNITS)->row_array();

        return $row ?: null;
    }

    /** Active scopes of the staff member on $today, with the unit path. */
    public function activeScopesOfStaff(int $branchId, int $staffId, string $today): array
    {
        return $this->db->select('sc.org_unit_id, sc.include_descendants, u.path')
            ->from(self::SCOPES . ' sc')
            ->join(self::UNITS . ' u', 'u.id = sc.org_unit_id', 'inner')
            ->where('sc.fk_branchID', $branchId)
            ->where('sc.staff_id', $staffId)
            ->where('sc.status', 'active')
            ->group_start()->where('sc.valid_from IS NULL', null, false)->or_where('sc.valid_from <=', $today)->group_end()
            ->group_start()->where('sc.valid_to IS NULL', null, false)->or_where('sc.valid_to >=', $today)->group_end()
            ->get()->result_array();
    }

    /** @param list<string> $paths */
    public function unitIdsUnderPaths(int $branchId, array $paths): array
    {
        $this->db->select('id')->from(self::UNITS)->where('fk_branchID', $branchId)->group_start();
        foreach ($paths as $path) {
            $this->db->or_like('path', $path, 'after');
        }
        $this->db->group_end();

        return array_map('intval', array_column($this->db->get()->result_array(), 'id'));
    }

    /**
     * Active staff holding $code at exactly $unitId on $today. When
     * $mustCoverDescendants the scope must have include_descendants = 1
     * (the holder sits on an ancestor of the document's unit).
     *
     * @return list<int>
     */
    public function holders(int $unitId, string $code, string $today, bool $mustCoverDescendants): array
    {
        $this->db->select('sc.staff_id')
            ->from(self::SCOPES . ' sc')
            ->join('staff s', 's.id = sc.staff_id', 'inner')
            ->where('sc.org_unit_id', $unitId)
            ->where('sc.position_code', $code)
            ->where('sc.status', 'active')
            ->where('s.status', 'Active')
            ->group_start()->where('sc.valid_from IS NULL', null, false)->or_where('sc.valid_from <=', $today)->group_end()
            ->group_start()->where('sc.valid_to IS NULL', null, false)->or_where('sc.valid_to >=', $today)->group_end();
        if ($mustCoverDescendants) {
            $this->db->where('sc.include_descendants', 1);
        }

        return array_map('intval', array_column($this->db->get()->result_array(), 'staff_id'));
    }

    /** @return mixed what $work returns */
    public function transaction(callable $work)
    {
        $this->db->trans_begin();
        try {
            $result = $work();
            if ($this->db->trans_status() === false) {
                throw new RuntimeException('Database error while saving scopes.');
            }
            $this->db->trans_commit();

            return $result;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
    }
}
