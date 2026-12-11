<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPhdSupport.php';

/**
 * PhD scholars (U8-Q2..Q6): registration of an enrolled PhD student, the
 * scholar record and history, supervisor allocation and change with the
 * UGC quota (M4 uni_phd_supervision), the RAC, coursework clearance from
 * U5c results (or a DRC exemption), flags, DRC / RAC meetings with their
 * decisions, and documents.
 *
 * Quota (U8-Q4): only the main supervisor counts; active and proposed
 * (in approval) allocations use a seat; the check runs under the settings
 * lock when an allocation is drafted, sent and approved (409 QUOTA_FULL).
 * A change of main supervisor ends the previous one on approval (and may
 * keep them as co-supervisor).
 */
class UniversityPhdScholarService
{
    use UniversityFacultySupport;
    use UniversityResearchSupport;
    use UniversityPhdSupport;

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private ?UniversityWorkflowService $workflow;
    private $today;
    private $now;
    private ?string $phdRoot;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?UniversityWorkflowService $workflow = null, ?callable $today = null, ?callable $now = null,
        ?string $phdRoot = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->phdRoot = $phdRoot;
        $this->auditModule = 'UniversityPhd';
    }

    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_phd_supervision' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, $today, $now))->decideSupervision($branchId, $id, $status, $instanceId);
            },
        ];
    }

    /** Approver type project_pi on U8 documents means the scholar's current supervisor and co-supervisors (staff). */
    public static function piResolvers($model): array
    {
        return [
            'uni_phd_supervision' => static function (int $branchId, int $id) use ($model): ?array {
                $v = $model->row(UniversityPhdModel::SUPERVISIONS, ['id' => $id, 'fk_branchID' => $branchId]);

                return $v === null ? null : $model->supervisorStaffIds([(int) $v['scholar_id']]);
            },
        ];
    }

    // =============================================================== registration

    /** PhD cell: enrolled students of PhD programmes without a U8 record (like U3's not-enrolled list). */
    public function notRegistered(array $actor): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $b = $actor['branch_id'];

        return array_map(function ($a) use ($b) {
            $adm = $this->model->admissionOfStudent($b, (int) $a['student_id']);

            return ['student_academic_id' => (int) $a['id'], 'student_id' => (int) $a['student_id'], 'name' => $a['student_name'], 'enrolment_no' => $a['enrolment_no'],
                'admission_no' => $a['admission_no'], 'programme_id' => (int) $a['programme_id'], 'programme_code' => $a['programme_code'], 'org_unit_id' => self::intOrNull($a['programme_unit_id']),
                'mode' => $a['programme_mode'], 'enrolled_on' => substr((string) $a['created_at'], 0, 10), 'admission_application_id' => $adm === null ? null : (int) $adm['id'],
                'admission_application_no' => $adm['application_no'] ?? null];
        }, $this->model->notRegistered($b));
    }

    /**
     * {student_academic_id, route: net_jrf | entrance | other, route_note?, mode?: full_time | part_time, employer? (part-time), org_unit_id? (default the programme's unit),
     *  research_area?, admission_date? (default the enrolment date), extra_basis?: none | woman | pwd, admission_application_id? (default the converted application)} PhD cell.
     */
    public function register(array $actor, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $aid = self::id($input['student_academic_id'] ?? null);
        $a = $aid === null ? null : $this->model->academic($b, $aid);
        if ($a === null) {
            throw UniversityException::validation(['student_academic_id' => 'Choose a university student record of this institution.']);
        }
        if ($a['programme_level'] !== 'phd') {
            throw UniversityException::conflict('Programme ' . $a['programme_code'] . ' is not a PhD programme.', 'NOT_PHD_PROGRAMME');
        }
        if ($a['status'] !== 'active') {
            throw UniversityException::conflict('The student record is ' . $a['status'] . '.', 'STUDENT_INACTIVE');
        }
        $row = ['route' => $this->choice($input['route'] ?? null, self::ROUTES_U8, 'route', $errors, null, 'Admission route'),
            'route_note' => $this->text($input['route_note'] ?? null, 300, 'route_note', $errors, false, 'Route note'),
            'mode' => $this->choice($input['mode'] ?? ($a['programme_mode'] === 'part_time' ? 'part_time' : 'full_time'), ['full_time', 'part_time'], 'mode', $errors, null, 'Mode'),
            'employer' => $this->text($input['employer'] ?? null, 200, 'employer', $errors, false, 'Employer'),
            'research_area' => $this->text($input['research_area'] ?? null, 200, 'research_area', $errors, false, 'Research area'),
            'admission_date' => $this->date($input['admission_date'] ?? substr((string) $a['created_at'], 0, 10), 'admission_date', $errors, true, 'Admission date'),
            'extra_basis' => $this->choice($input['extra_basis'] ?? 'none', ['none', 'woman', 'pwd'], 'extra_basis', $errors, null, 'Extra time basis')];
        if ($row['mode'] === 'part_time' && $row['employer'] === null) {
            $errors['employer'] = 'A part-time scholar needs the employer that gave the NOC.';
        }
        if ($row['route'] === 'other' && $row['route_note'] === null) {
            $errors['route_note'] = 'Say how the scholar was admitted (e.g. teacher fellow, foreign national).';
        }
        $unitId = ($input['org_unit_id'] ?? null) === null || $input['org_unit_id'] === '' ? self::intOrNull($a['programme_unit_id']) : self::id($input['org_unit_id']);
        if ($unitId === null || $this->model->orgUnit($b, $unitId) === null) {
            $errors['org_unit_id'] = 'Choose the department of the scholar.';
        }
        $appId = null;
        if (($input['admission_application_id'] ?? null) !== null && $input['admission_application_id'] !== '') {
            $app = ($v = self::id($input['admission_application_id'])) === null ? null : $this->model->admission($b, $v);
            if ($app === null || ($app['converted_student_id'] !== null && (int) $app['converted_student_id'] !== (int) $a['student_id'])) {
                $errors['admission_application_id'] = 'Choose the Online Admission application of this student.';
            } else {
                $appId = (int) $app['id'];
            }
        } else {
            $appId = self::intOrNull($this->model->admissionOfStudent($b, (int) $a['student_id'])['id'] ?? null);
        }
        if ($row['admission_date'] !== null && $row['admission_date'] > ($this->today)()) {
            $errors['admission_date'] = 'Admission date cannot be in the future.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $a, $row, $unitId, $appId) {
            $settings = $this->model->lockPhdSettings($b) + self::$PHD_DEFAULTS;
            if ($this->model->scholarOfAcademic((int) $a['id']) !== null) {
                throw UniversityException::conflict('This student is already registered as a PhD scholar.', 'ALREADY_REGISTERED');
            }
            [$min, $max] = $this->periodLimits($settings, $row['admission_date'], $row['extra_basis'], 0, 0);
            $id = $this->model->insert(UniversityPhdModel::SCHOLARS, $row + ['fk_branchID' => $b, 'student_academic_id' => (int) $a['id'], 'student_id' => (int) $a['student_id'],
                'scholar_no' => $this->takePhdNo($b, 'scholar'), 'programme_id' => (int) $a['programme_id'], 'org_unit_id' => $unitId, 'admission_application_id' => $appId,
                'min_date' => $min, 'max_date' => $max, 'stage' => 'coursework', 'stage_date' => $row['admission_date'], 'created_by' => (int) $actor['id']]);
            $this->addPhdEvent($actor, $id, 'registered', $row['admission_date'], null, 'coursework', null, null, 'Route ' . $row['route'] . ', ' . str_replace('_', '-', $row['mode']));

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['student_academic_id' => (int) $a['id']], 'PhD scholar registered');

        return $this->scholar($actor, $id);
    }

    private const ROUTES_U8 = ['net_jrf', 'entrance', 'other'];

    // =============================================================== scholar record

    /** Filters: stage, org_unit_id, mode, route, flagged, q, supervisor_id. */
    public function scholars(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $f = [];
        if (in_array($filters['stage'] ?? null, UniversityPhdSetupService::STAGES, true)) {
            $f['stage'] = $filters['stage'];
        }
        if (in_array($filters['mode'] ?? null, ['full_time', 'part_time'], true)) {
            $f['mode'] = $filters['mode'];
        }
        if (in_array($filters['route'] ?? null, self::ROUTES_U8, true)) {
            $f['route'] = $filters['route'];
        }
        foreach (['org_unit_id', 'supervisor_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $f[$k] = $v;
            }
        }
        if (($filters['flagged'] ?? null) !== null && $filters['flagged'] !== '') {
            $f['flagged'] = self::flag($filters['flagged']);
        }
        if (is_string($filters['q'] ?? null) && trim($filters['q']) !== '') {
            $f['q'] = mb_substr(trim($filters['q']), 0, 60);
        }
        $ids = $this->visibleScholarIds($actor);
        if ($ids !== null) {
            $f['ids'] = $ids;
        }

        return array_map(fn ($s) => $this->presentScholar($actor, $s, false), $this->model->scholars($actor['branch_id'], $f, ($this->today)()));
    }

    public function scholar(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);

        return $this->presentScholar($actor, $this->requireScholar($actor, $id), true);
    }

    /** Student login: the scholar's own record. */
    public function myPhd(array $actor): array
    {
        $this->assertPhdReady($actor);
        $s = $this->model->scholarOfStudent($actor['branch_id'], (int) $actor['id']);
        if ($s === null) {
            throw UniversityException::notFound('You are not registered as a PhD scholar.');
        }

        return $this->presentScholar($actor, $s, true);
    }

    /** Staff login: scholars the actor supervises or co-supervises (current), with what waits for them. */
    public function myScholars(array $actor): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $ids = $this->model->scholarIdsOfStaff($actor['branch_id'], (int) $actor['id'], ($this->today)(), true);
        $out = [];
        foreach ($this->model->scholars($actor['branch_id'], ['ids' => $ids], ($this->today)()) as $s) {
            $p = $this->presentScholar($actor, $s, false);
            $p['waiting'] = ['proposals' => $this->model->count(UniversityPhdModel::PHD_PROPOSALS, ['scholar_id' => (int) $s['id'], 'status' => 'submitted']),
                'progress_reports' => $this->model->count(UniversityPhdModel::PROGRESS, ['scholar_id' => (int) $s['id'], 'status' => 'submitted']),
                'requests' => $this->model->count(UniversityPhdModel::REQUESTS, ['scholar_id' => (int) $s['id'], 'status' => 'submitted']),
                'contingency_claims' => $this->model->count(UniversityPhdModel::CLAIMS, ['scholar_id' => (int) $s['id'], 'status' => 'submitted'])];
            $out[] = $p;
        }

        return $out;
    }

    /** {research_area?, route_note?, extra_basis?, admission_date? (stage coursework only), org_unit_id? (stage coursework / proposal)} PhD cell. */
    public function updateScholar(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $s = $this->requireScholar($actor, $id);
        $this->assertStage($s, ['coursework', 'proposal', 'research', 'pre_submission', 'submitted', 'under_evaluation', 'viva'], 'Changing the record');
        $errors = [];
        $row = [];
        if (array_key_exists('research_area', $input)) {
            $row['research_area'] = $this->text($input['research_area'], 200, 'research_area', $errors, false, 'Research area');
        }
        if (array_key_exists('route_note', $input)) {
            $row['route_note'] = $this->text($input['route_note'], 300, 'route_note', $errors, false, 'Route note');
        }
        if (array_key_exists('extra_basis', $input)) {
            $row['extra_basis'] = $this->choice($input['extra_basis'], ['none', 'woman', 'pwd'], 'extra_basis', $errors, null, 'Extra time basis');
        }
        if (array_key_exists('admission_date', $input)) {
            if ($s['stage'] !== 'coursework') {
                $errors['admission_date'] = 'The admission date can change only during coursework.';
            } else {
                $row['admission_date'] = $this->date($input['admission_date'], 'admission_date', $errors, true, 'Admission date');
            }
        }
        if (array_key_exists('org_unit_id', $input)) {
            $u = self::id($input['org_unit_id']);
            if (!in_array($s['stage'], ['coursework', 'proposal'], true)) {
                $errors['org_unit_id'] = 'The department can change only before the proposal is approved.';
            } elseif ($u === null || $this->model->orgUnit($actor['branch_id'], $u) === null) {
                $errors['org_unit_id'] = 'Choose an org unit.';
            } else {
                $row['org_unit_id'] = $u;
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($row === []) {
            return $this->scholar($actor, $id);
        }
        $this->model->transaction(function () use ($actor, $id, $row, $s) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $this->model->update(UniversityPhdModel::SCHOLARS, ['id' => $id], $row);
            if (isset($row['extra_basis']) || isset($row['admission_date'])) {
                $this->refreshLimits($id);
            }
            $this->addPhdEvent($actor, $id, 'record_changed', ($this->today)(), null, null, null, null, json_encode(array_intersect_key($s, $row)) . ' -> ' . json_encode($row));
        });
        $this->log($actor, 'UPDATE', $id, array_intersect_key($s, $row), $row, 'PhD scholar record changed');

        return $this->scholar($actor, $id);
    }

    public function events(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $this->requireScholar($actor, $id);

        return array_map(static fn ($e) => ['id' => (int) $e['id'], 'event' => $e['event'], 'event_date' => $e['event_date'], 'from_stage' => $e['from_stage'], 'to_stage' => $e['to_stage'],
            'ref_table' => $e['ref_table'], 'ref_id' => self::intOrNull($e['ref_id']), 'remarks' => $e['remarks'], 'actor_id' => self::intOrNull($e['actor_id']), 'actor_type' => $e['actor_type'],
            'created_at' => $e['created_at']], $this->model->phdEvents($id));
    }

    /** {flagged: bool, reason?} PhD cell or the department's coordinator (DRC attention). */
    public function flagScholar(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $s = $this->requireScholar($actor, $id);
        $this->assertCellOrCoordinator($actor, $s);
        $errors = [];
        $on = self::flag($input['flagged'] ?? 1);
        $reason = $on === 1 ? $this->text($input['reason'] ?? null, 300, 'reason', $errors, true, 'Reason') : null;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $on, $reason) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $this->model->update(UniversityPhdModel::SCHOLARS, ['id' => $id], ['flagged' => $on, 'flag_reason' => $reason]);
            $this->addPhdEvent($actor, $id, $on ? 'flagged' : 'flag_cleared', ($this->today)(), null, null, null, null, $reason);
        });

        return $this->scholar($actor, $id);
    }

    private function presentScholar(array $actor, array $s, bool $detail): array
    {
        $settings = $this->phdSettings((int) $s['fk_branchID']);
        $sup = $this->model->supervisionsOf((int) $s['id']);
        $out = ['id' => (int) $s['id'], 'scholar_no' => $s['scholar_no'], 'student_id' => (int) $s['student_id'], 'student_academic_id' => (int) $s['student_academic_id'],
            'name' => $s['student_name'], 'enrolment_no' => $s['enrolment_no'], 'programme_id' => (int) $s['programme_id'], 'programme_code' => $s['programme_code'],
            'org_unit_id' => (int) $s['org_unit_id'], 'unit_name' => $s['unit_name'], 'route' => $s['route'], 'route_note' => $s['route_note'], 'mode' => $s['mode'], 'employer' => $s['employer'],
            'research_area' => $s['research_area'], 'title' => $s['title'], 'title_approved_on' => $s['title_approved_on'], 'admission_date' => $s['admission_date'],
            'registration_date' => $s['registration_date'], 'coursework_cleared_on' => $s['coursework_cleared_on'], 'coursework_basis' => $s['coursework_basis'],
            'extra_basis' => $s['extra_basis'], 'leave_days' => (int) $s['leave_days'], 'extension_months' => (int) $s['extension_months'], 'min_date' => $s['min_date'], 'max_date' => $s['max_date'],
            'stage' => $s['stage'], 'stage_date' => $s['stage_date'], 'flagged' => (int) $s['flagged'] === 1, 'flag_reason' => $s['flag_reason'], 'academic_status' => $s['academic_status'],
            'supervisor' => null, 'co_supervisors' => []];
        foreach ($sup as $v) {
            $p = ['supervision_id' => (int) $v['id'], 'supervisor_id' => (int) $v['supervisor_id'], 'staff_id' => self::intOrNull($v['staff_id']), 'name' => $v['supervisor_name'],
                'institution' => $v['institution'], 'from_date' => $v['from_date']];
            if ($v['role'] === 'supervisor') {
                $out['supervisor'] = $p;
            } else {
                $out['co_supervisors'][] = $p;
            }
        }
        $last = $this->model->lastProgressTo((int) $s['id']);
        $base = $last ?? ($s['registration_date'] ?? $s['admission_date']);
        $out['next_progress_due'] = in_array($s['stage'], ['research', 'pre_submission', 'proposal'], true) ? self::addMonths($base, (int) $settings['progress_months']) : null;
        if (!$detail) {
            return $out;
        }
        $today = ($this->today)();
        $cell = $this->isPhdCell($actor);
        $out['rac'] = array_map(static fn ($r) => ['id' => (int) $r['id'], 'role' => $r['role'], 'staff_id' => self::intOrNull($r['staff_id']),
            'name' => $r['staff_id'] === null ? $r['external_name'] : $r['staff_name'], 'external_institution' => $r['external_institution'], 'from_date' => $r['from_date'], 'to_date' => $r['to_date']],
            $this->model->racMembers((int) $s['id'], !$cell, $today));
        $out['coursework_results'] = array_map(static fn ($r) => ['result_id' => (int) $r['id'], 'semester_no' => (int) $r['semester_no'], 'result' => $r['result'],
            'percentage' => $r['percentage'], 'cgpa' => $r['cgpa']], $this->model->publishedResults((int) $s['student_academic_id']));
        $out['supervision_history'] = array_map(static fn ($v) => ['id' => (int) $v['id'], 'supervisor_id' => (int) $v['supervisor_id'], 'name' => $v['supervisor_name'], 'role' => $v['role'],
            'from_date' => $v['from_date'], 'to_date' => $v['to_date'], 'status' => $v['status'], 'reason' => $v['reason'], 'end_reason' => $v['end_reason']],
            $this->model->supervisionsOf((int) $s['id'], ['active', 'in_approval', 'ended', 'draft']));
        $out['documents'] = array_map([self::class, 'presentPhdDocument'], $this->model->phdDocuments('scholar_id', (int) $s['id'], $cell));
        $out['fellowships'] = array_map(static fn ($f) => ['id' => (int) $f['id'], 'scheme_code' => $f['scheme_code'], 'payer' => $f['payer'], 'level' => $f['level'], 'status' => $f['status'],
            'from_date' => $f['from_date'], 'to_date' => $f['to_date']], $this->model->fellowshipList((int) $s['fk_branchID'], ['scholar_id' => (int) $s['id']]));
        $out['theses'] = array_map(static fn ($t) => ['id' => (int) $t['id'], 'version' => (int) $t['version'], 'title' => $t['title'], 'submitted_on' => $t['submitted_on'], 'status' => $t['status']],
            $this->model->rows(UniversityPhdModel::THESES, ['scholar_id' => (int) $s['id']], 'version ASC'));
        $award = $this->model->row(UniversityPhdModel::AWARDS, ['scholar_id' => (int) $s['id']]);
        $out['award'] = $award === null ? null : ['id' => (int) $award['id'], 'status' => $award['status'], 'notification_no' => $award['notification_no'],
            'notification_date' => $award['notification_date'], 'certificate_no' => $award['certificate_no'], 'shodhganga_sent_on' => $award['shodhganga_sent_on']];

        return $out;
    }

    // =============================================================== supervisors (U8-Q4)

    /** Filters: scholar_id, supervisor_id, status, role. */
    public function supervisions(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $f = $this->scopeFilterOf($actor);
        foreach (['scholar_id', 'supervisor_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $f[$k] = $v;
            }
        }
        if (in_array($filters['status'] ?? null, ['draft', 'in_approval', 'active', 'ended', 'rejected', 'cancelled'], true)) {
            $f['status'] = $filters['status'];
        }
        if (in_array($filters['role'] ?? null, ['supervisor', 'co_supervisor'], true)) {
            $f['role'] = $filters['role'];
        }

        return array_map([$this, 'presentSupervision'], $this->model->supervisionList($actor['branch_id'], $f));
    }

    /**
     * {supervisor_id, role: supervisor | co_supervisor, from_date?, reason?, previous_becomes_co?} PhD cell or the department's coordinator: drafts an allocation
     * (first supervisor, change of supervisor, or an added co-supervisor). Send it with supervisions/{id}/submit.
     */
    public function proposeSupervision(array $actor, int $scholarId, array $input): array
    {
        $this->assertPhdReady($actor);
        $s = $this->requireScholar($actor, $scholarId);
        $this->assertCellOrCoordinator($actor, $s);
        $this->assertStage($s, ['coursework', 'proposal', 'research', 'pre_submission', 'submitted', 'under_evaluation', 'viva'], 'Allocating a supervisor');
        $errors = [];
        $role = $this->choice($input['role'] ?? 'supervisor', ['supervisor', 'co_supervisor'], 'role', $errors, null, 'Role');
        $from = $this->date($input['from_date'] ?? ($this->today)(), 'from_date', $errors, true, 'From date');
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, false, 'Reason');
        $supId = self::id($input['supervisor_id'] ?? null);
        $sup = $supId === null ? null : $this->model->supervisor($actor['branch_id'], $supId);
        if ($sup === null) {
            $errors['supervisor_id'] = 'Choose a recognised supervisor.';
        } elseif ($sup['status'] !== 'active') {
            $errors['supervisor_id'] = 'The supervisor is not active in the register.';
        } elseif ($role === 'supervisor' && $sup['kind'] !== 'staff') {
            $errors['supervisor_id'] = 'An external supervisor can only be a co-supervisor.';
        }
        $current = array_values(array_filter($this->model->supervisionsOf($scholarId, ['active', 'in_approval', 'draft']), static fn ($v) => (int) $v['supervisor_id'] === $supId));
        if ($current !== []) {
            $errors['supervisor_id'] = 'This supervisor is already ' . ($current[0]['status'] === 'active' ? 'on' : 'proposed for') . ' the scholar.';
        }
        $hasMain = array_filter($this->model->supervisionsOf($scholarId), static fn ($v) => $v['role'] === 'supervisor') !== [];
        if ($role === 'supervisor' && $hasMain && $reason === null) {
            $errors['reason'] = 'Give the reason for the change of supervisor.';
        }
        if ($from !== null && $from < $s['admission_date']) {
            $errors['from_date'] = 'From date cannot be before the admission date.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $row = ['role' => $role, 'from_date' => $from, 'reason' => $reason, 'previous_becomes_co' => $role === 'supervisor' && $hasMain ? self::flag($input['previous_becomes_co'] ?? 0) : 0];
        $id = $this->model->transaction(function () use ($actor, $scholarId, $supId, $row) {
            $settings = $this->model->lockPhdSettings($actor['branch_id']) + self::$PHD_DEFAULTS;
            if ($this->model->row(UniversityPhdModel::SUPERVISIONS, ['scholar_id' => $scholarId, 'role' => 'supervisor', 'status' => 'in_approval']) !== null && $row['role'] === 'supervisor') {
                throw UniversityException::conflict('A change of supervisor is already in approval for this scholar.', 'ALREADY_IN_APPROVAL');
            }
            if ($row['role'] === 'supervisor') {
                $this->assertQuota($settings, $actor['branch_id'], $supId, 0);
            }

            return $this->model->insert(UniversityPhdModel::SUPERVISIONS, $row + ['fk_branchID' => $actor['branch_id'], 'scholar_id' => $scholarId, 'supervisor_id' => $supId,
                'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['scholar_id' => $scholarId, 'supervisor_id' => $supId], 'PhD supervision proposed');

        return $this->presentSupervision($this->supervisionRow($actor, $id));
    }

    public function submitSupervision(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $v = $this->supervisionRow($actor, $id);
        $s = $this->requireScholar($actor, (int) $v['scholar_id']);
        $this->assertCellOrCoordinator($actor, $s);
        $this->model->transaction(function () use ($actor, $id, $s) {
            $settings = $this->model->lockPhdSettings($actor['branch_id']) + self::$PHD_DEFAULTS;
            $v = $this->model->row(UniversityPhdModel::SUPERVISIONS, ['id' => $id], true);
            if ($v['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft allocation can be sent for approval.', 'INVALID_STATUS');
            }
            if ($v['role'] === 'supervisor') {
                if ($this->model->row(UniversityPhdModel::SUPERVISIONS, ['scholar_id' => (int) $v['scholar_id'], 'role' => 'supervisor', 'status' => 'in_approval']) !== null) {
                    throw UniversityException::conflict('A change of supervisor is already in approval for this scholar.', 'ALREADY_IN_APPROVAL');
                }
                $this->assertQuota($settings, $actor['branch_id'], (int) $v['supervisor_id'], $id);
            }
            $this->model->update(UniversityPhdModel::SUPERVISIONS, ['id' => $id], ['status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_phd_supervision', $id, self::intOrNull($v['workflow_instance_id']), (int) $s['org_unit_id'],
                $s['scholar_no'] . ' ' . ($v['role'] === 'supervisor' ? 'supervisor' : 'co-supervisor'));
            $this->model->update(UniversityPhdModel::SUPERVISIONS, ['id' => $id], ['workflow_instance_id' => $instance]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'PhD supervision sent for approval');

        return $this->presentSupervision($this->supervisionRow($actor, $id));
    }

    /** Approval makes the allocation active; a new main supervisor ends the previous one (kept as co-supervisor when asked). */
    public function decideSupervision(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return; // sent or resubmitted: the service set in_approval itself
        }
        $settings = $this->model->lockPhdSettings($branchId) + self::$PHD_DEFAULTS;
        $v = $this->model->row(UniversityPhdModel::SUPERVISIONS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($v === null || $v['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->update(UniversityPhdModel::SUPERVISIONS, ['id' => $id], ['workflow_instance_id' => $instanceId, 'status' => $status === 'rejected' ? 'rejected' : 'draft']);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $today = ($this->today)();
        $from = max((string) $v['from_date'], $today);
        if ($v['role'] === 'supervisor') {
            foreach ($this->model->rows(UniversityPhdModel::SUPERVISIONS, ['scholar_id' => (int) $v['scholar_id'], 'role' => 'supervisor', 'status' => 'active']) as $prev) {
                $end = max((string) $prev['from_date'], self::addDays($from, -1));
                $this->model->update(UniversityPhdModel::SUPERVISIONS, ['id' => (int) $prev['id']], ['status' => 'ended', 'to_date' => $end, 'end_reason' => 'Supervisor changed']);
                if ((int) $v['previous_becomes_co'] === 1) {
                    $this->model->insert(UniversityPhdModel::SUPERVISIONS, ['fk_branchID' => $branchId, 'scholar_id' => (int) $v['scholar_id'], 'supervisor_id' => (int) $prev['supervisor_id'],
                        'role' => 'co_supervisor', 'from_date' => $from, 'status' => 'active', 'reason' => 'Continues as co-supervisor after the change of supervisor', 'created_by' => (int) $actor['id']]);
                }
            }
        }
        $this->model->update(UniversityPhdModel::SUPERVISIONS, ['id' => $id], ['status' => 'active', 'from_date' => $from, 'workflow_instance_id' => $instanceId]);
        $sup = $this->model->supervisor($branchId, (int) $v['supervisor_id']);
        $this->addPhdEvent($actor, (int) $v['scholar_id'], $v['role'] === 'supervisor' ? 'supervisor_allocated' : 'co_supervisor_added', $from, null, null, UniversityPhdModel::SUPERVISIONS, $id,
            $sup['display_name'] ?? null);
    }

    /** {reason} Draft: cancelled. Active co-supervisor: ended (a main supervisor ends only through a change). PhD cell or coordinator. */
    public function endSupervision(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $v = $this->supervisionRow($actor, $id);
        $s = $this->requireScholar($actor, (int) $v['scholar_id']);
        $this->assertCellOrCoordinator($actor, $s);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 300, 'reason', $errors, true, 'Reason');
        $on = $this->date($input['ended_on'] ?? ($this->today)(), 'ended_on', $errors, true, 'Ended on');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($v['status'] === 'draft') {
            $this->model->update(UniversityPhdModel::SUPERVISIONS, ['id' => $id], ['status' => 'cancelled', 'end_reason' => $reason]);
        } elseif ($v['status'] === 'active' && $v['role'] === 'co_supervisor') {
            $this->model->transaction(function () use ($actor, $id, $v, $on, $reason) {
                $this->model->lockPhdSettings($actor['branch_id']);
                $this->model->update(UniversityPhdModel::SUPERVISIONS, ['id' => $id], ['status' => 'ended', 'to_date' => max((string) $v['from_date'], (string) $on), 'end_reason' => $reason]);
                $this->addPhdEvent($actor, (int) $v['scholar_id'], 'co_supervisor_ended', (string) $on, null, null, UniversityPhdModel::SUPERVISIONS, $id, $reason);
            });
        } else {
            throw UniversityException::conflict('Only a draft allocation or an active co-supervisor can be ended here; change the main supervisor through a new allocation.', 'INVALID_STATUS');
        }
        $this->log($actor, 'UPDATE', $id, ['status' => $v['status']], ['reason' => $reason], 'PhD supervision ended');

        return $this->presentSupervision($this->supervisionRow($actor, $id));
    }

    private function assertQuota(array $settings, int $branchId, int $supervisorId, int $exceptId): void
    {
        $sup = $this->model->supervisor($branchId, $supervisorId, true);
        $quota = $this->quotaOf($settings, $sup);
        if ($quota === null) {
            throw UniversityException::conflict('The supervisor has no rank (U11a academic stage) or quota override; set one in the register.', 'NO_RANK');
        }
        $load = $this->model->db->where('supervisor_id', $supervisorId)->where('role', 'supervisor')->where_in('status', ['active', 'in_approval'])->where('id <>', $exceptId)
            ->count_all_results(UniversityPhdModel::SUPERVISIONS);
        if ($load >= $quota) {
            throw UniversityException::conflict($sup['display_name'] . ' already supervises ' . $load . ' scholar(s); the quota is ' . $quota . '.', 'QUOTA_FULL');
        }
    }

    private function supervisionRow(array $actor, int $id): array
    {
        $v = $this->model->row(UniversityPhdModel::SUPERVISIONS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($v === null) {
            throw UniversityException::notFound('Supervision not found.');
        }
        $this->requireScholar($actor, (int) $v['scholar_id']);
        $sup = $this->model->supervisor($actor['branch_id'], (int) $v['supervisor_id']);

        return $v + ['supervisor_name' => $sup['display_name'] ?? null, 'kind' => $sup['kind'] ?? null, 'staff_id' => $sup['staff_id'] ?? null];
    }

    private function presentSupervision(array $v): array
    {
        return ['id' => (int) $v['id'], 'scholar_id' => (int) $v['scholar_id'], 'scholar_no' => $v['scholar_no'] ?? null, 'supervisor_id' => (int) $v['supervisor_id'],
            'supervisor_name' => $v['supervisor_name'] ?? null, 'kind' => $v['kind'] ?? null, 'staff_id' => self::intOrNull($v['staff_id'] ?? null), 'role' => $v['role'],
            'from_date' => $v['from_date'], 'to_date' => $v['to_date'], 'status' => $v['status'], 'previous_becomes_co' => (int) $v['previous_becomes_co'] === 1, 'reason' => $v['reason'],
            'end_reason' => $v['end_reason'], 'workflow_instance_id' => self::intOrNull($v['workflow_instance_id'])];
    }

    // =============================================================== RAC (U8-Q5)

    /**
     * {members: [{role: chair | member | external, staff_id? | external_name + external_institution?}], from_date?} PhD cell or coordinator. Replaces the RAC: members
     * not in the list end the day before from_date. The supervisors sit on the RAC through their allocation; at least rac_min_others other members.
     */
    public function setRac(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $s = $this->requireScholar($actor, $id);
        $this->assertCellOrCoordinator($actor, $s);
        $this->assertStage($s, ['coursework', 'proposal', 'research', 'pre_submission', 'submitted', 'under_evaluation', 'viva'], 'Changing the RAC');
        $settings = $this->phdSettings($actor['branch_id']);
        $errors = [];
        $from = $this->date($input['from_date'] ?? ($this->today)(), 'from_date', $errors, true, 'From date');
        $list = is_array($input['members'] ?? null) ? array_values($input['members']) : [];
        if (count($list) < (int) $settings['rac_min_others'] || count($list) > 10) {
            $errors['members'] = 'The RAC needs ' . $settings['rac_min_others'] . ' to 10 members besides the supervisors.';
        }
        $supStaff = array_filter(array_map(static fn ($v) => self::intOrNull($v['staff_id']), $this->model->supervisionsOf($id)));
        $members = [];
        $seen = [];
        $chairs = 0;
        foreach ($list as $n => $m) {
            $m = is_array($m) ? $m : [];
            $role = $this->choice($m['role'] ?? 'member', ['chair', 'member', 'external'], "members.$n.role", $errors, null, 'Role');
            $sid = ($m['staff_id'] ?? null) === null || $m['staff_id'] === '' ? null : self::id($m['staff_id']);
            $row = ['role' => $role, 'staff_id' => null, 'external_name' => null, 'external_institution' => null];
            if ($sid !== null) {
                if ($this->model->staffRow($actor['branch_id'], $sid) === null) {
                    $errors["members.$n.staff_id"] = 'Choose a staff member.';
                    continue;
                }
                if (in_array($sid, $supStaff, true)) {
                    $errors["members.$n.staff_id"] = 'A supervisor sits on the RAC already; list the other members.';
                }
                if (isset($seen[$sid])) {
                    $errors["members.$n.staff_id"] = 'A staff member is listed twice.';
                }
                $seen[$sid] = true;
                $row['staff_id'] = $sid;
            } else {
                $row['external_name'] = $this->text($m['external_name'] ?? null, 150, "members.$n.external_name", $errors, true, 'Name');
                $row['external_institution'] = $this->text($m['external_institution'] ?? null, 200, "members.$n.external_institution", $errors, false, 'Institution');
            }
            $chairs += $role === 'chair' ? 1 : 0;
            $members[] = $row;
        }
        if ($chairs > 1) {
            $errors['members'] = 'Name at most one chair.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $today = ($this->today)();
        $this->model->transaction(function () use ($actor, $id, $members, $from, $today) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $key = static fn (array $m) => $m['role'] . '|' . ($m['staff_id'] ?? '') . '|' . mb_strtolower((string) ($m['external_name'] ?? ''));
            $want = [];
            foreach ($members as $m) {
                $want[$key($m)] = $m;
            }
            foreach ($this->model->racMembers($id, false, $today) as $cur) {
                if ($cur['to_date'] !== null && $cur['to_date'] < $from) {
                    continue;
                }
                $k = $key(['role' => $cur['role'], 'staff_id' => self::intOrNull($cur['staff_id']), 'external_name' => $cur['external_name']]);
                if (isset($want[$k])) {
                    unset($want[$k]);
                    continue;
                }
                $this->model->update(UniversityPhdModel::RAC, ['id' => (int) $cur['id']], ['to_date' => max((string) $cur['from_date'], self::addDays($from, -1))]);
            }
            foreach ($want as $m) {
                $this->model->insert(UniversityPhdModel::RAC, $m + ['scholar_id' => $id, 'from_date' => $from, 'created_by' => (int) $actor['id']]);
            }
            $this->addPhdEvent($actor, $id, 'rac_set', $from, null, null, null, null, count($members) . ' member(s) besides the supervisors');
        });
        $this->log($actor, 'UPDATE', $id, [], ['rac_members' => count($members), 'from_date' => $from], 'PhD RAC set');

        return $this->scholar($actor, $id);
    }

    // =============================================================== coursework (U8-Q6)

    /**
     * {basis: result | exemption, note? (required for an exemption: the DRC decision), cleared_on?} PhD cell or coordinator.
     * result: the published U5c results of the first coursework_semesters semesters are all pass and the last one reaches coursework_min_pct or coursework_min_cgpa.
     */
    public function clearCoursework(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $s = $this->requireScholar($actor, $id);
        $this->assertCellOrCoordinator($actor, $s);
        $this->assertStage($s, ['coursework'], 'Clearing coursework');
        $settings = $this->phdSettings($actor['branch_id']);
        $errors = [];
        $basis = $this->choice($input['basis'] ?? 'result', ['result', 'exemption'], 'basis', $errors, null, 'Basis');
        $note = $this->text($input['note'] ?? null, 300, 'note', $errors, $basis === 'exemption', 'Note');
        $on = $this->date($input['cleared_on'] ?? null, 'cleared_on', $errors, false, 'Cleared on');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $resultId = null;
        if ($basis === 'result') {
            $results = array_values(array_filter($this->model->publishedResults((int) $s['student_academic_id']),
                static fn ($r) => (int) $r['semester_no'] <= (int) $settings['coursework_semesters']));
            if ($results === []) {
                throw UniversityException::conflict('No published coursework result yet (U5c).', 'COURSEWORK_NOT_PASSED');
            }
            foreach ($results as $r) {
                if ($r['result'] !== 'pass') {
                    throw UniversityException::conflict('Semester ' . $r['semester_no'] . ' result is ' . $r['result'] . '.', 'COURSEWORK_NOT_PASSED');
                }
            }
            $last = $results[count($results) - 1];
            $pctOk = $last['percentage'] !== null && self::scaled((string) $last['percentage'], 2) >= self::scaled((string) $settings['coursework_min_pct'], 2);
            $cgpaOk = $last['cgpa'] !== null && self::scaled((string) $last['cgpa'], 2) >= self::scaled((string) $settings['coursework_min_cgpa'], 2);
            if (!$pctOk && !$cgpaOk) {
                throw UniversityException::conflict('Coursework needs ' . $settings['coursework_min_pct'] . '% or CGPA ' . $settings['coursework_min_cgpa'] . ' (result: '
                    . ($last['percentage'] ?? '-') . '%, CGPA ' . ($last['cgpa'] ?? '-') . ').', 'COURSEWORK_NOT_PASSED');
            }
            $resultId = (int) $last['id'];
            $on ??= $last['published_at'] === null ? ($this->today)() : substr((string) $last['published_at'], 0, 10);
        }
        $on ??= ($this->today)();
        $this->model->transaction(function () use ($actor, $id, $basis, $note, $on, $resultId) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $s = $this->model->scholar($actor['branch_id'], $id, true);
            if ($s['stage'] !== 'coursework') {
                throw UniversityException::conflict('Coursework is already cleared.', 'INVALID_STAGE');
            }
            $this->model->update(UniversityPhdModel::SCHOLARS, ['id' => $id], ['coursework_cleared_on' => $on, 'coursework_basis' => $basis, 'coursework_result_id' => $resultId,
                'coursework_note' => $note]);
            $this->setStage($actor, $s, 'proposal', $on, 'coursework_cleared', $resultId === null ? null : 'univexam_results', $resultId, $note ?? 'From the U5c result');
        });
        $this->log($actor, 'UPDATE', $id, ['stage' => 'coursework'], ['stage' => 'proposal', 'basis' => $basis], 'PhD coursework cleared');

        return $this->scholar($actor, $id);
    }

    // =============================================================== meetings (U8-Q5)

    /** Filters: body, drc_id, scholar_id. */
    public function meetings(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $f = [];
        if (in_array($filters['body'] ?? null, ['drc', 'rac'], true)) {
            $f['body'] = $filters['body'];
        }
        foreach (['drc_id', 'scholar_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $f[$k] = $v;
            }
        }
        if (!$this->isPhdCell($actor)) {
            $f['scholar_ids'] = $this->visibleScholarIds($actor) ?? [];
            $f['body'] = 'rac';
        }

        return array_map(fn ($m) => $this->presentMeeting($m, false, $actor), $this->model->meetings($actor['branch_id'], $f));
    }

    public function meeting(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);

        return $this->presentMeeting($this->requireMeeting($actor, $id), true, $actor);
    }

    /**
     * {body: drc | rac, drc_id? | scholar_id?, meeting_date, mode?, present?, remarks?, items?: [{subject, scholar_id?, supervisor_id?, decision}]}
     * DRC meetings: PhD cell or the department's coordinator; RAC meetings: also the scholar's supervisor.
     */
    public function createMeeting(array $actor, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $body = $this->choice($input['body'] ?? null, ['drc', 'rac'], 'body', $errors, null, 'Body');
        $row = ['body' => $body, 'drc_id' => null, 'scholar_id' => null, 'meeting_date' => $this->date($input['meeting_date'] ?? null, 'meeting_date', $errors, true, 'Meeting date'),
            'mode' => $this->choice($input['mode'] ?? 'in_person', ['in_person', 'online', 'hybrid'], 'mode', $errors, null, 'Mode'),
            'present' => $this->text($input['present'] ?? null, 1000, 'present', $errors, false, 'Members present'),
            'remarks' => $this->text($input['remarks'] ?? null, 1000, 'remarks', $errors, false, 'Remarks')];
        $unitId = null;
        if ($body === 'drc') {
            $d = ($v = self::id($input['drc_id'] ?? null)) === null ? null : $this->model->row(UniversityPhdModel::DRCS, ['id' => $v, 'fk_branchID' => $b]);
            if ($d === null) {
                $errors['drc_id'] = 'Choose a DRC.';
            } else {
                $row['drc_id'] = (int) $d['id'];
                $unitId = (int) $d['org_unit_id'];
                if (!$this->isPhdCell($actor) && !$this->isCoordinatorOf($actor, $unitId)) {
                    throw new UniversityException(403, 'Only the PhD cell or the department\'s PhD coordinator records DRC meetings.', 'FORBIDDEN');
                }
            }
        } elseif ($body === 'rac') {
            $s = $this->requireScholar($actor, $input['scholar_id'] ?? null);
            $this->assertCanGuide($actor, $s);
            $row['scholar_id'] = (int) $s['id'];
        }
        if ($row['meeting_date'] !== null && $row['meeting_date'] > ($this->today)()) {
            $errors['meeting_date'] = 'Record a meeting that has taken place.';
        }
        $items = [];
        foreach (is_array($input['items'] ?? null) ? array_values($input['items']) : [] as $n => $it) {
            $it = is_array($it) ? $it : [];
            $item = ['subject' => $this->choice($it['subject'] ?? null, ['supervisor_recognition', 'supervisor_allocation', 'proposal', 'progress', 'request', 'pre_submission',
                'coursework_exemption', 'cancellation', 'other'], "items.$n.subject", $errors, null, 'Subject'),
                'scholar_id' => null, 'supervisor_id' => null, 'decision' => $this->text($it['decision'] ?? null, 1000, "items.$n.decision", $errors, true, 'Decision')];
            if (($it['scholar_id'] ?? null) !== null && $it['scholar_id'] !== '') {
                $sc = ($v = self::id($it['scholar_id'])) === null ? null : $this->model->scholar($b, $v);
                if ($sc === null || ($body === 'rac' && (int) $sc['id'] !== $row['scholar_id']) || ($body === 'drc' && $unitId !== null && (int) $sc['org_unit_id'] !== $unitId)) {
                    $errors["items.$n.scholar_id"] = 'Choose a scholar of this ' . strtoupper((string) $body) . '.';
                } else {
                    $item['scholar_id'] = (int) $sc['id'];
                }
            } elseif ($body === 'rac') {
                $item['scholar_id'] = $row['scholar_id'];
            }
            if (($it['supervisor_id'] ?? null) !== null && $it['supervisor_id'] !== '') {
                $sp = ($v = self::id($it['supervisor_id'])) === null ? null : $this->model->row(UniversityPhdModel::SUPERVISORS, ['id' => $v, 'fk_branchID' => $b]);
                if ($sp === null) {
                    $errors["items.$n.supervisor_id"] = 'Choose a supervisor.';
                } else {
                    $item['supervisor_id'] = (int) $sp['id'];
                }
            }
            $items[] = $item;
        }
        if (count($items) > 100) {
            $errors['items'] = 'At most 100 decisions per meeting.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $row, $items) {
            $this->model->lockPhdSettings($b);
            $id = $this->model->insert(UniversityPhdModel::MEETINGS, $row + ['fk_branchID' => $b, 'created_by' => (int) $actor['id']]);
            foreach ($items as $it) {
                $this->model->insert(UniversityPhdModel::MEETING_ITEMS, $it + ['meeting_id' => $id, 'created_by' => (int) $actor['id']]);
                if ($it['scholar_id'] !== null) {
                    $this->addPhdEvent($actor, $it['scholar_id'], strtolower((string) $row['body']) . '_decision', $row['meeting_date'], null, null, UniversityPhdModel::MEETINGS, $id,
                        str_replace('_', ' ', $it['subject']) . ': ' . $it['decision']);
                }
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['items' => count($items)], 'PhD ' . strtoupper((string) $row['body']) . ' meeting recorded');

        return $this->meeting($actor, $id);
    }

    private function requireMeeting(array $actor, int $id): array
    {
        $m = $this->model->row(UniversityPhdModel::MEETINGS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($m === null) {
            throw UniversityException::notFound('Meeting not found.');
        }
        if ($m['body'] === 'rac') {
            $this->requireScholar($actor, (int) $m['scholar_id']);
        } elseif (!$this->isPhdCell($actor)) {
            $d = $this->model->row(UniversityPhdModel::DRCS, ['id' => (int) $m['drc_id']]);
            if (!$this->isCoordinatorOf($actor, (int) $d['org_unit_id']) && !in_array((int) $d['org_unit_id'], $this->phdUnits($actor), true)) {
                throw UniversityException::notFound('Meeting not found.');
            }
        }

        return $m;
    }

    private function presentMeeting(array $m, bool $detail, array $actor): array
    {
        $out = ['id' => (int) $m['id'], 'body' => $m['body'], 'drc_id' => self::intOrNull($m['drc_id']), 'scholar_id' => self::intOrNull($m['scholar_id']),
            'scholar_no' => $m['scholar_no'] ?? null, 'unit_name' => $m['unit_name'] ?? null, 'meeting_date' => $m['meeting_date'], 'mode' => $m['mode'], 'present' => $m['present'],
            'remarks' => $m['remarks']];
        if ($detail) {
            $out['items'] = array_map(static fn ($i) => ['id' => (int) $i['id'], 'subject' => $i['subject'], 'scholar_id' => self::intOrNull($i['scholar_id']),
                'supervisor_id' => self::intOrNull($i['supervisor_id']), 'decision' => $i['decision']], $this->model->rows(UniversityPhdModel::MEETING_ITEMS, ['meeting_id' => (int) $m['id']]));
            $out['documents'] = array_map([self::class, 'presentPhdDocument'], $this->model->phdDocuments('meeting_id', (int) $m['id'], $this->isPhdCell($actor)));
        }

        return $out;
    }

    // =============================================================== documents

    /** Multipart {doc_kind, title?, file}: the scholar (own record) or someone who can guide them. Examiner reports go through the thesis panel. */
    public function uploadScholarDocument(array $actor, int $id, array $input, ?array $file): array
    {
        $this->assertPhdReady($actor);
        $s = $this->requireScholar($actor, $id);
        $this->assertOwnerOrGuide($actor, $s);
        if (($input['doc_kind'] ?? null) === 'examiner_report') {
            throw UniversityException::validation(['doc_kind' => 'Examiner reports are uploaded on the thesis panel.']);
        }
        $docId = $this->model->transaction(function () use ($actor, $id, $input, $file) {
            $this->model->lockPhdSettings($actor['branch_id']);

            return $this->storePhdDocument($actor, 'scholar_id', $id, $input, $file);
        });
        $this->log($actor, 'CREATE', $docId, [], ['scholar_id' => $id, 'doc_kind' => $input['doc_kind'] ?? 'other'], 'PhD document uploaded');

        return self::presentPhdDocument($this->model->row(UniversityPhdModel::PHD_DOCS, ['id' => $docId]));
    }

    /** Multipart: minutes or papers of a meeting (PhD cell, coordinator, or the scholar's supervisor for an RAC meeting). */
    public function uploadMeetingDocument(array $actor, int $meetingId, array $input, ?array $file): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $m = $this->requireMeeting($actor, $meetingId);
        if ($m['body'] === 'rac') {
            $this->assertCanGuide($actor, $this->requireScholar($actor, (int) $m['scholar_id']));
        } elseif (!$this->isPhdCell($actor) && !$this->isCoordinatorOf($actor, (int) $this->model->row(UniversityPhdModel::DRCS, ['id' => (int) $m['drc_id']])['org_unit_id'])) {
            throw new UniversityException(403, 'Only the PhD cell or the department\'s PhD coordinator can add DRC papers.', 'FORBIDDEN');
        }
        $docId = $this->model->transaction(function () use ($actor, $meetingId, $input, $file) {
            $this->model->lockPhdSettings($actor['branch_id']);

            return $this->storePhdDocument($actor, 'meeting_id', $meetingId, $input + ['doc_kind' => 'minutes'], $file);
        });

        return self::presentPhdDocument($this->model->row(UniversityPhdModel::PHD_DOCS, ['id' => $docId]));
    }

    /** Download: confidential files only for the PhD cell; others for whoever can see the owner. */
    public function document(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $d = $this->model->row(UniversityPhdModel::PHD_DOCS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($d === null || ((int) $d['confidential'] === 1 && !$this->isPhdCell($actor))) {
            throw UniversityException::notFound('Document not found.');
        }
        if ($d['scholar_id'] !== null) {
            $this->requireScholar($actor, (int) $d['scholar_id']);
        } elseif ($d['meeting_id'] !== null) {
            $this->assertStaffLogin($actor);
            $this->requireMeeting($actor, (int) $d['meeting_id']);
        } else {
            $this->assertStaffLogin($actor);
        }

        return $this->readPhdDocument($d);
    }
}
