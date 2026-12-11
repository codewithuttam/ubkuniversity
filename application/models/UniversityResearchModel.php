<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultyModel.php';

/**
 * Tenant-DB access for research projects and grants (module M13; tenant
 * migration 20261210_024). Extends the U11a faculty model because M13 keeps
 * the U11a output register (uni_research_outputs) as the one publication
 * register. uni_fin_projects (M5) stays the project master; M13 writes it for
 * projects of type research / grant / consultancy. uni_rsh_ipr_events is
 * append-only (triggers).
 */
class UniversityResearchModel extends UniversityFacultyModel
{
    public const RSH_SETTINGS = 'uni_rsh_settings';
    public const AGENCIES = 'uni_rsh_agencies';
    public const HEAD_TYPES = 'uni_rsh_head_types';
    public const HEAD_MAP = 'uni_rsh_head_type_budget_heads';
    public const PROPOSALS = 'uni_rsh_proposals';
    public const PROPOSAL_PEOPLE = 'uni_rsh_proposal_people';
    public const PROPOSAL_HEADS = 'uni_rsh_proposal_heads';
    public const PROJECTS = 'uni_rsh_projects';
    public const PEOPLE = 'uni_rsh_project_people';
    public const PROJECT_HEADS = 'uni_rsh_project_heads';
    public const RECEIPTS = 'uni_rsh_receipts';
    public const REVISIONS = 'uni_rsh_revisions';
    public const REVISION_LINES = 'uni_rsh_revision_lines';
    public const CLEARANCES = 'uni_rsh_clearances';
    public const DOCS = 'uni_rsh_documents';
    public const RATES = 'uni_rsh_fellowship_rates';
    public const ENGAGEMENTS = 'uni_rsh_engagements';
    public const PAY_SHEETS = 'uni_rsh_pay_sheets';
    public const PAY_LINES = 'uni_rsh_pay_lines';
    public const UTIL_RUNS = 'uni_rsh_utilisation_runs';
    public const UCS = 'uni_rsh_ucs';
    public const UC_LINES = 'uni_rsh_uc_lines';
    public const REFUNDS = 'uni_rsh_refunds';
    public const CONSULTANCIES = 'uni_rsh_consultancies';
    public const CONSULTANTS = 'uni_rsh_consultants';
    public const INVOICES = 'uni_rsh_cons_invoices';
    public const CONS_RECEIPTS = 'uni_rsh_cons_receipts';
    public const DISTRIBUTIONS = 'uni_rsh_distributions';
    public const DIST_LINES = 'uni_rsh_distribution_lines';
    public const IPRS = 'uni_rsh_iprs';
    public const INVENTORS = 'uni_rsh_ipr_inventors';
    public const IPR_EVENTS = 'uni_rsh_ipr_events';
    public const LICENCES = 'uni_rsh_ipr_licences';
    public const ROYALTIES = 'uni_rsh_royalty_receipts';
    public const OUTPUT_IDS = 'uni_rsh_output_ids';
    public const AUTHOR_STUDENTS = 'uni_rsh_author_students';
    public const OUTPUT_LINKS = 'uni_rsh_output_links';
    public const IMPORTS = 'uni_rsh_imports';
    public const IMPORT_ROWS = 'uni_rsh_import_rows';
    public const CENTRES = 'uni_rsh_centres';
    public const CENTRE_MEMBERS = 'uni_rsh_centre_members';
    public const CENTRE_ASSETS = 'uni_rsh_centre_assets';
    public const LINE_PROJECTS = 'proc_requisition_line_projects';
    public const FIN_PROJECTS = 'uni_fin_projects';

    private const RSH_ALL = [self::RSH_SETTINGS, self::AGENCIES, self::HEAD_TYPES, self::HEAD_MAP, self::PROPOSALS, self::PROPOSAL_PEOPLE, self::PROPOSAL_HEADS, self::PROJECTS,
        self::PEOPLE, self::PROJECT_HEADS, self::RECEIPTS, self::REVISIONS, self::REVISION_LINES, self::CLEARANCES, self::DOCS, self::RATES, self::ENGAGEMENTS, self::PAY_SHEETS,
        self::PAY_LINES, self::UTIL_RUNS, self::UCS, self::UC_LINES, self::REFUNDS, self::CONSULTANCIES, self::CONSULTANTS, self::INVOICES, self::CONS_RECEIPTS, self::DISTRIBUTIONS,
        self::DIST_LINES, self::IPRS, self::INVENTORS, self::IPR_EVENTS, self::LICENCES, self::ROYALTIES, self::OUTPUT_IDS, self::AUTHOR_STUDENTS, self::OUTPUT_LINKS, self::IMPORTS,
        self::IMPORT_ROWS, self::CENTRES, self::CENTRE_MEMBERS, self::CENTRE_ASSETS, self::LINE_PROJECTS];

    public function isRshAvailable(): bool
    {
        if (!parent::isAvailable()) {
            return false;
        }
        foreach (array_merge(self::RSH_ALL, [self::FIN_PROJECTS, 'uni_fin_postings', 'uni_fin_entry_dimensions', 'students', 'assets']) as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    /** Locks the branch's M13 settings row (created when missing); every M13 write calls this first. */
    public function lockRshSettings(int $branchId): array
    {
        $this->db->query('INSERT IGNORE INTO ' . self::RSH_SETTINGS . ' (fk_branchID) VALUES (?)', [$branchId]);

        return $this->db->query('SELECT * FROM ' . self::RSH_SETTINGS . ' WHERE fk_branchID = ? FOR UPDATE', [$branchId])->row_array();
    }

    public function rshSettings(int $branchId): ?array
    {
        return $this->row(self::RSH_SETTINGS, ['fk_branchID' => $branchId]);
    }

    /** Takes the next number of a sequence column (next_proposal_no ...) of the locked settings row. */
    public function takeNumber(int $branchId, string $column): int
    {
        $row = $this->db->query('SELECT ' . $column . ' AS n FROM ' . self::RSH_SETTINGS . ' WHERE fk_branchID = ? FOR UPDATE', [$branchId])->row_array();
        $this->db->query('UPDATE ' . self::RSH_SETTINGS . ' SET ' . $column . ' = ' . $column . ' + 1 WHERE fk_branchID = ?', [$branchId]);

        return (int) $row['n'];
    }

    public function rowsIn(string $table, string $column, array $values, string $order = 'id ASC'): array
    {
        if ($values === []) {
            return [];
        }

        return $this->db->where_in($column, $values)->order_by($order, '', false)->get($table)->result_array();
    }

    public function maxOf(string $table, string $column, array $where): int
    {
        $row = $this->db->select('COALESCE(MAX(' . $column . '), 0) AS n', false)->where($where)->get($table)->row_array();

        return (int) $row['n'];
    }

    // ---------------------------------------------------------------- lookups

    /** Name of the institution (branch) for letters, UCs and invoices. */
    public function branchName(int $branchId): string
    {
        $row = $this->db->select('branch_name')->where('branch_id', $branchId)->get('branch')->row_array();

        return $row ? (string) $row['branch_name'] : '';
    }

    public function staffNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select("id, TRIM(CONCAT(IFNULL(name,''), ' ', IFNULL(surname,''))) AS n", false)->where_in('id', $ids)->get('staff')->result_array() as $r) {
            $out[(int) $r['id']] = $r['n'];
        }

        return $out;
    }

    public function student(int $id): ?array
    {
        $row = $this->db->select("id, admission_no, TRIM(CONCAT(IFNULL(firstname,''), ' ', IFNULL(lastname,''))) AS name", false)->where('id', $id)->get('students')->row_array();

        return $row ?: null;
    }

    public function studentNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select("id, TRIM(CONCAT(IFNULL(firstname,''), ' ', IFNULL(lastname,''))) AS n", false)->where_in('id', $ids)->get('students')->result_array() as $r) {
            $out[(int) $r['id']] = $r['n'];
        }

        return $out;
    }

    public function fund(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get('uni_fin_funds')->row_array();

        return $row ?: null;
    }

    public function budgetHead(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get('uni_fin_budget_heads')->row_array();

        return $row ?: null;
    }

    public function asset(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, asset_code, asset_name, status')->where('fk_branchID', $branchId)->where('id', $id)->get('assets')->row_array();

        return $row ?: null;
    }

    public function sponsoredFunds(int $branchId): array
    {
        return $this->db->where('fk_branchID', $branchId)->where('status', 'active')->where('is_restricted', 1)->where('requires_project', 1)->order_by('code', 'ASC')
            ->get('uni_fin_funds')->result_array();
    }

    public function postingRuleCount(int $branchId, string $module): int
    {
        return $this->db->where('fk_branchID', $branchId)->where('source_module', $module)->where('status', 'active')->count_all_results('uni_fin_posting_rules');
    }

    // ---------------------------------------------------------------- head types

    public function headTypes(int $branchId, bool $activeOnly = false): array
    {
        $this->db->where('fk_branchID', $branchId);
        if ($activeOnly) {
            $this->db->where('status', 'active');
        }

        return $this->db->order_by('sort_order', 'ASC')->order_by('id', 'ASC')->get(self::HEAD_TYPES)->result_array();
    }

    /** @return array<int, list<array>> head type id => budget heads (id, code, name, head_type) */
    public function headTypeBudgetHeads(int $branchId): array
    {
        $out = [];
        foreach ($this->db->select('m.head_type_id, h.id, h.code, h.name, h.head_type')->from(self::HEAD_MAP . ' m')->join('uni_fin_budget_heads h', 'h.id = m.budget_head_id')
            ->where('h.fk_branchID', $branchId)->order_by('h.code', 'ASC')->get()->result_array() as $r) {
            $out[(int) $r['head_type_id']][] = $r;
        }

        return $out;
    }

    public function replaceHeadTypeBudgetHeads(int $headTypeId, array $budgetHeadIds): void
    {
        $this->db->where('head_type_id', $headTypeId)->delete(self::HEAD_MAP);
        foreach ($budgetHeadIds as $b) {
            $this->db->insert(self::HEAD_MAP, ['head_type_id' => $headTypeId, 'budget_head_id' => $b]);
        }
    }

    /** Budget head already mapped to another head type? @return ?string that head type's code */
    public function budgetHeadMappedElsewhere(int $budgetHeadId, int $headTypeId): ?string
    {
        $row = $this->db->select('t.code')->from(self::HEAD_MAP . ' m')->join(self::HEAD_TYPES . ' t', 't.id = m.head_type_id')->where('m.budget_head_id', $budgetHeadId)
            ->where('m.head_type_id <>', $headTypeId)->get()->row_array();

        return $row ? (string) $row['code'] : null;
    }

    public function headTypeUsed(int $id): bool
    {
        foreach ([self::PROPOSAL_HEADS, self::PROJECT_HEADS, self::REVISION_LINES, self::UC_LINES] as $t) {
            if ($this->db->where('head_type_id', $id)->count_all_results($t) > 0) {
                return true;
            }
        }

        return false;
    }

    // ---------------------------------------------------------------- proposals

    public function proposals(int $branchId, array $f): array
    {
        $this->db->select("p.*, a.name AS agency_name, a.agency_type, u.name AS unit_name, TRIM(CONCAT(IFNULL(s.name,''), ' ', IFNULL(s.surname,''))) AS pi_name", false)
            ->from(self::PROPOSALS . ' p')->join(self::AGENCIES . ' a', 'a.id = p.agency_id')->join('uni_org_units u', 'u.id = p.org_unit_id')->join('staff s', 's.id = p.pi_staff_id', 'left')
            ->where('p.fk_branchID', $branchId);
        foreach (['id', 'status', 'agency_id', 'org_unit_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('p.' . $k, $f[$k]);
            }
        }
        $this->scopeFilter($f, 'p.org_unit_id', self::PROPOSAL_PEOPLE . ' pp', 'pp.proposal_id = p.id');

        return $this->db->order_by('p.id', 'DESC')->get()->result_array();
    }

    // ---------------------------------------------------------------- projects

    private const PROJECT_SELECT = "fp.id, fp.fk_branchID, fp.code, fp.title, fp.project_type, fp.fund_id, fp.org_unit_id, fp.pi_staff_id, fp.sponsor, fp.sanction_no, fp.sanction_date,
        fp.sanctioned_amount, fp.start_date, fp.end_date, fp.status, fp.remarks, r.agency_id, r.scheme, r.proposal_id, r.agency_file_no, r.pfms_ref, r.project_years, r.original_end_date,
        r.overhead_pct, r.overhead_basis, r.available_basis, r.control_mode, r.interest_rule, r.needs_clearance, r.closed_at, r.closed_by, r.asset_decision, r.closure_remarks,
        r.created_at AS registered_at, a.name AS agency_name, a.agency_type, u.name AS unit_name, u.code AS unit_code, f.code AS fund_code, f.name AS fund_name,
        TRIM(CONCAT(IFNULL(s.name,''), ' ', IFNULL(s.surname,''))) AS pi_name";

    private function projectQuery(int $branchId): void
    {
        $this->db->select(self::PROJECT_SELECT, false)->from(self::FIN_PROJECTS . ' fp')->join(self::PROJECTS . ' r', 'r.project_id = fp.id')
            ->join(self::AGENCIES . ' a', 'a.id = r.agency_id')->join('uni_org_units u', 'u.id = fp.org_unit_id')->join('uni_fin_funds f', 'f.id = fp.fund_id')
            ->join('staff s', 's.id = fp.pi_staff_id', 'left')->where('fp.fk_branchID', $branchId);
    }

    public function project(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::FIN_PROJECTS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $this->projectQuery($branchId);
        $row = $this->db->where('fp.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Filters: status, agency_id, org_unit_id, project_type, q, unit_ids + staff_id (scope: units or own people), ending_before. */
    public function projects(int $branchId, array $f): array
    {
        $this->projectQuery($branchId);
        foreach (['status', 'project_type'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('fp.' . $k, $f[$k]);
            }
        }
        if (isset($f['agency_id'])) {
            $this->db->where('r.agency_id', $f['agency_id']);
        }
        if (isset($f['org_unit_id'])) {
            $this->db->where('fp.org_unit_id', $f['org_unit_id']);
        }
        if (isset($f['ending_before'])) {
            $this->db->where('fp.status', 'active')->where('fp.end_date <=', $f['ending_before']);
        }
        if (isset($f['q']) && $f['q'] !== '') {
            $this->db->group_start()->like('fp.code', $f['q'])->or_like('fp.title', $f['q'])->group_end();
        }
        $this->scopeFilter($f, 'fp.org_unit_id', self::PEOPLE . ' pp', 'pp.project_id = fp.id');

        return $this->db->order_by('fp.id', 'DESC')->get()->result_array();
    }

    /** Limits a list to the given units or to rows where the staff member is a person (unit_ids + staff_id both set by the service for non-office users). */
    private function scopeFilter(array $f, string $unitColumn, string $peopleTable, string $peopleJoin): void
    {
        if (!array_key_exists('unit_ids', $f)) {
            return;
        }
        $units = array_map('intval', $f['unit_ids']);
        $staff = (int) ($f['staff_id'] ?? 0);
        $parts = [];
        if ($units !== []) {
            $parts[] = $unitColumn . ' IN (' . implode(',', $units) . ')';
        }
        if ($staff > 0) {
            $parts[] = 'EXISTS (SELECT 1 FROM ' . $peopleTable . ' WHERE ' . $peopleJoin . ' AND pp.staff_id = ' . $staff . ')';
        }
        $this->db->where($parts === [] ? '1 = 0' : '(' . implode(' OR ', $parts) . ')', null, false);
    }

    public function finProjectByCode(int $branchId, string $code): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('code', $code)->get(self::FIN_PROJECTS)->row_array();

        return $row ?: null;
    }

    public function finProject(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::FIN_PROJECTS)->row_array();

        return $row ?: null;
    }

    public function people(int $projectId): array
    {
        return $this->db->select("pp.*, TRIM(CONCAT(IFNULL(s.name,''), ' ', IFNULL(s.surname,''))) AS staff_name", false)->from(self::PEOPLE . ' pp')->join('staff s', 's.id = pp.staff_id', 'left')
            ->where('pp.project_id', $projectId)->order_by("FIELD(pp.role, 'pi', 'co_pi')", '', false)->order_by('pp.from_date', 'ASC')->order_by('pp.id', 'ASC')->get()->result_array();
    }

    /** Current PI and co-PIs (staff ids) of the projects (M4 approver type project_pi). */
    public function projectPis(array $projectIds): array
    {
        $projectIds = array_values(array_unique(array_filter(array_map('intval', $projectIds))));
        if ($projectIds === []) {
            return [];
        }

        return array_values(array_unique(array_map('intval', array_column($this->db->select('staff_id')->where_in('project_id', $projectIds)->where('staff_id IS NOT NULL', null, false)
            ->where('to_date IS NULL', null, false)->get(self::PEOPLE)->result_array(), 'staff_id'))));
    }

    /** Projects (ids) where the staff member is a current PI / co-PI. */
    public function projectIdsOfPerson(int $staffId, string $today): array
    {
        return array_map('intval', array_column($this->db->distinct()->select('project_id')->where('staff_id', $staffId)->where('from_date <=', $today)
            ->group_start()->where('to_date IS NULL', null, false)->or_where('to_date >=', $today)->group_end()->get(self::PEOPLE)->result_array(), 'project_id'));
    }

    public function projectHeads(int $projectId): array
    {
        return $this->db->select('h.*, t.code AS head_code, t.name AS head_name, t.kind, t.is_capital')->from(self::PROJECT_HEADS . ' h')->join(self::HEAD_TYPES . ' t', 't.id = h.head_type_id')
            ->where('h.project_id', $projectId)->order_by('t.sort_order', 'ASC')->order_by('t.id', 'ASC')->order_by('h.year_no', 'ASC')->get()->result_array();
    }

    public function projectDocuments(string $ownerColumn, int $ownerId): array
    {
        return $this->db->where($ownerColumn, $ownerId)->order_by('id', 'ASC')->get(self::DOCS)->result_array();
    }

    /** Valid clearances on a date. */
    public function validClearanceCount(int $projectId, string $date): int
    {
        return $this->db->where('project_id', $projectId)->where('issued_on <=', $date)->group_start()->where('valid_to IS NULL', null, false)->or_where('valid_to >=', $date)->group_end()
            ->count_all_results(self::CLEARANCES);
    }

    // ---------------------------------------------------------------- money of a project

    /** Posted receipts: spendable net of overhead, overhead, refundable interest, interest of the university. All paise-free decimals as strings. */
    public function receiptTotals(int $projectId, ?string $from = null, ?string $to = null): array
    {
        $this->db->select("COALESCE(SUM(CASE WHEN spendable = 1 THEN amount - overhead_amount ELSE 0 END), 0) AS spendable,
            COALESCE(SUM(overhead_amount), 0) AS overhead,
            COALESCE(SUM(CASE WHEN receipt_kind <> 'interest' THEN amount ELSE 0 END), 0) AS grant_received,
            COALESCE(SUM(CASE WHEN receipt_kind = 'interest' THEN amount ELSE 0 END), 0) AS interest,
            COALESCE(SUM(CASE WHEN receipt_kind = 'interest' AND spendable = 0 THEN amount ELSE 0 END), 0) AS interest_held", false)
            ->where('project_id', $projectId)->where('status', 'posted');
        if ($from !== null) {
            $this->db->where('received_on >=', $from);
        }
        if ($to !== null) {
            $this->db->where('received_on <=', $to);
        }

        return $this->db->get(self::RECEIPTS)->row_array();
    }

    public function refundTotals(int $projectId, ?string $to = null): array
    {
        $this->db->select('COALESCE(SUM(unspent_amount), 0) AS unspent, COALESCE(SUM(interest_amount), 0) AS interest', false)->where('project_id', $projectId)->where('status', 'posted');
        if ($to !== null) {
            $this->db->where('refunded_on <=', $to);
        }

        return $this->db->get(self::REFUNDS)->row_array();
    }

    /**
     * Spending posted on voucher lines tagged with the project and a budget head (Dr - Cr), by budget head.
     * @return array<int, array{amount:string, head_type:string}> budget head id => net amount, budget head type (revenue / capital)
     */
    public function spentByBudgetHead(int $projectId, ?string $from = null, ?string $to = null): array
    {
        $this->db->select("d.budget_head_id, bh.head_type, SUM(CASE WHEN ve.entry_type = 'Dr' THEN ve.amount ELSE -ve.amount END) AS amount", false)
            ->from('uni_fin_entry_dimensions d')->join('voucher_entries ve', 've.id = d.entry_id')->join('account_vouchers av', 'av.id = d.voucher_id')
            ->join('uni_fin_budget_heads bh', 'bh.id = d.budget_head_id')->where('d.project_id', $projectId)->where('d.budget_head_id IS NOT NULL', null, false);
        if ($from !== null) {
            $this->db->where('av.transaction_date >=', $from);
        }
        if ($to !== null) {
            $this->db->where('av.transaction_date <=', $to);
        }
        $out = [];
        foreach ($this->db->group_by(['d.budget_head_id', 'bh.head_type'])->get()->result_array() as $r) {
            $out[(int) $r['budget_head_id']] = ['amount' => $r['amount'], 'head_type' => $r['head_type']];
        }

        return $out;
    }

    /** Lines posted into a period (by voucher date) after a moment (by voucher created_at): spending that came after an approved UC. */
    public function spentPostedAfter(int $projectId, string $from, string $to, string $after): string
    {
        $row = $this->db->select("COALESCE(SUM(CASE WHEN ve.entry_type = 'Dr' THEN ve.amount ELSE -ve.amount END), 0) AS amount", false)
            ->from('uni_fin_entry_dimensions d')->join('voucher_entries ve', 've.id = d.entry_id')->join('account_vouchers av', 'av.id = d.voucher_id')
            ->join('uni_fin_postings fp', 'fp.voucher_id = d.voucher_id', 'left')
            ->where('d.project_id', $projectId)->where('d.budget_head_id IS NOT NULL', null, false)->where('av.transaction_date >=', $from)->where('av.transaction_date <=', $to)
            ->where('COALESCE(fp.posted_at, av.created_at) >', $after)->get()->row_array();

        return (string) $row['amount'];
    }

    /**
     * Live documents not yet posted that name the project, by budget head (M9 requests / claims / bills, M8 requisition lines).
     * $exclude: [source => document id] left out (the document being checked).
     * @return list<array{source:string, document_id:int, budget_head_id:int, amount:string}>
     */
    public function commitments(int $projectId, array $exclude = []): array
    {
        $out = [];
        $ex = static fn (string $k): int => (int) ($exclude[$k] ?? 0);
        if ($this->db->table_exists('uni_exp_requests')) {
            $sql = "SELECT r.id, r.budget_head_id, r.estimated_amount AS amount FROM uni_exp_requests r WHERE r.project_id = ? AND r.status IN ('pending','returned','approved') AND r.id <> ?
                AND NOT EXISTS (SELECT 1 FROM uni_exp_claims c WHERE c.request_id = r.id AND c.status IN ('pending','returned'))";
            foreach ($this->db->query($sql, [$projectId, $ex('uni_exp_request')])->result_array() as $r) {
                $out[] = ['source' => 'uni_exp_request', 'document_id' => (int) $r['id'], 'budget_head_id' => (int) $r['budget_head_id'], 'amount' => $r['amount']];
            }
            $sql = "SELECT c.id, l.budget_head_id, SUM(l.approved_amount) AS amount FROM uni_exp_claim_lines l JOIN uni_exp_claims c ON c.id = l.claim_id
                WHERE l.project_id = ? AND c.status IN ('pending','returned') AND c.id <> ? GROUP BY c.id, l.budget_head_id";
            foreach ($this->db->query($sql, [$projectId, $ex('uni_exp_claim')])->result_array() as $r) {
                $out[] = ['source' => 'uni_exp_claim', 'document_id' => (int) $r['id'], 'budget_head_id' => (int) $r['budget_head_id'], 'amount' => $r['amount']];
            }
            $sql = "SELECT b.id, l.budget_head_id, SUM(l.budget_amount) AS amount FROM uni_exp_bill_lines l JOIN uni_exp_bills b ON b.id = l.bill_id
                WHERE l.project_id = ? AND b.status IN ('pending','returned') AND b.id <> ? GROUP BY b.id, l.budget_head_id";
            foreach ($this->db->query($sql, [$projectId, $ex('uni_exp_bill')])->result_array() as $r) {
                $out[] = ['source' => 'uni_exp_bill', 'document_id' => (int) $r['id'], 'budget_head_id' => (int) $r['budget_head_id'], 'amount' => $r['amount']];
            }
        }
        // M8: requisitions in approval count their estimate; approved ones their open M6 commitment (reserved / converted, less released by invoices).
        $sql = "SELECT r.id, l.budget_head_id, CASE WHEN r.status IN ('pending','returned') THEN l.estimated_amount ELSE COALESCE(bc.amount - bc.released, 0) END AS amount
            FROM " . self::LINE_PROJECTS . " lp JOIN proc_requisition_lines l ON l.id = lp.line_id JOIN proc_requisitions r ON r.id = l.requisition_id
            LEFT JOIN uni_bud_commitments bc ON bc.fk_branchID = r.fk_branchID AND bc.source_module = 'proc_requisition' AND bc.document_id = r.id
                AND bc.line_key = CONVERT(l.id, CHAR) COLLATE utf8mb4_unicode_ci AND bc.status IN ('pending_approval','reserved','converted')
            WHERE lp.project_id = ? AND r.id <> ? AND (r.status IN ('pending','returned') OR bc.id IS NOT NULL)";
        foreach ($this->db->query($sql, [$projectId, $ex('proc_requisition')])->result_array() as $r) {
            if ((float) $r['amount'] > 0) {
                $out[] = ['source' => 'proc_requisition', 'document_id' => (int) $r['id'], 'budget_head_id' => (int) $r['budget_head_id'], 'amount' => $r['amount']];
            }
        }

        return $out;
    }

    /** Pay sheets in approval (not posted yet) and the remaining cost of active engagements, for the manpower head. Paise. */
    public function manpowerCommitted(int $projectId, int $excludeSheet = 0, int $excludeEngagement = 0): array
    {
        $sheets = $this->db->select('COALESCE(SUM(total_gross), 0) AS amount', false)->where('project_id', $projectId)->where_in('status', ['in_approval'])->where('id <>', $excludeSheet)
            ->get(self::PAY_SHEETS)->row_array();
        $engagements = $this->db->where('project_id', $projectId)->where_in('status', ['in_approval', 'active'])->where('id <>', $excludeEngagement)->get(self::ENGAGEMENTS)->result_array();
        $lastMonths = [];
        if ($engagements !== []) {
            foreach ($this->db->select('l.engagement_id, MAX(s.month) AS m', false)->from(self::PAY_LINES . ' l')->join(self::PAY_SHEETS . ' s', 's.id = l.sheet_id')
                ->where_in('s.status', ['in_approval', 'posted'])->where_in('l.engagement_id', array_map('intval', array_column($engagements, 'id')))->group_by('l.engagement_id')->get()->result_array() as $r) {
                $lastMonths[(int) $r['engagement_id']] = $r['m'];
            }
        }

        return ['sheets' => (string) $sheets['amount'], 'engagements' => $engagements, 'last_paid' => $lastMonths];
    }

    public function utilisationTotals(int $projectId): array
    {
        $row = $this->db->select('COALESCE(SUM(revenue_delta), 0) AS revenue, COALESCE(SUM(capital_delta), 0) AS capital', false)->where('project_id', $projectId)->get(self::UTIL_RUNS)->row_array();

        return ['revenue' => (string) $row['revenue'], 'capital' => (string) $row['capital']];
    }

    /** Assets of the project (M11 profiles tagged with it). */
    public function projectAssets(int $projectId): array
    {
        if (!$this->db->table_exists('uni_ast_profiles')) {
            return [];
        }

        return $this->db->select('a.id, a.asset_code, a.asset_name, a.purchase_price, a.status')->from('uni_ast_profiles p')->join('assets a', 'a.id = p.asset_id')->where('p.project_id', $projectId)
            ->order_by('a.id', 'ASC')->get()->result_array();
    }

    // ---------------------------------------------------------------- engagements / pay

    public function engagements(int $branchId, array $f): array
    {
        $this->db->select('e.*, fp.code AS project_code, fp.title AS project_title')->from(self::ENGAGEMENTS . ' e')->join(self::FIN_PROJECTS . ' fp', 'fp.id = e.project_id')
            ->where('e.fk_branchID', $branchId);
        foreach (['project_id', 'status', 'post'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('e.' . $k, $f[$k]);
            }
        }
        if (isset($f['project_ids'])) {
            $ids = array_map('intval', $f['project_ids']);
            $this->db->where($ids === [] ? '1 = 0' : 'e.project_id IN (' . implode(',', $ids) . ')', null, false);
        }
        if (isset($f['ending_before'])) {
            $this->db->where('e.status', 'active')->where('e.to_date <=', $f['ending_before']);
        }

        return $this->db->order_by('e.id', 'DESC')->get()->result_array();
    }

    public function payLines(int $sheetId): array
    {
        return $this->db->select('l.*, e.engagement_no, e.person_name, e.post, e.pan, e.bank_account, e.ifsc')->from(self::PAY_LINES . ' l')
            ->join(self::ENGAGEMENTS . ' e', 'e.id = l.engagement_id')->where('l.sheet_id', $sheetId)->order_by('l.id', 'ASC')->get()->result_array();
    }

    public function paySheets(int $branchId, array $f): array
    {
        $this->db->select('s.*, fp.code AS project_code, fp.title AS project_title')->from(self::PAY_SHEETS . ' s')->join(self::FIN_PROJECTS . ' fp', 'fp.id = s.project_id')
            ->where('s.fk_branchID', $branchId);
        foreach (['project_id', 'status', 'month'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('s.' . $k, $f[$k]);
            }
        }
        if (isset($f['project_ids'])) {
            $ids = array_map('intval', $f['project_ids']);
            $this->db->where($ids === [] ? '1 = 0' : 's.project_id IN (' . implode(',', $ids) . ')', null, false);
        }

        return $this->db->order_by('s.month', 'DESC')->order_by('s.id', 'DESC')->get()->result_array();
    }

    public function rateOn(int $branchId, string $post, string $date): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('post', $post)->where('effective_from <=', $date)->order_by('effective_from', 'DESC')->limit(1)->get(self::RATES)->row_array();

        return $row ?: null;
    }

    // ---------------------------------------------------------------- consultancy / IPR

    public function consultancies(int $branchId, array $f): array
    {
        $this->db->select("c.*, a.name AS client_name, u.name AS unit_name, TRIM(CONCAT(IFNULL(s.name,''), ' ', IFNULL(s.surname,''))) AS lead_name, fp.code AS project_code", false)
            ->from(self::CONSULTANCIES . ' c')->join(self::AGENCIES . ' a', 'a.id = c.client_id')->join('uni_org_units u', 'u.id = c.org_unit_id')->join('staff s', 's.id = c.lead_staff_id', 'left')
            ->join(self::FIN_PROJECTS . ' fp', 'fp.id = c.project_id', 'left')->where('c.fk_branchID', $branchId);
        foreach (['status', 'client_id', 'org_unit_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('c.' . $k, $f[$k]);
            }
        }
        $this->scopeFilter($f, 'c.org_unit_id', self::CONSULTANTS . ' pp', 'pp.consultancy_id = c.id');

        return $this->db->order_by('c.id', 'DESC')->get()->result_array();
    }

    public function consultants(int $consultancyId): array
    {
        return $this->db->select("m.*, TRIM(CONCAT(IFNULL(s.name,''), ' ', IFNULL(s.surname,''))) AS staff_name", false)->from(self::CONSULTANTS . ' m')->join('staff s', 's.id = m.staff_id', 'left')
            ->where('m.consultancy_id', $consultancyId)->order_by('m.id', 'ASC')->get()->result_array();
    }

    public function consReceipts(int $consultancyId): array
    {
        return $this->db->select('r.*, i.invoice_no, i.total AS invoice_total')->from(self::CONS_RECEIPTS . ' r')->join(self::INVOICES . ' i', 'i.id = r.invoice_id')
            ->where('i.consultancy_id', $consultancyId)->order_by('r.id', 'ASC')->get()->result_array();
    }

    public function royaltyReceipts(int $iprId): array
    {
        return $this->db->select('r.*, l.licensee_id')->from(self::ROYALTIES . ' r')->join(self::LICENCES . ' l', 'l.id = r.licence_id')->where('l.ipr_id', $iprId)->order_by('r.id', 'ASC')
            ->get()->result_array();
    }

    public function iprs(int $branchId, array $f): array
    {
        $this->db->select('i.*, u.name AS unit_name')->from(self::IPRS . ' i')->join('uni_org_units u', 'u.id = i.org_unit_id')->where('i.fk_branchID', $branchId);
        foreach (['status', 'kind', 'org_unit_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('i.' . $k, $f[$k]);
            }
        }
        if (isset($f['renewal_before'])) {
            $this->db->where('i.next_renewal_due IS NOT NULL', null, false)->where('i.next_renewal_due <=', $f['renewal_before'])->where_not_in('i.status', ['refused', 'abandoned', 'lapsed']);
        }
        $this->scopeFilter($f, 'i.org_unit_id', self::INVENTORS . ' pp', 'pp.ipr_id = i.id');

        return $this->db->order_by('i.id', 'DESC')->get()->result_array();
    }

    public function inventors(int $iprId): array
    {
        return $this->db->select("v.*, TRIM(CONCAT(IFNULL(s.name,''), ' ', IFNULL(s.surname,''))) AS staff_name, TRIM(CONCAT(IFNULL(st.firstname,''), ' ', IFNULL(st.lastname,''))) AS student_name", false)
            ->from(self::INVENTORS . ' v')->join('staff s', 's.id = v.staff_id', 'left')->join('students st', 'st.id = v.student_id', 'left')->where('v.ipr_id', $iprId)
            ->order_by('v.inventor_order', 'ASC')->get()->result_array();
    }

    // ---------------------------------------------------------------- outputs

    public function generatedOutput(string $column, int $id): ?int
    {
        $row = $this->db->select('output_id')->where($column, $id)->where('is_generated', 1)->get(self::OUTPUT_LINKS)->row_array();

        return $row ? (int) $row['output_id'] : null;
    }

    public function isGeneratedOutput(int $outputId): bool
    {
        return $this->db->where('output_id', $outputId)->where('is_generated', 1)->count_all_results(self::OUTPUT_LINKS) > 0;
    }

    public function outputByDoi(int $branchId, string $doi): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('doi', $doi)->get(self::OUTPUTS)->row_array();

        return $row ?: null;
    }

    public function linksOf(array $outputIds): array
    {
        $out = [];
        foreach ($this->rowsIn(self::OUTPUT_LINKS, 'output_id', $outputIds) as $l) {
            $out[(int) $l['output_id']][] = $l;
        }

        return $out;
    }

    public function staffByEmailOrName(int $branchId, string $name): array
    {
        return array_map('intval', array_column($this->db->select('id')->where('fk_branchID', $branchId)->where("TRIM(CONCAT(IFNULL(name,''), ' ', IFNULL(surname,''))) =", $name)
            ->get('staff')->result_array(), 'id'));
    }

    // ---------------------------------------------------------------- reports

    public function grantsByYear(int $branchId, string $from, string $to): array
    {
        return $this->db->select("a.agency_type, fp.org_unit_id, u.name AS unit_name, COUNT(DISTINCT rc.project_id) AS projects, SUM(rc.amount) AS amount", false)
            ->from(self::RECEIPTS . ' rc')->join(self::PROJECTS . ' r', 'r.project_id = rc.project_id')->join(self::FIN_PROJECTS . ' fp', 'fp.id = rc.project_id')
            ->join(self::AGENCIES . ' a', 'a.id = r.agency_id')->join('uni_org_units u', 'u.id = fp.org_unit_id')->where('fp.fk_branchID', $branchId)->where('rc.status', 'posted')
            ->where('rc.receipt_kind', 'instalment')->where('rc.received_on >=', $from)->where('rc.received_on <=', $to)->group_by(['a.agency_type', 'fp.org_unit_id', 'u.name'])
            ->get()->result_array();
    }

    public function overheadByProject(int $branchId, string $from, string $to): array
    {
        return $this->db->select('fp.id, fp.code, fp.title, SUM(rc.overhead_amount) AS overhead, SUM(rc.amount) AS received', false)->from(self::RECEIPTS . ' rc')
            ->join(self::FIN_PROJECTS . ' fp', 'fp.id = rc.project_id')->where('fp.fk_branchID', $branchId)->where('rc.status', 'posted')->where('rc.received_on >=', $from)
            ->where('rc.received_on <=', $to)->group_by(['fp.id', 'fp.code', 'fp.title'])->order_by('fp.code', 'ASC')->get()->result_array();
    }

    public function consultancyRevenue(int $branchId, string $from, string $to): array
    {
        return $this->db->select('c.id, c.consultancy_no, c.title, a.name AS client_name, SUM(r.amount - r.gst_part) AS revenue', false)->from(self::CONS_RECEIPTS . ' r')
            ->join(self::INVOICES . ' i', 'i.id = r.invoice_id')->join(self::CONSULTANCIES . ' c', 'c.id = i.consultancy_id')->join(self::AGENCIES . ' a', 'a.id = c.client_id')
            ->where('c.fk_branchID', $branchId)->where('r.status', 'posted')->where('r.received_on >=', $from)->where('r.received_on <=', $to)
            ->group_by(['c.id', 'c.consultancy_no', 'c.title', 'a.name'])->order_by('c.consultancy_no', 'ASC')->get()->result_array();
    }

    public function verifiedOutputs(int $branchId, string $from, string $to): array
    {
        return $this->db->select('o.*, x.scopus_eid, x.wos_id, x.pubmed_id, x.care_group, x.quartile, x.citations, x.citations_as_of')->from(self::OUTPUTS . ' o')
            ->join(self::OUTPUT_IDS . ' x', 'x.output_id = o.id', 'left')->where('o.fk_branchID', $branchId)->where('o.status', 'verified')->where('o.published_on >=', $from)
            ->where('o.published_on <=', $to)->order_by('o.published_on', 'ASC')->get()->result_array();
    }

    public function teachingStaffCount(int $branchId): int
    {
        return $this->db->where('fk_branchID', $branchId)->where('cadre', 'teaching')->where('status', 'active')->count_all_results(self::PROFILES);
    }

    // ---------------------------------------------------------------- usage

    public function staffUsed(int $staffId): bool
    {
        foreach ([[self::PROPOSALS, 'pi_staff_id'], [self::PROPOSAL_PEOPLE, 'staff_id'], [self::PEOPLE, 'staff_id'], [self::ENGAGEMENTS, 'staff_id'], [self::CONSULTANTS, 'staff_id'],
            [self::INVENTORS, 'staff_id'], [self::CENTRE_MEMBERS, 'staff_id']] as [$t, $c]) {
            if ($this->db->where($c, $staffId)->count_all_results($t) > 0) {
                return true;
            }
        }

        return false;
    }
}
