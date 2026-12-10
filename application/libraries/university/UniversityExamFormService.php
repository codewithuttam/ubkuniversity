<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExamSupport.php';
require_once __DIR__ . '/UniversityExamAccounting.php';
require_once __DIR__ . '/UniversityScopeService.php';

/**
 * Exam forms, eligibility, fees and seat numbers (module U5a, E5-Q4..Q6).
 *
 * - Regular sessions: "generate" makes one draft form per open / completed
 *   semester registration of each covered programme semester. Its courses
 *   are the registered courses that have an external paper (audit courses
 *   and courses without external marks are left out).
 * - Eligibility per course, stored with reason codes: attendance from the
 *   frozen U4 snapshot (eligible / condoned / exempt / no data pass;
 *   ATTENDANCE_SHORTAGE, ATTENDANCE_NOT_FROZEN fail), the registration's fee
 *   clearance (FEES_PENDING) and the student's status (STUDENT_NOT_ACTIVE).
 *   The exam office may override one course with a reason.
 * - Supplementary / backlog / improvement: forms are added per student with
 *   courses from their earlier registrations. Until results exist (U5c) the
 *   exam office confirms that a course is really pending.
 * - Status draft → submitted → verified (department) → approved (exam
 *   office), or rejected. No M4 approval run per form (thousands per session).
 * - Fee: form fee + fee per eligible course (+ late fee after the forms close
 *   date), from the session or the programme override. Payments post a
 *   Receipt voucher through the existing accounting; a cancel posts a
 *   reversal. Approval needs the fee paid or waived and gives the seat number
 *   from number series exam_seat.
 */
class UniversityExamFormService
{
    use UniversityExamSupport;

    public const FORM_STATUSES = ['draft', 'submitted', 'verified', 'approved', 'rejected'];
    public const FEE_STATUSES = ['pending', 'paid', 'waived'];
    public const MODES = ['cash', 'bank', 'online', 'dd', 'other'];
    public const SEQ_SCOPES = ['branch', 'year', 'programme', 'programme_year'];
    public const DEFAULT_SEAT_PATTERN = '{YY}{PROG}{SEQ4}';
    private const ACTIVE_FOR_REPEAT = ['active', 'detained', 'year_back', 'passed_out'];
    private const MAX_BULK = 1000;
    private const MAX_PAGE = 500;

    private $model;
    private UniversityScopeService $scopes;
    private ?UniversityExamAccounting $accounting;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;
    /** U7: fn(int $registrationId): ?int live overdue paise of the semester demand (null = student finance not live / no demand). */
    private $feeCheck = null;

    /** @param UniversityExamAccounting|null $accounting null where the accounting module is not installed */
    public function __construct($model, UniversityScopeService $scopes, ?UniversityExamAccounting $accounting, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->accounting = $accounting;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    /** U7-Q8: eligibility asks student finance for the live overdue amount instead of the stored fee status (a waiver still counts). */
    public function withFeeCheck(callable $overdue): self
    {
        $this->feeCheck = $overdue;

        return $this;
    }

    // -------------------------------------------------------------- reading

    /** Filters: session_id (required), programme_id, semester_no, status, fee_status, student_academic_id, q, limit, offset */
    public function forms(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $this->positiveInt($filters['session_id'] ?? null) ?? 0);
        $clean = ['session_id' => (int) $session['id']];
        foreach (['programme_id', 'semester_no', 'student_academic_id'] as $key) {
            if (($id = $this->positiveInt($filters[$key] ?? null)) !== null) {
                $clean[$key] = $id;
            }
        }
        foreach (['status' => self::FORM_STATUSES, 'fee_status' => self::FEE_STATUSES] as $key => $allowed) {
            if (in_array($filters[$key] ?? null, $allowed, true)) {
                $clean[$key] = $filters[$key];
            }
        }
        if (is_string($filters['q'] ?? null) && trim($filters['q']) !== '') {
            $clean['q'] = mb_substr(trim($filters['q']), 0, 60);
        }
        $limit = min(self::MAX_PAGE, $this->positiveInt($filters['limit'] ?? null) ?? 100);
        $offset = is_numeric($filters['offset'] ?? null) ? max(0, (int) $filters['offset']) : 0;
        $page = $this->model->forms($actor['branch_id'], $clean, $this->unitScope($actor), $limit, $offset);
        $courses = [];
        foreach ($this->model->formCourses(array_map(static fn ($r) => (int) $r['id'], $page['rows'])) as $c) {
            $courses[(int) $c['form_id']][] = $c;
        }

        return ['total' => $page['total'], 'limit' => $limit, 'offset' => $offset, 'rows' => array_map(fn ($r) => $this->presentForm($r, $courses[(int) $r['id']] ?? [], null), $page['rows'])];
    }

    public function formDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $form = $this->requireForm($actor, $id);
        $ticket = $this->model->activeTickets([$id])[$id] ?? null;

        return $this->presentForm($form, $this->model->formCourses([$id]), $this->model->payments([$id])) + [
            'hall_ticket' => $ticket === null ? null : ['id' => (int) $ticket['id'], 'version' => (int) $ticket['version'], 'issued_at' => $ticket['issued_at']],
        ];
    }

    private function presentForm(array $f, array $courses, ?array $payments): array
    {
        $out = [
            'id' => (int) $f['id'], 'session_id' => (int) $f['session_id'], 'session_code' => $f['session_code'], 'exam_type' => $f['exam_type'],
            'student_academic_id' => (int) $f['student_academic_id'], 'enrolment_no' => $f['enrolment_no'], 'name' => $this->name($f),
            'programme_id' => (int) $f['programme_id'], 'programme_code' => $f['programme_code'], 'semester_no' => (int) $f['semester_no'],
            'semester_registration_id' => $f['semester_registration_id'] === null ? null : (int) $f['semester_registration_id'],
            'seat_no' => $f['seat_no'], 'status' => $f['status'], 'reject_reason' => $f['reject_reason'],
            'fee' => ['form' => $f['fee_form'], 'courses' => $f['fee_courses'], 'late' => $f['fee_late'], 'total' => $f['fee_total'], 'paid' => $f['fee_paid'], 'status' => $f['fee_status'], 'waiver_reason' => $f['waiver_reason']],
            'submitted_at' => $f['submitted_at'], 'verified_at' => $f['verified_at'], 'approved_at' => $f['approved_at'],
            'courses' => array_map(static fn ($c) => [
                'id' => (int) $c['id'], 'course_id' => (int) $c['course_id'], 'course_code' => $c['course_code'], 'course_title' => $c['course_title'], 'kind' => $c['kind'],
                'course_registration_id' => $c['course_registration_id'] === null ? null : (int) $c['course_registration_id'],
                'attendance_result' => $c['attendance_result'], 'eligible' => (int) $c['eligible'] === 1,
                'reasons' => $c['reasons'] === null || $c['reasons'] === '' ? [] : explode(',', $c['reasons']),
                'override_reason' => $c['override_reason'], 'overridden_at' => $c['overridden_at'],
            ], $courses),
        ];
        if ($payments !== null) {
            $out['payments'] = array_map(static fn ($p) => [
                'id' => (int) $p['id'], 'amount' => $p['amount'], 'paid_on' => $p['paid_on'], 'mode' => $p['mode'], 'reference' => $p['reference'],
                'voucher_id' => $p['voucher_id'] === null ? null : (int) $p['voucher_id'], 'status' => $p['status'], 'cancel_reason' => $p['cancel_reason'],
                'reversal_voucher_id' => $p['reversal_voucher_id'] === null ? null : (int) $p['reversal_voucher_id'],
            ], $payments);
        }

        return $out;
    }

    // ----------------------------------------------------------- eligibility

    /**
     * Reason codes for one regular course. Empty = eligible.
     *
     * @return array{reasons: list<string>, summary: ?array}
     */
    private function regularChecks(array $registration, string $studentStatus, array $courseReg, array $frozen): array
    {
        $reasons = [];
        $overdue = $this->feeCheck === null || $registration['fee_status'] === 'waived' ? null : ($this->feeCheck)((int) $registration['id']);
        if ($overdue !== null ? $overdue > 0 : $registration['fee_status'] === 'pending') {
            $reasons[] = 'FEES_PENDING';
        }
        if ($studentStatus !== 'active') {
            $reasons[] = 'STUDENT_NOT_ACTIVE';
        }
        $summary = $frozen[(int) $courseReg['id']] ?? null;
        if ($summary === null) {
            $reasons[] = 'ATTENDANCE_NOT_FROZEN';
        } elseif ($summary['result'] === 'shortage') {
            $reasons[] = 'ATTENDANCE_SHORTAGE';
        }

        return ['reasons' => $reasons, 'summary' => $summary];
    }

    /** A course has an external paper (not audit, external marks set, assessment not "none"). */
    private static function hasPaper(array $course): bool
    {
        return ($course['kind'] ?? '') !== 'audit' && $course['assessment'] !== 'none' && (int) $course['max_external'] > 0;
    }

    private function assertFormsEditable(array $session): void
    {
        if (!in_array($session['status'], ['draft', 'forms_open', 'forms_closed'], true)) {
            throw UniversityException::conflict('Hall tickets are issued for this session; forms can no longer be added.', 'INVALID_STATUS');
        }
    }

    /** Programme override row of a session for a programme (+ semester when given). */
    private function cohort(int $sessionId, int $programmeId, ?int $semesterNo): ?array
    {
        foreach ($this->model->sessionProgrammes($sessionId) as $p) {
            if ((int) $p['programme_id'] === $programmeId && ($semesterNo === null || (int) $p['semester_no'] === $semesterNo)) {
                return $p;
            }
        }

        return null;
    }

    /**
     * Regular sessions: one draft form per registration of the covered
     * programme semesters that has none yet. {programme_id?, semester_no?} — exam office.
     */
    public function generate(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        if ($session['exam_type'] !== 'regular') {
            throw UniversityException::conflict('Forms of a ' . $session['exam_type'] . ' session are added per student.', 'NOT_REGULAR');
        }
        $this->assertFormsEditable($session);
        $programmeId = $this->positiveInt($input['programme_id'] ?? null);
        $semesterNo = $this->positiveInt($input['semester_no'] ?? null);
        $cohorts = array_values(array_filter($this->model->sessionProgrammes($sessionId), static fn ($p) => ($programmeId === null || (int) $p['programme_id'] === $programmeId) && ($semesterNo === null || (int) $p['semester_no'] === $semesterNo)));
        if ($cohorts === []) {
            throw UniversityException::conflict('The session covers no matching programme semester.', 'NO_PROGRAMMES');
        }
        $created = 0;
        $skipped = [];
        foreach ($cohorts as $cohort) {
            $regs = $this->model->registrationsWithoutForm($actor['branch_id'], $sessionId, (int) $session['academy_year_id'], (string) $session['term'], (int) $cohort['programme_id'], (int) $cohort['semester_no']);
            $made = $this->createRegularForms($actor, $session, $cohort, $regs);
            $created += $made['created'];
            $skipped = array_merge($skipped, $made['skipped']);
        }
        $this->log($actor, 'CREATE', $sessionId, [], ['created' => $created, 'skipped' => count($skipped)], 'Exam forms generated');

        return ['session_id' => $sessionId, 'created' => $created, 'skipped' => $skipped];
    }

    /** @return array{created:int, skipped: list<array>} */
    private function createRegularForms(array $actor, array $session, array $cohort, array $regs): array
    {
        $courses = [];
        foreach ($this->model->registrationCourses(array_map(static fn ($r) => (int) $r['id'], $regs)) as $c) {
            if (self::hasPaper($c)) {
                $courses[(int) $c['semester_registration_id']][] = $c;
            }
        }
        $all = array_merge(...array_values($courses ?: [[]]));
        $frozen = $this->model->frozenAttendance(array_map(static fn ($c) => (int) $c['id'], $all));
        $created = 0;
        $skipped = [];
        foreach ($regs as $reg) {
            $list = $courses[(int) $reg['id']] ?? [];
            if ($this->model->debarringCase($actor['branch_id'], (int) $reg['student_academic_id'], (int) $session['id']) !== null) {
                $skipped[] = ['student_academic_id' => (int) $reg['student_academic_id'], 'enrolment_no' => $reg['enrolment_no'], 'code' => 'STUDENT_DEBARRED'];
                continue;
            }
            if ($list === []) {
                $skipped[] = ['student_academic_id' => (int) $reg['student_academic_id'], 'enrolment_no' => $reg['enrolment_no'], 'code' => 'NO_EXAM_COURSES'];
                continue;
            }
            $rows = [];
            foreach ($list as $c) {
                $check = $this->regularChecks($reg, (string) $reg['student_status'], $c, $frozen);
                $rows[] = [
                    'course_id' => (int) $c['course_id'], 'course_registration_id' => (int) $c['id'], 'kind' => $c['kind'] === 'backlog' ? 'backlog' : 'regular',
                    'attendance_summary_id' => $check['summary'] === null ? null : (int) $check['summary']['id'], 'attendance_result' => $check['summary']['result'] ?? null,
                    'eligible' => $check['reasons'] === [] ? 1 : 0, 'reasons' => $check['reasons'] === [] ? null : implode(',', $check['reasons']),
                ];
            }
            $this->model->transaction(function () use ($actor, $session, $cohort, $reg, $rows) {
                $fee = $this->feeParts($session, $cohort, count(array_filter($rows, static fn ($r) => $r['eligible'] === 1)), false);
                $formId = $this->model->insertForm([
                    'fk_branchID' => $actor['branch_id'], 'session_id' => (int) $session['id'], 'student_academic_id' => (int) $reg['student_academic_id'],
                    'semester_registration_id' => (int) $reg['id'], 'programme_id' => (int) $cohort['programme_id'], 'semester_no' => (int) $cohort['semester_no'],
                    'status' => 'draft', 'created_by' => $actor['id'],
                ] + $this->feeColumns($fee, 0, 'pending'));
                foreach ($rows as $row) {
                    $this->model->insertFormCourse($row + ['form_id' => $formId]);
                }

                return $formId;
            });
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * One form for one student. Regular sessions: from the student's
     * registration (late registration). Other types: {courses: [course_id, ...]}
     * from the student's earlier registrations. {session_id, student_academic_id, courses?}
     */
    public function createForm(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $this->positiveInt($input['session_id'] ?? null) ?? 0);
        $this->assertFormsEditable($session);
        $academic = ($aid = $this->positiveInt($input['student_academic_id'] ?? null)) === null ? null : $this->model->academic($actor['branch_id'], $aid);
        if ($academic === null) {
            throw UniversityException::notFound('Student record not found.');
        }
        $this->assertInScope($actor, (int) $academic['org_unit_id']);
        if (!$this->isExamOffice($actor) && $session['status'] !== 'forms_open') {
            throw UniversityException::conflict('Exam forms are not open for this session.', 'FORMS_CLOSED');
        }
        if ($this->model->forms($actor['branch_id'], ['session_id' => (int) $session['id'], 'student_academic_id' => (int) $academic['id']], null, 1, 0)['total'] > 0) {
            throw UniversityException::conflict('The student already has a form in this session.', 'DUPLICATE');
        }
        if ($this->model->debarringCase($actor['branch_id'], (int) $academic['id'], (int) $session['id']) !== null) {
            throw UniversityException::conflict('The student is debarred from this exam session (unfair-means decision).', 'STUDENT_DEBARRED');
        }
        if ($session['exam_type'] === 'regular') {
            $made = null;
            foreach ($this->model->sessionProgrammes((int) $session['id']) as $cohort) {
                if ((int) $cohort['programme_id'] !== (int) $academic['programme_id']) {
                    continue;
                }
                $regs = $this->model->registrationsWithoutForm($actor['branch_id'], (int) $session['id'], (int) $session['academy_year_id'], (string) $session['term'], (int) $cohort['programme_id'], (int) $cohort['semester_no'], (int) $academic['id']);
                if ($regs !== []) {
                    $made = $this->createRegularForms($actor, $session, $cohort, $regs);
                    break;
                }
            }
            if ($made === null) {
                throw UniversityException::conflict('The student has no registration for a programme semester this session covers.', 'NOT_REGISTERED');
            }
            if ($made['created'] === 0) {
                throw UniversityException::conflict('The student\'s registration has no course with an external exam.', 'NO_EXAM_COURSES');
            }
        } else {
            $this->createRepeatForm($actor, $session, $academic, $input['courses'] ?? null, $input['override_reason'] ?? null);
        }
        $form = $this->model->forms($actor['branch_id'], ['session_id' => (int) $session['id'], 'student_academic_id' => (int) $academic['id']], null, 1, 0)['rows'][0];
        $this->log($actor, 'CREATE', (int) $form['id'], [], ['session_id' => (int) $session['id'], 'student_academic_id' => (int) $academic['id']], 'Exam form created');

        return $this->formDetail($actor, (int) $form['id']);
    }

    private function createRepeatForm(array $actor, array $session, array $academic, $courseIds, $overrideReason = null): void
    {
        $ids = is_array($courseIds) && array_is_list($courseIds) && count($courseIds) <= 30 ? array_values(array_unique(array_filter(array_map(fn ($v) => $this->positiveInt(is_int($v) ? $v : (string) $v), $courseIds)))) : null;
        if ($ids === null || $ids === []) {
            throw UniversityException::validation(['courses' => 'Send a list of up to 30 course ids from the student\'s earlier semesters.']);
        }
        $earlier = [];
        foreach ($this->model->earlierCourses((int) $academic['id']) as $c) {
            $earlier[(int) $c['course_id']] = $c;
        }
        $errors = [];
        foreach ($ids as $i => $cid) {
            if (!isset($earlier[$cid])) {
                $errors['courses.' . $i] = 'Course id ' . $cid . ' was not taken by the student in an earlier semester.';
            } elseif (!self::hasPaper($earlier[$cid] + ['kind' => 'core'])) {
                $errors['courses.' . $i] = $earlier[$cid]['course_code'] . ' has no external exam.';
            }
        }
        $kind = $session['exam_type'] === 'improvement' ? 'improvement' : 'backlog';
        $override = null;
        $outcomes = $errors === [] ? $this->model->currentCourseOutcomes((int) $academic['id']) : null;
        if ($outcomes !== null) {
            // U5c: a backlog exam is for a course not passed, an improvement for one passed; otherwise only with an exam-office override.
            $unusual = [];
            foreach ($ids as $i => $cid) {
                if (!isset($outcomes[$cid]) || $outcomes[$cid] !== ($kind === 'improvement')) {
                    $unusual[$i] = $earlier[$cid]['course_code'] . (!isset($outcomes[$cid]) ? ' has no published result' : ($kind === 'improvement' ? ' is not passed' : ' is already passed'));
                }
            }
            if ($unusual !== []) {
                $override = $this->text($overrideReason, 500, 'override_reason', $errors, false, 'Override reason');
                if ($override === null || !$this->isExamOffice($actor)) {
                    foreach ($unusual as $i => $msg) {
                        $errors['courses.' . $i] = $msg . '; ' . ($kind === 'improvement' ? 'an improvement' : 'a backlog') . ' exam needs an exam-office override_reason.';
                    }
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $cohort = $this->cohort((int) $session['id'], (int) $academic['programme_id'], null);
        if ($cohort === null) {
            throw UniversityException::conflict('This session does not cover the student\'s programme.', 'NOT_COVERED');
        }
        $reasons = in_array($academic['status'], self::ACTIVE_FOR_REPEAT, true) ? null : 'STUDENT_NOT_ACTIVE';
        $semester = max(array_map(static fn ($cid) => (int) $earlier[$cid]['semester_no'], $ids));
        $this->model->transaction(function () use ($actor, $session, $academic, $cohort, $ids, $earlier, $kind, $reasons, $semester, $override) {
            $fee = $this->feeParts($session, $cohort, $reasons === null ? count($ids) : 0, false);
            $formId = $this->model->insertForm([
                'fk_branchID' => $actor['branch_id'], 'session_id' => (int) $session['id'], 'student_academic_id' => (int) $academic['id'],
                'semester_registration_id' => null, 'programme_id' => (int) $academic['programme_id'], 'semester_no' => $semester, 'status' => 'draft', 'created_by' => $actor['id'],
            ] + $this->feeColumns($fee, 0, 'pending'));
            foreach ($ids as $cid) {
                $this->model->insertFormCourse([
                    'form_id' => $formId, 'course_id' => $cid, 'course_registration_id' => (int) $earlier[$cid]['course_registration_id'], 'kind' => $kind,
                    'eligible' => $reasons === null ? 1 : 0, 'reasons' => $reasons,
                ] + ($override !== null ? ['override_reason' => $override, 'overridden_by' => $actor['id'], 'overridden_at' => ($this->now)()] : []));
            }

            return $formId;
        });
    }

    /**
     * Runs the checks again on regular courses of forms not yet approved or
     * rejected (after a freeze, fee clearance or status change). Overridden
     * courses keep their override. {session_id, form_ids?} — exam office.
     */
    public function recheck(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $this->positiveInt($input['session_id'] ?? null) ?? 0);
        $filters = ['session_id' => (int) $session['id']];
        if (isset($input['form_ids'])) {
            $ids = $this->idList($input['form_ids']);
            if ($ids === null) {
                throw UniversityException::validation(['form_ids' => 'Send a list of up to ' . self::MAX_BULK . ' form ids.']);
            }
            $filters['ids'] = $ids;
        }
        $forms = array_values(array_filter($this->model->forms($actor['branch_id'], $filters, null, 5000, 0)['rows'], static fn ($f) => in_array($f['status'], ['draft', 'submitted', 'verified'], true)));
        $changed = 0;
        foreach ($forms as $form) {
            if ($this->refreshForm($session, $form)) {
                $changed++;
            }
        }
        $this->log($actor, 'UPDATE', (int) $session['id'], [], ['forms' => count($forms), 'changed' => $changed], 'Exam form eligibility re-checked');

        return ['session_id' => (int) $session['id'], 'forms' => count($forms), 'changed' => $changed];
    }

    /** Recomputes eligibility (regular courses, no override) and the fee of one form. True when anything changed. */
    private function refreshForm(array $session, array $form): bool
    {
        return (bool) $this->model->transaction(function () use ($session, $form) {
            $locked = $this->model->lockForm((int) $form['fk_branchID'], (int) $form['id']);
            $courses = $this->model->formCourses([(int) $form['id']]);
            $changed = false;
            if ($form['semester_registration_id'] !== null) {
                $reg = $this->model->registration((int) $form['fk_branchID'], (int) $form['semester_registration_id']);
                $academic = $this->model->academic((int) $form['fk_branchID'], (int) $form['student_academic_id']);
                $frozen = $this->model->frozenAttendance(array_filter(array_map(static fn ($c) => (int) $c['course_registration_id'], $courses)));
                foreach ($courses as $c) {
                    if ($c['override_reason'] !== null || $c['course_registration_id'] === null || $reg === null) {
                        continue;
                    }
                    $check = $this->regularChecks($reg, (string) $academic['status'], ['id' => (int) $c['course_registration_id']], $frozen);
                    $data = [
                        'attendance_summary_id' => $check['summary'] === null ? null : (int) $check['summary']['id'], 'attendance_result' => $check['summary']['result'] ?? null,
                        'eligible' => $check['reasons'] === [] ? 1 : 0, 'reasons' => $check['reasons'] === [] ? null : implode(',', $check['reasons']),
                    ];
                    if ((int) $c['eligible'] !== $data['eligible'] || (string) $c['reasons'] !== (string) $data['reasons'] || (string) $c['attendance_summary_id'] !== (string) $data['attendance_summary_id']) {
                        $this->model->updateFormCourse((int) $c['id'], $data);
                        $changed = true;
                    }
                }
            }

            return $this->updateFee($session, $locked, self::scaled((string) $locked['fee_late'], 2) > 0) || $changed;
        });
    }

    /** {eligible: true|false, reason} — exam office; not on approved or rejected forms. */
    public function overrideCourse(array $actor, int $formId, int $formCourseId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $form = $this->requireForm($actor, $formId);
        if (!in_array($form['status'], ['draft', 'submitted', 'verified'], true)) {
            throw UniversityException::conflict('This form is ' . $form['status'] . '; its courses cannot be changed.', 'INVALID_STATUS');
        }
        $course = null;
        foreach ($this->model->formCourses([$formId]) as $c) {
            if ((int) $c['id'] === $formCourseId) {
                $course = $c;
            }
        }
        if ($course === null) {
            throw UniversityException::notFound('Course not found on this form.');
        }
        $errors = [];
        if (!is_bool($input['eligible'] ?? null)) {
            $errors['eligible'] = 'Send eligible: true or false.';
        }
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $session = $this->requireSession($actor, (int) $form['session_id']);
        $this->model->transaction(function () use ($actor, $session, $formId, $formCourseId, $input, $reason) {
            $locked = $this->model->lockForm($actor['branch_id'], $formId);
            $this->model->updateFormCourse($formCourseId, ['eligible' => $input['eligible'] ? 1 : 0, 'override_reason' => $reason, 'overridden_by' => $actor['id'], 'overridden_at' => ($this->now)()]);
            $this->updateFee($session, $locked, self::scaled((string) $locked['fee_late'], 2) > 0);

            return true;
        });
        $this->log($actor, 'UPDATE', $formId, ['course' => $course['course_code'], 'eligible' => (int) $course['eligible'] === 1, 'reasons' => $course['reasons']], ['eligible' => $input['eligible'], 'reason' => $reason], 'Exam form course eligibility overridden');

        return $this->formDetail($actor, $formId);
    }

    // ------------------------------------------------------------------ fees

    /** @return array{form:int, courses:int, late:int} paise */
    private function feeParts(array $session, ?array $cohort, int $eligibleCourses, bool $late): array
    {
        $form = self::scaled((string) ($cohort['form_fee'] ?? $session['form_fee']), 2);
        $perCourse = self::scaled((string) ($cohort['course_fee'] ?? $session['course_fee']), 2);

        return ['form' => $form, 'courses' => $perCourse * $eligibleCourses, 'late' => $late ? self::scaled((string) $session['late_fee'], 2) : 0];
    }

    private function feeColumns(array $parts, int $paidPaise, string $currentStatus): array
    {
        $total = $parts['form'] + $parts['courses'] + $parts['late'];
        $status = $currentStatus === 'waived' ? 'waived' : ($paidPaise >= $total ? 'paid' : 'pending');

        return [
            'fee_form' => self::unscale($parts['form'], 2), 'fee_courses' => self::unscale($parts['courses'], 2), 'fee_late' => self::unscale($parts['late'], 2),
            'fee_total' => self::unscale($total, 2), 'fee_paid' => self::unscale($paidPaise, 2), 'fee_status' => $status,
        ];
    }

    /** Recalculates the fee of a locked form row (inside a transaction); true when it changed. */
    private function updateFee(array $session, array $form, bool $late): bool
    {
        $cohort = $this->cohort((int) $session['id'], (int) $form['programme_id'], (int) $form['semester_no']) ?? $this->cohort((int) $session['id'], (int) $form['programme_id'], null);
        $eligible = count(array_filter($this->model->formCourses([(int) $form['id']]), static fn ($c) => (int) $c['eligible'] === 1));
        $columns = $this->feeColumns($this->feeParts($session, $cohort, $eligible, $late), $this->model->paidPaise((int) $form['id']), (string) $form['fee_status']);
        foreach ($columns as $key => $value) {
            if ((string) $form[$key] !== (string) $value) {
                $this->model->updateForm((int) $form['id'], $columns);

                return true;
            }
        }

        return false;
    }

    /**
     * {amount, paid_on?, mode, reference?, payment_ledger_id?} — exam office or
     * scoped staff. Posts a Receipt voucher (Dr cash/bank, Cr the session's
     * exam-fee income ledger) where accounting is installed.
     */
    public function recordPayment(array $actor, int $formId, array $input): array
    {
        $this->assertReady($actor);
        $form = $this->requireForm($actor, $formId);
        if ($form['status'] === 'rejected' || $form['fee_status'] === 'waived') {
            throw UniversityException::conflict('No fee can be collected on a ' . ($form['status'] === 'rejected' ? 'rejected form' : 'waived fee') . '.', 'INVALID_STATUS');
        }
        $session = $this->requireSession($actor, (int) $form['session_id']);
        $errors = [];
        $amount = $this->money($input['amount'] ?? null, 'amount', $errors, false, 'Amount');
        $paidOn = $this->date($input['paid_on'] ?? null, 'paid_on', $errors, false, 'Paid on') ?? ($this->today)();
        $mode = $this->choice($input['mode'] ?? null, self::MODES, 'mode', $errors, 'cash');
        $reference = $this->text($input['reference'] ?? null, 100, 'reference', $errors, false, 'Reference');
        $ledgerId = $this->positiveInt(is_int($input['payment_ledger_id'] ?? null) ? $input['payment_ledger_id'] : (string) ($input['payment_ledger_id'] ?? ''));
        if ($amount !== null && self::scaled($amount, 2) === 0) {
            $errors['amount'] = 'Amount must be more than 0.';
        }
        if ($paidOn > ($this->today)()) {
            $errors['paid_on'] = 'Paid on cannot be in the future.';
        }
        if ($this->accounting !== null) {
            if ($session['income_ledger_id'] === null) {
                throw UniversityException::conflict('Set the exam-fee income ledger on the session first.', 'LEDGER_NOT_SET');
            }
            if ($ledgerId === null) {
                $errors['payment_ledger_id'] = 'Choose the cash or bank ledger the money went to.';
            } elseif ($errors === []) {
                try {
                    $this->accounting->validateLedgers((int) $session['income_ledger_id'], $ledgerId, (string) $amount);
                } catch (InvalidArgumentException $e) {
                    $errors['payment_ledger_id'] = $e->getMessage();
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $paymentId = (int) $this->model->transaction(function () use ($actor, $form, $session, $amount, $paidOn, $mode, $reference, $ledgerId) {
            $locked = $this->model->lockForm($actor['branch_id'], (int) $form['id']);
            $outstanding = self::scaled((string) $locked['fee_total'], 2) - $this->model->paidPaise((int) $form['id']);
            if (self::scaled($amount, 2) > $outstanding) {
                throw UniversityException::conflict('Only ' . self::unscale(max(0, $outstanding), 2) . ' is due on this form.', 'OVERPAYMENT');
            }
            $paymentId = $this->model->insertPayment([
                'form_id' => (int) $form['id'], 'amount' => $amount, 'paid_on' => $paidOn, 'mode' => $mode, 'reference' => $reference,
                'payment_ledger_id' => $this->accounting === null ? null : $ledgerId, 'income_ledger_id' => $this->accounting === null ? null : (int) $session['income_ledger_id'],
                'status' => 'active', 'created_by' => $actor['id'],
            ]);
            if ($this->accounting !== null) {
                $narration = 'Exam fee: ' . $form['enrolment_no'] . ' ' . $session['code'] . ($reference !== null ? ' (' . $reference . ')' : '');
                $voucherId = $this->accounting->postVoucher([
                    'voucher_type' => 'Receipt', 'date' => $paidOn, 'branch_id' => $actor['branch_id'], 'created_by' => $actor['id'],
                    'reference_module' => 'univexam_fee', 'reference_id' => $paymentId, 'narration' => $narration,
                    'entries' => [
                        ['ledger_id' => $ledgerId, 'amount' => (float) $amount, 'entry_type' => 'Dr', 'line_narration' => $narration],
                        ['ledger_id' => (int) $session['income_ledger_id'], 'amount' => (float) $amount, 'entry_type' => 'Cr', 'line_narration' => $narration],
                    ],
                ]);
                $this->model->updatePayment($paymentId, ['voucher_id' => $voucherId]);
            }
            $this->updateFee($session, $locked, self::scaled((string) $locked['fee_late'], 2) > 0);

            return $paymentId;
        });
        $this->log($actor, 'CREATE', $paymentId, [], ['form_id' => (int) $form['id'], 'amount' => $amount, 'mode' => $mode, 'posted' => $this->accounting !== null], 'Exam fee received');

        return $this->formDetail($actor, (int) $form['id']) + ['posted_to_accounts' => $this->accounting !== null];
    }

    /** {reason} — exam office; not once the form is approved. Posts a reversing Payment voucher. */
    public function cancelPayment(array $actor, int $formId, int $paymentId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $form = $this->requireForm($actor, $formId);
        if ($form['status'] === 'approved') {
            throw UniversityException::conflict('The form is approved. Revoke the approval before cancelling a payment.', 'FORM_APPROVED');
        }
        $payment = null;
        foreach ($this->model->payments([$formId]) as $p) {
            if ((int) $p['id'] === $paymentId && $p['status'] === 'active') {
                $payment = $p;
            }
        }
        if ($payment === null) {
            throw UniversityException::notFound('Active payment not found on this form.');
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 255, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $session = $this->requireSession($actor, (int) $form['session_id']);
        $this->model->transaction(function () use ($actor, $form, $session, $payment, $reason) {
            $locked = $this->model->lockForm($actor['branch_id'], (int) $form['id']);
            $reversal = null;
            if ($payment['voucher_id'] !== null && $this->accounting !== null) {
                $narration = 'Exam fee cancelled: ' . $form['enrolment_no'] . ' ' . $session['code'] . ' (' . $reason . ')';
                $reversal = $this->accounting->postVoucher([
                    'voucher_type' => 'Payment', 'date' => ($this->today)(), 'branch_id' => $actor['branch_id'], 'created_by' => $actor['id'],
                    'reference_module' => 'univexam_fee_reversal', 'reference_id' => (int) $payment['id'], 'narration' => $narration,
                    'entries' => [
                        ['ledger_id' => (int) $payment['income_ledger_id'], 'amount' => (float) $payment['amount'], 'entry_type' => 'Dr', 'line_narration' => $narration],
                        ['ledger_id' => (int) $payment['payment_ledger_id'], 'amount' => (float) $payment['amount'], 'entry_type' => 'Cr', 'line_narration' => $narration],
                    ],
                ]);
            }
            $this->model->updatePayment((int) $payment['id'], ['status' => 'cancelled', 'cancel_reason' => $reason, 'reversal_voucher_id' => $reversal, 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)()]);
            $this->updateFee($session, $locked, self::scaled((string) $locked['fee_late'], 2) > 0);

            return true;
        });
        $this->log($actor, 'UPDATE', $paymentId, ['status' => 'active', 'amount' => $payment['amount']], ['status' => 'cancelled', 'reason' => $reason], 'Exam fee payment cancelled');

        return $this->formDetail($actor, $formId);
    }

    /** {reason} — exam office. */
    public function waive(array $actor, int $formId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $form = $this->requireForm($actor, $formId);
        if ($form['status'] === 'rejected' || $form['fee_status'] !== 'pending') {
            throw UniversityException::conflict('Only a pending fee on a form that is not rejected can be waived.', 'INVALID_STATUS');
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 255, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->updateForm($formId, ['fee_status' => 'waived', 'waiver_reason' => $reason]);
        $this->log($actor, 'UPDATE', $formId, ['fee_status' => 'pending', 'fee_total' => $form['fee_total'], 'fee_paid' => $form['fee_paid']], ['fee_status' => 'waived', 'reason' => $reason], 'Exam fee waived');

        return $this->formDetail($actor, $formId);
    }

    /** Fee collection per programme semester. {session_id, format?: csv} */
    public function feeReport(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $this->positiveInt($filters['session_id'] ?? null) ?? 0);
        $rows = array_map(static fn ($r) => [
            'programme_id' => (int) $r['programme_id'], 'programme_code' => $r['programme_code'], 'semester_no' => (int) $r['semester_no'], 'forms' => (int) $r['forms'],
            'due' => self::unscale((int) $r['due'], 2), 'paid' => self::unscale((int) $r['paid'], 2), 'outstanding' => self::unscale(max(0, (int) $r['due'] - (int) $r['paid']), 2),
            'waived_forms' => (int) $r['waived'], 'pending_forms' => (int) $r['pending'],
        ], $this->model->feeTotals((int) $session['id'], $this->unitScope($actor)));
        $out = ['session_id' => (int) $session['id'], 'session_code' => $session['code'], 'rows' => $rows];
        if (($filters['format'] ?? null) === 'csv') {
            $lines = [['Programme', 'Semester', 'Forms', 'Due', 'Paid', 'Outstanding', 'Waived forms', 'Pending forms']];
            foreach ($rows as $r) {
                $lines[] = [$r['programme_code'], $r['semester_no'], $r['forms'], $r['due'], $r['paid'], $r['outstanding'], $r['waived_forms'], $r['pending_forms']];
            }
            $out['filename'] = 'exam-fees-' . $session['code'] . '.csv';
            $out['csv'] = self::csv($lines);
            unset($out['rows']);
        }

        return $out;
    }

    // --------------------------------------------------------------- status

    /** {action: submit | verify | approve | reject | reopen | revoke, reason?} */
    public function action(array $actor, int $formId, string $action, array $input): array
    {
        $this->assertReady($actor);
        $form = $this->requireForm($actor, $formId);
        $session = $this->requireSession($actor, (int) $form['session_id']);
        $reason = null;
        if (in_array($action, ['reject', 'revoke'], true)) {
            $errors = [];
            $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
        }
        $from = $form['status'];
        $this->model->transaction(function () use ($actor, $form, $session, $action, $reason) {
            $locked = $this->model->lockForm($actor['branch_id'], (int) $form['id']);
            if ($locked['status'] !== $form['status']) {
                throw UniversityException::conflict('The form was changed by someone else. Reload and try again.', 'STALE');
            }
            $now = ($this->now)();
            switch ($action) {
                case 'submit':
                    $this->assertStatus($locked, ['draft']);
                    $late = $this->assertWindow($actor, $session);
                    $this->assertEligibleCourse($locked);
                    $this->model->updateForm((int) $locked['id'], ['status' => 'submitted', 'submitted_by' => $actor['id'], 'submitted_at' => $now, 'reject_reason' => null]);
                    $this->updateFee($session, $locked, $late);
                    break;
                case 'verify':
                    $this->assertStatus($locked, ['submitted']);
                    $this->model->updateForm((int) $locked['id'], ['status' => 'verified', 'verified_by' => $actor['id'], 'verified_at' => $now]);
                    break;
                case 'approve':
                    $this->assertExamOffice($actor);
                    $this->assertStatus($locked, ['verified']);
                    $this->assertEligibleCourse($locked);
                    if (!in_array($locked['fee_status'], ['paid', 'waived'], true)) {
                        throw UniversityException::conflict('The exam fee is not paid or waived (due ' . $locked['fee_total'] . ', paid ' . $locked['fee_paid'] . ').', 'FEE_PENDING');
                    }
                    $seat = $locked['seat_no'] ?? $this->nextSeatNo($actor, $session, (int) $locked['programme_id']);
                    $this->model->updateForm((int) $locked['id'], ['status' => 'approved', 'approved_by' => $actor['id'], 'approved_at' => $now, 'seat_no' => $seat]);
                    break;
                case 'reject':
                    $this->assertStatus($locked, ['draft', 'submitted', 'verified']);
                    if ($locked['status'] === 'draft') {
                        $this->assertExamOffice($actor);
                    }
                    $this->model->updateForm((int) $locked['id'], ['status' => 'rejected', 'reject_reason' => $reason]);
                    break;
                case 'reopen':
                    $this->assertExamOffice($actor);
                    $this->assertStatus($locked, ['rejected']);
                    $this->model->updateForm((int) $locked['id'], ['status' => 'draft', 'submitted_at' => null, 'verified_at' => null, 'submitted_by' => null, 'verified_by' => null]);
                    break;
                case 'revoke':
                    $this->assertExamOffice($actor);
                    $this->assertStatus($locked, ['approved']);
                    if ($this->model->activeTickets([(int) $locked['id']]) !== [] || $this->model->seating((int) $session['id'], ['form_ids' => [(int) $locked['id']]]) !== []) {
                        throw UniversityException::conflict('Cancel the hall ticket and clear the seating of this form first.', 'IN_USE');
                    }
                    if ($this->model->formExamWork((int) $locked['id']) > 0) {
                        throw UniversityException::conflict('The student already has exam-day attendance or marks on this form.', 'IN_USE');
                    }
                    $this->model->updateForm((int) $locked['id'], ['status' => 'verified', 'approved_at' => null, 'approved_by' => null]);
                    break;
                default:
                    throw UniversityException::notFound('Unknown action.');
            }

            return true;
        });
        $this->log($actor, 'UPDATE', $formId, ['status' => $from], ['action' => $action, 'reason' => $reason], 'Exam form ' . $action);

        return $this->formDetail($actor, $formId);
    }

    /** {action: submit | verify | approve | reject, form_ids: [...], reason?} — per form result. */
    public function bulk(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $action = is_string($input['action'] ?? null) ? $input['action'] : '';
        $ids = $this->idList($input['form_ids'] ?? null);
        $errors = [];
        if (!in_array($action, ['submit', 'verify', 'approve', 'reject'], true)) {
            $errors['action'] = 'Choose one of: submit, verify, approve, reject.';
        }
        if ($ids === null || $ids === []) {
            $errors['form_ids'] = 'Send a list of up to ' . self::MAX_BULK . ' form ids.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $done = [];
        $failed = [];
        foreach ($ids as $id) {
            try {
                $form = $this->action($actor, $id, $action, $input);
                $done[] = ['id' => $id, 'status' => $form['status'], 'seat_no' => $form['seat_no']];
            } catch (UniversityException $e) {
                $failed[] = ['id' => $id, 'code' => $e->getErrorCode(), 'message' => $e->getMessage()];
            }
        }

        return ['done' => $done, 'failed' => $failed, 'done_count' => count($done), 'failed_count' => count($failed)];
    }

    private function assertStatus(array $form, array $allowed): void
    {
        if (!in_array($form['status'], $allowed, true)) {
            throw UniversityException::conflict('This form is ' . $form['status'] . '.', 'INVALID_STATUS');
        }
    }

    private function assertEligibleCourse(array $form): void
    {
        foreach ($this->model->formCourses([(int) $form['id']]) as $c) {
            if ((int) $c['eligible'] === 1) {
                return;
            }
        }
        throw UniversityException::conflict('The student is not eligible for any course on this form.', 'NO_ELIGIBLE_COURSE');
    }

    /**
     * Form window for submitting: staff only while forms are open and before
     * the (late) close date; the exam office any time before hall tickets.
     * Returns true when the late fee applies.
     */
    private function assertWindow(array $actor, array $session): bool
    {
        $today = ($this->today)();
        $office = $this->isExamOffice($actor);
        if (!$office) {
            if ($session['status'] !== 'forms_open') {
                throw UniversityException::conflict('Exam forms are not open for this session.', 'FORMS_CLOSED');
            }
            if ($session['forms_open_date'] !== null && $today < $session['forms_open_date']) {
                throw UniversityException::conflict('Exam forms open on ' . $session['forms_open_date'] . '.', 'FORMS_NOT_OPEN');
            }
            $last = $session['late_close_date'] ?? $session['forms_close_date'];
            if ($last !== null && $today > $last) {
                throw UniversityException::conflict('Exam forms closed on ' . $last . '. Ask the exam office.', 'FORMS_CLOSED');
            }
        }

        return $session['forms_close_date'] !== null && $today > $session['forms_close_date'];
    }

    // ---------------------------------------------------------- seat numbers

    public function seatSeries(array $actor): array
    {
        $this->assertReady($actor);
        $row = $this->model->numberSeries($actor['branch_id'], 'exam_seat');

        return [
            'pattern' => $row['pattern'] ?? self::DEFAULT_SEAT_PATTERN, 'seq_scope' => $row['seq_scope'] ?? 'programme_year', 'is_default' => $row === null,
            'tokens' => ['{YYYY}' => 'Start year of the session\'s academic year', '{YY}' => 'Same, 2 digits', '{PROG}' => 'Programme code (letters and digits only)', '{UNIT}' => 'Owning department code', '{SEQ3}..{SEQ6}' => 'Running number (exactly one)'],
        ];
    }

    /** {pattern, seq_scope} — exam office. */
    public function saveSeatSeries(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $errors = [];
        $pattern = is_string($input['pattern'] ?? null) ? trim($input['pattern']) : '';
        if ($pattern === '' || strlen($pattern) > 100 || preg_match_all('/\{SEQ[3-6]\}/', $pattern) !== 1 || preg_match('/^[A-Za-z0-9\/\-_.]*$/', (string) preg_replace('/\{(YYYY|YY|PROG|UNIT|SEQ[3-6])\}/', '', $pattern)) !== 1) {
            $errors['pattern'] = 'Use letters, digits, - / _ . and the tokens {YYYY} {YY} {PROG} {UNIT}, with exactly one {SEQ3}..{SEQ6}; up to 100 characters.';
        }
        $scope = $this->choice($input['seq_scope'] ?? null, self::SEQ_SCOPES, 'seq_scope', $errors, 'programme_year');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->saveNumberSeries($actor['branch_id'], 'exam_seat', ['pattern' => $pattern, 'seq_scope' => $scope, 'updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', 0, [], ['pattern' => $pattern, 'seq_scope' => $scope], 'Exam seat number pattern saved');

        return $this->seatSeries($actor);
    }

    /** Next seat number (inside the caller's transaction); never reused. */
    private function nextSeatNo(array $actor, array $session, int $programmeId): string
    {
        $series = $this->model->numberSeries($actor['branch_id'], 'exam_seat');
        if ($series === null) {
            $this->model->saveNumberSeries($actor['branch_id'], 'exam_seat', ['pattern' => self::DEFAULT_SEAT_PATTERN, 'seq_scope' => 'programme_year', 'updated_by' => $actor['id']]);
            $series = $this->model->numberSeries($actor['branch_id'], 'exam_seat');
        }
        $programme = $this->model->programme($actor['branch_id'], $programmeId);
        $scopeKey = ['branch' => 'ALL', 'year' => 'Y' . (int) $session['academy_year_id'], 'programme' => 'P' . $programmeId, 'programme_year' => 'P' . $programmeId . '-Y' . (int) $session['academy_year_id']][$series['seq_scope']] ?? 'ALL';
        $year = substr((string) $session['year_start'], 0, 4);
        $clean = static fn ($code): string => strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $code));
        for ($i = 0; $i < 50; $i++) {
            $seq = $this->model->nextCounter((int) $series['id'], $scopeKey);
            $number = (string) preg_replace_callback('/\{(YYYY|YY|PROG|UNIT|SEQ([3-6]))\}/', static function (array $m) use ($year, $programme, $seq, $clean): string {
                switch ($m[1]) {
                    case 'YYYY':
                        return $year;
                    case 'YY':
                        return substr($year, 2);
                    case 'PROG':
                        return $clean($programme['code'] ?? '');
                    case 'UNIT':
                        return $clean($programme['org_unit_code'] ?? '');
                    default:
                        return str_pad((string) $seq, (int) $m[2], '0', STR_PAD_LEFT);
                }
            }, (string) $series['pattern']);
            if (strlen($number) > 40) {
                throw UniversityException::conflict('The seat number pattern makes numbers longer than 40 characters. Shorten it.', 'PATTERN_TOO_LONG');
            }
            if (!$this->model->seatTaken((int) $session['id'], $number)) {
                return $number;
            }
        }
        throw UniversityException::conflict('Could not find a free seat number. Check the number pattern.', 'NUMBER_EXHAUSTED');
    }

    // ---------------------------------------------------------------- helpers

    /** @return list<int>|null */
    private function idList($value): ?array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > self::MAX_BULK) {
            return null;
        }
        $ids = [];
        foreach ($value as $item) {
            $id = $this->positiveInt(is_int($item) ? $item : (string) $item);
            if ($id === null) {
                return null;
            }
            $ids[$id] = $id;
        }

        return array_values($ids);
    }

    private static function csv(array $lines): string
    {
        return implode("\r\n", array_map(static fn (array $line) => implode(',', array_map(static function ($cell): string {
            $cell = (string) $cell;
            if ($cell !== '' && in_array($cell[0], ['=', '+', '-', '@'], true) && !is_numeric($cell)) {
                $cell = "'" . $cell;
            }

            return '"' . str_replace('"', '""', $cell) . '"';
        }, $line)), $lines));
    }
}
