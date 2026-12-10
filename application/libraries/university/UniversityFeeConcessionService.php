<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFeeSupport.php';

/**
 * U7 concessions and freeships (design
 * docs/university/E6_U7_Student_Finance_Design.html, U7-Q4). A grant of a
 * scheme to a student, for a range of semesters or one demand, through M4
 * uni_fee_concession when the scheme needs approval. While active it is kept
 * applied, line by line, as concession adjustments on the student's open
 * demands (also those raised later). A line never goes below zero: money
 * already paid beyond the new net goes to the student's advance. No voucher:
 * the income was never booked (cash basis).
 */
class UniversityFeeConcessionService
{
    use UniversityFeeSupport;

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

    public static function workflowListeners($model, callable $poster, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_fee_concession' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $poster, $today, $now): void {
                (new self($model, null, null, $poster, null, $today, $now))->decide($branchId, $id, $status, $instanceId);
            },
        ];
    }

    /** Filters: student_academic_id, scheme_id, status. */
    public function concessions(array $actor, array $filters): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeReader($actor);
        $where = [];
        foreach (['student_academic_id', 'scheme_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }
        if (in_array($filters['status'] ?? null, ['draft', 'in_approval', 'active', 'withdrawn', 'rejected'], true)) {
            $where['status'] = $filters['status'];
        }
        if (isset($where['student_academic_id'])) {
            $this->requireStudentRecord($actor, $where['student_academic_id']);
        } elseif (!$this->isFeeOfficer($actor) && !$this->isFinance($actor)) {
            throw UniversityException::validation(['student_academic_id' => 'Choose a student.']);
        }

        return array_map(fn ($c) => $this->present($c, false), $this->model->concessions($actor['branch_id'], $where));
    }

    public function concession(array $actor, int $id): array
    {
        $this->assertFeeReady($actor);

        return $this->present($this->requireGrant($actor, $id), true);
    }

    /**
     * {student_academic_id, scheme_id, from_semester?, to_semester?, demand_id?, reason, document_ref?}
     * A scheme without approval is active at once and applied; otherwise the grant waits as a draft until submitted. Fee office.
     */
    public function grant(array $actor, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $a = $this->requireStudentRecord($actor, $input['student_academic_id'] ?? null);
        $errors = [];
        $scheme = ($sid = self::id($input['scheme_id'] ?? null)) === null ? null : $this->model->scheme('concession', $branch, $sid);
        if ($scheme === null || $scheme['status'] !== 'active') {
            $errors['scheme_id'] = 'Choose an active concession scheme.';
        }
        $row = ['reason' => $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason'),
            'document_ref' => $this->text($input['document_ref'] ?? null, 200, 'document_ref', $errors, false, 'Document')];
        foreach (['from_semester', 'to_semester'] as $key) {
            $v = $input[$key] ?? null;
            $row[$key] = $v === null || $v === '' ? null : filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
            if ($row[$key] === false) {
                $errors[$key] = 'Semester: 1 to 20, or empty.';
            }
        }
        if (($row['from_semester'] ?? null) && ($row['to_semester'] ?? null) && $row['from_semester'] > $row['to_semester']) {
            $errors['to_semester'] = 'To semester must not be before from semester.';
        }
        $row['demand_id'] = ($input['demand_id'] ?? null) === null ? null : self::id($input['demand_id']);
        if ($row['demand_id'] !== null) {
            $d = $this->model->demand($branch, $row['demand_id']);
            if ($d === null || (int) $d['student_academic_id'] !== (int) $a['id']) {
                $errors['demand_id'] = 'Choose a demand of this student.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $a, $scheme, $row) {
            $this->model->lockFeeSettings($branch);
            $active = (int) $scheme['needs_approval'] === 0;
            $id = $this->model->insertConcession($row + ['fk_branchID' => $branch, 'scheme_id' => (int) $scheme['id'], 'student_id' => (int) $a['student_id'], 'student_academic_id' => (int) $a['id'],
                'status' => $active ? 'active' : 'draft', 'granted_by' => $active ? $actor['id'] : null, 'granted_at' => $active ? ($this->now)() : null, 'created_by' => $actor['id']]);
            if ($active) {
                $this->applyGrant($actor, $id);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['scheme' => $scheme['code'], 'student_academic_id' => (int) $a['id']] + $row, 'Fee concession granted');

        return $this->concession($actor, $id);
    }

    /** Sends a draft grant for approval (M4 uni_fee_concession). Fee office. */
    public function submit(array $actor, int $id): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        if ($this->workflow === null) {
            throw new RuntimeException('Workflow engine not configured.');
        }
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $this->model->lockFeeSettings($branch);
            $c = $this->requireGrant($actor, $id, true);
            if ($c['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft can be sent for approval.', 'INVALID_STATUS');
            }
            $unit = $c['org_unit_id'] !== null ? (int) $c['org_unit_id'] : $this->model->rootUnitId($branch);
            if ($unit === null) {
                throw UniversityException::conflict('Create the university org unit tree first (approvals need a unit).', 'NO_ORG_UNIT');
            }
            $estimate = $this->estimate($branch, $c);
            if ($c['workflow_instance_id'] !== null && ($this->workflow->instanceDetail($actor, (int) $c['workflow_instance_id'])['status'] ?? null) === 'returned') {
                $this->workflow->resubmit($actor, (int) $c['workflow_instance_id'], ['amount' => self::rupees($estimate)]);
                $this->model->updateConcession($id, ['status' => 'in_approval']);

                return;
            }
            $i = $this->workflow->submit($actor, ['document_type' => 'uni_fee_concession', 'document_id' => $id, 'org_unit_id' => $unit, 'amount' => self::rupees($estimate),
                'document_ref' => mb_substr($c['scheme_code'] . ' ' . self::studentName($c), 0, 60)], true);
            $this->model->updateConcession($id, ['status' => 'in_approval', 'workflow_instance_id' => (int) $i['id']]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Fee concession sent for approval');

        return $this->concession($actor, $id);
    }

    /** M4 decision: approved = active and applied; rejected; returned / cancelled = back to draft. */
    public function decide(int $branchId, int $id, string $status, int $instanceId): void
    {
        $this->model->lockFeeSettings($branchId);
        $c = $this->model->concession($branchId, $id, true);
        if ($c === null || $c['status'] !== 'in_approval') {
            return;
        }
        if ($status === 'approved') {
            $actor = $this->approverActor($branchId, $instanceId);
            $this->model->updateConcession($id, ['status' => 'active', 'workflow_instance_id' => $instanceId, 'granted_by' => $actor['id'], 'granted_at' => ($this->now)()]);
            $this->applyGrant($actor, $id);

            return;
        }
        $this->model->updateConcession($id, ['status' => $status === 'rejected' ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId]);
    }

    /** {reason} Ends an active grant: its concession comes off the lines that have no money on them yet. Fee office. */
    public function withdraw(array $actor, int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $kept = $this->model->transaction(function () use ($actor, $branch, $id, $reason) {
            $this->model->lockFeeSettings($branch);
            $c = $this->requireGrant($actor, $id, true);
            if ($c['status'] !== 'active') {
                throw UniversityException::conflict('Only an active concession can be withdrawn.', 'INVALID_STATUS');
            }
            $ledger = $this->ledger();
            $lines = $this->model->linesByIds($branch, array_keys($this->model->adjustmentTotals('concession_id', $id, ['concession'])), true);
            $kept = 0;
            $demands = [];
            foreach ($this->model->adjustmentTotals('concession_id', $id, ['concession']) as $lineId => $total) {
                $line = $lines[(int) $lineId] ?? null;
                $given = self::dbPaise($total);
                if ($line === null || $given <= 0) {
                    continue;
                }
                if (self::dbPaise($line['paid']) > 0 || !in_array($line['demand_status'], ['open', 'settled'], true)) {
                    $kept += $given;
                    continue;
                }
                $ledger->adjust($branch, $line, 'concession', -$given, (int) $actor['id'], 'Concession withdrawn: ' . $reason, ['concession_id' => $id]);
                $demands[(int) $line['demand_id']] = true;
            }
            $this->model->updateConcession($id, ['status' => 'withdrawn', 'withdrawn_by' => $actor['id'], 'withdrawn_at' => ($this->now)(), 'withdraw_reason' => $reason]);
            foreach (array_keys($demands) as $demandId) {
                $this->model->updateDemand($demandId, ['status' => 'open']);
                $ledger->refresh($branch, $demandId, (int) $actor['id']);
            }
            $ledger->event($branch, (int) $c['student_id'], (int) $c['student_academic_id'], 'adjusted', 'concession', $id, null, ['withdrawn' => true, 'kept_on_paid_lines' => self::rupees($kept)], (int) $actor['id']);

            return $kept;
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'active'], ['status' => 'withdrawn', 'reason' => $reason, 'kept_on_paid_lines' => self::rupees($kept)], 'Fee concession withdrawn');

        return $this->concession($actor, $id);
    }

    // ---------------------------------------------------------------- applying

    /** Applies every active grant of the demand's student that covers it (a new demand, or after a revision). Inside the caller's transaction. */
    public function applyToDemand(array $actor, int $demandId): void
    {
        $d = $this->model->demand($actor['branch_id'], $demandId);
        foreach ($this->model->concessions($actor['branch_id'], ['student_academic_id' => (int) $d['student_academic_id'], 'status' => 'active']) as $c) {
            if ($this->covers($this->model->concession($actor['branch_id'], (int) $c['id']), $d)) {
                $this->applyToOne($actor, $this->model->concession($actor['branch_id'], (int) $c['id']), $d);
            }
        }
    }

    private function applyGrant(array $actor, int $id): void
    {
        $c = $this->model->concession($actor['branch_id'], $id);
        foreach ($this->model->demands($actor['branch_id'], ['student_academic_id' => (int) $c['student_academic_id'], 'status' => ['open', 'settled']], 500) as $d) {
            if ($this->covers($c, $d)) {
                $this->applyToOne($actor, $c, $d);
            }
        }
        $this->ledger()->event($actor['branch_id'], (int) $c['student_id'], (int) $c['student_academic_id'], 'adjusted', 'concession', $id, null, ['applied' => $c['scheme_code']], (int) $actor['id']);
    }

    private function covers(array $c, array $d): bool
    {
        if (!in_array($d['status'], ['open', 'settled'], true)) {
            return false;
        }
        if ($c['demand_id'] !== null) {
            return (int) $c['demand_id'] === (int) $d['id'];
        }
        if ($d['kind'] !== 'semester') {
            return false;
        }
        $scheme = $this->model->scheme('concession', (int) $d['fk_branchID'], (int) $c['scheme_id']);
        if (($scheme['from_year_id'] !== null && (int) $d['academy_year_id'] < (int) $scheme['from_year_id']) || ($scheme['to_year_id'] !== null && (int) $d['academy_year_id'] > (int) $scheme['to_year_id'])) {
            return false;
        }
        $sem = (int) $d['semester_no'];

        return ($c['from_semester'] === null || $sem >= (int) $c['from_semester']) && ($c['to_semester'] === null || $sem <= (int) $c['to_semester']);
    }

    /** Target concession per line of one demand under one grant. */
    private function targets(int $branchId, array $c, array $lines): array
    {
        $types = $this->model->schemeTypes('concession', (int) $c['scheme_id']);
        $eligible = array_values(array_filter($lines, function ($l) use ($types) {
            if ($l['status'] !== 'active' || $l['line_kind'] === 'late_fee' || $l['feetype_id'] === null || ($types !== [] && !in_array((int) $l['feetype_id'], $types, true))) {
                return false;
            }
            $rule = $this->model->typeRules([(int) $l['feetype_id']])[(int) $l['feetype_id']] ?? null;

            return $rule === null || (int) $rule['concession_allowed'] === 1;
        }));
        $targets = [];
        $value = self::dbPaise($c['value']);
        $left = $c['calc'] === 'fixed' ? $value : PHP_INT_MAX;
        foreach ($eligible as $l) {
            $amount = self::dbPaise($l['amount']);
            $t = $c['calc'] === 'percent' ? self::mulDiv($amount, $value, 10000) : min($left, $amount);
            $left -= $c['calc'] === 'fixed' ? $t : 0;
            $targets[(int) $l['id']] = $t;
        }
        if ($c['cap_per_semester'] !== null) {
            $over = array_sum($targets) - self::dbPaise($c['cap_per_semester']);
            foreach (array_reverse(array_keys($targets)) as $lineId) {
                if ($over <= 0) {
                    break;
                }
                $cut = min($over, $targets[$lineId]);
                $targets[$lineId] -= $cut;
                $over -= $cut;
            }
        }

        return $targets;
    }

    /** Brings the grant's concession on each line of the demand to its target; the room needed comes from deferrals and paid money (advance). */
    private function applyToOne(array $actor, array $c, array $d): void
    {
        $branch = $actor['branch_id'];
        $ledger = $this->ledger();
        $lines = $this->model->lines((int) $d['id'], true);
        $existing = $this->model->adjustmentTotals('concession_id', (int) $c['id'], ['concession']);
        $moves = [];
        foreach ($this->targets($branch, $c, $lines) as $lineId => $target) {
            $line = array_values(array_filter($lines, static fn ($l) => (int) $l['id'] === $lineId))[0];
            $room = self::dbPaise($line['amount']) - self::dbPaise($line['concession']) - self::dbPaise($line['scholarship']) - self::dbPaise($line['written_off']);
            $delta = min($target - self::dbPaise($existing[$lineId] ?? '0'), $room);
            if ($delta > 0) {
                array_push($moves, ...$ledger->makeRoom($branch, $line, $delta, (int) $actor['id'], 'Concession ' . $c['scheme_code']));
            }
            if ($delta !== 0) {
                $ledger->adjust($branch, $line, 'concession', $delta, (int) $actor['id'], 'Concession ' . $c['scheme_code'], ['concession_id' => (int) $c['id']]);
            }
        }
        $this->postAdvanceMoves($actor, $moves, ($this->today)(), 'Concession ' . $c['scheme_code'] . ' after payment: paid excess to student advance');
        $ledger->refresh($branch, (int) $d['id'], (int) $actor['id']);
    }

    /** Concession the grant would give on the student's open demands now (the approval amount). */
    private function estimate(int $branchId, array $c): int
    {
        $total = 0;
        foreach ($this->model->demands($branchId, ['student_academic_id' => (int) $c['student_academic_id'], 'status' => ['open', 'settled']], 500) as $d) {
            if ($this->covers($c, $d)) {
                $total += array_sum($this->targets($branchId, $c, $this->model->lines((int) $d['id'])));
            }
        }

        return $total;
    }

    private function requireGrant(array $actor, int $id, bool $lock = false): array
    {
        $c = $this->model->concession($actor['branch_id'], $id, $lock);
        if ($c === null) {
            throw UniversityException::notFound('Concession not found.');
        }
        $this->requireStudentRecord($actor, (int) $c['student_academic_id']);

        return $c;
    }

    private function present(array $c, bool $detail): array
    {
        $out = ['id' => (int) $c['id'], 'scheme_id' => (int) $c['scheme_id'], 'scheme_code' => $c['scheme_code'], 'scheme_name' => $c['scheme_name'], 'scheme_kind' => $c['scheme_kind'],
            'student_academic_id' => (int) $c['student_academic_id'], 'student_name' => self::studentName($c), 'enrolment_no' => $c['enrolment_no'],
            'from_semester' => $c['from_semester'] === null ? null : (int) $c['from_semester'], 'to_semester' => $c['to_semester'] === null ? null : (int) $c['to_semester'],
            'demand_id' => $c['demand_id'] === null ? null : (int) $c['demand_id'], 'reason' => $c['reason'], 'document_ref' => $c['document_ref'], 'status' => $c['status'],
            'workflow_instance_id' => $c['workflow_instance_id'] === null ? null : (int) $c['workflow_instance_id'], 'granted_at' => $c['granted_at'], 'withdrawn_at' => $c['withdrawn_at'],
            'withdraw_reason' => $c['withdraw_reason']];
        if ($detail) {
            $out['given'] = self::rupees(array_sum(array_map([self::class, 'dbPaise'], $this->model->adjustmentTotals('concession_id', (int) $c['id'], ['concession']))));
        }

        return $out;
    }
}
