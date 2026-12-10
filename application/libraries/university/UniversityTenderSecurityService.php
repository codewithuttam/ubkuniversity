<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityTenderSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';

/**
 * EMD (bid security) and performance security of university tenders
 * (module M8c; design docs/university/E5_M8c_Tender_Design.html, M8c-Q5).
 *
 * EMD per bid: online transfer, demand draft, bank guarantee or FDR, or an
 * exemption as GFR 2017 rule 170 allows: an MSE vendor with Udyam valid on
 * the closing date (checked from M7), a startup, or a bid-securing
 * declaration when the tender accepts one. GeM tenders keep no EMD (GeM
 * holds it).
 *
 * Money (online, DD) is posted through the M5 adapter, exactly once per event,
 * source proc_tender_security: received = Dr bank, Cr emd_deposit (or
 * security_deposit for a performance security); returned = Dr deposit, Cr
 * bank; forfeited = Dr deposit, Cr emd_forfeited. Bank guarantees and FDRs are
 * tracked only (held, returned, invoked) and listed when expiring.
 *
 * EMD is returned when the bid is out of the race (late, withdrawn,
 * disqualified), to unsuccessful bidders once the award is approved, and to
 * the successful bidder once its performance security is held. Cancel and
 * retender return all (UniversityTenderService).
 *
 * Access: the purchase and finance offices.
 */
class UniversityTenderSecurityService
{
    use UniversityTenderSupport;

    public const INSTRUMENTS = ['online', 'dd', 'bg', 'fdr', 'exempt'];
    private const EXPIRY_DAYS = 30;

    private string $auditModule = 'UniversityTender';
    private $model;
    private ?UniversityScopeService $scopes;
    private UniversityBudgetControl $control;
    /** @var callable|null */
    private $poster;
    private ?string $fileRoot = null;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $poster, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->poster = $poster;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->control = new UniversityBudgetControl($model, null, $audit, $this->today, $this->now, $scopes);
    }

    /** Filters: tender_id, bid_id, security_kind, status. */
    public function securities(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertOffice($actor);
        $where = [];
        foreach (['tender_id', 'bid_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }
        if (in_array($filters['security_kind'] ?? null, ['emd', 'performance'], true)) {
            $where['security_kind'] = $filters['security_kind'];
        }
        if (is_string($filters['status'] ?? null) && $filters['status'] !== '') {
            $where['statuses'] = [$filters['status']];
        }

        return array_map(fn ($s) => $this->present($s), $this->model->securities($actor['branch_id'], $where));
    }

    public function security(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertOffice($actor);

        return $this->present($this->requireSecurity($actor['branch_id'], $id));
    }

    /** Receiving (event received) and refund (event returned) bank accounts: bank_... posting rules of proc_tender_security in force on the date. */
    public function bankAccounts(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertOffice($actor);
        $errors = [];
        $date = $this->date($filters['date'] ?? null, 'date', $errors, false, 'Date') ?? ($this->today)();
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $map = static fn ($rows) => array_map(static fn ($r) => ['bank_role' => $r['line_role'], 'ledger_id' => (int) $r['ledger_id'], 'ledger_name' => $r['ledger_name'], 'ledger_code' => $r['ledger_code'],
            'active' => $r['ledger_status'] === 'active'], $rows);

        return ['receiving' => $map($this->model->bankRoles($actor['branch_id'], 'proc_tender_security', 'received', $date)),
            'refund' => $map($this->model->bankRoles($actor['branch_id'], 'proc_tender_security', 'returned', $date))];
    }

    /**
     * {tender_id, bid_id, security_kind: emd|performance, award_id? (performance), instrument, instrument_no?, bank_name?, amount?, issued_on?, valid_till?,
     *  exemption? (mse|startup|declaration), exemption_note?} recorded; money is posted when received (receive).
     */
    public function createSecurity(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertOffice($actor);
        $branch = $actor['branch_id'];
        $id = $this->model->transaction(function () use ($actor, $branch, $input) {
            $t = $this->requireTender($branch, (int) (self::id($input['tender_id'] ?? null) ?? 0), true);
            if ($t['tender_kind'] === 'gem') {
                throw UniversityException::conflict('GeM holds the EMD and security of a GeM bid; nothing is kept here.', 'NOT_FOR_GEM');
            }
            $bidId = self::id($input['bid_id'] ?? null);
            $b = $bidId === null ? null : $this->model->bid((int) $t['id'], $bidId, true);
            if ($b === null) {
                throw UniversityException::validation(['bid_id' => 'Choose a bid of this tender.']);
            }
            $kind = $input['security_kind'] ?? 'emd';
            if (!in_array($kind, ['emd', 'performance'], true)) {
                throw UniversityException::validation(['security_kind' => 'Kind: emd or performance.']);
            }
            $row = $this->fields($t, $b, $kind, $input);
            if ($kind === 'emd') {
                if (in_array($t['status'], array_merge(self::$CLOSED_TENDER, ['awarded', 'completed', 'recommended', 'award_pending']), true)) {
                    throw UniversityException::conflict('EMD is recorded with the bid, before the recommendation (tender ' . $t['status'] . ').', 'INVALID_STATUS');
                }
                if ($this->model->securities($branch, ['bid_id' => $bidId, 'security_kind' => 'emd', 'statuses' => ['recorded', 'held', 'exempt']]) !== []) {
                    throw UniversityException::conflict('This bid already has an EMD on record; cancel it first to record another.', 'DUPLICATE_SECURITY');
                }
            } else {
                $awardId = self::id($input['award_id'] ?? null);
                $a = $awardId === null ? null : $this->model->award((int) $t['id'], $awardId);
                if ($a === null || $a['status'] !== 'approved' || (int) $a['bid_id'] !== $bidId) {
                    throw UniversityException::validation(['award_id' => 'A performance security is for an approved award of this bid.']);
                }
                $row['award_id'] = $awardId;
            }

            return $this->model->insertSecurity($row + ['fk_branchID' => $branch, 'tender_id' => (int) $t['id'], 'bid_id' => $bidId, 'security_kind' => $kind, 'created_by' => $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], $input, 'Tender security recorded');

        return $this->security($actor, $id);
    }

    /** {received_on?, bank_role (money)} The security is held: money is posted (Dr bank, Cr deposit), a guarantee / FDR is marked held. */
    public function receive(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertOffice($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $date = $this->date($input['received_on'] ?? null, 'received_on', $errors, false, 'Received on') ?? ($this->today)();
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $input, $date) {
            $s = $this->requireSecurity($branch, $id, true);
            if ($s['status'] !== 'recorded') {
                throw UniversityException::conflict('This security is ' . $s['status'] . '.', 'INVALID_STATUS');
            }
            $row = ['status' => 'held', 'received_on' => $date];
            if (in_array($s['instrument'], ['online', 'dd'], true)) {
                $role = is_string($input['bank_role'] ?? null) ? trim($input['bank_role']) : '';
                if (!in_array($role, array_column($this->model->bankRoles($branch, 'proc_tender_security', 'received', $date), 'line_role'), true)) {
                    throw UniversityException::validation(['bank_role' => 'Choose the receiving bank account (bank_... posting rule of proc_tender_security / received in force on ' . $date . ').']);
                }
                $deposit = $s['security_kind'] === 'emd' ? 'emd_deposit' : 'security_deposit';
                $posting = $this->securityAdapter()->post($actor, ['source_module' => 'proc_tender_security', 'document_id' => $id, 'event' => 'received', 'date' => $date, 'voucher_type' => 'Receipt',
                    'narration' => ($s['security_kind'] === 'emd' ? 'EMD' : 'Performance security') . ' from ' . $s['vendor_name'] . ', tender ' . $s['tender_no'] . ' (' . strtoupper($s['instrument']) . ' ' . $s['instrument_no'] . ')',
                    'lines' => [['role' => $role, 'entry_type' => 'Dr', 'amount' => $s['amount']], ['role' => $deposit, 'entry_type' => 'Cr', 'amount' => $s['amount']]]]);
                $row += ['received_bank_role' => $role, 'receipt_posting_id' => $posting['posting_id']];
            }
            $this->model->updateSecurity($id, $row);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'recorded'], ['status' => 'held', 'received_on' => $date], 'Tender security received');

        return $this->security($actor, $id);
    }

    /** {date?, bank_role? (money), reason?} Returns a held security when the rules allow (see the class comment); a recorded one is cancelled. */
    public function returnSecurity(array $actor, int $id, array $input): array
    {
        return $this->settle($actor, $id, 'returned', $input);
    }

    /** {date?, reason} Money EMD / security kept by the university (bidder withdrew during validity or refused the award): Dr deposit, Cr emd_forfeited. */
    public function forfeit(array $actor, int $id, array $input): array
    {
        return $this->settle($actor, $id, 'forfeited', $input);
    }

    /** {date?, reason} A bank guarantee or FDR invoked (tracked only; the encashment is entered in the books as a receipt). */
    public function invoke(array $actor, int $id, array $input): array
    {
        return $this->settle($actor, $id, 'invoked', $input);
    }

    // ----------------------------------------------------------------- reports

    /** {days?} Bank guarantees and FDRs held that expire within the days (default 30), or already expired. */
    public function expiring(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertOffice($actor);
        $days = ctype_digit((string) ($filters['days'] ?? '')) ? min(365, (int) $filters['days']) : self::EXPIRY_DAYS;
        $today = ($this->today)();
        $till = (new DateTimeImmutable($today))->modify('+' . $days . ' days')->format('Y-m-d');

        return array_map(fn ($s) => $this->present($s) + ['days_left' => (int) (new DateTimeImmutable($today))->diff(new DateTimeImmutable($s['valid_till']))->format('%r%a')],
            $this->model->securities($actor['branch_id'], ['statuses' => ['held'], 'instruments' => ['bg', 'fdr'], 'valid_till_to' => $till]));
    }

    /** EMD and performance security held, with totals per instrument and the money held in the books. */
    public function held(array $actor): array
    {
        $this->assertReady($actor);
        $this->assertOffice($actor);
        $rows = $this->model->securities($actor['branch_id'], ['statuses' => ['held']]);
        $totals = [];
        foreach ($rows as $s) {
            $key = $s['security_kind'] . ':' . $s['instrument'];
            $totals[$key] = ($totals[$key] ?? 0) + self::dbPaise($s['amount']);
        }
        $money = array_sum(array_map(static fn ($s) => in_array($s['instrument'], ['online', 'dd'], true) ? self::dbPaise($s['amount']) : 0, $rows));

        return ['securities' => array_map(fn ($s) => $this->present($s), $rows), 'totals' => array_map(static fn ($v) => self::rupees($v), $totals), 'money_held' => self::rupees($money)];
    }

    // ----------------------------------------------------------------- private

    private function assertOffice(array $actor): void
    {
        if (!$this->isPurchase($actor) && !$this->isFinance($actor)) {
            throw new UniversityException(403, 'Tender securities are for the purchase and finance offices.', 'FORBIDDEN');
        }
    }

    private function requireSecurity(int $branchId, int $id, bool $forUpdate = false): array
    {
        $s = $this->model->security($branchId, $id, $forUpdate);
        if ($s === null) {
            throw UniversityException::notFound('Security not found.');
        }

        return $s;
    }

    private function fields(array $t, array $b, string $kind, array $input): array
    {
        $errors = [];
        $instrument = $input['instrument'] ?? null;
        if (!in_array($instrument, self::INSTRUMENTS, true) || ($kind === 'performance' && $instrument === 'exempt')) {
            throw UniversityException::validation(['instrument' => 'Instrument: online, dd, bg, fdr' . ($kind === 'emd' ? ' or exempt' : '') . '.']);
        }
        if ($instrument === 'exempt') {
            $exemption = $input['exemption'] ?? null;
            $note = $this->text($input['exemption_note'] ?? null, 500, 'exemption_note', $errors, $exemption === 'startup', 'Exemption note (e.g. DPIIT recognition number)');
            if (!in_array($exemption, ['mse', 'startup', 'declaration'], true)) {
                $errors['exemption'] = 'Exemption: mse, startup or declaration.';
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $closing = substr($t['closing_at'], 0, 10);
            if ($exemption === 'mse') {
                $p = $this->model->vendorProfile((int) $b['vendor_id']);
                if ($p === null || !in_array($p['msme_category'], ['micro', 'small'], true) || $p['udyam_number'] === null || ($p['msme_valid_till'] !== null && $p['msme_valid_till'] < $closing)) {
                    throw UniversityException::conflict($b['vendor_name'] . ' is not a micro or small enterprise with Udyam valid on the closing date ' . $closing . ' (vendor master).', 'NOT_MSE');
                }
                $note = $note ?? ('Udyam ' . $p['udyam_number'] . ($p['msme_valid_till'] ? ' valid till ' . $p['msme_valid_till'] : ''));
            }
            if ($exemption === 'declaration' && (int) $t['bid_declaration_allowed'] !== 1) {
                throw UniversityException::conflict('This tender does not accept a bid-securing declaration instead of EMD.', 'DECLARATION_NOT_ALLOWED');
            }

            return ['instrument' => 'exempt', 'amount' => '0.00', 'exemption' => $exemption, 'exemption_note' => $note, 'status' => 'exempt'];
        }
        $amount = $this->amountIn($input['amount'] ?? null, 'amount', $errors, false, 'Amount');
        $row = ['instrument' => $instrument, 'amount' => $amount === null ? null : self::rupees($amount),
            'instrument_no' => $this->text($input['instrument_no'] ?? null, 60, 'instrument_no', $errors, true, $instrument === 'online' ? 'UTR / transaction number' : 'Instrument number'),
            'bank_name' => $this->text($input['bank_name'] ?? null, 150, 'bank_name', $errors, in_array($instrument, ['dd', 'bg', 'fdr'], true), 'Bank'),
            'issued_on' => $this->date($input['issued_on'] ?? null, 'issued_on', $errors, false, 'Issued on'),
            'valid_till' => $this->date($input['valid_till'] ?? null, 'valid_till', $errors, in_array($instrument, ['bg', 'fdr'], true), 'Valid till'), 'status' => 'recorded'];
        if ($row['valid_till'] !== null && $row['issued_on'] !== null && $row['valid_till'] < $row['issued_on']) {
            $errors['valid_till'] = 'Valid till must be after the issue date.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    private function settle(array $actor, int $id, string $to, array $input): array
    {
        $this->assertReady($actor);
        $this->assertOffice($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $date = $this->date($input['date'] ?? null, 'date', $errors, false, 'Date') ?? ($this->today)();
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, $to !== 'returned', 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $to, $input, $date, $reason) {
            $s = $this->requireSecurity($branch, $id, true);
            $money = in_array($s['instrument'], ['online', 'dd'], true);
            if ($to === 'forfeited' && !$money) {
                throw UniversityException::conflict('A bank guarantee or FDR is invoked, not forfeited.', 'INVALID_STATUS');
            }
            if ($to === 'invoked' && !in_array($s['instrument'], ['bg', 'fdr'], true)) {
                throw UniversityException::conflict('Only a bank guarantee or FDR is invoked; money is forfeited.', 'INVALID_STATUS');
            }
            if ($s['status'] === 'held' && $to === 'returned' && ($why = $this->tooEarly($branch, $s)) !== null) {
                throw UniversityException::conflict($why, 'TOO_EARLY');
            }
            $role = null;
            if ($to === 'returned' && $money && $s['status'] === 'held') {
                $role = is_string($input['bank_role'] ?? null) ? trim($input['bank_role']) : '';
                if (!in_array($role, array_column($this->model->bankRoles($branch, 'proc_tender_security', 'returned', $date), 'line_role'), true)) {
                    throw UniversityException::validation(['bank_role' => 'Choose the refund bank account (bank_... posting rule of proc_tender_security / returned in force on ' . $date . ').']);
                }
            }
            $this->settleSecurity($actor, $s, $to, $date, $role, $reason);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => $to, 'date' => $date, 'reason' => $reason], 'Tender security ' . $to);

        return $this->security($actor, $id);
    }

    /** Why a held security cannot be returned yet (M8c-Q5), or null. */
    private function tooEarly(int $branchId, array $s): ?string
    {
        if ($s['security_kind'] === 'performance' || in_array($s['tender_status'], self::$CLOSED_TENDER, true)) {
            return null;
        }
        $t = $this->model->tender($branchId, (int) $s['tender_id']);
        if ($s['receipt_status'] !== 'valid' || $s['technical_result'] === 'disqualified') {
            return null;
        }
        if (!in_array($t['status'], ['awarded', 'completed'], true)) {
            return 'The EMD of a bid still in the race is returned after the award is approved.';
        }
        foreach ($this->model->awards((int) $t['id'], ['approved']) as $a) {
            if ((int) $a['bid_id'] !== (int) $s['bid_id'] || self::dbPaise($a['performance_security_amount']) === 0) {
                continue;
            }
            $held = array_sum(array_map(static fn ($p) => self::dbPaise($p['amount']), $this->model->securities($branchId, ['award_id' => (int) $a['id'], 'statuses' => ['held']])));
            if ($held < self::dbPaise($a['performance_security_amount'])) {
                return 'The successful bidder\'s EMD is returned after the performance security of ' . $a['performance_security_amount'] . ' is received.';
            }
        }

        return null;
    }

    private function present(array $s): array
    {
        return ['id' => (int) $s['id'], 'tender_id' => (int) $s['tender_id'], 'tender_no' => $s['tender_no'], 'bid_id' => (int) $s['bid_id'], 'vendor_id' => (int) $s['vendor_id'],
            'vendor_name' => $s['vendor_name'], 'award_id' => $s['award_id'] === null ? null : (int) $s['award_id'], 'security_kind' => $s['security_kind'], 'instrument' => $s['instrument'],
            'instrument_no' => $s['instrument_no'], 'bank_name' => $s['bank_name'], 'amount' => $s['amount'], 'issued_on' => $s['issued_on'], 'valid_till' => $s['valid_till'],
            'exemption' => $s['exemption'], 'exemption_note' => $s['exemption_note'], 'status' => $s['status'], 'received_on' => $s['received_on'], 'received_bank_role' => $s['received_bank_role'],
            'receipt_posting_id' => $s['receipt_posting_id'] === null ? null : (int) $s['receipt_posting_id'], 'settled_on' => $s['settled_on'], 'settle_bank_role' => $s['settle_bank_role'],
            'settle_reason' => $s['settle_reason'], 'settle_posting_id' => $s['settle_posting_id'] === null ? null : (int) $s['settle_posting_id']];
    }
}
