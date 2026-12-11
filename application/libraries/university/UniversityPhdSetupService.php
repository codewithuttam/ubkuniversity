<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPhdSupport.php';

/**
 * U8 setup: settings and going live, the setup check, options, recognised
 * supervisors with quota (U8-Q4) and the supervisor-wise vacancies (U8-Q2),
 * departmental research committees (U8-Q5), fellowship schemes and rates
 * (U8-Q10) and the confidential examiner register (U8-Q9).
 */
class UniversityPhdSetupService
{
    use UniversityFacultySupport;
    use UniversityResearchSupport;
    use UniversityPhdSupport;

    public const STAGES = ['coursework', 'proposal', 'research', 'pre_submission', 'submitted', 'under_evaluation', 'viva', 'awarded', 'withdrawn', 'cancelled'];
    public const ROUTES = ['net_jrf', 'entrance', 'other'];
    public const MODES = ['full_time', 'part_time'];
    public const DOC_TYPES = ['uni_phd_supervision', 'uni_phd_proposal', 'uni_phd_request', 'uni_phd_panel', 'uni_phd_award', 'uni_phd_contingency', 'uni_phd_examiner_pay'];
    /** Posting rules (source module => event => roles) the finance office sets for U8 (U8-Q10, Q11). */
    public const POSTING_RULES = [
        'uni_phd_contingency' => ['posted' => ['contingency_expense', 'bank']],
        'uni_phd_examiner_pay' => ['posted' => ['examiner_honorarium', 'examiner_travel', 'tds_payable', 'bank']],
    ];

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private $today;
    private $now;
    private ?string $phdRoot = null;
    private $workflow = null;
    private $pdf;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null, $pdf = null)
    {
        $this->pdf = $pdf;
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityPhd';
    }

    // ------------------------------------------------------------ settings

    private const INT_SETTINGS = [['quota_professor', 1, 30, 'Professor quota'], ['quota_associate', 1, 30, 'Associate Professor quota'], ['quota_assistant', 1, 30, 'Assistant Professor quota'],
        ['min_years', 1, 10, 'Minimum years'], ['max_years', 1, 15, 'Maximum years'], ['extension_years', 0, 5, 'Extension years'], ['extra_years', 0, 5, 'Extra years (women / PwD)'],
        ['leave_days_max', 0, 730, 'Leave days'], ['coursework_semesters', 1, 6, 'Coursework semesters'], ['progress_months', 1, 12, 'Progress interval (months)'],
        ['rac_min_others', 0, 6, 'RAC members besides supervisors'], ['plagiarism_valid_months', 1, 36, 'Plagiarism check validity (months)'], ['panel_min_suggested', 1, 20, 'Panel names'],
        ['examiners_min', 1, 5, 'Examiners'], ['report_days', 7, 365, 'Report days'], ['co_supervisor_age', 60, 80, 'Co-supervisor age'], ['shodhganga_days', 1, 365, 'Shodhganga days']];
    private const PCT_SETTINGS = [['coursework_min_pct', 'Coursework pass %'], ['plagiarism_max_pct', 'Plagiarism level-0 limit %'], ['tds_pct', 'TDS %']];
    private const MONEY_SETTINGS = [['thesis_fee', 'Thesis fee'], ['honorarium_thesis', 'Thesis evaluation honorarium'], ['honorarium_viva', 'Viva honorarium'], ['tds_threshold', 'TDS threshold']];
    private const PREFIXES = ['scholar_prefix', 'notification_prefix', 'certificate_prefix', 'continuation_prefix', 'claim_prefix', 'pay_prefix'];

    public function settings(array $actor): array
    {
        $this->assertPhdReady($actor);
        $s = $this->phdSettings($actor['branch_id']);
        $out = ['is_live' => (int) $s['is_live'] === 1];
        foreach (self::INT_SETTINGS as [$k]) {
            $out[$k] = (int) $s[$k];
        }
        foreach (self::PCT_SETTINGS as [$k]) {
            $out[$k] = $s[$k];
        }
        foreach (self::MONEY_SETTINGS as [$k]) {
            $out[$k] = $s[$k];
        }
        foreach (self::PREFIXES as $k) {
            $out[$k] = $s[$k];
        }

        return $out + ['coursework_min_cgpa' => $s['coursework_min_cgpa'], 'foreign_examiner_required' => (int) $s['foreign_examiner_required'] === 1,
            'thesis_feetype_id' => self::intOrNull($s['thesis_feetype_id']), 'continuation_interval' => $s['continuation_interval'],
            'live_by' => self::intOrNull($s['live_by']), 'live_at' => $s['live_at']];
    }

    /** PhD cell. Any of the settings fields; is_live true needs a ready setup check; U8 cannot be switched off once scholars are kept. */
    public function saveSettings(array $actor, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $b = $actor['branch_id'];
        $old = $this->phdSettings($b);
        $errors = [];
        $row = [];
        foreach (self::INT_SETTINGS as [$k, $min, $max, $label]) {
            if (array_key_exists($k, $input)) {
                $row[$k] = $this->intIn($input[$k], $min, $max, $k, $errors, $label);
            }
        }
        foreach (self::PCT_SETTINGS as [$k, $label]) {
            if (array_key_exists($k, $input)) {
                $row[$k] = $this->decimal($input[$k], 2, '100', $k, $errors, true, $label);
            }
        }
        foreach (self::MONEY_SETTINGS as [$k, $label]) {
            if (array_key_exists($k, $input)) {
                $p = $this->amountIn($input[$k], $k, $errors, true, $label, true);
                $row[$k] = $p === null ? null : self::rupees($p);
            }
        }
        if (array_key_exists('coursework_min_cgpa', $input)) {
            $row['coursework_min_cgpa'] = $this->decimal($input['coursework_min_cgpa'], 2, '10', 'coursework_min_cgpa', $errors, true, 'Coursework CGPA');
        }
        if (array_key_exists('foreign_examiner_required', $input)) {
            $row['foreign_examiner_required'] = self::flag($input['foreign_examiner_required']);
        }
        if (array_key_exists('continuation_interval', $input)) {
            $row['continuation_interval'] = $this->choice($input['continuation_interval'], ['monthly', 'quarterly'], 'continuation_interval', $errors, null, 'Continuation interval');
        }
        if (array_key_exists('thesis_feetype_id', $input)) {
            $fid = ($input['thesis_feetype_id'] ?? null) === null || $input['thesis_feetype_id'] === '' ? null : self::id($input['thesis_feetype_id']);
            if ($fid !== null && $this->model->db->where('id', $fid)->where('fk_branchID', $b)->count_all_results('feetype') === 0) {
                $errors['thesis_feetype_id'] = 'Choose a fee type of this institution.';
            }
            $row['thesis_feetype_id'] = $fid;
        }
        foreach (self::PREFIXES as $k) {
            if (array_key_exists($k, $input)) {
                $v = $this->text($input[$k], 10, $k, $errors, true, 'Prefix');
                if ($v !== null && !preg_match('/^[A-Z][A-Z0-9-]{0,9}$/', $v)) {
                    $errors[$k] = 'Prefix: capital letters, digits and -, starting with a letter.';
                }
                $row[$k] = $v;
            }
        }
        $merged = $row + $old;
        if (!isset($errors['max_years']) && (int) $merged['max_years'] < (int) $merged['min_years']) {
            $errors['max_years'] = 'Maximum years cannot be less than minimum years.';
        }
        if (!isset($errors['panel_min_suggested']) && (int) $merged['panel_min_suggested'] < (int) $merged['examiners_min']) {
            $errors['panel_min_suggested'] = 'The panel must have at least as many names as examiners appointed.';
        }
        if ($merged['thesis_fee'] !== null && self::dbPaise($merged['thesis_fee']) > 0 && $merged['thesis_feetype_id'] === null && !isset($errors['thesis_fee'])) {
            $errors['thesis_feetype_id'] = 'Choose the fee type of the thesis fee (U7 demand line).';
        }
        $live = array_key_exists('is_live', $input) ? self::flag($input['is_live']) : null;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($live === 1 && (int) $old['is_live'] === 0) {
            $check = $this->setupCheck($actor);
            if (!$check['ready']) {
                throw UniversityException::conflict('The setup check is not complete: ' . implode(' ', array_column(array_filter($check['items'], static fn ($i) => $i['required'] && !$i['ok']), 'message')), 'SETUP_INCOMPLETE');
            }
            $row += ['is_live' => 1, 'live_by' => (int) $actor['id'], 'live_at' => ($this->now)()];
        } elseif ($live === 0 && (int) $old['is_live'] === 1) {
            if ($this->model->count(UniversityPhdModel::SCHOLARS, ['fk_branchID' => $b]) > 0) {
                throw UniversityException::conflict('U8 keeps scholars already; it cannot be switched off.', 'PHD_IN_USE');
            }
            $row['is_live'] = 0;
        }
        $limitsChanged = array_intersect_key($row, ['min_years' => 1, 'max_years' => 1, 'extra_years' => 1]) !== [];
        $this->model->transaction(function () use ($actor, $b, $row, $limitsChanged) {
            $this->model->lockPhdSettings($b);
            if ($row !== []) {
                $this->model->update(UniversityPhdModel::PHD_SETTINGS, ['fk_branchID' => $b], $row + ['updated_by' => (int) $actor['id']]);
            }
            if ($limitsChanged) {
                foreach ($this->model->db->select('id')->where('fk_branchID', $b)->where_not_in('stage', ['awarded', 'withdrawn', 'cancelled'])->get(UniversityPhdModel::SCHOLARS)->result_array() as $r) {
                    $this->refreshLimits((int) $r['id']);
                }
            }
        });
        $this->log($actor, 'UPDATE', 0, array_intersect_key($old, $row), $row, 'PhD settings saved');

        return $this->settings($actor);
    }

    public function setupCheck(array $actor): array
    {
        $this->assertPhdReady($actor);
        $b = $actor['branch_id'];
        $items = [];
        $add = static function (string $code, bool $ok, bool $required, string $message) use (&$items): void {
            $items[] = ['code' => $code, 'ok' => $ok, 'required' => $required, 'message' => $message];
        };
        $add('org_units', $this->model->rootUnitId($b) !== null, true, 'Create the university org unit (approvals are routed by unit).');
        $programmes = $this->model->db->where('fk_branchID', $b)->where('level', 'phd')->where('status', 'active')->count_all_results('uni_programmes');
        $add('programmes', $programmes > 0, true, 'Create and approve the PhD programme(s) in U2 (level phd), with the coursework semester(s) in the scheme.');
        $add('supervisors', $this->model->count(UniversityPhdModel::SUPERVISORS, ['fk_branchID' => $b, 'status' => 'active']) > 0, true, 'Record the recognised supervisors (phd-supervisors).');
        $add('drcs', $this->model->count(UniversityPhdModel::DRCS, ['fk_branchID' => $b, 'status' => 'active']) > 0, true, 'Constitute the Departmental Research Committees (phd-drcs).');
        $add('phd_cell', $this->model->positionHolders($b, 'phd_cell') > 0, false, 'Assign the PhD Section (M3 position phd_cell).');
        $add('phd_coordinator', $this->model->positionHolders($b, 'phd_coordinator') > 0, false, 'Assign the department PhD coordinators (M3 position phd_coordinator), or name DRC conveners.');
        $s = $this->phdSettings($b);
        $add('thesis_fee', self::dbPaise($s['thesis_fee']) === 0 || $s['thesis_feetype_id'] !== null, true, 'The thesis fee needs its U7 fee type (thesis_feetype_id).');
        $add('examiners', $this->model->count(UniversityPhdModel::EXAMINERS, ['fk_branchID' => $b]) > 0, false, 'Build the examiner register (phd-examiners) before the first thesis.');
        $add('schemes', $this->model->count(UniversityPhdModel::SCHEMES, ['fk_branchID' => $b]) > 0, false, 'Add the fellowship schemes (phd-fellowship-schemes).');
        $add('m13_live', (new UniversityResearchControl($this->model))->isLive($b), false, 'University-paid fellowships run through M13 engagements: switch M13 on first.');
        $chains = $this->model->chainsFor($b, self::DOC_TYPES);
        foreach (self::DOC_TYPES as $t) {
            $add('chain_' . $t, isset($chains[$t]), false, 'Approval chain ' . $t . (isset($chains[$t]) ? ' is active.' : ' is missing.'));
        }
        foreach (self::POSTING_RULES as $module => $events) {
            $add('rules_' . $module, $this->model->postingRuleCount($b, $module) > 0, false, 'M5 posting rules for ' . $module . ': '
                . implode('; ', array_map(static fn ($e, $roles) => $e . ' (' . implode(', ', $roles) . ')', array_keys($events), $events)) . '.');
        }

        return ['ready' => array_filter($items, static fn ($i) => $i['required'] && !$i['ok']) === [], 'is_live' => $this->isPhdLive($b), 'items' => $items];
    }

    public function options(array $actor): array
    {
        $this->assertPhdReady($actor);
        $b = $actor['branch_id'];

        return ['stages' => self::STAGES, 'routes' => self::ROUTES, 'modes' => self::MODES, 'extra_basis' => ['none', 'woman', 'pwd'],
            'request_kinds' => UniversityPhdProgressSupportLists::REQUEST_KINDS, 'progress_ratings' => ['satisfactory', 'not_satisfactory'],
            'progress_recommendations' => ['continue', 'upgrade_fellowship', 'warning', 'cancellation'], 'examiner_recommendations' => ['accept', 'minor_changes', 'revise_resubmit', 'reject'],
            'meeting_subjects' => ['supervisor_recognition', 'supervisor_allocation', 'proposal', 'progress', 'request', 'pre_submission', 'coursework_exemption', 'cancellation', 'other'],
            'document_types' => self::DOC_TYPES, 'posting_rules' => self::POSTING_RULES, 'payers' => ['agency_direct', 'university'],
            'programmes' => array_map(static fn ($p) => ['id' => (int) $p['id'], 'code' => $p['code'], 'name' => $p['name'], 'org_unit_id' => self::intOrNull($p['org_unit_id'])],
                $this->model->db->select('id, code, name, org_unit_id')->where('fk_branchID', $b)->where('level', 'phd')->where('status', 'active')->order_by('code', 'ASC')->get('uni_programmes')->result_array()),
            'schemes' => array_map(static fn ($x) => ['id' => (int) $x['id'], 'code' => $x['code'], 'name' => $x['name'], 'payer' => $x['payer']],
                $this->model->rows(UniversityPhdModel::SCHEMES, ['fk_branchID' => $b, 'status' => 'active'], 'code ASC'))];
    }

    // ------------------------------------------------------------ supervisors (U8-Q4)

    /** Filters: status, kind, org_unit_id, q. Everyone in U8 reads the register (vacancy notice is public anyway). */
    public function supervisors(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $f = [];
        foreach (['status' => ['active', 'inactive'], 'kind' => ['staff', 'external']] as $k => $allowed) {
            if (in_array($filters[$k] ?? null, $allowed, true)) {
                $f[$k] = $filters[$k];
            }
        }
        if (($v = self::id($filters['org_unit_id'] ?? null)) !== null) {
            $f['org_unit_id'] = $v;
        }
        if (is_string($filters['q'] ?? null) && trim($filters['q']) !== '') {
            $f['q'] = mb_substr(trim($filters['q']), 0, 60);
        }
        $rows = $this->model->supervisors($actor['branch_id'], $f);
        $areas = $this->model->areasOf(array_map(static fn ($r) => (int) $r['id'], $rows));
        $settings = $this->phdSettings($actor['branch_id']);

        return array_map(fn ($r) => $this->presentSupervisor($r, $areas[(int) $r['id']] ?? [], $settings, false), $rows);
    }

    public function supervisor(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $r = $this->requireSupervisor($actor, $id);

        return $this->presentSupervisor($r, $this->model->areasOf([$id])[$id] ?? [], $this->phdSettings($actor['branch_id']), true);
    }

    /**
     * {kind: staff | external, staff_id? | name + institution + email?, designation?, org_unit_id?, recognised_on, recognition_ref?, areas?: [..],
     *  rank_override?, quota_override?, override_reason?} PhD cell.
     */
    public function createSupervisor(array $actor, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        [$row, $areas] = $this->validateSupervisor($actor, $input, null);
        $id = $this->model->transaction(function () use ($actor, $row, $areas) {
            $this->model->lockPhdSettings($actor['branch_id']);
            if ($row['staff_id'] !== null && $this->model->row(UniversityPhdModel::SUPERVISORS, ['fk_branchID' => $actor['branch_id'], 'staff_id' => $row['staff_id']]) !== null) {
                throw UniversityException::conflict('This staff member is already in the supervisor register.', 'ALREADY_SUPERVISOR');
            }
            $id = $this->model->insert(UniversityPhdModel::SUPERVISORS, $row + ['fk_branchID' => $actor['branch_id'], 'created_by' => (int) $actor['id']]);
            $this->model->replaceAreas($id, $areas);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['areas' => $areas], 'PhD supervisor recognised');

        return $this->supervisor($actor, $id);
    }

    public function updateSupervisor(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $old = $this->requireSupervisor($actor, $id);
        [$row, $areas] = $this->validateSupervisor($actor, $input + $old + ['areas' => $this->model->areasOf([$id])[$id] ?? []], $old);
        unset($row['kind'], $row['staff_id']);
        $this->model->transaction(function () use ($actor, $id, $row, $areas) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $this->model->update(UniversityPhdModel::SUPERVISORS, ['id' => $id], $row);
            $this->model->replaceAreas($id, $areas);
        });
        $this->log($actor, 'UPDATE', $id, array_intersect_key($old, $row), $row + ['areas' => $areas], 'PhD supervisor changed');

        return $this->supervisor($actor, $id);
    }

    /** {active: false, reason} or {active: true}. A supervisor with live scholars can be made inactive (no new allocations); their scholars stay. */
    public function setSupervisorStatus(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $old = $this->requireSupervisor($actor, $id);
        $errors = [];
        $active = self::flag($input['active'] ?? 0) === 1;
        $reason = $active ? null : $this->text($input['reason'] ?? null, 300, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->update(UniversityPhdModel::SUPERVISORS, ['id' => $id], ['status' => $active ? 'active' : 'inactive', 'inactive_reason' => $reason]);
        $this->log($actor, 'UPDATE', $id, ['status' => $old['status']], ['status' => $active ? 'active' : 'inactive', 'reason' => $reason], 'PhD supervisor status');

        return $this->supervisor($actor, $id);
    }

    private function validateSupervisor(array $actor, array $input, ?array $old): array
    {
        $b = $actor['branch_id'];
        $errors = [];
        $kind = $old['kind'] ?? $this->choice($input['kind'] ?? 'staff', ['staff', 'external'], 'kind', $errors, null, 'Kind');
        $row = ['kind' => $kind, 'staff_id' => null, 'name' => null,
            'designation' => $this->text($input['designation'] ?? null, 100, 'designation', $errors, false, 'Designation'),
            'institution' => $this->text($input['institution'] ?? null, 200, 'institution', $errors, false, 'Institution'),
            'email' => $this->text($input['email'] ?? null, 150, 'email', $errors, false, 'Email'),
            'org_unit_id' => null,
            'recognised_on' => $this->date($input['recognised_on'] ?? null, 'recognised_on', $errors, true, 'Recognised on'),
            'recognition_ref' => $this->text($input['recognition_ref'] ?? null, 100, 'recognition_ref', $errors, false, 'Recognition reference'),
            'rank_override' => ($input['rank_override'] ?? null) === null || $input['rank_override'] === '' ? null
                : $this->choice($input['rank_override'], ['professor', 'associate', 'assistant'], 'rank_override', $errors, null, 'Rank'),
            'quota_override' => ($input['quota_override'] ?? null) === null || $input['quota_override'] === '' ? null
                : $this->intIn($input['quota_override'], 0, 30, 'quota_override', $errors, 'Quota'),
            'override_reason' => $this->text($input['override_reason'] ?? null, 300, 'override_reason', $errors, false, 'Reason')];
        if ($row['email'] !== null && !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email is not valid.';
        }
        if ($kind === 'staff') {
            $sid = $old !== null ? (int) $old['staff_id'] : self::id($input['staff_id'] ?? null);
            $staff = $sid === null ? null : $this->model->staffRow($b, $sid);
            if ($staff === null) {
                $errors['staff_id'] = 'Choose a staff member.';
            } else {
                $row['staff_id'] = $sid;
            }
        } elseif ($kind === 'external') {
            $row['name'] = $this->text($input['name'] ?? null, 150, 'name', $errors, true, 'Name');
            if ($row['institution'] === null) {
                $errors['institution'] = 'Institution is required for an external co-supervisor.';
            }
        }
        $unitId = ($input['org_unit_id'] ?? null) === null || $input['org_unit_id'] === '' ? ($kind === 'staff' && isset($staff) && $staff !== null ? self::intOrNull($staff['org_unit_id']) : null)
            : self::id($input['org_unit_id']);
        if ($unitId !== null && $this->model->orgUnit($b, $unitId) === null) {
            $errors['org_unit_id'] = 'Choose an org unit.';
        }
        if ($kind === 'staff' && $unitId === null && !isset($errors['staff_id'])) {
            $errors['org_unit_id'] = 'Choose the supervisor\'s department (no U11a profile unit found).';
        }
        $row['org_unit_id'] = $unitId;
        if (($row['rank_override'] !== null || $row['quota_override'] !== null) && $row['override_reason'] === null) {
            $errors['override_reason'] = 'Give the reason for the rank or quota override.';
        }
        $areas = [];
        foreach (is_array($input['areas'] ?? null) ? array_values($input['areas']) : [] as $n => $a) {
            $t = $this->text($a, 200, "areas.$n", $errors, true, 'Area');
            if ($t !== null) {
                $areas[mb_strtolower($t)] = $t;
            }
        }
        if (count($areas) > 20) {
            $errors['areas'] = 'At most 20 research areas.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$row, array_values($areas)];
    }

    private function requireSupervisor(array $actor, int $id): array
    {
        $r = $this->model->supervisor($actor['branch_id'], $id);
        if ($r === null) {
            throw UniversityException::notFound('Supervisor not found.');
        }

        return $r;
    }

    private function presentSupervisor(array $r, array $areas, array $settings, bool $detail): array
    {
        $quota = $this->quotaOf($settings, $r);
        $out = ['id' => (int) $r['id'], 'kind' => $r['kind'], 'staff_id' => self::intOrNull($r['staff_id']), 'name' => $r['display_name'], 'designation' => $r['designation'],
            'institution' => $r['institution'], 'email' => $r['email'], 'org_unit_id' => self::intOrNull($r['org_unit_id']), 'unit_name' => $r['unit_name'],
            'recognised_on' => $r['recognised_on'], 'recognition_ref' => $r['recognition_ref'], 'rank' => self::rankOf($r), 'rank_override' => $r['rank_override'],
            'academic_stage' => self::intOrNull($r['academic_stage']), 'quota' => $quota, 'quota_override' => self::intOrNull($r['quota_override']), 'override_reason' => $r['override_reason'],
            'main_load' => (int) $r['main_load'], 'co_load' => (int) $r['co_load'], 'vacancies' => $quota === null || $r['kind'] !== 'staff' || $r['status'] !== 'active' ? 0 : max(0, $quota - (int) $r['main_load']),
            'retirement_date' => $r['retirement_date'], 'status' => $r['status'], 'inactive_reason' => $r['inactive_reason'], 'areas' => $areas];
        if ($detail) {
            $out['ugc_conditions'] = $r['kind'] === 'staff' ? ['has_phd' => $r['highest_qualification'] === 'phd' || $r['phd_awarded_on'] !== null,
                'verified_journal_papers' => $this->model->verifiedPaperCount((int) $r['staff_id']), 'papers_needed' => self::rankOf($r) === 'professor' ? 5 : 3,
                'regular' => $r['profile_status'] === 'active'] : null;
            $out['scholars'] = array_map(static fn ($v) => ['supervision_id' => (int) $v['id'], 'scholar_id' => (int) $v['scholar_id'], 'scholar_no' => $v['scholar_no'], 'role' => $v['role'],
                'status' => $v['status'], 'from_date' => $v['from_date']], $this->model->supervisionList((int) $r['fk_branchID'], ['supervisor_id' => (int) $r['id']]));
        }

        return $out;
    }

    /** Supervisor-wise vacancies (quota - main load) by department and research area, for the admission notice (U8-Q2). */
    public function vacancies(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $settings = $this->phdSettings($actor['branch_id']);
        $f = ['status' => 'active', 'kind' => 'staff'];
        if (($v = self::id($filters['org_unit_id'] ?? null)) !== null) {
            $f['org_unit_id'] = $v;
        }
        $rows = $this->model->supervisors($actor['branch_id'], $f);
        $areas = $this->model->areasOf(array_map(static fn ($r) => (int) $r['id'], $rows));
        $units = [];
        $total = 0;
        foreach ($rows as $r) {
            $p = $this->presentSupervisor($r, $areas[(int) $r['id']] ?? [], $settings, false);
            $key = (int) $r['org_unit_id'];
            $units[$key] ??= ['org_unit_id' => $key, 'unit_name' => $r['unit_name'], 'vacancies' => 0, 'supervisors' => []];
            $units[$key]['supervisors'][] = ['supervisor_id' => $p['id'], 'name' => $p['name'], 'rank' => $p['rank'], 'quota' => $p['quota'], 'main_load' => $p['main_load'],
                'vacancies' => $p['vacancies'], 'areas' => $p['areas']];
            $units[$key]['vacancies'] += $p['vacancies'];
            $total += $p['vacancies'];
        }

        return ['as_of' => ($this->today)(), 'total_vacancies' => $total, 'departments' => array_values($units)];
    }

    public function vacanciesPdf(array $actor, array $filters, string $universityName): array
    {
        $v = $this->vacancies($actor, $filters);
        $html = '<h2>' . self::h($universityName) . '</h2><h3>PhD admission: supervisor-wise vacancies as on ' . self::h($v['as_of']) . '</h3>';
        foreach ($v['departments'] as $d) {
            $html .= '<h4>' . self::h($d['unit_name']) . ' (' . $d['vacancies'] . ')</h4><table><tr><th>Supervisor</th><th>Rank</th><th>Research areas</th><th class="r">Vacancies</th></tr>';
            foreach ($d['supervisors'] as $s) {
                $html .= '<tr><td>' . self::h($s['name']) . '</td><td>' . self::h(ucfirst((string) $s['rank'])) . '</td><td>' . self::h(implode(', ', $s['areas'])) . '</td><td class="r">' . $s['vacancies'] . '</td></tr>';
            }
            $html .= '</table>';
        }

        return $this->pdfOf('phd-vacancies-' . $v['as_of'], $html . '<p>Total vacancies: ' . $v['total_vacancies'] . '</p>');
    }

    // ------------------------------------------------------------ DRCs (U8-Q5)

    public function drcs(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $f = [];
        if (in_array($filters['status'] ?? null, ['active', 'dissolved'], true)) {
            $f['status'] = $filters['status'];
        }
        if (($v = self::id($filters['org_unit_id'] ?? null)) !== null) {
            $f['org_unit_id'] = $v;
        }

        return array_map(fn ($d) => $this->presentDrc($d, false), $this->model->drcs($actor['branch_id'], $f));
    }

    public function drc(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);

        return $this->presentDrc($this->requireDrc($actor, $id), true);
    }

    /** {org_unit_id, constituted_on, ref_no?, valid_until?, members: [{role: convener|member|external, staff_id? | external_name + external_institution?}]} PhD cell. */
    public function createDrc(array $actor, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $unitId = self::id($input['org_unit_id'] ?? null);
        if ($unitId === null || $this->model->orgUnit($b, $unitId) === null) {
            $errors['org_unit_id'] = 'Choose the department.';
        }
        $row = ['constituted_on' => $this->date($input['constituted_on'] ?? null, 'constituted_on', $errors, true, 'Constituted on'),
            'ref_no' => $this->text($input['ref_no'] ?? null, 100, 'ref_no', $errors, false, 'Reference'),
            'valid_until' => $this->date($input['valid_until'] ?? null, 'valid_until', $errors, false, 'Valid until')];
        if ($row['valid_until'] !== null && $row['constituted_on'] !== null && $row['valid_until'] < $row['constituted_on']) {
            $errors['valid_until'] = 'Valid until must be after the constitution date.';
        }
        $members = $this->drcMemberInputs($b, $input['members'] ?? null, $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $unitId, $row, $members) {
            $this->model->lockPhdSettings($b);
            if ($this->model->row(UniversityPhdModel::DRCS, ['fk_branchID' => $b, 'org_unit_id' => $unitId, 'status' => 'active']) !== null) {
                throw UniversityException::conflict('The department has an active DRC; dissolve it first or change its members.', 'DRC_EXISTS');
            }
            $id = $this->model->insert(UniversityPhdModel::DRCS, $row + ['fk_branchID' => $b, 'org_unit_id' => $unitId, 'created_by' => (int) $actor['id']]);
            foreach ($members as $m) {
                $this->model->insert(UniversityPhdModel::DRC_MEMBERS, $m + ['drc_id' => $id, 'from_date' => $row['constituted_on']]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['org_unit_id' => $unitId, 'members' => count($members)], 'DRC constituted');

        return $this->drc($actor, $id);
    }

    /** {members: [...], from_date?, ref_no?, valid_until?} PhD cell: members not in the new list end the day before from_date; new ones start on it. */
    public function updateDrc(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $d = $this->requireDrc($actor, $id);
        if ($d['status'] !== 'active') {
            throw UniversityException::conflict('A dissolved DRC cannot be changed.', 'INVALID_STATUS');
        }
        $errors = [];
        $from = $this->date($input['from_date'] ?? ($this->today)(), 'from_date', $errors, true, 'From date');
        $head = [];
        if (array_key_exists('ref_no', $input)) {
            $head['ref_no'] = $this->text($input['ref_no'], 100, 'ref_no', $errors, false, 'Reference');
        }
        if (array_key_exists('valid_until', $input)) {
            $head['valid_until'] = $this->date($input['valid_until'], 'valid_until', $errors, false, 'Valid until');
        }
        $members = array_key_exists('members', $input) ? $this->drcMemberInputs($actor['branch_id'], $input['members'], $errors) : null;
        if ($from !== null && $from < $d['constituted_on']) {
            $errors['from_date'] = 'From date cannot be before the DRC was constituted.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $today = ($this->today)();
        $this->model->transaction(function () use ($actor, $id, $head, $members, $from, $today) {
            $this->model->lockPhdSettings($actor['branch_id']);
            if ($head !== []) {
                $this->model->update(UniversityPhdModel::DRCS, ['id' => $id], $head);
            }
            if ($members === null) {
                return;
            }
            $key = static fn (array $m) => $m['role'] . '|' . ($m['staff_id'] ?? '') . '|' . mb_strtolower((string) ($m['external_name'] ?? ''));
            $want = [];
            foreach ($members as $m) {
                $want[$key($m)] = $m;
            }
            foreach ($this->model->drcMembers($id, true, $today) as $cur) {
                $k = $key(['role' => $cur['role'], 'staff_id' => $cur['staff_id'] === null ? null : (int) $cur['staff_id'], 'external_name' => $cur['external_name']]);
                if (isset($want[$k])) {
                    unset($want[$k]);
                    continue;
                }
                $end = max($cur['from_date'], self::addDays($from, -1));
                $this->model->update(UniversityPhdModel::DRC_MEMBERS, ['id' => (int) $cur['id']], ['to_date' => $end]);
            }
            foreach ($want as $m) {
                $this->model->insert(UniversityPhdModel::DRC_MEMBERS, $m + ['drc_id' => $id, 'from_date' => $from]);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], $head + ['members' => $members === null ? null : count($members), 'from_date' => $from], 'DRC changed');

        return $this->drc($actor, $id);
    }

    public function dissolveDrc(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $d = $this->requireDrc($actor, $id);
        if ($d['status'] !== 'active') {
            throw UniversityException::conflict('The DRC is already dissolved.', 'INVALID_STATUS');
        }
        $errors = [];
        $on = $this->date($input['dissolved_on'] ?? ($this->today)(), 'dissolved_on', $errors, true, 'Dissolved on');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $on) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $this->model->update(UniversityPhdModel::DRCS, ['id' => $id], ['status' => 'dissolved', 'valid_until' => $on]);
            $this->model->db->query('UPDATE ' . UniversityPhdModel::DRC_MEMBERS . ' SET to_date = GREATEST(from_date, ?) WHERE drc_id = ? AND (to_date IS NULL OR to_date > ?)', [$on, $id, $on]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'active'], ['status' => 'dissolved', 'on' => $on], 'DRC dissolved');

        return $this->drc($actor, $id);
    }

    private function drcMemberInputs(int $branchId, $value, array &$errors): array
    {
        $list = is_array($value) ? array_values($value) : [];
        if ($list === [] || count($list) > 30) {
            $errors['members'] = 'Members: a list of 1 to 30 {role, staff_id | external_name}.';

            return [];
        }
        $out = [];
        $conveners = 0;
        $seen = [];
        foreach ($list as $n => $m) {
            $m = is_array($m) ? $m : [];
            $role = $this->choice($m['role'] ?? 'member', ['convener', 'member', 'external'], "members.$n.role", $errors, null, 'Role');
            $sid = ($m['staff_id'] ?? null) === null || $m['staff_id'] === '' ? null : self::id($m['staff_id']);
            $row = ['role' => $role, 'staff_id' => null, 'external_name' => null, 'external_institution' => null];
            if ($sid !== null) {
                if ($this->model->staffRow($branchId, $sid) === null) {
                    $errors["members.$n.staff_id"] = 'Choose a staff member.';
                    continue;
                }
                if (isset($seen[$sid])) {
                    $errors["members.$n.staff_id"] = 'A staff member is listed twice.';
                }
                $seen[$sid] = true;
                $row['staff_id'] = $sid;
            } else {
                $row['external_name'] = $this->text($m['external_name'] ?? null, 150, "members.$n.external_name", $errors, true, 'Name');
                $row['external_institution'] = $this->text($m['external_institution'] ?? null, 200, "members.$n.external_institution", $errors, false, 'Institution');
                if ($role === 'convener') {
                    $errors["members.$n.role"] = 'The convener must be a staff member.';
                }
            }
            $conveners += $role === 'convener' ? 1 : 0;
            $out[] = $row;
        }
        if ($conveners !== 1 && !isset($errors['members'])) {
            $errors['members'] = 'Name exactly one convener.';
        }

        return $out;
    }

    private function requireDrc(array $actor, int $id): array
    {
        $d = $this->model->row(UniversityPhdModel::DRCS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($d === null) {
            throw UniversityException::notFound('DRC not found.');
        }
        $d['unit_name'] = $this->model->orgUnit($actor['branch_id'], (int) $d['org_unit_id'])['name'] ?? null;

        return $d;
    }

    private function presentDrc(array $d, bool $detail): array
    {
        $out = ['id' => (int) $d['id'], 'org_unit_id' => (int) $d['org_unit_id'], 'unit_name' => $d['unit_name'] ?? null, 'constituted_on' => $d['constituted_on'], 'ref_no' => $d['ref_no'],
            'valid_until' => $d['valid_until'], 'status' => $d['status']];
        $members = $this->model->drcMembers((int) $d['id'], !$detail, ($this->today)());
        $out['members'] = array_map(static fn ($m) => ['id' => (int) $m['id'], 'role' => $m['role'], 'staff_id' => self::intOrNull($m['staff_id']),
            'name' => $m['staff_id'] === null ? $m['external_name'] : $m['staff_name'], 'external_institution' => $m['external_institution'], 'from_date' => $m['from_date'], 'to_date' => $m['to_date']], $members);

        return $out;
    }

    // ------------------------------------------------------------ fellowship schemes (U8-Q10)

    public function schemes(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $where = ['fk_branchID' => $actor['branch_id']];
        if (in_array($filters['payer'] ?? null, ['agency_direct', 'university'], true)) {
            $where['payer'] = $filters['payer'];
        }
        if (in_array($filters['status'] ?? null, ['active', 'inactive'], true)) {
            $where['status'] = $filters['status'];
        }

        return array_map([$this, 'presentScheme'], $this->model->rows(UniversityPhdModel::SCHEMES, $where, 'code ASC'));
    }

    /**
     * {code, name, agency_id?, payer: agency_direct | university, project_id? (M13 project paying university fellowships), hra_allowed?, jrf_years?, tenure_years?, status?,
     *  rate?: {effective_from, jrf_monthly, srf_monthly, hra_pct?, contingency_yearly?}} PhD cell.
     */
    public function saveScheme(array $actor, array $input, ?int $id = null): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $b = $actor['branch_id'];
        $old = $id === null ? null : $this->model->row(UniversityPhdModel::SCHEMES, ['id' => $id, 'fk_branchID' => $b]);
        if ($id !== null && $old === null) {
            throw UniversityException::notFound('Fellowship scheme not found.');
        }
        $input += $old ?? [];
        $errors = [];
        $row = ['code' => $this->text($input['code'] ?? null, 30, 'code', $errors, true, 'Code'), 'name' => $this->text($input['name'] ?? null, 200, 'name', $errors, true, 'Name'),
            'agency_id' => null, 'payer' => $this->choice($input['payer'] ?? null, ['agency_direct', 'university'], 'payer', $errors, null, 'Who pays'), 'project_id' => null,
            'hra_allowed' => self::flag($input['hra_allowed'] ?? 1), 'jrf_years' => $this->intIn($input['jrf_years'] ?? 2, 0, 8, 'jrf_years', $errors, 'JRF years'),
            'tenure_years' => $this->intIn($input['tenure_years'] ?? 5, 1, 8, 'tenure_years', $errors, 'Tenure years'),
            'status' => $this->choice($input['status'] ?? 'active', ['active', 'inactive'], 'status', $errors, null, 'Status')];
        if ($row['code'] !== null) {
            $row['code'] = strtoupper($row['code']);
            if (!preg_match('/^[A-Z][A-Z0-9_-]{1,29}$/', $row['code'])) {
                $errors['code'] = 'Code: capital letters, digits, - and _, starting with a letter.';
            }
        }
        if (($input['agency_id'] ?? null) !== null && $input['agency_id'] !== '') {
            $aid = self::id($input['agency_id']);
            if ($aid === null || $this->model->row(UniversityPhdModel::AGENCIES, ['id' => $aid, 'fk_branchID' => $b]) === null) {
                $errors['agency_id'] = 'Choose an M13 agency.';
            } else {
                $row['agency_id'] = $aid;
            }
        }
        if (($input['project_id'] ?? null) !== null && $input['project_id'] !== '') {
            $pid = self::id($input['project_id']);
            $p = $pid === null ? null : $this->model->project($b, $pid);
            if ($p === null) {
                $errors['project_id'] = 'Choose an M13 project.';
            } elseif ($row['payer'] !== 'university') {
                $errors['project_id'] = 'Only a scheme the university pays names an M13 project.';
            } else {
                $row['project_id'] = $pid;
            }
        }
        if ($row['jrf_years'] !== null && $row['tenure_years'] !== null && $row['jrf_years'] > $row['tenure_years']) {
            $errors['jrf_years'] = 'JRF years cannot exceed the tenure.';
        }
        $rate = $id === null || isset($input['rate']) ? $this->rateInput($input['rate'] ?? null, $errors, $id === null) : null;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $sid = $this->model->transaction(function () use ($actor, $b, $id, $row, $rate) {
            $this->model->lockPhdSettings($b);
            $dup = $this->model->row(UniversityPhdModel::SCHEMES, ['fk_branchID' => $b, 'code' => $row['code']]);
            if ($dup !== null && (int) $dup['id'] !== (int) $id) {
                throw UniversityException::conflict('Scheme code ' . $row['code'] . ' is used.', 'DUPLICATE');
            }
            if ($id === null) {
                $id = $this->model->insert(UniversityPhdModel::SCHEMES, $row + ['fk_branchID' => $b, 'created_by' => (int) $actor['id']]);
            } else {
                $this->model->update(UniversityPhdModel::SCHEMES, ['id' => $id], $row);
            }
            if ($rate !== null) {
                $this->insertRate($actor, $id, $rate);
            }

            return $id;
        });
        $this->log($actor, $id === null ? 'CREATE' : 'UPDATE', $sid, $old ?? [], $row, 'Fellowship scheme saved');

        return $this->presentScheme($this->model->row(UniversityPhdModel::SCHEMES, ['id' => $sid]));
    }

    /** {effective_from, jrf_monthly, srf_monthly, hra_pct?, contingency_yearly?} PhD cell: a rate is never changed; a later one is added. */
    public function addSchemeRate(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        if ($this->model->row(UniversityPhdModel::SCHEMES, ['id' => $id, 'fk_branchID' => $actor['branch_id']]) === null) {
            throw UniversityException::notFound('Fellowship scheme not found.');
        }
        $errors = [];
        $rate = $this->rateInput($input, $errors, true);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $rate) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $this->insertRate($actor, $id, $rate);
        });
        $this->log($actor, 'CREATE', $id, [], $rate, 'Fellowship rate added');

        return $this->presentScheme($this->model->row(UniversityPhdModel::SCHEMES, ['id' => $id]));
    }

    private function rateInput($value, array &$errors, bool $required): ?array
    {
        if (!is_array($value)) {
            if ($required) {
                $errors['rate'] = 'Rate: {effective_from, jrf_monthly, srf_monthly, hra_pct?, contingency_yearly?}.';
            }

            return null;
        }
        $jrf = $this->amountIn($value['jrf_monthly'] ?? null, 'rate.jrf_monthly', $errors, true, 'JRF monthly');
        $srf = $this->amountIn($value['srf_monthly'] ?? null, 'rate.srf_monthly', $errors, true, 'SRF monthly');
        $cont = $this->amountIn($value['contingency_yearly'] ?? '0', 'rate.contingency_yearly', $errors, true, 'Contingency per year', true);
        $out = ['effective_from' => $this->date($value['effective_from'] ?? null, 'rate.effective_from', $errors, true, 'Effective from'),
            'hra_pct' => $this->pctIn($value['hra_pct'] ?? null, 'rate.hra_pct', $errors, '0.00', 'HRA %')];
        if ($jrf !== null && $srf !== null && $srf < $jrf) {
            $errors['rate.srf_monthly'] = 'SRF cannot be less than JRF.';
        }

        return $out + ['jrf_monthly' => $jrf === null ? null : self::rupees($jrf), 'srf_monthly' => $srf === null ? null : self::rupees($srf),
            'contingency_yearly' => $cont === null ? null : self::rupees($cont)];
    }

    private function insertRate(array $actor, int $schemeId, array $rate): void
    {
        if ($this->model->row(UniversityPhdModel::SCHEME_RATES, ['scheme_id' => $schemeId, 'effective_from' => $rate['effective_from']]) !== null) {
            throw UniversityException::conflict('A rate from ' . $rate['effective_from'] . ' exists; add one from a later date.', 'DUPLICATE');
        }
        $this->model->insert(UniversityPhdModel::SCHEME_RATES, $rate + ['scheme_id' => $schemeId, 'created_by' => (int) $actor['id']]);
    }

    private function presentScheme(array $x): array
    {
        return ['id' => (int) $x['id'], 'code' => $x['code'], 'name' => $x['name'], 'agency_id' => self::intOrNull($x['agency_id']), 'payer' => $x['payer'],
            'project_id' => self::intOrNull($x['project_id']), 'hra_allowed' => (int) $x['hra_allowed'] === 1, 'jrf_years' => (int) $x['jrf_years'], 'tenure_years' => (int) $x['tenure_years'],
            'status' => $x['status'], 'rates' => array_map(static fn ($r) => ['id' => (int) $r['id'], 'effective_from' => $r['effective_from'], 'jrf_monthly' => $r['jrf_monthly'],
                'srf_monthly' => $r['srf_monthly'], 'hra_pct' => $r['hra_pct'], 'contingency_yearly' => $r['contingency_yearly']],
                $this->model->rows(UniversityPhdModel::SCHEME_RATES, ['scheme_id' => (int) $x['id']], 'effective_from ASC'))];
    }

    // ------------------------------------------------------------ examiners (U8-Q9; PhD cell only)

    public function examiners(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $this->model->db->where('fk_branchID', $actor['branch_id']);
        if (in_array($filters['status'] ?? null, ['active', 'inactive'], true)) {
            $this->model->db->where('status', $filters['status']);
        }
        if (is_string($filters['q'] ?? null) && trim($filters['q']) !== '') {
            $q = mb_substr(trim($filters['q']), 0, 60);
            $this->model->db->group_start()->like('name', $q)->or_like('institution', $q)->or_like('area', $q)->or_like('email', $q)->group_end();
        }

        return array_map([$this, 'presentExaminer'], $this->model->db->order_by('name', 'ASC')->limit(500)->get(UniversityPhdModel::EXAMINERS)->result_array());
    }

    public function examiner(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);

        return $this->presentExaminer($this->requireExaminer($actor, $id));
    }

    /** {name, designation?, institution, country?, is_foreign?, email, mobile?, area?, pan?, bank_account?, ifsc?, bank_name?, status?} PhD cell. */
    public function saveExaminer(array $actor, array $input, ?int $id = null): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $b = $actor['branch_id'];
        $old = $id === null ? null : $this->requireExaminer($actor, $id);
        $input += $old ?? [];
        $errors = [];
        $row = ['name' => $this->text($input['name'] ?? null, 150, 'name', $errors, true, 'Name'), 'designation' => $this->text($input['designation'] ?? null, 100, 'designation', $errors, false, 'Designation'),
            'institution' => $this->text($input['institution'] ?? null, 200, 'institution', $errors, true, 'Institution'),
            'country' => $this->text($input['country'] ?? 'India', 60, 'country', $errors, true, 'Country'), 'is_foreign' => self::flag($input['is_foreign'] ?? 0),
            'email' => $this->text($input['email'] ?? null, 150, 'email', $errors, true, 'Email'), 'mobile' => $this->text($input['mobile'] ?? null, 20, 'mobile', $errors, false, 'Mobile'),
            'area' => $this->text($input['area'] ?? null, 200, 'area', $errors, false, 'Area'), 'pan' => $this->text($input['pan'] ?? null, 10, 'pan', $errors, false, 'PAN'),
            'bank_account' => $this->text($input['bank_account'] ?? null, 30, 'bank_account', $errors, false, 'Bank account'),
            'ifsc' => $this->text($input['ifsc'] ?? null, 11, 'ifsc', $errors, false, 'IFSC'), 'bank_name' => $this->text($input['bank_name'] ?? null, 100, 'bank_name', $errors, false, 'Bank'),
            'status' => $this->choice($input['status'] ?? 'active', ['active', 'inactive'], 'status', $errors, null, 'Status')];
        if ($row['email'] !== null) {
            $row['email'] = mb_strtolower($row['email']);
            if (!filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Email is not valid.';
            }
        }
        if ($row['pan'] !== null) {
            $row['pan'] = strtoupper($row['pan']);
            if (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $row['pan'])) {
                $errors['pan'] = 'PAN: 10 characters (AAAAA9999A).';
            }
        }
        if ($row['ifsc'] !== null) {
            $row['ifsc'] = strtoupper($row['ifsc']);
            if (!preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $row['ifsc'])) {
                $errors['ifsc'] = 'IFSC: 11 characters (AAAA0XXXXXX).';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $eid = $this->model->transaction(function () use ($actor, $b, $id, $row) {
            $this->model->lockPhdSettings($b);
            $dup = $this->model->row(UniversityPhdModel::EXAMINERS, ['fk_branchID' => $b, 'email' => $row['email']]);
            if ($dup !== null && (int) $dup['id'] !== (int) $id) {
                throw UniversityException::conflict('An examiner with this email is in the register (id ' . $dup['id'] . ').', 'DUPLICATE');
            }
            if ($id === null) {
                return $this->model->insert(UniversityPhdModel::EXAMINERS, $row + ['fk_branchID' => $b, 'created_by' => (int) $actor['id']]);
            }
            $this->model->update(UniversityPhdModel::EXAMINERS, ['id' => $id], $row);

            return $id;
        });
        $this->log($actor, $id === null ? 'CREATE' : 'UPDATE', $eid, [], array_diff_key($row, ['bank_account' => 1, 'pan' => 1]), 'PhD examiner saved');

        return $this->examiner($actor, $eid);
    }

    private function requireExaminer(array $actor, int $id): array
    {
        $e = $this->model->row(UniversityPhdModel::EXAMINERS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($e === null) {
            throw UniversityException::notFound('Examiner not found.');
        }

        return $e;
    }

    private function presentExaminer(array $e): array
    {
        return ['id' => (int) $e['id'], 'name' => $e['name'], 'designation' => $e['designation'], 'institution' => $e['institution'], 'country' => $e['country'],
            'is_foreign' => (int) $e['is_foreign'] === 1, 'email' => $e['email'], 'mobile' => $e['mobile'], 'area' => $e['area'], 'pan' => $e['pan'],
            'bank_account' => $e['bank_account'] === null ? null : str_repeat('X', max(0, strlen($e['bank_account']) - 4)) . substr($e['bank_account'], -4), 'ifsc' => $e['ifsc'],
            'bank_name' => $e['bank_name'], 'status' => $e['status']];
    }
}

/** Lists shared by the setup options and the progress service. */
final class UniversityPhdProgressSupportLists
{
    public const REQUEST_KINDS = ['extension', 'maternity_leave', 'child_care_leave', 'medical_leave', 'other_leave', 'mode_change', 'title_change', 'withdrawal', 'cancellation'];
}
