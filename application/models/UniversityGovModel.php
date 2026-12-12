<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultyModel.php';

/**
 * Tenant-DB access for committees and governance (module M15; tenant
 * migration 20261212_027). Reads M2 units, M3 scopes (ex officio seats are
 * resolved from them on a date), staff, students and M4 tasks; writes only
 * uni_gov_* rows. Every write about a body locks the body row first.
 */
class UniversityGovModel extends UniversityFacultyModel
{
    public const MATTER_TYPES = 'uni_gov_matter_types';
    public const BODIES = 'uni_gov_bodies';
    public const CONSTITUTIONS = 'uni_gov_constitutions';
    public const MEMBERS = 'uni_gov_members';
    public const POWERS = 'uni_gov_body_powers';
    public const MEETINGS = 'uni_gov_meetings';
    public const ATTENDANCE = 'uni_gov_attendance';
    public const ITEMS = 'uni_gov_items';
    public const PAPERS = 'uni_gov_item_papers';
    public const INTERESTS = 'uni_gov_interests';
    public const RESOLUTIONS = 'uni_gov_resolutions';
    public const DISSENTS = 'uni_gov_dissents';
    public const COMMENTS = 'uni_gov_minute_comments';
    public const CIRCULATIONS = 'uni_gov_circulations';
    public const VOTES = 'uni_gov_circulation_votes';
    public const EMERGENCIES = 'uni_gov_emergency_actions';
    public const ACTIONS = 'uni_gov_actions';

    private const GOV_ALL = [self::MATTER_TYPES, self::BODIES, self::CONSTITUTIONS, self::MEMBERS, self::POWERS, self::MEETINGS, self::ATTENDANCE, self::ITEMS, self::PAPERS,
        self::INTERESTS, self::RESOLUTIONS, self::DISSENTS, self::COMMENTS, self::CIRCULATIONS, self::VOTES, self::EMERGENCIES, self::ACTIONS];

    public function isGovAvailable(): bool
    {
        foreach (array_merge(self::GOV_ALL, ['uni_org_units', 'uni_user_scopes', 'uni_workflow_tasks']) as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    // ---------------------------------------------------------------- people and units

    public function branchName(int $branchId): string
    {
        $row = $this->db->select('branch_name')->where('branch_id', $branchId)->limit(1)->get('branch')->row_array();

        return (string) ($row['branch_name'] ?? '');
    }

    public function staffRow(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, name, surname, status, email, contact_no')->where('fk_branchID', $branchId)->where('id', $id)->get('staff')->row_array();

        return $row ?: null;
    }

    /** @return array<int, string> staff id => full name */
    public function staffNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('id, name, surname')->where_in('id', array_values(array_unique($ids)))->get('staff')->result_array() as $r) {
            $out[(int) $r['id']] = trim($r['name'] . ' ' . $r['surname']);
        }

        return $out;
    }

    public function studentRow(int $id): ?array
    {
        $row = $this->db->select('id, firstname, lastname')->where('id', $id)->get('students')->row_array();

        return $row ?: null;
    }

    /** @return array<int, string> student id => full name */
    public function studentNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('id, firstname, lastname')->where_in('id', array_values(array_unique($ids)))->get('students')->result_array() as $r) {
            $out[(int) $r['id']] = trim($r['firstname'] . ' ' . $r['lastname']);
        }

        return $out;
    }

    public function position(string $code): ?array
    {
        return $this->row('uni_positions', ['code' => $code]);
    }

    public function unitsOfType(int $branchId, string $type): array
    {
        return $this->db->select('id, code, name, parent_id, path')->where('fk_branchID', $branchId)->where('unit_type', $type)->where('status', 'active')
            ->order_by('code', 'ASC')->get('uni_org_units')->result_array();
    }

    public function unitRow(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, code, name, unit_type, parent_id, path, status')->where('fk_branchID', $branchId)->where('id', $id)->get('uni_org_units')->row_array();

        return $row ?: null;
    }

    /** Staff holding the position at exactly this unit on the date (M3 scope valid that day), lowest id first. */
    public function holdersOn(int $unitId, string $code, string $date): array
    {
        $rows = $this->db->select('staff_id')->where('org_unit_id', $unitId)->where('position_code', $code)->where('status', 'active')
            ->group_start()->where('valid_from IS NULL', null, false)->or_where('valid_from <=', $date)->group_end()
            ->group_start()->where('valid_to IS NULL', null, false)->or_where('valid_to >=', $date)->group_end()
            ->order_by('staff_id', 'ASC')->get('uni_user_scopes')->result_array();

        return array_values(array_unique(array_map('intval', array_column($rows, 'staff_id'))));
    }

    /** [position_code, org_unit_id] pairs the staff member holds on the date. */
    public function positionsOfStaff(int $branchId, int $staffId, string $date): array
    {
        return $this->db->select('position_code, org_unit_id')->where('fk_branchID', $branchId)->where('staff_id', $staffId)->where('status', 'active')
            ->group_start()->where('valid_from IS NULL', null, false)->or_where('valid_from <=', $date)->group_end()
            ->group_start()->where('valid_to IS NULL', null, false)->or_where('valid_to >=', $date)->group_end()
            ->get('uni_user_scopes')->result_array();
    }

    // ---------------------------------------------------------------- matter types and bodies

    public function matterTypes(int $branchId, bool $activeOnly = false): array
    {
        $this->db->where('fk_branchID', $branchId);
        if ($activeOnly) {
            $this->db->where('is_active', 1);
        }

        return $this->db->order_by('sort_order', 'ASC')->order_by('name', 'ASC')->get(self::MATTER_TYPES)->result_array();
    }

    private const BODY_SELECT = 'b.*, u.name AS unit_name, u.code AS unit_code, r.code AS reports_to_code, r.name AS reports_to_name';

    /** Filters: kind, status, unit_id, template_key, q. */
    public function bodies(int $branchId, array $f = []): array
    {
        $this->db->select(self::BODY_SELECT, false)->from(self::BODIES . ' b')->join('uni_org_units u', 'u.id = b.org_unit_id')
            ->join(self::BODIES . ' r', 'r.id = b.reports_to_body_id', 'left')->where('b.fk_branchID', $branchId);
        foreach (['kind', 'status', 'template_key'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('b.' . $k, $f[$k]);
            }
        }
        if (isset($f['unit_id'])) {
            $this->db->where('b.org_unit_id', $f['unit_id']);
        }
        if (isset($f['ids'])) {
            if ($f['ids'] === []) {
                return [];
            }
            $this->db->where_in('b.id', $f['ids']);
        }
        if (isset($f['q']) && $f['q'] !== '') {
            $this->db->group_start()->like('b.code', $f['q'])->or_like('b.name', $f['q'])->group_end();
        }

        return $this->db->order_by('b.kind', 'ASC')->order_by('b.code', 'ASC')->get()->result_array();
    }

    public function body(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::BODIES . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $row = $this->db->select(self::BODY_SELECT, false)->from(self::BODIES . ' b')->join('uni_org_units u', 'u.id = b.org_unit_id')
            ->join(self::BODIES . ' r', 'r.id = b.reports_to_body_id', 'left')->where('b.fk_branchID', $branchId)->where('b.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Takes the next {SEQ} of a body counter column (next_resolution_seq / next_circulation_seq); both restart when the year changes. Row already locked. */
    public function takeBodySeq(int $bodyId, string $column, int $year): int
    {
        $row = $this->db->query('SELECT seq_year, ' . $column . ' AS n FROM ' . self::BODIES . ' WHERE id = ? FOR UPDATE', [$bodyId])->row_array();
        if ((int) $row['seq_year'] !== $year) {
            $this->db->query('UPDATE ' . self::BODIES . ' SET seq_year = ?, next_resolution_seq = 1, next_circulation_seq = 1 WHERE id = ?', [$year, $bodyId]);
            $row['n'] = 1;
        }
        $this->db->query('UPDATE ' . self::BODIES . ' SET ' . $column . ' = ? WHERE id = ?', [(int) $row['n'] + 1, $bodyId]);

        return (int) $row['n'];
    }

    /** Bodies that report to $bodyId, transitively below it (for "same or higher body"). @return list<int> ids above $bodyId */
    public function bodiesAbove(int $branchId, int $bodyId): array
    {
        $out = [];
        $seen = [$bodyId => true];
        $current = $this->row(self::BODIES, ['id' => $bodyId, 'fk_branchID' => $branchId]);
        while ($current !== null && $current['reports_to_body_id'] !== null && !isset($seen[(int) $current['reports_to_body_id']])) {
            $id = (int) $current['reports_to_body_id'];
            $seen[$id] = true;
            $out[] = $id;
            $current = $this->row(self::BODIES, ['id' => $id]);
        }

        return $out;
    }

    /** Open M18 cases the body handles or hears on appeal (0 when M18 is not installed); a body with open cases cannot be dissolved. */
    public function openCasesOfBody(int $bodyId): int
    {
        if (!$this->db->table_exists('uni_cases') || !$this->db->table_exists('uni_case_appeals')) {
            return 0;
        }

        return $this->db->where('closed_on IS NULL', null, false)->group_start()->where('body_id', $bodyId)
            ->or_where('id IN (SELECT case_id FROM uni_case_appeals WHERE appellate_body_id = ' . (int) $bodyId . " AND status = 'filed')", null, false)->group_end()
            ->count_all_results('uni_cases');
    }

    public function constitutions(int $bodyId): array
    {
        return $this->db->where('body_id', $bodyId)->order_by('effective_from', 'DESC')->order_by('id', 'DESC')->get(self::CONSTITUTIONS)->result_array();
    }

    public function currentConstitution(int $bodyId): ?array
    {
        $row = $this->db->where('body_id', $bodyId)->where('effective_to IS NULL', null, false)->get(self::CONSTITUTIONS)->row_array();

        return $row ?: null;
    }

    // ---------------------------------------------------------------- seats

    private const SEAT_SELECT = 'm.*, p.name AS position_name, u.name AS seat_unit_name, u.code AS seat_unit_code';

    /** All seats of a body; $currentOn = only seats active on that date. */
    public function seats(int $bodyId, ?string $currentOn = null): array
    {
        $this->db->select(self::SEAT_SELECT, false)->from(self::MEMBERS . ' m')->join('uni_positions p', 'p.code = m.position_code', 'left')
            ->join('uni_org_units u', 'u.id = m.org_unit_id', 'left')->where('m.body_id', $bodyId);
        if ($currentOn !== null) {
            $this->activeOn($currentOn);
        }

        return $this->db->order_by("FIELD(m.role,'chair','vice_chair','member_secretary','convener','member','special_invitee')", '', false)
            ->order_by('m.sort_order', 'ASC')->order_by('m.id', 'ASC')->get()->result_array();
    }

    private function activeOn(string $date): void
    {
        $this->db->where('m.term_from <=', $date)->group_start()->where('m.term_to IS NULL', null, false)->or_where('m.term_to >=', $date)->group_end()
            ->group_start()->where('m.ended_on IS NULL', null, false)->or_where('m.ended_on >', $date)->group_end();
    }

    public function seat(int $id): ?array
    {
        $row = $this->db->select(self::SEAT_SELECT, false)->from(self::MEMBERS . ' m')->join('uni_positions p', 'p.code = m.position_code', 'left')
            ->join('uni_org_units u', 'u.id = m.org_unit_id', 'left')->where('m.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Seats the staff member holds on the date, in any body: named staff seats plus ex officio seats of the positions they hold. */
    public function seatsOfStaff(int $branchId, int $staffId, string $date, ?int $bodyId = null): array
    {
        $pairs = $this->positionsOfStaff($branchId, $staffId, $date);
        $this->db->select(self::SEAT_SELECT . ', b.code AS body_code, b.name AS body_name, b.status AS body_status', false)->from(self::MEMBERS . ' m')
            ->join(self::BODIES . ' b', 'b.id = m.body_id')->join('uni_positions p', 'p.code = m.position_code', 'left')
            ->join('uni_org_units u', 'u.id = m.org_unit_id', 'left')->where('b.fk_branchID', $branchId);
        if ($bodyId !== null) {
            $this->db->where('m.body_id', $bodyId);
        }
        $this->activeOn($date);
        $this->db->group_start()->where('m.staff_id', $staffId);
        foreach ($pairs as $pair) {
            $this->db->or_group_start()->where('m.seat_kind', 'ex_officio')->where('m.position_code', $pair['position_code'])->where('m.org_unit_id', (int) $pair['org_unit_id'])->group_end();
        }
        $this->db->group_end();

        return $this->db->order_by('b.code', 'ASC')->order_by('m.id', 'ASC')->get()->result_array();
    }

    /** Seats whose term ends between the dates (inclusive), still open. */
    public function seatsEnding(int $branchId, string $from, string $to): array
    {
        return $this->db->select(self::SEAT_SELECT . ', b.code AS body_code, b.name AS body_name', false)->from(self::MEMBERS . ' m')->join(self::BODIES . ' b', 'b.id = m.body_id')
            ->join('uni_positions p', 'p.code = m.position_code', 'left')->join('uni_org_units u', 'u.id = m.org_unit_id', 'left')
            ->where('b.fk_branchID', $branchId)->where('b.status', 'active')->where('m.ended_on IS NULL', null, false)
            ->where('m.term_to >=', $from)->where('m.term_to <=', $to)->order_by('m.term_to', 'ASC')->get()->result_array();
    }

    // ---------------------------------------------------------------- powers

    public function powers(int $bodyId): array
    {
        return $this->db->select('w.*, t.code AS matter_code, t.name AS matter_name, n.code AS next_body_code, n.name AS next_body_name', false)->from(self::POWERS . ' w')
            ->join(self::MATTER_TYPES . ' t', 't.id = w.matter_type_id')->join(self::BODIES . ' n', 'n.id = w.next_body_id', 'left')
            ->where('w.body_id', $bodyId)->order_by('t.sort_order', 'ASC')->get()->result_array();
    }

    public function power(int $bodyId, int $matterTypeId): ?array
    {
        return $this->row(self::POWERS, ['body_id' => $bodyId, 'matter_type_id' => $matterTypeId]);
    }

    // ---------------------------------------------------------------- meetings

    private const MEETING_SELECT = 'g.*, b.code AS body_code, b.name AS body_name';

    /** Filters: body_id, status, minutes_status, from, to, body_ids. */
    public function meetings(int $branchId, array $f = [], int $limit = 500): array
    {
        $this->db->select(self::MEETING_SELECT, false)->from(self::MEETINGS . ' g')->join(self::BODIES . ' b', 'b.id = g.body_id')->where('g.fk_branchID', $branchId);
        foreach (['body_id', 'status', 'minutes_status'] as $k) {
            if (isset($f[$k])) {
                is_array($f[$k]) ? $this->db->where_in('g.' . $k, $f[$k]) : $this->db->where('g.' . $k, $f[$k]);
            }
        }
        if (isset($f['body_ids'])) {
            if ($f['body_ids'] === []) {
                return [];
            }
            $this->db->where_in('g.body_id', $f['body_ids']);
        }
        if (isset($f['from'])) {
            $this->db->where('g.meeting_date >=', $f['from']);
        }
        if (isset($f['to'])) {
            $this->db->where('g.meeting_date <=', $f['to']);
        }

        return $this->db->order_by('g.meeting_date', 'DESC')->order_by('g.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function meeting(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::MEETINGS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $row = $this->db->select(self::MEETING_SELECT, false)->from(self::MEETINGS . ' g')->join(self::BODIES . ' b', 'b.id = g.body_id')
            ->where('g.fk_branchID', $branchId)->where('g.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Latest held meeting of the body (any sitting) other than $exceptId, by date. */
    public function lastHeldMeeting(int $bodyId, ?int $exceptId = null): ?array
    {
        $this->db->where('body_id', $bodyId)->where('status', 'held');
        if ($exceptId !== null) {
            $this->db->where('id <>', $exceptId);
        }
        $row = $this->db->order_by('meeting_date', 'DESC')->order_by('id', 'DESC')->limit(1)->get(self::MEETINGS)->row_array();

        return $row ?: null;
    }

    public function meetingCount(int $bodyId): int
    {
        return $this->db->where('body_id', $bodyId)->count_all_results(self::MEETINGS);
    }

    /** Held meetings per body in the date range (first sittings and adjourned ones each count once per number). @return array<int, int> */
    public function heldMeetingCounts(int $branchId, string $from, string $to): array
    {
        $rows = $this->db->select('body_id, COUNT(DISTINCT meeting_no) AS n', false)->where('fk_branchID', $branchId)->where('status', 'held')
            ->where('meeting_date >=', $from)->where('meeting_date <=', $to)->group_by('body_id')->get(self::MEETINGS)->result_array();

        return array_column(array_map(static fn ($r) => [(int) $r['body_id'], (int) $r['n']], $rows), 1, 0);
    }

    public function attendance(int $meetingId): array
    {
        return $this->db->select('a.*, m.role, m.seat_kind, m.category', false)->from(self::ATTENDANCE . ' a')->join(self::MEMBERS . ' m', 'm.id = a.member_id')
            ->where('a.meeting_id', $meetingId)->order_by("FIELD(m.role,'chair','vice_chair','member_secretary','convener','member','special_invitee')", '', false)
            ->order_by('m.sort_order', 'ASC')->order_by('a.member_id', 'ASC')->get()->result_array();
    }

    /** Attendance of one staff member or seat over time. Filters: body_id, from, to. */
    public function attendanceReport(int $branchId, array $f): array
    {
        $this->db->select('a.member_id, a.staff_id, a.person_name, b.code AS body_code, b.name AS body_name, SUM(a.status IN (\'present\',\'present_online\')) AS present,
            SUM(a.status = \'absent\') AS absent, SUM(a.status = \'leave_granted\') AS leave_granted, COUNT(*) AS meetings', false)
            ->from(self::ATTENDANCE . ' a')->join(self::MEETINGS . ' g', 'g.id = a.meeting_id')->join(self::BODIES . ' b', 'b.id = g.body_id')
            ->where('g.fk_branchID', $branchId)->where('g.status', 'held');
        if (isset($f['body_id'])) {
            $this->db->where('g.body_id', $f['body_id']);
        }
        if (isset($f['from'])) {
            $this->db->where('g.meeting_date >=', $f['from']);
        }
        if (isset($f['to'])) {
            $this->db->where('g.meeting_date <=', $f['to']);
        }

        return $this->db->group_by('a.member_id, a.staff_id, a.person_name, b.code, b.name')->order_by('b.code', 'ASC')->order_by('a.person_name', 'ASC')->get()->result_array();
    }

    // ---------------------------------------------------------------- items

    private const ITEM_SELECT = 'i.*, b.code AS body_code, b.name AS body_name, t.name AS matter_name, t.code AS matter_code, pu.name AS proposing_unit_name,
        g.meeting_no, g.meeting_date';

    private function itemQuery(int $branchId): void
    {
        $this->db->select(self::ITEM_SELECT, false)->from(self::ITEMS . ' i')->join(self::BODIES . ' b', 'b.id = i.body_id')
            ->join(self::MATTER_TYPES . ' t', 't.id = i.matter_type_id', 'left')->join('uni_org_units pu', 'pu.id = i.proposing_unit_id', 'left')
            ->join(self::MEETINGS . ' g', 'g.id = i.meeting_id', 'left')->where('i.fk_branchID', $branchId);
    }

    /** Filters: body_id, status (string or list), meeting_id, kind, proposed_by (+type), document_type, document_id, workflow_instance_id, q. */
    public function items(int $branchId, array $f = [], int $limit = 500): array
    {
        $this->itemQuery($branchId);
        foreach (['body_id', 'meeting_id', 'kind', 'document_type', 'document_id', 'workflow_instance_id', 'proposed_by', 'proposed_by_type'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('i.' . $k, $f[$k]);
            }
        }
        if (isset($f['status'])) {
            is_array($f['status']) ? $this->db->where_in('i.status', $f['status']) : $this->db->where('i.status', $f['status']);
        }
        if (isset($f['q']) && $f['q'] !== '') {
            $this->db->like('i.title', $f['q']);
        }
        $order = isset($f['meeting_id']) ? 'i.sort_order ASC, i.id ASC' : 'i.id DESC';

        return $this->db->order_by($order, '', false)->limit($limit)->get()->result_array();
    }

    public function item(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::ITEMS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $this->itemQuery($branchId);
        $row = $this->db->where('i.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function maxSortOrder(int $meetingId): int
    {
        $row = $this->db->select('MAX(sort_order) AS n', false)->where('meeting_id', $meetingId)->get(self::ITEMS)->row_array();

        return (int) ($row['n'] ?? 0);
    }

    public function maxItemNo(int $meetingId): int
    {
        $row = $this->db->select('MAX(item_no) AS n', false)->where('meeting_id', $meetingId)->get(self::ITEMS)->row_array();

        return (int) ($row['n'] ?? 0);
    }

    /** A live (not withdrawn / decided) item already carrying this M4 task. */
    public function liveItemForTask(int $taskId): ?array
    {
        $row = $this->db->where('workflow_task_id', $taskId)->where_not_in('status', ['withdrawn', 'decided', 'returned'])->get(self::ITEMS)->row_array();

        return $row ?: null;
    }

    /** Items waiting per body: proposed, accepted, deferred, returned. */
    public function poolCounts(int $branchId): array
    {
        return $this->db->select('i.body_id, b.code AS body_code, b.name AS body_name, i.status, COUNT(*) AS n', false)->from(self::ITEMS . ' i')->join(self::BODIES . ' b', 'b.id = i.body_id')
            ->where('i.fk_branchID', $branchId)->where_in('i.status', ['proposed', 'accepted', 'deferred'])->group_by('i.body_id, b.code, b.name, i.status')
            ->order_by('b.code', 'ASC')->get()->result_array();
    }

    public function papers(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        return $this->db->where_in('item_id', $itemIds)->order_by('id', 'ASC')->get(self::PAPERS)->result_array();
    }

    public function interests(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        return $this->db->where_in('item_id', $itemIds)->order_by('id', 'ASC')->get(self::INTERESTS)->result_array();
    }

    // ---------------------------------------------------------------- resolutions

    private const RESOLUTION_SELECT = 'r.*, b.code AS body_code, b.name AS body_name, i.title AS item_title, i.kind AS item_kind, i.is_confidential,
        i.matter_type_id, i.document_type, i.document_id, i.document_ref, i.workflow_instance_id, t.name AS matter_name, g.meeting_no, g.meeting_date,
        rb.code AS recommend_to_code, rb.name AS recommend_to_name';

    private function resolutionQuery(int $branchId): void
    {
        $this->db->select(self::RESOLUTION_SELECT, false)->from(self::RESOLUTIONS . ' r')->join(self::BODIES . ' b', 'b.id = r.body_id')
            ->join(self::ITEMS . ' i', 'i.id = r.item_id')->join(self::MATTER_TYPES . ' t', 't.id = i.matter_type_id', 'left')
            ->join(self::MEETINGS . ' g', 'g.id = r.meeting_id', 'left')->join(self::BODIES . ' rb', 'rb.id = r.recommend_to_body_id', 'left')
            ->where('r.fk_branchID', $branchId);
    }

    /** Filters: body_id, meeting_id, item_id, status (string or list), decision, matter_type_id, from, to, q, include_confidential (bool), body_ids_confidential (bodies whose confidential items may be shown). */
    public function resolutions(int $branchId, array $f = [], int $limit = 500): array
    {
        $this->resolutionQuery($branchId);
        foreach (['body_id', 'meeting_id', 'item_id', 'decision'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('r.' . $k, $f[$k]);
            }
        }
        if (isset($f['status'])) {
            is_array($f['status']) ? $this->db->where_in('r.status', $f['status']) : $this->db->where('r.status', $f['status']);
        }
        if (isset($f['item_ids'])) {
            if ($f['item_ids'] === []) {
                return [];
            }
            $this->db->where_in('r.item_id', $f['item_ids']);
        }
        if (isset($f['matter_type_id'])) {
            $this->db->where('i.matter_type_id', $f['matter_type_id']);
        }
        if (isset($f['from'])) {
            $this->db->where('r.in_force_at >=', $f['from'] . ' 00:00:00');
        }
        if (isset($f['to'])) {
            $this->db->where('r.in_force_at <=', $f['to'] . ' 23:59:59');
        }
        if (isset($f['numbered'])) {
            $this->db->where('r.resolution_no IS NOT NULL', null, false);
        }
        if (isset($f['q']) && $f['q'] !== '') {
            $this->db->group_start()->like('r.resolution_text', $f['q'])->or_like('r.resolution_no', $f['q'])->or_like('i.title', $f['q'])->group_end();
        }
        if (array_key_exists('confidential_bodies', $f) && $f['confidential_bodies'] !== null) {
            $this->db->group_start()->where('i.is_confidential', 0);
            if ($f['confidential_bodies'] !== []) {
                $this->db->or_where_in('r.body_id', $f['confidential_bodies']);
            }
            $this->db->group_end();
        }

        if (isset($f['meeting_id'])) {
            $this->db->order_by('r.item_no', 'ASC');
        }

        return $this->db->order_by('r.in_force_at IS NULL', 'DESC', false)->order_by('r.in_force_at', 'DESC')->order_by('r.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function resolution(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::RESOLUTIONS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $this->resolutionQuery($branchId);
        $row = $this->db->where('r.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function resolutionNoTaken(int $branchId, string $no): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('resolution_no', $no)->count_all_results(self::RESOLUTIONS) > 0;
    }

    /** The resolution whose recommendation created item $itemId (the step back in the trail). */
    public function resolutionCreating(int $itemId): ?array
    {
        $row = $this->db->where('next_item_id', $itemId)->get(self::RESOLUTIONS)->row_array();

        return $row ?: null;
    }

    public function dissents(array $resolutionIds): array
    {
        if ($resolutionIds === []) {
            return [];
        }

        return $this->db->where_in('resolution_id', $resolutionIds)->order_by('id', 'ASC')->get(self::DISSENTS)->result_array();
    }

    public function comments(int $meetingId): array
    {
        return $this->db->where('meeting_id', $meetingId)->order_by('id', 'ASC')->get(self::COMMENTS)->result_array();
    }

    /** Meetings whose minutes are approved / circulated but not confirmed, oldest first. */
    public function unconfirmedMinutes(int $branchId): array
    {
        return $this->db->select(self::MEETING_SELECT, false)->from(self::MEETINGS . ' g')->join(self::BODIES . ' b', 'b.id = g.body_id')->where('g.fk_branchID', $branchId)
            ->where_in('g.minutes_status', ['approved', 'circulated'])->order_by('g.minutes_approved_at', 'ASC')->get()->result_array();
    }

    // ---------------------------------------------------------------- circulations and emergency actions

    private const CIRCULATION_SELECT = 'c.*, b.code AS body_code, b.name AS body_name, i.title AS item_title, i.is_confidential, r.resolution_no';

    /** Filters: body_id, status, body_ids. */
    public function circulations(int $branchId, array $f = []): array
    {
        $this->db->select(self::CIRCULATION_SELECT, false)->from(self::CIRCULATIONS . ' c')->join(self::BODIES . ' b', 'b.id = c.body_id')
            ->join(self::ITEMS . ' i', 'i.id = c.item_id')->join(self::RESOLUTIONS . ' r', 'r.id = c.resolution_id', 'left')->where('c.fk_branchID', $branchId);
        foreach (['body_id', 'status'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('c.' . $k, $f[$k]);
            }
        }
        if (isset($f['body_ids'])) {
            if ($f['body_ids'] === []) {
                return [];
            }
            $this->db->where_in('c.body_id', $f['body_ids']);
        }

        return $this->db->order_by('c.id', 'DESC')->get()->result_array();
    }

    public function circulation(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::CIRCULATIONS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $row = $this->db->select(self::CIRCULATION_SELECT, false)->from(self::CIRCULATIONS . ' c')->join(self::BODIES . ' b', 'b.id = c.body_id')
            ->join(self::ITEMS . ' i', 'i.id = c.item_id')->join(self::RESOLUTIONS . ' r', 'r.id = c.resolution_id', 'left')
            ->where('c.fk_branchID', $branchId)->where('c.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function votes(int $circulationId): array
    {
        return $this->db->where('circulation_id', $circulationId)->order_by('id', 'ASC')->get(self::VOTES)->result_array();
    }

    /** Filters: body_id, status. */
    public function emergencies(int $branchId, array $f = []): array
    {
        $this->db->select('e.*, b.code AS body_code, b.name AS body_name, r.resolution_no', false)->from(self::EMERGENCIES . ' e')->join(self::BODIES . ' b', 'b.id = e.body_id')
            ->join(self::RESOLUTIONS . ' r', 'r.id = e.resolution_id', 'left')->where('e.fk_branchID', $branchId);
        foreach (['body_id', 'status'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('e.' . $k, $f[$k]);
            }
        }

        return $this->db->order_by('e.id', 'DESC')->get()->result_array();
    }

    // ---------------------------------------------------------------- actions

    private const ACTION_SELECT = 'a.*, b.code AS body_code, b.name AS body_name, r.resolution_no, p.name AS owner_position_name, u.name AS owner_unit_name';

    private function actionQuery(int $branchId): void
    {
        $this->db->select(self::ACTION_SELECT, false)->from(self::ACTIONS . ' a')->join(self::BODIES . ' b', 'b.id = a.body_id')
            ->join(self::RESOLUTIONS . ' r', 'r.id = a.resolution_id')->join('uni_positions p', 'p.code = a.owner_position_code', 'left')
            ->join('uni_org_units u', 'u.id = a.owner_unit_id', 'left')->where('a.fk_branchID', $branchId);
    }

    /** Filters: body_id, status, resolution_id, overdue_on (date), owner_staff_id, owner_pairs ([position_code, org_unit_id] list; with owner_staff_id = OR). */
    public function actions(int $branchId, array $f = []): array
    {
        $this->actionQuery($branchId);
        foreach (['body_id', 'status', 'resolution_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('a.' . $k, $f[$k]);
            }
        }
        if (isset($f['overdue_on'])) {
            $this->db->where('a.status', 'open')->where('a.due_date <', $f['overdue_on']);
        }
        if (isset($f['owner_staff_id'])) {
            $this->db->group_start()->where('a.owner_staff_id', $f['owner_staff_id']);
            foreach ($f['owner_pairs'] ?? [] as $pair) {
                $this->db->or_group_start()->where('a.owner_position_code', $pair['position_code'])->where('a.owner_unit_id', (int) $pair['org_unit_id'])->group_end();
            }
            $this->db->group_end();
        }

        return $this->db->order_by('a.due_date IS NULL', 'ASC', false)->order_by('a.due_date', 'ASC')->order_by('a.id', 'ASC')->get()->result_array();
    }

    public function action(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::ACTIONS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $this->actionQuery($branchId);
        $row = $this->db->where('a.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Action taken report for a meeting: actions of the body from earlier resolutions still open, and those closed but not yet reported. */
    public function atrActions(int $branchId, int $bodyId, int $meetingId): array
    {
        $this->actionQuery($branchId);

        return $this->db->where('a.body_id', $bodyId)->group_start()->where('r.meeting_id IS NULL', null, false)->or_where('r.meeting_id <>', $meetingId)->group_end()
            ->group_start()->where('a.status', 'open')->or_where('a.reported_meeting_id IS NULL', null, false)->group_end()
            ->order_by('a.status', 'ASC')->order_by('a.id', 'ASC')->get()->result_array();
    }

    // ---------------------------------------------------------------- M4

    public function workflowTask(int $taskId): ?array
    {
        $row = $this->db->select('t.*, i.fk_branchID, i.status AS instance_status, i.current_step_no, i.document_type, i.document_id, i.document_ref, i.org_unit_id', false)
            ->from('uni_workflow_tasks t')->join('uni_workflow_instances i', 'i.id = t.instance_id')->where('t.id', $taskId)->get()->row_array();

        return $row ?: null;
    }

    public function workflowInstance(int $branchId, int $id): ?array
    {
        return $this->row('uni_workflow_instances', ['id' => $id, 'fk_branchID' => $branchId]);
    }

    /** Items carrying any task of the instance, oldest first (the trail of a document). */
    public function itemsOfDocument(int $branchId, string $type, int $id): array
    {
        $this->itemQuery($branchId);

        return $this->db->where('i.document_type', $type)->where('i.document_id', $id)->order_by('i.id', 'ASC')->get()->result_array();
    }
}
