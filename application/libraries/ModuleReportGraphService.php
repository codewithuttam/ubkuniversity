<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Dashboard graphs for the hostel, asset, store (stock issue/return) and
 * certificate modules, in the same {labels, datasets} shape as
 * ReportGraph::IncomeReportgraph (built with the Main_helper graph
 * functions). Monthly = the last 6 calendar months including the current
 * one; weekly = the last 7 days including today. Unlike the older graphs,
 * months/days with no data are returned as 0 so the x-axis has no gaps.
 *
 * A module whose tables are not installed on the tenant returns an empty
 * graph instead of a database error.
 */
final class ModuleReportGraphService
{
    private const MONTHS = 6;
    private const DAYS = 7;

    private CI_Controller $ci;

    /** @var array<string,bool> */
    private array $tableCache = [];

    public function __construct()
    {
        $this->ci = get_instance();
        $this->ci->load->helper('Main_helper');
    }

    // ----------------------------------------------------------------
    // Hostel
    // ----------------------------------------------------------------

    /** Hostel fee collected (hostel_fee_receipts.amount) by payment date. */
    public function hostelFeeCollection(int $branchID, ?int $sessionID, string $period): array
    {
        $series = $this->series('hostel_fee_receipts', 'payment_date', 'SUM(amount)', $branchID, $period, [], 'session_id', $sessionID);
        return $this->single($series, $period, true);
    }

    /** New hostel admissions (allocation_date) vs exits (actual_exit_date), as counts. */
    public function hostelAdmissionVsExit(int $branchID, ?int $sessionID, string $period): array
    {
        $admissions = $this->series('hostel_allocations', 'allocation_date', 'COUNT(*)', $branchID, $period, ["status != 'cancelled'"], 'session_id', $sessionID);
        $exits = $this->series('hostel_allocations', 'actual_exit_date', 'COUNT(*)', $branchID, $period, ["status IN ('vacated','completed')"], 'session_id', $sessionID);
        return $this->versus($admissions, $exits, $period, 'Admission', 'Exit', false);
    }

    // ----------------------------------------------------------------
    // Asset management
    // ----------------------------------------------------------------

    /** Asset purchase value (asset_purchases.total_amount) by purchase date. */
    public function assetPurchase(int $branchID, string $period): array
    {
        $series = $this->series('asset_purchases', 'purchase_date', 'SUM(total_amount)', $branchID, $period);
        return $this->single($series, $period, true);
    }

    /** Asset maintenance cost (asset_maintenance.cost) by start date, cancelled excluded. */
    public function assetMaintenance(int $branchID, string $period): array
    {
        $series = $this->series('asset_maintenance', 'start_date', 'SUM(cost)', $branchID, $period, ["status != 'cancelled'"]);
        return $this->single($series, $period, true);
    }

    // ----------------------------------------------------------------
    // Store (stock issue / return)
    // ----------------------------------------------------------------

    /** Stock issued vs returned, at cost (total_cost), cancelled excluded. */
    public function storeIssueVsReturn(int $branchID, ?int $sessionID, string $period): array
    {
        $issued = $this->series('stock_issue', 'issue_date', 'SUM(total_cost)', $branchID, $period, ["status = 'issued'"], 'academy_session_id', $sessionID);
        $returned = $this->series('stock_return', 'return_date', 'SUM(total_cost)', $branchID, $period, ["status = 'returned'"], 'academy_session_id', $sessionID);
        return $this->versus($issued, $returned, $period, 'Issue', 'Return', true);
    }

    // ----------------------------------------------------------------
    // Certificates
    // ----------------------------------------------------------------

    /**
     * Certificates issued (by issue_date, including ones revoked later)
     * vs revoked (by revoked_at), as counts.
     */
    public function certificateIssuedVsRevoked(int $branchID, ?int $sessionID, string $period): array
    {
        $issued = $this->series('certificate_issued', 'issue_date', 'COUNT(*)', $branchID, $period, [], 'academic_session_id', $sessionID);
        $revoked = $this->series('certificate_issued', 'DATE(revoked_at)', 'COUNT(*)', $branchID, $period, ['revoked_at IS NOT NULL'], 'academic_session_id', $sessionID);
        return $this->versus($issued, $revoked, $period, 'Issued', 'Revoked', false);
    }

    // ----------------------------------------------------------------
    // Shared
    // ----------------------------------------------------------------

    public static function emptyGraph(): array
    {
        return ['labels' => [], 'datasets' => []];
    }

    /**
     * Totals per bucket ('Y-m' for monthly, 'Y-m-d' for weekly) for the
     * whole window, missing buckets filled with 0. Returns null when the
     * table is not installed on this tenant. Table/column names are
     * internal constants, never request input.
     *
     * @return array<string,float>|null
     */
    private function series(
        string $table,
        string $dateExpr,
        string $valueExpr,
        int $branchID,
        string $period,
        array $where = [],
        ?string $sessionColumn = null,
        ?int $sessionID = null
    ): ?array {
        /** @var CI_DB_driver $db */
        $db = $this->ci->db;
        if (!$this->tableExists($table)) {
            return null;
        }

        $buckets = $this->buckets($period);
        $from = $period === 'weekly' ? array_key_first($buckets) : array_key_first($buckets) . '-01';
        $bucketExpr = $period === 'weekly' ? $dateExpr : "DATE_FORMAT({$dateExpr}, '%Y-%m')";

        $sql = "SELECT {$bucketExpr} AS bucket, {$valueExpr} AS total FROM `{$table}`"
            . " WHERE fk_branchID = ? AND {$dateExpr} >= ? AND {$dateExpr} <= ?";
        $binds = [$branchID, $from, date('Y-m-d')];
        if ($sessionColumn !== null && $sessionID !== null && $sessionID > 0) {
            $sql .= " AND `{$sessionColumn}` = ?";
            $binds[] = $sessionID;
        }
        foreach ($where as $condition) {
            $sql .= " AND {$condition}";
        }
        $sql .= ' GROUP BY bucket';

        foreach ($db->query($sql, $binds)->result_array() as $row) {
            if (isset($buckets[$row['bucket']])) {
                $buckets[$row['bucket']] = (float) $row['total'];
            }
        }
        return $buckets;
    }

    /**
     * Checked against the schema the connection is actually on (the
     * tenant), not the configured default database name.
     */
    private function tableExists(string $table): bool
    {
        if (!array_key_exists($table, $this->tableCache)) {
            /** @var CI_DB_driver $db */
            $db = $this->ci->db;
            $this->tableCache[$table] = $db->query(
                'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1',
                [$table]
            )->num_rows() > 0;
        }
        return $this->tableCache[$table];
    }

    /** @return array<string,float> ordered oldest -> newest, all 0 */
    private function buckets(string $period): array
    {
        $buckets = [];
        if ($period === 'weekly') {
            for ($i = self::DAYS - 1; $i >= 0; $i--) {
                $buckets[date('Y-m-d', strtotime("-{$i} day"))] = 0.0;
            }
            return $buckets;
        }
        $firstOfMonth = strtotime(date('Y-m-01'));
        for ($i = self::MONTHS - 1; $i >= 0; $i--) {
            $buckets[date('Y-m', strtotime("-{$i} month", $firstOfMonth))] = 0.0;
        }
        return $buckets;
    }

    private function single(?array $series, string $period, bool $money): array
    {
        if ($series === null) {
            return self::emptyGraph();
        }
        $rows = [];
        foreach ($series as $bucket => $value) {
            $rows[] = $period === 'weekly'
                ? ['date' => $bucket, 'admission_enquiry' => $this->format($value, $money)]
                : ['month' => (int) substr($bucket, 5, 2), 'total_amnount' => $this->format($value, $money)];
        }
        return $period === 'weekly' ? genrateGraphData($rows, '') : genrateGraphDataforfeescollection($rows, '');
    }

    private function versus(?array $first, ?array $second, string $period, string $label1, string $label2, bool $money): array
    {
        if ($first === null || $second === null) {
            return self::emptyGraph();
        }
        $rows = [];
        foreach ($first as $bucket => $value) {
            $row = ['issue_books' => $this->format($value, $money), 'return_books' => $this->format($second[$bucket] ?? 0.0, $money)];
            $rows[] = $period === 'weekly' ? ['date' => $bucket] + $row : ['month' => (int) substr($bucket, 5, 2)] + $row;
        }
        return $period === 'weekly' ? genratevsgraphweelky($rows, $label1, $label2) : genratevsgraph($rows, $label1, $label2);
    }

    /** Same string format as the existing graphs: "2000.00" for money, "3" for counts. */
    private function format(float $value, bool $money): string
    {
        return $money ? number_format($value, 2, '.', '') : (string) (int) round($value);
    }
}
