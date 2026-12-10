<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFeeSupport.php';

/**
 * U7 setup (design docs/university/E6_U7_Student_Finance_Design.html,
 * U7-Q3, Q4, Q5, Q6, Q7, Q10): settings and the per-branch switch, fee type
 * rules, instalment plans, concession and scholarship schemes, refund
 * policies, and the setup check run before going live. The fee office keeps
 * all of it; staff read it.
 */
class UniversityFeeSetupService
{
    use UniversityFeeSupport;

    public const CHAINS = ['uni_fee_concession', 'uni_fee_scholarship', 'uni_fee_instalment', 'uni_fee_refund'];
    private const CONCESSION_KINDS = ['concession', 'freeship', 'staff_ward', 'sibling', 'merit', 'need', 'other'];
    private const SOURCES = ['nsp', 'state', 'institutional', 'merit', 'need', 'private', 'other'];
    /** Roles every U7 posting needs, per "module/event". Bank roles and fee_income_t<id> are optional. */
    private const REQUIRED_ROLES = ['uni_fee/received' => ['cash', 'fee_income', 'late_fee', 'fee_advance'], 'uni_fee/cancelled' => [],
        'uni_fee_alloc/advance_used' => ['fee_advance', 'fee_income', 'late_fee'], 'uni_fee_excess/to_advance' => ['fee_income', 'late_fee', 'fee_advance'],
        'uni_fee_sch/settled' => ['scholarship_expense', 'fee_income'], 'uni_fee_batch/received' => ['fee_income', 'fee_advance'],
        'uni_fee_refund/approved' => ['fee_income', 'late_fee', 'fee_advance'], 'uni_fee_refund/paid' => ['fee_advance', 'cash']];

    private string $auditModule = 'UniversityFees';
    private $model;
    private ?UniversityScopeService $scopes;
    /** @var callable|null */
    private $audit;
    /** @var callable|null */
    private $poster;
    private ?UniversityWorkflowService $workflow;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $poster = null, ?UniversityWorkflowService $workflow = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->poster = $poster;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    // --------------------------------------------------------------- settings

    public function settings(array $actor): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeReader($actor);
        $s = $this->feeSettingsRow($actor['branch_id']);
        $fine = $this->model->legacyFine($actor['branch_id']);

        return ['is_live' => (int) $s['is_live'] === 1, 'live_at' => $s['live_at'], 'late_fee_mode' => $s['late_fee_mode'], 'late_fee_amount' => $s['late_fee_amount'],
            'late_fee_grace_days' => (int) $s['late_fee_grace_days'], 'late_fee_cap' => $s['late_fee_cap'], 'default_plan_id' => $s['default_plan_id'] === null ? null : (int) $s['default_plan_id'],
            'online_account_role' => $s['online_account_role'],
            'legacy_fine' => $fine === null ? null : ['late_fee_mode' => $fine['fine_type'] === 'one_time' ? 'flat' : 'per_day', 'late_fee_amount' => $fine['fine_amount'],
                'late_fee_grace_days' => (int) $fine['fine_start_after_nodays'], 'note' => 'From the branch late fine setting (manage_fine); weekly and monthly fines are shown as per day.'],
            'can_edit' => $this->isFeeOfficer($actor)];
    }

    /** {late_fee_mode, late_fee_amount, late_fee_grace_days, late_fee_cap?, default_plan_id?, online_account_role?, use_legacy_fine?} Fee office. */
    public function saveSettings(array $actor, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        if (self::bool($input['use_legacy_fine'] ?? null, false)) {
            $fine = $this->model->legacyFine($branch);
            if ($fine === null) {
                throw UniversityException::conflict('The branch has no late fine setting to copy.', 'NO_LEGACY_FINE');
            }
            $input = ['late_fee_mode' => $fine['fine_type'] === 'one_time' ? 'flat' : 'per_day', 'late_fee_amount' => $fine['fine_amount'],
                'late_fee_grace_days' => (int) $fine['fine_start_after_nodays']] + $input;
        }
        $row = ['updated_by' => $actor['id']];
        if (array_key_exists('late_fee_mode', $input)) {
            $row['late_fee_mode'] = self::choice($input['late_fee_mode'], ['none', 'flat', 'per_day'], 'late_fee_mode', $errors);
        }
        if (array_key_exists('late_fee_amount', $input)) {
            $amount = self::paise($input['late_fee_amount']);
            $amount === null ? $errors['late_fee_amount'] = 'Late fee amount: 0 or more, with up to 2 decimals.' : $row['late_fee_amount'] = self::rupees($amount);
        }
        if (array_key_exists('late_fee_grace_days', $input)) {
            $days = filter_var($input['late_fee_grace_days'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 365]]);
            $days === false ? $errors['late_fee_grace_days'] = 'Grace days: 0 to 365.' : $row['late_fee_grace_days'] = $days;
        }
        if (array_key_exists('late_fee_cap', $input)) {
            $cap = $input['late_fee_cap'] === null || $input['late_fee_cap'] === '' ? null : self::paise($input['late_fee_cap']);
            if ($cap === null && $input['late_fee_cap'] !== null && $input['late_fee_cap'] !== '') {
                $errors['late_fee_cap'] = 'Cap: an amount, or empty for no cap.';
            } else {
                $row['late_fee_cap'] = $cap === null ? null : self::rupees($cap);
            }
        }
        if (array_key_exists('online_account_role', $input)) {
            $role = is_string($input['online_account_role']) ? strtolower(trim($input['online_account_role'])) : '';
            preg_match('/^bank_[a-z0-9_]{1,30}$/', $role) ? $row['online_account_role'] = $role : $errors['online_account_role'] = 'Online payments: a bank role such as bank_online (as named in the posting rules).';
        }
        if (array_key_exists('default_plan_id', $input)) {
            $planId = self::id($input['default_plan_id']);
            if ($input['default_plan_id'] !== null && $input['default_plan_id'] !== '' && ($planId === null || ($p = $this->model->plan($branch, $planId)) === null || $p['status'] !== 'active')) {
                $errors['default_plan_id'] = 'Choose an active instalment plan, or none.';
            } else {
                $row['default_plan_id'] = $planId;
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $old = $this->feeSettingsRow($branch);
        $this->model->transaction(function () use ($branch, $row) {
            $this->model->lockFeeSettings($branch);
            $this->model->saveFeeSettings($branch, $row);
        });
        $this->log($actor, 'UPDATE', $branch, array_intersect_key($old, $row), $row, 'Student finance settings');

        return $this->settings($actor);
    }

    /**
     * {confirm: true} Switches U7 on for the branch (U7-Q10): from now on semester registrations raise demands, fee status follows the
     * demands, and the legacy fee-master collection is refused for university students. Fee office. Refused while the setup check has errors.
     */
    public function goLive(array $actor, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        if (($input['confirm'] ?? null) !== true) {
            throw UniversityException::validation(['confirm' => 'Send confirm: true to switch student finance on.']);
        }
        $check = $this->setupCheck($actor, []);
        $blocking = array_values(array_filter($check['items'], static fn ($i) => $i['level'] === 'error'));
        if ($blocking !== []) {
            throw new UniversityException(409, 'Fix the setup check errors first: ' . implode(' ', array_column($blocking, 'message')), 'SETUP_INCOMPLETE');
        }
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch) {
            $s = $this->model->lockFeeSettings($branch);
            if ((int) $s['is_live'] === 1) {
                throw UniversityException::conflict('Student finance is already live.', 'ALREADY_LIVE');
            }
            $this->model->saveFeeSettings($branch, ['is_live' => 1, 'live_by' => $actor['id'], 'live_at' => ($this->now)(), 'updated_by' => $actor['id']]);
        });
        $this->log($actor, 'UPDATE', $branch, ['is_live' => 0], ['is_live' => 1], 'Student finance switched on');

        return $this->settings($actor);
    }

    /**
     * What must be ready before going live (U7-Q10). Filters: academy_year_id (the fee masters checked; default: every year with registrations).
     * Items are {level: error|warning|info, code, message}.
     */
    public function setupCheck(array $actor, array $filters): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeReader($actor);
        $branch = $actor['branch_id'];
        $items = [];
        $add = static function (string $level, string $code, string $message) use (&$items): void {
            $items[] = ['level' => $level, 'code' => $code, 'message' => $message];
        };
        if (!$this->model->hasReceiptPrefix($branch)) {
            $add('error', 'NO_RECEIPT_PREFIX', 'Set the fee receipt prefix (fee receipt settings): U7 receipts continue the legacy receipt series.');
        }
        if ($this->model->yearCovering($branch, ($this->today)()) === null) {
            $add('error', 'NO_FIN_YEAR', 'No university financial year covers today (M5). The finance office creates it.');
        }
        $roles = $this->model->feeRuleRoles($branch);
        foreach (self::REQUIRED_ROLES as $key => $required) {
            $missing = array_values(array_diff($required, $roles[$key] ?? []));
            if ($missing !== []) {
                $add(in_array($key, ['uni_fee/received', 'uni_fee_excess/to_advance'], true) ? 'error' : 'warning', 'RULE_MISSING',
                    'Posting rules missing for ' . $key . ': ' . implode(', ', $missing) . '. Add them in M5 posting rules (finance office).');
            }
        }
        $chains = $this->model->activeChains($branch, self::CHAINS);
        foreach (array_diff(self::CHAINS, $chains) as $chain) {
            $add('warning', 'NO_WORKFLOW', 'No active approval chain ' . $chain . '. Documents of this kind cannot be sent for approval until it exists.');
        }
        if ($this->model->defaultPolicy($branch) === null) {
            $add('warning', 'NO_REFUND_POLICY', 'No default refund policy. Create the UGC policy (POST fee-refund-policies/ugc-default).');
        }
        $unruled = array_filter($this->model->feeTypes($branch), static fn ($t) => $t['is_active'] === 'yes' && $t['refund_kind'] === null);
        if ($unruled !== []) {
            $add('info', 'TYPE_NOT_MAPPED', count($unruled) . ' fee types have no U7 rule yet (refundable by policy, income role fee_income): ' . implode(', ', array_column($unruled, 'type')) . '.');
        }
        $yearIds = isset($filters['academy_year_id']) && self::id($filters['academy_year_id']) !== null ? [self::id($filters['academy_year_id'])] : $this->registrationYears($branch);
        $classes = $this->model->semesterClasses($branch);
        foreach ($yearIds as $yearId) {
            $year = $this->model->academyYear($yearId);
            $counts = $this->model->feeRowCountsByClass($branch, $yearId);
            foreach ($classes as $c) {
                $n = $counts[(int) $c['class_id']] ?? null;
                if ($n === null) {
                    $add('warning', 'NO_FEE_ROWS', ($year['name'] ?? 'Year ' . $yearId) . ': ' . $c['programme_code'] . ' semester ' . $c['semester_no'] . ' (class ' . $c['class_name'] . ') has no fee master rows; its demands would be empty.');
                } elseif ((int) $n['periodic'] > 0) {
                    $term = ((int) $c['semester_no']) % 2 === 1 ? 'odd' : 'even';
                    if ($this->model->publishedCalendar($branch, (int) $c['programme_id'], $yearId, $term) === null) {
                        $add('warning', 'NO_CALENDAR', ($year['name'] ?? 'Year ' . $yearId) . ': ' . $c['programme_code'] . ' semester ' . $c['semester_no'] . ' has monthly or quarterly fee rows but no published ' . $term
                            . ' term calendar; months are taken from the academic year instead.');
                    }
                }
            }
        }
        $open = $this->model->registrationsWithoutDemand($branch, [], 1000);
        if ($open !== []) {
            $add('info', 'NO_DEMAND', count($open) . ' semester registrations have no demand yet. Raise them (POST fee-demands/raise) before or after going live.');
        }

        return ['is_live' => $this->isFeeLive($branch), 'ok' => array_filter($items, static fn ($i) => $i['level'] === 'error') === [], 'items' => $items];
    }

    private function registrationYears(int $branchId): array
    {
        $ids = [];
        foreach ($this->model->registrationsWithoutDemand($branchId, [], 5000) as $regId) {
            $r = $this->model->registration($branchId, $regId);
            $ids[(int) $r['academy_year_id']] = (int) $r['academy_year_id'];
        }

        return array_values($ids);
    }

    // -------------------------------------------------------------- fee types

    public function feeTypes(array $actor): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeReader($actor);

        return array_map(static fn ($t) => ['id' => (int) $t['id'], 'type' => $t['type'], 'code' => $t['code'], 'fees_duration' => $t['fees_duration'], 'is_active' => $t['is_active'] === 'yes',
            'mapped' => $t['refund_kind'] !== null, 'refund_kind' => $t['refund_kind'] ?? 'policy', 'income_role' => $t['income_role'] ?? null,
            'concession_allowed' => $t['concession_allowed'] === null ? true : (int) $t['concession_allowed'] === 1], $this->model->feeTypes($actor['branch_id']));
    }

    /** PUT {refund_kind: policy|always|never, income_role?: role or null, concession_allowed?} Fee office. */
    public function saveFeeType(array $actor, int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $type = $this->model->feeType($branch, $id);
        if ($type === null) {
            throw UniversityException::notFound('Fee type not found.');
        }
        $errors = [];
        $row = ['refund_kind' => self::choice($input['refund_kind'] ?? null, ['policy', 'always', 'never'], 'refund_kind', $errors, $type['refund_kind'] ?? 'policy'),
            'concession_allowed' => self::bool($input['concession_allowed'] ?? null, $type['concession_allowed'] === null || (int) $type['concession_allowed'] === 1) ? 1 : 0, 'updated_by' => $actor['id']];
        if (array_key_exists('income_role', $input)) {
            $role = $input['income_role'] === null || $input['income_role'] === '' ? null : (is_string($input['income_role']) ? strtolower(trim($input['income_role'])) : '');
            if ($role !== null && !preg_match('/^[a-z][a-z0-9_]{1,39}$/', $role)) {
                $errors['income_role'] = 'Income role: lower-case letters, digits and _ (as named in the posting rules), or empty for fee_income.';
            }
            $row['income_role'] = $role;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->saveTypeRule($branch, $id, $row);
        $this->log($actor, 'UPDATE', $id, ['refund_kind' => $type['refund_kind'], 'income_role' => $type['income_role']], $row, 'Fee type rule');

        return array_values(array_filter($this->feeTypes($actor), static fn ($t) => $t['id'] === $id))[0];
    }

    // ------------------------------------------------------------------ plans

    public function plans(array $actor): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeReader($actor);

        return array_map(fn ($p) => $this->presentPlan($p), $this->model->plans($actor['branch_id']));
    }

    /** {name, programme_id?, semester_no?, status?, parts: [{percent, due_offset_days}]} Fee office. */
    public function savePlan(array $actor, ?int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $old = $id === null ? null : $this->model->plan($branch, $id);
        if ($id !== null && $old === null) {
            throw UniversityException::notFound('Instalment plan not found.');
        }
        $errors = [];
        $row = ['name' => $this->text($input['name'] ?? $old['name'] ?? null, 150, 'name', $errors, true, 'Name'),
            'status' => self::choice($input['status'] ?? null, ['active', 'inactive'], 'status', $errors, $old['status'] ?? 'active')];
        $programmeIn = array_key_exists('programme_id', $input) ? $input['programme_id'] : ($old['programme_id'] ?? null);
        $row['programme_id'] = $programmeIn === null || $programmeIn === '' ? null : self::id($programmeIn);
        if ($programmeIn !== null && $programmeIn !== '' && $row['programme_id'] === null) {
            $errors['programme_id'] = 'Choose a programme, or none for every programme.';
        }
        $semesterIn = array_key_exists('semester_no', $input) ? $input['semester_no'] : ($old['semester_no'] ?? null);
        $row['semester_no'] = $semesterIn === null || $semesterIn === '' ? null : filter_var($semesterIn, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
        if ($row['semester_no'] === false) {
            $errors['semester_no'] = 'Semester: 1 to 20, or none for every semester.';
        }
        $parts = null;
        if ($id === null || array_key_exists('parts', $input)) {
            $parts = [];
            $total = 0;
            $list = is_array($input['parts'] ?? null) ? array_values($input['parts']) : [];
            if ($list === [] || count($list) > 12) {
                $errors['parts'] = 'A plan has 1 to 12 parts.';
            }
            foreach ($list as $i => $p) {
                $pct = is_array($p) ? self::paise($p['percent'] ?? null) : null;
                $offset = is_array($p) ? filter_var($p['due_offset_days'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => -366, 'max_range' => 730]]) : false;
                if ($pct === null || $pct <= 0 || $pct > 10000) {
                    $errors["parts.$i.percent"] = 'Percent: more than 0, up to 100, with up to 2 decimals.';
                    continue;
                }
                if ($offset === false) {
                    $errors["parts.$i.due_offset_days"] = 'Days after the start of teaching: -366 to 730.';
                    continue;
                }
                $total += $pct;
                $parts[] = ['part_no' => $i + 1, 'percent' => self::rupees($pct), 'due_offset_days' => $offset];
            }
            if (!isset($errors['parts']) && $total !== 10000) {
                $errors['parts'] = 'The parts must add up to 100%.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $id, $row, $parts) {
            $this->model->lockFeeSettings($branch);
            if ($id === null) {
                $id = $this->model->insertPlan($row + ['fk_branchID' => $branch, 'created_by' => $actor['id']]);
            } else {
                $this->model->updatePlan($id, $row);
            }
            if ($parts !== null) {
                $this->model->replacePlanParts($id, $parts);
            }

            return $id;
        });
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $id, $old ?? [], $row + ['parts' => $parts], 'Instalment plan');

        return $this->presentPlan($this->model->plan($branch, $id));
    }

    private function presentPlan(array $p): array
    {
        return ['id' => (int) $p['id'], 'name' => $p['name'], 'programme_id' => $p['programme_id'] === null ? null : (int) $p['programme_id'], 'programme_code' => $p['programme_code'] ?? null,
            'semester_no' => $p['semester_no'] === null ? null : (int) $p['semester_no'], 'status' => $p['status'],
            'parts' => array_map(static fn ($x) => ['part_no' => (int) $x['part_no'], 'percent' => $x['percent'], 'due_offset_days' => (int) $x['due_offset_days']], $this->model->planParts((int) $p['id']))];
    }

    // ---------------------------------------------------------------- schemes

    public function schemes(array $actor, string $kind, array $filters): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeReader($actor);
        $status = in_array($filters['status'] ?? null, ['active', 'inactive'], true) ? $filters['status'] : null;

        return array_map(fn ($s) => $this->presentScheme($kind, $s), $this->model->schemes($kind, $actor['branch_id'], ['status' => $status]));
    }

    /**
     * Concession: {code, name, kind, calc: percent|fixed, value, cap_per_semester?, from_year_id?, to_year_id?, needs_approval?, status?, remarks?, feetype_ids}
     * Scholarship: {code, name, source, payee: university|student, fund_id?, post_as?: expense|concession, defer_while_pending?, max_amount?, status?, remarks?, feetype_ids}
     * feetype_ids empty = every fee type. Fee office.
     */
    public function saveScheme(array $actor, string $kind, ?int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $old = $id === null ? null : $this->model->scheme($kind, $branch, $id);
        if ($id !== null && $old === null) {
            throw UniversityException::notFound('Scheme not found.');
        }
        $in = $input + ($old ?? []);
        $errors = [];
        $code = $this->text($in['code'] ?? null, 30, 'code', $errors, true, 'Code');
        if ($code !== null && !preg_match('/^[A-Za-z0-9._-]+$/', $code)) {
            $errors['code'] = 'Code: letters, digits, . - _ only.';
        } elseif ($code !== null && $this->model->schemeCodeTaken($kind, $branch, strtoupper($code), $id ?? 0)) {
            $errors['code'] = 'Another scheme has this code.';
        }
        $row = ['code' => $code === null ? null : strtoupper($code), 'name' => $this->text($in['name'] ?? null, 150, 'name', $errors, true, 'Name'),
            'status' => self::choice($in['status'] ?? null, ['active', 'inactive'], 'status', $errors, 'active'), 'remarks' => $this->text($in['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks')];
        if ($kind === 'concession') {
            $row['kind'] = self::choice($in['kind'] ?? null, self::CONCESSION_KINDS, 'kind', $errors);
            $row['calc'] = self::choice($in['calc'] ?? null, ['percent', 'fixed'], 'calc', $errors);
            $value = self::paise($in['value'] ?? null);
            if ($value === null || $value <= 0 || ($row['calc'] === 'percent' && $value > 10000)) {
                $errors['value'] = $row['calc'] === 'percent' ? 'Percent: more than 0, up to 100.' : 'Amount: more than 0, with up to 2 decimals.';
            }
            $row['value'] = $value === null ? null : self::rupees($value);
            $cap = ($in['cap_per_semester'] ?? null) === null || $in['cap_per_semester'] === '' ? null : self::paise($in['cap_per_semester']);
            if ($cap === 0 || ($cap === null && ($in['cap_per_semester'] ?? null) !== null && $in['cap_per_semester'] !== '')) {
                $errors['cap_per_semester'] = 'Cap: an amount more than 0, or empty.';
            }
            $row['cap_per_semester'] = $cap === null ? null : self::rupees($cap);
            foreach (['from_year_id', 'to_year_id'] as $key) {
                $row[$key] = ($in[$key] ?? null) === null || $in[$key] === '' ? null : self::id($in[$key]);
                if ($row[$key] !== null && $this->model->academyYear($row[$key]) === null) {
                    $errors[$key] = 'Choose an academic year, or none.';
                }
            }
            $row['needs_approval'] = self::bool($in['needs_approval'] ?? null, true) ? 1 : 0;
        } else {
            $row['source'] = self::choice($in['source'] ?? null, self::SOURCES, 'source', $errors);
            $row['payee'] = self::choice($in['payee'] ?? null, ['university', 'student'], 'payee', $errors);
            $row['fund_id'] = ($in['fund_id'] ?? null) === null || $in['fund_id'] === '' ? null : self::id($in['fund_id']);
            if ($row['fund_id'] !== null && $this->model->listRow('fund', $branch, $row['fund_id']) === null) {
                $errors['fund_id'] = 'Choose a fund (M5), or none.';
            }
            $row['post_as'] = self::choice($in['post_as'] ?? null, ['expense', 'concession'], 'post_as', $errors, 'expense');
            $row['defer_while_pending'] = self::bool($in['defer_while_pending'] ?? null, false) ? 1 : 0;
            $max = ($in['max_amount'] ?? null) === null || $in['max_amount'] === '' ? null : self::paise($in['max_amount']);
            if ($max === 0 || ($max === null && ($in['max_amount'] ?? null) !== null && $in['max_amount'] !== '')) {
                $errors['max_amount'] = 'Most per award: an amount more than 0, or empty.';
            }
            $row['max_amount'] = $max === null ? null : self::rupees($max);
            if ($row['payee'] === 'student' && in_array($row['source'], ['institutional', 'merit', 'need'], true)) {
                $errors['payee'] = 'Institutional, merit and need scholarships are paid against fees (payee university).';
            }
        }
        $types = null;
        if ($id === null || array_key_exists('feetype_ids', $input)) {
            $types = self::ids($input['feetype_ids'] ?? [], 200);
            if ($types === null) {
                $errors['feetype_ids'] = 'Send a list of fee type ids (empty = all fee types).';
            } else {
                foreach ($types as $t) {
                    if ($this->model->feeType($branch, $t) === null) {
                        $errors['feetype_ids'] = 'Fee type ' . $t . ' is not a fee type of this institution.';
                    }
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $kind, $id, $row, $types) {
            $this->model->lockFeeSettings($branch);
            if ($id === null) {
                $id = $this->model->insertScheme($kind, $row + ['fk_branchID' => $branch, 'created_by' => $actor['id']]);
            } else {
                $this->model->updateScheme($kind, $id, $row);
            }
            if ($types !== null) {
                $this->model->replaceSchemeTypes($kind, $id, $types);
            }

            return $id;
        });
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $id, $old ?? [], $row + ['feetype_ids' => $types], ucfirst($kind) . ' scheme');

        return $this->presentScheme($kind, $this->model->scheme($kind, $branch, $id));
    }

    private function presentScheme(string $kind, array $s): array
    {
        $out = ['id' => (int) $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'status' => $s['status'], 'remarks' => $s['remarks'], 'feetype_ids' => $this->model->schemeTypes($kind, (int) $s['id'])];
        if ($kind === 'concession') {
            return $out + ['kind' => $s['kind'], 'calc' => $s['calc'], 'value' => $s['value'], 'cap_per_semester' => $s['cap_per_semester'],
                'from_year_id' => $s['from_year_id'] === null ? null : (int) $s['from_year_id'], 'to_year_id' => $s['to_year_id'] === null ? null : (int) $s['to_year_id'],
                'needs_approval' => (int) $s['needs_approval'] === 1];
        }

        return $out + ['source' => $s['source'], 'payee' => $s['payee'], 'fund_id' => $s['fund_id'] === null ? null : (int) $s['fund_id'], 'post_as' => $s['post_as'],
            'defer_while_pending' => (int) $s['defer_while_pending'] === 1, 'max_amount' => $s['max_amount']];
    }

    // ------------------------------------------------------- refund policies

    public function policies(array $actor): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeReader($actor);

        return array_map(fn ($p) => $this->presentPolicy($p), $this->model->policies($actor['branch_id']));
    }

    /** The UGC refund slabs as a new default policy (U7-Q7). Fee office. */
    public function ugcDefault(array $actor): array
    {
        return $this->savePolicy($actor, null, ['name' => 'UGC refund policy', 'reference' => 'registration_close', 'processing_pct' => '1.00', 'processing_cap' => '5000.00', 'is_default' => true,
            'slabs' => [['days_from' => null, 'days_to' => -15, 'percent' => '100', 'deduct_processing' => true], ['days_from' => -14, 'days_to' => 0, 'percent' => '90'],
                ['days_from' => 1, 'days_to' => 15, 'percent' => '80'], ['days_from' => 16, 'days_to' => 30, 'percent' => '50'], ['days_from' => 31, 'days_to' => null, 'percent' => '0']]]);
    }

    /**
     * {name, reference: registration_close|fixed_date, fixed_date?, processing_pct, processing_cap, is_default?, status?,
     *  slabs: [{days_from|null, days_to|null, percent, deduct_processing?}]} Days are counted from the reference date (negative = before).
     * Slabs must not overlap and must cover every day. Fee office.
     */
    public function savePolicy(array $actor, ?int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $old = $id === null ? null : $this->model->policy($branch, $id);
        if ($id !== null && $old === null) {
            throw UniversityException::notFound('Refund policy not found.');
        }
        $in = $input + ($old ?? []);
        $errors = [];
        $row = ['name' => $this->text($in['name'] ?? null, 150, 'name', $errors, true, 'Name'),
            'reference' => self::choice($in['reference'] ?? null, ['registration_close', 'fixed_date'], 'reference', $errors, 'registration_close'),
            'status' => self::choice($in['status'] ?? null, ['active', 'inactive'], 'status', $errors, 'active'),
            'is_default' => self::bool($in['is_default'] ?? null, false) ? 1 : 0];
        $row['fixed_date'] = $row['reference'] === 'fixed_date' ? $this->date($in['fixed_date'] ?? null, 'fixed_date', $errors, true, 'Fixed reference date') : null;
        $pct = self::paise($in['processing_pct'] ?? '1.00');
        $cap = self::paise($in['processing_cap'] ?? '5000.00');
        if ($pct === null || $pct > 10000) {
            $errors['processing_pct'] = 'Processing fee: 0 to 100 percent.';
        }
        if ($cap === null) {
            $errors['processing_cap'] = 'Processing fee cap: an amount.';
        }
        $row['processing_pct'] = $pct === null ? null : self::rupees($pct);
        $row['processing_cap'] = $cap === null ? null : self::rupees($cap);
        $slabs = null;
        if ($id === null || array_key_exists('slabs', $input)) {
            $slabs = [];
            $list = is_array($input['slabs'] ?? null) ? array_values($input['slabs']) : [];
            if ($list === [] || count($list) > 20) {
                $errors['slabs'] = 'A policy has 1 to 20 slabs.';
            }
            foreach ($list as $i => $s) {
                $from = !is_array($s) || ($s['days_from'] ?? null) === null || $s['days_from'] === '' ? null : filter_var($s['days_from'], FILTER_VALIDATE_INT, ['options' => ['min_range' => -3650, 'max_range' => 3650]]);
                $to = !is_array($s) || ($s['days_to'] ?? null) === null || $s['days_to'] === '' ? null : filter_var($s['days_to'], FILTER_VALIDATE_INT, ['options' => ['min_range' => -3650, 'max_range' => 3650]]);
                $p = is_array($s) ? self::paise($s['percent'] ?? null) : null;
                if ($from === false || $to === false || ($from !== null && $to !== null && $from > $to)) {
                    $errors["slabs.$i"] = 'Days from and to: whole days (negative = before the reference date), from not after to.';
                    continue;
                }
                if ($p === null || $p > 10000) {
                    $errors["slabs.$i.percent"] = 'Percent: 0 to 100.';
                    continue;
                }
                $slabs[] = ['slab_no' => $i + 1, 'days_from' => $from, 'days_to' => $to, 'percent' => self::rupees($p), 'deduct_processing' => self::bool($s['deduct_processing'] ?? null, false) ? 1 : 0];
            }
            if (!isset($errors['slabs']) && array_filter(array_keys($errors), static fn ($k) => str_starts_with($k, 'slabs.')) === [] && ($gap = self::slabGap($slabs)) !== null) {
                $errors['slabs'] = $gap;
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $id, $row, $slabs) {
            $this->model->lockFeeSettings($branch);
            if ($id === null) {
                $id = $this->model->insertPolicy($row + ['fk_branchID' => $branch, 'created_by' => $actor['id']]);
            } else {
                $this->model->updatePolicy($id, $row);
            }
            if ($slabs !== null) {
                $this->model->replaceSlabs($id, $slabs);
            }
            if ($row['is_default'] === 1) {
                $this->model->clearDefaultPolicy($branch, $id);
            }

            return $id;
        });
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $id, $old ?? [], $row + ['slabs' => $slabs], 'Refund policy');

        return $this->presentPolicy($this->model->policy($branch, $id));
    }

    /** Why the slabs do not cover every day exactly once, or null. */
    private static function slabGap(array $slabs): ?string
    {
        usort($slabs, static fn ($a, $b) => ($a['days_from'] ?? PHP_INT_MIN) <=> ($b['days_from'] ?? PHP_INT_MIN));
        if ($slabs[0]['days_from'] !== null || end($slabs)['days_to'] !== null) {
            return 'The first slab must start open (no days_from) and the last must end open (no days_to).';
        }
        for ($i = 1; $i < count($slabs); $i++) {
            if ($slabs[$i - 1]['days_to'] === null || $slabs[$i]['days_from'] !== $slabs[$i - 1]['days_to'] + 1) {
                return 'Slabs must follow each other without gaps or overlaps (each days_from = previous days_to + 1).';
            }
        }

        return null;
    }

    private function presentPolicy(array $p): array
    {
        return ['id' => (int) $p['id'], 'name' => $p['name'], 'reference' => $p['reference'], 'fixed_date' => $p['fixed_date'], 'processing_pct' => $p['processing_pct'],
            'processing_cap' => $p['processing_cap'], 'is_default' => (int) $p['is_default'] === 1, 'status' => $p['status'],
            'slabs' => array_map(static fn ($s) => ['slab_no' => (int) $s['slab_no'], 'days_from' => $s['days_from'] === null ? null : (int) $s['days_from'],
                'days_to' => $s['days_to'] === null ? null : (int) $s['days_to'], 'percent' => $s['percent'], 'deduct_processing' => (int) $s['deduct_processing'] === 1], $this->model->slabs((int) $p['id']))];
    }
}
