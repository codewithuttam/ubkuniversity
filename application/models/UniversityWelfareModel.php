<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityCaseModel.php';

/**
 * Tenant-DB access for student discipline and anti-ragging (module U12a;
 * tenant migration 20261212_029). Builds on the M18 case model (cases,
 * parties, actions) and reads U3 records, U5 sessions and U7 demands; writes
 * only uni_wel_* rows (U3 status and U7 demands go through their services).
 * Every U12 write locks the branch's uni_wel_settings row first.
 * uni_wel_penalty_events is append-only (triggers). U12b (tenant migration
 * 20261212_030) adds mentors, counselling, the PwD register and schemes.
 */
class UniversityWelfareModel extends UniversityCaseModel
{
    public const WEL_SETTINGS = 'uni_wel_settings';
    public const RAGGING = 'uni_wel_ragging_details';
    public const VISITS = 'uni_wel_squad_visits';
    public const VISIT_MEMBERS = 'uni_wel_squad_visit_members';
    public const PENALTIES = 'uni_wel_penalties';
    public const PENALTY_EVENTS = 'uni_wel_penalty_events';
    public const AFFIDAVITS = 'uni_wel_affidavits';
    public const MENTORS = 'uni_wel_mentors';
    public const ALLOCATIONS = 'uni_wel_mentor_allocations';
    public const MEETINGS_W = 'uni_wel_mentor_meetings';
    public const MEETING_STUDENTS = 'uni_wel_meeting_students';
    public const CONCERNS = 'uni_wel_concerns';
    public const COUNSEL_REQUESTS = 'uni_wel_counsel_requests';
    public const COUNSEL_SESSIONS = 'uni_wel_counsel_sessions';
    public const PWD = 'uni_wel_pwd_profiles';
    public const ACCOMMODATIONS = 'uni_wel_accommodations';
    public const SCHEMES = 'uni_wel_schemes';
    public const BENEFICIARIES = 'uni_wel_beneficiaries';

    private const WEL_ALL = [self::WEL_SETTINGS, self::RAGGING, self::VISITS, self::VISIT_MEMBERS, self::PENALTIES, self::PENALTY_EVENTS, self::AFFIDAVITS];
    private const SUPPORT_ALL = [self::MENTORS, self::ALLOCATIONS, self::MEETINGS_W, self::MEETING_STUDENTS, self::CONCERNS, self::COUNSEL_REQUESTS, self::COUNSEL_SESSIONS,
        self::PWD, self::ACCOMMODATIONS, self::SCHEMES, self::BENEFICIARIES];

    public function isSupportAvailable(): bool
    {
        if (!$this->isWelAvailable()) {
            return false;
        }
        foreach (self::SUPPORT_ALL as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    // ---------------------------------------------------------------- U12b: mentors

    /** Mentors with their open mentee count. */
    public function mentors(int $branchId, array $f = []): array
    {
        $this->db->select('m.*, s.name AS staff_first, s.surname AS staff_last, (SELECT COUNT(*) FROM ' . self::ALLOCATIONS . ' a WHERE a.mentor_id = m.id AND a.to_date IS NULL) AS mentee_count', false)
            ->from(self::MENTORS . ' m')->join('staff s', 's.id = m.staff_id')->where('m.fk_branchID', $branchId);
        if (isset($f['active'])) {
            $this->db->where('m.is_active', (int) $f['active']);
        }
        if (isset($f['ids'])) {
            $this->db->where_in('m.id', $f['ids'] === [] ? [0] : $f['ids']);
        }

        return $this->db->order_by('s.name', 'ASC')->get()->result_array();
    }

    public function mentor(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::MENTORS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $rows = $this->mentors($branchId, ['ids' => [$id]]);

        return $rows[0] ?? null;
    }

    public function mentorOfStaff(int $branchId, int $staffId): ?array
    {
        $row = $this->row(self::MENTORS, ['fk_branchID' => $branchId, 'staff_id' => $staffId]);

        return $row === null ? null : $this->mentor($branchId, (int) $row['id']);
    }

    public function openAllocation(int $academicId): ?array
    {
        $row = $this->db->select('a.*, m.staff_id AS mentor_staff_id, s.name AS staff_first, s.surname AS staff_last, s.email AS staff_email, s.contact_no AS staff_phone', false)
            ->from(self::ALLOCATIONS . ' a')->join(self::MENTORS . ' m', 'm.id = a.mentor_id')->join('staff s', 's.id = m.staff_id')
            ->where('a.student_academic_id', $academicId)->where('a.to_date IS NULL', null, false)->get()->row_array();

        return $row ?: null;
    }

    /** Allocations with student data; filters mentor_id, academic_id, open. */
    public function allocations(int $branchId, array $f = []): array
    {
        $this->db->select('a.*, st.firstname, st.lastname, ac.enrolment_no, ac.programme_id, ac.current_semester_no, ac.status AS academic_status, p.code AS programme_code', false)
            ->from(self::ALLOCATIONS . ' a')->join('uni_student_academic ac', 'ac.id = a.student_academic_id')->join('students st', 'st.id = ac.student_id')
            ->join('uni_programmes p', 'p.id = ac.programme_id', 'left')->where('a.fk_branchID', $branchId);
        if (isset($f['mentor_id'])) {
            $this->db->where('a.mentor_id', $f['mentor_id']);
        }
        if (isset($f['academic_id'])) {
            $this->db->where('a.student_academic_id', $f['academic_id']);
        }
        if (!empty($f['open'])) {
            $this->db->where('a.to_date IS NULL', null, false);
        }

        return $this->db->order_by('ac.enrolment_no', 'ASC')->order_by('a.id', 'ASC')->get()->result_array();
    }

    /** Active U3 records (programme, semester, batch filters) without an open mentor allocation. */
    public function unallocatedStudents(int $branchId, array $f): array
    {
        $this->db->select('a.id, a.student_id, a.enrolment_no', false)->from('uni_student_academic a')
            ->join(self::ALLOCATIONS . ' m', 'm.student_academic_id = a.id AND m.to_date IS NULL', 'left')->where('a.fk_branchID', $branchId)->where('a.status', 'active')
            ->where('m.id IS NULL', null, false);
        foreach (['programme_id' => 'a.programme_id', 'semester_no' => 'a.current_semester_no', 'batch_academy_year_id' => 'a.batch_academy_year_id'] as $k => $col) {
            if (isset($f[$k])) {
                $this->db->where($col, $f[$k]);
            }
        }

        return $this->db->order_by('a.enrolment_no', 'ASC')->get()->result_array();
    }

    public function meetingsOf(int $branchId, array $f = []): array
    {
        $this->db->select('mt.*', false)->from(self::MEETINGS_W . ' mt')->where('mt.fk_branchID', $branchId);
        if (isset($f['mentor_id'])) {
            $this->db->where('mt.mentor_id', $f['mentor_id']);
        }
        if (isset($f['academic_id'])) {
            $this->db->where('mt.id IN (SELECT meeting_id FROM ' . self::MEETING_STUDENTS . ' WHERE student_academic_id = ' . (int) $f['academic_id'] . ')', null, false);
        }
        if (isset($f['from'])) {
            $this->db->where('mt.meeting_date >=', $f['from']);
        }
        if (isset($f['to'])) {
            $this->db->where('mt.meeting_date <=', $f['to']);
        }

        return $this->db->order_by('mt.meeting_date', 'DESC')->order_by('mt.id', 'DESC')->get()->result_array();
    }

    public function meetingStudentIds(int $meetingId): array
    {
        return array_map('intval', array_column($this->db->select('student_academic_id')->where('meeting_id', $meetingId)->get(self::MEETING_STUDENTS)->result_array(), 'student_academic_id'));
    }

    public function concerns(int $branchId, array $f = []): array
    {
        $this->db->select('c.*, st.firstname, st.lastname, ac.enrolment_no', false)->from(self::CONCERNS . ' c')->join('uni_student_academic ac', 'ac.id = c.student_academic_id')
            ->join('students st', 'st.id = ac.student_id')->where('c.fk_branchID', $branchId);
        foreach (['mentor_id', 'status', 'referral'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('c.' . $k, $f[$k]);
            }
        }
        if (isset($f['ids'])) {
            $this->db->where_in('c.id', $f['ids'] === [] ? [0] : $f['ids']);
        }

        return $this->db->order_by('c.id', 'DESC')->get()->result_array();
    }

    /** Attendance shortage and latest published result of a U3 record (for the mentor's screen). */
    public function menteeSnapshot(int $academicId): array
    {
        $out = ['shortage_courses' => null, 'latest_result' => null];
        if ($this->db->table_exists('uni_attendance_summaries') && $this->db->table_exists('uni_semester_registrations')) {
            $reg = $this->db->select('id')->where('student_academic_id', $academicId)->order_by('id', 'DESC')->limit(1)->get('uni_semester_registrations')->row_array();
            if ($reg) {
                $out['shortage_courses'] = $this->db->where('semester_registration_id', (int) $reg['id'])->where('result', 'shortage')->count_all_results('uni_attendance_summaries');
            }
        }
        if ($this->db->table_exists('univexam_results')) {
            $r = $this->db->select('semester_no, sgpa, cgpa, result, backlogs')->where('student_academic_id', $academicId)->where('status', 'published')->where('current_flag', 1)
                ->order_by('semester_no', 'DESC')->limit(1)->get('univexam_results')->row_array();
            $out['latest_result'] = $r ?: null;
        }

        return $out;
    }

    // ---------------------------------------------------------------- U12b: counselling

    public function counselRequests(int $branchId, array $f = []): array
    {
        $this->db->select('r.*, st.firstname, st.lastname, st.admission_no', false)->from(self::COUNSEL_REQUESTS . ' r')->join('students st', 'st.id = r.student_id')
            ->where('r.fk_branchID', $branchId);
        foreach (['student_id', 'status', 'source'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('r.' . $k, $f[$k]);
            }
        }
        if (isset($f['ids'])) {
            $this->db->where_in('r.id', $f['ids'] === [] ? [0] : $f['ids']);
        }
        if (isset($f['referred_by'])) {
            $this->db->where('r.referred_by', $f['referred_by'])->where('r.referred_by_type', $f['referred_by_type']);
        }

        return $this->db->order_by('r.urgent', 'DESC')->order_by('r.id', 'ASC')->get()->result_array();
    }

    public function counselRequest(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::COUNSEL_REQUESTS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $rows = $this->counselRequests($branchId, ['ids' => [$id]]);

        return $rows[0] ?? null;
    }

    public function counselSessions(int $requestId): array
    {
        return $this->db->where('request_id', $requestId)->order_by('session_date', 'ASC')->order_by('id', 'ASC')->get(self::COUNSEL_SESSIONS)->result_array();
    }

    // ---------------------------------------------------------------- U12b: PwD and schemes

    public function pwdProfiles(int $branchId, array $f = []): array
    {
        $this->db->select('w.*, st.firstname, st.lastname, st.admission_no, ac.id AS student_academic_id, ac.enrolment_no, ac.programme_id, p.code AS programme_code', false)
            ->from(self::PWD . ' w')->join('students st', 'st.id = w.student_id')
            ->join('uni_student_academic ac', 'ac.id = (SELECT MAX(x.id) FROM uni_student_academic x WHERE x.student_id = w.student_id)', 'left')
            ->join('uni_programmes p', 'p.id = ac.programme_id', 'left')->where('w.fk_branchID', $branchId);
        foreach (['status', 'disability_type', 'student_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('w.' . $k, $f[$k]);
            }
        }
        if (isset($f['ids'])) {
            $this->db->where_in('w.id', $f['ids'] === [] ? [0] : $f['ids']);
        }

        return $this->db->order_by('st.firstname', 'ASC')->get()->result_array();
    }

    public function pwdProfile(int $branchId, int $id): ?array
    {
        $rows = $this->pwdProfiles($branchId, ['ids' => [$id]]);

        return $rows[0] ?? null;
    }

    public function accommodations(int $profileId): array
    {
        return $this->db->where('profile_id', $profileId)->order_by('id', 'ASC')->get(self::ACCOMMODATIONS)->result_array();
    }

    /** Approved accommodations of verified profiles valid on any day between the dates. */
    public function accommodationsBetween(int $branchId, string $from, string $to): array
    {
        return $this->db->select('c.*, w.student_id, w.disability_type, st.firstname, st.lastname', false)->from(self::ACCOMMODATIONS . ' c')->join(self::PWD . ' w', 'w.id = c.profile_id')
            ->join('students st', 'st.id = w.student_id')->where('w.fk_branchID', $branchId)->where('w.status', 'verified')->where('c.status', 'approved')
            ->where('c.valid_from <=', $to)->group_start()->where('c.valid_to IS NULL', null, false)->or_where('c.valid_to >=', $from)->group_end()
            ->order_by('st.firstname', 'ASC')->get()->result_array();
    }

    /** Students marked specially abled in the student record (legacy flag) without a PwD register entry. */
    public function speciallyAbledWithoutProfile(int $branchId): array
    {
        return $this->db->select('st.id, st.firstname, st.lastname, st.admission_no, st.specially_abled', false)->from('students st')
            ->join('uni_student_academic ac', 'ac.student_id = st.id AND ac.status = \'active\'')
            ->join(self::PWD . ' w', 'w.student_id = st.id', 'left')->where('ac.fk_branchID', $branchId)->where('w.id IS NULL', null, false)
            ->where("LOWER(TRIM(COALESCE(st.specially_abled, ''))) IN ('yes', 'y', '1')", null, false)->group_by('st.id')->get()->result_array();
    }

    public function schemes(int $branchId, array $f = []): array
    {
        $this->db->select('s.*, b.code AS body_code, b.name AS body_name, y.name AS year_name, (SELECT COUNT(*) FROM ' . self::BENEFICIARIES . ' x WHERE x.scheme_id = s.id) AS beneficiary_count', false)
            ->from(self::SCHEMES . ' s')->join('uni_gov_bodies b', 'b.id = s.body_id', 'left')->join('academy_years y', 'y.id = s.academy_year_id', 'left')->where('s.fk_branchID', $branchId);
        if (isset($f['ids'])) {
            $this->db->where_in('s.id', $f['ids'] === [] ? [0] : $f['ids']);
        }
        if (isset($f['body_id'])) {
            $this->db->where('s.body_id', $f['body_id']);
        }

        return $this->db->order_by('s.code', 'ASC')->get()->result_array();
    }

    public function beneficiaries(array $f): array
    {
        $this->db->select('x.*, st.firstname, st.lastname, st.admission_no, s.code AS scheme_code, s.name AS scheme_name', false)->from(self::BENEFICIARIES . ' x')
            ->join('students st', 'st.id = x.student_id')->join(self::SCHEMES . ' s', 's.id = x.scheme_id');
        foreach (['scheme_id', 'student_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('x.' . $k, $f[$k]);
            }
        }
        if (isset($f['branch_id'])) {
            $this->db->where('s.fk_branchID', $f['branch_id']);
        }
        if (isset($f['from'])) {
            $this->db->where('x.benefit_date >=', $f['from']);
        }
        if (isset($f['to'])) {
            $this->db->where('x.benefit_date <=', $f['to']);
        }

        return $this->db->order_by('x.benefit_date', 'DESC')->order_by('x.id', 'DESC')->get()->result_array();
    }

    public function isWelAvailable(): bool
    {
        if (!$this->isCaseAvailable()) {
            return false;
        }
        foreach (array_merge(self::WEL_ALL, ['uni_student_academic', 'academy_years']) as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    // ---------------------------------------------------------------- settings

    /** Locks the branch's settings row (created when missing); every U12 write calls this first. */
    public function lockWelSettings(int $branchId): array
    {
        $this->db->query('INSERT IGNORE INTO ' . self::WEL_SETTINGS . ' (fk_branchID) VALUES (?)', [$branchId]);

        return $this->db->query('SELECT * FROM ' . self::WEL_SETTINGS . ' WHERE fk_branchID = ? FOR UPDATE', [$branchId])->row_array();
    }

    public function welSettings(int $branchId): array
    {
        $row = $this->db->where('fk_branchID', $branchId)->get(self::WEL_SETTINGS)->row_array();

        return $row ?: ['fk_branchID' => $branchId, 'penalty_effects_live' => 0, 'affidavit_blocks_registration' => 0, 'fine_feetype_id' => null];
    }

    public function feetypeRow(int $id): ?array
    {
        return $this->row('feetype', ['id' => $id]);
    }

    // ---------------------------------------------------------------- students

    /** The student's U3 record (latest), or null. */
    public function academicOfStudent(int $branchId, int $studentId): ?array
    {
        $row = $this->db->select('a.*, p.code AS programme_code, p.name AS programme_name, p.org_unit_id', false)->from('uni_student_academic a')
            ->join('uni_programmes p', 'p.id = a.programme_id', 'left')->where('a.fk_branchID', $branchId)->where('a.student_id', $studentId)
            ->order_by('a.id', 'DESC')->limit(1)->get()->row_array();

        return $row ?: null;
    }

    public function academyYear(int $id): ?array
    {
        $row = $this->db->select('id, name, start_date, end_date')->where('id', $id)->get('academy_years')->row_array();

        return $row ?: null;
    }

    /** Academic year containing the date, or null. */
    public function yearOn(int $branchId, string $date): ?array
    {
        $row = $this->db->select('id, name, start_date, end_date')->where('fk_branchID', $branchId)->where('start_date <=', $date)->where('end_date >=', $date)->order_by('start_date', 'DESC')
            ->limit(1)->get('academy_years')->row_array();

        return $row ?: null;
    }

    public function examSession(int $branchId, int $id): ?array
    {
        if (!$this->db->table_exists('univexam_sessions')) {
            return null;
        }
        $row = $this->db->select('id, name, academy_year_id, term, status, exam_start, exam_end')->where('fk_branchID', $branchId)->where('id', $id)->get('univexam_sessions')->row_array();

        return $row ?: null;
    }

    public function latestStatusEventId(int $academicId): ?int
    {
        $row = $this->db->select('id')->where('student_academic_id', $academicId)->order_by('id', 'DESC')->limit(1)->get('uni_student_status_history')->row_array();

        return $row ? (int) $row['id'] : null;
    }

    public function feeDemandRow(int $id): ?array
    {
        return $this->db->table_exists('uni_fee_demands') ? $this->row('uni_fee_demands', ['id' => $id]) : null;
    }

    // ---------------------------------------------------------------- ragging and squad

    public function raggingDetails(int $caseId): ?array
    {
        return $this->row(self::RAGGING, ['case_id' => $caseId]);
    }

    public function squadVisits(int $branchId, array $f = []): array
    {
        $this->db->select('v.*, b.code AS body_code, b.name AS body_name, c.case_no', false)->from(self::VISITS . ' v')->join('uni_gov_bodies b', 'b.id = v.body_id')
            ->join(self::CASES . ' c', 'c.id = v.case_id', 'left')->where('v.fk_branchID', $branchId);
        foreach (['body_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('v.' . $k, $f[$k]);
            }
        }
        if (isset($f['from'])) {
            $this->db->where('v.visit_date >=', $f['from']);
        }
        if (isset($f['to'])) {
            $this->db->where('v.visit_date <=', $f['to']);
        }

        return $this->db->order_by('v.visit_date', 'DESC')->order_by('v.id', 'DESC')->get()->result_array();
    }

    public function visitSeatIds(int $visitId): array
    {
        return array_map('intval', array_column($this->db->select('seat_id')->where('visit_id', $visitId)->get(self::VISIT_MEMBERS)->result_array(), 'seat_id'));
    }

    // ---------------------------------------------------------------- penalties

    private const PENALTY_SELECT = 'p.*, c.case_no, t.code AS type_code, t.name AS type_name, t.template_key, s.firstname, s.lastname, a.enrolment_no';

    /** Filters: ids, case_id, student_id, academic_id, status, kind, kinds, templates. */
    public function penalties(int $branchId, array $f = []): array
    {
        $this->db->select(self::PENALTY_SELECT, false)->from(self::PENALTIES . ' p')->join(self::CASES . ' c', 'c.id = p.case_id')->join(self::TYPES . ' t', 't.id = c.type_id')
            ->join('students s', 's.id = p.student_id')->join('uni_student_academic a', 'a.id = p.student_academic_id', 'left')->where('p.fk_branchID', $branchId);
        foreach (['case_id', 'student_id', 'status', 'kind'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('p.' . $k, $f[$k]);
            }
        }
        if (isset($f['academic_id'])) {
            $this->db->where('p.student_academic_id', $f['academic_id']);
        }
        foreach (['ids' => 'p.id', 'kinds' => 'p.kind', 'templates' => 't.template_key'] as $k => $col) {
            if (isset($f[$k])) {
                if ($f[$k] === []) {
                    return [];
                }
                $this->db->where_in($col, $f[$k]);
            }
        }

        return $this->db->order_by('p.order_date', 'DESC')->order_by('p.id', 'DESC')->get()->result_array();
    }

    public function penalty(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        if ($forUpdate) {
            $this->db->query('SELECT id FROM ' . self::PENALTIES . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $rows = $this->penalties($branchId, ['ids' => [$id]]);

        return $rows[0] ?? null;
    }

    /** In-force penalties of these kinds covering the date (expulsion has no end). */
    public function penaltiesInForce(int $academicId, string $date, array $kinds): array
    {
        if (!$this->db->table_exists(self::PENALTIES)) {
            return [];
        }

        return $this->db->where('student_academic_id', $academicId)->where('status', 'in_force')->where_in('kind', $kinds)->where('from_date <=', $date)
            ->group_start()->where('to_date IS NULL', null, false)->or_where('to_date >=', $date)->group_end()->get(self::PENALTIES)->result_array();
    }

    public function penaltyEvents(int $penaltyId): array
    {
        return $this->db->where('penalty_id', $penaltyId)->order_by('id', 'ASC')->get(self::PENALTY_EVENTS)->result_array();
    }

    // ---------------------------------------------------------------- affidavits

    private const AFF_SELECT = 'f.*, s.firstname, s.lastname, s.admission_no, y.name AS year_name';

    /** Filters: academy_year_id, status, student_id, ids. */
    public function affidavits(int $branchId, array $f = []): array
    {
        $this->db->select(self::AFF_SELECT, false)->from(self::AFFIDAVITS . ' f')->join('students s', 's.id = f.student_id')->join('academy_years y', 'y.id = f.academy_year_id')
            ->where('f.fk_branchID', $branchId);
        foreach (['academy_year_id', 'status', 'student_id'] as $k) {
            if (isset($f[$k])) {
                $this->db->where('f.' . $k, $f[$k]);
            }
        }
        if (isset($f['ids'])) {
            $this->db->where_in('f.id', $f['ids'] === [] ? [0] : $f['ids']);
        }

        return $this->db->order_by('f.academy_year_id', 'DESC')->order_by('s.firstname', 'ASC')->get()->result_array();
    }

    public function affidavit(int $branchId, int $id): ?array
    {
        $rows = $this->affidavits($branchId, ['ids' => [$id]]);

        return $rows[0] ?? null;
    }

    public function affidavitOf(int $studentId, int $yearId): ?array
    {
        return $this->row(self::AFFIDAVITS, ['student_id' => $studentId, 'academy_year_id' => $yearId]);
    }

    /** Active U3 students (optionally of a programme) and their affidavit status for the year. */
    public function affidavitCompliance(int $branchId, int $yearId, ?int $programmeId = null): array
    {
        $this->db->select('a.id AS student_academic_id, a.student_id, a.enrolment_no, a.programme_id, a.current_semester_no, p.code AS programme_code, s.firstname, s.lastname,
            f.id AS affidavit_id, f.status AS affidavit_status', false)
            ->from('uni_student_academic a')->join('students s', 's.id = a.student_id')->join('uni_programmes p', 'p.id = a.programme_id', 'left')
            ->join(self::AFFIDAVITS . ' f', 'f.student_id = a.student_id AND f.academy_year_id = ' . (int) $yearId, 'left')
            ->where('a.fk_branchID', $branchId)->where('a.status', 'active');
        if ($programmeId !== null) {
            $this->db->where('a.programme_id', $programmeId);
        }

        return $this->db->order_by('p.code', 'ASC')->order_by('a.enrolment_no', 'ASC')->get()->result_array();
    }
}
