<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Tenant-DB access for university attendance (module U4: per course
 * registration percentages, condonations, freezes and snapshots; tenant
 * migration 20261206_008). Counts are read from the existing lecture
 * attendance (subject_attendance_details) and daily attendance
 * (student_attendences); neither is written. Every query is limited to the
 * caller's branch; child rows are reached through a parent that was.
 */
class UniversityAttendanceModel extends CI_Model
{
    private const SEM_REG = 'uni_semester_registrations';
    private const COURSE_REG = 'uni_course_registrations';
    private const CONDONATIONS = 'uni_attendance_condonations';
    private const FREEZES = 'uni_attendance_freezes';
    private const SUMMARIES = 'uni_attendance_summaries';
    private const PROGRAMMES = 'uni_programmes';

    public function isAvailable(): bool
    {
        foreach ([self::CONDONATIONS, self::FREEZES, self::SUMMARIES, 'uni_term_calendars', self::SEM_REG, 'uni_workflow_instances'] as $table) {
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
                throw new RuntimeException('Database error while saving attendance.');
            }
            $this->db->trans_commit();

            return $result;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
    }

    public function academyYear(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, name, start_date, end_date')->where('id', $id)->where('fk_branchID', $branchId)->get('academy_years')->row_array();

        return $row ?: null;
    }

    public function programme(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, code, name, org_unit_id, duration_semesters')->where('id', $id)->where('fk_branchID', $branchId)->get(self::PROGRAMMES)->row_array();

        return $row ?: null;
    }

    /** @param list<int>|null $unitIds null = every unit (administrator) */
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

    // -------------------------------------------------------- registrations

    /**
     * Open / completed semester registrations with what attendance needs:
     * student, placement, academic year dates and the regulation's limits.
     * Filters: id, ids, student_academic_id, academy_year_id, term,
     * programme_id, semester_no, class_id, section_id.
     */
    public function registrations(int $branchId, array $filters, ?array $unitIds, int $limit): array
    {
        $this->db->select("r.id, r.student_academic_id, r.academy_year_id, r.term, r.semester_no, r.class_id, r.section_id, r.student_session_id, r.status,
                a.student_id, a.enrolment_no, a.programme_id, st.firstname, st.lastname, p.code AS programme_code, p.org_unit_id,
                y.name AS academy_year_name, y.start_date AS year_start, y.end_date AS year_end, c.class AS class_name, sec.section AS section_name,
                g.min_attendance_pct, g.condonation_attendance_pct", false)
            ->from(self::SEM_REG . ' r')
            ->join('uni_student_academic a', 'a.id = r.student_academic_id')
            ->join('students st', 'st.id = a.student_id')
            ->join(self::PROGRAMMES . ' p', 'p.id = a.programme_id')
            ->join('uni_schemes s', 's.id = a.scheme_id')
            ->join('uni_regulations g', 'g.id = s.regulation_id')
            ->join('academy_years y', 'y.id = r.academy_year_id')
            ->join('classes c', 'c.id = r.class_id', 'left')
            ->join('sections sec', 'sec.id = r.section_id', 'left')
            ->where('r.fk_branchID', $branchId)->where('r.status !=', 'cancelled');
        foreach (['id', 'student_academic_id', 'academy_year_id', 'term', 'semester_no', 'class_id', 'section_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('r.' . $key, $filters[$key]);
            }
        }
        if (isset($filters['ids'])) {
            $this->db->where_in('r.id', $filters['ids']);
        }
        if (isset($filters['programme_id'])) {
            $this->db->where('a.programme_id', $filters['programme_id']);
        }
        $this->unitFilter($unitIds);

        return $this->db->order_by('p.code', 'ASC')->order_by('r.semester_no', 'ASC')->order_by('a.enrolment_no', 'ASC')->order_by('r.id', 'ASC')
            ->limit($limit)->get()->result_array();
    }

    /** Registered (not dropped) courses of the registrations, with their legacy subject. */
    public function courses(array $registrationIds, ?int $courseId = null): array
    {
        if ($registrationIds === []) {
            return [];
        }
        $this->db->select('cr.id, cr.semester_registration_id, cr.course_id, cr.kind, c.code AS course_code, c.title AS course_title, c.subject_id')
            ->from(self::COURSE_REG . ' cr')
            ->join('uni_courses c', 'c.id = cr.course_id')
            ->where_in('cr.semester_registration_id', $registrationIds)->where('cr.status', 'registered');
        if ($courseId !== null) {
            $this->db->where('cr.course_id', $courseId);
        }

        return $this->db->order_by('cr.semester_registration_id', 'ASC')->order_by('cr.id', 'ASC')->get()->result_array();
    }

    /** Published calendars of a year + term, keyed by programme id (0 = university-wide). */
    public function publishedCalendars(int $branchId, int $yearId, string $term): array
    {
        $rows = $this->db->where('fk_branchID', $branchId)->where('academy_year_id', $yearId)->where('term', $term)->where('status', 'published')
            ->get('uni_term_calendars')->result_array();
        $out = [];
        foreach ($rows as $row) {
            $out[(int) ($row['programme_id'] ?? 0)] = $row;
        }

        return $out;
    }

    // ------------------------------------------------------------- counting

    public function hasLectureAttendance(): bool
    {
        return $this->db->table_exists('subject_attendance_details');
    }

    /**
     * Lecture marks per student, subject, class and status in a date range
     * (index idx_sad_student: student_id, session_id, attendance_date).
     *
     * @return list<array{student_id:int|string, subject_id:int|string, class_id:int|string, status:string, n:int|string}>
     */
    public function lectureCounts(int $branchId, int $yearId, array $studentIds, array $subjectIds, string $from, string $to): array
    {
        if ($studentIds === [] || $subjectIds === [] || !$this->hasLectureAttendance()) {
            return [];
        }

        return $this->db->select('student_id, subject_id, class_id, status, COUNT(*) AS n', false)
            ->from('subject_attendance_details')
            ->where('fk_branchID', $branchId)->where('session_id', $yearId)
            ->where_in('student_id', $studentIds)->where_in('subject_id', $subjectIds)
            ->where('attendance_date >=', $from)->where('attendance_date <=', $to)
            ->group_by(['student_id', 'subject_id', 'class_id', 'status'])->get()->result_array();
    }

    /**
     * Daily attendance in a date range, counted like the report cards
     * (ExamMgmtAttendanceModel): working days = distinct dates the class +
     * section had attendance taken, holidays left out; present = the
     * student's own marks, a half day 0.5, absent / holiday 0.
     *
     * @param list<array{id:int, student_session_id:?int, class_id:int, section_id:?int}> $regs
     * @return array<int, array{working:int, present_tenths:int}> registration id => totals
     */
    public function dailyTotals(int $branchId, array $regs, string $from, string $to): array
    {
        if ($regs === []) {
            return [];
        }
        [$holiday, $halfDay, $absent] = $this->dailyTypeIds();
        $classIds = array_values(array_unique(array_map(static fn ($r) => (int) $r['class_id'], $regs)));
        $this->db->select('sa.classs AS class_id, sa.sectons AS section_id, COUNT(DISTINCT sa.date) AS working', false)
            ->from('student_attendences sa')
            ->where('sa.fk_branchID', $branchId)->where_in('sa.classs', $classIds)
            ->where('sa.date >=', $from)->where('sa.date <=', $to);
        if ($holiday !== []) {
            $this->db->where_not_in('sa.attendence_type_id', $holiday);
        }
        $working = [];
        $byClass = [];
        foreach ($this->db->group_by(['sa.classs', 'sa.sectons'])->get()->result_array() as $row) {
            $working[(int) $row['class_id'] . ':' . (int) $row['section_id']] = (int) $row['working'];
            $byClass[(int) $row['class_id']] = max($byClass[(int) $row['class_id']] ?? 0, (int) $row['working']);
        }
        $sessionIds = array_values(array_filter(array_map(static fn ($r) => (int) ($r['student_session_id'] ?? 0), $regs)));
        $present = [];
        if ($sessionIds !== []) {
            $zero = array_merge($holiday, $absent);
            $expr = 'SUM(CASE'
                . ($zero !== [] ? ' WHEN sa.attendence_type_id IN (' . implode(',', $zero) . ') THEN 0' : '')
                . ($halfDay !== [] ? ' WHEN sa.attendence_type_id IN (' . implode(',', $halfDay) . ') THEN 5' : '')
                . ' WHEN sa.attendence_type_id IS NULL THEN 0 ELSE 10 END) AS present_tenths';
            $rows = $this->db->select('sa.student_session_id, ' . $expr, false)->from('student_attendences sa')
                ->where('sa.fk_branchID', $branchId)->where_in('sa.student_session_id', $sessionIds)
                ->where('sa.date >=', $from)->where('sa.date <=', $to)
                ->group_by('sa.student_session_id')->get()->result_array();
            foreach ($rows as $row) {
                $present[(int) $row['student_session_id']] = (int) $row['present_tenths'];
            }
        }
        $out = [];
        foreach ($regs as $reg) {
            $key = (int) $reg['class_id'] . ':' . (int) ($reg['section_id'] ?? 0);
            $out[(int) $reg['id']] = [
                'working' => $reg['section_id'] === null ? ($byClass[(int) $reg['class_id']] ?? 0) : ($working[$key] ?? 0),
                'present_tenths' => $present[(int) ($reg['student_session_id'] ?? 0)] ?? 0,
            ];
        }

        return $out;
    }

    /** @return array{0: list<int>, 1: list<int>, 2: list<int>} holiday, half-day and absent type ids (by short_type) */
    private function dailyTypeIds(): array
    {
        $byShort = ['H' => [], 'HD' => [], 'A' => []];
        foreach ($this->db->select('id, short_type')->get('attendence_type')->result_array() as $row) {
            $short = strtoupper(trim((string) $row['short_type']));
            if (isset($byShort[$short])) {
                $byShort[$short][] = (int) $row['id'];
            }
        }

        return [$byShort['H'], $byShort['HD'], $byShort['A']];
    }

    // ---------------------------------------------------------- condonations

    public function condonations(int $branchId, array $filters, ?array $unitIds): array
    {
        $this->db->select('x.*, r.academy_year_id, r.term, r.semester_no, r.student_academic_id, a.enrolment_no, a.programme_id, st.firstname, st.lastname,
                p.code AS programme_code, p.org_unit_id, c.code AS course_code, c.title AS course_title, y.name AS academy_year_name', false)
            ->from(self::CONDONATIONS . ' x')
            ->join(self::SEM_REG . ' r', 'r.id = x.semester_registration_id')
            ->join('uni_student_academic a', 'a.id = r.student_academic_id')
            ->join('students st', 'st.id = a.student_id')
            ->join(self::PROGRAMMES . ' p', 'p.id = a.programme_id')
            ->join('academy_years y', 'y.id = r.academy_year_id')
            ->join(self::COURSE_REG . ' cr', 'cr.id = x.course_registration_id', 'left')
            ->join('uni_courses c', 'c.id = cr.course_id', 'left')
            ->where('x.fk_branchID', $branchId);
        foreach (['id', 'semester_registration_id', 'status'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('x.' . $key, $filters[$key]);
            }
        }
        foreach (['academy_year_id', 'term', 'student_academic_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('r.' . $key, $filters[$key]);
            }
        }
        if (isset($filters['programme_id'])) {
            $this->db->where('a.programme_id', $filters['programme_id']);
        }
        $this->unitFilter($unitIds);

        return $this->db->order_by('x.id', 'DESC')->limit(1000)->get()->result_array();
    }

    /** Requests of a registration that are not rejected (draft, in approval, approved). */
    public function liveCondonations(int $registrationId): array
    {
        return $this->db->where('semester_registration_id', $registrationId)->where('status !=', 'rejected')->get(self::CONDONATIONS)->result_array();
    }

    /** Approved condonations of the registrations. */
    public function approvedCondonations(array $registrationIds): array
    {
        if ($registrationIds === []) {
            return [];
        }

        return $this->db->select('id, semester_registration_id, course_registration_id')->where_in('semester_registration_id', $registrationIds)
            ->where('status', 'approved')->order_by('id', 'ASC')->get(self::CONDONATIONS)->result_array();
    }

    public function insertCondonation(array $data): int
    {
        $this->db->insert(self::CONDONATIONS, $data);

        return (int) $this->db->insert_id();
    }

    public function updateCondonation(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::CONDONATIONS, $data);
    }

    public function setCondonationStatus(int $branchId, int $id, array $data): void
    {
        $this->db->where('id', $id)->where('fk_branchID', $branchId)->update(self::CONDONATIONS, $data);
    }

    public function deleteCondonation(int $id): void
    {
        $this->db->where('id', $id)->delete(self::CONDONATIONS);
    }

    /**
     * An approved condonation also changes a frozen snapshot: short courses
     * it covers that are at or above the floor become condoned.
     */
    public function applyCondonationToFrozen(int $branchId, int $condonationId): void
    {
        $row = $this->db->where('id', $condonationId)->where('fk_branchID', $branchId)->get(self::CONDONATIONS)->row_array();
        if (!$row) {
            return;
        }
        $sql = 'UPDATE ' . self::SUMMARIES . ' s JOIN ' . self::FREEZES . " f ON f.id = s.freeze_id
                SET s.result = 'condoned', s.condonation_id = ?
                WHERE f.status = 'frozen' AND s.semester_registration_id = ? AND s.result = 'shortage'
                  AND s.condonation_pct IS NOT NULL AND s.percent >= s.condonation_pct";
        $bind = [$condonationId, (int) $row['semester_registration_id']];
        if ($row['course_registration_id'] !== null) {
            $sql .= ' AND s.course_registration_id = ?';
            $bind[] = (int) $row['course_registration_id'];
        }
        $this->db->query($sql, $bind);
    }

    // --------------------------------------------------------------- freezes

    public function freezes(int $branchId, array $filters, ?array $unitIds): array
    {
        $this->db->select('f.*, p.code AS programme_code, p.name AS programme_name, p.org_unit_id, y.name AS academy_year_name')
            ->from(self::FREEZES . ' f')
            ->join(self::PROGRAMMES . ' p', 'p.id = f.programme_id')
            ->join('academy_years y', 'y.id = f.academy_year_id')
            ->where('f.fk_branchID', $branchId);
        foreach (['id', 'academy_year_id', 'term', 'programme_id', 'semester_no', 'status'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('f.' . $key, $filters[$key]);
            }
        }
        $this->unitFilter($unitIds);

        return $this->db->order_by('y.start_date', 'DESC')->order_by('f.term', 'DESC')->order_by('p.code', 'ASC')->order_by('f.semester_no', 'ASC')->limit(500)->get()->result_array();
    }

    public function lockFreezeOfCohort(int $programmeId, int $semesterNo, int $yearId, string $term): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::FREEZES . ' WHERE programme_id = ? AND semester_no = ? AND academy_year_id = ? AND term = ? FOR UPDATE', [$programmeId, $semesterNo, $yearId, $term])->row_array();

        return $row ?: null;
    }

    public function lockFreeze(int $branchId, int $id): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::FREEZES . ' WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchId])->row_array();

        return $row ?: null;
    }

    public function insertFreeze(array $data): int
    {
        $this->db->insert(self::FREEZES, $data);

        return (int) $this->db->insert_id();
    }

    public function updateFreeze(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::FREEZES, $data);
    }

    public function deleteSummaries(int $freezeId): void
    {
        $this->db->where('freeze_id', $freezeId)->delete(self::SUMMARIES);
    }

    public function insertSummaries(array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            $this->db->insert_batch(self::SUMMARIES, $chunk);
        }
    }

    public function summaries(int $freezeId): array
    {
        return $this->db->select('s.*, r.semester_no, r.class_id, r.section_id, a.enrolment_no, st.firstname, st.lastname, c.code AS course_code, c.title AS course_title, cr.kind', false)
            ->from(self::SUMMARIES . ' s')
            ->join(self::SEM_REG . ' r', 'r.id = s.semester_registration_id')
            ->join('uni_student_academic a', 'a.id = r.student_academic_id')
            ->join('students st', 'st.id = a.student_id')
            ->join(self::COURSE_REG . ' cr', 'cr.id = s.course_registration_id')
            ->join('uni_courses c', 'c.id = cr.course_id')
            ->where('s.freeze_id', $freezeId)
            ->order_by('a.enrolment_no', 'ASC')->order_by('c.code', 'ASC')->get()->result_array();
    }

    /** Frozen snapshot rows of the registrations (only freezes in status frozen). */
    public function frozenSummaries(array $registrationIds): array
    {
        if ($registrationIds === []) {
            return [];
        }

        return $this->db->select('s.*, f.cutoff_date, f.from_date, f.frozen_at')->from(self::SUMMARIES . ' s')
            ->join(self::FREEZES . ' f', 'f.id = s.freeze_id')
            ->where('f.status', 'frozen')->where_in('s.semester_registration_id', $registrationIds)->get()->result_array();
    }

    /**
     * True once an approved U5a exam form uses a row of this freeze;
     * reopening is then refused (E4-Q8). False before migration 009.
     */
    public function freezeUsedByExams(int $freezeId): bool
    {
        if (!$this->db->table_exists('univexam_form_courses')) {
            return false;
        }

        return $this->db->from('univexam_form_courses fc')
            ->join('univexam_forms f', 'f.id = fc.form_id')
            ->join(self::SUMMARIES . ' s', 's.id = fc.attendance_summary_id')
            ->where('s.freeze_id', $freezeId)->where('f.status', 'approved')
            ->count_all_results() > 0;
    }
}
