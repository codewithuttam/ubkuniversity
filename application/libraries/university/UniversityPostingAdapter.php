<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFinanceSupport.php';

/**
 * The one door from university modules to the books (M5-Q6). A document
 * event (e.g. proc_invoice 57 approved) becomes one voucher through the
 * existing AccountingService::createVoucher (passed in as $poster), with the
 * ledgers of the posting rules (uni_fin_posting_rules) and a tag row per line.
 *
 * - Exactly once: source module + document + event is claimed in
 *   uni_fin_postings (unique key) in the same transaction as the voucher, so a
 *   retry returns the voucher made before and a failure leaves nothing behind.
 * - Exact: amounts are integer paise; debit must equal credit to the paisa.
 * - Closed periods (M5-Q7) and restricted funds (M5-Q8) are refused.
 * - Corrections are reversing vouchers (reverse()); university vouchers are
 *   never edited or deleted (the manual voucher screen refuses them, and the
 *   foreign key from uni_fin_postings blocks any delete).
 *
 * Callers run inside their own transaction or none; nesting is fine.
 */
final class UniversityPostingAdapter
{
    use UniversityFinanceSupport;

    public const VOUCHER_TYPES = ['Journal', 'Payment', 'Receipt', 'Contra'];
    private const NAME = '/^[a-z][a-z0-9_]{1,39}$/';
    private const MAX_LINES = 200;

    private $model;
    /** @var callable(array): int */
    private $poster;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, callable $poster, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->poster = $poster;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    /**
     * @param array{source_module:string, document_id:int, event:string, date:string, voucher_type?:string, narration?:string, payment_mode_id?:?int, tag_date?:string,
     *              lines: list<array{role:string, entry_type:string, amount:string|int, tags?:array, narration?:string}>} $doc
     * tag_date (optional, YYYY-MM-DD): the date the line tags are checked on instead of the voucher date (M13: a refund after a project's end still names it).
     * @return array{posting_id:int, voucher_id:int, amount:string, already_posted:bool}
     */
    public function post(array $actor, array $doc): array
    {
        $this->assertReady($actor);
        $errors = [];
        [$module, $documentId, $event, $date] = $this->key($doc, $errors);
        $type = $doc['voucher_type'] ?? 'Journal';
        if (!in_array($type, self::VOUCHER_TYPES, true)) {
            $errors['voucher_type'] = 'Voucher type must be one of ' . implode(', ', self::VOUCHER_TYPES) . '.';
        }
        $lines = [];
        $debit = 0;
        $credit = 0;
        $input = is_array($doc['lines'] ?? null) ? array_values($doc['lines']) : [];
        if (count($input) < 2 || count($input) > self::MAX_LINES) {
            $errors['lines'] = 'A posting needs 2 to ' . self::MAX_LINES . ' lines.';
        }
        foreach ($input as $i => $line) {
            $role = is_array($line) && is_string($line['role'] ?? null) ? $line['role'] : '';
            $side = is_array($line) ? ($line['entry_type'] ?? null) : null;
            $amount = is_array($line) ? self::paise($line['amount'] ?? null) : null;
            if (!preg_match(self::NAME, $role)) {
                $errors["lines.$i.role"] = 'Line role: lower-case letters, digits and _.';
            }
            if (!in_array($side, ['Dr', 'Cr'], true)) {
                $errors["lines.$i.entry_type"] = 'Entry type must be Dr or Cr.';
            }
            if ($amount === null || $amount <= 0) {
                $errors["lines.$i.amount"] = 'Amount must be more than 0, with up to 2 decimals.';
                $amount = 0;
            }
            if ($side === 'Dr') {
                $debit += $amount;
            } else {
                $credit += $amount;
            }
            $lines[] = ['role' => $role, 'entry_type' => $side, 'amount' => $amount, 'tags' => is_array($line['tags'] ?? null) ? $line['tags'] : [],
                'narration' => is_array($line) && is_scalar($line['narration'] ?? null) ? mb_substr(trim((string) $line['narration']), 0, 255) : ''];
        }
        if ($errors === [] && $debit !== $credit) {
            $errors['lines'] = 'Debit (' . self::rupees($debit) . ') and credit (' . self::rupees($credit) . ') must be equal.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $this->model->transaction(function () use ($actor, $module, $documentId, $event, $date, $type, $lines, $debit, $doc) {
            $existing = $this->claim($actor, $module, $documentId, $event);
            if ($existing !== null) {
                return $existing;
            }
            $this->assertOpen($actor['branch_id'], $date);
            $ledgers = [];
            $problems = [];
            foreach ($lines as $i => &$line) {
                $rule = $this->model->ruleFor($actor['branch_id'], $module, $event, $line['role'], $date);
                if ($rule === null) {
                    $problems[] = 'No posting rule for ' . $module . ' / ' . $event . ' / ' . $line['role'] . ' on ' . $date . '.';
                    continue;
                }
                $line['ledger_id'] = (int) $rule['ledger_id'];
                $ledgers[] = $line['ledger_id'];
                $tagInput = [];
                foreach (UniversityFinanceModel::TAG_COLUMNS as $column) {
                    $tagInput[$column] = $line['tags'][$column] ?? $rule[$column];
                }
                $tagInput['campus_id'] = $line['tags']['campus_id'] ?? null;
                $tagDate = is_string($doc['tag_date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $doc['tag_date']) ? $doc['tag_date'] : $date;
                [$tags, $tagProblems] = $this->resolveTags($actor['branch_id'], $tagInput, $line['ledger_id'], $tagDate);
                if ($tagProblems !== []) {
                    $this->throwTagProblems($tagProblems, "lines.$i.tags");
                }
                $line['resolved'] = $tags;
            }
            unset($line);
            if ($problems !== []) {
                throw UniversityException::conflict(implode(' ', $problems) . ' Ask the finance office to add it.', 'RULE_MISSING');
            }
            $known = $this->model->ledgers(array_values(array_unique($ledgers)));
            foreach ($ledgers as $ledgerId) {
                if (!isset($known[$ledgerId]) || $known[$ledgerId]['status'] !== 'active') {
                    throw UniversityException::conflict('The ledger of a posting rule (id ' . $ledgerId . ') is missing or inactive.', 'LEDGER_INACTIVE');
                }
            }

            $narration = is_scalar($doc['narration'] ?? null) ? mb_substr(trim((string) $doc['narration']), 0, 1000) : '';
            $paymentMode = isset($doc['payment_mode_id']) && (int) $doc['payment_mode_id'] > 0 ? (int) $doc['payment_mode_id'] : null;

            return $this->write($actor, $module, $documentId, $event, $date, $type, $narration !== '' ? $narration : $module . ' ' . $documentId . ' ' . $event, $paymentMode, $lines, $debit, null);
        });
    }

    /**
     * Reverses the voucher of an earlier posting (same ledgers and tags, Dr and Cr swapped), as event $event of the same document.
     *
     * @return array{posting_id:int, voucher_id:int, amount:string, already_posted:bool}
     */
    public function reverse(array $actor, string $module, int $documentId, string $originalEvent, string $event, string $date, string $narration = ''): array
    {
        $this->assertReady($actor);
        $errors = [];
        [$module, $documentId, $event, $date] = $this->key(['source_module' => $module, 'document_id' => $documentId, 'event' => $event, 'date' => $date], $errors);
        if (!preg_match(self::NAME, $originalEvent) || $originalEvent === $event) {
            $errors['original_event'] = 'Name the event being reversed (different from the reversal event).';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $this->model->transaction(function () use ($actor, $module, $documentId, $originalEvent, $event, $date, $narration) {
            $original = $this->model->postingByEvent($actor['branch_id'], $module, $documentId, $originalEvent, true);
            if ($original === null || $original['voucher_id'] === null) {
                throw UniversityException::notFound('Nothing was posted for ' . $module . ' ' . $documentId . ' ' . $originalEvent . '.');
            }
            if ($original['reversal_of_id'] !== null) {
                throw UniversityException::conflict('A reversal cannot itself be reversed; post the document again instead.', 'IS_REVERSAL');
            }
            $existing = $this->claim($actor, $module, $documentId, $event);
            if ($existing !== null) {
                return $existing;
            }
            $other = $this->model->reversalOf((int) $original['id']);
            if ($other !== null) {
                throw UniversityException::conflict('This posting was already reversed (' . $other['event'] . ').', 'ALREADY_REVERSED');
            }
            $this->assertOpen($actor['branch_id'], $date);
            $lines = [];
            $total = 0;
            foreach ($this->model->entries($actor['branch_id'], ['voucher_id' => (int) $original['voucher_id']], 0) as $entry) {
                $amount = self::dbPaise($entry['amount']);
                $lines[] = ['ledger_id' => (int) $entry['ledger_id'], 'entry_type' => $entry['entry_type'] === 'Dr' ? 'Cr' : 'Dr', 'amount' => $amount, 'narration' => (string) $entry['line_narration'],
                    'resolved' => $entry['tag_source'] === null ? null : ['campus_id' => $entry['campus_id'], 'org_unit_id' => $entry['org_unit_id'], 'cost_centre_id' => $entry['cost_centre_id'],
                        'fund_id' => $entry['fund_id'], 'budget_head_id' => $entry['budget_head_id'], 'project_id' => $entry['project_id']]];
                $total += $entry['entry_type'] === 'Dr' ? $amount : 0;
            }
            $text = trim($narration) !== '' ? mb_substr(trim($narration), 0, 1000) : 'Reversal of ' . $module . ' ' . $documentId . ' ' . $originalEvent;

            return $this->write($actor, $module, $documentId, $event, $date, 'Journal', $text, null, $lines, $total, (int) $original['id']);
        });
    }

    /** @return array{0:string, 1:int, 2:string, 3:string} */
    private function key(array $doc, array &$errors): array
    {
        $module = is_string($doc['source_module'] ?? null) ? $doc['source_module'] : '';
        $event = is_string($doc['event'] ?? null) ? $doc['event'] : '';
        $documentId = $doc['document_id'] ?? null;
        $documentId = is_int($documentId) ? $documentId : (is_string($documentId) && ctype_digit($documentId) ? (int) $documentId : 0);
        if (!preg_match(self::NAME, $module)) {
            $errors['source_module'] = 'Source module: lower-case letters, digits and _.';
        }
        if (!preg_match(self::NAME, $event)) {
            $errors['event'] = 'Event: lower-case letters, digits and _.';
        }
        if ($documentId <= 0) {
            $errors['document_id'] = 'Document id is required.';
        }
        $date = $this->date($doc['date'] ?? null, 'date', $errors, true, 'Posting date');

        return [$module, $documentId, $event, (string) $date];
    }

    /** null when claimed now; the earlier result when this event was posted before. */
    private function claim(array $actor, string $module, int $documentId, string $event): ?array
    {
        if ($this->model->claimPosting(['fk_branchID' => $actor['branch_id'], 'source_module' => $module, 'document_id' => $documentId, 'event' => $event,
            'posted_by' => $actor['id'], 'posted_at' => ($this->now)()])) {
            return null;
        }
        $row = $this->model->postingByEvent($actor['branch_id'], $module, $documentId, $event);
        if ($row === null || $row['voucher_id'] === null) {
            throw new RuntimeException('Posting ' . $module . ' ' . $documentId . ' ' . $event . ' is claimed but has no voucher.');
        }

        return ['posting_id' => (int) $row['id'], 'voucher_id' => (int) $row['voucher_id'], 'amount' => (string) $row['amount'], 'already_posted' => true];
    }

    private function assertOpen(int $branchId, string $date): void
    {
        $period = $this->model->periodCovering($branchId, $date);
        if ($period === null) {
            throw UniversityException::conflict('No university financial year covers ' . $date . '. The finance office must create it first.', 'NO_FIN_YEAR');
        }
        if ($period['status'] === 'closed') {
            throw UniversityException::conflict('The month of ' . $date . ' is closed. Post in an open month or ask the finance office to reopen it.', 'PERIOD_CLOSED');
        }
    }

    private function write(array $actor, string $module, int $documentId, string $event, string $date, string $type, string $narration, ?int $paymentMode, array $lines, int $total, ?int $reversalOf): array
    {
        $fiscalYear = $this->model->academyYearIdFor($date);
        if ($fiscalYear === null) {
            throw UniversityException::conflict('No academic year exists for the voucher (account_vouchers needs one). Add an academic year first.', 'NO_ACADEMIC_YEAR');
        }
        $voucherId = (int) ($this->poster)([
            'voucher_type' => $type, 'transaction_date' => $date, 'fiscal_year_id' => $fiscalYear, 'branch_id' => $actor['branch_id'], 'created_by' => $actor['id'],
            'narration' => $narration, 'reference_module' => $module, 'reference_id' => $documentId, 'payment_mode_id' => $paymentMode, 'ip_address' => $actor['ip'] ?? '',
            'entries' => array_map(static fn ($l) => ['ledger_id' => $l['ledger_id'], 'amount' => self::rupees($l['amount']), 'entry_type' => $l['entry_type'], 'line_narration' => $l['narration']], $lines),
        ]);
        $entryIds = $this->model->voucherEntryIds($voucherId);
        if ($voucherId <= 0 || count($entryIds) !== count($lines)) {
            throw new RuntimeException('The voucher for ' . $module . ' ' . $documentId . ' ' . $event . ' was not created completely.');
        }
        $now = ($this->now)();
        foreach ($lines as $i => $line) {
            if (self::hasTags($line['resolved'])) {
                $this->model->saveDimension($line['resolved'] + ['entry_id' => $entryIds[$i], 'voucher_id' => $voucherId, 'fk_branchID' => $actor['branch_id'],
                    'source' => 'posting', 'tagged_by' => $actor['id'], 'tagged_at' => $now]);
            }
        }
        $posting = $this->model->postingByEvent($actor['branch_id'], $module, $documentId, $event, true);
        $this->model->updatePosting((int) $posting['id'], ['voucher_id' => $voucherId, 'amount' => self::rupees($total), 'reversal_of_id' => $reversalOf]);
        $this->log($actor, 'CREATE', $voucherId, [], ['source_module' => $module, 'document_id' => $documentId, 'event' => $event, 'amount' => self::rupees($total), 'reversal_of' => $reversalOf],
            $reversalOf === null ? 'University posting' : 'University posting reversed');

        return ['posting_id' => (int) $posting['id'], 'voucher_id' => $voucherId, 'amount' => self::rupees($total), 'already_posted' => false];
    }
}
