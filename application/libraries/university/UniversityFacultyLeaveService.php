<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultySupport.php';

/**
 * U11a long leave (U11-Q9): study leave, sabbatical, extraordinary leave
 * (with or without medical certificate), deputation and lien, approved
 * through M4 uni_fac_special_leave. Leave that does not count for increment
 * moves the next increment date by its days; day-to-day leave stays in the
 * old leave module.
 */
class UniversityFacultyLeaveService
{
    use UniversityFacultySupport;

    /** Defaults per kind: counts for increment, seniority, pension. */
    private const COUNTS = ['study' => [1, 1, 1], 'sabbatical' => [1, 1, 1], 'eol_mc' => [1, 1, 1], 'eol' => [0, 1, 0], 'deputation' => [1, 1, 1], 'lien' => [0, 1, 0]];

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
            'uni_fac_special_leave' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, $today, $now))->decide($branchId, $id, $status, $instanceId);
            },
        ];
    }

    /** Filters: staff_id, status, leave_kind, on_date. */
    public function leaves(array $actor, array $filters, bool $mine = false): array
    {
        $this->assertFacReady($actor);
        $where = [];
        if ($mine) {
            $where['staff_id'] = (int) $this->ownProfile($actor)['staff_id'];
        } elseif (($sid = self::id($filters['staff_id'] ?? null)) !== null) {
            $this->requireProfile($actor, $sid);
            $where['staff_id'] = $sid;
        }
        if (in_array($filters['status'] ?? null, ['draft', 'in_approval', 'approved', 'rejected', 'cancelled', 'returned_to_duty'], true)) {
            $where['status'] = $filters['status'];
        }
        if (array_key_exists($filters['leave_kind'] ?? '', self::COUNTS)) {
            $where['leave_kind'] = $filters['leave_kind'];
        }
        $errors = [];
        if (($d = $this->date($filters['on_date'] ?? null, 'on_date', $errors, false)) !== null) {
            $where['on_date'] = $d;
        }
        $units = $this->isHr($actor) || isset($where['staff_id']) ? null : $this->scopeUnits($actor);

        return array_values(array_map(fn ($l) => $this->present($l), array_filter($this->model->leaves($actor['branch_id'], $where),
            static fn ($l) => $units === null || ($l['org_unit_id'] !== null && in_array((int) $l['org_unit_id'], $units, true)))));
    }

    public function leave(array $actor, int $id): array
    {
        $this->assertFacReady($actor);

        return $this->present($this->joined($actor, $this->requireLeave($actor, $id)));
    }

    /**
     * {staff_id? (HR; default yourself), leave_kind, from_date, to_date, purpose, host_institution?, bond_amount?, bond_years?, counts_increment?, counts_seniority?, counts_pension?}
     * The counts default by kind (extraordinary leave without a medical certificate and lien do not count for increment or pension); only HR may change them.
     */
    public function create(array $actor, array $input): array
    {
        $this->assertFacReady($actor);
        $branch = $actor['branch_id'];
        $this->assertFacLive($branch);
        $p = ($input['staff_id'] ?? null) === null ? $this->ownProfile($actor) : $this->requireProfile($actor, $input['staff_id']);
        if (!$this->isHr($actor) && !$this->isSelf($actor, (int) $p['staff_id'])) {
            throw new UniversityException(403, 'Only HR or the staff member can apply for long leave.', 'FORBIDDEN');
        }
        $row = $this->validate($actor, $p, $input, 0);
        $id = $this->model->transaction(function () use ($actor, $branch, $p, $row) {
            $this->model->lockSettings($branch);
            $this->assertRules($branch, $p, $row, 0);

            return $this->model->insert(UniversityFacultyModel::LEAVES, $row + ['fk_branchID' => $branch, 'staff_id' => (int) $p['staff_id'], 'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['staff_id' => (int) $p['staff_id']], 'Long leave drafted');

        return $this->leave($actor, $id);
    }

    /** Same fields; a draft only. */
    public function update(array $actor, int $id, array $input): array
    {
        $this->assertFacReady($actor);
        $l = $this->requireLeave($actor, $id);
        $this->assertOwnerOrHr($actor, $l);
        if ($l['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft can be changed.', 'INVALID_STATUS');
        }
        $p = $this->model->profile($actor['branch_id'], (int) $l['staff_id']);
        $row = $this->validate($actor, $p, $input + $l, $id);
        $this->model->transaction(function () use ($actor, $p, $row, $id) {
            $this->model->lockSettings($actor['branch_id']);
            $this->assertRules($actor['branch_id'], $p, $row, $id);
            $this->model->update(UniversityFacultyModel::LEAVES, ['id' => $id], $row);
        });
        $this->log($actor, 'UPDATE', $id, $l, $row, 'Long leave updated');

        return $this->leave($actor, $id);
    }

    public function submit(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        if ($this->workflow === null) {
            throw new RuntimeException('Workflow engine not configured.');
        }
        $branch = $actor['branch_id'];
        $l = $this->requireLeave($actor, $id);
        $this->assertOwnerOrHr($actor, $l);
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $this->model->lockSettings($branch);
            $l = $this->model->row(UniversityFacultyModel::LEAVES, ['id' => $id], true);
            if ($l['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft can be sent for approval.', 'INVALID_STATUS');
            }
            $p = $this->model->profile($branch, (int) $l['staff_id']);
            $this->assertRules($branch, $p, $l, $id);
            $staff = $this->model->staff($branch, (int) $l['staff_id']);
            if ($l['workflow_instance_id'] !== null && ($this->workflow->instanceDetail($actor, (int) $l['workflow_instance_id'])['status'] ?? null) === 'returned') {
                $this->workflow->resubmit($actor, (int) $l['workflow_instance_id'], []);
                $this->model->update(UniversityFacultyModel::LEAVES, ['id' => $id], ['status' => 'in_approval']);

                return;
            }
            $i = $this->workflow->submit($actor, ['document_type' => 'uni_fac_special_leave', 'document_id' => $id, 'org_unit_id' => $this->approvalUnit($branch, $p),
                'document_ref' => mb_substr(self::personName($staff ?? []) . ' ' . $l['leave_kind'] . ' ' . $l['from_date'], 0, 60)], true);
            $this->model->update(UniversityFacultyModel::LEAVES, ['id' => $id], ['status' => 'in_approval', 'workflow_instance_id' => (int) $i['id']]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Long leave sent for approval');

        return $this->leave($actor, $id);
    }

    public function cancel(array $actor, int $id): array
    {
        $this->assertFacReady($actor);
        $l = $this->requireLeave($actor, $id);
        $this->assertOwnerOrHr($actor, $l);
        if ($l['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft can be cancelled (withdraw it from approval first).', 'INVALID_STATUS');
        }
        $this->model->update(UniversityFacultyModel::LEAVES, ['id' => $id], ['status' => 'cancelled']);
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'cancelled'], 'Long leave cancelled');

        return $this->leave($actor, $id);
    }

    /** {actual_return} — HR records the return to duty; the increment date follows the days actually taken. */
    public function recordReturn(array $actor, int $id, array $input): array
    {
        $this->assertFacReady($actor);
        $this->assertHr($actor);
        $errors = [];
        $date = $this->date($input['actual_return'] ?? null, 'actual_return', $errors, true, 'Return date');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $date) {
            $this->model->lockSettings($actor['branch_id']);
            $l = $this->model->row(UniversityFacultyModel::LEAVES, ['id' => $id, 'fk_branchID' => $actor['branch_id']], true);
            if ($l === null || $l['status'] !== 'approved') {
                throw UniversityException::conflict('Only approved leave can be closed with a return date.', 'INVALID_STATUS');
            }
            if ($date <= $l['from_date'] || $date > ($this->today)()) {
                throw UniversityException::validation(['actual_return' => 'The return date is after the start of the leave and not in the future.']);
            }
            $p = $this->model->profile($actor['branch_id'], (int) $l['staff_id'], true);
            $update = ['status' => 'returned_to_duty', 'actual_return' => $date];
            if ((int) $l['counts_increment'] === 0 && (int) $l['increment_shift_days'] > 0 && $p['next_increment_date'] !== null) {
                $taken = self::daysBetween($l['from_date'], $date);
                $diff = $taken - (int) $l['increment_shift_days'];
                if ($diff !== 0) {
                    $this->model->update(UniversityFacultyModel::PROFILES, ['staff_id' => (int) $p['staff_id']], ['next_increment_date' => self::addDays($p['next_increment_date'], $diff)]);
                    $update['increment_shift_days'] = max(0, $taken);
                }
            }
            $this->model->update(UniversityFacultyModel::LEAVES, ['id' => $id], $update);
            $this->addEvent($actor, $p, 'leave_return', $date, ['special_leave_id' => $id, 'detail' => 'Returned from ' . str_replace('_', ' ', $l['leave_kind']) . ' leave.']);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'approved'], ['status' => 'returned_to_duty', 'actual_return' => $date], 'Return from long leave recorded');

        return $this->leave($actor, $id);
    }

    public function decide(int $branchId, int $id, string $status, int $instanceId): void
    {
        $this->model->lockSettings($branchId);
        $l = $this->model->row(UniversityFacultyModel::LEAVES, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($l === null || $l['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->update(UniversityFacultyModel::LEAVES, ['id' => $id], ['status' => $status === 'rejected' ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId]);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $p = $this->model->profile($branchId, (int) $l['staff_id'], true);
        $update = ['status' => 'approved', 'workflow_instance_id' => $instanceId];
        if ((int) $l['counts_increment'] === 0 && $p['next_increment_date'] !== null && $l['from_date'] < $p['next_increment_date']) {
            $days = self::daysBetween($l['from_date'], $l['to_date']) + 1;
            $this->model->update(UniversityFacultyModel::PROFILES, ['staff_id' => (int) $p['staff_id']], ['next_increment_date' => self::addDays($p['next_increment_date'], $days)]);
            $update['increment_shift_days'] = $days;
        }
        $this->model->update(UniversityFacultyModel::LEAVES, ['id' => $id], $update);
        $this->addEvent($actor, $p, 'long_leave', $l['from_date'], ['special_leave_id' => $id,
            'detail' => mb_substr(str_replace('_', ' ', $l['leave_kind']) . ' leave ' . $l['from_date'] . ' to ' . $l['to_date'] . ': ' . $l['purpose']
                . ((int) $l['counts_increment'] === 0 ? ' (does not count for increment' . (isset($update['increment_shift_days']) ? '; next increment moved by ' . $update['increment_shift_days'] . ' days' : '') . ')' : ''), 0, 1000)]);
    }

    // ---------------------------------------------------------------- helpers

    private function validate(array $actor, array $p, array $input, int $id): array
    {
        $errors = [];
        $kind = $this->choice($input['leave_kind'] ?? null, array_keys(self::COUNTS), 'leave_kind', $errors, null, 'Kind');
        $row = ['leave_kind' => $kind, 'from_date' => $this->date($input['from_date'] ?? null, 'from_date', $errors, true, 'From'),
            'to_date' => $this->date($input['to_date'] ?? null, 'to_date', $errors, true, 'To'),
            'purpose' => $this->text($input['purpose'] ?? null, 500, 'purpose', $errors, true, 'Purpose'),
            'host_institution' => $this->text($input['host_institution'] ?? null, 200, 'host_institution', $errors, in_array($kind, ['deputation', 'lien'], true), 'Host institution'),
            'bond_amount' => ($input['bond_amount'] ?? null) === null || $input['bond_amount'] === '' ? null : (($b = self::paise($input['bond_amount'])) === null ? null : self::rupees($b)),
            'bond_years' => $this->decimal($input['bond_years'] ?? null, 1, '10', 'bond_years', $errors, false, 'Bond years')];
        if (($input['bond_amount'] ?? null) !== null && $input['bond_amount'] !== '' && $row['bond_amount'] === null) {
            $errors['bond_amount'] = 'Bond amount: up to 2 decimals.';
        }
        if (in_array($kind, ['study', 'sabbatical'], true) && $row['bond_years'] === null) {
            $errors['bond_years'] = 'Study leave and sabbatical need a bond (years to serve after return).';
        }
        if ($row['from_date'] !== null && $row['to_date'] !== null && $row['to_date'] < $row['from_date']) {
            $errors['to_date'] = 'The leave ends before it starts.';
        }
        if ($row['from_date'] !== null && $row['from_date'] < $p['appointment_date']) {
            $errors['from_date'] = 'The leave starts before the appointment date.';
        }
        $defaults = $kind === null ? [1, 1, 1] : self::COUNTS[$kind];
        foreach (['counts_increment', 'counts_seniority', 'counts_pension'] as $n => $k) {
            $given = array_key_exists($k, $input) && $input[$k] !== null && $input[$k] !== '' ? self::flag($input[$k]) : $defaults[$n];
            $kept = $id > 0 && ($old = $this->model->row(UniversityFacultyModel::LEAVES, ['id' => $id])) !== null && (int) $old[$k] === $given;
            if ($given !== $defaults[$n] && !$kept && !$this->isHr($actor)) {
                $errors[$k] = 'Only HR can change whether this leave counts.';
            }
            $row[$k] = $given;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    private function assertRules(int $branchId, array $p, array $row, int $id): void
    {
        if ($p['status'] !== 'active') {
            throw UniversityException::conflict('The person has separated.', 'PROFILE_SEPARATED');
        }
        if ($this->model->leaveOverlaps((int) $p['staff_id'], $row['from_date'], $row['to_date'], $id)) {
            throw UniversityException::conflict('Another long leave overlaps these dates.', 'LEAVE_OVERLAP');
        }
        if ($row['leave_kind'] === 'sabbatical') {
            $s = $this->facSettings($branchId);
            $years = self::yearsBetween($p['appointment_date'], $row['from_date']);
            if ($years < (int) $s['sabbatical_min_years']) {
                throw UniversityException::conflict('Sabbatical needs ' . $s['sabbatical_min_years'] . ' years of service (has ' . round($years, 1) . ').', 'SABBATICAL_SERVICE');
            }
            $gapFrom = self::addYearsExact($row['from_date'], -(int) $s['sabbatical_gap_years']);
            foreach ($this->model->rows(UniversityFacultyModel::LEAVES, ['staff_id' => (int) $p['staff_id'], 'leave_kind' => 'sabbatical'], 'from_date DESC') as $o) {
                if ((int) $o['id'] !== $id && in_array($o['status'], ['in_approval', 'approved', 'returned_to_duty'], true) && $o['to_date'] >= $gapFrom) {
                    throw UniversityException::conflict('There was a sabbatical within the last ' . $s['sabbatical_gap_years'] . ' years (' . $o['from_date'] . ').', 'SABBATICAL_GAP');
                }
            }
        }
    }

    private function assertOwnerOrHr(array $actor, array $l): void
    {
        if (!$this->isHr($actor) && !$this->isSelf($actor, (int) $l['staff_id'])) {
            throw new UniversityException(403, 'Only HR or the staff member can do this.', 'FORBIDDEN');
        }
    }

    private function requireLeave(array $actor, int $id): array
    {
        $l = $this->model->row(UniversityFacultyModel::LEAVES, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($l === null) {
            throw UniversityException::notFound('Long leave not found.');
        }
        $this->requireProfile($actor, (int) $l['staff_id']);

        return $l;
    }

    private function joined(array $actor, array $l): array
    {
        foreach ($this->model->leaves($actor['branch_id'], ['staff_id' => (int) $l['staff_id']]) as $r) {
            if ((int) $r['id'] === (int) $l['id']) {
                return $r;
            }
        }

        return $l;
    }

    private function present(array $l): array
    {
        $bondUntil = $l['bond_years'] === null ? null : self::addMonths($l['actual_return'] ?? self::addDays($l['to_date'], 1), (int) round((float) $l['bond_years'] * 12));

        return ['id' => (int) $l['id'], 'staff_id' => (int) $l['staff_id'], 'name' => isset($l['name']) ? self::personName($l) : null, 'employee_id' => $l['employee_id'] ?? null,
            'leave_kind' => $l['leave_kind'], 'from_date' => $l['from_date'], 'to_date' => $l['to_date'], 'days' => self::daysBetween($l['from_date'], $l['to_date']) + 1,
            'purpose' => $l['purpose'], 'host_institution' => $l['host_institution'], 'bond_amount' => $l['bond_amount'], 'bond_years' => $l['bond_years'], 'bond_until' => $bondUntil,
            'counts_increment' => (int) $l['counts_increment'] === 1, 'counts_seniority' => (int) $l['counts_seniority'] === 1, 'counts_pension' => (int) $l['counts_pension'] === 1,
            'increment_shift_days' => (int) $l['increment_shift_days'], 'status' => $l['status'], 'actual_return' => $l['actual_return'],
            'workflow_instance_id' => $l['workflow_instance_id'] === null ? null : (int) $l['workflow_instance_id'], 'created_at' => $l['created_at']];
    }
}
