<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityStudentSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';

/**
 * Semester and course registration (module U3, design
 * docs/university/E3_U3_Student_Lifecycle_Design.html).
 *
 * - One registration per student per academic year + term (odd / even).
 * - The student is placed in the class mapped to the semester (U2) and the
 *   legacy student_session row follows (E3-Q3): same academic year = the
 *   row's class / section is updated; a new academic year = the old row
 *   becomes Promoted and a new Active row is added, with a student_history
 *   row, as the Promote screen does. What was changed is stored on the
 *   registration, so a cancel undoes exactly that.
 * - Fixed courses of the semester are added automatically; electives come
 *   from the scheme's baskets with seat caps checked under a row lock.
 * - Fee clearance is recorded (E3-Q4): the registration is provisional
 *   until fees are cleared or waived.
 * - Failed checks are hard (cannot register) or overridable by the
 *   administrator with a reason, which is stored and audited.
 * - U4 (E4-Q2): once a term calendar is published, registering outside its
 *   registration window and adding / dropping courses after its add/drop
 *   date fail with WINDOW_CLOSED (administrator override with a reason).
 * - U4 (E4-Q4): every change keeps the legacy "subject not assigned" list
 *   right for the student's elective subjects, so lecture attendance, exam
 *   lists and report cards show only the students who chose an elective.
 */
class UniversityRegistrationService
{
    use UniversityStudentSupport;

    public const TERMS = ['odd', 'even'];
    public const FEE_STATUSES = ['pending', 'cleared', 'waived'];
    public const REG_STATUSES = ['provisional', 'registered', 'completed', 'cancelled'];
    public const EXTRA_KINDS = ['backlog', 'additional', 'audit'];
    public const OVERRIDABLE = ['TERM_PARITY', 'MAX_DURATION', 'SEAT_FULL', 'PREREQUISITE', 'COREQUISITE', 'WINDOW_CLOSED', 'NOT_PROMOTED', 'STUDENT_SUSPENDED', 'AFFIDAVIT_MISSING'];

    private const LEAVING = ['dropped', 'transferred_out', 'migrated_out', 'passed_out', 'exited', 'cancelled'];
    private const MAX_BULK = 500;
    private const MAX_COURSES = 30;
    private const MAX_PAGE = 200;

    private $model;
    private UniversityScopeService $scopes;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** U7 fee demands (UniversityFeeDemandService), when wired by the controller. */
    private $fees = null;

    public function __construct($model, UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
    }

    /**
     * U7 (E6-Q8): once student finance is live, a new registration raises its fee demand, fee status follows the demand, and a cancelled
     * registration cancels its unpaid demand.
     */
    public function withFees($fees): self
    {
        $this->fees = $fees;

        return $this;
    }

    // ------------------------------------------------------------- reading

    /** Filters: academy_year_id, term, class_id, section_id, programme_id, status, fee_status, semester_no, student_academic_id, limit, offset */
    public function registrations(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        foreach (['academy_year_id', 'class_id', 'section_id', 'programme_id', 'semester_no', 'student_academic_id'] as $key) {
            if (($id = $this->positiveInt($filters[$key] ?? null)) !== null) {
                $clean[$key] = $id;
            }
        }
        foreach (['term' => self::TERMS, 'status' => self::REG_STATUSES, 'fee_status' => self::FEE_STATUSES] as $key => $allowed) {
            if (in_array($filters[$key] ?? null, $allowed, true)) {
                $clean[$key] = $filters[$key];
            }
        }
        $limit = min(self::MAX_PAGE, $this->positiveInt($filters['limit'] ?? null) ?? 50);
        $offset = is_numeric($filters['offset'] ?? null) ? max(0, (int) $filters['offset']) : 0;
        $page = $this->model->registrations($actor['branch_id'], $clean, $this->unitScope($actor), $limit, $offset);

        return ['total' => $page['total'], 'limit' => $limit, 'offset' => $offset, 'rows' => array_map(fn ($r) => $this->presentRegistration($r, null), $page['rows'])];
    }

    public function registrationDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $row = $this->requireRegistration($actor, $id);
        $courses = $this->model->courseRegistrations([$id]);

        return $this->presentRegistration($row, $courses) + ['issues' => $this->issues($row, $courses)];
    }

    private function requireRegistration(array $actor, int $id): array
    {
        $row = $id > 0 ? $this->model->findRegistration($actor['branch_id'], $id) : null;
        if ($row === null) {
            throw UniversityException::notFound('Semester registration not found.');
        }
        $this->assertInScope($actor, (int) $row['org_unit_id']);

        return $row;
    }

    private function presentRegistration(array $r, ?array $courses): array
    {
        $out = [
            'id' => (int) $r['id'], 'student_academic_id' => (int) $r['student_academic_id'], 'student_id' => (int) $r['student_id'],
            'enrolment_no' => $r['enrolment_no'], 'name' => $this->name($r), 'programme_code' => $r['programme_code'],
            'academy_year_id' => (int) $r['academy_year_id'], 'academy_year_name' => $r['academy_year_name'], 'term' => $r['term'],
            'semester_no' => (int) $r['semester_no'], 'attempt' => (int) $r['attempt'], 'kind' => $r['kind'],
            'class_id' => (int) $r['class_id'], 'class_name' => $r['class_name'],
            'section_id' => $r['section_id'] === null ? null : (int) $r['section_id'], 'section_name' => $r['section_name'],
            'status' => $r['status'], 'fee_status' => $r['fee_status'], 'fee_note' => $r['fee_note'], 'fee_updated_at' => $r['fee_updated_at'],
            'total_credits' => $r['total_credits'], 'overridden_checks' => $r['overridden_checks'] === null || $r['overridden_checks'] === '' ? [] : explode(',', $r['overridden_checks']),
            'override_reason' => $r['override_reason'], 'cancel_reason' => $r['cancel_reason'], 'placement' => $r['placement'],
            'created_at' => $r['created_at'],
        ];
        if ($courses !== null) {
            $out['courses'] = array_map(static fn ($c) => [
                'id' => (int) $c['id'], 'course_id' => (int) $c['course_id'], 'course_code' => $c['course_code'], 'course_title' => $c['course_title'],
                'kind' => $c['kind'], 'credits' => $c['credits'], 'is_credit_bearing' => (int) $c['is_credit_bearing'] === 1,
                'basket_id' => $c['basket_id'] === null ? null : (int) $c['basket_id'], 'basket_code' => $c['basket_code'],
                'scheme_slot_id' => $c['scheme_slot_id'] === null ? null : (int) $c['scheme_slot_id'], 'status' => $c['status'], 'drop_reason' => $c['drop_reason'],
            ], $courses);
        }

        return $out;
    }

    /** Warnings on a registration: credit limits and elective choices still open. */
    private function issues(array $reg, array $courses): array
    {
        if (in_array($reg['status'], ['cancelled'], true)) {
            return [];
        }
        $issues = [];
        $semester = $this->model->schemeSemesterById((int) $reg['scheme_semester_id']);
        $total = self::scaled((string) $reg['total_credits'], 1);
        if ($semester !== null && $semester['min_credits'] !== null && $total < self::scaled((string) $semester['min_credits'], 1)) {
            $issues[] = ['level' => 'warning', 'code' => 'CREDITS_LOW', 'message' => 'Credits ' . $reg['total_credits'] . ' are below the semester minimum ' . $semester['min_credits'] . '.'];
        }
        if ($semester !== null && $semester['max_credits'] !== null && $total > self::scaled((string) $semester['max_credits'], 1)) {
            $issues[] = ['level' => 'warning', 'code' => 'CREDITS_HIGH', 'message' => 'Credits ' . $reg['total_credits'] . ' are above the semester maximum ' . $semester['max_credits'] . '.'];
        }
        if ($semester !== null) {
            foreach ($this->basketsOf($this->model->slots((int) $semester['id']), (string) $reg['nep_track']) as $basketId => $basket) {
                $picked = count(array_filter($courses, static fn ($c) => (int) $c['basket_id'] === $basketId && $c['status'] === 'registered'));
                if ($picked < $basket['max_picks']) {
                    $issues[] = ['level' => 'warning', 'code' => 'ELECTIVES_PENDING', 'message' => 'Choose ' . ($basket['max_picks'] - $picked) . ' more from ' . $basket['code'] . ' (' . $basket['name'] . ').'];
                }
            }
        }
        if ($reg['fee_status'] === 'pending') {
            $issues[] = ['level' => 'warning', 'code' => 'FEES_PENDING', 'message' => 'Fees are not cleared yet; the registration is provisional.'];
        }

        return $issues;
    }

    // ---------------------------------------------------------- eligibility

    /**
     * Preview of the next registration without saving anything.
     * {academy_year_id, term, repeat?}
     */
    public function eligibility(array $actor, int $academicId, array $input): array
    {
        $this->assertReady($actor);
        $academic = $this->requireAcademic($actor, $academicId);
        [$year, $term] = $this->yearTerm($actor, $input);
        $plan = $this->basePlan($actor, $academic, $year, $term, $this->flag($input['repeat'] ?? null, false) === 1);
        $baskets = [];
        foreach ($plan['baskets'] as $basketId => $basket) {
            $baskets[] = [
                'basket_id' => $basketId, 'code' => $basket['code'], 'name' => $basket['name'], 'choose' => $basket['max_picks'],
                'courses' => array_map(fn ($c) => [
                    'course_id' => (int) $c['course_id'], 'code' => $c['code'], 'title' => $c['title'], 'credits' => $c['credits'],
                    'capacity' => $c['capacity'] === null ? null : (int) $c['capacity'],
                    'seats_left' => $c['capacity'] === null ? null : max(0, (int) $c['capacity'] - $this->model->seatsTaken($basketId, (int) $c['course_id'], (int) $year['id'], $term)),
                ], array_values($basket['courses'])),
            ];
        }

        return [
            'student_academic_id' => $academicId, 'academy_year_id' => (int) $year['id'], 'term' => $term,
            'semester_no' => $plan['semester_no'], 'kind' => $plan['kind'], 'attempt' => $plan['attempt'],
            'class_id' => $plan['class_id'], 'class_name' => $plan['class_id'] === null ? null : $this->model->className($plan['class_id']),
            'sections' => $plan['sections'], 'default_section_id' => $plan['default_section_id'],
            'core_courses' => array_map(static fn ($s) => ['scheme_slot_id' => (int) $s['id'], 'course_id' => (int) $s['course_id'], 'code' => $s['course_code'], 'title' => $s['course_title'], 'credits' => $s['credits'], 'track' => $s['track']], $plan['core']),
            'baskets' => $baskets,
            'eligible' => $plan['hard'] === [],
            'checks' => array_merge(
                array_map(static fn ($c) => $c + ['overridable' => false], $plan['hard']),
                array_map(static fn ($c) => $c + ['overridable' => true], $plan['soft'])
            ),
        ];
    }

    /** @return array{0: array, 1: string} */
    private function yearTerm(array $actor, array $input): array
    {
        $errors = [];
        $year = $this->academyYearOf($actor, $input['academy_year_id'] ?? null, 'academy_year_id', $errors, false);
        $term = $this->choice($input['term'] ?? null, self::TERMS, 'term', $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$year, $term];
    }

    private static function termKey(string $yearStart, string $term): string
    {
        return $yearStart . ($term === 'odd' ? '1' : '2');
    }

    /**
     * Semester, kind, attempt, class and courses of the next registration,
     * with the checks that do not depend on the chosen electives.
     * hard = cannot register; soft = the administrator may override.
     */
    private function basePlan(array $actor, array $academic, array $year, string $term, bool $repeat): array
    {
        $hard = [];
        $soft = [];
        $branch = $actor['branch_id'];
        if (in_array($academic['status'], self::LEAVING, true)) {
            $hard[] = ['code' => 'NOT_ACTIVE', 'message' => 'The student is ' . str_replace('_', ' ', $academic['status']) . '. Readmit the student first.'];
        }
        $history = $this->model->registrationsOf((int) $academic['id']);
        $active = array_values(array_filter($history, static fn ($r) => $r['status'] !== 'cancelled'));
        $last = $active === [] ? null : $active[count($active) - 1];
        $key = self::termKey((string) $year['start_date'], $term);
        if ($last !== null && self::termKey((string) $last['year_start'], (string) $last['term']) >= $key) {
            $hard[] = ['code' => 'TERM_ORDER', 'message' => 'The student is already registered for ' . $last['academy_year_name'] . ' ' . $last['term'] . ' term (semester ' . $last['semester_no'] . '). Register for a later term.'];
        }
        $current = $academic['current_semester_no'] === null ? null : (int) $academic['current_semester_no'];
        $forcedRepeat = in_array($academic['status'], ['detained', 'year_back'], true);
        $repeat = $repeat || $forcedRepeat;
        if ($repeat && $current === null) {
            $hard[] = ['code' => 'NOTHING_TO_REPEAT', 'message' => 'The student has not reached a semester yet, so there is nothing to repeat.'];
        }
        $semesterNo = $repeat ? (int) $current : ($current === null ? (int) $academic['entry_semester_no'] : $current + 1);
        $attempt = 1 + count(array_filter($active, static fn ($r) => (int) $r['semester_no'] === $semesterNo));
        $events = $this->model->statusHistory((int) $academic['id']);
        $lastEvent = $events === [] ? null : $events[count($events) - 1];
        $readmitted = $lastEvent !== null && $lastEvent['event'] === 'readmitted' && ($last === null || $lastEvent['created_at'] >= $last['created_at']);
        $kind = $readmitted ? 'readmission' : ($repeat ? 'repeat' : ($active === [] && $academic['entry_type'] !== 'regular' ? 'lateral' : 'regular'));

        $scheme = $this->model->scheme($branch, (int) $academic['scheme_id']);
        if ($scheme === null || !in_array($scheme['status'], ['approved', 'archived'], true)) {
            $hard[] = ['code' => 'SCHEME_NOT_APPROVED', 'message' => 'The student\'s scheme is not approved.'];
        }
        $schemeSemester = $this->model->schemeSemester((int) $academic['scheme_id'], max(1, $semesterNo));
        if ($schemeSemester === null) {
            $hard[] = ['code' => 'SEMESTER_NOT_IN_SCHEME', 'message' => 'Scheme ' . $academic['scheme_code'] . ' has no semester ' . $semesterNo . '. If the student has finished, mark them passed out.'];
        }
        $classId = $this->model->classForSemester((int) $academic['programme_id'], max(1, $semesterNo));
        if ($classId === null) {
            $hard[] = ['code' => 'NOT_MAPPED', 'message' => 'Semester ' . $semesterNo . ' of ' . $academic['programme_code'] . ' has no class. Map it under Programmes → classes.'];
        }
        $row = $this->model->currentSessionRow((int) $academic['student_id']);
        if ($row !== null && $row['year_start'] !== null && $row['year_start'] > $year['start_date']) {
            $hard[] = ['code' => 'YEAR_BEFORE_PLACEMENT', 'message' => 'The student is already placed in a later academic year.'];
        }
        $soft = array_merge($soft, $this->windowChecks($actor, (int) $academic['programme_id'], (int) $year['id'], $term, 'register'));
        $soft = array_merge($soft, $this->welfareChecks($actor, $academic, (int) $year['id']));
        if (($semesterNo % 2 === 1) !== ($term === 'odd')) {
            $soft[] = ['code' => 'TERM_PARITY', 'message' => 'Semester ' . $semesterNo . ' is normally taken in the ' . ($semesterNo % 2 === 1 ? 'odd' : 'even') . ' term.'];
        }
        $previous = !$repeat && $semesterNo > 1 ? $this->model->semesterResult((int) $academic['id'], $semesterNo - 1) : null;
        if ($previous !== null && (int) $previous['promoted'] === 0 && $previous['result'] !== 'withheld') {
            $soft[] = ['code' => 'NOT_PROMOTED', 'message' => 'The semester ' . ($semesterNo - 1) . ' result is ' . $previous['result'] . ', so the student is not promoted to semester ' . $semesterNo . '.'];
        }
        $max = $academic['max_duration_semesters'] === null ? null : (int) $academic['max_duration_semesters'];
        if ($max !== null) {
            $start = $active === [] ? $semesterNo : (int) $active[0]['semester_no'];
            $used = count($active) + max(0, $start - (int) $academic['entry_semester_no']) + 1;
            if ($used > $max - ((int) $academic['entry_semester_no'] - 1)) {
                $soft[] = ['code' => 'MAX_DURATION', 'message' => 'This would be term ' . $used . ', beyond the maximum duration of ' . $academic['programme_code'] . '.'];
            }
        }

        $slots = $schemeSemester === null ? [] : array_values(array_filter($this->model->slots((int) $schemeSemester['id']),
            static fn ($s) => $s['track'] === 'common' || $s['track'] === $academic['nep_track']));
        $sections = $classId === null ? [] : $this->model->classSections($classId);
        $sectionIds = array_column($sections, 'section_id');
        $default = null;
        if ($row !== null && $row['section_id'] !== null && in_array((int) $row['section_id'], $sectionIds, true)) {
            $default = (int) $row['section_id'];
        } elseif (count($sectionIds) === 1) {
            $default = $sectionIds[0];
        }

        return [
            'semester_no' => $semesterNo, 'kind' => $kind, 'attempt' => $attempt, 'repeat' => $repeat, 'forced_repeat' => $forcedRepeat,
            'scheme_semester' => $schemeSemester, 'class_id' => $classId, 'sections' => $sections, 'default_section_id' => $default,
            'core' => array_values(array_filter($slots, static fn ($s) => $s['course_id'] !== null)),
            'baskets' => $this->basketsOf($slots, (string) $academic['nep_track']), 'session_row' => $row, 'last' => $last,
            'hard' => $hard, 'soft' => $soft,
        ];
    }

    /** Baskets used by the slots: basket id => {code, name, max_picks, courses[course_id => row]} */
    private function basketsOf(array $slots, string $track): array
    {
        $baskets = [];
        foreach ($slots as $slot) {
            if ($slot['basket_id'] === null || ($slot['track'] !== 'common' && $slot['track'] !== $track)) {
                continue;
            }
            $id = (int) $slot['basket_id'];
            if (!isset($baskets[$id])) {
                $courses = [];
                foreach ($this->model->basketCourses($id) as $c) {
                    $courses[(int) $c['course_id']] = $c;
                }
                $baskets[$id] = ['code' => $slot['basket_code'], 'name' => $slot['basket_name'], 'max_picks' => 0, 'slot_id' => (int) $slot['id'], 'courses' => $courses];
            }
            $baskets[$id]['max_picks'] += (int) $slot['choose_count'];
        }

        return $baskets;
    }

    /**
     * Validates electives [{basket_id, course_id}] and extra courses
     * [{course_id, kind}] against the plan and what is already registered.
     *
     * @param array<int, array> $existing course_id => course registration (registered)
     * @return array{rows: list<array>, soft: list<array>}
     */
    private function courseRows(array $actor, array $academic, array $plan, array $year, string $term, $electives, $extras, array $existing, ?int $registrationId): array
    {
        $errors = [];
        $rows = [];
        $soft = [];
        $taken = array_fill_keys(array_keys($existing), true);
        $picks = [];
        foreach ($existing as $c) {
            if ($c['basket_id'] !== null) {
                $picks[(int) $c['basket_id']] = ($picks[(int) $c['basket_id']] ?? 0) + 1;
            }
        }
        if ($electives !== null && (!is_array($electives) || !array_is_list($electives) || count($electives) > self::MAX_COURSES)) {
            throw UniversityException::validation(['electives' => 'Send a list of up to ' . self::MAX_COURSES . ' {basket_id, course_id}.']);
        }
        foreach (array_values($electives ?? []) as $i => $pick) {
            $f = 'electives.' . $i;
            $basketId = $this->positiveInt($pick['basket_id'] ?? null);
            $courseId = $this->positiveInt($pick['course_id'] ?? null);
            $basket = $basketId === null ? null : ($plan['baskets'][$basketId] ?? null);
            if ($basket === null) {
                $errors[$f . '.basket_id'] = 'Choose a basket of semester ' . $plan['semester_no'] . '.';
                continue;
            }
            $course = $courseId === null ? null : ($basket['courses'][$courseId] ?? null);
            if ($course === null) {
                $errors[$f . '.course_id'] = 'Choose a course of basket ' . $basket['code'] . '.';
                continue;
            }
            if (isset($taken[$courseId])) {
                $errors[$f . '.course_id'] = $course['code'] . ' is already registered.';
                continue;
            }
            $picks[$basketId] = ($picks[$basketId] ?? 0) + 1;
            if ($picks[$basketId] > $basket['max_picks']) {
                $errors[$f . '.course_id'] = 'Basket ' . $basket['code'] . ' allows ' . $basket['max_picks'] . ' choice(s).';
                continue;
            }
            if ($course['status'] !== 'active') {
                $errors[$f . '.course_id'] = $course['code'] . ' is inactive.';
                continue;
            }
            if ($course['capacity'] !== null && $this->model->seatsTaken($basketId, $courseId, (int) $year['id'], $term, $registrationId) >= (int) $course['capacity']) {
                $soft[] = ['code' => 'SEAT_FULL', 'message' => $course['code'] . ' has no seats left (' . (int) $course['capacity'] . ').'];
            }
            $taken[$courseId] = true;
            $rows[] = ['course_id' => $courseId, 'scheme_slot_id' => $basket['slot_id'], 'basket_id' => $basketId, 'kind' => 'elective', 'credits' => (string) $course['credits'], 'is_credit_bearing' => (int) $course['is_credit_bearing'], 'code' => $course['code'], 'capacity' => $course['capacity']];
        }
        if ($extras !== null && (!is_array($extras) || !array_is_list($extras) || count($extras) > self::MAX_COURSES)) {
            throw UniversityException::validation(['courses' => 'Send a list of up to ' . self::MAX_COURSES . ' {course_id, kind}.']);
        }
        $earlier = $extras ? $this->model->earlierCourseIds((int) $academic['id'], $registrationId) : [];
        foreach (array_values($extras ?? []) as $i => $extra) {
            $f = 'courses.' . $i;
            $kind = $this->choice($extra['kind'] ?? null, self::EXTRA_KINDS, $f . '.kind', $errors);
            $courseId = $this->positiveInt($extra['course_id'] ?? null);
            $course = $courseId === null ? null : $this->model->course($actor['branch_id'], $courseId);
            if ($course === null || $course['status'] !== 'active') {
                $errors[$f . '.course_id'] = 'Choose an active course.';
                continue;
            }
            if (isset($taken[$courseId])) {
                $errors[$f . '.course_id'] = $course['code'] . ' is already registered.';
                continue;
            }
            if ($kind === 'backlog' && !in_array($courseId, $earlier, true)) {
                $errors[$f . '.course_id'] = 'A backlog course must be one the student took in an earlier semester.';
                continue;
            }
            $taken[$courseId] = true;
            if ($kind !== null) {
                $rows[] = ['course_id' => $courseId, 'scheme_slot_id' => null, 'basket_id' => null, 'kind' => $kind, 'credits' => (string) $course['credits'], 'is_credit_bearing' => (int) $course['is_credit_bearing'], 'code' => $course['code'], 'capacity' => null];
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return ['rows' => $rows, 'soft' => $soft];
    }

    /** Prerequisite (taken earlier) and co-requisite (taken earlier or now) checks of new courses. */
    private function requisiteChecks(array $academic, array $newCourseIds, array $allCourseIds, ?int $registrationId): array
    {
        $soft = [];
        $earlier = $this->model->earlierCourseIds((int) $academic['id'], $registrationId);
        foreach ($this->model->prerequisites($newCourseIds) as $p) {
            $pre = (int) $p['prerequisite_course_id'];
            if ($p['kind'] === 'pass' && !in_array($pre, $earlier, true)) {
                $soft[] = ['code' => 'PREREQUISITE', 'message' => 'Course id ' . (int) $p['course_id'] . ' needs ' . $p['prerequisite_code'] . ' first.'];
            }
            if ($p['kind'] === 'corequisite' && !in_array($pre, $earlier, true) && !in_array($pre, $allCourseIds, true)) {
                $soft[] = ['code' => 'COREQUISITE', 'message' => 'Course id ' . (int) $p['course_id'] . ' must be taken with ' . $p['prerequisite_code'] . '.'];
            }
        }

        return $soft;
    }

    /**
     * Soft failures must all be overridden by the administrator with a
     * reason; returns [checks, reason] to store (null when none).
     */
    private function applyOverride(array $actor, array $soft, $override): array
    {
        if ($soft === []) {
            return [null, null];
        }
        $codes = array_values(array_unique(array_column($soft, 'code')));
        $given = is_array($override) && is_array($override['checks'] ?? null) ? array_values(array_filter($override['checks'], 'is_string')) : [];
        $reason = is_array($override) && is_string($override['reason'] ?? null) ? trim($override['reason']) : '';
        if (array_diff($codes, $given) !== [] || $reason === '' || mb_strlen($reason) > 500 || empty($actor['is_admin'])) {
            throw new UniversityException(422, empty($actor['is_admin'])
                ? 'Some checks failed. Only the administrator can override them.'
                : 'Some checks failed. Override them with "override": {"checks": [...], "reason": "..."}.', 'NEEDS_OVERRIDE',
                array_map(static fn ($c) => ['field' => null, 'message' => $c['message'], 'code' => $c['code']], $soft));
        }

        return [implode(',', $codes), $reason];
    }

    private function assertNoHard(array $hard): void
    {
        if ($hard !== []) {
            throw new UniversityException(409, 'The student cannot be registered.', 'NOT_ELIGIBLE',
                array_map(static fn ($c) => ['field' => null, 'message' => $c['message'], 'code' => $c['code']], $hard));
        }
    }

    // --------------------------------------------------------- registration

    /**
     * {student_academic_id, academy_year_id, term, section_id?, repeat?,
     *  electives?: [{basket_id, course_id}], courses?: [{course_id, kind: backlog|additional|audit}],
     *  override?: {checks: [...], reason}}
     */
    public function register(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $academic = $this->requireAcademic($actor, (int) ($this->positiveInt($input['student_academic_id'] ?? null) ?? 0));
        [$year, $term] = $this->yearTerm($actor, $input);
        $plan = $this->basePlan($actor, $academic, $year, $term, $this->flag($input['repeat'] ?? null, false) === 1);
        $this->assertNoHard($plan['hard']);

        $errors = [];
        $sectionId = $this->positiveInt($input['section_id'] ?? null) ?? $plan['default_section_id'];
        if ($plan['sections'] !== [] && !in_array($sectionId, array_column($plan['sections'], 'section_id'), true)) {
            $errors['section_id'] = 'Choose a section of ' . $this->model->className((int) $plan['class_id']) . '.';
        }
        if ($plan['sections'] === []) {
            $sectionId = null;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $core = array_map(static fn ($s) => ['course_id' => (int) $s['course_id'], 'scheme_slot_id' => (int) $s['id'], 'basket_id' => null, 'kind' => 'core', 'credits' => (string) $s['credits'], 'is_credit_bearing' => (int) $s['is_credit_bearing'], 'code' => $s['course_code'], 'capacity' => null], $plan['core']);
        $existing = [];
        foreach ($core as $c) {
            $existing[$c['course_id']] = ['basket_id' => null];
        }
        $picked = $this->courseRows($actor, $academic, $plan, $year, $term, $input['electives'] ?? null, $input['courses'] ?? null, $existing, null);
        $rows = array_merge($core, $picked['rows']);
        $ids = array_column($rows, 'course_id');
        $soft = array_merge($plan['soft'], $picked['soft'], $this->requisiteChecks($academic, $ids, $ids, null));
        [$overridden, $reason] = $this->applyOverride($actor, $soft, $input['override'] ?? null);

        $feeWarning = null;
        $id = (int) $this->model->transaction(function () use ($actor, $academic, $plan, $year, $term, $sectionId, $rows, $overridden, $reason, &$feeWarning) {
            $locked = $this->model->lockAcademic($actor['branch_id'], (int) $academic['id']);
            if ($locked === null || $locked['status'] !== $academic['status'] || $locked['current_semester_no'] !== $academic['current_semester_no']) {
                throw UniversityException::conflict('The student record was changed by someone else. Reload and try again.', 'STALE');
            }
            $this->recheckSeats($rows, $year, $term, $overridden, null);
            $placement = $this->place($actor, $academic, $plan, $year, $sectionId);
            $id = $this->model->insertRegistration([
                'fk_branchID' => $actor['branch_id'], 'student_academic_id' => (int) $academic['id'], 'academy_year_id' => (int) $year['id'],
                'term' => $term, 'semester_no' => $plan['semester_no'], 'attempt' => $plan['attempt'], 'kind' => $plan['kind'],
                'scheme_semester_id' => (int) $plan['scheme_semester']['id'], 'class_id' => (int) $plan['class_id'], 'section_id' => $sectionId,
                'status' => 'provisional', 'fee_status' => 'pending', 'total_credits' => $this->totalCredits($rows),
                'prev_semester_no' => $academic['current_semester_no'] === null ? null : (int) $academic['current_semester_no'],
                'overridden_checks' => $overridden, 'override_reason' => $reason, 'registered_by' => $actor['id'],
            ] + $placement);
            foreach ($rows as $row) {
                $this->model->insertCourseRegistration([
                    'semester_registration_id' => $id, 'course_id' => $row['course_id'], 'scheme_slot_id' => $row['scheme_slot_id'],
                    'basket_id' => $row['basket_id'], 'kind' => $row['kind'], 'credits' => $row['credits'], 'registered_by' => $actor['id'],
                ]);
            }
            $this->syncElectiveList((int) $academic['id'], (int) $academic['student_id'], (int) $year['id']);
            if ($plan['last'] !== null && in_array($plan['last']['status'], ['provisional', 'registered'], true)) {
                $this->model->updateRegistration((int) $plan['last']['id'], ['status' => 'completed']);
            }
            $update = ['current_semester_no' => $plan['semester_no'], 'updated_by' => $actor['id']];
            if ($plan['forced_repeat']) {
                $update += ['status' => 'active', 'status_date' => ($this->today)()];
                $this->model->insertStatusEvent([
                    'student_academic_id' => (int) $academic['id'], 'event' => 'reinstated', 'from_status' => $academic['status'], 'to_status' => 'active',
                    'effective_date' => ($this->today)(), 'reason' => 'Registered again for semester ' . $plan['semester_no'] . ' (attempt ' . $plan['attempt'] . ')',
                    'actor_id' => $actor['id'], 'actor_type' => $this->actorType($actor),
                ]);
            }
            $this->model->updateAcademic((int) $academic['id'], $update);
            if ($this->fees !== null) {
                $feeWarning = $this->fees->onRegistrationCreated($actor, $id);
            }

            return $id;
        });
        $detail = $this->registrationDetail($actor, $id);
        if ($feeWarning !== null) {
            $detail['fee_warning'] = $feeWarning;
        }
        $this->log($actor, 'CREATE', $id, [], ['student_academic_id' => (int) $academic['id'], 'semester_no' => $plan['semester_no'], 'term' => $term, 'academy_year_id' => (int) $year['id'], 'overridden' => $overridden, 'override_reason' => $reason], 'Semester registration');

        return $detail;
    }

    /**
     * Registers many students for their next semester with the fixed courses
     * only (electives are added later). {student_academic_ids: [...],
     * academy_year_id, term, section_id?}. Failures are reported per student.
     */
    public function registerBulk(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $ids = $this->idList($input['student_academic_ids'] ?? null, self::MAX_BULK);
        if ($ids === null || $ids === []) {
            throw UniversityException::validation(['student_academic_ids' => 'Send a list of up to ' . self::MAX_BULK . ' student record ids.']);
        }
        $this->yearTerm($actor, $input);
        $done = [];
        $failed = [];
        foreach ($ids as $id) {
            try {
                $reg = $this->register($actor, ['student_academic_id' => $id] + array_intersect_key($input, array_flip(['academy_year_id', 'term', 'section_id'])));
                $done[] = ['student_academic_id' => $id, 'registration_id' => $reg['id'], 'semester_no' => $reg['semester_no'], 'enrolment_no' => $reg['enrolment_no']];
            } catch (UniversityException $e) {
                $failed[] = ['student_academic_id' => $id, 'code' => $e->getErrorCode(), 'message' => $e->getMessage(), 'errors' => $e->getErrors()];
            }
        }

        return ['registered' => $done, 'failed' => $failed, 'registered_count' => count($done), 'failed_count' => count($failed)];
    }

    /** Seat caps again under the basket-course row lock (inside the transaction). */
    private function recheckSeats(array $rows, array $year, string $term, ?string $overridden, ?int $registrationId): void
    {
        foreach ($rows as $row) {
            if ($row['basket_id'] === null) {
                continue;
            }
            $locked = $this->model->lockBasketCourse((int) $row['basket_id'], (int) $row['course_id']);
            if ($locked === null || $locked['capacity'] === null) {
                continue;
            }
            $full = $this->model->seatsTaken((int) $row['basket_id'], (int) $row['course_id'], (int) $year['id'], $term, $registrationId) >= (int) $locked['capacity'];
            if ($full && !in_array('SEAT_FULL', explode(',', (string) $overridden), true)) {
                throw new UniversityException(409, $row['code'] . ' has just been filled. Choose another course.', 'SEAT_FULL');
            }
        }
    }

    private function totalCredits(array $rows): string
    {
        $tenths = 0;
        foreach ($rows as $row) {
            if ((int) $row['is_credit_bearing'] === 1 && $row['kind'] !== 'audit') {
                $tenths += self::scaled($row['credits'], 1);
            }
        }

        return self::unscale($tenths, 1);
    }

    /**
     * Keeps student_session in step (E3-Q3) and returns what was changed,
     * to store on the registration.
     */
    private function place(array $actor, array $academic, array $plan, array $year, ?int $sectionId): array
    {
        $studentId = (int) $academic['student_id'];
        $row = $plan['session_row'];
        if ($row !== null && (int) $row['session_id'] === (int) $year['id']) {
            $this->model->updateSessionRow((int) $row['id'], ['class_id' => (int) $plan['class_id'], 'section_id' => $sectionId, 'is_active' => 'yes', 'current_status' => 'Active']);
            $this->model->updateStudent($actor['branch_id'], $studentId, ['is_active' => 'yes']);

            return [
                'placement' => 'same_row', 'student_session_id' => (int) $row['id'],
                'prev_class_id' => $row['class_id'] === null ? null : (int) $row['class_id'], 'prev_section_id' => $row['section_id'] === null ? null : (int) $row['section_id'],
            ];
        }
        if ($row !== null && $row['current_status'] === 'Active') {
            $this->model->updateSessionRow((int) $row['id'], ['current_status' => 'Promoted']);
        }
        $newId = $this->model->insertSessionRow([
            'fk_createdby' => $actor['branch_id'], 'session_id' => (int) $year['id'], 'student_id' => $studentId,
            'class_id' => (int) $plan['class_id'], 'section_id' => $sectionId,
            'ec_no' => (int) ($row['ec_no'] ?? 0), 'mc_no' => (int) ($row['mc_no'] ?? 0), 'route_id' => 0, 'hostel_room_id' => 0,
            'transport_fees' => 0, 'fees_discount' => 0, 'is_active' => 'yes', 'current_status' => 'Active',
        ]);
        $historyId = null;
        if ($sectionId !== null && $this->model->hasStudentHistory()) {
            $historyId = $this->model->insertStudentHistory([
                'student_id' => $studentId, 'class_id' => (int) $plan['class_id'], 'section_id' => $sectionId, 'session_id' => (int) $year['id'],
                'admission_date' => ($this->today)(), 'yearly_result' => $plan['repeat'] ? 'fail' : 'pass', 'next_session_status' => 'Continue',
            ]);
        }
        $this->model->updateStudent($actor['branch_id'], $studentId, ['is_active' => 'yes']);

        return [
            'placement' => 'new_row', 'student_session_id' => $newId,
            'prev_student_session_id' => $row === null || $row['current_status'] !== 'Active' ? null : (int) $row['id'],
            'student_history_id' => $historyId,
        ];
    }

    // ------------------------------------------------------------- changes

    /** {fee_status: cleared|waived|pending, registration_ids: [...], note?} — admin or scoped staff. */
    public function setFees(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $errors = [];
        $status = $this->choice($input['fee_status'] ?? null, self::FEE_STATUSES, 'fee_status', $errors);
        $ids = $this->idList($input['registration_ids'] ?? null, self::MAX_BULK);
        if ($ids === null || $ids === []) {
            $errors['registration_ids'] = 'Send a list of up to ' . self::MAX_BULK . ' registration ids.';
        }
        $note = $this->text($input['note'] ?? null, 255, 'note', $errors, false, 'Note');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $done = [];
        $failed = [];
        foreach ($ids as $id) {
            try {
                $reg = $this->requireRegistration($actor, $id);
                if ($reg['status'] === 'cancelled') {
                    throw UniversityException::conflict('Registration is cancelled.', 'INVALID_STATUS');
                }
                if ($status === 'cleared' && $this->fees !== null && $this->fees->feesLive($actor['branch_id'])) {
                    throw UniversityException::conflict('Student finance is live: fees are cleared automatically by the fee demand. Waive them if needed.', 'FEES_AUTOMATIC');
                }
                $data = ['fee_status' => $status, 'fee_note' => $note, 'fee_updated_by' => $actor['id'], 'fee_updated_at' => date('Y-m-d H:i:s')];
                if ($reg['status'] !== 'completed') {
                    $data['status'] = $status === 'pending' ? 'provisional' : 'registered';
                }
                $this->model->updateRegistration($id, $data);
                if ($status === 'pending' && $this->fees !== null) {
                    $this->fees->onFeeStatusReset($actor, $id);
                }
                $this->log($actor, 'UPDATE', $id, ['fee_status' => $reg['fee_status'], 'status' => $reg['status']], $data, 'Semester registration fee status');
                $done[] = ['id' => $id, 'fee_status' => $status, 'status' => $data['status'] ?? $reg['status']];
            } catch (UniversityException $e) {
                $failed[] = ['id' => $id, 'code' => $e->getErrorCode(), 'message' => $e->getMessage()];
            }
        }

        return ['updated' => $done, 'failed' => $failed];
    }

    /** {section_id} — moves the student to another division of the same class. */
    public function changeSection(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $reg = $this->requireRegistration($actor, $id);
        $this->assertOpen($reg);
        $sections = array_column($this->model->classSections((int) $reg['class_id']), 'section_id');
        $sectionId = $this->positiveInt($input['section_id'] ?? null);
        if (!in_array($sectionId, $sections, true)) {
            throw UniversityException::validation(['section_id' => 'Choose a section of ' . $reg['class_name'] . '.']);
        }
        $this->model->transaction(function () use ($reg, $id, $sectionId) {
            $this->model->updateRegistration($id, ['section_id' => $sectionId]);
            $row = $reg['student_session_id'] === null ? null : $this->model->sessionRow((int) $reg['student_session_id']);
            if ($row !== null && (int) $row['class_id'] === (int) $reg['class_id']) {
                $this->model->updateSessionRow((int) $row['id'], ['section_id' => $sectionId]);
            }

            return true;
        });
        $this->log($actor, 'UPDATE', $id, ['section_id' => $reg['section_id']], ['section_id' => $sectionId], 'Semester registration section changed');

        return $this->registrationDetail($actor, $id);
    }

    private function assertOpen(array $reg): void
    {
        if (!in_array($reg['status'], ['provisional', 'registered'], true)) {
            throw UniversityException::conflict('This registration is ' . $reg['status'] . ' and cannot be changed.', 'INVALID_STATUS');
        }
    }

    /** {electives?: [...], courses?: [...], override?} — adds courses to an open registration. */
    public function addCourses(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $reg = $this->requireRegistration($actor, $id);
        $this->assertOpen($reg);
        $academic = $this->requireAcademic($actor, (int) $reg['student_academic_id']);
        $year = $this->model->academyYear($actor['branch_id'], (int) $reg['academy_year_id']);
        $schemeSemester = $this->model->schemeSemesterById((int) $reg['scheme_semester_id']);
        $slots = $schemeSemester === null ? [] : array_values(array_filter($this->model->slots((int) $schemeSemester['id']),
            static fn ($s) => $s['track'] === 'common' || $s['track'] === $academic['nep_track']));
        $plan = ['semester_no' => (int) $reg['semester_no'], 'baskets' => $this->basketsOf($slots, (string) $academic['nep_track'])];
        $all = $this->model->courseRegistrations([$id]);
        $existing = [];
        foreach ($all as $c) {
            if ($c['status'] === 'registered') {
                $existing[(int) $c['course_id']] = $c;
            }
        }
        $picked = $this->courseRows($actor, $academic, $plan, $year, (string) $reg['term'], $input['electives'] ?? null, $input['courses'] ?? null, $existing, $id);
        if ($picked['rows'] === []) {
            throw UniversityException::validation(['courses' => 'Send electives or courses to add.']);
        }
        $newIds = array_column($picked['rows'], 'course_id');
        $soft = array_merge($picked['soft'], $this->requisiteChecks($academic, $newIds, array_merge(array_keys($existing), $newIds), $id),
            $this->windowChecks($actor, (int) $academic['programme_id'], (int) $reg['academy_year_id'], (string) $reg['term'], 'add_drop'));
        [$overridden, $reason] = $this->applyOverride($actor, $soft, $input['override'] ?? null);
        $dropped = [];
        foreach ($all as $c) {
            if ($c['status'] === 'dropped') {
                $dropped[(int) $c['course_id']] = (int) $c['id'];
            }
        }
        $this->model->transaction(function () use ($actor, $reg, $id, $year, $picked, $overridden, $reason, $dropped) {
            $locked = $this->model->lockRegistration($actor['branch_id'], $id);
            $this->assertOpen($locked ?? ['status' => 'missing']);
            $this->recheckSeats($picked['rows'], $year, (string) $reg['term'], $overridden, $id);
            foreach ($picked['rows'] as $row) {
                $data = ['scheme_slot_id' => $row['scheme_slot_id'], 'basket_id' => $row['basket_id'], 'kind' => $row['kind'], 'credits' => $row['credits'], 'status' => 'registered', 'registered_by' => $actor['id'], 'drop_reason' => null, 'dropped_by' => null, 'dropped_at' => null];
                if (isset($dropped[$row['course_id']])) {
                    $this->model->updateCourseRegistration($dropped[$row['course_id']], $data);
                } else {
                    $this->model->insertCourseRegistration($data + ['semester_registration_id' => $id, 'course_id' => $row['course_id']]);
                }
            }
            $extra = $overridden === null ? [] : [
                'overridden_checks' => implode(',', array_unique(array_filter(array_merge(explode(',', (string) $locked['overridden_checks']), explode(',', $overridden))))),
                'override_reason' => mb_substr(trim(($locked['override_reason'] ? $locked['override_reason'] . ' | ' : '') . $reason), 0, 500),
            ];
            $this->model->updateRegistration($id, ['total_credits' => $this->recount($id)] + $extra);
            $this->syncElectiveList((int) $reg['student_academic_id'], (int) $reg['student_id'], (int) $reg['academy_year_id']);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['added' => array_column($picked['rows'], 'code'), 'overridden' => $overridden, 'override_reason' => $reason], 'Courses added to semester registration');

        return $this->registrationDetail($actor, $id);
    }

    /** {reason, override?} — drops one course; fixed (core) courses only by the administrator. */
    public function dropCourse(array $actor, int $id, int $courseRegistrationId, array $input): array
    {
        $this->assertReady($actor);
        $reg = $this->requireRegistration($actor, $id);
        $this->assertOpen($reg);
        $row = null;
        foreach ($this->model->courseRegistrations([$id]) as $c) {
            if ((int) $c['id'] === $courseRegistrationId) {
                $row = $c;
            }
        }
        if ($row === null || $row['status'] !== 'registered') {
            throw UniversityException::notFound('Course registration not found.');
        }
        if ($row['kind'] === 'core' && empty($actor['is_admin'])) {
            throw new UniversityException(403, 'Only the administrator can drop a fixed course.', 'FORBIDDEN');
        }
        if ($this->model->openExamForms($id, (int) $row['course_id']) > 0) {
            throw UniversityException::conflict('This course is on the student\'s exam form. Reject the form or override the course there first.', 'ON_EXAM_FORM');
        }
        if ($this->model->lockedInternalMarks($courseRegistrationId) > 0) {
            throw UniversityException::conflict('The student\'s internal marks for this course are submitted or approved. Ask the exam office to unlock the sheet first.', 'ON_INTERNAL_SHEET');
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 255, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        [$overridden, $overrideReason] = $this->applyOverride($actor, $this->windowChecks($actor, (int) $reg['programme_id'], (int) $reg['academy_year_id'], (string) $reg['term'], 'add_drop'), $input['override'] ?? null);
        $this->model->transaction(function () use ($actor, $reg, $id, $courseRegistrationId, $reason) {
            $this->model->updateCourseRegistration($courseRegistrationId, ['status' => 'dropped', 'drop_reason' => $reason, 'dropped_by' => $actor['id'], 'dropped_at' => date('Y-m-d H:i:s')]);
            $this->model->updateRegistration($id, ['total_credits' => $this->recount($id)]);
            $this->syncElectiveList((int) $reg['student_academic_id'], (int) $reg['student_id'], (int) $reg['academy_year_id']);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, ['course' => $row['course_code']], ['dropped' => $row['course_code'], 'reason' => $reason, 'overridden' => $overridden, 'override_reason' => $overrideReason], 'Course dropped from semester registration');

        return $this->registrationDetail($actor, $id);
    }

    private function recount(int $registrationId): string
    {
        $rows = array_filter($this->model->courseRegistrations([$registrationId]), static fn ($c) => $c['status'] === 'registered');

        return $this->totalCredits(array_map(static fn ($c) => ['credits' => (string) $c['credits'], 'is_credit_bearing' => (int) $c['is_credit_bearing'], 'kind' => $c['kind']], $rows));
    }

    /**
     * {reason} — administrator only, latest registration of the student only.
     * Undoes the student_session change recorded on the registration; refused
     * when the new year's row already has attendance or other records.
     */
    public function cancel(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $reg = $this->requireRegistration($actor, $id);
        $this->assertOpen($reg);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($this->model->openExamForms($id) > 0) {
            throw UniversityException::conflict('The student has an exam form for this registration. Reject the form first.', 'HAS_EXAM_FORM');
        }
        $active = array_values(array_filter($this->model->registrationsOf((int) $reg['student_academic_id']), static fn ($r) => $r['status'] !== 'cancelled'));
        if ((int) $active[count($active) - 1]['id'] !== $id) {
            throw UniversityException::conflict('Only the student\'s latest registration can be cancelled.', 'NOT_LATEST');
        }
        $previous = count($active) > 1 ? $active[count($active) - 2] : null;
        $warnings = [];
        $this->model->transaction(function () use ($actor, $reg, $id, $reason, $previous, &$warnings) {
            $locked = $this->model->lockRegistration($actor['branch_id'], $id);
            $this->assertOpen($locked ?? ['status' => 'missing']);
            $row = $locked['student_session_id'] === null ? null : $this->model->sessionRow((int) $locked['student_session_id']);
            if ($locked['placement'] === 'same_row' && $row !== null) {
                if ((int) $row['class_id'] === (int) $locked['class_id'] && $locked['prev_class_id'] !== null) {
                    $this->model->updateSessionRow((int) $row['id'], ['class_id' => (int) $locked['prev_class_id'], 'section_id' => $locked['prev_section_id'] === null ? null : (int) $locked['prev_section_id']]);
                } else {
                    $warnings[] = 'The student was moved to another class after registering, so the class was left as it is.';
                }
            } elseif ($locked['placement'] === 'new_row' && $row !== null) {
                if ($this->model->sessionRowReferences((int) $row['id']) > 0) {
                    throw UniversityException::conflict('The student already has attendance or other records in the new academic year. Change the student status instead of cancelling.', 'HAS_RECORDS');
                }
                $this->model->updateRegistration($id, ['student_session_id' => null]);
                if ($locked['student_history_id'] !== null && $this->model->hasStudentHistory()) {
                    $this->model->deleteStudentHistory((int) $locked['student_history_id']);
                }
                $this->model->deleteSessionRow((int) $row['id']);
                $prev = $locked['prev_student_session_id'] === null ? null : $this->model->sessionRow((int) $locked['prev_student_session_id']);
                if ($prev !== null && $prev['current_status'] === 'Promoted') {
                    $this->model->updateSessionRow((int) $prev['id'], ['current_status' => 'Active', 'is_active' => 'yes']);
                }
            }
            $this->model->updateRegistration($id, ['status' => 'cancelled', 'cancel_reason' => $reason, 'cancelled_by' => $actor['id'], 'cancelled_at' => date('Y-m-d H:i:s')]);
            $this->model->dropAllCourses($id, ['status' => 'dropped', 'drop_reason' => 'Registration cancelled', 'dropped_by' => $actor['id'], 'dropped_at' => date('Y-m-d H:i:s')]);
            if ($previous !== null && $previous['status'] === 'completed') {
                $this->model->updateRegistration((int) $previous['id'], ['status' => $previous['fee_status'] === 'pending' ? 'provisional' : 'registered']);
            }
            $this->model->updateAcademic((int) $reg['student_academic_id'], ['current_semester_no' => $locked['prev_semester_no'] === null ? null : (int) $locked['prev_semester_no'], 'updated_by' => $actor['id']]);
            $this->syncElectiveList((int) $reg['student_academic_id'], (int) $reg['student_id'], (int) $reg['academy_year_id']);
            if ($this->fees !== null && ($feeWarning = $this->fees->onRegistrationCancelled($actor, $id)) !== null) {
                $warnings[] = $feeWarning;
            }

            return true;
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $reg['status']], ['status' => 'cancelled', 'reason' => $reason], 'Semester registration cancelled');

        return $this->registrationDetail($actor, $id) + ['warnings' => $warnings];
    }

    // ------------------------------------------------- U4: windows, electives

    /**
     * WINDOW_CLOSED when a published term calendar (the programme's own, else
     * the university-wide one) puts today outside the registration window
     * ($stage register) or after the add/drop date ($stage add_drop). No
     * published calendar = no check (E4-Q2).
     */
    /**
     * U12: STUDENT_SUSPENDED while a suspension or rustication is in force (when penalty effects are live) and AFFIDAVIT_MISSING without a
     * verified anti-ragging affidavit for the year (when the welfare office has switched that on). Both overridable.
     */
    private function welfareChecks(array $actor, array $academic, int $yearId): array
    {
        $db = $this->model->db;
        if (!$db->table_exists('uni_wel_settings')) {
            return [];
        }
        $s = $db->where('fk_branchID', $actor['branch_id'])->get('uni_wel_settings')->row_array();
        if (!$s) {
            return [];
        }
        $out = [];
        $today = ($this->today)();
        if ((int) $s['penalty_effects_live'] === 1) {
            $p = $db->where('student_academic_id', (int) $academic['id'])->where('status', 'in_force')->where_in('kind', ['suspension', 'rustication'])
                ->where('from_date <=', $today)->where('to_date >=', $today)->order_by('to_date', 'DESC')->limit(1)->get('uni_wel_penalties')->row_array();
            if ($p) {
                $out[] = ['code' => 'STUDENT_SUSPENDED', 'message' => 'The student is ' . ($p['kind'] === 'rustication' ? 'rusticated' : 'suspended from classes') . ' until ' . $p['to_date'] . ' (U12 penalty).'];
            }
        }
        if ((int) $s['affidavit_blocks_registration'] === 1) {
            $n = $db->where('student_id', (int) $academic['student_id'])->where('academy_year_id', $yearId)->where('status', 'verified')->count_all_results('uni_wel_affidavits');
            if ($n === 0) {
                $out[] = ['code' => 'AFFIDAVIT_MISSING', 'message' => 'No verified anti-ragging affidavit for this academic year (U12).'];
            }
        }

        return $out;
    }

    private function windowChecks(array $actor, int $programmeId, int $yearId, string $term, string $stage): array
    {
        $cal = $this->model->publishedCalendar($actor['branch_id'], $programmeId, $yearId, $term);
        if ($cal === null) {
            return [];
        }
        $today = ($this->today)();
        if ($stage === 'register') {
            if ($cal['registration_open'] !== null && $today < $cal['registration_open']) {
                return [['code' => 'WINDOW_CLOSED', 'message' => 'Registration for the ' . $term . ' term opens on ' . $cal['registration_open'] . '.']];
            }
            if ($cal['registration_close'] !== null && $today > $cal['registration_close']) {
                return [['code' => 'WINDOW_CLOSED', 'message' => 'Registration for the ' . $term . ' term closed on ' . $cal['registration_close'] . '.']];
            }

            return [];
        }
        if ($cal['add_drop_close'] !== null && $today > $cal['add_drop_close']) {
            return [['code' => 'WINDOW_CLOSED', 'message' => 'Courses of the ' . $term . ' term could be added or dropped until ' . $cal['add_drop_close'] . '.']];
        }

        return [];
    }

    /**
     * Keeps the legacy "subject not assigned" list right for the student's
     * elective subjects in one academic year (E4-Q4): elective subjects of
     * the student's semester(s) that the student did not choose are listed,
     * so the student is left out of those lectures, exam lists and report
     * cards; chosen ones are not. Subjects outside the elective baskets
     * (fixed courses, anything entered on the legacy screens for other
     * subjects) are never touched. Runs inside the caller's transaction.
     *
     * @return array{added:int, removed:int}
     */
    private function syncElectiveList(int $academicId, int $studentId, int $yearId): array
    {
        if (!$this->model->hasNotAssignedList()) {
            return ['added' => 0, 'removed' => 0];
        }
        $sets = $this->model->electiveSubjects($academicId, $yearId);
        $want = array_values(array_diff($sets['active'], $sets['registered']));
        $have = array_values(array_unique(array_intersect($this->model->notAssignedSubjects($studentId, $yearId), $sets['all'])));
        $add = array_values(array_diff($want, $have));
        $remove = array_values(array_diff($have, $want));
        $this->model->removeNotAssigned($studentId, $yearId, $remove);
        $this->model->addNotAssigned($studentId, $yearId, $add);

        return ['added' => count($add), 'removed' => count($remove)];
    }

    /**
     * {academy_year_id, programme_id?} — administrator only. Applies the
     * elective list rule to every student registered in the academic year,
     * e.g. for registrations made before U4.
     */
    public function rebuildElectiveLists(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $errors = [];
        $year = $this->academyYearOf($actor, $input['academy_year_id'] ?? null, 'academy_year_id', $errors, false);
        $programmeId = null;
        if (($input['programme_id'] ?? null) !== null && ($input['programme_id'] ?? null) !== '') {
            $programmeId = $this->positiveInt($input['programme_id']);
            if ($programmeId === null || $this->model->programme($actor['branch_id'], $programmeId) === null) {
                $errors['programme_id'] = 'Choose a programme.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if (!$this->model->hasNotAssignedList()) {
            throw UniversityException::conflict('This institution has no subject assignment list (student_subject_not_assigned).', 'NOT_AVAILABLE');
        }
        $students = $this->model->studentsRegisteredIn($actor['branch_id'], (int) $year['id'], $programmeId, null);
        $added = 0;
        $removed = 0;
        $changed = 0;
        foreach ($students as $s) {
            $r = $this->model->transaction(fn () => $this->syncElectiveList((int) $s['student_academic_id'], (int) $s['student_id'], (int) $year['id']));
            $added += $r['added'];
            $removed += $r['removed'];
            $changed += ($r['added'] + $r['removed']) > 0 ? 1 : 0;
        }
        $out = ['academy_year_id' => (int) $year['id'], 'programme_id' => $programmeId, 'students' => count($students), 'students_changed' => $changed, 'added' => $added, 'removed' => $removed];
        $this->log($actor, 'UPDATE', (int) $year['id'], [], $out, 'Elective lecture lists rebuilt');

        return $out;
    }
}
