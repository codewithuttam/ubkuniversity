<?php
declare(strict_types=1);

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Read-only reporting layer for the library renewal feature: a dashboard
 * plus detail/summary reports over book_issues, libary_fine, and
 * library_book_renewals. Never writes anything. Renewal eligibility
 * ("can this be renewed and why not") is always delegated to
 * LibraryRenewalService rather than re-implemented here.
 */
final class LibraryRenewalReportService
{
    private const DEFAULT_PAGE = 1;
    private const DEFAULT_PER_PAGE = 20;
    private const MAX_PER_PAGE = 100;

    private const RENEWAL_DETAIL_SORT_COLUMNS = [
        'lbr.renewal_date', 'lbr.renewal_no', 'lbr.old_due_date', 'lbr.new_due_date',
        'student_name', 'book_title',
    ];

    private const ACTIVE_ISSUE_SORT_COLUMNS = [
        'bi.return_date', 'bi.renewal_count', 'bi.issue_date', 'student_name', 'book_title',
    ];

    private const DATE_GROUP_BY_VALUES = ['day', 'week', 'month', 'year'];

    private $reportModel;
    private $renewalModel;
    /** @var callable */
    private $renewalServiceFactory;

    public function __construct(array $params = [])
    {
        $this->reportModel = $params['reportModel'] ?? $this->loadModel('LibraryRenewalReportModel');
        $this->renewalModel = $params['renewalModel'] ?? $this->loadModel('LibraryRenewalModel');

        if (!isset($params['renewalServiceFactory'])) {
            $this->loadLibrary('LibraryRenewalService');
        }

        $this->renewalServiceFactory = $params['renewalServiceFactory'] ?? static function (array $overrides): LibraryRenewalService {
            return new LibraryRenewalService(array_merge(['db' => get_instance()->db], $overrides));
        };
    }

    private function loadModel(string $name)
    {
        $ci = get_instance();
        $ci->load->model($name);

        return $ci->$name;
    }

    private function loadLibrary(string $name): void
    {
        if (!class_exists($name, false)) {
            get_instance()->load->library($name);
        }
    }

    // ------------------------------------------------------------------
    // Block D - dashboard
    // ------------------------------------------------------------------

    public function getDashboard(int $branchId, string $datePreset, ?string $fromDate, ?string $toDate): array
    {
        [$rangeFrom, $rangeTo] = $this->resolveDateRange($datePreset, $fromDate, $toDate);
        [$monthFrom, $monthTo] = $this->resolveDateRange('This Month', null, null);
        $today = date('Y-m-d');
        $settings = $this->resolveSettingsForBranch($branchId);

        return [
            'date_range' => ['preset' => $datePreset, 'from_date' => $rangeFrom, 'to_date' => $rangeTo],
            'total_renewals' => $this->reportModel->countRenewalsInRange($branchId, $rangeFrom, $rangeTo),
            'unique_students_renewed' => $this->reportModel->countDistinctStudentsRenewedInRange($branchId, $rangeFrom, $rangeTo),
            'unique_books_renewed' => $this->reportModel->countDistinctBooksRenewedInRange($branchId, $rangeFrom, $rangeTo),
            'renewals_today' => $this->reportModel->countRenewalsInRange($branchId, $today, $today),
            'renewals_this_month' => $this->reportModel->countRenewalsInRange($branchId, $monthFrom, $monthTo),
            'currently_active_issues' => $this->reportModel->countActiveIssues($branchId, []),
            'at_renewal_limit' => $this->reportModel->countActiveIssues($branchId, [
                'at_limit' => true,
                'maximum_renewal' => $settings['maximum_renewal'],
            ]),
            'overdue_active_issues' => $this->reportModel->countActiveIssues($branchId, ['overdue' => true]),
            'unpaid_fine_issues' => $this->reportModel->countUnpaidFineIssues($branchId),
            'maximum_renewal' => $settings['maximum_renewal'],
        ];
    }

    // ------------------------------------------------------------------
    // Block A - renewal detail (Renewal History, Renewal + Fine Report)
    // ------------------------------------------------------------------

    public function getRenewalHistory(
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        return $this->getRenewalDetailReport($branchId, $filters, $page, $perPage, $sortBy, $sortDir);
    }

    public function getRenewalFineReport(
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        return $this->getRenewalDetailReport($branchId, $filters, $page, $perPage, $sortBy, $sortDir);
    }

    private function getRenewalDetailReport(
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        [$page, $perPage, $offset] = $this->sanitizePagination($page, $perPage);
        [$sortColumn, $sortDirection] = $this->sanitizeSort(
            $sortBy,
            $sortDir,
            self::RENEWAL_DETAIL_SORT_COLUMNS,
            'lbr.renewal_date'
        );

        $totalRows = $this->reportModel->countRenewalDetail($branchId, $filters);
        $rows = $this->reportModel->getRenewalDetail($branchId, $filters, $perPage, $offset, $sortColumn, $sortDirection);

        return [
            'pagination' => $this->formatPagination($page, $perPage, $totalRows),
            'rows' => $rows,
        ];
    }

    // ------------------------------------------------------------------
    // Block B - active issue + renewal metadata (Currently Renewed,
    // Upcoming Due, Overdue, Renewal Limit, Renewal Status)
    // ------------------------------------------------------------------

    public function getCurrentlyRenewedBooks(
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        $filters['renewed_only'] = true;

        return $this->getActiveIssuesReport($branchId, $filters, $page, $perPage, $sortBy, $sortDir);
    }

    /**
     * $filters['due_within_days'] must already be set by the caller - kept
     * as a plain filter (rather than its own positional parameter) so all
     * five Block B report methods share one signature.
     */
    public function getUpcomingRenewalDue(
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        return $this->getActiveIssuesReport($branchId, $filters, $page, $perPage, $sortBy, $sortDir);
    }

    public function getOverdueRenewalReport(
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        $filters['overdue'] = true;

        return $this->getActiveIssuesReport($branchId, $filters, $page, $perPage, $sortBy, $sortDir);
    }

    public function getRenewalLimitReport(
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        $settings = $this->resolveSettingsForBranch($branchId);
        $filters['at_limit'] = true;
        $filters['maximum_renewal'] = $settings['maximum_renewal'];

        return $this->getActiveIssuesReport($branchId, $filters, $page, $perPage, $sortBy, $sortDir);
    }

    public function getRenewalStatusReport(
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        return $this->getActiveIssuesReport($branchId, $filters, $page, $perPage, $sortBy, $sortDir);
    }

    private function getActiveIssuesReport(
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        [$page, $perPage, $offset] = $this->sanitizePagination($page, $perPage);
        [$sortColumn, $sortDirection] = $this->sanitizeSort(
            $sortBy,
            $sortDir,
            self::ACTIVE_ISSUE_SORT_COLUMNS,
            'bi.return_date',
            'ASC'
        );

        $totalRows = $this->reportModel->countActiveIssues($branchId, $filters);
        $rows = $this->reportModel->getActiveIssues($branchId, $filters, $perPage, $offset, $sortColumn, $sortDirection);

        return [
            'pagination' => $this->formatPagination($page, $perPage, $totalRows),
            'rows' => $this->evaluateEligibility($rows, $branchId),
        ];
    }

    // ------------------------------------------------------------------
    // Block C - grouped summary by dimension
    // ------------------------------------------------------------------

    public function getStudentWiseReport(
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        return $this->getGroupedReport('student', $branchId, $filters, $page, $perPage, $sortBy, $sortDir);
    }

    public function getBookWiseReport(
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        return $this->getGroupedReport('book', $branchId, $filters, $page, $perPage, $sortBy, $sortDir);
    }

    public function getClassWiseReport(
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        return $this->getGroupedReport('class_section', $branchId, $filters, $page, $perPage, $sortBy, $sortDir);
    }

    public function getStaffWiseReport(
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        return $this->getGroupedReport('staff', $branchId, $filters, $page, $perPage, $sortBy, $sortDir);
    }

    /**
     * $filters['group_by'] (day/week/month/year) is optional, kept as a
     * plain filter - rather than its own positional parameter - so all
     * five Block C report methods share one signature.
     */
    public function getRenewalStatisticsByDate(
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        $filters['date_group_by'] = $this->sanitizeDateGroupBy((string) ($filters['group_by'] ?? 'day'));

        return $this->getGroupedReport('date', $branchId, $filters, $page, $perPage, $sortBy, $sortDir);
    }

    private function getGroupedReport(
        string $dimension,
        int $branchId,
        array $filters,
        int $page,
        int $perPage,
        ?string $sortBy,
        ?string $sortDir
    ): array {
        [$page, $perPage, $offset] = $this->sanitizePagination($page, $perPage);
        [$sortColumn, $sortDirection] = $this->sanitizeSort(
            $sortBy,
            $sortDir,
            $this->groupedSortColumns($dimension),
            'total_renewals'
        );

        $totalRows = $this->reportModel->countGroupedSummary($branchId, $dimension, $filters);
        $rows = $this->reportModel->getGroupedSummary(
            $branchId,
            $dimension,
            $filters,
            $perPage,
            $offset,
            $sortColumn,
            $sortDirection
        );

        return [
            'pagination' => $this->formatPagination($page, $perPage, $totalRows),
            'rows' => $rows,
        ];
    }

    private function groupedSortColumns(string $dimension): array
    {
        $common = ['total_renewals', 'unique_students', 'unique_books'];

        if ($dimension === 'student') {
            return array_merge($common, ['student_name', 'unique_books_renewed', 'last_renewal_date']);
        }

        if ($dimension === 'book') {
            return array_merge($common, ['book_title']);
        }

        return $common;
    }

    private function sanitizeDateGroupBy(string $groupBy): string
    {
        return in_array($groupBy, self::DATE_GROUP_BY_VALUES, true) ? $groupBy : 'day';
    }

    // ------------------------------------------------------------------
    // Renewal eligibility - reused from LibraryRenewalService, never
    // re-implemented. See LibraryRenewalReportEligibilityModel below for
    // how this avoids one query per row.
    // ------------------------------------------------------------------

    private function evaluateEligibility(array $rows, int $branchId): array
    {
        if (empty($rows)) {
            return [];
        }

        $bookIssueIds = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $unpaidFineIssueIds = $this->reportModel->getUnpaidFineBookIssueIds($branchId, $bookIssueIds);

        $eligibilityService = ($this->renewalServiceFactory)([
            'renewalModel' => new LibraryRenewalReportEligibilityModel($this->renewalModel, $unpaidFineIssueIds),
        ]);
        $settings = $eligibilityService->resolveSettings($branchId);
        $today = date('Y-m-d');

        return array_map(
            fn (array $row): array => $this->attachEligibility($row, $settings, $eligibilityService, $today),
            $rows
        );
    }

    /**
     * $eligibilityService is a real LibraryRenewalService in production,
     * but intentionally untyped so tests can inject a fully-fake stand-in
     * (see FakeEligibilityRenewalService in LibraryRenewalReportServiceTest)
     * without needing the real service, its model, or a DB.
     */
    private function attachEligibility(
        array $row,
        array $settings,
        $eligibilityService,
        string $today
    ): array {
        $reasons = $eligibilityService->collectValidationFailures($row, $settings);
        [$daysRemaining, $overdueDays] = $this->calculateDueDateOffsets((string) $row['return_date'], $today);

        $row['can_renew'] = empty($reasons);
        $row['reasons'] = $reasons;
        $row['maximum_renewal'] = $settings['maximum_renewal'];
        $row['days_remaining'] = $daysRemaining;
        $row['overdue_days'] = $overdueDays;

        return $row;
    }

    private function calculateDueDateOffsets(string $returnDate, string $today): array
    {
        $diffDays = (int) round((strtotime($returnDate) - strtotime($today)) / 86400);

        if ($diffDays < 0) {
            return [null, abs($diffDays)];
        }

        return [$diffDays, null];
    }

    private function resolveSettingsForBranch(int $branchId): array
    {
        $service = ($this->renewalServiceFactory)(['renewalModel' => $this->renewalModel]);

        return $service->resolveSettings($branchId);
    }

    // ------------------------------------------------------------------
    // Date range resolution - pure PHP, no DB, no SQL date functions, so
    // it stays unit-testable in isolation.
    // ------------------------------------------------------------------

    public function resolveDateRange(string $preset, ?string $fromDate, ?string $toDate, ?string $referenceDate = null): array
    {
        $today = $referenceDate ?? date('Y-m-d');

        if ($preset === 'Custom') {
            return $this->resolveCustomRange($fromDate, $toDate);
        }

        $resolver = $this->datePresetResolvers()[$preset] ?? null;
        if ($resolver === null) {
            throw new InvalidArgumentException('Unknown date range preset: ' . $preset);
        }

        return $resolver($today);
    }

    private function resolveCustomRange(?string $fromDate, ?string $toDate): array
    {
        if ($fromDate === null || $toDate === null) {
            throw new InvalidArgumentException('Custom date range requires both from_date and to_date');
        }

        if ($fromDate > $toDate) {
            throw new InvalidArgumentException('from_date must not be after to_date');
        }

        return [$fromDate, $toDate];
    }

    /**
     * @return array<string, callable(string): array{0:string,1:string}>
     */
    private function datePresetResolvers(): array
    {
        return [
            'Today' => static fn (string $today): array => [$today, $today],
            'Yesterday' => static function (string $today): array {
                $yesterday = date('Y-m-d', strtotime('-1 day', strtotime($today)));

                return [$yesterday, $yesterday];
            },
            'This Week' => fn (string $today): array => $this->weekRange($today, 0),
            'This Month' => fn (string $today): array => $this->monthRange($today, 0),
            'Last Month' => fn (string $today): array => $this->monthRange($today, -1),
            'This Year' => static function (string $today): array {
                $year = date('Y', strtotime($today));

                return [$year . '-01-01', $year . '-12-31'];
            },
        ];
    }

    private function weekRange(string $today, int $weekOffset): array
    {
        $timestamp = strtotime($weekOffset . ' week', strtotime($today));
        $isoDay = (int) date('N', $timestamp);
        $monday = date('Y-m-d', strtotime('-' . ($isoDay - 1) . ' day', $timestamp));
        $sunday = date('Y-m-d', strtotime('+' . (7 - $isoDay) . ' day', $timestamp));

        return [$monday, $sunday];
    }

    private function monthRange(string $today, int $monthOffset): array
    {
        $timestamp = strtotime($monthOffset . ' month', strtotime($today));

        return [date('Y-m-01', $timestamp), date('Y-m-t', $timestamp)];
    }

    // ------------------------------------------------------------------
    // Pagination / sort whitelisting
    // ------------------------------------------------------------------

    private function sanitizePagination(int $page, int $perPage): array
    {
        $page = $page > 0 ? $page : self::DEFAULT_PAGE;
        $perPage = $perPage > 0 ? $perPage : self::DEFAULT_PER_PAGE;
        $perPage = min($perPage, self::MAX_PER_PAGE);
        $offset = ($page - 1) * $perPage;

        return [$page, $perPage, $offset];
    }

    private function formatPagination(int $page, int $perPage, int $totalRows): array
    {
        return [
            'current_page' => $page,
            'per_page' => $perPage,
            'total_rows' => $totalRows,
            'total_pages' => (int) ceil($totalRows / $perPage),
        ];
    }

    private function sanitizeSort(
        ?string $sortBy,
        ?string $sortDir,
        array $allowed,
        string $defaultColumn,
        string $defaultDir = 'DESC'
    ): array {
        $column = ($sortBy !== null && in_array($sortBy, $allowed, true)) ? $sortBy : $defaultColumn;
        $direction = strtoupper((string) $sortDir);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = $defaultDir;
        }

        return [$column, $direction];
    }
}

/**
 * Duck-typed adapter satisfying only the methods LibraryRenewalService's
 * resolveSettings()/collectValidationFailures() call on its injected
 * model. Settings lookups delegate to the real LibraryRenewalModel
 * unchanged; the fine/reservation checks are served from data already
 * batch-fetched for the whole report page, so evaluating eligibility for
 * N rows costs a fixed number of queries, not N.
 */
final class LibraryRenewalReportEligibilityModel
{
    private $realModel;
    /** @var array<int, bool> */
    private array $unpaidFineIssueIds;

    public function __construct($realModel, array $unpaidFineIssueIds)
    {
        $this->realModel = $realModel;
        $this->unpaidFineIssueIds = array_flip($unpaidFineIssueIds);
    }

    public function getSettings(int $branchId): ?array
    {
        return $this->realModel->getSettings($branchId);
    }

    public function getGlobalSettings(): ?array
    {
        return $this->realModel->getGlobalSettings();
    }

    public function hasUnpaidFine(int $bookIssueId, int $branchId): bool
    {
        return isset($this->unpaidFineIssueIds[$bookIssueId]);
    }

    /**
     * Placeholder, matching LibraryRenewalModel::isBookReserved() - no
     * reservation feature exists yet, so nothing is ever reserved.
     */
    public function isBookReserved(int $bookId, int $branchId): bool
    {
        return false;
    }
}
