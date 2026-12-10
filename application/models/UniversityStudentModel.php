<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Tenant-DB access for the university student lifecycle (module U3:
 * enrolment and number series, status history, semester and course
 * registration, credit transfers and ABC; tenant migration 20261206_007),
 * plus the legacy rows U3 keeps in step (students, student_session,
 * student_history). Every query is limited to the caller's branch; child
 * rows are reached through a parent that was.
 */
class UniversityStudentModel extends CI_Model
{
    private const ACADEMIC = 'uni_student_academic';
    private const HISTORY = 'uni_student_status_history';
    private const SERIES = 'uni_number_series';
    private const COUNTERS = 'uni_number_counters';
    private const SEM_REG = 'uni_semester_registrations';
    private const COURSE_REG = 'uni_course_registrations';
    private const TRANSFERS = 'uni_credit_transfers';
    private const ABC = 'uni_abc_transactions';
    private const PROGRAMMES = 'uni_programmes';
    private const SCHEMES = 'uni_schemes';
    private const MAP = 'uni_structure_map';

    public function isAvailable(): bool
    {
        foreach ([self::ACADEMIC, self::SEM_REG, self::COURSE_REG, self::TRANSFERS, self::ABC, self::SERIES, self::SCHEMES, 'uni_workflow_instances'] as $table) {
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
                throw new RuntimeException('Database error while saving the student record.');
            }
            $this->db->trans_commit();

            return $result;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
    }

    // ------------------------------------------------------- legacy lookups

    public function student(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, admission_no, firstname, lastname, gender, dob, mobileno, email, is_active, leave_date, admission_date')
            ->where('id', $id)->where('created_by', $branchId)->get('students')->row_array();

        return $row ?: null;
    }

    public function updateStudent(int $branchId, int $id, array $data): void
    {
        $this->db->where('id', $id)->where('created_by', $branchId)->update('students', $data);
    }

    public function academyYear(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, name, start_date, end_date')->where('id', $id)->where('fk_branchID', $branchId)->get('academy_years')->row_array();

        return $row ?: null;
    }

    public function className(int $classId): ?string
    {
        $row = $this->db->select('class')->where('id', $classId)->get('classes')->row_array();

        return $row ? (string) $row['class'] : null;
    }

    /** @return list<array{section_id:int, section:string}> */
    public function classSections(int $classId): array
    {
        return array_map(static fn ($r) => ['section_id' => (int) $r['section_id'], 'section' => (string) $r['section']],
            $this->db->select('cs.section_id, s.section')->from('class_sections cs')->join('sections s', 's.id = cs.section_id')
                ->where('cs.class_id', $classId)->order_by('s.section', 'ASC')->get()->result_array());
    }

    /** The student's current student_session row: the Active one, else the latest. */
    public function currentSessionRow(int $studentId): ?array
    {
        $row = $this->db->select('ss.*, y.start_date AS year_start')->from('student_session ss')
            ->join('academy_years y', 'y.id = ss.session_id', 'left')
            ->where('ss.student_id', $studentId)
            ->order_by("(ss.current_status = 'Active')", 'DESC', false)->order_by('y.start_date', 'DESC')->order_by('ss.id', 'DESC')
            ->limit(1)->get()->row_array();

        return $row ?: null;
    }

    public function sessionRow(int $id): ?array
    {
        $row = $this->db->where('id', $id)->get('student_session')->row_array();

        return $row ?: null;
    }

    public function insertSessionRow(array $data): int
    {
        $this->db->insert('student_session', $data);

        return (int) $this->db->insert_id();
    }

    public function updateSessionRow(int $id, array $data): void
    {
        $this->db->where('id', $id)->update('student_session', $data);
    }

    public function deleteSessionRow(int $id): void
    {
        $this->db->where('id', $id)->delete('student_session');
    }

    /**
     * Rows in other tables that point at a student_session row (attendance,
     * ...), found from the tenant's own foreign keys; U3's own table is
     * left out. A row with such data cannot be removed.
     */
    public function sessionRowReferences(int $id): int
    {
        $refs = $this->db->query(
            "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'student_session' AND TABLE_NAME <> ?",
            [self::SEM_REG]
        )->result_array();
        $total = 0;
        foreach ($refs as $ref) {
            $total += (int) $this->db->where($ref['c'], $id)->count_all_results($ref['t']);
        }

        return $total;
    }

    public function hasStudentHistory(): bool
    {
        return $this->db->table_exists('student_history');
    }

    public function insertStudentHistory(array $data): int
    {
        $this->db->insert('student_history', $data);

        return (int) $this->db->insert_id();
    }

    public function deleteStudentHistory(int $id): void
    {
        $this->db->where('id', $id)->delete('student_history');
    }

    // ---------------------------------------------------- programmes / schemes

    public function programme(int $branchId, int $id): ?array
    {
        $row = $this->db->select('p.*, u.code AS org_unit_code, u.name AS org_unit_name')->from(self::PROGRAMMES . ' p')
            ->join('uni_org_units u', 'u.id = p.org_unit_id', 'left')
            ->where('p.id', $id)->where('p.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    /** Programme + semester a class is mapped to (U2), or null. */
    public function mapOfClass(int $branchId, int $classId): ?array
    {
        $row = $this->db->select('m.programme_id, m.semester_no, m.class_id')->from(self::MAP . ' m')
            ->join(self::PROGRAMMES . ' p', 'p.id = m.programme_id')
            ->where('m.class_id', $classId)->where('p.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    public function classForSemester(int $programmeId, int $semesterNo): ?int
    {
        $row = $this->db->select('class_id')->where('programme_id', $programmeId)->where('semester_no', $semesterNo)->get(self::MAP)->row_array();

        return $row ? (int) $row['class_id'] : null;
    }

    public function scheme(int $branchId, int $id): ?array
    {
        $row = $this->db->select('s.*, fy.start_date AS from_start, ty.start_date AS to_start')->from(self::SCHEMES . ' s')
            ->join('academy_years fy', 'fy.id = s.from_academy_year_id', 'left')
            ->join('academy_years ty', 'ty.id = s.to_academy_year_id', 'left')
            ->where('s.id', $id)->where('s.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    /** Approved schemes of a programme whose batch range covers $batchStart. */
    public function schemesCovering(int $branchId, int $programmeId, string $batchStart): array
    {
        return $this->db->select('s.id, s.code, s.name, s.specialization')->from(self::SCHEMES . ' s')
            ->join('academy_years fy', 'fy.id = s.from_academy_year_id')
            ->join('academy_years ty', 'ty.id = s.to_academy_year_id', 'left')
            ->where('s.fk_branchID', $branchId)->where('s.programme_id', $programmeId)->where('s.status', 'approved')
            ->where('fy.start_date <=', $batchStart)
            ->group_start()->where('s.to_academy_year_id IS NULL', null, false)->or_where('ty.start_date >=', $batchStart)->group_end()
            ->order_by('s.code', 'ASC')->get()->result_array();
    }

    public function schemeSemester(int $schemeId, int $semesterNo): ?array
    {
        $row = $this->db->where('scheme_id', $schemeId)->where('semester_no', $semesterNo)->get('uni_scheme_semesters')->row_array();

        return $row ?: null;
    }

    public function schemeSemesterById(int $id): ?array
    {
        $row = $this->db->where('id', $id)->get('uni_scheme_semesters')->row_array();

        return $row ?: null;
    }

    public function exitAwards(int $schemeId): array
    {
        return $this->db->where('scheme_id', $schemeId)->order_by('after_semester_no', 'ASC')->get('uni_scheme_exit_awards')->result_array();
    }

    public function maxSchemeSemester(int $schemeId): int
    {
        $row = $this->db->select_max('semester_no', 'm')->where('scheme_id', $schemeId)->get('uni_scheme_semesters')->row_array();

        return (int) ($row['m'] ?? 0);
    }

    /** Slots of a scheme semester with their course or basket. */
    public function slots(int $schemeSemesterId): array
    {
        return $this->db->select('sl.id, sl.slot_no, sl.course_id, sl.basket_id, sl.track, sl.is_mandatory, c.code AS course_code, c.title AS course_title, c.credits, c.is_credit_bearing, c.status AS course_status, b.code AS basket_code, b.name AS basket_name, b.choose_count')
            ->from('uni_scheme_slots sl')
            ->join('uni_courses c', 'c.id = sl.course_id', 'left')
            ->join('uni_elective_baskets b', 'b.id = sl.basket_id', 'left')
            ->where('sl.scheme_semester_id', $schemeSemesterId)->order_by('sl.slot_no', 'ASC')->get()->result_array();
    }

    public function basketCourses(int $basketId): array
    {
        return $this->db->select('bc.course_id, bc.capacity, c.code, c.title, c.credits, c.is_credit_bearing, c.status')
            ->from('uni_elective_basket_courses bc')->join('uni_courses c', 'c.id = bc.course_id')
            ->where('bc.basket_id', $basketId)->order_by('c.code', 'ASC')->get()->result_array();
    }

    /** Locks the basket-course row so two clerks cannot both take the last seat. */
    public function lockBasketCourse(int $basketId, int $courseId): ?array
    {
        $row = $this->db->query('SELECT basket_id, course_id, capacity FROM uni_elective_basket_courses WHERE basket_id = ? AND course_id = ? FOR UPDATE', [$basketId, $courseId])->row_array();

        return $row ?: null;
    }

    /** Seats of a basket course taken in one academic year + term. */
    public function seatsTaken(int $basketId, int $courseId, int $yearId, string $term, ?int $excludeRegistrationId = null): int
    {
        $this->db->from(self::COURSE_REG . ' cr')->join(self::SEM_REG . ' r', 'r.id = cr.semester_registration_id')
            ->where('cr.basket_id', $basketId)->where('cr.course_id', $courseId)->where('cr.status', 'registered')
            ->where('r.academy_year_id', $yearId)->where('r.term', $term)->where('r.status !=', 'cancelled');
        if ($excludeRegistrationId !== null) {
            $this->db->where('r.id !=', $excludeRegistrationId);
        }

        return (int) $this->db->count_all_results();
    }

    public function course(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, code, title, credits, is_credit_bearing, status, course_type')->where('id', $id)->where('fk_branchID', $branchId)->get('uni_courses')->row_array();

        return $row ?: null;
    }

    /** Prerequisite rows of the given courses. */
    public function prerequisites(array $courseIds): array
    {
        if ($courseIds === []) {
            return [];
        }

        return $this->db->select('p.course_id, p.prerequisite_course_id, p.kind, c.code AS prerequisite_code')->from('uni_course_prerequisites p')
            ->join('uni_courses c', 'c.id = p.prerequisite_course_id')
            ->where_in('p.course_id', $courseIds)->get()->result_array();
    }

    /**
     * Courses the student took in earlier registrations (not cancelled, not
     * dropped) or got through an approved credit transfer. Until results
     * exist (U5) this is what "pass prerequisite" checks against.
     *
     * @return list<int>
     */
    public function earlierCourseIds(int $academicId, ?int $excludeRegistrationId): array
    {
        $this->db->distinct()->select('cr.course_id')->from(self::COURSE_REG . ' cr')
            ->join(self::SEM_REG . ' r', 'r.id = cr.semester_registration_id')
            ->where('r.student_academic_id', $academicId)->where('r.status !=', 'cancelled')->where('cr.status', 'registered');
        if ($excludeRegistrationId !== null) {
            $this->db->where('r.id !=', $excludeRegistrationId);
        }
        $ids = array_column($this->db->get()->result_array(), 'course_id');
        $mapped = array_column($this->db->select('mapped_course_id')->where('student_academic_id', $academicId)->where('status', 'approved')
            ->where('mapped_course_id IS NOT NULL', null, false)->get(self::TRANSFERS)->result_array(), 'mapped_course_id');

        return array_values(array_unique(array_map('intval', array_merge($ids, $mapped))));
    }

    // --------------------------------------------------------- number series

    public function numberSeries(int $branchId, string $key): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('series_key', $key)->get(self::SERIES)->row_array();

        return $row ?: null;
    }

    public function saveNumberSeries(int $branchId, string $key, array $data): void
    {
        if ($this->numberSeries($branchId, $key) === null) {
            $this->db->insert(self::SERIES, $data + ['fk_branchID' => $branchId, 'series_key' => $key]);

            return;
        }
        $this->db->where('fk_branchID', $branchId)->where('series_key', $key)->update(self::SERIES, $data);
    }

    /** Next counter value for the scope; the row stays locked until commit. */
    public function nextCounter(int $seriesId, string $scopeKey): int
    {
        $this->db->query('INSERT IGNORE INTO ' . self::COUNTERS . ' (series_id, scope_key, last_number) VALUES (?, ?, 0)', [$seriesId, $scopeKey]);
        $row = $this->db->query('SELECT last_number FROM ' . self::COUNTERS . ' WHERE series_id = ? AND scope_key = ? FOR UPDATE', [$seriesId, $scopeKey])->row_array();
        $next = (int) ($row['last_number'] ?? 0) + 1;
        $this->db->query('UPDATE ' . self::COUNTERS . ' SET last_number = ? WHERE series_id = ? AND scope_key = ?', [$next, $seriesId, $scopeKey]);

        return $next;
    }

    /** Another academic record of the branch already uses $value in $column. */
    public function valueTaken(int $branchId, string $column, string $value, ?int $excludeId = null): bool
    {
        $this->db->where('fk_branchID', $branchId)->where($column, $value);
        if ($excludeId !== null) {
            $this->db->where('id !=', $excludeId);
        }

        return $this->db->count_all_results(self::ACADEMIC) > 0;
    }

    // -------------------------------------------------------- academic records

    private function academicSelect(): void
    {
        $this->db->select("a.*, st.admission_no, st.firstname, st.lastname, st.gender, st.mobileno, st.is_active AS student_is_active,
                p.code AS programme_code, p.name AS programme_name, p.org_unit_id, p.duration_semesters, p.max_duration_semesters,
                s.code AS scheme_code, s.name AS scheme_name, s.status AS scheme_status, y.name AS batch_name, y.start_date AS batch_start", false)
            ->from(self::ACADEMIC . ' a')
            ->join('students st', 'st.id = a.student_id')
            ->join(self::PROGRAMMES . ' p', 'p.id = a.programme_id')
            ->join(self::SCHEMES . ' s', 's.id = a.scheme_id')
            ->join('academy_years y', 'y.id = a.batch_academy_year_id');
    }

    /** @param list<int>|null $unitIds null = every unit (administrator) */
    private function unitFilter(?array $unitIds, string $column = 'p.org_unit_id'): void
    {
        if ($unitIds === null) {
            return;
        }
        if ($unitIds === []) {
            $this->db->where('1 = 0', null, false);

            return;
        }
        $this->db->where_in($column, $unitIds);
    }

    /** @return array{rows: list<array>, total: int} */
    public function students(int $branchId, array $filters, ?array $unitIds, int $limit, int $offset): array
    {
        $apply = function () use ($branchId, $filters, $unitIds): void {
            $this->academicSelect();
            $this->db->where('a.fk_branchID', $branchId);
            foreach (['programme_id', 'scheme_id', 'batch_academy_year_id', 'status', 'current_semester_no', 'entry_type'] as $key) {
                if (isset($filters[$key])) {
                    $this->db->where('a.' . $key, $filters[$key]);
                }
            }
            if (isset($filters['q'])) {
                $this->db->group_start()->like('a.enrolment_no', $filters['q'])->or_like('st.admission_no', $filters['q'])
                    ->or_like("CONCAT(st.firstname, ' ', IFNULL(st.lastname, ''))", $filters['q'])->or_like('a.abc_id', $filters['q'])->group_end();
            }
            $this->unitFilter($unitIds);
        };
        $apply();
        $total = (int) $this->db->count_all_results();
        $apply();
        $rows = $this->db->order_by('a.enrolment_no', 'ASC')->limit($limit, $offset)->get()->result_array();

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Students placed (Active) in a programme class in $yearId who have no
     * university record yet.
     */
    public function notEnrolled(int $branchId, int $yearId, ?int $classId, ?array $unitIds): array
    {
        $this->db->select('st.id AS student_id, st.admission_no, st.firstname, st.lastname, ss.id AS student_session_id, ss.class_id, c.class AS class_name, ss.section_id, m.programme_id, m.semester_no, p.code AS programme_code', false)
            ->from('student_session ss')
            ->join('students st', 'st.id = ss.student_id')
            ->join(self::MAP . ' m', 'm.class_id = ss.class_id')
            ->join(self::PROGRAMMES . ' p', 'p.id = m.programme_id')
            ->join('classes c', 'c.id = ss.class_id', 'left')
            ->join(self::ACADEMIC . ' a', 'a.student_id = st.id', 'left')
            ->where('st.created_by', $branchId)->where('p.fk_branchID', $branchId)
            ->where('ss.session_id', $yearId)->where('ss.current_status', 'Active')->where('st.is_active', 'yes')
            ->where('a.id IS NULL', null, false);
        if ($classId !== null) {
            $this->db->where('ss.class_id', $classId);
        }
        $this->unitFilter($unitIds);

        return $this->db->order_by('p.code', 'ASC')->order_by('m.semester_no', 'ASC')->order_by('st.firstname', 'ASC')->limit(2000)->get()->result_array();
    }

    public function findAcademic(int $branchId, int $id): ?array
    {
        $this->academicSelect();
        $row = $this->db->where('a.id', $id)->where('a.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    public function academicIdOfStudent(int $studentId): ?int
    {
        $row = $this->db->select('id')->where('student_id', $studentId)->get(self::ACADEMIC)->row_array();

        return $row ? (int) $row['id'] : null;
    }

    /** Locks the record for a status change or registration (same transaction). */
    public function lockAcademic(int $branchId, int $id): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::ACADEMIC . ' WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchId])->row_array();

        return $row ?: null;
    }

    public function insertAcademic(array $data): int
    {
        $this->db->insert(self::ACADEMIC, $data);

        return (int) $this->db->insert_id();
    }

    public function updateAcademic(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::ACADEMIC, $data);
    }

    public function deleteAcademic(int $id): void
    {
        $this->db->where('id', $id)->delete(self::ACADEMIC);
    }

    /** @return array{registrations:int, transfers:int, abc:int} */
    public function academicUsage(int $id): array
    {
        return [
            'registrations' => (int) $this->db->where('student_academic_id', $id)->count_all_results(self::SEM_REG),
            'transfers'     => (int) $this->db->where('student_academic_id', $id)->count_all_results(self::TRANSFERS),
            'abc'           => (int) $this->db->where('student_academic_id', $id)->count_all_results(self::ABC),
        ];
    }

    /** Current published result of a semester (U5c, migration 011), or null. */
    public function semesterResult(int $academicId, int $semesterNo): ?array
    {
        if (!$this->db->table_exists('univexam_results')) {
            return null;
        }
        $row = $this->db->select('id, result, promoted, sgpa')->where('student_academic_id', $academicId)->where('semester_no', $semesterNo)->where('status', 'published')
            ->get('univexam_results')->row_array();

        return $row ?: null;
    }

    public function statusHistory(int $academicId): array
    {
        return $this->db->select('h.*, fs.code AS from_scheme_code, ts.code AS to_scheme_code')->from(self::HISTORY . ' h')
            ->join(self::SCHEMES . ' fs', 'fs.id = h.from_scheme_id', 'left')
            ->join(self::SCHEMES . ' ts', 'ts.id = h.to_scheme_id', 'left')
            ->where('h.student_academic_id', $academicId)->order_by('h.id', 'ASC')->get()->result_array();
    }

    public function insertStatusEvent(array $data): void
    {
        $this->db->insert(self::HISTORY, $data);
    }

    // ------------------------------------------------- semester registrations

    private function registrationSelect(): void
    {
        $this->db->select("r.*, y.name AS academy_year_name, y.start_date AS year_start, c.class AS class_name, sec.section AS section_name,
                a.enrolment_no, a.student_id, a.programme_id, a.scheme_id, a.nep_track, st.firstname, st.lastname, st.admission_no, p.code AS programme_code, p.org_unit_id", false)
            ->from(self::SEM_REG . ' r')
            ->join(self::ACADEMIC . ' a', 'a.id = r.student_academic_id')
            ->join('students st', 'st.id = a.student_id')
            ->join(self::PROGRAMMES . ' p', 'p.id = a.programme_id')
            ->join('academy_years y', 'y.id = r.academy_year_id')
            ->join('classes c', 'c.id = r.class_id', 'left')
            ->join('sections sec', 'sec.id = r.section_id', 'left');
    }

    /** @return array{rows: list<array>, total: int} */
    public function registrations(int $branchId, array $filters, ?array $unitIds, int $limit, int $offset): array
    {
        $apply = function () use ($branchId, $filters, $unitIds): void {
            $this->registrationSelect();
            $this->db->where('r.fk_branchID', $branchId);
            foreach (['academy_year_id', 'term', 'class_id', 'section_id', 'status', 'fee_status', 'semester_no', 'student_academic_id'] as $key) {
                if (isset($filters[$key])) {
                    $this->db->where('r.' . $key, $filters[$key]);
                }
            }
            if (isset($filters['programme_id'])) {
                $this->db->where('a.programme_id', $filters['programme_id']);
            }
            $this->unitFilter($unitIds);
        };
        $apply();
        $total = (int) $this->db->count_all_results();
        $apply();
        $rows = $this->db->order_by('y.start_date', 'DESC')->order_by('r.term', 'DESC')->order_by('a.enrolment_no', 'ASC')->limit($limit, $offset)->get()->result_array();

        return ['rows' => $rows, 'total' => $total];
    }

    public function findRegistration(int $branchId, int $id): ?array
    {
        $this->registrationSelect();
        $row = $this->db->where('r.id', $id)->where('r.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    public function lockRegistration(int $branchId, int $id): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::SEM_REG . ' WHERE id = ? AND fk_branchID = ? FOR UPDATE', [$id, $branchId])->row_array();

        return $row ?: null;
    }

    /** Registrations of one student, oldest first (cancelled included). */
    public function registrationsOf(int $academicId): array
    {
        return $this->db->select('r.*, y.name AS academy_year_name, y.start_date AS year_start, c.class AS class_name, sec.section AS section_name')
            ->from(self::SEM_REG . ' r')
            ->join('academy_years y', 'y.id = r.academy_year_id')
            ->join('classes c', 'c.id = r.class_id', 'left')
            ->join('sections sec', 'sec.id = r.section_id', 'left')
            ->where('r.student_academic_id', $academicId)
            ->order_by('y.start_date', 'ASC')->order_by('r.term', 'ASC')->order_by('r.id', 'ASC')->get()->result_array();
    }

    public function insertRegistration(array $data): int
    {
        $this->db->insert(self::SEM_REG, $data);

        return (int) $this->db->insert_id();
    }

    public function updateRegistration(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::SEM_REG, $data);
    }

    public function courseRegistrations(array $registrationIds): array
    {
        if ($registrationIds === []) {
            return [];
        }

        return $this->db->select('cr.*, c.code AS course_code, c.title AS course_title, c.is_credit_bearing, b.code AS basket_code')
            ->from(self::COURSE_REG . ' cr')
            ->join('uni_courses c', 'c.id = cr.course_id')
            ->join('uni_elective_baskets b', 'b.id = cr.basket_id', 'left')
            ->where_in('cr.semester_registration_id', $registrationIds)
            ->order_by('cr.semester_registration_id', 'ASC')->order_by('cr.id', 'ASC')->get()->result_array();
    }

    public function insertCourseRegistration(array $data): int
    {
        $this->db->insert(self::COURSE_REG, $data);

        return (int) $this->db->insert_id();
    }

    public function updateCourseRegistration(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::COURSE_REG, $data);
    }

    public function dropAllCourses(int $registrationId, array $data): void
    {
        $this->db->where('semester_registration_id', $registrationId)->where('status', 'registered')->update(self::COURSE_REG, $data);
    }

    // ------------------------------------------------------- credit transfers

    public function creditTransfers(int $branchId, array $filters, ?array $unitIds): array
    {
        $this->db->select('t.*, a.enrolment_no, a.programme_id, st.firstname, st.lastname, c.code AS mapped_course_code, c.title AS mapped_course_title, p.org_unit_id')
            ->from(self::TRANSFERS . ' t')
            ->join(self::ACADEMIC . ' a', 'a.id = t.student_academic_id')
            ->join('students st', 'st.id = a.student_id')
            ->join(self::PROGRAMMES . ' p', 'p.id = a.programme_id')
            ->join('uni_courses c', 'c.id = t.mapped_course_id', 'left')
            ->where('t.fk_branchID', $branchId);
        foreach (['id', 'student_academic_id', 'status', 'source_type'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('t.' . $key, $filters[$key]);
            }
        }
        $this->unitFilter($unitIds);

        return $this->db->order_by('t.id', 'DESC')->limit(500)->get()->result_array();
    }

    public function insertCreditTransfer(array $data): int
    {
        $this->db->insert(self::TRANSFERS, $data);

        return (int) $this->db->insert_id();
    }

    public function updateCreditTransfer(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::TRANSFERS, $data);
    }

    public function setCreditTransferStatus(int $branchId, int $id, array $data): void
    {
        $this->db->where('id', $id)->where('fk_branchID', $branchId)->update(self::TRANSFERS, $data);
    }

    public function deleteCreditTransfer(int $id): void
    {
        $this->db->where('id', $id)->delete(self::TRANSFERS);
    }

    /** Credits of a transfer already redeemed through ABC (not failed). */
    public function redeemedFor(int $transferId): int
    {
        $row = $this->db->query("SELECT COALESCE(SUM(credits * 10), 0) AS t FROM " . self::ABC . " WHERE credit_transfer_id = ? AND txn_type = 'redeem' AND status <> 'failed'", [$transferId])->row_array();

        return (int) ($row['t'] ?? 0);
    }

    // ------------------------------------------------------------------- ABC

    public function abcTransactions(int $branchId, array $filters, ?array $unitIds): array
    {
        $this->db->select('x.*, a.enrolment_no, a.abc_id, st.firstname, st.lastname, y.name AS academy_year_name, p.org_unit_id')
            ->from(self::ABC . ' x')
            ->join(self::ACADEMIC . ' a', 'a.id = x.student_academic_id')
            ->join('students st', 'st.id = a.student_id')
            ->join(self::PROGRAMMES . ' p', 'p.id = a.programme_id')
            ->join('academy_years y', 'y.id = x.academy_year_id', 'left')
            ->where('x.fk_branchID', $branchId);
        foreach (['student_academic_id', 'status', 'txn_type', 'academy_year_id', 'upload_batch'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('x.' . $key, $filters[$key]);
            }
        }
        if (isset($filters['ids'])) {
            $this->db->where_in('x.id', $filters['ids']);
        }
        $this->unitFilter($unitIds);

        return $this->db->order_by('x.id', 'DESC')->limit(5000)->get()->result_array();
    }

    public function insertAbc(array $data): int
    {
        $this->db->insert(self::ABC, $data);

        return (int) $this->db->insert_id();
    }

    public function updateAbc(int $branchId, array $ids, array $data): void
    {
        if ($ids === []) {
            return;
        }
        $this->db->where('fk_branchID', $branchId)->where_in('id', $ids)->update(self::ABC, $data);
    }

    // ------------------------------------------------------ U5a: exam forms

    /**
     * Exam forms (not rejected) made from the registration; with
     * $courseId, only forms that list that course. 0 before migration 009.
     */
    public function openExamForms(int $registrationId, ?int $courseId = null): int
    {
        if (!$this->db->table_exists('univexam_forms')) {
            return 0;
        }
        $this->db->from('univexam_forms f')->where('f.semester_registration_id', $registrationId)->where('f.status !=', 'rejected');
        if ($courseId !== null) {
            $this->db->join('univexam_form_courses fc', 'fc.form_id = f.id')->where('fc.course_id', $courseId);
        }

        return (int) $this->db->count_all_results();
    }

    /** Internal marks of the course registration on a sheet that is in approval or approved (U5b). */
    public function lockedInternalMarks(int $courseRegistrationId): int
    {
        if (!$this->db->table_exists('univexam_internal_marks')) {
            return 0;
        }

        return (int) $this->db->from('univexam_internal_marks m')->join('univexam_internal_sheets sh', 'sh.id = m.sheet_id')
            ->where('m.course_registration_id', $courseRegistrationId)->where('sh.status !=', 'draft')->count_all_results();
    }

    // ------------------------------------------------- U4: calendar windows

    /**
     * Published term calendar that applies to a programme (its own row, else
     * the university-wide row); null before migration 008 or when none is
     * published, so registration windows are not checked (E4-Q2).
     */
    public function publishedCalendar(int $branchId, int $programmeId, int $yearId, string $term): ?array
    {
        if (!$this->db->table_exists('uni_term_calendars')) {
            return null;
        }
        $row = $this->db->where('fk_branchID', $branchId)->where('academy_year_id', $yearId)->where('term', $term)->where('status', 'published')
            ->group_start()->where('programme_id', $programmeId)->or_where('programme_id IS NULL', null, false)->group_end()
            ->order_by('programme_id IS NULL', 'ASC', false)->limit(1)->get('uni_term_calendars')->row_array();

        return $row ?: null;
    }

    // ------------------------------------------- U4: elective lecture lists

    /** The legacy "subject not assigned" list (lecture, exam and report-card rosters leave these students out). */
    public function hasNotAssignedList(): bool
    {
        return $this->db->table_exists('student_subject_not_assigned');
    }

    /**
     * Elective subjects of a student's registrations in one academic year:
     * every subject of a basket course offered to the student's track in the
     * registration's scheme semester.
     *
     * @return array{all: list<int>, active: list<int>, registered: list<int>}
     *   all = subjects of every registration (cancelled too), active = of open / completed
     *   registrations, registered = subjects of courses the student holds in those
     */
    public function electiveSubjects(int $academicId, int $yearId): array
    {
        $rows = $this->db->query(
            "SELECT DISTINCT r.status, c.subject_id
             FROM " . self::SEM_REG . " r
             JOIN " . self::ACADEMIC . " a ON a.id = r.student_academic_id
             JOIN uni_scheme_slots sl ON sl.scheme_semester_id = r.scheme_semester_id AND sl.basket_id IS NOT NULL AND (sl.track = 'common' OR sl.track = a.nep_track)
             JOIN uni_elective_basket_courses bc ON bc.basket_id = sl.basket_id
             JOIN uni_courses c ON c.id = bc.course_id
             WHERE r.student_academic_id = ? AND r.academy_year_id = ? AND c.subject_id IS NOT NULL",
            [$academicId, $yearId]
        )->result_array();
        $registered = $this->db->query(
            "SELECT DISTINCT c.subject_id
             FROM " . self::COURSE_REG . " cr
             JOIN " . self::SEM_REG . " r ON r.id = cr.semester_registration_id
             JOIN uni_courses c ON c.id = cr.course_id
             WHERE r.student_academic_id = ? AND r.academy_year_id = ? AND r.status <> 'cancelled' AND cr.status = 'registered' AND c.subject_id IS NOT NULL",
            [$academicId, $yearId]
        )->result_array();

        return [
            'all' => array_values(array_unique(array_map(static fn ($r) => (int) $r['subject_id'], $rows))),
            'active' => array_values(array_unique(array_map(static fn ($r) => (int) $r['subject_id'], array_filter($rows, static fn ($r) => $r['status'] !== 'cancelled')))),
            'registered' => array_map(static fn ($r) => (int) $r['subject_id'], $registered),
        ];
    }

    /** @return list<int> */
    public function notAssignedSubjects(int $studentId, int $yearId): array
    {
        return array_map('intval', array_column($this->db->select('subject_id')->where('fk_student_id', $studentId)->where('active_session_id', $yearId)
            ->get('student_subject_not_assigned')->result_array(), 'subject_id'));
    }

    public function addNotAssigned(int $studentId, int $yearId, array $subjectIds): void
    {
        foreach ($subjectIds as $subjectId) {
            $this->db->insert('student_subject_not_assigned', ['fk_student_id' => $studentId, 'subject_id' => (int) $subjectId, 'active_session_id' => $yearId]);
        }
    }

    public function removeNotAssigned(int $studentId, int $yearId, array $subjectIds): void
    {
        if ($subjectIds === []) {
            return;
        }
        $this->db->where('fk_student_id', $studentId)->where('active_session_id', $yearId)->where_in('subject_id', $subjectIds)->delete('student_subject_not_assigned');
    }

    /** Students with a registration in the academic year (any status), for the rebuild. */
    public function studentsRegisteredIn(int $branchId, int $yearId, ?int $programmeId, ?array $unitIds): array
    {
        $this->db->distinct()->select('a.id AS student_academic_id, a.student_id')->from(self::SEM_REG . ' r')
            ->join(self::ACADEMIC . ' a', 'a.id = r.student_academic_id')
            ->join(self::PROGRAMMES . ' p', 'p.id = a.programme_id')
            ->where('r.fk_branchID', $branchId)->where('r.academy_year_id', $yearId);
        if ($programmeId !== null) {
            $this->db->where('a.programme_id', $programmeId);
        }
        $this->unitFilter($unitIds);

        return $this->db->get()->result_array();
    }
}
