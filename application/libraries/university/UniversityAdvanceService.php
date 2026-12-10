<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExpenseSupport.php';

/**
 * Advances, imprest, payments to staff and the M9 reports (module M9; design
 * docs/university/E5_M9_Expenses_Advances_Design.html, M9-Q6, Q7).
 *
 * Advance: made when a request with an advance is approved (purpose) or an
 * imprest is approved; paid by a staff payment; settled by the claim of the
 * request (UniversityExpenseClaimService), by a return (Dr bank, Cr
 * staff_advance / imprest; source uni_exp_advance event returned, document =
 * the advance event) or by salary recovery (Dr salary_recovery, Cr
 * staff_advance; event recovered). Payroll is not changed: the finance office
 * marks an amount for recovery, deducts it through the existing payroll and
 * records the recovery here.
 *
 * Imprest: a unit's custodian holds a fixed amount (M4 uni_exp_imprest); its
 * advance is paid like any other; top-up claims (claim kind imprest) are paid
 * back to the custodian, so the imprest is full again; closing needs the whole
 * amount back in cash and no top-up claim open.
 *
 * Payment: the finance office pays approved claims (what is still payable, in
 * full) and approved advances of ONE staff member from a paying account
 * (bank_... rule of uni_exp_payment / paid); one Payment voucher (Dr
 * staff_payable, Dr staff_advance, Dr imprest, Cr bank). No second approval
 * (M9-Q6): the documents were approved; every payment is audited. A pay run
 * makes one payment per payee in one go and gives a bank advice list. A
 * payment can be cancelled: the voucher is reversed and the claims and
 * advances are payable again (not when the advance was used since).
 */
class UniversityAdvanceService
{
    use UniversityExpenseSupport;

    private const MAX_ITEMS = 200;

    private string $auditModule = 'UniversityExpense';
    private $model;
    private ?UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    private UniversityBudgetControl $control;
    /** @var callable|null */
    private $poster;
    private ?string $fileRoot = null;
    /** @var object|null renderer with render(string $html): string */
    private $pdf;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?callable $poster, ?callable $audit = null, ?callable $today = null,
        ?callable $now = null, $pdf = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->poster = $poster;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->pdf = $pdf;
        $this->control = new UniversityBudgetControl($model, $workflow, $audit, $this->today, $this->now, $scopes);
    }

    /** @return array<string, callable> listener for uni_exp_imprest */
    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_exp_imprest' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, null, $today, $now))->decideImprest($branchId, $id, $status, $instanceId);
            },
        ];
    }

    // ================================================================ advances

    /** Filters: staff_id, status, advance_kind, overdue (1), mine (1). Staff see their own and their units'. */
    public function advances(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        foreach (['status', 'advance_kind'] as $key) {
            if (is_string($filters[$key] ?? null) && $filters[$key] !== '') {
                $where[$key] = $filters[$key];
            }
        }
        if (($v = self::id($filters['staff_id'] ?? null)) !== null) {
            $where['staff_id'] = $v;
        }
        if (self::bool($filters['mine'] ?? false) && self::staffOf($actor) !== null) {
            $where['staff_id'] = self::staffOf($actor);
        }
        $today = ($this->today)();
        $rows = array_filter($this->model->advances($actor['branch_id'], $where), fn ($a) => $this->canSee($actor, $a));
        if (self::bool($filters['overdue'] ?? false)) {
            $rows = array_filter($rows, fn ($a) => $this->overdue($a, $today));
        }

        return array_values(array_map(fn ($a) => $this->presentAdvance($a, false), $rows));
    }

    public function advance(array $actor, int $id): array
    {
        $this->assertReady($actor);

        return $this->presentAdvance($this->requireAdvance($actor, $id), true);
    }

    /** {date?, bank_role, amount, reference?} Finance office: money paid back by the staff member (or the custodian). */
    public function returnAdvance(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $date = $this->date($input['date'] ?? ($this->today)(), 'date', $errors, true, 'Date');
        $amount = $this->amountIn($input['amount'] ?? null, 'amount', $errors);
        $reference = $this->text($input['reference'] ?? null, 60, 'reference', $errors, false, 'Receipt / UTR number');
        $role = is_string($input['bank_role'] ?? null) ? trim($input['bank_role']) : '';
        if ($date !== null && !in_array($role, array_column($this->model->expBankRoles($branch, 'uni_exp_advance', 'returned', $date), 'line_role'), true)) {
            $errors['bank_role'] = 'Choose the receiving account (bank_... posting rule of uni_exp_advance / returned in force on the date).';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $date, $amount, $reference, $role) {
            $a = $this->model->advance($branch, $id, true);
            if ($a === null) {
                throw UniversityException::notFound('Advance not found.');
            }
            $this->assertOpen($a);
            if ($a['advance_kind'] === 'imprest') {
                throw UniversityException::conflict('An imprest is given back by closing it.', 'USE_IMPREST_CLOSE');
            }
            $this->moneyBack($actor, $a, 'returned', $amount, $date, $reference, $role, 'Return of advance ' . $a['advance_no'] . ' by ' . $a['staff_name']);
        });
        $this->log($actor, 'UPDATE', $id, [], ['returned' => self::rupees($amount), 'date' => $date], 'Advance returned');

        return $this->advance($actor, $id);
    }

    /** {amount} Finance office: the total to be recovered from salary (0 clears it). */
    public function markRecovery(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $amount = self::moneyOrZero($input['amount'] ?? null, null);
        if ($amount === null) {
            throw UniversityException::validation(['amount' => 'Amount to recover: 0 or more, with up to 2 decimals.']);
        }
        $this->model->transaction(function () use ($branch, $id, $amount) {
            $a = $this->model->advance($branch, $id, true);
            if ($a === null) {
                throw UniversityException::notFound('Advance not found.');
            }
            $this->assertOpen($a);
            if ($a['advance_kind'] !== 'purpose') {
                throw UniversityException::conflict('Only a purpose advance is recovered from salary.', 'INVALID_STATUS');
            }
            if ($amount > self::outstanding($a)) {
                throw UniversityException::validation(['amount' => 'At most what is outstanding (' . self::rupees(self::outstanding($a)) . ').']);
            }
            $this->model->updateAdvance($id, ['recovery_marked' => self::rupees($amount)]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['recovery_marked' => self::rupees($amount)], 'Advance marked for salary recovery');

        return $this->advance($actor, $id);
    }

    /** {amount, payslip_month (YYYY-MM), date?} Finance office: recovered through payroll; posts Dr salary_recovery, Cr staff_advance. */
    public function recover(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $date = $this->date($input['date'] ?? ($this->today)(), 'date', $errors, true, 'Date');
        $amount = $this->amountIn($input['amount'] ?? null, 'amount', $errors);
        $month = is_string($input['payslip_month'] ?? null) ? trim($input['payslip_month']) : '';
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $errors['payslip_month'] = 'Payslip month as YYYY-MM.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $date, $amount, $month) {
            $a = $this->model->advance($branch, $id, true);
            if ($a === null) {
                throw UniversityException::notFound('Advance not found.');
            }
            $this->assertOpen($a);
            if ($a['advance_kind'] !== 'purpose') {
                throw UniversityException::conflict('Only a purpose advance is recovered from salary.', 'INVALID_STATUS');
            }
            $this->moneyBack($actor, $a, 'recovered', $amount, $date, 'Payslip ' . $month, null, 'Salary recovery ' . $month . ' of advance ' . $a['advance_no'] . ' from ' . $a['staff_name']);
        });
        $this->log($actor, 'UPDATE', $id, [], ['recovered' => self::rupees($amount), 'payslip_month' => $month], 'Advance recovered from salary');

        return $this->advance($actor, $id);
    }

    // ================================================================ imprests

    /** Filters: status, mine. */
    public function imprests(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        if (is_string($filters['status'] ?? null) && $filters['status'] !== '') {
            $where['status'] = $filters['status'];
        }

        return array_values(array_map(fn ($i) => $this->presentImprest($i, false), array_filter($this->model->imprests($actor['branch_id'], $where),
            fn ($i) => $this->canSeeImprest($actor, $i) && (!self::bool($filters['mine'] ?? false) || (int) $i['custodian_staff_id'] === self::staffOf($actor)))));
    }

    public function imprest(array $actor, int $id): array
    {
        $this->assertReady($actor);

        return $this->presentImprest($this->requireImprest($actor, $id), true);
    }

    /** {org_unit_id, custodian_staff_id, amount, purpose} By the finance office or staff whose scope covers the unit. */
    public function createImprest(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $unit = $this->activeUnit($branch, $input['org_unit_id'] ?? null, $errors);
        if ($unit !== null && !$this->isFinance($actor) && !$this->inScope($actor, $unit)) {
            throw new UniversityException(403, 'You can only set up an imprest for a unit in your scope.', 'FORBIDDEN');
        }
        $row = $this->imprestFields($branch, $input, null, $errors);
        $id = $this->model->insertImprest($row + ['fk_branchID' => $branch, 'org_unit_id' => $unit, 'status' => 'draft', 'created_by' => $actor['id']]);
        $this->log($actor, 'CREATE', $id, [], $row + ['org_unit_id' => $unit], 'Imprest drafted');

        return $this->imprest($actor, $id);
    }

    /** {custodian_staff_id?, amount?, purpose?} while draft or returned. */
    public function updateImprest(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $current = $this->requireImprest($actor, $id);
        $errors = [];
        $row = $this->imprestFields($actor['branch_id'], $input, $current, $errors);
        $this->model->transaction(function () use ($actor, $id, $row) {
            $i = $this->model->imprest($actor['branch_id'], $id, true);
            if (!in_array($i['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned imprest can be changed; this one is ' . $i['status'] . '.', 'INVALID_STATUS');
            }
            $this->model->updateImprest($id, $row);
        });
        $this->log($actor, 'UPDATE', $id, [], $row, 'Imprest changed');

        return $this->imprest($actor, $id);
    }

    /** Sends a draft (or resubmits a returned) imprest into uni_exp_imprest, in the custodian's name (the custodian cannot approve it). */
    public function submitImprest(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->requireImprest($actor, $id);
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $this->model->transaction(function () use ($branch, $id) {
            $i = $this->model->imprest($branch, $id, true);
            if (!in_array($i['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned imprest can be sent; this one is ' . $i['status'] . '.', 'INVALID_STATUS');
            }
            if ($this->model->imprests($branch, ['custodian_staff_id' => (int) $i['custodian_staff_id'], 'statuses' => ['pending', 'approved', 'active']]) !== []) {
                throw UniversityException::conflict($i['custodian_name'] . ' already holds an imprest; close it first.', 'IMPREST_EXISTS');
            }
            $custodian = ['id' => (int) $i['custodian_staff_id'], 'branch_id' => $branch, 'is_admin' => false, 'ip' => null];
            if ($i['status'] === 'returned') {
                $this->workflow->resubmit($custodian, (int) $i['workflow_instance_id'], ['amount' => $i['amount']]);
            } else {
                $this->workflow->submit($custodian, ['document_type' => 'uni_exp_imprest', 'document_id' => $id, 'org_unit_id' => (int) $i['org_unit_id'], 'amount' => $i['amount'],
                    'document_ref' => mb_substr('Imprest ' . $i['org_unit_name'] . ' ' . $i['custodian_name'], 0, 60)], true);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'pending'], 'Imprest sent for approval');

        return $this->imprest($actor, $id);
    }

    /** {reason} Draft / returned: cancelled. Approved not yet paid: cancelled with its advance. */
    public function cancelImprest(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->requireImprest($actor, $id);
        $this->model->transaction(function () use ($actor, $id, $reason) {
            $i = $this->model->imprest($actor['branch_id'], $id, true);
            if ($i['status'] === 'approved') {
                $this->assertFinance($actor);
                $this->model->updateAdvance((int) $i['advance_id'], ['status' => 'cancelled']);
            } elseif (!in_array($i['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('This imprest is ' . $i['status'] . ($i['status'] === 'active' ? '; close it instead.' : '.'), 'INVALID_STATUS');
            }
            $this->model->updateImprest($id, ['status' => 'cancelled', 'close_reason' => $reason]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason], 'Imprest cancelled');

        return $this->imprest($actor, $id);
    }

    /** {date?, bank_role, reference?, reason} Finance office: the whole amount came back in cash; no top-up claim may be open. */
    public function closeImprest(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $date = $this->date($input['date'] ?? ($this->today)(), 'date', $errors, true, 'Date');
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        $reference = $this->text($input['reference'] ?? null, 60, 'reference', $errors, false, 'Receipt number');
        $role = is_string($input['bank_role'] ?? null) ? trim($input['bank_role']) : '';
        if ($date !== null && !in_array($role, array_column($this->model->expBankRoles($branch, 'uni_exp_advance', 'returned', $date), 'line_role'), true)) {
            $errors['bank_role'] = 'Choose the receiving account (bank_... posting rule of uni_exp_advance / returned in force on the date).';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $date, $reason, $reference, $role) {
            $i = $this->model->imprest($branch, $id, true);
            if ($i === null) {
                throw UniversityException::notFound('Imprest not found.');
            }
            if ($i['status'] !== 'active') {
                throw UniversityException::conflict('Only an active (paid) imprest is closed; this one is ' . $i['status'] . '.', 'INVALID_STATUS');
            }
            if (($open = $this->model->openImprestClaims($id)) !== []) {
                throw UniversityException::conflict('Top-up claim ' . $open[0]['claim_no'] . ' is still open; finish or cancel it first.', 'CLAIM_EXISTS');
            }
            $a = $this->model->advance($branch, (int) $i['advance_id'], true);
            $this->moneyBack($actor, $a, 'returned', self::outstanding($a), $date, $reference, $role, 'Imprest of ' . $i['org_unit_name'] . ' closed, cash returned by ' . $i['custodian_name']);
            $this->model->updateImprest($id, ['status' => 'closed', 'closed_at' => ($this->now)(), 'close_reason' => $reason]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'closed', 'reason' => $reason], 'Imprest closed');

        return $this->imprest($actor, $id);
    }

    /** Listener body for uni_exp_imprest. */
    public function decideImprest(int $branchId, int $id, string $status, int $instanceId): void
    {
        $i = $this->model->imprest($branchId, $id, true);
        if ($i === null) {
            return;
        }
        if ($status !== 'approved') {
            $this->model->updateImprest($id, ['workflow_instance_id' => $instanceId, 'status' => ['cancelled' => 'draft'][$status] ?? $status]);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $year = $this->finYear($branchId, ($this->today)());
        $this->model->insertAdvance(['fk_branchID' => $branchId, 'advance_no' => $this->nextNumber($branchId, (int) $actor['id'], 'uni_exp_advance', $year), 'year_id' => (int) $year['id'],
            'advance_kind' => 'imprest', 'imprest_id' => $id, 'staff_id' => (int) $i['custodian_staff_id'], 'org_unit_id' => (int) $i['org_unit_id'], 'amount' => $i['amount'],
            'status' => 'approved', 'created_by' => $actor['id']]);
        $this->model->updateImprest($id, ['status' => 'approved', 'workflow_instance_id' => $instanceId, 'approved_at' => ($this->now)()]);
    }

    // ================================================================ payments

    /** {date?} Paying accounts: bank_... roles of uni_exp_payment / paid; receiving accounts of uni_exp_advance / returned. */
    public function bankAccounts(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $errors = [];
        $date = $this->date($filters['date'] ?? ($this->today)(), 'date', $errors, true, 'Date');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $map = static fn ($rows) => array_map(static fn ($r) => ['bank_role' => $r['line_role'], 'ledger_id' => (int) $r['ledger_id'], 'ledger_name' => $r['ledger_name'], 'ledger_code' => $r['ledger_code'],
            'active' => $r['ledger_status'] === 'active'], $rows);

        return ['paying' => $map($this->model->expBankRoles($actor['branch_id'], 'uni_exp_payment', 'paid', $date)),
            'receiving' => $map($this->model->expBankRoles($actor['branch_id'], 'uni_exp_advance', 'returned', $date))];
    }

    /** {staff_id?} What can be paid: approved claims with something payable and approved advances, per staff member with the bank details. */
    public function payables(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $staffId = self::id($filters['staff_id'] ?? null);
        $out = [];
        foreach ($this->model->claims($branch, ['payable' => true] + ($staffId ? ['staff_id' => $staffId] : []), 5000) as $c) {
            $out[(int) $c['staff_id']]['claims'][] = ['claim_id' => (int) $c['id'], 'claim_no' => $c['claim_no'], 'title' => $c['title'],
                'amount' => self::rupees(self::dbPaise($c['payable_amount']) - self::dbPaise($c['paid_amount']))];
        }
        foreach ($this->model->advances($branch, ['status' => 'approved'] + ($staffId ? ['staff_id' => $staffId] : []), 5000) as $a) {
            $out[(int) $a['staff_id']]['advances'][] = ['advance_id' => (int) $a['id'], 'advance_no' => $a['advance_no'], 'advance_kind' => $a['advance_kind'], 'amount' => $a['amount']];
        }
        $rows = [];
        foreach ($out as $sid => $items) {
            $s = $this->model->staffRow($branch, $sid);
            $total = array_sum(array_map(static fn ($i) => self::paise($i['amount']), array_merge($items['claims'] ?? [], $items['advances'] ?? [])));
            $rows[] = ['staff_id' => $sid, 'staff_name' => $s['full_name'] ?? null, 'bank_account_no' => $s['bank_account_no'] ?? null, 'ifsc_code' => $s['ifsc_code'] ?? null,
                'claims' => $items['claims'] ?? [], 'advances' => $items['advances'] ?? [], 'total' => self::rupees($total)];
        }
        usort($rows, static fn ($a, $b) => strcmp((string) $a['staff_name'], (string) $b['staff_name']));

        return $rows;
    }

    /** Filters: staff_id, status, pay_run. */
    public function payments(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $where = [];
        foreach (['status', 'pay_run'] as $key) {
            if (is_string($filters[$key] ?? null) && $filters[$key] !== '') {
                $where[$key] = mb_substr($filters[$key], 0, 40);
            }
        }
        if (($v = self::id($filters['staff_id'] ?? null)) !== null) {
            $where['staff_id'] = $v;
        }

        return array_map(fn ($p) => $this->presentPayment($p, false), $this->model->expPayments($actor['branch_id'], $where));
    }

    public function payment(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);

        return $this->presentPayment($this->requirePayment($actor['branch_id'], $id), true);
    }

    /** {staff_id, payment_date?, bank_role, payment_mode_id?, instrument_no?, claim_ids?: [], advance_ids?: []} One payment to one staff member. */
    public function createPayment(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $header = $this->paymentHeader($actor['branch_id'], $input);
        $staffId = self::id($input['staff_id'] ?? null);
        if ($staffId === null) {
            throw UniversityException::validation(['staff_id' => 'Choose the staff member to pay.']);
        }
        $id = $this->model->transaction(fn () => $this->pay($actor, $staffId, $header, self::ids($input['claim_ids'] ?? []), self::ids($input['advance_ids'] ?? []), null));
        $this->log($actor, 'CREATE', $id, [], $header + ['staff_id' => $staffId], 'Staff payment made');

        return $this->payment($actor, $id);
    }

    /**
     * {payment_date?, bank_role, payment_mode_id?, claim_ids?: [], advance_ids?: [], instrument_nos?: {staff_id: UTR}} One payment per payee in one
     * transaction; the run is named by the first payment number. Returns the payments and the bank advice rows.
     */
    public function payRun(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $header = $this->paymentHeader($branch, $input + ['instrument_no' => null]);
        $claimIds = self::ids($input['claim_ids'] ?? []);
        $advanceIds = self::ids($input['advance_ids'] ?? []);
        if ($claimIds === [] && $advanceIds === []) {
            throw UniversityException::validation(['claim_ids' => 'Choose the claims and advances to pay.']);
        }
        $refs = is_array($input['instrument_nos'] ?? null) ? $input['instrument_nos'] : [];
        [$run, $ids] = $this->model->transaction(function () use ($actor, $branch, $header, $claimIds, $advanceIds, $refs) {
            $byStaff = [];
            foreach ($this->model->lockClaims($branch, $claimIds) as $c) {
                $byStaff[(int) $c['staff_id']]['claims'][] = (int) $c['id'];
            }
            foreach ($this->model->lockAdvances($branch, $advanceIds) as $a) {
                $byStaff[(int) $a['staff_id']]['advances'][] = (int) $a['id'];
            }
            if ($byStaff === []) {
                throw UniversityException::validation(['claim_ids' => 'None of the claims or advances was found.']);
            }
            ksort($byStaff);
            $run = null;
            $ids = [];
            foreach ($byStaff as $staffId => $items) {
                $h = $header;
                $h['instrument_no'] = isset($refs[$staffId]) && is_scalar($refs[$staffId]) ? mb_substr(trim((string) $refs[$staffId]), 0, 40) : null;
                $id = $this->pay($actor, $staffId, $h, $items['claims'] ?? [], $items['advances'] ?? [], $run);
                $run ??= $this->model->expPayment($branch, $id)['payment_no'];
                if (count($ids) === 0) {
                    $this->model->updateExpPayment($id, ['pay_run' => $run]);
                }
                $ids[] = $id;
            }
            $found = count(array_merge(...array_map(static fn ($i) => array_merge($i['claims'] ?? [], $i['advances'] ?? []), array_values($byStaff))));
            if ($found !== count($claimIds) + count($advanceIds)) {
                throw UniversityException::validation(['claim_ids' => 'Some claims or advances were not found.']);
            }

            return [$run, $ids];
        });
        $this->log($actor, 'CREATE', 0, [], ['pay_run' => $run, 'payments' => $ids], 'Staff pay run');

        return ['pay_run' => $run, 'payments' => array_map(fn ($id) => $this->payment($actor, $id), $ids), 'advice' => $this->adviceRows($branch, $run)];
    }

    /** {reason, date?} The voucher is reversed on date; the claims and advances are payable again. */
    public function cancelPayment(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        $date = $this->date($input['date'] ?? ($this->today)(), 'date', $errors, true, 'Reversal date');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $reason, $date) {
            $p = $this->model->expPayment($branch, $id, true);
            if ($p === null) {
                throw UniversityException::notFound('Payment not found.');
            }
            if ($p['status'] !== 'paid') {
                throw UniversityException::conflict('This payment is already cancelled.', 'INVALID_STATUS');
            }
            if ($date < $p['payment_date']) {
                throw UniversityException::validation(['date' => 'The reversal cannot be dated before the payment (' . $p['payment_date'] . ').']);
            }
            $items = $this->model->paymentItems($id);
            $claims = $this->model->lockClaims($branch, array_filter(array_column($items, 'claim_id')));
            $advances = $this->model->lockAdvances($branch, array_filter(array_column($items, 'advance_id')));
            foreach ($advances as $a) {
                if (self::dbPaise($a['settled_amount']) + self::dbPaise($a['returned_amount']) + self::dbPaise($a['recovered_amount']) > 0 || $this->claimsAgainst($branch, $a) !== []) {
                    throw UniversityException::conflict('Advance ' . $a['advance_no'] . ' was used since it was paid; it cannot go back.', 'ADVANCE_IN_USE');
                }
            }
            $reversal = $this->adapter()->reverse($actor, 'uni_exp_payment', $id, 'paid', 'cancelled', $date, 'Cancelled staff payment ' . $p['payment_no'] . ': ' . $reason);
            foreach ($items as $i) {
                if ($i['claim_id'] !== null) {
                    $c = $claims[(int) $i['claim_id']];
                    $this->model->updateClaim((int) $c['id'], ['paid_amount' => self::rupees(self::dbPaise($c['paid_amount']) - self::dbPaise($i['amount']))]);
                } else {
                    $a = $advances[(int) $i['advance_id']];
                    $this->model->updateAdvance((int) $a['id'], ['status' => 'approved', 'payment_id' => null, 'paid_on' => null]);
                    if ($a['advance_kind'] === 'imprest') {
                        $this->model->updateImprest((int) $a['imprest_id'], ['status' => 'approved']);
                    }
                }
            }
            $this->model->updateExpPayment($id, ['status' => 'cancelled', 'reversal_posting_id' => $reversal['posting_id'], 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)(),
                'cancel_reason' => $reason]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason], 'Staff payment cancelled');

        return $this->payment($actor, $id);
    }

    /** {pay_run} or {payment_id}: bank advice rows (payee, account, IFSC, amount, UTR). */
    public function advice(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        if (($pid = self::id($filters['payment_id'] ?? null)) !== null) {
            $p = $this->requirePayment($branch, $pid);

            return ['pay_run' => $p['pay_run'], 'rows' => [self::adviceRow($p)], 'total' => $p['amount']];
        }
        $run = is_string($filters['pay_run'] ?? null) ? trim($filters['pay_run']) : '';
        $rows = $run === '' ? [] : $this->adviceRows($branch, $run);
        if ($rows === []) {
            throw UniversityException::notFound('Pay run not found.');
        }

        return ['pay_run' => $run, 'rows' => $rows, 'total' => self::rupees(array_sum(array_map(static fn ($r) => self::paise($r['amount']), $rows)))];
    }

    /** @return array{filename:string, pdf:string} bank advice list */
    public function advicePdf(array $actor, array $filters): array
    {
        if ($this->pdf === null) {
            throw new RuntimeException('PDF rendering is not configured.');
        }
        $a = $this->advice($actor, $filters);
        $e = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
        $branch = $this->model->branchRow($actor['branch_id']) ?? [];
        $rows = '';
        foreach ($a['rows'] as $n => $r) {
            $rows .= '<tr><td>' . ($n + 1) . '</td><td>' . $e($r['staff_name']) . '<br><small>' . $e($r['employee_id']) . '</small></td><td>' . $e($r['account_title']) . '<br>' . $e($r['bank_account_no'])
                . '</td><td>' . $e($r['ifsc_code']) . '<br><small>' . $e($r['bank_name']) . '</small></td><td>' . $e($r['payment_no']) . '<br><small>' . $e($r['instrument_no']) . '</small></td><td class="r">'
                . $e($r['amount']) . '</td></tr>';
        }
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#111}h1{font-size:16px;text-align:center;margin:6px 0}'
            . 'table{width:100%;border-collapse:collapse}td,th{border:1px solid #999;padding:4px;vertical-align:top}th{background:#eee}.r{text-align:right}</style></head><body>'
            . '<h1>' . $e($branch['branch_name'] ?? '') . '</h1><h1>BANK ADVICE ' . $e($a['pay_run']) . '</h1><table><tr><th>#</th><th>Payee</th><th>Account</th><th>IFSC / bank</th><th>Payment</th><th>Amount (₹)</th></tr>'
            . $rows . '<tr><td colspan="5" class="r"><b>Total</b></td><td class="r"><b>' . $e($a['total']) . '</b></td></tr></table><br><br><div style="text-align:right">Finance office</div></body></html>';
        $this->log($actor, 'UPDATE', 0, [], ['advice' => $a['pay_run']], 'Bank advice printed');

        return ['filename' => 'bank-advice-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($a['pay_run'] ?? 'payment')) . '.pdf', 'pdf' => $this->pdf->render($html)];
    }

    // ================================================================= reports

    /**
     * advances-open | advances-overdue {as_of?} | recoveries {from?, to?} | imprest-balances | by-unit | by-category {from?, to?} | separations.
     * Finance office only.
     */
    public function report(array $actor, string $name, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $year = $this->model->yearCovering($branch, ($this->today)());
        $asOf = $this->date($filters['as_of'] ?? ($this->today)(), 'as_of', $errors, true, 'As of');
        $from = $this->date($filters['from'] ?? ($year['start_date'] ?? ($this->today)()), 'from', $errors, true, 'From');
        $to = $this->date($filters['to'] ?? ($year['end_date'] ?? ($this->today)()), 'to', $errors, true, 'To');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $open = fn () => array_values(array_filter($this->model->advances($branch, ['status' => 'paid'], 5000), static fn ($a) => self::outstanding($a) > 0));
        $days = static fn (string $a, string $b): int => (int) (new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->format('%r%a');
        switch ($name) {
            case 'advances-open':
            case 'advances-overdue':
                $rows = [];
                $total = 0;
                foreach ($open() as $a) {
                    $overdue = $a['due_date'] !== null && $a['due_date'] < $asOf;
                    if ($name === 'advances-overdue' && !$overdue) {
                        continue;
                    }
                    $total += self::outstanding($a);
                    $rows[] = $this->presentAdvance($a, false) + ['age_days' => $days($a['paid_on'], $asOf), 'days_overdue' => $overdue ? $days($a['due_date'], $asOf) : 0];
                }

                return ['as_of' => $asOf, 'advances' => $rows, 'total_outstanding' => self::rupees($total)];
            case 'recoveries':
                return ['from' => $from, 'to' => $to, 'marked' => array_values(array_map(fn ($a) => $this->presentAdvance($a, false),
                    array_filter($open(), static fn ($a) => self::dbPaise($a['recovery_marked']) > 0))),
                    'recovered' => array_map(static fn ($e) => ['advance_no' => $e['advance_no'], 'staff_id' => (int) $e['staff_id'], 'staff_name' => $e['staff_name'], 'amount' => $e['amount'],
                        'date' => $e['event_date'], 'reference' => $e['reference']], $this->model->recoveries($branch, $from, $to))];
            case 'imprest-balances':
                $rows = [];
                foreach ($this->model->imprests($branch, ['statuses' => ['active']]) as $i) {
                    $out = 0;
                    foreach ($this->model->openImprestClaims((int) $i['id']) as $c) {
                        $out += self::dbPaise($c['approved_total']) - self::dbPaise($c['paid_amount']);
                    }
                    $rows[] = $this->presentImprest($i, false) + ['bills_not_reimbursed' => self::rupees($out), 'cash_expected' => self::rupees(self::dbPaise($i['amount']) - $out)];
                }

                return ['imprests' => $rows];
            case 'by-unit':
            case 'by-category':
                $key = $name === 'by-unit' ? 'org_unit_id' : 'category_id';
                $groups = [];
                foreach ($this->model->spend($branch, $from, $to) as $r) {
                    $k = (int) $r[$key];
                    $groups[$k] ??= ['id' => $k, 'name' => $name === 'by-unit' ? $r['org_unit_name'] : $r['category_code'] . ' ' . $r['category_name'], 'claims' => 0, 'bills' => 0];
                    $groups[$k][$r['source'] === 'claim' ? 'claims' : 'bills'] += self::dbPaise($r['amount']);
                }
                $rows = array_map(static fn ($g) => ['id' => $g['id'], 'name' => $g['name'], 'claims' => self::rupees($g['claims']), 'bills' => self::rupees($g['bills']),
                    'total' => self::rupees($g['claims'] + $g['bills'])], array_values($groups));
                usort($rows, static fn ($a, $b) => strcmp($a['name'], $b['name']));

                return ['from' => $from, 'to' => $to, 'rows' => $rows];
            case 'separations':
                $sep = $this->model->separations($branch);
                $rows = [];
                foreach ($open() as $a) {
                    if (isset($sep[(int) $a['staff_id']])) {
                        $rows[] = $this->presentAdvance($a, false) + ['last_working_day' => $sep[(int) $a['staff_id']]['last_working_day'], 'separation_status' => $sep[(int) $a['staff_id']]['status']];
                    }
                }

                return ['advances' => $rows];
        }
        throw UniversityException::notFound('Report not found.');
    }

    // ================================================================= private

    private static function outstanding(array $a): int
    {
        return self::dbPaise($a['amount']) - self::dbPaise($a['settled_amount']) - self::dbPaise($a['returned_amount']) - self::dbPaise($a['recovered_amount']);
    }

    private function overdue(array $a, string $today): bool
    {
        return $a['status'] === 'paid' && $a['due_date'] !== null && $a['due_date'] < $today && self::outstanding($a) > 0;
    }

    private function assertOpen(array $a): void
    {
        if ($a['status'] !== 'paid' || self::outstanding($a) <= 0) {
            throw UniversityException::conflict('Advance ' . $a['advance_no'] . ' is ' . ($a['status'] === 'paid' ? 'fully settled' : $a['status']) . '.', 'INVALID_STATUS');
        }
    }

    /** Return or salary recovery: event row, its posting (document = the event), advance totals. */
    private function moneyBack(array $actor, array $a, string $type, int $amount, string $date, ?string $reference, ?string $role, string $narration): void
    {
        $outstanding = self::outstanding($a);
        if ($amount <= 0 || $amount > $outstanding) {
            throw UniversityException::validation(['amount' => 'At most what is outstanding (' . self::rupees($outstanding) . ').']);
        }
        $eventId = $this->model->insertAdvanceEvent(['fk_branchID' => $actor['branch_id'], 'advance_id' => (int) $a['id'], 'event_type' => $type, 'amount' => self::rupees($amount),
            'event_date' => $date, 'reference' => $reference, 'bank_role' => $role, 'created_by' => $actor['id']]);
        $credit = $a['advance_kind'] === 'imprest' ? 'imprest' : 'staff_advance';
        $posting = $this->adapter()->post($actor, ['source_module' => 'uni_exp_advance', 'document_id' => $eventId, 'event' => $type, 'date' => $date,
            'voucher_type' => $type === 'returned' ? 'Receipt' : 'Journal', 'narration' => $narration . ($reference ? ' (' . $reference . ')' : ''),
            'lines' => [['role' => $type === 'returned' ? $role : 'salary_recovery', 'entry_type' => 'Dr', 'amount' => self::rupees($amount)],
                ['role' => $credit, 'entry_type' => 'Cr', 'amount' => self::rupees($amount), 'tags' => ['org_unit_id' => (int) $a['org_unit_id']]]]]);
        $this->model->updateAdvanceEvent($eventId, ['posting_id' => $posting['posting_id']]);
        $column = $type === 'returned' ? 'returned_amount' : 'recovered_amount';
        $left = $outstanding - $amount;
        $marked = $type === 'recovered' ? max(0, self::dbPaise($a['recovery_marked']) - $amount) : self::dbPaise($a['recovery_marked']);
        $this->model->updateAdvance((int) $a['id'], [$column => self::rupees(self::dbPaise($a[$column]) + $amount), 'recovery_marked' => self::rupees(min($marked, $left)),
            'status' => $left === 0 ? 'settled' : 'paid']);
    }

    /** Live claims settling the request of a purpose advance (or top-ups of an imprest). */
    private function claimsAgainst(int $branchId, array $a): array
    {
        return $a['advance_kind'] === 'purpose' ? $this->model->claims($branchId, ['request_id' => (int) $a['request_id'], 'statuses' => ['pending', 'approved']])
            : $this->model->claims($branchId, ['imprest_id' => (int) $a['imprest_id'], 'statuses' => ['draft', 'pending', 'returned', 'approved']]);
    }

    private function paymentHeader(int $branchId, array $input): array
    {
        $errors = [];
        $row = ['payment_date' => $this->date($input['payment_date'] ?? ($this->today)(), 'payment_date', $errors, true, 'Payment date'),
            'bank_role' => is_string($input['bank_role'] ?? null) ? trim($input['bank_role']) : '',
            'instrument_no' => $this->text($input['instrument_no'] ?? null, 40, 'instrument_no', $errors, false, 'UTR / cheque number')];
        $mode = $input['payment_mode_id'] ?? null;
        $row['payment_mode_id'] = $mode === null || $mode === '' ? null : self::id($mode);
        if ($mode !== null && $mode !== '' && ($row['payment_mode_id'] === null || $this->model->paymentMode($row['payment_mode_id']) === null)) {
            $errors['payment_mode_id'] = 'Payment mode not found.';
        }
        if ($row['payment_date'] !== null && !in_array($row['bank_role'], array_column($this->model->expBankRoles($branchId, 'uni_exp_payment', 'paid', $row['payment_date']), 'line_role'), true)) {
            $errors['bank_role'] = 'Choose a paying account (bank_... posting rule of uni_exp_payment / paid in force on the payment date).';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    /** One payment to one staff member, inside the caller's transaction. */
    private function pay(array $actor, int $staffId, array $header, array $claimIds, array $advanceIds, ?string $run): int
    {
        $branch = $actor['branch_id'];
        if ($claimIds === [] && $advanceIds === []) {
            throw UniversityException::validation(['claim_ids' => 'Choose the claims and advances to pay.']);
        }
        if (count($claimIds) + count($advanceIds) > self::MAX_ITEMS) {
            throw UniversityException::validation(['claim_ids' => 'Up to ' . self::MAX_ITEMS . ' items per payment.']);
        }
        $staff = $this->model->staffRow($branch, $staffId);
        if ($staff === null) {
            throw UniversityException::validation(['staff_id' => 'Choose a staff member of this institution.']);
        }
        $claims = $this->model->lockClaims($branch, $claimIds);
        $advances = $this->model->lockAdvances($branch, $advanceIds);
        $items = [];
        $sums = ['staff_payable' => 0, 'staff_advance' => 0, 'imprest' => 0];
        foreach ($claimIds as $cid) {
            $c = $claims[$cid] ?? null;
            $left = $c === null ? 0 : self::dbPaise($c['payable_amount']) - self::dbPaise($c['paid_amount']);
            if ($c === null || $c['status'] !== 'approved' || (int) $c['staff_id'] !== $staffId || $left <= 0) {
                throw UniversityException::validation(['claim_ids' => 'Claim ' . ($c['claim_no'] ?? $cid) . ' is not an approved claim of ' . $staff['full_name'] . ' with something to pay.']);
            }
            $items[] = ['claim_id' => $cid, 'amount' => self::rupees($left)];
            $sums['staff_payable'] += $left;
        }
        foreach ($advanceIds as $aid) {
            $a = $advances[$aid] ?? null;
            if ($a === null || $a['status'] !== 'approved' || (int) $a['staff_id'] !== $staffId) {
                throw UniversityException::validation(['advance_ids' => 'Advance ' . ($a['advance_no'] ?? $aid) . ' is not an approved advance of ' . $staff['full_name'] . ' waiting to be paid.']);
            }
            $items[] = ['advance_id' => $aid, 'amount' => $a['amount']];
            $sums[$a['advance_kind'] === 'imprest' ? 'imprest' : 'staff_advance'] += self::dbPaise($a['amount']);
        }
        $total = array_sum($sums);
        $year = $this->finYear($branch, $header['payment_date']);
        $number = $this->nextNumber($branch, (int) $actor['id'], 'uni_exp_payment', $year);
        $lines = [];
        foreach ($sums as $role => $amount) {
            if ($amount > 0) {
                $lines[] = ['role' => $role, 'entry_type' => 'Dr', 'amount' => self::rupees($amount)];
            }
        }
        $lines[] = ['role' => $header['bank_role'], 'entry_type' => 'Cr', 'amount' => self::rupees($total)];
        $id = $this->model->insertExpPayment(['fk_branchID' => $branch, 'payment_no' => $number, 'year_id' => (int) $year['id'], 'staff_id' => $staffId, 'payment_date' => $header['payment_date'],
            'bank_role' => $header['bank_role'], 'payment_mode_id' => $header['payment_mode_id'], 'instrument_no' => $header['instrument_no'], 'amount' => self::rupees($total), 'pay_run' => $run,
            'status' => 'paid', 'created_by' => $actor['id']], $items);
        $posting = $this->adapter()->post($actor, ['source_module' => 'uni_exp_payment', 'document_id' => $id, 'event' => 'paid', 'date' => $header['payment_date'], 'voucher_type' => 'Payment',
            'payment_mode_id' => $header['payment_mode_id'], 'narration' => 'Staff payment ' . $number . ' to ' . $staff['full_name'] . ($header['instrument_no'] ? ' (' . $header['instrument_no'] . ')' : ''),
            'lines' => $lines]);
        $this->model->updateExpPayment($id, ['posting_id' => $posting['posting_id']]);
        foreach ($items as $i) {
            if (isset($i['claim_id'])) {
                $c = $claims[$i['claim_id']];
                $this->model->updateClaim((int) $c['id'], ['paid_amount' => self::rupees(self::dbPaise($c['paid_amount']) + self::paise($i['amount']))]);
            } else {
                $a = $advances[$i['advance_id']];
                $this->model->updateAdvance((int) $a['id'], ['status' => 'paid', 'payment_id' => $id, 'paid_on' => $header['payment_date']]);
                if ($a['advance_kind'] === 'imprest') {
                    $this->model->updateImprest((int) $a['imprest_id'], ['status' => 'active']);
                }
            }
        }

        return $id;
    }

    private function adviceRows(int $branchId, string $run): array
    {
        $rows = array_values(array_filter($this->model->expPayments($branchId, ['pay_run' => $run], 2000), static fn ($p) => $p['status'] === 'paid'));
        usort($rows, static fn ($a, $b) => (int) $a['id'] <=> (int) $b['id']);

        return array_map(static fn ($p) => self::adviceRow($p), $rows);
    }

    private static function adviceRow(array $p): array
    {
        return ['payment_id' => (int) $p['id'], 'payment_no' => $p['payment_no'], 'staff_id' => (int) $p['staff_id'], 'staff_name' => $p['staff_name'], 'employee_id' => $p['employee_id'],
            'account_title' => $p['account_title'], 'bank_account_no' => $p['bank_account_no'], 'bank_name' => $p['bank_name'], 'ifsc_code' => $p['ifsc_code'], 'amount' => $p['amount'],
            'instrument_no' => $p['instrument_no']];
    }

    private static function ids($value): array
    {
        if (!is_array($value)) {
            throw UniversityException::validation(['claim_ids' => 'A list of ids.']);
        }
        $out = [];
        foreach ($value as $v) {
            $id = self::id($v);
            if ($id === null) {
                throw UniversityException::validation(['claim_ids' => 'A list of ids.']);
            }
            $out[$id] = $id;
        }

        return array_values($out);
    }

    private function requireAdvance(array $actor, int $id): array
    {
        $a = $id > 0 ? $this->model->advance($actor['branch_id'], $id) : null;
        if ($a === null || !$this->canSee($actor, $a)) {
            throw UniversityException::notFound('Advance not found.');
        }

        return $a;
    }

    private function canSeeImprest(array $actor, array $i): bool
    {
        return $this->isFinance($actor) || (int) $i['custodian_staff_id'] === self::staffOf($actor) || (int) $i['created_by'] === self::staffOf($actor) || $this->inScope($actor, (int) $i['org_unit_id']);
    }

    private function requireImprest(array $actor, int $id): array
    {
        $i = $id > 0 ? $this->model->imprest($actor['branch_id'], $id) : null;
        if ($i === null || !$this->canSeeImprest($actor, $i)) {
            throw UniversityException::notFound('Imprest not found.');
        }

        return $i;
    }

    private function requirePayment(int $branchId, int $id): array
    {
        $p = $id > 0 ? $this->model->expPayment($branchId, $id) : null;
        if ($p === null) {
            throw UniversityException::notFound('Payment not found.');
        }

        return $p;
    }

    private function imprestFields(int $branchId, array $input, ?array $current, array &$errors): array
    {
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $custodian = self::id($pick('custodian_staff_id'));
        $s = $custodian === null ? null : $this->model->staffRow($branchId, $custodian);
        if ($s === null || $s['status'] !== 'Active') {
            $errors['custodian_staff_id'] = 'Choose an active staff member as custodian.';
        }
        $amount = $this->amountIn($pick('amount'), 'amount', $errors, false, 'Amount');
        $row = ['custodian_staff_id' => $custodian, 'amount' => $amount === null ? null : self::rupees($amount), 'purpose' => $this->text($pick('purpose'), 500, 'purpose', $errors, true, 'Purpose')];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    private function presentAdvance(array $a, bool $detail): array
    {
        $out = ['id' => (int) $a['id'], 'advance_no' => $a['advance_no'], 'advance_kind' => $a['advance_kind'], 'request_id' => $a['request_id'] === null ? null : (int) $a['request_id'],
            'request_no' => $a['request_no'], 'imprest_id' => $a['imprest_id'] === null ? null : (int) $a['imprest_id'], 'staff_id' => (int) $a['staff_id'], 'staff_name' => $a['staff_name'],
            'org_unit_id' => (int) $a['org_unit_id'], 'org_unit_name' => $a['org_unit_name'], 'amount' => $a['amount'], 'due_date' => $a['due_date'], 'status' => $a['status'],
            'payment_id' => $a['payment_id'] === null ? null : (int) $a['payment_id'], 'payment_no' => $a['payment_no'], 'paid_on' => $a['paid_on'], 'settled_amount' => $a['settled_amount'],
            'returned_amount' => $a['returned_amount'], 'recovered_amount' => $a['recovered_amount'], 'recovery_marked' => $a['recovery_marked'],
            'outstanding' => self::rupees(in_array($a['status'], ['paid', 'settled'], true) ? self::outstanding($a) : 0), 'overdue' => $this->overdue($a, ($this->today)())];
        if ($detail) {
            $out['events'] = array_map(static fn ($e) => ['id' => (int) $e['id'], 'event_type' => $e['event_type'], 'claim_no' => $e['claim_no'], 'amount' => $e['amount'], 'event_date' => $e['event_date'],
                'reference' => $e['reference'], 'bank_role' => $e['bank_role'], 'posting_id' => $e['posting_id'] === null ? null : (int) $e['posting_id'], 'reversed' => $e['reversed_at'] !== null],
                $this->model->advanceEvents((int) $a['id']));
        }

        return $out;
    }

    private function presentImprest(array $i, bool $detail): array
    {
        $out = ['id' => (int) $i['id'], 'org_unit_id' => (int) $i['org_unit_id'], 'org_unit_name' => $i['org_unit_name'], 'custodian_staff_id' => (int) $i['custodian_staff_id'],
            'custodian_name' => $i['custodian_name'], 'amount' => $i['amount'], 'purpose' => $i['purpose'], 'status' => $i['status'], 'approval_status' => $i['approval_status'],
            'workflow_instance_id' => $i['workflow_instance_id'] === null ? null : (int) $i['workflow_instance_id'], 'advance_id' => $i['advance_id'] === null ? null : (int) $i['advance_id'],
            'advance_no' => $i['advance_no'], 'approved_at' => $i['approved_at'], 'closed_at' => $i['closed_at'], 'close_reason' => $i['close_reason']];
        if ($detail) {
            $out['top_ups'] = array_map(static fn ($c) => ['id' => (int) $c['id'], 'claim_no' => $c['claim_no'], 'status' => $c['status'], 'approved_total' => $c['approved_total'], 'paid_amount' => $c['paid_amount']],
                $this->model->claims((int) $i['fk_branchID'], ['imprest_id' => (int) $i['id']]));
        }

        return $out;
    }

    private function presentPayment(array $p, bool $detail): array
    {
        $out = ['id' => (int) $p['id'], 'payment_no' => $p['payment_no'], 'year_code' => $p['year_code'], 'staff_id' => (int) $p['staff_id'], 'staff_name' => $p['staff_name'],
            'payment_date' => $p['payment_date'], 'bank_role' => $p['bank_role'], 'payment_mode_id' => $p['payment_mode_id'] === null ? null : (int) $p['payment_mode_id'],
            'payment_mode_name' => $p['payment_mode_name'], 'instrument_no' => $p['instrument_no'], 'amount' => $p['amount'], 'pay_run' => $p['pay_run'], 'status' => $p['status'],
            'posting_id' => (int) $p['posting_id'], 'reversal_posting_id' => $p['reversal_posting_id'] === null ? null : (int) $p['reversal_posting_id'], 'cancelled_at' => $p['cancelled_at'],
            'cancel_reason' => $p['cancel_reason'], 'created_at' => $p['created_at']];
        if ($detail) {
            $out['items'] = array_map(static fn ($i) => ['claim_id' => $i['claim_id'] === null ? null : (int) $i['claim_id'], 'claim_no' => $i['claim_no'],
                'advance_id' => $i['advance_id'] === null ? null : (int) $i['advance_id'], 'advance_no' => $i['advance_no'], 'amount' => $i['amount']], $this->model->paymentItems((int) $p['id']));
        }

        return $out;
    }
}
