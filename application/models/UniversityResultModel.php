<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExamMarksModel.php';

/**
 * Tenant-DB access for university results (module U5c: result batches and
 * versions, semester standing, revisions, rechecks, grade cards; tenant
 * migration 20261208_011). Extends the U5b model so marks, cases and answer
 * books are read in one place. Every query is limited to the caller's
 * branch, or reaches its rows through a batch / result / form that was.
 */
class UniversityResultModel extends UniversityExamMarksModel
{
    private const BATCHES = 'univexam_result_batches';
    private const RESULTS = 'univexam_results';
    private const ENTRIES = 'univexam_result_courses';
    private const STANDING = 'univexam_semester_standing';
    private const REVISIONS = 'univexam_result_revisions';
    private const APPLICATIONS = 'univexam_recheck_applications';
    private const ITEMS = 'univexam_recheck_items';
    private const RECHECK_PAYMENTS = 'univexam_recheck_payments';
    private const CARDS = 'univexam_grade_cards';
    private const DIVISIONS = 'uni_regulation_divisions';

    /** Tables writeRow / updateRow may touch. */
    private const RESULT_WRITABLE = [self::BATCHES, self::RESULTS, self::ENTRIES, self::REVISIONS, self::APPLICATIONS, self::ITEMS, self::RECHECK_PAYMENTS, self::CARDS,
        'univexam_internal_marks', 'univexam_answer_books', 'univexam_practical_marks'];

    public function isAvailable(): bool
    {
        if (!parent::isAvailable()) {
            return false;
        }
        foreach ([self::BATCHES, self::RESULTS, self::ENTRIES, self::STANDING, self::REVISIONS, self::ITEMS, self::CARDS, self::DIVISIONS] as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return $this->db->field_exists('top_mark', 'univexam_moderations');
    }

    public function writeRow(string $table, array $data): int
    {
        $this->assertResultWritable($table);
        $this->db->insert($table, $data);

        return (int) $this->db->insert_id();
    }

    public function updateRow(string $table, int $id, array $data): void
    {
        $this->assertResultWritable($table);
        $this->db->where('id', $id)->update($table, $data);
    }

    private function assertResultWritable(string $table): void
    {
        if (!in_array($table, self::RESULT_WRITABLE, true)) {
            throw new InvalidArgumentException('Table not writable here: ' . $table);
        }
    }

    // ------------------------------------------------------------- batches

    private function batchSelect(): void
    {
        $this->db->select('b.*, s.code AS session_code, s.name AS session_name, s.exam_type, s.academy_year_id, s.term, s.recheck_window_days, p.code AS programme_code, p.name AS programme_name, p.org_unit_id')
            ->from(self::BATCHES . ' b')->join('univexam_sessions s', 's.id = b.session_id')->join('uni_programmes p', 'p.id = b.programme_id');
    }

    public function findBatch(int $branchId, int $id): ?array
    {
        $this->batchSelect();
        $row = $this->db->where('b.fk_branchID', $branchId)->where('b.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function batchForUpdate(int $branchId, int $id): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::BATCHES . ' WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchId])->row_array();

        return $row ?: null;
    }

    public function batchOf(int $sessionId, int $programmeId, int $semesterNo): ?array
    {
        $row = $this->db->where('session_id', $sessionId)->where('programme_id', $programmeId)->where('semester_no', $semesterNo)->get(self::BATCHES)->row_array();

        return $row ?: null;
    }

    /** Programme semesters of the session with forms, by form status, and their batch. */
    public function cohorts(int $sessionId, ?array $unitIds): array
    {
        $this->db->select("f.programme_id, f.semester_no, p.code AS programme_code, p.name AS programme_name, p.org_unit_id, COUNT(*) AS forms, SUM(f.status = 'approved') AS approved,
                b.id AS batch_id, b.status AS batch_status, b.students, b.passed, b.atkt, b.failed, b.withheld, b.absent, b.pass_pct, b.processed_at, b.published_at", false)
            ->from('univexam_forms f')->join('uni_programmes p', 'p.id = f.programme_id')
            ->join(self::BATCHES . ' b', 'b.session_id = f.session_id AND b.programme_id = f.programme_id AND b.semester_no = f.semester_no', 'left')
            ->where('f.session_id', $sessionId)->where('f.status !=', 'rejected');
        if ($unitIds !== null) {
            $unitIds === [] ? $this->db->where('1 = 0', null, false) : $this->db->where_in('p.org_unit_id', $unitIds);
        }

        return $this->db->group_by(['f.programme_id', 'f.semester_no', 'p.code', 'p.name', 'p.org_unit_id', 'b.id'])->order_by('p.code', 'ASC')->order_by('f.semester_no', 'ASC')->get()->result_array();
    }

    // -------------------------------------------------------- build inputs

    /** Approved forms of a programme semester with what grading needs. */
    public function batchForms(int $sessionId, int $programmeId, int $semesterNo, ?array $formIds = null): array
    {
        $this->db->select('f.id, f.fk_branchID, f.session_id, f.student_academic_id, f.semester_registration_id, f.programme_id, f.semester_no, f.seat_no, f.status,
                a.enrolment_no, a.entry_semester_no, a.scheme_id, sch.regulation_id, p.duration_semesters, p.org_unit_id, st.firstname, st.lastname', false)
            ->from('univexam_forms f')->join('uni_student_academic a', 'a.id = f.student_academic_id')->join('students st', 'st.id = a.student_id')
            ->join('uni_programmes p', 'p.id = f.programme_id')->join('uni_schemes sch', 'sch.id = a.scheme_id', 'left')
            ->where('f.session_id', $sessionId)->where('f.programme_id', $programmeId)->where('f.semester_no', $semesterNo)->where('f.status', 'approved');
        if ($formIds !== null) {
            $formIds === [] ? $this->db->where('1 = 0', null, false) : $this->db->where_in('f.id', $formIds);
        }

        return $this->db->order_by('f.seat_no', 'ASC')->order_by('f.id', 'ASC')->get()->result_array();
    }

    /** Course rows of the forms with the course and its registration. */
    public function resultFormCourses(array $formIds): array
    {
        if ($formIds === []) {
            return [];
        }

        return $this->db->select('fc.id, fc.form_id, fc.course_id, fc.course_registration_id, fc.kind, fc.eligible, c.code AS course_code, c.title AS course_title, c.is_credit_bearing,
                c.max_internal, c.max_external, cr.kind AS cr_kind, cr.credits, r.semester_no AS cr_semester', false)
            ->from('univexam_form_courses fc')->join('uni_courses c', 'c.id = fc.course_id')
            ->join('uni_course_registrations cr', 'cr.id = fc.course_registration_id')->join('uni_semester_registrations r', 'r.id = cr.semester_registration_id')
            ->where_in('fc.form_id', $formIds)->order_by('fc.id', 'ASC')->get()->result_array();
    }

    /** Registered courses of the registrations without an external part (graded on internal marks only). */
    public function internalOnlyCourses(array $registrationIds): array
    {
        if ($registrationIds === []) {
            return [];
        }

        return $this->db->select('cr.id AS course_registration_id, cr.semester_registration_id, cr.course_id, cr.kind AS cr_kind, cr.credits, c.code AS course_code, c.title AS course_title,
                c.is_credit_bearing, c.max_internal, c.max_external, r.semester_no AS cr_semester', false)
            ->from('uni_course_registrations cr')->join('uni_courses c', 'c.id = cr.course_id')->join('uni_semester_registrations r', 'r.id = cr.semester_registration_id')
            ->where_in('cr.semester_registration_id', $registrationIds)->where('cr.status', 'registered')->where('c.max_external', 0)
            ->order_by('cr.id', 'ASC')->get()->result_array();
    }

    /** Earliest non-backlog semester each student registered each course in: "student:course" => semester. */
    public function firstSemesters(array $academicIds, array $courseIds): array
    {
        if ($academicIds === [] || $courseIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('r.student_academic_id, cr.course_id, MIN(r.semester_no) AS sem', false)->from('uni_course_registrations cr')
            ->join('uni_semester_registrations r', 'r.id = cr.semester_registration_id')
            ->where_in('r.student_academic_id', $academicIds)->where_in('cr.course_id', $courseIds)->where('cr.kind !=', 'backlog')
            ->where('cr.status', 'registered')->where('r.status !=', 'cancelled')->group_by(['r.student_academic_id', 'cr.course_id'])->get()->result_array() as $row) {
            $out[$row['student_academic_id'] . ':' . $row['course_id']] = (int) $row['sem'];
        }

        return $out;
    }

    /** Regulations with grade table and divisions, keyed by id. */
    public function regulationBundles(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->where_in('id', $ids)->get('uni_regulations')->result_array() as $row) {
            $out[(int) $row['id']] = ['regulation' => $row, 'grades' => [], 'divisions' => []];
        }
        foreach ($this->db->where_in('regulation_id', $ids)->order_by('min_pct', 'DESC')->get('uni_regulation_grades')->result_array() as $row) {
            $out[(int) $row['regulation_id']]['grades'][] = $row;
        }
        foreach ($this->db->where_in('regulation_id', $ids)->order_by('min_cgpa', 'DESC')->get(self::DIVISIONS)->result_array() as $row) {
            $out[(int) $row['regulation_id']]['divisions'][] = $row;
        }

        return $out;
    }

    // ------------------------------------------------------- result versions

    /** Published (current) versions of the students: "student:semester" => row. */
    public function currentResults(array $academicIds): array
    {
        if ($academicIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->where_in('student_academic_id', $academicIds)->where('status', 'published')->get(self::RESULTS)->result_array() as $row) {
            $out[$row['student_academic_id'] . ':' . $row['semester_no']] = $row;
        }

        return $out;
    }

    /** Course entries of the versions: result id => course id => entry. */
    public function entries(array $resultIds): array
    {
        if ($resultIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('rc.*, c.code AS course_code, c.title AS course_title')->from(self::ENTRIES . ' rc')->join('uni_courses c', 'c.id = rc.course_id')
            ->where_in('rc.result_id', $resultIds)->order_by('c.code', 'ASC')->get()->result_array() as $row) {
            $out[(int) $row['result_id']][(int) $row['course_id']] = $row;
        }

        return $out;
    }

    public function entriesByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->where_in('id', $ids)->get(self::ENTRIES)->result_array() as $row) {
            $out[(int) $row['id']] = $row;
        }

        return $out;
    }

    /** Semester standing: student id => semester => row. */
    public function standings(array $academicIds): array
    {
        if ($academicIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->where_in('student_academic_id', $academicIds)->get(self::STANDING)->result_array() as $row) {
            $out[(int) $row['student_academic_id']][(int) $row['semester_no']] = $row;
        }

        return $out;
    }

    public function deleteDrafts(int $batchId, ?array $formIds = null): void
    {
        $this->db->where('batch_id', $batchId)->where('status', 'draft');
        if ($formIds !== null) {
            $this->db->where_in('form_id', $formIds === [] ? [0] : $formIds);
        }
        $this->db->delete(self::RESULTS);
    }

    public function insertEntries(array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            $this->db->insert_batch(self::ENTRIES, $chunk);
        }
    }

    public function drafts(int $batchId, ?array $formIds = null): array
    {
        $this->db->where('batch_id', $batchId)->where('status', 'draft');
        if ($formIds !== null) {
            $this->db->where_in('form_id', $formIds === [] ? [0] : $formIds);
        }

        return $this->db->order_by('id', 'ASC')->get(self::RESULTS)->result_array();
    }

    /** Current version id of a student semester, locked until commit. */
    public function lockCurrent(int $academicId, int $semesterNo): ?int
    {
        $row = $this->db->query("SELECT id FROM univexam_results WHERE student_academic_id = ? AND semester_no = ? AND status = 'published' FOR UPDATE", [$academicId, $semesterNo])->row_array();

        return $row ? (int) $row['id'] : null;
    }

    public function maxVersion(int $academicId, int $semesterNo): int
    {
        $row = $this->db->select_max('version', 'v')->where('student_academic_id', $academicId)->where('semester_no', $semesterNo)->get(self::RESULTS)->row_array();

        return (int) ($row['v'] ?? 0);
    }

    public function saveStanding(array $row): void
    {
        $this->db->query(
            'INSERT INTO univexam_semester_standing (student_academic_id, semester_no, result_id, result, sgpa, credits_registered, credits_earned, credit_points, cleared, first_attempt)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE result_id = VALUES(result_id), result = VALUES(result), sgpa = VALUES(sgpa), credits_registered = VALUES(credits_registered),
                credits_earned = VALUES(credits_earned), credit_points = VALUES(credit_points), cleared = VALUES(cleared), first_attempt = VALUES(first_attempt)',
            [$row['student_academic_id'], $row['semester_no'], $row['result_id'], $row['result'], $row['sgpa'], $row['credits_registered'], $row['credits_earned'], $row['credit_points'], $row['cleared'], $row['first_attempt']]
        );
    }

    private function resultSelect(): void
    {
        $this->db->select('r.*, a.enrolment_no, a.student_id, st.firstname, st.lastname, st.image AS photo, f.seat_no, f.session_id, f.programme_id, p.code AS programme_code, p.name AS programme_name,
                p.org_unit_id, s.code AS session_code, s.name AS session_name, s.exam_type, b.status AS batch_status, b.semester_no AS batch_semester_no, d.name AS division_name', false)
            ->from(self::RESULTS . ' r')->join('univexam_forms f', 'f.id = r.form_id')->join('uni_student_academic a', 'a.id = r.student_academic_id')
            ->join('students st', 'st.id = a.student_id')->join('uni_programmes p', 'p.id = f.programme_id')->join('univexam_sessions s', 's.id = f.session_id')
            ->join(self::BATCHES . ' b', 'b.id = r.batch_id')->join(self::DIVISIONS . ' d', 'd.id = r.division_id', 'left');
    }

    public function findResult(int $branchId, int $id): ?array
    {
        $this->resultSelect();
        $row = $this->db->where('r.fk_branchID', $branchId)->where('r.id', $id)->get()->row_array();

        return $row ?: null;
    }

    /** Latest version per student and semester that the batch made (its register). */
    public function batchResults(int $batchId): array
    {
        $this->resultSelect();

        return $this->db->where('r.batch_id', $batchId)
            ->where('r.id = (SELECT MAX(r2.id) FROM univexam_results r2 WHERE r2.batch_id = r.batch_id AND r2.student_academic_id = r.student_academic_id AND r2.semester_no = r.semester_no)', null, false)
            ->order_by('f.seat_no', 'ASC')->order_by('r.semester_no', 'ASC')->get()->result_array();
    }

    /** Filters: session_id, programme_id, semester_no, student_academic_id, status, batch_id. */
    public function results(int $branchId, array $filters, ?array $unitIds, int $limit): array
    {
        $this->resultSelect();
        $this->db->where('r.fk_branchID', $branchId);
        foreach (['session_id' => 'f.session_id', 'programme_id' => 'f.programme_id', 'semester_no' => 'r.semester_no', 'student_academic_id' => 'r.student_academic_id',
            'status' => 'r.status', 'batch_id' => 'r.batch_id'] as $key => $column) {
            if (isset($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }
        if ($unitIds !== null) {
            $unitIds === [] ? $this->db->where('1 = 0', null, false) : $this->db->where_in('p.org_unit_id', $unitIds);
        }

        return $this->db->order_by('r.semester_no', 'ASC')->order_by('f.seat_no', 'ASC')->order_by('r.id', 'ASC')->limit($limit)->get()->result_array();
    }

    /** Form of each form course: form course id => form id. */
    public function formsOfFormCourses(array $formCourseIds): array
    {
        if ($formCourseIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->select('id, form_id')->where_in('id', $formCourseIds)->get('univexam_form_courses')->result_array() as $row) {
            $out[(int) $row['id']] = (int) $row['form_id'];
        }

        return $out;
    }

    /** The previous semester's current result of a student (U3 promotion check). */
    public function currentResultOf(int $academicId, int $semesterNo): ?array
    {
        $row = $this->db->where('student_academic_id', $academicId)->where('semester_no', $semesterNo)->where('status', 'published')->get(self::RESULTS)->row_array();

        return $row ?: null;
    }

    // ------------------------------------------------------------- revisions

    private function revisionSelect(): void
    {
        $this->db->select('rv.*, r.student_academic_id, r.semester_no, r.status AS result_status, a.enrolment_no, st.firstname, st.lastname, c.code AS course_code, p.org_unit_id, f.session_id')
            ->from(self::REVISIONS . ' rv')->join(self::RESULTS . ' r', 'r.id = rv.result_id')->join('univexam_form_courses fc', 'fc.id = rv.form_course_id')
            ->join('univexam_forms f', 'f.id = fc.form_id')->join('uni_programmes p', 'p.id = f.programme_id')->join('uni_courses c', 'c.id = fc.course_id')
            ->join('uni_student_academic a', 'a.id = r.student_academic_id')->join('students st', 'st.id = a.student_id');
    }

    public function revisions(int $branchId, array $filters): array
    {
        $this->revisionSelect();
        $this->db->where('rv.fk_branchID', $branchId);
        foreach (['status' => 'rv.status', 'session_id' => 'f.session_id', 'result_id' => 'rv.result_id', 'id' => 'rv.id'] as $key => $column) {
            if (isset($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }

        return $this->db->order_by('rv.id', 'DESC')->limit(1000)->get()->result_array();
    }

    public function findRevision(int $branchId, int $id): ?array
    {
        return $this->revisions($branchId, ['id' => $id])[0] ?? null;
    }

    public function revisionRow(int $branchId, int $id): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::REVISIONS . ' WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchId])->row_array();

        return $row ?: null;
    }

    public function openRevision(int $formCourseId): ?array
    {
        $row = $this->db->where('form_course_id', $formCourseId)->where_in('status', ['draft', 'in_approval'])->get(self::REVISIONS)->row_array();

        return $row ?: null;
    }

    public function internalMarkRow(int $componentId, int $courseRegId): ?array
    {
        $row = $this->db->select('m.*, co.max_marks, co.name AS component_name, sh.status AS sheet_status')->from('univexam_internal_marks m')
            ->join('univexam_internal_components co', 'co.id = m.component_id')->join('univexam_internal_sheets sh', 'sh.id = m.sheet_id')
            ->where('m.component_id', $componentId)->where('m.course_registration_id', $courseRegId)->get()->row_array();

        return $row ?: null;
    }

    // -------------------------------------------------------------- rechecks

    public function applications(int $branchId, array $filters, ?array $unitIds): array
    {
        $this->db->select('ap.*, f.session_id, f.seat_no, f.student_academic_id, a.enrolment_no, st.firstname, st.lastname, p.code AS programme_code, p.org_unit_id, s.code AS session_code')
            ->from(self::APPLICATIONS . ' ap')->join('univexam_forms f', 'f.id = ap.form_id')->join('uni_student_academic a', 'a.id = f.student_academic_id')
            ->join('students st', 'st.id = a.student_id')->join('uni_programmes p', 'p.id = f.programme_id')->join('univexam_sessions s', 's.id = f.session_id')
            ->where('ap.fk_branchID', $branchId);
        foreach (['session_id' => 'f.session_id', 'fee_status' => 'ap.fee_status', 'form_id' => 'ap.form_id', 'id' => 'ap.id'] as $key => $column) {
            if (isset($filters[$key])) {
                $this->db->where($column, $filters[$key]);
            }
        }
        if ($unitIds !== null) {
            $unitIds === [] ? $this->db->where('1 = 0', null, false) : $this->db->where_in('p.org_unit_id', $unitIds);
        }

        return $this->db->order_by('ap.id', 'DESC')->limit(1000)->get()->result_array();
    }

    public function findApplication(int $branchId, int $id): ?array
    {
        return $this->applications($branchId, ['id' => $id], null)[0] ?? null;
    }

    public function applicationForUpdate(int $branchId, int $id): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::APPLICATIONS . ' WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchId])->row_array();

        return $row ?: null;
    }

    private function itemSelect(): void
    {
        $this->db->select('i.*, ap.fk_branchID, ap.form_id, ap.fee_status, rc.result_id, rc.course_id, rc.form_course_id, rc.marks_id, c.code AS course_code, c.title AS course_title,
                bk.dummy_no, bk.paper_id, bk.final_marks AS book_marks, pa.max_marks, pa.session_id, r.status AS result_status, f.programme_id, p.org_unit_id', false)
            ->from(self::ITEMS . ' i')->join(self::APPLICATIONS . ' ap', 'ap.id = i.application_id')->join(self::ENTRIES . ' rc', 'rc.id = i.result_course_id')
            ->join(self::RESULTS . ' r', 'r.id = rc.result_id')->join('uni_courses c', 'c.id = rc.course_id')->join('univexam_answer_books bk', 'bk.id = i.answer_book_id')
            ->join('univexam_papers pa', 'pa.id = bk.paper_id')->join('univexam_forms f', 'f.id = ap.form_id')->join('uni_programmes p', 'p.id = f.programme_id');
    }

    public function items(array $applicationIds): array
    {
        if ($applicationIds === []) {
            return [];
        }
        $this->itemSelect();

        return $this->db->where_in('i.application_id', $applicationIds)->order_by('i.id', 'ASC')->get()->result_array();
    }

    public function findItem(int $branchId, int $id): ?array
    {
        $this->itemSelect();
        $row = $this->db->where('ap.fk_branchID', $branchId)->where('i.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function itemForUpdate(int $id): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::ITEMS . ' WHERE id = ? FOR UPDATE', [$id])->row_array();

        return $row ?: null;
    }

    /** A live re-totalling / revaluation of the answer book. */
    public function liveBookRecheck(int $bookId): ?array
    {
        $row = $this->db->where('answer_book_id', $bookId)->where_in('type', ['retotal', 'revaluation'])->where_in('status', ['pending', 'assigned', 'marked'])->get(self::ITEMS)->row_array();

        return $row ?: null;
    }

    public function liveItemOf(int $entryId, string $type): ?array
    {
        $row = $this->db->where('result_course_id', $entryId)->where('type', $type)->where('status !=', 'cancelled')->get(self::ITEMS)->row_array();

        return $row ?: null;
    }

    /** Published entry with its version, batch and form (recheck target). */
    public function entryForRecheck(int $branchId, int $entryId): ?array
    {
        $row = $this->db->select('rc.*, r.status AS result_status, r.form_id AS result_form_id, r.student_academic_id, b.published_at AS batch_published_at, fc.form_id AS attempt_form_id, c.code AS course_code')
            ->from(self::ENTRIES . ' rc')->join(self::RESULTS . ' r', 'r.id = rc.result_id')->join(self::BATCHES . ' b', 'b.id = r.batch_id')
            ->join('univexam_form_courses fc', 'fc.id = rc.form_course_id', 'left')->join('uni_courses c', 'c.id = rc.course_id')
            ->where('r.fk_branchID', $branchId)->where('rc.id', $entryId)->get()->row_array();

        return $row ?: null;
    }

    /** Publication time of the batch the form belongs to. */
    public function formBatch(int $formId): ?array
    {
        $row = $this->db->select('b.*')->from('univexam_forms f')
            ->join(self::BATCHES . ' b', 'b.session_id = f.session_id AND b.programme_id = f.programme_id AND b.semester_no = f.semester_no')
            ->where('f.id', $formId)->get()->row_array();

        return $row ?: null;
    }

    /** Theory answer book of a form course with its paper. */
    public function theoryBook(int $formCourseId): ?array
    {
        $row = $this->db->select('bk.*, pa.max_marks, pa.paper_type')->from('univexam_answer_books bk')->join('univexam_attendance at', 'at.id = bk.attendance_id')
            ->join('univexam_papers pa', 'pa.id = bk.paper_id')->where('at.form_course_id', $formCourseId)->where('pa.paper_type', 'theory')->get()->row_array();

        return $row ?: null;
    }

    public function recheckPayments(int $applicationId): array
    {
        return $this->db->where('application_id', $applicationId)->order_by('id', 'ASC')->get(self::RECHECK_PAYMENTS)->result_array();
    }

    public function recheckPaidPaise(int $applicationId): int
    {
        $row = $this->db->select('COALESCE(SUM(ROUND(amount * 100)), 0) AS p', false)->where('application_id', $applicationId)->where('status', 'active')->get(self::RECHECK_PAYMENTS)->row_array();

        return (int) ($row['p'] ?? 0);
    }

    /** Examiners who valued (or hold a round of) the answer book. */
    public function bookExaminers(int $bookId): array
    {
        return array_map(static fn ($r) => (int) $r['examiner_id'], $this->db->distinct()->select('ap.examiner_id')->from('univexam_valuations v')
            ->join('univexam_bundles bu', 'bu.id = v.bundle_id')->join('univexam_appointments ap', 'ap.id = bu.appointment_id')
            ->where('v.answer_book_id', $bookId)->get()->result_array());
    }

    /** Revaluations given to the staff member's evaluator appointments: dummy number and maximum only. */
    public function staffRevaluations(int $branchId, int $staffId): array
    {
        return $this->db->select('i.id, i.status, i.new_marks, i.entered_at, bk.dummy_no, pa.max_marks, c.code AS course_code, c.title AS course_title, s.name AS session_name')
            ->from(self::ITEMS . ' i')->join(self::APPLICATIONS . ' ap', 'ap.id = i.application_id')->join('univexam_appointments apt', 'apt.id = i.appointment_id')
            ->join('univexam_examiners e', 'e.id = apt.examiner_id')->join('univexam_answer_books bk', 'bk.id = i.answer_book_id')
            ->join('univexam_papers pa', 'pa.id = bk.paper_id')->join('uni_courses c', 'c.id = pa.course_id')->join('univexam_sessions s', 's.id = pa.session_id')
            ->where('ap.fk_branchID', $branchId)->where('e.staff_id', $staffId)->where('i.type', 'revaluation')->where_in('i.status', ['assigned', 'marked'])
            ->order_by('i.id', 'ASC')->limit(500)->get()->result_array();
    }

    // ----------------------------------------------------------- grade cards

    public function cardsOfResults(array $resultIds): array
    {
        if ($resultIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->where_in('result_id', $resultIds)->where('status', 'valid')->get(self::CARDS)->result_array() as $row) {
            $out[(int) $row['result_id']] = $row;
        }

        return $out;
    }

    public function findCard(int $branchId, int $id): ?array
    {
        $row = $this->db->select('g.*, p.org_unit_id')->from(self::CARDS . ' g')->join(self::RESULTS . ' r', 'r.id = g.result_id')
            ->join('univexam_forms f', 'f.id = r.form_id')->join('uni_programmes p', 'p.id = f.programme_id')
            ->where('g.fk_branchID', $branchId)->where('g.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function supersedeCards(int $resultId, string $now): void
    {
        $this->db->where('result_id', $resultId)->where('status', 'valid')->update(self::CARDS, ['status' => 'superseded', 'status_changed_at' => $now]);
    }

    public function cardByHash(string $hash): ?array
    {
        $row = $this->db->select('g.id, g.fk_branchID, g.result_id, g.serial_no, g.status, g.issued_at, r.student_academic_id, r.semester_no, r.sgpa, r.cgpa, r.result, r.version,
                a.enrolment_no, st.firstname, st.lastname, p.code AS programme_code, p.name AS programme_name, s.name AS session_name', false)
            ->from(self::CARDS . ' g')->join(self::RESULTS . ' r', 'r.id = g.result_id')->join('univexam_forms f', 'f.id = r.form_id')
            ->join('uni_student_academic a', 'a.id = r.student_academic_id')->join('students st', 'st.id = a.student_id')
            ->join('uni_programmes p', 'p.id = f.programme_id')->join('univexam_sessions s', 's.id = f.session_id')
            ->where('g.token_hash', $hash)->get()->row_array();

        return $row ?: null;
    }

    /** Serial of the valid card of the student semester's current version. */
    public function currentCardSerial(int $academicId, int $semesterNo): ?string
    {
        $row = $this->db->select('g.serial_no')->from(self::CARDS . ' g')->join(self::RESULTS . ' r', 'r.id = g.result_id')
            ->where('r.student_academic_id', $academicId)->where('r.semester_no', $semesterNo)->where('r.status', 'published')->where('g.status', 'valid')->get()->row_array();

        return $row ? (string) $row['serial_no'] : null;
    }

    public function cardSerialTaken(int $branchId, string $serial): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('serial_no', $serial)->count_all_results(self::CARDS) > 0;
    }
}
