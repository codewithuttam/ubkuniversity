<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFinanceModel.php';

/**
 * Tenant-DB access for university budgets (module M6; tenant migration
 * 20261209_014). Extends the M5 model, so financial years, tag lists, org
 * units and the tagged voucher lines are read in one place.
 *
 * Every change to an allocation's totals goes through addMovement() after an
 * event row was inserted (insertEvent), and always on a row the caller has
 * locked with SELECT ... FOR UPDATE (lockAllocations / allocationByKey).
 */
class UniversityBudgetModel extends UniversityFinanceModel
{
    private const HEAD_SETTINGS = 'uni_bud_head_settings';
    private const FUND_SETTINGS = 'uni_bud_fund_settings';
    private const CALENDARS = 'uni_bud_calendars';
    private const PROPOSALS = 'uni_bud_proposals';
    private const PROPOSAL_LINES = 'uni_bud_proposal_lines';
    private const ALLOCATIONS = 'uni_bud_allocations';
    private const CHANGES = 'uni_bud_changes';
    private const CHANGE_LINES = 'uni_bud_change_lines';
    private const COMMITMENTS = 'uni_bud_commitments';
    private const EVENTS = 'uni_bud_events';

    /** Allocation total column moved by each event type (budget side); null = committed only. */
    public const EVENT_COLUMNS = [
        'original' => 'original_amount', 'supplementary' => 'supplementary_amount', 'reduction' => 'reduction_amount',
        'transfer_in' => 'transfer_in', 'transfer_out' => 'transfer_out', 'carry_in' => 'carried_in', 'carry_out' => 'carried_out',
        'reserve' => null, 'adjust' => null, 'release' => null, 'close' => null, 'cancel' => null, 'release_undo' => null,
    ];
    /** Budget columns that grow when the budget goes down. */
    public const DECREASING = ['reduction_amount', 'transfer_out', 'carried_out'];

    public function isAvailable(): bool
    {
        if (!parent::isAvailable()) {
            return false;
        }
        foreach ([self::HEAD_SETTINGS, self::FUND_SETTINGS, self::CALENDARS, self::PROPOSALS, self::PROPOSAL_LINES, self::ALLOCATIONS, self::CHANGES, self::CHANGE_LINES,
            self::COMMITMENTS, self::EVENTS] as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    public function yearCovering(int $branchId, string $date): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('start_date <=', $date)->where('end_date >=', $date)->limit(1)->get('uni_fin_years')->row_array();

        return $row ?: null;
    }

    /** Who gave the last approval of an M4 instance (for events written by approval listeners); the engine's own closing row (system) is skipped. */
    public function lastApprover(int $instanceId): ?array
    {
        $row = $this->db->select('actor_id, actor_type')->where('instance_id', $instanceId)->where('action', 'approve')->where('actor_type <>', 'system')->order_by('id', 'DESC')->limit(1)->get('uni_workflow_actions')->row_array();
        if (!$row) {
            $row = $this->db->select('submitted_by AS actor_id, submitted_by_type AS actor_type')->where('id', $instanceId)->get('uni_workflow_instances')->row_array();
        }

        return $row ?: null;
    }

    /** @return array<int, int> budget head id => number of active children */
    public function headChildCounts(int $branchId): array
    {
        $rows = $this->db->select('parent_id, COUNT(*) AS n')->where('fk_branchID', $branchId)->where('parent_id IS NOT NULL', null, false)->group_by('parent_id')->get('uni_fin_budget_heads')->result_array();

        return array_map('intval', array_column($rows, 'n', 'parent_id'));
    }

    // ---------------------------------------------------------------- settings

    /** @return array<int, array> budget head id => setting */
    public function headSettings(int $branchId): array
    {
        return array_column($this->db->where('fk_branchID', $branchId)->get(self::HEAD_SETTINGS)->result_array(), null, 'budget_head_id');
    }

    public function saveHeadSetting(int $branchId, int $headId, array $row): void
    {
        $this->db->query('INSERT INTO ' . self::HEAD_SETTINGS . ' (budget_head_id, fk_branchID, control_mode, warn_percent, updated_by) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE control_mode = VALUES(control_mode), warn_percent = VALUES(warn_percent), updated_by = VALUES(updated_by)',
            [$headId, $branchId, $row['control_mode'], $row['warn_percent'], $row['updated_by']]);
    }

    public function deleteHeadSetting(int $branchId, int $headId): void
    {
        $this->db->where('fk_branchID', $branchId)->where('budget_head_id', $headId)->delete(self::HEAD_SETTINGS);
    }

    /** @return array<int, array> fund id => setting */
    public function fundSettings(int $branchId): array
    {
        return array_column($this->db->where('fk_branchID', $branchId)->get(self::FUND_SETTINGS)->result_array(), null, 'fund_id');
    }

    public function saveFundSetting(int $branchId, int $fundId, int $carry, int $by): void
    {
        $this->db->query('INSERT INTO ' . self::FUND_SETTINGS . ' (fund_id, fk_branchID, carry_unspent, updated_by) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE carry_unspent = VALUES(carry_unspent), updated_by = VALUES(updated_by)', [$fundId, $branchId, $carry, $by]);
    }

    // --------------------------------------------------------------- calendars

    public function calendars(int $branchId): array
    {
        return $this->db->select('c.*, y.code AS year_code, y.start_date AS year_start, y.end_date AS year_end')->from(self::CALENDARS . ' c')->join('uni_fin_years y', 'y.id = c.year_id')
            ->where('c.fk_branchID', $branchId)->order_by('y.start_date', 'DESC')->get()->result_array();
    }

    public function calendar(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        $row = $this->db->query('SELECT c.*, y.code AS year_code, y.start_date AS year_start, y.end_date AS year_end FROM ' . self::CALENDARS . ' c JOIN uni_fin_years y ON y.id = c.year_id'
            . ' WHERE c.fk_branchID = ? AND c.id = ?' . ($forUpdate ? ' FOR UPDATE' : ''), [$branchId, $id])->row_array();

        return $row ?: null;
    }

    public function calendarForYear(int $branchId, int $yearId): ?array
    {
        $row = $this->db->select('id')->where('fk_branchID', $branchId)->where('year_id', $yearId)->get(self::CALENDARS)->row_array();

        return $row ? $this->calendar($branchId, (int) $row['id']) : null;
    }

    public function insertCalendar(array $row): int
    {
        $this->db->insert(self::CALENDARS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateCalendar(int $branchId, int $id, array $row): void
    {
        $this->db->where('fk_branchID', $branchId)->where('id', $id)->update(self::CALENDARS, $row);
    }

    // --------------------------------------------------------------- proposals

    /** Filters: calendar_id, status, statuses, org_unit_ids, ids. */
    public function proposals(int $branchId, array $filters = []): array
    {
        $this->db->select('p.*, u.code AS org_unit_code, u.name AS org_unit_name, c.year_id, y.code AS year_code, w.status AS approval_status')->from(self::PROPOSALS . ' p')
            ->join('uni_org_units u', 'u.id = p.org_unit_id')->join(self::CALENDARS . ' c', 'c.id = p.calendar_id')->join('uni_fin_years y', 'y.id = c.year_id')
            ->join('uni_workflow_instances w', 'w.id = p.workflow_instance_id', 'left')->where('p.fk_branchID', $branchId);
        foreach (['calendar_id', 'status'] as $key) {
            if (!empty($filters[$key])) {
                $this->db->where('p.' . $key, $filters[$key]);
            }
        }
        foreach (['statuses' => 'p.status', 'org_unit_ids' => 'p.org_unit_id', 'ids' => 'p.id'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where_in($column, $filters[$key]);
            }
        }

        return $this->db->order_by('y.start_date', 'DESC')->order_by('u.code', 'ASC')->order_by('p.version_no', 'DESC')->get()->result_array();
    }

    public function proposal(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::PROPOSALS . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->proposals($branchId, ['ids' => [$id]]) : [];

        return $rows[0] ?? null;
    }

    public function maxProposalVersion(int $calendarId, int $unitId): int
    {
        $row = $this->db->select_max('version_no', 'v')->where('calendar_id', $calendarId)->where('org_unit_id', $unitId)->get(self::PROPOSALS)->row_array();

        return (int) ($row['v'] ?? 0);
    }

    public function insertProposal(array $row): int
    {
        $this->db->insert(self::PROPOSALS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateProposal(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::PROPOSALS, $row);
    }

    /** @return array<int, list<array>> proposal id => lines */
    public function proposalLines(array $proposalIds): array
    {
        $out = array_fill_keys($proposalIds, []);
        if ($proposalIds !== []) {
            $rows = $this->db->select('l.*, h.code AS head_code, h.name AS head_name, f.code AS fund_code, f.name AS fund_name')->from(self::PROPOSAL_LINES . ' l')
                ->join('uni_fin_budget_heads h', 'h.id = l.budget_head_id')->join('uni_fin_funds f', 'f.id = l.fund_id')
                ->where_in('l.proposal_id', $proposalIds)->order_by('h.sort_order', 'ASC')->order_by('h.code', 'ASC')->order_by('f.code', 'ASC')->get()->result_array();
            foreach ($rows as $r) {
                $out[(int) $r['proposal_id']][] = $r;
            }
        }

        return $out;
    }

    public function replaceProposalLines(int $proposalId, array $lines): void
    {
        $this->db->where('proposal_id', $proposalId)->delete(self::PROPOSAL_LINES);
        if ($lines !== []) {
            $this->db->insert_batch(self::PROPOSAL_LINES, array_map(static fn ($l) => $l + ['proposal_id' => $proposalId], $lines));
        }
    }

    public function updateProposalLine(int $proposalId, int $lineId, array $row): void
    {
        $this->db->where('proposal_id', $proposalId)->where('id', $lineId)->update(self::PROPOSAL_LINES, $row);
    }

    public function countProposals(int $calendarId, array $statuses): int
    {
        return (int) $this->db->where('calendar_id', $calendarId)->where_in('status', $statuses)->count_all_results(self::PROPOSALS);
    }

    public function cancelDraftProposals(int $calendarId): int
    {
        $this->db->where('calendar_id', $calendarId)->where('status', 'draft')->update(self::PROPOSALS, ['status' => 'cancelled']);

        return (int) $this->db->affected_rows();
    }

    // ------------------------------------------------------------- allocations

    /** Filters: year_id, org_unit_ids, budget_head_id, budget_head_ids, fund_id, status, ids. */
    public function allocations(int $branchId, array $filters = []): array
    {
        $this->db->select('a.*, y.code AS year_code, y.start_date AS year_start, y.end_date AS year_end, u.code AS org_unit_code, u.name AS org_unit_name, u.path AS org_unit_path,
            h.code AS head_code, h.name AS head_name, h.parent_id AS head_parent_id, f.code AS fund_code, f.name AS fund_name', false)
            ->from(self::ALLOCATIONS . ' a')->join('uni_fin_years y', 'y.id = a.year_id')->join('uni_org_units u', 'u.id = a.org_unit_id')
            ->join('uni_fin_budget_heads h', 'h.id = a.budget_head_id')->join('uni_fin_funds f', 'f.id = a.fund_id')->where('a.fk_branchID', $branchId);
        foreach (['year_id', 'budget_head_id', 'fund_id', 'status'] as $key) {
            if (!empty($filters[$key])) {
                $this->db->where('a.' . $key, $filters[$key]);
            }
        }
        foreach (['org_unit_ids' => 'a.org_unit_id', 'budget_head_ids' => 'a.budget_head_id', 'ids' => 'a.id'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where_in($column, $filters[$key]);
            }
        }

        return $this->db->order_by('y.start_date', 'DESC')->order_by('u.code', 'ASC')->order_by('h.code', 'ASC')->order_by('f.code', 'ASC')->get()->result_array();
    }

    public function allocation(int $branchId, int $id): ?array
    {
        $rows = $id > 0 ? $this->allocations($branchId, ['ids' => [$id]]) : [];

        return $rows[0] ?? null;
    }

    /** Locks the rows in id order (no deadlock between two callers locking the same set) and returns them with their labels. */
    public function lockAllocations(int $branchId, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        if ($ids === []) {
            return [];
        }
        $this->db->query('SELECT id FROM ' . self::ALLOCATIONS . ' WHERE fk_branchID = ? AND id IN (' . implode(',', $ids) . ') ORDER BY id FOR UPDATE', [$branchId]);

        return array_column($this->allocations($branchId, ['ids' => $ids]), null, 'id');
    }

    /** The allocation id of a key, created with zero totals when missing and $create is set. Not locked. */
    public function allocationIdByKey(int $branchId, int $yearId, int $unitId, int $headId, int $fundId, ?int $createBy): ?int
    {
        $find = fn () => $this->db->select('id')->where('year_id', $yearId)->where('org_unit_id', $unitId)->where('budget_head_id', $headId)->where('fund_id', $fundId)
            ->where('fk_branchID', $branchId)->get(self::ALLOCATIONS)->row_array();
        $row = $find();
        if (!$row && $createBy !== null) {
            $this->db->query('INSERT IGNORE INTO ' . self::ALLOCATIONS . ' (fk_branchID, year_id, org_unit_id, budget_head_id, fund_id, created_by) VALUES (?, ?, ?, ?, ?, ?)',
                [$branchId, $yearId, $unitId, $headId, $fundId, $createBy]);
            $row = $find();
        }

        return $row ? (int) $row['id'] : null;
    }

    public function setAllocationStatus(int $branchId, array $ids, string $status): void
    {
        if ($ids !== []) {
            $this->db->where('fk_branchID', $branchId)->where_in('id', $ids)->update(self::ALLOCATIONS, ['status' => $status]);
        }
    }

    /** Claims an event key. false = this step happened before (nothing to do). */
    public function insertEvent(array $row): bool
    {
        $columns = array_keys($row);
        $this->db->query('INSERT IGNORE INTO ' . self::EVENTS . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')', array_values($row));

        return $this->db->affected_rows() > 0;
    }

    public function eventByKey(int $branchId, string $key): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('event_key', $key)->get(self::EVENTS)->row_array();

        return $row ?: null;
    }

    /** Applies an event to the locked allocation: $column grows by $budgetPaise (absolute), committed by $committedPaise (signed). */
    public function addMovement(int $allocationId, ?string $column, int $budgetPaise, int $committedPaise): void
    {
        $sets = [];
        $binds = [];
        if ($column !== null && $budgetPaise !== 0) {
            $sets[] = '`' . $column . '` = `' . $column . '` + ?';
            $binds[] = self::decimal($budgetPaise);
        }
        if ($committedPaise !== 0) {
            $sets[] = '`committed_amount` = `committed_amount` + ?';
            $binds[] = self::decimal($committedPaise);
        }
        if ($sets !== []) {
            $binds[] = $allocationId;
            $this->db->query('UPDATE ' . self::ALLOCATIONS . ' SET ' . implode(', ', $sets) . ' WHERE id = ?', $binds);
        }
    }

    public function events(int $branchId, int $allocationId): array
    {
        return $this->db->select('e.*, c.source_module, c.document_id, c.line_key, c.document_ref')->from(self::EVENTS . ' e')->join(self::COMMITMENTS . ' c', 'c.id = e.commitment_id', 'left')
            ->where('e.fk_branchID', $branchId)->where('e.allocation_id', $allocationId)->order_by('e.id', 'ASC')->get()->result_array();
    }

    /** Per allocation and event type: SUM(budget_delta), SUM(committed_delta). */
    public function eventSums(int $branchId, ?int $yearId): array
    {
        $this->db->select('e.allocation_id, e.event_type, SUM(e.budget_delta) AS budget, SUM(e.committed_delta) AS committed', false)->from(self::EVENTS . ' e')
            ->join(self::ALLOCATIONS . ' a', 'a.id = e.allocation_id')->where('e.fk_branchID', $branchId);
        if ($yearId !== null) {
            $this->db->where('a.year_id', $yearId);
        }

        return $this->db->group_by(['e.allocation_id', 'e.event_type'])->get()->result_array();
    }

    /** Per allocation: open amount (amount - released) of reserved / converted commitments. */
    public function openCommitmentSums(int $branchId, ?int $yearId): array
    {
        $this->db->select('c.allocation_id, SUM(c.amount - c.released) AS open_amount', false)->from(self::COMMITMENTS . ' c')->join(self::ALLOCATIONS . ' a', 'a.id = c.allocation_id')
            ->where('c.fk_branchID', $branchId)->where_in('c.status', ['reserved', 'converted']);
        if ($yearId !== null) {
            $this->db->where('a.year_id', $yearId);
        }

        return array_column($this->db->group_by('c.allocation_id')->get()->result_array(), 'open_amount', 'allocation_id');
    }

    // ------------------------------------------------------------- commitments

    /** Filters: allocation_ids, status, statuses, source_module, document_id, year_id, org_unit_ids, ids. */
    public function commitments(int $branchId, array $filters = [], int $limit = 500): array
    {
        $this->db->select('c.*, a.year_id, a.org_unit_id, a.budget_head_id, a.fund_id, u.name AS org_unit_name, h.code AS head_code, h.name AS head_name, f.code AS fund_code, y.code AS year_code,
            w.status AS override_status', false)
            ->from(self::COMMITMENTS . ' c')->join(self::ALLOCATIONS . ' a', 'a.id = c.allocation_id')->join('uni_org_units u', 'u.id = a.org_unit_id')
            ->join('uni_fin_budget_heads h', 'h.id = a.budget_head_id')->join('uni_fin_funds f', 'f.id = a.fund_id')->join('uni_fin_years y', 'y.id = a.year_id')
            ->join('uni_workflow_instances w', 'w.id = c.override_workflow_instance_id', 'left')->where('c.fk_branchID', $branchId);
        foreach (['status' => 'c.status', 'source_module' => 'c.source_module', 'document_id' => 'c.document_id', 'year_id' => 'a.year_id'] as $key => $column) {
            if (isset($filters[$key]) && $filters[$key] !== '' && $filters[$key] !== null) {
                $this->db->where($column, $filters[$key]);
            }
        }
        foreach (['allocation_ids' => 'c.allocation_id', 'statuses' => 'c.status', 'org_unit_ids' => 'a.org_unit_id', 'ids' => 'c.id'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where_in($column, $filters[$key]);
            }
        }

        return $this->db->order_by('c.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function commitment(int $branchId, int $id): ?array
    {
        $rows = $id > 0 ? $this->commitments($branchId, ['ids' => [$id]], 1) : [];

        return $rows[0] ?? null;
    }

    /** Locks and returns the commitment of a source line (null when none). */
    public function commitmentBySource(int $branchId, string $module, int $documentId, string $lineKey, bool $forUpdate = false): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::COMMITMENTS . ' WHERE fk_branchID = ? AND source_module = ? AND document_id = ? AND line_key = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$branchId, $module, $documentId, $lineKey])->row_array();

        return $row ?: null;
    }

    public function lockCommitment(int $branchId, int $id): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::COMMITMENTS . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id])->row_array();

        return $row ?: null;
    }

    /** Claims the source line. false when it exists already. */
    public function insertCommitment(array $row): bool
    {
        $columns = array_keys($row);
        $this->db->query('INSERT IGNORE INTO ' . self::COMMITMENTS . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')', array_values($row));

        return $this->db->affected_rows() > 0;
    }

    public function updateCommitment(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::COMMITMENTS, $row);
    }

    /** Reserved / converted commitments with an open amount on the given allocations, locked. */
    public function lockOpenCommitments(int $branchId, array $allocationIds): array
    {
        if ($allocationIds === []) {
            return [];
        }

        return $this->db->query('SELECT * FROM ' . self::COMMITMENTS . ' WHERE fk_branchID = ? AND allocation_id IN (' . implode(',', array_map('intval', $allocationIds)) . ")
            AND status IN ('reserved', 'converted') AND amount > released ORDER BY id FOR UPDATE", [$branchId])->result_array();
    }

    public function pendingOverrides(int $branchId, array $allocationIds): int
    {
        return $allocationIds === [] ? 0 : (int) $this->db->where('fk_branchID', $branchId)->where_in('allocation_id', $allocationIds)->where('status', 'pending_approval')->count_all_results(self::COMMITMENTS);
    }

    // ----------------------------------------------------------------- changes

    /** Filters: year_id, change_type, status, statuses, org_unit_ids (raising unit), touching_unit_ids (raising unit or any line), ids. */
    public function changes(int $branchId, array $filters = []): array
    {
        $this->db->select('c.*, y.code AS year_code, ty.code AS target_year_code, u.name AS org_unit_name, w.status AS approval_status')->from(self::CHANGES . ' c')
            ->join('uni_fin_years y', 'y.id = c.year_id')->join('uni_fin_years ty', 'ty.id = c.target_year_id', 'left')->join('uni_org_units u', 'u.id = c.org_unit_id')
            ->join('uni_workflow_instances w', 'w.id = c.workflow_instance_id', 'left')->where('c.fk_branchID', $branchId);
        foreach (['year_id', 'change_type', 'status'] as $key) {
            if (!empty($filters[$key])) {
                $this->db->where('c.' . $key, $filters[$key]);
            }
        }
        foreach (['statuses' => 'c.status', 'org_unit_ids' => 'c.org_unit_id', 'ids' => 'c.id'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->db->where_in($column, $filters[$key]);
            }
        }
        if (!empty($filters['touching_unit_ids'])) {
            $units = implode(',', array_map('intval', $filters['touching_unit_ids']));
            $this->db->where('(c.org_unit_id IN (' . $units . ') OR c.id IN (SELECT l.change_id FROM ' . self::CHANGE_LINES . ' l WHERE l.org_unit_id IN (' . $units . ')))', null, false);
        }

        return $this->db->order_by('c.id', 'DESC')->limit(500)->get()->result_array();
    }

    public function change(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::CHANGES . ' WHERE fk_branchID = ? AND id = ? FOR UPDATE', [$branchId, $id]);
        }
        $rows = $id > 0 ? $this->changes($branchId, ['ids' => [$id]]) : [];

        return $rows[0] ?? null;
    }

    public function insertChange(array $row): int
    {
        $this->db->insert(self::CHANGES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateChange(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::CHANGES, $row);
    }

    /** @return array<int, list<array>> change id => lines */
    public function changeLines(array $changeIds): array
    {
        $out = array_fill_keys($changeIds, []);
        if ($changeIds !== []) {
            $rows = $this->db->select('l.*, y.code AS year_code, u.code AS org_unit_code, u.name AS org_unit_name, h.code AS head_code, h.name AS head_name, f.code AS fund_code, f.name AS fund_name')
                ->from(self::CHANGE_LINES . ' l')->join('uni_fin_years y', 'y.id = l.year_id')->join('uni_org_units u', 'u.id = l.org_unit_id')
                ->join('uni_fin_budget_heads h', 'h.id = l.budget_head_id')->join('uni_fin_funds f', 'f.id = l.fund_id')
                ->where_in('l.change_id', $changeIds)->order_by('l.id', 'ASC')->get()->result_array();
            foreach ($rows as $r) {
                $out[(int) $r['change_id']][] = $r;
            }
        }

        return $out;
    }

    public function replaceChangeLines(int $changeId, array $lines): void
    {
        $this->db->where('change_id', $changeId)->delete(self::CHANGE_LINES);
        if ($lines !== []) {
            $this->db->insert_batch(self::CHANGE_LINES, array_map(static fn ($l) => $l + ['change_id' => $changeId], $lines));
        }
    }

    public function setChangeLineAllocation(int $lineId, int $allocationId): void
    {
        $this->db->where('id', $lineId)->update(self::CHANGE_LINES, ['allocation_id' => $allocationId]);
    }

    /** Next document number for the budget office's manual commitments; locks the range so two callers never get the same one. */
    public function nextManualDocumentId(int $branchId): int
    {
        $row = $this->db->query('SELECT MAX(document_id) AS m FROM ' . self::COMMITMENTS . " WHERE fk_branchID = ? AND source_module = 'manual' FOR UPDATE", [$branchId])->row_array();

        return (int) ($row['m'] ?? 0) + 1;
    }

    public function liveChanges(int $branchId, string $type, int $yearId): int
    {
        return (int) $this->db->where('fk_branchID', $branchId)->where('change_type', $type)->where('year_id', $yearId)->where_in('status', ['pending', 'returned'])->count_all_results(self::CHANGES);
    }

    // ----------------------------------------------------------------- actuals

    /**
     * Actual spend (debit - credit, DECIMAL string) per (org unit, budget head, fund) of lines tagged with a
     * budget head and dated in [from, to]. Filters: org_unit_ids, budget_head_ids, fund_id, keys (list of [unit, head, fund]).
     */
    public function actuals(string $from, string $to, array $filters = []): array
    {
        $this->db->select("d.org_unit_id, d.budget_head_id, d.fund_id, SUM(CASE WHEN ve.entry_type = 'Dr' THEN ve.amount ELSE -ve.amount END) AS actual, COUNT(*) AS line_count", false)
            ->from('uni_fin_entry_dimensions d')->join('voucher_entries ve', 've.id = d.entry_id')->join('account_vouchers av', 'av.id = d.voucher_id')
            ->where('d.budget_head_id IS NOT NULL', null, false)->where('av.transaction_date >=', $from)->where('av.transaction_date <=', $to);
        if (!empty($filters['org_unit_ids'])) {
            $this->db->where_in('d.org_unit_id', $filters['org_unit_ids']);
        }
        if (!empty($filters['budget_head_ids'])) {
            $this->db->where_in('d.budget_head_id', $filters['budget_head_ids']);
        }
        if (!empty($filters['fund_id'])) {
            $this->db->where('d.fund_id', $filters['fund_id']);
        }

        return $this->db->group_by(['d.org_unit_id', 'd.budget_head_id', 'd.fund_id'])->get()->result_array();
    }

    /** Actual spend of one allocation key in [from, to], as a DECIMAL string. */
    public function actualFor(string $from, string $to, int $unitId, int $headId, int $fundId): string
    {
        $row = $this->db->query("SELECT COALESCE(SUM(CASE WHEN ve.entry_type = 'Dr' THEN ve.amount ELSE -ve.amount END), 0) AS actual
            FROM uni_fin_entry_dimensions d JOIN voucher_entries ve ON ve.id = d.entry_id JOIN account_vouchers av ON av.id = d.voucher_id
            WHERE d.budget_head_id = ? AND d.org_unit_id = ? AND d.fund_id = ? AND av.transaction_date BETWEEN ? AND ?", [$headId, $unitId, $fundId, $from, $to])->row_array();

        return (string) ($row['actual'] ?? '0');
    }

    private static function decimal(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $paise = abs($paise);

        return $sign . intdiv($paise, 100) . '.' . str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
    }
}
