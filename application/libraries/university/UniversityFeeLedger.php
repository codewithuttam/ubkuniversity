<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';

/**
 * The only writer of U7 line amounts, allocations and fee status (design
 * docs/university/E6_U7_Student_Finance_Design.html, U7-Q1, Q6, Q8).
 * Callers hold the uni_fee_settings lock and run inside a transaction.
 *
 * A line owes: amount - concession - scholarship - written off - paid.
 * Of that, "deferred" is not due while a scholarship is pending.
 *
 * Due units: with active instalments, the instalments share the net of the
 * covered lines (every line except late fee lines) in proportion to their
 * stored amounts, and money on covered lines settles them in order; without
 * instalments each line falls due on its own date. Late fee lines are always
 * their own unit.
 *
 * Money is integer paise.
 */
final class UniversityFeeLedger
{
    /** Line column changed by an adjustment kind. */
    public const ADJUSTMENT_COLUMNS = ['concession' => 'concession', 'deferral' => 'deferred', 'deferral_end' => 'deferred', 'scholarship' => 'scholarship', 'revision' => 'amount',
        'write_off' => 'written_off', 'late_fee_waiver' => 'written_off', 'refund' => 'refunded', 'excess' => null];

    private $model;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    // ------------------------------------------------------------ pure figures

    public static function p($value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        $text = (string) $value;
        $negative = str_starts_with($text, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($text, '-'), 2), 2, '');
        $paise = (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');

        return $negative ? -$paise : $paise;
    }

    public static function r(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $paise = abs($paise);

        return $sign . intdiv($paise, 100) . '.' . str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Net charge of a line (amount less concession, scholarship and write-off). */
    public static function net(array $l): int
    {
        return self::p($l['amount']) - self::p($l['concession']) - self::p($l['scholarship']) - self::p($l['written_off']);
    }

    /** What the line still owes, deferred part included. */
    public static function open(array $l): int
    {
        return $l['status'] === 'active' ? self::net($l) - self::p($l['paid']) : 0;
    }

    /** What can be paid on the line now (open less deferred). */
    public static function payable(array $l): int
    {
        return $l['status'] === 'active' ? self::open($l) - self::p($l['deferred']) : 0;
    }

    /** round(total * part / whole) differences: shares of $total in proportion to $weights, adding up exactly. */
    public static function split(int $total, array $weights): array
    {
        $whole = array_sum($weights);
        if ($whole <= 0) {
            $weights = array_fill(0, count($weights), 1);
            $whole = count($weights);
        }
        $shares = [];
        $cum = 0;
        $before = 0;
        foreach ($weights as $k => $w) {
            $cum += $w;
            $upTo = intdiv(2 * $total * $cum + $whole, 2 * $whole);
            $shares[$k] = $upTo - $before;
            $before = $upTo;
        }

        return $shares;
    }

    /**
     * Due units of a demand: [{kind: instalment|line, id, due_date, amount, settled, open}], in due order.
     *
     * @param list<array> $lines active and cancelled lines
     * @param list<array> $instalments active instalments
     */
    public static function units(array $lines, array $instalments): array
    {
        $active = array_values(array_filter($lines, static fn ($l) => $l['status'] === 'active'));
        $covered = array_values(array_filter($active, static fn ($l) => $l['line_kind'] !== 'late_fee'));
        $units = [];
        if ($instalments !== []) {
            $coveredNet = array_sum(array_map([self::class, 'net'], $covered));
            $done = array_sum(array_map(static fn ($l) => self::p($l['paid']) + self::p($l['deferred']), $covered));
            $shares = self::split($coveredNet, array_map(static fn ($i) => self::p($i['amount']), $instalments));
            foreach ($instalments as $k => $i) {
                $settled = min($shares[$k], max(0, $done));
                $done -= $settled;
                $units[] = ['kind' => 'instalment', 'id' => (int) $i['id'], 'no' => (int) $i['instalment_no'], 'due_date' => $i['due_date'], 'amount' => $shares[$k], 'settled' => $settled, 'open' => $shares[$k] - $settled];
            }
        } else {
            foreach ($covered as $l) {
                $settled = self::p($l['paid']) + self::p($l['deferred']);
                $units[] = ['kind' => 'line', 'id' => (int) $l['id'], 'due_date' => $l['due_date'], 'amount' => self::net($l), 'settled' => $settled, 'open' => self::net($l) - $settled];
            }
        }
        foreach ($active as $l) {
            if ($l['line_kind'] === 'late_fee') {
                $settled = self::p($l['paid']) + self::p($l['deferred']);
                $units[] = ['kind' => 'late_fee', 'id' => (int) $l['id'], 'due_date' => $l['due_date'], 'amount' => self::net($l), 'settled' => $settled, 'open' => self::net($l) - $settled];
            }
        }
        usort($units, static fn ($a, $b) => [$a['due_date'], $a['kind'] === 'late_fee' ? 1 : 0, $a['id']] <=> [$b['due_date'], $b['kind'] === 'late_fee' ? 1 : 0, $b['id']]);

        return $units;
    }

    /** Amount overdue on $date (units due on or before it, not settled). */
    public static function overdue(array $lines, array $instalments, string $date): int
    {
        $total = 0;
        foreach (self::units($lines, $instalments) as $u) {
            if ($u['due_date'] <= $date && $u['open'] > 0) {
                $total += $u['open'];
            }
        }

        return $total;
    }

    /**
     * Late fee for a unit paid on $date: none / flat / per day after the grace days, capped. 0 when not late.
     */
    public static function lateFee(array $settings, string $dueDate, string $date): int
    {
        $mode = $settings['late_fee_mode'] ?? 'none';
        $days = (int) ((new DateTimeImmutable($dueDate))->diff(new DateTimeImmutable($date))->format('%r%a')) - (int) ($settings['late_fee_grace_days'] ?? 0);
        if ($mode === 'none' || $days <= 0) {
            return 0;
        }
        $amount = self::p($settings['late_fee_amount'] ?? '0');
        $fee = $mode === 'flat' ? $amount : $amount * $days;
        if (($settings['late_fee_cap'] ?? null) !== null && $settings['late_fee_cap'] !== '') {
            $fee = min($fee, self::p($settings['late_fee_cap']));
        }

        return max(0, $fee);
    }

    // --------------------------------------------------------------- writes

    /**
     * Changes one line column by $delta paise and records the adjustment (append-only). Refuses a change that breaks the line rules
     * (nothing below zero, settled parts within the amount, deferred within what is open). "refund" only counts money given back: the
     * refund service first takes it off "paid" through a refund allocation and writes the fee off.
     */
    public function adjust(int $branchId, array &$line, string $kind, int $delta, int $actorId, ?string $reason, array $source = []): void
    {
        if ($delta === 0) {
            return;
        }
        $column = self::ADJUSTMENT_COLUMNS[$kind];
        $line[$column] = self::r(self::p($line[$column]) + $delta);
        $this->assertLine($line);
        $this->model->updateLine((int) $line['id'], [$column => $line[$column]]);
        $this->model->insertAdjustment(['fk_branchID' => $branchId, 'line_id' => (int) $line['id'], 'kind' => $kind, 'amount' => self::r($delta),
            'concession_id' => $source['concession_id'] ?? null, 'scholarship_id' => $source['scholarship_id'] ?? null, 'refund_id' => $source['refund_id'] ?? null,
            'reason' => $reason === null ? null : mb_substr($reason, 0, 500), 'actor_id' => $actorId, 'created_at' => ($this->now)()]);
    }

    /** Money of a receipt to (+) or back from (-) a line. */
    public function allocate(int $branchId, array &$line, int $receiptId, string $kind, int $amount, int $actorId, ?int $postingId = null, ?int $legacyMasterId = null): int
    {
        $line['paid'] = self::r(self::p($line['paid']) + $amount);
        $this->assertLine($line);
        $this->model->updateLine((int) $line['id'], ['paid' => $line['paid']]);

        return $this->model->insertAllocation(['fk_branchID' => $branchId, 'receipt_id' => $receiptId, 'line_id' => (int) $line['id'], 'kind' => $kind, 'amount' => self::r($amount),
            'posting_id' => $postingId, 'legacy_master_id' => $legacyMasterId, 'created_by' => $actorId, 'created_at' => ($this->now)()]);
    }

    /**
     * Frees room on a line before its net charge goes down by $reduction (concession, scholarship, write-off, revision): deferrals above what
     * will still be owed end (newest scholarship first), and money paid beyond the new net goes back to the paying receipts as advance
     * (newest receipt first; allocation to_advance, receipt unallocated up). Returns the advance moves [allocation id, receipt id, paise] so the
     * caller posts them (uni_fee_excess / to_advance) with postAdvanceMoves(); each move is [allocation id, receipt id, paise, line].
     */
    public function makeRoom(int $branchId, array &$line, int $reduction, int $actorId, string $reason): array
    {
        $newOpen = self::open($line) - $reduction;
        $endDeferral = self::p($line['deferred']) - max(0, $newOpen);
        if ($endDeferral > 0) {
            foreach ($this->model->deferralsOfLine((int) $line['id']) as $scholarshipId => $standing) {
                $take = min($endDeferral, self::p($standing));
                if ($take > 0) {
                    $this->adjust($branchId, $line, 'deferral_end', -$take, $actorId, $reason, ['scholarship_id' => (int) $scholarshipId]);
                    $endDeferral -= $take;
                }
            }
            if ($endDeferral > 0) {
                $this->adjust($branchId, $line, 'deferral_end', -$endDeferral, $actorId, $reason);
            }
        }
        $excess = max(0, -$newOpen);
        $moves = [];
        foreach ($this->model->netAllocatedByReceipt((int) $line['id']) as $receiptId => $net) {
            if ($excess <= 0) {
                break;
            }
            $take = min($excess, self::p($net));
            if ($take <= 0) {
                continue;
            }
            $receipt = $this->model->receipt($branchId, (int) $receiptId, true);
            if ($receipt === null || $receipt['status'] !== 'active') {
                continue;
            }
            $allocationId = $this->allocate($branchId, $line, (int) $receiptId, 'to_advance', -$take, $actorId);
            $this->model->updateReceipt((int) $receiptId, ['unallocated' => self::r(self::p($receipt['unallocated']) + $take)]);
            $moves[] = [$allocationId, (int) $receiptId, $take, $line];
            $excess -= $take;
        }
        if ($excess > 0) {
            throw UniversityException::conflict('Line ' . $line['id'] . ' was paid in a way U7 cannot take back (' . self::r($excess) . ').', 'LINE_LIMIT');
        }

        return $moves;
    }

    /** Ends what is left of one scholarship's deferral on a line (rejection, disbursement to the student, receipt of the money). */
    public function endDeferral(int $branchId, array &$line, int $scholarshipId, int $actorId, string $reason, ?int $limit = null): int
    {
        $standing = self::p($this->model->deferralsOfLine((int) $line['id'])[$scholarshipId] ?? '0');
        $take = $limit === null ? $standing : min($standing, $limit);
        if ($take > 0) {
            $this->adjust($branchId, $line, 'deferral_end', -$take, $actorId, $reason, ['scholarship_id' => $scholarshipId]);
        }

        return $take;
    }

    private function assertLine(array $l): void
    {
        $amount = self::p($l['amount']);
        $parts = [self::p($l['concession']), self::p($l['scholarship']), self::p($l['written_off']), self::p($l['paid']), self::p($l['deferred']), self::p($l['refunded'])];
        if ($amount < 0 || min($parts) < 0 || array_sum(array_slice($parts, 0, 4)) > $amount || $parts[4] > $amount - array_sum(array_slice($parts, 0, 4))) {
            throw UniversityException::conflict('Line ' . $l['id'] . ' (' . $l['description'] . ') cannot take this change: it would owe less than nothing.', 'LINE_LIMIT');
        }
    }

    /**
     * Recomputes a demand after a change: total, instalment shares, status, and the fee status of its semester registration (U7-Q8)
     * unless it is waived or the demand is not a semester demand. Returns the new fee status (or null when not touched).
     */
    public function refresh(int $branchId, int $demandId, int $actorId): ?string
    {
        $demand = $this->model->demand($branchId, $demandId);
        $lines = $this->model->lines($demandId);
        $instalments = $this->model->instalments($demandId);
        $total = array_sum(array_map(static fn ($l) => $l['status'] === 'active' ? self::p($l['amount']) : 0, $lines));
        $change = [];
        if (self::p($demand['total_amount']) !== $total) {
            $change['total_amount'] = self::r($total);
        }
        if ($instalments !== []) {
            $covered = array_filter($lines, static fn ($l) => $l['status'] === 'active' && $l['line_kind'] !== 'late_fee');
            $coveredNet = array_sum(array_map([self::class, 'net'], $covered));
            if ($coveredNet > 0) {
                $shares = self::split($coveredNet, array_map(static fn ($i) => self::p($i['amount']), $instalments));
                foreach ($instalments as $k => $i) {
                    if (self::p($i['amount']) !== $shares[$k]) {
                        $this->model->updateInstalment((int) $i['id'], ['amount' => self::r($shares[$k])]);
                    }
                }
            }
        }
        if (in_array($demand['status'], ['open', 'settled'], true)) {
            $open = array_sum(array_map([self::class, 'open'], $lines));
            $status = $open > 0 ? 'open' : 'settled';
            if ($status !== $demand['status']) {
                $change['status'] = $status;
            }
        }
        if ($change !== []) {
            $this->model->updateDemand($demandId, $change);
        }
        if ($demand['kind'] !== 'semester' || $demand['status'] === 'cancelled' || $demand['active_registration_id'] === null) {
            return null;
        }

        return $this->refreshFeeStatus($branchId, (int) $demand['registration_id'], $lines, $this->model->instalments($demandId), $actorId);
    }

    /** Sets uni_semester_registrations.fee_status from the overdue amount today (waived is never overridden). */
    public function refreshFeeStatus(int $branchId, int $registrationId, array $lines, array $instalments, int $actorId): ?string
    {
        $reg = $this->model->registration($branchId, $registrationId);
        if ($reg === null || $reg['fee_status'] === 'waived' || $reg['status'] === 'cancelled') {
            return $reg['fee_status'] ?? null;
        }
        $overdue = self::overdue($lines, $instalments, ($this->today)());
        $status = $overdue > 0 ? 'pending' : 'cleared';
        if ($status === $reg['fee_status']) {
            return $status;
        }
        $row = ['fee_status' => $status, 'fee_note' => $status === 'cleared' ? 'Cleared by U7: nothing overdue' : 'U7: ' . self::r($overdue) . ' overdue',
            'fee_updated_by' => $actorId, 'fee_updated_at' => ($this->now)()];
        if ($reg['status'] !== 'completed') {
            $row['status'] = $status === 'pending' ? 'provisional' : 'registered';
        }
        $this->model->updateRegistration($registrationId, $row);
        $this->event($branchId, (int) $reg['student_id'], (int) $reg['student_academic_id'], 'fee_status', 'registration', $registrationId, $overdue, ['from' => $reg['fee_status'], 'to' => $status], $actorId);

        return $status;
    }

    /** Live overdue amount of a registration's semester demand (U5a asks this), or null when there is no demand. */
    public function overdueOfRegistration(int $registrationId, ?string $date = null): ?int
    {
        $demand = $this->model->demandOfRegistration($registrationId);
        if ($demand === null) {
            return null;
        }

        return self::overdue($this->model->lines((int) $demand['id']), $this->model->instalments((int) $demand['id']), $date ?? ($this->today)());
    }

    public function event(int $branchId, int $studentId, ?int $academicId, string $event, string $refType, int $refId, ?int $amount, array $details, int $actorId): void
    {
        $this->model->addEvent(['fk_branchID' => $branchId, 'student_id' => $studentId, 'student_academic_id' => $academicId, 'event' => $event, 'ref_type' => $refType, 'ref_id' => $refId,
            'amount' => $amount === null ? null : self::r($amount), 'details' => $details === [] ? null : json_encode($details), 'actor_id' => $actorId, 'created_at' => ($this->now)()]);
    }
}
