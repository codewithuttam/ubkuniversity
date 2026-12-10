<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityTermSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';
require_once __DIR__ . '/../subject_attendance/SubjectAttendanceCalculator.php';

/**
 * Attendance per course registration, shortage, condonation and freeze
 * (module U4, design docs/university/E4_U4_Calendar_Timetable_Attendance_Design.html).
 *
 * - Lecture attendance (E4-Q6): the student's marks in the course's subject
 *   and class, from the term's teaching start to the attendance cut-off (or
 *   today), counted with the existing status rules (config/subject_attendance.php).
 *   When the institution uses daily attendance only, the daily percentage
 *   over the same dates is used for every course (basis "daily").
 *   Backlog courses and courses without a subject are exempt.
 * - The required % and the condonation floor come from the student's
 *   regulation (U2).
 * - Condonation (E4-Q7) goes through the M4 engine (document type
 *   uni_attendance_condonation) and is allowed only at or above the floor.
 * - Freeze (E4-Q8): the administrator stores a snapshot per course
 *   registration at the cut-off date; U5 reads only frozen snapshots.
 */
class UniversityAttendanceService
{
    use UniversityTermSupport;

    public const TERMS = ['odd', 'even'];
    public const REASON_TYPES = ['medical', 'sports', 'ncc_nss', 'cultural', 'other'];
    public const CONDONATION_STATUSES = ['draft', 'in_approval', 'approved', 'rejected'];
    public const RESULTS = ['eligible', 'condoned', 'shortage', 'exempt', 'no_data'];
    private const MAX_REGISTRATIONS = 5000;

    private $model;
    private UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    private SubjectAttendanceCalculator $calculator;
    /** @var callable */
    private $feature;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    /**
     * @param array<string, array{label:string, counts_as:string}> $statuses config/subject_attendance.php statuses
     * @param callable|null $feature fn(int $branchId, string $key): ?string (institution features)
     */
    public function __construct($model, UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, array $statuses, ?callable $feature = null, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->calculator = new SubjectAttendanceCalculator($statuses);
        $this->feature = $feature ?? static fn (int $branchId, string $key): ?string => null;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    /**
     * Listener for UniversityWorkflowService: keeps a condonation's status in
     * step with its approval run; an approval also updates frozen snapshots.
     *
     * @return array<string, callable>
     */
    public static function workflowListeners($model, ?callable $now = null): array
    {
        $now = $now ?? static fn (): string => date('Y-m-d H:i:s');

        return [
            'uni_attendance_condonation' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $now): void {
                $map = ['pending' => ['status' => 'in_approval'], 'approved' => ['status' => 'approved', 'approved_at' => $now()], 'rejected' => ['status' => 'rejected']];
                $model->setCondonationStatus($branchId, $id, ($map[$status] ?? ['status' => 'draft']) + ['workflow_instance_id' => $instanceId]);
                if ($status === 'approved') {
                    $model->applyCondonationToFrozen($branchId, $id);
                }
            },
        ];
    }

    // ------------------------------------------------------------- counting

    /**
     * Attendance of each registration's courses.
     *
     * @param list<array> $regs rows of UniversityAttendanceModel::registrations
     * @param string|null $cutoff fixed end date (freeze); null = calendar cut-off
     * @param bool $live true = stop at today
     * @return array<int, array{window: array, basis: string, courses: list<array>}>
     */
    private function evaluate(int $branchId, array $regs, ?string $cutoff, bool $live): array
    {
        if ($regs === []) {
            return [];
        }
        $daily = ($this->feature)($branchId, 'student_attendance_mode') === 'daily';
        $ids = array_map(static fn ($r) => (int) $r['id'], $regs);
        $courses = [];
        foreach ($this->model->courses($ids) as $c) {
            $courses[(int) $c['semester_registration_id']][] = $c;
        }
        $condoned = [];
        foreach ($this->model->approvedCondonations($ids) as $x) {
            $condoned[(int) $x['semester_registration_id']][$x['course_registration_id'] === null ? 'all' : (int) $x['course_registration_id']] ??= (int) $x['id'];
        }
        $today = ($this->today)();
        $calendars = [];
        $windows = [];
        $groups = [];
        foreach ($regs as $r) {
            $key = $r['academy_year_id'] . ':' . $r['term'];
            $calendars[$key] ??= $this->model->publishedCalendars($branchId, (int) $r['academy_year_id'], (string) $r['term']);
            $cal = $calendars[$key][(int) $r['programme_id']] ?? $calendars[$key][0] ?? null;
            $from = (string) ($cal['teaching_start'] ?? $r['year_start']);
            $end = (string) ($cutoff ?? $cal['attendance_cutoff'] ?? $cal['teaching_end'] ?? $r['year_end']);
            $to = $live && $today < $end ? $today : $end;
            $windows[(int) $r['id']] = [
                'from' => $from, 'to' => $to, 'cutoff' => $end,
                'calendar_id' => $cal === null ? null : (int) $cal['id'], 'calendar' => $cal === null ? 'none' : ($cal['programme_id'] === null ? 'university' : 'programme'),
            ];
            $groups[$r['academy_year_id'] . '|' . $from . '|' . $to][] = $r;
        }
        $out = [];
        foreach ($groups as $group) {
            $w = $windows[(int) $group[0]['id']];
            $started = $w['to'] >= $w['from'];
            $lecture = [];
            $dailyTotals = [];
            if ($started && $daily) {
                $dailyTotals = $this->model->dailyTotals($branchId, $group, $w['from'], $w['to']);
            } elseif ($started) {
                $students = array_values(array_unique(array_map(static fn ($r) => (int) $r['student_id'], $group)));
                $subjects = [];
                foreach ($group as $r) {
                    foreach ($courses[(int) $r['id']] ?? [] as $c) {
                        if ($c['subject_id'] !== null) {
                            $subjects[(int) $c['subject_id']] = true;
                        }
                    }
                }
                foreach ($this->model->lectureCounts($branchId, (int) $group[0]['academy_year_id'], $students, array_keys($subjects), $w['from'], $w['to']) as $row) {
                    $lecture[(int) $row['student_id']][(int) $row['subject_id']][(int) $row['class_id']][(string) $row['status']] = (int) $row['n'];
                }
            }
            foreach ($group as $r) {
                $rid = (int) $r['id'];
                $rows = [];
                foreach ($courses[$rid] ?? [] as $c) {
                    $exempt = $c['kind'] === 'backlog' ? 'backlog' : ($c['subject_id'] === null ? 'no_subject' : null);
                    if ($exempt !== null) {
                        [$basis, $held, $tenths] = ['exempt', 0, 0];
                    } elseif ($daily) {
                        $d = $dailyTotals[$rid] ?? ['working' => 0, 'present_tenths' => 0];
                        [$basis, $held, $tenths] = ['daily', (int) $d['working'], (int) $d['present_tenths']];
                    } else {
                        $t = $this->calculator->totals($lecture[(int) $r['student_id']][(int) $c['subject_id']][(int) $r['class_id']] ?? []);
                        [$basis, $held, $tenths] = ['lecture', $t['held'], $t['attended'] * 10];
                    }
                    $rows[] = $this->courseResult($r, $c, $basis, $exempt, $held, $tenths, $condoned[$rid] ?? []);
                }
                $out[$rid] = ['window' => $windows[$rid], 'basis' => $daily ? 'daily' : 'lecture', 'courses' => $rows];
            }
        }

        return $out;
    }

    private function courseResult(array $reg, array $course, string $basis, ?string $exempt, int $held, int $tenths, array $condoned): array
    {
        $required = self::scaled((string) $reg['min_attendance_pct'], 2);
        $floor = $reg['condonation_attendance_pct'] === null ? null : self::scaled((string) $reg['condonation_attendance_pct'], 2);
        $percent = $held > 0 ? min(10000, intdiv($tenths * 1000 + intdiv($held, 2), $held)) : null;
        $condonationId = null;
        if ($exempt !== null) {
            $result = 'exempt';
        } elseif ($percent === null) {
            $result = 'no_data';
        } elseif ($percent >= $required) {
            $result = 'eligible';
        } else {
            $result = 'shortage';
            $condonationId = $condoned[(int) $course['id']] ?? $condoned['all'] ?? null;
            if ($condonationId !== null && $floor !== null && $percent >= $floor) {
                $result = 'condoned';
            } else {
                $condonationId = null;
            }
        }

        return [
            'course_registration_id' => (int) $course['id'], 'course_id' => (int) $course['course_id'], 'course_code' => $course['course_code'], 'course_title' => $course['course_title'],
            'kind' => $course['kind'], 'basis' => $basis, 'exempt_reason' => $exempt, 'held' => $held, 'attended' => self::unscale($tenths, 1),
            'percent' => $percent === null ? null : self::unscale($percent, 2), 'required_pct' => self::unscale($required, 2),
            'condonation_pct' => $floor === null ? null : self::unscale($floor, 2), 'result' => $result,
            'condonable' => $result === 'shortage' && $floor !== null && $percent >= $floor, 'condonation_id' => $condonationId,
        ];
    }

    private function presentRegistration(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'student_academic_id' => (int) $r['student_academic_id'], 'enrolment_no' => $r['enrolment_no'], 'name' => $this->name($r),
            'programme_code' => $r['programme_code'], 'academy_year_id' => (int) $r['academy_year_id'], 'academy_year_name' => $r['academy_year_name'], 'term' => $r['term'],
            'semester_no' => (int) $r['semester_no'], 'class_name' => $r['class_name'], 'section_name' => $r['section_name'], 'status' => $r['status'],
        ];
    }

    // ------------------------------------------------------------- reading

    /**
     * Live attendance of one semester registration, plus its frozen
     * snapshot when one exists. {semester_registration_id} or
     * {student_academic_id, academy_year_id?, term?} (latest registration).
     */
    public function attendance(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $regId = $this->positiveInt($filters['semester_registration_id'] ?? null);
        $academicId = $this->positiveInt($filters['student_academic_id'] ?? null);
        if ($regId === null && $academicId === null) {
            throw UniversityException::validation(['semester_registration_id' => 'Send semester_registration_id or student_academic_id.']);
        }
        $clean = $regId !== null ? ['id' => $regId] : ['student_academic_id' => $academicId];
        if (($year = $this->positiveInt($filters['academy_year_id'] ?? null)) !== null) {
            $clean['academy_year_id'] = $year;
        }
        if (in_array($filters['term'] ?? null, self::TERMS, true)) {
            $clean['term'] = $filters['term'];
        }
        $rows = $this->model->registrations($actor['branch_id'], $clean, null, 50);
        if ($rows === []) {
            throw UniversityException::notFound('Semester registration not found.');
        }
        usort($rows, static fn ($a, $b) => [$b['year_start'], $b['term']] <=> [$a['year_start'], $a['term']]);
        $reg = $rows[0];
        $this->assertInScope($actor, (int) $reg['org_unit_id']);
        $result = $this->evaluate($actor['branch_id'], [$reg], null, true)[(int) $reg['id']];
        $frozen = $this->model->frozenSummaries([(int) $reg['id']]);

        return $this->presentRegistration($reg) + [
            'window' => $result['window'], 'basis' => $result['basis'], 'courses' => $result['courses'],
            'frozen' => $frozen === [] ? null : [
                'freeze_id' => (int) $frozen[0]['freeze_id'], 'from_date' => $frozen[0]['from_date'], 'cutoff_date' => $frozen[0]['cutoff_date'], 'frozen_at' => $frozen[0]['frozen_at'],
                'courses' => array_map(fn ($s) => $this->presentSummary($s), $frozen),
            ],
        ];
    }

    /**
     * Shortage list (live). {academy_year_id, term, programme_id?, semester_no?, class_id?, section_id?, course_id?,
     * result?: shortage (default) | condonable | no_data | all, format?: csv}
     */
    public function shortage(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $errors = [];
        $year = $this->academyYearOf($actor, $filters['academy_year_id'] ?? null, 'academy_year_id', $errors, false);
        $term = $this->choice($filters['term'] ?? null, self::TERMS, 'term', $errors);
        $want = $this->choice($filters['result'] ?? null, ['shortage', 'condonable', 'no_data', 'all'], 'result', $errors, 'shortage');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $clean = ['academy_year_id' => (int) $year['id'], 'term' => $term];
        foreach (['programme_id', 'semester_no', 'class_id', 'section_id'] as $key) {
            if (($id = $this->positiveInt($filters[$key] ?? null)) !== null) {
                $clean[$key] = $id;
            }
        }
        $courseId = $this->positiveInt($filters['course_id'] ?? null);
        $regs = $this->model->registrations($actor['branch_id'], $clean, $this->unitScope($actor), self::MAX_REGISTRATIONS);
        $byId = [];
        foreach ($regs as $r) {
            $byId[(int) $r['id']] = $r;
        }
        $rows = [];
        foreach ($this->evaluate($actor['branch_id'], $regs, null, true) as $rid => $result) {
            foreach ($result['courses'] as $c) {
                if ($courseId !== null && $c['course_id'] !== $courseId) {
                    continue;
                }
                $keep = $want === 'all' || ($want === 'condonable' ? $c['condonable'] : $c['result'] === $want);
                if ($keep) {
                    $rows[] = $this->presentRegistration($byId[$rid]) + ['window_to' => $result['window']['to']] + $c;
                }
            }
        }
        $out = ['academy_year_id' => (int) $year['id'], 'term' => $term, 'result' => $want, 'registrations' => count($regs), 'count' => count($rows), 'rows' => $rows];
        if (($filters['format'] ?? null) === 'csv') {
            $lines = [['Enrolment no', 'Name', 'Programme', 'Semester', 'Class', 'Section', 'Course', 'Title', 'Basis', 'Held', 'Attended', 'Percent', 'Required', 'Condonation floor', 'Result', 'Condonable']];
            foreach ($rows as $r) {
                $lines[] = [$r['enrolment_no'], $r['name'], $r['programme_code'], $r['semester_no'], $r['class_name'], $r['section_name'], $r['course_code'], $r['course_title'], $r['basis'], $r['held'], $r['attended'], $r['percent'], $r['required_pct'], $r['condonation_pct'], $r['result'], $r['condonable'] ? 'yes' : 'no'];
            }
            $out['filename'] = 'attendance-' . $want . '-' . $year['name'] . '-' . $term . '.csv';
            $out['csv'] = implode("\r\n", array_map(static fn (array $line) => implode(',', array_map(static function ($cell): string {
                $cell = (string) $cell;
                if ($cell !== '' && in_array($cell[0], ['=', '+', '-', '@'], true) && !is_numeric($cell)) {
                    $cell = "'" . $cell;
                }

                return '"' . str_replace('"', '""', $cell) . '"';
            }, $line)), $lines));
            unset($out['rows']);
        }

        return $out;
    }

    // ---------------------------------------------------------- condonations

    /** Filters: status, semester_registration_id, student_academic_id, academy_year_id, term, programme_id */
    public function condonations(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        foreach (['semester_registration_id', 'student_academic_id', 'academy_year_id', 'programme_id'] as $key) {
            if (($id = $this->positiveInt($filters[$key] ?? null)) !== null) {
                $clean[$key] = $id;
            }
        }
        if (in_array($filters['status'] ?? null, self::CONDONATION_STATUSES, true)) {
            $clean['status'] = $filters['status'];
        }
        if (in_array($filters['term'] ?? null, self::TERMS, true)) {
            $clean['term'] = $filters['term'];
        }

        return array_map(fn ($r) => $this->presentCondonation($r), $this->model->condonations($actor['branch_id'], $clean, $this->unitScope($actor)));
    }

    public function condonationDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);

        return $this->presentCondonation($this->requireCondonation($actor, $id));
    }

    private function requireCondonation(array $actor, int $id): array
    {
        $rows = $id > 0 ? $this->model->condonations($actor['branch_id'], ['id' => $id], null) : [];
        if ($rows === []) {
            throw UniversityException::notFound('Condonation request not found.');
        }
        $this->assertInScope($actor, (int) $rows[0]['org_unit_id']);

        return $rows[0];
    }

    private function presentCondonation(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'semester_registration_id' => (int) $r['semester_registration_id'], 'student_academic_id' => (int) $r['student_academic_id'],
            'enrolment_no' => $r['enrolment_no'], 'name' => $this->name($r), 'programme_code' => $r['programme_code'],
            'academy_year_name' => $r['academy_year_name'], 'term' => $r['term'], 'semester_no' => (int) $r['semester_no'],
            'course_registration_id' => $r['course_registration_id'] === null ? null : (int) $r['course_registration_id'],
            'course_code' => $r['course_code'], 'course_title' => $r['course_title'], 'covers' => $r['course_registration_id'] === null ? 'all_short_courses' : 'course',
            'reason_type' => $r['reason_type'], 'reason' => $r['reason'], 'document_ref' => $r['document_ref'], 'percent_at_request' => $r['percent_at_request'],
            'status' => $r['status'], 'workflow_instance_id' => $r['workflow_instance_id'] === null ? null : (int) $r['workflow_instance_id'],
            'approved_at' => $r['approved_at'], 'created_at' => $r['created_at'],
        ];
    }

    /** The registration (open or completed) the actor may see. */
    private function requireRegistration(array $actor, int $id): array
    {
        $rows = $id > 0 ? $this->model->registrations($actor['branch_id'], ['id' => $id], null, 1) : [];
        if ($rows === []) {
            throw UniversityException::notFound('Semester registration not found.');
        }
        $this->assertInScope($actor, (int) $rows[0]['org_unit_id']);

        return $rows[0];
    }

    /** {semester_registration_id, course_registration_id?, reason_type, reason, document_ref} — saved as draft. */
    public function createCondonation(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $reg = $this->requireRegistration($actor, $this->positiveInt($input['semester_registration_id'] ?? null) ?? 0);
        $data = $this->condonationFields($reg, $input);
        foreach ($this->model->liveCondonations((int) $reg['id']) as $other) {
            if (($other['course_registration_id'] === null ? null : (int) $other['course_registration_id']) === $data['course_registration_id']) {
                throw UniversityException::conflict('A condonation request for this ' . ($data['course_registration_id'] === null ? 'registration' : 'course') . ' already exists (' . str_replace('_', ' ', $other['status']) . ').', 'DUPLICATE');
            }
        }
        $id = $this->model->insertCondonation($data + ['fk_branchID' => $actor['branch_id'], 'semester_registration_id' => (int) $reg['id'], 'status' => 'draft', 'created_by' => $actor['id'], 'updated_by' => $actor['id']]);
        $this->log($actor, 'CREATE', $id, [], $data + ['semester_registration_id' => (int) $reg['id']], 'Attendance condonation created');

        return $this->condonationDetail($actor, $id);
    }

    /** {reason_type?, reason?, document_ref?} — drafts only; the course stays. */
    public function updateCondonation(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $current = $this->requireCondonation($actor, $id);
        $this->assertDraft($current);
        $reg = $this->requireRegistration($actor, (int) $current['semester_registration_id']);
        $merged = ['course_registration_id' => $current['course_registration_id']];
        foreach (['reason_type', 'reason', 'document_ref'] as $field) {
            $merged[$field] = array_key_exists($field, $input) ? $input[$field] : $current[$field];
        }
        $data = $this->condonationFields($reg, $merged);
        unset($data['course_registration_id']);
        $this->model->updateCondonation($id, $data + ['updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $id, array_intersect_key($current, $data), $data, 'Attendance condonation updated');

        return $this->condonationDetail($actor, $id);
    }

    public function deleteCondonation(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $current = $this->requireCondonation($actor, $id);
        $this->assertDraft($current);
        $this->model->deleteCondonation($id);
        $this->log($actor, 'DELETE', $id, $this->presentCondonation($current), [], 'Attendance condonation deleted');

        return ['id' => $id, 'deleted' => true];
    }

    private function assertDraft(array $row): void
    {
        if ($row['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft request can be changed; this one is ' . str_replace('_', ' ', $row['status']) . '.', $row['status'] === 'in_approval' ? 'IN_APPROVAL' : 'FROZEN');
        }
    }

    private function condonationFields(array $reg, array $input): array
    {
        $errors = [];
        $courseRegId = null;
        if (($input['course_registration_id'] ?? null) !== null && ($input['course_registration_id'] ?? null) !== '') {
            $courseRegId = $this->positiveInt(is_int($input['course_registration_id']) ? $input['course_registration_id'] : (string) $input['course_registration_id']);
            $ids = array_map(static fn ($c) => (int) $c['id'], $this->model->courses([(int) $reg['id']]));
            if ($courseRegId === null || !in_array($courseRegId, $ids, true)) {
                $errors['course_registration_id'] = 'Choose a registered course of this registration, or leave it empty for every short course.';
            }
        }
        $data = [
            'course_registration_id' => $courseRegId,
            'reason_type' => $this->choice($input['reason_type'] ?? null, self::REASON_TYPES, 'reason_type', $errors),
            'reason' => $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason'),
            'document_ref' => $this->text($input['document_ref'] ?? null, 255, 'document_ref', $errors, true, 'Document reference'),
        ];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $data;
    }

    /**
     * Sends a draft to the approval chain after checking the live figures:
     * the course(s) must be short, and at or above the regulation's
     * condonation floor (E4-Q7).
     */
    public function submitCondonation(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $current = $this->requireCondonation($actor, $id);
        $this->assertDraft($current);
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $reg = $this->requireRegistration($actor, (int) $current['semester_registration_id']);
        if ($reg['condonation_attendance_pct'] === null) {
            throw UniversityException::conflict('The student\'s regulation does not allow condonation of attendance.', 'NOT_ALLOWED');
        }
        $courses = $this->evaluate($actor['branch_id'], [$reg], null, true)[(int) $reg['id']]['courses'];
        if ($current['course_registration_id'] !== null) {
            $targets = array_values(array_filter($courses, static fn ($c) => $c['course_registration_id'] === (int) $current['course_registration_id']));
            if ($targets === [] || $targets[0]['result'] !== 'shortage') {
                throw UniversityException::conflict('This course is not short of attendance' . ($targets === [] ? '' : ' (' . $targets[0]['result'] . ')') . ', so there is nothing to condone.', 'NOT_SHORT');
            }
        } else {
            $targets = array_values(array_filter($courses, static fn ($c) => $c['result'] === 'shortage'));
            if ($targets === []) {
                throw UniversityException::conflict('The student has no course short of attendance, so there is nothing to condone.', 'NOT_SHORT');
            }
        }
        $below = array_values(array_filter($targets, static fn ($c) => !$c['condonable']));
        if ($below !== []) {
            throw new UniversityException(409, 'Attendance is below the condonation floor of ' . $reg['condonation_attendance_pct'] . '%, so it cannot be condoned.', 'BELOW_FLOOR',
                array_map(static fn ($c) => ['field' => null, 'message' => $c['course_code'] . ': ' . $c['percent'] . '%', 'code' => 'BELOW_FLOOR'], $below));
        }
        $lowest = min(array_map(static fn ($c) => self::scaled($c['percent'], 2), $targets));
        $this->model->updateCondonation($id, ['percent_at_request' => self::unscale($lowest, 2), 'updated_by' => $actor['id']]);
        $this->workflow->submit($actor, [
            'document_type' => 'uni_attendance_condonation', 'document_id' => $id, 'org_unit_id' => (int) $reg['org_unit_id'],
            'document_ref' => $reg['enrolment_no'] . ' ' . ($current['course_code'] ?? 'all short courses') . ' ' . self::unscale($lowest, 2) . '%',
        ]);
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'submitted', 'percent_at_request' => self::unscale($lowest, 2)], 'Attendance condonation submitted for approval');

        return $this->condonationDetail($actor, $id);
    }

    // --------------------------------------------------------------- freezes

    /** Filters: academy_year_id, term, programme_id, semester_no, status */
    public function freezes(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        foreach (['academy_year_id', 'programme_id', 'semester_no'] as $key) {
            if (($id = $this->positiveInt($filters[$key] ?? null)) !== null) {
                $clean[$key] = $id;
            }
        }
        if (in_array($filters['term'] ?? null, self::TERMS, true)) {
            $clean['term'] = $filters['term'];
        }
        if (in_array($filters['status'] ?? null, ['frozen', 'reopened'], true)) {
            $clean['status'] = $filters['status'];
        }

        return array_map(fn ($r) => $this->presentFreeze($r), $this->model->freezes($actor['branch_id'], $clean, $this->unitScope($actor)));
    }

    public function freezeDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $freeze = $this->requireFreeze($actor, $id);
        $rows = $this->model->summaries($id);
        $counts = array_fill_keys(self::RESULTS, 0);
        foreach ($rows as $row) {
            $counts[$row['result']]++;
        }

        return $this->presentFreeze($freeze) + ['results' => $counts, 'rows' => array_map(fn ($s) => [
            'semester_registration_id' => (int) $s['semester_registration_id'], 'enrolment_no' => $s['enrolment_no'], 'name' => $this->name($s),
        ] + $this->presentSummary($s), $rows)];
    }

    private function requireFreeze(array $actor, int $id): array
    {
        $rows = $id > 0 ? $this->model->freezes($actor['branch_id'], ['id' => $id], null) : [];
        if ($rows === []) {
            throw UniversityException::notFound('Attendance freeze not found.');
        }
        $this->assertInScope($actor, (int) $rows[0]['org_unit_id']);

        return $rows[0];
    }

    private function presentFreeze(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'programme_id' => (int) $r['programme_id'], 'programme_code' => $r['programme_code'], 'semester_no' => (int) $r['semester_no'],
            'academy_year_id' => (int) $r['academy_year_id'], 'academy_year_name' => $r['academy_year_name'], 'term' => $r['term'],
            'from_date' => $r['from_date'], 'cutoff_date' => $r['cutoff_date'], 'status' => $r['status'], 'row_count' => (int) $r['row_count'],
            'frozen_at' => $r['frozen_at'], 'reopened_at' => $r['reopened_at'], 'reopen_reason' => $r['reopen_reason'],
        ];
    }

    private function presentSummary(array $s): array
    {
        return [
            'course_registration_id' => (int) $s['course_registration_id'], 'course_code' => $s['course_code'] ?? null, 'course_title' => $s['course_title'] ?? null,
            'basis' => $s['basis'], 'exempt_reason' => $s['exempt_reason'], 'held' => (int) $s['held'], 'attended' => $s['attended'], 'percent' => $s['percent'],
            'required_pct' => $s['required_pct'], 'condonation_pct' => $s['condonation_pct'], 'result' => $s['result'],
            'condonation_id' => $s['condonation_id'] === null ? null : (int) $s['condonation_id'],
        ];
    }

    /**
     * {programme_id, semester_no, academy_year_id, term, cutoff_date?} — administrator only.
     * Stores the snapshot of every open / completed registration of that
     * programme semester. A reopened freeze is frozen again (snapshot replaced).
     */
    public function freeze(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $errors = [];
        $programmeId = $this->positiveInt($input['programme_id'] ?? null);
        $programme = $programmeId === null ? null : $this->model->programme($actor['branch_id'], $programmeId);
        if ($programme === null) {
            $errors['programme_id'] = 'Choose a programme.';
        }
        $semesterNo = $this->intIn($input['semester_no'] ?? null, 1, $programme === null ? 20 : max(1, (int) $programme['duration_semesters'] * 2), 'semester_no', $errors, false, 'Semester');
        $year = $this->academyYearOf($actor, $input['academy_year_id'] ?? null, 'academy_year_id', $errors, false);
        $term = $this->choice($input['term'] ?? null, self::TERMS, 'term', $errors);
        $cutoff = $this->date($input['cutoff_date'] ?? null, 'cutoff_date', $errors, false, 'Cut-off date');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $calendars = $this->model->publishedCalendars($actor['branch_id'], (int) $year['id'], $term);
        $cal = $calendars[$programmeId] ?? $calendars[0] ?? null;
        $cutoff ??= $cal['attendance_cutoff'] ?? null;
        $from = (string) ($cal['teaching_start'] ?? $year['start_date']);
        if ($cutoff === null) {
            throw UniversityException::validation(['cutoff_date' => 'Set the attendance cut-off in the published term calendar, or send cutoff_date.']);
        }
        if ($cutoff < $from) {
            throw UniversityException::validation(['cutoff_date' => 'The cut-off date must be on or after teaching start (' . $from . ').']);
        }
        if ($cutoff > ($this->today)()) {
            throw UniversityException::conflict('The cut-off date ' . $cutoff . ' has not been reached yet.', 'CUTOFF_NOT_REACHED');
        }
        $regs = $this->model->registrations($actor['branch_id'], ['programme_id' => $programmeId, 'semester_no' => $semesterNo, 'academy_year_id' => (int) $year['id'], 'term' => $term], null, self::MAX_REGISTRATIONS);
        if ($regs === []) {
            throw UniversityException::conflict('No student is registered for semester ' . $semesterNo . ' of ' . $programme['code'] . ' in ' . $year['name'] . ' ' . $term . ' term.', 'NO_REGISTRATIONS');
        }
        $results = $this->evaluate($actor['branch_id'], $regs, $cutoff, false);
        $id = (int) $this->model->transaction(function () use ($actor, $programmeId, $semesterNo, $year, $term, $from, $cutoff, $results) {
            $existing = $this->model->lockFreezeOfCohort($programmeId, $semesterNo, (int) $year['id'], $term);
            if ($existing !== null && $existing['status'] === 'frozen') {
                throw UniversityException::conflict('Attendance of this semester is already frozen. Reopen it first to freeze again.', 'ALREADY_FROZEN');
            }
            $rows = [];
            foreach ($results as $rid => $result) {
                foreach ($result['courses'] as $c) {
                    $rows[] = [
                        'semester_registration_id' => $rid, 'course_registration_id' => $c['course_registration_id'], 'basis' => $c['basis'], 'exempt_reason' => $c['exempt_reason'],
                        'held' => $c['held'], 'attended' => $c['attended'], 'percent' => $c['percent'], 'required_pct' => $c['required_pct'],
                        'condonation_pct' => $c['condonation_pct'], 'result' => $c['result'], 'condonation_id' => $c['condonation_id'],
                    ];
                }
            }
            $data = ['from_date' => $from, 'cutoff_date' => $cutoff, 'status' => 'frozen', 'row_count' => count($rows), 'frozen_by' => $actor['id'], 'frozen_at' => ($this->now)()];
            if ($existing !== null) {
                $id = (int) $existing['id'];
                $this->model->deleteSummaries($id);
                $this->model->updateFreeze($id, $data);
            } else {
                $id = $this->model->insertFreeze($data + ['fk_branchID' => $actor['branch_id'], 'programme_id' => $programmeId, 'semester_no' => $semesterNo, 'academy_year_id' => (int) $year['id'], 'term' => $term]);
            }
            $this->model->insertSummaries(array_map(static fn ($r) => $r + ['freeze_id' => $id], $rows));

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['programme_id' => $programmeId, 'semester_no' => $semesterNo, 'academy_year_id' => (int) $year['id'], 'term' => $term, 'cutoff_date' => $cutoff], 'Attendance frozen');

        return $this->freezeDetail($actor, $id);
    }

    /** {reason} — administrator only; refused once U5 exam forms use the freeze. */
    public function reopenFreeze(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $this->requireFreeze($actor, $id);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $reason) {
            $locked = $this->model->lockFreeze($actor['branch_id'], $id);
            if ($locked === null || $locked['status'] !== 'frozen') {
                throw UniversityException::conflict('This freeze is not frozen.', 'INVALID_STATUS');
            }
            if ($this->model->freezeUsedByExams($id)) {
                throw UniversityException::conflict('Exam forms already use this attendance, so it cannot be reopened.', 'IN_USE');
            }
            $this->model->updateFreeze($id, ['status' => 'reopened', 'reopened_by' => $actor['id'], 'reopened_at' => ($this->now)(), 'reopen_reason' => $reason]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'frozen'], ['status' => 'reopened', 'reason' => $reason], 'Attendance freeze reopened');

        return $this->freezeDetail($actor, $id);
    }
}
