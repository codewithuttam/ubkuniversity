<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFeeSupport.php';

/**
 * U7 collection (design docs/university/E6_U7_Student_Finance_Design.html,
 * U7-Q2, Q3, Q6): counter receipts against demand lines with late fees,
 * use of the student advance, receipt cancellation (finance office), and
 * online payment with UFE orders finalized by PaymentService.
 *
 * Every write takes the uni_fee_settings lock first, so two U7 receipts
 * never take the same legacy receipt number.
 */
class UniversityFeeCollectionService
{
    use UniversityFeeSupport;

    private const ONLINE_GATEWAYS = ['hdfc_smartgateway', 'razorpay', 'sabpaisa'];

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

    // ---------------------------------------------------------------- reading

    /** What the student owes and can pay today, with the late fee that collection would charge. */
    public function quote(array $actor, int $academicId, array $filters): array
    {
        $this->assertFeeReady($actor);
        $a = $this->requireStudentRecord($actor, $academicId);

        return $this->quoteOf($actor, $a, $filters);
    }

    public function quoteOf(array $actor, array $a, array $filters): array
    {
        $errors = [];
        $date = $this->date($filters['date'] ?? ($this->today)(), 'date', $errors, true, 'Date');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $lines = [];
        foreach ($this->model->openDemandIds((int) $a['id']) as $demandId) {
            foreach ($this->model->lines($demandId) as $l) {
                if ($l['status'] === 'active' && UniversityFeeLedger::open($l) > 0) {
                    $lines[] = $this->presentLine($l) + ['demand_id' => $demandId];
                }
            }
        }
        usort($lines, static fn ($x, $y) => [$x['line_kind'] === 'late_fee' ? 0 : 1, $x['due_date'], $x['id']] <=> [$y['line_kind'] === 'late_fee' ? 0 : 1, $y['due_date'], $y['id']]);
        $late = $this->chargeLateFees($actor, (int) $a['id'], $date, false, null, true);
        $payable = array_sum(array_map(static fn ($l) => self::dbPaise($l['payable_now']), $lines));

        return ['student_academic_id' => (int) $a['id'], 'student_name' => self::studentName($a), 'date' => $date, 'lines' => $lines,
            'payable_now' => self::rupees($payable), 'late_fee_to_charge' => self::rupees($late['charged']), 'total_with_late_fee' => self::rupees($payable + $late['charged']),
            'advance' => $this->model->advanceTotal((int) $a['id'])];
    }

    /** Filters: student_academic_id, from, to, mode, status, source, account_role. */
    public function receipts(array $actor, array $filters): array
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
        foreach (['from', 'to'] as $key) {
            if (is_string($filters[$key] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters[$key])) {
                $where[$key] = $filters[$key];
            }
        }
        foreach (['mode' => array_merge(self::MODES, ['online', 'scholarship']), 'status' => ['active', 'cancelled'], 'source' => ['counter', 'online', 'scholarship_batch']] as $key => $allowed) {
            if (in_array($filters[$key] ?? null, $allowed, true)) {
                $where[$key] = $filters[$key];
            }
        }
        if (is_string($filters['account_role'] ?? null) && preg_match(self::ROLE, $filters['account_role'])) {
            $where['account_role'] = $filters['account_role'];
        }

        return array_map(fn ($r) => $this->presentReceipt($r, false), $this->model->receipts($actor['branch_id'], $where));
    }

    public function receipt(array $actor, int $id): array
    {
        $this->assertFeeReady($actor);
        $r = $this->model->receipt($actor['branch_id'], $id);
        if ($r === null) {
            throw UniversityException::notFound('Receipt not found.');
        }
        $this->requireStudentRecord($actor, (int) $r['student_academic_id']);

        return $this->presentReceipt($r, true);
    }

    // ------------------------------------------------------------- collection

    /**
     * {student_academic_id, amount, mode: cash|cheque|dd|bank_transfer|upi|card, account_role? (cash or bank_*; cash mode defaults to cash),
     *  instrument_no?, instrument_date?, bank_name?, receipt_date? (default today), line_ids? (pay these first, in this order),
     *  waive_late_fee?: bool, waive_reason?, remarks?}
     * Late fees due on the receipt date are charged first (or charged and waived), then the money goes to late fee lines and then the oldest
     * dues (or the chosen lines); what is left is held as the student's advance. Fee office.
     */
    public function collect(array $actor, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $this->assertFeeLive($branch);
        $a = $this->requireStudentRecord($actor, $input['student_academic_id'] ?? null);
        $errors = [];
        $mode = self::choice($input['mode'] ?? null, self::MODES, 'mode', $errors);
        $role = $mode === null ? null : $this->accountRole($input['account_role'] ?? null, 'account_role', $errors, $mode);
        if ($mode === 'cash' && $role !== null && $role !== 'cash') {
            $errors['account_role'] = 'Cash is received into the cash account.';
        }
        $amount = $this->amountIn($input['amount'] ?? null, 'amount', $errors);
        $date = $this->date($input['receipt_date'] ?? ($this->today)(), 'receipt_date', $errors, true, 'Receipt date');
        if ($date !== null && $date > ($this->today)()) {
            $errors['receipt_date'] = 'The receipt date cannot be in the future.';
        }
        $meta = ['receipt_date' => $date, 'source' => 'counter', 'mode' => $mode, 'account_role' => $role, 'role_type' => self::legacyRole($actor),
            'instrument_no' => $this->text($input['instrument_no'] ?? null, 60, 'instrument_no', $errors, in_array($mode, ['cheque', 'dd'], true), 'Cheque / DD number'),
            'instrument_date' => $this->date($input['instrument_date'] ?? null, 'instrument_date', $errors, in_array($mode, ['cheque', 'dd'], true), 'Cheque / DD date'),
            'bank_name' => $this->text($input['bank_name'] ?? null, 100, 'bank_name', $errors, false, 'Bank'),
            'remarks' => $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks')];
        $waive = self::bool($input['waive_late_fee'] ?? null, false);
        $waiveReason = $waive ? $this->text($input['waive_reason'] ?? null, 500, 'waive_reason', $errors, true, 'Reason for waiving the late fee') : null;
        $chosen = array_key_exists('line_ids', $input) ? self::ids($input['line_ids'], 300) : [];
        if ($chosen === null) {
            $errors['line_ids'] = 'Send a list of line ids, or leave it out to pay the oldest dues first.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        [$id, $late] = $this->model->transaction(function () use ($actor, $branch, $a, $amount, $date, $meta, $waive, $waiveReason, $chosen) {
            $this->model->lockFeeSettings($branch);
            $late = $this->chargeLateFees($actor, (int) $a['id'], $date, $waive, $waiveReason);
            [$plan] = self::plan($this->ordered($branch, (int) $a['id'], $chosen), $amount);

            return [$this->recordReceipt($actor, $a, $plan, $amount, $meta), $late];
        });
        $this->log($actor, 'CREATE', $id, [], ['student_academic_id' => (int) $a['id'], 'amount' => self::rupees($amount), 'mode' => $mode,
            'late_fee_charged' => self::rupees($late['charged']), 'late_fee_waived' => self::rupees($late['waived']), 'waive_reason' => $waiveReason], 'University fee collected');

        return $this->receipt($actor, $id) + ['late_fee_charged' => self::rupees($late['charged']), 'late_fee_waived' => self::rupees($late['waived'])];
    }

    /** The student's payable lines: the chosen ones first (in the order given), then the rest (late fee lines, then oldest). */
    private function ordered(int $branchId, int $academicId, array $chosen): array
    {
        $lines = $this->studentLines($branchId, $academicId);
        if ($chosen === []) {
            return $lines;
        }
        $byId = array_column($lines, null, 'id');
        $first = [];
        foreach ($chosen as $lineId) {
            if (!isset($byId[$lineId])) {
                throw UniversityException::validation(['line_ids' => 'Line ' . $lineId . ' is not an open line of this student.']);
            }
            $first[] = $byId[$lineId];
            unset($byId[$lineId]);
        }

        return array_merge($first, array_values(array_filter($lines, static fn ($l) => isset($byId[(int) $l['id']]))));
    }

    /**
     * {student_academic_id, line_ids?, amount?} Pays dues out of the student's advance (oldest receipts first). Posted as uni_fee_alloc /
     * advance_used (Dr fee_advance, Cr fee income). Fee office.
     */
    public function useAdvance(array $actor, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $this->assertFeeLive($branch);
        $a = $this->requireStudentRecord($actor, $input['student_academic_id'] ?? null);
        $errors = [];
        $chosen = array_key_exists('line_ids', $input) ? self::ids($input['line_ids'], 300) : [];
        $limit = ($input['amount'] ?? null) === null ? null : $this->amountIn($input['amount'], 'amount', $errors);
        if ($chosen === null) {
            $errors['line_ids'] = 'Send a list of line ids.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $used = $this->model->transaction(function () use ($actor, $branch, $a, $chosen, $limit) {
            $this->model->lockFeeSettings($branch);
            $receipts = $this->model->advanceReceipts((int) $a['id']);
            $available = array_sum(array_map(static fn ($r) => self::dbPaise($r['unallocated']), $receipts));
            $amount = $limit === null ? $available : min($limit, $available);
            if ($amount <= 0) {
                throw UniversityException::conflict('The student has no advance.', 'NO_ADVANCE');
            }
            [$plan] = self::plan($this->ordered($branch, (int) $a['id'], $chosen), $amount);
            if ($plan === []) {
                throw UniversityException::conflict('Nothing is payable now.', 'NOTHING_DUE');
            }
            $ledger = $this->ledger();
            $date = ($this->today)();
            $allocationIds = [];
            $parts = [];
            $demands = [];
            $ri = 0;
            $total = 0;
            foreach ($plan as $p) {
                $line = $p['line'];
                $need = $p['amount'];
                while ($need > 0) {
                    $r = &$receipts[$ri];
                    $take = min($need, self::dbPaise($r['unallocated']));
                    if ($take <= 0) {
                        $ri++;
                        unset($r);
                        continue;
                    }
                    $master = null;
                    if ($line['fee_group_feetype_id'] !== null && $r['legacy_receipt_id'] !== null) {
                        $master = $this->model->insertLegacyMaster(['student_id' => (int) $a['student_id'], 'fee_session_group_id' => (int) $line['fee_group_feetype_id'],
                            'academy_session_id' => (int) ($line['academy_year_id'] ?? 0), 'fk_receipt_id' => (int) $r['legacy_receipt_id'], 'amount' => self::rupees($take), 'late_fine' => 0,
                            'fess_collect_date' => $date, 'fee_collect_for' => $line['period_start'] ?? $line['due_date']]);
                    }
                    $allocationIds[] = $ledger->allocate($branch, $line, (int) $r['id'], 'advance_use', $take, (int) $actor['id'], null, $master);
                    $r['unallocated'] = self::rupees(self::dbPaise($r['unallocated']) - $take);
                    $this->model->updateReceipt((int) $r['id'], ['unallocated' => $r['unallocated']]);
                    unset($r);
                    $parts[] = [$this->incomeRole($branch, $line, 'uni_fee_alloc', 'advance_used', $date), 'Cr', $take];
                    $need -= $take;
                    $total += $take;
                }
                $demands[(int) $line['demand_id']] = true;
            }
            $parts[] = ['fee_advance', 'Dr', $total];
            $postingId = $this->post($actor, 'uni_fee_alloc', $allocationIds[0], 'advance_used', $date, 'Journal', 'Student advance used for fees - ' . self::studentName($a), $parts);
            $this->model->setAllocationPosting($allocationIds, $postingId);
            $ledger->event($branch, (int) $a['student_id'], (int) $a['id'], 'adjusted', 'allocation', $allocationIds[0], $total, ['advance_used' => true], (int) $actor['id']);
            foreach (array_keys($demands) as $demandId) {
                $ledger->refresh($branch, $demandId, (int) $actor['id']);
            }

            return $total;
        });
        $this->log($actor, 'UPDATE', (int) $a['id'], [], ['advance_used' => self::rupees($used)], 'Student advance used for fees');

        return ['used' => self::rupees($used), 'advance' => $this->model->advanceTotal((int) $a['id'])];
    }

    /** {reason} Cancels a counter or online receipt: its money comes off the lines, the voucher is reversed, the legacy rows are zeroed. Finance office. */
    public function cancelReceipt(array $actor, int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $reason) {
            $this->model->lockFeeSettings($branch);
            $r = $this->model->receipt($branch, $id, true);
            if ($r === null) {
                throw UniversityException::notFound('Receipt not found.');
            }
            if ($r['status'] !== 'active') {
                throw UniversityException::conflict('The receipt is already cancelled.', 'INVALID_STATUS');
            }
            if ($r['source'] === 'scholarship_batch') {
                throw UniversityException::conflict('This receipt belongs to a bulk scholarship receipt; cancel the batch instead.', 'USE_BATCH');
            }
            $demands = $this->unwindReceipt($actor, $r, $reason);
            if ($r['posting_id'] !== null) {
                $rev = $this->adapter()->reverse($actor, 'uni_fee', $id, 'received', 'cancelled', ($this->today)(), 'Cancelled fee receipt ' . $r['receipt_no'] . ': ' . $reason);
                $this->model->updateReceipt($id, ['reversal_posting_id' => (int) $rev['posting_id']]);
            }
            foreach ($demands as $demandId) {
                $this->ledger()->refresh($branch, $demandId, (int) $actor['id']);
            }
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'active'], ['status' => 'cancelled', 'reason' => $reason], 'University fee receipt cancelled');

        return $this->receipt($actor, $id);
    }

    // ----------------------------------------------------------------- online

    /**
     * Student self-service: {line_ids?, gateway, return_url, client?} creates a UFE order for what is payable now (the chosen lines, or all),
     * late fee included, and opens the gateway through $startGateway(orderId, amount, studentId, gateway, returnUrl, client). Refused while
     * another order of the student is less than 10 minutes old and unpaid.
     */
    public function startOnline(int $branchId, array $academic, array $input, callable $startGateway): array
    {
        $actor = ['id' => (int) $academic['student_id'], 'branch_id' => $branchId, 'is_admin' => false, 'role' => 'student', 'ip' => null];
        $this->assertFeeReady($actor);
        $this->assertFeeLive($branchId);
        $errors = [];
        $gateway = self::choice(is_string($input['gateway'] ?? null) ? strtolower(trim($input['gateway'])) : null, self::ONLINE_GATEWAYS, 'gateway', $errors);
        $returnUrl = is_string($input['return_url'] ?? null) ? trim($input['return_url']) : '';
        if (!preg_match('#^https?://#i', $returnUrl) || strlen($returnUrl) > 500) {
            $errors['return_url'] = 'Send the page the gateway returns to (http or https URL).';
        }
        $chosen = array_key_exists('line_ids', $input) ? self::ids($input['line_ids'], 300) : [];
        if ($chosen === null) {
            $errors['line_ids'] = 'Send a list of line ids, or leave it out to pay everything payable now.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($this->model->recentOrderCount((int) $academic['student_id']) >= 10) {
            throw new UniversityException(429, 'Too many payment attempts. Please try again later.', 'TOO_MANY_ATTEMPTS');
        }
        $order = $this->model->transaction(function () use ($actor, $branchId, $academic, $chosen, $gateway) {
            $this->model->lockFeeSettings($branchId);
            $lines = $this->ordered($branchId, (int) $academic['id'], $chosen);
            $pick = $chosen === [] ? $lines : array_slice($lines, 0, count($chosen));
            $amount = array_sum(array_map([UniversityFeeLedger::class, 'payable'], $pick));
            $amount += $this->chargeLateFees($actor, (int) $academic['id'], ($this->today)(), false, null, true)['charged'];
            if ($amount <= 0) {
                throw UniversityException::conflict('Nothing is payable now.', 'NOTHING_DUE');
            }
            $orderId = 'UFE' . $branchId . '-' . (int) $academic['student_id'] . '-' . strtoupper(bin2hex(random_bytes(5)));
            $this->model->insertOrder(['fk_branchID' => $branchId, 'order_id' => $orderId, 'student_id' => (int) $academic['student_id'], 'student_academic_id' => (int) $academic['id'],
                'line_ids' => json_encode(array_map(static fn ($l) => (int) $l['id'], $pick)), 'amount' => self::rupees($amount), 'gateway' => $gateway, 'created_at' => ($this->now)()]);

            return ['order_id' => $orderId, 'amount' => $amount];
        });
        try {
            $session = $startGateway($order['order_id'], self::rupees($order['amount']), (int) $academic['student_id'], $gateway, (string) $input['return_url'], (string) ($input['client'] ?? ''));
        } catch (Throwable $e) {
            $row = $this->model->order($order['order_id']);
            $this->model->updateOrder((int) $row['id'], ['status' => 'failed', 'gateway_status' => 'SESSION_FAILED']);
            log_message('error', 'U7 online order ' . $order['order_id'] . ': ' . $e->getMessage());
            throw new UniversityException(502, 'The payment gateway is not responding. Please try again in a few minutes.', 'GATEWAY_ERROR');
        }

        return ['order_id' => $order['order_id'], 'amount' => self::rupees($order['amount']), 'gateway' => $gateway, 'session' => $session];
    }

    /**
     * PaymentService::finalize hands UFE orders here (U7-Q2). The same checks as fee-master orders (tenant, order id, student, amount), then
     * one receipt (mode online, account settings.online_account_role) for the order's lines first; exactly once per order.
     *
     * @return array{finalized:bool, status:string, already_processed?:bool, order_id:string, receipt_no?:?string, order_amount?:string}
     */
    public function finalizeOnline(int $branchId, string $orderId, array $verified): array
    {
        // The paying student is the actor once the order is known (legacy online receipts are received by the student; vouchers need a creator).
        $actor = ['id' => 0, 'branch_id' => $branchId, 'is_admin' => true, 'role' => 'student', 'ip' => null];
        if (!$this->model->isAvailable()) {
            throw new PaymentGatewayException('University fee orders are not available here.', 'ORDER_NOT_STAGED');
        }
        $result = $this->model->transaction(function () use (&$actor, $branchId, $orderId, $verified) {
            $this->model->lockFeeSettings($branchId);
            $o = $this->model->order($orderId, true);
            if ($o === null) {
                throw new PaymentGatewayException('No pending university fee order found for this transaction.', 'ORDER_NOT_STAGED');
            }
            if ((int) $o['fk_branchID'] !== $branchId) {
                throw new PaymentGatewayException('Order does not belong to this tenant.', 'ORDER_BRANCH_MISMATCH');
            }
            $actor['id'] = (int) $o['student_id'];
            if ($o['status'] === 'paid') {
                $r = $this->model->receipt($branchId, (int) $o['receipt_id']);

                return ['finalized' => true, 'status' => 'SUCCESS', 'already_processed' => true, 'order_id' => $orderId, 'receipt_no' => $r['receipt_no'] ?? null, 'order_amount' => $o['amount']];
            }
            if (($verified['status'] ?? null) !== 'SUCCESS') {
                $raw = (string) ($verified['raw_status'] ?? '');
                $this->model->updateOrder((int) $o['id'], ['gateway_status' => $raw !== '' ? mb_substr($raw, 0, 60) : null]
                    + (in_array(strtoupper($raw), ['FAILED', 'AUTHENTICATION_FAILED', 'AUTHORIZATION_FAILED', 'JUSPAY_DECLINED', 'CANCELLED', 'FAILURE'], true) ? ['status' => 'failed'] : []));

                return ['finalized' => false, 'status' => $verified['status'] ?? 'FAILED', 'raw_status' => $raw ?: null, 'order_id' => $orderId];
            }
            if ((string) ($verified['order_id'] ?? '') !== $orderId) {
                throw new PaymentGatewayException('Payment response does not belong to this order.', 'ORDER_ID_MISMATCH');
            }
            $ref = $verified['student_ref'] ?? null;
            if ($ref !== null && $ref !== '' && (string) $ref !== (string) $o['student_id']) {
                throw new PaymentGatewayException('Payment response does not belong to this student.', 'ORDER_STUDENT_MISMATCH');
            }
            $amount = $verified['amount'] ?? null;
            if ($amount === null || self::paise(sprintf('%.2f', (float) $amount)) !== self::dbPaise($o['amount'])) {
                throw new PaymentGatewayException('Payment amount does not match the expected order amount.', 'AMOUNT_MISMATCH');
            }
            $a = $this->model->academic($branchId, (int) $o['student_academic_id']);
            $date = ($this->today)();
            $this->chargeLateFees($actor, (int) $a['id'], $date, false, null);
            $chosen = array_values(array_filter(array_map('intval', (array) json_decode((string) $o['line_ids'], true))));
            $open = array_column($this->studentLines($branchId, (int) $a['id']), 'id');
            $chosen = array_values(array_filter($chosen, static fn ($id) => in_array($id, array_map('intval', $open), true)));
            [$plan] = self::plan($this->ordered($branchId, (int) $a['id'], $chosen), self::dbPaise($o['amount']));
            $settings = $this->feeSettingsRow($branchId);
            $txn = isset($verified['txn_id']) ? mb_substr((string) $verified['txn_id'], 0, 100) : $orderId;
            $receiptId = $this->recordReceipt($actor, $a, $plan, self::dbPaise($o['amount']), ['receipt_date' => $date, 'source' => 'online', 'mode' => 'online',
                'account_role' => $settings['online_account_role'], 'instrument_no' => mb_substr($txn, 0, 60), 'txn_id' => $txn, 'role_type' => 'System', 'remarks' => 'Online payment ' . $orderId]);
            $this->model->updateOrder((int) $o['id'], ['status' => 'paid', 'gateway_status' => mb_substr((string) ($verified['raw_status'] ?? 'CHARGED'), 0, 60), 'gateway_txn_id' => $txn,
                'receipt_id' => $receiptId, 'paid_at' => ($this->now)()]);
            $r = $this->model->receipt($branchId, $receiptId);

            return ['finalized' => true, 'status' => 'SUCCESS', 'already_processed' => false, 'order_id' => $orderId, 'receipt_no' => $r['receipt_no'], 'order_amount' => $o['amount']];
        });
        if (empty($result['already_processed']) && ($result['status'] ?? '') === 'SUCCESS') {
            $this->log($actor, 'CREATE', 0, [], ['order_id' => $orderId, 'receipt_no' => $result['receipt_no']], 'University fee paid online');
        }

        return $result;
    }

    /** An order of the student, with its receipt once paid. */
    public function orderOf(int $branchId, int $studentId, string $orderId): array
    {
        $o = $this->model->order($orderId);
        if ($o === null || (int) $o['fk_branchID'] !== $branchId || (int) $o['student_id'] !== $studentId) {
            throw UniversityException::notFound('Order not found.');
        }
        $r = $o['receipt_id'] === null ? null : $this->model->receipt($branchId, (int) $o['receipt_id']);

        return ['order_id' => $o['order_id'], 'amount' => $o['amount'], 'gateway' => $o['gateway'], 'status' => $o['status'], 'gateway_status' => $o['gateway_status'],
            'created_at' => $o['created_at'], 'paid_at' => $o['paid_at'], 'receipt' => $r === null ? null : $this->presentReceipt($r, true)];
    }
}
