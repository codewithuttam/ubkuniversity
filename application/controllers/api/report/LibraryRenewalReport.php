<?php
declare(strict_types=1);

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Read-only reporting API for the library renewal feature: a dashboard
 * plus detail/summary reports over book_issues/libary_fine/
 * library_book_renewals. Mirrors the AccountsReport controller's pattern
 * (own {status,message,data} envelope, GET query-param validation
 * helpers) rather than the legacy api/report/LibraryReport.php pattern.
 */
final class LibraryRenewalReport extends MY_Controller
{
    private const DEFAULT_PAGE = 1;
    private const DEFAULT_PER_PAGE = 20;

    private LibraryRenewalReportService $libraryRenewalReportService;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('LibraryRenewalReportModel');
        $this->load->model('LibraryRenewalModel');
        $this->load->library('LibraryRenewalReportService', [
            'reportModel' => $this->LibraryRenewalReportModel,
            'renewalModel' => $this->LibraryRenewalModel,
        ]);
        $this->libraryRenewalReportService = $this->libraryrenewalreportservice;
    }

    public function dashboard(): void
    {
        $this->validateRequest('GET');

        try {
            $branchId = $this->getBranchIdFromJwt();
            [$preset, $fromDate, $toDate] = $this->getDatePresetParams();

            $data = $this->libraryRenewalReportService->getDashboard($branchId, $preset, $fromDate, $toDate);

            $this->jsonResponse(true, 'Success', $data);
        } catch (Throwable $throwable) {
            $this->jsonResponse(false, $throwable->getMessage(), []);
        }
    }

    // ------------------------------------------------------------------
    // Block A - renewal detail
    // ------------------------------------------------------------------

    public function renewalHistory(): void
    {
        $this->validateRequest('GET');
        $this->respondWithDateRangedReport([$this->libraryRenewalReportService, 'getRenewalHistory']);
    }

    public function renewalFineReport(): void
    {
        $this->validateRequest('GET');
        $this->respondWithDateRangedReport([$this->libraryRenewalReportService, 'getRenewalFineReport']);
    }

    // ------------------------------------------------------------------
    // Block B - active issue + renewal metadata
    // ------------------------------------------------------------------

    public function currentlyRenewedBooks(): void
    {
        $this->validateRequest('GET');
        $this->respondWithActiveIssueReport([$this->libraryRenewalReportService, 'getCurrentlyRenewedBooks']);
    }

    public function upcomingRenewalDue(): void
    {
        $this->validateRequest('GET');
        $extraFilters = ['due_within_days' => $this->optionalIntQueryParam('days_ahead', 7)];
        $this->respondWithActiveIssueReport(
            [$this->libraryRenewalReportService, 'getUpcomingRenewalDue'],
            $extraFilters
        );
    }

    public function overdueRenewalReport(): void
    {
        $this->validateRequest('GET');
        $this->respondWithActiveIssueReport([$this->libraryRenewalReportService, 'getOverdueRenewalReport']);
    }

    public function renewalLimitReport(): void
    {
        $this->validateRequest('GET');
        $this->respondWithActiveIssueReport([$this->libraryRenewalReportService, 'getRenewalLimitReport']);
    }

    public function renewalStatusReport(): void
    {
        $this->validateRequest('GET');
        $this->respondWithActiveIssueReport([$this->libraryRenewalReportService, 'getRenewalStatusReport']);
    }

    // ------------------------------------------------------------------
    // Block C - grouped summary by dimension
    // ------------------------------------------------------------------

    public function studentWiseReport(): void
    {
        $this->validateRequest('GET');
        $this->respondWithDateRangedReport([$this->libraryRenewalReportService, 'getStudentWiseReport']);
    }

    public function bookWiseReport(): void
    {
        $this->validateRequest('GET');
        $extraFilters = ['category_id' => $this->optionalIntQueryParam('category_id', 0) ?: null];
        $this->respondWithDateRangedReport([$this->libraryRenewalReportService, 'getBookWiseReport'], $extraFilters);
    }

    public function classWiseReport(): void
    {
        $this->validateRequest('GET');
        $this->respondWithDateRangedReport([$this->libraryRenewalReportService, 'getClassWiseReport']);
    }

    public function staffWiseReport(): void
    {
        $this->validateRequest('GET');
        $this->respondWithDateRangedReport([$this->libraryRenewalReportService, 'getStaffWiseReport']);
    }

    public function renewalStatisticsByDate(): void
    {
        $this->validateRequest('GET');
        $extraFilters = ['group_by' => $this->optionalTrimmedQueryParam('group_by') ?? 'day'];
        $this->respondWithDateRangedReport(
            [$this->libraryRenewalReportService, 'getRenewalStatisticsByDate'],
            $extraFilters
        );
    }

    // ------------------------------------------------------------------
    // Generic dispatchers - every Block A/B/C service method shares one of
    // two signatures, so the request/response plumbing is written once.
    // ------------------------------------------------------------------

    private function respondWithDateRangedReport(callable $serviceCall, array $extraFilters = []): void
    {
        try {
            $branchId = $this->getBranchIdFromJwt();
            [$preset, $fromDate, $toDate] = $this->resolveRequestedDateRange();
            [$page, $perPage] = $this->getPaginationParams();
            [$sortBy, $sortDir] = $this->getSortParams();

            $filters = array_merge($this->getCommonReportFilters(), $extraFilters, [
                'from_date' => $fromDate,
                'to_date' => $toDate,
            ]);

            $data = $serviceCall($branchId, $filters, $page, $perPage, $sortBy, $sortDir);

            $this->jsonResponse(true, 'Success', $this->attachDateRangeMeta($data, $preset, $fromDate, $toDate));
        } catch (Throwable $throwable) {
            $this->jsonResponse(false, $throwable->getMessage(), []);
        }
    }

    private function respondWithActiveIssueReport(callable $serviceCall, array $extraFilters = []): void
    {
        try {
            $branchId = $this->getBranchIdFromJwt();
            [$page, $perPage] = $this->getPaginationParams();
            [$sortBy, $sortDir] = $this->getSortParams();

            $filters = array_merge($this->getCommonReportFilters(), $extraFilters);

            $data = $serviceCall($branchId, $filters, $page, $perPage, $sortBy, $sortDir);

            $this->jsonResponse(true, 'Success', $data);
        } catch (Throwable $throwable) {
            $this->jsonResponse(false, $throwable->getMessage(), []);
        }
    }

    // ------------------------------------------------------------------
    // Shared query-param helpers
    // ------------------------------------------------------------------

    private function getBranchIdFromJwt(): int
    {
        $jwtData = $this->requireJwtData();

        return (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
    }

    private function getCommonReportFilters(): array
    {
        return [
            'class_id' => $this->optionalIntQueryParam('class_id', 0) ?: null,
            'section_id' => $this->optionalIntQueryParam('section_id', 0) ?: null,
            'student_id' => $this->optionalIntQueryParam('student_id', 0) ?: null,
            'book_id' => $this->optionalIntQueryParam('book_id', 0) ?: null,
            'renewed_by' => $this->optionalIntQueryParam('renewed_by', 0) ?: null,
            'status' => $this->optionalTrimmedQueryParam('status'),
            'fine_status' => $this->optionalTrimmedQueryParam('fine_status'),
            'search' => $this->optionalTrimmedQueryParam('search'),
        ];
    }

    private function resolveRequestedDateRange(): array
    {
        [$preset, $fromDateParam, $toDateParam] = $this->getDatePresetParams();
        [$fromDate, $toDate] = $this->libraryRenewalReportService->resolveDateRange(
            $preset,
            $fromDateParam,
            $toDateParam
        );

        return [$preset, $fromDate, $toDate];
    }

    private function attachDateRangeMeta(array $data, string $preset, string $fromDate, string $toDate): array
    {
        $data['date_range'] = ['preset' => $preset, 'from_date' => $fromDate, 'to_date' => $toDate];

        return $data;
    }

    private function getDatePresetParams(): array
    {
        $preset = $this->optionalTrimmedQueryParam('date_range') ?? 'This Month';
        $fromDate = null;
        $toDate = null;

        if ($preset === 'Custom') {
            $fromDate = $this->requireDateQueryParam('from_date');
            $toDate = $this->requireDateQueryParam('to_date');
        }

        return [$preset, $fromDate, $toDate];
    }

    private function getPaginationParams(): array
    {
        return [
            $this->optionalIntQueryParam('page', self::DEFAULT_PAGE),
            $this->optionalIntQueryParam('per_page', self::DEFAULT_PER_PAGE),
        ];
    }

    private function getSortParams(): array
    {
        return [
            $this->optionalTrimmedQueryParam('sort_by'),
            $this->optionalTrimmedQueryParam('sort_dir'),
        ];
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
