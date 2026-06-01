<?php
declare(strict_types=1);

defined('BASEPATH') or exit('No direct script access allowed');

final class AccountsReport extends MY_Controller
{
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
