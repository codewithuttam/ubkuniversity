<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * How U5a exam fees reach the books (E5-Q5). The CI implementation posts
 * through the existing AccountingService; tests pass a fake. Not used where
 * the accounting module is not installed (payments are then recorded only).
 */
interface UniversityExamAccounting
{
    /** Throws InvalidArgumentException with a user-facing message when a ledger is missing, inactive or of the wrong kind. */
    public function validateLedgers(int $incomeLedgerId, int $paymentLedgerId, string $amount): void;

    /**
     * Posts one voucher (AccountingService::createVoucher format) and returns its id.
     *
     * @param array{voucher_type:string, date:string, branch_id:int, created_by:int, reference_module:string, reference_id:int, narration:string, entries:list<array>} $voucher
     */
    public function postVoucher(array $voucher): int;
}

/**
 * CI implementation: ledgers are checked like the Income screen
 * (IncomeExpenseAccountingService::validate) and vouchers are created by
 * AccountingService::createVoucher. Payment mode names map to the existing
 * payment_modes through Account_model.
 */
final class UniversityExamCiAccounting implements UniversityExamAccounting
{
    private $ci;

    public function __construct($ci)
    {
        $this->ci = $ci;
        $this->ci->load->library('AccountingService');
        $this->ci->load->library('IncomeExpenseAccountingService');
    }

    public function validateLedgers(int $incomeLedgerId, int $paymentLedgerId, string $amount): void
    {
        $this->ci->incomeexpenseaccountingservice->validate(IncomeExpenseAccountingService::TYPE_INCOME, $incomeLedgerId, $paymentLedgerId, $amount);
    }

    public function postVoucher(array $voucher): int
    {
        return (int) $this->ci->accountingservice->createVoucher($voucher);
    }

    /** @return array{ledgers: list<array>, payment_ledgers: list<array>} */
    public function ledgerOptions(): array
    {
        return $this->ci->incomeexpenseaccountingservice->getLedgerOptions(IncomeExpenseAccountingService::TYPE_INCOME);
    }
}
