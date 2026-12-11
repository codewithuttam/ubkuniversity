<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityResearchSupport.php';
require_once __DIR__ . '/UniversityResearchGrantService.php';

/**
 * Money of a sponsored project (M13-Q5, Q7). Every posting goes through the
 * M5 adapter, exactly once (source module + document + event):
 *
 * - Receipt (finance office), uni_rsh_receipt / received: Dr bank, Cr
 *   project_grant (interest of the university: Cr interest_income). With an
 *   overhead %, uni_rsh_receipt / overhead: Dr project_grant, Cr
 *   overhead_income — receipt basis: % of the instalment; sanction basis: the
 *   overhead head's share of the instalment; never beyond the sanctioned
 *   overhead head. Interest per the project's rule: refundable (held for the
 *   agency, not spendable), added to the project, or the university's.
 *   Cancelling reverses both.
 * - Utilisation run, uni_rsh_util / posted: spending tagged with the project
 *   (revenue / capital by the M5 budget head type) up to a month end, less
 *   what earlier runs recognised: Dr project_grant, Cr grant_income /
 *   capital_fund (sides swapped for a negative difference).
 * - Refund, uni_rsh_refund / posted: Dr project_grant, Cr bank.
 * - UC / SE: figures by head for a period; M4 uni_rsh_utilisation; frozen
 *   when approved; spending posted later into an approved period is shown
 *   as late postings on the next UC. Closure needs the final UC, nothing
 *   committed, no live engagement, nothing left unspent or unrefunded and the
 *   utilisation journal up to date; it closes the M5 project, which stops
 *   all further tagging.
 */
class UniversityResearchMoneyService
{
    use UniversityFacultySupport;
    use UniversityResearchSupport;

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private ?UniversityWorkflowService $workflow;
    private $today;
    private $now;
    private $finance;
    private $poster;
    private ?string $fileRoot;
    private $pdf;

    public function __construct($model, ?UniversityScopeService $scopes, $finance, ?callable $poster, ?callable $audit = null, ?UniversityWorkflowService $workflow = null,
        ?callable $today = null, ?callable $now = null, ?string $fileRoot = null, $pdf = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->finance = $finance;
        $this->poster = $poster;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->fileRoot = $fileRoot;
        $this->pdf = $pdf;
        $this->auditModule = 'UniversityResearch';
    }

    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_rsh_utilisation' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, null, null, $today, $now))->decideUc($branchId, $id, $status, $instanceId);
            },
        ];
    }

    public static function piResolvers($model): array
    {
        return [
            'uni_rsh_utilisation' => static function (int $branchId, int $id) use ($model): ?array {
                $u = $model->row(UniversityResearchModel::UCS, ['id' => $id, 'fk_branchID' => $branchId]);

                return $u === null ? null : $model->projectPis([(int) $u['project_id']]);
            },
        ];
    }

    // =============================================================== position

    public function position(array $actor, int $projectId): array
    {
        $this->assertRshReady($actor);
        $this->requireProject($actor, $projectId);

        return UniversityResearchGrantService::presentPosition($this->control()->position($actor['branch_id'], $projectId));
    }

    /** Statement of Expenditure for {from, to}: by head, sanctioned, spent before, spent in the period, committed now, balance; money received in the period. */
    public function statement(array $actor, int $projectId, array $input): array
    {
        $this->assertRshReady($actor);
        $p = $this->requireProject($actor, $projectId);
        $errors = [];
        $from = $this->date($input['from'] ?? $p['start_date'], 'from', $errors, true, 'From');
        $to = $this->date($input['to'] ?? ($this->today)(), 'to', $errors, true, 'To');
        if ($from !== null && $to !== null && $to < $from) {
            $errors['to'] = 'To must be on or after from.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $f = $this->figures($actor['branch_id'], $p, $from, $to);

        return ['project_id' => $projectId, 'code' => $p['code'], 'from' => $from, 'to' => $to] + $this->presentFigures($f);
    }

    /**
     * Figures of a period: money (opening, received net of refunds, interest credited to the project, utilised = spending + overhead, closing, committed)
     * and lines by head. Paise.
     */
    private function figures(int $branchId, array $p, string $from, string $to): array
    {
        $pid = (int) $p['id'];
        $map = [];
        foreach ($this->model->headTypeBudgetHeads($branchId) as $typeId => $heads) {
            foreach ($heads as $h) {
                $map[(int) $h['id']] = (int) $typeId;
            }
        }
        $byHead = function (array $spent) use ($map): array {
            $out = [];
            foreach ($spent as $bh => $s) {
                $t = $map[$bh] ?? 0;
                $out[$t] = ($out[$t] ?? 0) + self::dbPaise($s['amount']);
            }

            return $out;
        };
        $dayBefore = (new DateTime($from))->modify('-1 day')->format('Y-m-d');
        $spentBefore = $byHead($this->model->spentByBudgetHead($pid, null, $dayBefore));
        $spentPeriod = $byHead($this->model->spentByBudgetHead($pid, $from, $to));
        $recBefore = $this->model->receiptTotals($pid, null, $dayBefore);
        $recPeriod = $this->model->receiptTotals($pid, $from, $to);
        $refBefore = $this->model->refundTotals($pid, $dayBefore);
        $refTo = $this->model->refundTotals($pid, $to);
        $creditedInterest = static fn (array $r): int => $p['interest_rule'] === 'university' ? 0 : self::dbPaise($r['interest']);
        $grantBefore = self::dbPaise($recBefore['grant_received']) - self::dbPaise($refBefore['unspent']) - self::dbPaise($refBefore['interest']);
        $utilBefore = array_sum($spentBefore) + self::dbPaise($recBefore['overhead']);
        $opening = $grantBefore + $creditedInterest($recBefore) - $utilBefore;
        $received = self::dbPaise($recPeriod['grant_received']) - (self::dbPaise($refTo['unspent']) - self::dbPaise($refBefore['unspent']))
            - (self::dbPaise($refTo['interest']) - self::dbPaise($refBefore['interest']));
        $interest = $creditedInterest($recPeriod);
        $utilised = array_sum($spentPeriod) + self::dbPaise($recPeriod['overhead']);
        $pos = $this->control()->position($branchId, $pid, [], $to);
        $lines = [];
        foreach ($pos['heads'] as $t => $h) {
            $before = $spentBefore[$t] ?? 0;
            $period = $spentPeriod[$t] ?? 0;
            if ($h['kind'] === 'overhead') {
                $before += self::dbPaise($recBefore['overhead']);
                $period += self::dbPaise($recPeriod['overhead']);
            }
            $lines[$t] = ['head_type_id' => $t, 'code' => $h['code'], 'name' => $h['name'], 'sanctioned' => $h['sanctioned'], 'spent_before' => $before, 'spent_period' => $period,
                'committed' => $h['committed'], 'balance' => $h['sanctioned'] - $before - $period - $h['committed']];
        }
        $late = 0;
        foreach ($this->model->rows(UniversityResearchModel::UCS, ['project_id' => $pid, 'status' => 'approved']) as $u) {
            if ($u['period_to'] < $from) {
                $late += self::dbPaise($this->model->spentPostedAfter($pid, $u['period_from'], $u['period_to'], (string) $u['approved_at']));
            }
        }

        return ['opening' => $opening, 'received' => $received, 'interest' => $interest, 'utilised' => $utilised, 'closing' => $opening + $received + $interest - $utilised,
            'committed' => $pos['totals']['committed'], 'late' => $late, 'unmapped_spent' => $spentPeriod[0] ?? 0, 'lines' => $lines];
    }

    private function presentFigures(array $f): array
    {
        return ['opening_balance' => self::rupees($f['opening']), 'received' => self::rupees($f['received']), 'interest' => self::rupees($f['interest']), 'utilised' => self::rupees($f['utilised']),
            'closing_balance' => self::rupees($f['closing']), 'committed' => self::rupees($f['committed']), 'late_postings' => self::rupees($f['late']),
            'unmapped_spent' => self::rupees($f['unmapped_spent']),
            'lines' => array_values(array_map(static fn ($l) => ['head_type_id' => $l['head_type_id'], 'code' => $l['code'], 'name' => $l['name'], 'sanctioned' => self::rupees($l['sanctioned']),
                'spent_before' => self::rupees($l['spent_before']), 'spent_period' => self::rupees($l['spent_period']), 'committed' => self::rupees($l['committed']),
                'balance' => self::rupees($l['balance'])], $f['lines']))];
    }

    // =============================================================== receipts

    public function receipts(array $actor, int $projectId): array
    {
        $this->assertRshReady($actor);
        $this->requireProject($actor, $projectId);

        return array_map([$this, 'presentReceipt'], $this->model->rows(UniversityResearchModel::RECEIPTS, ['project_id' => $projectId], 'received_on DESC, id DESC'));
    }

    /** Finance office. {receipt_kind: instalment | interest | other, amount, received_on, letter_no?, letter_date?, utr?, remarks?} */
    public function recordReceipt(array $actor, int $projectId, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertFinance($actor);
        $p = $this->requireProject($actor, $projectId);
        $this->assertProjectActive($p);
        $errors = [];
        $row = ['receipt_kind' => $this->choice($input['receipt_kind'] ?? null, ['instalment', 'interest', 'other'], 'receipt_kind', $errors, null, 'Kind'),
            'received_on' => $this->date($input['received_on'] ?? ($this->today)(), 'received_on', $errors, true, 'Received on'),
            'letter_no' => $this->text($input['letter_no'] ?? null, 100, 'letter_no', $errors, false, 'Letter number'),
            'letter_date' => $this->date($input['letter_date'] ?? null, 'letter_date', $errors, false, 'Letter date'), 'utr' => $this->text($input['utr'] ?? null, 60, 'utr', $errors, false, 'UTR'),
            'remarks' => $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks')];
        $amount = $this->amountIn($input['amount'] ?? null, 'amount', $errors, true, 'Amount');
        if ($row['received_on'] !== null && $row['received_on'] > ($this->today)()) {
            $errors['received_on'] = 'The date cannot be in the future.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $b = $actor['branch_id'];
        $id = $this->model->transaction(function () use ($actor, $b, $p, $projectId, $row, $amount) {
            $this->model->lockRshSettings($b);
            $overhead = $row['receipt_kind'] === 'instalment' ? $this->overheadFor($b, $p, $amount) : 0;
            $spendable = $row['receipt_kind'] !== 'interest' || $p['interest_rule'] === 'add_to_project' ? 1 : 0;
            $id = $this->model->insert(UniversityResearchModel::RECEIPTS, $row + ['fk_branchID' => $b, 'project_id' => $projectId, 'amount' => self::rupees($amount),
                'overhead_amount' => self::rupees($overhead), 'spendable' => $spendable, 'status' => 'posted', 'created_by' => (int) $actor['id']]);
            $credit = $row['receipt_kind'] === 'interest' && $p['interest_rule'] === 'university' ? ['role' => 'interest_income', 'entry_type' => 'Cr', 'amount' => self::rupees($amount)]
                : ['role' => 'project_grant', 'entry_type' => 'Cr', 'amount' => self::rupees($amount), 'tags' => ['project_id' => $projectId]];
            $posting = $this->adapter()->post($actor, ['source_module' => 'uni_rsh_receipt', 'document_id' => $id, 'event' => 'received', 'date' => $row['received_on'], 'voucher_type' => 'Receipt',
                'tag_date' => self::tagDate($p, $row['received_on']),
                'narration' => mb_substr($p['code'] . ' ' . $row['receipt_kind'] . ($row['letter_no'] ? ' ' . $row['letter_no'] : '') . ($row['utr'] ? ' UTR ' . $row['utr'] : ''), 0, 255),
                'lines' => [['role' => 'bank', 'entry_type' => 'Dr', 'amount' => self::rupees($amount)], $credit]]);
            $update = ['posting_id' => $posting['posting_id']];
            if ($overhead > 0) {
                $oh = $this->adapter()->post($actor, ['source_module' => 'uni_rsh_receipt', 'document_id' => $id, 'event' => 'overhead', 'date' => $row['received_on'], 'voucher_type' => 'Journal',
                    'tag_date' => self::tagDate($p, $row['received_on']),
                    'narration' => mb_substr($p['code'] . ' overhead (institutional share)', 0, 255), 'lines' => [
                        ['role' => 'project_grant', 'entry_type' => 'Dr', 'amount' => self::rupees($overhead), 'tags' => ['project_id' => $projectId]],
                        ['role' => 'overhead_income', 'entry_type' => 'Cr', 'amount' => self::rupees($overhead)]]]);
                $update['overhead_posting_id'] = $oh['posting_id'];
            }
            $this->model->update(UniversityResearchModel::RECEIPTS, ['id' => $id], $update);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['amount' => self::rupees($amount), 'project_id' => $projectId], 'Project receipt posted');

        return $this->presentReceipt($this->model->row(UniversityResearchModel::RECEIPTS, ['id' => $id]));
    }

    /** Overhead on an instalment: receipt basis % of it; sanction basis the overhead head's share of it; capped by the sanctioned overhead head less overhead taken. */
    private function overheadFor(int $branchId, array $p, int $amount): int
    {
        $pct = (string) $p['overhead_pct'];
        $headTotal = 0;
        $hasHead = false;
        foreach ($this->model->projectHeads((int) $p['id']) as $h) {
            if ($h['kind'] === 'overhead') {
                $hasHead = true;
                $headTotal += self::dbPaise($h['sanctioned']);
            }
        }
        if ($p['overhead_basis'] === 'sanction') {
            $total = self::dbPaise($p['sanctioned_amount']);
            $overhead = $total > 0 && $hasHead ? intdiv($amount * $headTotal + intdiv($total, 2), $total) : 0;
        } else {
            $overhead = self::percentOf($amount, $pct);
        }
        if ($hasHead) {
            $taken = self::dbPaise($this->model->receiptTotals((int) $p['id'])['overhead']);
            $overhead = min($overhead, max(0, $headTotal - $taken));
        }

        return max(0, min($overhead, $amount));
    }

    /** Finance office. {reason} Reverses the receipt and its overhead. */
    public function cancelReceipt(array $actor, int $receiptId, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertFinance($actor);
        $r = $this->model->row(UniversityResearchModel::RECEIPTS, ['id' => $receiptId, 'fk_branchID' => $actor['branch_id']]);
        if ($r === null) {
            throw UniversityException::notFound('Receipt not found.');
        }
        $p = $this->requireProject($actor, (int) $r['project_id']);
        $this->assertProjectActive($p);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $receiptId, $reason, $p) {
            $this->model->lockRshSettings($actor['branch_id']);
            $r = $this->model->row(UniversityResearchModel::RECEIPTS, ['id' => $receiptId], true);
            if ($r['status'] !== 'posted') {
                throw UniversityException::conflict('The receipt is cancelled already.', 'INVALID_STATUS');
            }
            $today = ($this->today)();
            if ($r['overhead_posting_id'] !== null) {
                $this->adapter()->reverse($actor, 'uni_rsh_receipt', $receiptId, 'overhead', 'overhead_cancelled', $today, $p['code'] . ' overhead cancelled');
            }
            $rev = $this->adapter()->reverse($actor, 'uni_rsh_receipt', $receiptId, 'received', 'cancelled', $today, $p['code'] . ' receipt cancelled: ' . $reason);
            $this->model->update(UniversityResearchModel::RECEIPTS, ['id' => $receiptId], ['status' => 'cancelled', 'cancel_posting_id' => $rev['posting_id'], 'cancel_reason' => $reason]);
        });
        $this->log($actor, 'UPDATE', $receiptId, ['status' => 'posted'], ['status' => 'cancelled', 'reason' => $reason], 'Project receipt cancelled');

        return $this->presentReceipt($this->model->row(UniversityResearchModel::RECEIPTS, ['id' => $receiptId]));
    }

    private function presentReceipt(array $r): array
    {
        return ['id' => (int) $r['id'], 'project_id' => (int) $r['project_id'], 'receipt_kind' => $r['receipt_kind'], 'letter_no' => $r['letter_no'], 'letter_date' => $r['letter_date'],
            'received_on' => $r['received_on'], 'amount' => $r['amount'], 'overhead_amount' => $r['overhead_amount'], 'spendable' => (int) $r['spendable'] === 1, 'utr' => $r['utr'],
            'remarks' => $r['remarks'], 'status' => $r['status'], 'posting_id' => $r['posting_id'] === null ? null : (int) $r['posting_id'],
            'overhead_posting_id' => $r['overhead_posting_id'] === null ? null : (int) $r['overhead_posting_id'], 'cancel_reason' => $r['cancel_reason'], 'created_at' => $r['created_at']];
    }

    // =============================================================== utilisation journal

    /** Finance office. {month: YYYY-MM, project_id?} One project, or every active M13 project of the branch. */
    public function runUtilisation(array $actor, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertFinance($actor);
        $errors = [];
        $month = is_string($input['month'] ?? null) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $input['month']) ? $input['month'] : null;
        if ($month === null) {
            $errors['month'] = 'Month: YYYY-MM.';
        } elseif ($month > substr(($this->today)(), 0, 7)) {
            $errors['month'] = 'The month cannot be in the future.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $ids = ($pid = self::id($input['project_id'] ?? null)) !== null ? [(int) $this->requireProject($actor, $pid)['id']]
            : array_map(static fn ($p) => (int) $p['id'], $this->model->projects($actor['branch_id'], []));
        $out = [];
        foreach ($ids as $id) {
            $out[] = $this->utiliseOne($actor, $id, $month);
        }

        return ['month' => $month, 'projects' => $out];
    }

    private function utiliseOne(array $actor, int $projectId, string $month): array
    {
        return $this->model->transaction(function () use ($actor, $projectId, $month) {
            $this->model->lockRshSettings($actor['branch_id']);
            $p = $this->model->project($actor['branch_id'], $projectId, true);
            $end = (new DateTime($month . '-01'))->modify('last day of this month')->format('Y-m-d');
            $revenue = 0;
            $capital = 0;
            foreach ($this->model->spentByBudgetHead($projectId, null, $end) as $s) {
                if ($s['head_type'] === 'capital') {
                    $capital += self::dbPaise($s['amount']);
                } else {
                    $revenue += self::dbPaise($s['amount']);
                }
            }
            $done = $this->model->utilisationTotals($projectId);
            $dr = $revenue - self::dbPaise($done['revenue']);
            $dc = $capital - self::dbPaise($done['capital']);
            if ($dr === 0 && $dc === 0) {
                return ['project_id' => $projectId, 'code' => $p['code'], 'posted' => false, 'revenue_delta' => '0.00', 'capital_delta' => '0.00'];
            }
            $runNo = $this->model->maxOf(UniversityResearchModel::UTIL_RUNS, 'run_no', ['project_id' => $projectId, 'month' => $month]) + 1;
            $id = $this->model->insert(UniversityResearchModel::UTIL_RUNS, ['fk_branchID' => $actor['branch_id'], 'project_id' => $projectId, 'month' => $month, 'run_no' => $runNo,
                'revenue_to_date' => self::rupees($revenue), 'capital_to_date' => self::rupees($capital), 'revenue_delta' => self::rupees($dr), 'capital_delta' => self::rupees($dc),
                'created_by' => (int) $actor['id']]);
            $lines = [];
            $tag = ['project_id' => $projectId];
            foreach ([[$dr, 'grant_income'], [$dc, 'capital_fund']] as [$delta, $role]) {
                if ($delta > 0) {
                    $lines[] = ['role' => 'project_grant', 'entry_type' => 'Dr', 'amount' => self::rupees($delta), 'tags' => $tag];
                    $lines[] = ['role' => $role, 'entry_type' => 'Cr', 'amount' => self::rupees($delta), 'tags' => $tag];
                } elseif ($delta < 0) {
                    $lines[] = ['role' => $role, 'entry_type' => 'Dr', 'amount' => self::rupees(-$delta), 'tags' => $tag];
                    $lines[] = ['role' => 'project_grant', 'entry_type' => 'Cr', 'amount' => self::rupees(-$delta), 'tags' => $tag];
                }
            }
            $posting = $this->adapter()->post($actor, ['source_module' => 'uni_rsh_util', 'document_id' => $id, 'event' => 'posted', 'date' => min($end, ($this->today)()), 'voucher_type' => 'Journal',
                'tag_date' => self::tagDate($p, min($end, ($this->today)())),
                'narration' => mb_substr($p['code'] . ' grant utilisation to ' . $month, 0, 255), 'lines' => $lines]);
            $this->model->update(UniversityResearchModel::UTIL_RUNS, ['id' => $id], ['posting_id' => $posting['posting_id']]);
            $this->log($actor, 'CREATE', $id, [], ['project_id' => $projectId, 'month' => $month, 'revenue_delta' => self::rupees($dr), 'capital_delta' => self::rupees($dc)], 'Grant utilisation posted');

            return ['project_id' => $projectId, 'code' => $p['code'], 'posted' => true, 'run_id' => $id, 'run_no' => $runNo, 'revenue_delta' => self::rupees($dr), 'capital_delta' => self::rupees($dc),
                'voucher_id' => $posting['voucher_id']];
        });
    }

    // =============================================================== UC

    public function ucs(array $actor, int $projectId): array
    {
        $this->assertRshReady($actor);
        $this->requireProject($actor, $projectId);

        return array_map(fn ($u) => $this->presentUc($u, false), $this->model->rows(UniversityResearchModel::UCS, ['project_id' => $projectId], 'period_from DESC'));
    }

    public function uc(array $actor, int $id): array
    {
        $this->assertRshReady($actor);

        return $this->presentUc($this->requireUc($actor, $id), true);
    }

    /** {period_from, period_to, is_final?} Research cell, PI or finance office. Periods of live UCs of a project do not overlap; a final UC ends on or after the project end. */
    public function createUc(array $actor, int $projectId, array $input): array
    {
        $this->assertRshReady($actor);
        $p = $this->requireProject($actor, $projectId);
        if (!$this->isFinance($actor)) {
            $this->assertCanManage($actor, $p);
        }
        $errors = [];
        $from = $this->date($input['period_from'] ?? null, 'period_from', $errors, true, 'Period from');
        $to = $this->date($input['period_to'] ?? null, 'period_to', $errors, true, 'Period to');
        $final = self::flag($input['is_final'] ?? 0);
        if ($from !== null && $to !== null) {
            if ($to < $from) {
                $errors['period_to'] = 'Period to must be on or after period from.';
            } elseif ($to > ($this->today)()) {
                $errors['period_to'] = 'A UC is for a period that has ended.';
            } elseif ($final === 1 && $to < $p['end_date']) {
                $errors['is_final'] = 'The final UC ends on or after the project end date (' . $p['end_date'] . ').';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $p, $projectId, $from, $to, $final) {
            $this->model->lockRshSettings($actor['branch_id']);
            foreach ($this->model->rows(UniversityResearchModel::UCS, ['project_id' => $projectId]) as $u) {
                if (in_array($u['status'], ['draft', 'in_approval', 'approved'], true) && $u['period_from'] <= $to && $u['period_to'] >= $from) {
                    throw UniversityException::conflict('UC ' . $u['uc_no'] . ' already covers part of this period.', 'UC_OVERLAP');
                }
            }
            $id = $this->model->insert(UniversityResearchModel::UCS, ['fk_branchID' => $actor['branch_id'], 'uc_no' => $this->takeNo($actor['branch_id'], 'uc'), 'project_id' => $projectId,
                'period_from' => $from, 'period_to' => $to, 'is_final' => $final, 'opening_balance' => '0.00', 'received' => '0.00', 'interest' => '0.00', 'utilised' => '0.00',
                'closing_balance' => '0.00', 'committed' => '0.00', 'created_by' => (int) $actor['id']]);
            $this->refreshUc($actor['branch_id'], $p, $id);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['project_id' => $projectId, 'period_from' => $from, 'period_to' => $to, 'is_final' => $final], 'UC drafted');

        return $this->uc($actor, $id);
    }

    /** Recomputes the figures and sends the UC into M4 uni_rsh_utilisation. */
    public function submitUc(array $actor, int $id): array
    {
        $this->assertRshReady($actor);
        $u = $this->requireUc($actor, $id);
        $p = $this->requireProject($actor, (int) $u['project_id']);
        if (!$this->isFinance($actor)) {
            $this->assertCanManage($actor, $p);
        }
        $this->model->transaction(function () use ($actor, $id, $p) {
            $this->model->lockRshSettings($actor['branch_id']);
            $u = $this->model->row(UniversityResearchModel::UCS, ['id' => $id], true);
            if ($u['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft UC can be sent for approval.', 'INVALID_STATUS');
            }
            $this->refreshUc($actor['branch_id'], $p, $id);
            $u = $this->model->row(UniversityResearchModel::UCS, ['id' => $id]);
            // In approval before M4 starts: a chain that approves at once must find the document waiting.
            $this->model->update(UniversityResearchModel::UCS, ['id' => $id], ['status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_rsh_utilisation', $id, $u['workflow_instance_id'] === null ? null : (int) $u['workflow_instance_id'], (int) $p['org_unit_id'],
                $u['uc_no'] . ' ' . $p['code'], $u['utilised']);
            $this->model->update(UniversityResearchModel::UCS, ['id' => $id], ['workflow_instance_id' => $instance]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'UC sent for approval');

        return $this->uc($actor, $id);
    }

    public function cancelUc(array $actor, int $id): array
    {
        $this->assertRshReady($actor);
        $u = $this->requireUc($actor, $id);
        $p = $this->requireProject($actor, (int) $u['project_id']);
        if (!$this->isFinance($actor)) {
            $this->assertCanManage($actor, $p);
        }
        if ($u['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft UC can be cancelled.', 'INVALID_STATUS');
        }
        $this->model->update(UniversityResearchModel::UCS, ['id' => $id], ['status' => 'cancelled']);
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'cancelled'], 'UC cancelled');

        return $this->uc($actor, $id);
    }

    /** Approval freezes the figures as sent; a return gives back the draft. */
    public function decideUc(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return; // sent or resubmitted: the service set in_approval itself
        }
        $this->model->lockRshSettings($branchId);
        $u = $this->model->row(UniversityResearchModel::UCS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($u === null || $u['status'] !== 'in_approval') {
            return;
        }
        $this->model->update(UniversityResearchModel::UCS, ['id' => $id], ['status' => $status === 'approved' ? 'approved' : ($status === 'rejected' ? 'rejected' : 'draft'),
            'workflow_instance_id' => $instanceId, 'approved_at' => $status === 'approved' ? ($this->now)() : null]);
    }

    /** multipart + file: the signed copy of an approved UC. */
    public function uploadSignedUc(array $actor, int $id, ?array $file): array
    {
        $this->assertRshReady($actor);
        $u = $this->requireUc($actor, $id);
        $p = $this->requireProject($actor, (int) $u['project_id']);
        if (!$this->isFinance($actor)) {
            $this->assertCanManage($actor, $p);
        }
        if ($u['status'] !== 'approved') {
            throw UniversityException::conflict('Upload the signed copy of an approved UC.', 'INVALID_STATUS');
        }
        $docId = $this->storeDocument($actor, 'project_id', (int) $u['project_id'], ['doc_kind' => 'signed_uc', 'title' => $u['uc_no']], $file);
        $this->model->update(UniversityResearchModel::UCS, ['id' => $id], ['signed_document_id' => $docId]);
        $this->log($actor, 'UPDATE', $id, [], ['signed_document_id' => $docId], 'Signed UC uploaded');

        return $this->uc($actor, $id);
    }

    /** UC (GFR 12-A) with the Statement of Expenditure. */
    public function ucPdf(array $actor, int $id, string $universityName): array
    {
        $this->assertRshReady($actor);
        $u = $this->requireUc($actor, $id);
        $p = $this->requireProject($actor, (int) $u['project_id']);
        $lines = $this->model->db->select('l.*, t.code, t.name')->from(UniversityResearchModel::UC_LINES . ' l')->join(UniversityResearchModel::HEAD_TYPES . ' t', 't.id = l.head_type_id')
            ->where('l.uc_id', $id)->order_by('t.sort_order', 'ASC')->get()->result_array();
        $rows = '';
        foreach ($lines as $l) {
            $rows .= '<tr><td>' . self::h($l['code'] . ' ' . $l['name']) . '</td><td class="r">' . self::h($l['sanctioned']) . '</td><td class="r">' . self::h($l['spent_before']) . '</td><td class="r">'
                . self::h($l['spent_period']) . '</td><td class="r">' . self::h($l['committed']) . '</td><td class="r">' . self::h($l['balance']) . '</td></tr>';
        }
        $body = '<h2>' . self::h($universityName) . '</h2><h3>Utilisation Certificate (GFR 12-A)' . ((int) $u['is_final'] === 1 ? ' — final' : '') . '</h3>'
            . '<p>UC No. ' . self::h($u['uc_no']) . ' &nbsp; Project ' . self::h($p['code'] . ' — ' . $p['title']) . '<br>Agency: ' . self::h($p['agency_name']) . ($p['agency_file_no'] ? ', file ' . self::h($p['agency_file_no']) : '')
            . '<br>Sanction ' . self::h($p['sanction_no']) . ' dated ' . self::h($p['sanction_date']) . ' &nbsp; Period ' . self::h($u['period_from']) . ' to ' . self::h($u['period_to']) . '</p>'
            . '<table><tr><th>Opening balance</th><th>Received</th><th>Interest</th><th>Utilised</th><th>Closing balance</th><th>Committed</th></tr><tr><td class="r">'
            . implode('</td><td class="r">', array_map([self::class, 'h'], [$u['opening_balance'], $u['received'], $u['interest'], $u['utilised'], $u['closing_balance'], $u['committed']])) . '</td></tr></table>'
            . ((float) $u['late_postings'] !== 0.0 ? '<p>Spending posted after earlier certificates into their periods: Rs. ' . self::h($u['late_postings']) . '.</p>' : '')
            . '<h3>Statement of Expenditure</h3><table><tr><th>Head</th><th>Sanctioned</th><th>Spent before</th><th>Spent in period</th><th>Committed</th><th>Balance</th></tr>' . $rows . '</table>'
            . '<p>Certified that the grant was used for the purpose for which it was sanctioned, and that the conditions of the sanction were observed.</p>'
            . '<p><br>Principal Investigator &nbsp;&nbsp;&nbsp;&nbsp; Finance Officer &nbsp;&nbsp;&nbsp;&nbsp; Registrar</p>';

        return $this->pdfOf('uc-' . $u['uc_no'], $body);
    }

    private function refreshUc(int $branchId, array $p, int $id): void
    {
        $u = $this->model->row(UniversityResearchModel::UCS, ['id' => $id]);
        $f = $this->figures($branchId, $p, $u['period_from'], $u['period_to']);
        $this->model->update(UniversityResearchModel::UCS, ['id' => $id], ['opening_balance' => self::rupees($f['opening']), 'received' => self::rupees($f['received']),
            'interest' => self::rupees($f['interest']), 'utilised' => self::rupees($f['utilised']), 'closing_balance' => self::rupees($f['closing']), 'committed' => self::rupees($f['committed']),
            'late_postings' => self::rupees($f['late'])]);
        $this->model->delete(UniversityResearchModel::UC_LINES, ['uc_id' => $id]);
        foreach ($f['lines'] as $l) {
            $this->model->insert(UniversityResearchModel::UC_LINES, ['uc_id' => $id, 'head_type_id' => $l['head_type_id'], 'sanctioned' => self::rupees($l['sanctioned']),
                'spent_before' => self::rupees($l['spent_before']), 'spent_period' => self::rupees($l['spent_period']), 'committed' => self::rupees($l['committed']), 'balance' => self::rupees($l['balance'])]);
        }
    }

    private function requireUc(array $actor, int $id): array
    {
        $u = $this->model->row(UniversityResearchModel::UCS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($u === null) {
            throw UniversityException::notFound('UC not found.');
        }
        $this->requireProject($actor, (int) $u['project_id']);

        return $u;
    }

    private function presentUc(array $u, bool $detail): array
    {
        $out = ['id' => (int) $u['id'], 'uc_no' => $u['uc_no'], 'project_id' => (int) $u['project_id'], 'period_from' => $u['period_from'], 'period_to' => $u['period_to'],
            'is_final' => (int) $u['is_final'] === 1, 'opening_balance' => $u['opening_balance'], 'received' => $u['received'], 'interest' => $u['interest'], 'utilised' => $u['utilised'],
            'closing_balance' => $u['closing_balance'], 'committed' => $u['committed'], 'late_postings' => $u['late_postings'], 'status' => $u['status'],
            'workflow_instance_id' => $u['workflow_instance_id'] === null ? null : (int) $u['workflow_instance_id'], 'approved_at' => $u['approved_at'],
            'signed_document_id' => $u['signed_document_id'] === null ? null : (int) $u['signed_document_id']];
        if ($detail) {
            $out['lines'] = array_map(static fn ($l) => ['head_type_id' => (int) $l['head_type_id'], 'code' => $l['code'], 'name' => $l['name'], 'sanctioned' => $l['sanctioned'],
                'spent_before' => $l['spent_before'], 'spent_period' => $l['spent_period'], 'committed' => $l['committed'], 'balance' => $l['balance']],
                $this->model->db->select('l.*, t.code, t.name')->from(UniversityResearchModel::UC_LINES . ' l')->join(UniversityResearchModel::HEAD_TYPES . ' t', 't.id = l.head_type_id')
                    ->where('l.uc_id', (int) $u['id'])->order_by('t.sort_order', 'ASC')->get()->result_array());
        }

        return $out;
    }

    // =============================================================== refunds and closure

    public function refunds(array $actor, int $projectId): array
    {
        $this->assertRshReady($actor);
        $this->requireProject($actor, $projectId);

        return array_map([$this, 'presentRefund'], $this->model->rows(UniversityResearchModel::REFUNDS, ['project_id' => $projectId], 'refunded_on DESC, id DESC'));
    }

    /** Finance office. {refunded_on?, unspent_amount?, interest_amount?, agency_ref?, utr?} Unspent never more than money in hand; interest never more than interest held. */
    public function recordRefund(array $actor, int $projectId, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertFinance($actor);
        $p = $this->requireProject($actor, $projectId);
        $this->assertProjectActive($p);
        $errors = [];
        $row = ['refunded_on' => $this->date($input['refunded_on'] ?? ($this->today)(), 'refunded_on', $errors, true, 'Refunded on'),
            'agency_ref' => $this->text($input['agency_ref'] ?? null, 100, 'agency_ref', $errors, false, 'Agency reference'), 'utr' => $this->text($input['utr'] ?? null, 60, 'utr', $errors, false, 'UTR')];
        $unspent = $this->amountIn($input['unspent_amount'] ?? '0', 'unspent_amount', $errors, true, 'Unspent amount', true);
        $interest = $this->amountIn($input['interest_amount'] ?? '0', 'interest_amount', $errors, true, 'Interest amount', true);
        if ($unspent !== null && $interest !== null && $unspent + $interest === 0) {
            $errors['unspent_amount'] = 'Enter the unspent amount or the interest refunded.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $p, $projectId, $row, $unspent, $interest) {
            $this->model->lockRshSettings($actor['branch_id']);
            $pos = $this->control()->position($actor['branch_id'], $projectId);
            $inHand = $pos['totals']['spendable_received'] - $pos['totals']['spent'];
            if ($unspent > $inHand) {
                throw UniversityException::validation(['unspent_amount' => 'Only ' . self::rupees(max(0, $inHand)) . ' is unspent.']);
            }
            $held = $pos['totals']['interest_held'] - self::dbPaise($this->model->refundTotals($projectId)['interest']);
            if ($p['interest_rule'] !== 'refundable' && $interest > 0) {
                throw UniversityException::validation(['interest_amount' => 'This project\'s interest is not refundable.']);
            }
            if ($interest > $held) {
                throw UniversityException::validation(['interest_amount' => 'Only ' . self::rupees(max(0, $held)) . ' of interest is held for the agency.']);
            }
            $id = $this->model->insert(UniversityResearchModel::REFUNDS, $row + ['fk_branchID' => $actor['branch_id'], 'project_id' => $projectId, 'unspent_amount' => self::rupees($unspent),
                'interest_amount' => self::rupees($interest), 'status' => 'posted', 'created_by' => (int) $actor['id']]);
            $total = self::rupees($unspent + $interest);
            $posting = $this->adapter()->post($actor, ['source_module' => 'uni_rsh_refund', 'document_id' => $id, 'event' => 'posted', 'date' => $row['refunded_on'], 'voucher_type' => 'Payment',
                'tag_date' => self::tagDate($p, $row['refunded_on']),
                'narration' => mb_substr($p['code'] . ' refund to the agency' . ($row['agency_ref'] ? ' ' . $row['agency_ref'] : ''), 0, 255),
                'lines' => [['role' => 'project_grant', 'entry_type' => 'Dr', 'amount' => $total, 'tags' => ['project_id' => $projectId]], ['role' => 'bank', 'entry_type' => 'Cr', 'amount' => $total]]]);
            $this->model->update(UniversityResearchModel::REFUNDS, ['id' => $id], ['posting_id' => $posting['posting_id']]);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['unspent' => self::rupees($unspent), 'interest' => self::rupees($interest)], 'Project refund posted');

        return $this->presentRefund($this->model->row(UniversityResearchModel::REFUNDS, ['id' => $id]));
    }

    public function cancelRefund(array $actor, int $refundId): array
    {
        $this->assertRshReady($actor);
        $this->assertFinance($actor);
        $r = $this->model->row(UniversityResearchModel::REFUNDS, ['id' => $refundId, 'fk_branchID' => $actor['branch_id']]);
        if ($r === null) {
            throw UniversityException::notFound('Refund not found.');
        }
        $p = $this->requireProject($actor, (int) $r['project_id']);
        $this->assertProjectActive($p);
        $this->model->transaction(function () use ($actor, $refundId, $p) {
            $this->model->lockRshSettings($actor['branch_id']);
            $r = $this->model->row(UniversityResearchModel::REFUNDS, ['id' => $refundId], true);
            if ($r['status'] !== 'posted') {
                throw UniversityException::conflict('The refund is cancelled already.', 'INVALID_STATUS');
            }
            $rev = $this->adapter()->reverse($actor, 'uni_rsh_refund', $refundId, 'posted', 'cancelled', ($this->today)(), $p['code'] . ' refund cancelled');
            $this->model->update(UniversityResearchModel::REFUNDS, ['id' => $refundId], ['status' => 'cancelled', 'cancel_posting_id' => $rev['posting_id']]);
        });
        $this->log($actor, 'UPDATE', $refundId, ['status' => 'posted'], ['status' => 'cancelled'], 'Project refund cancelled');

        return $this->presentRefund($this->model->row(UniversityResearchModel::REFUNDS, ['id' => $refundId]));
    }

    private function presentRefund(array $r): array
    {
        return ['id' => (int) $r['id'], 'project_id' => (int) $r['project_id'], 'refunded_on' => $r['refunded_on'], 'unspent_amount' => $r['unspent_amount'], 'interest_amount' => $r['interest_amount'],
            'agency_ref' => $r['agency_ref'], 'utr' => $r['utr'], 'status' => $r['status'], 'posting_id' => $r['posting_id'] === null ? null : (int) $r['posting_id']];
    }

    /** What still stops closure; [] when the project can close. */
    public function closureCheck(array $actor, int $projectId): array
    {
        $this->assertRshReady($actor);
        $p = $this->requireProject($actor, $projectId);

        return ['project_id' => $projectId, 'blockers' => $this->blockers($actor['branch_id'], $p), 'assets' => array_map(static fn ($a) => ['id' => (int) $a['id'], 'asset_code' => $a['asset_code'],
            'asset_name' => $a['asset_name'], 'purchase_price' => $a['purchase_price'], 'status' => $a['status']], $this->model->projectAssets($projectId))];
    }

    /** Research cell. {asset_decision: university | agency | mixed | none, remarks?} */
    public function closeProject(array $actor, int $projectId, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $p = $this->requireProject($actor, $projectId);
        $this->assertProjectActive($p);
        $errors = [];
        $decision = $this->choice($input['asset_decision'] ?? null, ['university', 'agency', 'mixed', 'none'], 'asset_decision', $errors, null, 'Asset decision');
        $remarks = $this->text($input['remarks'] ?? null, 1000, 'remarks', $errors, false, 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $projectId, $decision, $remarks) {
            $this->model->lockRshSettings($actor['branch_id']);
            $p = $this->model->project($actor['branch_id'], $projectId, true);
            $blockers = $this->blockers($actor['branch_id'], $p);
            if ($blockers !== []) {
                throw new UniversityException(409, 'The project cannot close yet: ' . implode(' ', array_column($blockers, 'message')), 'CLOSURE_BLOCKED',
                    array_map(static fn ($x) => ['field' => null, 'message' => $x['message'], 'code' => $x['code']], $blockers));
            }
            $this->model->update(UniversityResearchModel::FIN_PROJECTS, ['id' => $projectId], ['status' => 'closed']);
            $this->model->update(UniversityResearchModel::PROJECTS, ['project_id' => $projectId], ['closed_at' => ($this->now)(), 'closed_by' => (int) $actor['id'],
                'asset_decision' => $decision, 'closure_remarks' => $remarks]);
        });
        $this->log($actor, 'UPDATE', $projectId, ['status' => 'active'], ['status' => 'closed', 'asset_decision' => $decision], 'Research project closed');

        return (new UniversityResearchGrantService($this->model, $this->scopes, $this->audit, null, $this->today, $this->now))->project($actor, $projectId);
    }

    private function blockers(int $branchId, array $p): array
    {
        $pid = (int) $p['id'];
        $out = [];
        $add = static function (string $code, string $message) use (&$out): void {
            $out[] = ['code' => $code, 'message' => $message];
        };
        if ($this->model->count(UniversityResearchModel::UCS, ['project_id' => $pid, 'is_final' => 1, 'status' => 'approved']) === 0) {
            $add('FINAL_UC_MISSING', 'The final UC is not approved.');
        }
        $pos = $this->control()->position($branchId, $pid);
        if ($pos['totals']['committed'] !== 0) {
            $add('COMMITMENTS_OPEN', 'Rs. ' . self::rupees($pos['totals']['committed']) . ' is still committed (documents in approval or engagements).');
        }
        if ($this->model->db->where('project_id', $pid)->where_in('status', ['draft', 'in_approval', 'active'])->count_all_results(UniversityResearchModel::ENGAGEMENTS) > 0) {
            $add('ENGAGEMENTS_LIVE', 'End or cancel the project staff engagements.');
        }
        if ($this->model->db->where('project_id', $pid)->where_in('status', ['draft', 'in_approval'])->count_all_results(UniversityResearchModel::PAY_SHEETS) > 0) {
            $add('PAY_SHEETS_OPEN', 'Finish or cancel the open pay sheets.');
        }
        $left = $pos['totals']['spendable_received'] - $pos['totals']['spent'];
        if ($left !== 0) {
            $add('BALANCE_LEFT', $left > 0 ? 'Rs. ' . self::rupees($left) . ' is unspent: refund it to the agency.' : 'Spending exceeds the money received by Rs. ' . self::rupees(-$left) . '.');
        }
        $held = $pos['totals']['interest_held'] - self::dbPaise($this->model->refundTotals($pid)['interest']);
        if ($p['interest_rule'] === 'refundable' && $held > 0) {
            $add('INTEREST_HELD', 'Rs. ' . self::rupees($held) . ' of interest is held for the agency: refund it.');
        }
        $util = $this->model->utilisationTotals($pid);
        $spent = 0;
        foreach ($this->model->spentByBudgetHead($pid) as $s) {
            $spent += self::dbPaise($s['amount']);
        }
        if (self::dbPaise($util['revenue']) + self::dbPaise($util['capital']) !== $spent) {
            $add('UTILISATION_PENDING', 'Run the grant utilisation journal for the last month first.');
        }

        return $out;
    }
}
