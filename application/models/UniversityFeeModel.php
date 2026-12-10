<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFinanceModel.php';

/**
 * Tenant-DB access for university student finance (module U7; tenant
 * migration 20261210_021). The legacy fee tables (feetype,
 * fee_groups_feetype, categories) are read here; fee_receipt and
 * student_fees_master get one row per U7 receipt / allocation so the old
 * receipt screens and reports keep working, and are never deleted by U7.
 * Line amounts, allocations and fee status are written only through
 * UniversityFeeLedger.
 */
class UniversityFeeModel extends UniversityFinanceModel
{
    private const SETTINGS = 'uni_fee_settings';
    private const TYPE_RULES = 'uni_fee_type_rules';
    private const PLANS = 'uni_fee_plans';
    private const PLAN_PARTS = 'uni_fee_plan_parts';
    private const DEMANDS = 'uni_fee_demands';
    private const INSTALMENTS = 'uni_fee_instalments';
    private const LINES = 'uni_fee_demand_lines';
    private const CON_SCHEMES = 'uni_fee_concession_schemes';
    private const CON_SCHEME_TYPES = 'uni_fee_concession_scheme_types';
    private const CONCESSIONS = 'uni_fee_concessions';
    private const SCH_SCHEMES = 'uni_fee_scholarship_schemes';
    private const SCH_SCHEME_TYPES = 'uni_fee_scholarship_scheme_types';
    private const SCHOLARSHIPS = 'uni_fee_scholarships';
    private const POLICIES = 'uni_fee_refund_policies';
    private const SLABS = 'uni_fee_refund_policy_slabs';
    private const BATCHES = 'uni_fee_scholarship_batches';
    private const BATCH_ITEMS = 'uni_fee_scholarship_batch_items';
    private const RECEIPTS = 'uni_fee_receipts';
    private const ALLOCATIONS = 'uni_fee_receipt_allocations';
    private const ORDERS = 'uni_fee_online_orders';
    private const REFUNDS = 'uni_fee_refunds';
    private const REFUND_LINES = 'uni_fee_refund_lines';
    private const ADJUSTMENTS = 'uni_fee_adjustments';
    private const EVENTS = 'uni_fee_events';
    private const SERIES = 'uni_number_series';
    private const COUNTERS = 'uni_number_counters';

    /** Scheme tables by kind. */
    private const SCHEMES = ['concession' => [self::CON_SCHEMES, self::CON_SCHEME_TYPES], 'scholarship' => [self::SCH_SCHEMES, self::SCH_SCHEME_TYPES]];

    public function isAvailable(): bool
    {
        if (!parent::isAvailable()) {
            return false;
        }
        foreach ([self::SETTINGS, self::TYPE_RULES, self::PLANS, self::PLAN_PARTS, self::DEMANDS, self::INSTALMENTS, self::LINES, self::CON_SCHEMES, self::CON_SCHEME_TYPES,
            self::CONCESSIONS, self::SCH_SCHEMES, self::SCH_SCHEME_TYPES, self::SCHOLARSHIPS, self::POLICIES, self::SLABS, self::BATCHES, self::BATCH_ITEMS, self::RECEIPTS,
            self::ALLOCATIONS, self::ORDERS, self::REFUNDS, self::REFUND_LINES, self::ADJUSTMENTS, self::EVENTS, self::SERIES, self::COUNTERS,
            'feetype', 'fee_groups_feetype', 'fee_receipt', 'fee_receipt_info', 'student_fees_master', 'students', 'uni_student_academic', 'uni_semester_registrations', 'uni_programmes'] as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    // ----------------------------------------------------------- number series

    public function numberSeries(int $branchId, string $key): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('series_key', $key)->get(self::SERIES)->row_array();

        return $row ?: null;
    }

    public function saveNumberSeries(int $branchId, string $key, array $data): void
    {
        if ($this->numberSeries($branchId, $key) === null) {
            $this->db->insert(self::SERIES, $data + ['fk_branchID' => $branchId, 'series_key' => $key]);

            return;
        }
        $this->db->where('fk_branchID', $branchId)->where('series_key', $key)->update(self::SERIES, $data);
    }

    /** Next counter value for the scope; the counter row stays locked until commit. */
    public function nextCounter(int $seriesId, string $scopeKey): int
    {
        $this->db->query('INSERT IGNORE INTO ' . self::COUNTERS . ' (series_id, scope_key, last_number) VALUES (?, ?, 0)', [$seriesId, $scopeKey]);
        $row = $this->db->query('SELECT last_number FROM ' . self::COUNTERS . ' WHERE series_id = ? AND scope_key = ? FOR UPDATE', [$seriesId, $scopeKey])->row_array();
        $next = (int) ($row['last_number'] ?? 0) + 1;
        $this->db->query('UPDATE ' . self::COUNTERS . ' SET last_number = ? WHERE series_id = ? AND scope_key = ?', [$next, $seriesId, $scopeKey]);

        return $next;
    }

    public function numberTaken(int $branchId, string $key, string $value): bool
    {
        [$table, $column] = ['fee_refund' => [self::REFUNDS, 'refund_no'], 'fee_sch_batch' => [self::BATCHES, 'batch_no']][$key];

        return $this->db->where('fk_branchID', $branchId)->where($column, $value)->count_all_results($table) > 0;
    }

    public function yearCovering(int $branchId, string $date): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('start_date <=', $date)->where('end_date >=', $date)->limit(1)->get('uni_fin_years')->row_array();

        return $row ?: null;
    }

    /** Who gave the last approval of an M4 instance; the engine's own closing row (system) is skipped. */
    public function lastApprover(int $instanceId): ?array
    {
        $row = $this->db->select('actor_id, actor_type')->where('instance_id', $instanceId)->where('action', 'approve')->where('actor_type <>', 'system')->order_by('id', 'DESC')->limit(1)->get('uni_workflow_actions')->row_array();
        if (!$row) {
            $row = $this->db->select('submitted_by AS actor_id, submitted_by_type AS actor_type')->where('id', $instanceId)->get('uni_workflow_instances')->row_array();
        }

        return $row ?: null;
    }

    // ------------------------------------------------------------- settings

    public function feeSettings(int $branchId, bool $lock = false): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::SETTINGS . ' WHERE fk_branchID = ?' . ($lock ? ' FOR UPDATE' : ''), [$branchId])->row_array();

        return $row ?: null;
    }

    /** Makes the settings row when missing (it is the lock of every U7 write), then locks it. */
    public function lockFeeSettings(int $branchId): array
    {
        $this->db->query('INSERT IGNORE INTO ' . self::SETTINGS . ' (fk_branchID) VALUES (?)', [$branchId]);

        return $this->feeSettings($branchId, true);
    }

    public function saveFeeSettings(int $branchId, array $row): void
    {
        $this->db->query('INSERT IGNORE INTO ' . self::SETTINGS . ' (fk_branchID) VALUES (?)', [$branchId]);
        $this->db->where('fk_branchID', $branchId)->update(self::SETTINGS, $row);
    }

    /** First late fine slab with an amount (manage_fine): the starting late fee rule. */
    public function legacyFine(int $branchId): ?array
    {
        if (!$this->db->table_exists('manage_fine')) {
            return null;
        }
        $row = $this->db->where('fk_branchID', $branchId)->where('fine_amount >', 0)->order_by('fine_start_after_nodays', 'ASC')->limit(1)->get('manage_fine')->row_array();

        return $row ?: null;
    }

    // ------------------------------------------------------------ fee types

    public function feeTypes(int $branchId): array
    {
        return $this->db->select('f.id, f.type, f.code, f.fees_duration, f.is_active, f.extra_curricular_activity, r.refund_kind, r.income_role, r.concession_allowed, r.updated_at AS rule_updated_at')
            ->from('feetype f')->join(self::TYPE_RULES . ' r', 'r.feetype_id = f.id', 'left')->where('f.fk_branchID', $branchId)->order_by('f.type', 'ASC')->get()->result_array();
    }

    public function feeType(int $branchId, int $id): ?array
    {
        $row = $this->db->select('f.id, f.type, f.code, f.fees_duration, f.is_active, r.refund_kind, r.income_role, r.concession_allowed')
            ->from('feetype f')->join(self::TYPE_RULES . ' r', 'r.feetype_id = f.id', 'left')->where('f.fk_branchID', $branchId)->where('f.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** @return array<int, array> feetype id => rule */
    public function typeRules(array $feetypeIds): array
    {
        if ($feetypeIds === []) {
            return [];
        }

        return array_column($this->db->where_in('feetype_id', array_values(array_unique($feetypeIds)))->get(self::TYPE_RULES)->result_array(), null, 'feetype_id');
    }

    public function saveTypeRule(int $branchId, int $feetypeId, array $row): void
    {
        if ($this->db->where('feetype_id', $feetypeId)->count_all_results(self::TYPE_RULES) === 0) {
            $this->db->insert(self::TYPE_RULES, $row + ['feetype_id' => $feetypeId, 'fk_branchID' => $branchId]);

            return;
        }
        $this->db->where('feetype_id', $feetypeId)->update(self::TYPE_RULES, $row);
    }

    /**
     * Fee master rows of a class, academic year and category, as the legacy dues screens pick them (FeesCollectionModel::getFeesMasterDetails:
     * no category = category 0, extra-curricular rows left out), active rows only.
     */
    public function feeRows(int $branchId, int $classId, int $yearId, int $categoryId): array
    {
        return $this->db->select('g.id, g.class_id, g.feetype_id, g.fees_group_id, g.caragory_id, g.duration, g.session_id, g.due_date, g.amount, g.extra_curricular_activity, f.type AS feetype_name, f.code AS feetype_code')
            ->from('fee_groups_feetype g')->join('feetype f', 'f.id = g.feetype_id')
            ->where('g.fk_branchID', $branchId)->where('g.class_id', $classId)->where('g.session_id', $yearId)->where('g.caragory_id', $categoryId)
            ->where('g.extra_curricular_activity', 'No')->where('g.is_active', 'yes')->order_by('g.due_date', 'ASC')->order_by('g.id', 'ASC')->get()->result_array();
    }

    /** Extra-curricular fee rows assigned to the student for the year (assign_extracurricular), as FeesCollectionModel::extraCurricularFeesMasterDetails. */
    public function extraFeeRows(int $branchId, int $yearId, int $studentId): array
    {
        if (!$this->db->table_exists('assign_extracurricular')) {
            return [];
        }

        return $this->db->distinct()->select('g.id, g.class_id, g.feetype_id, g.fees_group_id, g.caragory_id, g.duration, g.session_id, g.due_date, g.amount, g.extra_curricular_activity, f.type AS feetype_name, f.code AS feetype_code')
            ->from('fee_groups_feetype g')->join('feetype f', 'f.id = g.feetype_id')->join('assign_extracurricular x', 'x.fk_fee_groups_feetype_id = g.id')
            ->where('x.fk_student_id', $studentId)->where('g.session_id', $yearId)->where('g.fk_branchID', $branchId)->where('g.is_active', 'yes')
            ->order_by('g.due_date', 'ASC')->order_by('g.id', 'ASC')->get()->result_array();
    }

    public function feeRow(int $branchId, int $id): ?array
    {
        $row = $this->db->select('g.*, f.type AS feetype_name')->from('fee_groups_feetype g')->join('feetype f', 'f.id = g.feetype_id')->where('g.fk_branchID', $branchId)->where('g.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Classes of programme semesters (U2 structure map) for the setup check. */
    public function semesterClasses(int $branchId): array
    {
        if (!$this->db->table_exists('uni_structure_map')) {
            return [];
        }

        return $this->db->query('SELECT pc.programme_id, pc.semester_no, pc.class_id, p.code AS programme_code, c.class AS class_name
            FROM uni_structure_map pc JOIN uni_programmes p ON p.id = pc.programme_id LEFT JOIN classes c ON c.id = pc.class_id
            WHERE p.fk_branchID = ? AND p.status = \'active\' ORDER BY p.code, pc.semester_no', [$branchId])->result_array();
    }

    public function feeRowCountsByClass(int $branchId, int $yearId): array
    {
        $rows = $this->db->select('class_id, COUNT(*) AS n, SUM(duration IN (\'monthly\',\'quarterly\')) AS periodic', false)->where('fk_branchID', $branchId)->where('session_id', $yearId)
            ->where('is_active', 'yes')->group_by('class_id')->get('fee_groups_feetype')->result_array();

        return array_column($rows, null, 'class_id');
    }

    public function academyYear(int $id): ?array
    {
        $row = $this->db->select('id, name, start_date, end_date')->where('id', $id)->get('academy_years')->row_array();

        return $row ?: null;
    }

    public function publishedCalendar(int $branchId, ?int $programmeId, int $yearId, string $term): ?array
    {
        if (!$this->db->table_exists('uni_term_calendars')) {
            return null;
        }
        $this->db->where('fk_branchID', $branchId)->where('academy_year_id', $yearId)->where('term', $term)->where('status', 'published');
        if ($programmeId !== null) {
            $this->db->group_start()->where('programme_id', $programmeId)->or_where('programme_id IS NULL', null, false)->group_end()->order_by('programme_id IS NULL', 'ASC', false);
        } else {
            $this->db->where('programme_id IS NULL', null, false);
        }
        $row = $this->db->limit(1)->get('uni_term_calendars')->row_array();

        return $row ?: null;
    }

    /** Document types (of those given) with an active M4 approval chain. */
    public function activeChains(int $branchId, array $documentTypes): array
    {
        return array_values(array_unique(array_column($this->db->select('document_type')->where('fk_branchID', $branchId)->where_in('document_type', $documentTypes)
            ->where('is_active', 1)->get('uni_workflow_definitions')->result_array(), 'document_type')));
    }

    /** Active posting rule roles per "module/event" for the U7 source modules. */
    public function feeRuleRoles(int $branchId): array
    {
        $out = [];
        foreach ($this->db->select('source_module, event, line_role')->where('fk_branchID', $branchId)->like('source_module', 'uni_fee', 'after')->where('status', 'active')
            ->get('uni_fin_posting_rules')->result_array() as $r) {
            $out[$r['source_module'] . '/' . $r['event']][] = $r['line_role'];
        }

        return $out;
    }

    public function hasReceiptPrefix(int $branchId): bool
    {
        $row = $this->db->select('receipt_prefix')->where('fk_branchID', $branchId)->get('fee_receipt_info')->row_array();

        return $row === null || trim((string) ($row['receipt_prefix'] ?? 'RC')) !== '';
    }

    // ---------------------------------------------------------------- plans

    public function plans(int $branchId): array
    {
        return $this->db->select('p.*, g.code AS programme_code')->from(self::PLANS . ' p')->join('uni_programmes g', 'g.id = p.programme_id', 'left')
            ->where('p.fk_branchID', $branchId)->order_by('p.name', 'ASC')->get()->result_array();
    }

    public function plan(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::PLANS)->row_array();

        return $row ?: null;
    }

    public function planParts(int $planId): array
    {
        return $this->db->where('plan_id', $planId)->order_by('part_no', 'ASC')->get(self::PLAN_PARTS)->result_array();
    }

    public function insertPlan(array $row): int
    {
        $this->db->insert(self::PLANS, $row);

        return (int) $this->db->insert_id();
    }

    public function updatePlan(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::PLANS, $row);
    }

    public function replacePlanParts(int $planId, array $parts): void
    {
        $this->db->where('plan_id', $planId)->delete(self::PLAN_PARTS);
        foreach ($parts as $part) {
            $this->db->insert(self::PLAN_PARTS, $part + ['plan_id' => $planId]);
        }
    }

    /** The most specific active plan for a programme semester (programme + semester, programme, semester, any), else null. */
    public function matchingPlan(int $branchId, ?int $programmeId, ?int $semesterNo): ?array
    {
        $rows = $this->db->where('fk_branchID', $branchId)->where('status', 'active')->get(self::PLANS)->result_array();
        $best = null;
        $bestScore = -1;
        foreach ($rows as $p) {
            $pp = $p['programme_id'] === null ? null : (int) $p['programme_id'];
            $ps = $p['semester_no'] === null ? null : (int) $p['semester_no'];
            if (($pp !== null && $pp !== $programmeId) || ($ps !== null && $ps !== $semesterNo) || ($pp === null && $ps === null)) {
                continue;
            }
            $score = ($pp !== null ? 2 : 0) + ($ps !== null ? 1 : 0);
            if ($score > $bestScore) {
                [$best, $bestScore] = [$p, $score];
            }
        }

        return $best;
    }

    // -------------------------------------------------------------- schemes

    public function schemes(string $kind, int $branchId, array $filters = []): array
    {
        $this->db->where('fk_branchID', $branchId);
        if (!empty($filters['status'])) {
            $this->db->where('status', $filters['status']);
        }

        return $this->db->order_by('code', 'ASC')->get(self::SCHEMES[$kind][0])->result_array();
    }

    public function scheme(string $kind, int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::SCHEMES[$kind][0])->row_array();

        return $row ?: null;
    }

    public function schemeCodeTaken(string $kind, int $branchId, string $code, int $exceptId = 0): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('code', $code)->where('id <>', $exceptId)->count_all_results(self::SCHEMES[$kind][0]) > 0;
    }

    public function insertScheme(string $kind, array $row): int
    {
        $this->db->insert(self::SCHEMES[$kind][0], $row);

        return (int) $this->db->insert_id();
    }

    public function updateScheme(string $kind, int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::SCHEMES[$kind][0], $row);
    }

    /** @return list<int> */
    public function schemeTypes(string $kind, int $schemeId): array
    {
        return array_map('intval', array_column($this->db->where('scheme_id', $schemeId)->get(self::SCHEMES[$kind][1])->result_array(), 'feetype_id'));
    }

    public function replaceSchemeTypes(string $kind, int $schemeId, array $feetypeIds): void
    {
        $this->db->where('scheme_id', $schemeId)->delete(self::SCHEMES[$kind][1]);
        foreach ($feetypeIds as $id) {
            $this->db->insert(self::SCHEMES[$kind][1], ['scheme_id' => $schemeId, 'feetype_id' => $id]);
        }
    }

    // ------------------------------------------------------- refund policies

    public function policies(int $branchId): array
    {
        return $this->db->where('fk_branchID', $branchId)->order_by('is_default', 'DESC')->order_by('name', 'ASC')->get(self::POLICIES)->result_array();
    }

    public function policy(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::POLICIES)->row_array();

        return $row ?: null;
    }

    public function defaultPolicy(int $branchId): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('status', 'active')->where('is_default', 1)->limit(1)->get(self::POLICIES)->row_array();

        return $row ?: null;
    }

    public function insertPolicy(array $row): int
    {
        $this->db->insert(self::POLICIES, $row);

        return (int) $this->db->insert_id();
    }

    public function updatePolicy(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::POLICIES, $row);
    }

    public function clearDefaultPolicy(int $branchId, int $exceptId): void
    {
        $this->db->where('fk_branchID', $branchId)->where('id <>', $exceptId)->update(self::POLICIES, ['is_default' => 0]);
    }

    public function slabs(int $policyId): array
    {
        return $this->db->where('policy_id', $policyId)->order_by('slab_no', 'ASC')->get(self::SLABS)->result_array();
    }

    public function replaceSlabs(int $policyId, array $slabs): void
    {
        $this->db->where('policy_id', $policyId)->delete(self::SLABS);
        foreach ($slabs as $slab) {
            $this->db->insert(self::SLABS, $slab + ['policy_id' => $policyId]);
        }
    }

    // ------------------------------------------------------------- students

    private function academicSelect(): void
    {
        $this->db->select('a.id, a.fk_branchID, a.student_id, a.enrolment_no, a.programme_id, a.current_semester_no, a.status, a.batch_academy_year_id,
                s.firstname, s.lastname, s.admission_no, s.category_id, s.mobileno, s.email, p.code AS programme_code, p.name AS programme_name, p.org_unit_id', false)
            ->from('uni_student_academic a')->join('students s', 's.id = a.student_id')->join('uni_programmes p', 'p.id = a.programme_id', 'left');
    }

    public function academic(int $branchId, int $id): ?array
    {
        $this->academicSelect();
        $row = $this->db->where('a.fk_branchID', $branchId)->where('a.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** The university record of a student (latest one), or null for school students. */
    public function academicOfStudent(int $branchId, int $studentId): ?array
    {
        $this->academicSelect();
        $row = $this->db->where('a.fk_branchID', $branchId)->where('a.student_id', $studentId)->order_by('a.id', 'DESC')->limit(1)->get()->row_array();

        return $row ?: null;
    }

    public function registration(int $branchId, int $id, bool $lock = false): ?array
    {
        $sql = 'SELECT r.*, a.student_id, a.programme_id, a.status AS academic_status FROM uni_semester_registrations r JOIN uni_student_academic a ON a.id = r.student_academic_id
            WHERE r.fk_branchID = ? AND r.id = ?' . ($lock ? ' FOR UPDATE' : '');
        $row = $this->db->query($sql, [$branchId, $id])->row_array();

        return $row ?: null;
    }

    public function updateRegistration(int $id, array $row): void
    {
        $this->db->where('id', $id)->update('uni_semester_registrations', $row);
    }

    /** Registrations (not cancelled) without a live semester demand. Filters: academy_year_id, term, programme_id, class_id. */
    public function registrationsWithoutDemand(int $branchId, array $filters, int $limit): array
    {
        $this->db->select('r.id')->from('uni_semester_registrations r')->join('uni_student_academic a', 'a.id = r.student_academic_id')
            ->join(self::DEMANDS . ' d', 'd.active_registration_id = r.id', 'left')
            ->where('r.fk_branchID', $branchId)->where('r.status <>', 'cancelled')->where('d.id IS NULL', null, false);
        foreach (['academy_year_id' => 'r.academy_year_id', 'term' => 'r.term', 'programme_id' => 'a.programme_id', 'class_id' => 'r.class_id'] as $key => $column) {
            if (isset($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }

        return array_map('intval', array_column($this->db->order_by('r.id', 'ASC')->limit($limit)->get()->result_array(), 'id'));
    }

    /** Registrations (not cancelled, not completed) with a live semester demand, for the daily fee status recheck. */
    public function registrationsWithDemand(int $branchId): array
    {
        return array_map('intval', array_column($this->db->select('d.id')->from(self::DEMANDS . ' d')->join('uni_semester_registrations r', 'r.id = d.active_registration_id')
            ->where('d.fk_branchID', $branchId)->where_in('r.status', ['provisional', 'registered'])->get()->result_array(), 'id'));
    }

    // -------------------------------------------------------------- demands

    public function insertDemand(array $row): int
    {
        $this->db->insert(self::DEMANDS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateDemand(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::DEMANDS, $row);
    }

    private function demandSelect(): void
    {
        $this->db->select('d.*, s.firstname, s.lastname, s.admission_no, a.enrolment_no, p.code AS programme_code, p.id AS programme_id, a.status AS academic_status,
                r.status AS registration_status, r.fee_status, r.term AS registration_term', false)
            ->from(self::DEMANDS . ' d')->join('students s', 's.id = d.student_id')->join('uni_student_academic a', 'a.id = d.student_academic_id')
            ->join('uni_programmes p', 'p.id = a.programme_id', 'left')->join('uni_semester_registrations r', 'r.id = d.registration_id', 'left');
    }

    public function demand(int $branchId, int $id, bool $lock = false): ?array
    {
        if ($lock) {
            $this->db->query('SELECT id FROM ' . self::DEMANDS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $this->demandSelect();
        $row = $this->db->where('d.fk_branchID', $branchId)->where('d.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function demandOfRegistration(int $registrationId): ?array
    {
        $row = $this->db->where('active_registration_id', $registrationId)->get(self::DEMANDS)->row_array();

        return $row ?: null;
    }

    /** Filters: student_academic_id, student_id, status, kind, academy_year_id, programme_id, semester_no, class_id; limit / offset. */
    public function demands(int $branchId, array $filters, int $limit = 200, int $offset = 0): array
    {
        $this->demandSelect();
        $this->db->where('d.fk_branchID', $branchId);
        foreach (['student_academic_id' => 'd.student_academic_id', 'student_id' => 'd.student_id', 'status' => 'd.status', 'kind' => 'd.kind', 'academy_year_id' => 'd.academy_year_id',
            'programme_id' => 'a.programme_id', 'semester_no' => 'd.semester_no', 'class_id' => 'd.class_id', 'category_id' => 'd.category_id'] as $key => $column) {
            if (isset($filters[$key])) {
                is_array($filters[$key]) ? $this->db->where_in($column, $filters[$key]) : $this->db->where($column, $filters[$key]);
            }
        }

        return $this->db->order_by('d.id', 'DESC')->limit($limit, $offset)->get()->result_array();
    }

    /** Open demands of a student record, oldest first. */
    public function openDemandIds(int $academicId): array
    {
        return array_map('intval', array_column($this->db->select('id')->where('student_academic_id', $academicId)->where('status', 'open')->order_by('id', 'ASC')->get(self::DEMANDS)->result_array(), 'id'));
    }

    // ---------------------------------------------------------------- lines

    public function lines(int $demandId, bool $lock = false): array
    {
        $sql = 'SELECT l.*, f.type AS feetype_name FROM ' . self::LINES . ' l LEFT JOIN feetype f ON f.id = l.feetype_id WHERE l.demand_id = ? ORDER BY l.due_date, l.id' . ($lock ? ' FOR UPDATE' : '');

        return $this->db->query($sql, [$demandId])->result_array();
    }

    /** @return array<int, array> id => line (with its demand's branch, student and status) */
    public function linesByIds(int $branchId, array $ids, bool $lock = false): array
    {
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_map('intval', $ids));
        $rows = $this->db->query('SELECT l.*, d.student_id, d.student_academic_id, d.status AS demand_status, d.academy_year_id FROM ' . self::LINES . ' l JOIN ' . self::DEMANDS . ' d ON d.id = l.demand_id
            WHERE l.fk_branchID = ? AND l.id IN (' . $in . ')' . ($lock ? ' FOR UPDATE' : ''), [$branchId])->result_array();

        return array_column($rows, null, 'id');
    }

    public function insertLine(array $row): int
    {
        $this->db->insert(self::LINES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateLine(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::LINES, $row);
    }

    public function instalments(int $demandId, string $state = 'active'): array
    {
        return $this->db->where('demand_id', $demandId)->where('state', $state)->order_by('instalment_no', 'ASC')->get(self::INSTALMENTS)->result_array();
    }

    public function insertInstalment(array $row): int
    {
        $this->db->insert(self::INSTALMENTS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateInstalment(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::INSTALMENTS, $row);
    }

    public function setInstalmentState(int $demandId, string $from, string $to): void
    {
        $this->db->where('demand_id', $demandId)->where('state', $from)->update(self::INSTALMENTS, ['state' => $to]);
    }

    public function deleteProposedInstalments(int $demandId): void
    {
        $this->db->where('demand_id', $demandId)->where('state', 'proposed')->delete(self::INSTALMENTS);
    }

    // ---------------------------------------------------------- adjustments

    public function insertAdjustment(array $row): int
    {
        $this->db->insert(self::ADJUSTMENTS, $row);

        return (int) $this->db->insert_id();
    }

    public function adjustmentsOfLines(array $lineIds): array
    {
        if ($lineIds === []) {
            return [];
        }

        return $this->db->where_in('line_id', $lineIds)->order_by('id', 'ASC')->get(self::ADJUSTMENTS)->result_array();
    }

    /** @return array<int, int-string> line id => net adjustment amount of the kinds, for one source column (concession_id / scholarship_id / refund_id) */
    public function adjustmentTotals(string $sourceColumn, int $sourceId, array $kinds): array
    {
        $rows = $this->db->select('line_id, SUM(amount) AS total')->where($sourceColumn, $sourceId)->where_in('kind', $kinds)->group_by('line_id')->get(self::ADJUSTMENTS)->result_array();

        return array_column($rows, 'total', 'line_id');
    }

    /** @return array<int, int-string> scholarship id => deferral still standing on the line */
    public function deferralsOfLine(int $lineId): array
    {
        $rows = $this->db->select('scholarship_id, SUM(amount) AS total')->where('line_id', $lineId)->where_in('kind', ['deferral', 'deferral_end'])
            ->where('scholarship_id IS NOT NULL', null, false)->group_by('scholarship_id')->order_by('scholarship_id', 'DESC')->get(self::ADJUSTMENTS)->result_array();

        return array_column($rows, 'total', 'scholarship_id');
    }

    // ------------------------------------------------------------- receipts

    public function insertReceipt(array $row): int
    {
        $this->db->insert(self::RECEIPTS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateReceipt(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::RECEIPTS, $row);
    }

    public function receipt(int $branchId, int $id, bool $lock = false): ?array
    {
        $row = $this->db->query('SELECT r.*, s.firstname, s.lastname, s.admission_no, a.enrolment_no FROM ' . self::RECEIPTS . ' r JOIN students s ON s.id = r.student_id
            JOIN uni_student_academic a ON a.id = r.student_academic_id WHERE r.fk_branchID = ? AND r.id = ?' . ($lock ? ' FOR UPDATE' : ''), [$branchId, $id])->row_array();

        return $row ?: null;
    }

    /** Filters: student_academic_id, student_id, from, to, mode, status, source, account_role, batch_id. */
    public function receipts(int $branchId, array $filters, int $limit = 500): array
    {
        $this->db->select('r.*, s.firstname, s.lastname, s.admission_no, a.enrolment_no')->from(self::RECEIPTS . ' r')->join('students s', 's.id = r.student_id')
            ->join('uni_student_academic a', 'a.id = r.student_academic_id')->where('r.fk_branchID', $branchId);
        foreach (['student_academic_id' => 'r.student_academic_id', 'student_id' => 'r.student_id', 'mode' => 'r.mode', 'status' => 'r.status', 'source' => 'r.source',
            'account_role' => 'r.account_role', 'batch_id' => 'r.batch_id'] as $key => $column) {
            if (isset($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }
        if (isset($filters['from'])) {
            $this->db->where('r.receipt_date >=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $this->db->where('r.receipt_date <=', $filters['to']);
        }

        return $this->db->order_by('r.receipt_date', 'DESC')->order_by('r.id', 'DESC')->limit($limit)->get()->result_array();
    }

    /** Active receipts of a student record holding advance, oldest first, locked. */
    public function advanceReceipts(int $academicId, bool $lock = true): array
    {
        return $this->db->query('SELECT * FROM ' . self::RECEIPTS . ' WHERE student_academic_id = ? AND status = \'active\' AND unallocated > 0 ORDER BY receipt_date, id' . ($lock ? ' FOR UPDATE' : ''), [$academicId])->result_array();
    }

    public function advanceTotal(int $academicId): string
    {
        return (string) ($this->db->select('COALESCE(SUM(unallocated), 0) AS t', false)->where('student_academic_id', $academicId)->where('status', 'active')->get(self::RECEIPTS)->row()->t ?? '0');
    }

    public function insertAllocation(array $row): int
    {
        $this->db->insert(self::ALLOCATIONS, $row);

        return (int) $this->db->insert_id();
    }

    public function setAllocationPosting(array $ids, int $postingId): void
    {
        if ($ids !== []) {
            $this->db->where_in('id', $ids)->update(self::ALLOCATIONS, ['posting_id' => $postingId]);
        }
    }

    public function allocationsOfReceipt(int $receiptId): array
    {
        return $this->db->select('x.*, l.description, l.feetype_id, l.line_kind, l.fee_group_feetype_id, l.demand_id')->from(self::ALLOCATIONS . ' x')->join(self::LINES . ' l', 'l.id = x.line_id')
            ->where('x.receipt_id', $receiptId)->order_by('x.id', 'ASC')->get()->result_array();
    }

    public function allocationsOfLines(array $lineIds): array
    {
        if ($lineIds === []) {
            return [];
        }

        return $this->db->where_in('line_id', $lineIds)->order_by('id', 'ASC')->get(self::ALLOCATIONS)->result_array();
    }

    /** @return array<int, int-string> receipt id => net allocated to one line */
    public function netAllocatedByReceipt(int $lineId): array
    {
        $rows = $this->db->select('receipt_id, SUM(amount) AS total')->where('line_id', $lineId)->group_by('receipt_id')->order_by('receipt_id', 'DESC')->get(self::ALLOCATIONS)->result_array();

        return array_column($rows, 'total', 'receipt_id');
    }

    // --------------------------------------------------------------- legacy

    /**
     * The next number of the legacy receipt series, exactly as main_helper receiptNumber(): prefix of fee_receipt_info, then the digits at the
     * end of the branch's last fee_receipt number + 1 (same width), or the start number. Null when no prefix is set (receiptNumber() returns false).
     */
    public function nextLegacyReceiptNo(int $branchId): ?string
    {
        $info = $this->db->where('fk_branchID', $branchId)->get('fee_receipt_info')->row_array() ?: [];
        $prefix = trim((string) ($info['receipt_prefix'] ?? 'RC'));
        $start = trim((string) ($info['recipt_start_number'] ?? '0001'));
        if ($prefix === '') {
            return null;
        }
        $last = $this->db->query('SELECT receipt_no FROM fee_receipt WHERE fk_branchID = ? ORDER BY id DESC LIMIT 1 FOR UPDATE', [$branchId])->row_array();
        if ($last && trim((string) $last['receipt_no']) !== '' && preg_match('/(\d+)$/', trim((string) $last['receipt_no']), $m)) {
            return $prefix . str_pad((string) ((int) $m[1] + 1), strlen($m[1]), '0', STR_PAD_LEFT);
        }

        return $prefix . $start;
    }

    public function insertLegacyReceipt(array $row): int
    {
        $this->db->insert('fee_receipt', $row);

        return (int) $this->db->insert_id();
    }

    public function updateLegacyReceipt(int $id, array $row): void
    {
        $this->db->where('id', $id)->update('fee_receipt', $row);
    }

    public function legacyReceipt(int $id): ?array
    {
        $row = $this->db->where('id', $id)->get('fee_receipt')->row_array();

        return $row ?: null;
    }

    public function insertLegacyMaster(array $row): int
    {
        $this->db->insert('student_fees_master', $row);

        return (int) $this->db->insert_id();
    }

    public function zeroLegacyMasters(int $legacyReceiptId): void
    {
        $this->db->where('fk_receipt_id', $legacyReceiptId)->update('student_fees_master', ['amount' => 0, 'late_fine' => 0, 'is_active' => 'no']);
    }

    public function legacyMasterTotal(int $legacyReceiptId): string
    {
        return (string) ($this->db->select('COALESCE(SUM(amount), 0) AS t', false)->where('fk_receipt_id', $legacyReceiptId)->get('student_fees_master')->row()->t ?? '0');
    }

    // ---------------------------------------------------------- online orders

    public function insertOrder(array $row): int
    {
        $this->db->insert(self::ORDERS, $row);

        return (int) $this->db->insert_id();
    }

    public function order(string $orderId, bool $lock = false): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::ORDERS . ' WHERE order_id = ?' . ($lock ? ' FOR UPDATE' : ''), [$orderId])->row_array();

        return $row ?: null;
    }

    public function updateOrder(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::ORDERS, $row);
    }

    public function recentOrderCount(int $studentId): int
    {
        return (int) $this->db->query('SELECT COUNT(*) AS c FROM ' . self::ORDERS . ' WHERE student_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)', [$studentId])->row()->c;
    }

    public function ordersOfStudent(int $studentId, int $limit = 50): array
    {
        return $this->db->where('student_id', $studentId)->order_by('id', 'DESC')->limit($limit)->get(self::ORDERS)->result_array();
    }

    // ----------------------------------------------------------- concessions

    public function insertConcession(array $row): int
    {
        $this->db->insert(self::CONCESSIONS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateConcession(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::CONCESSIONS, $row);
    }

    public function concession(int $branchId, int $id, bool $lock = false): ?array
    {
        if ($lock) {
            $this->db->query('SELECT id FROM ' . self::CONCESSIONS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $row = $this->db->select('c.*, x.code AS scheme_code, x.name AS scheme_name, x.kind AS scheme_kind, x.calc, x.value, x.cap_per_semester, x.needs_approval,
                s.firstname, s.lastname, s.admission_no, s.category_id, a.enrolment_no, p.org_unit_id', false)
            ->from(self::CONCESSIONS . ' c')->join(self::CON_SCHEMES . ' x', 'x.id = c.scheme_id')->join('students s', 's.id = c.student_id')
            ->join('uni_student_academic a', 'a.id = c.student_academic_id')->join('uni_programmes p', 'p.id = a.programme_id', 'left')
            ->where('c.fk_branchID', $branchId)->where('c.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Filters: student_academic_id, scheme_id, status. */
    public function concessions(int $branchId, array $filters): array
    {
        $this->db->select('c.*, x.code AS scheme_code, x.name AS scheme_name, x.kind AS scheme_kind, s.firstname, s.lastname, s.category_id, a.enrolment_no', false)
            ->from(self::CONCESSIONS . ' c')->join(self::CON_SCHEMES . ' x', 'x.id = c.scheme_id')->join('students s', 's.id = c.student_id')
            ->join('uni_student_academic a', 'a.id = c.student_academic_id')->where('c.fk_branchID', $branchId);
        foreach (['student_academic_id' => 'c.student_academic_id', 'scheme_id' => 'c.scheme_id', 'status' => 'c.status'] as $key => $column) {
            if (isset($filters[$key])) {
                is_array($filters[$key]) ? $this->db->where_in($column, $filters[$key]) : $this->db->where($column, $filters[$key]);
            }
        }

        return $this->db->order_by('c.id', 'DESC')->get()->result_array();
    }

    // ---------------------------------------------------------- scholarships

    public function insertScholarship(array $row): int
    {
        $this->db->insert(self::SCHOLARSHIPS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateScholarship(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::SCHOLARSHIPS, $row);
    }

    public function scholarship(int $branchId, int $id, bool $lock = false): ?array
    {
        if ($lock) {
            $this->db->query('SELECT id FROM ' . self::SCHOLARSHIPS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $row = $this->db->select('w.*, x.code AS scheme_code, x.name AS scheme_name, x.source, x.payee, x.fund_id, x.post_as, x.defer_while_pending, x.max_amount,
                s.firstname, s.lastname, s.admission_no, s.category_id, a.enrolment_no, p.org_unit_id', false)
            ->from(self::SCHOLARSHIPS . ' w')->join(self::SCH_SCHEMES . ' x', 'x.id = w.scheme_id')->join('students s', 's.id = w.student_id')
            ->join('uni_student_academic a', 'a.id = w.student_academic_id')->join('uni_programmes p', 'p.id = a.programme_id', 'left')
            ->where('w.fk_branchID', $branchId)->where('w.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Filters: student_academic_id, scheme_id, status, academy_year_id, source, portal_app_id. */
    public function scholarships(int $branchId, array $filters): array
    {
        $this->db->select('w.*, x.code AS scheme_code, x.name AS scheme_name, x.source, x.payee, s.firstname, s.lastname, s.category_id, a.enrolment_no', false)
            ->from(self::SCHOLARSHIPS . ' w')->join(self::SCH_SCHEMES . ' x', 'x.id = w.scheme_id')->join('students s', 's.id = w.student_id')
            ->join('uni_student_academic a', 'a.id = w.student_academic_id')->where('w.fk_branchID', $branchId);
        foreach (['student_academic_id' => 'w.student_academic_id', 'scheme_id' => 'w.scheme_id', 'status' => 'w.status', 'academy_year_id' => 'w.academy_year_id',
            'source' => 'x.source', 'portal_app_id' => 'w.portal_app_id'] as $key => $column) {
            if (isset($filters[$key])) {
                is_array($filters[$key]) ? $this->db->where_in($column, $filters[$key]) : $this->db->where($column, $filters[$key]);
            }
        }

        return $this->db->order_by('w.id', 'DESC')->get()->result_array();
    }

    public function liveAwardExists(int $schemeId, int $academicId, int $yearId, int $exceptId = 0): bool
    {
        return $this->db->where('scheme_id', $schemeId)->where('student_academic_id', $academicId)->where('academy_year_id', $yearId)->where('id <>', $exceptId)
            ->where_not_in('status', ['rejected', 'cancelled'])->count_all_results(self::SCHOLARSHIPS) > 0;
    }

    public function insertBatch(array $row): int
    {
        $this->db->insert(self::BATCHES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateBatch(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::BATCHES, $row);
    }

    public function batch(int $branchId, int $id, bool $lock = false): ?array
    {
        $row = $this->db->query('SELECT b.*, x.code AS scheme_code, x.name AS scheme_name FROM ' . self::BATCHES . ' b JOIN ' . self::SCH_SCHEMES . ' x ON x.id = b.scheme_id
            WHERE b.fk_branchID = ? AND b.id = ?' . ($lock ? ' FOR UPDATE' : ''), [$branchId, $id])->row_array();

        return $row ?: null;
    }

    public function batches(int $branchId, array $filters): array
    {
        $this->db->select('b.*, x.code AS scheme_code, x.name AS scheme_name')->from(self::BATCHES . ' b')->join(self::SCH_SCHEMES . ' x', 'x.id = b.scheme_id')->where('b.fk_branchID', $branchId);
        if (isset($filters['scheme_id'])) {
            $this->db->where('b.scheme_id', $filters['scheme_id']);
        }

        return $this->db->order_by('b.id', 'DESC')->get()->result_array();
    }

    public function insertBatchItem(array $row): int
    {
        $this->db->insert(self::BATCH_ITEMS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateBatchItem(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::BATCH_ITEMS, $row);
    }

    public function batchItems(int $batchId): array
    {
        return $this->db->select('i.*, w.student_id, w.student_academic_id, w.portal_app_id, s.firstname, s.lastname, a.enrolment_no')->from(self::BATCH_ITEMS . ' i')
            ->join(self::SCHOLARSHIPS . ' w', 'w.id = i.scholarship_id')->join('students s', 's.id = w.student_id')->join('uni_student_academic a', 'a.id = w.student_academic_id')
            ->where('i.batch_id', $batchId)->order_by('i.id', 'ASC')->get()->result_array();
    }

    // --------------------------------------------------------------- refunds

    public function insertRefund(array $row): int
    {
        $this->db->insert(self::REFUNDS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateRefund(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::REFUNDS, $row);
    }

    public function refund(int $branchId, int $id, bool $lock = false): ?array
    {
        if ($lock) {
            $this->db->query('SELECT id FROM ' . self::REFUNDS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $row = $this->db->select('f.*, s.firstname, s.lastname, s.admission_no, a.enrolment_no, p.org_unit_id')->from(self::REFUNDS . ' f')->join('students s', 's.id = f.student_id')
            ->join('uni_student_academic a', 'a.id = f.student_academic_id')->join('uni_programmes p', 'p.id = a.programme_id', 'left')
            ->where('f.fk_branchID', $branchId)->where('f.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Filters: student_academic_id, status, kind. */
    public function refunds(int $branchId, array $filters): array
    {
        $this->db->select('f.*, s.firstname, s.lastname, a.enrolment_no')->from(self::REFUNDS . ' f')->join('students s', 's.id = f.student_id')
            ->join('uni_student_academic a', 'a.id = f.student_academic_id')->where('f.fk_branchID', $branchId);
        foreach (['student_academic_id' => 'f.student_academic_id', 'status' => 'f.status', 'kind' => 'f.kind'] as $key => $column) {
            if (isset($filters[$key])) {
                is_array($filters[$key]) ? $this->db->where_in($column, $filters[$key]) : $this->db->where($column, $filters[$key]);
            }
        }

        return $this->db->order_by('f.id', 'DESC')->get()->result_array();
    }

    public function openRefundFor(int $academicId, ?int $registrationId): ?array
    {
        $this->db->where('student_academic_id', $academicId)->where_in('status', ['draft', 'in_approval', 'approved']);
        if ($registrationId !== null) {
            $this->db->where('registration_id', $registrationId);
        }
        $row = $this->db->limit(1)->get(self::REFUNDS)->row_array();

        return $row ?: null;
    }

    public function refundLines(int $refundId): array
    {
        return $this->db->select('x.*, l.description, l.feetype_id, r.receipt_no')->from(self::REFUND_LINES . ' x')->join(self::LINES . ' l', 'l.id = x.line_id', 'left')
            ->join(self::RECEIPTS . ' r', 'r.id = x.receipt_id', 'left')->where('x.refund_id', $refundId)->order_by('x.id', 'ASC')->get()->result_array();
    }

    public function replaceRefundLines(int $refundId, array $lines): void
    {
        $this->db->where('refund_id', $refundId)->delete(self::REFUND_LINES);
        foreach ($lines as $line) {
            $this->db->insert(self::REFUND_LINES, $line + ['refund_id' => $refundId]);
        }
    }

    // ---------------------------------------------------------------- events

    public function addEvent(array $row): void
    {
        $this->db->insert(self::EVENTS, $row);
    }

    public function events(int $academicId, int $limit = 300): array
    {
        return $this->db->where('student_academic_id', $academicId)->order_by('id', 'DESC')->limit($limit)->get(self::EVENTS)->result_array();
    }

    // --------------------------------------------------------------- reports

    /** Lines of open demands with their demand and student, for dues reports. */
    public function openLines(int $branchId, array $filters): array
    {
        $this->db->select('l.id, l.demand_id, l.line_kind, l.feetype_id, l.due_date, l.amount, l.concession, l.scholarship, l.written_off, l.paid, l.deferred, d.student_id, d.student_academic_id,
                d.semester_no, d.academy_year_id, d.category_id, d.kind AS demand_kind, a.programme_id, p.code AS programme_code, s.firstname, s.lastname, s.admission_no, a.enrolment_no', false)
            ->from(self::LINES . ' l')->join(self::DEMANDS . ' d', 'd.id = l.demand_id')->join('uni_student_academic a', 'a.id = d.student_academic_id')
            ->join('uni_programmes p', 'p.id = a.programme_id', 'left')->join('students s', 's.id = d.student_id')
            ->where('d.fk_branchID', $branchId)->where('d.status', 'open')->where('l.status', 'active');
        foreach (['programme_id' => 'a.programme_id', 'semester_no' => 'd.semester_no', 'category_id' => 'd.category_id', 'academy_year_id' => 'd.academy_year_id'] as $key => $column) {
            if (isset($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }

        return $this->db->order_by('d.student_academic_id', 'ASC')->order_by('l.due_date', 'ASC')->get()->result_array();
    }

    /** Net allocations per fee type and income kind for receipts in a date range. */
    public function incomeByFeeType(int $branchId, string $from, string $to): array
    {
        return $this->db->query('SELECT l.feetype_id, f.type AS feetype_name, l.line_kind, SUM(x.amount) AS amount FROM ' . self::ALLOCATIONS . ' x
            JOIN ' . self::RECEIPTS . ' r ON r.id = x.receipt_id JOIN ' . self::LINES . ' l ON l.id = x.line_id LEFT JOIN feetype f ON f.id = l.feetype_id
            WHERE x.fk_branchID = ? AND DATE(x.created_at) BETWEEN ? AND ? GROUP BY l.feetype_id, f.type, l.line_kind ORDER BY f.type', [$branchId, $from, $to])->result_array();
    }

    /** Consistency: lines whose stored paid differs from their net allocations, and whose concession / scholarship / write-off / deferral differ from adjustments. */
    public function lineMismatches(int $branchId): array
    {
        return $this->db->query('SELECT l.id, l.demand_id, l.paid, l.concession, l.scholarship, l.written_off, l.deferred, l.refunded,
                COALESCE((SELECT SUM(x.amount) FROM ' . self::ALLOCATIONS . ' x WHERE x.line_id = l.id), 0) AS allocated,
                COALESCE((SELECT SUM(a.amount) FROM ' . self::ADJUSTMENTS . ' a WHERE a.line_id = l.id AND a.kind = \'concession\'), 0) AS adj_concession,
                COALESCE((SELECT SUM(a.amount) FROM ' . self::ADJUSTMENTS . ' a WHERE a.line_id = l.id AND a.kind = \'scholarship\'), 0) AS adj_scholarship,
                COALESCE((SELECT SUM(a.amount) FROM ' . self::ADJUSTMENTS . ' a WHERE a.line_id = l.id AND a.kind IN (\'write_off\',\'late_fee_waiver\')), 0) AS adj_written_off,
                COALESCE((SELECT SUM(a.amount) FROM ' . self::ADJUSTMENTS . ' a WHERE a.line_id = l.id AND a.kind IN (\'deferral\',\'deferral_end\')), 0) AS adj_deferred,
                COALESCE((SELECT SUM(a.amount) FROM ' . self::ADJUSTMENTS . ' a WHERE a.line_id = l.id AND a.kind = \'refund\'), 0) AS adj_refunded
            FROM ' . self::LINES . ' l WHERE l.fk_branchID = ?
            HAVING allocated <> l.paid OR adj_concession <> l.concession OR adj_scholarship <> l.scholarship OR adj_written_off <> l.written_off OR adj_deferred <> l.deferred OR adj_refunded <> l.refunded',
            [$branchId])->result_array();
    }

    /** Consistency: receipts whose amount differs from allocations + advance + money refunded out of them, or whose legacy row amount differs. */
    public function receiptMismatches(int $branchId): array
    {
        return $this->db->query('SELECT r.id, r.receipt_no, r.status, r.amount, r.unallocated, r.legacy_receipt_id, fr.receipt_amount AS legacy_amount,
                COALESCE((SELECT SUM(x.amount) FROM ' . self::ALLOCATIONS . ' x WHERE x.receipt_id = r.id), 0) AS allocated,
                COALESCE((SELECT SUM(fl.amount) FROM ' . self::REFUND_LINES . ' fl JOIN ' . self::REFUNDS . ' f ON f.id = fl.refund_id
                    WHERE fl.receipt_id = r.id AND f.status IN (\'approved\', \'paid\')), 0) AS refunded_out
            FROM ' . self::RECEIPTS . ' r LEFT JOIN fee_receipt fr ON fr.id = r.legacy_receipt_id WHERE r.fk_branchID = ?
            HAVING (r.status = \'active\' AND (allocated + r.unallocated + refunded_out <> r.amount OR legacy_amount IS NULL OR legacy_amount <> r.amount))
                OR (r.status = \'cancelled\' AND (allocated <> 0 OR r.unallocated <> 0))', [$branchId])->result_array();
    }

    /** Consistency: counter / online receipts whose voucher amount differs from the receipt, and batches whose voucher differs from the batch. */
    public function postingMismatches(int $branchId): array
    {
        return array_merge(
            $this->db->query('SELECT \'receipt\' AS kind, r.id, r.receipt_no AS ref, r.amount, p.amount AS posted FROM ' . self::RECEIPTS . ' r LEFT JOIN uni_fin_postings p ON p.id = r.posting_id
                WHERE r.fk_branchID = ? AND r.source <> \'scholarship_batch\' AND (p.id IS NULL OR p.amount <> r.amount)', [$branchId])->result_array(),
            $this->db->query('SELECT \'batch\' AS kind, b.id, b.batch_no AS ref, b.amount, p.amount AS posted FROM ' . self::BATCHES . ' b LEFT JOIN uni_fin_postings p ON p.id = b.posting_id
                WHERE b.fk_branchID = ? AND (p.id IS NULL OR p.amount <> b.amount)', [$branchId])->result_array()
        );
    }

    /** Students holding advance. */
    public function advances(int $branchId): array
    {
        return $this->db->query('SELECT r.student_academic_id, r.student_id, s.firstname, s.lastname, a.enrolment_no, SUM(r.unallocated) AS advance FROM ' . self::RECEIPTS . ' r
            JOIN students s ON s.id = r.student_id JOIN uni_student_academic a ON a.id = r.student_academic_id
            WHERE r.fk_branchID = ? AND r.status = \'active\' GROUP BY r.student_academic_id, r.student_id, s.firstname, s.lastname, a.enrolment_no HAVING advance > 0 ORDER BY advance DESC', [$branchId])->result_array();
    }

    public function demandTotalMismatches(int $branchId): array
    {
        return $this->db->query('SELECT d.id, d.total_amount, COALESCE((SELECT SUM(l.amount) FROM ' . self::LINES . ' l WHERE l.demand_id = d.id AND l.status = \'active\'), 0) AS lines_total
            FROM ' . self::DEMANDS . ' d WHERE d.fk_branchID = ? HAVING lines_total <> d.total_amount', [$branchId])->result_array();
    }

    /** True when a fee type or fee master row is used by a U7 demand line or scheme (guards for the legacy delete screens). */
    public function feeTypeUsed(int $feetypeId): bool
    {
        return $this->db->where('feetype_id', $feetypeId)->count_all_results(self::LINES) > 0
            || $this->db->where('feetype_id', $feetypeId)->count_all_results(self::CON_SCHEME_TYPES) > 0
            || $this->db->where('feetype_id', $feetypeId)->count_all_results(self::SCH_SCHEME_TYPES) > 0;
    }
}
