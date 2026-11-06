<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

final class FeesAccountingService
{
    private CI_Controller $ci;
    private Account_model $accountModel;
    private AccountingService $accountingService;

    public function __construct(array $params = [])
    {
        $this->ci = get_instance();

        $accountModel = $params['accountModel'] ?? null;
        if ($accountModel instanceof Account_model) {
            $this->accountModel = $accountModel;
        } else {
            $this->ci->load->model('Account_model');
            $this->accountModel = $this->ci->Account_model;
        }

        $accountingService = $params['accountingService'] ?? null;
        if ($accountingService instanceof AccountingService) {
            $this->accountingService = $accountingService;
        } else {
            $this->ci->load->library('AccountingService');
            $this->accountingService = $this->ci->accountingservice;
        }
    }

    public function createFeesMasterReceiptVoucher(
        int $branchId,
        int $createdBy,
        string $receiptDate,
        array $postData,
        array $paymentReceipt,
        array $feesData,
        int $feesReceiptId
    ): ?int {
        try {
            $paymentType = trim((string) ($postData['payment_type'] ?? ($paymentReceipt['payment_mode'] ?? 'Cash')));
            if ($paymentType === '') {
                $paymentType = 'Cash';
            }

            $paymentModeId = $this->accountModel->get_payment_mode_id_by_name($paymentType);

            $cashLedger = $this->findLedger( ['Main Cash Account', 'Cash Account'], 'asset');
            $bankLedger = $this->findLedger( ['Main Bank Account', 'State Bank of India'], 'asset');

            $tuitionFeeLedger = $this->findLedger( ['Tuition Fee', 'Default Sales/Fee Ledger'], 'income');
            $transportFeeLedger = $this->findLedger( ['Transport Fee', 'Transport Fees'], 'income');
            $fineLedger = $this->findLedger( ['Fine Collection'], 'income');

            $cashLedgerId = $cashLedger ? (int) $cashLedger['id'] : 1;
            $bankLedgerId = $bankLedger ? (int) $bankLedger['id'] : 2;
            $tuitionFeeLedgerId = $tuitionFeeLedger ? (int) $tuitionFeeLedger['id'] : 9;
            $transportFeeLedgerId = $transportFeeLedger ? (int) $transportFeeLedger['id'] : $tuitionFeeLedgerId;
            $fineLedgerId = $fineLedger ? (int) $fineLedger['id'] : $tuitionFeeLedgerId;

            $isCash = strtolower($paymentType) === 'cash';
            $paymentLedgerId = $isCash ? $cashLedgerId : $bankLedgerId;

            // Ledgers picked on the collection screen (validated by the controller
            // via IncomeExpenseAccountingService::resolveOptionalLedgers).
            $selectedIncomeLedgerId = (int) ($postData['ledger_id'] ?? 0);
            $selectedPaymentLedgerId = (int) ($postData['payment_ledger_id'] ?? 0);
            if ($selectedPaymentLedgerId > 0) {
                $paymentLedgerId = $selectedPaymentLedgerId;
            }

            $receivedAmount = (float) ($postData['amount'] ?? ($paymentReceipt['receipt_amount'] ?? 0));
            $totalFine = (float) ($postData['total_fine'] ?? ($paymentReceipt['total_fine'] ?? 0));
            $discount = (float) ($postData['emi_discount'] ?? ($paymentReceipt['fees_discount'] ?? 0));

            $receivedAmount = round(max(0.0, $receivedAmount), 2);
            $totalFine = round(max(0.0, $totalFine), 2);
            $discount = round(max(0.0, $discount), 2);

            $ledgerCreditMap = $this->buildIncomeCreditMap(
                $branchId,
                $feesData,
                $tuitionFeeLedgerId,
                $transportFeeLedgerId,
                $receivedAmount
            );

            $feeCreditLines = $this->buildCreditLines($ledgerCreditMap);
            $feeCreditLines = $this->applyDiscountToCreditLines($feeCreditLines, $discount);

            // Cash basis: post only what was received. Fine is settled first,
            // the rest is spread across the fee lines; unpaid dues are booked
            // when collected (FessStatement fees_master_due).
            if ($receivedAmount <= 0) {
                return null;
            }

            $fineReceived = min($totalFine, $receivedAmount);
            $feeTarget = round($receivedAmount - $fineReceived, 2);
            if ($selectedIncomeLedgerId > 0) {
                // The user chose the income ledger: the whole fee part goes there.
                $feeCreditLines = $feeTarget > 0 ? [[
                    'ledger_id' => $selectedIncomeLedgerId,
                    'amount' => $feeTarget,
                    'entry_type' => 'Cr',
                    'line_narration' => 'Fees income',
                ]] : [];
            } else {
                $feeCreditLines = $this->fitCreditLinesToAmount($feeCreditLines, $feeTarget, $tuitionFeeLedgerId);
            }

            $creditEntries = $feeCreditLines;
            if ($fineReceived > 0) {
                $creditEntries[] = [
                    'ledger_id' => $fineLedgerId,
                    'amount' => $fineReceived,
                    'entry_type' => 'Cr',
                    'line_narration' => 'Fine collection',
                ];
            }

            $debitEntries = [[
                'ledger_id' => $paymentLedgerId,
                'amount' => $receivedAmount,
                'entry_type' => 'Dr',
                'line_narration' => 'Fees received',
            ]];

            $entries = array_merge($debitEntries, $creditEntries);
            if (count($entries) < 2) {
                return null;
            }

            $receiptNo = (string) ($paymentReceipt['receipt_no'] ?? '');
            $narration = 'Fees master payment: ' . $receiptNo;
            if (!empty($postData['notes'])) {
                $narration .= ' - ' . $postData['notes'];
            }

            return $this->accountingService->createVoucher([
                'voucher_type' => 'Receipt',
                'date' => $receiptDate,
                'branch_id' => $branchId,
                'created_by' => $createdBy,
                'reference_module' => 'fees_master',
                'reference_id' => $feesReceiptId,
                'narration' => $narration,
                'payment_mode_id' => $paymentModeId,
                'entries' => $entries,
            ]);
        } catch (Throwable $throwable) {
            log_message('error', 'FeesAccountingService Error: ' . $throwable->getMessage());
            return null;
        }
    }

    private function findLedger( array $names, ?string $nature): ?array
    {
        foreach ($names as $name) {
            $ledger = $this->accountModel->get_ledger_by_name((string) $name, $nature);
            if (is_array($ledger) && !empty($ledger)) {
                return $ledger;
            }
        }

        foreach ($names as $name) {
            $ledger = $this->accountModel->get_ledger_by_name((string) $name, 1, $nature);
            if (is_array($ledger) && !empty($ledger)) {
                return $ledger;
            }
        }

        return null;
    }

    private function buildIncomeCreditMap(
        int $branchId,
        array $feesData,
        int $defaultFeeLedgerId,
        int $transportFeeLedgerId,
        float $fallbackAmount
    ): array {
        $ledgerCreditMap = [];

        foreach ($feesData as $feeRow) {
            if (!is_array($feeRow)) {
                continue;
            }

            $feeAmount = (float) ($feeRow['due_amount'] ?? 0);
            if ($feeAmount <= 0) {
                continue;
            }

            $ledgerId = null;
            if (!empty($feeRow['fees_name'])) {
                $matchedLedger = $this->accountModel->get_ledger_by_name((string) $feeRow['fees_name'], 'income');
                if (is_array($matchedLedger)) {
                    $ledgerId = (int) $matchedLedger['id'];
                }
            }

            if (!$ledgerId) {
                $feesType = strtolower((string) ($feeRow['fess_type'] ?? ''));
                $ledgerId = $feesType === 'transport_fess' ? $transportFeeLedgerId : $defaultFeeLedgerId;
            }

            if (!isset($ledgerCreditMap[$ledgerId])) {
                $ledgerCreditMap[$ledgerId] = 0.0;
            }
            $ledgerCreditMap[$ledgerId] += $feeAmount;
        }

        if (empty($ledgerCreditMap) && $fallbackAmount > 0) {
            $ledgerCreditMap[$defaultFeeLedgerId] = $fallbackAmount;
        }

        return $ledgerCreditMap;
    }

    private function buildCreditLines(array $ledgerCreditMap): array
    {
        $lines = [];
        foreach ($ledgerCreditMap as $ledgerId => $amount) {
            $amount = round((float) $amount, 2);
            if ($amount <= 0) {
                continue;
            }

            $lines[] = [
                'ledger_id' => (int) $ledgerId,
                'amount' => $amount,
                'entry_type' => 'Cr',
                'line_narration' => 'Fees income',
            ];
        }

        return $lines;
    }

    private function applyDiscountToCreditLines(array $feeCreditLines, float $discount): array
    {
        if ($discount <= 0) {
            return $feeCreditLines;
        }

        $feeCreditTotal = $this->sumAmounts($feeCreditLines);
        if ($feeCreditTotal <= 0) {
            return $feeCreditLines;
        }

        $discountToApply = min($discount, $feeCreditTotal);

        $adjustedTotal = 0.0;
        $lastIndex = count($feeCreditLines) - 1;

        foreach ($feeCreditLines as $index => $line) {
            $share = ((float) $line['amount'] / $feeCreditTotal) * $discountToApply;
            $adjusted = round(((float) $line['amount']) - $share, 2);
            if ($adjusted < 0) {
                $adjusted = 0.0;
            }

            $feeCreditLines[$index]['amount'] = $adjusted;
            $adjustedTotal += $adjusted;
        }

        $targetTotal = round($feeCreditTotal - $discountToApply, 2);
        $roundingDiff = round($targetTotal - $adjustedTotal, 2);
        if ($lastIndex >= 0 && abs($roundingDiff) > 0) {
            $feeCreditLines[$lastIndex]['amount'] = round(
                ((float) $feeCreditLines[$lastIndex]['amount']) + $roundingDiff,
                2
            );
        }

        return $feeCreditLines;
    }

    private function fitCreditLinesToAmount(array $feeCreditLines, float $target, int $defaultLedgerId): array
    {
        $target = round(max(0.0, $target), 2);
        $currentTotal = $this->sumAmounts($feeCreditLines);

        if ($currentTotal > $target) {
            // Same proportional reduction used for discounts.
            $feeCreditLines = $this->applyDiscountToCreditLines($feeCreditLines, $currentTotal - $target);
        } elseif ($currentTotal < $target) {
            $feeCreditLines[] = [
                'ledger_id' => $defaultLedgerId,
                'amount' => round($target - $currentTotal, 2),
                'entry_type' => 'Cr',
                'line_narration' => 'Fees income',
            ];
        }

        return array_values(array_filter(
            $feeCreditLines,
            static fn (array $line): bool => (float) $line['amount'] > 0
        ));
    }

    private function sumAmounts(array $entries): float
    {
        $sum = 0.0;
        foreach ($entries as $entry) {
            $sum += (float) ($entry['amount'] ?? 0);
        }

        return round($sum, 2);
    }
}
