<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityGovModel.php';

/**
 * Tenant-DB access for grievance and case management (module M18; tenant
 * migration 20261212_028). Reads M2 units, M3 scopes, M15 bodies and seats,
 * staff, students and U3 programmes; writes only uni_case_* rows. Every write
 * about a case locks the case row first; a new number locks the case type row.
 * uni_case_events and uni_case_access_log are append-only (triggers).
 */
class UniversityCaseModel extends UniversityGovModel
{
    public const TYPES = 'uni_case_types';
    public const TYPE_BODIES = 'uni_case_type_bodies';
    public const CATEGORIES = 'uni_case_categories';
    public const CASES = 'uni_cases';
    public const PARTIES = 'uni_case_parties';
    public const PANEL = 'uni_case_panel';
    public const EVENTS = 'uni_case_events';
    public const HEARINGS = 'uni_case_hearings';
    public const STATEMENTS = 'uni_case_statements';
    public const FILES = 'uni_case_files';
    public const INTERIM = 'uni_case_interim';
    public const DECISIONS = 'uni_case_decisions';
    public const ACTIONS_TAKEN = 'uni_case_actions';
    public const APPEALS = 'uni_case_appeals';
    public const ACCESS_LOG = 'uni_case_access_log';
    public const AWARENESS = 'uni_case_awareness';

    private const CASE_ALL = [self::TYPES, self::TYPE_BODIES, self::CATEGORIES, self::CASES, self::PARTIES, self::PANEL, self::EVENTS, self::HEARINGS, self::STATEMENTS,
        self::FILES, self::INTERIM, self::DECISIONS, self::ACTIONS_TAKEN, self::APPEALS, self::ACCESS_LOG, self::AWARENESS];

    public function isCaseAvailable(): bool
    {
        foreach (array_merge(self::CASE_ALL, ['uni_gov_bodies', 'uni_gov_members', 'uni_org_units', 'uni_user_scopes']) as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    // ---------------------------------------------------------------- people and units

    /** Unit and its ancestors, nearest first (from the M2 path). */
    public function unitChain(int $branchId, int $unitId): array
    {
        $row = $this->db->select('path')->where('fk_branchID', $branchId)->where('id', $unitId)->get('uni_org_units')->row_array();
        if (!$row) {
            return [];
        }

        return array_reverse(array_map('intval', array_values(array_filter(explode('/', (string) $row['path']), 'strlen'))));
    }

    /** A student's unit: the department of the programme of their U3 record (latest), or null. */
    public function studentUnit(int $branchId, int $studentId): ?int
    {
        if (!$this->db->table_exists('uni_student_academic')) {
            return null;
        }
        $row = $this->db->select('p.org_unit_id')->from('uni_student_academic a')->join('uni_programmes p', 'p.id = a.programme_id')
            ->where('a.fk_branchID', $branchId)->where('a.student_id', $studentId)->order_by('a.id', 'DESC')->limit(1)->get()->row_array();

        return $row && $row['org_unit_id'] !== null ? (int) $row['org_unit_id'] : null;
    }

    /** A staff member's unit: the U11a profile unit, else the unit of their first M3 scope today, or null. */
    public function staffUnit(int $branchId, int $staffId, string $date): ?int
    {
        if ($this->db->table_exists('uni_fac_profiles')) {
            $row = $this->db->select('org_unit_id')->where('fk_branchID', $branchId)->where('staff_id', $staffId)->get('uni_fac_profiles')->row_array();
            if ($row && $row['org_unit_id'] !== null) {
                return (int) $row['org_unit_id'];
            }
        }
        $pairs = $this->positionsOfStaff($branchId, $staffId, $date);

        return $pairs === [] ? null : (int) $pairs[0]['org_unit_id'];
    }

    /** Positions that head a unit for a respondent unit's reply (M18-Q4). */
    public const HEAD_POSITIONS = ['hod', 'dean', 'campus_director', 'registrar', 'vc'];

    /** Units the staff member heads today: head_staff_id on the unit, or a head position at exactly that unit. */
    public function unitsHeadedBy(int $branchId, int $staffId, string $date): array
    {
        $ids = array_map('intval', array_column($this->db->select('id')->where('fk_branchID', $branchId)->where('head_staff_id', $staffId)->where('status', 'active')
            ->get('uni_org_units')->result_array(), 'id'));
        foreach ($this->positionsOfStaff($branchId, $staffId, $date) as $p) {
            if (in_array($p['position_code'], self::HEAD_POSITIONS, true)) {
                $ids[] = (int) $p['org_unit_id'];
            }
        }

        return array_values(array_unique($ids));
    }

    /** @return array<int, ?string> staff id => gender */
    public function staffGenders(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('id, gender')->where_in('id', array_values(array_unique($ids)))->get('staff')->result_array() as $r) {
            $out[(int) $r['id']] = $r['gender'];
        }

        return $out;
    }

    /** @return array<int, ?string> student id => gender */
    public function studentGenders(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('id, gender')->where_in('id', array_values(array_unique($ids)))->get('students')->result_array() as $r) {
            $out[(int) $r['id']] = $r['gender'];
        }

        return $out;
    }

    public function studentContact(int $id): ?array
    {
        $row = $this->db->select('id, firstname, lastname, mobileno, email')->where('id', $id)->get('students')->row_array();

        return $row ?: null;
    }

    // ---------------------------------------------------------------- types

    private const TYPE_SELECT = 't.*, b.code AS body_code, b.name AS body_name, b.status AS body_status, a.code AS appellate_code, a.name AS appellate_name,
        p.name AS competent_position_name';

    public function types(int $branchId, array $f = []): array
    {
        $this->db->select(self::TYPE_SELECT, false)->from(self::TYPES . ' t')->join('uni_gov_bodies b', 'b.id = t.body_id')
            ->join('uni_gov_bodies a', 'a.id = t.appellate_body_id', 'left')->join('uni_positions p', 'p.code = t.competent_position_code', 'left')->where('t.fk_branchID', $branchId);
        if (isset($f['active'])) {
            $this->db->where('t.is_active', (int) $f['active']);
        }
        if (isset($f['template_key'])) {
            $this->db->where('t.template_key', $f['template_key']);
        }

        return $this->db->order_by('t.code', 'ASC')->get()->result_array();
    }

    public function type(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::TYPES . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $row = $this->db->select(self::TYPE_SELECT, false)->from(self::TYPES . ' t')->join('uni_gov_bodies b', 'b.id = t.body_id')
            ->join('uni_gov_bodies a', 'a.id = t.appellate_body_id', 'left')->join('uni_positions p', 'p.code = t.competent_position_code', 'left')
            ->where('t.fk_branchID', $branchId)->where('t.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Next {SEQ} of a case type; restarts when the year changes. Type row already locked. */
    public function takeTypeSeq(int $typeId, int $year): int
    {
        $row = $this->db->query('SELECT seq_year, next_seq AS n FROM ' . self::TYPES . ' WHERE id = ? FOR UPDATE', [$typeId])->row_array();
        if ((int) $row['seq_year'] !== $year) {
            $row['n'] = 1;
        }
        $this->db->query('UPDATE ' . self::TYPES . ' SET seq_year = ?, next_seq = ? WHERE id = ?', [$year, (int) $row['n'] + 1, $typeId]);

        return (int) $row['n'];
    }

    public function typeBodies(int $typeId): array
    {
        return $this->db->select('r.*, u.code AS unit_code, u.name AS unit_name, b.code AS body_code, b.name AS body_name', false)->from(self::TYPE_BODIES . ' r')
            ->join('uni_org_units u', 'u.id = r.org_unit_id')->join('uni_gov_bodies b', 'b.id = r.body_id')->where('r.type_id', $typeId)->order_by('u.path', 'ASC')->get()->result_array();
    }

    public function categories(int $typeId, bool $activeOnly = false): array
    {
        $this->db->where('type_id', $typeId);
        if ($activeOnly) {
            $this->db->where('is_active', 1);
        }

        return $this->db->order_by('sort_order', 'ASC')->order_by('id', 'ASC')->get(self::CATEGORIES)->result_array();
    }

    // ---------------------------------------------------------------- cases

    private const CASE_SELECT = 'c.*, t.code AS type_code, t.name AS type_name, t.confidentiality, t.outcome_mode, t.template_key, b.code AS body_code, b.name AS body_name,
        g.name AS category_name';

    private function caseFrom(): void
    {
        $this->db->select(self::CASE_SELECT, false)->from(self::CASES . ' c')->join(self::TYPES . ' t', 't.id = c.type_id')->join('uni_gov_bodies b', 'b.id = c.body_id')
            ->join(self::CATEGORIES . ' g', 'g.id = c.category_id', 'left');
    }

    public function caseRow(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::CASES . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $this->caseFrom();
        $row = $this->db->where('c.fk_branchID', $branchId)->where('c.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Filters: ids, type_id, body_id, status, open, overdue_on, from, to (received), q (case number). */
    public function cases(int $branchId, array $f = [], int $limit = 1000): array
    {
        $this->caseFrom();
        $this->db->where('c.fk_branchID', $branchId);
        if (isset($f['ids'])) {
            if ($f['ids'] === []) {
                return [];
            }
            $this->db->where_in('c.id', $f['ids']);
        }
        foreach (['type_id', 'body_id', 'status'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('c.' . $k, $f[$k]);
            }
        }
        if (!empty($f['open'])) {
            $this->db->where('c.closed_on IS NULL', null, false);
        }
        if (isset($f['overdue_on'])) {
            $this->db->where('c.closed_on IS NULL', null, false)->where('c.due_on <', $f['overdue_on']);
        }
        if (isset($f['from'])) {
            $this->db->where('c.received_on >=', $f['from']);
        }
        if (isset($f['to'])) {
            $this->db->where('c.received_on <=', $f['to']);
        }
        if (isset($f['q']) && $f['q'] !== '') {
            $this->db->like('c.case_no', $f['q']);
        }

        return $this->db->order_by('c.received_on', 'DESC')->order_by('c.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function caseNoTaken(int $branchId, string $no): bool
    {
        return $this->count(self::CASES, ['fk_branchID' => $branchId, 'case_no' => $no]) > 0;
    }

    /** Case ids where the person is a party: student, staff, or a unit they head. */
    public function partyCaseIds(int $branchId, ?int $studentId, ?int $staffId, array $unitIds): array
    {
        $this->db->select('p.case_id')->from(self::PARTIES . ' p')->join(self::CASES . ' c', 'c.id = p.case_id')->where('c.fk_branchID', $branchId)->group_start();
        if ($studentId !== null) {
            $this->db->where('p.student_id', $studentId);
        } else {
            $this->db->where('p.staff_id', (int) $staffId);
            if ($unitIds !== []) {
                $this->db->or_where_in('p.org_unit_id', $unitIds);
            }
        }
        $this->db->group_end();

        return array_values(array_unique(array_map('intval', array_column($this->db->get()->result_array(), 'case_id'))));
    }

    /** Case ids with a panel row on one of the seats. */
    public function panelCaseIds(array $seatIds): array
    {
        if ($seatIds === []) {
            return [];
        }

        return array_values(array_unique(array_map('intval', array_column($this->db->select('case_id')->where_in('seat_id', $seatIds)->get(self::PANEL)->result_array(), 'case_id'))));
    }

    /** Named staff seats of the staff member in any body, whatever their term (a panel seat keeps access after the term). */
    public function staffSeatIds(int $branchId, int $staffId): array
    {
        return array_map('intval', array_column($this->db->select('m.id')->from('uni_gov_members m')->join('uni_gov_bodies b', 'b.id = m.body_id')
            ->where('b.fk_branchID', $branchId)->where('m.staff_id', $staffId)->get()->result_array(), 'id'));
    }

    public function parties(int $caseId): array
    {
        return $this->db->select('p.*, u.name AS unit_name', false)->from(self::PARTIES . ' p')->join('uni_org_units u', 'u.id = p.org_unit_id', 'left')
            ->where('p.case_id', $caseId)->order_by("FIELD(p.role,'complainant','respondent')", '', false)->order_by('p.id', 'ASC')->get()->result_array();
    }

    public function panel(int $caseId, ?string $stage = null): array
    {
        $this->db->select('n.*, m.seat_kind, m.position_code, m.org_unit_id, m.staff_id, m.student_id, m.ext_name, m.ext_designation, m.ext_organisation, m.role AS seat_role,
            m.category, m.is_voting, m.term_from, m.term_to, m.ended_on, m.body_id AS seat_body_id, m.constitution_id, m.ext_email, m.ext_mobile, m.nomination_ref, m.end_reason,
            m.end_note, m.id AS seat_row_id, pp.name AS position_name, u.name AS seat_unit_name', false)
            ->from(self::PANEL . ' n')->join('uni_gov_members m', 'm.id = n.seat_id')->join('uni_positions pp', 'pp.code = m.position_code', 'left')
            ->join('uni_org_units u', 'u.id = m.org_unit_id', 'left')->where('n.case_id', $caseId);
        if ($stage !== null) {
            $this->db->where('n.stage', $stage);
        }

        return $this->db->order_by("FIELD(n.role,'presiding','member','external_member')", '', false)->order_by('n.id', 'ASC')->get()->result_array();
    }

    public function events(int $caseId): array
    {
        return $this->db->where('case_id', $caseId)->order_by('id', 'ASC')->get(self::EVENTS)->result_array();
    }

    public function hearings(int $caseId): array
    {
        return $this->db->where('case_id', $caseId)->order_by('hearing_date', 'ASC')->order_by('id', 'ASC')->get(self::HEARINGS)->result_array();
    }

    public function statements(int $caseId): array
    {
        return $this->db->where('case_id', $caseId)->order_by('id', 'ASC')->get(self::STATEMENTS)->result_array();
    }

    public function files(int $caseId): array
    {
        return $this->db->where('case_id', $caseId)->order_by('id', 'ASC')->get(self::FILES)->result_array();
    }

    public function interims(int $caseId): array
    {
        return $this->db->where('case_id', $caseId)->order_by('id', 'ASC')->get(self::INTERIM)->result_array();
    }

    public function decisions(int $caseId): array
    {
        return $this->db->where('case_id', $caseId)->order_by("FIELD(stage,'first','appeal')", '', false)->get(self::DECISIONS)->result_array();
    }

    public function decision(int $caseId, string $stage): ?array
    {
        return $this->row(self::DECISIONS, ['case_id' => $caseId, 'stage' => $stage]);
    }

    public function actionsTaken(int $caseId): array
    {
        return $this->db->where('case_id', $caseId)->order_by('id', 'ASC')->get(self::ACTIONS_TAKEN)->result_array();
    }

    public function appeal(int $caseId): ?array
    {
        return $this->row(self::APPEALS, ['case_id' => $caseId]);
    }

    public function accessLog(int $caseId): array
    {
        return $this->db->where('case_id', $caseId)->order_by('id', 'ASC')->get(self::ACCESS_LOG)->result_array();
    }

    public function awareness(int $branchId, array $f = []): array
    {
        $this->db->select('w.*, b.code AS body_code, b.name AS body_name', false)->from(self::AWARENESS . ' w')->join('uni_gov_bodies b', 'b.id = w.body_id')
            ->where('w.fk_branchID', $branchId);
        if (isset($f['body_id'])) {
            $this->db->where('w.body_id', $f['body_id']);
        }
        if (isset($f['from'])) {
            $this->db->where('w.held_on >=', $f['from']);
        }
        if (isset($f['to'])) {
            $this->db->where('w.held_on <=', $f['to']);
        }

        return $this->db->order_by('w.held_on', 'ASC')->get()->result_array();
    }
}
