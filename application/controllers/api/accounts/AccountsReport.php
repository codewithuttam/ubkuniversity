<?php
declare(strict_types=1);

defined('BASEPATH') or exit('No direct script access allowed');

final class AccountsReport extends MY_Controller
{
    private const DEFAULT_PAGE = 1;
    private const DEFAULT_PER_PAGE = 20;

    private AccountsReportService $accountsReportService;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('AccountsReportModel');
        $this->load->library('AccountsReportService', ['accountsReportModel' => $this->AccountsReportModel]);
        $this->accountsReportService = $this->accountsreportservice;
    }

    public function trialBalance(): void
    {
        $this->validateRequest('GET');

        try {
            [$branchId, $fromDate, $toDate] = $this->getDateRangeRequest();
            $data = $this->accountsReportService->getTrialBalance($branchId, $fromDate, $toDate);
            $this->jsonResponse(true, 'Success', $data);
        } catch (Throwable $throwable) {
            $this->jsonResponse(false, $throwable->getMessage(), []);
        }
    }

    public function ledgerStatement(): void
    {
        $this->validateRequest('GET');

        try {
            [$branchId, $fromDate, $toDate] = $this->getDateRangeRequest();
            $ledgerId = $this->requireIntQueryParam('ledger_id');
            $data = $this->accountsReportService->getLedgerStatement($branchId, $ledgerId, $fromDate, $toDate);
            $this->jsonResponse(true, 'Success', $data);
        } catch (Throwable $throwable) {
            $this->jsonResponse(false, $throwable->getMessage(), []);
        }
    }

    public function profitLoss(): void
    {
        $this->validateRequest('GET');

        try {
            [$branchId, $fromDate, $toDate] = $this->getDateRangeRequest();
            $data = $this->accountsReportService->getProfitAndLoss($branchId, $fromDate, $toDate);
            $this->jsonResponse(true, 'Success', $data);
        } catch (Throwable $throwable) {
            $this->jsonResponse(false, $throwable->getMessage(), []);
        }
    }

    public function balanceSheet(): void
    {
        $this->validateRequest('GET');

        try {
            $branchId = $this->getBranchIdFromJwt();
            $asOnDate = $this->requireDateQueryParam('as_on_date');
            $data = $this->accountsReportService->getBalanceSheet($branchId, $asOnDate);
            $this->jsonResponse(true, 'Success', $data);
        } catch (Throwable $throwable) {
            $this->jsonResponse(false, $throwable->getMessage(), []);
        }
    }

    public function dayBook(): void
    {
        $this->validateRequest('GET');

        try {
            [$branchId, $fromDate, $toDate] = $this->getDateRangeRequest();
            $voucherType = $this->optionalVoucherTypeQueryParam('voucher_type');
            $search = $this->optionalTrimmedQueryParam('search');
            $page = $this->optionalIntQueryParam('page', self::DEFAULT_PAGE);
            $perPage = $this->optionalIntQueryParam('per_page', self::DEFAULT_PER_PAGE);

            $data = $this->accountsReportService->getDayBook(
                $branchId,
                $fromDate,
                $toDate,
                $voucherType,
                $search,
                $page,
                $perPage
            );
            $this->jsonResponse(true, 'Success', $data);
        } catch (Throwable $throwable) {
            $this->jsonResponse(false, $throwable->getMessage(), []);
        }
    }

    public function dayBookPrint(): void
    {
        $this->validateRequest('GET');

        try {
            [$branchId, $fromDate, $toDate] = $this->getDateRangeRequest();
            $voucherType = $this->optionalVoucherTypeQueryParam('voucher_type');
            $search = $this->optionalTrimmedQueryParam('search');

            $report = $this->accountsReportService->getDayBookForPrint($branchId, $fromDate, $toDate, $voucherType, $search);
            $this->load->view('accounts/day_book_print', ['report' => $report]);
        } catch (Throwable $throwable) {
            $this->jsonResponse(false, $throwable->getMessage(), []);
        }
    }

    public function cashBook(): void
    {
        $this->validateRequest('GET');

        try {
            [$branchId, $fromDate, $toDate] = $this->getDateRangeRequest();
            $data = $this->accountsReportService->getCashBook($branchId, $fromDate, $toDate);
            $this->jsonResponse(true, 'Success', $data);
        } catch (Throwable $throwable) {
            $this->jsonResponse(false, $throwable->getMessage(), []);
        }
    }

    public function bankBook(): void
    {
        $this->validateRequest('GET');

        try {
            [$branchId, $fromDate, $toDate] = $this->getDateRangeRequest();
            $ledgerId = $this->requireIntQueryParam('ledger_id');
            $data = $this->accountsReportService->getBankBook($branchId, $ledgerId, $fromDate, $toDate);
            $this->jsonResponse(true, 'Success', $data);
        } catch (Throwable $throwable) {
            $this->jsonResponse(false, $throwable->getMessage(), []);
        }
    }

    private function getBranchIdFromJwt(): int
    {
        $jwtData = $this->requireJwtData();

        return (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
    }

    private function getDateRangeRequest(): array
    {
        $branchId = $this->getBranchIdFromJwt();
        $fromDate = $this->requireDateQueryParam('from_date');
        $toDate = $this->requireDateQueryParam('to_date');
        if ($fromDate > $toDate) {
            throw new InvalidArgumentException('from_date cannot be after to_date.');
        }

        return [$branchId, $fromDate, $toDate];
    }

    private function requireIntQueryParam(string $key): int
    {
        $value = $this->input->get($key);
        if ($value === null || $value === '' || !is_numeric($value)) {
            throw new InvalidArgumentException($key . ' is required.');
        }

        $intValue = (int) $value;
        if ($intValue <= 0) {
            throw new InvalidArgumentException($key . ' must be greater than zero.');
        }

        return $intValue;
    }

    private function requireDateQueryParam(string $key): string
    {
        $value = (string) $this->input->get($key);
        if (trim($value) === '') {
            throw new InvalidArgumentException($key . ' is required.');
        }

        $dateTime = DateTime::createFromFormat('Y-m-d', $value);
        if (!$dateTime || $dateTime->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($key . ' must be in Y-m-d format.');
        }

        return $value;
    }

    private function optionalTrimmedQueryParam(string $key): ?string
    {
        $value = $this->input->get($key);
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function optionalIntQueryParam(string $key, int $default): int
    {
        $value = $this->input->get($key);
        if ($value === null || $value === '' || !is_numeric($value)) {
            return $default;
        }

        $intValue = (int) $value;

        return $intValue > 0 ? $intValue : $default;
    }

    private function optionalVoucherTypeQueryParam(string $key): ?string
    {
        $value = $this->optionalTrimmedQueryParam($key);
        if ($value === null) {
            return null;
        }

        $allowed = ['Journal', 'Payment', 'Receipt', 'Contra'];
        if (!in_array($value, $allowed, true)) {
            throw new InvalidArgumentException($key . ' is invalid.');
        }

        return $value;
    }

    private function jsonResponse(bool $status, string $message, array $data): void
    {
        $httpCode = $status ? 200 : 400;

        $this->output
            ->set_status_header($httpCode)
            ->set_content_type('application/json')
            ->set_output(
                json_encode([
                    'status' => $status,
                    'message' => $message,
                    'data' => $data,
                ])
            );
    }
}
