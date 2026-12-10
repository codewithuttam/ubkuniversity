<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPayablesModel.php';

/**
 * Tenant-DB access for university expenses (module M9; tenant migration
 * 20261209_018): settings, categories, TA/DA grades, rules and cities,
 * requests, imprests, advances and their events, claims with journeys and
 * lines, vendor expense bills and schedules, staff payments and files.
 * Extends the M8b model so budgets, tags, postings, vendors, number series
 * and M8b vendor payments are read in one place. The expenses, expense_head,
 * staff, staff_designation and payroll tables are read only here.
 */
class UniversityExpenseModel extends UniversityPayablesModel
{
    private const SETTINGS = 'uni_exp_settings';
    private const CATEGORIES = 'uni_exp_categories';
    private const GRADES = 'uni_exp_travel_grades';
    private const GRADE_DESIGNATIONS = 'uni_exp_grade_designations';
    private const RULES = 'uni_exp_travel_rules';
    private const RATES = 'uni_exp_travel_rule_rates';
    private const CITIES = 'uni_exp_cities';
    private const REQUESTS = 'uni_exp_requests';
    private const IMPRESTS = 'uni_exp_imprests';
    private const ADVANCES = 'uni_exp_advances';
    private const EVENTS = 'uni_exp_advance_events';
    private const CLAIMS = 'uni_exp_claims';
    private const JOURNEYS = 'uni_exp_claim_journeys';
    private const LINES = 'uni_exp_claim_lines';
    private const SCHEDULES = 'uni_exp_schedules';
    private const BILLS = 'uni_exp_bills';
    private const BILL_LINES = 'uni_exp_bill_lines';
    private const BILL_PAID = 'uni_exp_bill_payments';
    private const PAYMENTS = 'uni_exp_payments';
    private const ITEMS = 'uni_exp_payment_items';
    private const FILES = 'uni_exp_files';

    /** Claim and bill statuses that hold money, budget or a bill number. */
    public const LIVE = ['draft', 'pending', 'returned', 'approved'];

    public function isAvailable(): bool
    {
        if (!parent::isAvailable()) {
            return false;
        }
        foreach ([self::SETTINGS, self::CATEGORIES, self::GRADES, self::GRADE_DESIGNATIONS, self::RULES, self::RATES, self::CITIES, self::REQUESTS, self::IMPRESTS, self::ADVANCES,
            self::EVENTS, self::CLAIMS, self::JOURNEYS, self::LINES, self::SCHEDULES, self::BILLS, self::BILL_LINES, self::BILL_PAID, self::PAYMENTS, self::ITEMS, self::FILES,
            'staff_designation'] as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    // ---------------------------------------------------------------- settings

    public function expSettings(int $branchId): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->get(self::SETTINGS)->row_array();

        return $row ?: null;
    }

    public function saveExpSettings(int $branchId, array $row): void
    {
        $columns = array_keys($row);
        $this->db->query('INSERT INTO ' . self::SETTINGS . ' (fk_branchID, ' . implode(', ', $columns) . ') VALUES (?' . str_repeat(', ?', count($columns)) . ') ON DUPLICATE KEY UPDATE '
            . implode(', ', array_map(static fn ($c) => "$c = VALUES($c)", $columns)), array_merge([$branchId], array_values($row)));
    }

    /** Posting rule roles bank_... of a source / event in force on $date (paying and receiving accounts). */
    public function expBankRoles(int $branchId, string $module, string $event, string $date): array
    {
        $rows = $this->db->select('r.line_role, r.ledger_id, r.effective_from, l.name AS ledger_name, l.code AS ledger_code, l.status AS ledger_status')->from('uni_fin_posting_rules r')
            ->join('account_ledgers l', 'l.id = r.ledger_id')->where('r.fk_branchID', $branchId)->where('r.source_module', $module)->where('r.event', $event)
            ->like('r.line_role', 'bank_', 'after')->where('r.status', 'active')->where('r.effective_from <=', $date)->order_by('r.line_role', 'ASC')->order_by('r.effective_from', 'DESC')->get()->result_array();
        $out = [];
        foreach ($rows as $r) {
            $out[$r['line_role']] ??= $r;
        }

        return array_values($out);
    }

    // -------------------------------------------------------------- categories

    /** Filters: ids, status, kind. */
    public function categories(int $branchId, array $filters = []): array
    {
        $this->db->select('c.*, h.code AS head_code, h.name AS head_name')->from(self::CATEGORIES . ' c')->join('uni_fin_budget_heads h', 'h.id = c.budget_head_id', 'left')
            ->where('c.fk_branchID', $branchId);
        foreach (['status' => 'c.status', 'kind' => 'c.kind'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('c.id', $filters['ids']);
        }

        return $this->db->order_by('c.code', 'ASC')->get()->result_array();
    }

    public function category(int $branchId, int $id): ?array
    {
        $rows = $id > 0 ? $this->categories($branchId, ['ids' => [$id]]) : [];

        return $rows[0] ?? null;
    }

    public function categoryCodeTaken(int $branchId, string $code, int $exceptId): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('code', $code)->where('id <>', $exceptId)->count_all_results(self::CATEGORIES) > 0;
    }

    public function insertCategory(array $row): int
    {
        $this->db->insert(self::CATEGORIES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateCategory(int $branchId, int $id, array $row): void
    {
        $this->db->where('fk_branchID', $branchId)->where('id', $id)->update(self::CATEGORIES, $row);
    }

    // ------------------------------------------------------------ travel rules

    public function grades(int $branchId): array
    {
        return $this->db->where('fk_branchID', $branchId)->order_by('code', 'ASC')->get(self::GRADES)->result_array();
    }

    public function grade(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::GRADES)->row_array();

        return $row ?: null;
    }

    public function gradeCodeTaken(int $branchId, string $code, int $exceptId): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('code', $code)->where('id <>', $exceptId)->count_all_results(self::GRADES) > 0;
    }

    public function insertGrade(array $row): int
    {
        $this->db->insert(self::GRADES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateGrade(int $branchId, int $id, array $row): void
    {
        $this->db->where('fk_branchID', $branchId)->where('id', $id)->update(self::GRADES, $row);
    }

    /** Designation -> grade mapping of the branch, with names. */
    public function gradeDesignations(int $branchId): array
    {
        return $this->db->select('gd.designation_id, gd.grade_id, d.designation, g.code AS grade_code')->from(self::GRADE_DESIGNATIONS . ' gd')
            ->join('staff_designation d', 'd.id = gd.designation_id')->join(self::GRADES . ' g', 'g.id = gd.grade_id')->where('gd.fk_branchID', $branchId)
            ->order_by('g.code', 'ASC')->order_by('d.designation', 'ASC')->get()->result_array();
    }

    public function designation(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get('staff_designation')->row_array();

        return $row ?: null;
    }

    /** Maps the designations to the grade (replacing their earlier grade); designations of this grade not listed are unmapped. */
    public function setGradeDesignations(int $branchId, int $gradeId, array $designationIds, int $by): void
    {
        $this->db->where('fk_branchID', $branchId)->where('grade_id', $gradeId)->delete(self::GRADE_DESIGNATIONS);
        foreach ($designationIds as $id) {
            $this->db->query('INSERT INTO ' . self::GRADE_DESIGNATIONS . ' (designation_id, grade_id, fk_branchID, created_by) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE grade_id = VALUES(grade_id)',
                [(int) $id, $gradeId, $branchId, $by]);
        }
    }

    public function gradeOfDesignation(int $branchId, int $designationId): ?int
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('designation_id', $designationId)->get(self::GRADE_DESIGNATIONS)->row_array();

        return $row ? (int) $row['grade_id'] : null;
    }

    public function travelRules(int $branchId, ?int $gradeId = null): array
    {
        $this->db->select('r.*, g.code AS grade_code')->from(self::RULES . ' r')->join(self::GRADES . ' g', 'g.id = r.grade_id')->where('r.fk_branchID', $branchId);
        if ($gradeId !== null) {
            $this->db->where('r.grade_id', $gradeId);
        }

        return $this->db->order_by('g.code', 'ASC')->order_by('r.effective_from', 'DESC')->get()->result_array();
    }

    public function travelRule(int $branchId, int $id): ?array
    {
        $row = $this->db->select('r.*, g.code AS grade_code')->from(self::RULES . ' r')->join(self::GRADES . ' g', 'g.id = r.grade_id')->where('r.fk_branchID', $branchId)
            ->where('r.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function travelRuleTaken(int $gradeId, string $from): bool
    {
        return $this->db->where('grade_id', $gradeId)->where('effective_from', $from)->count_all_results(self::RULES) > 0;
    }

    public function insertTravelRule(array $row, array $rates): int
    {
        $this->db->insert(self::RULES, $row);
        $id = (int) $this->db->insert_id();
        foreach ($rates as $r) {
            $this->db->insert(self::RATES, $r + ['rule_id' => $id]);
        }

        return $id;
    }

    public function ruleInForce(int $gradeId, string $date): ?array
    {
        $row = $this->db->where('grade_id', $gradeId)->where('effective_from <=', $date)->order_by('effective_from', 'DESC')->limit(1)->get(self::RULES)->row_array();

        return $row ?: null;
    }

    public function ruleUsed(int $ruleId): bool
    {
        return $this->db->where('rule_id', $ruleId)->count_all_results(self::CLAIMS) > 0;
    }

    /** @return array<string, array> city class => rates */
    public function ruleRates(int $ruleId): array
    {
        return array_column($this->db->where('rule_id', $ruleId)->get(self::RATES)->result_array(), null, 'city_class');
    }

    /** Filters: ids, status, q. */
    public function cities(int $branchId, array $filters = []): array
    {
        $this->db->where('fk_branchID', $branchId);
        if (!empty($filters['status'])) {
            $this->db->where('status', $filters['status']);
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('id', $filters['ids']);
        }
        if (!empty($filters['q'])) {
            $this->db->like('name', $filters['q']);
        }

        return $this->db->order_by('name', 'ASC')->get(self::CITIES)->result_array();
    }

    public function city(int $branchId, int $id): ?array
    {
        $rows = $id > 0 ? $this->cities($branchId, ['ids' => [$id]]) : [];

        return $rows[0] ?? null;
    }

    public function cityNameTaken(int $branchId, string $name, int $exceptId): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('name', $name)->where('id <>', $exceptId)->count_all_results(self::CITIES) > 0;
    }

    public function insertCity(array $row): int
    {
        $this->db->insert(self::CITIES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateCity(int $branchId, int $id, array $row): void
    {
        $this->db->where('fk_branchID', $branchId)->where('id', $id)->update(self::CITIES, $row);
    }

    // ------------------------------------------------------------------- staff

    public function staffRow(int $branchId, int $id): ?array
    {
        $row = $this->db->select("id, fk_branchID, TRIM(CONCAT(IFNULL(name, ''), ' ', IFNULL(surname, ''))) AS full_name, employee_id, designation, status, account_title, bank_account_no,
            bank_name, ifsc_code, pan_no", false)->where('fk_branchID', $branchId)->where('id', $id)->get('staff')->row_array();

        return $row ?: null;
    }

    /** Open task of the staff member on the instance (approver review). */
    public function openTaskFor(int $instanceId, int $staffId): bool
    {
        return $this->db->where('instance_id', $instanceId)->where('assignee_staff_id', $staffId)->where('status', 'open')->count_all_results('uni_workflow_tasks') > 0;
    }

    /** PI staff ids of the projects. */
    public function projectPis(array $projectIds): array
    {
        $projectIds = array_values(array_unique(array_filter(array_map('intval', $projectIds))));
        if ($projectIds === []) {
            return [];
        }

        return array_map('intval', array_column($this->db->select('pi_staff_id')->where_in('id', $projectIds)->where('pi_staff_id IS NOT NULL', null, false)
            ->get('uni_fin_projects')->result_array(), 'pi_staff_id'));
    }

    /** Staff with a separation that is not cancelled: staff id => [last_working_day, status]. */
    public function separations(int $branchId): array
    {
        if (!$this->db->table_exists('staff_separations')) {
            return [];
        }
        $rows = $this->db->select('staff_id, last_working_day, status')->where('fk_branchID', $branchId)->where_not_in('status', ['cancelled', 'rejected'])
            ->order_by('id', 'ASC')->get('staff_separations')->result_array();

        return array_column($rows, null, 'staff_id');
    }

    // ---------------------------------------------------------------- requests

    /** Filters: ids, staff_id, status, statuses, unit_ids, q. */
    public function requests(int $branchId, array $filters = [], int $limit = 500): array
    {
        $this->db->select("r.*, y.code AS year_code, u.name AS org_unit_name, TRIM(CONCAT(IFNULL(s.name, ''), ' ', IFNULL(s.surname, ''))) AS staff_name, h.code AS head_code, f.code AS fund_code,
            p.code AS project_code, w.status AS approval_status", false)->from(self::REQUESTS . ' r')->join('uni_fin_years y', 'y.id = r.year_id')->join('uni_org_units u', 'u.id = r.org_unit_id')
            ->join('staff s', 's.id = r.staff_id')->join('uni_fin_budget_heads h', 'h.id = r.budget_head_id')->join('uni_fin_funds f', 'f.id = r.fund_id')
            ->join('uni_fin_projects p', 'p.id = r.project_id', 'left')->join('uni_workflow_instances w', 'w.id = r.workflow_instance_id', 'left')->where('r.fk_branchID', $branchId);
        $this->filter($filters, ['staff_id' => 'r.staff_id', 'status' => 'r.status'], ['ids' => 'r.id', 'statuses' => 'r.status', 'unit_ids' => 'r.org_unit_id']);
        if (!empty($filters['q'])) {
            $this->db->group_start()->like('r.request_no', $filters['q'])->or_like('r.purpose', $filters['q'])->group_end();
        }

        return $this->db->order_by('r.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function request(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::REQUESTS . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->requests($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    public function insertRequest(array $row): int
    {
        $this->db->insert(self::REQUESTS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateRequest(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::REQUESTS, $row);
    }

    // ---------------------------------------------------------------- imprests

    /** Filters: ids, status, statuses, custodian_staff_id, unit_ids. */
    public function imprests(int $branchId, array $filters = []): array
    {
        $this->db->select("i.*, u.name AS org_unit_name, TRIM(CONCAT(IFNULL(s.name, ''), ' ', IFNULL(s.surname, ''))) AS custodian_name, w.status AS approval_status,
            a.id AS advance_id, a.advance_no, a.status AS advance_status", false)->from(self::IMPRESTS . ' i')->join('uni_org_units u', 'u.id = i.org_unit_id')
            ->join('staff s', 's.id = i.custodian_staff_id')->join('uni_workflow_instances w', 'w.id = i.workflow_instance_id', 'left')
            ->join(self::ADVANCES . " a", "a.imprest_id = i.id AND a.status <> 'cancelled'", 'left')->where('i.fk_branchID', $branchId);
        $this->filter($filters, ['status' => 'i.status', 'custodian_staff_id' => 'i.custodian_staff_id'], ['ids' => 'i.id', 'statuses' => 'i.status', 'unit_ids' => 'i.org_unit_id']);

        return $this->db->order_by('i.id', 'DESC')->get()->result_array();
    }

    public function imprest(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::IMPRESTS . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->imprests($branchId, ['ids' => [$id]]) : [];

        return $rows[0] ?? null;
    }

    public function insertImprest(array $row): int
    {
        $this->db->insert(self::IMPRESTS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateImprest(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::IMPRESTS, $row);
    }

    // ---------------------------------------------------------------- advances

    /** Filters: ids, staff_id, status, statuses, advance_kind, request_id, imprest_id, unit_ids, payment_id. */
    public function advances(int $branchId, array $filters = [], int $limit = 1000): array
    {
        $this->db->select("a.*, y.code AS year_code, u.name AS org_unit_name, TRIM(CONCAT(IFNULL(s.name, ''), ' ', IFNULL(s.surname, ''))) AS staff_name, r.request_no, r.purpose AS request_purpose,
            r.end_date AS request_end_date, p.payment_no", false)->from(self::ADVANCES . ' a')->join('uni_fin_years y', 'y.id = a.year_id')->join('uni_org_units u', 'u.id = a.org_unit_id')
            ->join('staff s', 's.id = a.staff_id')->join(self::REQUESTS . ' r', 'r.id = a.request_id', 'left')->join(self::PAYMENTS . ' p', 'p.id = a.payment_id', 'left')
            ->where('a.fk_branchID', $branchId);
        $this->filter($filters, ['staff_id' => 'a.staff_id', 'status' => 'a.status', 'advance_kind' => 'a.advance_kind', 'request_id' => 'a.request_id', 'imprest_id' => 'a.imprest_id',
            'payment_id' => 'a.payment_id'], ['ids' => 'a.id', 'statuses' => 'a.status', 'unit_ids' => 'a.org_unit_id']);

        return $this->db->order_by('a.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function advance(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::ADVANCES . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->advances($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    /** Locks advances in id order and returns them keyed by id. */
    public function lockAdvances(int $branchId, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        if ($ids === []) {
            return [];
        }
        $this->db->query('SELECT id FROM ' . self::ADVANCES . ' WHERE fk_branchID = ? AND id IN (' . implode(',', $ids) . ') ORDER BY id FOR UPDATE', [$branchId]);

        return array_column($this->advances($branchId, ['ids' => $ids], count($ids)), null, 'id');
    }

    public function insertAdvance(array $row): int
    {
        $this->db->insert(self::ADVANCES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateAdvance(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::ADVANCES, $row);
    }

    public function advanceEvents(int $advanceId): array
    {
        return $this->db->select('e.*, c.claim_no')->from(self::EVENTS . ' e')->join(self::CLAIMS . ' c', 'c.id = e.claim_id', 'left')->where('e.advance_id', $advanceId)
            ->order_by('e.id', 'ASC')->get()->result_array();
    }

    public function insertAdvanceEvent(array $row): int
    {
        $this->db->insert(self::EVENTS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateAdvanceEvent(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::EVENTS, $row);
    }

    /** Set-offs of a claim not reversed. */
    public function settlementsOfClaim(int $claimId): array
    {
        return $this->db->where('claim_id', $claimId)->where('event_type', 'settled')->where('reversed_at IS NULL', null, false)->get(self::EVENTS)->result_array();
    }

    /** Recoveries in a period (salary recovery report). */
    public function recoveries(int $branchId, string $from, string $to): array
    {
        return $this->db->select("e.*, a.advance_no, a.staff_id, TRIM(CONCAT(IFNULL(s.name, ''), ' ', IFNULL(s.surname, ''))) AS staff_name", false)->from(self::EVENTS . ' e')
            ->join(self::ADVANCES . ' a', 'a.id = e.advance_id')->join('staff s', 's.id = a.staff_id')->where('e.fk_branchID', $branchId)->where('e.event_type', 'recovered')
            ->where('e.event_date >=', $from)->where('e.event_date <=', $to)->order_by('e.event_date', 'ASC')->get()->result_array();
    }

    // ------------------------------------------------------------------ claims

    /** Filters: ids, staff_id, status, statuses, claim_kind, request_id, imprest_id, unit_ids, q, payable (approved with something left to pay). */
    public function claims(int $branchId, array $filters = [], int $limit = 500): array
    {
        $this->db->select("c.*, y.code AS year_code, u.name AS org_unit_name, TRIM(CONCAT(IFNULL(s.name, ''), ' ', IFNULL(s.surname, ''))) AS staff_name, r.request_no,
            h.code AS head_code, f.code AS fund_code, p.code AS project_code, w.status AS approval_status", false)->from(self::CLAIMS . ' c')->join('uni_fin_years y', 'y.id = c.year_id')
            ->join('uni_org_units u', 'u.id = c.org_unit_id')->join('staff s', 's.id = c.staff_id')->join(self::REQUESTS . ' r', 'r.id = c.request_id', 'left')
            ->join('uni_fin_budget_heads h', 'h.id = c.budget_head_id')->join('uni_fin_funds f', 'f.id = c.fund_id')->join('uni_fin_projects p', 'p.id = c.project_id', 'left')
            ->join('uni_workflow_instances w', 'w.id = c.workflow_instance_id', 'left')->where('c.fk_branchID', $branchId);
        $this->filter($filters, ['staff_id' => 'c.staff_id', 'status' => 'c.status', 'claim_kind' => 'c.claim_kind', 'request_id' => 'c.request_id', 'imprest_id' => 'c.imprest_id'],
            ['ids' => 'c.id', 'statuses' => 'c.status', 'unit_ids' => 'c.org_unit_id']);
        if (!empty($filters['payable'])) {
            $this->db->where('c.status', 'approved')->where('c.paid_amount < c.payable_amount', null, false);
        }
        if (!empty($filters['q'])) {
            $this->db->group_start()->like('c.claim_no', $filters['q'])->or_like('c.title', $filters['q'])->group_end();
        }

        return $this->db->order_by('c.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function claim(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::CLAIMS . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->claims($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    public function lockClaims(int $branchId, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        if ($ids === []) {
            return [];
        }
        $this->db->query('SELECT id FROM ' . self::CLAIMS . ' WHERE fk_branchID = ? AND id IN (' . implode(',', $ids) . ') ORDER BY id FOR UPDATE', [$branchId]);

        return array_column($this->claims($branchId, ['ids' => $ids], count($ids)), null, 'id');
    }

    public function insertClaim(array $row): int
    {
        $this->db->insert(self::CLAIMS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateClaim(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::CLAIMS, $row);
    }

    public function claimLines(int $claimId): array
    {
        return $this->db->select('l.*, c.code AS category_code, c.name AS category_name, ci.name AS city_name, h.code AS head_code, f.code AS fund_code, p.code AS project_code')
            ->from(self::LINES . ' l')->join(self::CATEGORIES . ' c', 'c.id = l.category_id')->join(self::CITIES . ' ci', 'ci.id = l.city_id', 'left')
            ->join('uni_fin_budget_heads h', 'h.id = l.budget_head_id')->join('uni_fin_funds f', 'f.id = l.fund_id')->join('uni_fin_projects p', 'p.id = l.project_id', 'left')
            ->where('l.claim_id', $claimId)->order_by('l.line_no', 'ASC')->get()->result_array();
    }

    public function claimJourneys(int $claimId): array
    {
        return $this->db->select('j.*, ci.name AS to_city_name, ci.city_class AS to_city_class')->from(self::JOURNEYS . ' j')->join(self::CITIES . ' ci', 'ci.id = j.to_city_id', 'left')
            ->where('j.claim_id', $claimId)->order_by('j.seq', 'ASC')->get()->result_array();
    }

    /** Rewrites the journeys and lines of a claim; a line with 'journey_seq' gets the id of that journey. */
    public function replaceClaimDetails(int $claimId, array $journeys, array $lines): void
    {
        $this->db->where('claim_id', $claimId)->delete(self::LINES);
        $this->db->where('claim_id', $claimId)->delete(self::JOURNEYS);
        $ids = [];
        foreach ($journeys as $j) {
            $this->db->insert(self::JOURNEYS, $j + ['claim_id' => $claimId]);
            $ids[(int) $j['seq']] = (int) $this->db->insert_id();
        }
        foreach ($lines as $l) {
            $seq = $l['journey_seq'] ?? null;
            unset($l['journey_seq']);
            $this->db->insert(self::LINES, $l + ['claim_id' => $claimId, 'journey_id' => $seq === null ? null : $ids[(int) $seq]]);
        }
    }

    public function updateClaimLine(int $claimId, int $lineNo, array $row): void
    {
        $this->db->where('claim_id', $claimId)->where('line_no', $lineNo)->update(self::LINES, $row);
    }

    /** A live claim (not this one) that settles the request. */
    public function liveClaimOfRequest(int $requestId, int $exceptClaimId): ?array
    {
        $row = $this->db->where('request_id', $requestId)->where_in('status', self::LIVE)->where('id <>', $exceptClaimId)->get(self::CLAIMS)->row_array();

        return $row ?: null;
    }

    /** Live claims / top-ups of an imprest not fully paid. */
    public function openImprestClaims(int $imprestId): array
    {
        return $this->db->where('imprest_id', $imprestId)->group_start()->where_in('status', ['draft', 'pending', 'returned'])
            ->or_group_start()->where('status', 'approved')->where('paid_amount < payable_amount', null, false)->group_end()->group_end()->get(self::CLAIMS)->result_array();
    }

    // ------------------------------------------------------------------ guards

    /** Claim number of another live claim line, or bill number of a live bill of a vendor with that GSTIN, with the same bill. */
    public function duplicateBill(string $gstin, string $billNo, ?string $billDate, int $exceptClaimId, int $exceptBillId): ?string
    {
        $this->db->select('c.claim_no AS ref')->from(self::LINES . ' l')->join(self::CLAIMS . ' c', 'c.id = l.claim_id')->where('l.vendor_gstin', $gstin)->where('l.bill_no', $billNo)
            ->where_in('c.status', self::LIVE)->where('c.id <>', $exceptClaimId);
        if ($billDate !== null) {
            $this->db->where('l.bill_date', $billDate);
        }
        $row = $this->db->limit(1)->get()->row_array();
        if ($row) {
            return $row['ref'];
        }
        $this->db->select('b.bill_no AS ref')->from(self::BILLS . ' b')->join('vendor v', 'v.id = b.vendor_id')->where('v.gst', $gstin)->where('b.vendor_bill_no', $billNo)
            ->where_in('b.status', self::LIVE)->where('b.id <>', $exceptBillId);
        if ($billDate !== null) {
            $this->db->where('b.vendor_bill_date', $billDate);
        }
        $row = $this->db->limit(1)->get()->row_array();

        return $row ? $row['ref'] : null;
    }

    /** Another live bill of the vendor with the same vendor bill number in the financial year. */
    public function vendorBillTaken(int $vendorId, int $yearId, string $number, int $exceptBillId): ?string
    {
        $row = $this->db->select('bill_no')->where('vendor_id', $vendorId)->where('year_id', $yearId)->where('vendor_bill_no', $number)->where_in('status', self::LIVE)
            ->where('id <>', $exceptBillId)->get(self::BILLS)->row_array();

        return $row ? $row['bill_no'] : null;
    }

    /** Amount of live claim lines of the staff member in the category between the dates (another claim). */
    public function staffCategorySpend(int $staffId, int $categoryId, string $from, string $to, int $exceptClaimId): string
    {
        $row = $this->db->select('COALESCE(SUM(l.amount), 0) AS t', false)->from(self::LINES . ' l')->join(self::CLAIMS . ' c', 'c.id = l.claim_id')->where('c.staff_id', $staffId)
            ->where('l.category_id', $categoryId)->where('l.expense_date >=', $from)->where('l.expense_date <=', $to)->where_in('c.status', self::LIVE)->where('c.id <>', $exceptClaimId)
            ->get()->row_array();

        return (string) $row['t'];
    }

    /** Taxable amount of live bill lines of the vendor in the category between the dates (another bill). */
    public function vendorCategorySpend(int $vendorId, int $categoryId, string $from, string $to, int $exceptBillId): string
    {
        $row = $this->db->select('COALESCE(SUM(l.taxable_amount), 0) AS t', false)->from(self::BILL_LINES . ' l')->join(self::BILLS . ' b', 'b.id = l.bill_id')->where('b.vendor_id', $vendorId)
            ->where('l.category_id', $categoryId)->where('COALESCE(b.vendor_bill_date, b.due_on, DATE(b.created_at)) BETWEEN ' . $this->db->escape($from) . ' AND ' . $this->db->escape($to), null, false)
            ->where_in('b.status', self::LIVE)->where('b.id <>', $exceptBillId)->get()->row_array();

        return (string) $row['t'];
    }

    // ------------------------------------------------------------------- bills

    /** Filters: ids, vendor_id, status, statuses, unit_ids, schedule_id, q. */
    public function bills(int $branchId, array $filters = [], int $limit = 500): array
    {
        $this->db->select('b.*, v.name AS vendor_name, v.gst AS vendor_gstin, y.code AS year_code, u.name AS org_unit_name, s.title AS schedule_title, w.status AS approval_status')
            ->from(self::BILLS . ' b')->join('vendor v', 'v.id = b.vendor_id')->join('uni_fin_years y', 'y.id = b.year_id')->join('uni_org_units u', 'u.id = b.org_unit_id')
            ->join(self::SCHEDULES . ' s', 's.id = b.schedule_id', 'left')->join('uni_workflow_instances w', 'w.id = b.workflow_instance_id', 'left')->where('b.fk_branchID', $branchId);
        $this->filter($filters, ['vendor_id' => 'b.vendor_id', 'status' => 'b.status', 'schedule_id' => 'b.schedule_id'], ['ids' => 'b.id', 'statuses' => 'b.status', 'unit_ids' => 'b.org_unit_id']);
        if (!empty($filters['q'])) {
            $this->db->group_start()->like('b.bill_no', $filters['q'])->or_like('b.vendor_bill_no', $filters['q'])->or_like('v.name', $filters['q'])->group_end();
        }

        return $this->db->order_by('b.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function bill(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::BILLS . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->bills($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    public function insertBill(array $row): int
    {
        $this->db->insert(self::BILLS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateBill(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::BILLS, $row);
    }

    public function billLines(int $billId): array
    {
        return $this->db->select('l.*, c.code AS category_code, c.name AS category_name, h.code AS head_code, f.code AS fund_code, p.code AS project_code')->from(self::BILL_LINES . ' l')
            ->join(self::CATEGORIES . ' c', 'c.id = l.category_id')->join('uni_fin_budget_heads h', 'h.id = l.budget_head_id')->join('uni_fin_funds f', 'f.id = l.fund_id')
            ->join('uni_fin_projects p', 'p.id = l.project_id', 'left')->where('l.bill_id', $billId)->order_by('l.line_no', 'ASC')->get()->result_array();
    }

    public function replaceBillLines(int $billId, array $lines): void
    {
        $this->db->where('bill_id', $billId)->delete(self::BILL_LINES);
        foreach ($lines as $l) {
            $this->db->insert(self::BILL_LINES, $l + ['bill_id' => $billId]);
        }
    }

    /** M8b payments (any live status) that include the bill. */
    public function livePaymentsOfBill(int $billId): array
    {
        return array_column($this->db->select('p.pv_no')->from(self::BILL_PAID . ' pb')->join('proc_payments p', 'p.id = pb.payment_id')->where('pb.bill_id', $billId)
            ->where_in('p.status', self::LIVE_PAYMENT)->get()->result_array(), 'pv_no');
    }

    // --------------------------------------------------------------- schedules

    /** Filters: ids, status, vendor_id, unit_ids. */
    public function schedules(int $branchId, array $filters = []): array
    {
        $this->db->select('s.*, v.name AS vendor_name, u.name AS org_unit_name')->from(self::SCHEDULES . ' s')->join('vendor v', 'v.id = s.vendor_id')
            ->join('uni_org_units u', 'u.id = s.org_unit_id')->where('s.fk_branchID', $branchId);
        $this->filter($filters, ['status' => 's.status', 'vendor_id' => 's.vendor_id'], ['ids' => 's.id', 'unit_ids' => 's.org_unit_id']);

        return $this->db->order_by('s.id', 'DESC')->get()->result_array();
    }

    public function schedule(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::SCHEDULES . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->schedules($branchId, ['ids' => [$id]]) : [];

        return $rows[0] ?? null;
    }

    public function insertSchedule(array $row): int
    {
        $this->db->insert(self::SCHEDULES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateSchedule(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::SCHEDULES, $row);
    }

    public function scheduleBillExists(int $scheduleId, string $dueOn): bool
    {
        return $this->db->where('schedule_id', $scheduleId)->where('due_on', $dueOn)->count_all_results(self::BILLS) > 0;
    }

    // ---------------------------------------------------------------- payments

    /** Filters: ids, staff_id, status, pay_run. */
    public function expPayments(int $branchId, array $filters = [], int $limit = 500): array
    {
        $this->db->select("p.*, y.code AS year_code, TRIM(CONCAT(IFNULL(s.name, ''), ' ', IFNULL(s.surname, ''))) AS staff_name, s.employee_id, s.account_title, s.bank_account_no, s.bank_name,
            s.ifsc_code, m.name AS payment_mode_name", false)->from(self::PAYMENTS . ' p')->join('uni_fin_years y', 'y.id = p.year_id')->join('staff s', 's.id = p.staff_id')
            ->join('payment_modes m', 'm.id = p.payment_mode_id', 'left')->where('p.fk_branchID', $branchId);
        $this->filter($filters, ['staff_id' => 'p.staff_id', 'status' => 'p.status', 'pay_run' => 'p.pay_run'], ['ids' => 'p.id']);

        return $this->db->order_by('p.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function expPayment(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::PAYMENTS . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->expPayments($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    public function insertExpPayment(array $row, array $items): int
    {
        $this->db->insert(self::PAYMENTS, $row);
        $id = (int) $this->db->insert_id();
        foreach ($items as $i) {
            $this->db->insert(self::ITEMS, $i + ['payment_id' => $id]);
        }

        return $id;
    }

    public function updateExpPayment(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::PAYMENTS, $row);
    }

    public function paymentItems(int $paymentId): array
    {
        return $this->db->select('i.*, c.claim_no, a.advance_no, a.advance_kind')->from(self::ITEMS . ' i')->join(self::CLAIMS . ' c', 'c.id = i.claim_id', 'left')
            ->join(self::ADVANCES . ' a', 'a.id = i.advance_id', 'left')->where('i.payment_id', $paymentId)->order_by('i.id', 'ASC')->get()->result_array();
    }

    // ------------------------------------------------------------------- files

    /** $owner: request_id | claim_id | bill_id. */
    public function expFiles(string $owner, int $id): array
    {
        return $this->db->where($owner, $id)->order_by('id', 'ASC')->get(self::FILES)->result_array();
    }

    public function expFile(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::FILES)->row_array();

        return $row ?: null;
    }

    public function insertExpFile(array $row): int
    {
        $this->db->insert(self::FILES, $row);

        return (int) $this->db->insert_id();
    }

    // ----------------------------------------------------------------- reports

    /** Approved spend from claim and bill lines in [from, to] (approval date), grouped by unit / category. */
    public function spend(int $branchId, string $from, string $to): array
    {
        $claims = $this->db->select("c.org_unit_id, u.name AS org_unit_name, l.category_id, cat.code AS category_code, cat.name AS category_name, SUM(l.approved_amount) AS amount, 'claim' AS source", false)
            ->from(self::LINES . ' l')->join(self::CLAIMS . ' c', 'c.id = l.claim_id')->join('uni_org_units u', 'u.id = c.org_unit_id')->join(self::CATEGORIES . ' cat', 'cat.id = l.category_id')
            ->where('c.fk_branchID', $branchId)->where('c.status', 'approved')->where('DATE(c.approved_at) >=', $from)->where('DATE(c.approved_at) <=', $to)
            ->group_by(['c.org_unit_id', 'l.category_id'])->get()->result_array();
        $bills = $this->db->select("b.org_unit_id, u.name AS org_unit_name, l.category_id, cat.code AS category_code, cat.name AS category_name, SUM(l.budget_amount) AS amount, 'bill' AS source", false)
            ->from(self::BILL_LINES . ' l')->join(self::BILLS . ' b', 'b.id = l.bill_id')->join('uni_org_units u', 'u.id = b.org_unit_id')->join(self::CATEGORIES . ' cat', 'cat.id = l.category_id')
            ->where('b.fk_branchID', $branchId)->where('b.status', 'approved')->where('DATE(b.approved_at) >=', $from)->where('DATE(b.approved_at) <=', $to)
            ->group_by(['b.org_unit_id', 'l.category_id'])->get()->result_array();

        return array_merge($claims, $bills);
    }

    private function filter(array $filters, array $equal, array $in): void
    {
        foreach ($equal as $key => $column) {
            if (isset($filters[$key]) && $filters[$key] !== '' && $filters[$key] !== null) {
                $this->db->where($column, $filters[$key]);
            }
        }
        foreach ($in as $key => $column) {
            if (isset($filters[$key]) && is_array($filters[$key])) {
                $this->db->where_in($column, $filters[$key] === [] ? [0] : $filters[$key]);
            }
        }
    }
}
