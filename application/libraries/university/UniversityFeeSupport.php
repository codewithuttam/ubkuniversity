<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityProcurementSupport.php';
require_once __DIR__ . '/UniversityPostingAdapter.php';
require_once __DIR__ . '/UniversityFeeLedger.php';

/**
 * Shared pieces of the U7 student finance services (design
 * docs/university/E6_U7_Student_Finance_Design.html). Expects $this->model
 * (UniversityFeeModel), $this->scopes, $this->audit, $this->today, $this->now
 * and, for postings, $this->poster.
 *
 * Who (U7-Q9): the fee office (administrator or M3 position fee_officer)
 * raises and revises demands, collects, grants concessions and scholarships
 * and asks for refunds; the finance office (administrator or finance_officer)
 * takes bulk scholarship receipts, pays refunds and cancels receipts; staff
 * read the fee accounts of students in their unit scope.
 *
 * Postings (U7-Q3), source module / event -> line roles:
 *   uni_fee / received, cancelled (reversal)        cash | bank_*, fee_income | fee_income_t<feetype id> | <type income role>, late_fee, fee_advance
 *   uni_fee_alloc / advance_used                     fee_advance, fee income roles, late_fee
 *   uni_fee_excess / to_advance                      fee income roles, late_fee, fee_advance
 *   uni_fee_sch / settled, withdrawn (reversal)      scholarship_expense, fee income roles
 *   uni_fee_batch / received, cancelled (reversal)   cash | bank_*, fee income roles, fee_advance
 *   uni_fee_refund / approved                        fee income roles, late_fee, fee_advance
 *   uni_fee_refund / paid                            fee_advance, cash | bank_*
 *
 * Money is integer paise.
 */
trait UniversityFeeSupport
{
    use UniversityProcurementSupport;

    private static array $FEE_DEFAULTS = ['is_live' => '0', 'late_fee_mode' => 'none', 'late_fee_amount' => '0.00', 'late_fee_grace_days' => '0', 'late_fee_cap' => null,
        'default_plan_id' => null, 'online_account_role' => 'bank_online', 'live_by' => null, 'live_at' => null];

    private static array $FEE_PATTERNS = ['fee_refund' => 'FRF/{FY}/{SEQ5}', 'fee_sch_batch' => 'SCB/{FY}/{SEQ4}'];

    public const MODES = ['cash', 'cheque', 'dd', 'bank_transfer', 'upi', 'card'];
    private const LEGACY_MODES = ['cash' => 'Cash', 'cheque' => 'Cheque', 'dd' => 'DD', 'bank_transfer' => 'Bank', 'upi' => 'UPI', 'card' => 'Internet Banking', 'online' => 'online', 'scholarship' => 'Bank'];
    private const ROLE = '/^(cash|bank_[a-z0-9_]{1,30})$/';

    private function assertFeeReady(array $actor): void
    {
        if (!$this->model->isAvailable()) {
            throw new UniversityException(503, 'University student finance is not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('University student finance is only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
    }

    private function feeSettingsRow(int $branchId): array
    {
        return array_intersect_key(($this->model->feeSettings($branchId) ?? []) + self::$FEE_DEFAULTS, self::$FEE_DEFAULTS);
    }

    private function isFeeLive(int $branchId): bool
    {
        return (int) $this->feeSettingsRow($branchId)['is_live'] === 1;
    }

    private function assertFeeLive(int $branchId): void
    {
        if (!$this->isFeeLive($branchId)) {
            throw UniversityException::conflict('University student finance is not switched on yet. The fee office switches it on after the setup check and the opening dues.', 'FEES_NOT_LIVE');
        }
    }

    // ------------------------------------------------------------------ access

    /** Administrator, or staff holding the M3 position fee_officer. */
    private function isFeeOfficer(array $actor): bool
    {
        return !empty($actor['is_admin']) || $this->model->holdsPosition($actor['branch_id'], (int) $actor['id'], 'fee_officer', ($this->today)());
    }

    private function assertFeeOfficer(array $actor): void
    {
        if (!$this->isFeeOfficer($actor)) {
            throw new UniversityException(403, 'Only the fee office (administrator or Fee Officer) can do this.', 'FORBIDDEN');
        }
    }

    /** Fee office, finance office, or staff whose scope covers the student's programme unit. */
    private function canSeeStudent(array $actor, array $academic): bool
    {
        return $this->isFeeOfficer($actor) || $this->isFinance($actor)
            || ($academic['org_unit_id'] !== null && in_array((int) $academic['org_unit_id'], $this->scopeUnits($actor), true));
    }

    private function assertFeeReader(array $actor): void
    {
        if (!$this->isFeeOfficer($actor) && !$this->isFinance($actor) && $this->scopeUnits($actor) === []) {
            throw new UniversityException(403, 'You have no access to student fee accounts.', 'FORBIDDEN');
        }
    }

    // ----------------------------------------------------------------- lookups

    private function requireStudentRecord(array $actor, $id, string $field = 'student_academic_id'): array
    {
        $academicId = self::id($id);
        $a = $academicId === null ? null : $this->model->academic($actor['branch_id'], $academicId);
        if ($a === null) {
            throw UniversityException::validation([$field => 'Choose a university student record of this institution.']);
        }
        if (!$this->canSeeStudent($actor, $a)) {
            throw UniversityException::notFound('Student record not found.');
        }

        return $a;
    }

    private function requireDemand(array $actor, int $id, bool $lock = false): array
    {
        $d = $this->model->demand($actor['branch_id'], $id, $lock);
        if ($d === null || !$this->canSeeStudent($actor, ['org_unit_id' => $this->model->academic($actor['branch_id'], (int) $d['student_academic_id'])['org_unit_id'] ?? null])) {
            throw UniversityException::notFound('Demand not found.');
        }

        return $d;
    }

    private function ledger(): UniversityFeeLedger
    {
        return new UniversityFeeLedger($this->model, $this->today, $this->now);
    }

    private function adapter(): UniversityPostingAdapter
    {
        if ($this->poster === null) {
            throw new RuntimeException('Voucher poster not configured.');
        }

        return new UniversityPostingAdapter($this->model, $this->poster, $this->audit, $this->today, $this->now);
    }

    private function feeNumber(int $branchId, int $actorId, string $key, string $date): string
    {
        if ($this->model->numberSeries($branchId, $key) === null) {
            $this->model->saveNumberSeries($branchId, $key, ['pattern' => self::$FEE_PATTERNS[$key], 'seq_scope' => 'year', 'updated_by' => $actorId]);
        }
        $year = $this->model->yearCovering($branchId, $date);
        if ($year === null) {
            throw UniversityException::conflict('No university financial year covers ' . $date . '. The finance office creates it first.', 'NO_FIN_YEAR');
        }

        return $this->nextNumber($branchId, $actorId, $key, $year);
    }

    // ----------------------------------------------------------------- postings

    /** Receiving account role: cash or bank_<name>, as set in the M5 posting rules. */
    private function accountRole($value, string $field, array &$errors, string $mode): ?string
    {
        $role = is_string($value) && trim($value) !== '' ? strtolower(trim($value)) : ($mode === 'cash' ? 'cash' : null);
        if ($role === null || !preg_match(self::ROLE, $role)) {
            $errors[$field] = 'Receiving account: cash, or a bank role such as bank_sbi (as named in the posting rules).';

            return null;
        }

        return $role;
    }

    /**
     * Income role of a line for a posting: late_fee for late fee lines; else fee_income_t<feetype> when a posting rule exists for it,
     * else the fee type's own income role, else fee_income.
     */
    private function incomeRole(int $branchId, array $line, string $module, string $event, string $date): string
    {
        if ($line['line_kind'] === 'late_fee') {
            return 'late_fee';
        }
        if ($line['feetype_id'] === null) {
            return 'fee_income';
        }
        $typeRole = 'fee_income_t' . (int) $line['feetype_id'];
        if ($this->model->ruleFor($branchId, $module, $event, $typeRole, $date) !== null) {
            return $typeRole;
        }
        $rule = $this->model->typeRules([(int) $line['feetype_id']])[(int) $line['feetype_id']] ?? null;

        return $rule !== null && $rule['income_role'] !== null && $rule['income_role'] !== '' ? (string) $rule['income_role'] : 'fee_income';
    }

    /**
     * Posting lines from [role => [entry_type, paise]] pairs (same role and side added up; zero amounts dropped).
     *
     * @param list<array{0:string,1:string,2:int}> $parts [role, Dr|Cr, paise]
     */
    private static function postingLines(array $parts, string $narration): array
    {
        $sum = [];
        foreach ($parts as [$role, $side, $paise]) {
            $sum[$side . ':' . $role] = ($sum[$side . ':' . $role] ?? 0) + $paise;
        }
        $lines = [];
        foreach ($sum as $key => $paise) {
            if ($paise > 0) {
                [$side, $role] = explode(':', $key, 2);
                $lines[] = ['role' => $role, 'entry_type' => $side, 'amount' => self::rupees($paise), 'narration' => $narration];
            }
        }

        return $lines;
    }

    private function post(array $actor, string $module, int $documentId, string $event, string $date, string $type, string $narration, array $parts): int
    {
        $result = $this->adapter()->post($actor, ['source_module' => $module, 'document_id' => $documentId, 'event' => $event, 'date' => $date, 'voucher_type' => $type,
            'narration' => mb_substr($narration, 0, 1000), 'lines' => self::postingLines($parts, mb_substr($narration, 0, 255))]);

        return (int) $result['posting_id'];
    }

    /** Posts money moved from fee income to the student advance (makeRoom moves): Dr income roles, Cr fee_advance. */
    private function postAdvanceMoves(array $actor, array $moves, string $date, string $narration): void
    {
        if ($moves === []) {
            return;
        }
        $parts = [];
        $total = 0;
        foreach ($moves as [, , $paise, $line]) {
            $parts[] = [$this->incomeRole($actor['branch_id'], $line, 'uni_fee_excess', 'to_advance', $date), 'Dr', $paise];
            $total += $paise;
        }
        $parts[] = ['fee_advance', 'Cr', $total];
        $postingId = $this->post($actor, 'uni_fee_excess', (int) $moves[0][0], 'to_advance', $date, 'Journal', $narration, $parts);
        $this->model->setAllocationPosting(array_map(static fn ($m) => (int) $m[0], $moves), $postingId);
    }

    // ------------------------------------------------------------- collection

    /** Active lines of the student's open demands, locked, each with its demand's academic year; oldest due first, late fee lines first. */
    private function studentLines(int $branchId, int $academicId): array
    {
        $out = [];
        foreach ($this->model->openDemandIds($academicId) as $demandId) {
            $d = $this->model->demand($branchId, $demandId, true);
            foreach ($this->model->lines($demandId, true) as $l) {
                if ($l['status'] === 'active') {
                    $out[] = $l + ['academy_year_id' => $d['academy_year_id'], 'student_id' => $d['student_id'], 'student_academic_id' => $d['student_academic_id']];
                }
            }
        }
        usort($out, static fn ($a, $b) => [$a['line_kind'] === 'late_fee' ? 0 : 1, $a['due_date'], (int) $a['id']] <=> [$b['line_kind'] === 'late_fee' ? 0 : 1, $b['due_date'], (int) $b['id']]);

        return $out;
    }

    /**
     * Charges the late fee of every unit (instalment, or line without instalments) of the student's open demands that is still open after its
     * due date + grace on $date and has no late fee yet (U7-Q6). With $waive the fee is charged and written off at once (audited reason).
     *
     * @return array{charged:int, waived:int}
     */
    private function chargeLateFees(array $actor, int $academicId, string $date, bool $waive, ?string $waiveReason, bool $dryRun = false): array
    {
        $branch = $actor['branch_id'];
        $settings = $this->feeSettingsRow($branch);
        $charged = 0;
        $waived = 0;
        if ($settings['late_fee_mode'] === 'none') {
            return ['charged' => 0, 'waived' => 0];
        }
        foreach ($this->model->openDemandIds($academicId) as $demandId) {
            $lines = $this->model->lines($demandId);
            $taken = [];
            foreach ($lines as $l) {
                if ($l['late_fee_for_line_id'] !== null) {
                    $taken['line:' . $l['late_fee_for_line_id']] = true;
                }
                if ($l['late_fee_for_instalment_id'] !== null) {
                    $taken['instalment:' . $l['late_fee_for_instalment_id']] = true;
                }
            }
            $d = null;
            foreach (UniversityFeeLedger::units($lines, $this->model->instalments($demandId)) as $u) {
                if ($u['kind'] === 'late_fee' || $u['open'] <= 0 || isset($taken[$u['kind'] . ':' . $u['id']])) {
                    continue;
                }
                $fee = UniversityFeeLedger::lateFee($settings, $u['due_date'], $date);
                if ($fee <= 0) {
                    continue;
                }
                $charged += $fee;
                $waived += $waive ? $fee : 0;
                if ($dryRun) {
                    continue;
                }
                $d ??= $this->model->demand($branch, $demandId);
                $lineId = $this->model->insertLine(['demand_id' => $demandId, 'fk_branchID' => $branch, 'line_kind' => 'late_fee',
                    'description' => 'Late fee: ' . ($u['kind'] === 'instalment' ? 'instalment ' . $u['no'] : 'line ' . $u['id']) . ' due ' . $u['due_date'], 'due_date' => $date,
                    'amount' => self::rupees($fee), 'late_fee_for_line_id' => $u['kind'] === 'line' ? $u['id'] : null, 'late_fee_for_instalment_id' => $u['kind'] === 'instalment' ? $u['id'] : null,
                    'created_by' => $actor['id']]);
                $this->ledger()->event($branch, (int) $d['student_id'], $academicId, 'late_fee', 'line', $lineId, $fee, ['unit' => $u['kind'], 'unit_id' => $u['id'], 'waived' => $waive], (int) $actor['id']);
                if ($waive) {
                    $line = $this->model->linesByIds($branch, [$lineId], true)[$lineId];
                    $this->ledger()->adjust($branch, $line, 'late_fee_waiver', $fee, (int) $actor['id'], $waiveReason);
                }
            }
            if ($d !== null) {
                $this->ledger()->refresh($branch, $demandId, (int) $actor['id']);
            }
        }

        return ['charged' => $charged, 'waived' => $waived];
    }

    /** Splits $amount over the lines in order, up to what each can take now; returns [[line, paise], ...] and the rest. */
    private static function plan(array $lines, int $amount): array
    {
        $plan = [];
        foreach ($lines as $l) {
            if ($amount <= 0) {
                break;
            }
            $take = min($amount, UniversityFeeLedger::payable($l));
            if ($take > 0) {
                $plan[] = ['line' => $l, 'amount' => $take];
                $amount -= $take;
            }
        }

        return [$plan, $amount];
    }

    /**
     * Writes one U7 receipt with its legacy rows and allocations (U7-Q2) and, unless $post is false, its voucher (uni_fee / received).
     * $meta: receipt_date, source, mode, account_role, instrument_no?, instrument_date?, bank_name?, batch_id?, remarks?, txn_id?, role_type.
     * Returns the receipt id.
     */
    private function recordReceipt(array $actor, array $academic, array $plan, int $amount, array $meta, bool $post = true): int
    {
        $branch = $actor['branch_id'];
        $advance = $amount - array_sum(array_column($plan, 'amount'));
        $lateFee = array_sum(array_map(static fn ($p) => $p['line']['line_kind'] === 'late_fee' ? $p['amount'] : 0, $plan));
        $sessionId = (int) ($plan[0]['line']['academy_year_id'] ?? $academic['batch_academy_year_id'] ?? 0);
        $receipt = ['amount' => $amount, 'receipt_date' => $meta['receipt_date'], 'student_id' => (int) $academic['student_id'], 'mode' => $meta['mode'],
            'txn_id' => $meta['txn_id'] ?? null, 'remarks' => $meta['remarks'] ?? null];
        [$legacyId, $no, $masters] = $this->legacyReceipt($actor, $branch, $receipt, $plan, $sessionId, $meta['role_type']);
        $receiptId = $this->model->insertReceipt(['fk_branchID' => $branch, 'receipt_no' => $no, 'receipt_date' => $meta['receipt_date'], 'student_id' => (int) $academic['student_id'],
            'student_academic_id' => (int) $academic['id'], 'source' => $meta['source'], 'batch_id' => $meta['batch_id'] ?? null, 'mode' => $meta['mode'], 'account_role' => $meta['account_role'],
            'instrument_no' => $meta['instrument_no'] ?? null, 'instrument_date' => $meta['instrument_date'] ?? null, 'bank_name' => $meta['bank_name'] ?? null,
            'amount' => self::rupees($amount), 'late_fee' => self::rupees($lateFee), 'unallocated' => self::rupees($advance), 'legacy_receipt_id' => $legacyId,
            'remarks' => $meta['remarks'] ?? null, 'created_by' => (int) $actor['id'], 'created_at' => ($this->now)()]);
        $ledger = $this->ledger();
        $demands = [];
        foreach ($plan as $k => $p) {
            $line = $p['line'];
            $ledger->allocate($branch, $line, $receiptId, 'receipt', $p['amount'], (int) $actor['id'], null, $masters[$k] ?? null);
            $demands[(int) $line['demand_id']] = true;
        }
        if ($post) {
            $parts = [[$meta['account_role'], 'Dr', $amount], ['fee_advance', 'Cr', $advance]];
            foreach ($plan as $p) {
                $parts[] = [$this->incomeRole($branch, $p['line'], 'uni_fee', 'received', $meta['receipt_date']), 'Cr', $p['amount']];
            }
            $postingId = $this->post($actor, 'uni_fee', $receiptId, 'received', $meta['receipt_date'], 'Receipt',
                'Fee receipt ' . $no . ' - ' . self::studentName($academic) . ' (' . ($academic['enrolment_no'] ?? $academic['admission_no']) . ')', $parts);
            $this->model->updateReceipt($receiptId, ['posting_id' => $postingId]);
        }
        $ledger->event($branch, (int) $academic['student_id'], (int) $academic['id'], 'paid', 'receipt', $receiptId, $amount,
            ['receipt_no' => $no, 'mode' => $meta['mode'], 'advance' => self::rupees($advance)], (int) $actor['id']);
        if ($advance > 0) {
            $ledger->event($branch, (int) $academic['student_id'], (int) $academic['id'], 'advance', 'receipt', $receiptId, $advance, [], (int) $actor['id']);
        }
        foreach (array_keys($demands) as $demandId) {
            $ledger->refresh($branch, $demandId, (int) $actor['id']);
        }

        return $receiptId;
    }

    /**
     * Takes all the money of a receipt back off its lines (reversal allocations) and zeroes the legacy rows; the caller reverses the voucher.
     * Refused when the receipt's money has moved since (advance used or moved, refunds).
     */
    private function unwindReceipt(array $actor, array $r, string $reason): array
    {
        $branch = $actor['branch_id'];
        $byLine = [];
        foreach ($this->model->allocationsOfReceipt((int) $r['id']) as $x) {
            if ($x['kind'] !== 'receipt') {
                throw UniversityException::conflict('Money of receipt ' . $r['receipt_no'] . ' was moved since (' . $x['kind'] . '); undo that first.', 'RECEIPT_IN_USE');
            }
            $byLine[(int) $x['line_id']] = ($byLine[(int) $x['line_id']] ?? 0) + self::dbPaise($x['amount']);
        }
        if ($this->model->refunds($branch, ['student_academic_id' => (int) $r['student_academic_id'], 'status' => ['in_approval', 'approved', 'paid']]) !== []) {
            foreach ($this->model->refunds($branch, ['student_academic_id' => (int) $r['student_academic_id'], 'status' => ['in_approval', 'approved', 'paid']]) as $f) {
                foreach ($this->model->refundLines((int) $f['id']) as $fl) {
                    if ((int) ($fl['receipt_id'] ?? 0) === (int) $r['id']) {
                        throw UniversityException::conflict('Refund ' . $f['refund_no'] . ' uses this receipt.', 'RECEIPT_IN_USE');
                    }
                }
            }
        }
        $ledger = $this->ledger();
        $lines = $this->model->linesByIds($branch, array_keys($byLine), true);
        $demands = [];
        foreach ($byLine as $lineId => $paise) {
            if ($paise > 0) {
                $line = $lines[$lineId];
                $ledger->allocate($branch, $line, (int) $r['id'], 'reversal', -$paise, (int) $actor['id']);
                $demands[(int) $line['demand_id']] = true;
            }
        }
        $this->model->updateReceipt((int) $r['id'], ['status' => 'cancelled', 'unallocated' => '0.00', 'cancel_reason' => $reason, 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)()]);
        if ($r['legacy_receipt_id'] !== null) {
            $legacy = $this->model->legacyReceipt((int) $r['legacy_receipt_id']);
            $this->model->updateLegacyReceipt((int) $r['legacy_receipt_id'], ['receipt_amount' => 0, 'total_payable_amount' => 0, 'due_amount' => 0, 'total_fine' => 0,
                'Fees_info' => 'University fee receipt (U7) - CANCELLED', 'notes' => mb_substr('Cancelled: ' . $reason . ($legacy && $legacy['notes'] ? ' | ' . $legacy['notes'] : ''), 0, 1000)]);
            $this->model->zeroLegacyMasters((int) $r['legacy_receipt_id']);
        }
        $ledger->event($branch, (int) $r['student_id'], (int) $r['student_academic_id'], 'reversed', 'receipt', (int) $r['id'], self::dbPaise($r['amount']), ['reason' => $reason], (int) $actor['id']);

        return array_keys($demands);
    }

    // ------------------------------------------------------------------ legacy

    /**
     * Writes the legacy receipt rows of a U7 receipt (U7-Q2): one fee_receipt (type Fees_master, number from the legacy series) and one
     * student_fees_master row per allocation to a fee master line. Returns [fee_receipt id, receipt number, allocation id => student_fees_master id].
     */
    private function legacyReceipt(array $actor, int $branchId, array $receipt, array $allocations, int $sessionId, string $roleType): array
    {
        $no = $this->model->nextLegacyReceiptNo($branchId);
        if ($no === null) {
            throw UniversityException::conflict('The fee receipt prefix is not set (fee receipt settings). Set it before collecting.', 'NO_RECEIPT_PREFIX');
        }
        $fine = array_sum(array_map(static fn ($a) => $a['line']['line_kind'] === 'late_fee' ? $a['amount'] : 0, $allocations));
        $legacyId = $this->model->insertLegacyReceipt([
            'receipt_no' => $no, 'Fees_info' => 'University fee receipt (U7)', 'receipt_amount' => self::rupees($receipt['amount']), 'total_payable_amount' => self::rupees($receipt['amount']),
            'fees_discount' => 0, 'due_amount' => 0, 'fk_branchID' => $branchId, 'receipt_date' => $receipt['receipt_date'], 'fk_student_id' => $receipt['student_id'],
            'academy_session_id' => $sessionId, 'fk_emi_id' => 0, 'payment_status' => 'paid', 'receipt_type' => 'Fees_master', 'recived_by' => (int) $actor['id'], 'role_type' => $roleType,
            'payment_mode' => self::LEGACY_MODES[$receipt['mode']], 'TxnId' => $receipt['txn_id'] ?? null, 'notes' => $receipt['remarks'] ?? null,
            'total_fine' => self::rupees($fine), 'fine_details' => $fine > 0 ? 'Late fee' : null,
        ]);
        $masters = [];
        foreach ($allocations as $allocationKey => $a) {
            $l = $a['line'];
            if ($l['fee_group_feetype_id'] === null) {
                continue;
            }
            $masters[$allocationKey] = $this->model->insertLegacyMaster([
                'student_id' => $receipt['student_id'], 'fee_session_group_id' => (int) $l['fee_group_feetype_id'], 'academy_session_id' => $sessionId, 'fk_receipt_id' => $legacyId,
                'amount' => self::rupees($a['amount']), 'late_fine' => 0, 'fess_collect_date' => $receipt['receipt_date'], 'fee_collect_for' => $l['period_start'] ?? $l['due_date'],
            ]);
        }

        return [$legacyId, $no, $masters];
    }

    private static function legacyRole(array $actor): string
    {
        if (($actor['role'] ?? null) === 'student') {
            return 'Student';
        }
        if ((int) $actor['id'] === 0) {
            return 'System';
        }

        return !empty($actor['is_admin']) ? 'Branch_manager' : 'Employee';
    }

    // ----------------------------------------------------------------- present

    private static function studentName(array $row): string
    {
        return trim(($row['firstname'] ?? '') . ' ' . ($row['lastname'] ?? ''));
    }

    private function presentLine(array $l): array
    {
        return ['id' => (int) $l['id'], 'line_kind' => $l['line_kind'], 'feetype_id' => $l['feetype_id'] === null ? null : (int) $l['feetype_id'], 'feetype_name' => $l['feetype_name'] ?? null,
            'fee_group_feetype_id' => $l['fee_group_feetype_id'] === null ? null : (int) $l['fee_group_feetype_id'], 'description' => $l['description'], 'period_start' => $l['period_start'],
            'due_date' => $l['due_date'], 'amount' => $l['amount'], 'concession' => $l['concession'], 'scholarship' => $l['scholarship'], 'written_off' => $l['written_off'],
            'paid' => $l['paid'], 'deferred' => $l['deferred'], 'refunded' => $l['refunded'], 'due' => self::rupees(UniversityFeeLedger::open($l)),
            'payable_now' => self::rupees(UniversityFeeLedger::payable($l)), 'status' => $l['status'],
            'late_fee_for_line_id' => $l['late_fee_for_line_id'] === null ? null : (int) $l['late_fee_for_line_id'],
            'late_fee_for_instalment_id' => $l['late_fee_for_instalment_id'] === null ? null : (int) $l['late_fee_for_instalment_id']];
    }

    private function presentDemand(array $d, bool $withLines): array
    {
        $out = ['id' => (int) $d['id'], 'kind' => $d['kind'], 'student_id' => (int) $d['student_id'], 'student_academic_id' => (int) $d['student_academic_id'],
            'student_name' => self::studentName($d), 'enrolment_no' => $d['enrolment_no'], 'programme_code' => $d['programme_code'],
            'registration_id' => $d['registration_id'] === null ? null : (int) $d['registration_id'], 'academy_year_id' => $d['academy_year_id'] === null ? null : (int) $d['academy_year_id'],
            'term' => $d['term'], 'semester_no' => $d['semester_no'] === null ? null : (int) $d['semester_no'], 'class_id' => $d['class_id'] === null ? null : (int) $d['class_id'],
            'category_id' => $d['category_id'] === null ? null : (int) $d['category_id'], 'status' => $d['status'], 'total_amount' => $d['total_amount'],
            'plan_id' => $d['plan_id'] === null ? null : (int) $d['plan_id'], 'plan_status' => $d['plan_status'], 'fee_status' => $d['fee_status'] ?? null,
            'remarks' => $d['remarks'], 'created_at' => $d['created_at'], 'cancel_reason' => $d['cancel_reason']];
        if (!$withLines) {
            return $out;
        }
        $lines = $this->model->lines((int) $d['id']);
        $instalments = $this->model->instalments((int) $d['id']);
        $sum = static fn (string $col) => self::rupees(array_sum(array_map(static fn ($l) => $l['status'] === 'active' ? self::dbPaise($l[$col]) : 0, $lines)));
        $out['lines'] = array_map(fn ($l) => $this->presentLine($l), $lines);
        $out['totals'] = ['amount' => $sum('amount'), 'concession' => $sum('concession'), 'scholarship' => $sum('scholarship'), 'written_off' => $sum('written_off'),
            'paid' => $sum('paid'), 'deferred' => $sum('deferred'), 'refunded' => $sum('refunded'),
            'due' => self::rupees(array_sum(array_map([UniversityFeeLedger::class, 'open'], $lines))),
            'overdue_today' => self::rupees(UniversityFeeLedger::overdue($lines, $instalments, ($this->today)()))];
        $out['instalments'] = array_map(static fn ($u) => ['id' => $u['id'], 'instalment_no' => $u['no'], 'due_date' => $u['due_date'], 'amount' => self::rupees($u['amount']),
            'settled' => self::rupees($u['settled']), 'open' => self::rupees($u['open'])], array_values(array_filter(UniversityFeeLedger::units($lines, $instalments), static fn ($u) => $u['kind'] === 'instalment')));
        $proposed = $this->model->instalments((int) $d['id'], 'proposed');
        $out['proposed_instalments'] = array_map(static fn ($i) => ['instalment_no' => (int) $i['instalment_no'], 'due_date' => $i['due_date'], 'amount' => $i['amount']], $proposed);

        return $out;
    }

    private function presentReceipt(array $r, bool $withAllocations): array
    {
        $out = ['id' => (int) $r['id'], 'receipt_no' => $r['receipt_no'], 'receipt_date' => $r['receipt_date'], 'student_id' => (int) $r['student_id'],
            'student_academic_id' => (int) $r['student_academic_id'], 'student_name' => self::studentName($r), 'enrolment_no' => $r['enrolment_no'] ?? null, 'source' => $r['source'],
            'batch_id' => $r['batch_id'] === null ? null : (int) $r['batch_id'], 'mode' => $r['mode'], 'account_role' => $r['account_role'], 'instrument_no' => $r['instrument_no'],
            'instrument_date' => $r['instrument_date'], 'bank_name' => $r['bank_name'], 'amount' => $r['amount'], 'late_fee' => $r['late_fee'], 'advance' => $r['unallocated'],
            'legacy_receipt_id' => $r['legacy_receipt_id'] === null ? null : (int) $r['legacy_receipt_id'], 'posting_id' => $r['posting_id'] === null ? null : (int) $r['posting_id'],
            'status' => $r['status'], 'cancel_reason' => $r['cancel_reason'], 'cancelled_at' => $r['cancelled_at'],
            'reversal_posting_id' => $r['reversal_posting_id'] === null ? null : (int) $r['reversal_posting_id'], 'remarks' => $r['remarks'], 'created_at' => $r['created_at']];
        if ($withAllocations) {
            $out['allocations'] = array_map(static fn ($x) => ['id' => (int) $x['id'], 'line_id' => (int) $x['line_id'], 'demand_id' => (int) $x['demand_id'], 'description' => $x['description'],
                'kind' => $x['kind'], 'amount' => $x['amount'], 'created_at' => $x['created_at']], $this->model->allocationsOfReceipt((int) $r['id']));
        }

        return $out;
    }

    /** Ids from a list input (unique, positive), or null when not a list. */
    private static function ids($value, int $max = 500): ?array
    {
        if (!is_array($value) || count($value) > $max) {
            return null;
        }
        $out = [];
        foreach ($value as $v) {
            $id = self::id($v);
            if ($id === null) {
                return null;
            }
            $out[$id] = $id;
        }

        return array_values($out);
    }

    private static function choice($value, array $allowed, string $field, array &$errors, ?string $default = null): ?string
    {
        if (($value === null || $value === '') && $default !== null) {
            return $default;
        }
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            $errors[$field] = 'Choose one of: ' . implode(', ', $allowed) . '.';

            return null;
        }

        return $value;
    }

    private static function bool($value, bool $default): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }

        return in_array($value, [true, 1, '1', 'true', 'yes'], true);
    }
}
