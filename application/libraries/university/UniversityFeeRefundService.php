<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFeeSupport.php';

/**
 * U7 refunds (design docs/university/E6_U7_Student_Finance_Design.html,
 * U7-Q3, Q7).
 *
 * - withdrawal: the semester registration was cancelled (U3). Each paid line
 *   is refunded by the policy slab of the request date (days from the last
 *   date of admission), or fully / not at all as its fee type says; the
 *   processing fee comes off the slabs that say so. On approval the refunded
 *   money comes off the lines (refund allocations, the fee is written off)
 *   and moves from income to the student advance (uni_fee_refund / approved),
 *   and the unpaid rest of the demand is written off.
 * - excess, scholarship_excess, other: paid out of the student advance.
 * The approved amount may be lowered with a reason, never raised; approval
 * through M4 uni_fee_refund; the finance office pays (uni_fee_refund / paid:
 * Dr fee_advance, Cr cash or bank).
 */
class UniversityFeeRefundService
{
    use UniversityFeeSupport;

    private const KINDS = ['withdrawal', 'excess', 'scholarship_excess', 'other'];
    private const PAY_MODES = ['cash', 'cheque', 'bank_transfer', 'upi'];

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
            'uni_fee_refund' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $poster, $today, $now): void {
                (new self($model, null, null, $poster, null, $today, $now))->decide($branchId, $id, $status, $instanceId);
            },
        ];
    }

    /** Filters: student_academic_id, status, kind. */
    public function refunds(array $actor, array $filters): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeReader($actor);
        $where = [];
        if (($v = self::id($filters['student_academic_id'] ?? null)) !== null) {
            $this->requireStudentRecord($actor, $v);
            $where['student_academic_id'] = $v;
        } elseif (!$this->isFeeOfficer($actor) && !$this->isFinance($actor)) {
            throw UniversityException::validation(['student_academic_id' => 'Choose a student.']);
        }
        foreach (['status' => ['draft', 'in_approval', 'approved', 'paid', 'rejected', 'cancelled'], 'kind' => self::KINDS] as $key => $allowed) {
            if (in_array($filters[$key] ?? null, $allowed, true)) {
                $where[$key] = $filters[$key];
            }
        }

        return array_map(fn ($f) => $this->present($f, false), $this->model->refunds($actor['branch_id'], $where));
    }

    public function refund(array $actor, int $id): array
    {
        $this->assertFeeReady($actor);

        return $this->present($this->requireRefund($actor, $id), true);
    }

    /**
     * {student_academic_id, kind, registration_id? (withdrawal), policy_id?, request_date?, amount? (excess / other: default the whole advance), reason}
     * Works the refund out and keeps it as a draft. Fee office.
     */
    public function create(array $actor, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $this->assertFeeLive($branch);
        $a = $this->requireStudentRecord($actor, $input['student_academic_id'] ?? null);
        $errors = [];
        $kind = self::choice($input['kind'] ?? null, self::KINDS, 'kind', $errors);
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        $date = $this->date($input['request_date'] ?? ($this->today)(), 'request_date', $errors, true, 'Request date');
        $amount = $kind !== 'withdrawal' && ($input['amount'] ?? null) !== null ? $this->amountIn($input['amount'], 'amount', $errors) : null;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $a, $kind, $reason, $date, $amount, $input) {
            $this->model->lockFeeSettings($branch);
            if ($this->model->openRefundFor((int) $a['id'], null) !== null) {
                throw UniversityException::conflict('The student already has a refund in progress; finish or cancel it first.', 'REFUND_OPEN');
            }
            $calc = $kind === 'withdrawal' ? $this->withdrawalCalc($branch, $a, $input, $date) : $this->advanceCalc($a, $amount);
            $refundNo = $this->feeNumber($branch, (int) $actor['id'], 'fee_refund', $date);
            $id = $this->model->insertRefund(['fk_branchID' => $branch, 'refund_no' => $refundNo, 'student_id' => (int) $a['student_id'], 'student_academic_id' => (int) $a['id'], 'kind' => $kind,
                'registration_id' => $calc['registration_id'] ?? null, 'demand_id' => $calc['demand_id'] ?? null, 'policy_id' => $calc['policy_id'] ?? null, 'request_date' => $date,
                'reference_date' => $calc['reference_date'] ?? null, 'days_from_reference' => $calc['days'] ?? null, 'gross_amount' => self::rupees($calc['gross']),
                'processing_fee' => self::rupees($calc['processing']), 'calculated_amount' => self::rupees($calc['gross'] - $calc['processing']),
                'approved_amount' => self::rupees($calc['gross'] - $calc['processing']), 'reason' => $reason, 'created_by' => $actor['id']]);
            $this->model->replaceRefundLines($id, $calc['lines']);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['kind' => $kind, 'student_academic_id' => (int) $a['id']], 'Fee refund requested');

        return $this->refund($actor, $id);
    }

    /** Refund of a withdrawal by the policy (U7-Q7). */
    private function withdrawalCalc(int $branchId, array $a, array $input, string $date): array
    {
        $regId = self::id($input['registration_id'] ?? null);
        $reg = $regId === null ? null : $this->model->registration($branchId, $regId);
        if ($reg === null || (int) $reg['student_academic_id'] !== (int) $a['id']) {
            throw UniversityException::validation(['registration_id' => 'Choose the semester registration of this student.']);
        }
        if ($reg['status'] !== 'cancelled') {
            throw UniversityException::conflict('Cancel the semester registration first (withdrawal).', 'REGISTRATION_NOT_CANCELLED');
        }
        $demand = $this->model->demandOfRegistration($regId);
        if ($demand === null || !in_array($demand['status'], ['open', 'settled'], true)) {
            throw UniversityException::conflict('The semester has no open fee demand.', 'NO_DEMAND');
        }
        $policy = ($pid = self::id($input['policy_id'] ?? null)) !== null ? $this->model->policy($branchId, $pid) : $this->model->defaultPolicy($branchId);
        if ($policy === null || $policy['status'] !== 'active') {
            throw UniversityException::conflict('No active refund policy. Create the UGC policy first.', 'NO_REFUND_POLICY');
        }
        $reference = $policy['reference'] === 'fixed_date' ? $policy['fixed_date']
            : ($this->model->publishedCalendar($branchId, $a['programme_id'] === null ? null : (int) $a['programme_id'], (int) $reg['academy_year_id'], (string) $reg['term'])['registration_close'] ?? null);
        if ($reference === null) {
            throw UniversityException::conflict('The term calendar has no registration close date (the last date of admission). Use a policy with a fixed date.', 'NO_REFERENCE_DATE');
        }
        $days = (int) (new DateTimeImmutable($reference))->diff(new DateTimeImmutable($date))->format('%r%a');
        $slab = null;
        foreach ($this->model->slabs((int) $policy['id']) as $s) {
            if (($s['days_from'] === null || $days >= (int) $s['days_from']) && ($s['days_to'] === null || $days <= (int) $s['days_to'])) {
                $slab = $s;
                break;
            }
        }
        if ($slab === null) {
            throw UniversityException::conflict('No slab of the policy covers ' . $days . ' days from the reference date.', 'NO_SLAB');
        }
        $slabPct = self::dbPaise($slab['percent']);
        $lines = [];
        $gross = 0;
        $policyPart = 0;
        foreach ($this->model->lines((int) $demand['id']) as $l) {
            if ($l['status'] !== 'active' || self::dbPaise($l['paid']) <= 0) {
                continue;
            }
            $rule = $l['feetype_id'] === null ? null : ($this->model->typeRules([(int) $l['feetype_id']])[(int) $l['feetype_id']] ?? null);
            $kind = $l['line_kind'] === 'late_fee' ? 'never' : ($rule['refund_kind'] ?? 'policy');
            $pct = ['always' => 10000, 'never' => 0, 'policy' => $slabPct][$kind];
            foreach ($this->model->netAllocatedByReceipt((int) $l['id']) as $receiptId => $net) {
                $base = self::dbPaise($net);
                if ($base <= 0) {
                    continue;
                }
                $amount = self::mulDiv($base, $pct, 10000);
                $lines[] = ['line_id' => (int) $l['id'], 'receipt_id' => (int) $receiptId, 'base_amount' => self::rupees($base), 'percent' => self::rupees($pct), 'amount' => self::rupees($amount)];
                $gross += $amount;
                $policyPart += $kind === 'policy' ? $amount : 0;
            }
        }
        $processing = (int) $slab['deduct_processing'] === 1 ? min(self::mulDiv($policyPart, self::dbPaise($policy['processing_pct']), 10000), self::dbPaise($policy['processing_cap'])) : 0;

        return ['registration_id' => $regId, 'demand_id' => (int) $demand['id'], 'policy_id' => (int) $policy['id'], 'reference_date' => $reference, 'days' => $days,
            'gross' => $gross, 'processing' => $processing, 'lines' => $lines];
    }

    /** Refund out of the student advance: the receipts holding it, oldest first. */
    private function advanceCalc(array $a, ?int $amount): array
    {
        $left = $amount ?? PHP_INT_MAX;
        $lines = [];
        $gross = 0;
        foreach ($this->model->advanceReceipts((int) $a['id'], false) as $r) {
            $take = min($left, self::dbPaise($r['unallocated']));
            if ($take <= 0) {
                break;
            }
            $lines[] = ['receipt_id' => (int) $r['id'], 'base_amount' => $r['unallocated'], 'percent' => '100.00', 'amount' => self::rupees($take)];
            $gross += $take;
            $left -= $take;
        }
        if ($gross === 0 || ($amount !== null && $gross < $amount)) {
            throw UniversityException::conflict('The student advance is ' . $this->model->advanceTotal((int) $a['id']) . '.', 'NO_ADVANCE');
        }

        return ['gross' => $gross, 'processing' => 0, 'lines' => $lines];
    }

    /** {approved_amount?, reduce_reason?} Sends a draft for approval (M4 uni_fee_refund); a lower approved amount needs a reason. Fee office. */
    public function submit(array $actor, int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        if ($this->workflow === null) {
            throw new RuntimeException('Workflow engine not configured.');
        }
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch, $id, $input) {
            $this->model->lockFeeSettings($branch);
            $f = $this->requireRefund($actor, $id, true);
            if ($f['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft refund is sent for approval.', 'INVALID_STATUS');
            }
            $errors = [];
            $row = [];
            if (($input['approved_amount'] ?? null) !== null) {
                $approved = self::paise($input['approved_amount']);
                if ($approved === null || $approved > self::dbPaise($f['calculated_amount'])) {
                    $errors['approved_amount'] = 'At most the calculated amount (' . $f['calculated_amount'] . ').';
                } elseif ($approved < self::dbPaise($f['calculated_amount'])) {
                    $row['reduce_reason'] = $this->text($input['reduce_reason'] ?? null, 500, 'reduce_reason', $errors, true, 'Reason for the lower amount');
                }
                $row['approved_amount'] = $approved === null ? null : self::rupees($approved);
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            if (self::dbPaise($row['approved_amount'] ?? $f['approved_amount']) <= 0) {
                throw UniversityException::conflict('Nothing to refund.', 'NOTHING_TO_REFUND');
            }
            $unit = $f['org_unit_id'] !== null ? (int) $f['org_unit_id'] : $this->model->rootUnitId($branch);
            if ($unit === null) {
                throw UniversityException::conflict('Create the university org unit tree first (approvals need a unit).', 'NO_ORG_UNIT');
            }
            $i = $this->workflow->submit($actor, ['document_type' => 'uni_fee_refund', 'document_id' => $id, 'org_unit_id' => $unit, 'amount' => $row['approved_amount'] ?? $f['approved_amount'],
                'document_ref' => mb_substr($f['refund_no'] . ' ' . self::studentName($f), 0, 60)], true);
            $this->model->updateRefund($id, $row + ['status' => 'in_approval', 'workflow_instance_id' => (int) $i['id']]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'] + array_intersect_key($input, ['approved_amount' => 1, 'reduce_reason' => 1]), 'Fee refund sent for approval');

        return $this->refund($actor, $id);
    }

    /** {reason} A draft refund is cancelled (one in approval is withdrawn in M4 first). Fee office. */
    public function cancel(array $actor, int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $this->model->transaction(function () use ($actor, $id) {
            $this->model->lockFeeSettings($actor['branch_id']);
            $f = $this->requireRefund($actor, $id, true);
            if ($f['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft refund is cancelled here.', 'INVALID_STATUS');
            }
            $this->model->updateRefund($id, ['status' => 'cancelled']);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'cancelled', 'reason' => $input['reason'] ?? null], 'Fee refund cancelled');

        return $this->refund($actor, $id);
    }

    /** M4 decision: approved = the money is set aside (withdrawal: taken off the lines and moved to the advance, the rest written off). */
    public function decide(int $branchId, int $id, string $status, int $instanceId): void
    {
        $this->model->lockFeeSettings($branchId);
        $f = $this->model->refund($branchId, $id, true);
        if ($f === null || $f['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->updateRefund($id, ['status' => $status === 'rejected' ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId]);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $date = ($this->today)();
        $ledger = $this->ledger();
        $approved = self::dbPaise($f['approved_amount']);
        $lines = $this->model->refundLines($id);
        $shares = UniversityFeeLedger::split($approved, array_map(static fn ($l) => self::dbPaise($l['amount']), $lines));
        $final = [];
        $parts = [];
        foreach ($lines as $k => $fl) {
            $share = min($shares[$k], self::dbPaise($fl['amount']));
            $final[] = ['line_id' => $fl['line_id'] === null ? null : (int) $fl['line_id'], 'receipt_id' => $fl['receipt_id'] === null ? null : (int) $fl['receipt_id'],
                'base_amount' => $fl['base_amount'], 'percent' => $fl['percent'], 'amount' => self::rupees($share)];
            if ($share <= 0) {
                continue;
            }
            $receipt = $this->model->receipt($branchId, (int) $fl['receipt_id'], true);
            if ($receipt === null || $receipt['status'] !== 'active') {
                throw UniversityException::conflict('Receipt of refund line is no longer active.', 'STALE');
            }
            if ($f['kind'] === 'withdrawal') {
                $line = $this->model->linesByIds($branchId, [(int) $fl['line_id']], true)[(int) $fl['line_id']];
                $net = self::dbPaise($this->model->netAllocatedByReceipt((int) $fl['line_id'])[(int) $fl['receipt_id']] ?? '0');
                if ($net < $share) {
                    throw UniversityException::conflict('Money on line ' . $fl['line_id'] . ' changed since the refund was worked out; cancel and ask again.', 'STALE');
                }
                $ledger->allocate($branchId, $line, (int) $fl['receipt_id'], 'refund', -$share, (int) $actor['id']);
                $ledger->adjust($branchId, $line, 'write_off', $share, (int) $actor['id'], 'Refunded on withdrawal (' . $f['refund_no'] . ')', ['refund_id' => $id]);
                $ledger->adjust($branchId, $line, 'refund', $share, (int) $actor['id'], 'Refund ' . $f['refund_no'], ['refund_id' => $id]);
                $parts[] = [$this->incomeRole($branchId, $line, 'uni_fee_refund', 'approved', $date), 'Dr', $share];
            } else {
                if (self::dbPaise($receipt['unallocated']) < $share) {
                    throw UniversityException::conflict('The advance on receipt ' . $receipt['receipt_no'] . ' was used since; cancel and ask again.', 'STALE');
                }
                $this->model->updateReceipt((int) $receipt['id'], ['unallocated' => self::rupees(self::dbPaise($receipt['unallocated']) - $share)]);
            }
        }
        $this->model->replaceRefundLines($id, $final);
        $row = ['status' => 'approved', 'workflow_instance_id' => $instanceId];
        if ($parts !== []) {
            $parts[] = ['fee_advance', 'Cr', array_sum(array_column($parts, 2))];
            $row['approval_posting_id'] = $this->post($actor, 'uni_fee_refund', $id, 'approved', $date, 'Journal', 'Refund ' . $f['refund_no'] . ' approved: fees moved to student advance', $parts);
        }
        if ($f['kind'] === 'withdrawal') {
            foreach ($this->model->lines((int) $f['demand_id'], true) as $line) {
                $open = UniversityFeeLedger::open($line);
                if ($line['status'] === 'active' && $open > 0) {
                    $ledger->makeRoom($branchId, $line, $open, (int) $actor['id'], 'Withdrawal ' . $f['refund_no']);
                    $ledger->adjust($branchId, $line, 'write_off', $open, (int) $actor['id'], 'Unpaid rest written off on withdrawal (' . $f['refund_no'] . ')', ['refund_id' => $id]);
                }
            }
            $ledger->refresh($branchId, (int) $f['demand_id'], (int) $actor['id']);
            $this->model->updateDemand((int) $f['demand_id'], ['status' => 'written_off']);
        }
        $this->model->updateRefund($id, $row);
        $ledger->event($branchId, (int) $f['student_id'], (int) $f['student_academic_id'], 'refunded', 'refund', $id, $approved, ['approved' => true, 'refund_no' => $f['refund_no']], (int) $actor['id']);
    }

    /** {paid_on, pay_mode: cash|cheque|bank_transfer|upi, account_role, payment_reference?} Pays an approved refund. Finance office. */
    public function pay(array $actor, int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $paidOn = $this->date($input['paid_on'] ?? ($this->today)(), 'paid_on', $errors, true, 'Paid on');
        $mode = self::choice($input['pay_mode'] ?? null, self::PAY_MODES, 'pay_mode', $errors);
        $role = $mode === null ? null : $this->accountRole($input['account_role'] ?? null, 'account_role', $errors, $mode);
        $reference = $this->text($input['payment_reference'] ?? null, 100, 'payment_reference', $errors, $mode !== 'cash', 'Payment reference');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $paidOn, $mode, $role, $reference) {
            $this->model->lockFeeSettings($branch);
            $f = $this->requireRefund($actor, $id, true);
            if ($f['status'] !== 'approved') {
                throw UniversityException::conflict('Only an approved refund is paid.', 'INVALID_STATUS');
            }
            $amount = self::dbPaise($f['approved_amount']);
            $postingId = $this->post($actor, 'uni_fee_refund', $id, 'paid', $paidOn, 'Payment', 'Refund ' . $f['refund_no'] . ' paid - ' . self::studentName($f),
                [['fee_advance', 'Dr', $amount], [$role, 'Cr', $amount]]);
            $this->model->updateRefund($id, ['status' => 'paid', 'paid_on' => $paidOn, 'pay_mode' => $mode, 'account_role' => $role, 'payment_reference' => $reference,
                'payment_posting_id' => $postingId, 'paid_by' => $actor['id']]);
            $this->ledger()->event($branch, (int) $f['student_id'], (int) $f['student_academic_id'], 'refunded', 'refund', $id, $amount, ['paid' => true, 'mode' => $mode], (int) $actor['id']);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'approved'], ['status' => 'paid', 'pay_mode' => $mode, 'account_role' => $role], 'Fee refund paid');

        return $this->refund($actor, $id);
    }

    private function requireRefund(array $actor, int $id, bool $lock = false): array
    {
        $f = $this->model->refund($actor['branch_id'], $id, $lock);
        if ($f === null) {
            throw UniversityException::notFound('Refund not found.');
        }
        $this->requireStudentRecord($actor, (int) $f['student_academic_id']);

        return $f;
    }

    private function present(array $f, bool $detail): array
    {
        $out = ['id' => (int) $f['id'], 'refund_no' => $f['refund_no'], 'kind' => $f['kind'], 'student_academic_id' => (int) $f['student_academic_id'], 'student_name' => self::studentName($f),
            'enrolment_no' => $f['enrolment_no'], 'registration_id' => $f['registration_id'] === null ? null : (int) $f['registration_id'],
            'demand_id' => $f['demand_id'] === null ? null : (int) $f['demand_id'], 'policy_id' => $f['policy_id'] === null ? null : (int) $f['policy_id'], 'request_date' => $f['request_date'],
            'reference_date' => $f['reference_date'], 'days_from_reference' => $f['days_from_reference'] === null ? null : (int) $f['days_from_reference'], 'gross_amount' => $f['gross_amount'],
            'processing_fee' => $f['processing_fee'], 'calculated_amount' => $f['calculated_amount'], 'approved_amount' => $f['approved_amount'], 'reduce_reason' => $f['reduce_reason'],
            'reason' => $f['reason'], 'status' => $f['status'], 'workflow_instance_id' => $f['workflow_instance_id'] === null ? null : (int) $f['workflow_instance_id'],
            'paid_on' => $f['paid_on'], 'pay_mode' => $f['pay_mode'], 'account_role' => $f['account_role'], 'payment_reference' => $f['payment_reference'],
            'approval_posting_id' => $f['approval_posting_id'] === null ? null : (int) $f['approval_posting_id'], 'payment_posting_id' => $f['payment_posting_id'] === null ? null : (int) $f['payment_posting_id']];
        if ($detail) {
            $out['lines'] = array_map(static fn ($l) => ['line_id' => $l['line_id'] === null ? null : (int) $l['line_id'], 'description' => $l['description'], 'receipt_id' => $l['receipt_id'] === null ? null : (int) $l['receipt_id'],
                'receipt_no' => $l['receipt_no'], 'base_amount' => $l['base_amount'], 'percent' => $l['percent'], 'amount' => $l['amount']], $this->model->refundLines((int) $f['id']));
        }

        return $out;
    }
}
