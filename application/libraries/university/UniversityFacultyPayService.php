<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultySupport.php';

/**
 * U11a pay: manual pay changes (M4 uni_fac_pay_change), increment and pay
 * revision runs (M4 uni_fac_increment_run), applying approved changes on
 * their date and the arrears statement of a back-dated change (U11-Q3,
 * Q4, Q5).
 */
class UniversityFacultyPayService
{
    use UniversityFacultySupport;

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
            'uni_fac_pay_change' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, $today, $now))->decideChange($branchId, $id, $status, $instanceId);
            },
            'uni_fac_increment_run' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, $today, $now))->decideRun($branchId, $id, $status, $instanceId);
            },
        ];
    }

    // ------------------------------------------------------------ pay changes

    /** Filters: staff_id, status, change_kind, run_id. HR sees all; others their scope units' people; staff their own. */
    public function changes(array $actor, array $filters): array
    {
        $this->assertFacReady($actor);
        $where = [];
        foreach (['staff_id', 'run_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $where[$k] = $v;
            }
        }
        if (in_array($filters['status'] ?? null, ['draft', 'in_approval', 'approved', 'applied', 'cancelled', 'rejected'], true)) {
            $where['status'] = $filters['status'];
        }
        if (in_array($filters['change_kind'] ?? null, ['increment', 'promotion', 'fixation', 'revision', 'manual', 'stepping_up'], true)) {
            $where['change_kind'] = $filters['change_kind'];
        }
        if (!$this->isHr($actor)) {
            if (!isset($where['staff_id'])) {
                throw UniversityException::validation(['staff_id' => 'Choose a person.']);
            }
            $this->requireProfile($actor, $where['staff_id']);
        }

        return array_map(fn ($c) => $this->presentChange($c), $this->model->payChanges($actor['branch_id'], $where));
    }

    public function change(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        $c = $this->requireChange($actor, $id);
        $this->requireProfile($actor, (int) $c['staff_id']);

        return $this->presentChange($this->joined($actor, $id));
    }

    /**
     * {staff_id, change_kind (manual | fixation | stepping_up), effective_date, to_level_id?, to_cell_no?, to_basic? (no level), to_designation_id?, to_stage?,
     *  next_increment_date?, reason, order_no?, order_date?} — HR; a draft until sent for approval.
     */
    public function createChange(array $actor, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $branch = $actor['branch_id'];
        $this->assertFacLive($branch);
        $p = $this->requireProfile($actor, $input['staff_id'] ?? null);
        $errors = [];
        $row = ['change_kind' => $this->choice($input['change_kind'] ?? null, ['manual', 'fixation', 'stepping_up'], 'change_kind', $errors, 'manual', 'Kind'),
            'effective_date' => $this->date($input['effective_date'] ?? null, 'effective_date', $errors, true, 'Effective date'),
            'reason' => $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason'),
            'order_no' => $this->text($input['order_no'] ?? null, 100, 'order_no', $errors, false, 'Order number'),
            'order_date' => $this->date($input['order_date'] ?? null, 'order_date', $errors, false, 'Order date'),
            'next_increment_date' => $this->date($input['next_increment_date'] ?? null, 'next_increment_date', $errors, false, 'Next increment date'),
            'to_stage' => ($input['to_stage'] ?? null) === null ? null : $this->intIn($input['to_stage'], 1, 6, 'to_stage', $errors, 'Academic stage'),
            'to_designation_id' => null, 'to_level_id' => null, 'to_cell_id' => null];
        if (($input['to_designation_id'] ?? null) !== null) {
            $d = ($did = self::id($input['to_designation_id'])) === null ? null : $this->model->designation($branch, $did);
            $d === null ? $errors['to_designation_id'] = 'Choose a designation.' : $row['to_designation_id'] = (int) $d['id'];
        }
        $settings = $this->facSettings($branch);
        if (($input['to_level_id'] ?? null) !== null) {
            $level = ($lid = self::id($input['to_level_id'])) === null ? null : $this->levelRow($branch, $lid);
            if ($level === null || $level['matrix_version'] !== $settings['matrix_version']) {
                $errors['to_level_id'] = 'Choose a pay level of matrix ' . $settings['matrix_version'] . '.';
            } else {
                $cellNo = $this->intIn($input['to_cell_no'] ?? null, 1, 60, 'to_cell_no', $errors, 'Cell');
                $cell = $cellNo === null ? null : $this->model->cellByNo((int) $level['id'], $cellNo);
                if ($cellNo !== null && $cell === null) {
                    $errors['to_cell_no'] = 'Level ' . $level['code'] . ' has no cell ' . $cellNo . '.';
                } elseif ($cell !== null) {
                    $row['to_level_id'] = (int) $level['id'];
                    $row['to_cell_id'] = (int) $cell['id'];
                    $row['to_basic'] = $cell['amount'];
                }
            }
        } else {
            $paise = self::paise($input['to_basic'] ?? null);
            $paise === null ? $errors['to_basic'] = 'New basic pay is required when no pay level is given.' : $row['to_basic'] = self::rupees($paise);
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($row['effective_date'] < $p['appointment_date']) {
            throw UniversityException::validation(['effective_date' => 'The effective date is before the appointment date.']);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $p, $row) {
            $this->model->lockSettings($branch);
            $p = $this->model->profile($branch, (int) $p['staff_id'], true);
            if ($p['status'] !== 'active') {
                throw UniversityException::conflict('The person has separated.', 'PROFILE_SEPARATED');
            }
            if ($this->model->openChangeCount((int) $p['staff_id']) > 0) {
                throw UniversityException::conflict('The person has a pay change that is not applied yet; finish or cancel it first.', 'OPEN_PAY_CHANGE');
            }
            if (self::dbPaise($row['to_basic']) === self::dbPaise($p['basic_pay']) && (int) $row['to_cell_id'] === (int) $p['cell_id'] && $row['to_designation_id'] === null && $row['to_stage'] === null) {
                throw UniversityException::validation(['to_basic' => 'Nothing changes: same cell and basic pay.']);
            }

            return $this->model->insert(UniversityFacultyModel::PAY_CHANGES, $row + ['fk_branchID' => $branch, 'staff_id' => (int) $p['staff_id'], 'from_level_id' => $p['level_id'],
                'from_cell_id' => $p['cell_id'], 'from_basic' => $p['basic_pay'], 'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['staff_id' => (int) $p['staff_id']], 'Pay change drafted');

        return $this->change($actor, $id);
    }

    /** Sends a draft manual change to M4 (uni_fac_pay_change). */
    public function submitChange(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $this->needWorkflow();
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $this->model->lockSettings($branch);
            $c = $this->requireChange($actor, $id, true);
            if ($c['status'] !== 'draft' || $c['run_id'] !== null || $c['cas_application_id'] !== null) {
                throw UniversityException::conflict('Only a draft manual pay change can be sent for approval.', 'INVALID_STATUS');
            }
            $p = $this->model->profile($branch, (int) $c['staff_id']);
            $staff = $this->model->staff($branch, (int) $c['staff_id']);
            $this->sendOrResubmit($actor, 'uni_fac_pay_change', $id, $c['workflow_instance_id'], $this->approvalUnit($branch, $p), $c['to_basic'],
                mb_substr(self::personName($staff ?? []) . ' ' . $c['change_kind'], 0, 60), UniversityFacultyModel::PAY_CHANGES);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Pay change sent for approval');

        return $this->change($actor, $id);
    }

    /** {reason} — a draft, or an approved change not applied yet. HR. */
    public function cancelChange(array $actor, int $id, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $reason) {
            $this->model->lockSettings($actor['branch_id']);
            $c = $this->requireChange($actor, $id, true);
            if (!in_array($c['status'], ['draft', 'approved'], true) || $c['run_id'] !== null) {
                throw UniversityException::conflict('Only a draft or approved (not applied) change outside a run can be cancelled; a run is cancelled as a whole.', 'INVALID_STATUS');
            }
            $this->model->update(UniversityFacultyModel::PAY_CHANGES, ['id' => $id], ['status' => 'cancelled', 'reason' => mb_substr(trim(($c['reason'] ?? '') . ' | Cancelled: ' . $reason), 0, 500)]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason], 'Pay change cancelled');

        return $this->change($actor, $id);
    }

    /** POST pay-changes/apply-due — applies every approved change whose date has come (also run daily). HR. */
    public function applyDue(array $actor): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $this->assertFacLive($actor['branch_id']);
        $result = $this->model->transaction(function () use ($actor) {
            $this->model->lockSettings($actor['branch_id']);

            return $this->applyDueChanges($actor);
        });
        if ($result['applied'] > 0 || $result['skipped'] !== []) {
            $this->log($actor, 'UPDATE', $actor['branch_id'], [], $result, 'Due pay changes applied');
        }

        return $result;
    }

    /**
     * Arrears of a back-dated change: for every paid legacy payslip from the effective month whose basic is below the new basic, the difference (pro rata in the
     * first month) and the DA on it at that month's rate. Paid through the old payroll by hand (U11-Q3).
     */
    public function arrears(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $c = $this->requireChange($actor, $id);
        if (!in_array($c['status'], ['approved', 'applied'], true)) {
            throw UniversityException::conflict('Arrears exist only for an approved or applied change.', 'INVALID_STATUS');
        }
        $to = self::dbPaise($c['to_basic']);
        $from = self::dbPaise($c['from_basic']);
        $months = [];
        $totBasic = 0;
        $totDa = 0;
        foreach ($this->model->paidPayslips((int) $c['staff_id'], substr($c['effective_date'], 0, 7)) as $key => $slip) {
            $paidBasic = self::dbPaise($slip['basic']) ?: $from;
            if ($paidBasic >= $to) {
                continue;
            }
            [$y, $m] = array_map('intval', explode('-', $key));
            $days = (int) date('t', mktime(0, 0, 0, $m, 1, $y));
            $fraction = 1.0;
            if ($key === substr($c['effective_date'], 0, 7)) {
                $fraction = ($days - (int) substr($c['effective_date'], 8, 2) + 1) / $days;
            }
            $basic = (int) round(($to - $paidBasic) * $fraction);
            $da = $this->model->daRateOn($actor['branch_id'], $key . '-01');
            $daAmount = $da === null ? 0 : self::percentOf($basic, (string) $da['percent']);
            $months[] = ['month' => $key, 'paid_basic' => self::rupees($paidBasic), 'due_basic' => self::rupees($to), 'days_fraction' => round($fraction, 4),
                'basic_arrears' => self::rupees($basic), 'da_percent' => $da['percent'] ?? null, 'da_arrears' => self::rupees($daAmount), 'total' => self::rupees($basic + $daAmount)];
            $totBasic += $basic;
            $totDa += $daAmount;
        }

        return ['pay_change' => $this->presentChange($this->joined($actor, $id)), 'months' => $months,
            'total_basic' => self::rupees($totBasic), 'total_da' => self::rupees($totDa), 'total' => self::rupees($totBasic + $totDa),
            'note' => 'Basic pay and DA only; allowances that depend on basic (HRA and others) follow the old payroll rules and are not included.'];
    }

    public function decideChange(int $branchId, int $id, string $status, int $instanceId): void
    {
        $this->model->lockSettings($branchId);
        $c = $this->model->row(UniversityFacultyModel::PAY_CHANGES, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($c === null || $c['status'] !== 'in_approval') {
            return;
        }
        if ($status === 'approved') {
            $this->model->update(UniversityFacultyModel::PAY_CHANGES, ['id' => $id], ['status' => 'approved', 'workflow_instance_id' => $instanceId]);
            $this->applyChange($this->approverActor($branchId, $instanceId), $id);

            return;
        }
        $this->model->update(UniversityFacultyModel::PAY_CHANGES, ['id' => $id], ['status' => $status === 'rejected' ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId]);
    }

    // ---------------------------------------------------------- increment runs

    public function runs(array $actor, array $filters): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $where = ['fk_branchID' => $actor['branch_id']];
        if (in_array($filters['status'] ?? null, ['draft', 'in_approval', 'approved', 'rejected', 'cancelled'], true)) {
            $where['status'] = $filters['status'];
        }

        return array_map(fn ($r) => $this->presentRun($r), $this->model->rows(UniversityFacultyModel::RUNS, $where, 'run_date DESC, id DESC'));
    }

    public function run(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $r = $this->requireRun($actor, $id);

        return $this->presentRun($r) + ['changes' => array_map(fn ($c) => $this->presentChange($c), $this->model->payChanges($actor['branch_id'], ['run_id' => $id]))];
    }

    /** {run_kind: increment, run_date} or {run_kind: revision, run_date, matrix_version_to, fitment_factor} — who is due and who is left out, nothing saved. */
    public function preview(array $actor, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $this->assertFacLive($actor['branch_id']);
        $spec = $this->runSpec($actor, $input);

        return $spec + $this->compute($actor, $spec);
    }

    /** Same input as preview; saves a draft run with one pay change per person due. */
    public function createRun(array $actor, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $branch = $actor['branch_id'];
        $this->assertFacLive($branch);
        $spec = $this->runSpec($actor, $input);
        $errors = [];
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $spec, $remarks) {
            $this->model->lockSettings($branch);
            foreach (['draft', 'in_approval', 'approved'] as $live) {
                if ($this->model->count(UniversityFacultyModel::RUNS, ['fk_branchID' => $branch, 'run_kind' => $spec['run_kind'], 'run_date' => $spec['run_date'], 'status' => $live]) > 0) {
                    throw UniversityException::conflict('There is already a ' . $spec['run_kind'] . ' run for ' . $spec['run_date'] . ' (' . $live . ').', 'RUN_EXISTS');
                }
            }
            $result = $this->compute($actor, $spec);
            if ($result['due'] === []) {
                throw UniversityException::conflict('Nobody is due on ' . $spec['run_date'] . '.', 'NOTHING_DUE');
            }
            $runId = $this->model->insert(UniversityFacultyModel::RUNS, ['fk_branchID' => $branch, 'run_kind' => $spec['run_kind'], 'run_date' => $spec['run_date'],
                'matrix_version_to' => $spec['matrix_version_to'] ?? null, 'fitment_factor' => $spec['fitment_factor'] ?? null, 'item_count' => count($result['due']),
                'remarks' => $remarks, 'created_by' => (int) $actor['id']]);
            foreach ($result['due'] as $d) {
                $this->model->insert(UniversityFacultyModel::PAY_CHANGES, ['fk_branchID' => $branch, 'staff_id' => $d['staff_id'], 'change_kind' => $spec['run_kind'],
                    'effective_date' => $d['effective_date'], 'from_level_id' => $d['from_level_id'], 'from_cell_id' => $d['from_cell_id'], 'from_basic' => $d['from_basic'],
                    'to_level_id' => $d['to_level_id'], 'to_cell_id' => $d['to_cell_id'], 'to_basic' => $d['to_basic'], 'next_increment_date' => $d['next_increment_date'],
                    'reason' => $spec['run_kind'] === 'increment' ? 'Annual increment' : 'Pay revision to ' . $spec['matrix_version_to'] . ' (fitment ' . $spec['fitment_factor'] . ')',
                    'run_id' => $runId, 'created_by' => (int) $actor['id']]);
            }

            return $runId;
        });
        $this->log($actor, 'CREATE', $id, [], $spec, 'Increment / revision run drafted');

        return $this->run($actor, $id);
    }

    public function submitRun(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $this->needWorkflow();
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $this->model->lockSettings($branch);
            $r = $this->requireRun($actor, $id, true);
            if ($r['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft run can be sent for approval.', 'INVALID_STATUS');
            }
            $unit = $this->model->rootUnitId($branch);
            if ($unit === null) {
                throw UniversityException::conflict('Create the university org unit tree first (approvals need a unit).', 'NO_ORG_UNIT');
            }
            $increase = 0;
            foreach ($this->model->rows(UniversityFacultyModel::PAY_CHANGES, ['run_id' => $id], 'id ASC') as $c) {
                $increase += self::dbPaise($c['to_basic']) - self::dbPaise($c['from_basic']);
            }
            $this->sendOrResubmit($actor, 'uni_fac_increment_run', $id, $r['workflow_instance_id'], $unit, self::rupees(max(0, $increase)),
                mb_substr(ucfirst($r['run_kind']) . ' ' . $r['run_date'] . ' (' . $r['item_count'] . ')', 0, 60), UniversityFacultyModel::RUNS);
            $this->model->update(UniversityFacultyModel::PAY_CHANGES, ['run_id' => $id, 'status' => 'draft'], ['status' => 'in_approval']);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Run sent for approval');

        return $this->run($actor, $id);
    }

    public function cancelRun(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $this->model->transaction(function () use ($actor, $id) {
            $this->model->lockSettings($actor['branch_id']);
            $r = $this->requireRun($actor, $id, true);
            if ($r['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft run can be cancelled (withdraw it from approval first).', 'INVALID_STATUS');
            }
            $this->model->update(UniversityFacultyModel::RUNS, ['id' => $id], ['status' => 'cancelled', 'decided_at' => ($this->now)()]);
            $this->model->update(UniversityFacultyModel::PAY_CHANGES, ['run_id' => $id], ['status' => 'cancelled']);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'cancelled'], 'Run cancelled');

        return $this->run($actor, $id);
    }

    public function decideRun(int $branchId, int $id, string $status, int $instanceId): void
    {
        $this->model->lockSettings($branchId);
        $r = $this->model->row(UniversityFacultyModel::RUNS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($r === null || $r['status'] !== 'in_approval') {
            return;
        }
        if ($status === 'approved') {
            $this->model->update(UniversityFacultyModel::RUNS, ['id' => $id], ['status' => 'approved', 'workflow_instance_id' => $instanceId, 'decided_at' => ($this->now)()]);
            $this->model->update(UniversityFacultyModel::PAY_CHANGES, ['run_id' => $id, 'status' => 'in_approval'], ['status' => 'approved']);
            if ($r['run_kind'] === 'revision' && $r['matrix_version_to'] !== null) {
                $this->model->update(UniversityFacultyModel::SETTINGS, ['fk_branchID' => $branchId], ['matrix_version' => $r['matrix_version_to']]);
            }
            $this->applyDueChanges($this->approverActor($branchId, $instanceId));

            return;
        }
        $final = $status === 'rejected';
        $this->model->update(UniversityFacultyModel::RUNS, ['id' => $id], ['status' => $final ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId, 'decided_at' => $final ? ($this->now)() : null]);
        $this->model->update(UniversityFacultyModel::PAY_CHANGES, ['run_id' => $id, 'status' => 'in_approval'], ['status' => $final ? 'rejected' : 'draft']);
    }

    // ---------------------------------------------------------------- helpers

    private function runSpec(array $actor, array $input): array
    {
        $errors = [];
        $s = $this->facSettings($actor['branch_id']);
        $kind = $this->choice($input['run_kind'] ?? null, ['increment', 'revision'], 'run_kind', $errors, 'increment', 'Run kind');
        $date = $this->date($input['run_date'] ?? null, 'run_date', $errors, true, 'Run date');
        $spec = ['run_kind' => $kind, 'run_date' => $date];
        if ($kind === 'increment' && $date !== null) {
            $md = substr($date, 5);
            if ($s['increment_rule'] === 'cpc7' && !in_array($md, ['01-01', '07-01'], true)) {
                $errors['run_date'] = 'Under the 7th CPC rule increments fall on 1 January or 1 July.';
            } elseif ($s['increment_rule'] === 'single' && $md !== $s['single_increment_md']) {
                $errors['run_date'] = 'The increment date is ' . $s['single_increment_md'] . ' each year.';
            }
        }
        if ($kind === 'revision') {
            $spec['matrix_version_to'] = $this->text($input['matrix_version_to'] ?? null, 20, 'matrix_version_to', $errors, true, 'New matrix version');
            $spec['fitment_factor'] = $this->decimal($input['fitment_factor'] ?? null, 3, '10', 'fitment_factor', $errors, true, 'Fitment factor');
            if ($spec['matrix_version_to'] !== null && $spec['matrix_version_to'] === $s['matrix_version']) {
                $errors['matrix_version_to'] = 'Choose a new matrix version (the one in force is ' . $s['matrix_version'] . ').';
            } elseif ($spec['matrix_version_to'] !== null && $this->model->levels($actor['branch_id'], $spec['matrix_version_to']) === []) {
                $errors['matrix_version_to'] = 'Matrix ' . $spec['matrix_version_to'] . ' has no levels yet.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $spec;
    }

    /** @return array{due: list<array>, excluded: list<array>} */
    private function compute(array $actor, array $spec): array
    {
        $branch = $actor['branch_id'];
        $due = [];
        $excluded = [];
        $newLevels = [];
        if ($spec['run_kind'] === 'revision') {
            foreach ($this->model->levels($branch, $spec['matrix_version_to']) as $l) {
                $newLevels[$l['code']] = $l;
            }
        }
        foreach ($this->model->profiles($branch, ['status' => 'active']) as $p) {
            $sid = (int) $p['staff_id'];
            $who = ['staff_id' => $sid, 'name' => self::personName($p), 'employee_id' => $p['employee_id']];
            if ($p['cell_id'] === null) {
                if ($spec['run_kind'] === 'revision' || ($p['employment_type'] === 'regular' && $p['next_increment_date'] !== null && $p['next_increment_date'] <= $spec['run_date'])) {
                    $excluded[] = $who + ['reason' => 'No pay cell (consolidated pay)'];
                }
                continue;
            }
            if ($spec['run_kind'] === 'increment') {
                if ($p['employment_type'] !== 'regular' || $p['next_increment_date'] === null || $p['next_increment_date'] > $spec['run_date']) {
                    continue;
                }
                $date = $p['next_increment_date'];
                if ($this->model->incrementWithheld($sid, $date)) {
                    $excluded[] = $who + ['reason' => 'Increment withheld (penalty)'];
                    continue;
                }
                if ($this->model->openChangeCount($sid) > 0) {
                    $excluded[] = $who + ['reason' => 'Another pay change is not applied yet'];
                    continue;
                }
                $next = $this->nextCell((int) $p['cell_id']);
                if ($next === null) {
                    $excluded[] = $who + ['reason' => 'At the last cell of level ' . $p['level_code'] . ' (stagnation)'];
                    continue;
                }
                $due[] = $who + ['effective_date' => $date, 'from_level_id' => (int) $p['level_id'], 'from_cell_id' => (int) $p['cell_id'], 'from_cell_no' => (int) $p['cell_no'],
                    'from_basic' => $p['basic_pay'], 'to_level_id' => (int) $p['level_id'], 'to_cell_id' => (int) $next['id'], 'to_cell_no' => (int) $next['cell_no'],
                    'to_basic' => $next['amount'], 'next_increment_date' => self::addYearsExact($date, 1)];
                continue;
            }
            $target = $newLevels[$p['level_code']] ?? null;
            if ($target === null) {
                $excluded[] = $who + ['reason' => 'Level ' . $p['level_code'] . ' does not exist in ' . $spec['matrix_version_to']];
                continue;
            }
            if ($this->model->openChangeCount($sid) > 0) {
                $excluded[] = $who + ['reason' => 'Another pay change is not applied yet'];
                continue;
            }
            $wanted = (int) round(self::dbPaise($p['basic_pay']) * (float) $spec['fitment_factor'] / 100) * 100;
            $cell = $this->cellAtLeast((int) $target['id'], $wanted);
            if ($cell === null) {
                $excluded[] = $who + ['reason' => 'Fitted pay ' . self::rupees($wanted) . ' is above the last cell of level ' . $target['code']];
                continue;
            }
            $due[] = $who + ['effective_date' => $spec['run_date'], 'from_level_id' => (int) $p['level_id'], 'from_cell_id' => (int) $p['cell_id'], 'from_cell_no' => (int) $p['cell_no'],
                'from_basic' => $p['basic_pay'], 'to_level_id' => (int) $target['id'], 'to_cell_id' => (int) $cell['id'], 'to_cell_no' => (int) $cell['cell_no'], 'to_basic' => $cell['amount'],
                'next_increment_date' => null];
        }

        return ['due' => $due, 'excluded' => $excluded];
    }

    /** Submits to M4, or resubmits a returned instance; sets the document's status to in_approval. */
    private function sendOrResubmit(array $actor, string $type, int $id, $instanceId, int $unit, string $amount, string $ref, string $table): void
    {
        if ($instanceId !== null && ($this->workflow->instanceDetail($actor, (int) $instanceId)['status'] ?? null) === 'returned') {
            $this->workflow->resubmit($actor, (int) $instanceId, ['amount' => $amount]);
            $this->model->update($table, ['id' => $id], ['status' => 'in_approval']);

            return;
        }
        $i = $this->workflow->submit($actor, ['document_type' => $type, 'document_id' => $id, 'org_unit_id' => $unit, 'amount' => $amount, 'document_ref' => $ref], true);
        $this->model->update($table, ['id' => $id], ['status' => 'in_approval', 'workflow_instance_id' => (int) $i['id']]);
    }

    private function needWorkflow(): void
    {
        if ($this->workflow === null) {
            throw new RuntimeException('Workflow engine not configured.');
        }
    }

    private function requireChange(array $actor, int $id, bool $lock = false): array
    {
        $c = $this->model->row(UniversityFacultyModel::PAY_CHANGES, ['id' => $id, 'fk_branchID' => $actor['branch_id']], $lock);
        if ($c === null) {
            throw UniversityException::notFound('Pay change not found.');
        }

        return $c;
    }

    private function requireRun(array $actor, int $id, bool $lock = false): array
    {
        $r = $this->model->row(UniversityFacultyModel::RUNS, ['id' => $id, 'fk_branchID' => $actor['branch_id']], $lock);
        if ($r === null) {
            throw UniversityException::notFound('Run not found.');
        }

        return $r;
    }

    private function joined(array $actor, int $id): array
    {
        foreach ($this->model->payChanges($actor['branch_id'], ['staff_id' => (int) $this->requireChange($actor, $id)['staff_id']]) as $c) {
            if ((int) $c['id'] === $id) {
                return $c;
            }
        }
        throw UniversityException::notFound('Pay change not found.');
    }

    private function presentChange(array $c): array
    {
        return ['id' => (int) $c['id'], 'staff_id' => (int) $c['staff_id'], 'name' => isset($c['name']) ? self::personName($c) : null, 'employee_id' => $c['employee_id'] ?? null,
            'change_kind' => $c['change_kind'], 'effective_date' => $c['effective_date'],
            'from' => ['level_id' => $c['from_level_id'] === null ? null : (int) $c['from_level_id'], 'level_code' => $c['from_level_code'] ?? null,
                'cell_no' => isset($c['from_cell_no']) ? (int) $c['from_cell_no'] : null, 'basic' => $c['from_basic']],
            'to' => ['level_id' => $c['to_level_id'] === null ? null : (int) $c['to_level_id'], 'level_code' => $c['to_level_code'] ?? null,
                'cell_no' => isset($c['to_cell_no']) ? (int) $c['to_cell_no'] : null, 'basic' => $c['to_basic'],
                'designation_id' => $c['to_designation_id'] === null ? null : (int) $c['to_designation_id'], 'stage' => $c['to_stage'] === null ? null : (int) $c['to_stage']],
            'increase' => self::rupees(self::dbPaise($c['to_basic']) - self::dbPaise($c['from_basic'])), 'next_increment_date' => $c['next_increment_date'],
            'reason' => $c['reason'], 'order_no' => $c['order_no'], 'order_date' => $c['order_date'], 'status' => $c['status'],
            'run_id' => $c['run_id'] === null ? null : (int) $c['run_id'], 'cas_application_id' => $c['cas_application_id'] === null ? null : (int) $c['cas_application_id'],
            'workflow_instance_id' => $c['workflow_instance_id'] === null ? null : (int) $c['workflow_instance_id'], 'applied_at' => $c['applied_at'], 'created_at' => $c['created_at']];
    }

    private function presentRun(array $r): array
    {
        return ['id' => (int) $r['id'], 'run_kind' => $r['run_kind'], 'run_date' => $r['run_date'], 'matrix_version_to' => $r['matrix_version_to'], 'fitment_factor' => $r['fitment_factor'],
            'status' => $r['status'], 'item_count' => (int) $r['item_count'], 'remarks' => $r['remarks'],
            'workflow_instance_id' => $r['workflow_instance_id'] === null ? null : (int) $r['workflow_instance_id'], 'created_at' => $r['created_at'], 'decided_at' => $r['decided_at']];
    }
}
