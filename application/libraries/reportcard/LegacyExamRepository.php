<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * The only class in the Report Card Exam Management module allowed to
 * touch old-Exam-module tables (exam_type, exam_name, exam_schedules,
 * exam_type_marks, class_subjects, student_session, classes, sections,
 * class_sections). Every other class in this module reaches these
 * tables only through here.
 *
 * This exists because the frozen Report Card Generation engine
 * (ReportCardDataService/ReportCardColumnSourceResolver) reads
 * exam_name, exam_schedules and exam_type_marks directly and cannot be
 * changed - a report card cannot be generated without a real
 * exam_name.id and matching exam_schedules rows. createLinkedExam()
 * and syncClassSubjectSchedules() are the "small compatibility fix"
 * that provisions exactly what that engine needs, nothing more: no old
 * Exam Module business logic (grading, marks entry, admit cards, ...)
 * is reused or reimplemented here.
 */
class LegacyExamRepository
{
    /** @var CI_Controller */
    private $ci;

    /** @var CI_DB_query_builder|CI_DB_driver|CI_DB_mysqli_driver */
    private $db;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->database();
        $this->db = $this->ci->db;
    }

    /**
     * Creates the exam_name row a report-card exam is linked to, plus a
     * branch-scoped "Report Card" exam_type if one does not already
     * exist. Called once, inside the same transaction as the owning
     * report_card_exams row.
     */
    public function createLinkedExam(
        int $branchId,
        int $sessionId,
        string $name,
        ?string $startDate,
        ?string $endDate
    ): int {
        $examTypeId = $this->resolveReportCardExamTypeId($branchId);

        $this->db->insert('exam_name', [
            'exam_type_id' => $examTypeId,
            'name' => $name,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'fk_branchID' => $branchId,
            'Isassessment' => 'No',
            'session_id' => $sessionId,
            'observation' => 'No'
        ]);

        return (int) $this->db->insert_id();
    }

    public function updateLinkedExam(int $examId, string $name, ?string $startDate, ?string $endDate): void
    {
        $this->db->update('exam_name', [
            'name' => $name,
            'start_date' => $startDate,
            'end_date' => $endDate
        ], ['id' => $examId]);
    }

    public function deleteLinkedExam(int $examId): void
    {
        $this->db->delete('exam_schedules', ['exam_id' => $examId]);
        $this->db->delete('exam_name', ['id' => $examId]);
    }

    /**
     * Ensures exactly one exam_schedules row exists per (examId, classId,
     * subjectId) so ReportCardDataService::resolveClassSubjects() finds
     * this subject for this class/exam. full_marks/passing_marks here are
     * cosmetic only (the generation engine never reads them - it only
     * uses the row's existence to enumerate subjects); they are filled
     * from the exam_marks-slot component when one is configured, purely
     * so the legacy schedule row is not meaningless if viewed elsewhere.
     */
    public function syncClassSubjectSchedules(
        int $examId,
        int $sessionId,
        int $classId,
        array $subjectIds,
        float $defaultFullMarks,
        float $defaultPassingMarks,
        ?string $examDate
    ): void {
        $existing = $this->db
            ->select('id, subjects_id')
            ->from('exam_schedules')
            ->where('exam_id', $examId)
            ->where('classes_id', $classId)
            ->get()
            ->result_array();

        $existingBySubject = [];
        foreach ($existing as $row) {
            $existingBySubject[(int) $row['subjects_id']] = (int) $row['id'];
        }

        $date = $examDate ?? date('Y-m-d');

        foreach ($subjectIds as $subjectId) {
            $subjectId = (int) $subjectId;
            $row = [
                'session_id' => $sessionId,
                'exam_id' => $examId,
                'classes_id' => $classId,
                'subjects_id' => $subjectId,
                'date_of_exam' => $date,
                'start_to' => '00:00:00',
                'end_from' => '00:00:00',
                'room_no' => '',
                'full_marks' => $defaultFullMarks,
                'passing_marks' => $defaultPassingMarks,
                'is_active' => 'yes'
            ];

            if (isset($existingBySubject[$subjectId])) {
                $this->db->update('exam_schedules', $row, ['id' => $existingBySubject[$subjectId]]);
                unset($existingBySubject[$subjectId]);
                continue;
            }

            $this->db->insert('exam_schedules', $row);
        }

        // Any schedule row left in $existingBySubject belongs to a subject
        // that is no longer applicable for this class - remove it so
        // resolveClassSubjects() stops reporting it.
        if ($existingBySubject !== []) {
            $this->db->where_in('id', array_values($existingBySubject));
            $this->db->delete('exam_schedules');
        }
    }

    /**
     * @return array<int,array{id:int,name:string,subject_type:string}> subjects assignable to this class (class_subjects), the
     *         source of truth for "what subjects can this class have" - independent of any exam.
     */
    public function classSubjects(int $branchId, int $classId): array
    {
        $rows = $this->db
            ->select('subjects.id, subjects.name, subjects.subject_type')
            ->from('class_subjects')
            ->join('subjects', 'subjects.id = class_subjects.subject_id')
            ->where('class_subjects.branchID', $branchId)
            ->where('class_subjects.class_id', $classId)
            ->order_by('subjects.name', 'ASC')
            ->get()
            ->result_array();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'subject_type' => (string) ($row['subject_type'] ?? '')
        ], $rows);
    }

    /**
     * @return array<int,int> active student ids enrolled in this class/session - mirrors
     *         ReportCardGenerate::resolveRoster()'s query, not calling it directly.
     */
    public function activeStudentIds(int $branchId, int $classId, int $sessionId): array
    {
        $query = $this->db
            ->select('student_session.student_id')
            ->distinct()
            ->from('student_session')
            ->join('classes', 'classes.id = student_session.class_id')
            ->where('student_session.class_id', $classId)
            ->where('classes.fk_branchID', $branchId)
            ->where('student_session.current_status', 'Active');

        if ($sessionId > 0) {
            $query->where('student_session.session_id', $sessionId);
        }

        $rows = $query->get()->result_array();

        return array_map(static fn (array $row): int => (int) $row['student_id'], $rows);
    }

    /**
     * True when exam_type_marks already has a non-blank value for this
     * student/subject/raw_field under this exam.
     */
    public function hasMarks(int $examId, int $studentId, int $subjectId, string $rawField): bool
    {
        $row = $this->db
            ->select($rawField)
            ->from('exam_type_marks')
            ->where('fk_exam_id', $examId)
            ->where('student_id', $studentId)
            ->where('subject_id', $subjectId)
            ->limit(1)
            ->get()
            ->row_array();

        if ($row === null) {
            return false;
        }

        $value = $row[$rawField] ?? null;

        return $value !== null && $value !== '';
    }

    /**
     * Active roster for one class (optionally scoped to one section) -
     * the source of truth for "which students does the marks-entry grid
     * show", independent of activeStudentIds()'s narrower (class-only,
     * no Profile_status/is_active filter) query used by readiness.
     * Mirrors the active-student filters StudentModel already uses
     * elsewhere (students.Profile_status = 'Completed', students.is_active
     * = 'yes', student_session.current_status = 'Active').
     *
     * @return array<int,array{id:int,name:string,roll_no:string,admission_no:string,section_id:int}>
     */
    public function classSectionRoster(int $branchId, int $classId, int $sectionId, int $sessionId): array
    {
        $query = $this->db
            ->select(
                'students.id, students.roll_no, students.admission_no, '
                . "CONCAT(students.firstname, ' ', students.lastname) as name, "
                . 'student_session.section_id'
            )
            ->from('students')
            ->join('student_session', 'student_session.student_id = students.id')
            ->where('students.created_by', $branchId)
            ->where('students.Profile_status', 'Completed')
            ->where('students.is_active', 'yes')
            ->where('student_session.class_id', $classId)
            ->where('student_session.current_status', 'Active');

        if ($sectionId > 0) {
            $query->where('student_session.section_id', $sectionId);
        }

        if ($sessionId > 0) {
            $query->where('student_session.session_id', $sessionId);
        }

        $rows = $query->order_by('students.roll_no', 'ASC')->order_by('students.firstname', 'ASC')->get()->result_array();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => trim((string) $row['name']),
            'roll_no' => (string) ($row['roll_no'] ?? ''),
            'admission_no' => (string) ($row['admission_no'] ?? ''),
            'section_id' => (int) $row['section_id']
        ], $rows);
    }

    /**
     * True when this student is an active member of this class (and, when
     * given, this exact section) - the guard against posting marks for a
     * student who does not belong to the selected class/section.
     */
    public function studentInClassSection(int $branchId, int $studentId, int $classId, int $sectionId, int $sessionId): bool
    {
        $query = $this->db
            ->from('students')
            ->join('student_session', 'student_session.student_id = students.id')
            ->where('students.id', $studentId)
            ->where('students.created_by', $branchId)
            ->where('students.Profile_status', 'Completed')
            ->where('students.is_active', 'yes')
            ->where('student_session.class_id', $classId)
            ->where('student_session.current_status', 'Active');

        if ($sectionId > 0) {
            $query->where('student_session.section_id', $sectionId);
        }

        if ($sessionId > 0) {
            $query->where('student_session.session_id', $sessionId);
        }

        return $query->get()->num_rows() > 0;
    }

    /**
     * The exam_schedules.id syncClassSubjectSchedules() maintains for this
     * (exam, class, subject) - needed only to populate exam_type_marks's
     * exam_schedule_id column the same way legacy marks-entry code
     * (ExamModel::addmark()/addexamMarks()) already does. Returns null
     * when subjects for this class have not been saved yet (report card
     * exam configuration incomplete), which the caller treats as
     * "cannot save marks yet".
     */
    public function examScheduleId(int $legacyExamId, int $classId, int $subjectId): ?int
    {
        $row = $this->db
            ->select('id')
            ->from('exam_schedules')
            ->where('exam_id', $legacyExamId)
            ->where('classes_id', $classId)
            ->where('subjects_id', $subjectId)
            ->limit(1)
            ->get()
            ->row_array();

        return $row !== null ? (int) $row['id'] : null;
    }

    /**
     * Batch-reads every raw_field for a set of students in one query
     * (avoids one exam_type_marks lookup per student) - the "existing
     * marks" half of the marks-entry structure response.
     *
     * @param array<int,int> $studentIds
     * @return array<int,array<string,mixed>> student_id => exam_type_marks row (id + the six raw fields)
     */
    public function fetchMarksForStudents(int $legacyExamId, int $subjectId, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $rows = $this->db
            ->select('id, student_id, exam_marks, practical_marks, PeriodicTest, Assessment, Enrichment, Portfolio')
            ->from('exam_type_marks')
            ->where('fk_exam_id', $legacyExamId)
            ->where('subject_id', $subjectId)
            ->where_in('student_id', array_map('intval', $studentIds))
            ->get()
            ->result_array();

        $byStudent = [];
        foreach ($rows as $row) {
            $byStudent[(int) $row['student_id']] = $row;
        }

        return $byStudent;
    }

    /**
     * Upserts one exam_type_marks row per student, each row carrying
     * every raw_field being saved for that student in this call (a
     * subject can have several components, e.g. Theory + Practical +
     * Assignment, all of which live as columns on the SAME row) - two
     * batch queries total (one select to find existing ids, one
     * update_batch/insert_batch pair) instead of one query per
     * student/component, so a 181-student x 4-component save stays a
     * handful of queries.
     *
     * Every row in $rawValuesByStudent must carry the SAME set of
     * raw_field keys (the caller merges in prior values for any
     * raw_field not touched by this save) - CI's update_batch() derives
     * its column list from the batch's first row, so a partial/uneven
     * key set across rows would silently drop columns for some students.
     *
     * @param array<int,array<string,float|null>> $rawValuesByStudent student_id => [raw_field => value|null]
     * @return int number of students saved
     */
    public function bulkUpsertMarks(
        int $branchId,
        int $legacyExamId,
        ?int $examScheduleId,
        int $subjectId,
        array $rawValuesByStudent
    ): int {
        if ($rawValuesByStudent === []) {
            return 0;
        }

        $studentIds = array_map('intval', array_keys($rawValuesByStudent));

        $existing = $this->db
            ->select('id, student_id')
            ->from('exam_type_marks')
            ->where('fk_exam_id', $legacyExamId)
            ->where('subject_id', $subjectId)
            ->where_in('student_id', $studentIds)
            ->get()
            ->result_array();

        $existingIdByStudent = [];
        foreach ($existing as $row) {
            $existingIdByStudent[(int) $row['student_id']] = (int) $row['id'];
        }

        $updateBatch = [];
        $insertBatch = [];

        foreach ($rawValuesByStudent as $studentId => $rawValues) {
            $row = $rawValues;

            if (isset($existingIdByStudent[$studentId])) {
                $row['id'] = $existingIdByStudent[$studentId];
                $updateBatch[] = $row;
                continue;
            }

            $row['fk_exam_id'] = $legacyExamId;
            $row['fk_branchID'] = $branchId;
            $row['student_id'] = $studentId;
            $row['subject_id'] = $subjectId;
            $row['exam_schedule_id'] = $examScheduleId;
            $insertBatch[] = $row;
        }

        if ($updateBatch !== []) {
            $this->db->update_batch('exam_type_marks', $updateBatch, 'id');
        }

        if ($insertBatch !== []) {
            $this->db->insert_batch('exam_type_marks', $insertBatch);
        }

        return count($updateBatch) + count($insertBatch);
    }

    /**
     * @return array<int,array{id:int,class:string}>
     */
    public function classesForBranch(int $branchId): array
    {
        $rows = $this->db
            ->select('id, class')
            ->from('classes')
            ->where('fk_branchID', $branchId)
            ->order_by('class', 'ASC')
            ->get()
            ->result_array();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'class' => (string) $row['class']
        ], $rows);
    }

    /**
     * @param array<int,int> $classIds
     * @return array<int,array{id:int,class:string}> only the ids that still exist for
     *         this branch - a deleted/cross-branch id is silently omitted, not an error.
     */
    public function classesByIds(int $branchId, array $classIds): array
    {
        if ($classIds === []) {
            return [];
        }

        $rows = $this->db
            ->select('id, class')
            ->from('classes')
            ->where('fk_branchID', $branchId)
            ->where_in('id', array_map('intval', $classIds))
            ->get()
            ->result_array();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'class' => (string) $row['class']
        ], $rows);
    }

    public function classBelongsToBranch(int $branchId, int $classId): bool
    {
        return $this->db
            ->from('classes')
            ->where('id', $classId)
            ->where('fk_branchID', $branchId)
            ->get()
            ->num_rows() > 0;
    }

    public function sessionBelongsToBranch(int $branchId, int $sessionId): bool
    {
        return $this->db
            ->from('academy_years')
            ->where('id', $sessionId)
            ->where('fk_branchId', $branchId)
            ->get()
            ->num_rows() > 0;
    }

    private function resolveReportCardExamTypeId(int $branchId): int
    {
        $row = $this->db
            ->select('id')
            ->from('exam_type')
            ->where('fk_branchID', $branchId)
            ->where('type_name', 'Report Card')
            ->limit(1)
            ->get()
            ->row_array();

        if ($row !== null) {
            return (int) $row['id'];
        }

        $this->db->insert('exam_type', [
            'fk_branchID' => $branchId,
            'type_name' => 'Report Card',
            'remark' => 'Auto-created by the Report Card Exam Management module.'
        ]);

        return (int) $this->db->insert_id();
    }
}
