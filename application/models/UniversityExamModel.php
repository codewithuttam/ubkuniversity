<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Tenant-DB access for university examinations part 1 (module U5a:
 * univexam_* sessions, timetable, forms, fees, centres, seating,
 * invigilation, hall tickets; tenant migration 20261208_009), plus the U2-U4
 * rows exam forms are built from. The school exam module (exammgmt_*) is
 * never read or written (decision D6). Every query is limited to the
 * caller's branch; child rows are reached through a parent that was.
 */
class UniversityExamModel extends CI_Model
{
    private const SESSIONS = 'univexam_sessions';
    private const SESSION_PROGRAMMES = 'univexam_session_programmes';
    private const SLOTS = 'univexam_slots';
    private const PAPERS = 'univexam_papers';
    private const FORMS = 'univexam_forms';
    private const FORM_COURSES = 'univexam_form_courses';
    private const PAYMENTS = 'univexam_fee_payments';
    private const CENTRES = 'univexam_centres';
    private const ROOMS = 'univexam_rooms';
    private const SEATING = 'univexam_seating';
    private const DUTIES = 'univexam_invigilation';
    private const TICKETS = 'univexam_hall_tickets';

    public function isAvailable(): bool
    {
        foreach ([self::SESSIONS, self::FORMS, self::SEATING, self::TICKETS, 'uni_attendance_summaries', 'uni_number_series'] as $table) {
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

    public function transaction(callable $work)
    {
        $this->db->trans_begin();
        try {
            $result = $work();
            if ($this->db->trans_status() === false) {
                throw new RuntimeException('Database error while saving the exam record.');
            }
            $this->db->trans_commit();

            return $result;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
    }

    /** The staff member holds an active position (e.g. coe) anywhere in the university today. */
    public function holdsPosition(int $branchId, int $staffId, string $code, string $today): bool
    {
        return $this->db->table_exists('uni_user_scopes') && $this->db->where('fk_branchID', $branchId)->where('staff_id', $staffId)->where('position_code', $code)->where('status', 'active')
            ->group_start()->where('valid_from IS NULL', null, false)->or_where('valid_from <=', $today)->group_end()
            ->group_start()->where('valid_to IS NULL', null, false)->or_where('valid_to >=', $today)->group_end()
            ->count_all_results('uni_user_scopes') > 0;
    }

    public function academyYear(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, name, start_date, end_date')->where('id', $id)->where('fk_branchID', $branchId)->get('academy_years')->row_array();

        return $row ?: null;
    }

    public function programme(int $branchId, int $id): ?array
    {
        $row = $this->db->select('p.id, p.code, p.name, p.org_unit_id, p.duration_semesters, u.code AS org_unit_code')->from('uni_programmes p')
            ->join('uni_org_units u', 'u.id = p.org_unit_id', 'left')
            ->where('p.id', $id)->where('p.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    public function course(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, code, title, assessment, max_external, is_credit_bearing, status')->where('id', $id)->where('fk_branchID', $branchId)->get('uni_courses')->row_array();

        return $row ?: null;
    }

    public function orgUnit(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, code, name, unit_type')->where('id', $id)->where('fk_branchID', $branchId)->get('uni_org_units')->row_array();

        return $row ?: null;
    }

    public function staffMember(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, name, surname, employee_id')->where('id', $id)->where('fk_branchID', $branchId)->get('staff')->row_array();

        return $row ?: null;
    }

    /** Published university-wide term calendar of a year + term (its exam window is the default). */
    public function termCalendar(int $branchId, int $yearId, string $term): ?array
    {
        if (!$this->db->table_exists('uni_term_calendars')) {
            return null;
        }
        $row = $this->db->where('fk_branchID', $branchId)->where('academy_year_id', $yearId)->where('term', $term)->where('programme_id IS NULL', null, false)
            ->where('status', 'published')->get('uni_term_calendars')->row_array();

        return $row ?: null;
    }

    // -------------------------------------------------------------- sessions

    private function sessionSelect(): void
    {
        $this->db->select('s.*, y.name AS academy_year_name, y.start_date AS year_start')->from(self::SESSIONS . ' s')
            ->join('academy_years y', 'y.id = s.academy_year_id');
    }

    public function sessions(int $branchId, array $filters): array
    {
        $this->sessionSelect();
        $this->db->where('s.fk_branchID', $branchId);
        foreach (['academy_year_id', 'term', 'exam_type', 'status'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('s.' . $key, $filters[$key]);
            }
        }

        return $this->db->order_by('y.start_date', 'DESC')->order_by('s.term', 'DESC')->order_by('s.id', 'DESC')->get()->result_array();
    }

    public function findSession(int $branchId, int $id): ?array
    {
        $this->sessionSelect();
        $row = $this->db->where('s.id', $id)->where('s.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    public function codeTaken(int $branchId, string $code, ?int $exceptId): bool
    {
        $this->db->where('fk_branchID', $branchId)->where('code', $code);
        if ($exceptId !== null) {
            $this->db->where('id !=', $exceptId);
        }

        return $this->db->count_all_results(self::SESSIONS) > 0;
    }

    public function insertSession(array $data): int
    {
        $this->db->insert(self::SESSIONS, $data);

        return (int) $this->db->insert_id();
    }

    public function updateSession(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::SESSIONS, $data);
    }

    /** Removes a draft session and its timetable (no forms exist; checked by the service). */
    public function deleteSession(int $id): void
    {
        $this->db->where('session_id', $id)->delete(self::PAPERS);
        $this->db->where('session_id', $id)->delete(self::SLOTS);
        $this->db->where('session_id', $id)->delete(self::SESSION_PROGRAMMES);
        $this->db->where('id', $id)->delete(self::SESSIONS);
    }

    /** @return array<string,int> form count per status */
    public function formCounts(int $sessionId): array
    {
        $out = [];
        foreach ($this->db->select('status, COUNT(*) AS n')->where('session_id', $sessionId)->group_by('status')->get(self::FORMS)->result_array() as $row) {
            $out[$row['status']] = (int) $row['n'];
        }

        return $out;
    }

    public function sessionProgrammes(int $sessionId): array
    {
        return $this->db->select('sp.*, p.code AS programme_code, p.name AS programme_name, p.org_unit_id')->from(self::SESSION_PROGRAMMES . ' sp')
            ->join('uni_programmes p', 'p.id = sp.programme_id')
            ->where('sp.session_id', $sessionId)->order_by('p.code', 'ASC')->order_by('sp.semester_no', 'ASC')->get()->result_array();
    }

    public function replaceSessionProgrammes(int $sessionId, array $rows): void
    {
        $this->db->where('session_id', $sessionId)->delete(self::SESSION_PROGRAMMES);
        foreach ($rows as $row) {
            $this->db->insert(self::SESSION_PROGRAMMES, $row + ['session_id' => $sessionId]);
        }
    }

    /** @return list<string> "programme_id:semester_no" keys that already have forms */
    public function cohortsWithForms(int $sessionId): array
    {
        return array_map(static fn ($r) => $r['programme_id'] . ':' . $r['semester_no'],
            $this->db->distinct()->select('programme_id, semester_no')->where('session_id', $sessionId)->get(self::FORMS)->result_array());
    }

    // ------------------------------------------------------ slots and papers

    public function slots(int $sessionId): array
    {
        return $this->db->where('session_id', $sessionId)->order_by('exam_date', 'ASC')->order_by('start_time', 'ASC')->get(self::SLOTS)->result_array();
    }

    public function findSlot(int $sessionId, int $id): ?array
    {
        $row = $this->db->where('session_id', $sessionId)->where('id', $id)->get(self::SLOTS)->row_array();

        return $row ?: null;
    }

    public function insertSlot(array $data): int
    {
        $this->db->insert(self::SLOTS, $data);

        return (int) $this->db->insert_id();
    }

    public function updateSlot(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::SLOTS, $data);
    }

    public function deleteSlot(int $id): void
    {
        $this->db->where('id', $id)->delete(self::SLOTS);
    }

    public function slotUsage(int $slotId): int
    {
        return $this->db->where('slot_id', $slotId)->count_all_results(self::PAPERS)
            + $this->db->where('slot_id', $slotId)->count_all_results(self::SEATING)
            + $this->db->where('slot_id', $slotId)->count_all_results(self::DUTIES);
    }

    public function slotTaken(int $sessionId, string $date, string $start, ?int $exceptId): bool
    {
        $this->db->where('session_id', $sessionId)->where('exam_date', $date)->where('start_time', $start);
        if ($exceptId !== null) {
            $this->db->where('id !=', $exceptId);
        }

        return $this->db->count_all_results(self::SLOTS) > 0;
    }

    public function papers(int $sessionId, ?int $id = null): array
    {
        $this->db->select('pa.*, c.code AS course_code, c.title AS course_title, sl.exam_date, sl.shift, sl.start_time, sl.end_time')->from(self::PAPERS . ' pa')
            ->join('uni_courses c', 'c.id = pa.course_id')
            ->join(self::SLOTS . ' sl', 'sl.id = pa.slot_id', 'left')
            ->where('pa.session_id', $sessionId);
        if ($id !== null) {
            $this->db->where('pa.id', $id);
        }

        return $this->db->order_by('sl.exam_date', 'ASC')->order_by('sl.start_time', 'ASC')->order_by('pa.practical_from', 'ASC')->order_by('c.code', 'ASC')->get()->result_array();
    }

    public function paperTaken(int $sessionId, int $courseId, string $type, ?int $exceptId): bool
    {
        $this->db->where('session_id', $sessionId)->where('course_id', $courseId)->where('paper_type', $type);
        if ($exceptId !== null) {
            $this->db->where('id !=', $exceptId);
        }

        return $this->db->count_all_results(self::PAPERS) > 0;
    }

    public function insertPaper(array $data): int
    {
        $this->db->insert(self::PAPERS, $data);

        return (int) $this->db->insert_id();
    }

    public function updatePaper(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::PAPERS, $data);
    }

    public function deletePaper(int $id): void
    {
        $this->db->where('id', $id)->delete(self::PAPERS);
    }

    public function paperSeats(int $paperId): int
    {
        return $this->db->where('paper_id', $paperId)->count_all_results(self::SEATING);
    }

    // ------------------------------------------------------------- forms: data

    /**
     * Open / completed semester registrations of a programme semester in the
     * session's year + term, without a form in the session yet.
     */
    public function registrationsWithoutForm(int $branchId, int $sessionId, int $yearId, string $term, int $programmeId, int $semesterNo, ?int $academicId = null): array
    {
        $this->db->select('r.id, r.student_academic_id, r.status, r.fee_status, r.semester_no, a.status AS student_status, a.programme_id, a.enrolment_no')
            ->from('uni_semester_registrations r')
            ->join('uni_student_academic a', 'a.id = r.student_academic_id')
            ->join(self::FORMS . ' f', 'f.student_academic_id = r.student_academic_id AND f.session_id = ' . (int) $sessionId, 'left')
            ->where('r.fk_branchID', $branchId)->where('r.academy_year_id', $yearId)->where('r.term', $term)
            ->where('r.status !=', 'cancelled')->where('a.programme_id', $programmeId)->where('r.semester_no', $semesterNo)
            ->where('f.id IS NULL', null, false);
        if ($academicId !== null) {
            $this->db->where('r.student_academic_id', $academicId);
        }

        return $this->db->order_by('a.enrolment_no', 'ASC')->limit(5000)->get()->result_array();
    }

    /** Registered (not dropped) courses of the registrations with what a paper needs. */
    public function registrationCourses(array $registrationIds): array
    {
        if ($registrationIds === []) {
            return [];
        }

        return $this->db->select('cr.id, cr.semester_registration_id, cr.course_id, cr.kind, c.code AS course_code, c.assessment, c.max_external')
            ->from('uni_course_registrations cr')->join('uni_courses c', 'c.id = cr.course_id')
            ->where_in('cr.semester_registration_id', $registrationIds)->where('cr.status', 'registered')
            ->order_by('cr.id', 'ASC')->get()->result_array();
    }

    /** Frozen attendance rows (freeze status frozen) of the course registrations, keyed by course registration id. */
    public function frozenAttendance(array $courseRegistrationIds): array
    {
        if ($courseRegistrationIds === []) {
            return [];
        }
        $out = [];
        $rows = $this->db->select('s.id, s.course_registration_id, s.result')->from('uni_attendance_summaries s')
            ->join('uni_attendance_freezes f', 'f.id = s.freeze_id')->where('f.status', 'frozen')
            ->where_in('s.course_registration_id', $courseRegistrationIds)->get()->result_array();
        foreach ($rows as $row) {
            $out[(int) $row['course_registration_id']] = $row;
        }

        return $out;
    }

    public function registration(int $branchId, int $id): ?array
    {
        $row = $this->db->select('r.id, r.student_academic_id, r.status, r.fee_status, r.semester_no, r.academy_year_id, r.term')->from('uni_semester_registrations r')
            ->where('r.id', $id)->where('r.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    public function academic(int $branchId, int $id): ?array
    {
        $row = $this->db->select('a.id, a.student_id, a.enrolment_no, a.status, a.programme_id, a.current_semester_no, p.org_unit_id, p.code AS programme_code')
            ->from('uni_student_academic a')->join('uni_programmes p', 'p.id = a.programme_id')
            ->where('a.id', $id)->where('a.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    /** Courses the student holds in earlier open / completed registrations (backlog / improvement candidates). */
    public function earlierCourses(int $academicId): array
    {
        return $this->db->select('cr.id AS course_registration_id, cr.course_id, c.code AS course_code, c.assessment, c.max_external, r.semester_no')
            ->from('uni_course_registrations cr')->join('uni_semester_registrations r', 'r.id = cr.semester_registration_id')
            ->join('uni_courses c', 'c.id = cr.course_id')
            ->where('r.student_academic_id', $academicId)->where('r.status !=', 'cancelled')->where('cr.status', 'registered')
            ->order_by('r.semester_no', 'ASC')->order_by('cr.id', 'ASC')->get()->result_array();
    }

    /**
     * Decided debar case (U5b) that bars the student from this session: the
     * session is one of the next debar_sessions sessions of the branch after
     * the case's session, in (academic year, term, id) order.
     */
    public function debarringCase(int $branchId, int $academicId, int $sessionId): ?array
    {
        $u12 = $this->debarringPenalty($branchId, $academicId, $sessionId);
        if ($u12 !== null) {
            return $u12;
        }
        if (!$this->db->table_exists('univexam_ufm_cases')) {
            return null;
        }
        $cases = $this->db->select('u.id, u.session_id, u.debar_sessions')->from('univexam_ufm_cases u')->join(self::FORM_COURSES . ' fc', 'fc.id = u.form_course_id')
            ->join(self::FORMS . ' f', 'f.id = fc.form_id')->where('f.student_academic_id', $academicId)->where('u.status', 'decided')->where('u.penalty', 'debar')
            ->get()->result_array();
        if ($cases === []) {
            return null;
        }
        $order = array_flip(array_map(static fn ($r) => (int) $r['id'], $this->db->select('s.id')->from(self::SESSIONS . ' s')->join('academy_years y', 'y.id = s.academy_year_id')
            ->where('s.fk_branchID', $branchId)->order_by('y.start_date', 'ASC')->order_by("FIELD(s.term, 'odd', 'even')", '', false)->order_by('s.id', 'ASC')->get()->result_array()));
        foreach ($cases as $case) {
            $gap = isset($order[$sessionId], $order[(int) $case['session_id']]) ? $order[$sessionId] - $order[(int) $case['session_id']] : 0;
            if ($gap > 0 && $gap <= (int) $case['debar_sessions']) {
                return $case;
            }
        }

        return null;
    }

    /**
     * Passed / failed per course in the student's current results (U5c,
     * migration 011): course id => bool; null before results are installed.
     */
    public function currentCourseOutcomes(int $academicId): ?array
    {
        if (!$this->db->table_exists('univexam_results')) {
            return null;
        }
        $out = [];
        foreach ($this->db->select('rc.course_id, rc.passed')->from('univexam_result_courses rc')->join('univexam_results r', 'r.id = rc.result_id')
            ->where('r.student_academic_id', $academicId)->where('r.status', 'published')->get()->result_array() as $row) {
            $out[(int) $row['course_id']] = (int) $row['passed'] === 1;
        }

        return $out;
    }

    // ------------------------------------------------------------- forms: rows

    private function formSelect(): void
    {
        $this->db->select("f.*, a.enrolment_no, a.student_id, a.status AS student_status, st.firstname, st.lastname, st.image AS photo, p.code AS programme_code, p.name AS programme_name, p.org_unit_id,
                s.code AS session_code, s.name AS session_name, s.status AS session_status, s.exam_type, s.academy_year_id, s.term", false)
            ->from(self::FORMS . ' f')
            ->join('uni_student_academic a', 'a.id = f.student_academic_id')
            ->join('students st', 'st.id = a.student_id')
            ->join('uni_programmes p', 'p.id = f.programme_id')
            ->join(self::SESSIONS . ' s', 's.id = f.session_id');
    }

    /** @param list<int>|null $unitIds null = every unit */
    private function unitFilter(?array $unitIds): void
    {
        if ($unitIds === null) {
            return;
        }
        if ($unitIds === []) {
            $this->db->where('1 = 0', null, false);

            return;
        }
        $this->db->where_in('p.org_unit_id', $unitIds);
    }

    /** @return array{rows: list<array>, total: int} */
    public function forms(int $branchId, array $filters, ?array $unitIds, int $limit, int $offset): array
    {
        $apply = function () use ($branchId, $filters, $unitIds): void {
            $this->formSelect();
            $this->db->where('f.fk_branchID', $branchId);
            foreach (['session_id', 'programme_id', 'semester_no', 'status', 'fee_status', 'student_academic_id'] as $key) {
                if (isset($filters[$key])) {
                    $this->db->where('f.' . $key, $filters[$key]);
                }
            }
            if (isset($filters['ids'])) {
                $this->db->where_in('f.id', $filters['ids']);
            }
            if (isset($filters['q'])) {
                $this->db->group_start()->like('a.enrolment_no', $filters['q'])->or_like('f.seat_no', $filters['q'])
                    ->or_like("CONCAT(st.firstname, ' ', IFNULL(st.lastname, ''))", $filters['q'])->group_end();
            }
            $this->unitFilter($unitIds);
        };
        $apply();
        $total = (int) $this->db->count_all_results();
        $apply();
        $rows = $this->db->order_by('p.code', 'ASC')->order_by('f.semester_no', 'ASC')->order_by('a.enrolment_no', 'ASC')->limit($limit, $offset)->get()->result_array();

        return ['rows' => $rows, 'total' => $total];
    }

    public function findForm(int $branchId, int $id): ?array
    {
        $this->formSelect();
        $row = $this->db->where('f.id', $id)->where('f.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    public function lockForm(int $branchId, int $id): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::FORMS . ' WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchId])->row_array();

        return $row ?: null;
    }

    public function insertForm(array $data): int
    {
        $this->db->insert(self::FORMS, $data);

        return (int) $this->db->insert_id();
    }

    public function updateForm(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::FORMS, $data);
    }

    public function deleteForm(int $id): void
    {
        $this->db->where('id', $id)->delete(self::FORMS);
    }

    public function formCourses(array $formIds): array
    {
        if ($formIds === []) {
            return [];
        }

        return $this->db->select('fc.*, c.code AS course_code, c.title AS course_title')->from(self::FORM_COURSES . ' fc')
            ->join('uni_courses c', 'c.id = fc.course_id')
            ->where_in('fc.form_id', $formIds)->order_by('fc.form_id', 'ASC')->order_by('c.code', 'ASC')->get()->result_array();
    }

    public function insertFormCourse(array $data): int
    {
        $this->db->insert(self::FORM_COURSES, $data);

        return (int) $this->db->insert_id();
    }

    public function updateFormCourse(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::FORM_COURSES, $data);
    }

    public function deleteFormCourse(int $id): void
    {
        $this->db->where('id', $id)->delete(self::FORM_COURSES);
    }

    /** Eligible courses on non-rejected forms that have no paper in the session. */
    public function coursesWithoutPaper(int $sessionId): array
    {
        return $this->db->query(
            "SELECT fc.course_id, c.code AS course_code, COUNT(*) AS students
             FROM " . self::FORM_COURSES . " fc
             JOIN " . self::FORMS . " f ON f.id = fc.form_id
             JOIN uni_courses c ON c.id = fc.course_id
             LEFT JOIN " . self::PAPERS . " pa ON pa.session_id = f.session_id AND pa.course_id = fc.course_id
             WHERE f.session_id = ? AND f.status <> 'rejected' AND fc.eligible = 1 AND pa.id IS NULL
             GROUP BY fc.course_id, c.code ORDER BY c.code",
            [$sessionId]
        )->result_array();
    }

    /** Students (non-rejected forms, eligible courses) with two papers in one slot. */
    public function studentSlotClashes(int $sessionId): array
    {
        return $this->db->query(
            "SELECT f.id AS form_id, a.enrolment_no, pa.slot_id, GROUP_CONCAT(c.code ORDER BY c.code SEPARATOR ', ') AS courses, COUNT(*) AS papers
             FROM " . self::FORM_COURSES . " fc
             JOIN " . self::FORMS . " f ON f.id = fc.form_id
             JOIN uni_student_academic a ON a.id = f.student_academic_id
             JOIN " . self::PAPERS . " pa ON pa.session_id = f.session_id AND pa.course_id = fc.course_id AND pa.slot_id IS NOT NULL
             JOIN uni_courses c ON c.id = fc.course_id
             WHERE f.session_id = ? AND f.status <> 'rejected' AND fc.eligible = 1
             GROUP BY f.id, a.enrolment_no, pa.slot_id HAVING COUNT(*) > 1",
            [$sessionId]
        )->result_array();
    }

    // -------------------------------------------------------------- payments

    public function payments(array $formIds): array
    {
        if ($formIds === []) {
            return [];
        }

        return $this->db->where_in('form_id', $formIds)->order_by('id', 'ASC')->get(self::PAYMENTS)->result_array();
    }

    public function insertPayment(array $data): int
    {
        $this->db->insert(self::PAYMENTS, $data);

        return (int) $this->db->insert_id();
    }

    public function updatePayment(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::PAYMENTS, $data);
    }

    /** Active payments of a form in paise (integer), so no float sums. */
    public function paidPaise(int $formId): int
    {
        $row = $this->db->query("SELECT COALESCE(SUM(ROUND(amount * 100)), 0) AS p FROM " . self::PAYMENTS . " WHERE form_id = ? AND status = 'active'", [$formId])->row_array();

        return (int) ($row['p'] ?? 0);
    }

    /** Fee totals of a session per programme semester (amounts in paise). */
    public function feeTotals(int $sessionId, ?array $unitIds): array
    {
        $this->db->select("f.programme_id, p.code AS programme_code, f.semester_no, COUNT(*) AS forms,
                SUM(ROUND(f.fee_total * 100)) AS due, SUM(ROUND(f.fee_paid * 100)) AS paid,
                SUM(f.fee_status = 'waived') AS waived, SUM(f.fee_status = 'pending') AS pending", false)
            ->from(self::FORMS . ' f')->join('uni_programmes p', 'p.id = f.programme_id')
            ->where('f.session_id', $sessionId)->where('f.status !=', 'rejected');
        $this->unitFilter($unitIds);

        return $this->db->group_by(['f.programme_id', 'p.code', 'f.semester_no'])->order_by('p.code', 'ASC')->order_by('f.semester_no', 'ASC')->get()->result_array();
    }

    public function accountingInstalled(): bool
    {
        return $this->db->table_exists('account_vouchers') && $this->db->table_exists('account_ledgers');
    }

    // ---------------------------------------------------------- seat numbers

    public function numberSeries(int $branchId, string $key): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('series_key', $key)->get('uni_number_series')->row_array();

        return $row ?: null;
    }

    public function saveNumberSeries(int $branchId, string $key, array $data): void
    {
        if ($this->numberSeries($branchId, $key) === null) {
            $this->db->insert('uni_number_series', $data + ['fk_branchID' => $branchId, 'series_key' => $key]);

            return;
        }
        $this->db->where('fk_branchID', $branchId)->where('series_key', $key)->update('uni_number_series', $data);
    }

    /** Next counter value for the scope; the row stays locked until commit. */
    public function nextCounter(int $seriesId, string $scopeKey): int
    {
        $this->db->query('INSERT IGNORE INTO uni_number_counters (series_id, scope_key, last_number) VALUES (?, ?, 0)', [$seriesId, $scopeKey]);
        $row = $this->db->query('SELECT last_number FROM uni_number_counters WHERE series_id = ? AND scope_key = ? FOR UPDATE', [$seriesId, $scopeKey])->row_array();
        $next = (int) ($row['last_number'] ?? 0) + 1;
        $this->db->query('UPDATE uni_number_counters SET last_number = ? WHERE series_id = ? AND scope_key = ?', [$next, $seriesId, $scopeKey]);

        return $next;
    }

    public function seatTaken(int $sessionId, string $seatNo): bool
    {
        return $this->db->where('session_id', $sessionId)->where('seat_no', $seatNo)->count_all_results(self::FORMS) > 0;
    }

    // ----------------------------------------------------- centres and rooms

    public function centres(int $branchId, ?int $id = null): array
    {
        $this->db->select('c.*, u.name AS org_unit_name')->from(self::CENTRES . ' c')->join('uni_org_units u', 'u.id = c.org_unit_id', 'left')->where('c.fk_branchID', $branchId);
        if ($id !== null) {
            $this->db->where('c.id', $id);
        }

        return $this->db->order_by('c.code', 'ASC')->get()->result_array();
    }

    public function centreCodeTaken(int $branchId, string $code, ?int $exceptId): bool
    {
        $this->db->where('fk_branchID', $branchId)->where('code', $code);
        if ($exceptId !== null) {
            $this->db->where('id !=', $exceptId);
        }

        return $this->db->count_all_results(self::CENTRES) > 0;
    }

    public function insertCentre(array $data): int
    {
        $this->db->insert(self::CENTRES, $data);

        return (int) $this->db->insert_id();
    }

    public function updateCentre(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::CENTRES, $data);
    }

    public function deleteCentre(int $id): void
    {
        $this->db->where('id', $id)->delete(self::CENTRES);
    }

    public function centreUsage(int $id): int
    {
        return $this->db->where('centre_id', $id)->count_all_results(self::ROOMS) + $this->db->where('centre_id', $id)->count_all_results(self::DUTIES);
    }

    public function rooms(int $branchId, array $filters): array
    {
        $this->db->select('r.*, c.code AS centre_code, c.name AS centre_name')->from(self::ROOMS . ' r')->join(self::CENTRES . ' c', 'c.id = r.centre_id')->where('c.fk_branchID', $branchId);
        foreach (['centre_id' => 'r.centre_id', 'id' => 'r.id', 'status' => 'r.status'] as $key => $column) {
            if (isset($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }
        if (isset($filters['ids'])) {
            $this->db->where_in('r.id', $filters['ids']);
        }

        return $this->db->order_by('c.code', 'ASC')->order_by('r.sort_order', 'ASC')->order_by('r.name', 'ASC')->get()->result_array();
    }

    public function roomNameTaken(int $centreId, string $name, ?int $exceptId): bool
    {
        $this->db->where('centre_id', $centreId)->where('name', $name);
        if ($exceptId !== null) {
            $this->db->where('id !=', $exceptId);
        }

        return $this->db->count_all_results(self::ROOMS) > 0;
    }

    public function insertRoom(array $data): int
    {
        $this->db->insert(self::ROOMS, $data);

        return (int) $this->db->insert_id();
    }

    public function updateRoom(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::ROOMS, $data);
    }

    public function deleteRoom(int $id): void
    {
        $this->db->where('id', $id)->delete(self::ROOMS);
    }

    public function roomUsage(int $id): int
    {
        return $this->db->where('room_id', $id)->count_all_results(self::SEATING) + $this->db->where('room_id', $id)->count_all_results(self::DUTIES);
    }

    /** Largest row / column used in a room (layout cannot shrink below it). */
    public function roomUsedExtent(int $roomId): array
    {
        $row = $this->db->select_max('seat_row', 'r')->select_max('seat_col', 'c')->where('room_id', $roomId)->get(self::SEATING)->row_array();

        return ['rows' => (int) ($row['r'] ?? 0), 'cols' => (int) ($row['c'] ?? 0)];
    }

    // --------------------------------------------------------------- seating

    /** Students writing a paper in the slot: eligible courses of approved forms. */
    public function slotCandidates(int $sessionId, int $slotId): array
    {
        return $this->db->query(
            "SELECT fc.id AS form_course_id, pa.id AS paper_id, f.id AS form_id, f.seat_no, f.programme_id, c.code AS course_code
             FROM " . self::FORM_COURSES . " fc
             JOIN " . self::FORMS . " f ON f.id = fc.form_id
             JOIN " . self::PAPERS . " pa ON pa.session_id = f.session_id AND pa.course_id = fc.course_id AND pa.slot_id = ?
             JOIN uni_courses c ON c.id = fc.course_id
             WHERE f.session_id = ? AND f.status = 'approved' AND fc.eligible = 1
             ORDER BY f.seat_no, c.code",
            [$slotId, $sessionId]
        )->result_array();
    }

    public function seating(int $sessionId, array $filters): array
    {
        $this->db->select('se.*, r.name AS room_name, r.centre_id, ce.code AS centre_code, ce.name AS centre_name, f.id AS form_id, f.seat_no, a.enrolment_no, st.firstname, st.lastname,
                c.code AS course_code, sl.exam_date, sl.start_time, sl.end_time', false)
            ->from(self::SEATING . ' se')
            ->join(self::ROOMS . ' r', 'r.id = se.room_id')
            ->join(self::CENTRES . ' ce', 'ce.id = r.centre_id')
            ->join(self::FORM_COURSES . ' fc', 'fc.id = se.form_course_id')
            ->join(self::FORMS . ' f', 'f.id = fc.form_id')
            ->join('uni_student_academic a', 'a.id = f.student_academic_id')
            ->join('students st', 'st.id = a.student_id')
            ->join('uni_courses c', 'c.id = fc.course_id')
            ->join(self::SLOTS . ' sl', 'sl.id = se.slot_id')
            ->where('se.session_id', $sessionId);
        foreach (['slot_id' => 'se.slot_id', 'room_id' => 'se.room_id', 'id' => 'se.id'] as $key => $column) {
            if (isset($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }
        if (isset($filters['form_ids'])) {
            $this->db->where_in('f.id', $filters['form_ids']);
        }

        return $this->db->order_by('sl.exam_date', 'ASC')->order_by('sl.start_time', 'ASC')->order_by('r.sort_order', 'ASC')->order_by('r.name', 'ASC')
            ->order_by('se.seat_row', 'ASC')->order_by('se.seat_col', 'ASC')->get()->result_array();
    }

    public function clearSeating(int $slotId): void
    {
        $this->db->where('slot_id', $slotId)->delete(self::SEATING);
    }

    public function insertSeats(array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            $this->db->insert_batch(self::SEATING, $chunk);
        }
    }

    public function seatAt(int $slotId, int $roomId, int $row, int $col): ?array
    {
        $found = $this->db->where('slot_id', $slotId)->where('room_id', $roomId)->where('seat_row', $row)->where('seat_col', $col)->get(self::SEATING)->row_array();

        return $found ?: null;
    }

    public function updateSeat(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::SEATING, $data);
    }

    public function findSeat(int $sessionId, int $id): ?array
    {
        $row = $this->db->where('session_id', $sessionId)->where('id', $id)->get(self::SEATING)->row_array();

        return $row ?: null;
    }

    public function deleteSeat(int $id): void
    {
        $this->db->where('id', $id)->delete(self::SEATING);
    }

    public function roomSeatCount(int $slotId, int $roomId): int
    {
        return $this->db->where('slot_id', $slotId)->where('room_id', $roomId)->count_all_results(self::SEATING);
    }

    /** Students seated per room in a slot. */
    public function slotRoomCounts(int $sessionId, ?int $slotId): array
    {
        $this->db->select('slot_id, room_id, COUNT(*) AS n')->where('session_id', $sessionId);
        if ($slotId !== null) {
            $this->db->where('slot_id', $slotId);
        }

        return $this->db->group_by(['slot_id', 'room_id'])->get(self::SEATING)->result_array();
    }

    // ----------------------------------------------------------- invigilation

    public function duties(int $sessionId, array $filters): array
    {
        $this->db->select("d.*, sl.exam_date, sl.shift, sl.start_time, sl.end_time, ce.code AS centre_code, r.name AS room_name,
                CONCAT(IFNULL(st.name, ''), ' ', IFNULL(st.surname, '')) AS staff_name, st.employee_id", false)
            ->from(self::DUTIES . ' d')
            ->join(self::SLOTS . ' sl', 'sl.id = d.slot_id')
            ->join(self::CENTRES . ' ce', 'ce.id = d.centre_id')
            ->join(self::ROOMS . ' r', 'r.id = d.room_id', 'left')
            ->join('staff st', 'st.id = d.staff_id')
            ->where('d.session_id', $sessionId);
        foreach (['slot_id', 'staff_id', 'room_id', 'id', 'status'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('d.' . $key, $filters[$key]);
            }
        }

        return $this->db->order_by('sl.exam_date', 'ASC')->order_by('sl.start_time', 'ASC')->order_by('ce.code', 'ASC')->order_by('r.name', 'ASC')->order_by('d.role', 'ASC')->get()->result_array();
    }

    /** Duties of a staff member in every session of the branch (their own list). */
    public function dutiesOfStaff(int $branchId, int $staffId): array
    {
        return $this->db->select('d.id, d.session_id, s.name AS session_name, d.role, d.status, sl.exam_date, sl.shift, sl.start_time, sl.end_time, ce.code AS centre_code, ce.name AS centre_name, r.name AS room_name')
            ->from(self::DUTIES . ' d')
            ->join(self::SESSIONS . ' s', 's.id = d.session_id')
            ->join(self::SLOTS . ' sl', 'sl.id = d.slot_id')
            ->join(self::CENTRES . ' ce', 'ce.id = d.centre_id')
            ->join(self::ROOMS . ' r', 'r.id = d.room_id', 'left')
            ->where('s.fk_branchID', $branchId)->where('d.staff_id', $staffId)
            ->order_by('sl.exam_date', 'DESC')->order_by('sl.start_time', 'ASC')->limit(500)->get()->result_array();
    }

    public function dutyOfStaffInSlot(int $slotId, int $staffId): ?array
    {
        $row = $this->db->where('slot_id', $slotId)->where('staff_id', $staffId)->get(self::DUTIES)->row_array();

        return $row ?: null;
    }

    public function insertDuty(array $data): int
    {
        $this->db->insert(self::DUTIES, $data);

        return (int) $this->db->insert_id();
    }

    public function updateDuty(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::DUTIES, $data);
    }

    public function deleteDuty(int $id): void
    {
        $this->db->where('id', $id)->delete(self::DUTIES);
    }

    // ----------------------------------------------------------- hall tickets

    public function activeTickets(array $formIds): array
    {
        if ($formIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->where_in('form_id', $formIds)->where('cancelled_at IS NULL', null, false)->get(self::TICKETS)->result_array() as $row) {
            $out[(int) $row['form_id']] = $row;
        }

        return $out;
    }

    public function lastTicketVersion(int $formId): int
    {
        $row = $this->db->select_max('version', 'v')->where('form_id', $formId)->get(self::TICKETS)->row_array();

        return (int) ($row['v'] ?? 0);
    }

    public function insertTicket(array $data): int
    {
        $this->db->insert(self::TICKETS, $data);

        return (int) $this->db->insert_id();
    }

    public function cancelTicket(int $id, array $data): void
    {
        $this->db->where('id', $id)->where('cancelled_at IS NULL', null, false)->update(self::TICKETS, $data);
    }

    public function ticketByHash(string $hash): ?array
    {
        $row = $this->db->select('t.*, f.fk_branchID, f.seat_no, f.status AS form_status, f.semester_no, a.enrolment_no, st.firstname, st.lastname, p.code AS programme_code, p.name AS programme_name, s.name AS session_name')
            ->from(self::TICKETS . ' t')
            ->join(self::FORMS . ' f', 'f.id = t.form_id')
            ->join('uni_student_academic a', 'a.id = f.student_academic_id')
            ->join('students st', 'st.id = a.student_id')
            ->join('uni_programmes p', 'p.id = f.programme_id')
            ->join(self::SESSIONS . ' s', 's.id = f.session_id')
            ->where('t.token_hash', $hash)->get()->row_array();

        return $row ?: null;
    }

    // ------------------------------------------------ U5b work on U5a rows

    /** Exam-day attendance has been marked for the slot (U5b, migration 010). */
    public function slotHasAttendance(int $slotId): bool
    {
        return $this->db->table_exists('univexam_attendance')
            && $this->db->from('univexam_attendance a')->join(self::PAPERS . ' pa', 'pa.id = a.paper_id')->where('pa.slot_id', $slotId)->count_all_results() > 0;
    }

    /** Examiner appointments, question sets or attendance on the paper (U5b). */
    public function paperExamWork(int $paperId): int
    {
        $n = 0;
        foreach (['univexam_appointments', 'univexam_question_sets', 'univexam_attendance'] as $table) {
            if ($this->db->table_exists($table)) {
                $n += $this->db->where('paper_id', $paperId)->count_all_results($table);
            }
        }

        return $n;
    }

    /** Attendance or marks on the form's courses (U5b). */
    public function formExamWork(int $formId): int
    {
        $n = 0;
        foreach (['univexam_attendance', 'univexam_marks'] as $table) {
            if ($this->db->table_exists($table)) {
                $n += $this->db->from($table . ' t')->join(self::FORM_COURSES . ' fc', 'fc.id = t.form_course_id')->where('fc.form_id', $formId)->count_all_results();
            }
        }

        return $n;
    }

    public function branchHeader(int $branchId): array
    {
        $row = $this->db->select('branch_name, location_name')->where('branch_id', $branchId)->limit(1)->get('branch')->row_array();

        return ['name' => (string) ($row['branch_name'] ?? ''), 'address' => (string) ($row['location_name'] ?? '')];
    }

    /** U12 debarment from this session by a disciplinary penalty in force (only when the welfare office has switched penalty effects on). */
    public function debarringPenalty(int $branchId, int $academicId, int $sessionId): ?array
    {
        if (!$this->db->table_exists('uni_wel_penalties') || !$this->db->table_exists('uni_wel_settings')) {
            return null;
        }
        $live = $this->db->select('penalty_effects_live')->where('fk_branchID', $branchId)->get('uni_wel_settings')->row_array();
        if (!$live || (int) $live['penalty_effects_live'] !== 1) {
            return null;
        }
        $row = $this->db->select('id, case_id, exam_session_id')->where('fk_branchID', $branchId)->where('student_academic_id', $academicId)->where('kind', 'debar_exam')
            ->where('exam_session_id', $sessionId)->where('status', 'in_force')->limit(1)->get('uni_wel_penalties')->row_array();

        return $row ? ['id' => (int) $row['id'], 'source' => 'u12', 'case_id' => (int) $row['case_id'], 'session_id' => (int) $row['exam_session_id']] : null;
    }
}
