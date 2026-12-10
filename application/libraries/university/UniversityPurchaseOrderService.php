<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityProcurementSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * University purchase orders (module M8a; M8-Q4..Q9).
 *
 * The purchase office builds an order for one vendor (approved in M7, not
 * blacklisted) from approved requisition lines of any unit (central purchase);
 * a requisition line may be ordered in parts. Line amounts: quantity x rate,
 * less discount, plus GST (CGST + SGST or IGST); with gst_credit the GST is
 * not charged to the budget. When sent, the order total must fit the chosen
 * procurement method (value band, fund, quotations, tender / GeM reference
 * and comparative statement).
 *
 * On final approval (M4 uni_proc_order) proc_order_commitments takes what this
 * version orders per requisition line, and each line's M6 commitment becomes
 * approved ordered amount + estimate of the unordered rest (an increase is
 * checked against the budget again). An approved order can be amended before
 * anything is received: the approved version is kept as a snapshot; a
 * rejected or withdrawn amendment restores it. Cancelling an approved order
 * puts each line's budget back to its estimate.
 *
 * Tenders (M8c): a requisition line in a live tender cannot go on a direct
 * order. An order made from an approved tender award (tender_award_id) goes
 * to the awarded vendor with the tender's method and number as reference; the
 * tender stands in for quotations and the comparative statement, and the
 * order can never go above the awarded quantity or rate (also on amendment).
 *
 * Access: the purchase office does everything; the finance office reads.
 */
class UniversityPurchaseOrderService
{
    use UniversityProcurementSupport;

    public const GST_TYPES = ['intra', 'inter', 'none'];
    private const MAX_LINES = 200;
    private const SPLIT_DAYS = 30;

    private string $auditModule = 'UniversityProcurement';
    private $model;
    private ?UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    private UniversityBudgetControl $control;
    private ?string $fileRoot;
    /** @var object|null renderer with render(string $html): string (CertificatePdfService) */
    private $pdf;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?callable $audit = null, ?callable $today = null, ?callable $now = null,
        ?string $fileRoot = null, $pdf = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->fileRoot = $fileRoot;
        $this->pdf = $pdf;
        $this->control = new UniversityBudgetControl($model, $workflow, $audit, $this->today, $this->now, $scopes);
    }

    /** @return array<string, callable> listener for uni_proc_order */
    public static function workflowListeners($model, ?callable $now = null): array
    {
        return [
            'uni_proc_order' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $now): void {
                (new self($model, null, null, null, null, $now))->decideOrder($branchId, $id, $status, $instanceId);
            },
        ];
    }

    // ------------------------------------------------------------------ reads

    /** Filters: status, vendor_id, year_id, q. */
    public function orders(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertReader($actor);
        $where = [];
        foreach (['status', 'q'] as $key) {
            if (is_string($filters[$key] ?? null) && trim($filters[$key]) !== '') {
                $where[$key] = mb_substr(trim($filters[$key]), 0, 60);
            }
        }
        foreach (['vendor_id', 'year_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }

        return array_map(fn ($o) => $this->presentOrder($o, false), $this->model->orders($actor['branch_id'], $where));
    }

    public function order(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertReader($actor);

        return $this->presentOrder($this->requireOrder($actor['branch_id'], $id), true);
    }

    public function versions(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertReader($actor);
        $this->requireOrder($actor['branch_id'], $id);

        return array_map(static fn ($v) => ['version_no' => (int) $v['version_no'], 'reason' => $v['reason'], 'created_by' => (int) $v['created_by'], 'created_at' => $v['created_at'],
            'order' => json_decode((string) $v['snapshot'], true)], $this->model->versions($id));
    }

    // ------------------------------------------------------------------ write

    /**
     * {vendor_id, order_date?, delivery_date?, delivery_place?, payment_terms?, terms?, method_id?, reference_no?, tender_award_id?,
     *  lines: [{sources: [{requisition_line_id, quantity}], rate, discount_amount?, gst_rate, gst_type, gst_credit?, description?}]}
     * With tender_award_id (M8c) the method and the reference come from the tender.
     */
    public function createOrder(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $awardId = null;
        if (($input['tender_award_id'] ?? null) !== null && $input['tender_award_id'] !== '') {
            $awardId = self::id($input['tender_award_id']);
            $award = $awardId === null ? null : $this->model->tenderAward($awardId);
            if ($award === null || (int) $award['tender_branch'] !== $branch) {
                throw UniversityException::notFound('Tender award not found.');
            }
            $date = is_string($input['order_date'] ?? null) && $input['order_date'] !== '' ? $input['order_date'] : ($this->today)();
            $method = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $this->model->methodInForce($branch, $award['tender_method_code'], $date) : null;
            $input = ['method_id' => $method === null ? (int) $award['tender_method_id'] : (int) $method['id'], 'reference_no' => $award['tender_no']] + $input;
        }
        $header = $this->headerFields($branch, $input, null);
        $year = $this->model->yearCovering($branch, $header['order_date']);
        if ($year === null) {
            throw UniversityException::conflict('No financial year covers ' . $header['order_date'] . '.', 'NO_FIN_YEAR');
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $header, $input, $year, $awardId) {
            $award = $awardId === null ? null : $this->lockAward($branch, $awardId, (int) $header['vendor_id']);
            [$lines, $totals] = $this->lineFields($branch, $input['lines'] ?? null, 0, $award === null ? 0 : (int) $award['tender_id']);
            $id = $this->model->insertOrder($header + $totals + ['fk_branchID' => $branch, 'year_id' => (int) $year['id'], 'created_by' => $actor['id'],
                'po_no' => $this->nextNumber($branch, (int) $actor['id'], 'proc_order', $year)]);
            $this->model->replaceOrderLines($id, $lines);
            $this->refreshLines($this->sourceLineIds($lines));
            if ($award !== null) {
                $this->model->linkAwardOrder($awardId, $id, ($this->now)());
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $header + ($awardId === null ? [] : ['tender_award_id' => $awardId]), 'Purchase order created');

        return $this->order($actor, $id);
    }

    /** Same fields as create, while draft or returned (including an amendment draft). */
    public function updateOrder(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $current = $this->requireOrder($branch, $id);
        $header = $this->headerFields($branch, $input, $current);
        $year = $this->model->yearCovering($branch, $header['order_date']);
        if ($year === null || (int) $year['id'] !== (int) $current['year_id']) {
            throw UniversityException::validation(['order_date' => 'The order date must stay in financial year ' . $current['year_code'] . '.']);
        }
        $this->model->transaction(function () use ($branch, $id, $header, $input) {
            $o = $this->model->order($branch, $id, true);
            if (!in_array($o['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned order can be changed; this one is ' . $o['status'] . '. Amend an approved order first.', 'INVALID_STATUS');
            }
            $row = $header;
            if (array_key_exists('lines', $input)) {
                $before = $this->model->requisitionLineIdsOfOrder($id);
                $award = $this->model->awardOfOrder($id);
                [$lines, $totals] = $this->lineFields($branch, $input['lines'], $id, $award === null ? 0 : (int) $award['tender_id']);
                $this->model->replaceOrderLines($id, $lines);
                $this->refreshLines(array_values(array_unique(array_merge($before, $this->sourceLineIds($lines)))));
                $row += $totals;
            }
            $this->model->updateOrder($id, $row);
        });
        $this->log($actor, 'UPDATE', $id, [], $header, 'Purchase order updated');

        return $this->order($actor, $id);
    }

    /** {quotations: [{vendor_id, quotation_date, reference?, amount, is_selected, remarks?}], lowest_not_chosen_reason?} while draft or returned. */
    public function saveQuotations(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $this->requireOrder($branch, $id);
        $items = $input['quotations'] ?? null;
        $errors = [];
        if (!is_array($items) || count($items) > 20) {
            throw UniversityException::validation(['quotations' => 'Send a list of up to 20 quotations.']);
        }
        $rows = [];
        $selected = 0;
        foreach (array_values($items) as $i => $q) {
            $f = "quotations.$i.";
            $vendorId = is_array($q) ? self::id($q['vendor_id'] ?? null) : null;
            if ($vendorId === null || $this->model->vendor($vendorId) === null) {
                $errors[$f . 'vendor_id'] = 'Vendor not found.';
                continue;
            }
            if (isset($rows[$vendorId])) {
                $errors[$f . 'vendor_id'] = 'One quotation per vendor.';
                continue;
            }
            $date = $this->date($q['quotation_date'] ?? null, $f . 'quotation_date', $errors, true, 'Quotation date');
            $amount = $this->amountIn($q['amount'] ?? null, $f . 'amount', $errors, false, 'Quoted amount');
            $isSelected = in_array($q['is_selected'] ?? false, [true, 1, '1', 'true'], true) ? 1 : 0;
            $selected += $isSelected;
            $rows[$vendorId] = ['vendor_id' => $vendorId, 'quotation_date' => $date, 'reference' => $this->text($q['reference'] ?? null, 100, $f . 'reference', $errors, false, 'Reference'),
                'amount' => $amount === null ? null : self::rupees($amount), 'is_selected' => $isSelected, 'remarks' => $this->text($q['remarks'] ?? null, 500, $f . 'remarks', $errors, false, 'Remarks')];
        }
        if ($selected > 1) {
            $errors['quotations'] = 'Mark one quotation as chosen.';
        }
        $reason = array_key_exists('lowest_not_chosen_reason', $input) ? $this->text($input['lowest_not_chosen_reason'], 500, 'lowest_not_chosen_reason', $errors, false, 'Reason') : false;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $rows, $reason) {
            $o = $this->model->order($branch, $id, true);
            if (!in_array($o['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Quotations can be changed only on a draft or returned order.', 'INVALID_STATUS');
            }
            $this->model->saveQuotations($id, array_values($rows), (int) $actor['id']);
            if ($reason !== false) {
                $this->model->updateOrder($id, ['lowest_not_chosen_reason' => $reason]);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['quotations' => count($rows)], 'Purchase order quotations saved');

        return $this->order($actor, $id);
    }

    /**
     * Checks the vendor and the method rules and sends the order into uni_proc_order (or resubmits a returned one).
     * Returns the order plus warnings (e.g. possible split ordering).
     */
    public function submitOrder(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $warnings = $this->model->transaction(function () use ($actor, $branch, $id) {
            $o = $this->model->order($branch, $id, true);
            if ($o === null) {
                throw UniversityException::notFound('Purchase order not found.');
            }
            if (!in_array($o['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned order can be sent; this one is ' . $o['status'] . '.', 'INVALID_STATUS');
            }
            $lines = $this->model->orderLines($id);
            if ($lines === []) {
                throw UniversityException::validation(['lines' => 'Add at least one line.']);
            }
            if (($problem = $this->vendorProblem($branch, (int) $o['vendor_id'], $o['order_date'])) !== null) {
                throw UniversityException::conflict($problem, 'VENDOR_NOT_USABLE');
            }
            $this->checkMethod($branch, $o, $lines);
            $warnings = $this->splitWarnings($branch, $o, $lines);
            $vendor = $this->model->vendor((int) $o['vendor_id']);
            $this->model->updateOrder($id, ['msme_category' => $vendor['msme_category'] ?? 'none']);
            if ($o['status'] === 'returned') {
                $this->workflow->resubmit($actor, (int) $o['workflow_instance_id'], ['amount' => $o['grand_total']]);
            } else {
                $this->workflow->submit($actor, ['document_type' => 'uni_proc_order', 'document_id' => $id, 'org_unit_id' => $this->raisingUnit($branch),
                    'amount' => $o['grand_total'], 'document_ref' => $o['po_no'] . ((int) $o['version_no'] > 1 ? ' amendment ' . ((int) $o['version_no'] - 1) : '')], true);
            }

            return $warnings;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'pending', 'warnings' => $warnings], 'Purchase order sent for approval');

        return $this->order($actor, $id) + ['warnings' => $warnings];
    }

    /** {reason} An approved order becomes an amendment draft (version + 1); the approved version is kept. */
    public function amendOrder(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $reason) {
            $o = $this->model->order($branch, $id, true);
            if ($o === null) {
                throw UniversityException::notFound('Purchase order not found.');
            }
            if ($o['status'] !== 'approved') {
                throw UniversityException::conflict('Only an approved order with nothing received can be amended; this one is ' . $o['status'] . '.', 'INVALID_STATUS');
            }
            if ($this->model->liveReceiptCount($id) > 0) {
                throw UniversityException::conflict('Goods or services were already received on this order, so it cannot be amended. Short-close it and raise a new order for the rest.', 'ALREADY_RECEIVED');
            }
            $this->model->insertVersion(['order_id' => $id, 'version_no' => (int) $o['version_no'], 'snapshot' => json_encode($this->snapshot($o)), 'reason' => $reason,
                'created_by' => $actor['id'], 'created_at' => ($this->now)()]);
            $this->model->updateOrder($id, ['version_no' => (int) $o['version_no'] + 1, 'status' => 'draft', 'amendment_reason' => $reason]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'approved'], ['status' => 'draft', 'amendment' => true, 'reason' => $reason], 'Purchase order amendment started');

        return $this->order($actor, $id);
    }

    /** Drops an amendment draft and restores the approved version. */
    public function withdrawAmendment(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($branch, $id) {
            $o = $this->model->order($branch, $id, true);
            if ($o === null || (int) $o['version_no'] < 2 || $o['status'] !== 'draft' || $this->model->version($id, (int) $o['version_no'] - 1) === null) {
                throw UniversityException::conflict('Only an amendment draft can be withdrawn (one in approval is withdrawn from the approvals screen).', 'INVALID_STATUS');
            }
            $this->restorePrevious($branch, $o);
        });
        $this->log($actor, 'UPDATE', $id, [], ['amendment_withdrawn' => true], 'Purchase order amendment withdrawn');

        return $this->order($actor, $id);
    }

    /** {reason} Draft (never approved) or approved with nothing received. An approved order's budget goes back to the requisition estimates. */
    public function cancelOrder(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $reason) {
            $o = $this->model->order($branch, $id, true);
            if ($o === null) {
                throw UniversityException::notFound('Purchase order not found.');
            }
            $draft = $o['status'] === 'draft' && (int) $o['version_no'] === 1;
            if (!$draft && $o['status'] !== 'approved') {
                throw UniversityException::conflict('Only a draft or an approved order with nothing received can be cancelled; this one is ' . $o['status']
                    . ((int) $o['version_no'] > 1 && $o['status'] === 'draft' ? ' (withdraw the amendment first)' : '') . '.', 'INVALID_STATUS');
            }
            if ($this->model->liveReceiptCount($id) > 0) {
                throw UniversityException::conflict('Goods or services were already received on this order, so it cannot be cancelled; short-close it instead.', 'ALREADY_RECEIVED');
            }
            $this->model->updateOrder($id, ['status' => 'cancelled', 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)(), 'cancel_reason' => $reason]);
            $this->model->reopenAwardOfOrder($id);
            $lineIds = $this->model->requisitionLineIdsOfOrder($id);
            $old = $this->model->replaceOrderCommitments($id, []);
            $all = array_values(array_unique(array_merge($lineIds, $old)));
            $this->model->lockRequisitionLines($branch, $all);
            $this->refreshLines($all);
            $this->syncCommitments($actor, $branch, $all, 'o' . $id . 'c');
            $this->refreshRequisitions($branch, $this->requisitionIdsOfLines($branch, $all));
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason], 'Purchase order cancelled');

        return $this->order($actor, $id);
    }

    // ------------------------------------------------------------- attachments

    /** Multipart file + kind (quotation [quotation_id] | comparative_statement | other). */
    public function uploadAttachment(array $actor, int $id, array $input, ?array $file): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $o = $this->requireOrder($actor['branch_id'], $id);
        if (in_array($o['status'], ['cancelled', 'rejected'], true)) {
            throw UniversityException::conflict('This order is ' . $o['status'] . '.', 'INVALID_STATUS');
        }
        $kind = in_array($input['kind'] ?? null, ['quotation', 'comparative_statement', 'other'], true) ? $input['kind'] : null;
        if ($kind === null) {
            throw UniversityException::validation(['kind' => 'Choose quotation, comparative_statement or other.']);
        }
        $quotationId = self::id($input['quotation_id'] ?? null);
        if ($kind === 'quotation' && ($quotationId === null || !$this->model->quotationOfOrder($id, $quotationId))) {
            throw UniversityException::validation(['quotation_id' => 'Choose the quotation of this order the file belongs to.']);
        }
        $upload = $this->readUpload($file);
        $path = $this->writeFile($actor['branch_id'], 'po/' . $id, $upload['content']);
        $fileId = $this->model->insertAttachment(['fk_branchID' => $actor['branch_id'], 'order_id' => $id, 'quotation_id' => $kind === 'quotation' ? $quotationId : null, 'kind' => $kind,
            'original_name' => $upload['name'], 'file_path' => $path, 'mime_type' => $upload['mime'], 'size_bytes' => strlen($upload['content']),
            'sha256' => hash('sha256', $upload['content']), 'uploaded_by' => $actor['id'], 'uploaded_at' => ($this->now)()]);
        $this->log($actor, 'CREATE', $id, [], ['attachment_id' => $fileId, 'kind' => $kind, 'name' => $upload['name']], 'Purchase order file uploaded');

        return $this->presentAttachment($this->model->attachment($actor['branch_id'], $fileId));
    }

    /** @return array{content:string, name:string, mime:string} */
    public function downloadAttachment(array $actor, int $id, int $fileId): array
    {
        $this->assertReady($actor);
        $this->assertReader($actor);
        $this->requireOrder($actor['branch_id'], $id);
        $a = $this->model->attachment($actor['branch_id'], $fileId);
        if ($a === null || (int) $a['order_id'] !== $id) {
            throw UniversityException::notFound('File not found.');
        }

        return ['content' => $this->readFile($a['file_path'], $a['sha256']), 'name' => $a['original_name'], 'mime' => $a['mime_type']];
    }

    // --------------------------------------------------------------------- pdf

    /** @return array{filename:string, pdf:string} The order as printed (approved orders, and drafts marked DRAFT). */
    public function orderPdf(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertReader($actor);
        if ($this->pdf === null) {
            throw new RuntimeException('PDF rendering is not configured.');
        }
        $o = $this->requireOrder($actor['branch_id'], $id);
        $html = $this->orderHtml($actor['branch_id'], $o);
        $this->log($actor, 'UPDATE', $id, [], ['printed' => true, 'version' => (int) $o['version_no']], 'Purchase order printed');

        return ['filename' => preg_replace('/[^A-Za-z0-9_-]+/', '-', $o['po_no']) . ((int) $o['version_no'] > 1 ? '-A' . ((int) $o['version_no'] - 1) : '') . '.pdf', 'pdf' => $this->pdf->render($html)];
    }

    // ----------------------------------------------------------------- reports

    /** Approved orders not yet closed, with the value accepted, invoiced and paid so far (M8b). */
    public function openOrders(array $actor): array
    {
        $this->assertReady($actor);
        $this->assertReader($actor);
        $today = ($this->today)();

        $orders = $this->model->orders($actor['branch_id'], ['statuses' => ['approved', 'partly_received', 'received']]);
        $progress = $this->model->orderProgress(array_map(static fn ($o) => (int) $o['id'], $orders));

        return array_map(static fn ($o) => ['id' => (int) $o['id'], 'po_no' => $o['po_no'], 'vendor_name' => $o['vendor_name'], 'order_date' => $o['order_date'],
            'delivery_date' => $o['delivery_date'], 'overdue' => $o['status'] === 'approved' && $o['delivery_date'] !== null && $o['delivery_date'] < $today, 'grand_total' => $o['grand_total'],
            'msme_category' => $o['msme_category'], 'status' => $o['status']] + ($progress[(int) $o['id']] ?? ['accepted_value' => '0.00', 'invoiced' => '0.00', 'paid' => '0.00']), $orders);
    }

    /** Approved requisitions with quantity still to order, oldest first, with days waiting. */
    public function requisitionStatus(array $actor): array
    {
        $this->assertReady($actor);
        $this->assertReader($actor);
        $today = new DateTimeImmutable(($this->today)());
        $rows = [];
        foreach ($this->model->requisitionLines($actor['branch_id'], ['orderable' => true]) as $l) {
            $id = (int) $l['requisition_id'];
            $rows[$id] ??= ['requisition_id' => $id, 'req_no' => $l['req_no'], 'org_unit_name' => $l['org_unit_name'], 'req_date' => $l['req_date'],
                'days_waiting' => (int) (new DateTimeImmutable($l['req_date']))->diff($today)->format('%a'), 'lines_to_order' => 0, 'estimate_to_order' => 0];
            $qty = self::dbMilli($l['quantity']);
            $rows[$id]['lines_to_order']++;
            $rows[$id]['estimate_to_order'] += self::mulDiv(self::dbPaise($l['estimated_amount']), $qty - self::dbMilli($l['ordered_quantity']), $qty);
        }
        $out = array_values($rows);
        usort($out, static fn ($a, $b) => [$a['req_date'], $a['requisition_id']] <=> [$b['req_date'], $b['requisition_id']]);

        return array_map(static fn ($r) => ['estimate_to_order' => self::rupees($r['estimate_to_order'])] + $r, $out);
    }

    // ---------------------------------------------------------------- listener

    /** Listener body for uni_proc_order. */
    public function decideOrder(int $branchId, int $id, string $status, int $instanceId): void
    {
        $o = $this->model->order($branchId, $id, true);
        if ($o === null) {
            return;
        }
        $isAmendment = (int) $o['version_no'] > 1 && $this->model->version($id, (int) $o['version_no'] - 1) !== null;
        if ($status === 'approved') {
            if (($problem = $this->vendorProblem($branchId, (int) $o['vendor_id'], ($this->today)())) !== null) {
                throw UniversityException::conflict($problem . ' The order cannot be approved.', 'VENDOR_NOT_USABLE');
            }
            $actor = $this->approverActor($branchId, $instanceId);
            $committed = [];
            foreach ($this->model->orderLines($id) as $line) {
                foreach ($line['sources'] as $s) {
                    $lineId = (int) $s['requisition_line_id'];
                    $committed[$lineId][0] = ($committed[$lineId][0] ?? 0) + self::dbMilli($s['quantity']);
                    $committed[$lineId][1] = ($committed[$lineId][1] ?? 0) + self::dbPaise($s['amount']);
                }
            }
            $old = $this->model->replaceOrderCommitments($id, array_map(static fn ($c) => [self::qtyText($c[0]), self::rupees($c[1])], $committed));
            $all = array_values(array_unique(array_merge(array_keys($committed), $old)));
            $this->model->lockRequisitionLines($branchId, $all);
            $this->syncCommitments($actor, $branchId, $all, 'o' . $id . 'v' . $o['version_no'] . 'a');
            $this->refreshRequisitions($branchId, $this->requisitionIdsOfLines($branchId, $all));
            $this->model->updateOrder($id, ['status' => 'approved', 'approved_at' => ($this->now)(), 'workflow_instance_id' => $instanceId]);

            return;
        }
        if (in_array($status, ['rejected', 'cancelled'], true)) {
            if ($isAmendment) {
                $this->restorePrevious($branchId, $o);
                $this->model->updateOrder($id, ['workflow_instance_id' => $instanceId]);

                return;
            }
            $this->model->updateOrder($id, ['workflow_instance_id' => $instanceId] + ($status === 'rejected' ? ['status' => 'rejected']
                : ['status' => 'cancelled', 'cancelled_at' => ($this->now)(), 'cancelled_by' => 0, 'cancel_reason' => 'Withdrawn from approval']));
            $this->model->reopenAwardOfOrder($id);
            $this->refreshLines($this->model->requisitionLineIdsOfOrder($id));

            return;
        }
        $this->model->updateOrder($id, ['status' => $status, 'workflow_instance_id' => $instanceId]);
    }

    // ----------------------------------------------------------------- private

    private function assertReader(array $actor): void
    {
        if (!$this->isPurchase($actor) && !$this->isFinance($actor)) {
            throw new UniversityException(403, 'Purchase orders are for the purchase and finance offices.', 'FORBIDDEN');
        }
    }

    private function requireOrder(int $branchId, int $id): array
    {
        $o = $id > 0 ? $this->model->order($branchId, $id) : null;
        if ($o === null) {
            throw UniversityException::notFound('Purchase order not found.');
        }

        return $o;
    }

    private function raisingUnit(int $branchId): int
    {
        $root = $this->model->rootUnitId($branchId);
        if ($root === null) {
            throw UniversityException::conflict('Add the university unit (top of the org unit tree) first; purchase orders are raised by it.', 'NO_UNIVERSITY_UNIT');
        }

        return $root;
    }

    private function headerFields(int $branchId, array $input, ?array $current): array
    {
        $errors = [];
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $vendorId = self::id($pick('vendor_id'));
        if ($vendorId === null || $this->model->vendor($vendorId) === null) {
            $errors['vendor_id'] = 'Choose a vendor.';
        }
        $row = ['vendor_id' => $vendorId, 'order_date' => $this->date($pick('order_date') ?? ($this->today)(), 'order_date', $errors, true, 'Order date'),
            'delivery_date' => $this->date($pick('delivery_date'), 'delivery_date', $errors, false, 'Delivery date'),
            'delivery_place' => $this->text($pick('delivery_place'), 255, 'delivery_place', $errors, false, 'Delivery place'),
            'payment_terms' => $this->text($pick('payment_terms'), 255, 'payment_terms', $errors, false, 'Payment terms'),
            'terms' => $this->text($pick('terms'), 4000, 'terms', $errors, false, 'Terms and conditions'),
            'reference_no' => $this->text($pick('reference_no'), 100, 'reference_no', $errors, false, 'Reference')];
        if ($row['order_date'] !== null && $row['delivery_date'] !== null && $row['delivery_date'] < $row['order_date']) {
            $errors['delivery_date'] = 'Delivery date must be on or after the order date.';
        }
        $method = $pick('method_id');
        $row['method_id'] = $method === null || $method === '' ? null : self::id($method);
        if ($method !== null && $method !== '' && ($row['method_id'] === null || $this->model->method($branchId, $row['method_id']) === null)) {
            $errors['method_id'] = 'Procurement method not found.';
        }
        if ($vendorId !== null && $row['order_date'] !== null && !isset($errors['vendor_id']) && ($problem = $this->vendorProblem($branchId, $vendorId, $row['order_date'])) !== null) {
            throw UniversityException::conflict($problem, 'VENDOR_NOT_USABLE');
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    /**
     * Validates order lines against locked requisition lines (approved, open, budget set aside, enough
     * quantity left besides other live orders) and works out the amounts.
     *
     * @return array{0: list<array>, 1: array} lines (with sources) and order totals
     */
    private function lineFields(int $branchId, $value, int $orderId, int $tenderId = 0): array
    {
        if (!is_array($value) || $value === [] || count($value) > self::MAX_LINES) {
            throw UniversityException::validation(['lines' => 'Send 1 to ' . self::MAX_LINES . ' lines.']);
        }
        $value = array_values($value);
        $wanted = [];
        foreach ($value as $line) {
            foreach ((is_array($line) && is_array($line['sources'] ?? null) ? $line['sources'] : []) as $s) {
                if (is_array($s) && ($rid = self::id($s['requisition_line_id'] ?? null)) !== null) {
                    $wanted[] = $rid;
                }
            }
        }
        $reqLines = $this->model->lockRequisitionLines($branchId, $wanted);
        $live = $this->model->liveOrderedQuantities(array_keys($reqLines), $orderId);
        $tendered = $this->model->linesInLiveTenders(array_keys($reqLines), $tenderId);
        $errors = [];
        $lines = [];
        $used = [];
        $totals = ['subtotal' => 0, 'discount_total' => 0, 'tax_total' => 0, 'grand_total' => 0, 'budget_total' => 0];
        foreach ($value as $i => $line) {
            $f = "lines.$i.";
            if (!is_array($line) || !is_array($line['sources'] ?? null) || $line['sources'] === [] || count($line['sources']) > 50) {
                $errors[$f . 'sources'] = 'Each line covers 1 to 50 requisition lines.';
                continue;
            }
            $sources = [];
            $qty = 0;
            $first = null;
            foreach (array_values($line['sources']) as $j => $s) {
                $sf = $f . "sources.$j.";
                $rid = is_array($s) ? self::id($s['requisition_line_id'] ?? null) : null;
                $rl = $rid === null ? null : ($reqLines[$rid] ?? null);
                $q = is_array($s) ? self::milli($s['quantity'] ?? null) : null;
                if ($rl === null) {
                    $errors[$sf . 'requisition_line_id'] = 'Requisition line not found.';
                    continue;
                }
                if (isset($used[$rid])) {
                    $errors[$sf . 'requisition_line_id'] = 'This requisition line is already on line ' . ($used[$rid] + 1) . ' of the order.';
                    continue;
                }
                $used[$rid] = $i;
                if (!in_array($rl['requisition_status'], ['approved', 'partly_ordered', 'ordered'], true) || $rl['status'] !== 'open') {
                    $errors[$sf . 'requisition_line_id'] = $rl['req_no'] . ' line ' . $rl['line_no'] . ' is not an open line of an approved requisition.';
                    continue;
                }
                if (!in_array($rl['commitment_status'], UniversityBudgetControl::OPEN, true)) {
                    $errors[$sf . 'requisition_line_id'] = $rl['req_no'] . ' line ' . $rl['line_no'] . ' has no budget set aside yet (' . ($rl['commitment_status'] ?? 'none') . ').';
                    continue;
                }
                if (isset($tendered[$rid])) {
                    $errors[$sf . 'requisition_line_id'] = $rl['req_no'] . ' line ' . $rl['line_no'] . ' is in tender ' . $tendered[$rid] . '; order it from the tender award.';
                    continue;
                }
                if ($q === null) {
                    $errors[$sf . 'quantity'] = 'Quantity: more than 0, with up to 3 decimals.';
                    continue;
                }
                $left = self::dbMilli($rl['quantity']) - self::dbMilli($live[$rid] ?? '0');
                if ($q > $left) {
                    $errors[$sf . 'quantity'] = 'Only ' . self::qtyText(max(0, $left)) . ' of ' . $rl['req_no'] . ' line ' . $rl['line_no'] . ' is left to order.';
                    continue;
                }
                if ($first === null) {
                    $first = $rl;
                } elseif ($rl['line_kind'] !== $first['line_kind'] || $rl['line_kind'] !== 'catalogue' || (int) $rl['product_id'] !== (int) $first['product_id']) {
                    $errors[$sf . 'requisition_line_id'] = 'Only lines of the same catalogue item can be combined on one order line.';
                    continue;
                }
                $sources[] = ['requisition_line_id' => $rid, 'quantity' => $q];
                $qty += $q;
            }
            $rate = $this->amountIn($line['rate'] ?? null, $f . 'rate', $errors, false, 'Rate');
            $discount = ($line['discount_amount'] ?? '') === '' || !isset($line['discount_amount']) ? 0 : self::paise($line['discount_amount']);
            if ($discount === null) {
                $errors[$f . 'discount_amount'] = 'Discount: 0 or more, with up to 2 decimals.';
            }
            $gstType = $line['gst_type'] ?? 'intra';
            if (!in_array($gstType, self::GST_TYPES, true)) {
                $errors[$f . 'gst_type'] = 'GST type: intra (CGST + SGST), inter (IGST) or none.';
            }
            $gstRate = self::paise($line['gst_rate'] ?? '0');
            if ($gstRate === null || $gstRate > 4000 || ($gstType === 'none' && $gstRate > 0)) {
                $errors[$f . 'gst_rate'] = 'GST rate: 0 to 40 % (0 when GST type is none).';
            }
            $description = $this->text($line['description'] ?? null, 500, $f . 'description', $errors, false, 'Description');
            if ($first === null || $sources === [] || $rate === null || $discount === null || $gstRate === null || !in_array($gstType, self::GST_TYPES, true)) {
                continue;
            }
            $basic = self::mulDiv($rate, $qty, 1000);
            if ($discount > $basic) {
                $errors[$f . 'discount_amount'] = 'Discount cannot be more than the line amount.';
                continue;
            }
            if ($basic > 100000000000000) {
                $errors[$f . 'rate'] = 'The line amount is too large.';
                continue;
            }
            $taxable = $basic - $discount;
            $cgst = $gstType === 'intra' ? self::mulDiv($taxable, $gstRate, 20000) : 0;
            $igst = $gstType === 'inter' ? self::mulDiv($taxable, $gstRate, 10000) : 0;
            $total = $taxable + 2 * $cgst + $igst;
            $credit = in_array($line['gst_credit'] ?? false, [true, 1, '1', 'true'], true) ? 1 : 0;
            $budget = $credit ? $taxable : $total;
            $left = $budget;
            $remaining = $qty;
            foreach ($sources as $k => &$s) {
                $share = $k === count($sources) - 1 ? $left : self::mulDiv($left, $s['quantity'], $remaining);
                $left -= $share;
                $remaining -= $s['quantity'];
                $s = ['requisition_line_id' => $s['requisition_line_id'], 'quantity' => self::qtyText($s['quantity']), 'amount' => self::rupees($share)];
            }
            unset($s);
            $lines[] = ['line_no' => $i + 1, 'line_kind' => $first['line_kind'], 'product_id' => $first['product_id'] === null ? null : (int) $first['product_id'],
                'description' => $description ?? $first['description'], 'unit_name' => $first['unit_name'], 'hsn_sac' => $first['hsn_sac'], 'item_class' => $first['item_class'],
                'quantity' => self::qtyText($qty), 'rate' => self::rupees($rate), 'basic_amount' => self::rupees($basic), 'discount_amount' => self::rupees($discount),
                'taxable_amount' => self::rupees($taxable), 'gst_rate' => self::rupees($gstRate), 'gst_type' => $gstType, 'cgst_amount' => self::rupees($cgst),
                'sgst_amount' => self::rupees($cgst), 'igst_amount' => self::rupees($igst), 'gst_credit' => $credit, 'line_total' => self::rupees($total),
                'budget_amount' => self::rupees($budget), 'sources' => $sources];
            $totals['subtotal'] += $basic;
            $totals['discount_total'] += $discount;
            $totals['tax_total'] += 2 * $cgst + $igst;
            $totals['grand_total'] += $total;
            $totals['budget_total'] += $budget;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$lines, array_map(static fn (int $v) => self::rupees($v), $totals)];
    }

    private function sourceLineIds(array $lines): array
    {
        $ids = [];
        foreach ($lines as $l) {
            foreach ($l['sources'] as $s) {
                $ids[] = (int) $s['requisition_line_id'];
            }
        }

        return array_values(array_unique($ids));
    }

    private function requisitionIdsOfLines(int $branchId, array $lineIds): array
    {
        return $lineIds === [] ? [] : array_values(array_unique(array_map(static fn ($l) => (int) $l['requisition_id'], $this->model->requisitionLines($branchId, ['ids' => $lineIds]))));
    }

    /** The order total must fit the method in force on the order date (M8-Q5). */
    private function checkMethod(int $branchId, array $o, array $lines): void
    {
        if ($o['method_id'] === null) {
            throw UniversityException::validation(['method_id' => 'Choose the procurement method.']);
        }
        $m = $this->model->method($branchId, (int) $o['method_id']);
        $inForce = $this->model->methodInForce($branchId, $m['code'], $o['order_date']);
        if ($inForce === null || (int) $inForce['id'] !== (int) $m['id']) {
            throw UniversityException::conflict('Method ' . $m['code'] . ' of ' . $m['effective_from'] . ' is not the version in force on ' . $o['order_date'] . '; choose it again.', 'METHOD_OUTDATED');
        }
        $award = $this->model->awardOfOrder((int) $o['id']);
        if ($award !== null) {
            $this->checkAward($o, $m, $lines, $award);

            return;
        }
        $total = self::dbPaise($o['grand_total']);
        $min = self::dbPaise($m['min_amount']);
        $max = $m['max_amount'] === null ? null : self::dbPaise($m['max_amount']);
        $funds = [];
        foreach ($lines as $l) {
            foreach ($l['sources'] as $s) {
                $funds[(int) $s['fund_id']] = true;
            }
        }
        $fundOk = $m['fund_id'] === null || array_keys($funds) === [(int) $m['fund_id']];
        if (($min > 0 && $total <= $min) || ($max !== null && $total > $max) || !$fundOk) {
            $fits = [];
            foreach ($this->model->methods($branchId, ['status' => 'active']) as $c) {
                $f = $this->model->methodInForce($branchId, $c['code'], $o['order_date']);
                if ($f !== null && (int) $f['id'] === (int) $c['id'] && !(self::dbPaise($c['min_amount']) > 0 && $total <= self::dbPaise($c['min_amount']))
                    && ($c['max_amount'] === null || $total <= self::dbPaise($c['max_amount'])) && ($c['fund_id'] === null || array_keys($funds) === [(int) $c['fund_id']])) {
                    $fits[] = $c['code'];
                }
            }
            throw UniversityException::conflict('An order of ' . self::rupees($total) . ' does not fit method ' . $m['code'] . ' (' . $m['min_amount'] . ' to ' . ($m['max_amount'] ?? 'no limit')
                . ($m['fund_code'] ? ', fund ' . $m['fund_code'] : '') . '). Methods that fit: ' . ($fits === [] ? 'none' : implode(', ', array_unique($fits))) . '.', 'METHOD_MISMATCH');
        }
        $quotes = $this->model->quotations((int) $o['id']);
        if (count($quotes) < (int) $m['min_quotations']) {
            throw UniversityException::conflict($m['name'] . ' needs at least ' . $m['min_quotations'] . ' quotations; ' . count($quotes) . ' recorded.', 'QUOTATIONS_NEEDED');
        }
        if ($quotes !== []) {
            $chosen = array_values(array_filter($quotes, static fn ($q) => (int) $q['is_selected'] === 1));
            if (count($chosen) !== 1 || (int) $chosen[0]['vendor_id'] !== (int) $o['vendor_id']) {
                throw UniversityException::conflict('Mark the quotation of the order vendor as chosen.', 'QUOTATION_NOT_CHOSEN');
            }
            $lowest = min(array_map(static fn ($q) => self::dbPaise($q['amount']), $quotes));
            if (self::dbPaise($chosen[0]['amount']) > $lowest && ($o['lowest_not_chosen_reason'] === null || trim((string) $o['lowest_not_chosen_reason']) === '')) {
                throw UniversityException::validation(['lowest_not_chosen_reason' => 'The chosen quotation is not the lowest (' . self::rupees($lowest) . '); give the reason.']);
            }
        }
        if ((int) $m['needs_reference'] === 1) {
            if ($o['reference_no'] === null || trim((string) $o['reference_no']) === '') {
                throw UniversityException::validation(['reference_no' => ($m['reference_label'] ?: 'Tender / GeM reference') . ' is required for ' . $m['name'] . '.']);
            }
            $statements = array_filter($this->model->attachments('order_id', (int) $o['id']), static fn ($a) => $a['kind'] === 'comparative_statement');
            if ($statements === []) {
                throw UniversityException::validation(['attachments' => 'Upload the comparative statement for ' . $m['name'] . '.']);
            }
        }
    }

    /**
     * An order made from a tender award (M8c-Q8): the tender stands in for the value band, quotations and comparative statement;
     * the order keeps the tender's method, its number as reference and the awarded vendor, and stays within the awarded quantity and rate.
     */
    private function checkAward(array $o, array $m, array $lines, array $award): void
    {
        if ($m['code'] !== $award['tender_method_code']) {
            throw UniversityException::conflict('An order from tender ' . $award['tender_no'] . ' uses its method ' . $award['tender_method_code'] . '.', 'METHOD_MISMATCH');
        }
        if (trim((string) $o['reference_no']) !== $award['tender_no']) {
            throw UniversityException::validation(['reference_no' => 'The reference of an order from a tender is the tender number ' . $award['tender_no'] . '.']);
        }
        if ((int) $o['vendor_id'] !== (int) $award['vendor_id']) {
            throw UniversityException::conflict('An order from tender ' . $award['tender_no'] . ' goes to the awarded vendor.', 'ABOVE_AWARD');
        }
        $qty = [];
        foreach ($lines as $l) {
            foreach ($l['sources'] as $s) {
                $rid = (int) $s['requisition_line_id'];
                $awarded = $award['lines'][$rid] ?? null;
                if ($awarded === null) {
                    throw UniversityException::conflict($s['req_no'] . ' line ' . $s['requisition_line_no'] . ' is not in the award of tender ' . $award['tender_no'] . '.', 'ABOVE_AWARD');
                }
                if (self::dbPaise($l['rate']) > self::dbPaise($awarded['rate'])) {
                    throw UniversityException::conflict('Line ' . $l['line_no'] . ': rate ' . $l['rate'] . ' is above the awarded rate ' . $awarded['rate'] . ' (tender ' . $award['tender_no'] . ').', 'ABOVE_AWARD');
                }
                $qty[$rid] = ($qty[$rid] ?? 0) + self::dbMilli($s['quantity']);
            }
        }
        foreach ($qty as $rid => $q) {
            if ($q > self::dbMilli($award['lines'][$rid]['quantity'])) {
                throw UniversityException::conflict('Quantity ' . self::qtyText($q) . ' is above the awarded ' . $award['lines'][$rid]['quantity'] . ' (tender ' . $award['tender_no'] . ').', 'ABOVE_AWARD');
            }
        }
    }

    /** Locks an approved award that has no live order yet, for an order to the awarded vendor. */
    private function lockAward(int $branchId, int $awardId, int $vendorId): array
    {
        $a = $this->model->tenderAward($awardId, true);
        if ($a === null || (int) $a['tender_branch'] !== $branchId) {
            throw UniversityException::notFound('Tender award not found.');
        }
        if ($a['status'] !== 'approved' || !in_array($a['tender_status'], ['awarded', 'completed'], true)) {
            throw UniversityException::conflict('Only an approved award of tender ' . $a['tender_no'] . ' can be ordered (award ' . $a['status'] . ', tender ' . $a['tender_status'] . ').', 'INVALID_STATUS');
        }
        if ($a['order_id'] !== null && !in_array($a['order_status'], ['cancelled', 'rejected'], true)) {
            throw UniversityException::conflict('Order ' . $a['po_no'] . ' was already made from this award.', 'AWARD_ORDERED');
        }
        if ((int) $a['vendor_id'] !== $vendorId) {
            throw UniversityException::validation(['vendor_id' => 'An order from this award goes to the awarded vendor.']);
        }

        return $a;
    }

    /** Other live orders to the same vendor for the same items in the last 30 days that together go over the method limit. */
    private function splitWarnings(int $branchId, array $o, array $lines): array
    {
        $m = $this->model->method($branchId, (int) $o['method_id']);
        if ($m['max_amount'] === null) {
            return [];
        }
        $products = array_values(array_unique(array_filter(array_map(static fn ($l) => $l['product_id'] === null ? null : (int) $l['product_id'], $lines))));
        $from = (new DateTimeImmutable($o['order_date']))->modify('-' . self::SPLIT_DAYS . ' days')->format('Y-m-d');
        $others = $this->model->recentOrdersForProducts($branchId, (int) $o['vendor_id'], $products, $from, $o['order_date'], (int) $o['id']);
        $sum = self::dbPaise($o['grand_total']);
        foreach ($others as $x) {
            $sum += self::dbPaise($x['grand_total']);
        }
        if ($others === [] || $sum <= self::dbPaise($m['max_amount'])) {
            return [];
        }

        return ['Possible split order: with ' . implode(', ', array_column($others, 'po_no')) . ' (same vendor and items in the last ' . self::SPLIT_DAYS . ' days) the total is '
            . self::rupees($sum) . ', above the ' . $m['code'] . ' limit of ' . $m['max_amount'] . '.'];
    }

    private function snapshot(array $o): array
    {
        $header = array_intersect_key($o, array_flip(['version_no', 'vendor_id', 'method_id', 'order_date', 'delivery_date', 'delivery_place', 'payment_terms', 'terms', 'reference_no',
            'lowest_not_chosen_reason', 'msme_category', 'subtotal', 'discount_total', 'tax_total', 'grand_total', 'budget_total', 'status', 'amendment_reason', 'approved_at', 'workflow_instance_id']));
        $lines = array_map(static function ($l) {
            $l['sources'] = array_map(static fn ($s) => ['requisition_line_id' => (int) $s['requisition_line_id'], 'quantity' => $s['quantity'], 'amount' => $s['amount']], $l['sources']);

            return $l;
        }, $this->model->orderLines((int) $o['id']));

        return ['header' => $header, 'lines' => $lines];
    }

    /** Restores the version before the current amendment (header, lines and their ids); its snapshot row is removed. */
    private function restorePrevious(int $branchId, array $o): void
    {
        $id = (int) $o['id'];
        $version = $this->model->version($id, (int) $o['version_no'] - 1);
        $snap = json_decode((string) $version['snapshot'], true);
        $before = $this->model->requisitionLineIdsOfOrder($id);
        $lines = array_map(static function ($l) {
            unset($l['order_id']);

            return $l;
        }, $snap['lines']);
        $this->model->replaceOrderLines($id, $lines);
        $this->model->updateOrder($id, $snap['header']);
        // The restored order is that version again, so its copy is not kept as an earlier version.
        $this->model->deleteVersion($id, (int) $o['version_no'] - 1);
        $all = array_values(array_unique(array_merge($before, $this->sourceLineIds($lines))));
        $this->model->lockRequisitionLines($branchId, $all);
        $this->refreshLines($all);
    }

    private function presentOrder(array $o, bool $detail): array
    {
        $out = ['id' => (int) $o['id'], 'po_no' => $o['po_no'], 'version_no' => (int) $o['version_no'], 'amendment_no' => (int) $o['version_no'] - 1, 'vendor_id' => (int) $o['vendor_id'],
            'vendor_name' => $o['vendor_name'], 'vendor_gstin' => $o['vendor_gstin'], 'method_id' => $o['method_id'] === null ? null : (int) $o['method_id'], 'method_code' => $o['method_code'],
            'year_id' => (int) $o['year_id'], 'year_code' => $o['year_code'], 'order_date' => $o['order_date'], 'delivery_date' => $o['delivery_date'], 'delivery_place' => $o['delivery_place'],
            'payment_terms' => $o['payment_terms'], 'terms' => $o['terms'], 'reference_no' => $o['reference_no'], 'lowest_not_chosen_reason' => $o['lowest_not_chosen_reason'],
            'msme_category' => $o['msme_category'], 'subtotal' => $o['subtotal'], 'discount_total' => $o['discount_total'], 'tax_total' => $o['tax_total'], 'grand_total' => $o['grand_total'],
            'budget_total' => $o['budget_total'], 'status' => $o['status'], 'amendment_reason' => $o['amendment_reason'],
            'workflow_instance_id' => $o['workflow_instance_id'] === null ? null : (int) $o['workflow_instance_id'], 'approval_status' => $o['approval_status'], 'approved_at' => $o['approved_at'],
            'cancelled_at' => $o['cancelled_at'], 'cancel_reason' => $o['cancel_reason'], 'created_by' => (int) $o['created_by'], 'created_at' => $o['created_at']];
        if ($detail) {
            $out['lines'] = array_map(static fn ($l) => ['id' => (int) $l['id'], 'line_no' => (int) $l['line_no'], 'line_kind' => $l['line_kind'],
                'product_id' => $l['product_id'] === null ? null : (int) $l['product_id'], 'description' => $l['description'], 'unit_name' => $l['unit_name'], 'hsn_sac' => $l['hsn_sac'],
                'item_class' => $l['item_class'], 'quantity' => $l['quantity'], 'rate' => $l['rate'], 'basic_amount' => $l['basic_amount'], 'discount_amount' => $l['discount_amount'],
                'taxable_amount' => $l['taxable_amount'], 'gst_rate' => $l['gst_rate'], 'gst_type' => $l['gst_type'], 'cgst_amount' => $l['cgst_amount'], 'sgst_amount' => $l['sgst_amount'],
                'igst_amount' => $l['igst_amount'], 'gst_credit' => (bool) (int) $l['gst_credit'], 'line_total' => $l['line_total'], 'budget_amount' => $l['budget_amount'],
                'sources' => array_map(static fn ($s) => ['requisition_line_id' => (int) $s['requisition_line_id'], 'req_no' => $s['req_no'], 'requisition_line_no' => (int) $s['requisition_line_no'],
                    'org_unit_name' => $s['org_unit_name'], 'quantity' => $s['quantity'], 'amount' => $s['amount']], $l['sources'])], $this->model->orderLines((int) $o['id']));
            $out['quotations'] = array_map(static fn ($q) => ['id' => (int) $q['id'], 'vendor_id' => (int) $q['vendor_id'], 'vendor_name' => $q['vendor_name'], 'quotation_date' => $q['quotation_date'],
                'reference' => $q['reference'], 'amount' => $q['amount'], 'is_selected' => (bool) (int) $q['is_selected'], 'remarks' => $q['remarks']], $this->model->quotations((int) $o['id']));
            $out['attachments'] = array_map(fn ($a) => $this->presentAttachment($a), $this->model->attachments('order_id', (int) $o['id']));
            $out['versions'] = array_map(static fn ($v) => ['version_no' => (int) $v['version_no'], 'reason' => $v['reason'], 'created_at' => $v['created_at']], $this->model->versions((int) $o['id']));
        }

        return $out;
    }

    private function orderHtml(int $branchId, array $o): string
    {
        $e = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
        $branch = $this->model->branchRow($branchId) ?? [];
        $vendor = $this->model->vendor((int) $o['vendor_id']) ?? [];
        $draft = !in_array($o['status'], ['approved', 'partly_received', 'received', 'closed'], true);
        $rows = '';
        foreach ($this->model->orderLines((int) $o['id']) as $l) {
            $tax = $l['gst_type'] === 'inter' ? 'IGST ' . $e($l['gst_rate']) . '%: ' . $e($l['igst_amount'])
                : ($l['gst_type'] === 'intra' ? 'CGST ' . $e($l['cgst_amount']) . ' + SGST ' . $e($l['sgst_amount']) . ' (' . $e($l['gst_rate']) . '%)' : '—');
            $rows .= '<tr><td>' . (int) $l['line_no'] . '</td><td>' . $e($l['description']) . ($l['hsn_sac'] ? '<br><small>HSN/SAC ' . $e($l['hsn_sac']) . '</small>' : '') . '</td><td class="r">'
                . $e($l['quantity']) . ' ' . $e($l['unit_name']) . '</td><td class="r">' . $e($l['rate']) . '</td><td class="r">' . $e($l['discount_amount']) . '</td><td>' . $tax
                . '</td><td class="r">' . $e($l['line_total']) . '</td></tr>';
        }
        $title = 'PURCHASE ORDER' . ((int) $o['version_no'] > 1 ? ' — AMENDMENT ' . ((int) $o['version_no'] - 1) : '') . ($draft ? ' (DRAFT — NOT VALID)' : '');

        return '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#111}h1{font-size:16px;text-align:center;margin:6px 0}'
            . 'table{width:100%;border-collapse:collapse}td,th{border:1px solid #999;padding:4px;vertical-align:top}th{background:#eee}.r{text-align:right}.n td{border:none;padding:2px}</style></head><body>'
            . '<h1>' . $e($branch['branch_name'] ?? '') . '</h1><div style="text-align:center">' . $e($branch['location_name'] ?? '') . '</div><h1>' . $title . '</h1>'
            . '<table class="n"><tr><td><b>PO No.</b> ' . $e($o['po_no']) . '<br><b>Date</b> ' . $e($o['order_date']) . '<br><b>Method</b> ' . $e($o['method_name'] ?? '')
            . ($o['reference_no'] ? '<br><b>Reference</b> ' . $e($o['reference_no']) : '') . '</td><td><b>To</b> ' . $e($vendor['name'] ?? '') . '<br>' . nl2br($e($vendor['address'] ?? ''))
            . ($vendor['gst'] ?? '' ? '<br>GSTIN ' . $e($vendor['gst']) : '') . ($vendor['vendor_code'] ?? '' ? '<br>Vendor code ' . $e($vendor['vendor_code']) : '') . '</td></tr></table><br>'
            . '<table><tr><th>#</th><th>Item</th><th>Quantity</th><th>Rate</th><th>Discount</th><th>GST</th><th>Amount</th></tr>' . $rows
            . '<tr><td colspan="6" class="r">Subtotal</td><td class="r">' . $e($o['subtotal']) . '</td></tr><tr><td colspan="6" class="r">Discount</td><td class="r">' . $e($o['discount_total'])
            . '</td></tr><tr><td colspan="6" class="r">GST</td><td class="r">' . $e($o['tax_total']) . '</td></tr><tr><td colspan="6" class="r"><b>Total (₹)</b></td><td class="r"><b>'
            . $e($o['grand_total']) . '</b></td></tr></table><br><table class="n"><tr><td><b>Delivery</b> ' . $e($o['delivery_place']) . ($o['delivery_date'] ? ' by ' . $e($o['delivery_date']) : '')
            . '<br><b>Payment terms</b> ' . $e($o['payment_terms']) . '</td></tr><tr><td>' . nl2br($e($o['terms'])) . '</td></tr>'
            . ((int) $o['version_no'] > 1 ? '<tr><td><b>Amendment reason</b> ' . $e($o['amendment_reason']) . '</td></tr>' : '')
            . '</table><br><br><div style="text-align:right">Authorised signatory</div></body></html>';
    }
}
