<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityInventoryModel.php';

/**
 * Tenant-DB access for university fixed assets (module M11; tenant migration
 * 20261209_020): settings, category rules, the GRN asset queue, university
 * asset profiles (1:1 with the existing assets table), moves, depreciation
 * runs and lines, warranty / AMC / insurance contracts and claims,
 * condemnation proposals, auctions, disposals and the append-only event log.
 * Extends the M10 model so GRNs, orders, invoices, stores and M5 tags are read
 * in one place. assets, asset_transfers and asset_disposals are written only
 * the way the existing asset screens write them.
 */
class UniversityAssetModel extends UniversityInventoryModel
{
    private const SETTINGS = 'uni_ast_settings';
    private const RULES = 'uni_ast_category_rules';
    private const QUEUE = 'uni_ast_receipt_queue';
    private const PROFILES = 'uni_ast_profiles';
    private const MOVES = 'uni_ast_movements';
    private const RUNS = 'uni_ast_dep_runs';
    private const DEP_LINES = 'uni_ast_dep_lines';
    private const CONTRACTS = 'uni_ast_contracts';
    private const CONTRACT_ASSETS = 'uni_ast_contract_assets';
    private const CLAIMS = 'uni_ast_claims';
    private const CONDEMNS = 'uni_ast_condemnations';
    private const CONDEMN_ITEMS = 'uni_ast_condemnation_items';
    private const CONDEMN_MEMBERS = 'uni_ast_condemnation_members';
    private const AUCTIONS = 'uni_ast_auctions';
    private const LOTS = 'uni_ast_auction_lots';
    private const LOT_ASSETS = 'uni_ast_auction_lot_assets';
    private const BIDDERS = 'uni_ast_auction_bidders';
    private const BIDS = 'uni_ast_auction_bids';
    private const DISPOSALS = 'uni_ast_disposals';
    private const DISPOSAL_LINES = 'uni_ast_disposal_lines';
    private const EVENTS = 'uni_ast_events';

    public function isAvailable(): bool
    {
        if (!parent::isAvailable()) {
            return false;
        }
        foreach ([self::SETTINGS, self::RULES, self::QUEUE, self::PROFILES, self::MOVES, self::RUNS, self::DEP_LINES, self::CONTRACTS, self::CONTRACT_ASSETS, self::CLAIMS,
            self::CONDEMNS, self::CONDEMN_ITEMS, self::CONDEMN_MEMBERS, self::AUCTIONS, self::LOTS, self::LOT_ASSETS, self::BIDDERS, self::BIDS, self::DISPOSALS,
            self::DISPOSAL_LINES, self::EVENTS, 'assets', 'asset_categories', 'asset_locations', 'asset_transfers', 'asset_disposals'] as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    public function numberTaken(int $branchId, string $key, string $value): bool
    {
        $map = ['ast_condemn' => [self::CONDEMNS, 'condemn_no'], 'ast_auction' => [self::AUCTIONS, 'auction_no'], 'ast_dep_run' => [self::RUNS, 'run_no'], 'ast_disposal' => [self::DISPOSALS, 'disposal_no']];
        if (isset($map[$key])) {
            return $this->db->where('fk_branchID', $branchId)->where($map[$key][1], $value)->count_all_results($map[$key][0]) > 0;
        }

        return parent::numberTaken($branchId, $key, $value);
    }

    // --------------------------------------------------------------- settings

    public function astSettings(int $branchId, bool $lock = false): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::SETTINGS . ' WHERE fk_branchID = ?' . ($lock ? ' FOR UPDATE' : ''), [$branchId])->row_array();

        return $row ?: null;
    }

    /** Makes the settings row when missing (it is also the lock of depreciation runs), then locks it. */
    public function lockAstSettings(int $branchId): array
    {
        $this->db->query('INSERT IGNORE INTO ' . self::SETTINGS . ' (fk_branchID) VALUES (?)', [$branchId]);

        return $this->astSettings($branchId, true);
    }

    public function saveAstSettings(int $branchId, array $row): void
    {
        $this->db->query('INSERT IGNORE INTO ' . self::SETTINGS . ' (fk_branchID) VALUES (?)', [$branchId]);
        $this->db->where('fk_branchID', $branchId)->update(self::SETTINGS, $row);
    }

    // ------------------------------------------------------------ categories

    public function assetCategories(int $branchId): array
    {
        return $this->db->select('c.id, c.name, c.code, c.status, r.threshold, r.method, r.life_years, r.rate_pct, r.residual_pct, r.cost_role, r.accdep_role, r.expense_role, r.updated_at AS rule_updated_at,
                (SELECT COUNT(*) FROM assets a WHERE a.asset_category_id = c.id AND a.status <> \'disposed\') AS asset_count', false)
            ->from('asset_categories c')->join(self::RULES . ' r', 'r.category_id = c.id', 'left')->where('c.fk_branchID', $branchId)->order_by('c.name', 'ASC')->get()->result_array();
    }

    public function assetCategory(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get('asset_categories')->row_array();

        return $row ?: null;
    }

    public function categoryRule(int $categoryId): ?array
    {
        $row = $this->db->where('category_id', $categoryId)->get(self::RULES)->row_array();

        return $row ?: null;
    }

    public function saveCategoryRule(int $categoryId, array $row): void
    {
        if ($this->db->where('category_id', $categoryId)->count_all_results(self::RULES) > 0) {
            $this->db->where('category_id', $categoryId)->update(self::RULES, $row);

            return;
        }
        $this->db->insert(self::RULES, $row + ['category_id' => $categoryId]);
    }

    /** Active categories that hold assets not disposed but have no rule. */
    public function categoriesWithoutRule(int $branchId): array
    {
        return $this->db->query('SELECT DISTINCT c.id, c.name FROM asset_categories c JOIN assets a ON a.asset_category_id = c.id AND a.status <> \'disposed\'
            LEFT JOIN ' . self::RULES . ' r ON r.category_id = c.id WHERE c.fk_branchID = ? AND r.category_id IS NULL ORDER BY c.name', [$branchId])->result_array();
    }

    public function assetType(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get('asset_types')->row_array();

        return $row ?: null;
    }

    public function location(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get('asset_locations')->row_array();

        return $row ?: null;
    }

    // ------------------------------------------------------------------ queue

    public function insertQueue(array $row): int
    {
        $this->db->insert(self::QUEUE, $row);

        return (int) $this->db->insert_id();
    }

    /** Filters: open (1), ids. */
    public function queue(int $branchId, array $filters = []): array
    {
        $this->db->select('q.*, r.grn_no, r.id AS receipt_id, o.po_no, o.id AS order_id, o.vendor_id, v.name AS vendor_name, ol.description, ol.product_id, ol.unit_name, ol.quantity AS ordered_quantity, ol.budget_amount AS order_budget_amount')
            ->from(self::QUEUE . ' q')->join('proc_receipt_lines rl', 'rl.id = q.receipt_line_id')->join('proc_receipts r', 'r.id = rl.receipt_id')
            ->join('proc_order_lines ol', 'ol.id = q.order_line_id')->join('proc_orders o', 'o.id = ol.order_id')->join('vendor v', 'v.id = o.vendor_id', 'left')
            ->where('q.fk_branchID', $branchId);
        if (!empty($filters['open'])) {
            $this->db->where('q.registered < q.quantity', null, false);
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('q.id', $filters['ids']);
        }

        return $this->db->order_by('q.id', 'ASC')->get()->result_array();
    }

    public function lockQueue(int $id): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::QUEUE . ' WHERE id = ? FOR UPDATE', [$id])->row_array();

        return $row ?: null;
    }

    public function addRegistered(int $id, int $count): void
    {
        $this->db->query('UPDATE ' . self::QUEUE . ' SET registered = registered + ? WHERE id = ?', [$count, $id]);
    }

    /** Requisition tags of an order line: the source line with the largest quantity (unit, head, fund). */
    public function orderLineTags(int $orderLineId): ?array
    {
        // The project of the requisition line (M13, proc_requisition_line_projects) is the default project of the asset.
        $project = $this->db->table_exists('proc_requisition_line_projects') ? '(SELECT lp.project_id FROM proc_requisition_line_projects lp WHERE lp.line_id = rl.id)' : 'NULL';
        $row = $this->db->query('SELECT r.org_unit_id, rl.budget_head_id, rl.fund_id, ' . $project . ' AS project_id FROM proc_order_line_sources s JOIN proc_requisition_lines rl ON rl.id = s.requisition_line_id
            JOIN proc_requisitions r ON r.id = rl.requisition_id WHERE s.order_line_id = ? ORDER BY s.quantity DESC, s.id ASC LIMIT 1', [$orderLineId])->row_array();

        return $row ?: null;
    }

    /** Lines of approved invoices for an order line, oldest first. */
    public function approvedInvoiceLines(int $orderLineId): array
    {
        return $this->db->query('SELECT il.id, il.quantity, il.budget_amount, i.id AS invoice_id FROM proc_invoice_lines il JOIN proc_invoices i ON i.id = il.invoice_id
            WHERE il.order_line_id = ? AND i.status = \'approved\' ORDER BY il.id ASC', [$orderLineId])->result_array();
    }

    // ----------------------------------------------------------------- assets

    public function nextAssetCode(int $branchId): string
    {
        $max = $this->db->query("SELECT MAX(CAST(SUBSTRING(asset_code, 5) AS UNSIGNED)) AS n FROM assets WHERE fk_branchID = ? AND asset_code LIKE 'AST-%'", [$branchId])->row_array();

        return 'AST-' . str_pad((string) (((int) ($max['n'] ?? 0)) + 1), 6, '0', STR_PAD_LEFT);
    }

    public function insertAsset(array $row): int
    {
        $this->db->insert('assets', $row);

        return (int) $this->db->insert_id();
    }

    public function updateAssetRow(int $id, array $row): void
    {
        $this->db->where('id', $id)->update('assets', $row);
    }

    public function assetSerialTaken(int $branchId, string $serial, int $exceptId = 0): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('serial_number', $serial)->where('id <>', $exceptId)->count_all_results('assets') > 0;
    }

    private function assetSelect(): void
    {
        $this->db->select('a.id, a.fk_branchID, a.asset_code, a.asset_name, a.asset_category_id, c.name AS category_name, a.asset_type_id, a.serial_number, a.model_number, a.manufacturer,
                a.purchase_date, a.purchase_price, a.current_value, a.status AS asset_status, a.condition_status, a.location_id, l.name AS location_name, a.current_staff_id, a.department_id,
                a.vendor_id, a.invoice_number, a.warranty_start_date, a.warranty_end_date,
                p.source, p.status, p.acquired_on, p.put_to_use_date, p.cost, p.cost_fixed, p.low_value, p.method, p.life_years, p.rate_pct, p.residual_value, p.opening_depreciation,
                p.accumulated_depreciation, p.depreciated_to, p.org_unit_id, u.name AS org_unit_name, u.code AS org_unit_code, p.cost_centre_id, p.fund_id, f.code AS fund_code,
                p.budget_head_id, h.code AS budget_head_code, p.project_id, p.custodian_staff_id, p.receipt_line_id, p.order_line_id, p.donor_name, p.donation_posting_id, p.dead_stock_page,
                p.created_by AS profile_created_by, p.created_at AS profile_created_at', false)
            ->from('assets a')->join(self::PROFILES . ' p', 'p.asset_id = a.id', 'left')->join('asset_categories c', 'c.id = a.asset_category_id', 'left')
            ->join('asset_locations l', 'l.id = a.location_id', 'left')->join('uni_org_units u', 'u.id = p.org_unit_id', 'left')
            ->join('uni_fin_funds f', 'f.id = p.fund_id', 'left')->join('uni_fin_budget_heads h', 'h.id = p.budget_head_id', 'left');
    }

    /** Filters: status (M11), org_unit_ids, category_id, location_id, fund_id, project_id, custodian_staff_id, profiled (0/1), q, ids, order_line_id, receipt_line_id. */
    public function assets(int $branchId, array $filters = []): array
    {
        $this->assetSelect();
        $this->db->where('a.fk_branchID', $branchId);
        if (isset($filters['profiled'])) {
            $this->db->where($filters['profiled'] ? 'p.asset_id IS NOT NULL' : 'p.asset_id IS NULL', null, false);
        }
        foreach (['status' => 'p.status', 'category_id' => 'a.asset_category_id', 'location_id' => 'a.location_id', 'fund_id' => 'p.fund_id', 'project_id' => 'p.project_id',
            'custodian_staff_id' => 'p.custodian_staff_id', 'order_line_id' => 'p.order_line_id', 'receipt_line_id' => 'p.receipt_line_id', 'asset_status' => 'a.status'] as $key => $column) {
            if (isset($filters[$key])) {
                is_array($filters[$key]) ? $this->db->where_in($column, $filters[$key]) : $this->db->where($column, $filters[$key]);
            }
        }
        if (isset($filters['org_unit_ids'])) {
            if ($filters['org_unit_ids'] === []) {
                return [];
            }
            $this->db->where_in('p.org_unit_id', $filters['org_unit_ids']);
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('a.id', $filters['ids']);
        }
        if (!empty($filters['q'])) {
            $this->db->group_start()->like('a.asset_code', $filters['q'])->or_like('a.asset_name', $filters['q'])->or_like('a.serial_number', $filters['q'])->group_end();
        }

        return $this->db->order_by('a.id', 'ASC')->get()->result_array();
    }

    public function asset(int $branchId, int $id): ?array
    {
        $rows = $id > 0 ? $this->assets($branchId, ['ids' => [$id]]) : [];

        return $rows[0] ?? null;
    }

    /** Locks the profiles (and their assets) in id order; returns asset id => asset row. */
    public function lockAssets(int $branchId, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        sort($ids);
        $this->db->query('SELECT asset_id FROM ' . self::PROFILES . ' WHERE asset_id IN (' . implode(',', $ids) . ') ORDER BY asset_id FOR UPDATE');
        $this->db->query('SELECT id FROM assets WHERE id IN (' . implode(',', $ids) . ') ORDER BY id FOR UPDATE');

        return array_column($this->assets($branchId, ['ids' => $ids]), null, 'id');
    }

    public function insertProfile(array $row): void
    {
        $this->db->insert(self::PROFILES, $row);
    }

    public function updateProfile(int $assetId, array $row): void
    {
        $this->db->where('asset_id', $assetId)->update(self::PROFILES, $row);
    }

    /** Profiles of an order line in registration order (asset id). */
    public function profilesOfOrderLine(int $orderLineId): array
    {
        return $this->db->select('asset_id, cost, cost_fixed, status, depreciated_to, accumulated_depreciation, opening_depreciation, low_value, method')
            ->where('order_line_id', $orderLineId)->order_by('asset_id', 'ASC')->get(self::PROFILES)->result_array();
    }

    public function orderLinesAwaitingInvoice(int $branchId): array
    {
        return array_map('intval', array_column($this->db->query('SELECT DISTINCT order_line_id FROM ' . self::PROFILES . ' WHERE fk_branchID = ? AND cost_fixed = 0 AND order_line_id IS NOT NULL', [$branchId])->result_array(), 'order_line_id'));
    }

    public function countUnprofiled(int $branchId): int
    {
        return (int) $this->db->query('SELECT COUNT(*) AS n FROM assets a LEFT JOIN ' . self::PROFILES . ' p ON p.asset_id = a.id WHERE a.fk_branchID = ? AND p.asset_id IS NULL AND a.status <> \'disposed\'', [$branchId])->row_array()['n'];
    }

    public function insertTransfer(array $row): int
    {
        $this->db->insert('asset_transfers', $row);

        return (int) $this->db->insert_id();
    }

    public function insertOldDisposal(array $row): int
    {
        $this->db->insert('asset_disposals', $row);

        return (int) $this->db->insert_id();
    }

    public function oldDisposalOf(int $branchId, int $assetId): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('asset_id', $assetId)->get('asset_disposals')->row_array();

        return $row ?: null;
    }

    // ------------------------------------------------------------------ events

    public function addEvent(int $branchId, int $assetId, string $event, string $date, array $details, int $actorId): void
    {
        $this->db->insert(self::EVENTS, ['fk_branchID' => $branchId, 'asset_id' => $assetId, 'event' => $event, 'event_date' => $date,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'actor_id' => $actorId]);
    }

    public function assetEvents(int $assetId): array
    {
        return $this->db->where('asset_id', $assetId)->order_by('id', 'ASC')->get(self::EVENTS)->result_array();
    }

    // --------------------------------------------------------------- movements

    public function insertMove(array $row): int
    {
        $this->db->insert(self::MOVES, $row);

        return (int) $this->db->insert_id();
    }

    public function updateMove(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::MOVES, $row);
    }

    /** Filters: asset_id, status, org_unit_ids (from or to). */
    public function moves(int $branchId, array $filters = []): array
    {
        $this->db->select('m.*, a.asset_code, a.asset_name, fu.code AS from_unit_code, tu.code AS to_unit_code')->from(self::MOVES . ' m')->join('assets a', 'a.id = m.asset_id')
            ->join('uni_org_units fu', 'fu.id = m.from_org_unit_id')->join('uni_org_units tu', 'tu.id = m.to_org_unit_id')->where('m.fk_branchID', $branchId);
        foreach (['asset_id', 'status'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('m.' . $key, $filters[$key]);
            }
        }
        if (isset($filters['org_unit_ids'])) {
            if ($filters['org_unit_ids'] === []) {
                return [];
            }
            $this->db->group_start()->where_in('m.from_org_unit_id', $filters['org_unit_ids'])->or_where_in('m.to_org_unit_id', $filters['org_unit_ids'])->group_end();
        }

        return $this->db->order_by('m.id', 'DESC')->get()->result_array();
    }

    public function move(int $branchId, int $id, bool $lock = false): ?array
    {
        if ($lock) {
            $this->db->query('SELECT id FROM ' . self::MOVES . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::MOVES)->row_array();

        return $row ?: null;
    }

    /** Accepted moves of an asset dated after $after, oldest first. */
    public function acceptedMovesAfter(int $assetId, string $after): array
    {
        return $this->db->where('asset_id', $assetId)->where('status', 'accepted')->where('move_date >', $after)->order_by('move_date', 'ASC')->order_by('id', 'ASC')->get(self::MOVES)->result_array();
    }

    public function lastAcceptedMoveDate(int $assetId): ?string
    {
        $row = $this->db->select_max('move_date', 'd')->where('asset_id', $assetId)->where('status', 'accepted')->get(self::MOVES)->row_array();

        return $row['d'] ?? null;
    }

    public function pendingMoveOf(int $assetId): ?array
    {
        $row = $this->db->where('asset_id', $assetId)->where('status', 'pending')->get(self::MOVES)->row_array();

        return $row ?: null;
    }

    // ------------------------------------------------------------ depreciation

    public function insertRun(array $row): int
    {
        $this->db->insert(self::RUNS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateRun(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::RUNS, $row);
    }

    public function runs(int $branchId, array $filters = []): array
    {
        $this->db->select('r.*, y.code AS year_code')->from(self::RUNS . ' r')->join('uni_fin_years y', 'y.id = r.year_id')->where('r.fk_branchID', $branchId);
        if (isset($filters['status'])) {
            $this->db->where('r.status', $filters['status']);
        }

        return $this->db->order_by('r.up_to', 'DESC')->order_by('r.id', 'DESC')->get()->result_array();
    }

    public function run(int $branchId, int $id, bool $lock = false): ?array
    {
        if ($lock) {
            $this->db->query('SELECT id FROM ' . self::RUNS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        foreach ($this->runs($branchId) as $r) {
            if ((int) $r['id'] === $id) {
                return $r;
            }
        }

        return null;
    }

    public function latestRun(int $branchId, array $statuses): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where_in('status', $statuses)->order_by('up_to', 'DESC')->order_by('id', 'DESC')->limit(1)->get(self::RUNS)->row_array();

        return $row ?: null;
    }

    public function insertDepLines(array $rows): void
    {
        foreach (array_chunk($rows, 200) as $chunk) {
            $this->db->insert_batch(self::DEP_LINES, $chunk);
        }
    }

    public function deleteRunLines(int $runId): void
    {
        $this->db->where('run_id', $runId)->delete(self::DEP_LINES);
    }

    public function depLines(array $filters): array
    {
        $this->db->select('d.*, a.asset_code, a.asset_name, a.asset_category_id, u.code AS org_unit_code')->from(self::DEP_LINES . ' d')->join('assets a', 'a.id = d.asset_id')
            ->join('uni_org_units u', 'u.id = d.org_unit_id');
        foreach (['run_id', 'disposal_id', 'asset_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('d.' . $key, $filters[$key]);
            }
        }

        return $this->db->order_by('d.asset_id', 'ASC')->order_by('d.from_date', 'ASC')->get()->result_array();
    }

    /** Posted M11 depreciation of an asset (posted runs and disposals) with to_date before $before. */
    public function postedDepreciationBefore(int $assetId, string $before): int
    {
        $row = $this->db->query('SELECT COALESCE(SUM(d.amount), 0) AS s FROM ' . self::DEP_LINES . ' d LEFT JOIN ' . self::RUNS . ' r ON r.id = d.run_id
            WHERE d.asset_id = ? AND d.to_date < ? AND (d.disposal_id IS NOT NULL OR r.status = \'posted\')', [$assetId, $before])->row_array();

        return (int) round(((float) $row['s']) * 100);
    }

    /** Asset id => posted M11 depreciation in paise (posted runs and disposals). */
    public function postedDepreciationByAsset(int $branchId): array
    {
        $out = [];
        foreach ($this->db->query('SELECT d.asset_id, SUM(d.amount) AS s FROM ' . self::DEP_LINES . ' d JOIN ' . self::PROFILES . ' p ON p.asset_id = d.asset_id LEFT JOIN ' . self::RUNS . ' r ON r.id = d.run_id
            WHERE p.fk_branchID = ? AND (d.disposal_id IS NOT NULL OR r.status = \'posted\') GROUP BY d.asset_id', [$branchId])->result_array() as $r) {
            $out[(int) $r['asset_id']] = (int) round(((float) $r['s']) * 100);
        }

        return $out;
    }

    /** Profiles a run may charge: in use or condemned, cost fixed, put to use by $upTo. */
    public function depreciable(int $branchId, string $upTo): array
    {
        return $this->db->select('p.*, a.asset_category_id, a.asset_code')->from(self::PROFILES . ' p')->join('assets a', 'a.id = p.asset_id')
            ->where('p.fk_branchID', $branchId)->where_in('p.status', ['in_use', 'condemned'])->where('p.cost_fixed', 1)->where('p.put_to_use_date <=', $upTo)
            ->group_start()->where('p.depreciated_to IS NULL', null, false)->or_where('p.depreciated_to <', $upTo)->group_end()
            ->order_by('p.asset_id', 'ASC')->get()->result_array();
    }

    public function awaitingInvoiceCount(int $branchId, string $upTo): int
    {
        return $this->db->where('fk_branchID', $branchId)->where('status', 'awaiting_invoice')->where('put_to_use_date <=', $upTo)->count_all_results(self::PROFILES);
    }

    // --------------------------------------------------------------- contracts

    public function insertContract(array $row): int
    {
        $this->db->insert(self::CONTRACTS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateContract(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::CONTRACTS, $row);
    }

    /** Filters: contract_kind, status, asset_id, ending_by, vendor_id. */
    public function contracts(int $branchId, array $filters = []): array
    {
        $this->db->select('c.*, (SELECT COUNT(*) FROM ' . self::CONTRACT_ASSETS . ' x WHERE x.contract_id = c.id) AS asset_count', false)->from(self::CONTRACTS . ' c')->where('c.fk_branchID', $branchId);
        foreach (['contract_kind', 'status', 'vendor_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('c.' . $key, $filters[$key]);
            }
        }
        if (isset($filters['asset_id'])) {
            $this->db->where('c.id IN (SELECT contract_id FROM ' . self::CONTRACT_ASSETS . ' WHERE asset_id = ' . (int) $filters['asset_id'] . ')', null, false);
        }
        if (isset($filters['ending_from'])) {
            $this->db->where('c.end_date >=', $filters['ending_from']);
        }
        if (isset($filters['ending_by'])) {
            $this->db->where('c.end_date <=', $filters['ending_by']);
        }

        return $this->db->order_by('c.end_date', 'ASC')->order_by('c.id', 'ASC')->get()->result_array();
    }

    public function contract(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::CONTRACTS)->row_array();

        return $row ?: null;
    }

    public function contractAssetIds(int $contractId): array
    {
        return array_map('intval', array_column($this->db->select('asset_id')->where('contract_id', $contractId)->order_by('asset_id')->get(self::CONTRACT_ASSETS)->result_array(), 'asset_id'));
    }

    public function replaceContractAssets(int $contractId, array $assetIds): void
    {
        $this->db->where('contract_id', $contractId)->delete(self::CONTRACT_ASSETS);
        if ($assetIds !== []) {
            $this->db->insert_batch(self::CONTRACT_ASSETS, array_map(static fn ($a) => ['contract_id' => $contractId, 'asset_id' => $a], $assetIds));
        }
    }

    /** Asset ids (not disposed) with no active contract of $kind covering $date. */
    public function uncoveredAssets(int $branchId, string $kind, string $date): array
    {
        return $this->db->query('SELECT p.asset_id FROM ' . self::PROFILES . ' p WHERE p.fk_branchID = ? AND p.status <> \'disposed\' AND NOT EXISTS (SELECT 1 FROM ' . self::CONTRACT_ASSETS . ' x
            JOIN ' . self::CONTRACTS . ' c ON c.id = x.contract_id WHERE x.asset_id = p.asset_id AND c.contract_kind = ? AND c.status = \'active\' AND c.start_date <= ? AND c.end_date >= ?) ORDER BY p.asset_id',
            [$branchId, $kind, $date, $date])->result_array();
    }

    public function insertClaim(array $row): int
    {
        $this->db->insert(self::CLAIMS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateClaim(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::CLAIMS, $row);
    }

    public function claims(int $branchId, array $filters = []): array
    {
        $this->db->select('cl.*, a.asset_code, c.reference_no, c.party_name')->from(self::CLAIMS . ' cl')->join('assets a', 'a.id = cl.asset_id')->join(self::CONTRACTS . ' c', 'c.id = cl.contract_id')
            ->where('cl.fk_branchID', $branchId);
        foreach (['contract_id', 'asset_id', 'status'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('cl.' . $key, $filters[$key]);
            }
        }

        return $this->db->order_by('cl.id', 'ASC')->get()->result_array();
    }

    public function claim(int $branchId, int $id): ?array
    {
        $rows = array_values(array_filter($this->claims($branchId), static fn ($c) => (int) $c['id'] === $id));

        return $rows[0] ?? null;
    }

    // ------------------------------------------------------------ condemnation

    public function insertCondemnation(array $row): int
    {
        $this->db->insert(self::CONDEMNS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateCondemnation(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::CONDEMNS, $row);
    }

    public function condemnations(int $branchId, array $filters = []): array
    {
        $this->db->select('c.*, u.code AS org_unit_code, u.name AS org_unit_name')->from(self::CONDEMNS . ' c')->join('uni_org_units u', 'u.id = c.org_unit_id')->where('c.fk_branchID', $branchId);
        if (isset($filters['status'])) {
            $this->db->where('c.status', $filters['status']);
        }
        if (isset($filters['org_unit_ids'])) {
            if ($filters['org_unit_ids'] === []) {
                return [];
            }
            $this->db->where_in('c.org_unit_id', $filters['org_unit_ids']);
        }

        return $this->db->order_by('c.id', 'DESC')->get()->result_array();
    }

    public function condemnation(int $branchId, int $id, bool $lock = false): ?array
    {
        if ($lock) {
            $this->db->query('SELECT id FROM ' . self::CONDEMNS . ' WHERE id = ? FOR UPDATE', [$id]);
        }
        $row = $this->db->select('c.*, u.code AS org_unit_code, u.name AS org_unit_name')->from(self::CONDEMNS . ' c')->join('uni_org_units u', 'u.id = c.org_unit_id')
            ->where('c.fk_branchID', $branchId)->where('c.id', $id)->get()->row_array();

        return $row ?: null;
    }

    public function condemnationItems(int $condemnationId): array
    {
        return $this->db->select('i.*, a.asset_code, a.asset_name, p.cost, p.accumulated_depreciation, p.status AS asset_m11_status, p.org_unit_id')->from(self::CONDEMN_ITEMS . ' i')
            ->join('assets a', 'a.id = i.asset_id')->join(self::PROFILES . ' p', 'p.asset_id = i.asset_id', 'left')->where('i.condemnation_id', $condemnationId)->order_by('i.id')->get()->result_array();
    }

    public function replaceCondemnationItems(int $condemnationId, array $rows): void
    {
        $this->db->where('condemnation_id', $condemnationId)->delete(self::CONDEMN_ITEMS);
        if ($rows !== []) {
            $this->db->insert_batch(self::CONDEMN_ITEMS, array_map(static fn ($r) => $r + ['condemnation_id' => $condemnationId], $rows));
        }
    }

    public function updateCondemnationItem(int $condemnationId, int $assetId, array $row): void
    {
        $this->db->where('condemnation_id', $condemnationId)->where('asset_id', $assetId)->update(self::CONDEMN_ITEMS, $row);
    }

    public function condemnationMembers(int $condemnationId): array
    {
        return $this->db->select("m.staff_id, m.signed_at, TRIM(CONCAT(s.name, ' ', IFNULL(s.surname, ''))) AS name", false)->from(self::CONDEMN_MEMBERS . ' m')
            ->join('staff s', 's.id = m.staff_id')->where('m.condemnation_id', $condemnationId)->order_by('m.staff_id')->get()->result_array();
    }

    public function replaceCondemnationMembers(int $condemnationId, array $staffIds): void
    {
        $this->db->where('condemnation_id', $condemnationId)->delete(self::CONDEMN_MEMBERS);
        if ($staffIds !== []) {
            $this->db->insert_batch(self::CONDEMN_MEMBERS, array_map(static fn ($s) => ['condemnation_id' => $condemnationId, 'staff_id' => $s], $staffIds));
        }
    }

    public function signCondemnation(int $condemnationId, ?int $staffId, ?string $at): void
    {
        $this->db->where('condemnation_id', $condemnationId);
        if ($staffId !== null) {
            $this->db->where('staff_id', $staffId);
        }
        $this->db->update(self::CONDEMN_MEMBERS, ['signed_at' => $at]);
    }

    /** Asset ids on live proposals (draft, pending, returned) other than $exceptId. */
    public function assetsOnLiveCondemnations(int $branchId, array $assetIds, int $exceptId = 0): array
    {
        if ($assetIds === []) {
            return [];
        }

        return array_map('intval', array_column($this->db->select('i.asset_id')->from(self::CONDEMN_ITEMS . ' i')->join(self::CONDEMNS . ' c', 'c.id = i.condemnation_id')
            ->where('c.fk_branchID', $branchId)->where_in('c.status', ['draft', 'pending', 'returned'])->where('c.id <>', $exceptId)->where_in('i.asset_id', $assetIds)->get()->result_array(), 'asset_id'));
    }

    // ----------------------------------------------------------------- auctions

    public function insertAuction(array $row): int
    {
        $this->db->insert(self::AUCTIONS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateAuction(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::AUCTIONS, $row);
    }

    public function auctions(int $branchId, array $filters = []): array
    {
        $this->db->where('fk_branchID', $branchId);
        if (isset($filters['status'])) {
            $this->db->where('status', $filters['status']);
        }

        return $this->db->order_by('id', 'DESC')->get(self::AUCTIONS)->result_array();
    }

    public function auction(int $branchId, int $id, bool $lock = false): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::AUCTIONS . ' WHERE fk_branchID = ? AND id = ?' . ($lock ? ' FOR UPDATE' : ''), [$branchId, $id])->row_array();

        return $row ?: null;
    }

    public function lots(int $auctionId): array
    {
        return $this->db->where('auction_id', $auctionId)->order_by('lot_no')->get(self::LOTS)->result_array();
    }

    public function lot(int $id, bool $lock = false): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::LOTS . ' WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id])->row_array();

        return $row ?: null;
    }

    public function updateLot(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::LOTS, $row);
    }

    public function lotAssetIds(int $lotId): array
    {
        return array_map('intval', array_column($this->db->select('asset_id')->where('lot_id', $lotId)->order_by('asset_id')->get(self::LOT_ASSETS)->result_array(), 'asset_id'));
    }

    /** Replaces lots (with their assets); bids go with the old lots. */
    public function replaceLots(int $auctionId, array $lots): void
    {
        $this->db->where('auction_id', $auctionId)->delete(self::LOTS);
        foreach ($lots as $l) {
            $this->db->insert(self::LOTS, ['auction_id' => $auctionId, 'lot_no' => $l['lot_no'], 'description' => $l['description'], 'reserve_price' => $l['reserve_price']]);
            $lotId = (int) $this->db->insert_id();
            $this->db->insert_batch(self::LOT_ASSETS, array_map(static fn ($a) => ['lot_id' => $lotId, 'asset_id' => $a], $l['assets']));
        }
    }

    /** Asset ids in lots of live auctions (not rejected / cancelled; lots not unsold) other than $exceptAuctionId. */
    public function assetsInLiveLots(int $branchId, array $assetIds, int $exceptAuctionId = 0): array
    {
        if ($assetIds === []) {
            return [];
        }

        return array_map('intval', array_column($this->db->select('la.asset_id')->from(self::LOT_ASSETS . ' la')->join(self::LOTS . ' l', 'l.id = la.lot_id')->join(self::AUCTIONS . ' au', 'au.id = l.auction_id')
            ->where('au.fk_branchID', $branchId)->where_not_in('au.status', ['rejected', 'cancelled'])->where('l.status <>', 'unsold')->where('au.id <>', $exceptAuctionId)
            ->where_in('la.asset_id', $assetIds)->get()->result_array(), 'asset_id'));
    }

    public function bidders(int $auctionId): array
    {
        return $this->db->where('auction_id', $auctionId)->order_by('id')->get(self::BIDDERS)->result_array();
    }

    public function replaceBidders(int $auctionId, array $rows): void
    {
        $this->db->where('auction_id', $auctionId)->delete(self::BIDDERS);
        if ($rows !== []) {
            $this->db->insert_batch(self::BIDDERS, array_map(static fn ($r) => $r + ['auction_id' => $auctionId], $rows));
        }
    }

    public function bids(int $auctionId): array
    {
        return $this->db->select('b.*, l.lot_no, bd.bidder_name, bd.vendor_id')->from(self::BIDS . ' b')->join(self::LOTS . ' l', 'l.id = b.lot_id')->join(self::BIDDERS . ' bd', 'bd.id = b.bidder_id')
            ->where('l.auction_id', $auctionId)->order_by('l.lot_no')->order_by('b.amount', 'DESC')->order_by('b.id')->get()->result_array();
    }

    public function replaceBids(int $auctionId, array $rows): void
    {
        $lotIds = array_map('intval', array_column($this->lots($auctionId), 'id'));
        if ($lotIds !== []) {
            $this->db->where_in('lot_id', $lotIds)->delete(self::BIDS);
        }
        if ($rows !== []) {
            $this->db->insert_batch(self::BIDS, $rows);
        }
    }

    public function setAward(int $lotId, ?int $bidId): void
    {
        $this->db->where('lot_id', $lotId)->update(self::BIDS, ['is_awarded' => 0]);
        if ($bidId !== null) {
            $this->db->where('id', $bidId)->update(self::BIDS, ['is_awarded' => 1]);
        }
    }

    public function awardedBid(int $lotId): ?array
    {
        $row = $this->db->select('b.*, bd.bidder_name, bd.vendor_id')->from(self::BIDS . ' b')->join(self::BIDDERS . ' bd', 'bd.id = b.bidder_id')
            ->where('b.lot_id', $lotId)->where('b.is_awarded', 1)->get()->row_array();

        return $row ?: null;
    }

    // ---------------------------------------------------------------- disposals

    public function insertDisposal(array $row): int
    {
        $this->db->insert(self::DISPOSALS, $row);

        return (int) $this->db->insert_id();
    }

    public function updateDisposal(int $id, array $row): void
    {
        $this->db->where('id', $id)->update(self::DISPOSALS, $row);
    }

    public function insertDisposalLine(array $row): int
    {
        $this->db->insert(self::DISPOSAL_LINES, $row);

        return (int) $this->db->insert_id();
    }

    public function disposals(int $branchId, array $filters = []): array
    {
        $this->db->select('d.*, (SELECT COUNT(*) FROM ' . self::DISPOSAL_LINES . ' x WHERE x.disposal_id = d.id) AS asset_count', false)->from(self::DISPOSALS . ' d')->where('d.fk_branchID', $branchId);
        foreach (['disposal_kind'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('d.' . $key, $filters[$key]);
            }
        }
        if (isset($filters['from'])) {
            $this->db->where('d.disposal_date >=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $this->db->where('d.disposal_date <=', $filters['to']);
        }

        return $this->db->order_by('d.disposal_date', 'DESC')->order_by('d.id', 'DESC')->get()->result_array();
    }

    public function disposal(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::DISPOSALS)->row_array();

        return $row ?: null;
    }

    public function disposalLines(int $disposalId): array
    {
        return $this->db->select('l.*, a.asset_code, a.asset_name')->from(self::DISPOSAL_LINES . ' l')->join('assets a', 'a.id = l.asset_id')->where('l.disposal_id', $disposalId)->order_by('l.asset_id')->get()->result_array();
    }

    /** Disposal lines with their disposal date for the schedule report. */
    public function disposalLinesBetween(int $branchId, string $from, string $to): array
    {
        return $this->db->select('l.*, d.disposal_date, a.asset_category_id')->from(self::DISPOSAL_LINES . ' l')->join(self::DISPOSALS . ' d', 'd.id = l.disposal_id')->join('assets a', 'a.id = l.asset_id')
            ->where('d.fk_branchID', $branchId)->where('d.disposal_date >=', $from)->where('d.disposal_date <=', $to)->get()->result_array();
    }

    /** Posted depreciation lines (runs posted, disposals) with to_date in [from, to]. */
    public function postedDepLinesBetween(int $branchId, string $from, string $to): array
    {
        return $this->db->query('SELECT d.asset_id, d.amount, d.to_date, a.asset_category_id FROM ' . self::DEP_LINES . ' d JOIN assets a ON a.id = d.asset_id LEFT JOIN ' . self::RUNS . ' r ON r.id = d.run_id
            WHERE a.fk_branchID = ? AND d.to_date >= ? AND d.to_date <= ? AND (d.disposal_id IS NOT NULL OR r.status = \'posted\')', [$branchId, $from, $to])->result_array();
    }

    public function disposalDateOf(int $assetId): ?string
    {
        $row = $this->db->query('SELECT d.disposal_date FROM ' . self::DISPOSAL_LINES . ' l JOIN ' . self::DISPOSALS . ' d ON d.id = l.disposal_id WHERE l.asset_id = ?', [$assetId])->row_array();

        return $row['disposal_date'] ?? null;
    }

    /** Every profile with its category (schedule, consistency). */
    public function allProfiles(int $branchId): array
    {
        return $this->db->select('p.*, a.asset_code, a.asset_name, a.asset_category_id, c.name AS category_name, a.current_value, a.status AS asset_status')->from(self::PROFILES . ' p')
            ->join('assets a', 'a.id = p.asset_id')->join('asset_categories c', 'c.id = a.asset_category_id', 'left')->where('p.fk_branchID', $branchId)->order_by('p.asset_id')->get()->result_array();
    }

    /** Asset id => [condemn_no, decided_at] of approved condemnations, and asset id => [disposal_no, disposal_date]. */
    public function deadStockRefs(int $branchId): array
    {
        $condemned = [];
        foreach ($this->db->query('SELECT i.asset_id, c.condemn_no, c.decided_at FROM ' . self::CONDEMN_ITEMS . ' i JOIN ' . self::CONDEMNS . ' c ON c.id = i.condemnation_id
            WHERE c.fk_branchID = ? AND c.status = ? AND i.recommendation = ? ORDER BY c.id', [$branchId, 'approved', 'condemn'])->result_array() as $r) {
            $condemned[(int) $r['asset_id']] = $r;
        }
        $disposed = [];
        foreach ($this->db->query('SELECT l.asset_id, d.disposal_no, d.disposal_date, d.disposal_kind FROM ' . self::DISPOSAL_LINES . ' l JOIN ' . self::DISPOSALS . ' d ON d.id = l.disposal_id
            WHERE d.fk_branchID = ?', [$branchId])->result_array() as $r) {
            $disposed[(int) $r['asset_id']] = $r;
        }

        return [$condemned, $disposed];
    }

    /** Posted runs whose total differs from their lines, and disposals whose proceeds differ from their lines. */
    public function documentMismatches(int $branchId): array
    {
        $runs = $this->db->query('SELECT r.id, r.run_no AS ref, r.total, COALESCE((SELECT SUM(d.amount) FROM ' . self::DEP_LINES . ' d WHERE d.run_id = r.id), 0) AS line_total
            FROM ' . self::RUNS . ' r WHERE r.fk_branchID = ? AND r.status IN (?, ?) HAVING r.total <> line_total', [$branchId, 'draft', 'posted'])->result_array();
        $disposals = $this->db->query('SELECT d.id, d.disposal_no AS ref, d.proceeds AS total, COALESCE((SELECT SUM(l.proceeds) FROM ' . self::DISPOSAL_LINES . ' l WHERE l.disposal_id = d.id), 0) AS line_total
            FROM ' . self::DISPOSALS . ' d WHERE d.fk_branchID = ? HAVING total <> line_total', [$branchId])->result_array();

        return ['runs' => $runs, 'disposals' => $disposals];
    }

    /** Last to_date of posted depreciation (posted runs and disposals) per asset. */
    public function lastDepreciatedTo(int $branchId): array
    {
        $out = [];
        foreach ($this->db->query('SELECT d.asset_id, MAX(d.to_date) AS t FROM ' . self::DEP_LINES . ' d JOIN ' . self::PROFILES . ' p ON p.asset_id = d.asset_id LEFT JOIN ' . self::RUNS . ' r ON r.id = d.run_id
            WHERE p.fk_branchID = ? AND (d.disposal_id IS NOT NULL OR r.status = ?) GROUP BY d.asset_id', [$branchId, 'posted'])->result_array() as $r) {
            $out[(int) $r['asset_id']] = $r['t'];
        }

        return $out;
    }

    /** Queue rows whose registered count differs from the assets registered against them. */
    public function queueMismatches(int $branchId): array
    {
        return $this->db->query('SELECT q.id, q.registered, (SELECT COUNT(*) FROM ' . self::PROFILES . ' p WHERE p.receipt_line_id = q.receipt_line_id) AS assets
            FROM ' . self::QUEUE . ' q WHERE q.fk_branchID = ? HAVING q.registered <> assets', [$branchId])->result_array();
    }

    /** Usage of a unit / vendor / staff row by M11 (guards). */
    public function m11Usage(string $kind, int $id): int
    {
        $queries = [
            'org_unit' => ['SELECT COUNT(*) AS n FROM ' . self::PROFILES . ' WHERE org_unit_id = ?', 'SELECT COUNT(*) AS n FROM ' . self::MOVES . ' WHERE from_org_unit_id = ? OR to_org_unit_id = ?',
                'SELECT COUNT(*) AS n FROM ' . self::CONDEMNS . ' WHERE org_unit_id = ?'],
        ];
        $n = 0;
        foreach ($queries[$kind] ?? [] as $sql) {
            $n += (int) $this->db->query($sql, array_fill(0, substr_count($sql, '?'), $id))->row_array()['n'];
        }

        return $n;
    }
}
