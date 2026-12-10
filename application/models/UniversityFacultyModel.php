<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Tenant-DB access for university faculty career (module U11a; tenant
 * migration 20261210_022). The legacy staff tables are read here; once U11
 * is live, an applied pay change is the only writer of
 * staff_payroll.basic_pay, staff.payscale and staff.designation for staff
 * with a profile (U11-Q3). uni_fac_service_events is append-only (triggers).
 */
class UniversityFacultyModel extends CI_Model
{
    public const SETTINGS = 'uni_fac_settings';
    public const LEVELS = 'uni_fac_pay_levels';
    public const CELLS = 'uni_fac_pay_cells';
    public const DA = 'uni_fac_da_rates';
    public const DESIGNATION_MAP = 'uni_fac_designation_map';
    public const PROFILES = 'uni_fac_profiles';
    public const DOCUMENTS = 'uni_fac_documents';
    public const QUALIFICATIONS = 'uni_fac_qualifications';
    public const NOMINEES = 'uni_fac_nominees';
    public const RUNS = 'uni_fac_increment_runs';
    public const CAS_RULES = 'uni_fac_cas_rules';
    public const CAS_APPLICATIONS = 'uni_fac_cas_applications';
    public const CAS_PANEL = 'uni_fac_cas_panel';
    public const PAY_CHANGES = 'uni_fac_pay_changes';
    public const LEAVES = 'uni_fac_special_leaves';
    public const OUTPUTS = 'uni_research_outputs';
    public const AUTHORS = 'uni_research_output_authors';
    public const FORMS = 'uni_fac_appraisal_forms';
    public const ITEMS = 'uni_fac_appraisal_items';
    public const APPRAISALS = 'uni_fac_appraisals';
    public const SCORES = 'uni_fac_appraisal_scores';
    public const EVENTS = 'uni_fac_service_events';

    private const ALL = [self::SETTINGS, self::LEVELS, self::CELLS, self::DA, self::DESIGNATION_MAP, self::PROFILES, self::DOCUMENTS, self::QUALIFICATIONS, self::NOMINEES,
        self::RUNS, self::CAS_RULES, self::CAS_APPLICATIONS, self::CAS_PANEL, self::PAY_CHANGES, self::LEAVES, self::OUTPUTS, self::AUTHORS, self::FORMS, self::ITEMS,
        self::APPRAISALS, self::SCORES, self::EVENTS];

    public function isAvailable(): bool
    {
        foreach (array_merge(self::ALL, ['staff', 'staff_designation', 'staff_payroll', 'uni_org_units', 'uni_workflow_instances', 'uni_user_scopes']) as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    public function institutionType(int $branchId): string
    {
        $row = $this->db->select('erp_type')->where('branch_id', $branchId)->limit(1)->get('branch')->row_array();

        return $row ? (string) $row['erp_type'] : '';
    }

    public function holdsPosition(int $branchId, int $staffId, string $code, string $today): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('staff_id', $staffId)->where('position_code', $code)->where('status', 'active')
            ->group_start()->where('valid_from IS NULL', null, false)->or_where('valid_from <=', $today)->group_end()
            ->group_start()->where('valid_to IS NULL', null, false)->or_where('valid_to >=', $today)->group_end()
            ->count_all_results('uni_user_scopes') > 0;
    }

    public function transaction(callable $work)
    {
        $this->db->trans_begin();
        try {
            $result = $work();
            if ($this->db->trans_status() === false) {
                throw new RuntimeException('Database error while saving faculty career data.');
            }
            $this->db->trans_commit();

            return $result;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
    }

    public function lastApprover(int $instanceId): ?array
    {
        $row = $this->db->select('actor_id, actor_type')->where('instance_id', $instanceId)->where('action', 'approve')->where('actor_type <>', 'system')->order_by('id', 'DESC')->limit(1)->get('uni_workflow_actions')->row_array();
        if (!$row) {
            $row = $this->db->select('submitted_by AS actor_id, submitted_by_type AS actor_type')->where('id', $instanceId)->get('uni_workflow_instances')->row_array();
        }

        return $row ?: null;
    }

    public function rootUnitId(int $branchId): ?int
    {
        $row = $this->db->select('id')->where('fk_branchID', $branchId)->where('unit_type', 'university')->where('status', 'active')->order_by('id', 'ASC')->limit(1)->get('uni_org_units')->row_array();

        return $row ? (int) $row['id'] : null;
    }

    public function orgUnit(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, code, name, unit_type, status')->where('fk_branchID', $branchId)->where('id', $id)->get('uni_org_units')->row_array();

        return $row ?: null;
    }

    /** Approval chains defined for the document types (active definitions). @return array<string, bool> */
    public function chainsFor(int $branchId, array $documentTypes): array
    {
        if (!$this->db->table_exists('uni_workflow_definitions')) {
            return [];
        }
        $rows = $this->db->select('document_type')->where('fk_branchID', $branchId)->where_in('document_type', $documentTypes)->where('is_active', 1)->get('uni_workflow_definitions')->result_array();

        return array_fill_keys(array_column($rows, 'document_type'), true);
    }

    public function positionHolders(int $branchId, string $code): int
    {
        return $this->db->where('fk_branchID', $branchId)->where('position_code', $code)->where('status', 'active')->count_all_results('uni_user_scopes');
    }

    // ------------------------------------------------------------- generic rows

    public function row(string $table, array $where, bool $forUpdate = false): ?array
    {
        $this->db->from($table)->where($where)->limit(1);
        $sql = $this->db->get_compiled_select();
        $row = $this->db->query($sql . ($forUpdate ? ' FOR UPDATE' : ''))->row_array();

        return $row ?: null;
    }

    public function rows(string $table, array $where, string $order = 'id ASC'): array
    {
        return $this->db->where($where)->order_by($order, '', false)->get($table)->result_array();
    }

    public function insert(string $table, array $row): int
    {
        $this->db->insert($table, $row);

        return (int) $this->db->insert_id();
    }

    public function update(string $table, array $where, array $row): int
    {
        $this->db->where($where)->update($table, $row);

        return (int) $this->db->affected_rows();
    }

    public function delete(string $table, array $where): int
    {
        $this->db->where($where)->delete($table);

        return (int) $this->db->affected_rows();
    }

    public function count(string $table, array $where): int
    {
        return $this->db->where($where)->count_all_results($table);
    }

    // ------------------------------------------------------------- settings

    /** Locks the branch's settings row (created when missing); every U11 write calls this first. */
    public function lockSettings(int $branchId): array
    {
        $this->db->query('INSERT IGNORE INTO ' . self::SETTINGS . ' (fk_branchID) VALUES (?)', [$branchId]);

        return $this->db->query('SELECT * FROM ' . self::SETTINGS . ' WHERE fk_branchID = ? FOR UPDATE', [$branchId])->row_array();
    }

    public function settings(int $branchId): ?array
    {
        return $this->row(self::SETTINGS, ['fk_branchID' => $branchId]);
    }

    // ----------------------------------------------------------- pay matrix

    public function levels(int $branchId, ?string $version = null): array
    {
        $this->db->where('fk_branchID', $branchId);
        if ($version !== null) {
            $this->db->where('matrix_version', $version);
        }

        return $this->db->order_by('matrix_version', 'ASC')->order_by('sort_order', 'ASC')->order_by('id', 'ASC')->get(self::LEVELS)->result_array();
    }

    /** @return array<int, list<array>> level id => cells by number */
    public function cellsOf(array $levelIds): array
    {
        if ($levelIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->where_in('level_id', $levelIds)->order_by('level_id', 'ASC')->order_by('cell_no', 'ASC')->get(self::CELLS)->result_array() as $c) {
            $out[(int) $c['level_id']][] = $c;
        }

        return $out;
    }

    public function cell(int $id): ?array
    {
        return $this->row(self::CELLS, ['id' => $id]);
    }

    public function cellByNo(int $levelId, int $cellNo): ?array
    {
        return $this->row(self::CELLS, ['level_id' => $levelId, 'cell_no' => $cellNo]);
    }

    /** Cell ids of a level used by a profile, a pay change or a service event. */
    public function usedCellNos(int $levelId): array
    {
        $ids = array_map('intval', array_column($this->db->select('id')->where('level_id', $levelId)->get(self::CELLS)->result_array(), 'id'));
        if ($ids === []) {
            return [];
        }
        $used = array_merge(
            array_column($this->db->select('cell_id AS id')->where_in('cell_id', $ids)->get(self::PROFILES)->result_array(), 'id'),
            array_column($this->db->select('from_cell_id AS id')->where_in('from_cell_id', $ids)->get(self::PAY_CHANGES)->result_array(), 'id'),
            array_column($this->db->select('to_cell_id AS id')->where_in('to_cell_id', $ids)->get(self::PAY_CHANGES)->result_array(), 'id'),
            // U11b: cells offered to selected candidates.
            $this->db->table_exists('uni_rec_offers') ? array_column($this->db->select('cell_id AS id')->where_in('cell_id', $ids)->get('uni_rec_offers')->result_array(), 'id') : []
        );
        $used = array_unique(array_map('intval', $used));
        if ($used === []) {
            return [];
        }

        return array_map('intval', array_column($this->db->select('cell_no')->where_in('id', $used)->get(self::CELLS)->result_array(), 'cell_no'));
    }

    public function levelUsed(int $levelId): bool
    {
        foreach ([[self::PROFILES, 'level_id'], [self::PAY_CHANGES, 'from_level_id'], [self::PAY_CHANGES, 'to_level_id'], [self::EVENTS, 'from_level_id'], [self::EVENTS, 'to_level_id'],
            [self::CAS_RULES, 'from_level_id'], [self::CAS_RULES, 'to_level_id'], [self::DESIGNATION_MAP, 'default_level_id'],
            ['uni_rec_sanctioned_posts', 'level_id'], ['uni_rec_advert_lines', 'level_id'], ['uni_rec_offers', 'level_id']] as [$t, $c]) {
            if ($this->db->table_exists($t) && $this->db->where($c, $levelId)->count_all_results($t) > 0) {
                return true;
            }
        }

        return false;
    }

    public function replaceCells(int $levelId, array $amounts, array $keepNos): void
    {
        $existing = [];
        foreach ($this->db->where('level_id', $levelId)->get(self::CELLS)->result_array() as $c) {
            $existing[(int) $c['cell_no']] = $c;
        }
        foreach ($existing as $no => $c) {
            if (!isset($amounts[$no]) && !in_array($no, $keepNos, true)) {
                $this->db->where('id', (int) $c['id'])->delete(self::CELLS);
            }
        }
        foreach ($amounts as $no => $amount) {
            if (isset($existing[$no])) {
                if (!in_array($no, $keepNos, true)) {
                    $this->db->where('id', (int) $existing[$no]['id'])->update(self::CELLS, ['amount' => $amount]);
                }
            } else {
                $this->db->insert(self::CELLS, ['level_id' => $levelId, 'cell_no' => $no, 'amount' => $amount]);
            }
        }
    }

    public function daRateOn(int $branchId, string $date): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('from_date <=', $date)->order_by('from_date', 'DESC')->limit(1)->get(self::DA)->row_array();

        return $row ?: null;
    }

    // ---------------------------------------------------------------- staff

    public function staff(int $branchId, int $staffId, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT id, employee_id, fk_branchID, name, surname, designation, department, dob, date_of_joining, date_of_leaving, status, payscale FROM staff WHERE id = ? AND fk_branchID = ?';
        $row = $this->db->query($sql . ($forUpdate ? ' FOR UPDATE' : ''), [$staffId, $branchId])->row_array();

        return $row ?: null;
    }

    public function designations(int $branchId): array
    {
        return $this->db->select('id, designation')->where('fk_branchID', $branchId)->order_by('designation', 'ASC')->get('staff_designation')->result_array();
    }

    public function designation(int $branchId, int $id): ?array
    {
        return $this->row('staff_designation', ['id' => $id, 'fk_branchID' => $branchId]);
    }

    /** The legacy payroll row (basic_pay is text) of a staff member. */
    public function payrollRow(int $staffId, bool $forUpdate = false): ?array
    {
        $row = $this->db->query('SELECT id, basic_pay FROM staff_payroll WHERE fk_staffID = ? ORDER BY id DESC LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : ''), [$staffId])->row_array();

        return $row ?: null;
    }

    public function writeLegacyPay(int $staffId, ?string $basic, ?string $payscale, ?int $designationId): void
    {
        if ($basic !== null) {
            $p = $this->payrollRow($staffId, true);
            if ($p !== null) {
                $this->db->where('id', (int) $p['id'])->update('staff_payroll', ['basic_pay' => $basic]);
            }
        }
        $set = [];
        if ($payscale !== null) {
            $set['payscale'] = $payscale;
        }
        if ($designationId !== null) {
            $set['designation'] = (string) $designationId;
        }
        if ($set !== []) {
            $this->db->where('id', $staffId)->update('staff', $set);
        }
    }

    /** Active staff of the branch with designation, payroll basic and profile (if any). */
    public function staffOverview(int $branchId): array
    {
        return $this->db->select("s.id, s.employee_id, s.name, s.surname, s.designation, s.date_of_joining, s.date_of_leaving, s.status, sd.designation AS designation_name,
                m.cadre AS map_cadre, (SELECT pr.basic_pay FROM staff_payroll pr WHERE pr.fk_staffID = s.id ORDER BY pr.id DESC LIMIT 1) AS payroll_basic,
                p.staff_id AS profile_id, p.basic_pay, p.status AS profile_status, p.level_id, p.cell_id", false)
            ->from('staff s')
            ->join('staff_designation sd', "sd.id = CAST(NULLIF(s.designation, '') AS UNSIGNED)", 'left', false)
            ->join(self::DESIGNATION_MAP . ' m', 'm.designation_id = sd.id', 'left')
            ->join(self::PROFILES . ' p', 'p.staff_id = s.id', 'left')
            ->where('s.fk_branchID', $branchId)
            ->order_by('s.name', 'ASC')->get()->result_array();
    }

    // -------------------------------------------------------------- profiles

    public function profile(int $branchId, int $staffId, bool $forUpdate = false): ?array
    {
        return $this->row(self::PROFILES, ['staff_id' => $staffId, 'fk_branchID' => $branchId], $forUpdate);
    }

    public function profiles(int $branchId, array $filters): array
    {
        $this->db->select("p.*, s.employee_id, s.name, s.surname, s.designation AS designation_id, sd.designation AS designation_name, l.code AS level_code, c.cell_no,
                u.name AS unit_name", false)
            ->from(self::PROFILES . ' p')
            ->join('staff s', 's.id = p.staff_id')
            ->join('staff_designation sd', "sd.id = CAST(NULLIF(s.designation, '') AS UNSIGNED)", 'left', false)
            ->join(self::LEVELS . ' l', 'l.id = p.level_id', 'left')
            ->join(self::CELLS . ' c', 'c.id = p.cell_id', 'left')
            ->join('uni_org_units u', 'u.id = p.org_unit_id', 'left')
            ->where('p.fk_branchID', $branchId);
        foreach (['staff_id', 'cadre', 'employment_type', 'status', 'org_unit_id', 'level_id'] as $k) {
            if (isset($filters[$k])) {
                $this->db->where('p.' . $k, $filters[$k]);
            }
        }
        if (isset($filters['unit_ids'])) {
            $filters['unit_ids'] === [] ? $this->db->where('1 = 0', null, false) : $this->db->where_in('p.org_unit_id', $filters['unit_ids']);
        }
        if (isset($filters['q'])) {
            $this->db->group_start()->like('s.name', $filters['q'])->or_like('s.surname', $filters['q'])->or_like('s.employee_id', $filters['q'])->group_end();
        }

        return $this->db->order_by('s.name', 'ASC')->get()->result_array();
    }

    // ----------------------------------------------------------- service book

    public function events(int $staffId): array
    {
        return $this->db->select('e.*, fl.code AS from_level_code, tl.code AS to_level_code, fd.designation AS from_designation, td.designation AS to_designation,
                fu.name AS from_unit_name, tu.name AS to_unit_name', false)
            ->from(self::EVENTS . ' e')
            ->join(self::LEVELS . ' fl', 'fl.id = e.from_level_id', 'left')
            ->join(self::LEVELS . ' tl', 'tl.id = e.to_level_id', 'left')
            ->join('staff_designation fd', 'fd.id = e.from_designation_id', 'left')
            ->join('staff_designation td', 'td.id = e.to_designation_id', 'left')
            ->join('uni_org_units fu', 'fu.id = e.from_unit_id', 'left')
            ->join('uni_org_units tu', 'tu.id = e.to_unit_id', 'left')
            ->where('e.staff_id', $staffId)
            ->order_by('e.effective_date', 'ASC')->order_by('e.id', 'ASC')->get()->result_array();
    }

    /** Active withhold-increment penalty on the date (not corrected away). */
    public function incrementWithheld(int $staffId, string $date): bool
    {
        return $this->db->query("SELECT COUNT(*) n FROM " . self::EVENTS . " e WHERE e.staff_id = ? AND e.event_kind = 'penalty' AND e.penalty_kind = 'withhold_increment'
                AND e.effective_date <= ? AND e.penalty_until >= ? AND NOT EXISTS (SELECT 1 FROM " . self::EVENTS . " c WHERE c.corrects_event_id = e.id)", [$staffId, $date, $date])->row()->n > 0;
    }

    /** Training entries (not corrected away) by kind. @return array<string, int> */
    public function trainingCounts(int $staffId, ?string $from = null, ?string $to = null): array
    {
        $sql = "SELECT e.training_kind k, COUNT(*) n FROM " . self::EVENTS . " e WHERE e.staff_id = ? AND e.event_kind = 'training'
            AND NOT EXISTS (SELECT 1 FROM " . self::EVENTS . " c WHERE c.corrects_event_id = e.id)";
        $args = [$staffId];
        if ($from !== null) {
            $sql .= ' AND e.effective_date >= ?';
            $args[] = $from;
        }
        if ($to !== null) {
            $sql .= ' AND e.effective_date <= ?';
            $args[] = $to;
        }
        $out = [];
        foreach ($this->db->query($sql . ' GROUP BY e.training_kind', $args)->result_array() as $r) {
            $out[(string) $r['k']] = (int) $r['n'];
        }

        return $out;
    }

    // ----------------------------------------------------------- pay changes

    public function payChanges(int $branchId, array $filters): array
    {
        $this->db->select('c.*, s.employee_id, s.name, s.surname, fl.code AS from_level_code, fc.cell_no AS from_cell_no, tl.code AS to_level_code, tc.cell_no AS to_cell_no', false)
            ->from(self::PAY_CHANGES . ' c')
            ->join('staff s', 's.id = c.staff_id')
            ->join(self::LEVELS . ' fl', 'fl.id = c.from_level_id', 'left')
            ->join(self::CELLS . ' fc', 'fc.id = c.from_cell_id', 'left')
            ->join(self::LEVELS . ' tl', 'tl.id = c.to_level_id', 'left')
            ->join(self::CELLS . ' tc', 'tc.id = c.to_cell_id', 'left')
            ->where('c.fk_branchID', $branchId);
        foreach (['staff_id', 'status', 'change_kind', 'run_id', 'cas_application_id'] as $k) {
            if (isset($filters[$k])) {
                $this->db->where('c.' . $k, $filters[$k]);
            }
        }
        if (isset($filters['due_by'])) {
            $this->db->where('c.effective_date <=', $filters['due_by']);
        }

        return $this->db->order_by('c.effective_date', 'ASC')->order_by('c.id', 'ASC')->get()->result_array();
    }

    /** Ids of approved changes due by the date, oldest first. */
    public function dueChangeIds(int $branchId, string $date): array
    {
        return array_map('intval', array_column($this->db->select('id')->where('fk_branchID', $branchId)->where('status', 'approved')->where('effective_date <=', $date)
            ->order_by('effective_date', 'ASC')->order_by('id', 'ASC')->get(self::PAY_CHANGES)->result_array(), 'id'));
    }

    public function openChangeCount(int $staffId, array $kinds = []): int
    {
        $this->db->where('staff_id', $staffId)->where_in('status', ['draft', 'in_approval', 'approved']);
        if ($kinds !== []) {
            $this->db->where_in('change_kind', $kinds);
        }

        return $this->db->count_all_results(self::PAY_CHANGES);
    }

    /** Paid legacy payslips of the staff member from the month (YYYY-MM) on: month, year, basic. */
    public function paidPayslips(int $staffId, string $fromMonth): array
    {
        if (!$this->db->table_exists('staff_payslip')) {
            return [];
        }
        $rows = $this->db->select('id, month, year, basic')->where('staff_id', $staffId)->where('status', 'paid')->get('staff_payslip')->result_array();
        $out = [];
        foreach ($rows as $r) {
            $key = sprintf('%04d-%02d', (int) $r['year'], (int) $r['month']);
            if ((int) $r['year'] > 0 && (int) $r['month'] >= 1 && (int) $r['month'] <= 12 && $key >= $fromMonth) {
                $out[$key] = $r;
            }
        }
        ksort($out);

        return $out;
    }

    // ------------------------------------------------------- research outputs

    public function outputs(int $branchId, array $filters): array
    {
        $this->db->select('o.*')->from(self::OUTPUTS . ' o')->where('o.fk_branchID', $branchId);
        if (isset($filters['staff_id'])) {
            $this->db->where('EXISTS (SELECT 1 FROM ' . self::AUTHORS . ' a WHERE a.output_id = o.id AND a.staff_id = ' . (int) $filters['staff_id'] . ')', null, false);
        }
        if (isset($filters['unit_ids'])) {
            $ids = array_map('intval', $filters['unit_ids']);
            $this->db->where($ids === [] ? '1 = 0' : 'EXISTS (SELECT 1 FROM ' . self::AUTHORS . ' a JOIN ' . self::PROFILES . ' p ON p.staff_id = a.staff_id WHERE a.output_id = o.id AND p.org_unit_id IN (' . implode(',', $ids) . '))', null, false);
        }
        foreach (['status', 'output_kind'] as $k) {
            if (isset($filters[$k])) {
                $this->db->where('o.' . $k, $filters[$k]);
            }
        }
        if (isset($filters['from'])) {
            $this->db->where('o.published_on >=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $this->db->where('o.published_on <=', $filters['to']);
        }

        return $this->db->order_by('o.published_on', 'DESC')->order_by('o.id', 'DESC')->get()->result_array();
    }

    /** @return array<int, list<array>> output id => authors in order */
    public function authorsOf(array $outputIds): array
    {
        if ($outputIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select("a.*, CONCAT(IFNULL(s.name,''), ' ', IFNULL(s.surname,'')) AS staff_name", false)->from(self::AUTHORS . ' a')->join('staff s', 's.id = a.staff_id', 'left')
            ->where_in('a.output_id', $outputIds)->order_by('a.output_id', 'ASC')->order_by('a.author_order', 'ASC')->get()->result_array() as $a) {
            $out[(int) $a['output_id']][] = $a;
        }

        return $out;
    }

    public function replaceAuthors(int $outputId, array $authors): void
    {
        $this->db->where('output_id', $outputId)->delete(self::AUTHORS);
        foreach ($authors as $a) {
            $this->db->insert(self::AUTHORS, ['output_id' => $outputId] + $a);
        }
    }

    public function doiTaken(int $branchId, string $doi, int $exceptId): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('doi', $doi)->where('id <>', $exceptId)->count_all_results(self::OUTPUTS) > 0;
    }

    // -------------------------------------------------------------- appraisal

    public function scores(int $appraisalId): array
    {
        return $this->db->select('s.*, i.section, i.code, i.label, i.max_points, i.unit_points, i.auto_source, i.output_kinds, i.output_levels, i.evidence_required, i.sort_order')
            ->from(self::SCORES . ' s')->join(self::ITEMS . ' i', 'i.id = s.item_id')
            ->where('s.appraisal_id', $appraisalId)->order_by('i.sort_order', 'ASC')->order_by('i.id', 'ASC')->get()->result_array();
    }

    public function appraisals(int $branchId, array $filters): array
    {
        $this->db->select("a.*, s.employee_id, s.name, s.surname, p.org_unit_id, f.code AS form_code, f.version AS form_version", false)
            ->from(self::APPRAISALS . ' a')->join('staff s', 's.id = a.staff_id')->join(self::PROFILES . ' p', 'p.staff_id = a.staff_id')->join(self::FORMS . ' f', 'f.id = a.form_id')
            ->where('a.fk_branchID', $branchId);
        foreach (['staff_id', 'academic_year', 'status'] as $k) {
            if (isset($filters[$k])) {
                $this->db->where('a.' . $k, $filters[$k]);
            }
        }
        if (isset($filters['unit_ids'])) {
            $filters['unit_ids'] === [] ? $this->db->where('1 = 0', null, false) : $this->db->where_in('p.org_unit_id', $filters['unit_ids']);
        }

        return $this->db->order_by('a.academic_year', 'DESC')->order_by('s.name', 'ASC')->get()->result_array();
    }

    /** Teaching periods (day, from, to) of a teacher in the timetable. */
    public function teacherPeriods(int $branchId, int $staffId): array
    {
        if (!$this->db->table_exists('timetable_details') || !$this->db->table_exists('timetable_master')) {
            return [];
        }

        return $this->db->select('d.day_name, d.time_from, d.time_to')->from('timetable_details d')->join('timetable_master m', 'm.id = d.timetable_master_id')
            ->join('classes c', 'c.id = m.class_id')->where('c.fk_branchID', $branchId)->where('d.teacher_id', $staffId)->where('IFNULL(d.is_break, 0) = 0', null, false)
            ->get()->result_array();
    }

    // -------------------------------------------------------------------- CAS

    public function casApplications(int $branchId, array $filters): array
    {
        $this->db->select('a.*, s.employee_id, s.name, s.surname, r.code AS rule_code, r.name AS rule_name, p.org_unit_id', false)
            ->from(self::CAS_APPLICATIONS . ' a')->join('staff s', 's.id = a.staff_id')->join(self::CAS_RULES . ' r', 'r.id = a.rule_id')->join(self::PROFILES . ' p', 'p.staff_id = a.staff_id')
            ->where('a.fk_branchID', $branchId);
        foreach (['staff_id', 'status', 'rule_id'] as $k) {
            if (isset($filters[$k])) {
                $this->db->where('a.' . $k, $filters[$k]);
            }
        }

        return $this->db->order_by('a.id', 'DESC')->get()->result_array();
    }

    // ------------------------------------------------------------ long leave

    public function leaves(int $branchId, array $filters): array
    {
        $this->db->select('l.*, s.employee_id, s.name, s.surname, p.org_unit_id', false)
            ->from(self::LEAVES . ' l')->join('staff s', 's.id = l.staff_id')->join(self::PROFILES . ' p', 'p.staff_id = l.staff_id')->where('l.fk_branchID', $branchId);
        foreach (['staff_id', 'status', 'leave_kind'] as $k) {
            if (isset($filters[$k])) {
                $this->db->where('l.' . $k, $filters[$k]);
            }
        }
        if (isset($filters['on_date'])) {
            $this->db->where('l.from_date <=', $filters['on_date'])->where('IFNULL(l.actual_return, DATE_ADD(l.to_date, INTERVAL 1 DAY)) >', $filters['on_date']);
        }

        return $this->db->order_by('l.from_date', 'DESC')->get()->result_array();
    }

    public function leaveOverlaps(int $staffId, string $from, string $to, int $exceptId): bool
    {
        return $this->db->where('staff_id', $staffId)->where('id <>', $exceptId)->where_in('status', ['draft', 'in_approval', 'approved'])
            ->where('from_date <=', $to)->where('to_date >=', $from)->count_all_results(self::LEAVES) > 0;
    }

    /** Days of approved leave that do not count (column) between two dates, inclusive. */
    public function nonCountingDays(int $staffId, string $column, string $from, string $to): int
    {
        $days = 0;
        foreach ($this->db->where('staff_id', $staffId)->where($column, 0)->where_in('status', ['approved', 'returned_to_duty'])
            ->where('from_date <=', $to)->where('to_date >=', $from)->get(self::LEAVES)->result_array() as $l) {
            $end = $l['actual_return'] !== null ? date('Y-m-d', strtotime($l['actual_return'] . ' -1 day')) : $l['to_date'];
            $a = max($from, $l['from_date']);
            $b = min($to, $end);
            if ($b >= $a) {
                $days += (int) ((strtotime($b) - strtotime($a)) / 86400) + 1;
            }
        }

        return $days;
    }
}
