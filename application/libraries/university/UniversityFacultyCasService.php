<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultySupport.php';

/**
 * U11a CAS promotion (U11-Q8): rules (UGC Regulations 2018 sample), the
 * eligibility check, applications with scrutiny and the committee, final
 * approval through M4 uni_fac_cas, and pay fixation by the 7th CPC rule.
 */
class UniversityFacultyCasService
{
    use UniversityFacultySupport;

    private const TRAINING = ['orientation', 'refresher', 'fdp', 'research_methodology', 'mooc', 'other'];

    /** code, name, from level, to level, from stage, to stage, years phd / mphil / other, phd, research score, publications, phd guided, grade rule, courses */
    private const UGC_RULES = [
        ['S1_S2', 'Assistant Professor stage 1 to 2 (Level 10 to 11)', '10', '11', 1, 2, '4', '5', '6', 0, null, null, null, 'satisfactory_all',
            [['kinds' => ['orientation'], 'count' => 1], ['kinds' => ['refresher', 'research_methodology', 'fdp', 'mooc'], 'count' => 1]]],
        ['S2_S3', 'Assistant Professor stage 2 to 3 (Level 11 to 12)', '11', '12', 2, 3, '5', '5', '5', 0, null, null, null, 'satisfactory_all',
            [['kinds' => ['refresher', 'research_methodology', 'fdp', 'mooc'], 'count' => 1]]],
        ['S3_S4', 'Associate Professor (Level 12 to 13A)', '12', '13A', 3, 4, '3', '3', '3', 1, '70.00', 7, null, 'good_2_of_3', []],
        ['S4_S5', 'Professor (Level 13A to 14)', '13A', '14', 4, 5, '3', '3', '3', 1, '110.00', 10, 1, 'good_2_of_3', []],
        ['S5_S6', 'Senior Professor (Level 14 to 15)', '14', '15', 5, 6, '10', '10', '10', 1, null, 10, 2, 'none', []],
    ];

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private ?UniversityWorkflowService $workflow;
    private $today;
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?UniversityWorkflowService $workflow = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_fac_cas' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, $today, $now))->decide($branchId, $id, $status, $instanceId);
            },
        ];
    }

    // ------------------------------------------------------------------ rules

    public function rules(array $actor): array
    {
        $this->assertFacReady($actor);

        return array_map(fn ($r) => $this->presentRule($r), $this->model->rows(UniversityFacultyModel::CAS_RULES, ['fk_branchID' => $actor['branch_id']], 'from_stage ASC, id ASC'));
    }

    /**
     * {code, name, from_level_id, to_level_id, to_designation_id?, from_stage, to_stage, min_years_phd, min_years_mphil, min_years_other, phd_required?,
     *  min_research_score?, min_publications?, min_phd_guided?, grade_rule?, courses_rule? [{kinds:[...], count}], status?} — HR.
     */
    public function saveRule(array $actor, ?int $id, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $branch = $actor['branch_id'];
        $old = $id === null ? null : $this->model->row(UniversityFacultyModel::CAS_RULES, ['id' => $id, 'fk_branchID' => $branch]);
        if ($id !== null && $old === null) {
            throw UniversityException::notFound('CAS rule not found.');
        }
        $input += $old === null ? [] : $old;
        $errors = [];
        $row = ['code' => $this->text($input['code'] ?? null, 30, 'code', $errors, true, 'Code'), 'name' => $this->text($input['name'] ?? null, 200, 'name', $errors, true, 'Name'),
            'from_stage' => $this->intIn($input['from_stage'] ?? null, 1, 5, 'from_stage', $errors, 'From stage'),
            'to_stage' => $this->intIn($input['to_stage'] ?? null, 2, 6, 'to_stage', $errors, 'To stage'),
            'min_years_phd' => $this->decimal($input['min_years_phd'] ?? null, 1, '40', 'min_years_phd', $errors, true, 'Years with PhD'),
            'min_years_mphil' => $this->decimal($input['min_years_mphil'] ?? null, 1, '40', 'min_years_mphil', $errors, true, 'Years with MPhil / PG professional'),
            'min_years_other' => $this->decimal($input['min_years_other'] ?? null, 1, '40', 'min_years_other', $errors, true, 'Years otherwise'),
            'phd_required' => self::flag($input['phd_required'] ?? 0),
            'min_research_score' => $this->decimal($input['min_research_score'] ?? null, 2, '9999', 'min_research_score', $errors, false, 'Research score'),
            'min_publications' => ($input['min_publications'] ?? null) === null ? null : $this->intIn($input['min_publications'], 0, 500, 'min_publications', $errors, 'Publications'),
            'min_phd_guided' => ($input['min_phd_guided'] ?? null) === null ? null : $this->intIn($input['min_phd_guided'], 0, 50, 'min_phd_guided', $errors, 'PhDs guided'),
            'grade_rule' => $this->choice($input['grade_rule'] ?? null, ['none', 'satisfactory_all', 'good_2_of_3'], 'grade_rule', $errors, 'satisfactory_all', 'Grade rule'),
            'status' => $this->choice($input['status'] ?? null, ['active', 'inactive'], 'status', $errors, 'active', 'Status'),
            'to_designation_id' => null, 'courses_rule' => null];
        foreach (['from_level_id', 'to_level_id'] as $k) {
            $l = ($lid = self::id($input[$k] ?? null)) === null ? null : $this->levelRow($branch, $lid);
            $l === null ? $errors[$k] = 'Choose a pay level.' : $row[$k] = (int) $l['id'];
        }
        if (($input['to_designation_id'] ?? null) !== null) {
            $d = ($did = self::id($input['to_designation_id'])) === null ? null : $this->model->designation($branch, $did);
            $d === null ? $errors['to_designation_id'] = 'Choose a designation.' : $row['to_designation_id'] = (int) $d['id'];
        }
        if ($row['from_stage'] !== null && $row['to_stage'] !== null && $row['to_stage'] <= $row['from_stage']) {
            $errors['to_stage'] = 'The new stage must be higher.';
        }
        $courses = $input['courses_rule'] ?? null;
        if (is_string($courses)) {
            $courses = json_decode($courses, true);
        }
        if ($courses !== null && $courses !== []) {
            if (!is_array($courses) || !array_is_list($courses)) {
                $errors['courses_rule'] = 'Courses: a list of {kinds: [...], count}.';
            } else {
                foreach ($courses as $n => $c) {
                    $kinds = is_array($c['kinds'] ?? null) ? $c['kinds'] : [];
                    if ($kinds === [] || array_diff($kinds, self::TRAINING) !== []) {
                        $errors["courses_rule.$n.kinds"] = 'Kinds: ' . implode(', ', self::TRAINING) . '.';
                    }
                    $this->intIn($c['count'] ?? null, 1, 20, "courses_rule.$n.count", $errors, 'Count');
                }
                $row['courses_rule'] = json_encode(array_map(static fn ($c) => ['kinds' => array_values($c['kinds']), 'count' => (int) $c['count']], $courses));
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $id, $row) {
            $this->model->lockSettings($branch);
            $taken = $this->model->row(UniversityFacultyModel::CAS_RULES, ['fk_branchID' => $branch, 'code' => $row['code']]);
            if ($taken !== null && (int) $taken['id'] !== (int) $id) {
                throw UniversityException::validation(['code' => 'This code is taken.']);
            }
            if ($id === null) {
                return $this->model->insert(UniversityFacultyModel::CAS_RULES, $row + ['fk_branchID' => $branch, 'created_by' => (int) $actor['id']]);
            }
            $this->model->update(UniversityFacultyModel::CAS_RULES, ['id' => $id], $row);

            return $id;
        });
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $id, $old ?? [], $row, 'CAS rule saved');

        return $this->presentRule($this->model->row(UniversityFacultyModel::CAS_RULES, ['id' => $id]));
    }

    /** Adds the UGC 2018 stage rules on the levels 10, 11, 12, 13A, 14, 15 of the matrix in force (target designations are set afterwards). */
    public function sampleRules(array $actor): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $branch = $actor['branch_id'];
        $levels = [];
        foreach ($this->model->levels($branch, $this->facSettings($branch)['matrix_version']) as $l) {
            $levels[$l['code']] = (int) $l['id'];
        }
        $missing = array_diff(['10', '11', '12', '13A', '14', '15'], array_keys($levels));
        if ($missing !== []) {
            throw UniversityException::conflict('Add pay levels ' . implode(', ', $missing) . ' first (pay-levels/sample).', 'LEVELS_MISSING');
        }
        $this->model->transaction(function () use ($actor, $branch, $levels) {
            $this->model->lockSettings($branch);
            foreach (self::UGC_RULES as [$code, $name, $from, $to, $fs, $ts, $yp, $ym, $yo, $phd, $score, $pubs, $guided, $grade, $courses]) {
                if ($this->model->row(UniversityFacultyModel::CAS_RULES, ['fk_branchID' => $branch, 'code' => $code]) !== null) {
                    continue;
                }
                $this->model->insert(UniversityFacultyModel::CAS_RULES, ['fk_branchID' => $branch, 'code' => $code, 'name' => $name, 'from_level_id' => $levels[$from], 'to_level_id' => $levels[$to],
                    'from_stage' => $fs, 'to_stage' => $ts, 'min_years_phd' => $yp, 'min_years_mphil' => $ym, 'min_years_other' => $yo, 'phd_required' => $phd, 'min_research_score' => $score,
                    'min_publications' => $pubs, 'min_phd_guided' => $guided, 'grade_rule' => $grade, 'courses_rule' => json_encode($courses), 'created_by' => (int) $actor['id']]);
            }
        });
        $this->log($actor, 'CREATE', $branch, [], ['rules' => array_column(self::UGC_RULES, 0)], 'UGC 2018 CAS rules added (sample)');

        return $this->rules($actor);
    }

    // ------------------------------------------------------------- eligibility

    public function eligibility(array $actor, int $staffId): array
    {
        $this->assertFacReady($actor);
        $p = $this->requireProfile($actor, $staffId);

        return $this->check($actor['branch_id'], $p);
    }

    public function myEligibility(array $actor): array
    {
        $this->assertFacReady($actor);

        return $this->check($actor['branch_id'], $this->ownProfile($actor));
    }

    /** Everyone in the teaching cadre with their eligibility; ?within_months=6 keeps those eligible now or within that many months. HR. */
    public function eligibleList(array $actor, array $filters): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $errors = [];
        $months = $this->intIn($filters['within_months'] ?? null, 0, 60, 'within_months', $errors, 'Months', 6) ?? 6;
        $limit = self::addMonths(($this->today)(), $months);
        $out = [];
        foreach ($this->model->profiles($actor['branch_id'], ['cadre' => 'teaching', 'status' => 'active']) as $p) {
            $c = $this->check($actor['branch_id'], $this->model->profile($actor['branch_id'], (int) $p['staff_id']));
            if ($c['rule'] !== null && $c['eligibility_date'] !== null && $c['eligibility_date'] <= $limit) {
                $out[] = ['staff_id' => (int) $p['staff_id'], 'name' => self::personName($p), 'employee_id' => $p['employee_id'], 'level_code' => $p['level_code']] + $c;
            }
        }

        return $out;
    }

    // ------------------------------------------------------------ applications

    /** Filters: staff_id, status, rule_id. HR sees all; others their scope units' people. */
    public function applications(array $actor, array $filters, bool $mine = false): array
    {
        $this->assertFacReady($actor);
        $where = [];
        if ($mine) {
            $where['staff_id'] = (int) $this->ownProfile($actor)['staff_id'];
        } elseif (($sid = self::id($filters['staff_id'] ?? null)) !== null) {
            $this->requireProfile($actor, $sid);
            $where['staff_id'] = $sid;
        }
        if (in_array($filters['status'] ?? null, ['draft', 'scrutiny', 'committee', 'in_approval', 'approved', 'not_recommended', 'rejected', 'withdrawn'], true)) {
            $where['status'] = $filters['status'];
        }
        $units = $this->isHr($actor) || $mine ? null : $this->scopeUnits($actor);
        $rows = array_filter($this->model->casApplications($actor['branch_id'], $where),
            static fn ($a) => $units === null || isset($where['staff_id']) || ($a['org_unit_id'] !== null && in_array((int) $a['org_unit_id'], $units, true)));

        return array_values(array_map(fn ($a) => $this->presentApplication($a, false), $rows));
    }

    public function application(array $actor, int $id): array
    {
        $this->assertFacReady($actor);

        return $this->presentApplication($this->joined($actor, $this->requireApplication($actor, $id)), true);
    }

    /** {staff_id? (HR; default yourself), fixation_option? (promotion_date | next_increment)} — allowed from 3 months before the eligibility date when every other condition is met. */
    public function apply(array $actor, array $input): array
    {
        $this->assertFacReady($actor);
        $branch = $actor['branch_id'];
        $this->assertFacLive($branch);
        $p = ($input['staff_id'] ?? null) === null ? $this->ownProfile($actor) : $this->requireProfile($actor, $input['staff_id']);
        if (!$this->isHr($actor) && !$this->isSelf($actor, (int) $p['staff_id'])) {
            throw new UniversityException(403, 'Only HR or the teacher can apply.', 'FORBIDDEN');
        }
        $errors = [];
        $option = $this->choice($input['fixation_option'] ?? null, ['promotion_date', 'next_increment'], 'fixation_option', $errors, 'promotion_date', 'Pay fixation option');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $p, $option) {
            $this->model->lockSettings($branch);
            foreach (['draft', 'scrutiny', 'committee', 'in_approval'] as $open) {
                if ($this->model->count(UniversityFacultyModel::CAS_APPLICATIONS, ['staff_id' => (int) $p['staff_id'], 'status' => $open]) > 0) {
                    throw UniversityException::conflict('There is already a CAS application in progress (' . $open . ').', 'APPLICATION_OPEN');
                }
            }
            $c = $this->check($branch, $this->model->profile($branch, (int) $p['staff_id'], true));
            $this->assertCanApply($c);

            return $this->model->insert(UniversityFacultyModel::CAS_APPLICATIONS, ['fk_branchID' => $branch, 'staff_id' => (int) $p['staff_id'], 'rule_id' => (int) $c['rule']['id'],
                'eligibility_date' => $c['eligibility_date'], 'applied_on' => ($this->today)(), 'period_from' => $c['period_from'], 'period_to' => $c['period_to'],
                'eligibility' => json_encode($c), 'research_score' => $c['research_score'], 'status' => 'scrutiny', 'fixation_option' => $option, 'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], ['staff_id' => (int) $p['staff_id']], 'CAS application made');

        return $this->application($actor, $id);
    }

    /** Draft (returned by scrutiny) -> scrutiny again, with a fresh eligibility check. */
    public function resubmit(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        $branch = $actor['branch_id'];
        $a = $this->requireApplication($actor, $id);
        if (!$this->isHr($actor) && !$this->isSelf($actor, (int) $a['staff_id'])) {
            throw new UniversityException(403, 'Only HR or the teacher can send the application again.', 'FORBIDDEN');
        }
        $this->model->transaction(function () use ($branch, $id) {
            $this->model->lockSettings($branch);
            $a = $this->model->row(UniversityFacultyModel::CAS_APPLICATIONS, ['id' => $id], true);
            if ($a['status'] !== 'draft') {
                throw UniversityException::conflict('Only a returned (draft) application can be sent again.', 'INVALID_STATUS');
            }
            $c = $this->check($branch, $this->model->profile($branch, (int) $a['staff_id'], true));
            $this->assertCanApply($c, $id);
            $this->model->update(UniversityFacultyModel::CAS_APPLICATIONS, ['id' => $id], ['status' => 'scrutiny', 'rule_id' => (int) $c['rule']['id'], 'eligibility_date' => $c['eligibility_date'],
                'period_from' => $c['period_from'], 'period_to' => $c['period_to'], 'eligibility' => json_encode($c), 'research_score' => $c['research_score']]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'scrutiny'], 'CAS application sent again');

        return $this->application($actor, $id);
    }

    /** {reason?} — the teacher or HR, before final approval. */
    public function withdraw(array $actor, int $id, array $input): array
    {
        $this->assertFacReady($actor);
        $a = $this->requireApplication($actor, $id);
        if (!$this->isHr($actor) && !$this->isSelf($actor, (int) $a['staff_id'])) {
            throw new UniversityException(403, 'Only HR or the teacher can withdraw.', 'FORBIDDEN');
        }
        if (!in_array($a['status'], ['draft', 'scrutiny', 'committee'], true)) {
            throw UniversityException::conflict('Only an application not yet in final approval can be withdrawn.', 'INVALID_STATUS');
        }
        $this->model->update(UniversityFacultyModel::CAS_APPLICATIONS, ['id' => $id], ['status' => 'withdrawn',
            'committee_remarks' => mb_substr(trim((string) ($input['reason'] ?? '')), 0, 1000) ?: $a['committee_remarks']]);
        $this->log($actor, 'UPDATE', $id, ['status' => $a['status']], ['status' => 'withdrawn'], 'CAS application withdrawn');

        return $this->application($actor, $id);
    }

    /** {decision: accept | return, remarks} — HR scrutiny of documents and conditions. */
    public function scrutiny(array $actor, int $id, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $a = $this->requireApplication($actor, $id);
        $errors = [];
        $decision = $this->choice($input['decision'] ?? null, ['accept', 'return'], 'decision', $errors, null, 'Decision');
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, $decision === 'return', 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($a['status'] !== 'scrutiny') {
            throw UniversityException::conflict('The application is not in scrutiny.', 'INVALID_STATUS');
        }
        if ($this->isSelf($actor, (int) $a['staff_id'])) {
            throw new UniversityException(403, 'You cannot scrutinise your own application.', 'FORBIDDEN');
        }
        $this->model->update(UniversityFacultyModel::CAS_APPLICATIONS, ['id' => $id], ['status' => $decision === 'accept' ? 'committee' : 'draft', 'scrutiny_remarks' => $remarks,
            'scrutiny_by' => (int) $actor['id'], 'scrutiny_at' => ($this->now)()]);
        $this->log($actor, 'UPDATE', $id, ['status' => 'scrutiny'], ['status' => $decision === 'accept' ? 'committee' : 'draft', 'remarks' => $remarks], 'CAS scrutiny');

        return $this->application($actor, $id);
    }

    /** PUT {members: [{staff_id | external_name, designation_text?, panel_role}]} — the screening / selection committee. HR, while with the committee. */
    public function savePanel(array $actor, int $id, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $a = $this->requireApplication($actor, $id);
        if ($a['status'] !== 'committee') {
            throw UniversityException::conflict('The panel is set while the application is with the committee.', 'INVALID_STATUS');
        }
        $list = $input['members'] ?? null;
        $errors = [];
        $rows = [];
        if (!is_array($list) || !array_is_list($list) || $list === [] || count($list) > 15) {
            $errors['members'] = 'Members: a list of 1 to 15.';
        } else {
            foreach ($list as $n => $m) {
                $m = is_array($m) ? $m : [];
                $row = ['panel_role' => $this->choice($m['panel_role'] ?? null, ['chair', 'vc_nominee', 'subject_expert', 'member', 'observer'], "members.$n.panel_role", $errors, null, 'Role'),
                    'designation_text' => $this->text($m['designation_text'] ?? null, 200, "members.$n.designation_text", $errors, false, 'Designation'), 'staff_id' => null, 'external_name' => null];
                if (($m['staff_id'] ?? null) !== null) {
                    $sid = self::id($m['staff_id']);
                    if ($sid === null || $this->model->staff($actor['branch_id'], $sid) === null) {
                        $errors["members.$n.staff_id"] = 'Choose a staff member.';
                    } elseif ($sid === (int) $a['staff_id']) {
                        $errors["members.$n.staff_id"] = 'The applicant cannot sit on the panel.';
                    } else {
                        $row['staff_id'] = $sid;
                    }
                } else {
                    $row['external_name'] = $this->text($m['external_name'] ?? null, 200, "members.$n.external_name", $errors, true, 'Name');
                }
                $rows[] = $row;
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $rows) {
            $this->model->lockSettings($actor['branch_id']);
            $this->model->delete(UniversityFacultyModel::CAS_PANEL, ['application_id' => $id]);
            foreach ($rows as $r) {
                $this->model->insert(UniversityFacultyModel::CAS_PANEL, $r + ['application_id' => $id]);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['panel' => $rows], 'CAS panel saved');

        return $this->application($actor, $id);
    }

    /**
     * {committee_date, recommendation (recommended | not_recommended), remarks?} — HR records the committee. Not recommended ends the application;
     * recommended works out the effective date and sends it to M4 uni_fac_cas for final approval.
     */
    public function recommend(array $actor, int $id, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        if ($this->workflow === null) {
            throw new RuntimeException('Workflow engine not configured.');
        }
        $branch = $actor['branch_id'];
        $errors = [];
        $date = $this->date($input['committee_date'] ?? null, 'committee_date', $errors, true, 'Committee date');
        $rec = $this->choice($input['recommendation'] ?? null, ['recommended', 'not_recommended'], 'recommendation', $errors, null, 'Recommendation');
        $remarks = $this->text($input['remarks'] ?? null, 1000, 'remarks', $errors, $rec === 'not_recommended', 'Remarks');
        if ($date !== null && $date > ($this->today)()) {
            $errors['committee_date'] = 'The committee date cannot be in the future.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $date, $rec, $remarks) {
            $s = $this->model->lockSettings($branch);
            $a = $this->model->row(UniversityFacultyModel::CAS_APPLICATIONS, ['id' => $id], true);
            if ($a['status'] !== 'committee') {
                throw UniversityException::conflict('The application is not with the committee.', 'INVALID_STATUS');
            }
            if ($this->model->count(UniversityFacultyModel::CAS_PANEL, ['application_id' => $id]) === 0) {
                throw UniversityException::conflict('Record the committee members first (panel).', 'NO_PANEL');
            }
            if ($rec === 'not_recommended') {
                $this->model->update(UniversityFacultyModel::CAS_APPLICATIONS, ['id' => $id], ['status' => 'not_recommended', 'committee_date' => $date, 'recommendation' => $rec, 'committee_remarks' => $remarks]);

                return;
            }
            // UGC 2018: applied within the window after eligibility -> from the eligibility date; otherwise from the date of application.
            $effective = $a['applied_on'] <= self::addMonths($a['eligibility_date'], (int) $s['cas_window_months']) ? $a['eligibility_date'] : $a['applied_on'];
            $p = $this->model->profile($branch, (int) $a['staff_id']);
            $rule = $this->model->row(UniversityFacultyModel::CAS_RULES, ['id' => (int) $a['rule_id']]);
            $staff = $this->model->staff($branch, (int) $a['staff_id']);
            $this->model->update(UniversityFacultyModel::CAS_APPLICATIONS, ['id' => $id], ['committee_date' => $date, 'recommendation' => $rec, 'committee_remarks' => $remarks, 'effective_date' => $effective]);
            $i = $a['workflow_instance_id'] !== null && ($this->workflow->instanceDetail($actor, (int) $a['workflow_instance_id'])['status'] ?? null) === 'returned'
                ? $this->workflow->resubmit($actor, (int) $a['workflow_instance_id'], [])
                : $this->workflow->submit($actor, ['document_type' => 'uni_fac_cas', 'document_id' => $id, 'org_unit_id' => $this->approvalUnit($branch, $p),
                    'document_ref' => mb_substr(self::personName($staff ?? []) . ' ' . $rule['code'], 0, 60)], true);
            $this->model->update(UniversityFacultyModel::CAS_APPLICATIONS, ['id' => $id], ['status' => 'in_approval', 'workflow_instance_id' => (int) ($i['id'] ?? $a['workflow_instance_id'])]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'committee'], ['recommendation' => $rec, 'committee_date' => $date], 'CAS committee recorded');

        return $this->application($actor, $id);
    }

    /** M4 decision: approved -> promotion pay change(s) by the 7th CPC fixation rule, applied when due; returned -> back to the committee. */
    public function decide(int $branchId, int $id, string $status, int $instanceId): void
    {
        $s = $this->model->lockSettings($branchId);
        $a = $this->model->row(UniversityFacultyModel::CAS_APPLICATIONS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($a === null || $a['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->update(UniversityFacultyModel::CAS_APPLICATIONS, ['id' => $id], ['status' => $status === 'rejected' ? 'rejected' : 'committee', 'workflow_instance_id' => $instanceId]);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $settings = array_intersect_key($s + self::$FAC_DEFAULTS, self::$FAC_DEFAULTS);
        $p = $this->model->profile($branchId, (int) $a['staff_id'], true);
        $rule = $this->model->row(UniversityFacultyModel::CAS_RULES, ['id' => (int) $a['rule_id']]);
        $toLevel = (int) $rule['to_level_id'];
        $basic = self::dbPaise($p['basic_pay']);
        $effective = (string) $a['effective_date'];
        $common = ['fk_branchID' => $branchId, 'staff_id' => (int) $p['staff_id'], 'status' => 'approved', 'cas_application_id' => $id, 'workflow_instance_id' => $instanceId,
            'created_by' => (int) $actor['id'], 'order_no' => null, 'order_date' => null];
        $promotion = $common + ['change_kind' => 'promotion', 'effective_date' => $effective, 'from_level_id' => $p['level_id'], 'from_cell_id' => $p['cell_id'], 'from_basic' => $p['basic_pay'],
            'to_level_id' => $toLevel, 'to_designation_id' => $rule['to_designation_id'], 'to_stage' => (int) $rule['to_stage'], 'reason' => 'CAS ' . $rule['code']];
        $oldNext = $p['next_increment_date'];
        if ($a['fixation_option'] === 'next_increment' && $oldNext !== null && $oldNext > $effective) {
            // Option: placed in the new level at the same pay (next cell not lower) now; re-fixed on the next increment date with the annual increment plus the promotion increment.
            $first = $this->cellAtLeast($toLevel, $basic) ?? $this->lastCell($toLevel);
            $this->model->insert(UniversityFacultyModel::PAY_CHANGES, $promotion + ['to_cell_id' => (int) $first['id'], 'to_basic' => $first['amount'], 'next_increment_date' => null]);
            $twoUp = $this->stepUp((int) $p['cell_id'], $basic, 2);
            $second = $this->cellAtLeast($toLevel, $twoUp) ?? $this->lastCell($toLevel);
            if (self::dbPaise($second['amount']) < self::dbPaise($first['amount'])) {
                $second = $first;
            }
            $this->model->insert(UniversityFacultyModel::PAY_CHANGES, $common + ['change_kind' => 'fixation', 'effective_date' => $oldNext, 'from_level_id' => $toLevel, 'from_cell_id' => (int) $first['id'],
                'from_basic' => $first['amount'], 'to_level_id' => $toLevel, 'to_cell_id' => (int) $second['id'], 'to_basic' => $second['amount'], 'to_designation_id' => null, 'to_stage' => null,
                'next_increment_date' => self::addYearsExact($oldNext, 1), 'reason' => 'CAS ' . $rule['code'] . ': pay re-fixed on the date of next increment (option)']);
        } else {
            // One notional increment in the present level, then the first cell of the new level that is not lower.
            $notional = $this->stepUp((int) $p['cell_id'], $basic, 1);
            $cell = $this->cellAtLeast($toLevel, $notional) ?? $this->lastCell($toLevel);
            $this->model->insert(UniversityFacultyModel::PAY_CHANGES, $promotion + ['to_cell_id' => (int) $cell['id'], 'to_basic' => $cell['amount'],
                'next_increment_date' => $this->firstIncrementDate($settings, $effective)]);
        }
        $this->model->update(UniversityFacultyModel::CAS_APPLICATIONS, ['id' => $id], ['status' => 'approved', 'workflow_instance_id' => $instanceId]);
        $this->applyDueChanges($actor);
    }

    // ---------------------------------------------------------------- helpers

    /**
     * The eligibility check of a profile against the CAS rule from its level (U11-Q8).
     * @return array{rule:?array, eligibility_date:?string, period_from:?string, period_to:?string, eligible:bool, can_apply:bool, research_score:string, conditions:list<array>}
     */
    private function check(int $branchId, array $p): array
    {
        $today = ($this->today)();
        $out = ['rule' => null, 'eligibility_date' => null, 'period_from' => null, 'period_to' => null, 'eligible' => false, 'can_apply' => false, 'research_score' => '0.00', 'conditions' => []];
        $cond = static function (string $code, bool $met, string $detail) use (&$out): void {
            $out['conditions'][] = ['code' => $code, 'met' => $met, 'detail' => $detail];
        };
        $rule = null;
        if ($p['level_id'] !== null) {
            foreach ($this->model->rows(UniversityFacultyModel::CAS_RULES, ['fk_branchID' => $branchId, 'from_level_id' => (int) $p['level_id'], 'status' => 'active'], 'id ASC') as $r) {
                $rule = $r;
                break;
            }
        }
        if ($rule === null) {
            $cond('rule', false, 'There is no active CAS rule from the present pay level.');

            return $out;
        }
        $out['rule'] = $this->presentRule($rule);
        $cond('cadre', $p['cadre'] === 'teaching' && $p['employment_type'] === 'regular' && $p['status'] === 'active', 'Regular teacher in service.');
        $qual = (string) $p['highest_qualification'];
        $years = $qual === 'phd' ? $rule['min_years_phd'] : (in_array($qual, ['mphil', 'pg_professional'], true) ? $rule['min_years_mphil'] : $rule['min_years_other']);
        $since = $p['level_since'] ?? $p['appointment_date'];
        $naive = self::addMonths($since, (int) round((float) $years * 12));
        $lost = $this->model->nonCountingDays((int) $p['staff_id'], 'counts_seniority', $since, $naive);
        $eligibility = self::addDays($naive, $lost);
        $out['eligibility_date'] = $eligibility;
        $out['period_from'] = $since;
        $out['period_to'] = self::addDays($eligibility, -1);
        $cond('service', $eligibility <= $today, $years . ' years in the present level from ' . $since . ($lost > 0 ? ' plus ' . $lost . ' days of leave that does not count' : '') . ': eligible on ' . $eligibility . '.');
        if ((int) $rule['phd_required'] === 1) {
            $cond('phd', $qual === 'phd', 'A PhD is required.');
        }
        $appraisals = array_values(array_filter($this->model->rows(UniversityFacultyModel::APPRAISALS, ['staff_id' => (int) $p['staff_id'], 'status' => 'approved'], 'academic_year DESC'),
            static fn ($a) => $a['period_to'] >= $out['period_from'] && $a['period_from'] <= $out['period_to']));
        if ($rule['grade_rule'] === 'satisfactory_all') {
            $need = (int) floor((float) $years);
            $okCount = count(array_filter($appraisals, static fn ($a) => in_array($a['grade'], ['Good', 'Satisfactory'], true)));
            $bad = count(array_filter($appraisals, static fn ($a) => $a['grade'] === 'Not satisfactory'));
            $cond('grades', $okCount >= $need && $bad === 0, 'Good or Satisfactory in every year of the assessment period: ' . $okCount . ' of ' . $need . ' approved appraisals' . ($bad > 0 ? ', ' . $bad . ' not satisfactory' : '') . '.');
        } elseif ($rule['grade_rule'] === 'good_2_of_3') {
            $last3 = array_slice($appraisals, 0, 3);
            $good = count(array_filter($last3, static fn ($a) => $a['grade'] === 'Good'));
            $cond('grades', $good >= 2, 'Good in at least two of the last three years: ' . $good . ' of ' . count($last3) . ' approved appraisals.');
        }
        $score = $this->researchScore($branchId, (int) $p['staff_id'], $out['period_from'], $out['period_to']);
        $out['research_score'] = self::hundredths($score['total']);
        if ($rule['min_research_score'] !== null) {
            $cond('research_score', $score['total'] >= self::scaled((string) $rule['min_research_score'], 2), 'Research score ' . $out['research_score'] . ' of ' . $rule['min_research_score'] . ' (verified outputs in the assessment period).');
        }
        if ($rule['min_publications'] !== null) {
            $n = count($this->model->outputs($branchId, ['staff_id' => (int) $p['staff_id'], 'status' => 'verified', 'output_kind' => 'journal_paper']));
            $cond('publications', $n >= (int) $rule['min_publications'], $n . ' of ' . $rule['min_publications'] . ' verified journal papers.');
        }
        if ($rule['min_phd_guided'] !== null) {
            $n = count($this->model->outputs($branchId, ['staff_id' => (int) $p['staff_id'], 'status' => 'verified', 'output_kind' => 'phd_guided']));
            $cond('phd_guided', $n >= (int) $rule['min_phd_guided'], $n . ' of ' . $rule['min_phd_guided'] . ' PhDs guided (verified).');
        }
        $training = $this->model->trainingCounts((int) $p['staff_id']);
        foreach ((array) json_decode((string) $rule['courses_rule'], true) as $n => $c) {
            $have = array_sum(array_map(static fn ($k) => $training[$k] ?? 0, $c['kinds']));
            $cond('courses_' . ($n + 1), $have >= (int) $c['count'], $have . ' of ' . $c['count'] . ' courses of kind ' . implode(' / ', $c['kinds']) . ' (service book training entries).');
        }
        $s = $this->facSettings($branchId);
        $last = $this->model->rows(UniversityFacultyModel::CAS_APPLICATIONS, ['staff_id' => (int) $p['staff_id'], 'status' => 'not_recommended'], 'committee_date DESC')[0] ?? null;
        if ($last !== null && $last['committee_date'] !== null) {
            $again = self::addMonths($last['committee_date'], (int) $s['cas_reapply_months']);
            $cond('reapply_gap', $again <= $today, 'Not recommended on ' . $last['committee_date'] . '; can apply again from ' . $again . '.');
        }
        $others = array_filter($out['conditions'], static fn ($c) => $c['code'] !== 'service');
        $othersMet = !in_array(false, array_column($others, 'met'), true);
        $out['eligible'] = $othersMet && $eligibility <= $today;
        $out['can_apply'] = $othersMet && $eligibility <= self::addMonths($today, 3);

        return $out;
    }

    private function assertCanApply(array $c, int $exceptId = 0): void
    {
        if (!$c['can_apply']) {
            $missing = array_map(static fn ($x) => ['field' => $x['code'], 'message' => $x['detail'], 'code' => 'NOT_ELIGIBLE'], array_values(array_filter($c['conditions'], static fn ($x) => !$x['met'])));
            if ($c['eligibility_date'] !== null && $c['eligibility_date'] > self::addMonths(($this->today)(), 3)) {
                $missing[] = ['field' => 'eligibility_date', 'message' => 'You can apply from 3 months before the eligibility date (' . $c['eligibility_date'] . ').', 'code' => 'NOT_ELIGIBLE'];
            }
            throw new UniversityException(409, 'The CAS conditions are not met.', 'NOT_ELIGIBLE', $missing);
        }
    }

    /** Pay $steps cells up in the present level (3% rounded to 100 per step beyond the last cell). */
    private function stepUp(int $cellId, int $basic, int $steps): int
    {
        $c = $this->nextCell($cellId, $steps);
        if ($c !== null) {
            return self::dbPaise($c['amount']);
        }
        for ($i = 0; $i < $steps; $i++) {
            $basic = (int) (round($basic * 1.03 / 10000) * 10000);
        }

        return $basic;
    }

    private function lastCell(int $levelId): array
    {
        $cells = $this->model->cellsOf([$levelId])[$levelId] ?? [];
        if ($cells === []) {
            throw UniversityException::conflict('The new pay level has no cells.', 'LEVEL_EMPTY');
        }

        return end($cells);
    }

    private function requireApplication(array $actor, int $id): array
    {
        $a = $this->model->row(UniversityFacultyModel::CAS_APPLICATIONS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($a === null) {
            throw UniversityException::notFound('CAS application not found.');
        }
        $this->requireProfile($actor, (int) $a['staff_id']);

        return $a;
    }

    private function joined(array $actor, array $a): array
    {
        foreach ($this->model->casApplications($actor['branch_id'], ['staff_id' => (int) $a['staff_id']]) as $r) {
            if ((int) $r['id'] === (int) $a['id']) {
                return $r;
            }
        }

        return $a;
    }

    private function presentRule(array $r): array
    {
        return ['id' => (int) $r['id'], 'code' => $r['code'], 'name' => $r['name'], 'from_level_id' => (int) $r['from_level_id'], 'to_level_id' => (int) $r['to_level_id'],
            'to_designation_id' => $r['to_designation_id'] === null ? null : (int) $r['to_designation_id'], 'from_stage' => (int) $r['from_stage'], 'to_stage' => (int) $r['to_stage'],
            'min_years_phd' => $r['min_years_phd'], 'min_years_mphil' => $r['min_years_mphil'], 'min_years_other' => $r['min_years_other'], 'phd_required' => (int) $r['phd_required'] === 1,
            'min_research_score' => $r['min_research_score'], 'min_publications' => $r['min_publications'] === null ? null : (int) $r['min_publications'],
            'min_phd_guided' => $r['min_phd_guided'] === null ? null : (int) $r['min_phd_guided'], 'grade_rule' => $r['grade_rule'],
            'courses_rule' => $r['courses_rule'] === null ? [] : json_decode((string) $r['courses_rule'], true), 'status' => $r['status']];
    }

    private function presentApplication(array $a, bool $detail): array
    {
        $out = ['id' => (int) $a['id'], 'staff_id' => (int) $a['staff_id'], 'name' => isset($a['name']) ? self::personName($a) : null, 'employee_id' => $a['employee_id'] ?? null,
            'rule_id' => (int) $a['rule_id'], 'rule_code' => $a['rule_code'] ?? null, 'rule_name' => $a['rule_name'] ?? null, 'eligibility_date' => $a['eligibility_date'], 'applied_on' => $a['applied_on'],
            'period_from' => $a['period_from'], 'period_to' => $a['period_to'], 'research_score' => $a['research_score'], 'status' => $a['status'], 'scrutiny_remarks' => $a['scrutiny_remarks'],
            'committee_date' => $a['committee_date'], 'recommendation' => $a['recommendation'], 'committee_remarks' => $a['committee_remarks'], 'effective_date' => $a['effective_date'],
            'fixation_option' => $a['fixation_option'], 'workflow_instance_id' => $a['workflow_instance_id'] === null ? null : (int) $a['workflow_instance_id'], 'created_at' => $a['created_at']];
        if ($detail) {
            $out['eligibility'] = json_decode((string) $a['eligibility'], true);
            $out['panel'] = array_map(static fn ($m) => ['id' => (int) $m['id'], 'staff_id' => $m['staff_id'] === null ? null : (int) $m['staff_id'], 'external_name' => $m['external_name'],
                'designation_text' => $m['designation_text'], 'panel_role' => $m['panel_role']], $this->model->rows(UniversityFacultyModel::CAS_PANEL, ['application_id' => (int) $a['id']], 'id ASC'));
            $out['pay_changes'] = array_map(static fn ($c) => ['id' => (int) $c['id'], 'change_kind' => $c['change_kind'], 'effective_date' => $c['effective_date'], 'from_basic' => $c['from_basic'],
                'to_basic' => $c['to_basic'], 'status' => $c['status']], $this->model->rows(UniversityFacultyModel::PAY_CHANGES, ['cas_application_id' => (int) $a['id']], 'effective_date ASC, id ASC'));
        }

        return $out;
    }
}
