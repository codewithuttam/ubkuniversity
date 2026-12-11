<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPayablesSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * Vendor invoices, three-way match, posting and budget release (module M8b;
 * M8b-Q4..Q6, Q8).
 *
 * The finance office records the vendor's invoice against one order: per
 * order line the quantity, rate, discount and GST as printed. Each line is
 * matched with the order and the accepted quantity:
 * - quantity: at most what was accepted and is not on another invoice —
 *   always refused otherwise (OVER_INVOICED), no override;
 * - rate: taxable amount at most the order's for that quantity;
 * - GST: the order line's GST rate and type (CGST + SGST or IGST) on the
 *   invoiced taxable amount;
 * both within the invoice tolerance setting (default ₹1 per invoice).
 * A matched invoice is approved by the finance office; a mismatch goes
 * through M4 uni_proc_invoice_exception with a reason (the extra amount is
 * checked against the budget first).
 *
 * On approval, in one transaction: each invoice line is split over the
 * requisition lines of its order line (proc_invoice_charges, with their unit,
 * budget head and fund); each requisition line's M6 commitment is released by
 * its charge, at most what the order committed for it (the rest counts as
 * actual spend only); one journal is posted through the M5 adapter —
 * Dr expense (posting rule role expense_h<budget head id>, else expense;
 * capital lines capital_h<id> / capital) with the requisition line tags,
 * Dr gst_input_cgst / sgst / igst for lines with GST credit, Cr vendor_payable;
 * the order commitments are recomputed; the MSME due date is set from the
 * acceptance date of the goods invoiced. Cancelling an approved invoice is
 * allowed only before any payment: the journal is reversed and every release
 * is undone in M6.
 */
class UniversityVendorInvoiceService
{
    use UniversityPayablesSupport;

    private string $auditModule = 'UniversityProcurement';
    private $model;
    private ?UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    private UniversityBudgetControl $control;
    /** @var callable|null fn(array $voucher): int (AccountingService::createVoucher) */
    private $poster;
    private ?string $fileRoot;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?callable $poster, ?callable $audit = null, ?callable $today = null,
        ?callable $now = null, ?string $fileRoot = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->poster = $poster;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->fileRoot = $fileRoot;
        $this->control = new UniversityBudgetControl($model, $workflow, $audit, $this->today, $this->now, $scopes);
    }

    /** @return array<string, callable> listener for uni_proc_invoice_exception */
    public static function workflowListeners($model, ?callable $poster, ?callable $now = null): array
    {
        return [
            'uni_proc_invoice_exception' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $poster, $now): void {
                (new self($model, null, null, $poster, null, null, $now))->decideException($branchId, $id, $status, $instanceId);
            },
        ];
    }

    // ------------------------------------------------------------------ reads

    /** Filters: order_id, vendor_id, status, payment_status, q. */
    public function invoices(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);
        $where = [];
        foreach (['status', 'payment_status', 'q'] as $key) {
            if (is_string($filters[$key] ?? null) && trim($filters[$key]) !== '') {
                $where[$key] = mb_substr(trim($filters[$key]), 0, 60);
            }
        }
        foreach (['order_id', 'vendor_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }

        return array_map(fn ($i) => $this->present($i, false), $this->model->invoices($actor['branch_id'], $where));
    }

    public function invoice(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);

        return $this->present($this->requireInvoice($actor['branch_id'], $id), true);
    }

    // ------------------------------------------------------------------ write

    /** {order_id, vendor_invoice_no, vendor_invoice_date, posting_date?, lines: [{order_line_id, quantity, rate, discount_amount?, cgst_amount?, sgst_amount?, igst_amount?}]} */
    public function createInvoice(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $orderId = self::id($input['order_id'] ?? null);
        if ($orderId === null) {
            throw UniversityException::validation(['order_id' => 'Choose the purchase order.']);
        }
        $header = $this->headerFields($input, null);
        $id = $this->model->transaction(function () use ($actor, $branch, $orderId, $header, $input) {
            $o = $this->lockInvoiceableOrder($branch, $orderId);
            $header['year_id'] = $this->invoiceYear($branch, (int) $o['vendor_id'], $header, 0);
            [$lines, $totals] = $this->lineFields($branch, $o, $input['lines'] ?? null, 0);
            $id = $this->model->insertInvoice($header + $totals + ['fk_branchID' => $branch, 'vendor_id' => (int) $o['vendor_id'], 'order_id' => $orderId, 'created_by' => $actor['id'],
                'invoice_no' => $this->nextNumber($branch, (int) $actor['id'], 'proc_invoice', $this->model->year($branch, $header['year_id']))]);
            $this->model->replaceInvoiceLines($id, $lines);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $header + ['order_id' => $orderId], 'Vendor invoice recorded');

        return $this->invoice($actor, $id);
    }

    /** Same fields as create (except order_id) while draft or returned. */
    public function updateInvoice(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $current = $this->requireInvoice($branch, $id);
        $header = $this->headerFields($input, $current);
        $this->model->transaction(function () use ($branch, $id, $header, $input) {
            $i = $this->model->invoice($branch, $id, true);
            if (!in_array($i['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned invoice can be changed; this one is ' . $i['status'] . '.', 'INVALID_STATUS');
            }
            $o = $this->lockInvoiceableOrder($branch, (int) $i['order_id']);
            $header['year_id'] = $this->invoiceYear($branch, (int) $i['vendor_id'], $header, $id);
            $row = $header;
            if (array_key_exists('lines', $input)) {
                [$lines, $totals] = $this->lineFields($branch, $o, $input['lines'], $id);
                $this->model->replaceInvoiceLines($id, $lines);
                $row += $totals;
            }
            $this->model->updateInvoice($id, $row);
        });
        $this->log($actor, 'UPDATE', $id, [], $header, 'Vendor invoice updated');

        return $this->invoice($actor, $id);
    }

    /** Matches a draft / returned invoice again (accepted quantities may have changed) and returns it with the result. */
    public function match(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($branch, $id) {
            $i = $this->model->invoice($branch, $id, true);
            if ($i === null) {
                throw UniversityException::notFound('Invoice not found.');
            }
            if (in_array($i['status'], ['draft', 'returned'], true)) {
                $this->rematch($branch, $i);
            }
        });

        return $this->invoice($actor, $id);
    }

    /** A matched draft invoice: approved by the finance office, posted and released at once. */
    public function approve(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $result = $this->model->transaction(function () use ($actor, $branch, $id) {
            $i = $this->model->invoice($branch, $id, true);
            if ($i === null) {
                throw UniversityException::notFound('Invoice not found.');
            }
            if ($i['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft invoice can be approved here; this one is ' . $i['status'] . '.', 'INVALID_STATUS');
            }
            $i = $this->rematch($branch, $i);
            if ($i['match_status'] !== 'matched') {
                throw UniversityException::conflict('The invoice does not match the order (rate excess ' . $i['rate_excess'] . ', GST difference ' . $i['tax_difference']
                    . '). Send it for exception approval with a reason.', 'MATCH_EXCEPTION');
            }

            return $this->approveCore($actor, $branch, $id);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'approved'] + $result, 'Vendor invoice approved and posted');

        return $this->invoice($actor, $id) + ['warnings' => $result['warnings']];
    }

    /** {reason} A mismatched draft (or returned) invoice goes into uni_proc_invoice_exception. */
    public function submitException(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $warnings = $this->model->transaction(function () use ($actor, $branch, $id, $reason) {
            $i = $this->model->invoice($branch, $id, true);
            if ($i === null) {
                throw UniversityException::notFound('Invoice not found.');
            }
            if (!in_array($i['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned invoice can be sent; this one is ' . $i['status'] . '.', 'INVALID_STATUS');
            }
            $i = $this->rematch($branch, $i);
            if ($i['match_status'] === 'matched') {
                throw UniversityException::conflict('The invoice matches the order; approve it directly.', 'MATCHED');
            }
            $warnings = $this->checkExtraBudget($branch, $i);
            $this->model->updateInvoice($id, ['exception_reason' => $reason]);
            if ($i['status'] === 'returned') {
                $this->workflow->resubmit($actor, (int) $i['workflow_instance_id'], ['amount' => $i['invoice_total']]);
            } else {
                $this->workflow->submit($actor, ['document_type' => 'uni_proc_invoice_exception', 'document_id' => $id, 'org_unit_id' => $this->rootUnit($branch),
                    'amount' => $i['invoice_total'], 'document_ref' => mb_substr($i['invoice_no'] . ' ' . $i['vendor_name'], 0, 60)], true);
            }

            return $warnings;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'pending', 'reason' => $reason, 'warnings' => $warnings], 'Vendor invoice sent for exception approval');

        return $this->invoice($actor, $id) + ['warnings' => $warnings];
    }

    /** {reason, date?} Draft / returned: cancelled. Approved and unpaid: journal reversed on date (default today), releases undone. */
    public function cancel(array $actor, int $id, array $input): array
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
            $i = $this->model->invoice($branch, $id, true);
            if ($i === null) {
                throw UniversityException::notFound('Invoice not found.');
            }
            $cancel = ['status' => 'cancelled', 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)(), 'cancel_reason' => $reason];
            if (in_array($i['status'], ['draft', 'returned'], true)) {
                $this->model->updateInvoice($id, $cancel);

                return;
            }
            if ($i['status'] !== 'approved') {
                throw UniversityException::conflict('This invoice is ' . $i['status'] . '; ' . ($i['status'] === 'pending' ? 'withdraw it from the approvals screen.' : 'it cannot be cancelled.'), 'INVALID_STATUS');
            }
            if (self::dbPaise($i['paid_amount']) > 0 || ($pv = $this->model->unapprovedPaymentsOf($id)) !== []) {
                throw UniversityException::conflict('Payments were made or are being made on this invoice' . (isset($pv) && $pv !== [] ? ' (' . implode(', ', $pv) . ')' : '') . '; it cannot be cancelled.', 'INVOICE_PAID');
            }
            if ($date < $i['posting_date']) {
                throw UniversityException::validation(['date' => 'The reversal cannot be dated before the invoice was posted (' . $i['posting_date'] . ').']);
            }
            $this->model->order($branch, (int) $i['order_id'], true);
            $reversal = $this->adapter()->reverse($actor, 'proc_invoice', $id, 'approved', 'cancelled', $date, 'Cancelled vendor invoice ' . $i['invoice_no'] . ': ' . $reason);
            foreach ($this->model->charges($id) as $c) {
                if (self::dbPaise($c['released_amount']) > 0) {
                    $this->control->undoRelease($actor, ['source_module' => 'proc_requisition', 'document_id' => (int) $c['requisition_id'], 'line_key' => (string) $c['requisition_line_id'],
                        'step_key' => 'vi' . $id]);
                }
            }
            $this->model->updateInvoice($id, $cancel + ['reversal_posting_id' => $reversal['posting_id']]);
            $this->recommitOrder($actor, $branch, (int) $i['order_id'], 'vi' . $id . 'x');
            $this->refreshOrder($branch, (int) $i['order_id']);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason], 'Vendor invoice cancelled');

        return $this->invoice($actor, $id);
    }

    // ------------------------------------------------------------------- file

    /** Multipart file: the scanned invoice (replaces an earlier one while the invoice is not approved). */
    public function uploadFile(array $actor, int $id, ?array $file): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $i = $this->requireInvoice($actor['branch_id'], $id);
        if (in_array($i['status'], ['cancelled', 'rejected'], true) || ($i['status'] === 'approved' && $i['file_path'] !== null)) {
            throw UniversityException::conflict('The scanned invoice can be changed only before approval.', 'INVALID_STATUS');
        }
        $upload = $this->readUpload($file);
        $path = $this->writeFile($actor['branch_id'], 'vi/' . $id, $upload['content']);
        $this->model->updateInvoice($id, ['file_name' => $upload['name'], 'file_path' => $path, 'file_mime' => $upload['mime'], 'file_size' => strlen($upload['content']),
            'file_sha256' => hash('sha256', $upload['content'])]);
        $this->log($actor, 'UPDATE', $id, [], ['file' => $upload['name']], 'Vendor invoice scan uploaded');

        return $this->invoice($actor, $id);
    }

    /** @return array{content:string, name:string, mime:string} */
    public function downloadFile(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);
        $i = $this->requireInvoice($actor['branch_id'], $id);
        if ($i['file_path'] === null) {
            throw UniversityException::notFound('No scanned invoice was uploaded.');
        }

        return ['content' => $this->readFile($i['file_path'], $i['file_sha256']), 'name' => $i['file_name'], 'mime' => $i['file_mime']];
    }

    // --------------------------------------------------------------- listener

    /** Listener body for uni_proc_invoice_exception. */
    public function decideException(int $branchId, int $id, string $status, int $instanceId): void
    {
        $i = $this->model->invoice($branchId, $id, true);
        if ($i === null) {
            return;
        }
        if ($status === 'approved') {
            $this->model->updateInvoice($id, ['workflow_instance_id' => $instanceId]);
            $this->approveCore($this->approverActor($branchId, $instanceId), $branchId, $id);

            return;
        }
        $this->model->updateInvoice($id, ['workflow_instance_id' => $instanceId, 'status' => ['rejected' => 'rejected', 'cancelled' => 'draft'][$status] ?? $status]);
    }

    // ---------------------------------------------------------------- private

    private function requireInvoice(int $branchId, int $id): array
    {
        $i = $id > 0 ? $this->model->invoice($branchId, $id) : null;
        if ($i === null) {
            throw UniversityException::notFound('Invoice not found.');
        }

        return $i;
    }

    private function adapter(): UniversityPostingAdapter
    {
        if ($this->poster === null) {
            throw new RuntimeException('Posting to the books is not configured.');
        }

        return new UniversityPostingAdapter($this->model, $this->poster, $this->audit, $this->today, $this->now);
    }

    /** The order, locked: something accepted on it, and not everything invoiced and paid. */
    private function lockInvoiceableOrder(int $branchId, int $orderId): array
    {
        $o = $this->model->order($branchId, $orderId, true);
        if ($o === null) {
            throw UniversityException::notFound('Purchase order not found.');
        }
        if (!in_array($o['status'], ['partly_received', 'received'], true)) {
            throw UniversityException::conflict('Invoices are recorded once goods or services were accepted on the order; it is ' . str_replace('_', ' ', $o['status']) . '.', 'NOTHING_ACCEPTED');
        }

        return $o;
    }

    private function headerFields(array $input, ?array $current): array
    {
        $errors = [];
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $number = $this->text($pick('vendor_invoice_no'), 50, 'vendor_invoice_no', $errors, true, 'Vendor invoice number');
        $row = ['vendor_invoice_no' => $number === null ? null : mb_strtoupper(preg_replace('/\s+/', '', $number)),
            'vendor_invoice_date' => $this->date($pick('vendor_invoice_date'), 'vendor_invoice_date', $errors, true, 'Vendor invoice date'),
            'posting_date' => $this->date($pick('posting_date') ?? ($this->today)(), 'posting_date', $errors, true, 'Posting date')];
        if ($row['vendor_invoice_date'] !== null && $row['vendor_invoice_date'] > ($this->today)()) {
            $errors['vendor_invoice_date'] = 'The invoice date cannot be in the future.';
        }
        if ($row['vendor_invoice_date'] !== null && $row['posting_date'] !== null && $row['posting_date'] < $row['vendor_invoice_date']) {
            $errors['posting_date'] = 'The posting date cannot be before the invoice date.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    /** Financial year of the vendor invoice date; the vendor's invoice number must be new in it (M8b-Q4). */
    private function invoiceYear(int $branchId, int $vendorId, array $header, int $exceptId): int
    {
        $year = $this->model->yearCovering($branchId, $header['vendor_invoice_date']);
        if ($year === null) {
            throw UniversityException::conflict('No financial year covers ' . $header['vendor_invoice_date'] . '.', 'NO_FIN_YEAR');
        }
        if (($taken = $this->model->vendorInvoiceTaken($vendorId, (int) $year['id'], $header['vendor_invoice_no'], $exceptId)) !== null) {
            throw new UniversityException(409, 'Invoice ' . $header['vendor_invoice_no'] . ' of this vendor is already recorded in ' . $year['code'] . ' (' . $taken . ').', 'DUPLICATE_INVOICE',
                [['field' => 'vendor_invoice_no', 'message' => 'Already recorded as ' . $taken . '.', 'code' => 'DUPLICATE_INVOICE']]);
        }

        return (int) $year['id'];
    }

    /**
     * Validates invoice lines against the order and the accepted quantity and works out amounts, expected amounts and the match.
     * @return array{0: list<array>, 1: array} lines and invoice totals (with match fields)
     */
    private function lineFields(int $branchId, array $o, $value, int $invoiceId): array
    {
        if (!is_array($value) || $value === [] || count($value) > 200) {
            throw UniversityException::validation(['lines' => 'Send 1 to 200 lines.']);
        }
        $q = $this->orderQuantities((int) $o['id'], 0, $invoiceId);
        $errors = [];
        $lines = [];
        $over = [];
        foreach (array_values($value) as $n => $item) {
            $f = "lines.$n.";
            $lineId = is_array($item) ? self::id($item['order_line_id'] ?? null) : null;
            $x = $lineId === null ? null : ($q[$lineId] ?? null);
            if ($x === null || isset($lines[$lineId])) {
                $errors[$f . 'order_line_id'] = 'Choose each line of this order once.';
                continue;
            }
            $qty = self::milli($item['quantity'] ?? null);
            $rate = self::paise($item['rate'] ?? null);
            $discount = self::moneyOrZero($item['discount_amount'] ?? null);
            if ($qty === null) {
                $errors[$f . 'quantity'] = 'Quantity: more than 0, with up to 3 decimals.';
                continue;
            }
            if ($rate === null || $discount === null) {
                $errors[$f . ($rate === null ? 'rate' : 'discount_amount')] = 'Amounts: 0 or more, with up to 2 decimals.';
                continue;
            }
            $left = $x['accepted'] - $x['live'];
            if ($qty > $left) {
                $over[] = ['field' => $f . 'quantity', 'message' => 'Line ' . $x['line']['line_no'] . ': invoiced ' . self::qtyText($qty) . ', but only ' . self::qtyText(max(0, $left))
                    . ' accepted and not on another invoice (accepted ' . self::qtyText($x['accepted']) . ', on invoices ' . self::qtyText($x['live']) . ').', 'code' => 'OVER_INVOICED'];
                continue;
            }
            $l = $x['line'];
            $basic = self::mulDiv($rate, $qty, 1000);
            if ($discount > $basic) {
                $errors[$f . 'discount_amount'] = 'Discount cannot be more than the line amount.';
                continue;
            }
            $taxable = $basic - $discount;
            $orderQty = $x['ordered'];
            $expected = ['taxable' => self::mulDiv(self::dbPaise($l['taxable_amount']), $qty, $orderQty)] + self::orderGst($l, $taxable);
            $tax = [];
            foreach (['cgst', 'sgst', 'igst'] as $k) {
                $tax[$k] = self::moneyOrZero($item[$k . '_amount'] ?? null, null);
                if ($tax[$k] === null && ($item[$k . '_amount'] ?? null) !== null && ($item[$k . '_amount'] ?? null) !== '') {
                    $errors[$f . $k . '_amount'] = 'Amounts: 0 or more, with up to 2 decimals.';
                }
                // Not given: the order's GST rate on the invoiced taxable amount.
                $tax[$k] ??= $expected[$k];
            }
            $total = $taxable + $tax['cgst'] + $tax['sgst'] + $tax['igst'];
            $credit = (int) $l['gst_credit'];
            $lines[$lineId] = ['order_line_id' => $lineId, 'quantity' => $qty, 'rate' => $rate, 'basic' => $basic, 'discount' => $discount, 'taxable' => $taxable, 'tax' => $tax,
                'total' => $total, 'credit' => $credit, 'budget' => $credit ? $taxable : $total, 'expected' => $expected];
        }
        if ($over !== []) {
            throw new UniversityException(409, 'Invoiced more than was accepted. ' . $over[0]['message'], 'OVER_INVOICED', $over);
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $totals = ['taxable_total' => 0, 'cgst_total' => 0, 'sgst_total' => 0, 'igst_total' => 0, 'invoice_total' => 0, 'budget_total' => 0];
        $rows = [];
        foreach ($lines as $l) {
            $totals['taxable_total'] += $l['taxable'];
            foreach (['cgst', 'sgst', 'igst'] as $k) {
                $totals[$k . '_total'] += $l['tax'][$k];
            }
            $totals['invoice_total'] += $l['total'];
            $totals['budget_total'] += $l['budget'];
            $rows[] = ['order_line_id' => $l['order_line_id'], 'quantity' => self::qtyText($l['quantity']), 'rate' => self::rupees($l['rate']), 'basic_amount' => self::rupees($l['basic']),
                'discount_amount' => self::rupees($l['discount']), 'taxable_amount' => self::rupees($l['taxable']), 'cgst_amount' => self::rupees($l['tax']['cgst']),
                'sgst_amount' => self::rupees($l['tax']['sgst']), 'igst_amount' => self::rupees($l['tax']['igst']), 'line_total' => self::rupees($l['total']), 'gst_credit' => $l['credit'],
                'budget_amount' => self::rupees($l['budget']), 'expected_taxable' => self::rupees($l['expected']['taxable']),
                'expected_tax' => self::rupees($l['expected']['cgst'] + $l['expected']['sgst'] + $l['expected']['igst'])];
        }
        $match = $this->matchFields($branchId, array_map(static fn ($l) => ['taxable' => $l['taxable'], 'tax' => $l['tax'], 'expected' => $l['expected']], $lines));

        return [$rows, array_map(static fn (int $v) => self::rupees($v), $totals) + $match];
    }

    /** GST of the order line (its rate and type: CGST + SGST or IGST) on a taxable amount, in paise. */
    private static function orderGst(array $orderLine, int $taxable): array
    {
        $rate = self::dbPaise($orderLine['gst_rate']);
        $half = $orderLine['gst_type'] === 'intra' ? self::mulDiv($taxable, $rate, 20000) : 0;

        return ['cgst' => $half, 'sgst' => $half, 'igst' => $orderLine['gst_type'] === 'inter' ? self::mulDiv($taxable, $rate, 10000) : 0];
    }

    /** Rate excess and GST difference against the tolerance (M8b-Q5). Lines: {taxable, tax{cgst,sgst,igst}, expected{taxable,cgst,sgst,igst}} in paise. */
    private function matchFields(int $branchId, array $lines): array
    {
        $excess = 0;
        $diff = 0;
        foreach ($lines as $l) {
            $excess += max(0, $l['taxable'] - $l['expected']['taxable']);
            foreach (['cgst', 'sgst', 'igst'] as $k) {
                $diff += abs($l['tax'][$k] - $l['expected'][$k]);
            }
        }
        $tolerance = self::paise($this->settingsRow($branchId)['invoice_tolerance']);

        return ['rate_excess' => self::rupees($excess), 'tax_difference' => self::rupees($diff), 'match_status' => $excess > $tolerance || $diff > $tolerance ? 'exception' : 'matched'];
    }

    /** Re-reads the stored lines, checks quantities again and stores the match; returns the invoice row. */
    private function rematch(int $branchId, array $i): array
    {
        $q = $this->orderQuantities((int) $i['order_id'], 0, (int) $i['id']);
        $lines = [];
        $over = [];
        foreach ($this->model->invoiceLines((int) $i['id']) as $n => $l) {
            $x = $q[(int) $l['order_line_id']];
            $qty = self::dbMilli($l['quantity']);
            if ($qty > $x['accepted'] - $x['live']) {
                $over[] = ['field' => "lines.$n.quantity", 'message' => 'Line ' . $l['line_no'] . ': only ' . self::qtyText(max(0, $x['accepted'] - $x['live'])) . ' accepted and not on another invoice.', 'code' => 'OVER_INVOICED'];
            }
            $orderLine = $x['line'];
            $lines[] = ['taxable' => self::dbPaise($l['taxable_amount']), 'tax' => ['cgst' => self::dbPaise($l['cgst_amount']), 'sgst' => self::dbPaise($l['sgst_amount']), 'igst' => self::dbPaise($l['igst_amount'])],
                'expected' => ['taxable' => self::mulDiv(self::dbPaise($orderLine['taxable_amount']), $qty, $x['ordered'])] + self::orderGst($orderLine, self::dbPaise($l['taxable_amount']))];
        }
        if ($over !== []) {
            throw new UniversityException(409, 'Invoiced more than was accepted. ' . $over[0]['message'], 'OVER_INVOICED', $over);
        }
        $match = $this->matchFields($branchId, $lines);
        $this->model->updateInvoice((int) $i['id'], $match);

        return $match + $i;
    }

    /**
     * How each invoice line splits over the requisition lines of its order line, and how much of each charge M6 can release
     * (at most what the order committed for that requisition line, less earlier approved invoices).
     * @return list<array{invoice_line_id:int, order_line_id:int, requisition_line_id:int, requisition_id:int, quantity:int, budget:int, release:int, unit:int, head:int, fund:int, capital:bool}>
     */
    private function planCharges(array $i): array
    {
        $orderLines = array_column($this->model->orderLines((int) $i['order_id']), null, 'id');
        $done = $this->model->approvedCharges((int) $i['order_id'], (int) $i['id']);
        $reqLines = [];
        $out = [];
        foreach ($this->model->invoiceLines((int) $i['id']) as $l) {
            $ol = $orderLines[(int) $l['order_line_id']];
            $sources = $ol['sources'];
            $qtyLeft = self::dbMilli($l['quantity']);
            $budgetLeft = self::dbPaise($l['budget_amount']);
            $orderLeft = self::dbMilli($ol['quantity']);
            foreach ($sources as $k => $s) {
                $sq = self::dbMilli($s['quantity']);
                $last = $k === count($sources) - 1;
                $qty = $last ? $qtyLeft : self::mulDiv(self::dbMilli($l['quantity']), $sq, self::dbMilli($ol['quantity']));
                $budget = $last ? $budgetLeft : self::mulDiv($budgetLeft, $sq, $orderLeft);
                $qtyLeft -= $qty;
                $budgetLeft -= $budget;
                $orderLeft -= $sq;
                $reqLineId = (int) $s['requisition_line_id'];
                $cap = max(0, self::dbPaise($s['amount']) - self::dbPaise($done[$ol['id'] . ':' . $reqLineId]['released'] ?? '0'));
                $reqLines[$reqLineId] ??= $this->model->requisitionLines((int) $i['fk_branchID'], ['ids' => [$reqLineId]])[0];
                if ($qty <= 0 && $budget <= 0) {
                    continue;
                }
                $out[] = ['invoice_line_id' => (int) $l['id'], 'order_line_id' => (int) $ol['id'], 'requisition_line_id' => $reqLineId, 'requisition_id' => (int) $s['requisition_id'],
                    'quantity' => max(1, $qty), 'budget' => $budget, 'release' => min($budget, $cap), 'unit' => (int) $s['org_unit_id'], 'head' => (int) $s['budget_head_id'], 'fund' => (int) $s['fund_id'],
                    'capital' => $ol['item_class'] === 'capital', 'commitment_status' => $reqLines[$reqLineId]['commitment_status'],
                    'project' => isset($reqLines[$reqLineId]['project_id']) && $reqLines[$reqLineId]['project_id'] !== null ? (int) $reqLines[$reqLineId]['project_id'] : null];
            }
        }

        return $out;
    }

    /** The amount charged beyond what the order committed is checked against the budget like an order increase (M8b-Q5). */
    private function checkExtraBudget(int $branchId, array $i): array
    {
        $year = $this->model->yearCovering($branchId, $i['posting_date']);
        if ($year === null) {
            throw UniversityException::conflict('No financial year covers ' . $i['posting_date'] . '.', 'NO_FIN_YEAR');
        }
        $extra = [];
        foreach ($this->planCharges($i) as $c) {
            if ($c['budget'] > $c['release']) {
                $key = $c['unit'] . ':' . $c['head'] . ':' . $c['fund'];
                $extra[$key] = ($extra[$key] ?? 0) + $c['budget'] - $c['release'];
            }
        }
        $warnings = [];
        foreach ($extra as $key => $amount) {
            [$unit, $head, $fund] = array_map('intval', explode(':', $key));
            $available = self::dbPaise($this->availableFor($branchId, (int) $year['id'], $unit, $head, $fund) ?? '0');
            if ($amount <= $available) {
                continue;
            }
            $short = 'Charged ' . self::rupees($amount) . ' beyond the order, available ' . self::rupees($available) . ', short by ' . self::rupees($amount - $available) . '.';
            if ($this->controlFor($branchId, $head)['control_mode'] === 'block') {
                throw new UniversityException(409, 'Not enough budget. ' . $short, 'BUDGET_EXCEEDED', [['field' => 'lines', 'message' => $short, 'code' => 'BUDGET_EXCEEDED']]);
            }
            $warnings[] = 'Over budget. ' . $short;
        }

        return $warnings;
    }

    /** Approval in one transaction: charges, M6 releases, journal, MSME dates, order commitments and status. */
    private function approveCore(array $actor, int $branchId, int $id): array
    {
        $i = $this->model->invoice($branchId, $id, true);
        $o = $this->model->order($branchId, (int) $i['order_id'], true);
        $q = $this->orderQuantities((int) $i['order_id'], 0, $id);
        foreach ($this->model->invoiceLines($id) as $l) {
            $x = $q[(int) $l['order_line_id']];
            if ($x['approved'] + self::dbMilli($l['quantity']) > $x['accepted']) {
                throw UniversityException::conflict('Line ' . $l['line_no'] . ' would be invoiced beyond what was accepted.', 'OVER_INVOICED');
            }
        }
        $plan = $this->planCharges($i);
        // Journal first: a missing posting rule or a closed month stops everything before the budget moves.
        $posting = $this->post($actor, $branchId, $i, $plan);
        $warnings = [];
        foreach ($plan as $c) {
            $released = 0;
            if ($c['release'] > 0 && in_array($c['commitment_status'], UniversityBudgetControl::OPEN, true)) {
                $r = $this->control->release($actor, ['source_module' => 'proc_requisition', 'document_id' => $c['requisition_id'], 'line_key' => (string) $c['requisition_line_id'],
                    'amount' => self::rupees($c['release']), 'step_key' => 'vi' . $id]);
                $released = self::paise($r['released_now']);
            }
            if ($c['budget'] > $released) {
                $warnings[] = 'Requisition line ' . $c['requisition_line_id'] . ': ' . self::rupees($c['budget'] - $released) . ' charged beyond what the order committed; it counts as actual spend only.';
            }
            $this->model->insertCharge(['invoice_line_id' => $c['invoice_line_id'], 'requisition_line_id' => $c['requisition_line_id'], 'quantity' => self::qtyText($c['quantity']),
                'budget_amount' => self::rupees($c['budget']), 'released_amount' => self::rupees($released), 'org_unit_id' => $c['unit'], 'budget_head_id' => $c['head'], 'fund_id' => $c['fund']]);
        }
        $this->model->updateInvoice($id, ['status' => 'approved', 'posting_id' => $posting['posting_id'], 'approved_by' => $actor['id'], 'approved_at' => ($this->now)()] + $this->msmeFields($branchId, $o, $i, $q));
        $this->recommitOrder($actor, $branchId, (int) $i['order_id'], 'vi' . $id . 'a');
        $this->refreshOrder($branchId, (int) $i['order_id']);

        return ['voucher_id' => $posting['voucher_id'], 'warnings' => $warnings];
    }

    /** Dr expense / capital by tags, Dr GST input (credit lines), Cr vendor payable. */
    private function post(array $actor, int $branchId, array $i, array $plan): array
    {
        $date = $i['posting_date'];
        $roles = [];
        $role = function (bool $capital, int $head) use ($branchId, $date, &$roles): string {
            $base = $capital ? 'capital' : 'expense';
            $key = $base . '_h' . $head;

            return $roles[$key] ??= $this->model->ruleFor($branchId, 'proc_invoice', 'approved', $key, $date) !== null ? $key : $base;
        };
        $debits = [];
        foreach ($plan as $c) {
            $r = $role($c['capital'], $c['head']);
            $k = $r . ':' . $c['unit'] . ':' . $c['head'] . ':' . $c['fund'] . ':' . ($c['project'] ?? '');
            $debits[$k] ??= ['role' => $r, 'entry_type' => 'Dr', 'amount' => 0, 'tags' => ['org_unit_id' => $c['unit'], 'budget_head_id' => $c['head'], 'fund_id' => $c['fund']]
                + ($c['project'] === null ? [] : ['project_id' => $c['project']])];
            $debits[$k]['amount'] += $c['budget'];
        }
        $gst = ['cgst' => 0, 'sgst' => 0, 'igst' => 0];
        foreach ($this->model->invoiceLines((int) $i['id']) as $l) {
            if ((int) $l['gst_credit'] === 1) {
                foreach ($gst as $k => $v) {
                    $gst[$k] += self::dbPaise($l[$k . '_amount']);
                }
            }
        }
        $lines = array_values(array_filter($debits, static fn ($d) => $d['amount'] > 0));
        foreach ($gst as $k => $v) {
            if ($v > 0) {
                $lines[] = ['role' => 'gst_input_' . $k, 'entry_type' => 'Dr', 'amount' => $v];
            }
        }
        $lines[] = ['role' => 'vendor_payable', 'entry_type' => 'Cr', 'amount' => self::dbPaise($i['invoice_total'])];
        $lines = array_map(static fn ($l) => ['amount' => self::rupees($l['amount'])] + $l, $lines);

        return $this->adapter()->post($actor, ['source_module' => 'proc_invoice', 'document_id' => (int) $i['id'], 'event' => 'approved', 'date' => $date, 'voucher_type' => 'Journal',
            'narration' => 'Vendor invoice ' . $i['invoice_no'] . ' (' . $i['vendor_name'] . ' no. ' . $i['vendor_invoice_no'] . ' of ' . $i['vendor_invoice_date'] . ') against ' . $i['po_no'], 'lines' => $lines]);
    }

    /**
     * Acceptance date of the goods invoiced (the date the last of them was accepted, oldest acceptances counted first) and the due
     * date: + payment terms, at most 45 days for micro / small vendors with a Udyam valid on that date (M8b-Q8).
     */
    private function msmeFields(int $branchId, array $o, array $i, array $q): array
    {
        $timeline = [];
        foreach ($this->model->acceptanceTimeline((int) $o['id']) as $t) {
            $timeline[(int) $t['order_line_id']][] = [$t['accepted_on'], self::dbMilli($t['accepted_quantity'])];
        }
        $acceptance = null;
        foreach ($this->model->invoiceLines((int) $i['id']) as $l) {
            $need = $q[(int) $l['order_line_id']]['approved'] + self::dbMilli($l['quantity']);
            $sum = 0;
            foreach ($timeline[(int) $l['order_line_id']] ?? [] as [$date, $qty]) {
                $sum += $qty;
                if ($sum >= $need) {
                    $acceptance = max($acceptance ?? $date, $date);
                    break;
                }
            }
        }
        $acceptance ??= $this->model->lastAcceptance((int) $o['id']);
        $vendor = $this->model->vendorProfile((int) $o['vendor_id']) ?? [];
        $msme = in_array($o['msme_category'], ['micro', 'small'], true) && !empty($vendor['udyam_number']) && ($vendor['msme_valid_till'] === null || $vendor['msme_valid_till'] >= $acceptance);
        $terms = (int) ($vendor['payment_terms_days'] ?? 30);
        if ($msme) {
            $terms = min($terms, 45);
        }

        return ['msme_applicable' => $msme ? 1 : 0, 'acceptance_date' => $acceptance, 'due_date' => (new DateTimeImmutable($acceptance))->modify('+' . $terms . ' days')->format('Y-m-d')];
    }

    private function present(array $i, bool $detail): array
    {
        $out = ['id' => (int) $i['id'], 'invoice_no' => $i['invoice_no'], 'vendor_id' => (int) $i['vendor_id'], 'vendor_name' => $i['vendor_name'], 'order_id' => (int) $i['order_id'], 'po_no' => $i['po_no'],
            'year_code' => $i['year_code'], 'vendor_invoice_no' => $i['vendor_invoice_no'], 'vendor_invoice_date' => $i['vendor_invoice_date'], 'posting_date' => $i['posting_date'],
            'taxable_total' => $i['taxable_total'], 'cgst_total' => $i['cgst_total'], 'sgst_total' => $i['sgst_total'], 'igst_total' => $i['igst_total'], 'invoice_total' => $i['invoice_total'],
            'budget_total' => $i['budget_total'], 'match_status' => $i['match_status'], 'rate_excess' => $i['rate_excess'], 'tax_difference' => $i['tax_difference'], 'exception_reason' => $i['exception_reason'],
            'status' => $i['status'], 'workflow_instance_id' => $i['workflow_instance_id'] === null ? null : (int) $i['workflow_instance_id'], 'approval_status' => $i['approval_status'],
            'posting_id' => $i['posting_id'] === null ? null : (int) $i['posting_id'], 'reversal_posting_id' => $i['reversal_posting_id'] === null ? null : (int) $i['reversal_posting_id'],
            'msme_applicable' => (bool) (int) $i['msme_applicable'], 'msme_category' => $i['msme_category'], 'acceptance_date' => $i['acceptance_date'], 'due_date' => $i['due_date'],
            'paid_amount' => $i['paid_amount'], 'outstanding' => self::rupees(in_array($i['status'], ['approved'], true) ? self::dbPaise($i['invoice_total']) - self::dbPaise($i['paid_amount']) : 0),
            'payment_status' => $i['payment_status'], 'has_file' => $i['file_path'] !== null, 'file_name' => $i['file_name'], 'approved_at' => $i['approved_at'],
            'cancelled_at' => $i['cancelled_at'], 'cancel_reason' => $i['cancel_reason'], 'created_by' => (int) $i['created_by'], 'created_at' => $i['created_at']];
        if ($detail) {
            $out['lines'] = array_map(static fn ($l) => ['id' => (int) $l['id'], 'order_line_id' => (int) $l['order_line_id'], 'line_no' => (int) $l['line_no'], 'line_kind' => $l['line_kind'],
                'description' => $l['description'], 'unit_name' => $l['unit_name'], 'quantity' => $l['quantity'], 'rate' => $l['rate'], 'order_rate' => $l['order_rate'], 'basic_amount' => $l['basic_amount'],
                'discount_amount' => $l['discount_amount'], 'taxable_amount' => $l['taxable_amount'], 'expected_taxable' => $l['expected_taxable'], 'cgst_amount' => $l['cgst_amount'],
                'sgst_amount' => $l['sgst_amount'], 'igst_amount' => $l['igst_amount'], 'expected_tax' => $l['expected_tax'], 'line_total' => $l['line_total'], 'gst_credit' => (bool) (int) $l['gst_credit'],
                'budget_amount' => $l['budget_amount']], $this->model->invoiceLines((int) $i['id']));
            $out['charges'] = array_map(static fn ($c) => ['requisition_line_id' => (int) $c['requisition_line_id'], 'req_no' => $c['req_no'], 'requisition_line_no' => (int) $c['requisition_line_no'],
                'order_line_id' => (int) $c['order_line_id'], 'org_unit_name' => $c['org_unit_name'], 'head_code' => $c['head_code'], 'fund_code' => $c['fund_code'], 'quantity' => $c['quantity'],
                'budget_amount' => $c['budget_amount'], 'released_amount' => $c['released_amount']], $this->model->charges((int) $i['id']));
            $out['payments'] = array_map(static fn ($p) => ['payment_id' => (int) $p['payment_id'], 'pv_no' => $p['pv_no'], 'payment_date' => $p['payment_date'], 'gross_amount' => $p['gross_amount'],
                'tds_amount' => $p['tds_amount'], 'gst_tds_amount' => $p['gst_tds_amount'], 'net_amount' => $p['net_amount']], $this->model->approvedPaymentRows([(int) $i['id']]));
        }

        return $out;
    }
}
