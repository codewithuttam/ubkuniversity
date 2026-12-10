<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityTenderSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';
require_once __DIR__ . '/UniversityPurchaseOrderService.php';

/**
 * Bids, committee stages, evaluation, comparative statement and award of a
 * university tender (module M8c; design docs/university/E5_M8c_Tender_Design.html,
 * M8c-Q2..Q9).
 *
 * Opening: the purchase office enters bids only after the opening time, from
 * the opening record: bidder (in the M7 vendor master; invitees only for a
 * limited / single tender; never a blacklisted vendor), time received (late
 * after closing), withdrawal before closing. The opening committee signs.
 *
 * Two covers: the technical convener records pass / fail per criterion; the
 * technical committee signs; only then can prices be entered, and only for
 * qualified bids. One cover: eligibility and prices in the financial stage.
 *
 * Prices are entered per tender line by the financial convener; bids are
 * ranked on the cost to the university, overall or item by item, with ties
 * and MSE bids within L1 + 15 % flagged. Negotiation is only with L1 and
 * only downward. The convener records the recommendation (vendor, quantities,
 * rates; a reason when not L1 or with too few bids) and the committee signs;
 * the purchase office then sends the award into M4 uni_proc_award. After
 * approval the award letter is printed and the M8a order is made from the
 * award in one step.
 */
class UniversityTenderEvaluationService
{
    use UniversityTenderSupport;

    private const MAX_LINES = 200;

    private string $auditModule = 'UniversityTender';
    private $model;
    private ?UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    private UniversityBudgetControl $control;
    private ?UniversityPurchaseOrderService $orders;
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

    public function __construct($model, ?UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?UniversityPurchaseOrderService $orders, ?callable $audit = null,
        ?callable $today = null, ?callable $now = null, $pdf = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->orders = $orders;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->pdf = $pdf;
        $this->control = new UniversityBudgetControl($model, $workflow, $audit, $this->today, $this->now, $scopes);
    }

    /** @return array<string, callable> listener for uni_proc_award */
    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_proc_award' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, null, $today, $now))->decideAward($branchId, $id, $status, $instanceId);
            },
        ];
    }

    // -------------------------------------------------------------------- bids

    /** Bids with their EMD position, technical results and prices (prices exist only once entered). */
    public function bids(array $actor, int $tenderId): array
    {
        $this->assertReady($actor);
        $t = $this->requireTender($actor['branch_id'], $tenderId);
        $this->assertTenderReader($actor, $t);

        return $this->presentBids($t);
    }

    /** {vendor_id, received_at, withdrawn_at?, remarks?} purchase office, after the opening time and before the opening is signed (M8c-Q2, Q3). */
    public function createBid(array $actor, int $tenderId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $id = $this->model->transaction(function () use ($actor, $branch, $tenderId, $input) {
            $t = $this->lockForBids($branch, $tenderId);
            $vendorId = self::id($input['vendor_id'] ?? null);
            $row = $this->bidFields($t, $input, null);
            $this->checkBidder($branch, $t, $vendorId, $row['received_at']);
            if ($this->model->vendorHasBid($tenderId, (int) $vendorId)) {
                throw UniversityException::conflict('This vendor already has a bid on the tender.', 'DUPLICATE_BID');
            }
            $id = $this->model->insertBid($row + ['fk_branchID' => $branch, 'tender_id' => $tenderId, 'vendor_id' => $vendorId, 'created_by' => $actor['id'],
                'is_mse' => $this->isMse((int) $vendorId, substr($t['closing_at'], 0, 10)) ? 1 : 0,
                'valid_till' => (new DateTimeImmutable(substr($t['closing_at'], 0, 10)))->modify('+' . (int) $t['bid_validity_days'] . ' days')->format('Y-m-d')]);
            $this->model->clearSignoffs($tenderId, 'opening');

            return $id;
        });
        $this->log($actor, 'CREATE', $tenderId, [], ['bid_id' => $id] + $input, 'Tender bid entered');

        return $this->bid($actor, $tenderId, $id);
    }

    /** {received_at?, withdrawn_at?, remarks?} until the opening is signed. */
    public function updateBid(array $actor, int $tenderId, int $bidId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($branch, $tenderId, $bidId, $input) {
            $t = $this->lockForBids($branch, $tenderId);
            $b = $this->requireBid($tenderId, $bidId, true);
            $row = $this->bidFields($t, $input, $b);
            $this->checkBidder($branch, $t, (int) $b['vendor_id'], $row['received_at']);
            $this->model->updateBid($bidId, $row);
            $this->model->clearSignoffs($tenderId, 'opening');
        });
        $this->log($actor, 'UPDATE', $tenderId, [], ['bid_id' => $bidId] + $input, 'Tender bid changed');

        return $this->bid($actor, $tenderId, $bidId);
    }

    /** {withdrawn_at} the bidder withdrew before closing (recorded from the opening record). */
    public function withdrawBid(array $actor, int $tenderId, int $bidId, array $input): array
    {
        if (($input['withdrawn_at'] ?? null) === null || $input['withdrawn_at'] === '') {
            throw UniversityException::validation(['withdrawn_at' => 'Withdrawn at is required.']);
        }

        return $this->updateBid($actor, $tenderId, $bidId, ['withdrawn_at' => $input['withdrawn_at']]);
    }

    /** A bid entered by mistake, before the opening is signed and while it has no EMD on record. */
    public function deleteBid(array $actor, int $tenderId, int $bidId): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($branch, $tenderId, $bidId) {
            $this->lockForBids($branch, $tenderId);
            $this->requireBid($tenderId, $bidId, true);
            if ($this->model->securities($branch, ['bid_id' => $bidId, 'statuses' => ['recorded', 'held', 'returned', 'forfeited', 'invoked', 'exempt']]) !== []) {
                throw UniversityException::conflict('This bid has an EMD on record; cancel the EMD first.', 'HAS_SECURITY');
            }
            $this->model->deleteBid($bidId);
            $this->model->clearSignoffs($tenderId, 'opening');
        });
        $this->log($actor, 'DELETE', $tenderId, ['bid_id' => $bidId], [], 'Tender bid removed');

        return $this->bids($actor, $tenderId);
    }

    /** {extended_till} the bidder agreed to extend the bid validity (letter uploaded as kind extension). */
    public function extendValidity(array $actor, int $tenderId, int $bidId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $till = $this->date($input['extended_till'] ?? null, 'extended_till', $errors, true, 'Extended till');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($branch, $tenderId, $bidId, $till) {
            $t = $this->requireTender($branch, $tenderId, true);
            if (in_array($t['status'], array_merge(self::$CLOSED_TENDER, ['completed']), true)) {
                throw UniversityException::conflict('This tender is ' . $t['status'] . '.', 'INVALID_STATUS');
            }
            $b = $this->requireBid($tenderId, $bidId, true);
            if ($till <= ($b['extended_till'] ?? $b['valid_till'])) {
                throw UniversityException::validation(['extended_till' => 'The bid is already valid till ' . ($b['extended_till'] ?? $b['valid_till']) . '.']);
            }
            $this->model->updateBid($bidId, ['extended_till' => $till]);
        });
        $this->log($actor, 'UPDATE', $tenderId, [], ['bid_id' => $bidId, 'extended_till' => $till], 'Bid validity extended');

        return $this->bid($actor, $tenderId, $bidId);
    }

    // --------------------------------------------------------------- committee

    /** {has_interest, note?} the member's conflict-of-interest declaration for a stage, once the bidders are known (M8c-Q4). */
    public function declare(array $actor, int $tenderId, string $stage, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $interest = self::bool($input['has_interest'] ?? null);
        $errors = [];
        $note = $this->text($input['note'] ?? null, 500, 'note', $errors, $interest === 1, 'What the interest is');
        if (!array_key_exists('has_interest', $input)) {
            $errors['has_interest'] = 'Say whether you have an interest in any bidder.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $tenderId, $stage, $interest, $note) {
            $t = $this->requireTender($branch, $tenderId, true);
            $m = $this->stageMember($actor, $t, $stage);
            if (!in_array($t['status'], ['published', 'opened', 'evaluated'], true) || ($this->now)() < $t['opening_at']) {
                throw UniversityException::conflict('Declarations are made once the bids are opened (' . $t['opening_at'] . ').', 'NOT_OPENED');
            }
            if ($t[$stage . '_signed_at'] !== null) {
                throw UniversityException::conflict('The ' . $stage . ' stage is already signed.', 'STAGE_SIGNED');
            }
            $this->model->updateMember((int) $m['id'], ['declared_at' => ($this->now)(), 'has_interest' => $interest, 'interest_note' => $interest ? $note : null]);
            if ($interest) {
                $this->model->clearSignoffs($tenderId, $stage);
            }
        });
        $this->log($actor, 'UPDATE', $tenderId, [], ['stage' => $stage, 'has_interest' => (bool) $interest, 'note' => $note], 'Conflict-of-interest declaration');

        return $this->stage($actor, $tenderId);
    }

    /** The member signs the record of the stage; the stage is final when every member has signed (M8c-Q4). */
    public function sign(array $actor, int $tenderId, string $stage): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $done = $this->model->transaction(function () use ($actor, $branch, $tenderId, $stage) {
            $t = $this->requireTender($branch, $tenderId, true);
            $m = $this->stageMember($actor, $t, $stage);
            if ($m['declared_at'] === null) {
                throw UniversityException::conflict('Declare first that you have no interest in any bidder.', 'DECLARATION_NEEDED');
            }
            if ((int) $m['has_interest'] === 1) {
                throw UniversityException::conflict('You declared an interest in a bidder, so you cannot sign; the purchase office must replace you on the committee.', 'CONFLICT_DECLARED');
            }
            $this->assertStageReady($t, $stage);
            $this->model->sign((int) $m['id'], ($this->now)());
            $members = $this->model->members($tenderId, $stage);
            $min = (int) $this->tenderSettings($branch)['tender_min_members'];
            $conveners = array_filter($members, static fn ($x) => $x['member_role'] === 'convener');
            $unsigned = array_filter($members, static fn ($x) => $x['signed_at'] === null);
            if ($unsigned !== [] || count($members) < $min || count($conveners) !== 1 || array_map(static fn ($x) => (int) $x['staff_id'], $members) === [(int) $t['created_by']]) {
                return false;
            }
            $this->model->updateTender($tenderId, [$stage . '_signed_at' => ($this->now)(), 'status' => self::$STAGE_STATUS[$stage]]);

            return true;
        });
        $this->log($actor, 'UPDATE', $tenderId, [], ['stage' => $stage, 'signed' => true, 'stage_final' => $done], $done ? 'Tender stage signed by all' : 'Tender stage signed');

        return $this->stage($actor, $tenderId);
    }

    /** Committee and stage status. */
    public function stage(array $actor, int $tenderId): array
    {
        $this->assertReady($actor);
        $t = $this->requireTender($actor['branch_id'], $tenderId);
        $this->assertTenderReader($actor, $t);

        return ['tender_id' => $tenderId, 'status' => $t['status'], 'stages' => $this->stageSummary($t)];
    }

    // ------------------------------------------------------------- evaluation

    /**
     * {results: [{criterion_id, result: pass|fail, remarks?}], reject_reason?} by the convener of the technical stage (two covers) or the
     * financial stage (one cover). A fail on any criterion, or a reject reason (e.g. no EMD), disqualifies the bid (M8c-Q6).
     */
    public function saveEvaluation(array $actor, int $tenderId, int $bidId, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch, $tenderId, $bidId, $input) {
            $t = $this->requireTender($branch, $tenderId, true);
            $stage = self::evaluationStage($t);
            $this->assertConvener($actor, $t, $stage);
            if ($t['status'] !== 'opened') {
                throw UniversityException::conflict($t['status'] === 'published' ? 'Sign the bid opening first.' : 'The evaluation is already signed (tender ' . $t['status'] . ').', 'INVALID_STATUS');
            }
            $b = $this->requireBid($tenderId, $bidId, true);
            if ($b['receipt_status'] !== 'valid') {
                throw UniversityException::conflict('A ' . $b['receipt_status'] . ' bid is not evaluated.', 'BID_NOT_VALID');
            }
            $criteria = array_column($this->model->criteria($tenderId), null, 'id');
            $errors = [];
            $rows = [];
            $failed = [];
            foreach (is_array($input['results'] ?? null) ? array_values($input['results']) : [] as $i => $r) {
                $cid = is_array($r) ? self::id($r['criterion_id'] ?? null) : null;
                if ($cid === null || !isset($criteria[$cid]) || isset($rows[$cid])) {
                    $errors["results.$i.criterion_id"] = 'Criterion of this tender, once each.';
                    continue;
                }
                $result = $r['result'] ?? null;
                if (!in_array($result, ['pass', 'fail'], true)) {
                    $errors["results.$i.result"] = 'Result: pass or fail.';
                    continue;
                }
                $remarks = $this->text($r['remarks'] ?? null, 500, "results.$i.remarks", $errors, $result === 'fail', 'Why it failed');
                $rows[$cid] = ['criterion_id' => $cid, 'result' => $result, 'remarks' => $remarks, 'recorded_by' => $actor['id'], 'recorded_at' => ($this->now)()];
                if ($result === 'fail') {
                    $failed[] = $criteria[$cid]['criterion'] . ': ' . $remarks;
                }
            }
            if ($errors === [] && count($rows) !== count($criteria)) {
                $errors['results'] = 'Give a result for each of the ' . count($criteria) . ' criteria.';
            }
            $reject = $this->text($input['reject_reason'] ?? null, 500, 'reject_reason', $errors, false, 'Reject reason');
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            if ($reject !== null) {
                $failed[] = $reject;
            }
            $this->model->replaceEvaluations($bidId, array_values($rows));
            $this->model->updateBid($bidId, ['technical_result' => $failed === [] ? 'qualified' : 'disqualified', 'disqualify_reason' => $failed === [] ? null : mb_substr(implode('; ', $failed), 0, 1000)]);
            if ($failed !== [] && $b['financial_entered_at'] !== null) {
                $this->model->replaceBidLines($bidId, []);
                $this->model->updateBid($bidId, ['financial_entered_at' => null, 'bid_total' => null, 'cost_total' => null, 'lines_quoted' => 0]);
                $this->rankTender($t);
            }
            $this->model->clearSignoffs($tenderId, $stage);
            $this->dropRecommendation($t);
        });
        $this->log($actor, 'UPDATE', $tenderId, [], ['bid_id' => $bidId] + $input, 'Bid evaluated');

        return $this->bid($actor, $tenderId, $bidId);
    }

    /**
     * {lines: [{tender_line_id, rate, discount_amount?, gst_rate, gst_type}]} prices of a bid, by the financial convener (M8c-Q7). Two covers:
     * only after the technical stage is signed and only for a qualified bid. Overall evaluation needs every line priced.
     */
    public function saveFinancial(array $actor, int $tenderId, int $bidId, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch, $tenderId, $bidId, $input) {
            $t = $this->lockFinancial($actor, $branch, $tenderId);
            $b = $this->requireBid($tenderId, $bidId, true);
            if ($b['receipt_status'] !== 'valid') {
                throw UniversityException::conflict('A ' . $b['receipt_status'] . ' bid is not evaluated.', 'BID_NOT_VALID');
            }
            if ($b['technical_result'] === 'disqualified' || ($t['bid_system'] === 'two' && $b['technical_result'] !== 'qualified')) {
                throw UniversityException::conflict('Prices are entered only for bids that qualified' . ($b['disqualify_reason'] ? ' (' . $b['disqualify_reason'] . ')' : '') . '.', 'BID_DISQUALIFIED');
            }
            $tenderLines = array_column($this->model->tenderLines($tenderId), null, 'id');
            $value = $input['lines'] ?? null;
            if (!is_array($value) || $value === [] || count($value) > self::MAX_LINES) {
                throw UniversityException::validation(['lines' => 'Send the prices of 1 to ' . count($tenderLines) . ' lines.']);
            }
            $errors = [];
            $rows = [];
            $total = 0;
            $cost = 0;
            foreach (array_values($value) as $i => $l) {
                $f = "lines.$i.";
                $lid = is_array($l) ? self::id($l['tender_line_id'] ?? null) : null;
                if ($lid === null || !isset($tenderLines[$lid]) || isset($rows[$lid])) {
                    $errors[$f . 'tender_line_id'] = 'Line of this tender, once each.';
                    continue;
                }
                $rate = $this->amountIn($l['rate'] ?? null, $f . 'rate', $errors, false, 'Rate');
                $discount = self::moneyOrZero($l['discount_amount'] ?? null);
                $gstType = $l['gst_type'] ?? 'intra';
                $gstRate = self::paise($l['gst_rate'] ?? '0');
                if ($discount === null) {
                    $errors[$f . 'discount_amount'] = 'Discount: 0 or more, with up to 2 decimals.';
                }
                if (!in_array($gstType, UniversityPurchaseOrderService::GST_TYPES, true)) {
                    $errors[$f . 'gst_type'] = 'GST type: intra (CGST + SGST), inter (IGST) or none.';
                }
                if ($gstRate === null || $gstRate > 4000 || ($gstType === 'none' && $gstRate > 0)) {
                    $errors[$f . 'gst_rate'] = 'GST rate: 0 to 40 % (0 when GST type is none).';
                }
                if ($rate === null || $discount === null || $gstRate === null || isset($errors[$f . 'gst_type'])) {
                    continue;
                }
                $tl = $tenderLines[$lid];
                $a = self::lineAmounts(self::dbMilli($tl['quantity']), $rate, $discount, $gstRate, $gstType, (int) $tl['gst_credit'] === 1);
                if ($discount > $a['basic_amount']) {
                    $errors[$f . 'discount_amount'] = 'Discount cannot be more than the line amount.';
                    continue;
                }
                $total += $a['line_total'];
                $cost += $a['cost_amount'];
                $rows[$lid] = ['tender_line_id' => $lid, 'rate' => self::rupees($rate), 'gst_rate' => self::rupees($gstRate), 'gst_type' => $gstType] + array_map(static fn ($v) => self::rupees($v), $a);
            }
            if ($errors === [] && $t['evaluation_basis'] === 'overall' && count($rows) !== count($tenderLines)) {
                $errors['lines'] = 'Overall evaluation: enter the price of every line (' . count($tenderLines) . ').';
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            if ($this->model->bidLineOnAward($bidId)) {
                throw UniversityException::conflict('This bid is on an award; its prices cannot change.', 'ON_AWARD');
            }
            $this->model->replaceBidLines($bidId, array_values($rows));
            $this->model->updateBid($bidId, ['bid_total' => self::rupees($total), 'cost_total' => self::rupees($cost), 'lines_quoted' => count($rows), 'financial_entered_at' => ($this->now)(),
                'negotiation_reason' => null]);
            $this->rankTender($t);
            $this->model->clearSignoffs($tenderId, 'financial');
            $this->dropRecommendation($t);
        });
        $this->log($actor, 'UPDATE', $tenderId, [], ['bid_id' => $bidId, 'prices' => $input['lines'] ?? null], 'Bid prices entered');

        return $this->bid($actor, $tenderId, $bidId);
    }

    /** {reason, lines: [{tender_line_id, rate}]} a lower rate agreed with L1 only (CVC guidelines, M8c-Q8). */
    public function negotiate(array $actor, int $tenderId, int $bidId, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason for negotiating');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $tenderId, $bidId, $input, $reason) {
            $t = $this->lockFinancial($actor, $branch, $tenderId);
            $b = $this->requireBid($tenderId, $bidId, true);
            if ($t['evaluation_basis'] === 'overall' && (int) $b['overall_rank'] !== 1) {
                throw UniversityException::conflict('Negotiation is held only with the L1 bidder.', 'NOT_L1');
            }
            $lines = array_column($this->model->bidLines([$bidId])[$bidId], null, 'tender_line_id');
            $errors = [];
            $changes = [];
            foreach (is_array($input['lines'] ?? null) ? array_values($input['lines']) : [] as $i => $l) {
                $lid = is_array($l) ? self::id($l['tender_line_id'] ?? null) : null;
                $bl = $lid === null ? null : ($lines[$lid] ?? null);
                if ($bl === null || isset($changes[$lid])) {
                    $errors["lines.$i.tender_line_id"] = 'A line this bid priced, once each.';
                    continue;
                }
                if ($t['evaluation_basis'] === 'item' && (int) $bl['line_rank'] !== 1) {
                    throw UniversityException::conflict('Line ' . $bl['line_no'] . ': negotiation is held only with the L1 bidder of the line.', 'NOT_L1');
                }
                $rate = self::paise($l['rate'] ?? null);
                if ($rate === null || $rate >= self::dbPaise($bl['rate'])) {
                    $errors["lines.$i.rate"] = 'The negotiated rate must be lower than the quoted ' . $bl['rate'] . '.';
                    continue;
                }
                $changes[$lid] = [(int) $bl['id'], self::rupees($rate)];
            }
            if ($errors === [] && $changes === []) {
                $errors['lines'] = 'Give at least one negotiated rate.';
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            foreach ($changes as [$lineId, $rate]) {
                $this->model->updateBidLine($lineId, ['negotiated_rate' => $rate]);
            }
            $this->model->updateBid($bidId, ['negotiation_reason' => $reason]);
            $this->model->clearSignoffs($tenderId, 'financial');
            $this->dropRecommendation($t);
        });
        $this->log($actor, 'UPDATE', $tenderId, [], ['bid_id' => $bidId, 'negotiated' => $input['lines'] ?? null, 'reason' => $reason], 'Rate negotiated with L1');

        return $this->bid($actor, $tenderId, $bidId);
    }

    // --------------------------------------------------- comparative statement

    /** Comparative statement (M8c-Q7): every bid with EMD, technical result, prices, ranks and flags; warnings for L1 above estimate and few bids. */
    public function comparative(array $actor, int $tenderId): array
    {
        $this->assertReady($actor);
        $t = $this->requireTender($actor['branch_id'], $tenderId);
        $this->assertTenderReader($actor, $t);

        return $this->statement($t);
    }

    /** @return array{filename:string, pdf:string} */
    public function comparativePdf(array $actor, int $tenderId): array
    {
        $this->assertReady($actor);
        if ($this->pdf === null) {
            throw new RuntimeException('PDF rendering is not configured.');
        }
        $t = $this->requireTender($actor['branch_id'], $tenderId);
        $this->assertTenderReader($actor, $t);
        $s = $this->statement($t);
        $e = static fn ($v) => self::esc($v);
        $head = '<tr><th>Line</th><th>Qty</th><th>Estimate</th>';
        foreach ($s['bids'] as $b) {
            $head .= '<th>' . $e($b['vendor_name']) . ($b['is_mse'] ? ' (MSE)' : '') . '</th>';
        }
        $rows = '';
        foreach ($s['lines'] as $l) {
            $rows .= '<tr><td>' . (int) $l['line_no'] . '. ' . $e($l['description']) . '</td><td class="r">' . $e($l['quantity']) . '</td><td class="r">' . $e($l['estimated_amount']) . '</td>';
            foreach ($s['bids'] as $b) {
                $p = $b['prices'][$l['id']] ?? null;
                $rows .= '<td class="r">' . ($p === null ? '—' : $e($p['rate']) . ($p['negotiated_rate'] ? ' → ' . $e($p['negotiated_rate']) : '') . '<br>' . $e($p['cost_amount'])
                    . ($p['line_rank'] ? ' <b>L' . (int) $p['line_rank'] . '</b>' : '') . ($p['tie_flag'] ? ' <span class="flag">tie</span>' : '') . ($p['mse_flag'] ? ' <span class="flag">MSE ≤ L1+15%</span>' : '')) . '</td>';
            }
            $rows .= '</tr>';
        }
        $foot = '<tr><td colspan="3"><b>Cost to the university</b></td>';
        $status = '<tr><td colspan="3">Bid / EMD / technical</td>';
        foreach ($s['bids'] as $b) {
            $foot .= '<td class="r"><b>' . $e($b['cost_total'] ?? '—') . '</b>' . ($b['overall_rank'] ? ' <b>L' . (int) $b['overall_rank'] . '</b>' : '') . ($b['tie_flag'] ? ' <span class="flag">tie</span>' : '')
                . ($b['mse_flag'] ? ' <span class="flag">MSE ≤ L1+15%</span>' : '') . '</td>';
            $status .= '<td>' . $e($b['receipt_status']) . ' / ' . $e($b['emd']) . ' / ' . $e($b['technical_result']) . ($b['disqualify_reason'] ? '<br><small>' . $e($b['disqualify_reason']) . '</small>' : '') . '</td>';
        }
        $warnings = $s['warnings'] === [] ? '' : '<h2>Notes</h2><ul>' . implode('', array_map(static fn ($w) => '<li>' . self::esc($w) . '</li>', $s['warnings'])) . '</ul>';
        $signs = '';
        foreach ($this->stageSummary($t)['financial']['members'] ?? [] as $m) {
            $signs .= '<tr><td>' . $e($m['name']) . ' (' . $e($m['role']) . ')</td><td>' . ($m['signed_at'] ? 'Signed ' . $e($m['signed_at']) : 'Not signed') . '</td></tr>';
        }
        $body = '<table class="n"><tr><td><b>Tender</b> ' . $e($t['tender_no']) . ' — ' . $e($t['title']) . '<br><b>Evaluation</b> ' . ($t['evaluation_basis'] === 'item' ? 'item-wise' : 'overall')
            . ', cost to the university (total less claimable GST)</td><td><b>Estimate</b> ' . $e($t['estimated_value']) . '<br><b>Opened</b> ' . $e($t['opening_signed_at']) . '</td></tr></table><br>'
            . '<table>' . $head . '</tr>' . $rows . $foot . '</tr>' . $status . '</tr></table>' . $warnings
            . ($signs !== '' ? '<h2>Financial committee</h2><table>' . $signs . '</table>' : '');

        return ['filename' => preg_replace('/[^A-Za-z0-9_-]+/', '-', $t['tender_no']) . '-CS.pdf', 'pdf' => $this->pdf->render($this->pdfPage($actor['branch_id'], 'COMPARATIVE STATEMENT', $body))];
    }

    // ------------------------------------------------------------------ award

    /**
     * {awards: [{bid_id, lines?: [{tender_line_id, quantity?, rate?}], not_l1_reason?}], few_bids_reason?} the committee recommendation,
     * recorded by the financial convener (M8c-Q8, Q9). Overall evaluation: one bid takes every line. Item-wise: each line to a bid that priced it.
     * The rate is the quoted (or negotiated) rate or lower (e.g. an MSE matching L1). Not L1 needs a reason; too few valid bids need a reason.
     */
    public function recommend(array $actor, int $tenderId, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch, $tenderId, $input) {
            $t = $this->lockFinancial($actor, $branch, $tenderId);
            $bids = array_column($this->model->bids($tenderId), null, 'id');
            $bidLines = $this->model->bidLines(array_keys($bids));
            $tenderLines = array_column($this->model->tenderLines($tenderId), null, 'id');
            $valid = array_filter($bids, fn ($b) => self::bidInRace($t, $b) && $b['financial_entered_at'] !== null);
            $errors = [];
            $fewReason = $this->text($input['few_bids_reason'] ?? null, 500, 'few_bids_reason', $errors, count($valid) < $this->minBids($t),
                'Only ' . count($valid) . ' valid bid(s) (at least ' . $this->minBids($t) . ' expected): reason for going ahead');
            $items = is_array($input['awards'] ?? null) ? array_values($input['awards']) : [];
            if ($items === [] || ($t['evaluation_basis'] === 'overall' && count($items) !== 1)) {
                $errors['awards'] = $t['evaluation_basis'] === 'overall' ? 'Overall evaluation: recommend one bid for the whole tender.' : 'Recommend at least one bid.';
            }
            $awards = [];
            $awardedQty = [];
            foreach ($items as $i => $a) {
                $f = "awards.$i.";
                $bidId = is_array($a) ? self::id($a['bid_id'] ?? null) : null;
                $b = $bidId === null ? null : ($valid[$bidId] ?? null);
                if ($b === null || isset($awards[$bidId])) {
                    $errors[$f . 'bid_id'] = 'A valid, priced bid of this tender, once each.';
                    continue;
                }
                $priced = array_column($bidLines[$bidId], null, 'tender_line_id');
                $want = $t['evaluation_basis'] === 'overall' && !isset($a['lines']) ? array_map(static fn ($id) => ['tender_line_id' => $id], array_keys($tenderLines))
                    : (is_array($a['lines'] ?? null) ? array_values($a['lines']) : []);
                if ($want === []) {
                    $errors[$f . 'lines'] = 'Name the lines awarded to this bid.';
                    continue;
                }
                $lines = [];
                $l1 = $t['evaluation_basis'] === 'overall' ? (int) $b['overall_rank'] === 1 : true;
                $sum = ['taxable' => 0, 'total' => 0, 'cost' => 0];
                foreach ($want as $j => $w) {
                    $lf = $f . "lines.$j.";
                    $lid = is_array($w) ? self::id($w['tender_line_id'] ?? null) : null;
                    $bl = $lid === null ? null : ($priced[$lid] ?? null);
                    if ($bl === null || isset($lines[$lid])) {
                        $errors[$lf . 'tender_line_id'] = 'A line this bid priced, once each.';
                        continue;
                    }
                    $tl = $tenderLines[$lid];
                    $full = self::dbMilli($tl['quantity']);
                    $qty = ($w['quantity'] ?? null) === null || $w['quantity'] === '' ? $full : self::milli($w['quantity']);
                    $offered = self::dbPaise($bl['negotiated_rate'] ?? $bl['rate']);
                    $rate = ($w['rate'] ?? null) === null || $w['rate'] === '' ? $offered : self::paise($w['rate']);
                    if ($qty === null || $qty > $full) {
                        $errors[$lf . 'quantity'] = 'Quantity: more than 0 and at most ' . $tl['quantity'] . '.';
                        continue;
                    }
                    if ($rate === null || $rate > $offered) {
                        $errors[$lf . 'rate'] = 'The awarded rate cannot be above the bid rate ' . self::rupees($offered) . '.';
                        continue;
                    }
                    $awardedQty[$lid] = ($awardedQty[$lid] ?? 0) + $qty;
                    if ($awardedQty[$lid] > $full) {
                        $errors[$lf . 'quantity'] = 'Line ' . $tl['line_no'] . ' is awarded for more than its ' . $tl['quantity'] . '.';
                        continue;
                    }
                    if ($t['evaluation_basis'] === 'item' && (int) $bl['line_rank'] !== 1) {
                        $l1 = false;
                    }
                    $discount = self::mulDiv(self::dbPaise($bl['discount_amount']), $qty, $full);
                    $x = self::lineAmounts($qty, $rate, $discount, self::dbPaise($bl['gst_rate']), $bl['gst_type'], (int) $tl['gst_credit'] === 1);
                    $sum['taxable'] += $x['taxable_amount'];
                    $sum['total'] += $x['line_total'];
                    $sum['cost'] += $x['cost_amount'];
                    $lines[$lid] = ['tender_line_id' => $lid, 'bid_line_id' => (int) $bl['id'], 'quantity' => self::qtyText($qty), 'rate' => self::rupees($rate), 'gst_rate' => $bl['gst_rate'],
                        'gst_type' => $bl['gst_type'], 'line_rank' => $bl['line_rank']] + array_map(static fn ($v) => self::rupees($v), $x);
                }
                $reason = $this->text($a['not_l1_reason'] ?? null, 500, $f . 'not_l1_reason', $errors, !$l1, 'The recommended bid is not L1: reason');
                $pct = self::paise($t['performance_security_pct']);
                $awards[$bidId] = [['bid_id' => $bidId, 'vendor_id' => (int) $b['vendor_id'], 'taxable_value' => self::rupees($sum['taxable']), 'award_value' => self::rupees($sum['total']),
                    'cost_value' => self::rupees($sum['cost']), 'is_l1' => $l1 ? 1 : 0, 'not_l1_reason' => $l1 ? null : $reason, 'performance_security_pct' => $t['performance_security_pct'],
                    'performance_security_amount' => self::rupees(self::mulDiv($sum['total'], (int) $pct, 10000))], array_values($lines)];
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $this->dropRecommendation($t);
            foreach ($awards as [$row, $lines]) {
                $this->model->insertAward($row + ['fk_branchID' => $branch, 'tender_id' => $tenderId, 'status' => 'recommended', 'recommended_by' => $actor['id'], 'recommended_at' => ($this->now)()], $lines);
            }
            $this->model->updateTender($tenderId, ['few_bids_reason' => $fewReason]);
            $this->model->clearSignoffs($tenderId, 'financial');
        });
        $this->log($actor, 'UPDATE', $tenderId, [], ['recommendation' => $input], 'Tender recommendation recorded');

        return $this->comparative($actor, $tenderId);
    }

    /** The purchase office sends the signed recommendation into uni_proc_award (or resubmits a returned one). Returns warnings (bid validity). */
    public function submitAward(array $actor, int $tenderId): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $warnings = $this->model->transaction(function () use ($actor, $branch, $tenderId) {
            $t = $this->requireTender($branch, $tenderId, true);
            if ($t['status'] !== 'recommended') {
                throw UniversityException::conflict('The recommendation must be signed by the financial committee first (tender ' . $t['status'] . ').', 'INVALID_STATUS');
            }
            $awards = $this->model->awards($tenderId, ['recommended', 'returned']);
            if ($awards === []) {
                throw UniversityException::conflict('Record the recommendation first.', 'NO_RECOMMENDATION');
            }
            $warnings = $this->awardChecks($branch, $t, $awards);
            $total = self::rupees(array_sum(array_map(static fn ($a) => self::dbPaise($a['award_value']), $awards)));
            if ($t['award_approval_status'] === 'returned') {
                $this->workflow->resubmit($actor, (int) $t['award_workflow_instance_id'], ['amount' => $total]);
            } else {
                $this->workflow->submit($actor, ['document_type' => 'uni_proc_award', 'document_id' => $tenderId, 'org_unit_id' => $this->rootUnit($branch), 'amount' => $total,
                    'document_ref' => $t['tender_no'] . ' award'], true);
            }
            $this->model->updateAwards($tenderId, ['recommended', 'returned'], ['status' => 'pending']);

            return $warnings;
        });
        $this->log($actor, 'UPDATE', $tenderId, [], ['award' => 'pending', 'warnings' => $warnings], 'Tender award sent for approval');

        return $this->comparative($actor, $tenderId) + ['warnings_on_submit' => $warnings];
    }

    /** @return array{filename:string, pdf:string} Letter of award to the vendor (approved awards). */
    public function awardLetter(array $actor, int $tenderId, int $awardId): array
    {
        $this->assertReady($actor);
        if ($this->pdf === null) {
            throw new RuntimeException('PDF rendering is not configured.');
        }
        $t = $this->requireTender($actor['branch_id'], $tenderId);
        $this->assertTenderReader($actor, $t);
        $a = $this->model->award($tenderId, $awardId);
        if ($a === null) {
            throw UniversityException::notFound('Award not found.');
        }
        if ($a['status'] !== 'approved') {
            throw UniversityException::conflict('The award letter is issued after the award is approved (this one is ' . $a['status'] . ').', 'INVALID_STATUS');
        }
        $e = static fn ($v) => self::esc($v);
        $vendor = $this->model->vendor((int) $a['vendor_id']) ?? [];
        $rows = '';
        foreach ($this->model->awardLines([$awardId])[$awardId] as $l) {
            $rows .= '<tr><td>' . (int) $l['line_no'] . '</td><td>' . $e($l['description']) . '</td><td class="r">' . $e($l['quantity']) . ' ' . $e($l['unit_name']) . '</td><td class="r">'
                . $e($l['rate']) . '</td><td class="r">' . $e($l['discount_amount']) . '</td><td class="r">' . $e($l['gst_rate']) . ' %</td><td class="r">' . $e($l['line_total']) . '</td></tr>';
        }
        $body = '<table class="n"><tr><td><b>Letter No.</b> ' . $e($t['tender_no']) . '/A' . (int) $a['award_seq'] . '<br><b>Date</b> ' . $e($a['letter_date']) . '</td><td><b>To</b> '
            . $e($vendor['name'] ?? '') . '<br>' . nl2br($e($vendor['address'] ?? '')) . ($vendor['gst'] ?? '' ? '<br>GSTIN ' . $e($vendor['gst']) : '') . '</td></tr></table>'
            . '<p>With reference to your bid for tender ' . $e($t['tender_no']) . ' (' . $e($t['title']) . '), the competent authority has accepted it for the following:</p>'
            . '<table><tr><th>#</th><th>Item</th><th>Quantity</th><th>Rate</th><th>Discount</th><th>GST</th><th>Amount</th></tr>' . $rows
            . '<tr><td colspan="6" class="r"><b>Total (₹)</b></td><td class="r"><b>' . $e($a['award_value']) . '</b></td></tr></table>'
            . (self::dbPaise($a['performance_security_amount']) > 0 ? '<p>Please furnish a performance security of ₹' . $e($a['performance_security_amount']) . ' (' . $e($a['performance_security_pct'])
                . ' % of the contract value) within the time in the tender terms. The purchase order follows.</p>' : '<p>The purchase order follows.</p>')
            . '<br><br><div style="text-align:right">Purchase Officer</div>';
        $this->log($actor, 'UPDATE', $tenderId, [], ['award_letter' => $awardId], 'Award letter printed');

        return ['filename' => preg_replace('/[^A-Za-z0-9_-]+/', '-', $t['tender_no']) . '-A' . (int) $a['award_seq'] . '.pdf',
            'pdf' => $this->pdf->render($this->pdfPage($actor['branch_id'], 'LETTER OF AWARD', $body))];
    }

    /**
     * {order_date?, delivery_date?, delivery_place?, payment_terms?, terms?} makes the M8a order draft from an approved award (M8c-Q8):
     * vendor, lines, rates, GST and requisition sources from the award; method and reference from the tender. It then goes through uni_proc_order.
     */
    public function makeOrder(array $actor, int $tenderId, int $awardId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        if ($this->orders === null) {
            throw new RuntimeException('Purchase orders are not configured.');
        }
        $t = $this->requireTender($actor['branch_id'], $tenderId);
        $a = $this->model->award($tenderId, $awardId);
        if ($a === null) {
            throw UniversityException::notFound('Award not found.');
        }
        $lines = [];
        foreach ($this->model->awardLines([$awardId])[$awardId] as $l) {
            $lines[] = ['sources' => [['requisition_line_id' => (int) $l['requisition_line_id'], 'quantity' => $l['quantity']]], 'rate' => $l['rate'], 'discount_amount' => $l['discount_amount'],
                'gst_rate' => $l['gst_rate'], 'gst_type' => $l['gst_type'], 'gst_credit' => (int) $l['gst_credit'] === 1];
        }
        $order = $this->orders->createOrder($actor, array_intersect_key($input, array_flip(['order_date', 'delivery_date', 'delivery_place', 'payment_terms', 'terms']))
            + ['vendor_id' => (int) $a['vendor_id'], 'tender_award_id' => $awardId, 'terms' => $t['terms'], 'lines' => $lines]);
        $this->log($actor, 'UPDATE', $tenderId, [], ['award_id' => $awardId, 'order_id' => $order['id'], 'po_no' => $order['po_no']], 'Order made from tender award');

        return $order;
    }

    // ---------------------------------------------------------------- listener

    /** Listener body for uni_proc_award (document = the tender). */
    public function decideAward(int $branchId, int $tenderId, string $status, int $instanceId): void
    {
        $t = $this->model->tender($branchId, $tenderId, true);
        if ($t === null) {
            return;
        }
        $row = ['award_workflow_instance_id' => $instanceId];
        if ($status === 'approved') {
            $awards = $this->model->awards($tenderId, ['pending']);
            foreach ($awards as $a) {
                if (($problem = $this->vendorProblem($branchId, (int) $a['vendor_id'], ($this->today)())) !== null) {
                    throw UniversityException::conflict($problem . ' The award cannot be approved.', 'VENDOR_NOT_USABLE');
                }
            }
            $this->model->updateAwards($tenderId, ['pending'], ['status' => 'approved', 'approved_at' => ($this->now)(), 'letter_date' => ($this->today)(), 'workflow_instance_id' => $instanceId]);
            $this->model->updateTender($tenderId, $row + ['status' => 'awarded']);

            return;
        }
        if ($status === 'rejected') {
            // The authority did not accept the recommendation: the committee records a new one (or the tender is retendered / cancelled).
            $this->model->updateAwards($tenderId, ['pending'], ['status' => 'rejected', 'workflow_instance_id' => $instanceId]);
            $this->model->clearSignoffs($tenderId, 'financial');
            $this->model->updateTender($tenderId, $row + ['status' => self::financialStatus($t), 'financial_signed_at' => null]);

            return;
        }
        $awardStatus = ['returned' => 'returned', 'cancelled' => 'recommended'][$status] ?? 'pending';
        $this->model->updateAwards($tenderId, ['pending', 'returned', 'recommended'], ['status' => $awardStatus, 'workflow_instance_id' => $instanceId]);
        $this->model->updateTender($tenderId, $row + ['status' => $awardStatus === 'pending' ? 'award_pending' : 'recommended']);
    }

    // ----------------------------------------------------------------- private

    private function bid(array $actor, int $tenderId, int $bidId): array
    {
        foreach ($this->bids($actor, $tenderId) as $b) {
            if ($b['id'] === $bidId) {
                return $b;
            }
        }
        throw UniversityException::notFound('Bid not found.');
    }

    private function requireBid(int $tenderId, int $bidId, bool $forUpdate = false): array
    {
        $b = $bidId > 0 ? $this->model->bid($tenderId, $bidId, $forUpdate) : null;
        if ($b === null) {
            throw UniversityException::notFound('Bid not found.');
        }

        return $b;
    }

    /** Bids are entered after the opening time of a published tender, until the opening is signed (M8c-Q3). */
    private function lockForBids(int $branchId, int $tenderId): array
    {
        $t = $this->requireTender($branchId, $tenderId, true);
        if ($t['status'] !== 'published') {
            throw UniversityException::conflict(in_array($t['status'], ['draft', 'pending', 'returned', 'approved'], true) ? 'The tender is not published yet.'
                : 'The bid opening is already signed (tender ' . $t['status'] . '); bids cannot change.', 'INVALID_STATUS');
        }
        if (($this->now)() < $t['opening_at']) {
            throw UniversityException::conflict('Bids are entered only after the opening time (' . $t['opening_at'] . ').', 'NOT_OPENED');
        }

        return $t;
    }

    /** The financial convener works while prices are open: one cover after opening, two covers after the technical stage, before the recommendation is signed. */
    private function lockFinancial(array $actor, int $branchId, int $tenderId): array
    {
        $t = $this->requireTender($branchId, $tenderId, true);
        $this->assertConvener($actor, $t, 'financial');
        if ($t['status'] === 'recommended' && $t['award_approval_status'] === 'returned') {
            // The authority returned the award: the financial stage opens again, and the committee signs the changed recommendation.
            $this->model->clearSignoffs($tenderId, 'financial');
            $this->model->updateTender($tenderId, ['status' => self::financialStatus($t), 'financial_signed_at' => null]);
            $t = ['status' => self::financialStatus($t), 'financial_signed_at' => null] + $t;
        }
        if ($t['status'] !== self::financialStatus($t)) {
            throw UniversityException::conflict($t['bid_system'] === 'two' && $t['status'] === 'opened' ? 'Prices are entered only after the technical evaluation is signed.'
                : 'Prices and the recommendation are open after the ' . ($t['bid_system'] === 'two' ? 'technical evaluation' : 'opening') . ' is signed and until the recommendation is signed (tender ' . $t['status'] . ').',
                $t['status'] === 'opened' ? 'TECHNICAL_NOT_SIGNED' : 'INVALID_STATUS');
        }

        return $t;
    }

    private function bidFields(array $t, array $input, ?array $current): array
    {
        $errors = [];
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $received = $this->dateTime($pick('received_at'), 'received_at', $errors, true, 'Received at');
        $withdrawn = $this->dateTime($pick('withdrawn_at'), 'withdrawn_at', $errors, false, 'Withdrawn at');
        $remarks = $this->text($pick('remarks'), 500, 'remarks', $errors, false, 'Remarks');
        if ($received !== null && $received > ($this->now)()) {
            $errors['received_at'] = 'A bid cannot be received in the future.';
        }
        if ($withdrawn !== null && $received !== null && ($withdrawn < $received || $withdrawn > $t['closing_at'])) {
            $errors['withdrawn_at'] = 'A bid is withdrawn after it was received and before closing (' . $t['closing_at'] . '); later it is forfeited, not withdrawn.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return ['received_at' => $received, 'withdrawn_at' => $withdrawn, 'remarks' => $remarks,
            'receipt_status' => $withdrawn !== null ? 'withdrawn' : ($received > $t['closing_at'] ? 'late' : 'valid')];
    }

    /** One vendor master (M8c-Q2): a profile in M7 (draft is enough for an open / GeM tender), invited for limited / single, never blacklisted. */
    private function checkBidder(int $branchId, array $t, ?int $vendorId, string $receivedAt): void
    {
        $v = $vendorId === null ? null : $this->model->vendor($vendorId);
        if ($v === null) {
            throw UniversityException::validation(['vendor_id' => 'Vendor not found.']);
        }
        if ($v['profile_status'] === null) {
            throw UniversityException::validation(['vendor_id' => $v['name'] . ' has no university vendor profile; add it in the vendor master first (a draft profile is enough to record the bid).']);
        }
        if (in_array($t['tender_kind'], ['limited', 'single'], true) && !in_array($vendorId, array_map(static fn ($i) => (int) $i['vendor_id'], $this->model->invitees((int) $t['id'])), true)) {
            throw UniversityException::conflict($v['name'] . ' was not invited to this ' . $t['tender_kind'] . ' tender.', 'NOT_INVITED');
        }
        if ($v['profile_status'] === 'blacklisted' || ($b = $this->model->activeBlacklist($branchId, $vendorId, substr($receivedAt, 0, 10))) !== null) {
            throw UniversityException::conflict($v['name'] . ' is blacklisted' . (isset($b) && $b ? ' from ' . $b['from_date'] : '') . '; the bid is refused.', 'VENDOR_BLACKLISTED');
        }
        if (in_array($v['profile_status'], ['rejected', 'inactive', 'suspended'], true)) {
            throw UniversityException::conflict($v['name'] . ' is ' . $v['profile_status'] . ' in the vendor master.', 'VENDOR_NOT_USABLE');
        }
    }

    /** Micro or small enterprise with Udyam valid on the date (MSE policy 2012; medium enterprises are not MSEs). */
    private function isMse(int $vendorId, string $date): bool
    {
        $p = $this->model->vendorProfile($vendorId);

        return $p !== null && in_array($p['msme_category'], ['micro', 'small'], true) && $p['udyam_number'] !== null && ($p['msme_valid_till'] === null || $p['msme_valid_till'] >= $date);
    }

    private function stageMember(array $actor, array $t, string $stage): array
    {
        if (!in_array($stage, self::stagesOf($t), true)) {
            throw UniversityException::validation(['stage' => 'Stage: ' . implode(', ', self::stagesOf($t)) . '.']);
        }
        $m = $this->memberOf($actor, $t, $stage);
        if ($m === null) {
            throw new UniversityException(403, 'Only a member of the ' . $stage . ' committee can do this.', 'FORBIDDEN');
        }

        return $m;
    }

    /** What has to be recorded before a stage can be signed. */
    private function assertStageReady(array $t, string $stage): void
    {
        if ($t[$stage . '_signed_at'] !== null) {
            throw UniversityException::conflict('The ' . $stage . ' stage is already signed.', 'STAGE_SIGNED');
        }
        $members = $this->model->members((int) $t['id'], $stage);
        $min = (int) $this->tenderSettings((int) $t['fk_branchID'])['tender_min_members'];
        if (count($members) < $min || count(array_filter($members, static fn ($m) => $m['member_role'] === 'convener')) !== 1) {
            throw UniversityException::conflict('The ' . $stage . ' committee needs at least ' . $min . ' members and one convener.', 'COMMITTEE_INCOMPLETE');
        }
        if (array_map(static fn ($m) => (int) $m['staff_id'], $members) === [(int) $t['created_by']]) {
            throw UniversityException::conflict('The person who made the tender cannot be the only member.', 'COMMITTEE_INCOMPLETE');
        }
        $need = ['opening' => 'published', 'technical' => 'opened', 'financial' => self::financialStatus($t)][$stage];
        if ($t['status'] !== $need) {
            throw UniversityException::conflict('The ' . $stage . ' stage is signed when the tender is ' . $need . '; it is ' . $t['status'] . '.', 'INVALID_STATUS');
        }
        if ($stage === 'opening' && ($this->now)() < $t['opening_at']) {
            throw UniversityException::conflict('The bids are opened at ' . $t['opening_at'] . '.', 'NOT_OPENED');
        }
        if ($stage === 'technical') {
            foreach ($this->model->bids((int) $t['id']) as $b) {
                if ($b['receipt_status'] === 'valid' && $b['technical_result'] === 'pending') {
                    throw UniversityException::conflict('Evaluate every valid bid first (' . $b['vendor_name'] . ' is not evaluated).', 'EVALUATION_INCOMPLETE');
                }
            }
        }
        if ($stage === 'financial' && $this->model->awards((int) $t['id'], ['recommended', 'returned']) === []) {
            throw UniversityException::conflict('Record the recommendation first (or retender / cancel the tender).', 'NO_RECOMMENDATION');
        }
    }

    /** Prices, evaluation or negotiation changed: a recommendation not yet sent is no longer valid. */
    private function dropRecommendation(array $t): void
    {
        $this->model->updateAwards((int) $t['id'], ['recommended', 'returned'], ['status' => 'cancelled']);
    }

    /** Award vendors usable (M7 approved, not blacklisted); bid validity and estimate warnings. */
    private function awardChecks(int $branchId, array $t, array $awards): array
    {
        $warnings = [];
        $bids = array_column($this->model->bids((int) $t['id']), null, 'id');
        foreach ($awards as $a) {
            if (($problem = $this->vendorProblem($branchId, (int) $a['vendor_id'], ($this->today)())) !== null) {
                throw UniversityException::conflict($problem . ' Approve the bidder in the vendor master before the award.', 'VENDOR_NOT_USABLE');
            }
            $b = $bids[(int) $a['bid_id']];
            $valid = $b['extended_till'] ?? $b['valid_till'];
            if (($this->today)() > $valid) {
                $warnings[] = 'The bid of ' . $b['vendor_name'] . ' was valid till ' . $valid . '; record the bidder\'s validity extension.';
            }
        }

        return array_merge($warnings, $this->statement($t)['warnings']);
    }

    private function statement(array $t): array
    {
        $id = (int) $t['id'];
        $tenderLines = $this->model->tenderLines($id);
        $bids = $this->presentBids($t);
        $warnings = [];
        $valid = array_filter($bids, static fn ($b) => $b['in_race'] && $b['cost_total'] !== null);
        if ($t['status'] !== 'published' && count($valid) < $this->minBids($t)) {
            $warnings[] = 'Only ' . count($valid) . ' valid priced bid(s); at least ' . $this->minBids($t) . ' expected for a ' . $t['tender_kind'] . ' tender'
                . ($t['few_bids_reason'] ? ' (committee: ' . $t['few_bids_reason'] . ')' : '') . '.';
        }
        if ($t['evaluation_basis'] === 'overall') {
            foreach ($bids as $b) {
                if ($b['overall_rank'] === 1 && self::dbPaise($b['cost_total']) > self::dbPaise($t['estimated_value'])) {
                    $warnings[] = 'L1 (' . $b['vendor_name'] . ', ' . $b['cost_total'] . ') is above the estimate ' . $t['estimated_value'] . '; the budget is checked when the order is sent.';
                }
            }
        } else {
            foreach ($tenderLines as $l) {
                foreach ($bids as $b) {
                    $p = $b['prices'][(int) $l['id']] ?? null;
                    if ($p !== null && $p['line_rank'] === 1 && self::dbPaise($p['cost_amount']) > self::dbPaise($l['estimated_amount'])) {
                        $warnings[] = 'Line ' . $l['line_no'] . ': L1 (' . $b['vendor_name'] . ', ' . $p['cost_amount'] . ') is above the estimate ' . $l['estimated_amount'] . '.';
                    }
                }
            }
        }
        foreach ($bids as $b) {
            if ($b['tie_flag'] || array_filter($b['prices'], static fn ($p) => $p['tie_flag']) !== []) {
                $warnings[] = 'Tie at L1 with ' . $b['vendor_name'] . ': the committee chooses with a reason.';
            }
            if ($b['mse_flag'] || array_filter($b['prices'], static fn ($p) => $p['mse_flag']) !== []) {
                $warnings[] = $b['vendor_name'] . ' is an MSE within L1 + 15 %: it may be offered the L1 rate (purchase preference).';
            }
        }
        $awards = $this->model->awards($id);
        $awardLines = $this->model->awardLines(array_map(static fn ($a) => (int) $a['id'], $awards));

        return ['tender_id' => $id, 'tender_no' => $t['tender_no'], 'status' => $t['status'], 'evaluation_basis' => $t['evaluation_basis'], 'estimated_value' => $t['estimated_value'],
            'few_bids_reason' => $t['few_bids_reason'], 'min_bids' => $this->minBids($t),
            'lines' => array_map(static fn ($l) => ['id' => (int) $l['id'], 'line_no' => (int) $l['line_no'], 'description' => $l['description'], 'quantity' => $l['quantity'],
                'estimated_amount' => $l['estimated_amount'], 'gst_credit' => (bool) (int) $l['gst_credit']], $tenderLines),
            'bids' => $bids, 'warnings' => array_values(array_unique($warnings)),
            'awards' => array_map(static fn ($a) => ['id' => (int) $a['id'], 'award_seq' => (int) $a['award_seq'], 'bid_id' => (int) $a['bid_id'], 'vendor_id' => (int) $a['vendor_id'],
                'vendor_name' => $a['vendor_name'], 'status' => $a['status'], 'taxable_value' => $a['taxable_value'], 'award_value' => $a['award_value'], 'cost_value' => $a['cost_value'],
                'is_l1' => (bool) (int) $a['is_l1'], 'not_l1_reason' => $a['not_l1_reason'], 'performance_security_pct' => $a['performance_security_pct'],
                'performance_security_amount' => $a['performance_security_amount'], 'approved_at' => $a['approved_at'], 'letter_date' => $a['letter_date'],
                'order_id' => $a['order_id'] === null ? null : (int) $a['order_id'], 'po_no' => $a['po_no'], 'order_status' => $a['order_status'],
                'lines' => array_map(static fn ($l) => ['tender_line_id' => (int) $l['tender_line_id'], 'line_no' => (int) $l['line_no'], 'quantity' => $l['quantity'], 'rate' => $l['rate'],
                    'discount_amount' => $l['discount_amount'], 'gst_rate' => $l['gst_rate'], 'gst_type' => $l['gst_type'], 'line_total' => $l['line_total'], 'cost_amount' => $l['cost_amount'],
                    'line_rank' => $l['line_rank'] === null ? null : (int) $l['line_rank']], $awardLines[(int) $a['id']])], $awards)];
    }

    private function presentBids(array $t): array
    {
        $bids = $this->model->bids((int) $t['id']);
        $ids = array_map(static fn ($b) => (int) $b['id'], $bids);
        $lines = $this->model->bidLines($ids);
        $evaluations = $this->model->evaluations((int) $t['id']);
        $securities = [];
        foreach ($this->model->securities((int) $t['fk_branchID'], ['tender_id' => (int) $t['id']]) as $s) {
            $securities[(int) $s['bid_id']][] = $s;
        }

        return array_map(function ($b) use ($t, $lines, $evaluations, $securities) {
            $id = (int) $b['id'];
            $prices = [];
            foreach ($lines[$id] as $l) {
                $prices[(int) $l['tender_line_id']] = ['tender_line_id' => (int) $l['tender_line_id'], 'line_no' => (int) $l['line_no'], 'rate' => $l['rate'], 'negotiated_rate' => $l['negotiated_rate'],
                    'discount_amount' => $l['discount_amount'], 'gst_rate' => $l['gst_rate'], 'gst_type' => $l['gst_type'], 'taxable_amount' => $l['taxable_amount'], 'line_total' => $l['line_total'],
                    'cost_amount' => $l['cost_amount'], 'line_rank' => $l['line_rank'] === null ? null : (int) $l['line_rank'], 'tie_flag' => (bool) (int) $l['tie_flag'], 'mse_flag' => (bool) (int) $l['mse_flag']];
            }

            return ['id' => $id, 'bid_seq' => (int) $b['bid_seq'], 'vendor_id' => (int) $b['vendor_id'], 'vendor_name' => $b['vendor_name'], 'vendor_code' => $b['vendor_code'],
                'profile_status' => $b['profile_status'], 'is_mse' => (bool) (int) $b['is_mse'], 'received_at' => $b['received_at'], 'receipt_status' => $b['receipt_status'],
                'withdrawn_at' => $b['withdrawn_at'], 'emd' => $this->emdFlag($t, $securities[$id] ?? []), 'technical_result' => $b['technical_result'], 'disqualify_reason' => $b['disqualify_reason'],
                'in_race' => self::bidInRace($t, $b), 'evaluation' => array_values(array_map(static fn ($e) => ['criterion_id' => (int) $e['criterion_id'], 'result' => $e['result'], 'remarks' => $e['remarks']],
                    $evaluations[$id] ?? [])), 'bid_total' => $b['bid_total'], 'cost_total' => $b['cost_total'], 'lines_quoted' => (int) $b['lines_quoted'],
                'overall_rank' => $b['overall_rank'] === null ? null : (int) $b['overall_rank'], 'tie_flag' => (bool) (int) $b['tie_flag'], 'mse_flag' => (bool) (int) $b['mse_flag'],
                'negotiation_reason' => $b['negotiation_reason'], 'valid_till' => $b['valid_till'], 'extended_till' => $b['extended_till'], 'remarks' => $b['remarks'], 'prices' => $prices];
        }, $bids);
    }
}
