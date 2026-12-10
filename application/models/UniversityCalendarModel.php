<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Tenant-DB access for the university academic calendar, timetable check and
 * workload norms (module U4: uni_term_calendars, uni_calendar_events,
 * uni_workload_norms; tenant migration 20261206_008), plus the legacy rows U4
 * reads (academic_terms, holidays, timetable_master / timetable_details,
 * staff, staff_designation). Every query is limited to the caller's branch.
 */
class UniversityCalendarModel extends CI_Model
{
    private const CALENDARS = 'uni_term_calendars';
    private const EVENTS = 'uni_calendar_events';
    private const NORMS = 'uni_workload_norms';
    private const PROGRAMMES = 'uni_programmes';

    public function isAvailable(): bool
    {
        foreach ([self::CALENDARS, self::EVENTS, self::NORMS, 'uni_attendance_freezes', 'uni_semester_registrations', 'academic_terms'] as $table) {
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
                throw new RuntimeException('Database error while saving the calendar.');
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
        $row = $this->db->select('id, code, name, org_unit_id, status')->where('id', $id)->where('fk_branchID', $branchId)->get(self::PROGRAMMES)->row_array();

        return $row ?: null;
    }

    /** @param list<int>|null $unitIds null = every unit */
    public function programmes(int $branchId, ?array $unitIds): array
    {
        $this->db->select('id, code, name, org_unit_id, status')->where('fk_branchID', $branchId);
        if ($unitIds !== null) {
            if ($unitIds === []) {
                return [];
            }
            $this->db->where_in('org_unit_id', $unitIds);
        }

        return $this->db->order_by('code', 'ASC')->get(self::PROGRAMMES)->result_array();
    }

    // ------------------------------------------------------- term calendars

    private function calendarSelect(): void
    {
        $this->db->select('tc.*, y.name AS academy_year_name, y.start_date AS year_start, y.end_date AS year_end, p.code AS programme_code, p.name AS programme_name, t.name AS academic_term_name')
            ->from(self::CALENDARS . ' tc')
            ->join('academy_years y', 'y.id = tc.academy_year_id')
            ->join(self::PROGRAMMES . ' p', 'p.id = tc.programme_id', 'left')
            ->join('academic_terms t', 't.id = tc.academic_term_id', 'left');
    }

    /** Filters: academy_year_id, term, programme_id (0 = university-wide rows only), status */
    public function calendars(int $branchId, array $filters): array
    {
        $this->calendarSelect();
        $this->db->where('tc.fk_branchID', $branchId);
        foreach (['academy_year_id', 'term', 'status'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('tc.' . $key, $filters[$key]);
            }
        }
        if (isset($filters['programme_id'])) {
            $filters['programme_id'] === 0 ? $this->db->where('tc.programme_id IS NULL', null, false) : $this->db->where('tc.programme_id', $filters['programme_id']);
        }

        return $this->db->order_by('y.start_date', 'DESC')->order_by('tc.term', 'ASC')->order_by('tc.programme_id IS NULL', 'DESC', false)->order_by('p.code', 'ASC')->get()->result_array();
    }

    public function findCalendar(int $branchId, int $id): ?array
    {
        $this->calendarSelect();
        $row = $this->db->where('tc.id', $id)->where('tc.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    /** Calendar rows of one year for the same programme key (null = university-wide). */
    public function calendarsOfYear(int $branchId, int $yearId, ?int $programmeId): array
    {
        $this->db->where('fk_branchID', $branchId)->where('academy_year_id', $yearId);
        $programmeId === null ? $this->db->where('programme_id IS NULL', null, false) : $this->db->where('programme_id', $programmeId);

        return $this->db->get(self::CALENDARS)->result_array();
    }

    public function insertCalendar(array $data): int
    {
        $this->db->insert(self::CALENDARS, $data);

        return (int) $this->db->insert_id();
    }

    public function updateCalendar(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::CALENDARS, $data);
    }

    public function deleteCalendar(int $id): void
    {
        $this->db->where('id', $id)->delete(self::CALENDARS);
    }

    public function academicTerm(int $id): ?array
    {
        $row = $this->db->where('id', $id)->get('academic_terms')->row_array();

        return $row ?: null;
    }

    public function academicTermByName(int $branchId, int $sessionId, string $name): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('session_id', $sessionId)->where('name', $name)->get('academic_terms')->row_array();

        return $row ?: null;
    }

    public function insertAcademicTerm(array $data): int
    {
        $this->db->insert('academic_terms', $data);

        return (int) $this->db->insert_id();
    }

    public function updateAcademicTerm(int $id, array $data): void
    {
        $this->db->where('id', $id)->update('academic_terms', $data);
    }

    // -------------------------------------------------------------- events

    /** Filters: academy_year_id, term, programme_id, event_type, id */
    public function events(int $branchId, array $filters): array
    {
        $this->db->select('e.*, y.name AS academy_year_name, p.code AS programme_code')->from(self::EVENTS . ' e')
            ->join('academy_years y', 'y.id = e.academy_year_id')
            ->join(self::PROGRAMMES . ' p', 'p.id = e.programme_id', 'left')
            ->where('e.fk_branchID', $branchId);
        foreach (['id', 'academy_year_id', 'event_type'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('e.' . $key, $filters[$key]);
            }
        }
        // A term / programme filter keeps the rows that apply to the whole year / every programme too.
        if (isset($filters['term'])) {
            $this->db->group_start()->where('e.term', $filters['term'])->or_where('e.term IS NULL', null, false)->group_end();
        }
        if (isset($filters['programme_id'])) {
            $this->db->group_start()->where('e.programme_id', $filters['programme_id'])->or_where('e.programme_id IS NULL', null, false)->group_end();
        }

        return $this->db->order_by('e.start_date', 'ASC')->order_by('e.id', 'ASC')->limit(1000)->get()->result_array();
    }

    public function insertEvent(array $data): int
    {
        $this->db->insert(self::EVENTS, $data);

        return (int) $this->db->insert_id();
    }

    public function updateEvent(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::EVENTS, $data);
    }

    public function deleteEvent(int $id): void
    {
        $this->db->where('id', $id)->delete(self::EVENTS);
    }

    /** Holidays of the academic year (existing holiday screen; the branch is in created_by). */
    public function holidays(int $branchId, int $yearId): array
    {
        if (!$this->db->table_exists('holidays')) {
            return [];
        }

        return $this->db->select('id, holiday_title, holiday_description, start_date, end_date')->where('created_by', $branchId)->where('session', $yearId)
            ->order_by('start_date', 'ASC')->get('holidays')->result_array();
    }

    // ------------------------------------------------------------ timetable

    /** Every teaching period (no breaks) of the branch's class-section timetables. */
    public function timetablePeriods(int $branchId): array
    {
        if (!$this->db->table_exists('timetable_details') || !$this->db->table_exists('timetable_master')) {
            return [];
        }

        return $this->db->select("d.id, m.class_id, m.section_id, c.class AS class_name, s.section AS section_name, d.day_name, d.order_no, d.subject_id,
                sub.name AS subject_name, sub.code AS subject_code, d.teacher_id, CONCAT(IFNULL(st.name, ''), ' ', IFNULL(st.surname, '')) AS teacher_name,
                d.room_no, d.time_from, d.time_to", false)
            ->from('timetable_details d')
            ->join('timetable_master m', 'm.id = d.timetable_master_id')
            ->join('classes c', 'c.id = m.class_id')
            ->join('sections s', 's.id = m.section_id', 'left')
            ->join('subjects sub', 'sub.id = d.subject_id', 'left')
            ->join('staff st', 'st.id = d.teacher_id', 'left')
            ->where('c.fk_branchID', $branchId)
            ->where('IFNULL(d.is_break, 0) = 0', null, false)
            ->order_by('d.day_name', 'ASC')->order_by('d.time_from', 'ASC')->get()->result_array();
    }

    /** Programme + semester of every mapped class (U2). */
    public function classMap(int $branchId): array
    {
        return $this->db->select('m.class_id, m.semester_no, m.programme_id, p.code AS programme_code, p.org_unit_id')->from('uni_structure_map m')
            ->join(self::PROGRAMMES . ' p', 'p.id = m.programme_id')
            ->where('p.fk_branchID', $branchId)->get()->result_array();
    }

    /**
     * Subjects that belong to a programme semester in an approved (or
     * archived) scheme: fixed courses and every course of its baskets.
     *
     * @return list<array{programme_id:int|string, semester_no:int|string, subject_id:int|string}>
     */
    public function schemeSubjects(int $branchId): array
    {
        $sql = "SELECT s.programme_id, ss.semester_no, c.subject_id
                FROM uni_scheme_slots sl
                JOIN uni_scheme_semesters ss ON ss.id = sl.scheme_semester_id
                JOIN uni_schemes s ON s.id = ss.scheme_id
                JOIN uni_courses c ON c.id = sl.course_id
                WHERE s.fk_branchID = ? AND s.status IN ('approved', 'archived') AND c.subject_id IS NOT NULL
                UNION
                SELECT s.programme_id, ss.semester_no, c.subject_id
                FROM uni_scheme_slots sl
                JOIN uni_scheme_semesters ss ON ss.id = sl.scheme_semester_id
                JOIN uni_schemes s ON s.id = ss.scheme_id
                JOIN uni_elective_basket_courses bc ON bc.basket_id = sl.basket_id
                JOIN uni_courses c ON c.id = bc.course_id
                WHERE s.fk_branchID = ? AND s.status IN ('approved', 'archived') AND c.subject_id IS NOT NULL";

        return $this->db->query($sql, [$branchId, $branchId])->result_array();
    }

    /** Registered courses (not dropped) of open / completed registrations of one academic year + term. */
    public function registeredCourses(int $branchId, int $yearId, string $term): array
    {
        return $this->db->select('r.id AS registration_id, r.class_id, r.section_id, a.id AS student_academic_id, a.enrolment_no, a.programme_id, p.org_unit_id,
                cr.course_id, cr.kind, c.code AS course_code, c.title AS course_title, c.subject_id', false)
            ->from('uni_course_registrations cr')
            ->join('uni_semester_registrations r', 'r.id = cr.semester_registration_id')
            ->join('uni_student_academic a', 'a.id = r.student_academic_id')
            ->join(self::PROGRAMMES . ' p', 'p.id = a.programme_id')
            ->join('uni_courses c', 'c.id = cr.course_id')
            ->where('r.fk_branchID', $branchId)->where('r.academy_year_id', $yearId)->where('r.term', $term)
            ->where('r.status !=', 'cancelled')->where('cr.status', 'registered')
            ->get()->result_array();
    }

    // ------------------------------------------------------- workload norms

    public function norms(int $branchId, ?int $id = null): array
    {
        $this->db->select("n.*, sd.designation AS designation_name, CONCAT(IFNULL(st.name, ''), ' ', IFNULL(st.surname, '')) AS staff_name, st.employee_id", false)
            ->from(self::NORMS . ' n')
            ->join('staff_designation sd', 'sd.id = n.designation_id', 'left')
            ->join('staff st', 'st.id = n.staff_id', 'left')
            ->where('n.fk_branchID', $branchId);
        if ($id !== null) {
            $this->db->where('n.id', $id);
        }

        return $this->db->order_by('n.staff_id IS NULL', 'DESC', false)->order_by('sd.designation', 'ASC')->order_by('st.name', 'ASC')->get()->result_array();
    }

    public function normTaken(int $branchId, string $column, int $value, ?int $exceptId): bool
    {
        $this->db->where('fk_branchID', $branchId)->where($column, $value);
        if ($exceptId !== null) {
            $this->db->where('id !=', $exceptId);
        }

        return $this->db->count_all_results(self::NORMS) > 0;
    }

    public function insertNorm(array $data): int
    {
        $this->db->insert(self::NORMS, $data);

        return (int) $this->db->insert_id();
    }

    public function updateNorm(int $id, array $data): void
    {
        $this->db->where('id', $id)->update(self::NORMS, $data);
    }

    public function deleteNorm(int $id): void
    {
        $this->db->where('id', $id)->delete(self::NORMS);
    }

    public function designation(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, designation')->where('id', $id)->where('fk_branchID', $branchId)->get('staff_designation')->row_array();

        return $row ?: null;
    }

    public function staffMember(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, name, surname, employee_id, designation')->where('id', $id)->where('fk_branchID', $branchId)->get('staff')->row_array();

        return $row ?: null;
    }

    /**
     * Staff rows with their designation (staff.designation holds the
     * staff_designation id as text).
     *
     * @param list<int> $ids
     */
    public function staffWithDesignation(int $branchId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->db->select("st.id, st.name, st.surname, st.employee_id, sd.id AS designation_id, sd.designation AS designation_name", false)
            ->from('staff st')
            ->join('staff_designation sd', "sd.id = st.designation AND sd.fk_branchID = st.fk_branchID", 'left', false)
            ->where('st.fk_branchID', $branchId)->where_in('st.id', $ids)->get()->result_array();
    }
}
