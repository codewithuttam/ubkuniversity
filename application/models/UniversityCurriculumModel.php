<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Tenant-DB access for the university curriculum services (module U2:
 * programmes, class mapping, regulations and grades, courses and
 * prerequisites, schemes with semesters, slots, baskets and exit awards;
 * tenant migrations 20261206_005 and 006). Every query is limited to the
 * caller's branch; child rows are reached through a parent that was.
 */
class UniversityCurriculumModel extends CI_Model
{
    private const PROGRAMMES = 'uni_programmes';
    private const MAP = 'uni_structure_map';
    private const REGULATIONS = 'uni_regulations';
    private const GRADES = 'uni_regulation_grades';
    private const COURSES = 'uni_courses';
    private const PREREQS = 'uni_course_prerequisites';
    private const SCHEMES = 'uni_schemes';
    private const SEMESTERS = 'uni_scheme_semesters';
    private const SLOTS = 'uni_scheme_slots';
    private const BASKETS = 'uni_elective_baskets';
    private const BASKET_COURSES = 'uni_elective_basket_courses';
    private const EXITS = 'uni_scheme_exit_awards';
    private const UNITS = 'uni_org_units';

    public function isAvailable(): bool
    {
        foreach ([self::PROGRAMMES, self::REGULATIONS, self::COURSES, self::SCHEMES, self::SLOTS, 'uni_workflow_instances'] as $table) {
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

    // ------------------------------------------------------- legacy lookups

    public function findUnit(int $branchId, int $id): ?array
    {
        $row = $this->db->where('id', $id)->where('fk_branchID', $branchId)->get(self::UNITS)->row_array();

        return $row ?: null;
    }

    public function rootUnitId(int $branchId): ?int
    {
        $row = $this->db->select('id')->where('fk_branchID', $branchId)->where('parent_id IS NULL', null, false)->order_by('id', 'ASC')->limit(1)->get(self::UNITS)->row_array();

        return $row ? (int) $row['id'] : null;
    }

    public function academyYear(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, name, start_date, end_date')->where('id', $id)->where('fk_branchID', $branchId)->get('academy_years')->row_array();

        return $row ?: null;
    }

    public function findClass(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, class')->where('id', $id)->where('fk_branchID', $branchId)->get('classes')->row_array();

        return $row ?: null;
    }

    /** Inserts a class row exactly as the Academy screen does. */
    public function insertClass(int $branchId, string $name): int
    {
        $this->db->insert('classes', ['class' => $name, 'is_active' => 'yes', 'fk_branchID' => $branchId]);

        return (int) $this->db->insert_id();
    }

    public function findSubject(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, name, code')->where('id', $id)->where('fk_branchID', $branchId)->get('subjects')->row_array();

        return $row ?: null;
    }

    /** Inserts a subject row exactly as Academy::addsubject does. */
    public function insertSubject(int $branchId, string $name, string $code, bool $theory, bool $practical): int
    {
        $this->db->insert('subjects', [
            'fk_branchID' => $branchId, 'name' => $name, 'code' => $code, 'type' => '', 'subject_type' => 'Main',
            'is_active' => 'yes', 'is_theory' => $theory ? 'yes' : 'no', 'is_practical' => $practical ? 'yes' : 'no',
        ]);

        return (int) $this->db->insert_id();
    }

    // ------------------------------------------------------------ programmes

    public function programmes(int $branchId, array $filters): array
    {
        $this->db->select('p.*, u.name AS org_unit_name, (SELECT COUNT(*) FROM ' . self::SCHEMES . ' s WHERE s.programme_id = p.id) AS scheme_count', false)
            ->from(self::PROGRAMMES . ' p')
            ->join(self::UNITS . ' u', 'u.id = p.org_unit_id', 'left')
            ->where('p.fk_branchID', $branchId);
        foreach (['status', 'level', 'org_unit_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('p.' . $key, $filters[$key]);
            }
        }

        return $this->db->order_by('p.name', 'ASC')->get()->result_array();
    }

    public function findProgramme(int $branchId, int $id): ?array
    {
        $row = $this->db->select('p.*, u.name AS org_unit_name')->from(self::PROGRAMMES . ' p')
            ->join(self::UNITS . ' u', 'u.id = p.org_unit_id', 'left')
            ->where('p.id', $id)->where('p.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    public function codeTaken(string $table, int $branchId, string $code, int $excludeId): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('code', $code)->where('id !=', $excludeId)->count_all_results($table) > 0;
    }

    public function insertProgramme(array $row): int
    {
        $this->db->insert(self::PROGRAMMES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateProgramme(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::PROGRAMMES, $row);
    }

    public function deleteProgramme(int $id): void
    {
        $this->db->where('id', $id)->delete(self::PROGRAMMES);
    }

    public function classMap(int $programmeId): array
    {
        return $this->db->select('m.semester_no, m.class_id, c.class AS class_name')->from(self::MAP . ' m')
            ->join('classes c', 'c.id = m.class_id', 'left')
            ->where('m.programme_id', $programmeId)->order_by('m.semester_no', 'ASC')->get()->result_array();
    }

    /** Programme id already holding this class, other than $programmeId. */
    public function classMappedElsewhere(int $classId, int $programmeId): ?array
    {
        $row = $this->db->select('m.programme_id, m.semester_no, p.code')->from(self::MAP . ' m')
            ->join(self::PROGRAMMES . ' p', 'p.id = m.programme_id')
            ->where('m.class_id', $classId)->where('m.programme_id !=', $programmeId)->limit(1)->get()->row_array();

        return $row ?: null;
    }

    public function replaceClassMap(int $programmeId, array $rows, int $actorId): void
    {
        $this->db->where('programme_id', $programmeId)->delete(self::MAP);
        foreach ($rows as $row) {
            $this->db->insert(self::MAP, ['programme_id' => $programmeId, 'semester_no' => $row['semester_no'], 'class_id' => $row['class_id'], 'created_by' => $actorId]);
        }
    }

    /** Classes that semester registrations (U3) of this programme's students use; [] before migration 007. */
    public function registeredClassIds(int $programmeId): array
    {
        if (!$this->db->table_exists('uni_semester_registrations')) {
            return [];
        }
        $rows = $this->db->distinct()->select('r.class_id')->from('uni_semester_registrations r')
            ->join('uni_student_academic a', 'a.id = r.student_academic_id')
            ->where('a.programme_id', $programmeId)->get()->result_array();

        return array_map('intval', array_column($rows, 'class_id'));
    }

    public function maxMappedSemester(int $programmeId): int
    {
        $row = $this->db->select_max('semester_no', 'm')->where('programme_id', $programmeId)->get(self::MAP)->row_array();

        return (int) ($row['m'] ?? 0);
    }

    /** Highest semester used by any scheme of the programme (0 = none). */
    public function maxSchemeSemester(int $programmeId): int
    {
        $row = $this->db->select_max('se.semester_no', 'm')->from(self::SEMESTERS . ' se')
            ->join(self::SCHEMES . ' s', 's.id = se.scheme_id')->where('s.programme_id', $programmeId)->get()->row_array();

        return (int) ($row['m'] ?? 0);
    }

    public function schemeCountForProgramme(int $programmeId): int
    {
        return $this->db->where('programme_id', $programmeId)->count_all_results(self::SCHEMES);
    }

    /** Term calendars, calendar events, attendance freezes (U4) and exam sessions / forms (U5a) of the programme; 0 before those migrations. */
    public function calendarCountForProgramme(int $programmeId): int
    {
        $total = 0;
        foreach (['uni_term_calendars', 'uni_calendar_events', 'uni_attendance_freezes', 'univexam_session_programmes', 'univexam_forms'] as $table) {
            if ($this->db->table_exists($table)) {
                $total += $this->db->where('programme_id', $programmeId)->count_all_results($table);
            }
        }

        return $total;
    }

    // ----------------------------------------------------------- regulations

    public function regulations(int $branchId, array $filters): array
    {
        $this->db->select('r.*, fy.name AS from_academy_year_name, ty.name AS to_academy_year_name, (SELECT COUNT(*) FROM ' . self::SCHEMES . ' s WHERE s.regulation_id = r.id) AS scheme_count', false)
            ->from(self::REGULATIONS . ' r')
            ->join('academy_years fy', 'fy.id = r.from_academy_year_id', 'left')
            ->join('academy_years ty', 'ty.id = r.to_academy_year_id', 'left')
            ->where('r.fk_branchID', $branchId);
        if (isset($filters['status'])) {
            $this->db->where('r.status', $filters['status']);
        }

        return $this->db->order_by('r.code', 'ASC')->order_by('r.version', 'DESC')->get()->result_array();
    }

    public function findRegulation(int $branchId, int $id): ?array
    {
        $row = $this->db->select('r.*, fy.name AS from_academy_year_name, fy.start_date AS from_start, ty.name AS to_academy_year_name, ty.start_date AS to_start')
            ->from(self::REGULATIONS . ' r')
            ->join('academy_years fy', 'fy.id = r.from_academy_year_id', 'left')
            ->join('academy_years ty', 'ty.id = r.to_academy_year_id', 'left')
            ->where('r.id', $id)->where('r.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    public function nextRegulationVersion(int $branchId, string $code): int
    {
        $row = $this->db->select_max('version', 'v')->where('fk_branchID', $branchId)->where('code', $code)->get(self::REGULATIONS)->row_array();

        return (int) ($row['v'] ?? 0) + 1;
    }

    public function insertRegulation(array $row): int
    {
        $this->db->insert(self::REGULATIONS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateRegulation(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::REGULATIONS, $row);
    }

    /** Status change from the approval engine, limited to the branch. */
    public function setRegulationStatus(int $branchId, int $id, array $row): void
    {
        $this->db->where('id', $id)->where('fk_branchID', $branchId)->update(self::REGULATIONS, $row);
    }

    public function deleteRegulation(int $id): void
    {
        $this->db->where('id', $id)->delete(self::REGULATIONS);
    }

    public function grades(int $regulationId): array
    {
        return $this->db->where('regulation_id', $regulationId)->order_by('sort_order', 'ASC')->order_by('grade_point', 'DESC')->get(self::GRADES)->result_array();
    }

    public function replaceGrades(int $regulationId, array $rows): void
    {
        $this->db->where('regulation_id', $regulationId)->delete(self::GRADES);
        foreach ($rows as $row) {
            $this->db->insert(self::GRADES, $row + ['regulation_id' => $regulationId]);
        }
    }

    /** Division / class bands of a regulation (U5c, migration 011); null before that migration. */
    public function divisions(int $regulationId): ?array
    {
        if (!$this->db->table_exists('uni_regulation_divisions')) {
            return null;
        }

        return $this->db->where('regulation_id', $regulationId)->order_by('min_cgpa', 'DESC')->order_by('sort_order', 'ASC')->get('uni_regulation_divisions')->result_array();
    }

    public function replaceDivisions(int $regulationId, array $rows): void
    {
        if (!$this->db->table_exists('uni_regulation_divisions')) {
            return;
        }
        $this->db->where('regulation_id', $regulationId)->delete('uni_regulation_divisions');
        foreach ($rows as $row) {
            $this->db->insert('uni_regulation_divisions', $row + ['regulation_id' => $regulationId]);
        }
    }

    public function schemeCountForRegulation(int $regulationId): int
    {
        return $this->db->where('regulation_id', $regulationId)->count_all_results(self::SCHEMES);
    }

    // --------------------------------------------------------------- courses

    public function courses(int $branchId, array $filters): array
    {
        $this->db->select('c.*, u.name AS org_unit_name, sb.name AS subject_name')->from(self::COURSES . ' c')
            ->join(self::UNITS . ' u', 'u.id = c.org_unit_id', 'left')
            ->join('subjects sb', 'sb.id = c.subject_id', 'left')
            ->where('c.fk_branchID', $branchId);
        foreach (['status', 'course_type', 'org_unit_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('c.' . $key, $filters[$key]);
            }
        }
        if (isset($filters['q'])) {
            $this->db->group_start()->like('c.code', $filters['q'])->or_like('c.title', $filters['q'])->group_end();
        }

        return $this->db->order_by('c.code', 'ASC')->limit(500)->get()->result_array();
    }

    public function findCourse(int $branchId, int $id): ?array
    {
        $row = $this->db->select('c.*, u.name AS org_unit_name, sb.name AS subject_name')->from(self::COURSES . ' c')
            ->join(self::UNITS . ' u', 'u.id = c.org_unit_id', 'left')
            ->join('subjects sb', 'sb.id = c.subject_id', 'left')
            ->where('c.id', $id)->where('c.fk_branchID', $branchId)->get()->row_array();

        return $row ?: null;
    }

    /** @param list<int> $ids  @return array<int,array> id => course row of this branch */
    public function coursesByIds(int $branchId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->where('fk_branchID', $branchId)->where_in('id', $ids)->get(self::COURSES)->result_array() as $row) {
            $out[(int) $row['id']] = $row;
        }

        return $out;
    }

    public function subjectLinkedCourse(int $subjectId, int $excludeId): ?array
    {
        $row = $this->db->select('id, code')->where('subject_id', $subjectId)->where('id !=', $excludeId)->limit(1)->get(self::COURSES)->row_array();

        return $row ?: null;
    }

    public function insertCourse(array $row): int
    {
        $this->db->insert(self::COURSES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateCourse(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::COURSES, $row);
    }

    public function deleteCourse(int $id): void
    {
        $this->db->where('id', $id)->delete(self::COURSES);
    }

    public function prerequisites(int $courseId): array
    {
        return $this->db->select('p.prerequisite_course_id AS course_id, p.kind, c.code, c.title')->from(self::PREREQS . ' p')
            ->join(self::COURSES . ' c', 'c.id = p.prerequisite_course_id')
            ->where('p.course_id', $courseId)->order_by('c.code', 'ASC')->get()->result_array();
    }

    /** 'pass' edges of the branch: course_id => list of prerequisite ids (for cycle checks). */
    public function passPrerequisiteGraph(int $branchId): array
    {
        $graph = [];
        $rows = $this->db->select('p.course_id, p.prerequisite_course_id')->from(self::PREREQS . ' p')
            ->join(self::COURSES . ' c', 'c.id = p.course_id')
            ->where('c.fk_branchID', $branchId)->where('p.kind', 'pass')->get()->result_array();
        foreach ($rows as $row) {
            $graph[(int) $row['course_id']][] = (int) $row['prerequisite_course_id'];
        }

        return $graph;
    }

    public function replacePrerequisites(int $courseId, array $rows): void
    {
        $this->db->where('course_id', $courseId)->delete(self::PREREQS);
        foreach ($rows as $row) {
            $this->db->insert(self::PREREQS, ['course_id' => $courseId, 'prerequisite_course_id' => $row['course_id'], 'kind' => $row['kind']]);
        }
    }

    /**
     * Where a course is used: schemes (with status) through slots or baskets,
     * and courses that list it as a prerequisite.
     */
    public function courseUsage(int $courseId): array
    {
        $viaSlots = $this->db->select('s.id, s.code, s.status')->from(self::SLOTS . ' sl')
            ->join(self::SEMESTERS . ' se', 'se.id = sl.scheme_semester_id')
            ->join(self::SCHEMES . ' s', 's.id = se.scheme_id')
            ->where('sl.course_id', $courseId)->get()->result_array();
        $viaBaskets = $this->db->select('s.id, s.code, s.status')->from(self::BASKET_COURSES . ' bc')
            ->join(self::BASKETS . ' b', 'b.id = bc.basket_id')
            ->join(self::SCHEMES . ' s', 's.id = b.scheme_id')
            ->where('bc.course_id', $courseId)->get()->result_array();
        $schemes = [];
        foreach (array_merge($viaSlots, $viaBaskets) as $row) {
            $schemes[(int) $row['id']] = ['id' => (int) $row['id'], 'code' => $row['code'], 'status' => $row['status']];
        }
        ksort($schemes);
        $requiredBy = (int) $this->db->where('prerequisite_course_id', $courseId)->count_all_results(self::PREREQS);
        $exams = 0;
        foreach (['univexam_papers', 'univexam_form_courses', 'univexam_internal_sheets'] as $table) {
            if ($this->db->table_exists($table)) {
                $exams += (int) $this->db->where('course_id', $courseId)->count_all_results($table);
            }
        }

        return ['schemes' => array_values($schemes), 'required_by' => $requiredBy, 'exams' => $exams];
    }

    // --------------------------------------------------------------- schemes

    public function schemes(int $branchId, array $filters): array
    {
        $this->db->select('s.*, p.code AS programme_code, p.name AS programme_name, r.code AS regulation_code, r.version AS regulation_version, fy.name AS from_academy_year_name, ty.name AS to_academy_year_name')
            ->from(self::SCHEMES . ' s')
            ->join(self::PROGRAMMES . ' p', 'p.id = s.programme_id')
            ->join(self::REGULATIONS . ' r', 'r.id = s.regulation_id')
            ->join('academy_years fy', 'fy.id = s.from_academy_year_id', 'left')
            ->join('academy_years ty', 'ty.id = s.to_academy_year_id', 'left')
            ->where('s.fk_branchID', $branchId);
        foreach (['id', 'status', 'programme_id', 'regulation_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('s.' . $key, $filters[$key]);
            }
        }

        return $this->db->order_by('p.code', 'ASC')->order_by('fy.start_date', 'DESC')->get()->result_array();
    }

    public function findScheme(int $branchId, int $id): ?array
    {
        $rows = $this->schemes($branchId, ['id' => $id]);

        return $rows[0] ?? null;
    }

    public function insertScheme(array $row): int
    {
        $this->db->insert(self::SCHEMES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateScheme(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::SCHEMES, $row);
    }

    public function setSchemeStatus(int $branchId, int $id, array $row): void
    {
        $this->db->where('id', $id)->where('fk_branchID', $branchId)->update(self::SCHEMES, $row);
    }

    /** Deletes a scheme: semesters first (their slots go with them), then the scheme (baskets and exits cascade). */
    public function deleteScheme(int $id): void
    {
        $this->db->where('scheme_id', $id)->delete(self::SEMESTERS);
        $this->db->where('id', $id)->delete(self::SCHEMES);
    }

    public function semesters(int $schemeId): array
    {
        return $this->db->where('scheme_id', $schemeId)->order_by('semester_no', 'ASC')->get(self::SEMESTERS)->result_array();
    }

    public function slots(int $schemeId): array
    {
        return $this->db->select('sl.*, se.semester_no, c.code AS course_code, c.title AS course_title, c.credits AS course_credits, c.is_credit_bearing, c.course_type, c.status AS course_status, b.code AS basket_code')
            ->from(self::SLOTS . ' sl')
            ->join(self::SEMESTERS . ' se', 'se.id = sl.scheme_semester_id')
            ->join(self::COURSES . ' c', 'c.id = sl.course_id', 'left')
            ->join(self::BASKETS . ' b', 'b.id = sl.basket_id', 'left')
            ->where('se.scheme_id', $schemeId)->order_by('se.semester_no', 'ASC')->order_by('sl.slot_no', 'ASC')->get()->result_array();
    }

    public function baskets(int $schemeId): array
    {
        return $this->db->where('scheme_id', $schemeId)->order_by('code', 'ASC')->get(self::BASKETS)->result_array();
    }

    public function basketCourses(int $schemeId): array
    {
        return $this->db->select('bc.basket_id, bc.course_id, bc.capacity, c.code, c.title, c.credits, c.is_credit_bearing, c.course_type, c.status AS course_status')
            ->from(self::BASKET_COURSES . ' bc')
            ->join(self::BASKETS . ' b', 'b.id = bc.basket_id')
            ->join(self::COURSES . ' c', 'c.id = bc.course_id')
            ->where('b.scheme_id', $schemeId)->order_by('c.code', 'ASC')->get()->result_array();
    }

    public function exitAwards(int $schemeId): array
    {
        return $this->db->where('scheme_id', $schemeId)->order_by('after_semester_no', 'ASC')->get(self::EXITS)->result_array();
    }

    /**
     * Replaces the whole structure of a draft scheme. Slots point at baskets
     * by basket code (ids are new after the replace).
     */
    public function replaceStructure(int $schemeId, array $semesters, array $baskets, array $exits): void
    {
        $this->db->where('scheme_id', $schemeId)->delete(self::SEMESTERS);
        $this->db->where('scheme_id', $schemeId)->delete(self::BASKETS);
        $this->db->where('scheme_id', $schemeId)->delete(self::EXITS);
        $basketIds = [];
        foreach ($baskets as $basket) {
            $this->db->insert(self::BASKETS, ['scheme_id' => $schemeId, 'code' => $basket['code'], 'name' => $basket['name'], 'choose_count' => $basket['choose_count']]);
            $basketIds[$basket['code']] = (int) $this->db->insert_id();
            foreach ($basket['courses'] as $course) {
                $this->db->insert(self::BASKET_COURSES, ['basket_id' => $basketIds[$basket['code']], 'course_id' => $course['course_id'], 'capacity' => $course['capacity']]);
            }
        }
        foreach ($semesters as $semester) {
            $this->db->insert(self::SEMESTERS, ['scheme_id' => $schemeId, 'semester_no' => $semester['semester_no'], 'min_credits' => $semester['min_credits'], 'max_credits' => $semester['max_credits']]);
            $semesterId = (int) $this->db->insert_id();
            foreach ($semester['slots'] as $slot) {
                $this->db->insert(self::SLOTS, [
                    'scheme_semester_id' => $semesterId, 'slot_no' => $slot['slot_no'], 'course_id' => $slot['course_id'],
                    'basket_id' => $slot['basket_code'] === null ? null : $basketIds[$slot['basket_code']],
                    'track' => $slot['track'], 'is_mandatory' => $slot['is_mandatory'],
                ]);
            }
        }
        foreach ($exits as $exit) {
            $this->db->insert(self::EXITS, $exit + ['scheme_id' => $schemeId]);
        }
    }

    public function transaction(callable $work)
    {
        $this->db->trans_begin();
        try {
            $result = $work();
            if ($this->db->trans_status() === false) {
                throw new RuntimeException('Database error while saving the curriculum.');
            }
            $this->db->trans_commit();

            return $result;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
    }
}
