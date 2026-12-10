<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExamModel.php';

/**
 * Tenant-DB access for university examinations part 2 (module U5b:
 * examiners, question papers, exam-day attendance, unfair means, answer
 * books, valuation, practical and internal marks, moderation and locked
 * marks; tenant migration 20261208_010). Extends the U5a model so the shared
 * session / form / seating reads stay in one place. Every query is limited to
 * the caller's branch, or reaches its rows through a session / paper / sheet
 * that was.
 */
class UniversityExamMarksModel extends UniversityExamModel
{
    private const EXAMINERS = 'univexam_examiners';
    private const APPOINTMENTS = 'univexam_appointments';
    private const SETS = 'univexam_question_sets';
    private const QP_LOG = 'univexam_qp_access_log';
    private const ATTENDANCE = 'univexam_attendance';
    private const UFM = 'univexam_ufm_cases';
    private const EVIDENCE = 'univexam_ufm_evidence';
    private const BUNDLES = 'univexam_bundles';
    private const BOOKS = 'univexam_answer_books';
    private const VALUATIONS = 'univexam_valuations';
    private const PRACTICAL = 'univexam_practical_marks';
    private const SHEETS = 'univexam_internal_sheets';
    private const COMPONENTS = 'univexam_internal_components';
    private const INTERNAL = 'univexam_internal_marks';
    private const MODERATIONS = 'univexam_moderations';
    private const MARKS = 'univexam_marks';
    private const CHANGES = 'univexam_mark_changes';

    /** Tables the generic insert / update / delete may touch. */
    private const WRITABLE = [self::EXAMINERS, self::APPOINTMENTS, self::SETS, self::ATTENDANCE, self::UFM, self::EVIDENCE, self::BUNDLES, self::BOOKS,
        self::VALUATIONS, self::PRACTICAL, self::SHEETS, self::COMPONENTS, self::INTERNAL, self::MODERATIONS, self::MARKS, 'univexam_papers', 'univexam_sessions'];

    public function isAvailable(): bool
    {
        if (!parent::isAvailable()) {
            return false;
        }
        foreach ([self::EXAMINERS, self::SETS, self::ATTENDANCE, self::BOOKS, self::SHEETS, self::MARKS, self::CHANGES] as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return $this->db->field_exists('valuation_mode', 'univexam_sessions');
    }

    public function insert(string $table, array $data): int
    {
        $this->assertWritable($table);
        $this->db->insert($table, $data);

        return (int) $this->db->insert_id();
    }

    public function insertMany(string $table, array $rows): void
    {
        $this->assertWritable($table);
        foreach (array_chunk($rows, 500) as $chunk) {
            $this->db->insert_batch($table, $chunk);
        }
    }

    public function update(string $table, int $id, array $data): void
    {
        $this->assertWritable($table);
        $this->db->where('id', $id)->update($table, $data);
    }

    public function delete(string $table, int $id): void
    {
        $this->assertWritable($table);
        $this->db->where('id', $id)->delete($table);
    }

    private function assertWritable(string $table): void
    {
        if (!in_array($table, self::WRITABLE, true)) {
            throw new InvalidArgumentException('Table not writable here: ' . $table);
        }
    }

    public function sessionForUpdate(int $branchId, int $id): ?array
    {
        $row = $this->db->query('SELECT * FROM univexam_sessions WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchId])->row_array();

        return $row ?: null;
    }

    public function sessionRounding(int $sessionId): string
    {
        $row = $this->db->select('rounding')->where('id', $sessionId)->get('univexam_sessions')->row_array();

        return (string) ($row['rounding'] ?? 'up');
    }

    /** Paper of the session with course, slot and session settings. */
    public function paper(int $sessionId, int $paperId): ?array
    {
        $row = $this->db->select('pa.*, c.code AS course_code, c.title AS course_title, c.org_unit_id, c.subject_id, c.max_internal, c.max_external, sl.exam_date, sl.start_time, sl.end_time')
            ->from('univexam_papers pa')->join('uni_courses c', 'c.id = pa.course_id')->join('univexam_slots sl', 'sl.id = pa.slot_id', 'left')
            ->where('pa.session_id', $sessionId)->where('pa.id', $paperId)->get()->row_array();

        return $row ?: null;
    }

    /** Papers of the session with their U5b progress. */
    public function paperProgress(int $sessionId): array
    {
        return $this->db->query(
            "SELECT pa.id, pa.course_id, c.code AS course_code, pa.paper_type, pa.max_marks, pa.marks_status, pa.attendance_locked_at, pa.coded_at, pa.locked_at, sl.exam_date,
                (SELECT COUNT(*) FROM univexam_attendance a WHERE a.paper_id = pa.id AND a.status = 'present') AS present,
                (SELECT COUNT(*) FROM univexam_attendance a WHERE a.paper_id = pa.id AND a.status = 'absent') AS absent,
                (SELECT COUNT(*) FROM univexam_answer_books b WHERE b.paper_id = pa.id) AS books,
                (SELECT COUNT(*) FROM univexam_answer_books b WHERE b.paper_id = pa.id AND b.status = 'final') AS books_final,
                (SELECT COUNT(*) FROM univexam_answer_books b WHERE b.paper_id = pa.id AND b.status = 'third_needed') AS books_third,
                (SELECT COUNT(*) FROM univexam_practical_marks pm WHERE pm.paper_id = pa.id) AS practical_marked,
                (SELECT m.status FROM univexam_moderations m WHERE m.paper_id = pa.id AND m.status IN ('draft','in_approval','approved') ORDER BY m.id DESC LIMIT 1) AS moderation_status
             FROM univexam_papers pa JOIN uni_courses c ON c.id = pa.course_id LEFT JOIN univexam_slots sl ON sl.id = pa.slot_id
             WHERE pa.session_id = ? ORDER BY sl.exam_date, sl.start_time, c.code, pa.paper_type",
            [$sessionId]
        )->result_array();
    }

    // ------------------------------------------------------------ examiners

    public function examiners(int $branchId, array $filters): array
    {
        $this->db->select("e.*, st.employee_id, CONCAT(IFNULL(st.name, ''), ' ', IFNULL(st.surname, '')) AS staff_name", false)->from(self::EXAMINERS . ' e')
            ->join('staff st', 'st.id = e.staff_id', 'left')->where('e.fk_branchID', $branchId);
        foreach (['id', 'status', 'staff_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('e.' . $key, $filters[$key]);
            }
        }
        if (isset($filters['external'])) {
            $this->db->where($filters['external'] ? 'e.staff_id IS NULL' : 'e.staff_id IS NOT NULL', null, false);
        }
        if (isset($filters['q'])) {
            $this->db->group_start()->like('e.name', $filters['q'])->or_like('e.institution', $filters['q'])->or_like('st.employee_id', $filters['q'])->group_end();
        }

        return $this->db->order_by('e.name', 'ASC')->limit(1000)->get()->result_array();
    }

    public function examinerOfStaff(int $branchId, int $staffId): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('staff_id', $staffId)->get(self::EXAMINERS)->row_array();

        return $row ?: null;
    }

    public function examinerUsage(int $id): int
    {
        return $this->db->where('examiner_id', $id)->count_all_results(self::APPOINTMENTS);
    }

    // --------------------------------------------------------- appointments

    private function appointmentSelect(): void
    {
        $this->db->select('ap.*, e.name AS examiner_name, e.institution, e.staff_id, pa.session_id, pa.course_id, pa.paper_type, pa.slot_id, c.code AS course_code, c.title AS course_title')
            ->from(self::APPOINTMENTS . ' ap')->join(self::EXAMINERS . ' e', 'e.id = ap.examiner_id')
            ->join('univexam_papers pa', 'pa.id = ap.paper_id')->join('uni_courses c', 'c.id = pa.course_id');
    }

    public function appointments(int $sessionId, array $filters): array
    {
        $this->appointmentSelect();
        $this->db->where('pa.session_id', $sessionId);
        foreach (['paper_id' => 'ap.paper_id', 'role' => 'ap.role', 'examiner_id' => 'ap.examiner_id', 'id' => 'ap.id', 'status' => 'ap.status'] as $key => $column) {
            if (isset($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }

        return $this->db->order_by('c.code', 'ASC')->order_by('ap.role', 'ASC')->order_by('e.name', 'ASC')->get()->result_array();
    }

    public function findAppointment(int $sessionId, int $id): ?array
    {
        return $this->appointments($sessionId, ['id' => $id])[0] ?? null;
    }

    /** Active appointments of a staff member (as examiner) in every session of the branch, optionally one paper / role. */
    public function staffAppointments(int $branchId, int $staffId, ?int $paperId = null, ?string $role = null): array
    {
        $this->appointmentSelect();
        $this->db->select('s.name AS session_name, s.code AS session_code')->join('univexam_sessions s', 's.id = pa.session_id')
            ->where('s.fk_branchID', $branchId)->where('e.staff_id', $staffId)->where('e.status', 'active')->where('ap.status', 'active');
        if ($paperId !== null) {
            $this->db->where('ap.paper_id', $paperId);
        }
        if ($role !== null) {
            $this->db->where('ap.role', $role);
        }

        return $this->db->order_by('s.id', 'DESC')->order_by('c.code', 'ASC')->limit(500)->get()->result_array();
    }

    /** The staff member teaches the course this term: an internal sheet or a timetable period of its subject. */
    public function teachesCourse(int $staffId, int $courseId, ?int $subjectId, int $yearId, string $term): bool
    {
        if ($this->db->where('teacher_staff_id', $staffId)->where('course_id', $courseId)->where('academy_year_id', $yearId)->where('term', $term)->count_all_results(self::SHEETS) > 0) {
            return true;
        }
        if ($subjectId === null || !$this->db->table_exists('timetable_details')) {
            return false;
        }

        return $this->db->where('teacher_id', $staffId)->where('subject_id', $subjectId)->count_all_results('timetable_details') > 0;
    }

    public function appointmentWork(int $id): int
    {
        return $this->db->where('setter_appointment_id', $id)->count_all_results(self::SETS)
            + $this->db->where('appointment_id', $id)->where('status', 'assigned')->count_all_results(self::BUNDLES);
    }

    /** Units for the remuneration statement: sets uploaded, papers moderated, valuations submitted, students marked. */
    public function remunerationUnits(int $sessionId): array
    {
        return $this->db->query(
            "SELECT ap.id, ap.role, ap.rate, ap.status, e.name AS examiner_name, e.institution, e.staff_id, st.employee_id, c.code AS course_code, pa.paper_type,
                CASE ap.role
                  WHEN 'setter' THEN (SELECT COUNT(DISTINCT qs.set_code) FROM univexam_question_sets qs WHERE qs.setter_appointment_id = ap.id AND qs.status <> 'superseded')
                  WHEN 'moderator' THEN (SELECT IF(COUNT(*) > 0, 1, 0) FROM univexam_question_sets qs WHERE qs.moderator_appointment_id = ap.id)
                  WHEN 'evaluator' THEN (SELECT COUNT(*) FROM univexam_valuations v JOIN univexam_bundles b ON b.id = v.bundle_id WHERE b.appointment_id = ap.id AND b.status = 'submitted')
                  ELSE (SELECT IF(ap.confirmed_at IS NULL, 0, COUNT(*)) FROM univexam_practical_marks pm WHERE pm.paper_id = ap.paper_id)
                END AS units
             FROM univexam_appointments ap JOIN univexam_examiners e ON e.id = ap.examiner_id LEFT JOIN staff st ON st.id = e.staff_id
             JOIN univexam_papers pa ON pa.id = ap.paper_id JOIN uni_courses c ON c.id = pa.course_id
             WHERE pa.session_id = ? ORDER BY e.name, c.code, ap.role",
            [$sessionId]
        )->result_array();
    }

    // ------------------------------------------------------- question sets

    public function questionSets(int $paperId, ?int $setId = null): array
    {
        $this->db->select('qs.*, e.name AS setter_name, me.name AS moderator_name')->from(self::SETS . ' qs')
            ->join(self::APPOINTMENTS . ' ap', 'ap.id = qs.setter_appointment_id')->join(self::EXAMINERS . ' e', 'e.id = ap.examiner_id')
            ->join(self::APPOINTMENTS . ' mp', 'mp.id = qs.moderator_appointment_id', 'left')->join(self::EXAMINERS . ' me', 'me.id = mp.examiner_id', 'left')
            ->where('qs.paper_id', $paperId);
        if ($setId !== null) {
            $this->db->where('qs.id', $setId);
        }

        return $this->db->order_by('qs.set_code', 'ASC')->order_by('qs.version', 'DESC')->get()->result_array();
    }

    public function findSet(int $sessionId, int $setId): ?array
    {
        $row = $this->db->select('qs.*, pa.session_id')->from(self::SETS . ' qs')->join('univexam_papers pa', 'pa.id = qs.paper_id')
            ->where('pa.session_id', $sessionId)->where('qs.id', $setId)->get()->row_array();

        return $row ?: null;
    }

    public function latestSet(int $paperId, string $code): ?array
    {
        $row = $this->db->where('paper_id', $paperId)->where('set_code', $code)->order_by('version', 'DESC')->limit(1)->get(self::SETS)->row_array();

        return $row ?: null;
    }

    public function chosenSet(int $paperId): ?array
    {
        $row = $this->db->where('paper_id', $paperId)->where('is_chosen', 1)->get(self::SETS)->row_array();

        return $row ?: null;
    }

    public function clearChosen(int $paperId): void
    {
        $this->db->where('paper_id', $paperId)->where('is_chosen', 1)->update(self::SETS, ['is_chosen' => 0, 'chosen_by' => null, 'chosen_at' => null]);
    }

    public function logAccess(array $row): void
    {
        $this->db->insert(self::QP_LOG, $row);
    }

    public function accessLog(int $setId): array
    {
        return $this->db->select('l.*, c.code AS centre_code')->from(self::QP_LOG . ' l')->join('univexam_centres c', 'c.id = l.centre_id', 'left')
            ->where('l.question_set_id', $setId)->order_by('l.id', 'ASC')->get()->result_array();
    }

    /** Chief-superintendent duty of the staff member in the slot at a centre where the paper is seated. */
    public function chiefDutyForPaper(int $slotId, int $staffId, int $paperId): ?array
    {
        $row = $this->db->query(
            "SELECT d.* FROM univexam_invigilation d
             WHERE d.slot_id = ? AND d.staff_id = ? AND d.role = 'chief'
               AND EXISTS (SELECT 1 FROM univexam_seating se JOIN univexam_rooms r ON r.id = se.room_id WHERE se.paper_id = ? AND r.centre_id = d.centre_id)",
            [$slotId, $staffId, $paperId]
        )->row_array();

        return $row ?: null;
    }

    // ----------------------------------------------------------- attendance

    /** Seats of a room in a slot with their attendance. */
    public function roomSheet(int $sessionId, int $slotId, int $roomId): array
    {
        return $this->db->select('se.id AS seat_id, se.seat_row, se.seat_col, se.form_course_id, se.paper_id, f.seat_no, a2.enrolment_no, st.firstname, st.lastname, c.code AS course_code,
                at.id AS attendance_id, at.status, at.answer_book_no, at.supplements, pa.attendance_locked_at, pa.coded_at', false)
            ->from('univexam_seating se')
            ->join('univexam_form_courses fc', 'fc.id = se.form_course_id')->join('univexam_forms f', 'f.id = fc.form_id')
            ->join('uni_student_academic a2', 'a2.id = f.student_academic_id')->join('students st', 'st.id = a2.student_id')
            ->join('uni_courses c', 'c.id = fc.course_id')->join('univexam_papers pa', 'pa.id = se.paper_id')
            ->join(self::ATTENDANCE . ' at', 'at.paper_id = se.paper_id AND at.form_course_id = se.form_course_id', 'left')
            ->where('se.session_id', $sessionId)->where('se.slot_id', $slotId)->where('se.room_id', $roomId)
            ->order_by('se.seat_row', 'ASC')->order_by('se.seat_col', 'ASC')->get()->result_array();
    }

    public function attendanceOf(int $paperId, int $formCourseId): ?array
    {
        $row = $this->db->where('paper_id', $paperId)->where('form_course_id', $formCourseId)->get(self::ATTENDANCE)->row_array();

        return $row ?: null;
    }

    public function findAttendance(int $sessionId, int $id): ?array
    {
        $row = $this->db->select('at.*, pa.paper_type, pa.slot_id, pa.attendance_locked_at, pa.coded_at, pa.marks_status, sl.exam_date')->from(self::ATTENDANCE . ' at')
            ->join('univexam_papers pa', 'pa.id = at.paper_id')->join('univexam_slots sl', 'sl.id = pa.slot_id', 'left')
            ->where('at.session_id', $sessionId)->where('at.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function bookNumberTaken(int $sessionId, string $bookNo, ?int $exceptId): bool
    {
        $this->db->where('session_id', $sessionId)->where('answer_book_no', $bookNo);
        if ($exceptId !== null) {
            $this->db->where('id !=', $exceptId);
        }

        return $this->db->count_all_results(self::ATTENDANCE) > 0;
    }

    /** Seats in the slot (theory papers) without attendance. */
    public function unmarkedSeats(int $slotId): int
    {
        return (int) $this->db->query(
            'SELECT COUNT(*) AS n FROM univexam_seating se LEFT JOIN univexam_attendance at ON at.paper_id = se.paper_id AND at.form_course_id = se.form_course_id WHERE se.slot_id = ? AND at.id IS NULL',
            [$slotId]
        )->row()->n;
    }

    public function lockSlotAttendance(int $sessionId, int $slotId, string $now): void
    {
        $this->db->where('session_id', $sessionId)->where('slot_id', $slotId)->where('attendance_locked_at IS NULL', null, false)->update('univexam_papers', ['attendance_locked_at' => $now]);
    }

    public function slotAttendanceCounts(int $sessionId, ?int $slotId): array
    {
        $this->db->select("pa.id AS paper_id, pa.slot_id, c.code AS course_code, pa.attendance_locked_at, SUM(at.status = 'present') AS present, SUM(at.status = 'absent') AS absent,
                (SELECT COUNT(*) FROM univexam_seating se WHERE se.paper_id = pa.id) AS seated", false)
            ->from('univexam_papers pa')->join('uni_courses c', 'c.id = pa.course_id')->join(self::ATTENDANCE . ' at', 'at.paper_id = pa.id', 'left')
            ->where('pa.session_id', $sessionId)->where('pa.slot_id IS NOT NULL', null, false);
        if ($slotId !== null) {
            $this->db->where('pa.slot_id', $slotId);
        }

        return $this->db->group_by(['pa.id', 'pa.slot_id', 'c.code', 'pa.attendance_locked_at'])->order_by('pa.slot_id', 'ASC')->order_by('c.code', 'ASC')->get()->result_array();
    }

    /** A form course of the session with its form, student and programme (scope). */
    public function formCourse(int $sessionId, int $formCourseId): ?array
    {
        $row = $this->db->select('fc.*, f.session_id, f.status AS form_status, f.seat_no, f.programme_id, p.org_unit_id, a.enrolment_no, st.firstname, st.lastname, c.code AS course_code')
            ->from('univexam_form_courses fc')->join('univexam_forms f', 'f.id = fc.form_id')->join('uni_programmes p', 'p.id = f.programme_id')
            ->join('uni_student_academic a', 'a.id = f.student_academic_id')->join('students st', 'st.id = a.student_id')->join('uni_courses c', 'c.id = fc.course_id')
            ->where('f.session_id', $sessionId)->where('fc.id', $formCourseId)->get()->row_array();

        return $row ?: null;
    }

    // ------------------------------------------------------------------ UFM

    private function caseSelect(): void
    {
        $this->db->select("u.*, a.enrolment_no, f.seat_no, st.firstname, st.lastname, c.code AS course_code, p.org_unit_id, sl.exam_date,
                CONCAT(IFNULL(rs.name, ''), ' ', IFNULL(rs.surname, '')) AS reported_by_name, (SELECT COUNT(*) FROM univexam_ufm_evidence ev WHERE ev.case_id = u.id) AS evidence_count", false)
            ->from(self::UFM . ' u')->join('univexam_form_courses fc', 'fc.id = u.form_course_id')->join('univexam_forms f', 'f.id = fc.form_id')
            ->join('uni_student_academic a', 'a.id = f.student_academic_id')->join('students st', 'st.id = a.student_id')->join('uni_courses c', 'c.id = fc.course_id')
            ->join('uni_programmes p', 'p.id = f.programme_id')->join('univexam_papers pa', 'pa.id = u.paper_id')->join('univexam_slots sl', 'sl.id = pa.slot_id', 'left')
            ->join('staff rs', 'rs.id = u.reported_by_staff_id', 'left');
    }

    public function cases(int $branchId, int $sessionId, array $filters): array
    {
        $this->caseSelect();
        $this->db->where('u.fk_branchID', $branchId)->where('u.session_id', $sessionId);
        foreach (['status', 'paper_id', 'reported_by'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('u.' . $key, $filters[$key]);
            }
        }

        return $this->db->order_by('u.id', 'DESC')->limit(1000)->get()->result_array();
    }

    public function findCase(int $branchId, int $id): ?array
    {
        $this->caseSelect();
        $row = $this->db->where('u.fk_branchID', $branchId)->where('u.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function openCase(int $formCourseId, int $paperId): ?array
    {
        $row = $this->db->where('form_course_id', $formCourseId)->where('paper_id', $paperId)->where_not_in('status', ['decided', 'dropped'])->get(self::UFM)->row_array();

        return $row ?: null;
    }

    public function setCaseStatus(int $branchId, int $id, array $data): void
    {
        $this->db->where('id', $id)->where('fk_branchID', $branchId)->update(self::UFM, $data);
    }

    public function caseRow(int $branchId, int $id): ?array
    {
        $row = $this->db->where('id', $id)->where('fk_branchID', $branchId)->get(self::UFM)->row_array();

        return $row ?: null;
    }

    public function evidence(int $caseId, ?int $id = null): array
    {
        $this->db->where('case_id', $caseId);
        if ($id !== null) {
            $this->db->where('id', $id);
        }

        return $this->db->order_by('id', 'ASC')->get(self::EVIDENCE)->result_array();
    }

    /** Latest case per form course (decided cases keep their penalty for U5c). */
    public function casesOfFormCourses(array $formCourseIds): array
    {
        if ($formCourseIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->where_in('form_course_id', $formCourseIds)->order_by('id', 'ASC')->get(self::UFM)->result_array() as $row) {
            $out[(int) $row['form_course_id']][] = $row;
        }

        return $out;
    }

    // ----------------------------------------------------- answer books

    /** Present theory attendance without an answer book. */
    public function presentWithoutBook(int $paperId): array
    {
        return $this->db->select('at.id, at.form_course_id, f.seat_no')->from(self::ATTENDANCE . ' at')
            ->join('univexam_form_courses fc', 'fc.id = at.form_course_id')->join('univexam_forms f', 'f.id = fc.form_id')
            ->join(self::BOOKS . ' b', 'b.attendance_id = at.id', 'left')
            ->where('at.paper_id', $paperId)->where('at.status', 'present')->where('b.id IS NULL', null, false)
            ->order_by('f.seat_no', 'ASC')->get()->result_array();
    }

    public function dummyTaken(int $sessionId, string $dummy): bool
    {
        return $this->db->where('session_id', $sessionId)->where('dummy_no', $dummy)->count_all_results(self::BOOKS) > 0;
    }

    /** Answer books of a paper; with $key the student behind each dummy number (exam office). */
    public function books(int $paperId, bool $key): array
    {
        $this->db->select('b.id, b.dummy_no, b.bundle_no, b.final_marks, b.status' . ($key ? ', at.answer_book_no, at.form_course_id, f.seat_no, a.enrolment_no, st.firstname, st.lastname' : ''), false)
            ->from(self::BOOKS . ' b');
        if ($key) {
            $this->db->join(self::ATTENDANCE . ' at', 'at.id = b.attendance_id')->join('univexam_form_courses fc', 'fc.id = at.form_course_id')
                ->join('univexam_forms f', 'f.id = fc.form_id')->join('uni_student_academic a', 'a.id = f.student_academic_id')->join('students st', 'st.id = a.student_id');
        }

        return $this->db->where('b.paper_id', $paperId)->order_by('b.bundle_no', 'ASC')->order_by('b.dummy_no', 'ASC')->get()->result_array();
    }

    public function bookOfFormCourse(int $paperId, int $formCourseId): ?array
    {
        $row = $this->db->select('b.*')->from(self::BOOKS . ' b')->join(self::ATTENDANCE . ' at', 'at.id = b.attendance_id')
            ->where('b.paper_id', $paperId)->where('at.form_course_id', $formCourseId)->get()->row_array();

        return $row ?: null;
    }

    public function bundles(int $paperId): array
    {
        return $this->db->select("b.*, e.name AS evaluator_name, e.staff_id AS evaluator_staff_id, COUNT(v.id) AS books, SUM(v.marks IS NOT NULL) AS entered", false)
            ->from(self::BUNDLES . ' b')->join(self::APPOINTMENTS . ' ap', 'ap.id = b.appointment_id', 'left')->join(self::EXAMINERS . ' e', 'e.id = ap.examiner_id', 'left')
            ->join(self::VALUATIONS . ' v', 'v.bundle_id = b.id', 'left')->where('b.paper_id', $paperId)
            ->group_by('b.id')->order_by('b.round', 'ASC')->order_by('b.bundle_no', 'ASC')->get()->result_array();
    }

    /** Bundle with its paper and session (branch-checked). */
    public function findBundle(int $branchId, int $bundleId): ?array
    {
        $row = $this->db->select('b.*, pa.session_id, pa.course_id, pa.max_marks, pa.marks_status, c.code AS course_code, s.valuation_mode, s.third_valuation_pct, s.rounding, s.bundle_size, e.staff_id AS evaluator_staff_id, e.name AS evaluator_name')
            ->from(self::BUNDLES . ' b')->join('univexam_papers pa', 'pa.id = b.paper_id')->join('uni_courses c', 'c.id = pa.course_id')
            ->join('univexam_sessions s', 's.id = pa.session_id')->join(self::APPOINTMENTS . ' ap', 'ap.id = b.appointment_id', 'left')->join(self::EXAMINERS . ' e', 'e.id = ap.examiner_id', 'left')
            ->where('s.fk_branchID', $branchId)->where('b.id', $bundleId)->get()->row_array();

        return $row ?: null;
    }

    public function bundleValuations(int $bundleId): array
    {
        return $this->db->select('v.id, v.answer_book_id, v.round, v.marks, v.on_behalf, v.entered_at, b.dummy_no')->from(self::VALUATIONS . ' v')
            ->join(self::BOOKS . ' b', 'b.id = v.answer_book_id')->where('v.bundle_id', $bundleId)->order_by('b.dummy_no', 'ASC')->get()->result_array();
    }

    /** Valuations of the books with their bundle status and evaluator. */
    public function bookValuations(array $bookIds): array
    {
        if ($bookIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('v.*, bu.status AS bundle_status, bu.appointment_id')->from(self::VALUATIONS . ' v')->join(self::BUNDLES . ' bu', 'bu.id = v.bundle_id')
            ->where_in('v.answer_book_id', $bookIds)->order_by('v.round', 'ASC')->get()->result_array() as $row) {
            $out[(int) $row['answer_book_id']][(int) $row['round']] = $row;
        }

        return $out;
    }

    /** Books in a bundle's physical bundle (rounds 1 / 2) or its own valuations (round 3). */
    public function bundleBooks(int $bundleId): array
    {
        return array_map(static fn ($r) => (int) $r['answer_book_id'], $this->db->select('answer_book_id')->where('bundle_id', $bundleId)->get(self::VALUATIONS)->result_array());
    }

    /** Evaluator appointments that valued (or hold) other rounds of these books. */
    public function otherRoundEvaluators(array $bookIds, int $round): array
    {
        if ($bookIds === []) {
            return [];
        }

        return array_values(array_unique(array_map(static fn ($r) => (int) $r['appointment_id'], $this->db->select('bu.appointment_id')->from(self::VALUATIONS . ' v')
            ->join(self::BUNDLES . ' bu', 'bu.id = v.bundle_id')->where_in('v.answer_book_id', $bookIds)->where('v.round !=', $round)
            ->where('bu.appointment_id IS NOT NULL', null, false)->get()->result_array())));
    }

    public function openThirdBundle(int $paperId, int $size): ?array
    {
        $row = $this->db->query(
            "SELECT b.* FROM univexam_bundles b WHERE b.paper_id = ? AND b.round = 3 AND b.status = 'open'
               AND (SELECT COUNT(*) FROM univexam_valuations v WHERE v.bundle_id = b.id) < ? ORDER BY b.bundle_no LIMIT 1",
            [$paperId, $size]
        )->row_array();

        return $row ?: null;
    }

    public function maxBundleNo(int $paperId, int $round): int
    {
        $row = $this->db->select_max('bundle_no', 'n')->where('paper_id', $paperId)->where('round', $round)->get(self::BUNDLES)->row_array();

        return (int) ($row['n'] ?? 0);
    }

    public function deleteValuation(int $id): void
    {
        $this->db->where('id', $id)->delete(self::VALUATIONS);
    }

    public function deleteEmptyThirdBundles(int $paperId): void
    {
        $this->db->query("DELETE b FROM univexam_bundles b LEFT JOIN univexam_valuations v ON v.bundle_id = b.id WHERE b.paper_id = ? AND b.round = 3 AND v.id IS NULL", [$paperId]);
    }

    /** Bundles assigned to the staff member's evaluator appointments. */
    public function bundlesOfStaff(int $branchId, int $staffId): array
    {
        return $this->db->select("b.id, b.paper_id, b.bundle_no, b.round, b.status, b.assigned_at, b.submitted_at, pa.session_id, s.name AS session_name, c.code AS course_code, pa.max_marks,
                (SELECT COUNT(*) FROM univexam_valuations v WHERE v.bundle_id = b.id) AS books, (SELECT COUNT(*) FROM univexam_valuations v WHERE v.bundle_id = b.id AND v.marks IS NOT NULL) AS entered", false)
            ->from(self::BUNDLES . ' b')->join(self::APPOINTMENTS . ' ap', 'ap.id = b.appointment_id')->join(self::EXAMINERS . ' e', 'e.id = ap.examiner_id')
            ->join('univexam_papers pa', 'pa.id = b.paper_id')->join('univexam_sessions s', 's.id = pa.session_id')->join('uni_courses c', 'c.id = pa.course_id')
            ->where('s.fk_branchID', $branchId)->where('e.staff_id', $staffId)->where_in('b.status', ['assigned', 'submitted'])
            ->order_by('b.status', 'ASC')->order_by('b.id', 'ASC')->limit(500)->get()->result_array();
    }

    public function booksOfPaper(int $paperId): array
    {
        return $this->db->where('paper_id', $paperId)->get(self::BOOKS)->result_array();
    }

    // ------------------------------------------------------------ practical

    /** Students of a practical paper: eligible courses of approved forms, with attendance and marks. */
    public function practicalRoster(int $sessionId, int $paperId): array
    {
        return $this->db->query(
            "SELECT fc.id AS form_course_id, f.seat_no, a.enrolment_no, st.firstname, st.lastname, at.id AS attendance_id, at.status, pm.id AS marks_id, pm.marks
             FROM univexam_papers pa
             JOIN univexam_forms f ON f.session_id = pa.session_id AND f.status = 'approved'
             JOIN univexam_form_courses fc ON fc.form_id = f.id AND fc.course_id = pa.course_id AND fc.eligible = 1
             JOIN uni_student_academic a ON a.id = f.student_academic_id JOIN students st ON st.id = a.student_id
             LEFT JOIN univexam_attendance at ON at.paper_id = pa.id AND at.form_course_id = fc.id
             LEFT JOIN univexam_practical_marks pm ON pm.paper_id = pa.id AND pm.form_course_id = fc.id
             WHERE pa.session_id = ? AND pa.id = ? ORDER BY f.seat_no",
            [$sessionId, $paperId]
        )->result_array();
    }

    public function practicalMark(int $paperId, int $formCourseId): ?array
    {
        $row = $this->db->where('paper_id', $paperId)->where('form_course_id', $formCourseId)->get(self::PRACTICAL)->row_array();

        return $row ?: null;
    }

    public function deletePracticalMark(int $paperId, int $formCourseId): void
    {
        $this->db->where('paper_id', $paperId)->where('form_course_id', $formCourseId)->delete(self::PRACTICAL);
    }

    public function clearPracticalConfirmations(int $paperId): void
    {
        $this->db->where('paper_id', $paperId)->where_in('role', ['practical_internal', 'practical_external'])->update(self::APPOINTMENTS, ['confirmed_at' => null]);
    }

    // ----------------------------------------------------------- moderation

    public function moderations(int $sessionId, ?int $paperId = null, ?int $id = null): array
    {
        $this->db->select('m.*, c.code AS course_code, pa.paper_type, pa.session_id, c.org_unit_id')->from(self::MODERATIONS . ' m')
            ->join('univexam_papers pa', 'pa.id = m.paper_id')->join('uni_courses c', 'c.id = pa.course_id')->where('pa.session_id', $sessionId);
        if ($paperId !== null) {
            $this->db->where('m.paper_id', $paperId);
        }
        if ($id !== null) {
            $this->db->where('m.id', $id);
        }

        return $this->db->order_by('m.id', 'DESC')->get()->result_array();
    }

    public function liveModeration(int $paperId): ?array
    {
        $row = $this->db->where('paper_id', $paperId)->where_in('status', ['draft', 'in_approval', 'approved'])->order_by('id', 'DESC')->limit(1)->get(self::MODERATIONS)->row_array();

        return $row ?: null;
    }

    /** Branch-checked row for the approval listener. */
    public function moderationRow(int $branchId, int $id): ?array
    {
        $row = $this->db->select('m.*')->from(self::MODERATIONS . ' m')->join('univexam_papers pa', 'pa.id = m.paper_id')->join('univexam_sessions s', 's.id = pa.session_id')
            ->where('s.fk_branchID', $branchId)->where('m.id', $id)->get()->row_array();

        return $row ?: null;
    }

    // -------------------------------------------------------- internal marks

    private function sheetSelect(): void
    {
        $this->db->select("sh.*, c.code AS course_code, c.title AS course_title, c.org_unit_id, c.max_internal, c.subject_id, cl.class AS class_name, se.section AS section_name,
                CONCAT(IFNULL(t.name, ''), ' ', IFNULL(t.surname, '')) AS teacher_name, y.name AS academy_year_name", false)
            ->from(self::SHEETS . ' sh')->join('uni_courses c', 'c.id = sh.course_id')->join('classes cl', 'cl.id = sh.class_id')
            ->join('sections se', 'se.id = sh.section_id', 'left')->join('staff t', 't.id = sh.teacher_staff_id', 'left')->join('academy_years y', 'y.id = sh.academy_year_id');
    }

    /** @param list<int>|null $unitIds null = every unit; with $teacherId also the sheets that staff member teaches */
    public function sheets(int $branchId, array $filters, ?array $unitIds, ?int $teacherId): array
    {
        $this->sheetSelect();
        $this->db->where('sh.fk_branchID', $branchId);
        foreach (['academy_year_id', 'term', 'course_id', 'status', 'class_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('sh.' . $key, $filters[$key]);
            }
        }
        if (!empty($filters['mine']) && $teacherId !== null) {
            $this->db->where('sh.teacher_staff_id', $teacherId);
        } elseif ($unitIds !== null) {
            $this->db->group_start();
            if ($unitIds !== []) {
                $this->db->where_in('c.org_unit_id', $unitIds);
            } else {
                $this->db->where('1 = 0', null, false);
            }
            if ($teacherId !== null) {
                $this->db->or_where('sh.teacher_staff_id', $teacherId);
            }
            $this->db->group_end();
        }

        return $this->db->order_by('c.code', 'ASC')->order_by('cl.class', 'ASC')->order_by('se.section', 'ASC')->limit(2000)->get()->result_array();
    }

    public function findSheet(int $branchId, int $id): ?array
    {
        $this->sheetSelect();
        $row = $this->db->where('sh.fk_branchID', $branchId)->where('sh.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function lockSheet(int $branchId, int $id): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::SHEETS . ' WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchId])->row_array();

        return $row ?: null;
    }

    /**
     * Course + class + section groups of registered courses (with internal
     * marks) in a year and term that have no sheet yet.
     */
    public function sheetCandidates(int $branchId, int $yearId, string $term, ?int $courseId, ?int $programmeId): array
    {
        $this->db->select('cr.course_id, r.class_id, r.section_id, c.org_unit_id, c.max_internal, c.subject_id, COUNT(*) AS students')
            ->from('uni_course_registrations cr')->join('uni_semester_registrations r', 'r.id = cr.semester_registration_id')
            ->join('uni_courses c', 'c.id = cr.course_id')->join('uni_student_academic a', 'a.id = r.student_academic_id')
            ->join(self::SHEETS . ' sh', 'sh.course_id = cr.course_id AND sh.academy_year_id = r.academy_year_id AND sh.term = r.term AND sh.class_id = r.class_id AND sh.section_key = IFNULL(r.section_id, 0)', 'left')
            ->where('r.fk_branchID', $branchId)->where('r.academy_year_id', $yearId)->where('r.term', $term)->where('r.status !=', 'cancelled')
            ->where('cr.status', 'registered')->where('c.max_internal >', 0)->where('sh.id IS NULL', null, false);
        if ($courseId !== null) {
            $this->db->where('cr.course_id', $courseId);
        }
        if ($programmeId !== null) {
            $this->db->where('a.programme_id', $programmeId);
        }

        return $this->db->group_by(['cr.course_id', 'r.class_id', 'r.section_id', 'c.org_unit_id', 'c.max_internal', 'c.subject_id'])->limit(5000)->get()->result_array();
    }

    public function timetableTeacher(int $classId, ?int $sectionId, ?int $subjectId): ?int
    {
        if ($subjectId === null || !$this->db->table_exists('timetable_details') || !$this->db->table_exists('timetable_master')) {
            return null;
        }
        $this->db->select('d.teacher_id, COUNT(*) AS n')->from('timetable_details d')->join('timetable_master m', 'm.id = d.timetable_master_id')
            ->where('m.class_id', $classId)->where('d.subject_id', $subjectId)->where('d.teacher_id IS NOT NULL', null, false)->where('d.teacher_id >', 0);
        if ($sectionId !== null) {
            $this->db->where('m.section_id', $sectionId);
        }
        $row = $this->db->group_by('d.teacher_id')->order_by('n', 'DESC')->limit(1)->get()->row_array();

        return $row ? (int) $row['teacher_id'] : null;
    }

    /** Students on a sheet: registered courses in its year, term, class and section. */
    public function sheetStudents(array $sheet): array
    {
        $this->db->select('cr.id AS course_registration_id, a.enrolment_no, st.firstname, st.lastname')
            ->from('uni_course_registrations cr')->join('uni_semester_registrations r', 'r.id = cr.semester_registration_id')
            ->join('uni_student_academic a', 'a.id = r.student_academic_id')->join('students st', 'st.id = a.student_id')
            ->where('cr.course_id', (int) $sheet['course_id'])->where('r.academy_year_id', (int) $sheet['academy_year_id'])->where('r.term', $sheet['term'])
            ->where('r.class_id', (int) $sheet['class_id'])->where('r.status !=', 'cancelled')->where('cr.status', 'registered');
        $sheet['section_id'] === null ? $this->db->where('r.section_id IS NULL', null, false) : $this->db->where('r.section_id', (int) $sheet['section_id']);

        return $this->db->order_by('a.enrolment_no', 'ASC')->get()->result_array();
    }

    public function components(int $sheetId): array
    {
        return $this->db->where('sheet_id', $sheetId)->order_by('sort_order', 'ASC')->order_by('id', 'ASC')->get(self::COMPONENTS)->result_array();
    }

    public function deleteComponent(int $sheetId, int $id): void
    {
        $this->db->where('sheet_id', $sheetId)->where('id', $id)->delete(self::COMPONENTS);
    }

    public function internalMarks(int $sheetId): array
    {
        return $this->db->where('sheet_id', $sheetId)->get(self::INTERNAL)->result_array();
    }

    public function upsertInternalMark(int $sheetId, int $componentId, int $courseRegId, ?string $marks, string $status, int $by): void
    {
        $this->db->query(
            'INSERT INTO ' . self::INTERNAL . ' (sheet_id, component_id, course_registration_id, marks, status, entered_by) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE marks = VALUES(marks), status = VALUES(status), entered_by = VALUES(entered_by)',
            [$sheetId, $componentId, $courseRegId, $marks, $status, $by]
        );
    }

    public function setSheetStatus(int $branchId, int $id, array $data): void
    {
        $this->db->where('id', $id)->where('fk_branchID', $branchId)->update(self::SHEETS, $data);
    }

    /** Course registrations on a sheet that have marks (for the approval listener). */
    public function sheetCourseRegistrations(int $sheetId): array
    {
        return array_map(static fn ($r) => (int) $r['course_registration_id'], $this->db->distinct()->select('course_registration_id')->where('sheet_id', $sheetId)->get(self::INTERNAL)->result_array());
    }

    /**
     * Internal result per course registration from approved sheets:
     * total of marked components and the status mix.
     */
    public function approvedInternal(array $courseRegIds): array
    {
        if ($courseRegIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select("m.course_registration_id, sh.max_total, SUM(IF(m.status = 'marked', m.marks, 0)) AS total, SUM(m.status = 'marked') AS marked, SUM(m.status = 'absent') AS absent, SUM(m.status = 'exempt') AS exempt", false)
            ->from(self::INTERNAL . ' m')->join(self::SHEETS . ' sh', 'sh.id = m.sheet_id')->where('sh.status', 'approved')
            ->where_in('m.course_registration_id', $courseRegIds)->group_by(['m.course_registration_id', 'sh.max_total'])->get()->result_array() as $row) {
            $out[(int) $row['course_registration_id']] = $row;
        }

        return $out;
    }

    /** Sheet status of the session's courses (for "marks complete"). */
    public function sheetCounts(int $sessionId): array
    {
        return $this->db->query(
            "SELECT sh.status, COUNT(DISTINCT sh.id) AS n FROM univexam_internal_sheets sh
             JOIN univexam_sessions s ON s.academy_year_id = sh.academy_year_id AND s.term = sh.term
             WHERE s.id = ? AND sh.course_id IN (SELECT pa.course_id FROM univexam_papers pa WHERE pa.session_id = ?)
             GROUP BY sh.status",
            [$sessionId, $sessionId]
        )->result_array();
    }

    // --------------------------------------------------------------- marks

    /** Form courses of the session for a course (every non-rejected form). */
    public function formCoursesOfCourse(int $sessionId, int $courseId): array
    {
        return array_map(static fn ($r) => (int) $r['id'], $this->db->select('fc.id')->from('univexam_form_courses fc')->join('univexam_forms f', 'f.id = fc.form_id')
            ->where('f.session_id', $sessionId)->where('fc.course_id', $courseId)->where('f.status !=', 'rejected')->get()->result_array());
    }

    /** Form courses (in sessions) holding these course registrations. */
    public function formCoursesOfRegistrations(array $courseRegIds): array
    {
        if ($courseRegIds === []) {
            return [];
        }

        return array_map(static fn ($r) => (int) $r['id'], $this->db->select('fc.id')->from('univexam_form_courses fc')->join('univexam_forms f', 'f.id = fc.form_id')
            ->where_in('fc.course_registration_id', $courseRegIds)->where('f.status !=', 'rejected')->get()->result_array());
    }

    /** What a marks row is built from. */
    public function marksSources(array $formCourseIds): array
    {
        if ($formCourseIds === []) {
            return [];
        }

        return $this->db->select('fc.id, fc.course_id, fc.course_registration_id, fc.eligible, f.session_id, f.status AS form_status, c.max_internal, c.max_external')
            ->from('univexam_form_courses fc')->join('univexam_forms f', 'f.id = fc.form_id')->join('uni_courses c', 'c.id = fc.course_id')
            ->where_in('fc.id', $formCourseIds)->get()->result_array();
    }

    public function sessionPapersOfCourses(int $sessionId, array $courseIds): array
    {
        if ($courseIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->where('session_id', $sessionId)->where_in('course_id', $courseIds)->get('univexam_papers')->result_array() as $row) {
            $out[(int) $row['course_id']][] = $row;
        }

        return $out;
    }

    /** Attendance, book final marks and practical marks per paper + form course. */
    public function paperResults(array $paperIds, array $formCourseIds): array
    {
        if ($paperIds === [] || $formCourseIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('at.paper_id, at.form_course_id, at.status, b.final_marks, pm.marks AS practical_marks')->from(self::ATTENDANCE . ' at')
            ->join(self::BOOKS . ' b', 'b.attendance_id = at.id', 'left')
            ->join(self::PRACTICAL . ' pm', 'pm.paper_id = at.paper_id AND pm.form_course_id = at.form_course_id', 'left')
            ->where_in('at.paper_id', $paperIds)->where_in('at.form_course_id', $formCourseIds)->get()->result_array() as $row) {
            $out[$row['paper_id'] . ':' . $row['form_course_id']] = $row;
        }

        return $out;
    }

    public function approvedModerations(array $paperIds): array
    {
        if ($paperIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->where_in('paper_id', $paperIds)->where('status', 'approved')->order_by('id', 'ASC')->get(self::MODERATIONS)->result_array() as $row) {
            $out[(int) $row['paper_id']] = $row;
        }

        return $out;
    }

    /** Freezes the paper's top mark on its approved moderation (U5c, migration 011) so later corrections keep the same scaling. */
    public function freezeTopMark(int $paperId, string $type): void
    {
        if (!$this->db->field_exists('top_mark', self::MODERATIONS)) {
            return;
        }
        $top = $this->topMark($paperId, $type);
        $this->db->where('paper_id', $paperId)->where('status', 'approved')->where('top_mark IS NULL', null, false)->update(self::MODERATIONS, ['top_mark' => $top ?? '0.00']);
    }

    /**
     * Statuses of the result batches (U5c, migration 011) holding these form
     * courses, or results of these internal-only course registrations.
     */
    public function resultBatchStatuses(array $formCourseIds, array $courseRegIds = []): array
    {
        if (!$this->db->table_exists('univexam_result_batches')) {
            return [];
        }
        $statuses = [];
        if ($formCourseIds !== []) {
            foreach ($this->db->distinct()->select('b.status')->from('univexam_form_courses fc')->join('univexam_forms f', 'f.id = fc.form_id')
                ->join('univexam_result_batches b', 'b.session_id = f.session_id AND b.programme_id = f.programme_id AND b.semester_no = f.semester_no')
                ->where_in('fc.id', $formCourseIds)->get()->result_array() as $row) {
                $statuses[] = $row['status'];
            }
        }
        if ($courseRegIds !== []) {
            foreach ($this->db->distinct()->select('b.status')->from('univexam_result_courses rc')->join('univexam_results r', 'r.id = rc.result_id')
                ->join('univexam_result_batches b', 'b.id = r.batch_id')->where_in('rc.course_registration_id', $courseRegIds)
                ->where('rc.form_course_id IS NULL', null, false)->where_in('r.status', ['draft', 'published'])->get()->result_array() as $row) {
                $statuses[] = $row['status'];
            }
        }

        return array_values(array_unique($statuses));
    }

    /** Highest final mark among the paper's present books / practical marks (scale moderation). */
    public function topMark(int $paperId, string $type): ?string
    {
        $row = $type === 'theory'
            ? $this->db->select_max('final_marks', 'm')->where('paper_id', $paperId)->get(self::BOOKS)->row_array()
            : $this->db->select_max('marks', 'm')->where('paper_id', $paperId)->get(self::PRACTICAL)->row_array();

        return isset($row['m']) ? (string) $row['m'] : null;
    }

    public function marksRows(array $formCourseIds): array
    {
        if ($formCourseIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->where_in('form_course_id', $formCourseIds)->get(self::MARKS)->result_array() as $row) {
            $out[(int) $row['form_course_id']] = $row;
        }

        return $out;
    }

    public function marks(int $sessionId, array $filters, int $limit, int $offset): array
    {
        $apply = function () use ($sessionId, $filters): void {
            $this->db->from(self::MARKS . ' m')->join('univexam_form_courses fc', 'fc.id = m.form_course_id')->join('univexam_forms f', 'f.id = fc.form_id')
                ->join('uni_student_academic a', 'a.id = f.student_academic_id')->join('students st', 'st.id = a.student_id')->join('uni_courses c', 'c.id = m.course_id')
                ->join('uni_programmes p', 'p.id = f.programme_id')->where('m.session_id', $sessionId);
            foreach (['course_id' => 'm.course_id', 'status' => 'm.status', 'programme_id' => 'f.programme_id', 'form_course_id' => 'm.form_course_id'] as $key => $column) {
                if (isset($filters[$key])) {
                    $this->db->where($column, $filters[$key]);
                }
            }
        };
        $apply();
        $total = (int) $this->db->count_all_results();
        $apply();
        $rows = $this->db->select('m.*, f.seat_no, a.enrolment_no, st.firstname, st.lastname, c.code AS course_code, p.code AS programme_code')
            ->order_by('c.code', 'ASC')->order_by('f.seat_no', 'ASC')->limit($limit, $offset)->get()->result_array();

        return ['rows' => $rows, 'total' => $total];
    }

    public function logChange(array $row): void
    {
        $this->db->insert(self::CHANGES, $row);
    }

    public function changes(int $sessionId, array $filters): array
    {
        $this->db->select('mc.*, a.enrolment_no, c.code AS course_code')->from(self::CHANGES . ' mc')
            ->join('univexam_form_courses fc', 'fc.id = mc.form_course_id', 'left')->join('univexam_forms f', 'f.id = fc.form_id', 'left')
            ->join('uni_student_academic a', 'a.id = f.student_academic_id', 'left')->join('uni_courses c', 'c.id = fc.course_id', 'left')
            ->where('mc.session_id', $sessionId);
        if (isset($filters['form_course_id'])) {
            $this->db->where('mc.form_course_id', $filters['form_course_id']);
        }

        return $this->db->order_by('mc.id', 'DESC')->limit(2000)->get()->result_array();
    }
}
