<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Tenant-DB access for university financial dimensions (module M5; tenant
 * migration 20261209_013). The existing books (account_vouchers,
 * voucher_entries, account_ledgers, account_groups) are read here and never
 * changed, except that UniversityPostingAdapter creates vouchers through
 * AccountingService. As in the existing accounts reports, vouchers and
 * ledgers are not filtered by branch (one schema = one institution); the
 * uni_fin_* rows are.
 */
class UniversityFinanceModel extends CI_Model
{
    private const YEARS = 'uni_fin_years';
    private const PERIODS = 'uni_fin_periods';
    private const SNAPSHOTS = 'uni_fin_period_snapshots';
    private const DIMENSIONS = 'uni_fin_entry_dimensions';
    private const DEFAULTS = 'uni_fin_ledger_defaults';
    private const RULES = 'uni_fin_posting_rules';
    private const POSTINGS = 'uni_fin_postings';
    private const HEAD_LEDGERS = 'uni_fin_budget_head_ledgers';
    private const FUND_HEADS = 'uni_fin_fund_budget_heads';

    /** Tag lists: kind => table. */
    public const LISTS = [
        'cost_centre' => 'uni_fin_cost_centres',
        'fund'        => 'uni_fin_funds',
        'budget_head' => 'uni_fin_budget_heads',
        'project'     => 'uni_fin_projects',
    ];

    /** Tag columns of a line, a ledger default and a posting rule. */
    public const TAG_COLUMNS = ['org_unit_id', 'cost_centre_id', 'fund_id', 'budget_head_id', 'project_id'];

    public function isAvailable(): bool
    {
        foreach (['account_vouchers', 'voucher_entries', 'account_ledgers', 'account_groups', 'uni_org_units', 'uni_workflow_instances', self::YEARS, self::PERIODS,
            self::SNAPSHOTS, self::DIMENSIONS, self::DEFAULTS, self::RULES, self::POSTINGS, self::HEAD_LEDGERS, self::FUND_HEADS] as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }
        foreach (self::LISTS as $table) {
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
        return $this->db->table_exists('uni_user_scopes') && $this->db->where('fk_branchID', $branchId)->where('staff_id', $staffId)->where('position_code', $code)->where('status', 'active')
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
                throw new RuntimeException('Database error while saving finance data.');
            }
            $this->db->trans_commit();

            return $result;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
    }

    // ------------------------------------------------------------- org units

    public function orgUnit(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, code, name, unit_type, path, status')->where('fk_branchID', $branchId)->where('id', $id)->get('uni_org_units')->row_array();

        return $row ?: null;
    }

    /** @return array<int, array> id => unit */
    public function orgUnits(int $branchId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->db->select('id, code, name, unit_type, path, status')->where('fk_branchID', $branchId)->where_in('id', $ids)->get('uni_org_units')->result_array();

        return array_column($rows, null, 'id');
    }

    /** The unit of type university (root of the tree), used to raise university-wide approvals. */
    public function rootUnitId(int $branchId): ?int
    {
        $row = $this->db->select('id')->where('fk_branchID', $branchId)->where('unit_type', 'university')->where('status', 'active')->order_by('id', 'ASC')->limit(1)->get('uni_org_units')->row_array();

        return $row ? (int) $row['id'] : null;
    }

    public function staffExists(int $id): bool
    {
        return $this->db->where('id', $id)->count_all_results('staff') > 0;
    }

    // --------------------------------------------------------------- ledgers

    /** @return array<int, array> id => ledger (with group nature) */
    public function ledgers(array $ids = []): array
    {
        $this->db->select('l.id, l.name, l.code, l.status, g.nature')->from('account_ledgers l')->join('account_groups g', 'g.id = l.group_id', 'left');
        if ($ids !== []) {
            $this->db->where_in('l.id', $ids);
        }
        $rows = $this->db->order_by('l.name', 'ASC')->get()->result_array();

        return array_column($rows, null, 'id');
    }

    // ----------------------------------------------------- years and periods

    public function years(int $branchId): array
    {
        return $this->db->where('fk_branchID', $branchId)->order_by('start_date', 'DESC')->get(self::YEARS)->result_array();
    }

    public function year(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::YEARS)->row_array();

        return $row ?: null;
    }

    public function yearCodeTaken(int $branchId, string $code): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('code', $code)->count_all_results(self::YEARS) > 0;
    }

    public function overlappingYear(int $branchId, string $start, string $end): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('start_date <=', $end)->where('end_date >=', $start)->limit(1)->get(self::YEARS)->row_array();

        return $row ?: null;
    }

    public function insertYear(array $row, array $periods): int
    {
        $this->db->insert(self::YEARS, $row);
        $id = (int) $this->db->insert_id();
        foreach ($periods as &$period) {
            $period['year_id'] = $id;
        }
        unset($period);
        $this->db->insert_batch(self::PERIODS, $periods);

        return $id;
    }

    public function updateYear(int $branchId, int $id, array $row): void
    {
        $this->db->where('fk_branchID', $branchId)->where('id', $id)->update(self::YEARS, $row);
    }

    public function periods(int $branchId, ?int $yearId = null): array
    {
        $this->db->select('p.*, y.code AS year_code, w.status AS reopen_status')->from(self::PERIODS . ' p')->join(self::YEARS . ' y', 'y.id = p.year_id')
            ->join('uni_workflow_instances w', 'w.id = p.reopen_workflow_instance_id', 'left')
            ->where('p.fk_branchID', $branchId);
        if ($yearId !== null) {
            $this->db->where('p.year_id', $yearId);
        }

        return $this->db->order_by('p.start_date', 'ASC')->get()->result_array();
    }

    public function period(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT p.*, y.code AS year_code, w.status AS reopen_status FROM ' . self::PERIODS . ' p JOIN ' . self::YEARS . ' y ON y.id = p.year_id'
            . ' LEFT JOIN uni_workflow_instances w ON w.id = p.reopen_workflow_instance_id WHERE p.fk_branchID = ? AND p.id = ?' . ($forUpdate ? ' FOR UPDATE' : '');
        $row = $this->db->query($sql, [$branchId, $id])->row_array();

        return $row ?: null;
    }

    public function periodCovering(int $branchId, string $date): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('start_date <=', $date)->where('end_date >=', $date)->limit(1)->get(self::PERIODS)->row_array();

        return $row ?: null;
    }

    /** Closed periods overlapping [from, to]. */
    public function closedPeriodsBetween(int $branchId, string $from, string $to): array
    {
        return $this->db->select('id, start_date, end_date')->where('fk_branchID', $branchId)->where('status', 'closed')
            ->where('start_date <=', $to)->where('end_date >=', $from)->get(self::PERIODS)->result_array();
    }

    public function earlierOpenPeriods(int $branchId, string $before): int
    {
        return (int) $this->db->where('fk_branchID', $branchId)->where('status', 'open')->where('start_date <', $before)->count_all_results(self::PERIODS);
    }

    public function updatePeriod(int $branchId, int $id, array $row): void
    {
        $this->db->where('fk_branchID', $branchId)->where('id', $id)->update(self::PERIODS, $row);
    }

    public function openPeriodsOfYear(int $yearId): int
    {
        return (int) $this->db->where('year_id', $yearId)->where('status', 'open')->count_all_results(self::PERIODS);
    }

    /** Debit / credit / line count per ledger for vouchers dated in [from, to]. */
    public function ledgerTotals(string $from, string $to): array
    {
        return $this->db->select("ve.ledger_id, SUM(CASE WHEN ve.entry_type = 'Dr' THEN ve.amount ELSE 0 END) AS debit, SUM(CASE WHEN ve.entry_type = 'Cr' THEN ve.amount ELSE 0 END) AS credit, COUNT(*) AS line_count", false)
            ->from('voucher_entries ve')->join('account_vouchers av', 'av.id = ve.voucher_id')
            ->where('av.transaction_date >=', $from)->where('av.transaction_date <=', $to)
            ->group_by('ve.ledger_id')->get()->result_array();
    }

    public function replaceSnapshot(int $periodId, array $rows): void
    {
        $this->db->where('period_id', $periodId)->delete(self::SNAPSHOTS);
        if ($rows !== []) {
            foreach ($rows as &$row) {
                $row['period_id'] = $periodId;
            }
            unset($row);
            $this->db->insert_batch(self::SNAPSHOTS, $rows);
        }
    }

    public function snapshot(int $periodId): array
    {
        return $this->db->select('ledger_id, debit, credit, line_count')->where('period_id', $periodId)->get(self::SNAPSHOTS)->result_array();
    }

    /** Vouchers dated in [from, to] created or changed after $since. */
    public function vouchersChangedSince(string $from, string $to, string $since): array
    {
        return $this->db->select('id, voucher_no, voucher_type, transaction_date, reference_module, reference_id, created_at, updated_at')
            ->where('transaction_date >=', $from)->where('transaction_date <=', $to)
            ->group_start()->where('created_at >', $since)->or_where('updated_at >', $since)->group_end()
            ->order_by('transaction_date', 'ASC')->order_by('id', 'ASC')->limit(500)->get('account_vouchers')->result_array();
    }

    /** The academy_years row used for account_vouchers.fiscal_year_id: the one containing the date, else the active one (as AccountingService does). */
    public function academyYearIdFor(string $date): ?int
    {
        $row = $this->db->select('id')->where('start_date <=', $date)->where('end_date >=', $date)->order_by('status', 'ASC')->order_by('id', 'DESC')->limit(1)->get('academy_years')->row_array();
        if (!$row) {
            $row = $this->db->select('id')->where('status', 'Active')->order_by('id', 'DESC')->limit(1)->get('academy_years')->row_array();
        }

        return $row ? (int) $row['id'] : null;
    }

    // ------------------------------------------------------------- tag lists

    public function listRows(string $kind, int $branchId, array $filters = []): array
    {
        $table = self::LISTS[$kind];
        $this->db->select('t.*')->from($table . ' t')->where('t.fk_branchID', $branchId);
        if ($kind === 'cost_centre' || $kind === 'project') {
            $this->db->select('u.name AS org_unit_name')->join('uni_org_units u', 'u.id = t.org_unit_id', 'left');
        }
        if ($kind === 'project') {
            $this->db->select('f.code AS fund_code, f.name AS fund_name')->join(self::LISTS['fund'] . ' f', 'f.id = t.fund_id', 'left');
        }
        if (!empty($filters['status'])) {
            $this->db->where('t.status', $filters['status']);
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('t.id', $filters['ids']);
        }
        if (!empty($filters['org_unit_ids'])) {
            $this->db->where_in('t.org_unit_id', $filters['org_unit_ids']);
        }
        if (!empty($filters['fund_id'])) {
            $this->db->where('t.fund_id', $filters['fund_id']);
        }
        if (!empty($filters['q'])) {
            $this->db->group_start()->like('t.code', $filters['q'])->or_like($kind === 'project' ? 't.title' : 't.name', $filters['q'])->group_end();
        }
        $this->db->order_by($kind === 'budget_head' ? 't.sort_order' : 't.code', 'ASC');
        if ($kind === 'budget_head') {
            $this->db->order_by('t.code', 'ASC');
        }

        return $this->db->get()->result_array();
    }

    public function listRow(string $kind, int $branchId, int $id): ?array
    {
        $rows = $id > 0 ? $this->listRows($kind, $branchId, ['ids' => [$id]]) : [];

        return $rows[0] ?? null;
    }

    public function listCodeTaken(string $kind, int $branchId, string $code, int $exceptId = 0): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('code', $code)->where('id <>', $exceptId)->count_all_results(self::LISTS[$kind]) > 0;
    }

    public function insertListRow(string $kind, array $row): int
    {
        $this->db->insert(self::LISTS[$kind], $row);

        return (int) $this->db->insert_id();
    }

    public function updateListRow(string $kind, int $branchId, int $id, array $row): void
    {
        $this->db->where('fk_branchID', $branchId)->where('id', $id)->update(self::LISTS[$kind], $row);
    }

    /** Is the tag (column = id) used on a line, a ledger default or a posting rule (or, for a fund, a U7 scholarship scheme)? */
    public function tagUsed(string $column, int $id): bool
    {
        foreach ([self::DIMENSIONS, self::DEFAULTS, self::RULES] as $table) {
            if ($this->db->where($column, $id)->count_all_results($table) > 0) {
                return true;
            }
        }

        // M13: agency heads cover budget heads; consultancy assignments name their fund.
        if ($column === 'budget_head_id' && $this->db->table_exists('uni_rsh_head_type_budget_heads') && $this->db->where('budget_head_id', $id)->count_all_results('uni_rsh_head_type_budget_heads') > 0) {
            return true;
        }
        if ($column === 'fund_id' && $this->db->table_exists('uni_rsh_consultancies') && $this->db->where('fund_id', $id)->count_all_results('uni_rsh_consultancies') > 0) {
            return true;
        }

        return $column === 'fund_id' && $this->db->table_exists('uni_fee_scholarship_schemes') && $this->db->where('fund_id', $id)->count_all_results('uni_fee_scholarship_schemes') > 0;
    }

    /** M6 budget allocations using a fund / budget head (column = id); $activeOnly: not yet frozen by carry-forward. 0 when M6 is not installed. */
    public function budgetAllocationCount(string $column, int $id, bool $activeOnly = false): int
    {
        if (!in_array($column, ['fund_id', 'budget_head_id'], true) || !$this->db->table_exists('uni_bud_allocations')) {
            return 0;
        }
        $this->db->where($column, $id);
        if ($activeOnly) {
            $this->db->where('status', 'active');
        }

        return (int) $this->db->count_all_results('uni_bud_allocations');
    }

    /** Open M8a requisition lines charged to a fund / budget head (column = id). 0 when M8a is not installed. */
    public function openRequisitionLineCount(string $column, int $id): int
    {
        if (!in_array($column, ['fund_id', 'budget_head_id'], true) || !$this->db->table_exists('proc_requisition_lines')) {
            return 0;
        }

        return (int) $this->db->from('proc_requisition_lines l')->join('proc_requisitions r', 'r.id = l.requisition_id')->where('l.' . $column, $id)->where('l.status', 'open')
            ->where_not_in('r.status', ['closed', 'rejected', 'cancelled'])->count_all_results();
    }

    /** @return array<int, list<int>> budget head id => ledger ids */
    public function budgetHeadLedgers(array $headIds): array
    {
        $out = array_fill_keys($headIds, []);
        if ($headIds !== []) {
            foreach ($this->db->where_in('budget_head_id', $headIds)->get(self::HEAD_LEDGERS)->result_array() as $r) {
                $out[(int) $r['budget_head_id']][] = (int) $r['ledger_id'];
            }
        }

        return $out;
    }

    public function setBudgetHeadLedgers(int $headId, array $ledgerIds): void
    {
        $this->db->where('budget_head_id', $headId)->delete(self::HEAD_LEDGERS);
        if ($ledgerIds !== []) {
            $this->db->insert_batch(self::HEAD_LEDGERS, array_map(static fn ($l) => ['budget_head_id' => $headId, 'ledger_id' => $l], $ledgerIds));
        }
    }

    /** @return array<int, list<int>> fund id => budget head ids */
    public function fundBudgetHeads(array $fundIds): array
    {
        $out = array_fill_keys($fundIds, []);
        if ($fundIds !== []) {
            foreach ($this->db->where_in('fund_id', $fundIds)->get(self::FUND_HEADS)->result_array() as $r) {
                $out[(int) $r['fund_id']][] = (int) $r['budget_head_id'];
            }
        }

        return $out;
    }

    public function setFundBudgetHeads(int $fundId, array $headIds): void
    {
        $this->db->where('fund_id', $fundId)->delete(self::FUND_HEADS);
        if ($headIds !== []) {
            $this->db->insert_batch(self::FUND_HEADS, array_map(static fn ($h) => ['fund_id' => $fundId, 'budget_head_id' => $h], $headIds));
        }
    }

    /** Parent chain of a budget head (ids, nearest first), for cycle checks. */
    public function budgetHeadAncestors(int $branchId, int $id): array
    {
        $seen = [];
        while ($id > 0 && !in_array($id, $seen, true) && count($seen) < 50) {
            $seen[] = $id;
            $row = $this->db->select('parent_id')->where('fk_branchID', $branchId)->where('id', $id)->get(self::LISTS['budget_head'])->row_array();
            $id = $row && $row['parent_id'] !== null ? (int) $row['parent_id'] : 0;
        }

        return $seen;
    }

    // ------------------------------------------------- ledger defaults / rules

    public function ledgerDefaults(int $branchId, array $ledgerIds = []): array
    {
        $this->db->select('d.*, l.name AS ledger_name, l.code AS ledger_code')->from(self::DEFAULTS . ' d')->join('account_ledgers l', 'l.id = d.ledger_id', 'left')->where('d.fk_branchID', $branchId);
        if ($ledgerIds !== []) {
            $this->db->where_in('d.ledger_id', $ledgerIds);
        }

        return $this->db->order_by('l.name', 'ASC')->get()->result_array();
    }

    public function saveLedgerDefault(int $branchId, int $ledgerId, array $row): void
    {
        $exists = $this->db->where('fk_branchID', $branchId)->where('ledger_id', $ledgerId)->count_all_results(self::DEFAULTS) > 0;
        if ($exists) {
            $this->db->where('fk_branchID', $branchId)->where('ledger_id', $ledgerId)->update(self::DEFAULTS, $row);
        } else {
            $this->db->insert(self::DEFAULTS, $row + ['fk_branchID' => $branchId, 'ledger_id' => $ledgerId]);
        }
    }

    public function deleteLedgerDefault(int $branchId, int $ledgerId): int
    {
        $this->db->where('fk_branchID', $branchId)->where('ledger_id', $ledgerId)->delete(self::DEFAULTS);

        return (int) $this->db->affected_rows();
    }

    public function rules(int $branchId, array $filters = []): array
    {
        $this->db->select('r.*, l.name AS ledger_name, l.code AS ledger_code')->from(self::RULES . ' r')->join('account_ledgers l', 'l.id = r.ledger_id', 'left')->where('r.fk_branchID', $branchId);
        foreach (['source_module', 'event', 'status'] as $key) {
            if (!empty($filters[$key])) {
                $this->db->where('r.' . $key, $filters[$key]);
            }
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('r.id', $filters['ids']);
        }

        return $this->db->order_by('r.source_module', 'ASC')->order_by('r.event', 'ASC')->order_by('r.line_role', 'ASC')->order_by('r.effective_from', 'DESC')->get()->result_array();
    }

    public function rule(int $branchId, int $id): ?array
    {
        $rows = $id > 0 ? $this->rules($branchId, ['ids' => [$id]]) : [];

        return $rows[0] ?? null;
    }

    public function ruleTaken(int $branchId, string $module, string $event, string $role, string $from, int $exceptId = 0): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('source_module', $module)->where('event', $event)->where('line_role', $role)->where('effective_from', $from)
            ->where('id <>', $exceptId)->count_all_results(self::RULES) > 0;
    }

    public function insertRule(array $row): int
    {
        $this->db->insert(self::RULES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateRule(int $branchId, int $id, array $row): void
    {
        $this->db->where('fk_branchID', $branchId)->where('id', $id)->update(self::RULES, $row);
    }

    /** The active rule in force on $date (latest effective_from on or before it). */
    public function ruleFor(int $branchId, string $module, string $event, string $role, string $date): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('source_module', $module)->where('event', $event)->where('line_role', $role)
            ->where('status', 'active')->where('effective_from <=', $date)->order_by('effective_from', 'DESC')->limit(1)->get(self::RULES)->row_array();

        return $row ?: null;
    }

    // -------------------------------------------------------------- postings

    /** Claims source + document + event. false when it was claimed before (the caller then reads it). Waits for a concurrent claim to finish. */
    public function claimPosting(array $row): bool
    {
        $this->db->query('INSERT IGNORE INTO ' . self::POSTINGS . ' (fk_branchID, source_module, document_id, event, posted_by, posted_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$row['fk_branchID'], $row['source_module'], $row['document_id'], $row['event'], $row['posted_by'], $row['posted_at']]);

        return $this->db->affected_rows() > 0;
    }

    public function postingByEvent(int $branchId, string $module, int $documentId, string $event, bool $forUpdate = false): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::POSTINGS . ' WHERE fk_branchID = ? AND source_module = ? AND document_id = ? AND event = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$branchId, $module, $documentId, $event])->row_array();

        return $row ?: null;
    }

    public function updatePosting(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::POSTINGS, $row);
    }

    public function reversalOf(int $postingId): ?array
    {
        $row = $this->db->where('reversal_of_id', $postingId)->limit(1)->get(self::POSTINGS)->row_array();

        return $row ?: null;
    }

    public function postings(int $branchId, array $filters): array
    {
        $this->db->select('p.*, v.voucher_no, v.voucher_type, v.transaction_date')->from(self::POSTINGS . ' p')->join('account_vouchers v', 'v.id = p.voucher_id', 'left')->where('p.fk_branchID', $branchId);
        foreach (['source_module', 'document_id', 'event'] as $key) {
            if (isset($filters[$key]) && $filters[$key] !== '') {
                $this->db->where('p.' . $key, $filters[$key]);
            }
        }

        return $this->db->order_by('p.id', 'DESC')->limit(500)->get()->result_array();
    }

    public function isPostedVoucher(int $voucherId): bool
    {
        return $this->db->where('voucher_id', $voucherId)->count_all_results(self::POSTINGS) > 0;
    }

    // ----------------------------------------------------------------- lines

    /** Line ids of a voucher in insert order. */
    public function voucherEntryIds(int $voucherId): array
    {
        return array_map('intval', array_column($this->db->select('id')->where('voucher_id', $voucherId)->order_by('id', 'ASC')->get('voucher_entries')->result_array(), 'id'));
    }

    /** Lines with voucher date, ledger and tags. Filters: ids, from_date, to_date, ledger_id, voucher_id, tagged (yes|no), posted (yes|no), tag columns, org_unit_ids. */
    public function entries(int $branchId, array $filters, int $limit = 100, int $offset = 0): array
    {
        $this->entriesQuery($branchId, $filters);
        $this->db->select('ve.id AS entry_id, ve.voucher_id, ve.ledger_id, ve.amount, ve.entry_type, ve.line_narration, av.voucher_no, av.voucher_type, av.transaction_date,
            av.reference_module, av.reference_id, l.name AS ledger_name, l.code AS ledger_code, d.campus_id, d.org_unit_id, d.cost_centre_id, d.fund_id, d.budget_head_id, d.project_id,
            d.source AS tag_source, d.tagged_by, d.tagged_at, p.id AS posting_id', false)
            ->order_by('av.transaction_date', 'ASC')->order_by('ve.id', 'ASC');
        if ($limit > 0) {
            $this->db->limit($limit, $offset);
        }

        return $this->db->get()->result_array();
    }

    public function countEntries(int $branchId, array $filters): int
    {
        $this->entriesQuery($branchId, $filters);

        return (int) $this->db->count_all_results();
    }

    private function entriesQuery(int $branchId, array $filters): void
    {
        $this->db->from('voucher_entries ve')->join('account_vouchers av', 'av.id = ve.voucher_id')->join('account_ledgers l', 'l.id = ve.ledger_id', 'left')
            ->join(self::DIMENSIONS . ' d', 'd.entry_id = ve.id AND d.fk_branchID = ' . (int) $branchId, 'left')
            ->join(self::POSTINGS . ' p', 'p.voucher_id = ve.voucher_id', 'left');
        if (!empty($filters['ids'])) {
            $this->db->where_in('ve.id', $filters['ids']);
        }
        if (!empty($filters['from_date'])) {
            $this->db->where('av.transaction_date >=', $filters['from_date']);
        }
        if (!empty($filters['to_date'])) {
            $this->db->where('av.transaction_date <=', $filters['to_date']);
        }
        if (!empty($filters['ledger_id'])) {
            $this->db->where('ve.ledger_id', $filters['ledger_id']);
        }
        if (!empty($filters['ledger_ids'])) {
            $this->db->where_in('ve.ledger_id', $filters['ledger_ids']);
        }
        if (!empty($filters['voucher_id'])) {
            $this->db->where('ve.voucher_id', $filters['voucher_id']);
        }
        if (($filters['tagged'] ?? null) === 'yes') {
            $this->db->where('d.entry_id IS NOT NULL', null, false);
        } elseif (($filters['tagged'] ?? null) === 'no') {
            $this->db->where('d.entry_id IS NULL', null, false);
        }
        if (($filters['posted'] ?? null) === 'no') {
            $this->db->where('p.id IS NULL', null, false);
        }
        foreach (self::TAG_COLUMNS as $column) {
            if (!empty($filters[$column])) {
                $this->db->where('d.' . $column, $filters[$column]);
            }
        }
        if (!empty($filters['org_unit_ids'])) {
            $this->db->where_in('d.org_unit_id', $filters['org_unit_ids']);
        }
    }

    public function saveDimension(array $row): void
    {
        $this->db->query('INSERT INTO ' . self::DIMENSIONS . ' (entry_id, voucher_id, fk_branchID, campus_id, org_unit_id, cost_centre_id, fund_id, budget_head_id, project_id, source, tagged_by, tagged_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE campus_id = VALUES(campus_id), org_unit_id = VALUES(org_unit_id), cost_centre_id = VALUES(cost_centre_id), fund_id = VALUES(fund_id),
            budget_head_id = VALUES(budget_head_id), project_id = VALUES(project_id), source = VALUES(source), tagged_by = VALUES(tagged_by), tagged_at = VALUES(tagged_at)',
            [$row['entry_id'], $row['voucher_id'], $row['fk_branchID'], $row['campus_id'], $row['org_unit_id'], $row['cost_centre_id'], $row['fund_id'], $row['budget_head_id'],
                $row['project_id'], $row['source'], $row['tagged_by'], $row['tagged_at']]);
    }

    public function deleteDimensions(int $branchId, array $entryIds): void
    {
        if ($entryIds !== []) {
            $this->db->where('fk_branchID', $branchId)->where_in('entry_id', $entryIds)->delete(self::DIMENSIONS);
        }
    }

    public function dimensionsOfVoucher(int $voucherId): array
    {
        return array_column($this->db->where('voucher_id', $voucherId)->get(self::DIMENSIONS)->result_array(), null, 'entry_id');
    }

    // --------------------------------------------------------------- reports

    /**
     * Debit / credit per (group tag, ledger) for vouchers dated in [from, to].
     * $group is a tag column or null (per ledger only). Filters: tag columns, campus_id, org_unit_ids, tagged_only, untagged_only.
     */
    public function totalsBy(int $branchId, ?string $group, string $from, string $to, array $filters = []): array
    {
        $groupSql = $group === null ? 'NULL' : 'd.' . $group;
        $this->db->select($groupSql . ' AS group_id, ve.ledger_id, l.name AS ledger_name, l.code AS ledger_code, g.nature,'
            . " SUM(CASE WHEN ve.entry_type = 'Dr' THEN ve.amount ELSE 0 END) AS debit, SUM(CASE WHEN ve.entry_type = 'Cr' THEN ve.amount ELSE 0 END) AS credit, COUNT(*) AS line_count", false)
            ->from('voucher_entries ve')->join('account_vouchers av', 'av.id = ve.voucher_id')
            ->join('account_ledgers l', 'l.id = ve.ledger_id', 'left')->join('account_groups g', 'g.id = l.group_id', 'left')
            ->join(self::DIMENSIONS . ' d', 'd.entry_id = ve.id AND d.fk_branchID = ' . (int) $branchId, 'left')
            ->where('av.transaction_date >=', $from)->where('av.transaction_date <=', $to);
        foreach (array_merge(self::TAG_COLUMNS, ['campus_id']) as $column) {
            if (!empty($filters[$column])) {
                $this->db->where('d.' . $column, $filters[$column]);
            }
        }
        if (!empty($filters['org_unit_ids'])) {
            $this->db->where_in('d.org_unit_id', $filters['org_unit_ids']);
        }
        if (!empty($filters['tagged_only'])) {
            $this->db->where('d.entry_id IS NOT NULL', null, false);
        }
        if (!empty($filters['untagged_only'])) {
            $this->db->where('d.entry_id IS NULL', null, false);
        }
        if ($group !== null) {
            $this->db->group_by('d.' . $group);
        }

        return $this->db->group_by(['ve.ledger_id', 'l.name', 'l.code', 'g.nature'])->get()->result_array();
    }
}
