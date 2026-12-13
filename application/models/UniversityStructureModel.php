<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Tenant-DB access for UniversityStructureService (uni_org_units,
 * uni_campus_details). The tables come from the tenant migration
 * 20261205_002_uni_org_units; until it has run isAvailable() is false and
 * the API answers 503. Every query is limited to the caller's branch.
 */
class UniversityStructureModel extends CI_Model
{
    private const UNITS = 'uni_org_units';
    private const CAMPUS = 'uni_campus_details';

    public function isAvailable(): bool
    {
        return $this->db->table_exists(self::UNITS) && $this->db->table_exists(self::CAMPUS);
    }

    /** branch.erp_type of the caller's branch ('' when there is no row). */
    public function institutionType(int $branchId): string
    {
        $row = $this->db->select('erp_type')->where('branch_id', $branchId)->limit(1)->get('branch')->row_array();

        return $row ? (string) $row['erp_type'] : '';
    }

    /** All units of the branch with department and head names, parents before children. */
    public function units(int $branchId): array
    {
        return $this->db
            ->select('u.*, d.department_name, CONCAT_WS(\' \', s.name, s.surname) AS head_name', false)
            ->from(self::UNITS . ' u')
            ->join('department d', 'd.id = u.department_id', 'left')
            ->join('staff s', 's.id = u.head_staff_id', 'left')
            ->where('u.fk_branchID', $branchId)
            ->order_by('u.depth', 'ASC')
            ->order_by('u.sort_order', 'ASC')
            ->order_by('u.name', 'ASC')
            ->get()
            ->result_array();
    }

    public function findUnit(int $branchId, int $id): ?array
    {
        $row = $this->db
            ->select('u.*, d.department_name, CONCAT_WS(\' \', s.name, s.surname) AS head_name', false)
            ->from(self::UNITS . ' u')
            ->join('department d', 'd.id = u.department_id', 'left')
            ->join('staff s', 's.id = u.head_staff_id', 'left')
            ->where('u.fk_branchID', $branchId)
            ->where('u.id', $id)
            ->get()
            ->row_array();

        return $row ?: null;
    }

    public function rootCount(int $branchId): int
    {
        return (int) $this->db->where('fk_branchID', $branchId)->where('parent_id IS NULL', null, false)->count_all_results(self::UNITS);
    }

    public function codeTaken(int $branchId, string $code, int $excludeId): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('code', $code)->where('id !=', $excludeId)->count_all_results(self::UNITS) > 0;
    }

    public function departmentInBranch(int $branchId, int $departmentId): bool
    {
        return $this->db->where('id', $departmentId)->where('fk_branchID', $branchId)->count_all_results('department') > 0;
    }

    /** Id of the unit already linked to this department, other than $excludeId. */
    public function departmentLinkedUnit(int $departmentId, int $excludeId): ?int
    {
        $row = $this->db->select('id')->where('department_id', $departmentId)->where('id !=', $excludeId)->limit(1)->get(self::UNITS)->row_array();

        return $row ? (int) $row['id'] : null;
    }

    public function staffInBranch(int $branchId, int $staffId): bool
    {
        return $this->db->where('id', $staffId)->where('fk_branchID', $branchId)->count_all_results('staff') > 0;
    }

    public function childCount(int $id): int
    {
        return (int) $this->db->where('parent_id', $id)->count_all_results(self::UNITS);
    }

    public function activeChildCount(int $id): int
    {
        return (int) $this->db->where('parent_id', $id)->where('status', 'active')->count_all_results(self::UNITS);
    }

    /** @return list<string> distinct unit types directly under $id */
    public function childTypes(int $id): array
    {
        $rows = $this->db->distinct()->select('unit_type')->where('parent_id', $id)->get(self::UNITS)->result_array();

        return array_column($rows, 'unit_type');
    }

    /** Levels below the unit at $path (0 = no children). */
    public function subtreeHeight(int $branchId, string $path, int $depth): int
    {
        $row = $this->db->select_max('depth', 'max_depth')
            ->where('fk_branchID', $branchId)
            ->like('path', $path, 'after')
            ->get(self::UNITS)
            ->row_array();

        return max(0, (int) ($row['max_depth'] ?? $depth) - $depth);
    }

    /**
     * What still points at the unit from the M3 / M4 tables (when installed).
     * Scopes would be removed silently by their CASCADE, so they block too.
     *
     * @return array<string,int>
     */
    public function usage(int $id): array
    {
        $usage = [];
        if ($this->db->table_exists('uni_user_scopes')) {
            $usage['staff_scopes'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_user_scopes');
        }
        if ($this->db->table_exists('uni_workflow_instances')) {
            $usage['approval_documents'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_workflow_instances');
        }
        if ($this->db->table_exists('uni_programmes')) {
            $usage['programmes'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_programmes');
        }
        if ($this->db->table_exists('uni_courses')) {
            $usage['courses'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_courses');
        }
        if ($this->db->table_exists('univexam_centres')) {
            $usage['exam_centres'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('univexam_centres');
        }
        if ($this->db->table_exists('uni_vendor_profiles')) {
            $usage['vendors'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_vendor_profiles');
        }
        foreach (['cost_centres' => 'uni_fin_cost_centres', 'projects' => 'uni_fin_projects', 'ledger_defaults' => 'uni_fin_ledger_defaults', 'posting_rules' => 'uni_fin_posting_rules'] as $what => $table) {
            if ($this->db->table_exists($table)) {
                $usage[$what] = (int) $this->db->where('org_unit_id', $id)->count_all_results($table);
            }
        }
        if ($this->db->table_exists('uni_fin_entry_dimensions')) {
            $usage['tagged_voucher_lines'] = (int) $this->db->group_start()->where('org_unit_id', $id)->or_where('campus_id', $id)->group_end()->count_all_results('uni_fin_entry_dimensions');
        }
        foreach (['budget_allocations' => 'uni_bud_allocations', 'budget_proposals' => 'uni_bud_proposals', 'budget_change_lines' => 'uni_bud_change_lines', 'budget_change_requests' => 'uni_bud_changes', 'requisitions' => 'proc_requisitions', 'stores' => 'uni_inv_stores', 'store_indents' => 'uni_inv_indents', 'stock_documents' => 'uni_inv_documents'] as $what => $table) {
            if ($this->db->table_exists($table)) {
                $usage[$what] = (int) $this->db->where('org_unit_id', $id)->count_all_results($table);
            }
        }
        foreach (['fixed_assets' => 'uni_ast_profiles', 'asset_condemnations' => 'uni_ast_condemnations', 'asset_depreciation_lines' => 'uni_ast_dep_lines'] as $what => $table) {
            if ($this->db->table_exists($table)) {
                $usage[$what] = (int) $this->db->where('org_unit_id', $id)->count_all_results($table);
            }
        }
        if ($this->db->table_exists('uni_ast_movements')) {
            $usage['asset_moves'] = (int) $this->db->group_start()->where('from_org_unit_id', $id)->or_where('to_org_unit_id', $id)->group_end()->count_all_results('uni_ast_movements');
        }
        if ($this->db->table_exists('uni_fac_profiles')) {
            $usage['faculty_profiles'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_fac_profiles');
            $usage['service_book_transfers'] = (int) $this->db->group_start()->where('from_unit_id', $id)->or_where('to_unit_id', $id)->group_end()->count_all_results('uni_fac_service_events');
        }
        if ($this->db->table_exists('uni_rec_sanctioned_posts')) {
            $usage['sanctioned_posts'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_rec_sanctioned_posts');
            $usage['recruitment_requisitions'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_rec_requisitions');
            $usage['recruitment_lines'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_rec_advert_lines');
            $usage['recruitment_rosters'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_rec_rosters');
            $usage['recruitment_adverts'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_rec_adverts');
        }
        if ($this->db->table_exists('uni_rsh_proposals')) {
            $usage['research_proposals'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_rsh_proposals');
            $usage['research_consultancies'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_rsh_consultancies');
            $usage['research_iprs'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_rsh_iprs');
            $usage['research_centres'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_rsh_centres');
        }
        if ($this->db->table_exists('uni_phd_scholars')) {
            $usage['phd_scholars'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_phd_scholars');
            $usage['phd_supervisors'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_phd_supervisors');
            $usage['phd_drcs'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_phd_drcs');
        }
        if ($this->db->table_exists('uni_awd_clearance_sections')) {
            $usage['clearance_sections'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_awd_clearance_sections');
            $usage['clearance_items'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_awd_clearance_items');
        }
        if ($this->db->table_exists('uni_gov_bodies')) {
            $usage['governance_bodies'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_gov_bodies');
            $usage['governance_seats'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_gov_members');
            $usage['governance_items'] = (int) $this->db->where('proposing_unit_id', $id)->count_all_results('uni_gov_items');
            $usage['governance_actions'] = (int) $this->db->where('owner_unit_id', $id)->count_all_results('uni_gov_actions');
        }
        if ($this->db->table_exists('uni_case_type_bodies')) {
            $usage['case_routes'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_case_type_bodies');
            $usage['case_respondents'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_case_parties');
        }
        if ($this->db->table_exists('uni_legal_cases')) {
            $usage['legal_cases'] = (int) $this->db->where('org_unit_id', $id)->count_all_results('uni_legal_cases');
        }

        return $usage;
    }

    /** Inserts the unit, then stores its path (parent path + own id). */
    public function insertUnit(array $row, string $parentPath): int
    {
        $row['path'] = '';
        $this->db->insert(self::UNITS, $row);
        $id = (int) $this->db->insert_id();
        $this->db->where('id', $id)->update(self::UNITS, ['path' => $parentPath . $id . '/']);

        return $id;
    }

    public function updateUnit(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::UNITS, $row);
    }

    /** Rewrites path and depth of the unit at $oldPath and everything below it. */
    public function moveSubtree(int $branchId, string $oldPath, string $newPath, int $depthDelta): void
    {
        $this->db
            ->set('path', 'CONCAT(' . $this->db->escape($newPath) . ', SUBSTRING(path, ' . (strlen($oldPath) + 1) . '))', false)
            ->set('depth', 'depth + (' . (int) $depthDelta . ')', false)
            ->where('fk_branchID', $branchId)
            ->like('path', $oldPath, 'after')
            ->update(self::UNITS);
    }

    public function deleteUnit(int $id): void
    {
        $this->db->where('id', $id)->delete(self::UNITS);
    }

    public function campus(int $id): ?array
    {
        $row = $this->db->where('org_unit_id', $id)->get(self::CAMPUS)->row_array();

        return $row ?: null;
    }

    public function saveCampus(int $id, array $row): void
    {
        if ($this->campus($id) === null) {
            $this->db->insert(self::CAMPUS, $row + ['org_unit_id' => $id]);

            return;
        }
        $this->db->where('org_unit_id', $id)->update(self::CAMPUS, $row);
    }

    /** Only one main campus per university. */
    public function clearMainCampus(int $branchId, int $exceptId): void
    {
        $this->db->query(
            'UPDATE ' . self::CAMPUS . ' c JOIN ' . self::UNITS . ' u ON u.id = c.org_unit_id
             SET c.is_main_campus = 0 WHERE u.fk_branchID = ? AND c.org_unit_id != ? AND c.is_main_campus = 1',
            [$branchId, $exceptId]
        );
    }

    /** ERP departments of the branch with the unit linked to each. */
    public function departments(int $branchId): array
    {
        return $this->db
            ->select('d.id, d.department_name, d.is_active, u.id AS org_unit_id, u.name AS org_unit_name')
            ->from('department d')
            ->join(self::UNITS . ' u', 'u.department_id = d.id', 'left')
            ->where('d.fk_branchID', $branchId)
            ->order_by('d.department_name', 'ASC')
            ->get()
            ->result_array();
    }

    /**
     * Runs $work in a transaction; rolls back and rethrows on any error.
     *
     * @return mixed what $work returns
     */
    public function transaction(callable $work)
    {
        $this->db->trans_begin();
        try {
            $result = $work();
            if ($this->db->trans_status() === false) {
                throw new RuntimeException('Database error while saving the organisation structure.');
            }
            $this->db->trans_commit();

            return $result;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
    }
}
