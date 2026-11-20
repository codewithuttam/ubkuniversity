<?php

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Persistence for subject-wise (lecture-wise) student attendance.
 *
 * Own tables: subject_attendance_master (one row per lecture held),
 * subject_attendance_details (one row per student per lecture) and
 * subject_attendance_substitutes (substitute teacher per lecture and date),
 * created by database/subject_wise_attendance_migration.sql.
 * Reads (never writes): timetable_master / timetable_details, student_session,
 * students, subjects, classes, sections, staff, holidays,
 * student_subject_not_assigned.
 *
 * Every query is scoped by fk_branchID / created_by and the session id the
 * service passes in from the JWT.
 */
class SubjectAttendanceModel extends CI_Model
{
    public const TABLE_MASTER = 'subject_attendance_master';
    public const TABLE_DETAILS = 'subject_attendance_details';
    public const TABLE_SUBSTITUTES = 'subject_attendance_substitutes';

    private ?bool $available = null;
    private ?bool $hasNotAssignedTable = null;

    public function isAvailable(): bool
    {
        if ($this->available === null) {
            $this->available = $this->db->table_exists(self::TABLE_MASTER)
                && $this->db->table_exists(self::TABLE_DETAILS);
        }

        return $this->available;
    }

    // ------------------------------------------------------------------
    // Timetable (read-only)
    // ------------------------------------------------------------------

    /**
     * Teaching slots (no breaks, subject set) of the timetable for one weekday.
     *
     * @param array{teacher_id?:int,class_id?:int,section_id?:int,detail_id?:int,subject_id?:int} $filters
     * @return list<array<string,mixed>>
     */
    public function timetableSlots(string $dayName, array $filters = []): array
    {
        $this->db
            ->select('td.id AS timetable_detail_id, td.day_name, td.order_no, td.subject_id, td.teacher_id, td.room_no,
                td.time_from, td.time_to, tm.class_id, tm.section_id, tm.session_id AS timetable_session_id,
                c.class AS class_name, s.section AS section_name, sub.name AS subject_name, sub.code AS subject_code,
                TRIM(CONCAT(IFNULL(st.name, ""), " ", IFNULL(st.surname, ""))) AS teacher_name', false)
            ->from('timetable_details td')
            ->join('timetable_master tm', 'tm.id = td.timetable_master_id', 'inner')
            ->join('classes c', 'c.id = tm.class_id', 'left')
            ->join('sections s', 's.id = tm.section_id', 'left')
            ->join('subjects sub', 'sub.id = td.subject_id', 'left')
            ->join('staff st', 'st.id = td.teacher_id', 'left')
            ->where('td.day_name', $dayName)
            ->where('td.is_break', 0)
            ->where('td.subject_id IS NOT NULL', null, false)
            ->where('td.subject_id >', 0);

        if (!empty($filters['teacher_id'])) {
            $this->db->where('td.teacher_id', (int) $filters['teacher_id']);
        }
        if (!empty($filters['class_id'])) {
            $this->db->where('tm.class_id', (int) $filters['class_id']);
        }
        if (!empty($filters['section_id'])) {
            $this->db->where('tm.section_id', (int) $filters['section_id']);
        }
        if (!empty($filters['subject_id'])) {
            $this->db->where('td.subject_id', (int) $filters['subject_id']);
        }
        if (!empty($filters['detail_id'])) {
            $this->db->where('td.id', (int) $filters['detail_id']);
        }

        $query = $this->db
            ->order_by('td.time_from', 'ASC')
            ->order_by('tm.class_id', 'ASC')
            ->order_by('tm.section_id', 'ASC')
            ->order_by('td.order_no', 'ASC')
            ->get();

        return $this->rows($query);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function timetableSlotById(int $detailId): ?array
    {
        $this->db
            ->select('td.id AS timetable_detail_id, td.day_name, td.order_no, td.subject_id, td.teacher_id, td.room_no,
                td.time_from, td.time_to, td.is_break, tm.class_id, tm.section_id,
                tm.session_id AS timetable_session_id,
                c.class AS class_name, s.section AS section_name, sub.name AS subject_name, sub.code AS subject_code,
                TRIM(CONCAT(IFNULL(st.name, ""), " ", IFNULL(st.surname, ""))) AS teacher_name', false)
            ->from('timetable_details td')
            ->join('timetable_master tm', 'tm.id = td.timetable_master_id', 'inner')
            ->join('classes c', 'c.id = tm.class_id', 'left')
            ->join('sections s', 's.id = tm.section_id', 'left')
            ->join('subjects sub', 'sub.id = td.subject_id', 'left')
            ->join('staff st', 'st.id = td.teacher_id', 'left')
            ->where('td.id', $detailId)
            ->limit(1);

        $row = $this->db->get();

        return $row ? ($row->row_array() ?: null) : null;
    }

    /**
     * Does this teacher have at least one timetable slot in the class/section
     * (optionally for one subject)?
     */
    public function teacherTeaches(int $teacherId, int $classId, int $sectionId, ?int $subjectId = null): bool
    {
        $this->db
            ->select('td.id')
            ->from('timetable_details td')
            ->join('timetable_master tm', 'tm.id = td.timetable_master_id', 'inner')
            ->where('td.teacher_id', $teacherId)
            ->where('tm.class_id', $classId)
            ->where('tm.section_id', $sectionId)
            ->where('td.is_break', 0);
        if ($subjectId !== null) {
            $this->db->where('td.subject_id', $subjectId);
        }
        $query = $this->db->limit(1)->get();

        return $query ? $query->num_rows() > 0 : false;
    }

    /**
     * Distinct subjects taught to a class/section according to the timetable.
     *
     * @return list<array{subject_id:int,subject_name:?string,subject_code:?string}>
     */
    public function timetableSubjects(int $classId, int $sectionId): array
    {
        $query = $this->db
            ->select('DISTINCT td.subject_id, sub.name AS subject_name, sub.code AS subject_code', false)
            ->from('timetable_details td')
            ->join('timetable_master tm', 'tm.id = td.timetable_master_id', 'inner')
            ->join('subjects sub', 'sub.id = td.subject_id', 'left')
            ->where('tm.class_id', $classId)
            ->where('tm.section_id', $sectionId)
            ->where('td.is_break', 0)
            ->where('td.subject_id >', 0)
            ->order_by('sub.name', 'ASC')
            ->get();

        return array_map(static function (array $row): array {
            $row['subject_id'] = (int) $row['subject_id'];

            return $row;
        }, $this->rows($query));
    }

    // ------------------------------------------------------------------
    // Students
    // ------------------------------------------------------------------

    /**
     * Students who must be marked in a lecture: active, admitted on or before
     * the date, in the class/section for the session, and not excluded from
     * the subject (student_subject_not_assigned, i.e. electives).
     *
     * @return list<array<string,mixed>>
     */
    public function roster(
        int $branchId,
        int $sessionId,
        int $classId,
        int $sectionId,
        int $subjectId,
        string $date
    ): array
    {
        $this->db
            ->select('ss.id AS student_session_id, s.id AS student_id, s.admission_no, s.roll_no,
                TRIM(CONCAT(IFNULL(s.firstname, ""), " ", IFNULL(s.lastname, ""))) AS full_name, s.image,
                s.device_token', false)
            ->from('student_session ss')
            ->join('students s', 's.id = ss.student_id', 'inner')
            ->where('ss.session_id', $sessionId)
            ->where('ss.class_id', $classId)
            ->where('ss.section_id', $sectionId)
            ->where('s.created_by', $branchId)
            ->where('s.is_active', 'yes')
            ->where('s.Profile_status', 'Completed')
            ->where(
                '(ss.current_status IS NULL OR ss.current_status <> ' . $this->db->escape('Leave') . ')',
                null,
                false
            )
            ->where('(s.admission_date IS NULL OR s.admission_date <= ' . $this->db->escape($date) . ')', null, false);

        if ($this->hasNotAssignedTable()) {
            $this->db->where(
                'NOT EXISTS (SELECT 1 FROM student_subject_not_assigned nsa WHERE nsa.fk_student_id = s.id'
                . ' AND nsa.subject_id = ' . (int) $subjectId
                . ' AND nsa.active_session_id = ' . (int) $sessionId . ')',
                null,
                false
            );
        }

        $query = $this->db
            ->group_by('ss.id')
            ->order_by('s.roll_no', 'ASC')
            ->order_by('s.firstname', 'ASC')
            ->get();

        return $this->rows($query);
    }

    /**
     * Every student of the class/section in the session (also inactive ones,
     * so reports still list students who left after being marked).
     *
     * @return list<array<string,mixed>>
     */
    public function classStudents(int $branchId, int $sessionId, int $classId, int $sectionId): array
    {
        $query = $this->db
            ->select('ss.id AS student_session_id, s.id AS student_id, s.admission_no, s.roll_no,
                TRIM(CONCAT(IFNULL(s.firstname, ""), " ", IFNULL(s.lastname, ""))) AS full_name, s.is_active', false)
            ->from('student_session ss')
            ->join('students s', 's.id = ss.student_id', 'inner')
            ->where('ss.session_id', $sessionId)
            ->where('ss.class_id', $classId)
            ->where('ss.section_id', $sectionId)
            ->where('s.created_by', $branchId)
            ->where('s.Profile_status', 'Completed')
            ->group_by('ss.id')
            ->order_by('s.roll_no', 'ASC')
            ->order_by('s.firstname', 'ASC')
            ->get();

        return $this->rows($query);
    }

    /**
     * The student's student_session row for the session (student app).
     *
     * @return array<string,mixed>|null
     */
    public function studentSession(int $branchId, int $sessionId, int $studentId): ?array
    {
        return $this->studentSessionWhere($branchId, $sessionId, 'ss.student_id', $studentId);
    }

    /**
     * A student_session row of the session by its id (admin / teacher report).
     *
     * @return array<string,mixed>|null
     */
    public function studentSessionById(int $branchId, int $sessionId, int $studentSessionId): ?array
    {
        return $this->studentSessionWhere($branchId, $sessionId, 'ss.id', $studentSessionId);
    }

    /**
     * @return array<string,mixed>|null
     */
    private function studentSessionWhere(int $branchId, int $sessionId, string $column, int $value): ?array
    {
        $query = $this->db
            ->select('ss.id AS student_session_id, ss.class_id, ss.section_id, s.id AS student_id,
                s.admission_no, s.roll_no,
                TRIM(CONCAT(IFNULL(s.firstname, ""), " ", IFNULL(s.lastname, ""))) AS full_name,
                c.class AS class_name, sec.section AS section_name', false)
            ->from('student_session ss')
            ->join('students s', 's.id = ss.student_id', 'inner')
            ->join('classes c', 'c.id = ss.class_id', 'left')
            ->join('sections sec', 'sec.id = ss.section_id', 'left')
            ->where($column, $value)
            ->where('ss.session_id', $sessionId)
            ->where('s.created_by', $branchId)
            ->order_by('ss.id', 'DESC')
            ->limit(1)
            ->get();

        return $query ? ($query->row_array() ?: null) : null;
    }

    /**
     * Subject ids a student does not take in the session (electives).
     *
     * @return list<int>
     */
    public function subjectsNotAssigned(int $studentId, int $sessionId): array
    {
        if (!$this->hasNotAssignedTable()) {
            return [];
        }
        $query = $this->db
            ->select('subject_id')
            ->from('student_subject_not_assigned')
            ->where('fk_student_id', $studentId)
            ->where('active_session_id', $sessionId)
            ->get();

        return array_map('intval', array_column($this->rows($query), 'subject_id'));
    }

    // ------------------------------------------------------------------
    // Holidays
    // ------------------------------------------------------------------

    /**
     * @return array{title:string,description:?string}|null
     */
    public function holidayOn(int $branchId, int $sessionId, string $date): ?array
    {
        $query = $this->db
            ->select('holiday_title, holiday_description')
            ->from('holidays')
            ->where('created_by', $branchId)
            ->where('session', $sessionId)
            ->where('start_date <=', $date)
            ->where('end_date >=', $date)
            ->limit(1)
            ->get();
        $row = $query ? $query->row_array() : null;

        return $row ? ['title' => (string) $row['holiday_title'], 'description' => $row['holiday_description']] : null;
    }

    // ------------------------------------------------------------------
    // Lectures (subject_attendance_master)
    // ------------------------------------------------------------------

    /**
     * @return array<string,mixed>|null
     */
    public function findLecture(
        int $branchId,
        int $sessionId,
        int $classId,
        int $sectionId,
        string $date,
        int $orderNo
    ): ?array
    {
        $query = $this->db
            ->from(self::TABLE_MASTER)
            ->where('fk_branchID', $branchId)
            ->where('session_id', $sessionId)
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->where('attendance_date', $date)
            ->where('order_no', $orderNo)
            ->limit(1)
            ->get();

        return $query ? ($query->row_array() ?: null) : null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function lectureById(int $branchId, int $lectureId): ?array
    {
        $rows = $this->lectures($branchId, null, ['id' => $lectureId], 0, 1);

        return $rows[0] ?? null;
    }

    /**
     * Marked lectures with class / subject / teacher names.
     *
     * @param array{
     *     id?:int, date?:string, from?:string, to?:string, class_id?:int, section_id?:int,
     *     subject_id?:int, teacher_id?:int, for_teacher?:int, lecture_type?:string
     * } $filters
     * @return list<array<string,mixed>>
     */
    public function lectures(int $branchId, ?int $sessionId, array $filters, int $offset = 0, int $limit = 0): array
    {
        $this->db
            ->select('m.*, c.class AS class_name, sec.section AS section_name, sub.name AS subject_name,
                sub.code AS subject_code,
                TRIM(CONCAT(IFNULL(st.name, ""), " ", IFNULL(st.surname, ""))) AS teacher_name', false)
            ->from(self::TABLE_MASTER . ' m')
            ->join('classes c', 'c.id = m.class_id', 'left')
            ->join('sections sec', 'sec.id = m.section_id', 'left')
            ->join('subjects sub', 'sub.id = m.subject_id', 'left')
            ->join('staff st', 'st.id = m.teacher_id', 'left');
        $this->applyLectureFilters($branchId, $sessionId, $filters);
        $this->db
            ->order_by('m.attendance_date', 'DESC')
            ->order_by('m.time_from', 'ASC')
            ->order_by('m.class_id', 'ASC');
        if ($limit > 0) {
            $this->db->limit($limit, $offset);
        }

        return $this->rows($this->db->get());
    }

    /**
     * @param array<string,mixed> $filters same keys as lectures()
     */
    public function countLectures(int $branchId, ?int $sessionId, array $filters): int
    {
        $this->db->from(self::TABLE_MASTER . ' m');
        $this->applyLectureFilters($branchId, $sessionId, $filters);

        return (int) $this->db->count_all_results();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function insertLecture(array $data): int
    {
        $this->assertWrite($this->db->insert(self::TABLE_MASTER, $data), 'insert lecture');

        return (int) $this->db->insert_id();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function updateLecture(int $lectureId, array $data): void
    {
        $this->assertWrite($this->db->where('id', $lectureId)->update(self::TABLE_MASTER, $data), 'update lecture');
    }

    public function deleteLecture(int $lectureId): void
    {
        // Details first: works even where the FK was not created.
        $deleted = $this->db->where('master_id', $lectureId)->delete(self::TABLE_DETAILS);
        $this->assertWrite($deleted, 'delete lecture students');
        $this->assertWrite($this->db->where('id', $lectureId)->delete(self::TABLE_MASTER), 'delete lecture');
    }

    // ------------------------------------------------------------------
    // Student rows (subject_attendance_details)
    // ------------------------------------------------------------------

    /**
     * @return array<int,array<string,mixed>> keyed by student_session_id
     */
    public function lectureStatuses(int $lectureId): array
    {
        $query = $this->db
            ->select('id, student_session_id, student_id, status, remark')
            ->from(self::TABLE_DETAILS)
            ->where('master_id', $lectureId)
            ->get();

        $result = [];
        foreach ($this->rows($query) as $row) {
            $result[(int) $row['student_session_id']] = $row;
        }

        return $result;
    }

    /**
     * Students of a marked lecture with names (lecture detail screen).
     *
     * @return list<array<string,mixed>>
     */
    public function lectureStudents(int $lectureId): array
    {
        $query = $this->db
            ->select('d.student_session_id, d.student_id, d.status, d.remark, s.admission_no, s.roll_no,
                TRIM(CONCAT(IFNULL(s.firstname, ""), " ", IFNULL(s.lastname, ""))) AS full_name', false)
            ->from(self::TABLE_DETAILS . ' d')
            ->join('students s', 's.id = d.student_id', 'left')
            ->where('d.master_id', $lectureId)
            ->order_by('s.roll_no', 'ASC')
            ->order_by('s.firstname', 'ASC')
            ->get();

        return $this->rows($query);
    }

    /**
     * @param list<array<string,mixed>> $rows
     */
    public function insertStudentRows(array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            $this->assertWrite($this->db->insert_batch(self::TABLE_DETAILS, $chunk), 'insert attendance rows');
        }
    }

    /**
     * @param array<string,mixed> $data
     */
    public function updateStudentRow(int $detailId, array $data): void
    {
        $updated = $this->db->where('id', $detailId)->update(self::TABLE_DETAILS, $data);
        $this->assertWrite($updated, 'update attendance row');
    }

    /**
     * @param list<int> $detailIds
     */
    public function deleteStudentRows(array $detailIds): void
    {
        if ($detailIds === []) {
            return;
        }
        $deleted = $this->db->where_in('id', $detailIds)->delete(self::TABLE_DETAILS);
        $this->assertWrite($deleted, 'delete attendance rows');
    }

    // ------------------------------------------------------------------
    // Reports
    // ------------------------------------------------------------------

    /**
     * Lecture counts per student, subject and status.
     *
     * @param array{class_id?:int,section_id?:int,subject_id?:int,student_session_id?:int} $filters
     * @return list<array{student_session_id:int,subject_id:int,status:string,total:int}>
     */
    public function statusCounts(int $branchId, int $sessionId, string $from, string $to, array $filters): array
    {
        $this->db
            ->select('student_session_id, subject_id, status, COUNT(*) AS total', false)
            ->from(self::TABLE_DETAILS)
            ->where('fk_branchID', $branchId)
            ->where('session_id', $sessionId)
            ->where('attendance_date >=', $from)
            ->where('attendance_date <=', $to);
        foreach (['class_id', 'section_id', 'subject_id', 'student_session_id'] as $key) {
            if (!empty($filters[$key])) {
                $this->db->where($key, (int) $filters[$key]);
            }
        }
        $query = $this->db->group_by(['student_session_id', 'subject_id', 'status'])->get();

        return array_map(static function (array $row): array {
            return [
                'student_session_id' => (int) $row['student_session_id'],
                'subject_id'         => (int) $row['subject_id'],
                'status'             => (string) $row['status'],
                'total'              => (int) $row['total'],
            ];
        }, $this->rows($query));
    }

    /**
     * Student rows of many lectures (register / daily view).
     *
     * @param list<int> $lectureIds
     * @return list<array{master_id:int,student_session_id:int,status:string,remark:?string}>
     */
    public function statusesForLectures(array $lectureIds): array
    {
        if ($lectureIds === []) {
            return [];
        }
        $query = $this->db
            ->select('master_id, student_session_id, status, remark')
            ->from(self::TABLE_DETAILS)
            ->where_in('master_id', $lectureIds)
            ->get();

        return $this->rows($query);
    }

    /**
     * One student's lectures with status (student app / student report).
     *
     * @return list<array<string,mixed>>
     */
    public function studentLectures(
        int $branchId,
        int $studentSessionId,
        string $from,
        string $to,
        ?int $subjectId = null
    ): array
    {
        $this->db
            ->select('m.id AS lecture_id, m.lecture_type, m.attendance_date, m.day_name, m.order_no, m.time_from,
                m.time_to, m.subject_id,
                sub.name AS subject_name, m.topic, d.status, d.remark,
                TRIM(CONCAT(IFNULL(st.name, ""), " ", IFNULL(st.surname, ""))) AS teacher_name', false)
            ->from(self::TABLE_DETAILS . ' d')
            ->join(self::TABLE_MASTER . ' m', 'm.id = d.master_id', 'inner')
            ->join('subjects sub', 'sub.id = m.subject_id', 'left')
            ->join('staff st', 'st.id = m.teacher_id', 'left')
            ->where('d.fk_branchID', $branchId)
            ->where('d.student_session_id', $studentSessionId)
            ->where('d.attendance_date >=', $from)
            ->where('d.attendance_date <=', $to);
        if ($subjectId !== null) {
            $this->db->where('d.subject_id', $subjectId);
        }
        $query = $this->db
            ->order_by('m.attendance_date', 'DESC')
            ->order_by('m.time_from', 'ASC')
            ->get();

        return $this->rows($query);
    }

    /**
     * Status counts per student (students.id) and subject - exam report
     * cards (attendance_mode = 'lecture').
     *
     * @param list<int> $studentIds
     * @return list<array{student_id:int,subject_id:int,status:string,total:int}>
     */
    public function studentStatusCounts(
        int $branchId,
        int $sessionId,
        array $studentIds,
        string $from,
        string $to
    ): array
    {
        if ($studentIds === [] || !$this->isAvailable()) {
            return [];
        }
        $query = $this->db
            ->select('student_id, subject_id, status, COUNT(*) AS total', false)
            ->from(self::TABLE_DETAILS)
            ->where('fk_branchID', $branchId)
            ->where('session_id', $sessionId)
            ->where_in('student_id', $studentIds)
            ->where('attendance_date >=', $from)
            ->where('attendance_date <=', $to)
            ->group_by(['student_id', 'subject_id', 'status'])
            ->get();

        return array_map(static function (array $row): array {
            return [
                'student_id' => (int) $row['student_id'],
                'subject_id' => (int) $row['subject_id'],
                'status'     => (string) $row['status'],
                'total'      => (int) $row['total'],
            ];
        }, $this->rows($query));
    }

    /**
     * @param list<int> $subjectIds
     * @return array<int,string> subject id => name
     */
    public function subjectNames(array $subjectIds): array
    {
        if ($subjectIds === []) {
            return [];
        }
        $query = $this->db->select('id, name')->from('subjects')->where_in('id', $subjectIds)->get();
        $names = [];
        foreach ($this->rows($query) as $row) {
            $names[(int) $row['id']] = (string) $row['name'];
        }

        return $names;
    }

    // ------------------------------------------------------------------
    // Extra lectures
    // ------------------------------------------------------------------

    /**
     * Extra lectures use order_no 1001, 1002, ... per class/section/date so
     * they never clash with timetable periods in the unique key.
     */
    public function nextExtraOrderNo(int $branchId, int $sessionId, int $classId, int $sectionId, string $date): int
    {
        $row = $this->db
            ->select('MAX(order_no) AS max_no', false)
            ->from(self::TABLE_MASTER)
            ->where('fk_branchID', $branchId)
            ->where('session_id', $sessionId)
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->where('attendance_date', $date)
            ->where('order_no >', 1000)
            ->get();
        $max = $row ? (int) ($row->row_array()['max_no'] ?? 0) : 0;

        return max(1001, $max + 1);
    }

    /**
     * Class, section and subject names for a lecture outside the timetable.
     *
     * @return array{class_name:?string,section_name:?string,subject_name:?string,subject_code:?string}|null
     *         null when the subject does not exist for the branch
     */
    public function lectureNames(int $branchId, int $classId, int $sectionId, int $subjectId): ?array
    {
        $subject = $this->db
            ->select('name, code')
            ->from('subjects')
            ->where('id', $subjectId)
            ->where('fk_branchID', $branchId)
            ->limit(1)
            ->get();
        $subjectRow = $subject ? $subject->row_array() : null;
        if (!$subjectRow) {
            return null;
        }
        $class = $this->db->select('class')->from('classes')->where('id', $classId)->limit(1)->get();
        $section = $this->db->select('section')->from('sections')->where('id', $sectionId)->limit(1)->get();

        return [
            'class_name'   => $class ? ($class->row_array()['class'] ?? null) : null,
            'section_name' => $section ? ($section->row_array()['section'] ?? null) : null,
            'subject_name' => $subjectRow['name'],
            'subject_code' => $subjectRow['code'],
        ];
    }

    /**
     * @return array{id:int,name:string,is_active:bool}|null
     */
    public function staffMember(int $branchId, int $staffId): ?array
    {
        $query = $this->db
            ->select('id, TRIM(CONCAT(IFNULL(name, ""), " ", IFNULL(surname, ""))) AS full_name, is_active', false)
            ->from('staff')
            ->where('id', $staffId)
            ->where('fk_branchID', $branchId)
            ->limit(1)
            ->get();
        $row = $query ? $query->row_array() : null;

        return $row ? [
            'id'        => (int) $row['id'],
            'name'      => (string) $row['full_name'],
            'is_active' => (string) $row['is_active'] === '1' || $row['is_active'] === 'yes',
        ] : null;
    }

    // ------------------------------------------------------------------
    // Substitutes (subject_attendance_substitutes)
    // ------------------------------------------------------------------

    public function substitutesAvailable(): bool
    {
        return $this->db->table_exists(self::TABLE_SUBSTITUTES);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findSubstitute(
        int $branchId,
        int $sessionId,
        int $classId,
        int $sectionId,
        string $date,
        int $orderNo
    ): ?array {
        $rows = $this->substitutes($branchId, $sessionId, [
            'class_id'   => $classId,
            'section_id' => $sectionId,
            'date'       => $date,
            'order_no'   => $orderNo,
        ]);

        return $rows[0] ?? null;
    }

    /**
     * Substitute assignments with names.
     *
     * @param array{
     *     id?:int, date?:string, from?:string, to?:string, class_id?:int, section_id?:int,
     *     order_no?:int, substitute_teacher_id?:int, either_teacher?:int
     * } $filters
     * @return list<array<string,mixed>>
     */
    public function substitutes(int $branchId, int $sessionId, array $filters): array
    {
        if (!$this->substitutesAvailable()) {
            return [];
        }
        $this->db
            ->select('sub.*, c.class AS class_name, sec.section AS section_name, sj.name AS subject_name,
                TRIM(CONCAT(IFNULL(ot.name, ""), " ", IFNULL(ot.surname, ""))) AS original_teacher_name,
                TRIM(CONCAT(IFNULL(st.name, ""), " ", IFNULL(st.surname, ""))) AS substitute_teacher_name', false)
            ->from(self::TABLE_SUBSTITUTES . ' sub')
            ->join('classes c', 'c.id = sub.class_id', 'left')
            ->join('sections sec', 'sec.id = sub.section_id', 'left')
            ->join('subjects sj', 'sj.id = sub.subject_id', 'left')
            ->join('staff ot', 'ot.id = sub.original_teacher_id', 'left')
            ->join('staff st', 'st.id = sub.substitute_teacher_id', 'left')
            ->where('sub.fk_branchID', $branchId)
            ->where('sub.session_id', $sessionId);
        $map = [
            'id'                    => 'sub.id',
            'date'                  => 'sub.attendance_date',
            'class_id'              => 'sub.class_id',
            'section_id'            => 'sub.section_id',
            'order_no'              => 'sub.order_no',
            'substitute_teacher_id' => 'sub.substitute_teacher_id',
        ];
        foreach ($map as $key => $column) {
            if (isset($filters[$key]) && $filters[$key] !== '') {
                $this->db->where($column, $filters[$key]);
            }
        }
        if (!empty($filters['from'])) {
            $this->db->where('sub.attendance_date >=', (string) $filters['from']);
        }
        if (!empty($filters['to'])) {
            $this->db->where('sub.attendance_date <=', (string) $filters['to']);
        }
        if (!empty($filters['either_teacher'])) {
            $teacherId = (int) $filters['either_teacher'];
            $this->db->group_start()
                ->where('sub.substitute_teacher_id', $teacherId)
                ->or_where('sub.original_teacher_id', $teacherId)
                ->group_end();
        }
        $query = $this->db
            ->order_by('sub.attendance_date', 'DESC')
            ->order_by('sub.time_from', 'ASC')
            ->get();

        return $this->rows($query);
    }

    /**
     * @param array<string,mixed> $data
     */
    public function insertSubstitute(array $data): int
    {
        $this->assertWrite($this->db->insert(self::TABLE_SUBSTITUTES, $data), 'insert substitute');

        return (int) $this->db->insert_id();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function updateSubstitute(int $id, array $data): void
    {
        $updated = $this->db->where('id', $id)->update(self::TABLE_SUBSTITUTES, $data);
        $this->assertWrite($updated, 'update substitute');
    }

    public function deleteSubstitute(int $id): void
    {
        $this->assertWrite($this->db->where('id', $id)->delete(self::TABLE_SUBSTITUTES), 'delete substitute');
    }

    // ------------------------------------------------------------------

    /**
     * @param array<string,mixed> $filters
     */
    private function applyLectureFilters(int $branchId, ?int $sessionId, array $filters): void
    {
        $this->db->where('m.fk_branchID', $branchId);
        if ($sessionId !== null) {
            $this->db->where('m.session_id', $sessionId);
        }
        if (!empty($filters['id'])) {
            $this->db->where('m.id', (int) $filters['id']);
        }
        if (!empty($filters['date'])) {
            $this->db->where('m.attendance_date', (string) $filters['date']);
        }
        if (!empty($filters['from'])) {
            $this->db->where('m.attendance_date >=', (string) $filters['from']);
        }
        if (!empty($filters['to'])) {
            $this->db->where('m.attendance_date <=', (string) $filters['to']);
        }
        foreach (['class_id', 'section_id', 'subject_id', 'teacher_id'] as $key) {
            if (!empty($filters[$key])) {
                $this->db->where('m.' . $key, (int) $filters[$key]);
            }
        }
        if (!empty($filters['lecture_type'])) {
            $this->db->where('m.lecture_type', (string) $filters['lecture_type']);
        }
        // Teacher history: lectures they took, were substituted on, or marked.
        if (!empty($filters['for_teacher'])) {
            $teacherId = (int) $filters['for_teacher'];
            $this->db->group_start()
                ->where('m.teacher_id', $teacherId)
                ->or_where('m.substitute_for_teacher_id', $teacherId)
                ->or_group_start()
                    ->where('m.marked_by_type', 'teacher')
                    ->where('m.marked_by_id', $teacherId)
                ->group_end()
            ->group_end();
        }
    }

    private function hasNotAssignedTable(): bool
    {
        if ($this->hasNotAssignedTable === null) {
            $this->hasNotAssignedTable = $this->db->table_exists('student_subject_not_assigned');
        }

        return $this->hasNotAssignedTable;
    }

    /**
     * @param mixed $query
     * @return list<array<string,mixed>>
     */
    private function rows($query): array
    {
        if ($query === false) {
            $error = $this->db->error();
            throw new RuntimeException('Subject attendance query failed: ' . ($error['message'] ?? 'unknown error'));
        }

        return $query->result_array();
    }

    /**
     * @param mixed $result
     */
    private function assertWrite($result, string $what): void
    {
        if ($result === false) {
            $error = $this->db->error();
            throw new RuntimeException('Failed to ' . $what . ': ' . ($error['message'] ?? 'unknown error'));
        }
    }
}
