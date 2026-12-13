<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Read queries behind the student panel pages Hall Ticket, Transcript,
 * Events, Scholarships, Hostel and Canteen, plus the staff writes for
 * events, scholarship openings, mess menus and admit card holds (tenant
 * migration 20261212_031). Every query is scoped by branch, and student
 * queries by the student id from the token.
 */
class StudentPanelModel extends CI_Model
{
    /** @var array<string,bool> */
    private array $tableCache = [];

    public function hasTable(string $table): bool
    {
        if (!isset($this->tableCache[$table])) {
            $this->tableCache[$table] = $this->db->query('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1', [$table])->num_rows() > 0;
        }

        return $this->tableCache[$table];
    }

    // ------------------------------------------------------------------
    // Student
    // ------------------------------------------------------------------

    /**
     * The student with their class in the given session.
     *
     * @return array<string,mixed>|null
     */
    public function student(int $branchId, int $studentId, int $sessionId): ?array
    {
        $row = $this->db->select("s.id, TRIM(CONCAT(s.firstname, ' ', IFNULL(s.lastname, ''))) AS name, s.admission_no, s.roll_no, s.admission_date, s.dob, s.father_name, s.mother_name, s.image, s.address, ss.id AS student_session_id, ss.class_id, ss.section_id, c.class, sec.section", false)
            ->from('students s')
            ->join('student_session ss', 'ss.student_id = s.id AND ss.session_id = ' . (int) $sessionId, 'left')
            ->join('classes c', 'c.id = ss.class_id', 'left')
            ->join('sections sec', 'sec.id = ss.section_id', 'left')
            ->where('s.id', $studentId)->where('s.created_by', $branchId)
            ->limit(1)->get()->row_array();

        return $row ?: null;
    }

    // ------------------------------------------------------------------
    // Hall ticket
    // ------------------------------------------------------------------

    /**
     * @return array<string,mixed>|null
     */
    public function exam(int $branchId, int $examId): ?array
    {
        $row = $this->db->select('id, name, instruction, start_date, end_date, session_id, in_admit_card_subject')
            ->from('exam_name')->where('id', $examId)->where('fk_branchID', $branchId)->limit(1)->get()->row_array();

        return $row ?: null;
    }

    /**
     * The student's papers in an exam: their class and section, active
     * rows only, minus subjects the student does not take.
     *
     * @return list<array<string,mixed>>
     */
    public function admitSchedule(int $examId, int $sessionId, int $classId, int $sectionId, int $studentId): array
    {
        $sql = "SELECT es.id, es.subjects_id, sub.name AS subject, es.date_of_exam, es.start_to, es.end_from, es.room_no, es.paper_type
                FROM exam_schedules es
                JOIN subjects sub ON sub.id = es.subjects_id
                WHERE es.exam_id = ? AND es.session_id = ? AND es.classes_id = ? AND es.is_active = 'yes'
                  AND (es.fk_section_id = '' OR es.fk_section_id IS NULL OR FIND_IN_SET(?, es.fk_section_id) > 0)
                  AND NOT EXISTS (SELECT 1 FROM student_subject_not_assigned n
                                  WHERE n.fk_student_id = ? AND n.subject_id = es.subjects_id AND n.active_session_id = es.session_id)
                ORDER BY es.date_of_exam IS NULL, es.date_of_exam, es.start_to, es.sl_no, es.id";

        return $this->db->query($sql, [$examId, $sessionId, $classId, (string) $sectionId, $studentId])->result_array();
    }

    public function examRoom(int $examId, int $classId, int $sectionId, $rollNo): ?string
    {
        if (!is_numeric($rollNo)) {
            return null;
        }
        $row = $this->db->select('cr.class_room')->from('exam_class_room ecr')->join('class_room cr', 'cr.id = ecr.class_room_id')
            ->where('ecr.exam_id', $examId)->where('ecr.class_id', $classId)->where('ecr.section_id', $sectionId)
            ->where('ecr.rollno_from <=', (int) $rollNo)->where('ecr.rollno_to >=', (int) $rollNo)
            ->limit(1)->get()->row_array();

        return $row ? (string) $row['class_room'] : null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function admitSettings(int $branchId): ?array
    {
        $row = $this->db->from('admitcard_settings')->where('fk_BranchId', $branchId)->limit(1)->get()->row_array();

        return $row ?: null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function schoolInfo(int $branchId): ?array
    {
        $row = $this->db->select('name, address, affliated_description, school_Code, fees_receipt_logo')
            ->from('fee_receipt_info')->where('fk_branchID', $branchId)->limit(1)->get()->row_array();

        return $row ?: null;
    }

    public function admitHoldReason(int $branchId, int $examId, int $studentId): ?string
    {
        if (!$this->hasTable('admitcard_holds')) {
            return null;
        }
        $row = $this->db->select('reason')->from('admitcard_holds')->where('fk_branchID', $branchId)->where('exam_id', $examId)->where('student_id', $studentId)->limit(1)->get()->row_array();

        return $row ? (string) $row['reason'] : null;
    }

    // ------------------------------------------------------------------
    // Transcript
    // ------------------------------------------------------------------

    /**
     * Every session the student was enrolled in, oldest first.
     *
     * @return list<array<string,mixed>>
     */
    public function enrolments(int $studentId): array
    {
        return $this->db->select('ss.session_id, ss.class_id, ss.section_id, ss.current_status, ay.name AS session, ay.start_date, c.class, sec.section')
            ->from('student_session ss')
            ->join('academy_years ay', 'ay.id = ss.session_id', 'left')
            ->join('classes c', 'c.id = ss.class_id', 'left')
            ->join('sections sec', 'sec.id = ss.section_id', 'left')
            ->where('ss.student_id', $studentId)
            ->order_by('ay.start_date IS NULL', '', false)->order_by('ay.start_date', 'ASC')->order_by('ss.id', 'ASC')
            ->get()->result_array();
    }

    /**
     * Finished exams of a session that hold marks for the student.
     *
     * @return list<array<string,mixed>>
     */
    public function finishedExamsWithMarks(int $branchId, int $studentId, int $sessionId, string $today): array
    {
        $sql = 'SELECT e.id, e.name, e.start_date, e.end_date
                FROM exam_name e
                WHERE e.fk_branchID = ? AND e.session_id = ? AND e.end_date < ?
                  AND EXISTS (SELECT 1 FROM exam_type_marks m WHERE m.fk_exam_id = e.id AND m.student_id = ?)
                ORDER BY e.start_date, e.id';

        return $this->db->query($sql, [$branchId, $sessionId, $today, $studentId])->result_array();
    }

    /**
     * Schedule rows of an exam for a class with the student's marks row per
     * subject (marks are kept per exam + subject + student).
     *
     * @return list<array<string,mixed>>
     */
    public function examSubjectRows(int $examId, int $classId, int $studentId): array
    {
        $sql = "SELECT es.subjects_id, sub.name AS subject, sub.marks_type, es.full_marks, es.practical_full_marks, es.sl_no, es.id AS schedule_id,
                       m.id AS marks_id, m.exam_marks, m.practical_marks, m.status AS marks_status, m.practical_attendance
                FROM exam_schedules es
                JOIN subjects sub ON sub.id = es.subjects_id
                LEFT JOIN exam_type_marks m ON m.id = (SELECT m2.id FROM exam_type_marks m2
                                                       WHERE m2.fk_exam_id = es.exam_id AND m2.subject_id = es.subjects_id AND m2.student_id = ?
                                                       ORDER BY m2.id LIMIT 1)
                WHERE es.exam_id = ? AND es.classes_id = ? AND es.is_active = 'yes'
                ORDER BY es.sl_no, es.id";

        return $this->db->query($sql, [$studentId, $examId, $classId])->result_array();
    }

    /**
     * @param list<int> $marksIds
     * @return array<int,array{obtained:float,max:float}>
     */
    public function assessmentTotals(array $marksIds): array
    {
        if ($marksIds === []) {
            return [];
        }
        $rows = $this->db->select('p.fk_exam_type_marks_id AS marks_id, SUM(p.marks) AS obtained, SUM(CAST(t.max_marks AS DECIMAL(10,2))) AS max_marks', false)
            ->from('exam_practical p')->join('assesment_type t', 't.id = p.fk_assement_type_id')
            ->where_in('p.fk_exam_type_marks_id', $marksIds)->group_by('p.fk_exam_type_marks_id')
            ->get()->result_array();
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['marks_id']] = ['obtained' => (float) $row['obtained'], 'max' => (float) $row['max_marks']];
        }

        return $out;
    }

    /**
     * @return list<array{grade_title:string,mark_from:float,mark_to:float}>
     */
    public function grades(int $branchId): array
    {
        return $this->db->select('grade_title, mark_from, mark_to')->from('exam_grade')->where('fk_branchID', $branchId)->order_by('mark_from', 'DESC')->get()->result_array();
    }

    // ------------------------------------------------------------------
    // Events
    // ------------------------------------------------------------------

    /**
     * Published events for the whole institution or the student's class.
     *
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function studentEvents(int $branchId, int $studentId, ?int $classId, bool $upcoming, string $today, int $offset, int $limit): array
    {
        $where = "e.fk_branchID = ? AND e.status = 'published' AND "
            . ($upcoming ? 'e.end_date >= ?' : 'e.end_date < ?')
            . ' AND (e.class_ids IS NULL OR JSON_LENGTH(e.class_ids) = 0' . ($classId !== null ? ' OR JSON_CONTAINS(e.class_ids, CAST(? AS JSON))' : '') . ')';
        $params = [$branchId, $today];
        if ($classId !== null) {
            $params[] = (string) $classId;
        }
        $total = (int) $this->db->query('SELECT COUNT(*) AS n FROM student_events e WHERE ' . $where, $params)->row()->n;
        $sql = "SELECT e.*,
                       (SELECT COUNT(*) FROM student_event_registrations r WHERE r.event_id = e.id AND r.status = 'joined') AS joined_count,
                       EXISTS (SELECT 1 FROM student_event_registrations r WHERE r.event_id = e.id AND r.student_id = ? AND r.status = 'joined') AS registered
                FROM student_events e WHERE $where
                ORDER BY " . ($upcoming ? 'e.start_date ASC, e.start_time ASC' : 'e.start_date DESC, e.start_time DESC') . ', e.id
                LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $rows = $this->db->query($sql, array_merge([$studentId], $params))->result_array();

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function eventForUpdate(int $branchId, int $eventId): ?array
    {
        $row = $this->db->query('SELECT * FROM student_events WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$eventId, $branchId])->row_array();

        return $row ?: null;
    }

    public function joinedCount(int $eventId): int
    {
        return (int) $this->db->query("SELECT COUNT(*) AS n FROM student_event_registrations WHERE event_id = ? AND status = 'joined'", [$eventId])->row()->n;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function registration(int $eventId, int $studentId): ?array
    {
        $row = $this->db->from('student_event_registrations')->where('event_id', $eventId)->where('student_id', $studentId)->limit(1)->get()->row_array();

        return $row ?: null;
    }

    public function saveRegistration(int $branchId, int $eventId, int $studentId, string $status): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->query(
            'INSERT INTO student_event_registrations (fk_branchID, event_id, student_id, status, joined_at, left_at) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), joined_at = IF(VALUES(status) = \'joined\', VALUES(joined_at), joined_at), left_at = VALUES(left_at)',
            [$branchId, $eventId, $studentId, $status, $now, $status === 'left' ? $now : null]
        );
    }

    /**
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function staffEvents(int $branchId, array $filters, int $offset, int $limit): array
    {
        $apply = function () use ($branchId, $filters): void {
            $this->db->from('student_events e')->where('e.fk_branchID', $branchId);
            if (!empty($filters['status'])) {
                $this->db->where('e.status', $filters['status']);
            }
            if (($filters['when'] ?? '') === 'upcoming') {
                $this->db->where('e.end_date >=', date('Y-m-d'));
            } elseif (($filters['when'] ?? '') === 'past') {
                $this->db->where('e.end_date <', date('Y-m-d'));
            }
            if (!empty($filters['search'])) {
                $this->db->like('e.title', $filters['search']);
            }
        };
        $apply();
        $total = (int) $this->db->count_all_results();
        $apply();
        $rows = $this->db->select("e.*, (SELECT COUNT(*) FROM student_event_registrations r WHERE r.event_id = e.id AND r.status = 'joined') AS joined_count", false)
            ->order_by('e.start_date', 'DESC')->order_by('e.id', 'DESC')->limit($limit, $offset)->get()->result_array();

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function event(int $branchId, int $eventId): ?array
    {
        $row = $this->db->select("e.*, (SELECT COUNT(*) FROM student_event_registrations r WHERE r.event_id = e.id AND r.status = 'joined') AS joined_count", false)
            ->from('student_events e')->where('e.id', $eventId)->where('e.fk_branchID', $branchId)->limit(1)->get()->row_array();

        return $row ?: null;
    }

    /**
     * @param array<string,mixed> $row
     */
    public function insertEvent(array $row): int
    {
        $this->db->insert('student_events', $row);

        return (int) $this->db->insert_id();
    }

    /**
     * @param array<string,mixed> $fields
     */
    public function updateEvent(int $branchId, int $eventId, array $fields): void
    {
        $this->db->where('id', $eventId)->where('fk_branchID', $branchId)->update('student_events', $fields);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function eventRegistrations(int $branchId, int $eventId): array
    {
        return $this->db->select("r.student_id, r.status, r.joined_at, r.left_at, TRIM(CONCAT(s.firstname, ' ', IFNULL(s.lastname, ''))) AS student_name, s.admission_no, s.roll_no, s.mobileno, c.class, sec.section", false)
            ->from('student_event_registrations r')
            ->join('students s', 's.id = r.student_id')
            ->join('student_session ss', 'ss.id = (SELECT MAX(ss2.id) FROM student_session ss2 WHERE ss2.student_id = r.student_id)', 'left', false)
            ->join('classes c', 'c.id = ss.class_id', 'left')
            ->join('sections sec', 'sec.id = ss.section_id', 'left')
            ->where('r.fk_branchID', $branchId)->where('r.event_id', $eventId)
            ->order_by('r.status', 'ASC')->order_by('r.joined_at', 'ASC')
            ->get()->result_array();
    }

    /**
     * @param list<int> $ids
     */
    public function countClasses(int $branchId, array $ids): int
    {
        return $ids === [] ? 0 : (int) $this->db->from('classes')->where('fk_branchID', $branchId)->where_in('id', $ids)->count_all_results();
    }

    // ------------------------------------------------------------------
    // Scholarships
    // ------------------------------------------------------------------

    /**
     * U7 scholarships (university finance) for the student, when that module
     * is installed.
     *
     * @return list<array<string,mixed>>
     */
    public function financeScholarships(int $branchId, int $studentId): array
    {
        if (!$this->hasTable('uni_fee_scholarships')) {
            return [];
        }

        return $this->db->select('f.id, f.status, f.amount_sanctioned, f.amount_received, f.disbursed_on, f.sanctioned_on, sc.name, ay.name AS session')
            ->from('uni_fee_scholarships f')
            ->join('uni_fee_scholarship_schemes sc', 'sc.id = f.scheme_id')
            ->join('academy_years ay', 'ay.id = f.academy_year_id', 'left')
            ->where('f.fk_branchID', $branchId)->where('f.student_id', $studentId)
            ->where_in('f.status', ['sanctioned', 'disbursed'])
            ->order_by('f.id', 'DESC')->get()->result_array();
    }

    /**
     * Scholarship applications made in the panel and approved by staff.
     *
     * @return list<array<string,mixed>>
     */
    public function approvedApplications(int $branchId, int $studentId): array
    {
        return $this->db->select('r.id, r.ref_id, r.amount, r.credited_on, r.category_name, o.name, o.amount AS opening_amount, ay.name AS session')
            ->from('student_requests r')
            ->join('scholarship_openings o', 'o.id = r.ref_id', 'left')
            ->join('academy_years ay', 'ay.id = r.session_id', 'left')
            ->where('r.fk_branchID', $branchId)->where('r.student_id', $studentId)
            ->where('r.type', 'scholarship')->where('r.status', 'approved')
            ->order_by('r.id', 'DESC')->get()->result_array();
    }

    /**
     * Openings the student may apply for today, with whether they applied.
     *
     * @return list<array<string,mixed>>
     */
    public function openOpenings(int $branchId, int $studentId, ?int $classId, string $today): array
    {
        $sql = "SELECT o.*, EXISTS (SELECT 1 FROM student_requests r WHERE r.fk_branchID = o.fk_branchID AND r.student_id = ? AND r.type = 'scholarship'
                                          AND r.ref_id = o.id AND r.status IN ('pending','in_review','approved')) AS applied
                FROM scholarship_openings o
                WHERE o.fk_branchID = ? AND o.status = 'open' AND (o.last_date IS NULL OR o.last_date >= ?)
                  AND (o.class_ids IS NULL OR JSON_LENGTH(o.class_ids) = 0" . ($classId !== null ? ' OR JSON_CONTAINS(o.class_ids, CAST(? AS JSON))' : '') . ')
                ORDER BY o.last_date IS NULL, o.last_date, o.id';
        $params = [$studentId, $branchId, $today];
        if ($classId !== null) {
            $params[] = (string) $classId;
        }

        return $this->db->query($sql, $params)->result_array();
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function staffOpenings(int $branchId, ?string $status): array
    {
        $this->db->select("o.*, (SELECT COUNT(*) FROM student_requests r WHERE r.ref_id = o.id AND r.type = 'scholarship' AND r.fk_branchID = o.fk_branchID AND r.status <> 'cancelled') AS applications", false)
            ->from('scholarship_openings o')->where('o.fk_branchID', $branchId);
        if ($status !== null) {
            $this->db->where('o.status', $status);
        }

        return $this->db->order_by('o.status', 'DESC')->order_by('o.last_date', 'DESC')->order_by('o.id', 'DESC')->get()->result_array();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function openingRow(int $branchId, int $id): ?array
    {
        $row = $this->db->from('scholarship_openings')->where('id', $id)->where('fk_branchID', $branchId)->limit(1)->get()->row_array();

        return $row ?: null;
    }

    /**
     * @param array<string,mixed> $row
     */
    public function insertOpening(array $row): int
    {
        $this->db->insert('scholarship_openings', $row);

        return (int) $this->db->insert_id();
    }

    /**
     * @param array<string,mixed> $fields
     */
    public function updateOpening(int $branchId, int $id, array $fields): void
    {
        $this->db->where('id', $id)->where('fk_branchID', $branchId)->update('scholarship_openings', $fields);
    }

    public function uniSchemeExists(int $branchId, int $id): bool
    {
        return $this->hasTable('uni_fee_scholarship_schemes')
            && $this->db->select('id')->from('uni_fee_scholarship_schemes')->where('id', $id)->where('fk_branchID', $branchId)->get()->num_rows() > 0;
    }

    // ------------------------------------------------------------------
    // Hostel and mess
    // ------------------------------------------------------------------

    /**
     * @return array<string,mixed>|null
     */
    public function hostelAllocation(int $branchId, int $studentId): ?array
    {
        if (!$this->hasTable('hostel_allocations')) {
            return null;
        }
        $row = $this->db->select('a.id, a.hostel_id, a.room_id, a.allocation_date, h.name AS hostel, h.warden_staff_id, r.room_number, r.room_type, r.capacity, b.bed_number')
            ->from('hostel_allocations a')
            ->join('hostels h', 'h.id = a.hostel_id')
            ->join('hostel_rooms r', 'r.id = a.room_id')
            ->join('hostel_beds b', 'b.id = a.bed_id', 'left')
            ->where('a.fk_branchID', $branchId)->where('a.student_id', $studentId)->where('a.status', 'active')
            ->order_by('a.allocation_date', 'DESC')->limit(1)->get()->row_array();

        return $row ?: null;
    }

    /**
     * The hostel's warden: hostels.warden_staff_id, else the active warden
     * assignment.
     *
     * @return array{name:string,phone:?string}|null
     */
    public function warden(int $branchId, int $hostelId, ?int $wardenStaffId): ?array
    {
        $staffId = $wardenStaffId;
        if (!$staffId && $this->hasTable('hostel_staff_assignments')) {
            $row = $this->db->select('staff_id')->from('hostel_staff_assignments')
                ->where('fk_branchID', $branchId)->where('hostel_id', $hostelId)->where('role', 'warden')->where('status', 'active')
                ->order_by('assigned_from', 'DESC')->limit(1)->get()->row_array();
            $staffId = $row ? (int) $row['staff_id'] : null;
        }
        if (!$staffId) {
            return null;
        }
        $staff = $this->db->select("TRIM(CONCAT(name, ' ', IFNULL(surname, ''))) AS name, contact_no", false)->from('staff')
            ->where('id', $staffId)->where('fk_branchID', $branchId)->limit(1)->get()->row_array();

        return $staff ? ['name' => (string) $staff['name'], 'phone' => $staff['contact_no'] !== '' ? $staff['contact_no'] : null] : null;
    }

    /**
     * Hostel fee lines of an allocation (mess fees are shown under Canteen).
     *
     * @return list<array<string,mixed>>
     */
    public function hostelFees(int $branchId, int $allocationId): array
    {
        return $this->db->select('t.id, t.billing_period_start, t.billing_period_end, t.due_date, t.amount, t.paid_amount, t.discount_amount, t.status, ft.name AS fee_type, ft.frequency')
            ->from('hostel_fee_transactions t')->join('hostel_fee_types ft', 'ft.id = t.fee_type_id')
            ->where('t.fk_branchID', $branchId)->where('t.allocation_id', $allocationId)
            ->where('t.status <>', 'cancelled')->where('ft.category <>', 'mess')
            ->order_by('t.billing_period_start', 'DESC')->order_by('t.id', 'DESC')
            ->get()->result_array();
    }

    /**
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function messBills(int $branchId, int $studentId, int $offset, int $limit): array
    {
        if (!$this->hasTable('hostel_fee_transactions')) {
            return ['rows' => [], 'total' => 0];
        }
        $apply = function () use ($branchId, $studentId): void {
            $this->db->from('hostel_fee_transactions t')->join('hostel_fee_types ft', 'ft.id = t.fee_type_id')
                ->where('t.fk_branchID', $branchId)->where('t.student_id', $studentId)
                ->where('t.status <>', 'cancelled')->where('ft.category', 'mess');
        };
        $apply();
        $total = (int) $this->db->count_all_results();
        $apply();
        $rows = $this->db->select('t.id, t.billing_period_start, t.billing_period_end, t.due_date, t.amount, t.paid_amount, t.discount_amount, t.status, ft.name AS fee_type')
            ->order_by('t.billing_period_start', 'DESC')->order_by('t.id', 'DESC')->limit($limit, $offset)->get()->result_array();

        return ['rows' => $rows, 'total' => $total];
    }

    public function studentMessId(int $branchId, int $studentId): ?int
    {
        if (!$this->hasTable('hostel_mess_enrollments')) {
            return null;
        }
        $row = $this->db->select('mess_id')->from('hostel_mess_enrollments')
            ->where('fk_branchID', $branchId)->where('student_id', $studentId)->where('status', 'active')
            ->order_by('start_date', 'DESC')->limit(1)->get()->row_array();

        return $row ? (int) $row['mess_id'] : null;
    }

    /**
     * Menu rows of one mess (0 = the menu for everyone).
     *
     * @return list<array<string,mixed>>
     */
    public function menu(int $branchId, int $messKey): array
    {
        return $this->db->select('id, mess_id, weekday, meal_name, meal_time, items, sort_order')->from('hostel_mess_menus')
            ->where('fk_branchID', $branchId)->where('mess_key', $messKey)
            ->order_by('weekday', 'ASC')->order_by('meal_time IS NULL', '', false)->order_by('meal_time', 'ASC')->order_by('sort_order', 'ASC')
            ->get()->result_array();
    }

    /**
     * Replaces one mess's whole weekly menu.
     *
     * @param list<array<string,mixed>> $rows
     */
    public function replaceMenu(int $branchId, ?int $messId, array $rows): void
    {
        $this->db->where('fk_branchID', $branchId)->where('mess_key', (int) $messId)->delete('hostel_mess_menus');
        foreach ($rows as $row) {
            $this->db->insert('hostel_mess_menus', $row + ['fk_branchID' => $branchId, 'mess_id' => $messId]);
        }
    }

    public function messExists(int $branchId, int $messId): bool
    {
        return $this->hasTable('hostel_mess') && $this->db->select('id')->from('hostel_mess')->where('id', $messId)->where('fk_branchID', $branchId)->get()->num_rows() > 0;
    }

    // ------------------------------------------------------------------
    // Admit card holds (staff)
    // ------------------------------------------------------------------

    /**
     * @return list<array<string,mixed>>
     */
    public function holds(int $branchId, int $examId): array
    {
        return $this->db->select("h.id, h.exam_id, h.student_id, h.reason, h.created_at, TRIM(CONCAT(s.firstname, ' ', IFNULL(s.lastname, ''))) AS student_name, s.admission_no, s.roll_no", false)
            ->from('admitcard_holds h')->join('students s', 's.id = h.student_id')
            ->where('h.fk_branchID', $branchId)->where('h.exam_id', $examId)
            ->order_by('h.created_at', 'DESC')->get()->result_array();
    }

    /**
     * @param list<int> $studentIds
     * @return list<int> the ids that belong to the branch
     */
    public function branchStudents(int $branchId, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }
        $rows = $this->db->select('id')->from('students')->where('created_by', $branchId)->where_in('id', $studentIds)->get()->result_array();

        return array_map('intval', array_column($rows, 'id'));
    }

    /**
     * @param list<int> $studentIds
     */
    public function hold(int $branchId, int $examId, array $studentIds, string $reason, int $userId, string $userType): void
    {
        foreach ($studentIds as $studentId) {
            $this->db->query(
                'INSERT INTO admitcard_holds (fk_branchID, exam_id, student_id, reason, created_by, created_by_type) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE reason = VALUES(reason), created_by = VALUES(created_by), created_by_type = VALUES(created_by_type)',
                [$branchId, $examId, $studentId, $reason, $userId, $userType]
            );
        }
    }

    /**
     * @param list<int> $studentIds
     */
    public function release(int $branchId, int $examId, array $studentIds): int
    {
        if ($studentIds === []) {
            return 0;
        }
        $this->db->where('fk_branchID', $branchId)->where('exam_id', $examId)->where_in('student_id', $studentIds)->delete('admitcard_holds');

        return $this->db->affected_rows();
    }
}
