<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Data-access layer for the library renewal reports module.
 *
 * Every query is branch-scoped via `book_issues.fk_branchID` (note:
 * `library_book_renewals` carries no branch column of its own, so it is
 * always reached through a `book_issues` join). No business rules live
 * here - renewal eligibility is delegated back to LibraryRenewalService
 * by the report service layer.
 */
class LibraryRenewalReportModel extends CI_Model
{
    private const STATUS_RENEWED = 'renewed';

    private const STUDENT_BOOK_SEARCH_COLUMNS = [
        'students.firstname',
        'students.lastname',
        'students.admission_no',
        'books.book_title',
        'books.barcode',
    ];

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    // ------------------------------------------------------------------
    // Block A - renewal detail rows (Renewal History, Renewal + Fine Report)
    // ------------------------------------------------------------------

    public function countRenewalDetail(int $branchId, array $filters): int
    {
        $this->buildRenewalDetailQuery($branchId, $filters);
        $row = $this->db->select('COUNT(*) as total_rows', false)->get()->row_array();

        return (int) ($row['total_rows'] ?? 0);
    }

    public function getRenewalDetail(
        int $branchId,
        array $filters,
        int $limit,
        int $offset,
        string $sortBy,
        string $sortDir
    ): array {
        $this->buildRenewalDetailQuery($branchId, $filters);
        $this->db->select($this->renewalDetailSelectColumns(), false);
        $this->db->order_by($sortBy, $sortDir);
        $this->db->limit($limit, $offset);

        return $this->db->get()->result_array();
    }

    // ------------------------------------------------------------------
    // Block B - active issue + renewal metadata (Currently Renewed, Upcoming
    // Due, Overdue, Renewal Limit, Renewal Status)
    // ------------------------------------------------------------------

    public function countActiveIssues(int $branchId, array $filters): int
    {
        $this->buildActiveIssueQuery($branchId, $filters);
        $row = $this->db->select('COUNT(*) as total_rows', false)->get()->row_array();

        return (int) ($row['total_rows'] ?? 0);
    }

    public function getActiveIssues(
        int $branchId,
        array $filters,
        int $limit,
        int $offset,
        string $sortBy,
        string $sortDir
    ): array {
        $this->buildActiveIssueQuery($branchId, $filters);
        $this->db->select($this->activeIssueSelectColumns(), false);
        $this->db->order_by($sortBy, $sortDir);
        $this->db->limit($limit, $offset);

        return $this->db->get()->result_array();
    }

    /**
     * One batch existence-check for a whole page of book_issues ids, so the
     * caller never has to run a per-row fine query.
     *
     * @param int[] $bookIssueIds
     * @return int[] the subset of $bookIssueIds that have an unpaid fine
     */
    public function getUnpaidFineBookIssueIds(int $branchId, array $bookIssueIds): array
    {
        if (empty($bookIssueIds)) {
            return [];
        }

        $rows = $this->db
            ->select('fk_bookIssed_id')
            ->distinct()
            ->where('fk_branch_id', $branchId)
            ->where('payment_status !=', 'paid')
            ->where_in('fk_bookIssed_id', $bookIssueIds)
            ->get('libary_fine')
            ->result_array();

        return array_map(static fn (array $row): int => (int) $row['fk_bookIssed_id'], $rows);
    }

    // ------------------------------------------------------------------
    // Block C - grouped summary by dimension (Student/Book/Class/Staff-wise,
    // Renewal Statistics by Date)
    // ------------------------------------------------------------------

    public function countGroupedSummary(int $branchId, string $dimension, array $filters): int
    {
        $dateGroupBy = (string) ($filters['date_group_by'] ?? 'day');
        $this->buildGroupedRenewalQuery($branchId, $dimension, $filters);
        $this->db->select($this->groupedSelectColumns($dimension, $dateGroupBy), false);
        $this->db->group_by($this->groupByColumns($dimension, $dateGroupBy));

        $compiledSql = $this->db->get_compiled_select();
        $row = $this->db->query('SELECT COUNT(*) as total_rows FROM (' . $compiledSql . ') AS grouped')->row_array();

        return (int) ($row['total_rows'] ?? 0);
    }

    public function getGroupedSummary(
        int $branchId,
        string $dimension,
        array $filters,
        int $limit,
        int $offset,
        string $sortBy,
        string $sortDir
    ): array {
        $dateGroupBy = (string) ($filters['date_group_by'] ?? 'day');
        $this->buildGroupedRenewalQuery($branchId, $dimension, $filters);
        $this->db->select($this->groupedSelectColumns($dimension, $dateGroupBy), false);
        $this->db->group_by($this->groupByColumns($dimension, $dateGroupBy));
        $this->db->order_by($sortBy, $sortDir);
        $this->db->limit($limit, $offset);

        return $this->db->get()->result_array();
    }

    // ------------------------------------------------------------------
    // Block D - dashboard aggregates (each metric is its own focused query,
    // never one fan-out multi-join, to avoid duplicate-row counting)
    // ------------------------------------------------------------------

    public function countRenewalsInRange(int $branchId, string $fromDate, string $toDate): int
    {
        return $this->countRenewalAggregateInRange($branchId, $fromDate, $toDate, 'COUNT(*)');
    }

    public function countDistinctStudentsRenewedInRange(int $branchId, string $fromDate, string $toDate): int
    {
        return $this->countRenewalAggregateInRange($branchId, $fromDate, $toDate, 'COUNT(DISTINCT lbr.member_id)');
    }

    public function countDistinctBooksRenewedInRange(int $branchId, string $fromDate, string $toDate): int
    {
        return $this->countRenewalAggregateInRange($branchId, $fromDate, $toDate, 'COUNT(DISTINCT lbr.book_id)');
    }

    public function countUnpaidFineIssues(int $branchId): int
    {
        $row = $this->db
            ->select('COUNT(DISTINCT fk_bookIssed_id) as total_rows', false)
            ->where('fk_branch_id', $branchId)
            ->where('payment_status !=', 'paid')
            ->get('libary_fine')
            ->row_array();

        return (int) ($row['total_rows'] ?? 0);
    }

    private function countRenewalAggregateInRange(
        int $branchId,
        string $fromDate,
        string $toDate,
        string $selectExpression
    ): int {
        $row = $this->db
            ->select($selectExpression . ' as total_rows', false)
            ->from('library_book_renewals lbr')
            ->join('book_issues bi', 'bi.id = lbr.book_issue_id')
            ->where('bi.fk_branchID', $branchId)
            ->where('lbr.status', self::STATUS_RENEWED)
            ->where('lbr.renewal_date >=', $fromDate . ' 00:00:00')
            ->where('lbr.renewal_date <=', $toDate . ' 23:59:59')
            ->get()
            ->row_array();

        return (int) ($row['total_rows'] ?? 0);
    }

    // ------------------------------------------------------------------
    // Query builders (compose the shared helpers below into one FROM/JOIN/
    // WHERE chain; caller adds SELECT/GROUP BY/ORDER BY/LIMIT afterwards)
    // ------------------------------------------------------------------

    private function buildRenewalDetailQuery(int $branchId, array $filters): void
    {
        $this->db->from('library_book_renewals lbr');
        $this->db->join('book_issues bi', 'bi.id = lbr.book_issue_id');
        $this->db->where('bi.fk_branchID', $branchId);

        $this->joinStudentChain('lbr.member_id');
        $this->joinBookInfo('lbr.book_id');
        $this->joinStaffInfo('lbr.renewed_by');
        $this->joinFineInfo('lbr.book_issue_id');

        $this->applyDateRange('lbr.renewal_date', $filters['from_date'] ?? null, $filters['to_date'] ?? null);
        $this->applyClassSectionFilter($filters['class_id'] ?? null, $filters['section_id'] ?? null);
        $this->applyEqualityFilters($filters, [
            'student_id' => 'lbr.member_id',
            'book_id' => 'lbr.book_id',
            'renewed_by' => 'lbr.renewed_by',
            'status' => 'lbr.status',
            'fine_status' => 'libary_fine.payment_status',
        ]);
        $this->applySearch($filters['search'] ?? null, self::STUDENT_BOOK_SEARCH_COLUMNS);
    }

    private function buildActiveIssueQuery(int $branchId, array $filters): void
    {
        $this->db->from('book_issues bi');
        $this->db->where('bi.fk_branchID', $branchId);
        $this->db->where('bi.is_returned', 0);

        $this->joinStudentChain('bi.member_id');
        $this->joinBookInfo('bi.book_id');
        $this->joinFineInfo('bi.id');

        $this->applyClassSectionFilter($filters['class_id'] ?? null, $filters['section_id'] ?? null);
        $this->applyEqualityFilters($filters, [
            'student_id' => 'bi.member_id',
            'book_id' => 'bi.book_id',
            'fine_status' => 'libary_fine.payment_status',
        ]);
        $this->applyRenewalCountFilters($filters);
        $this->applyDueDateFilters($filters);
        $this->applySearch($filters['search'] ?? null, self::STUDENT_BOOK_SEARCH_COLUMNS);
    }

    private function buildGroupedRenewalQuery(int $branchId, string $dimension, array $filters): void
    {
        $this->db->from('library_book_renewals lbr');
        $this->db->join('book_issues bi', 'bi.id = lbr.book_issue_id');
        $this->db->where('bi.fk_branchID', $branchId);
        $this->db->where('lbr.status', self::STATUS_RENEWED);

        $this->joinDimensionTables($dimension);

        $this->applyDateRange('lbr.renewal_date', $filters['from_date'] ?? null, $filters['to_date'] ?? null);
        $this->applyClassSectionFilter($filters['class_id'] ?? null, $filters['section_id'] ?? null);
        $this->applyEqualityFilters($filters, [
            'category_id' => 'books.fk_category_id',
            'renewed_by' => 'lbr.renewed_by',
        ]);
        $this->applySearch($filters['search'] ?? null, $this->searchColumnsForDimension($dimension));
    }

    // ------------------------------------------------------------------
    // Shared join helpers. CI3's query builder is stateful - each of these
    // chains onto $this->db and must be called fresh before a single
    // terminal get()/get_compiled_select(), never memoized/reused across
    // two separate builds.
    // ------------------------------------------------------------------

    private function joinStudentChain(string $memberColumn): void
    {
        $this->db->join('students', 'students.id = ' . $memberColumn);
        $this->db->join('student_session', 'student_session.student_id = students.id', 'left');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
    }

    private function joinBookInfo(string $bookColumn): void
    {
        $this->db->join('books', 'books.id = ' . $bookColumn);
        $this->db->join('book_category', 'book_category.id = books.fk_category_id', 'left');
    }

    private function joinStaffInfo(string $renewedByColumn): void
    {
        $this->db->join('staff', 'staff.id = ' . $renewedByColumn, 'left');
    }

    private function joinFineInfo(string $issueIdColumn): void
    {
        $this->db->join('libary_fine', 'libary_fine.fk_bookIssed_id = ' . $issueIdColumn, 'left');
    }

    private function joinDimensionTables(string $dimension): void
    {
        if (in_array($dimension, ['student', 'class_section'], true)) {
            $this->joinStudentChain('lbr.member_id');
        }

        if ($dimension === 'book') {
            $this->joinBookInfo('lbr.book_id');
        }

        if ($dimension === 'staff') {
            $this->joinStaffInfo('lbr.renewed_by');
        }
    }

    // ------------------------------------------------------------------
    // Shared filter helpers
    // ------------------------------------------------------------------

    private function applyDateRange(string $column, ?string $fromDate, ?string $toDate): void
    {
        if ($fromDate !== null) {
            $this->db->where($column . ' >=', $fromDate);
        }

        if ($toDate !== null) {
            $this->db->where($column . ' <=', $toDate);
        }
    }

    private function applyClassSectionFilter(?int $classId, ?int $sectionId): void
    {
        if ($classId !== null) {
            $this->db->where('student_session.class_id', $classId);
        }

        if ($sectionId !== null) {
            $this->db->where('student_session.section_id', $sectionId);
        }
    }

    private function applyEqualityFilters(array $filters, array $columnMap): void
    {
        foreach ($columnMap as $filterKey => $column) {
            if (isset($filters[$filterKey]) && $filters[$filterKey] !== '') {
                $this->db->where($column, $filters[$filterKey]);
            }
        }
    }

    private function applyRenewalCountFilters(array $filters): void
    {
        if (!empty($filters['renewed_only'])) {
            $this->db->where('bi.renewal_count >', 0);
        }

        if (!empty($filters['at_limit']) && isset($filters['maximum_renewal'])) {
            $this->db->where('bi.renewal_count >=', (int) $filters['maximum_renewal']);
        }
    }

    private function applyDueDateFilters(array $filters): void
    {
        $today = date('Y-m-d');

        if (!empty($filters['overdue'])) {
            $this->db->where('bi.return_date <', $today);
        }

        if (isset($filters['due_within_days'])) {
            $endDate = date('Y-m-d', strtotime('+' . (int) $filters['due_within_days'] . ' day', strtotime($today)));
            $this->db->where('bi.return_date >=', $today);
            $this->db->where('bi.return_date <=', $endDate);
        }
    }

    private function applySearch(?string $search, array $columns): void
    {
        if ($search === null || $search === '' || empty($columns)) {
            return;
        }

        $this->db->group_start();
        foreach ($columns as $column) {
            $this->db->or_like($column, $search, false);
        }
        $this->db->group_end();
    }

    private function searchColumnsForDimension(string $dimension): array
    {
        if ($dimension === 'student') {
            return ['students.firstname', 'students.lastname', 'students.admission_no'];
        }

        if ($dimension === 'book') {
            return ['books.book_title', 'books.barcode'];
        }

        return [];
    }

    // ------------------------------------------------------------------
    // SELECT column lists / GROUP BY expressions
    // ------------------------------------------------------------------

    private function renewalDetailSelectColumns(): string
    {
        return 'lbr.id as renewal_id, lbr.book_issue_id, lbr.renewal_no, lbr.old_due_date, lbr.new_due_date,'
            . ' lbr.renewal_duration, lbr.renewal_date, lbr.status,'
            . ' lbr.member_id as student_id, CONCAT(students.firstname, \' \', students.lastname) as student_name,'
            . ' students.admission_no, classes.class, sections.section,'
            . ' lbr.book_id, books.book_title, books.author, books.barcode,'
            . ' CONCAT(staff.name, \' \', staff.surname) as renewed_by_name,'
            . ' libary_fine.fine_amount, libary_fine.paid_amount, libary_fine.due_amount,'
            . ' libary_fine.payment_status as fine_payment_status,'
            . ' libary_fine.fk_receipt_id as fine_receipt_id, libary_fine.updated_at as fine_payment_date';
    }

    private function activeIssueSelectColumns(): string
    {
        return 'bi.id, bi.fk_branchID, bi.book_id, bi.return_date, bi.renewal_count,'
            . ' bi.member_id as student_id, CONCAT(students.firstname, \' \', students.lastname) as student_name,'
            . ' students.admission_no, classes.class, sections.section,'
            . ' books.book_title, books.author, books.barcode, bi.issue_date,'
            . ' libary_fine.fine_amount, libary_fine.paid_amount, libary_fine.due_amount,'
            . ' libary_fine.payment_status as fine_payment_status';
    }

    private function groupedSelectColumns(string $dimension, string $dateGroupBy): string
    {
        $counts = 'COUNT(*) as total_renewals, COUNT(DISTINCT lbr.member_id) as unique_students,'
            . ' COUNT(DISTINCT lbr.book_id) as unique_books';

        if ($dimension === 'student') {
            return 'lbr.member_id as student_id, CONCAT(students.firstname, \' \', students.lastname) as student_name,'
                . ' students.admission_no, classes.class, sections.section,'
                . ' COUNT(*) as total_renewals, COUNT(DISTINCT lbr.book_id) as unique_books_renewed,'
                . ' MIN(lbr.renewal_date) as first_renewal_date, MAX(lbr.renewal_date) as last_renewal_date';
        }

        if ($dimension === 'book') {
            return 'lbr.book_id, books.book_title, books.author, books.barcode,'
                . ' book_category.name as category,'
                . ' COUNT(*) as total_renewals, COUNT(DISTINCT lbr.member_id) as unique_students';
        }

        if ($dimension === 'class_section') {
            return 'student_session.class_id, classes.class, student_session.section_id, sections.section,'
                . ' COUNT(*) as total_renewals, COUNT(DISTINCT lbr.member_id) as unique_students';
        }

        if ($dimension === 'staff') {
            return 'lbr.renewed_by, CONCAT(staff.name, \' \', staff.surname) as staff_name, ' . $counts;
        }

        return $this->dateBucketExpression($dateGroupBy) . ' as period, ' . $counts;
    }

    private function groupByColumns(string $dimension, string $dateGroupBy): array
    {
        if ($dimension === 'student') {
            return [
                'lbr.member_id', 'students.firstname', 'students.lastname',
                'students.admission_no', 'classes.class', 'sections.section',
            ];
        }

        if ($dimension === 'book') {
            return ['lbr.book_id'];
        }

        if ($dimension === 'class_section') {
            return ['student_session.class_id', 'student_session.section_id'];
        }

        if ($dimension === 'staff') {
            return ['lbr.renewed_by'];
        }

        return [$this->dateBucketExpression($dateGroupBy)];
    }

    private function dateBucketExpression(string $dateGroupBy): string
    {
        if ($dateGroupBy === 'week') {
            return 'YEARWEEK(lbr.renewal_date)';
        }

        if ($dateGroupBy === 'month') {
            return "DATE_FORMAT(lbr.renewal_date, '%Y-%m')";
        }

        if ($dateGroupBy === 'year') {
            return 'YEAR(lbr.renewal_date)';
        }

        return 'DATE(lbr.renewal_date)';
    }
}
