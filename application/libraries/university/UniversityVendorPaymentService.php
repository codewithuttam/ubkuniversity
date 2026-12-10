<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPayablesSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * Vendor payments with TDS, M8b settings and payables reports (module M8b;
 * M8b-Q7, Q8).
 *
 * A payment is made to one vendor from a paying account (a posting rule of
 * proc_payment / approved with a role bank_..., set up by the finance office)
 * and settles one or more of the vendor's approved invoices, fully or in part.
 * TDS is worked out on the first payment of each invoice: the section comes
 * from the M7 vendor profile, the rate from proc_tds_rates in force on the
 * payment date (individual / HUF / proprietor or other), the base is the
 * invoice's taxable amount (no GST), and it applies when the invoice is above
 * the single-bill threshold or the vendor's approved invoices in the year are
 * above the yearly one; without a PAN the rate is at least twice the rate and
 * the no-PAN setting (20 %). The finance office may change the TDS with a
 * reason. GST TDS (setting, off by default) is taken on orders whose taxable
 * value is above the threshold. Amounts are rounded to the rupee.
 *
 * The payment goes through M4 uni_proc_payment (bands by amount); on final
 * approval one Payment voucher is posted (Dr vendor_payable, Cr the bank role,
 * Cr tds_payable / gst_tds_payable) and the invoices' paid amounts move. An
 * approved payment can be cancelled (bounced cheque, wrong UTR): the voucher
 * is reversed and the invoices are open again.
 *
 * M9-Q9: the same payment can also settle the vendor's approved expense bills
 * (uni_exp_bills, no purchase order; rows in uni_exp_bill_payments), with TDS
 * worked out the same way on the bill's taxable amount; no GST TDS on bills.
 */
class UniversityVendorPaymentService
{
    use UniversityPayablesSupport;

    private const MAX_INVOICES = 100;

    private string $auditModule = 'UniversityProcurement';
    private $model;
    private ?UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    private UniversityBudgetControl $control;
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

    public function __construct($model, ?UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?callable $poster, ?callable $audit = null, ?callable $today = null,
        ?callable $now = null, $pdf = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->poster = $poster;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->pdf = $pdf;
        $this->control = new UniversityBudgetControl($model, $workflow, $audit, $this->today, $this->now, $scopes);
    }

    /** @return array<string, callable> listener for uni_proc_payment */
    public static function workflowListeners($model, ?callable $poster, ?callable $now = null): array
    {
        return [
            'uni_proc_payment' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $poster, $now): void {
                (new self($model, null, null, $poster, null, null, $now))->decidePayment($branchId, $id, $status, $instanceId);
            },
        ];
    }

    // --------------------------------------------------------------- settings

    public function settings(array $actor): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);

        return $this->settingsRow($actor['branch_id']);
    }

    /** Any of: receipt_tolerance_pct (0-20), invoice_tolerance (0-1000), no_pan_tds_rate (0-50), gst_tds_enabled, gst_tds_rate (0-10), gst_tds_threshold, msme_bank_rate (0-30), msme_due_soon_days (1-60). */
    public function saveSettings(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $limits = ['receipt_tolerance_pct' => 2000, 'invoice_tolerance' => 100000, 'no_pan_tds_rate' => 5000, 'gst_tds_rate' => 1000, 'gst_tds_threshold' => 999999999999999, 'msme_bank_rate' => 3000];
        $errors = [];
        $row = [];
        foreach ($limits as $key => $max) {
            if (array_key_exists($key, $input)) {
                $v = self::paise($input[$key]);
                if ($v === null || $v > $max) {
                    $errors[$key] = 'A number from 0 to ' . self::rupees($max) . ', with up to 2 decimals.';
                    continue;
                }
                $row[$key] = self::rupees($v);
            }
        }
        if (array_key_exists('gst_tds_enabled', $input)) {
            $row['gst_tds_enabled'] = in_array($input['gst_tds_enabled'], [true, 1, '1', 'true'], true) ? 1 : 0;
        }
        if (array_key_exists('msme_due_soon_days', $input)) {
            $v = $input['msme_due_soon_days'];
            $n = is_int($v) ? $v : (is_string($v) && ctype_digit($v) ? (int) $v : 0);
            if ($n < 1 || $n > 60) {
                $errors['msme_due_soon_days'] = 'From 1 to 60 days.';
            }
            $row['msme_due_soon_days'] = $n;
        }
        if ($errors !== [] || $row === []) {
            throw UniversityException::validation($errors ?: ['settings' => 'Send at least one setting.']);
        }
        $old = $this->settingsRow($actor['branch_id']);
        $this->model->saveSettings($actor['branch_id'], array_merge($old, $row, ['updated_by' => $actor['id']]));
        $this->log($actor, 'UPDATE', 0, $old, $row, 'Procurement settings saved');

        return $this->settingsRow($actor['branch_id']);
    }

    // -------------------------------------------------------------- TDS rates

    /** All rates; sample sections 194C and 194J are created on first use (the finance office checks and changes them). */
    public function tdsRates(array $actor): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);
        $branch = $actor['branch_id'];
        if ($this->model->countTdsRates($branch) === 0) {
            foreach ([['194C', 'Payments to contractors (works, supply of labour, printing, transport)', '1.00', '2.00', '30000.00', '100000.00'],
                ['194J', 'Fees for professional or technical services', '10.00', '10.00', '50000.00', null]] as [$section, $text, $ind, $other, $single, $annual]) {
                $this->model->insertTdsRate(['fk_branchID' => $branch, 'section' => $section, 'description' => $text, 'rate_individual' => $ind, 'rate_other' => $other,
                    'single_threshold' => $single, 'annual_threshold' => $annual, 'effective_from' => '2025-04-01', 'created_by' => $actor['id']]);
            }
        }

        return array_map(static fn ($r) => self::presentRate($r), $this->model->tdsRates($branch));
    }

    /** {section, description, rate_individual, rate_other, single_threshold?, annual_threshold?, effective_from, status?} */
    public function saveTdsRate(array $actor, ?int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $current = $id === null ? null : $this->model->tdsRate($branch, $id);
        if ($id !== null && $current === null) {
            throw UniversityException::notFound('TDS rate not found.');
        }
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $errors = [];
        $section = strtoupper(trim((string) ($pick('section') ?? '')));
        if (!preg_match('/^[0-9]{3}[A-Z0-9()]{0,7}$/', $section)) {
            $errors['section'] = 'Section as on the vendor profile, e.g. 194C.';
        }
        $row = ['section' => $section, 'description' => $this->text($pick('description'), 150, 'description', $errors, true, 'Description'),
            'effective_from' => $this->date($pick('effective_from'), 'effective_from', $errors, true, 'Effective from')];
        foreach (['rate_individual' => true, 'rate_other' => true, 'single_threshold' => false, 'annual_threshold' => false] as $key => $required) {
            $v = $pick($key);
            if (!$required && ($v === null || $v === '')) {
                $row[$key] = null;
                continue;
            }
            $p = self::paise($v);
            if ($p === null || ($required && $p > 5000)) {
                $errors[$key] = $required ? 'Rate from 0 to 50 %, with up to 2 decimals.' : 'Amount 0 or more, with up to 2 decimals, or empty for no threshold.';
                continue;
            }
            $row[$key] = self::rupees($p);
        }
        $status = $pick('status') ?? 'active';
        if (!in_array($status, ['active', 'inactive'], true)) {
            $errors['status'] = 'Status: active or inactive.';
        }
        $row['status'] = $status;
        if (!isset($errors['section']) && $row['effective_from'] !== null && $this->model->tdsTaken($branch, $section, $row['effective_from'], $id ?? 0)) {
            $errors['effective_from'] = 'Section ' . $section . ' already has a rate from ' . $row['effective_from'] . '.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($id === null) {
            $id = $this->model->insertTdsRate($row + ['fk_branchID' => $branch, 'created_by' => $actor['id']]);
            $this->log($actor, 'CREATE', $id, [], $row, 'TDS rate added');
        } else {
            $this->model->updateTdsRate($branch, $id, $row);
            $this->log($actor, 'UPDATE', $id, $current, $row, 'TDS rate changed');
        }

        return self::presentRate($this->model->tdsRate($branch, $id));
    }

    /** {date?} Paying accounts: bank_... roles of proc_payment / approved posting rules in force. */
    public function payingAccounts(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);
        $errors = [];
        $date = $this->date($filters['date'] ?? ($this->today)(), 'date', $errors, true, 'Date');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return array_map(static fn ($r) => ['bank_role' => $r['line_role'], 'ledger_id' => (int) $r['ledger_id'], 'ledger_name' => $r['ledger_name'], 'ledger_code' => $r['ledger_code'],
            'active' => $r['ledger_status'] === 'active', 'effective_from' => $r['effective_from']], $this->model->payingAccounts($actor['branch_id'], $date));
    }

    // ------------------------------------------------------------------ reads

    /** Filters: vendor_id, status, q. */
    public function payments(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);
        $where = [];
        foreach (['status', 'q'] as $key) {
            if (is_string($filters[$key] ?? null) && trim($filters[$key]) !== '') {
                $where[$key] = mb_substr(trim($filters[$key]), 0, 60);
            }
        }
        if (($v = self::id($filters['vendor_id'] ?? null)) !== null) {
            $where['vendor_id'] = $v;
        }

        return array_map(fn ($p) => $this->present($p, false), $this->model->payments($actor['branch_id'], $where));
    }

    public function payment(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);

        return $this->present($this->requirePayment($actor['branch_id'], $id), true);
    }

    /** {vendor_id, payment_date?, invoices: [{invoice_id, amount, tds_amount?, tds_reason?}], bills?: [{bill_id, amount, tds_amount?, tds_reason?}]} The TDS that would be taken, without saving. */
    public function tdsPreview(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $vendorId = self::id($input['vendor_id'] ?? null);
        $date = $this->date($input['payment_date'] ?? ($this->today)(), 'payment_date', $errors, true, 'Payment date');
        if ($vendorId === null) {
            $errors['vendor_id'] = 'Choose the vendor.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        [$rows, $totals, $warnings] = $this->rows($branch, $vendorId, $date, $input['invoices'] ?? null, 0, false, $input['bills'] ?? null);

        return ['vendor_id' => $vendorId, 'payment_date' => $date, 'invoices' => array_map(static fn ($r) => self::presentRow($r), self::ofType($rows, 'invoice')),
            'bills' => array_map(static fn ($r) => self::presentBillRow($r), self::ofType($rows, 'bill')), 'warnings' => $warnings] + $totals;
    }

    // ------------------------------------------------------------------ write

    /** {vendor_id, payment_date?, bank_role, payment_mode_id?, instrument_no?, instrument_date?, remarks?, invoices: [{invoice_id, amount, tds_amount?, tds_reason?}], bills?: [{bill_id, ...}]} */
    public function createPayment(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $vendorId = self::id($input['vendor_id'] ?? null);
        if ($vendorId === null || $this->model->vendor($vendorId) === null) {
            throw UniversityException::validation(['vendor_id' => 'Choose the vendor.']);
        }
        $header = $this->headerFields($branch, $input, null);
        [$id, $warnings] = $this->model->transaction(function () use ($actor, $branch, $vendorId, $header, $input) {
            $year = $this->model->yearCovering($branch, $header['payment_date']);
            if ($year === null) {
                throw UniversityException::conflict('No financial year covers ' . $header['payment_date'] . '.', 'NO_FIN_YEAR');
            }
            [$rows, $totals, $warnings] = $this->rows($branch, $vendorId, $header['payment_date'], $input['invoices'] ?? null, 0, true, $input['bills'] ?? null);
            $id = $this->model->insertPayment($header + $totals + ['fk_branchID' => $branch, 'vendor_id' => $vendorId, 'year_id' => (int) $year['id'], 'created_by' => $actor['id'],
                'pv_no' => $this->nextNumber($branch, (int) $actor['id'], 'proc_payment', $year)]);
            $this->saveRows($id, $rows);

            return [$id, $warnings];
        });
        $this->log($actor, 'CREATE', $id, [], $header + ['vendor_id' => $vendorId], 'Vendor payment drafted');

        return $this->payment($actor, $id) + ['warnings' => $warnings];
    }

    /** Same fields as create (except vendor_id) while draft or returned; TDS is worked out again. */
    public function updatePayment(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $current = $this->requirePayment($branch, $id);
        $header = $this->headerFields($branch, $input, $current);
        $warnings = $this->model->transaction(function () use ($branch, $id, $header, $input, $current) {
            $p = $this->model->payment($branch, $id, true);
            if (!in_array($p['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned payment can be changed; this one is ' . $p['status'] . '.', 'INVALID_STATUS');
            }
            $year = $this->model->yearCovering($branch, $header['payment_date']);
            if ($year === null || (int) $year['id'] !== (int) $current['year_id']) {
                throw UniversityException::validation(['payment_date' => 'The payment date must stay in financial year ' . $current['year_code'] . '.']);
            }
            $keep = static fn (string $key, array $rows) => array_map(static fn ($r) => [$key => (int) $r[$key], 'amount' => $r['gross_amount']]
                + ($r['tds_override_reason'] !== null ? ['tds_amount' => $r['tds_amount'], 'tds_reason' => $r['tds_override_reason']] : []), $rows);
            $send = array_key_exists('invoices', $input) || array_key_exists('bills', $input);
            $items = $send ? ($input['invoices'] ?? []) : $keep('invoice_id', $this->model->paymentInvoices($id));
            $bills = $send ? ($input['bills'] ?? []) : $keep('bill_id', $this->model->paymentBills($id));
            [$rows, $totals, $warnings] = $this->rows($branch, (int) $p['vendor_id'], $header['payment_date'], $items, $id, true, $bills);
            $this->saveRows($id, $rows);
            $this->model->updatePayment($id, $header + $totals);

            return $warnings;
        });
        $this->log($actor, 'UPDATE', $id, [], $header, 'Vendor payment updated');

        return $this->payment($actor, $id) + ['warnings' => $warnings];
    }

    /** Sends a draft (or resubmits a returned) payment into uni_proc_payment. */
    public function submitPayment(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $p = $this->model->payment($branch, $id, true);
            if ($p === null) {
                throw UniversityException::notFound('Payment not found.');
            }
            if (!in_array($p['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned payment can be sent; this one is ' . $p['status'] . '.', 'INVALID_STATUS');
            }
            $this->checkRows($branch, $p);
            if ($this->model->ruleFor($branch, 'proc_payment', 'approved', $p['bank_role'], $p['payment_date']) === null) {
                throw UniversityException::conflict('Paying account ' . $p['bank_role'] . ' has no posting rule in force on ' . $p['payment_date'] . '.', 'RULE_MISSING');
            }
            if ($p['status'] === 'returned') {
                $this->workflow->resubmit($actor, (int) $p['workflow_instance_id'], ['amount' => $p['gross_amount']]);
            } else {
                $this->workflow->submit($actor, ['document_type' => 'uni_proc_payment', 'document_id' => $id, 'org_unit_id' => $this->rootUnit($branch), 'amount' => $p['gross_amount'],
                    'document_ref' => mb_substr($p['pv_no'] . ' ' . $p['vendor_name'], 0, 60)], true);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'pending'], 'Vendor payment sent for approval');

        return $this->payment($actor, $id);
    }

    /** {reason, date?} Draft / returned: cancelled. Approved: the voucher is reversed on date (default today) and the invoices are open again. */
    public function cancelPayment(array $actor, int $id, array $input): array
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
            $p = $this->model->payment($branch, $id, true);
            if ($p === null) {
                throw UniversityException::notFound('Payment not found.');
            }
            $cancel = ['status' => 'cancelled', 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)(), 'cancel_reason' => $reason];
            if (in_array($p['status'], ['draft', 'returned'], true)) {
                $this->model->updatePayment($id, $cancel);

                return;
            }
            if ($p['status'] !== 'approved') {
                throw UniversityException::conflict('This payment is ' . $p['status'] . '; ' . ($p['status'] === 'pending' ? 'withdraw it from the approvals screen.' : 'it cannot be cancelled.'), 'INVALID_STATUS');
            }
            if ($date < $p['payment_date']) {
                throw UniversityException::validation(['date' => 'The reversal cannot be dated before the payment (' . $p['payment_date'] . ').']);
            }
            $rows = $this->model->paymentInvoices($id);
            $invoices = $this->model->lockInvoices($branch, array_column($rows, 'invoice_id'));
            $billRows = $this->model->paymentBills($id);
            $bills = $this->model->payableBills($branch, array_column($billRows, 'bill_id'), true);
            $reversal = $this->adapter()->reverse($actor, 'proc_payment', $id, 'approved', 'cancelled', $date, 'Cancelled vendor payment ' . $p['pv_no'] . ': ' . $reason);
            foreach ($rows as $r) {
                $i = $invoices[(int) $r['invoice_id']];
                $this->setPaid((int) $i['id'], self::dbPaise($i['invoice_total']), self::dbPaise($i['paid_amount']) - self::dbPaise($r['gross_amount']));
            }
            foreach ($billRows as $r) {
                $b = $bills[(int) $r['bill_id']];
                $this->setBillPaid((int) $b['id'], self::dbPaise($b['bill_total']), self::dbPaise($b['paid_amount']) - self::dbPaise($r['gross_amount']));
            }
            $this->model->updatePayment($id, $cancel + ['reversal_posting_id' => $reversal['posting_id']]);
            foreach (array_unique(array_map(static fn ($i) => (int) $i['order_id'], $invoices)) as $orderId) {
                $this->refreshOrder($branch, $orderId);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason], 'Vendor payment cancelled');

        return $this->payment($actor, $id);
    }

    /** @return array{filename:string, pdf:string} Payment advice to the vendor. */
    public function paymentPdf(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);
        if ($this->pdf === null) {
            throw new RuntimeException('PDF rendering is not configured.');
        }
        $p = $this->requirePayment($actor['branch_id'], $id);
        $this->log($actor, 'UPDATE', $id, [], ['printed' => true], 'Vendor payment advice printed');

        return ['filename' => preg_replace('/[^A-Za-z0-9_-]+/', '-', $p['pv_no']) . '.pdf', 'pdf' => $this->pdf->render($this->html($actor['branch_id'], $p))];
    }

    // --------------------------------------------------------------- listener

    /** Listener body for uni_proc_payment. */
    public function decidePayment(int $branchId, int $id, string $status, int $instanceId): void
    {
        $p = $this->model->payment($branchId, $id, true);
        if ($p === null) {
            return;
        }
        if ($status !== 'approved') {
            $this->model->updatePayment($id, ['workflow_instance_id' => $instanceId, 'status' => ['rejected' => 'rejected', 'cancelled' => 'draft'][$status] ?? $status]);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        [$invoices, $bills] = $this->checkRows($branchId, $p);
        $lines = [['role' => 'vendor_payable', 'entry_type' => 'Dr', 'amount' => $p['gross_amount']], ['role' => $p['bank_role'], 'entry_type' => 'Cr', 'amount' => $p['net_amount']]];
        if (self::dbPaise($p['tds_amount']) > 0) {
            $lines[] = ['role' => 'tds_payable', 'entry_type' => 'Cr', 'amount' => $p['tds_amount']];
        }
        if (self::dbPaise($p['gst_tds_amount']) > 0) {
            $lines[] = ['role' => 'gst_tds_payable', 'entry_type' => 'Cr', 'amount' => $p['gst_tds_amount']];
        }
        $posting = $this->adapter()->post($actor, ['source_module' => 'proc_payment', 'document_id' => $id, 'event' => 'approved', 'date' => $p['payment_date'], 'voucher_type' => 'Payment',
            'payment_mode_id' => $p['payment_mode_id'] === null ? null : (int) $p['payment_mode_id'],
            'narration' => 'Vendor payment ' . $p['pv_no'] . ' to ' . $p['vendor_name'] . ($p['instrument_no'] ? ' (' . $p['instrument_no'] . ')' : ''), 'lines' => $lines]);
        foreach ($this->model->paymentInvoices($id) as $r) {
            $i = $invoices[(int) $r['invoice_id']];
            $this->setPaid((int) $i['id'], self::dbPaise($i['invoice_total']), self::dbPaise($i['paid_amount']) + self::dbPaise($r['gross_amount']));
        }
        foreach ($this->model->paymentBills($id) as $r) {
            $b = $bills[(int) $r['bill_id']];
            $this->setBillPaid((int) $b['id'], self::dbPaise($b['bill_total']), self::dbPaise($b['paid_amount']) + self::dbPaise($r['gross_amount']));
        }
        $this->model->updatePayment($id, ['status' => 'approved', 'workflow_instance_id' => $instanceId, 'posting_id' => $posting['posting_id'], 'approved_at' => ($this->now)()]);
        foreach (array_unique(array_map(static fn ($i) => (int) $i['order_id'], $invoices)) as $orderId) {
            $this->refreshOrder($branchId, $orderId);
        }
    }

    // ---------------------------------------------------------------- reports

    /**
     * {as_of?} MSME 45-day report (M8b-Q8) for micro and small vendors: amounts due soon, overdue, paid late with an estimated interest
     * at three times the bank rate (simple interest by day; MSMED s.16 compounds monthly), and the totals of the half-year for MSME-1.
     */
    public function msmeDues(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $asOf = $this->date($filters['as_of'] ?? ($this->today)(), 'as_of', $errors, true, 'As of');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $settings = $this->settingsRow($branch);
        $soon = (new DateTimeImmutable($asOf))->modify('+' . (int) $settings['msme_due_soon_days'] . ' days')->format('Y-m-d');
        $rate = 3 * self::paise($settings['msme_bank_rate']);
        $invoices = $this->model->invoices($branch, ['statuses' => ['approved'], 'msme' => true], 5000);
        $paid = [];
        foreach ($this->model->approvedPaymentRows(array_map(static fn ($i) => (int) $i['id'], $invoices)) as $r) {
            $paid[(int) $r['invoice_id']][] = $r;
        }
        $month = (int) substr($asOf, 5, 2);
        $year = (int) substr($asOf, 0, 4);
        [$hFrom, $hTo] = $month >= 4 && $month <= 9 ? [$year . '-04-01', $year . '-09-30'] : ($month >= 10 ? [$year . '-10-01', ($year + 1) . '-03-31'] : [($year - 1) . '-10-01', $year . '-03-31']);
        $out = ['as_of' => $asOf, 'due_soon' => [], 'overdue' => [], 'paid_late' => [], 'interest_rate_pct' => self::rupees($rate)];
        $half = [];
        $days = static fn (string $a, string $b): int => (int) (new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->format('%r%a');
        $interest = static fn (int $amount, int $late) => self::mulDiv($amount, $rate * $late, 3650000);
        foreach ($invoices as $i) {
            $base = ['invoice_id' => (int) $i['id'], 'invoice_no' => $i['invoice_no'], 'vendor_id' => (int) $i['vendor_id'], 'vendor_name' => $i['vendor_name'], 'msme_category' => $i['msme_category'],
                'vendor_invoice_no' => $i['vendor_invoice_no'], 'acceptance_date' => $i['acceptance_date'], 'due_date' => $i['due_date'], 'invoice_total' => $i['invoice_total']];
            $outstanding = self::dbPaise($i['invoice_total']);
            $paidByAsOf = 0;
            foreach ($paid[(int) $i['id']] ?? [] as $r) {
                if ($r['payment_date'] > $asOf) {
                    continue;
                }
                $amount = self::dbPaise($r['gross_amount']);
                $paidByAsOf += $amount;
                $late = $days($i['due_date'], $r['payment_date']);
                if ($late > 0) {
                    $out['paid_late'][] = $base + ['pv_no' => $r['pv_no'], 'payment_date' => $r['payment_date'], 'amount' => self::rupees($amount), 'days_late' => $late, 'estimated_interest' => self::rupees($interest($amount, $late))];
                    if ($r['payment_date'] >= $hFrom && $r['payment_date'] <= $hTo) {
                        $half[(int) $i['vendor_id']]['paid_late'] = ($half[(int) $i['vendor_id']]['paid_late'] ?? 0) + $amount;
                    }
                }
            }
            $outstanding -= $paidByAsOf;
            if ($outstanding <= 0) {
                continue;
            }
            $late = $days($i['due_date'], $asOf);
            if ($late > 0) {
                $out['overdue'][] = $base + ['outstanding' => self::rupees($outstanding), 'days_overdue' => $late, 'estimated_interest' => self::rupees($interest($outstanding, $late))];
                $half[(int) $i['vendor_id']]['outstanding'] = ($half[(int) $i['vendor_id']]['outstanding'] ?? 0) + $outstanding;
            } elseif ($i['due_date'] <= $soon) {
                $out['due_soon'][] = $base + ['outstanding' => self::rupees($outstanding), 'days_left' => -$late];
            }
            $half[(int) $i['vendor_id']]['name'] = $i['vendor_name'];
        }
        $names = array_column(array_map(static fn ($i) => ['id' => (int) $i['vendor_id'], 'name' => $i['vendor_name']], $invoices), 'name', 'id');
        $out['msme1'] = ['period_from' => $hFrom, 'period_to' => $hTo, 'vendors' => array_values(array_filter(array_map(static fn ($v, $vid) => ['vendor_id' => $vid, 'vendor_name' => $names[$vid] ?? null,
            'outstanding_beyond_due' => self::rupees($v['outstanding'] ?? 0), 'paid_late_in_period' => self::rupees($v['paid_late'] ?? 0)], $half, array_keys($half)),
            static fn ($r) => $r['outstanding_beyond_due'] !== '0.00' || $r['paid_late_in_period'] !== '0.00'))];
        usort($out['overdue'], static fn ($a, $b) => $b['days_overdue'] <=> $a['days_overdue']);
        usort($out['due_soon'], static fn ($a, $b) => $a['due_date'] <=> $b['due_date']);

        return $out;
    }

    /** {vendor_id?} Approved invoices not fully paid, oldest due first. */
    public function outstanding(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);
        $where = ['statuses' => ['approved'], 'payment_statuses' => ['unpaid', 'part_paid']];
        if (($v = self::id($filters['vendor_id'] ?? null)) !== null) {
            $where['vendor_id'] = $v;
        }
        $today = ($this->today)();
        $rows = array_map(static fn ($i) => ['invoice_id' => (int) $i['id'], 'invoice_no' => $i['invoice_no'], 'vendor_id' => (int) $i['vendor_id'], 'vendor_name' => $i['vendor_name'],
            'po_no' => $i['po_no'], 'vendor_invoice_no' => $i['vendor_invoice_no'], 'vendor_invoice_date' => $i['vendor_invoice_date'], 'invoice_total' => $i['invoice_total'],
            'paid_amount' => $i['paid_amount'], 'outstanding' => self::rupees(self::dbPaise($i['invoice_total']) - self::dbPaise($i['paid_amount'])), 'due_date' => $i['due_date'],
            'overdue' => $i['due_date'] !== null && $i['due_date'] < $today, 'msme_applicable' => (bool) (int) $i['msme_applicable']], $this->model->invoices($actor['branch_id'], $where, 5000));
        usort($rows, static fn ($a, $b) => [$a['due_date'], $a['invoice_id']] <=> [$b['due_date'], $b['invoice_id']]);
        $total = 0;
        foreach ($rows as $r) {
            $total += self::dbPaise($r['outstanding']);
        }
        $bills = array_map(static fn ($b) => ['bill_id' => (int) $b['id'], 'bill_no' => $b['bill_no'], 'vendor_id' => (int) $b['vendor_id'], 'vendor_name' => $b['vendor_name'],
            'vendor_bill_no' => $b['vendor_bill_no'], 'vendor_bill_date' => $b['vendor_bill_date'], 'bill_total' => $b['bill_total'], 'paid_amount' => $b['paid_amount'],
            'outstanding' => self::rupees(self::dbPaise($b['bill_total']) - self::dbPaise($b['paid_amount']))], $this->model->openBills($actor['branch_id'], $where['vendor_id'] ?? null));
        foreach ($bills as $b) {
            $total += self::dbPaise($b['outstanding']);
        }

        return ['invoices' => $rows, 'bills' => $bills, 'total_outstanding' => self::rupees($total)];
    }

    /** {from?, to?, section?} TDS (and GST TDS) taken on approved payments, for the quarterly returns. */
    public function tdsRegister(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);
        $errors = [];
        $year = $this->model->yearCovering($actor['branch_id'], ($this->today)());
        $from = $this->date($filters['from'] ?? ($year['start_date'] ?? null), 'from', $errors, true, 'From');
        $to = $this->date($filters['to'] ?? ($year['end_date'] ?? null), 'to', $errors, true, 'To');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $section = is_string($filters['section'] ?? null) && trim($filters['section']) !== '' ? strtoupper(trim($filters['section'])) : null;
        $rows = [];
        $sum = ['tds' => 0, 'gst_tds' => 0];
        foreach ($this->model->tdsRows($actor['branch_id'], $from, $to, $section) as $r) {
            $sum['tds'] += self::dbPaise($r['tds_amount']);
            $sum['gst_tds'] += self::dbPaise($r['gst_tds_amount']);
            $rows[] = ['pv_no' => $r['pv_no'], 'payment_date' => $r['payment_date'], 'vendor_id' => (int) $r['vendor_id'], 'vendor_name' => $r['vendor_name'], 'pan' => $r['pan'],
                'invoice_no' => $r['invoice_no'], 'vendor_invoice_no' => $r['vendor_invoice_no'], 'section' => $r['tds_section'], 'rate' => $r['tds_rate'], 'base' => $r['tds_base'],
                'tds_amount' => $r['tds_amount'], 'override_reason' => $r['tds_override_reason'], 'gst_tds_amount' => $r['gst_tds_amount']];
        }

        return ['from' => $from, 'to' => $to, 'section' => $section, 'rows' => $rows, 'total_tds' => self::rupees($sum['tds']), 'total_gst_tds' => self::rupees($sum['gst_tds'])];
    }

    // ---------------------------------------------------------------- private

    private function requirePayment(int $branchId, int $id): array
    {
        $p = $id > 0 ? $this->model->payment($branchId, $id) : null;
        if ($p === null) {
            throw UniversityException::notFound('Payment not found.');
        }

        return $p;
    }

    private function adapter(): UniversityPostingAdapter
    {
        if ($this->poster === null) {
            throw new RuntimeException('Posting to the books is not configured.');
        }

        return new UniversityPostingAdapter($this->model, $this->poster, $this->audit, $this->today, $this->now);
    }

    private function headerFields(int $branchId, array $input, ?array $current): array
    {
        $errors = [];
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $role = is_string($pick('bank_role')) ? trim($pick('bank_role')) : '';
        $row = ['payment_date' => $this->date($pick('payment_date') ?? ($this->today)(), 'payment_date', $errors, true, 'Payment date'), 'bank_role' => $role,
            'instrument_no' => $this->text($pick('instrument_no'), 40, 'instrument_no', $errors, false, 'Cheque / UTR number'),
            'instrument_date' => $this->date($pick('instrument_date'), 'instrument_date', $errors, false, 'Cheque / transfer date'),
            'remarks' => $this->text($pick('remarks'), 500, 'remarks', $errors, false, 'Remarks')];
        if ($row['instrument_date'] !== null && $row['instrument_no'] === null) {
            $errors['instrument_no'] = 'Give the cheque / UTR number with its date.';
        }
        $mode = $pick('payment_mode_id');
        $row['payment_mode_id'] = $mode === null || $mode === '' ? null : self::id($mode);
        if ($mode !== null && $mode !== '' && ($row['payment_mode_id'] === null || $this->model->paymentMode($row['payment_mode_id']) === null)) {
            $errors['payment_mode_id'] = 'Payment mode not found.';
        }
        if ($row['payment_date'] !== null && !isset($errors['payment_date'])) {
            if (!preg_match('/^bank_[a-z0-9_]{1,35}$/', $role) || !in_array($role, array_column($this->model->payingAccounts($branchId, $row['payment_date']), 'line_role'), true)) {
                $errors['bank_role'] = 'Choose a paying account (bank_... posting rule of proc_payment / approved in force on the payment date).';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    /**
     * Validates the invoices (and M9 expense bills) a payment settles and works out TDS per document.
     * @return array{0: list<array>, 1: array, 2: list<string>} rows (paise; type invoice or bill), payment totals (rupees), warnings
     */
    private function rows(int $branchId, int $vendorId, string $date, $value, int $paymentId, bool $lock = false, $billValue = null): array
    {
        $value ??= [];
        $billValue ??= [];
        if (!is_array($value) || !is_array($billValue) || ($value === [] && $billValue === []) || count($value) + count($billValue) > self::MAX_INVOICES) {
            throw UniversityException::validation(['invoices' => 'List 1 to ' . self::MAX_INVOICES . ' invoices' . ($this->model->billsInstalled() ? ' and expense bills' : '') . '.']);
        }
        if ($billValue !== [] && !$this->model->billsInstalled()) {
            throw UniversityException::validation(['bills' => 'Expense bills (M9) are not installed for this institution.']);
        }
        $ids = [];
        foreach ($value as $item) {
            if (is_array($item) && ($id = self::id($item['invoice_id'] ?? null)) !== null) {
                $ids[] = $id;
            }
        }
        $invoices = $lock ? $this->model->lockInvoices($branchId, $ids) : array_column($this->model->invoices($branchId, ['ids' => $ids ?: [0]], 500), null, 'id');
        $others = $this->model->otherPaymentRows($ids, $paymentId);
        $vendor = $this->model->vendorProfile($vendorId) ?? [];
        $settings = $this->settingsRow($branchId);
        $errors = [];
        $rows = [];
        $warnings = [];
        $orders = [];
        foreach (array_values($value) as $n => $item) {
            $f = "invoices.$n.";
            $id = is_array($item) ? self::id($item['invoice_id'] ?? null) : null;
            $i = $id === null ? null : ($invoices[$id] ?? null);
            if ($i === null || (int) $i['vendor_id'] !== $vendorId || $i['status'] !== 'approved') {
                $errors[$f . 'invoice_id'] = 'Choose an approved invoice of this vendor.';
                continue;
            }
            if (isset($rows[$id])) {
                $errors[$f . 'invoice_id'] = 'Each invoice once.';
                continue;
            }
            $amount = self::paise($item['amount'] ?? null);
            $open = self::dbPaise($i['invoice_total']) - self::dbPaise($i['paid_amount']) - self::dbPaise($others[$id]['unapproved'] ?? '0');
            if ($amount === null || $amount <= 0) {
                $errors[$f . 'amount'] = 'Amount settled: more than 0, with up to 2 decimals.';
                continue;
            }
            if ($amount > $open) {
                $errors[$f . 'amount'] = 'Only ' . self::rupees(max(0, $open)) . ' of ' . $i['invoice_no'] . ' is open (other payments in progress included).';
                continue;
            }
            $first = (int) ($others[$id]['row_count'] ?? 0) === 0;
            $tds = $first ? $this->tdsFor($branchId, $vendor, $i, $date, $settings, $warnings) : ['section' => null, 'rate' => 0, 'base' => 0, 'amount' => 0];
            $override = null;
            if (array_key_exists('tds_amount', $item) && $item['tds_amount'] !== null && $item['tds_amount'] !== '') {
                $given = self::paise($item['tds_amount']);
                if ($given === null) {
                    $errors[$f . 'tds_amount'] = 'TDS: 0 or more, with up to 2 decimals.';
                    continue;
                }
                if ($given !== $tds['amount']) {
                    $override = $this->text($item['tds_reason'] ?? null, 500, $f . 'tds_reason', $errors, true, 'Reason for changing the TDS');
                    if ($override === null) {
                        continue;
                    }
                    $tds['amount'] = $given;
                    $tds['section'] ??= $vendor['tds_section'] ?? null;
                }
            }
            $gstTds = 0;
            if ($first && (int) $settings['gst_tds_enabled'] === 1) {
                $orders[(int) $i['order_id']] ??= $this->model->order($branchId, (int) $i['order_id']);
                $o = $orders[(int) $i['order_id']];
                if (self::dbPaise($o['subtotal']) - self::dbPaise($o['discount_total']) > self::paise($settings['gst_tds_threshold'])) {
                    $gstTds = self::wholeRupees(self::mulDiv(self::dbPaise($i['taxable_total']), self::paise($settings['gst_tds_rate']), 10000));
                }
            }
            if ($tds['amount'] + $gstTds > $amount) {
                $errors[$f . 'amount'] = 'The first payment of ' . $i['invoice_no'] . ' must at least cover its TDS (' . self::rupees($tds['amount'] + $gstTds) . ').';
                continue;
            }
            $rows[$id] = ['type' => 'invoice', 'invoice_id' => $id, 'invoice_no' => $i['invoice_no'], 'gross' => $amount, 'section' => $tds['section'], 'rate' => $tds['rate'], 'base' => $tds['base'],
                'tds' => $tds['amount'], 'override' => $override, 'gst_tds' => $gstTds, 'net' => $amount - $tds['amount'] - $gstTds];
        }
        $rows = array_values($rows);
        $billIds = [];
        foreach ($billValue as $item) {
            if (is_array($item) && ($bid = self::id($item['bill_id'] ?? null)) !== null) {
                $billIds[] = $bid;
            }
        }
        $bills = $this->model->payableBills($branchId, $billIds, $lock);
        $otherBills = $this->model->otherBillPaymentRows($billIds, $paymentId);
        $seen = [];
        foreach (array_values($billValue) as $n => $item) {
            $f = "bills.$n.";
            $id = is_array($item) ? self::id($item['bill_id'] ?? null) : null;
            $b = $id === null ? null : ($bills[$id] ?? null);
            if ($b === null || (int) $b['vendor_id'] !== $vendorId || $b['status'] !== 'approved') {
                $errors[$f . 'bill_id'] = 'Choose an approved expense bill of this vendor.';
                continue;
            }
            if (isset($seen[$id])) {
                $errors[$f . 'bill_id'] = 'Each bill once.';
                continue;
            }
            $seen[$id] = true;
            $amount = self::paise($item['amount'] ?? null);
            $open = self::dbPaise($b['bill_total']) - self::dbPaise($b['paid_amount']) - self::dbPaise($otherBills[$id]['unapproved'] ?? '0');
            if ($amount === null || $amount <= 0) {
                $errors[$f . 'amount'] = 'Amount settled: more than 0, with up to 2 decimals.';
                continue;
            }
            if ($amount > $open) {
                $errors[$f . 'amount'] = 'Only ' . self::rupees(max(0, $open)) . ' of ' . $b['bill_no'] . ' is open (other payments in progress included).';
                continue;
            }
            $first = (int) ($otherBills[$id]['row_count'] ?? 0) === 0;
            $tds = $first ? $this->tdsFor($branchId, $vendor, ['id' => 0, 'bill_id' => $id] + $b, $date, $settings, $warnings) : ['section' => null, 'rate' => 0, 'base' => 0, 'amount' => 0];
            $override = null;
            if (array_key_exists('tds_amount', $item) && $item['tds_amount'] !== null && $item['tds_amount'] !== '') {
                $given = self::paise($item['tds_amount']);
                if ($given === null) {
                    $errors[$f . 'tds_amount'] = 'TDS: 0 or more, with up to 2 decimals.';
                    continue;
                }
                if ($given !== $tds['amount']) {
                    $override = $this->text($item['tds_reason'] ?? null, 500, $f . 'tds_reason', $errors, true, 'Reason for changing the TDS');
                    if ($override === null) {
                        continue;
                    }
                    $tds['amount'] = $given;
                    $tds['section'] ??= $vendor['tds_section'] ?? null;
                }
            }
            if ($tds['amount'] > $amount) {
                $errors[$f . 'amount'] = 'The first payment of ' . $b['bill_no'] . ' must at least cover its TDS (' . self::rupees($tds['amount']) . ').';
                continue;
            }
            $rows[] = ['type' => 'bill', 'bill_id' => $id, 'bill_no' => $b['bill_no'], 'gross' => $amount, 'section' => $tds['section'], 'rate' => $tds['rate'], 'base' => $tds['base'],
                'tds' => $tds['amount'], 'override' => $override, 'gst_tds' => 0, 'net' => $amount - $tds['amount']];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $totals = ['gross_amount' => 0, 'tds_amount' => 0, 'gst_tds_amount' => 0, 'net_amount' => 0];
        foreach ($rows as $r) {
            $totals['gross_amount'] += $r['gross'];
            $totals['tds_amount'] += $r['tds'];
            $totals['gst_tds_amount'] += $r['gst_tds'];
            $totals['net_amount'] += $r['net'];
        }
        if ($totals['net_amount'] <= 0) {
            throw UniversityException::validation(['invoices' => 'Nothing is left to pay after TDS.']);
        }

        return [$rows, array_map(static fn (int $v) => self::rupees($v), $totals), array_values(array_unique($warnings))];
    }

    private function saveRows(int $paymentId, array $rows): void
    {
        $this->model->replacePaymentInvoices($paymentId, array_map(static fn ($r) => self::rowColumns($r), self::ofType($rows, 'invoice')));
        $this->model->replacePaymentBills($paymentId, array_map(static fn ($r) => self::billRowColumns($r), self::ofType($rows, 'bill')));
    }

    private static function ofType(array $rows, string $type): array
    {
        return array_values(array_filter($rows, static fn ($r) => $r['type'] === $type));
    }

    /** @return array{section:?string, rate:int, base:int, amount:int} rate in hundredths of a per cent, amounts in paise */
    private function tdsFor(int $branchId, array $vendor, array $i, string $date, array $settings, array &$warnings): array
    {
        $none = ['section' => null, 'rate' => 0, 'base' => 0, 'amount' => 0];
        $section = $vendor['tds_section'] ?? null;
        if ($section === null || $section === '') {
            return $none;
        }
        $r = $this->model->tdsInForce($branchId, $section, $date);
        if ($r === null) {
            $warnings[] = 'No TDS rate for section ' . $section . ' on ' . $date . '; add it under TDS rates or give the TDS by hand.';

            return ['section' => $section] + $none;
        }
        $base = self::dbPaise($i['taxable_total']);
        $year = self::dbPaise($this->model->vendorYearTaxable((int) $i['vendor_id'], (int) $i['year_id'], (int) $i['id'], (int) ($i['bill_id'] ?? 0))) + $base;
        $single = $r['single_threshold'] === null ? null : self::dbPaise($r['single_threshold']);
        $annual = $r['annual_threshold'] === null ? null : self::dbPaise($r['annual_threshold']);
        $applies = ($single === null && $annual === null) || ($single !== null && $base > $single) || ($annual !== null && $year > $annual);
        if (!$applies) {
            return ['section' => $section] + $none;
        }
        if ($annual !== null && $year > $annual && $year - $base <= $annual) {
            $earlier = $this->model->paidWithoutTds((int) $i['vendor_id'], (int) $i['year_id'], (int) $i['id']);
            if ($earlier !== []) {
                $warnings[] = 'The vendor crossed the yearly TDS limit of section ' . $section . ' with this invoice; ' . implode(', ', $earlier)
                    . ' were paid without TDS. Add their TDS here by hand (with a reason) if it is due.';
            }
        }
        $rate = self::dbPaise(in_array($vendor['legal_type'] ?? 'other', ['individual', 'proprietorship'], true) ? $r['rate_individual'] : $r['rate_other']);
        if (empty($vendor['pan'])) {
            $rate = max($rate * 2, self::paise($settings['no_pan_tds_rate']));
            $warnings[] = 'The vendor has no PAN: TDS at ' . self::rupees($rate) . ' %.';
        }

        return ['section' => $section, 'rate' => $rate, 'base' => $base, 'amount' => self::wholeRupees(self::mulDiv($base, $rate, 10000))];
    }

    /** Checks the rows of a stored payment again against the locked invoices and bills; returns [invoices, bills] keyed by id. */
    private function checkRows(int $branchId, array $p): array
    {
        $rows = $this->model->paymentInvoices((int) $p['id']);
        $billRows = $this->model->paymentBills((int) $p['id']);
        if ($rows === [] && $billRows === []) {
            throw UniversityException::validation(['invoices' => 'Add at least one invoice.']);
        }
        $bills = $this->model->payableBills($branchId, array_column($billRows, 'bill_id'), true);
        foreach ($billRows as $r) {
            $b = $bills[(int) $r['bill_id']] ?? null;
            if ($b === null || $b['status'] !== 'approved') {
                throw UniversityException::conflict('Expense bill ' . $r['bill_no'] . ' is no longer approved.', 'INVOICE_NOT_PAYABLE');
            }
            if (self::dbPaise($r['gross_amount']) > self::dbPaise($b['bill_total']) - self::dbPaise($b['paid_amount'])) {
                throw UniversityException::conflict('Only ' . self::rupees(self::dbPaise($b['bill_total']) - self::dbPaise($b['paid_amount'])) . ' of ' . $b['bill_no'] . ' is still open.', 'OVERPAYMENT');
            }
        }
        $invoices = $this->model->lockInvoices($branchId, array_column($rows, 'invoice_id'));
        foreach ($rows as $r) {
            $i = $invoices[(int) $r['invoice_id']] ?? null;
            if ($i === null || $i['status'] !== 'approved') {
                throw UniversityException::conflict('Invoice ' . $r['invoice_no'] . ' is no longer approved.', 'INVOICE_NOT_PAYABLE');
            }
            if (self::dbPaise($r['gross_amount']) > self::dbPaise($i['invoice_total']) - self::dbPaise($i['paid_amount'])) {
                throw UniversityException::conflict('Only ' . self::rupees(self::dbPaise($i['invoice_total']) - self::dbPaise($i['paid_amount'])) . ' of ' . $i['invoice_no'] . ' is still open.', 'OVERPAYMENT');
            }
        }

        return [$invoices, $bills];
    }

    private function setPaid(int $invoiceId, int $total, int $paid): void
    {
        $this->model->updateInvoice($invoiceId, ['paid_amount' => self::rupees($paid), 'payment_status' => $paid <= 0 ? 'unpaid' : ($paid >= $total ? 'paid' : 'part_paid')]);
    }

    private function setBillPaid(int $billId, int $total, int $paid): void
    {
        $this->model->updateBillPaid($billId, ['paid_amount' => self::rupees($paid), 'payment_status' => $paid <= 0 ? 'unpaid' : ($paid >= $total ? 'paid' : 'part_paid')]);
    }

    private static function billRowColumns(array $r): array
    {
        return ['bill_id' => $r['bill_id'], 'gross_amount' => self::rupees($r['gross']), 'tds_section' => $r['section'], 'tds_rate' => self::rupees($r['rate']), 'tds_base' => self::rupees($r['base']),
            'tds_amount' => self::rupees($r['tds']), 'tds_override_reason' => $r['override'], 'gst_tds_amount' => self::rupees($r['gst_tds']), 'net_amount' => self::rupees($r['net'])];
    }

    private static function presentBillRow(array $r): array
    {
        return ['bill_id' => $r['bill_id'], 'bill_no' => $r['bill_no']] + self::billRowColumns($r);
    }

    private static function rowColumns(array $r): array
    {
        return ['invoice_id' => $r['invoice_id'], 'gross_amount' => self::rupees($r['gross']), 'tds_section' => $r['section'], 'tds_rate' => self::rupees($r['rate']), 'tds_base' => self::rupees($r['base']),
            'tds_amount' => self::rupees($r['tds']), 'tds_override_reason' => $r['override'], 'gst_tds_amount' => self::rupees($r['gst_tds']), 'net_amount' => self::rupees($r['net'])];
    }

    private static function presentRow(array $r): array
    {
        return ['invoice_id' => $r['invoice_id'], 'invoice_no' => $r['invoice_no']] + self::rowColumns($r);
    }

    private static function presentRate(array $r): array
    {
        return ['id' => (int) $r['id'], 'section' => $r['section'], 'description' => $r['description'], 'rate_individual' => $r['rate_individual'], 'rate_other' => $r['rate_other'],
            'single_threshold' => $r['single_threshold'], 'annual_threshold' => $r['annual_threshold'], 'effective_from' => $r['effective_from'], 'status' => $r['status']];
    }

    private function present(array $p, bool $detail): array
    {
        $out = ['id' => (int) $p['id'], 'pv_no' => $p['pv_no'], 'vendor_id' => (int) $p['vendor_id'], 'vendor_name' => $p['vendor_name'], 'year_code' => $p['year_code'],
            'payment_date' => $p['payment_date'], 'bank_role' => $p['bank_role'], 'payment_mode_id' => $p['payment_mode_id'] === null ? null : (int) $p['payment_mode_id'],
            'payment_mode_name' => $p['payment_mode_name'], 'instrument_no' => $p['instrument_no'], 'instrument_date' => $p['instrument_date'], 'gross_amount' => $p['gross_amount'],
            'tds_amount' => $p['tds_amount'], 'gst_tds_amount' => $p['gst_tds_amount'], 'net_amount' => $p['net_amount'], 'status' => $p['status'],
            'workflow_instance_id' => $p['workflow_instance_id'] === null ? null : (int) $p['workflow_instance_id'], 'approval_status' => $p['approval_status'],
            'posting_id' => $p['posting_id'] === null ? null : (int) $p['posting_id'], 'reversal_posting_id' => $p['reversal_posting_id'] === null ? null : (int) $p['reversal_posting_id'],
            'remarks' => $p['remarks'], 'approved_at' => $p['approved_at'], 'cancelled_at' => $p['cancelled_at'], 'cancel_reason' => $p['cancel_reason'], 'created_by' => (int) $p['created_by'],
            'created_at' => $p['created_at']];
        if ($detail) {
            $out['invoices'] = array_map(static fn ($r) => ['invoice_id' => (int) $r['invoice_id'], 'invoice_no' => $r['invoice_no'], 'vendor_invoice_no' => $r['vendor_invoice_no'], 'po_no' => $r['po_no'],
                'invoice_total' => $r['invoice_total'], 'gross_amount' => $r['gross_amount'], 'tds_section' => $r['tds_section'], 'tds_rate' => $r['tds_rate'], 'tds_base' => $r['tds_base'],
                'tds_amount' => $r['tds_amount'], 'tds_override_reason' => $r['tds_override_reason'], 'gst_tds_amount' => $r['gst_tds_amount'], 'net_amount' => $r['net_amount']],
                $this->model->paymentInvoices((int) $p['id']));
            $out['bills'] = array_map(static fn ($r) => ['bill_id' => (int) $r['bill_id'], 'bill_no' => $r['bill_no'], 'vendor_bill_no' => $r['vendor_bill_no'], 'bill_total' => $r['bill_total'],
                'gross_amount' => $r['gross_amount'], 'tds_section' => $r['tds_section'], 'tds_rate' => $r['tds_rate'], 'tds_base' => $r['tds_base'], 'tds_amount' => $r['tds_amount'],
                'tds_override_reason' => $r['tds_override_reason'], 'net_amount' => $r['net_amount']], $this->model->paymentBills((int) $p['id']));
        }

        return $out;
    }

    private function html(int $branchId, array $p): string
    {
        $e = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
        $branch = $this->model->branchRow($branchId) ?? [];
        $vendor = $this->model->vendorProfile((int) $p['vendor_id']) ?? [];
        $rows = '';
        foreach ($this->model->paymentInvoices((int) $p['id']) as $r) {
            $rows .= '<tr><td>' . $e($r['vendor_invoice_no']) . '<br><small>' . $e($r['invoice_no']) . ', ' . $e($r['po_no']) . '</small></td><td>' . $e($r['vendor_invoice_date']) . '</td><td class="r">'
                . $e($r['gross_amount']) . '</td><td class="r">' . $e($r['tds_amount']) . ($r['tds_section'] ? '<br><small>' . $e($r['tds_section']) . ' @ ' . $e($r['tds_rate']) . '%</small>' : '')
                . '</td><td class="r">' . $e($r['gst_tds_amount']) . '</td><td class="r">' . $e($r['net_amount']) . '</td></tr>';
        }
        foreach ($this->model->paymentBills((int) $p['id']) as $r) {
            $rows .= '<tr><td>' . $e($r['vendor_bill_no']) . '<br><small>' . $e($r['bill_no']) . '</small></td><td>' . $e($r['vendor_bill_date']) . '</td><td class="r">' . $e($r['gross_amount'])
                . '</td><td class="r">' . $e($r['tds_amount']) . ($r['tds_section'] ? '<br><small>' . $e($r['tds_section']) . ' @ ' . $e($r['tds_rate']) . '%</small>' : '')
                . '</td><td class="r">' . $e($r['gst_tds_amount']) . '</td><td class="r">' . $e($r['net_amount']) . '</td></tr>';
        }
        $draft = $p['status'] !== 'approved' ? ' (' . strtoupper($p['status']) . ' — NOT FINAL)' : '';

        return '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#111}h1{font-size:16px;text-align:center;margin:6px 0}'
            . 'table{width:100%;border-collapse:collapse}td,th{border:1px solid #999;padding:4px;vertical-align:top}th{background:#eee}.r{text-align:right}.n td{border:none;padding:2px}</style></head><body>'
            . '<h1>' . $e($branch['branch_name'] ?? '') . '</h1><div style="text-align:center">' . $e($branch['location_name'] ?? '') . '</div><h1>PAYMENT ADVICE' . $draft . '</h1>'
            . '<table class="n"><tr><td><b>No.</b> ' . $e($p['pv_no']) . '<br><b>Date</b> ' . $e($p['payment_date']) . '<br><b>Mode</b> ' . $e($p['payment_mode_name'])
            . ($p['instrument_no'] ? ' ' . $e($p['instrument_no']) . ($p['instrument_date'] ? ' of ' . $e($p['instrument_date']) : '') : '') . '</td><td><b>To</b> ' . $e($vendor['name'] ?? '')
            . '<br>' . nl2br($e($vendor['address'] ?? '')) . ($vendor['pan'] ?? '' ? '<br>PAN ' . $e($vendor['pan']) : '') . '</td></tr></table><br>'
            . '<table><tr><th>Your invoice</th><th>Date</th><th>Settled</th><th>TDS</th><th>GST TDS</th><th>Paid</th></tr>' . $rows
            . '<tr><td colspan="2" class="r"><b>Total (₹)</b></td><td class="r">' . $e($p['gross_amount']) . '</td><td class="r">' . $e($p['tds_amount']) . '</td><td class="r">' . $e($p['gst_tds_amount'])
            . '</td><td class="r"><b>' . $e($p['net_amount']) . '</b></td></tr></table><br><br><div style="text-align:right">Finance office</div></body></html>';
    }
}
