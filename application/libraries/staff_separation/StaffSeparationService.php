<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/StaffSeparationException.php';

/**
 * Staff Leaving / Employee Separation workflow and final salary settlement.
 *
 * Workflow (separation.status):
 *   draft -> approved -> settlement_calculated -> settlement_approved
 *         -> settlement_paid -> finalized
 *   draft -> rejected; draft..settlement_approved -> cancelled / reopened to draft
 *   settlement_paid | finalized -> approved again through correct()
 *
 * The approved last working day (LWD) is written to the existing
 * staff.date_of_leaving on approval; reopen / cancel restore the previous
 * value. Finalizing sets the existing staff.status = 'Deactive'.
 *
 * Salary: never calculated here. Each month's entitlement comes from the
 * existing payroll engine (Payrole_helper::getStaffPayrole, injected as
 * $payrollEngine), which already prorates by calendar days and treats
 * every day after staff.date_of_leaving as not employed (unpaid), the LWD
 * itself being a paid day. This class only decides WHICH months to settle
 * and reconciles them against what was already paid:
 *
 *   - months from max(joining month, session start month) up to the LWD
 *     month that have no payslip: full engine entitlement (a payslip is
 *     created for each on payment, so regular payroll can never pay them
 *     again);
 *   - months from the reconcile-from month (the LWD month, or an earlier
 *     LWD month of a previously paid settlement) that already have a
 *     payslip: entitlement - paid - earlier settlement adjustments
 *     (a negative line is a recovery). Existing payslips are never edited;
 *   - months after the LWD month that were paid anyway: recovered in full;
 *   - manual adjustments (leave encashment, notice pay/recovery, arrears,
 *     reimbursement, advance/loan recovery, ...), because no policy tables
 *     for them exist in the ERP.
 */
final class StaffSeparationService
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_CALCULATED = 'settlement_calculated';
    public const STATUS_SETTLEMENT_APPROVED = 'settlement_approved';
    public const STATUS_PAID = 'settlement_paid';
    public const STATUS_FINALIZED = 'finalized';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT, self::STATUS_APPROVED, self::STATUS_CALCULATED, self::STATUS_SETTLEMENT_APPROVED,
        self::STATUS_PAID, self::STATUS_FINALIZED, self::STATUS_REJECTED, self::STATUS_CANCELLED,
    ];

    public const SETTLEMENT_CALCULATED = 'calculated';
    public const SETTLEMENT_APPROVED = 'approved';
    public const SETTLEMENT_PAID = 'paid';
    public const SETTLEMENT_VOID = 'void';
    public const SETTLEMENT_STATUSES = [self::SETTLEMENT_CALCULATED, self::SETTLEMENT_APPROVED, self::SETTLEMENT_PAID, self::SETTLEMENT_VOID];

    public const TYPES = ['resignation', 'retirement', 'termination', 'contract_expiry', 'transfer', 'other'];

    /** adjustment type => earning | deduction */
    public const ADJUSTMENT_TYPES = [
        'leave_encashment' => 'earning',
        'notice_pay'       => 'earning',
        'arrears'          => 'earning',
        'reimbursement'    => 'earning',
        'bonus'            => 'earning',
        'other_earning'    => 'earning',
        'notice_recovery'  => 'deduction',
        'advance_recovery' => 'deduction',
        'loan_recovery'    => 'deduction',
        'other_deduction'  => 'deduction',
    ];

    /** statuses with the LWD written to staff.date_of_leaving and no payment yet */
    private const PRE_PAYMENT_STATUSES = [self::STATUS_APPROVED, self::STATUS_CALCULATED, self::STATUS_SETTLEMENT_APPROVED];

    /** engine output kept on each month line (and shown on the preview) */
    private const ENGINE_FIELDS = [
        'net_amount', 'basic_salary', 'payroll_allowances', 'payroll_dedection', 'gross_salary',
        'total_working_days', 'Total_Fullday_Working', 'no_of_absent', 'unpaid_leave_days', 'total_penalty_days',
        'not_employed_days', 'lop_days', 'payable_days',
        'Total_absent_dedection', 'Total_penalty_dedection', 'Total_unpaid_leave_dedection',
        'Total_not_employed_dedection', 'Total_deduction', 'Total_Payable_Amount',
    ];

    private const MAX_ADJUSTMENTS = 50;
    private const MAX_AMOUNT = 99999999.99;
    private const MAX_TEXT = 2000;

    /** @var object StaffSeparationModel (or a test double) */
    private $model;
    /** @var callable(int,int,int,int,int):array staffID, branchID, sessionID, month, year => Payrole_helper output */
    private $payrollEngine;
    private string $today;
    /** @var callable(int):string branchID => voucher / receipt number */
    private $numberGenerator;
    /** @var callable(array):void|null post-commit hook for an outgoing settlement payment (accounting voucher) */
    private $afterPayment;

    public function __construct($model, callable $payrollEngine, string $today, callable $numberGenerator, ?callable $afterPayment = null)
    {
        $this->model = $model;
        $this->payrollEngine = $payrollEngine;
        $this->today = $today;
        $this->numberGenerator = $numberGenerator;
        $this->afterPayment = $afterPayment;
    }

    // ------------------------------------------------------------------
    // Reads
    // ------------------------------------------------------------------

    /**
     * @param array{id:int,branch_id:int,session_id:int,ip:?string} $actor
     * @param array<string,string> $filters
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function listSeparations(array $actor, array $filters, int $offset, int $limit): array
    {
        $errors = [];
        foreach (['from', 'to'] as $key) {
            if (isset($filters[$key]) && !$this->isDate($filters[$key])) {
                $errors[$key] = 'Must be a date (YYYY-MM-DD).';
            }
        }
        if (isset($filters['status']) && !in_array($filters['status'], self::STATUSES, true)) {
            $errors['status'] = 'Unknown status.';
        }
        if (isset($filters['settlement_status']) && !in_array($filters['settlement_status'], self::SETTLEMENT_STATUSES, true)) {
            $errors['settlement_status'] = 'Unknown settlement status.';
        }
        if (isset($filters['separation_type']) && !in_array($filters['separation_type'], self::TYPES, true)) {
            $errors['separation_type'] = 'Unknown separation type.';
        }
        if (isset($filters['department']) && !ctype_digit($filters['department'])) {
            $errors['department'] = 'Must be a department id.';
        }
        if ($errors !== []) {
            throw StaffSeparationException::validation($errors);
        }

        $result = $this->model->listSeparations($actor['branch_id'], $filters, $offset, $limit);
        $result['rows'] = array_map([$this, 'presentSeparation'], $result['rows']);

        return $result;
    }

    public function eligibleStaff(array $actor, string $search, int $limit): array
    {
        return $this->model->eligibleStaff($actor['branch_id'], mb_substr(trim($search), 0, 100), $limit);
    }

    /**
     * Separation + staff details, every settlement (with its breakdown),
     * the audit history and the actions currently allowed.
     */
    public function detail(array $actor, int $id): array
    {
        $separation = $this->model->findSeparation($actor['branch_id'], $id);
        if ($separation === null) {
            throw StaffSeparationException::notFound();
        }
        $settlements = array_map([$this, 'presentSettlement'], $this->model->settlements($actor['branch_id'], $id));

        $data = $this->presentSeparation($separation);
        $data['settlements'] = $settlements;
        $data['current_settlement'] = $this->latestSettlement($settlements);
        $data['history'] = $this->model->auditHistory($id);
        $data['allowed_actions'] = $this->allowedActions($separation);

        return $data;
    }

    // ------------------------------------------------------------------
    // Separation workflow
    // ------------------------------------------------------------------

    public function create(array $actor, array $input): array
    {
        $staffID = $this->positiveInt($input['staff_id'] ?? null);
        if ($staffID === null) {
            throw StaffSeparationException::validation(['staff_id' => 'Select an employee.']);
        }
        $fields = $this->validateSeparationFields($input, []);

        $staff = $this->model->findStaff($actor['branch_id'], $staffID);
        if ($staff === null) {
            throw StaffSeparationException::notFound('Employee not found in this branch.');
        }
        $this->assertStaffSeparable($staff, $fields['last_working_day']);

        $id = $this->model->insertSeparation($fields + [
            'fk_branchID'   => $actor['branch_id'],
            'staff_id'      => $staffID,
            'status'        => self::STATUS_DRAFT,
            'open_staff_id' => $staffID,
            'created_by'    => $actor['id'],
        ]);
        if ($id === null) {
            throw StaffSeparationException::conflict('This employee already has an open separation.', 'SEPARATION_ALREADY_OPEN');
        }
        $this->model->audit($actor['id'], $id, 'CREATE', 'separation.created', ['staff_id' => $staffID] + $fields, 'Separation created', $actor['ip']);

        return $this->detail($actor, $id);
    }

    public function update(array $actor, int $id, array $input): array
    {
        $this->transaction(function () use ($actor, $id, $input): void {
            $separation = $this->lockOrFail($actor, $id);
            $this->assertStatus($separation, [self::STATUS_DRAFT], 'Only a draft separation can be edited. Reopen it first.');
            $fields = $this->validateSeparationFields($input, $separation);
            $staff = $this->staffOrFail($actor, (int) $separation['staff_id']);
            $this->assertStaffSeparable($staff, $fields['last_working_day']);

            $changes = $this->diff($separation, $fields);
            if ($changes === []) {
                return;
            }
            $this->model->updateSeparation($id, $fields);
            $event = isset($changes['last_working_day']) ? 'separation.last_working_day_changed' : 'separation.updated';
            $this->model->audit($actor['id'], $id, 'UPDATE', $event, ['changes' => $changes], 'Separation details updated', $actor['ip']);
        });

        return $this->detail($actor, $id);
    }

    /**
     * Approves the separation and records the LWD in staff.date_of_leaving.
     */
    public function approve(array $actor, int $id, array $input): array
    {
        $remarks = $this->optionalText($input, 'remarks');
        $this->transaction(function () use ($actor, $id, $remarks): void {
            $separation = $this->lockOrFail($actor, $id);
            $this->assertStatus($separation, [self::STATUS_DRAFT], 'Only a draft separation can be approved.');
            $staff = $this->model->lockStaff($actor['branch_id'], (int) $separation['staff_id']);
            $fullStaff = $this->staffOrFail($actor, (int) $separation['staff_id']);
            $this->assertStaffSeparable($fullStaff, (string) $separation['last_working_day']);

            $previous = $this->normalizeDate($staff['date_of_leaving'] ?? null);
            $this->model->setStaffDateOfLeaving($actor['branch_id'], (int) $separation['staff_id'], (string) $separation['last_working_day']);
            $this->model->updateSeparation($id, [
                'status'                   => self::STATUS_APPROVED,
                'previous_date_of_leaving' => $previous,
                'date_of_leaving_applied'  => 1,
                'approved_by'              => $actor['id'],
                'approved_at'              => $this->now(),
            ]);
            $this->model->audit($actor['id'], $id, 'UPDATE', 'separation.approved', [
                'last_working_day'      => $separation['last_working_day'],
                'date_of_leaving_before' => $previous,
            ], $remarks ?? 'Separation approved', $actor['ip']);
        });

        return $this->detail($actor, $id);
    }

    public function reject(array $actor, int $id, array $input): array
    {
        $reason = $this->requiredText($input, 'reason');
        $this->transaction(function () use ($actor, $id, $reason): void {
            $separation = $this->lockOrFail($actor, $id);
            $this->assertStatus($separation, [self::STATUS_DRAFT], 'Only a draft separation can be rejected.');
            $this->model->updateSeparation($id, ['status' => self::STATUS_REJECTED, 'open_staff_id' => null, 'closed_reason' => $reason]);
            $this->model->audit($actor['id'], $id, 'UPDATE', 'separation.rejected', [], $reason, $actor['ip']);
        });

        return $this->detail($actor, $id);
    }

    /**
     * Withdraws a separation that has no paid settlement; staff.date_of_leaving
     * gets its previous value back.
     */
    public function cancel(array $actor, int $id, array $input): array
    {
        $reason = $this->requiredText($input, 'reason');
        $this->transaction(function () use ($actor, $id, $reason): void {
            $separation = $this->lockOrFail($actor, $id);
            $this->assertStatus($separation, array_merge([self::STATUS_DRAFT], self::PRE_PAYMENT_STATUSES), 'This separation can no longer be cancelled.');
            $this->assertNoPaidSettlement($actor, $separation, 'A settlement has already been paid; use a correction instead of cancelling.');
            $restored = $this->undoDateOfLeaving($actor, $separation);
            $this->voidOpenSettlement($actor, $id);
            $this->model->updateSeparation($id, [
                'status'                  => self::STATUS_CANCELLED,
                'open_staff_id'           => null,
                'date_of_leaving_applied' => 0,
                'closed_reason'           => $reason,
            ]);
            $this->model->audit($actor['id'], $id, 'UPDATE', 'separation.cancelled', ['date_of_leaving_restored' => $restored], $reason, $actor['ip']);
        });

        return $this->detail($actor, $id);
    }

    /**
     * Back to draft (e.g. to change the LWD) before anything is paid.
     */
    public function reopen(array $actor, int $id, array $input): array
    {
        $reason = $this->requiredText($input, 'reason');
        $this->transaction(function () use ($actor, $id, $reason): void {
            $separation = $this->lockOrFail($actor, $id);
            $this->assertStatus($separation, self::PRE_PAYMENT_STATUSES, 'Only an approved separation without a paid settlement can be reopened.');
            $this->assertNoPaidSettlement($actor, $separation, 'A settlement has already been paid; use a correction instead.');
            $restored = $this->undoDateOfLeaving($actor, $separation);
            $this->voidOpenSettlement($actor, $id);
            $this->model->updateSeparation($id, [
                'status'                  => self::STATUS_DRAFT,
                'date_of_leaving_applied' => 0,
                'approved_by'             => null,
                'approved_at'             => null,
            ]);
            $this->model->audit($actor['id'], $id, 'UPDATE', 'separation.reopened', ['date_of_leaving_restored' => $restored], $reason, $actor['ip']);
        });

        return $this->detail($actor, $id);
    }

    /**
     * Corrects a separation whose settlement was already paid (or that is
     * finalized): optionally a new LWD, then a supplementary settlement is
     * calculated against everything already paid. Paid records stay as they are.
     */
    public function correct(array $actor, int $id, array $input): array
    {
        $reason = $this->requiredText($input, 'reason');
        $this->transaction(function () use ($actor, $id, $input, $reason): void {
            $separation = $this->lockOrFail($actor, $id);
            $inCorrection = (int) $separation['is_correction'] === 1 && in_array($separation['status'], self::PRE_PAYMENT_STATUSES, true);
            if (!$inCorrection) {
                $this->assertStatus($separation, [self::STATUS_PAID, self::STATUS_FINALIZED], 'Only a separation with a paid settlement can be corrected. Reopen it instead.');
            }
            $newLwd = isset($input['last_working_day']) && $input['last_working_day'] !== ''
                ? (string) $input['last_working_day']
                : (string) $separation['last_working_day'];
            if (!$this->isDate($newLwd)) {
                throw StaffSeparationException::validation(['last_working_day' => 'Must be a date (YYYY-MM-DD).']);
            }
            $staff = $this->staffOrFail($actor, (int) $separation['staff_id']);
            $this->assertLwdAfterJoining($staff, $newLwd);

            $this->model->lockStaff($actor['branch_id'], (int) $separation['staff_id']);
            $this->voidOpenSettlement($actor, $id);
            $this->model->setStaffDateOfLeaving($actor['branch_id'], (int) $separation['staff_id'], $newLwd);
            $this->model->updateSeparation($id, [
                'status'                  => self::STATUS_APPROVED,
                'last_working_day'        => $newLwd,
                'is_correction'           => 1,
                'date_of_leaving_applied' => 1,
            ]);
            $this->model->audit($actor['id'], $id, 'UPDATE', 'separation.correction_opened', [
                'status_before'        => $separation['status'],
                'last_working_day_old' => $separation['last_working_day'],
                'last_working_day_new' => $newLwd,
            ], $reason, $actor['ip']);
        });

        return $this->detail($actor, $id);
    }

    /**
     * Marks the employee separated (staff.status = 'Deactive'). Needs a paid
     * settlement and a LWD that has passed.
     */
    public function finalize(array $actor, int $id, array $input): array
    {
        $remarks = $this->optionalText($input, 'remarks');
        $this->transaction(function () use ($actor, $id, $remarks): void {
            $separation = $this->lockOrFail($actor, $id);
            $this->assertStatus($separation, [self::STATUS_PAID], 'Only a separation whose settlement is paid can be finalized.');
            if ((string) $separation['last_working_day'] > $this->today) {
                throw StaffSeparationException::conflict('The last working day (' . $separation['last_working_day'] . ') has not passed yet.', 'LWD_IN_FUTURE');
            }
            $staff = $this->model->lockStaff($actor['branch_id'], (int) $separation['staff_id']);
            if ($this->normalizeDate($staff['date_of_leaving'] ?? null) !== (string) $separation['last_working_day']) {
                throw StaffSeparationException::conflict('staff.date_of_leaving no longer matches the separation. Open a correction.', 'DATE_OF_LEAVING_MISMATCH');
            }
            $this->model->setStaffStatus($actor['branch_id'], (int) $separation['staff_id'], 'Deactive');
            $this->model->updateSeparation($id, [
                'status'       => self::STATUS_FINALIZED,
                'finalized_by' => $actor['id'],
                'finalized_at' => $this->now(),
            ]);
            $this->model->audit($actor['id'], $id, 'UPDATE', 'separation.finalized', [
                'staff_status_before' => $staff['status'] ?? null,
                'staff_status_after'  => 'Deactive',
            ], $remarks ?? 'Separation finalized', $actor['ip']);
        });

        return $this->detail($actor, $id);
    }

    // ------------------------------------------------------------------
    // Settlement
    // ------------------------------------------------------------------

    /**
     * (Re)calculates the open settlement. Recalculating an approved
     * settlement clears its approval.
     *
     * @param array{adjustments?:mixed,excluded_months?:mixed} $input
     */
    public function calculateSettlement(array $actor, int $id, array $input): array
    {
        $adjustments = $this->validateAdjustments($input['adjustments'] ?? []);
        $excluded = $this->validateExcludedMonths($input['excluded_months'] ?? []);

        $this->transaction(function () use ($actor, $id, $adjustments, $excluded): void {
            $separation = $this->lockOrFail($actor, $id);
            $this->assertStatus($separation, self::PRE_PAYMENT_STATUSES, 'The separation must be approved before its settlement is calculated.');
            $staff = $this->model->lockStaff($actor['branch_id'], (int) $separation['staff_id']);
            $this->assertDateOfLeavingApplied($separation, $staff);

            $settlements = $this->model->settlements($actor['branch_id'], $id);
            $calculation = $this->compute($actor, $separation, $settlements, $adjustments, $excluded);
            $open = $this->openSettlement($settlements);
            $row = [
                'status'           => self::SETTLEMENT_CALCULATED,
                'last_working_day' => $separation['last_working_day'],
                'reconcile_from'   => $calculation['reconcile_from'],
                'total_earnings'   => $calculation['totals']['total_earnings'],
                'total_deductions' => $calculation['totals']['total_deductions'],
                'net_amount'       => $calculation['totals']['net_amount'],
                'calculation'      => json_encode($calculation),
                'adjustments'      => json_encode($adjustments),
                'excluded_months'  => json_encode($excluded),
                'calculated_by'    => $actor['id'],
                'calculated_at'    => $this->now(),
                'approved_by'      => null,
                'approved_at'      => null,
            ];

            if ($open !== null) {
                $this->model->updateSettlement((int) $open['id'], $row);
                $event = 'settlement.recalculated';
                $details = ['settlement_id' => (int) $open['id'], 'net_before' => (float) $open['net_amount'], 'net_after' => $row['net_amount']];
            } else {
                $hasPaid = $this->paidSettlements($settlements) !== [];
                $settlementID = $this->model->insertSettlement($row + [
                    'fk_branchID'        => $actor['branch_id'],
                    'separation_id'      => $id,
                    'staff_id'           => (int) $separation['staff_id'],
                    'sequence_no'        => $this->nextSequence($settlements),
                    'kind'               => $hasPaid ? 'supplementary' : 'final',
                    'open_separation_id' => $id,
                ]);
                if ($settlementID === null) {
                    throw StaffSeparationException::conflict('A settlement is already being calculated for this separation. Reload and retry.', 'SETTLEMENT_CONFLICT');
                }
                $event = 'settlement.calculated';
                $details = ['settlement_id' => $settlementID, 'net_after' => $row['net_amount']];
            }
            $this->model->updateSeparation($id, ['status' => self::STATUS_CALCULATED]);
            $this->model->audit($actor['id'], $id, 'UPDATE', $event, $details + [
                'last_working_day' => $separation['last_working_day'],
                'adjustments'      => $adjustments,
                'excluded_months'  => $excluded,
            ], 'Settlement calculated', $actor['ip']);
        });

        return $this->detail($actor, $id);
    }

    public function approveSettlement(array $actor, int $id, array $input): array
    {
        $remarks = $this->optionalText($input, 'remarks');
        $this->transaction(function () use ($actor, $id, $remarks): void {
            $separation = $this->lockOrFail($actor, $id);
            $this->assertStatus($separation, [self::STATUS_CALCULATED], 'Calculate the settlement before approving it.');
            $staff = $this->model->lockStaff($actor['branch_id'], (int) $separation['staff_id']);
            $this->assertDateOfLeavingApplied($separation, $staff);
            $settlements = $this->model->settlements($actor['branch_id'], $id);
            $open = $this->openSettlement($settlements);
            if ($open === null || $open['status'] !== self::SETTLEMENT_CALCULATED) {
                throw StaffSeparationException::conflict('No calculated settlement to approve.');
            }
            $this->assertSettlementCurrent($actor, $separation, $settlements, $open);

            $this->model->updateSettlement((int) $open['id'], [
                'status'      => self::SETTLEMENT_APPROVED,
                'approved_by' => $actor['id'],
                'approved_at' => $this->now(),
            ]);
            $this->model->updateSeparation($id, ['status' => self::STATUS_SETTLEMENT_APPROVED]);
            $this->model->audit($actor['id'], $id, 'UPDATE', 'settlement.approved', [
                'settlement_id' => (int) $open['id'],
                'net_amount'    => (float) $open['net_amount'],
            ], $remarks ?? 'Settlement approved', $actor['ip']);
        });

        return $this->detail($actor, $id);
    }

    /**
     * Records the settlement payment through the existing payroll tables:
     * one paid staff_payslip (+ breakup) per unpaid salary month and, for a
     * positive net, one expense + transaction (+ accounting voucher after
     * commit). A negative net is recorded as a recovery from the employee.
     *
     * @param array{payment_mode?:mixed,payment_date?:mixed,note?:mixed} $input
     */
    public function paySettlement(array $actor, int $id, array $input): array
    {
        $mode = trim((string) ($input['payment_mode'] ?? ''));
        $date = trim((string) ($input['payment_date'] ?? '')) ?: $this->today;
        $note = $this->optionalText($input, 'note') ?? '';
        $errors = [];
        if ($mode === '' || mb_strlen($mode) > 50) {
            $errors['payment_mode'] = 'Payment mode is required (max 50 characters).';
        }
        if (!$this->isDate($date)) {
            $errors['payment_date'] = 'Must be a date (YYYY-MM-DD).';
        } elseif ($date > $this->today) {
            $errors['payment_date'] = 'Payment date cannot be in the future.';
        }
        if ($errors !== []) {
            throw StaffSeparationException::validation($errors);
        }

        $payment = null;
        $this->transaction(function () use ($actor, $id, $mode, $date, $note, &$payment): void {
            $separation = $this->lockOrFail($actor, $id);
            $this->assertStatus($separation, [self::STATUS_SETTLEMENT_APPROVED], 'Only an approved settlement can be paid.');
            $staff = $this->model->lockStaff($actor['branch_id'], (int) $separation['staff_id']);
            $this->assertDateOfLeavingApplied($separation, $staff);
            $settlements = $this->model->settlements($actor['branch_id'], $id);
            $open = $this->openSettlement($settlements);
            if ($open === null || $open['status'] !== self::SETTLEMENT_APPROVED) {
                throw StaffSeparationException::conflict('No approved settlement to pay.');
            }
            $calculation = $this->assertSettlementCurrent($actor, $separation, $settlements, $open);
            $staffDetails = $this->staffOrFail($actor, (int) $separation['staff_id']);
            $expenseHeadID = (float) $open['net_amount'] > 0 ? $this->model->expenseHeadID() : 0;
            if ((float) $open['net_amount'] > 0 && $expenseHeadID <= 0) {
                throw StaffSeparationException::conflict('No system salary expense head (expense_head.is_system = 1) is set up for this school, so the payment cannot be recorded.', 'EXPENSE_HEAD_MISSING');
            }
            $settlementID = (int) $open['id'];
            $reference = 'Final settlement #' . $settlementID . ' (separation #' . $id . ')';

            $payslipIDs = [];
            foreach ($calculation['month_lines'] as $line) {
                if (!$line['creates_payslip'] || $line['excluded'] || $line['amount'] <= 0) {
                    continue;
                }
                $payslipIDs[] = $this->model->insertPayslip($this->payslipRow($actor, $separation, $line, $mode, $date, $reference . ($note !== '' ? ' - ' . $note : '')));
            }

            $net = (float) $open['net_amount'];
            $expenseID = null;
            $transactionID = null;
            if ($net > 0) {
                [$expenseID, $transactionID] = $this->model->insertExpense(
                    [
                        'fk_branchID'    => $actor['branch_id'],
                        'exp_head_id'    => $expenseHeadID,
                        'name'           => 'Staff Final Settlement',
                        'fk_vendor_id'   => '0',
                        'invoice_no'     => ($this->numberGenerator)($actor['branch_id']),
                        'voucher_number' => ($this->numberGenerator)($actor['branch_id']),
                        'payment_mode'   => $mode,
                        'date'           => $date,
                        'note'           => $reference . ($note !== '' ? ' - ' . $note : ''),
                        'amount'         => $net,
                        'documents'      => '',
                        'is_active'      => 'yes',
                    ],
                    [
                        'transaction_id'     => ($this->numberGenerator)($actor['branch_id']),
                        'transaction_amount' => $net,
                        'trans_type'         => 'Debit',
                        'type'               => 'school',
                        'fk_branchID'        => $actor['branch_id'],
                        'remarks'            => 'Final settlement - ' . $staffDetails['full_name'],
                        'transaction_date'   => $date,
                    ]
                );
            }

            $this->model->updateSettlement($settlementID, [
                'status'             => self::SETTLEMENT_PAID,
                'open_separation_id' => null,
                'payment_mode'       => $mode,
                'payment_date'       => $date,
                'payment_note'       => $note,
                'paid_by'            => $actor['id'],
                'paid_at'            => $this->now(),
                'payslip_ids'        => json_encode($payslipIDs),
                'expense_id'         => $expenseID,
                'transaction_id'     => $transactionID,
            ]);
            $this->model->updateSeparation($id, ['status' => self::STATUS_PAID]);
            $this->model->audit($actor['id'], $id, 'PAYMENT', $net >= 0 ? 'settlement.paid' : 'settlement.recovered', [
                'settlement_id' => $settlementID,
                'net_amount'    => $net,
                'payment_mode'  => $mode,
                'payment_date'  => $date,
                'payslip_ids'   => $payslipIDs,
                'expense_id'    => $expenseID,
            ], $note !== '' ? $note : 'Settlement payment recorded', $actor['ip']);

            $payment = [
                'branch_id'     => $actor['branch_id'],
                'user_id'       => $actor['id'],
                'settlement_id' => $settlementID,
                'amount'        => $net,
                'payment_mode'  => $mode,
                'payment_date'  => $date,
                'staff_name'    => (string) $staffDetails['full_name'],
                'note'          => $note,
            ];
        });

        if ($payment !== null && $payment['amount'] > 0 && $this->afterPayment !== null) {
            ($this->afterPayment)($payment);
        }

        return $this->detail($actor, $id);
    }

    // ------------------------------------------------------------------
    // Calculation
    // ------------------------------------------------------------------

    /**
     * @param list<array<string,mixed>> $settlements all settlements of the separation
     * @param list<array<string,mixed>> $adjustments validated
     * @param list<array<string,mixed>> $excluded    validated
     * @return array<string,mixed>
     */
    public function compute(array $actor, array $separation, array $settlements, array $adjustments, array $excluded): array
    {
        $branchID = $actor['branch_id'];
        $staffID = (int) $separation['staff_id'];
        $staff = $this->staffOrFail($actor, $staffID);
        if ($this->model->staffPayroll($branchID, $staffID) === null) {
            throw StaffSeparationException::conflict('This employee has no salary structure (payroll) set up, so the final salary cannot be calculated.', 'NO_SALARY_STRUCTURE');
        }

        $lwd = (string) $separation['last_working_day'];
        $lwdIdx = $this->monthIndex($lwd);
        $joining = $this->normalizeDate($staff['date_of_joining'] ?? null);
        $joiningIdx = $joining !== null ? $this->monthIndex($joining) : $lwdIdx;

        // Months a paid settlement already reconciled against its own LWD stay
        // in scope, so a corrected LWD re-reconciles them.
        $reconcileFromIdx = $lwdIdx;
        $priorLines = [];
        foreach ($this->paidSettlements($settlements) as $paid) {
            $reconcileFromIdx = min($reconcileFromIdx, $this->monthIndex((string) $paid['last_working_day']));
            $paidCalc = json_decode((string) $paid['calculation'], true) ?: [];
            foreach ((array) ($paidCalc['month_lines'] ?? []) as $line) {
                // Lines that created a payslip are already counted through staff_payslip.
                if (empty($line['creates_payslip']) && empty($line['excluded'])) {
                    $key = (int) $line['month_index'];
                    $priorLines[$key] = ($priorLines[$key] ?? 0.0) + (float) $line['amount'];
                }
            }
        }

        $sessionStart = $this->model->sessionStart($branchID, (int) $actor['session_id']);
        $windowFromIdx = max($joiningIdx, $sessionStart !== null ? $this->monthIndex($sessionStart) : $joiningIdx);
        $windowFromIdx = min($windowFromIdx, $reconcileFromIdx);

        $paidByMonth = [];
        foreach ($this->model->payslips($branchID, $staffID) as $payslip) {
            $key = $payslip['year'] * 12 + ($payslip['month'] - 1);
            $paidByMonth[$key]['amount'] = ($paidByMonth[$key]['amount'] ?? 0.0) + $payslip['amount'];
            $paidByMonth[$key]['ids'][] = $payslip['id'];
        }

        $excludedByMonth = [];
        foreach ($excluded as $item) {
            $excludedByMonth[$item['year'] * 12 + ($item['month'] - 1)] = $item['reason'];
        }

        $lines = [];
        for ($idx = $windowFromIdx; $idx <= $lwdIdx; $idx++) {
            $isPaid = isset($paidByMonth[$idx]);
            if ($idx < $reconcileFromIdx && $isPaid) {
                continue; // settled by regular payroll before the leaving date mattered
            }
            $engine = $this->runEngine($actor, $staffID, $idx);
            $entitlement = max(0.0, round((float) $engine['Total_Payable_Amount'], 2));
            if (!$isPaid) {
                $isExcluded = isset($excludedByMonth[$idx]);
                $lines[] = $this->monthLine($idx, 'salary', $entitlement, 0.0, 0.0, $entitlement, true, $isExcluded, $excludedByMonth[$idx] ?? null, [], $engine);
                continue;
            }
            $paid = round($paidByMonth[$idx]['amount'], 2);
            $prior = round($priorLines[$idx] ?? 0.0, 2);
            $lines[] = $this->monthLine($idx, 'reconciliation', $entitlement, $paid, $prior, round($entitlement - $paid - $prior, 2), false, false, null, $paidByMonth[$idx]['ids'], $engine);
        }

        // Payroll paid for months after the LWD month: nothing was earned.
        $afterLwd = array_filter(array_keys($paidByMonth + $priorLines), static function (int $idx) use ($lwdIdx): bool {
            return $idx > $lwdIdx;
        });
        sort($afterLwd);
        foreach ($afterLwd as $idx) {
            $paid = round($paidByMonth[$idx]['amount'] ?? 0.0, 2);
            $prior = round($priorLines[$idx] ?? 0.0, 2);
            $amount = round(0.0 - $paid - $prior, 2);
            if ($amount != 0.0) {
                $lines[] = $this->monthLine($idx, 'recovery', 0.0, $paid, $prior, $amount, false, false, null, $paidByMonth[$idx]['ids'] ?? [], null);
            }
        }

        $unknownExclusions = array_diff_key($excludedByMonth, array_flip(array_map(static function (array $line): int {
            return $line['kind'] === 'salary' ? $line['month_index'] : -1;
        }, $lines)));
        if ($unknownExclusions !== []) {
            throw StaffSeparationException::validation(['excluded_months' => 'Only unpaid salary months of this settlement can be excluded.']);
        }

        $salaryEarnings = 0.0;
        $salaryRecoveries = 0.0;
        $attendanceDeductions = 0.0;
        foreach ($lines as $line) {
            if ($line['excluded']) {
                continue;
            }
            if ($line['amount'] > 0) {
                $salaryEarnings += $line['amount'];
            } else {
                $salaryRecoveries += -$line['amount'];
            }
            if ($line['payroll'] !== null) {
                $attendanceDeductions += (float) $line['payroll']['Total_absent_dedection']
                    + (float) $line['payroll']['Total_penalty_dedection']
                    + (float) $line['payroll']['Total_unpaid_leave_dedection'];
            }
        }
        $adjustmentEarnings = 0.0;
        $adjustmentDeductions = 0.0;
        foreach ($adjustments as $adjustment) {
            if ($adjustment['direction'] === 'earning') {
                $adjustmentEarnings += $adjustment['amount'];
            } else {
                $adjustmentDeductions += $adjustment['amount'];
            }
        }
        $totalEarnings = round($salaryEarnings + $adjustmentEarnings, 2);
        $totalDeductions = round($salaryRecoveries + $adjustmentDeductions, 2);

        $finalLine = null;
        foreach ($lines as $line) {
            if ($line['month_index'] === $lwdIdx) {
                $finalLine = $line;
            }
        }
        $finalPayroll = $finalLine['payroll'] ?? [];
        $calendarDays = (int) date('t', strtotime($lwd));
        $perDayRate = $calendarDays > 0 ? round((float) ($finalPayroll['net_amount'] ?? 0) / $calendarDays, 2) : 0.0;

        $warnings = [];
        if ($lwd > $this->today) {
            $warnings[] = 'The last working day is in the future: days from today up to it are counted as payable (not absent). Recalculate after the last working day for exact attendance.';
        }
        $unpaidMonths = count(array_filter($lines, static function (array $line) use ($lwdIdx): bool {
            return $line['kind'] === 'salary' && $line['month_index'] < $lwdIdx && !$line['excluded'];
        }));
        if ($unpaidMonths > 0) {
            $warnings[] = $unpaidMonths . ' earlier month(s) have no payslip and are included in this settlement. Exclude a month if its salary was paid outside the ERP.';
        }

        return [
            'last_working_day' => $lwd,
            'reconcile_from'   => $this->monthKey($reconcileFromIdx),
            'window_from'      => $this->monthKey($windowFromIdx),
            'proration_basis'  => 'calendar_days',
            'month_lines'      => $lines,
            'adjustments'      => $adjustments,
            'excluded_months'  => $excluded,
            'summary'          => [
                'monthly_gross_salary'   => (float) ($finalPayroll['gross_salary'] ?? 0),
                'monthly_net_salary'     => (float) ($finalPayroll['net_amount'] ?? 0),
                'salary_period_from'     => max((string) $joining, $this->monthKey($windowFromIdx) . '-01'),
                'salary_period_to'       => $lwd,
                'final_month'            => $this->monthKey($lwdIdx),
                'final_month_calendar_days' => $calendarDays,
                'final_month_payable_days'  => $finalPayroll['payable_days'] ?? null,
                'final_month_not_employed_days' => $finalPayroll['not_employed_days'] ?? null,
                'final_month_entitlement'   => $finalLine['entitlement'] ?? 0.0,
                'salary_earnings'        => round($salaryEarnings, 2),
                'salary_recoveries'      => round($salaryRecoveries, 2),
                'attendance_deductions'  => round($attendanceDeductions, 2),
                'adjustment_earnings'    => round($adjustmentEarnings, 2),
                'adjustment_deductions'  => round($adjustmentDeductions, 2),
            ],
            'notice'           => $this->noticeInfo($separation, $lwd, $perDayRate),
            'warnings'         => $warnings,
            'totals'           => [
                'total_earnings'   => $totalEarnings,
                'total_deductions' => $totalDeductions,
                'net_amount'       => round($totalEarnings - $totalDeductions, 2),
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function monthLine(int $idx, string $kind, float $entitlement, float $paid, float $prior, float $amount, bool $createsPayslip, bool $excluded, ?string $excludedReason, array $payslipIDs, ?array $engine): array
    {
        return [
            'month_index'        => $idx,
            'year'               => intdiv($idx, 12),
            'month'              => $idx % 12 + 1,
            'kind'               => $kind,
            'entitlement'        => $entitlement,
            'already_paid'       => $paid,
            'prior_settlements'  => $prior,
            'amount'             => $excluded ? 0.0 : $amount,
            'creates_payslip'    => $createsPayslip && !$excluded,
            'excluded'           => $excluded,
            'excluded_reason'    => $excludedReason,
            'existing_payslip_ids' => $payslipIDs,
            'payroll'            => $engine === null ? null : array_intersect_key($engine, array_flip(self::ENGINE_FIELDS)),
        ];
    }

    private function runEngine(array $actor, int $staffID, int $idx): array
    {
        $result = ($this->payrollEngine)($staffID, $actor['branch_id'], (int) $actor['session_id'], $idx % 12 + 1, intdiv($idx, 12));
        if (!is_array($result) || !array_key_exists('Total_Payable_Amount', $result)) {
            throw new RuntimeException('Payroll engine returned no result for ' . $this->monthKey($idx));
        }

        return $result;
    }

    /**
     * Informational only - no notice policy exists in the ERP, so nothing
     * here is applied automatically; the admin adds a notice_pay /
     * notice_recovery adjustment when the policy calls for one.
     */
    private function noticeInfo(array $separation, string $lwd, float $perDayRate): array
    {
        $period = $separation['notice_period_days'] !== null && $separation['notice_period_days'] !== '' ? (int) $separation['notice_period_days'] : null;
        $noticeDate = $this->normalizeDate($separation['notice_date'] ?? null);
        $served = $noticeDate !== null ? (int) ((strtotime($lwd) - strtotime($noticeDate)) / 86400) + 1 : null;
        $waived = (int) ($separation['notice_waived'] ?? 0) === 1;
        $shortfall = ($period !== null && $served !== null && !$waived) ? max(0, $period - $served) : 0;

        return [
            'notice_date'          => $noticeDate,
            'notice_period_days'   => $period,
            'notice_served_days'   => $served,
            'notice_waived'        => $waived,
            'shortfall_days'       => $shortfall,
            'per_day_rate'         => $perDayRate,
            'suggested_recovery'   => round($shortfall * $perDayRate, 2),
        ];
    }

    /**
     * Recomputes with the stored inputs and refuses when attendance, leave,
     * payroll or payslips changed since the settlement was calculated.
     */
    private function assertSettlementCurrent(array $actor, array $separation, array $settlements, array $open): array
    {
        $adjustments = json_decode((string) $open['adjustments'], true) ?: [];
        $excluded = json_decode((string) $open['excluded_months'], true) ?: [];
        $fresh = $this->compute($actor, $separation, $settlements, $adjustments, $excluded);
        $stored = json_decode((string) $open['calculation'], true) ?: [];

        $amounts = static function (array $calc): array {
            $out = [];
            foreach ((array) ($calc['month_lines'] ?? []) as $line) {
                $out[(int) $line['month_index'] . ':' . $line['kind']] = round((float) $line['amount'], 2);
            }
            ksort($out);

            return $out;
        };
        if ((string) $open['last_working_day'] !== (string) $separation['last_working_day']
            || round((float) $open['net_amount'], 2) !== $fresh['totals']['net_amount']
            || $amounts($stored) !== $amounts($fresh)) {
            throw StaffSeparationException::conflict('Attendance, leave, payroll or payslips changed after this settlement was calculated. Recalculate and approve it again.', 'SETTLEMENT_STALE');
        }

        return $fresh;
    }

    private function payslipRow(array $actor, array $separation, array $line, string $mode, string $date, string $note): array
    {
        $payroll = $line['payroll'];

        return [
            'fk_branchID'           => $actor['branch_id'],
            'staff_id'              => (int) $separation['staff_id'],
            'total_absent'          => (int) $payroll['no_of_absent'],
            'basic'                 => (float) $payroll['basic_salary'],
            'it_declarationPERyear' => 0,
            'total_deduction'       => (float) $payroll['Total_deduction'],
            'total_fullday_working' => (int) $payroll['Total_Fullday_Working'],
            'Total_Payable_Amount'  => $line['amount'],
            'leave_deduction'       => (float) $payroll['Total_unpaid_leave_dedection'],
            'absent_deducion'       => (float) $payroll['Total_absent_dedection'],
            'profession_tax'        => 0,
            'h_r_a'                 => '',
            'tds'                   => 0,
            'pf'                    => 0,
            'esi'                   => 0,
            'net_salary'            => (float) $payroll['net_amount'],
            'status'                => 'paid',
            'month'                 => sprintf('%02d', $line['month']),
            'year'                  => (string) $line['year'],
            'payment_mode'          => $mode,
            'payment_date'          => $date,
            'note'                  => mb_substr($note, 0, 1000),
            'remark'                => 'staff_separation:' . (int) $separation['id'],
        ];
    }

    // ------------------------------------------------------------------
    // Validation
    // ------------------------------------------------------------------

    /**
     * Full set of editable fields, merged over $current for updates.
     *
     * @return array<string,mixed>
     */
    private function validateSeparationFields(array $input, array $current): array
    {
        $value = static function (string $key) use ($input, $current) {
            return array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        };
        $errors = [];

        $type = (string) $value('separation_type');
        if (!in_array($type, self::TYPES, true)) {
            $errors['separation_type'] = 'Choose one of: ' . implode(', ', self::TYPES) . '.';
        }
        $lwd = (string) $value('last_working_day');
        if (!$this->isDate($lwd)) {
            $errors['last_working_day'] = 'Last working day is required (YYYY-MM-DD).';
        }
        $noticeDate = $value('notice_date');
        $noticeDate = ($noticeDate === null || $noticeDate === '') ? null : (string) $noticeDate;
        if ($noticeDate !== null && !$this->isDate($noticeDate)) {
            $errors['notice_date'] = 'Must be a date (YYYY-MM-DD).';
        } elseif ($noticeDate !== null && $this->isDate($lwd) && $noticeDate > $lwd) {
            $errors['notice_date'] = 'Notice / resignation date cannot be after the last working day.';
        }
        $period = $value('notice_period_days');
        $period = ($period === null || $period === '') ? null : $period;
        if ($period !== null && (filter_var($period, FILTER_VALIDATE_INT) === false || (int) $period < 0 || (int) $period > 365)) {
            $errors['notice_period_days'] = 'Must be a whole number of days between 0 and 365.';
        }
        $waived = $value('notice_waived');
        foreach (['reason', 'remarks'] as $key) {
            if ($value($key) !== null && mb_strlen((string) $value($key)) > self::MAX_TEXT) {
                $errors[$key] = 'Max ' . self::MAX_TEXT . ' characters.';
            }
        }
        if ($type === 'other' && trim((string) $value('reason')) === '') {
            $errors['reason'] = 'Give a reason for separation type "other".';
        }
        if ($errors !== []) {
            throw StaffSeparationException::validation($errors);
        }

        return [
            'separation_type'    => $type,
            'reason'             => $value('reason') !== null ? trim((string) $value('reason')) : null,
            'notice_date'        => $noticeDate,
            'notice_period_days' => $period !== null ? (int) $period : null,
            'notice_waived'      => filter_var($waived, FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
            'last_working_day'   => $lwd,
            'remarks'            => $value('remarks') !== null ? trim((string) $value('remarks')) : null,
        ];
    }

    /**
     * @return list<array{type:string,direction:string,label:string,amount:float,remarks:?string}>
     */
    public function validateAdjustments($adjustments): array
    {
        if (!is_array($adjustments) || count($adjustments) > self::MAX_ADJUSTMENTS) {
            throw StaffSeparationException::validation(['adjustments' => 'Must be a list of at most ' . self::MAX_ADJUSTMENTS . ' items.']);
        }
        $errors = [];
        $clean = [];
        foreach (array_values($adjustments) as $i => $item) {
            $field = 'adjustments.' . $i;
            if (!is_array($item)) {
                $errors[$field] = 'Must be an object.';
                continue;
            }
            $type = (string) ($item['type'] ?? '');
            if (!isset(self::ADJUSTMENT_TYPES[$type])) {
                $errors[$field . '.type'] = 'Choose one of: ' . implode(', ', array_keys(self::ADJUSTMENT_TYPES)) . '.';
                continue;
            }
            $amount = $item['amount'] ?? null;
            if (!is_numeric($amount) || (float) $amount <= 0 || (float) $amount > self::MAX_AMOUNT || round((float) $amount, 2) != (float) $amount) {
                $errors[$field . '.amount'] = 'Must be a positive amount with at most 2 decimals.';
                continue;
            }
            $label = trim((string) ($item['label'] ?? ''));
            $remarks = isset($item['remarks']) ? trim((string) $item['remarks']) : null;
            if (mb_strlen($label) > 150 || ($remarks !== null && mb_strlen($remarks) > 500)) {
                $errors[$field . '.label'] = 'Label max 150, remarks max 500 characters.';
                continue;
            }
            if (in_array($type, ['other_earning', 'other_deduction'], true) && $label === '') {
                $errors[$field . '.label'] = 'Describe this adjustment.';
                continue;
            }
            $clean[] = [
                'type'      => $type,
                'direction' => self::ADJUSTMENT_TYPES[$type],
                'label'     => $label !== '' ? $label : ucwords(str_replace('_', ' ', $type)),
                'amount'    => round((float) $amount, 2),
                'remarks'   => $remarks !== '' ? $remarks : null,
            ];
        }
        if ($errors !== []) {
            throw StaffSeparationException::validation($errors);
        }

        return $clean;
    }

    /**
     * @return list<array{year:int,month:int,reason:string}>
     */
    public function validateExcludedMonths($excluded): array
    {
        if (!is_array($excluded) || count($excluded) > 24) {
            throw StaffSeparationException::validation(['excluded_months' => 'Must be a list of at most 24 items.']);
        }
        $clean = [];
        foreach (array_values($excluded) as $i => $item) {
            $year = is_array($item) ? filter_var($item['year'] ?? null, FILTER_VALIDATE_INT) : false;
            $month = is_array($item) ? filter_var($item['month'] ?? null, FILTER_VALIDATE_INT) : false;
            $reason = is_array($item) ? trim((string) ($item['reason'] ?? '')) : '';
            if ($year === false || $year < 2000 || $year > 2100 || $month === false || $month < 1 || $month > 12 || $reason === '' || mb_strlen($reason) > 500) {
                throw StaffSeparationException::validation(['excluded_months.' . $i => 'Needs year, month (1-12) and a reason.']);
            }
            $clean[$year * 12 + $month] = ['year' => $year, 'month' => $month, 'reason' => $reason];
        }

        return array_values($clean);
    }

    // ------------------------------------------------------------------
    // Guards / helpers
    // ------------------------------------------------------------------

    private function assertStaffSeparable(array $staff, string $lwd): void
    {
        if (($staff['status'] ?? '') !== 'Active') {
            throw StaffSeparationException::conflict('This employee is not active (already separated or deactivated).', 'STAFF_NOT_ACTIVE');
        }
        $this->assertLwdAfterJoining($staff, $lwd);
    }

    private function assertLwdAfterJoining(array $staff, string $lwd): void
    {
        $joining = $this->normalizeDate($staff['date_of_joining'] ?? null);
        if ($joining !== null && $lwd < $joining) {
            throw StaffSeparationException::validation(['last_working_day' => 'Cannot be earlier than the date of joining (' . $joining . ').']);
        }
    }

    /**
     * The engine reads staff.date_of_leaving, so it must hold this
     * separation's LWD (someone may have edited the staff row directly).
     */
    private function assertDateOfLeavingApplied(array $separation, ?array $staff): void
    {
        if ($staff === null) {
            throw StaffSeparationException::notFound('Employee not found in this branch.');
        }
        if ($this->normalizeDate($staff['date_of_leaving'] ?? null) !== (string) $separation['last_working_day']) {
            throw StaffSeparationException::conflict('staff.date_of_leaving does not match the approved last working day. Reopen or correct the separation.', 'DATE_OF_LEAVING_MISMATCH');
        }
    }

    private function assertStatus(array $separation, array $allowed, string $message): void
    {
        if (!in_array($separation['status'], $allowed, true)) {
            throw StaffSeparationException::conflict($message . ' (current status: ' . $separation['status'] . ')');
        }
    }

    private function assertNoPaidSettlement(array $actor, array $separation, string $message): void
    {
        if ((int) $separation['is_correction'] === 1 || $this->paidSettlements($this->model->settlements($actor['branch_id'], (int) $separation['id'])) !== []) {
            throw StaffSeparationException::conflict($message, 'SETTLEMENT_ALREADY_PAID');
        }
    }

    private function undoDateOfLeaving(array $actor, array $separation): ?string
    {
        if ((int) $separation['date_of_leaving_applied'] !== 1) {
            return null;
        }
        $this->model->lockStaff($actor['branch_id'], (int) $separation['staff_id']);
        $previous = $this->normalizeDate($separation['previous_date_of_leaving'] ?? null);
        $this->model->setStaffDateOfLeaving($actor['branch_id'], (int) $separation['staff_id'], $previous);

        return $previous ?? 'NULL';
    }

    private function voidOpenSettlement(array $actor, int $separationID): void
    {
        $open = $this->openSettlement($this->model->settlements($actor['branch_id'], $separationID));
        if ($open !== null) {
            $this->model->updateSettlement((int) $open['id'], ['status' => self::SETTLEMENT_VOID, 'open_separation_id' => null]);
        }
    }

    private function lockOrFail(array $actor, int $id): array
    {
        $separation = $this->model->lockSeparation($actor['branch_id'], $id);
        if ($separation === null) {
            throw StaffSeparationException::notFound();
        }

        return $separation;
    }

    private function staffOrFail(array $actor, int $staffID): array
    {
        $staff = $this->model->findStaff($actor['branch_id'], $staffID);
        if ($staff === null) {
            throw StaffSeparationException::notFound('Employee not found in this branch.');
        }

        return $staff;
    }

    private function transaction(callable $work): void
    {
        $this->model->begin();
        try {
            $work();
        } catch (Throwable $throwable) {
            $this->model->rollback();
            throw $throwable;
        }
        if (!$this->model->commit()) {
            throw new RuntimeException('Database transaction failed.');
        }
    }

    private function openSettlement(array $settlements): ?array
    {
        foreach ($settlements as $settlement) {
            if (in_array($settlement['status'], [self::SETTLEMENT_CALCULATED, self::SETTLEMENT_APPROVED], true)) {
                return $settlement;
            }
        }

        return null;
    }

    private function paidSettlements(array $settlements): array
    {
        return array_values(array_filter($settlements, static function (array $settlement): bool {
            return $settlement['status'] === self::SETTLEMENT_PAID;
        }));
    }

    private function nextSequence(array $settlements): int
    {
        $max = 0;
        foreach ($settlements as $settlement) {
            $max = max($max, (int) $settlement['sequence_no']);
        }

        return $max + 1;
    }

    private function latestSettlement(array $settlements): ?array
    {
        $latest = null;
        foreach ($settlements as $settlement) {
            if ($settlement['status'] !== self::SETTLEMENT_VOID) {
                $latest = $settlement;
            }
        }

        return $latest;
    }

    /**
     * Buttons the frontend may show for the current state.
     *
     * @return list<string>
     */
    private function allowedActions(array $separation): array
    {
        $correction = (int) $separation['is_correction'] === 1;
        $prePayment = in_array($separation['status'], self::PRE_PAYMENT_STATUSES, true);
        $map = [
            self::STATUS_DRAFT               => ['update', 'approve', 'reject', 'cancel'],
            self::STATUS_APPROVED            => ['calculate_settlement'],
            self::STATUS_CALCULATED          => ['calculate_settlement', 'approve_settlement'],
            self::STATUS_SETTLEMENT_APPROVED => ['calculate_settlement', 'pay_settlement'],
            self::STATUS_PAID                => ['finalize', 'correct'],
            self::STATUS_FINALIZED           => ['correct'],
        ];
        $actions = $map[$separation['status']] ?? [];
        if ($prePayment) {
            $actions = array_merge($actions, $correction ? ['correct'] : ['reopen', 'cancel']);
        }

        return $actions;
    }

    private function presentSeparation(array $row): array
    {
        foreach (['id', 'fk_branchID', 'staff_id', 'notice_waived', 'date_of_leaving_applied', 'is_correction', 'created_by', 'approved_by', 'finalized_by', 'settlement_id'] as $key) {
            if (array_key_exists($key, $row) && $row[$key] !== null) {
                $row[$key] = (int) $row[$key];
            }
        }
        if (array_key_exists('settlement_amount', $row) && $row['settlement_amount'] !== null) {
            $row['settlement_amount'] = (float) $row['settlement_amount'];
        }
        $row['date_of_leaving'] = $this->normalizeDate($row['date_of_leaving'] ?? null);
        unset($row['open_staff_id']);

        return $row;
    }

    private function presentSettlement(array $row): array
    {
        foreach (['calculation', 'adjustments', 'excluded_months', 'payslip_ids'] as $key) {
            $row[$key] = $row[$key] !== null ? json_decode((string) $row[$key], true) : null;
        }
        foreach (['total_earnings', 'total_deductions', 'net_amount'] as $key) {
            $row[$key] = (float) $row[$key];
        }
        $row['direction'] = $row['net_amount'] >= 0 ? 'payable_to_employee' : 'recoverable_from_employee';
        unset($row['open_separation_id']);

        return $row;
    }

    private function diff(array $current, array $fields): array
    {
        $changes = [];
        foreach ($fields as $key => $value) {
            $old = $current[$key] ?? null;
            if ((string) $old !== (string) $value) {
                $changes[$key] = ['old' => $old, 'new' => $value];
            }
        }

        return $changes;
    }

    private function requiredText(array $input, string $key): string
    {
        $text = $this->optionalText($input, $key);
        if ($text === null) {
            throw StaffSeparationException::validation([$key => 'This field is required.']);
        }

        return $text;
    }

    private function optionalText(array $input, string $key): ?string
    {
        $text = trim((string) ($input[$key] ?? ''));
        if (mb_strlen($text) > self::MAX_TEXT) {
            throw StaffSeparationException::validation([$key => 'Max ' . self::MAX_TEXT . ' characters.']);
        }

        return $text !== '' ? $text : null;
    }

    private function positiveInt($value): ?int
    {
        $int = filter_var($value, FILTER_VALIDATE_INT);

        return ($int !== false && $int > 0) ? $int : null;
    }

    private function isDate($value): bool
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $value));

        return checkdate($m, $d, $y) && $y >= 1900;
    }

    /** staff dates use NULL or 0000-00-00 for "not set" */
    private function normalizeDate($date): ?string
    {
        if ($date === null || $date === '' || strpos((string) $date, '0000-00-00') === 0) {
            return null;
        }

        return substr((string) $date, 0, 10);
    }

    private function monthIndex(string $date): int
    {
        return (int) substr($date, 0, 4) * 12 + (int) substr($date, 5, 2) - 1;
    }

    private function monthKey(int $idx): string
    {
        return sprintf('%04d-%02d', intdiv($idx, 12), $idx % 12 + 1);
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
