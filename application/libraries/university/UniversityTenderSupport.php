<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPayablesSupport.php';

/**
 * Shared pieces of the M8c tender services. Expects $this->model
 * (UniversityTenderModel), $this->poster (?callable, for EMD postings) and
 * the members UniversityPayablesSupport needs.
 *
 * Stages (M8c-Q4): a two-cover tender has opening, technical and financial
 * stages, a single-cover (or GeM) tender opening and financial. Each stage is
 * recorded by its convener and is final when every active member has
 * declared no conflict of interest and signed; changing the record clears
 * the signatures of that stage.
 *
 * Ranking (M8c-Q7) is on the cost to the university: the total, less GST
 * when the tender line has input credit. Equal costs share a rank (1, 1, 3).
 */
trait UniversityTenderSupport
{
    use UniversityPayablesSupport;

    private static array $TENDER_DEFAULTS = ['tender_min_invitees' => '3', 'tender_min_members' => '3', 'tender_min_bids_open' => '3', 'tender_min_bids_limited' => '2',
        'tender_ps_pct' => '5.00'];
    private static array $STAGE_STATUS = ['opening' => 'opened', 'technical' => 'evaluated', 'financial' => 'recommended'];
    /** Tender statuses after which nothing more happens to it. */
    private static array $CLOSED_TENDER = ['rejected', 'cancelled', 'retendered'];

    private function tenderSettings(int $branchId): array
    {
        $row = $this->model->settings($branchId) ?? [];

        return array_intersect_key($row + self::$TENDER_DEFAULTS, self::$TENDER_DEFAULTS);
    }

    private function requireTender(int $branchId, int $id, bool $forUpdate = false): array
    {
        $t = $id > 0 ? $this->model->tender($branchId, $id, $forUpdate) : null;
        if ($t === null) {
            throw UniversityException::notFound('Tender not found.');
        }

        return $t;
    }

    /** Purchase office, finance office, or an active committee member of this tender. */
    private function assertTenderReader(array $actor, array $t): void
    {
        if ($this->isPurchase($actor) || $this->isFinance($actor) || $this->memberOf($actor, $t, null) !== null) {
            return;
        }
        throw new UniversityException(403, 'Tenders are for the purchase and finance offices and the tender committee.', 'FORBIDDEN');
    }

    /** The actor's active membership of a stage (any stage when null). */
    private function memberOf(array $actor, array $t, ?string $stage): ?array
    {
        if (!empty($actor['is_admin'])) {
            return null;
        }
        foreach ($this->model->members((int) $t['id'], $stage) as $m) {
            if ((int) $m['staff_id'] === (int) $actor['id']) {
                return $m;
            }
        }

        return null;
    }

    /** Only the convener of the stage records it (M8c-Q4). */
    private function assertConvener(array $actor, array $t, string $stage): void
    {
        $m = $this->memberOf($actor, $t, $stage);
        if ($m === null || $m['member_role'] !== 'convener') {
            throw new UniversityException(403, 'Only the convener of the ' . $stage . ' committee records this stage.', 'FORBIDDEN');
        }
    }

    /** @return list<string> */
    private static function stagesOf(array $t): array
    {
        return $t['bid_system'] === 'two' ? ['opening', 'technical', 'financial'] : ['opening', 'financial'];
    }

    /** The stage that checks eligibility: technical for two covers, financial for one. */
    private static function evaluationStage(array $t): string
    {
        return $t['bid_system'] === 'two' ? 'technical' : 'financial';
    }

    /** Status in which prices are entered and the recommendation is made. */
    private static function financialStatus(array $t): string
    {
        return $t['bid_system'] === 'two' ? 'evaluated' : 'opened';
    }

    /** Fewer valid bids than this need a reason (M8c-Q9). */
    private function minBids(array $t): int
    {
        $s = $this->tenderSettings((int) $t['fk_branchID']);

        return $t['tender_kind'] === 'single' ? 1 : (int) ($t['tender_kind'] === 'limited' ? $s['tender_min_bids_limited'] : $s['tender_min_bids_open']);
    }

    /** Bids that count: received in time, not withdrawn, not disqualified (two covers: qualified). */
    private static function bidInRace(array $t, array $b): bool
    {
        return $b['receipt_status'] === 'valid' && $b['technical_result'] !== 'disqualified' && ($t['bid_system'] !== 'two' || $b['technical_result'] === 'qualified');
    }

    /** Stage summary: members (with names, declarations, signatures), signed count and whether it is final. */
    private function stageSummary(array $t): array
    {
        $members = $this->model->members((int) $t['id']);
        $names = $this->model->staffNames(array_map(static fn ($m) => (int) $m['staff_id'], $members));
        $out = [];
        foreach (self::stagesOf($t) as $stage) {
            $rows = array_values(array_filter($members, static fn ($m) => $m['stage'] === $stage));
            $out[$stage] = ['signed_at' => $t[$stage . '_signed_at'], 'members' => array_map(static fn ($m) => ['staff_id' => (int) $m['staff_id'],
                'name' => $names[(int) $m['staff_id']] ?? null, 'role' => $m['member_role'], 'declared_at' => $m['declared_at'],
                'has_interest' => $m['has_interest'] === null ? null : (bool) (int) $m['has_interest'], 'interest_note' => $m['interest_note'], 'signed_at' => $m['signed_at']], $rows),
                'signed' => count(array_filter($rows, static fn ($m) => $m['signed_at'] !== null)), 'total' => count($rows)];
        }

        return $out;
    }

    /** "2027-02-01 15:00" / "2027-02-01T15:00" / "2027-02-01 15:00:00" -> "Y-m-d H:i:s". */
    private function dateTime($value, string $field, array &$errors, bool $required, string $label): ?string
    {
        if ($value === null || $value === '') {
            if ($required) {
                $errors[$field] = $label . ' is required.';
            }

            return null;
        }
        $text = is_string($value) ? str_replace('T', ' ', trim($value)) : '';
        foreach (['!Y-m-d H:i:s', '!Y-m-d H:i'] as $format) {
            $d = DateTime::createFromFormat($format, $text);
            if ($d && $d->format(substr($format, 1)) === $text) {
                return $d->format('Y-m-d H:i:s');
            }
        }
        $errors[$field] = $label . ' must be a date and time (YYYY-MM-DD HH:MM).';

        return null;
    }

    private static function bool($value): int
    {
        return in_array($value, [true, 1, '1', 'true'], true) ? 1 : 0;
    }

    /** Percentage with up to 2 decimals in [0, $max] as hundredths, or null. */
    private static function pct($value, int $max): ?int
    {
        $p = self::paise(is_int($value) ? (string) $value : $value);

        return $p !== null && $p <= $max * 100 ? $p : null;
    }

    // ------------------------------------------------------------------ amounts

    /**
     * Amounts of a priced line (quantity milli, rate / discount paise, GST rate hundredths), the same arithmetic as M8a orders,
     * so an order made from an award has the awarded totals to the paisa.
     */
    private static function lineAmounts(int $qty, int $rate, int $discount, int $gstRate, string $gstType, bool $credit): array
    {
        $basic = self::mulDiv($rate, $qty, 1000);
        $taxable = $basic - $discount;
        $cgst = $gstType === 'intra' ? self::mulDiv($taxable, $gstRate, 20000) : 0;
        $igst = $gstType === 'inter' ? self::mulDiv($taxable, $gstRate, 10000) : 0;
        $total = $taxable + 2 * $cgst + $igst;

        return ['basic_amount' => $basic, 'discount_amount' => $discount, 'taxable_amount' => $taxable, 'cgst_amount' => $cgst, 'sgst_amount' => $cgst, 'igst_amount' => $igst,
            'line_total' => $total, 'cost_amount' => $credit ? $taxable : $total];
    }

    /**
     * Ranks of the tender (M8c-Q7): per line among bids in the race that priced it, and overall among those that priced every line.
     * Ties share the rank and are flagged at L1; an MSE bid within L1 + 15 % is flagged for purchase preference.
     */
    private function rankTender(array $t): void
    {
        $bids = $this->model->bids((int) $t['id']);
        $lines = $this->model->bidLines(array_map(static fn ($b) => (int) $b['id'], $bids));
        $lineCount = count($this->model->tenderLines((int) $t['id']));
        $perLine = [];
        $overall = [];
        foreach ($bids as $b) {
            $in = self::bidInRace($t, $b) && $b['financial_entered_at'] !== null;
            foreach ($lines[(int) $b['id']] as $l) {
                if ($in) {
                    $perLine[(int) $l['tender_line_id']][(int) $l['id']] = [self::dbPaise($l['cost_amount']), (int) $b['is_mse']];
                }
            }
            if ($in && count($lines[(int) $b['id']]) === $lineCount) {
                $overall[(int) $b['id']] = [self::dbPaise($b['cost_total']), (int) $b['is_mse']];
            }
        }
        $ranked = static function (array $costs): array {
            $out = [];
            $values = array_map(static fn ($c) => $c[0], $costs);
            $l1 = $values === [] ? 0 : min($values);
            foreach ($costs as $id => [$cost, $mse]) {
                $rank = 1 + count(array_filter($values, static fn ($v) => $v < $cost));
                $ties = count(array_filter($values, static fn ($v) => $v === $cost));
                $out[$id] = ['rank' => $rank, 'tie' => $rank === 1 && $ties > 1 ? 1 : 0, 'mse' => $rank > 1 && $mse === 1 && $cost * 100 <= $l1 * 115 ? 1 : 0];
            }

            return $out;
        };
        foreach ($bids as $b) {
            foreach ($lines[(int) $b['id']] as $l) {
                $r = null;
                if (isset($perLine[(int) $l['tender_line_id']][(int) $l['id']])) {
                    $r = $ranked($perLine[(int) $l['tender_line_id']])[(int) $l['id']];
                }
                $this->model->updateBidLine((int) $l['id'], ['line_rank' => $r['rank'] ?? null, 'tie_flag' => $r['tie'] ?? 0, 'mse_flag' => $r['mse'] ?? 0]);
            }
        }
        $ranks = $ranked($overall);
        foreach ($bids as $b) {
            $r = $ranks[(int) $b['id']] ?? null;
            $this->model->updateBid((int) $b['id'], ['overall_rank' => $r['rank'] ?? null, 'tie_flag' => $r['tie'] ?? 0, 'mse_flag' => $r['mse'] ?? 0]);
        }
    }

    // ------------------------------------------------------------- securities

    /** EMD position of a bid at opening (M8c-Q5): not_required, exempt, paid, short or missing. */
    private function emdFlag(array $t, array $securities): string
    {
        $emd = self::dbPaise($t['emd_amount']);
        if ($t['tender_kind'] === 'gem' || $emd === 0) {
            return 'not_required';
        }
        $live = array_filter($securities, static fn ($s) => $s['security_kind'] === 'emd' && in_array($s['status'], ['recorded', 'held', 'exempt'], true));
        if (array_filter($live, static fn ($s) => $s['status'] === 'exempt') !== []) {
            return 'exempt';
        }
        if ($live === []) {
            return 'missing';
        }

        return array_sum(array_map(static fn ($s) => self::dbPaise($s['amount']), $live)) >= $emd ? 'paid' : 'short';
    }

    /**
     * Returns, forfeits or invokes one security (M8c-Q5). Money (online / DD) is posted through the M5 adapter:
     * returned = Dr deposit, Cr bank; forfeited = Dr deposit, Cr emd_forfeited. Bank guarantees and FDRs are only marked.
     * A security never received (recorded) is cancelled instead of returned. Run inside a transaction, after locking the row.
     */
    private function settleSecurity(array $actor, array $s, string $to, string $date, ?string $bankRole, ?string $reason): void
    {
        $id = (int) $s['id'];
        if ($s['status'] === 'recorded') {
            $this->model->updateSecurity($id, ['status' => 'cancelled', 'settle_reason' => $reason, 'settled_by' => $actor['id']]);

            return;
        }
        if ($s['status'] !== 'held') {
            throw UniversityException::conflict('This security is ' . $s['status'] . '.', 'INVALID_STATUS');
        }
        $money = in_array($s['instrument'], ['online', 'dd'], true);
        $row = ['status' => $to, 'settled_on' => $date, 'settle_reason' => $reason, 'settled_by' => $actor['id']];
        if ($money) {
            $deposit = $s['security_kind'] === 'emd' ? 'emd_deposit' : 'security_deposit';
            $what = ($s['security_kind'] === 'emd' ? 'EMD' : 'Performance security') . ' of ' . $s['vendor_name'] . ', tender ' . $s['tender_no'];
            if ($to === 'returned') {
                if ($bankRole === null) {
                    throw UniversityException::validation(['bank_role' => 'Choose the bank account the money is refunded from.']);
                }
                $lines = [['role' => $deposit, 'entry_type' => 'Dr', 'amount' => $s['amount']], ['role' => $bankRole, 'entry_type' => 'Cr', 'amount' => $s['amount']]];
                $type = 'Payment';
                $row['settle_bank_role'] = $bankRole;
            } else {
                $lines = [['role' => $deposit, 'entry_type' => 'Dr', 'amount' => $s['amount']], ['role' => 'emd_forfeited', 'entry_type' => 'Cr', 'amount' => $s['amount']]];
                $type = 'Journal';
            }
            $posting = $this->securityAdapter()->post($actor, ['source_module' => 'proc_tender_security', 'document_id' => $id, 'event' => $to, 'date' => $date, 'voucher_type' => $type,
                'narration' => $what . ' ' . $to . ($reason ? ': ' . $reason : ''), 'lines' => $lines]);
            $row['settle_posting_id'] = $posting['posting_id'];
        }
        $this->model->updateSecurity($id, $row);
    }

    /** Returns every EMD and performance security of a tender still held or recorded (cancel / retender, M8c-Q9). */
    private function returnAllSecurities(array $actor, array $t, ?string $bankRole, string $date, string $reason): int
    {
        $count = 0;
        foreach ($this->model->securities((int) $t['fk_branchID'], ['tender_id' => (int) $t['id'], 'statuses' => ['recorded', 'held']]) as $s) {
            $this->model->security((int) $t['fk_branchID'], (int) $s['id'], true);
            $this->settleSecurity($actor, $s, 'returned', $date, $bankRole, $reason);
            $count++;
        }

        return $count;
    }

    /** Refund account given for a cancel / retender: required only when money is held. */
    private function refundRole(int $branchId, array $t, $value, string $date): ?string
    {
        $money = array_filter($this->model->securities($branchId, ['tender_id' => (int) $t['id'], 'statuses' => ['held']]), static fn ($s) => in_array($s['instrument'], ['online', 'dd'], true));
        if ($money === []) {
            return null;
        }
        $role = is_string($value) ? trim($value) : '';
        if (!in_array($role, array_column($this->model->bankRoles($branchId, 'proc_tender_security', 'returned', $date), 'line_role'), true)) {
            throw UniversityException::validation(['bank_role' => 'EMD money is held for this tender: choose the refund account (bank_... posting rule of proc_tender_security / returned in force on ' . $date . ').']);
        }

        return $role;
    }

    private function securityAdapter(): UniversityPostingAdapter
    {
        if ($this->poster === null) {
            throw new RuntimeException('Posting to the books is not configured.');
        }

        return new UniversityPostingAdapter($this->model, $this->poster, $this->audit, $this->today, $this->now);
    }

    // ------------------------------------------------------------------ files

    private function presentFile(array $f): array
    {
        return ['id' => (int) $f['id'], 'kind' => $f['kind'], 'bid_id' => $f['bid_id'] === null ? null : (int) $f['bid_id'],
            'corrigendum_id' => $f['corrigendum_id'] === null ? null : (int) $f['corrigendum_id'], 'original_name' => $f['original_name'], 'mime_type' => $f['mime_type'],
            'size_bytes' => (int) $f['size_bytes'], 'uploaded_by' => (int) $f['uploaded_by'], 'uploaded_at' => $f['uploaded_at']];
    }

    private static function esc($v): string
    {
        return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    }

    private function pdfPage(int $branchId, string $title, string $body): string
    {
        $branch = $this->model->branchRow($branchId) ?? [];

        return '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:10.5px;color:#111}h1{font-size:15px;text-align:center;margin:5px 0}'
            . 'h2{font-size:12px;margin:12px 0 4px}table{width:100%;border-collapse:collapse}td,th{border:1px solid #999;padding:3px 4px;vertical-align:top}th{background:#eee}.r{text-align:right}'
            . '.n td{border:none;padding:2px}.flag{color:#a00}</style></head><body><h1>' . self::esc($branch['branch_name'] ?? '') . '</h1><div style="text-align:center">'
            . self::esc($branch['location_name'] ?? '') . '</div><h1>' . $title . '</h1>' . $body . '</body></html>';
    }
}
