<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityCaseModel.php';

/**
 * Tenant-DB access for legal cases (module U13a; tenant migration
 * 20261213_032). Builds on the M18 case model (linked grievance cases, M3
 * positions, staff and student names) and reads M2 units, the vendor table and
 * M9 bills; writes only uni_legal_* rows. Every U13a write locks the branch's
 * uni_legal_settings row first. uni_legal_events is append-only (triggers).
 */
class UniversityLegalModel extends UniversityCaseModel
{
    public const L_SETTINGS = 'uni_legal_settings';
    public const COURTS = 'uni_legal_courts';
    public const ADVOCATES = 'uni_legal_advocates';
    public const L_CASES = 'uni_legal_cases';
    public const L_PARTIES = 'uni_legal_parties';
    public const LINKS = 'uni_legal_links';
    public const ENGAGEMENTS = 'uni_legal_engagements';
    public const L_HEARINGS = 'uni_legal_hearings';
    public const ORDERS = 'uni_legal_orders';
    public const TASKS = 'uni_legal_tasks';
    public const FEES = 'uni_legal_fees';
    public const L_FILES = 'uni_legal_files';
    public const L_EVENTS = 'uni_legal_events';

    private const LEGAL_ALL = [self::L_SETTINGS, self::COURTS, self::ADVOCATES, self::L_CASES, self::L_PARTIES, self::LINKS, self::ENGAGEMENTS, self::L_HEARINGS, self::ORDERS,
        self::TASKS, self::FEES, self::L_FILES, self::L_EVENTS];

    public function isLegalAvailable(): bool
    {
        foreach (array_merge(self::LEGAL_ALL, ['uni_org_units', 'uni_user_scopes', 'uni_positions', 'uni_cases', 'uni_exp_bills']) as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    // ---------------------------------------------------------------- settings and numbers

    /** Locks the branch's settings row (created with the defaults when missing); every U13a write calls this first. */
    public function lockLegalSettings(int $branchId): array
    {
        $this->db->query('INSERT IGNORE INTO ' . self::L_SETTINGS . ' (fk_branchID) VALUES (?)', [$branchId]);

        return $this->db->query('SELECT * FROM ' . self::L_SETTINGS . ' WHERE fk_branchID = ? FOR UPDATE', [$branchId])->row_array();
    }

    public function legalSettings(int $branchId): ?array
    {
        return $this->row(self::L_SETTINGS, ['fk_branchID' => $branchId]);
    }

    /** Next {SEQ} for the year; restarts when the year changes. Settings row already locked. */
    public function takeLegalSeq(int $branchId, int $year): int
    {
        $row = $this->db->query('SELECT seq_year, seq_no FROM ' . self::L_SETTINGS . ' WHERE fk_branchID = ? FOR UPDATE', [$branchId])->row_array();
        $next = (int) $row['seq_year'] === $year ? (int) $row['seq_no'] + 1 : 1;
        $this->db->query('UPDATE ' . self::L_SETTINGS . ' SET seq_year = ?, seq_no = ? WHERE fk_branchID = ?', [$year, $next, $branchId]);

        return $next;
    }

    public function legalCaseNoTaken(int $branchId, string $no): bool
    {
        return $this->count(self::L_CASES, ['fk_branchID' => $branchId, 'case_no' => $no]) > 0;
    }

    /** Another case with the same court, case type, court number and year. */
    public function courtNumberTaken(int $courtId, string $caseType, string $courtCaseNo, ?int $year, int $exceptId): ?array
    {
        $this->db->select('id, case_no')->where('court_id', $courtId)->where('case_type', $caseType)->where('court_case_no', $courtCaseNo)->where('id <>', $exceptId);
        $year === null ? $this->db->where('case_year IS NULL', null, false) : $this->db->where('case_year', $year);
        $row = $this->db->limit(1)->get(self::L_CASES)->row_array();

        return $row ?: null;
    }

    /** Staff holding the position anywhere on the date (M3 scope valid that day). */
    public function staffWithPosition(int $branchId, string $code, string $date): array
    {
        $rows = $this->db->select('staff_id')->where('fk_branchID', $branchId)->where('position_code', $code)->where('status', 'active')
            ->group_start()->where('valid_from IS NULL', null, false)->or_where('valid_from <=', $date)->group_end()
            ->group_start()->where('valid_to IS NULL', null, false)->or_where('valid_to >=', $date)->group_end()
            ->get('uni_user_scopes')->result_array();

        return array_values(array_unique(array_map('intval', array_column($rows, 'staff_id'))));
    }

    // ---------------------------------------------------------------- courts and advocates

    public function courts(int $branchId, array $f = []): array
    {
        $this->db->select('c.*, (SELECT COUNT(*) FROM ' . self::L_CASES . ' x WHERE x.court_id = c.id) AS case_count', false)->from(self::COURTS . ' c')->where('c.fk_branchID', $branchId);
        if (isset($f['active'])) {
            $this->db->where('c.is_active', (int) $f['active']);
        }
        if (isset($f['level'])) {
            $this->db->where('c.level', $f['level']);
        }
        if (isset($f['id'])) {
            $this->db->where('c.id', $f['id']);
        }

        return $this->db->order_by("FIELD(c.level, 'supreme','high','tribunal','commission','district','other')", '', false)->order_by('c.name', 'ASC')->order_by('c.bench', 'ASC')
            ->get()->result_array();
    }

    public function court(int $branchId, int $id): ?array
    {
        return $this->courts($branchId, ['id' => $id])[0] ?? null;
    }

    public function advocates(int $branchId, array $f = []): array
    {
        $this->db->select('a.*, v.name AS vendor_name, (SELECT COUNT(*) FROM ' . self::ENGAGEMENTS . ' e WHERE e.advocate_id = a.id AND e.to_date IS NULL) AS open_engagements', false)
            ->from(self::ADVOCATES . ' a')->join('vendor v', 'v.id = a.vendor_id', 'left')->where('a.fk_branchID', $branchId);
        if (isset($f['active'])) {
            $this->db->where('a.is_active', (int) $f['active']);
        }
        if (isset($f['id'])) {
            $this->db->where('a.id', $f['id']);
        }
        if (isset($f['q']) && $f['q'] !== '') {
            $this->db->group_start()->like('a.name', $f['q'])->or_like('a.enrolment_no', $f['q'])->group_end();
        }

        return $this->db->order_by('a.name', 'ASC')->get()->result_array();
    }

    public function advocate(int $branchId, int $id): ?array
    {
        return $this->advocates($branchId, ['id' => $id])[0] ?? null;
    }

    public function vendorRow(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, name, vendor_status')->where('fk_branchID', $branchId)->where('id', $id)->get('vendor')->row_array();

        return $row ?: null;
    }

    // ---------------------------------------------------------------- cases

    private const LCASE_SELECT = 'c.*, ct.name AS court_name, ct.bench AS court_bench, ct.level AS court_level, u.code AS unit_code, u.name AS unit_name,
        s.name AS nodal_first, s.surname AS nodal_last, p.case_no AS parent_case_no';

    private function legalCaseFrom(): void
    {
        $this->db->select(self::LCASE_SELECT, false)->from(self::L_CASES . ' c')->join(self::COURTS . ' ct', 'ct.id = c.court_id')->join('uni_org_units u', 'u.id = c.org_unit_id')
            ->join('staff s', 's.id = c.nodal_staff_id', 'left')->join(self::L_CASES . ' p', 'p.id = c.parent_case_id', 'left');
    }

    public function legalCase(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::L_CASES . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $this->legalCaseFrom();
        $row = $this->db->where('c.fk_branchID', $branchId)->where('c.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Filters: ids, status, court_id, subject, org_unit_id, nodal_staff_id, sensitive, parent_case_id, q (internal / court number, title). */
    public function legalCases(int $branchId, array $f = [], int $limit = 2000): array
    {
        $this->legalCaseFrom();
        $this->db->where('c.fk_branchID', $branchId);
        if (isset($f['ids'])) {
            if ($f['ids'] === []) {
                return [];
            }
            $this->db->where_in('c.id', $f['ids']);
        }
        foreach (['status', 'court_id', 'subject', 'org_unit_id', 'nodal_staff_id', 'parent_case_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('c.' . $k, $f[$k]);
            }
        }
        if (isset($f['sensitive'])) {
            $this->db->where('c.is_sensitive', (int) $f['sensitive']);
        }
        if (isset($f['q']) && $f['q'] !== '') {
            $this->db->group_start()->like('c.case_no', $f['q'])->or_like('c.court_case_no', $f['q'])->or_like('c.title', $f['q'])->group_end();
        }

        return $this->db->order_by('c.id', 'DESC')->limit($limit)->get()->result_array();
    }

    public function legalParties(int $caseId): array
    {
        return $this->db->where('case_id', $caseId)->order_by('sort_order', 'ASC')->order_by('id', 'ASC')->get(self::L_PARTIES)->result_array();
    }

    public function legalLinks(int $caseId): array
    {
        return $this->db->select('l.*, st.firstname, st.lastname, sf.name AS staff_first, sf.surname AS staff_last, g.case_no AS grievance_case_no, g.status AS grievance_status', false)
            ->from(self::LINKS . ' l')->join('students st', 'st.id = l.student_id', 'left')->join('staff sf', 'sf.id = l.staff_id', 'left')
            ->join('uni_cases g', 'g.id = l.grievance_case_id', 'left')->where('l.case_id', $caseId)->order_by('l.id', 'ASC')->get()->result_array();
    }

    /** Staff who are a party to or linked with the case (they do not see it, U13-Q2). */
    public function staffOnCase(int $caseId): array
    {
        $ids = array_merge(array_column($this->db->select('staff_id')->where('case_id', $caseId)->where('staff_id IS NOT NULL', null, false)->get(self::L_PARTIES)->result_array(), 'staff_id'),
            array_column($this->db->select('staff_id')->where('case_id', $caseId)->where('staff_id IS NOT NULL', null, false)->get(self::LINKS)->result_array(), 'staff_id'));

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** Case ids where the staff member is a party or linked. */
    public function caseIdsWithStaff(int $staffId): array
    {
        $ids = array_merge(array_column($this->db->select('case_id')->where('staff_id', $staffId)->get(self::L_PARTIES)->result_array(), 'case_id'),
            array_column($this->db->select('case_id')->where('staff_id', $staffId)->get(self::LINKS)->result_array(), 'case_id'));

        return array_values(array_unique(array_map('intval', $ids)));
    }

    public function engagements(int $caseId): array
    {
        return $this->db->select('e.*, a.name AS advocate_name, a.enrolment_no', false)->from(self::ENGAGEMENTS . ' e')->join(self::ADVOCATES . ' a', 'a.id = e.advocate_id')
            ->where('e.case_id', $caseId)->order_by('e.from_date', 'ASC')->order_by('e.id', 'ASC')->get()->result_array();
    }

    /** True when the advocate is (or was) engaged on the case on the date (any date when null). */
    public function engagedOn(int $caseId, int $advocateId, ?string $date): bool
    {
        $this->db->where('case_id', $caseId)->where('advocate_id', $advocateId);
        if ($date !== null) {
            $this->db->where('from_date <=', $date)->group_start()->where('to_date IS NULL', null, false)->or_where('to_date >=', $date)->group_end();
        }

        return $this->db->count_all_results(self::ENGAGEMENTS) > 0;
    }

    public function legalHearings(int $caseId): array
    {
        return $this->db->select('h.*, a.name AS advocate_name', false)->from(self::L_HEARINGS . ' h')->join(self::ADVOCATES . ' a', 'a.id = h.advocate_id', 'left')
            ->where('h.case_id', $caseId)->order_by('h.hearing_date', 'ASC')->get()->result_array();
    }

    public function orders(int $caseId): array
    {
        return $this->db->where('case_id', $caseId)->order_by('order_date', 'ASC')->order_by('id', 'ASC')->get(self::ORDERS)->result_array();
    }

    private function taskFrom(): void
    {
        $this->db->select('t.*, s.name AS staff_first, s.surname AS staff_last, c.case_no, c.title AS case_title, c.is_sensitive, c.status AS case_status, c.fk_branchID,
            o.order_date, o.kind AS order_kind', false)
            ->from(self::TASKS . ' t')->join(self::L_CASES . ' c', 'c.id = t.case_id')->join('staff s', 's.id = t.responsible_staff_id')
            ->join(self::ORDERS . ' o', 'o.id = t.order_id', 'left');
    }

    public function caseTasks(int $caseId): array
    {
        $this->taskFrom();

        return $this->db->where('t.case_id', $caseId)->order_by('t.due_on', 'ASC')->order_by('t.id', 'ASC')->get()->result_array();
    }

    public function task(int $branchId, int $id): ?array
    {
        $this->taskFrom();
        $row = $this->db->where('c.fk_branchID', $branchId)->where('t.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Filters: status, responsible_staff_id, overdue_on (open and due before), due_to (open and due on or before), case_status, kind. */
    public function tasks(int $branchId, array $f = []): array
    {
        $this->taskFrom();
        $this->db->where('c.fk_branchID', $branchId);
        foreach (['status', 'responsible_staff_id', 'kind'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('t.' . $k, $f[$k]);
            }
        }
        if (isset($f['overdue_on'])) {
            $this->db->where('t.status', 'open')->where('t.due_on <', $f['overdue_on']);
        }
        if (isset($f['due_to'])) {
            $this->db->where('t.status', 'open')->where('t.due_on <=', $f['due_to']);
        }
        if (isset($f['case_status'])) {
            $this->db->where('c.status', $f['case_status']);
        }

        return $this->db->order_by('t.due_on', 'ASC')->order_by('t.id', 'ASC')->get()->result_array();
    }

    /** Cases with an open compliance task of a court order past its due date (contempt risk, U13-Q5). */
    public function contemptCaseIds(int $branchId, string $today, ?array $caseIds = null): array
    {
        if ($caseIds === []) {
            return [];
        }
        $this->db->distinct()->select('t.case_id')->from(self::TASKS . ' t')->join(self::L_CASES . ' c', 'c.id = t.case_id')->where('c.fk_branchID', $branchId)
            ->where('t.kind', 'compliance')->where('t.order_id IS NOT NULL', null, false)->where('t.status', 'open')->where('t.due_on <', $today);
        if ($caseIds !== null) {
            $this->db->where_in('t.case_id', $caseIds);
        }

        return array_map('intval', array_column($this->db->get()->result_array(), 'case_id'));
    }

    private function feeFrom(): void
    {
        $this->db->select('f.*, a.name AS advocate_name, a.vendor_id, c.case_no, c.title AS case_title, c.fk_branchID, b.bill_no, b.status AS bill_status, b.payment_status,
            b.bill_total, b.paid_amount', false)
            ->from(self::FEES . ' f')->join(self::ADVOCATES . ' a', 'a.id = f.advocate_id')->join(self::L_CASES . ' c', 'c.id = f.case_id')
            ->join('uni_exp_bills b', 'b.id = f.bill_id', 'left');
    }

    public function caseFees(int $caseId): array
    {
        $this->feeFrom();

        return $this->db->where('f.case_id', $caseId)->order_by('f.fee_date', 'ASC')->order_by('f.id', 'ASC')->get()->result_array();
    }

    public function fee(int $branchId, int $id): ?array
    {
        $this->feeFrom();
        $row = $this->db->where('c.fk_branchID', $branchId)->where('f.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Filters: from, to (fee date), advocate_id, case_id. */
    public function fees(int $branchId, array $f = []): array
    {
        $this->feeFrom();
        $this->db->where('c.fk_branchID', $branchId);
        if (isset($f['from'])) {
            $this->db->where('f.fee_date >=', $f['from']);
        }
        if (isset($f['to'])) {
            $this->db->where('f.fee_date <=', $f['to']);
        }
        foreach (['advocate_id', 'case_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('f.' . $k, $f[$k]);
            }
        }

        return $this->db->order_by('f.fee_date', 'ASC')->order_by('f.id', 'ASC')->get()->result_array();
    }

    public function bill(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        $row = $this->row('uni_exp_bills', ['id' => $id, 'fk_branchID' => $branchId], $forUpdate);

        return $row ?: null;
    }

    /** Sum of fees (in paise) linked to the bill, without one fee. */
    public function billedPaise(int $billId, int $exceptFeeId): int
    {
        $row = $this->db->select('COALESCE(SUM(ROUND(amount * 100)), 0) AS p', false)->where('bill_id', $billId)->where('id <>', $exceptFeeId)->get(self::FEES)->row_array();

        return (int) $row['p'];
    }

    public function legalFiles(int $caseId): array
    {
        return $this->db->where('case_id', $caseId)->order_by('id', 'ASC')->get(self::L_FILES)->result_array();
    }

    public function legalEvents(int $caseId): array
    {
        return $this->db->where('case_id', $caseId)->order_by('id', 'ASC')->get(self::L_EVENTS)->result_array();
    }

    // ---------------------------------------------------------------- diary

    /** @return array<int, string> case id => first hearing date today or later */
    public function nextHearingDates(array $caseIds, string $today): array
    {
        if ($caseIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('case_id, MIN(hearing_date) AS d', false)->where_in('case_id', $caseIds)->where('hearing_date >=', $today)->group_by('case_id')
            ->get(self::L_HEARINGS)->result_array() as $r) {
            $out[(int) $r['case_id']] = $r['d'];
        }

        return $out;
    }

    /** Hearings not yet recorded between the dates, on pending cases (cause list). */
    public function causeList(int $branchId, string $from, string $to, ?int $courtId = null): array
    {
        $this->db->select('h.id, h.case_id, h.hearing_date, h.stage, h.purpose, c.case_no, c.case_type, c.court_case_no, c.case_year, c.title, c.court_id, c.is_sensitive,
            c.nodal_staff_id, ct.name AS court_name, ct.bench AS court_bench, s.name AS nodal_first, s.surname AS nodal_last', false)
            ->from(self::L_HEARINGS . ' h')->join(self::L_CASES . ' c', 'c.id = h.case_id')->join(self::COURTS . ' ct', 'ct.id = c.court_id')
            ->join('staff s', 's.id = c.nodal_staff_id', 'left')
            ->where('c.fk_branchID', $branchId)->where('c.status', 'pending')->where('h.outcome IS NULL', null, false)->where('h.hearing_date >=', $from)->where('h.hearing_date <=', $to);
        if ($courtId !== null) {
            $this->db->where('c.court_id', $courtId);
        }

        return $this->db->order_by('h.hearing_date', 'ASC')->order_by('ct.name', 'ASC')->order_by('c.case_no', 'ASC')->get()->result_array();
    }

    /** Pending cases with no hearing today or later, with their last hearing date. */
    public function noNextDate(int $branchId, string $today): array
    {
        return $this->db->select('c.id, c.case_no, c.title, c.court_id, c.is_sensitive, c.nodal_staff_id, ct.name AS court_name, ct.bench AS court_bench,
            (SELECT MAX(h.hearing_date) FROM ' . self::L_HEARINGS . ' h WHERE h.case_id = c.id) AS last_hearing', false)
            ->from(self::L_CASES . ' c')->join(self::COURTS . ' ct', 'ct.id = c.court_id')->where('c.fk_branchID', $branchId)->where('c.status', 'pending')
            ->where('NOT EXISTS (SELECT 1 FROM ' . self::L_HEARINGS . ' h2 WHERE h2.case_id = c.id AND h2.hearing_date >= ' . $this->db->escape($today) . ')', null, false)
            ->order_by('c.id', 'ASC')->get()->result_array();
    }

    /** Hearings before today not recorded yet, on pending cases. */
    public function unrecordedHearings(int $branchId, string $today): array
    {
        return $this->db->select('h.id, h.case_id, h.hearing_date, h.stage, c.case_no, c.title, c.is_sensitive, c.nodal_staff_id', false)
            ->from(self::L_HEARINGS . ' h')->join(self::L_CASES . ' c', 'c.id = h.case_id')->where('c.fk_branchID', $branchId)->where('c.status', 'pending')
            ->where('h.outcome IS NULL', null, false)->where('h.hearing_date <', $today)->order_by('h.hearing_date', 'ASC')->get()->result_array();
    }

    /** Disposed cases still waiting for the appeal / accept decision. */
    public function awaitingAppealDecision(int $branchId): array
    {
        $this->legalCaseFrom();

        return $this->db->where('c.fk_branchID', $branchId)->where('c.status', 'disposed')->where('c.appeal_decision IS NULL', null, false)
            ->order_by('c.limitation_date IS NULL', '', false)->order_by('c.limitation_date', 'ASC')->order_by('c.disposed_on', 'ASC')->get()->result_array();
    }
}
