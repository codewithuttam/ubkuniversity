<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityStudentSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';

/**
 * University student records (module U3, design
 * docs/university/E3_U3_Student_Lifecycle_Design.html): enrolment of an
 * existing student (E3-Q2), enrolment number / PRN from a pattern (E3-Q1),
 * ABC / APAAR IDs, and status changes with reason and audit (E3-Q5).
 */
class UniversityStudentService
{
    use UniversityStudentSupport;

    public const STATUSES = ['active', 'detained', 'year_back', 'dropped', 'transferred_out', 'migrated_out', 'passed_out', 'exited', 'cancelled'];
    public const ENTRY_TYPES = ['regular', 'lateral', 'transfer_in'];
    public const TRACKS = ['common', 'honours', 'research', 'minor', 'major'];
    public const SEQ_SCOPES = ['branch', 'year', 'programme', 'programme_year'];
    public const DEFAULT_PATTERN = '{YYYY}{PROG}{SEQ4}';

    /** event => [statuses it may start from, status it leads to, student leaves (legacy Leave)] */
    public const EVENTS = [
        'detained'           => [['active'], 'detained', false],
        'year_back'          => [['active'], 'year_back', false],
        'reinstated'         => [['detained', 'year_back'], 'active', false],
        'dropped'            => [['active', 'detained', 'year_back'], 'dropped', true],
        'transferred_out'    => [['active', 'detained', 'year_back'], 'transferred_out', true],
        'migrated_out'       => [['active', 'detained', 'year_back', 'passed_out', 'exited'], 'migrated_out', true],
        'passed_out'         => [['active'], 'passed_out', true],
        'exited'             => [['active'], 'exited', true],
        'cancelled'          => [['active', 'detained', 'year_back', 'dropped', 'transferred_out', 'migrated_out', 'passed_out', 'exited'], 'cancelled', true],
        'readmitted'         => [['dropped', 'cancelled', 'transferred_out', 'exited'], 'active', false],
        'programme_transfer' => [['active'], 'active', false],
    ];

    private const MAX_BULK = 500;
    private const MAX_PAGE = 200;

    private $model;
    private UniversityScopeService $scopes;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** Set while U8 applies a status itself (award, withdrawal, cancellation). */
    private bool $fromPhd = false;
    /** Set while U6 applies passed_out / exited on an award. */
    private bool $fromAward = false;
    /** U12 is applying a penalty (rustication -> dropped, expulsion -> cancelled): allowed even for a PhD scholar. */
    private bool $fromDiscipline = false;

    public function __construct($model, UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
    }

    public function options(array $actor): array
    {
        $this->assertReady($actor);
        $events = [];
        foreach (self::EVENTS as $event => [$from, $to, $leaves]) {
            $events[] = ['event' => $event, 'from' => $from, 'to' => $to, 'student_leaves' => $leaves];
        }

        return [
            'statuses'       => self::STATUSES,
            'events'         => $events,
            'entry_types'    => self::ENTRY_TYPES,
            'nep_tracks'     => self::TRACKS,
            'terms'          => ['odd', 'even'],
            'number_series'  => $this->numberSeries($actor),
        ];
    }

    // --------------------------------------------------------- number series

    public function numberSeries(array $actor): array
    {
        $this->assertReady($actor);
        $row = $this->model->numberSeries($actor['branch_id'], 'enrolment');

        return [
            'series_key' => 'enrolment',
            'pattern'    => $row['pattern'] ?? self::DEFAULT_PATTERN,
            'seq_scope'  => $row['seq_scope'] ?? 'programme_year',
            'is_default' => $row === null,
            'tokens'     => ['{YYYY}' => 'Batch start year', '{YY}' => 'Batch start year, 2 digits', '{PROG}' => 'Programme code (letters and digits only)', '{UNIT}' => 'Owning department code', '{SEQ3}..{SEQ6}' => 'Running number with that many digits (exactly one)'],
        ];
    }

    /** {"pattern": "{YYYY}{PROG}{SEQ4}", "seq_scope": "programme_year"} */
    public function saveNumberSeries(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $errors = [];
        $pattern = is_string($input['pattern'] ?? null) ? trim($input['pattern']) : '';
        if (!$this->validPattern($pattern)) {
            $errors['pattern'] = 'Use letters, digits, - / _ . and the tokens {YYYY} {YY} {PROG} {UNIT}, with exactly one {SEQ3}..{SEQ6}; up to 100 characters.';
        }
        $scope = $this->choice($input['seq_scope'] ?? null, self::SEQ_SCOPES, 'seq_scope', $errors, 'programme_year');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $old = $this->numberSeries($actor);
        $this->model->saveNumberSeries($actor['branch_id'], 'enrolment', ['pattern' => $pattern, 'seq_scope' => $scope, 'updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', 0, $old, ['pattern' => $pattern, 'seq_scope' => $scope], 'Enrolment number pattern saved');

        return $this->numberSeries($actor);
    }

    private function validPattern(string $pattern): bool
    {
        if ($pattern === '' || strlen($pattern) > 100 || preg_match_all('/\{SEQ[3-6]\}/', $pattern) !== 1) {
            return false;
        }
        $rest = preg_replace('/\{(YYYY|YY|PROG|UNIT|SEQ[3-6])\}/', '', $pattern);

        return preg_match('/^[A-Za-z0-9\/\-_.]*$/', (string) $rest) === 1;
    }

    /** Next enrolment number for a programme + batch (inside the caller's transaction). */
    private function nextEnrolmentNo(array $actor, array $programme, array $batch): string
    {
        $series = $this->model->numberSeries($actor['branch_id'], 'enrolment');
        if ($series === null) {
            $this->model->saveNumberSeries($actor['branch_id'], 'enrolment', ['pattern' => self::DEFAULT_PATTERN, 'seq_scope' => 'programme_year', 'updated_by' => $actor['id']]);
            $series = $this->model->numberSeries($actor['branch_id'], 'enrolment');
        }
        $scopeKey = [
            'branch'         => 'ALL',
            'year'           => 'Y' . (int) $batch['id'],
            'programme'      => 'P' . (int) $programme['id'],
            'programme_year' => 'P' . (int) $programme['id'] . '-Y' . (int) $batch['id'],
        ][$series['seq_scope']] ?? 'ALL';
        $year = substr((string) $batch['start_date'], 0, 4);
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
                        return $clean($programme['code']);
                    case 'UNIT':
                        return $clean($programme['org_unit_code'] ?? '');
                    default:
                        return str_pad((string) $seq, (int) $m[2], '0', STR_PAD_LEFT);
                }
            }, (string) $series['pattern']);
            if (strlen($number) > 40) {
                throw UniversityException::conflict('The enrolment number pattern makes numbers longer than 40 characters. Shorten it.', 'PATTERN_TOO_LONG');
            }
            if (!$this->model->valueTaken($actor['branch_id'], 'enrolment_no', $number)) {
                return $number;
            }
        }
        throw UniversityException::conflict('Could not find a free enrolment number. Check the number pattern.', 'NUMBER_EXHAUSTED');
    }

    // ------------------------------------------------------------- reading

    /** Filters: programme_id, scheme_id, batch_academy_year_id, status, current_semester_no, entry_type, q, limit, offset */
    public function students(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        foreach (['programme_id', 'scheme_id', 'batch_academy_year_id', 'current_semester_no'] as $key) {
            if (($id = $this->positiveInt($filters[$key] ?? null)) !== null) {
                $clean[$key] = $id;
            }
        }
        if (in_array($filters['status'] ?? null, self::STATUSES, true)) {
            $clean['status'] = $filters['status'];
        }
        if (in_array($filters['entry_type'] ?? null, self::ENTRY_TYPES, true)) {
            $clean['entry_type'] = $filters['entry_type'];
        }
        if (is_string($filters['q'] ?? null) && trim($filters['q']) !== '') {
            $clean['q'] = mb_substr(trim($filters['q']), 0, 60);
        }
        $limit = min(self::MAX_PAGE, $this->positiveInt($filters['limit'] ?? null) ?? 50);
        $offset = is_numeric($filters['offset'] ?? null) ? max(0, (int) $filters['offset']) : 0;
        $page = $this->model->students($actor['branch_id'], $clean, $this->unitScope($actor), $limit, $offset);

        return ['total' => $page['total'], 'limit' => $limit, 'offset' => $offset, 'rows' => array_map(fn ($r) => $this->present($r), $page['rows'])];
    }

    /** Students placed in a programme class for the year who have no university record. */
    public function notEnrolled(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $errors = [];
        $year = $this->academyYearOf($actor, $filters['academy_year_id'] ?? null, 'academy_year_id', $errors, false);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $classId = $this->positiveInt($filters['class_id'] ?? null);

        return array_map(fn ($r) => [
            'student_id' => (int) $r['student_id'], 'admission_no' => $r['admission_no'], 'name' => $this->name($r),
            'class_id' => (int) $r['class_id'], 'class_name' => $r['class_name'], 'section_id' => $r['section_id'] === null ? null : (int) $r['section_id'],
            'programme_id' => (int) $r['programme_id'], 'programme_code' => $r['programme_code'], 'semester_no' => (int) $r['semester_no'],
        ], $this->model->notEnrolled($actor['branch_id'], (int) $year['id'], $classId, $this->unitScope($actor)));
    }

    public function studentDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $row = $this->requireAcademic($actor, $id);
        $registrations = $this->model->registrationsOf($id);
        $courses = [];
        foreach ($this->model->courseRegistrations(array_map(static fn ($r) => (int) $r['id'], $registrations)) as $c) {
            $courses[(int) $c['semester_registration_id']][] = [
                'id' => (int) $c['id'], 'course_id' => (int) $c['course_id'], 'course_code' => $c['course_code'], 'course_title' => $c['course_title'],
                'kind' => $c['kind'], 'credits' => $c['credits'], 'status' => $c['status'], 'basket_code' => $c['basket_code'],
            ];
        }

        return $this->present($row) + [
            'status_history' => array_map(static fn ($h) => [
                'id' => (int) $h['id'], 'event' => $h['event'], 'from_status' => $h['from_status'], 'to_status' => $h['to_status'],
                'effective_date' => $h['effective_date'], 'reason' => $h['reason'], 'reference_no' => $h['reference_no'],
                'from_scheme_code' => $h['from_scheme_code'], 'to_scheme_code' => $h['to_scheme_code'],
                'actor_id' => $h['actor_id'] === null ? null : (int) $h['actor_id'], 'actor_type' => $h['actor_type'], 'created_at' => $h['created_at'],
            ], $this->model->statusHistory($id)),
            'registrations' => array_map(static fn ($r) => [
                'id' => (int) $r['id'], 'academy_year_id' => (int) $r['academy_year_id'], 'academy_year_name' => $r['academy_year_name'], 'term' => $r['term'],
                'semester_no' => (int) $r['semester_no'], 'attempt' => (int) $r['attempt'], 'kind' => $r['kind'], 'status' => $r['status'],
                'fee_status' => $r['fee_status'], 'class_name' => $r['class_name'], 'section_name' => $r['section_name'], 'total_credits' => $r['total_credits'],
                'courses' => $courses[(int) $r['id']] ?? [],
            ], $registrations),
            'credit_transfers' => array_map(static fn ($t) => [
                'id' => (int) $t['id'], 'source_type' => $t['source_type'], 'source_course_title' => $t['source_course_title'], 'credits' => $t['credits'],
                'mapped_course_code' => $t['mapped_course_code'], 'status' => $t['status'],
            ], $this->model->creditTransfers($actor['branch_id'], ['student_academic_id' => $id], null)),
        ];
    }

    private function present(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'student_id' => (int) $r['student_id'], 'enrolment_no' => $r['enrolment_no'],
            'admission_no' => $r['admission_no'], 'name' => $this->name($r), 'gender' => $r['gender'] ?? null, 'mobileno' => $r['mobileno'] ?? null,
            'abc_id' => $r['abc_id'], 'apaar_id' => $r['apaar_id'],
            'programme_id' => (int) $r['programme_id'], 'programme_code' => $r['programme_code'], 'programme_name' => $r['programme_name'],
            'scheme_id' => (int) $r['scheme_id'], 'scheme_code' => $r['scheme_code'],
            'batch_academy_year_id' => (int) $r['batch_academy_year_id'], 'batch_name' => $r['batch_name'],
            'entry_type' => $r['entry_type'], 'entry_semester_no' => (int) $r['entry_semester_no'],
            'current_semester_no' => $r['current_semester_no'] === null ? null : (int) $r['current_semester_no'],
            'nep_track' => $r['nep_track'], 'status' => $r['status'], 'status_date' => $r['status_date'],
            'created_at' => $r['created_at'],
        ];
    }

    // ------------------------------------------------------------ enrolment

    /**
     * Makes an existing student a university student (E3-Q2).
     * {student_id, academy_year_id?, batch_academy_year_id?, scheme_id?, entry_type?, entry_semester_no?,
     *  nep_track?, abc_id?, apaar_id?, enrolment_no? (administrator only), remarks?}
     * The programme and the semester the student is in come from the class of
     * their Active student_session row in academy_year_id (default: their
     * current row). They register for that semester next.
     */
    public function enrol(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $plan = $this->planEnrolment($actor, $input);
        $id = (int) $this->model->transaction(function () use ($actor, $plan) {
            if ($this->model->academicIdOfStudent($plan['student']['id']) !== null) {
                throw UniversityException::conflict('This student is already enrolled.', 'ALREADY_ENROLLED');
            }
            $number = $plan['enrolment_no'] ?? $this->nextEnrolmentNo($actor, $plan['programme'], $plan['batch']);
            $id = $this->model->insertAcademic([
                'fk_branchID' => $actor['branch_id'], 'student_id' => $plan['student']['id'], 'enrolment_no' => $number,
                'abc_id' => $plan['abc_id'], 'apaar_id' => $plan['apaar_id'], 'programme_id' => (int) $plan['programme']['id'],
                'scheme_id' => (int) $plan['scheme']['id'], 'batch_academy_year_id' => (int) $plan['batch']['id'],
                'entry_type' => $plan['entry_type'], 'entry_semester_no' => $plan['entry_semester_no'],
                'current_semester_no' => $plan['current_semester_no'], 'nep_track' => $plan['nep_track'],
                'status' => 'active', 'status_date' => ($this->today)(), 'enrolled_by' => $actor['id'], 'updated_by' => $actor['id'],
            ]);
            $this->model->insertStatusEvent([
                'student_academic_id' => $id, 'event' => 'enrolled', 'from_status' => null, 'to_status' => 'active',
                'effective_date' => ($this->today)(), 'reason' => $plan['remarks'] ?? ('Enrolled in ' . $plan['programme']['code'] . ', semester ' . $plan['placed_semester_no']),
                'to_scheme_id' => (int) $plan['scheme']['id'], 'actor_id' => $actor['id'], 'actor_type' => $this->actorType($actor),
            ]);

            return $id;
        });
        $detail = $this->studentDetail($actor, $id);
        $this->log($actor, 'CREATE', $id, [], ['student_id' => $detail['student_id'], 'enrolment_no' => $detail['enrolment_no'], 'scheme' => $detail['scheme_code']], 'University student enrolled');

        return $detail + ['register_next' => ['semester_no' => $plan['placed_semester_no']]];
    }

    /**
     * Enrols every not-yet-enrolled student placed in a class for the year.
     * {academy_year_id, class_id, batch_academy_year_id?, scheme_id?, entry_type?, entry_semester_no?}
     * Each student is enrolled on its own; failures are reported, not fatal.
     */
    public function enrolBulk(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $errors = [];
        $year = $this->academyYearOf($actor, $input['academy_year_id'] ?? null, 'academy_year_id', $errors, false);
        $classId = $this->positiveInt($input['class_id'] ?? null);
        if ($classId === null) {
            $errors['class_id'] = 'Choose a programme class.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $pending = $this->model->notEnrolled($actor['branch_id'], (int) $year['id'], $classId, $this->unitScope($actor));
        if (count($pending) > self::MAX_BULK) {
            throw UniversityException::validation(['class_id' => 'More than ' . self::MAX_BULK . ' students; filter by a smaller class.']);
        }
        $shared = array_intersect_key($input, array_flip(['batch_academy_year_id', 'scheme_id', 'entry_type', 'entry_semester_no', 'nep_track']));
        $done = [];
        $failed = [];
        foreach ($pending as $row) {
            try {
                $one = $this->enrol($actor, $shared + ['student_id' => (int) $row['student_id'], 'academy_year_id' => (int) $year['id']]);
                $done[] = ['student_id' => (int) $row['student_id'], 'id' => $one['id'], 'enrolment_no' => $one['enrolment_no'], 'name' => $one['name']];
            } catch (UniversityException $e) {
                $failed[] = ['student_id' => (int) $row['student_id'], 'name' => $this->name($row), 'code' => $e->getErrorCode(), 'message' => $e->getMessage(), 'errors' => $e->getErrors()];
            }
        }

        return ['enrolled' => $done, 'failed' => $failed, 'enrolled_count' => count($done), 'failed_count' => count($failed)];
    }

    private function planEnrolment(array $actor, array $input): array
    {
        $errors = [];
        $branch = $actor['branch_id'];
        $studentId = $this->positiveInt($input['student_id'] ?? null);
        $student = $studentId === null ? null : $this->model->student($branch, $studentId);
        if ($student === null) {
            throw UniversityException::validation(['student_id' => 'Choose a student.']);
        }
        if ($student['is_active'] !== 'yes') {
            throw UniversityException::conflict('This student is not active.', 'STUDENT_INACTIVE');
        }
        $row = $this->model->currentSessionRow($studentId);
        $yearId = $this->positiveInt($input['academy_year_id'] ?? null);
        if ($row === null || $row['current_status'] !== 'Active' || ($yearId !== null && (int) $row['session_id'] !== $yearId)) {
            throw UniversityException::conflict('The student has no active class placement' . ($yearId !== null ? ' in that academic year' : '') . '.', 'NOT_PLACED');
        }
        $map = $this->model->mapOfClass($branch, (int) $row['class_id']);
        if ($map === null) {
            throw UniversityException::conflict('The student\'s class is not a programme semester. Map it under Programmes → classes first.', 'NOT_IN_PROGRAMME_CLASS');
        }
        $programme = $this->model->programme($branch, (int) $map['programme_id']);
        $this->assertInScope($actor, (int) $programme['org_unit_id']);
        if ($programme['status'] === 'draft') {
            throw UniversityException::conflict('Programme ' . $programme['code'] . ' is still a draft.', 'PROGRAMME_NOT_ACTIVE');
        }
        $placed = (int) $map['semester_no'];
        $placementYear = $this->model->academyYear($branch, (int) $row['session_id']);

        $entryType = $this->choice($input['entry_type'] ?? null, self::ENTRY_TYPES, 'entry_type', $errors, 'regular');
        $entry = $this->intIn($input['entry_semester_no'] ?? ($entryType === 'regular' ? 1 : null), 1, (int) $programme['duration_semesters'], 'entry_semester_no', $errors, false, 'Entry semester');
        if ($entryType === 'regular' && $entry !== null && $entry !== 1) {
            $errors['entry_semester_no'] = 'A regular student enters in semester 1; use entry type lateral or transfer_in.';
        }
        if ($entryType === 'lateral' && $entry === 1) {
            $errors['entry_semester_no'] = 'Lateral entry starts after semester 1 (e.g. 3).';
        }
        if ($entry !== null && $placed < $entry) {
            $errors['entry_semester_no'] = 'The student is in semester ' . $placed . ', before the entry semester.';
        }
        $batch = null;
        if (($input['batch_academy_year_id'] ?? null) !== null && ($input['batch_academy_year_id'] ?? '') !== '') {
            $batch = $this->academyYearOf($actor, $input['batch_academy_year_id'], 'batch_academy_year_id', $errors, false);
        } elseif ($placed <= 2) {
            $batch = $placementYear;
        } else {
            $errors['batch_academy_year_id'] = 'The student is in semester ' . $placed . '; choose their admission batch.';
        }
        if ($batch !== null && $placementYear !== null && $batch['start_date'] > $placementYear['start_date']) {
            $errors['batch_academy_year_id'] = 'The batch cannot be after the year the student is placed in.';
        }
        $track = $this->choice($input['nep_track'] ?? null, self::TRACKS, 'nep_track', $errors, 'common');
        $abc = $this->idNumber($actor, $input['abc_id'] ?? null, 'abc_id', 'ABC ID', $errors, null);
        $apaar = $this->idNumber($actor, $input['apaar_id'] ?? null, 'apaar_id', 'APAAR ID', $errors, null);
        $manual = null;
        if (($input['enrolment_no'] ?? null) !== null && $input['enrolment_no'] !== '') {
            $manual = $this->manualEnrolmentNo($actor, $input['enrolment_no'], $errors, null);
        }
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $scheme = $this->resolveScheme($actor, $programme, $batch, $input['scheme_id'] ?? null);
        if ($this->model->schemeSemester((int) $scheme['id'], $placed) === null) {
            throw UniversityException::conflict('Scheme ' . $scheme['code'] . ' has no semester ' . $placed . '.', 'SEMESTER_NOT_IN_SCHEME');
        }

        return [
            'student' => ['id' => $studentId] + $student, 'programme' => $programme, 'scheme' => $scheme, 'batch' => $batch,
            'entry_type' => $entryType, 'entry_semester_no' => $entry, 'placed_semester_no' => $placed,
            'current_semester_no' => $placed > $entry ? $placed - 1 : null, 'nep_track' => $track,
            'abc_id' => $abc, 'apaar_id' => $apaar, 'enrolment_no' => $manual, 'remarks' => $remarks,
        ];
    }

    private function resolveScheme(array $actor, array $programme, array $batch, $schemeId): array
    {
        $covering = $this->model->schemesCovering($actor['branch_id'], (int) $programme['id'], (string) $batch['start_date']);
        $id = $this->positiveInt($schemeId);
        if ($id !== null) {
            foreach ($covering as $scheme) {
                if ((int) $scheme['id'] === $id) {
                    return $this->model->scheme($actor['branch_id'], $id);
                }
            }
            throw UniversityException::validation(['scheme_id' => 'Choose an approved scheme of ' . $programme['code'] . ' that covers batch ' . $batch['name'] . '.']);
        }
        if ($covering === []) {
            throw UniversityException::conflict('No approved scheme of ' . $programme['code'] . ' covers batch ' . $batch['name'] . '.', 'NO_SCHEME');
        }
        if (count($covering) > 1) {
            throw new UniversityException(422, 'More than one approved scheme covers this batch; choose one.', 'CHOOSE_SCHEME', [[
                'field' => 'scheme_id', 'code' => 'CHOOSE_SCHEME',
                'message' => 'Choose one of: ' . implode(', ', array_map(static fn ($s) => $s['code'] . ' (id ' . $s['id'] . ($s['specialization'] ? ', ' . $s['specialization'] : '') . ')', $covering)),
            ]]);
        }

        return $this->model->scheme($actor['branch_id'], (int) $covering[0]['id']);
    }

    /** 12-digit ABC / APAAR ID, unique in the branch; '' clears it. */
    private function idNumber(array $actor, $value, string $field, string $label, array &$errors, ?int $excludeId): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $digits = is_scalar($value) ? preg_replace('/[\s\-]/', '', (string) $value) : '';
        if (!preg_match('/^\d{12}$/', (string) $digits)) {
            $errors[$field] = $label . ' must be 12 digits.';

            return null;
        }
        if ($this->model->valueTaken($actor['branch_id'], $field, $digits, $excludeId)) {
            $errors[$field] = 'Another student already has this ' . $label . '.';

            return null;
        }

        return $digits;
    }

    private function manualEnrolmentNo(array $actor, $value, array &$errors, ?int $excludeId): ?string
    {
        if (empty($actor['is_admin'])) {
            $errors['enrolment_no'] = 'Only the administrator can set an enrolment number by hand.';

            return null;
        }
        $number = is_scalar($value) ? strtoupper(trim((string) $value)) : '';
        if (!preg_match('/^[A-Z0-9][A-Z0-9\/\-_.]{2,39}$/', $number)) {
            $errors['enrolment_no'] = 'Enrolment number: 3-40 letters, digits, / - _ .';

            return null;
        }
        if ($this->model->valueTaken($actor['branch_id'], 'enrolment_no', $number, $excludeId)) {
            $errors['enrolment_no'] = 'This enrolment number is already used.';

            return null;
        }

        return $number;
    }

    /** {abc_id?, apaar_id?, nep_track?, enrolment_no? (administrator)} */
    public function updateStudent(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $current = $this->requireAcademic($actor, $id);
        $errors = [];
        $data = [];
        foreach (['abc_id' => 'ABC ID', 'apaar_id' => 'APAAR ID'] as $field => $label) {
            if (array_key_exists($field, $input)) {
                $data[$field] = $this->idNumber($actor, $input[$field], $field, $label, $errors, $id);
            }
        }
        if (array_key_exists('nep_track', $input)) {
            $data['nep_track'] = $this->choice($input['nep_track'], self::TRACKS, 'nep_track', $errors);
        }
        if (array_key_exists('enrolment_no', $input)) {
            $data['enrolment_no'] = $this->manualEnrolmentNo($actor, $input['enrolment_no'], $errors, $id);
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($data === []) {
            return $this->studentDetail($actor, $id);
        }
        $this->model->updateAcademic($id, $data + ['updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $id, array_intersect_key($current, $data), $data, 'University student record updated');

        return $this->studentDetail($actor, $id);
    }

    /** Removes a record made by mistake: only while it has no registrations, transfers or ABC entries. */
    public function unenrol(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireAcademic($actor, $id);
        $usage = $this->model->academicUsage($id);
        if (array_sum($usage) > 0) {
            throw UniversityException::conflict('This student already has registrations, credit transfers or ABC entries. Change the status instead.', 'IN_USE');
        }
        $this->model->transaction(function () use ($id) {
            $this->model->deleteAcademic($id);

            return true;
        });
        $this->log($actor, 'DELETE', $id, $this->present($current), [], 'University enrolment removed');

        return ['id' => $id, 'deleted' => true];
    }

    // -------------------------------------------------------- status changes

    /**
     * {event, effective_date?, reason, reference_no?, to_scheme_id? (programme_transfer)}
     * Administrator only (E3-Q5). Leaving events place the student exactly
     * as the legacy "Leave" does; readmission makes the student active
     * again and the next semester registration places them in a class.
     */
    public function changeStatus(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireAcademic($actor, $id);
        $errors = [];
        $event = $this->choice($input['event'] ?? null, array_keys(self::EVENTS), 'event', $errors);
        if (!$this->fromPhd && !$this->fromDiscipline && $event !== 'readmitted' && $this->managedByPhd($actor['branch_id'], $id)) {
            throw UniversityException::conflict('The status of a PhD scholar is changed through the PhD module (U8): award, withdrawal or cancellation.', 'MANAGED_BY_U8');
        }
        if (!$this->fromPhd && !$this->fromAward && in_array($event, ['passed_out', 'exited'], true) && $this->managedByAwards($actor['branch_id'])) {
            throw UniversityException::conflict('Passed out and exited are set by the award of the degree or exit award (U6 award lists).', 'MANAGED_BY_U6');
        }
        $date = $this->dateValue($input['effective_date'] ?? null, 'effective_date', $errors, true, 'Effective date');
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        $reference = $this->text($input['reference_no'] ?? null, 100, 'reference_no', $errors, false, 'Reference number');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        [$from, $to, $leaves] = self::EVENTS[$event];
        if (!in_array($current['status'], $from, true)) {
            throw UniversityException::conflict('A student who is ' . $current['status'] . ' cannot be ' . str_replace('_', ' ', $event) . ' (allowed from: ' . implode(', ', $from) . ').', 'INVALID_TRANSITION');
        }
        $data = ['status' => $to, 'status_date' => $date, 'updated_by' => $actor['id']];
        $toScheme = null;
        if ($event === 'programme_transfer') {
            $toScheme = $this->positiveInt($input['to_scheme_id'] ?? null) === null ? null : $this->model->scheme($actor['branch_id'], (int) $input['to_scheme_id']);
            if ($toScheme === null || $toScheme['status'] !== 'approved' || (int) $toScheme['id'] === (int) $current['scheme_id']) {
                throw UniversityException::validation(['to_scheme_id' => 'Choose another approved scheme.']);
            }
            $next = ($current['current_semester_no'] === null ? (int) $current['entry_semester_no'] : (int) $current['current_semester_no'] + 1);
            if ($this->model->maxSchemeSemester((int) $toScheme['id']) < $next) {
                throw UniversityException::validation(['to_scheme_id' => 'Scheme ' . $toScheme['code'] . ' has no semester ' . $next . '.']);
            }
            $data += ['programme_id' => (int) $toScheme['programme_id'], 'scheme_id' => (int) $toScheme['id']];
        }
        if ($event === 'exited') {
            $done = (int) ($current['current_semester_no'] ?? 0);
            $awards = array_filter($this->model->exitAwards((int) $current['scheme_id']), static fn ($a) => (int) $a['after_semester_no'] <= $done);
            if ($awards === []) {
                throw UniversityException::conflict('Scheme ' . $current['scheme_code'] . ' has no exit award available after semester ' . $done . '.', 'NO_EXIT_AWARD');
            }
        }

        $this->model->transaction(function () use ($actor, $id, $current, $event, $data, $date, $reason, $reference, $toScheme, $leaves, $to) {
            $locked = $this->model->lockAcademic($actor['branch_id'], $id);
            if ($locked === null || $locked['status'] !== $current['status']) {
                throw UniversityException::conflict('The student status was changed by someone else. Reload and try again.', 'STALE');
            }
            $this->model->updateAcademic($id, $data);
            $this->model->insertStatusEvent([
                'student_academic_id' => $id, 'event' => $event, 'from_status' => $current['status'], 'to_status' => $to,
                'effective_date' => $date, 'reason' => $reason, 'reference_no' => $reference,
                'from_scheme_id' => $toScheme === null ? null : (int) $current['scheme_id'], 'to_scheme_id' => $toScheme === null ? null : (int) $toScheme['id'],
                'actor_id' => $actor['id'], 'actor_type' => 'admin',
            ]);
            if ($leaves) {
                $this->legacyLeave($actor, (int) $current['student_id'], $date);
            } elseif ($event === 'readmitted') {
                $this->model->updateStudent($actor['branch_id'], (int) $current['student_id'], ['is_active' => 'yes', 'leave_date' => null]);
            }

            return true;
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $current['status'], 'scheme_id' => (int) $current['scheme_id']], $data + ['event' => $event, 'reason' => $reason, 'reference_no' => $reference], 'University student status: ' . $event);

        return $this->studentDetail($actor, $id);
    }

    /** U8 applies passed_out (award), dropped (withdrawal) or cancelled (cancellation) itself; the actor is the U8 decision maker. */
    public function changeStatusFromPhd(array $actor, int $id, array $input): array
    {
        $this->fromPhd = true;
        try {
            return $this->changeStatus(['is_admin' => true] + $actor, $id, $input);
        } finally {
            $this->fromPhd = false;
        }
    }

    /** U12 applies dropped (rustication) or cancelled (expulsion) from a penalty order; the actor is the competent authority. */
    public function changeStatusFromDiscipline(array $actor, int $id, array $input): array
    {
        if (!in_array($input['event'] ?? null, ['dropped', 'cancelled'], true)) {
            throw UniversityException::validation(['event' => 'A penalty can only drop (rusticate) or cancel (expel) a student.']);
        }
        $this->fromDiscipline = true;
        try {
            return $this->changeStatus(['is_admin' => true] + $actor, $id, $input);
        } finally {
            $this->fromDiscipline = false;
        }
    }

    /** U6 applies passed_out (award) or exited (NEP exit award) itself; the actor is the U6 decision maker. */
    public function changeStatusFromAward(array $actor, int $id, array $input): array
    {
        $this->fromAward = true;
        try {
            return $this->changeStatus(['is_admin' => true] + $actor, $id, $input);
        } finally {
            $this->fromAward = false;
        }
    }

    /** U6 is live: passed_out and exited come from award lists (U6-Q1). */
    private function managedByAwards(int $branchId): bool
    {
        $db = $this->model->db;
        if (!$db->table_exists('uni_awd_settings')) {
            return false;
        }
        $live = $db->select('is_live')->where('fk_branchID', $branchId)->get('uni_awd_settings')->row_array();

        return $live !== null && (int) $live['is_live'] === 1;
    }

    /** A live U8 scholar record keeps this academic record (U8-Q3). */
    private function managedByPhd(int $branchId, int $academicId): bool
    {
        $db = $this->model->db;
        if (!$db->table_exists('uni_phd_scholars')) {
            return false;
        }
        $live = $db->select('is_live')->where('fk_branchID', $branchId)->get('uni_phd_settings')->row_array();
        if ($live === null || (int) $live['is_live'] !== 1) {
            return false;
        }

        return $db->where('student_academic_id', $academicId)->where_not_in('stage', ['awarded', 'withdrawn', 'cancelled'])->count_all_results('uni_phd_scholars') > 0;
    }
}
