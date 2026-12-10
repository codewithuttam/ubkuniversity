<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Tenant-DB access for university vendor management (module M7; tenant
 * migration 20261209_012). The existing `vendor` row stays the identity of
 * every vendor (school screens, products, expenses and asset purchases point
 * at it); the uni_vendor_* tables hold the university data. Every query is
 * limited to the caller's branch; child rows are reached through a vendor
 * that was.
 */
class UniversityVendorModel extends CI_Model
{
    private const VENDOR = 'vendor';
    private const PROFILES = 'uni_vendor_profiles';
    private const CONTACTS = 'uni_vendor_contacts';
    private const ADDRESSES = 'uni_vendor_addresses';
    private const BANKS = 'uni_vendor_bank_accounts';
    private const DOCUMENTS = 'uni_vendor_documents';
    private const VERIFICATIONS = 'uni_vendor_verifications';
    private const BLACKLIST = 'uni_vendor_blacklist';
    private const RATINGS = 'uni_vendor_ratings';
    private const COMPLAINTS = 'uni_vendor_complaints';
    private const SERIES = 'uni_number_series';
    private const COUNTERS = 'uni_number_counters';

    /** Columns of a vendor + profile row (profile columns prefixed where they clash). */
    private const VENDOR_COLUMNS = 'v.id AS vendor_id, v.name, v.business_name, v.email, v.phone, v.gst, v.address, v.vendor_status, v.vendor_img,
        p.id AS profile_id, p.vendor_code, p.org_unit_id, u.name AS org_unit_name, p.legal_type, p.supply_type, p.pan, p.cin_llpin, p.gem_seller_id,
        p.msme_category, p.udyam_number, p.msme_valid_till, p.tds_section, p.payment_terms_days, p.status, p.workflow_instance_id, p.approved_at,
        p.remarks, p.created_by, p.created_at, p.updated_at';

    public function isAvailable(): bool
    {
        foreach ([self::VENDOR, self::PROFILES, self::CONTACTS, self::ADDRESSES, self::BANKS, self::DOCUMENTS, self::VERIFICATIONS, self::BLACKLIST, self::RATINGS,
            self::COMPLAINTS, self::SERIES, 'uni_workflow_instances'] as $table) {
            if (!$this->db->table_exists($table)) {
                return false;
            }
        }

        return true;
    }

    public function institutionType(int $branchId): string
    {
        $row = $this->db->select('erp_type')->where('branch_id', $branchId)->limit(1)->get('branch')->row_array();

        return $row ? (string) $row['erp_type'] : '';
    }

    public function transaction(callable $work)
    {
        $this->db->trans_begin();
        try {
            $result = $work();
            if ($this->db->trans_status() === false) {
                throw new RuntimeException('Database error while saving the vendor.');
            }
            $this->db->trans_commit();

            return $result;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
    }

    public function orgUnit(int $branchId, int $id): ?array
    {
        $row = $this->db->select('id, name, status')->where('fk_branchID', $branchId)->where('id', $id)->get('uni_org_units')->row_array();

        return $row ?: null;
    }

    // --------------------------------------------------------------- vendors

    /**
     * University vendors (with a profile).
     * Filters: status, msme_category, supply_type, org_unit_id, q (name / business name / code / GSTIN / PAN), vendor_ids
     *
     * @param list<int>|null $unitIds null = every unit
     */
    public function vendors(int $branchId, array $filters, ?array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }
        $this->db->select(self::VENDOR_COLUMNS, false)
            ->from(self::PROFILES . ' p')
            ->join(self::VENDOR . ' v', 'v.id = p.vendor_id')
            ->join('uni_org_units u', 'u.id = p.org_unit_id', 'left')
            ->where('p.fk_branchID', $branchId)
            ->where('v.fk_branchID', $branchId);
        foreach (['status', 'msme_category', 'supply_type', 'org_unit_id'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('p.' . $key, $filters[$key]);
            }
        }
        if (!empty($filters['vendor_ids'])) {
            $this->db->where_in('v.id', $filters['vendor_ids']);
        }
        if (isset($filters['q'])) {
            $this->db->group_start()->like('v.name', $filters['q'])->or_like('v.business_name', $filters['q'])->or_like('p.vendor_code', $filters['q'])
                ->or_like('v.gst', $filters['q'])->or_like('p.pan', $filters['q'])->group_end();
        }
        if ($unitIds !== null) {
            $this->db->where_in('p.org_unit_id', $unitIds);
        }

        return $this->db->order_by('v.business_name', 'ASC')->order_by('v.id', 'ASC')->limit(2000)->get()->result_array();
    }

    public function vendor(int $branchId, int $vendorId): ?array
    {
        $rows = $this->vendors($branchId, ['vendor_ids' => [$vendorId]], null);

        return $rows[0] ?? null;
    }

    /** Existing (school) vendor rows of the branch that have no university profile yet. */
    public function legacyVendors(int $branchId, ?string $q): array
    {
        $this->db->select('v.id, v.name, v.business_name, v.email, v.phone, v.gst, v.vendor_status')
            ->from(self::VENDOR . ' v')
            ->join(self::PROFILES . ' p', 'p.vendor_id = v.id', 'left')
            ->where('v.fk_branchID', $branchId)
            ->where('p.id IS NULL', null, false);
        if ($q !== null) {
            $this->db->group_start()->like('v.name', $q)->or_like('v.business_name', $q)->or_like('v.gst', $q)->group_end();
        }

        return $this->db->order_by('v.business_name', 'ASC')->limit(500)->get()->result_array();
    }

    public function legacyVendor(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::VENDOR)->row_array();

        return $row ?: null;
    }

    public function hasProfile(int $vendorId): bool
    {
        return $this->db->where('vendor_id', $vendorId)->count_all_results(self::PROFILES) > 0;
    }

    public function insertVendor(array $data): int
    {
        $this->db->insert(self::VENDOR, $data);

        return (int) $this->db->insert_id();
    }

    /** Writes the shared columns of the existing vendor row (the school screens read them). */
    public function updateVendor(int $branchId, int $vendorId, array $data): void
    {
        if ($data !== []) {
            $this->db->where('fk_branchID', $branchId)->where('id', $vendorId)->update(self::VENDOR, $data);
        }
    }

    public function insertProfile(array $data): int
    {
        $this->db->insert(self::PROFILES, $data);

        return (int) $this->db->insert_id();
    }

    public function updateProfile(int $branchId, int $vendorId, array $data): void
    {
        $this->db->where('fk_branchID', $branchId)->where('vendor_id', $vendorId)->update(self::PROFILES, $data);
    }

    /** Locks the profile row (approval and blacklist changes). */
    public function lockProfile(int $branchId, int $vendorId): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . self::PROFILES . ' WHERE fk_branchID = ? AND vendor_id = ? FOR UPDATE', [$branchId, $vendorId])->row_array();

        return $row ?: null;
    }

    // ------------------------------------------------------------ duplicates

    /** Other university vendors of the branch with this PAN. */
    public function vendorsWithPan(int $branchId, string $pan, int $excludeVendorId): array
    {
        return $this->db->select('p.vendor_id, p.vendor_code, v.business_name')->from(self::PROFILES . ' p')->join(self::VENDOR . ' v', 'v.id = p.vendor_id')
            ->where('p.fk_branchID', $branchId)->where('p.pan', $pan)->where('p.vendor_id !=', $excludeVendorId)->get()->result_array();
    }

    /** Other vendor rows of the branch (school or university) with this GSTIN, ignoring case and spaces. */
    public function vendorsWithGstin(int $branchId, string $gstin, int $excludeVendorId): array
    {
        return $this->db->select('id AS vendor_id, business_name')->where('fk_branchID', $branchId)->where('id !=', $excludeVendorId)
            ->where("UPPER(REPLACE(gst, ' ', '')) = " . $this->db->escape($gstin), null, false)->get(self::VENDOR)->result_array();
    }

    /** Other vendors of the branch with an account of this hash. */
    public function vendorsWithAccountHash(int $branchId, string $hash, int $excludeVendorId): array
    {
        return $this->db->select('b.vendor_id, v.business_name')->from(self::BANKS . ' b')->join(self::VENDOR . ' v', 'v.id = b.vendor_id')
            ->where('v.fk_branchID', $branchId)->where('b.account_hash', $hash)->where('b.vendor_id !=', $excludeVendorId)->get()->result_array();
    }

    // -------------------------------------------------------- contacts / addresses

    public function contacts(int $vendorId): array
    {
        return $this->db->where('vendor_id', $vendorId)->order_by('is_primary', 'DESC')->order_by('id', 'ASC')->get(self::CONTACTS)->result_array();
    }

    public function addresses(int $vendorId): array
    {
        return $this->db->where('vendor_id', $vendorId)->order_by('is_primary', 'DESC')->order_by('id', 'ASC')->get(self::ADDRESSES)->result_array();
    }

    /** contacts | addresses | bank accounts row of the vendor */
    public function child(string $kind, int $vendorId, int $id): ?array
    {
        $row = $this->db->where('vendor_id', $vendorId)->where('id', $id)->get($this->childTable($kind))->row_array();

        return $row ?: null;
    }

    public function insertChild(string $kind, array $data): int
    {
        $this->db->insert($this->childTable($kind), $data);

        return (int) $this->db->insert_id();
    }

    public function updateChild(string $kind, int $vendorId, int $id, array $data): void
    {
        $this->db->where('vendor_id', $vendorId)->where('id', $id)->update($this->childTable($kind), $data);
    }

    public function deleteChild(string $kind, int $vendorId, int $id): void
    {
        $this->db->where('vendor_id', $vendorId)->where('id', $id)->delete($this->childTable($kind));
    }

    /** Only one primary row per vendor: clears the others. */
    public function clearPrimary(string $kind, int $vendorId, int $exceptId): void
    {
        $this->db->where('vendor_id', $vendorId)->where('id !=', $exceptId)->update($this->childTable($kind), ['is_primary' => 0]);
    }

    private function childTable(string $kind): string
    {
        $tables = ['contact' => self::CONTACTS, 'address' => self::ADDRESSES, 'bank' => self::BANKS];
        if (!isset($tables[$kind])) {
            throw new InvalidArgumentException('Unknown vendor child ' . $kind);
        }

        return $tables[$kind];
    }

    public function bankAccounts(int $vendorId): array
    {
        return $this->db->select('id, vendor_id, account_holder, account_last4, ifsc, bank_name, branch_name, account_type, is_primary, verification_status, verified_by, verified_at, status, created_at')
            ->where('vendor_id', $vendorId)->order_by('status', 'ASC')->order_by('is_primary', 'DESC')->order_by('id', 'ASC')->get(self::BANKS)->result_array();
    }

    /** Encrypted number of one account (never selected in lists). */
    public function bankAccountSecret(int $vendorId, int $id): ?string
    {
        $row = $this->db->select('account_number_enc')->where('vendor_id', $vendorId)->where('id', $id)->get(self::BANKS)->row_array();

        return $row ? (string) $row['account_number_enc'] : null;
    }

    // ------------------------------------------------------------- documents

    public function documents(int $vendorId): array
    {
        return $this->db->select('id, vendor_id, doc_type, original_name, mime_type, size_bytes, valid_till, status, uploaded_by, uploaded_at')
            ->where('vendor_id', $vendorId)->order_by('doc_type', 'ASC')->order_by('id', 'DESC')->get(self::DOCUMENTS)->result_array();
    }

    public function document(int $vendorId, int $id): ?array
    {
        $row = $this->db->where('vendor_id', $vendorId)->where('id', $id)->get(self::DOCUMENTS)->row_array();

        return $row ?: null;
    }

    public function insertDocument(array $data): int
    {
        $this->db->insert(self::DOCUMENTS, $data);

        return (int) $this->db->insert_id();
    }

    public function updateDocument(int $vendorId, int $id, array $data): void
    {
        $this->db->where('vendor_id', $vendorId)->where('id', $id)->update(self::DOCUMENTS, $data);
    }

    /** Earlier accepted / pending documents of the same type become superseded. */
    public function supersedeDocuments(int $vendorId, string $docType, int $exceptId): void
    {
        $this->db->where('vendor_id', $vendorId)->where('doc_type', $docType)->where('id !=', $exceptId)->where_in('status', ['pending', 'accepted'])
            ->update(self::DOCUMENTS, ['status' => 'superseded']);
    }

    // --------------------------------------------------------- verifications

    public function verifications(int $vendorId): array
    {
        return $this->db->where('vendor_id', $vendorId)->order_by('checked_at', 'DESC')->order_by('id', 'DESC')->limit(500)->get(self::VERIFICATIONS)->result_array();
    }

    public function insertVerification(array $data): void
    {
        $this->db->insert(self::VERIFICATIONS, $data);
    }

    // ------------------------------------------------------------- blacklist

    /** Filters: vendor_id, status, ids */
    public function blacklist(int $branchId, array $filters, ?array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }
        $this->db->select('b.*, v.business_name, p.vendor_code, p.org_unit_id')->from(self::BLACKLIST . ' b')
            ->join(self::VENDOR . ' v', 'v.id = b.vendor_id')->join(self::PROFILES . ' p', 'p.vendor_id = b.vendor_id')
            ->where('b.fk_branchID', $branchId);
        foreach (['vendor_id', 'status'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('b.' . $key, $filters[$key]);
            }
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('b.id', $filters['ids']);
        }
        if ($unitIds !== null) {
            $this->db->where_in('p.org_unit_id', $unitIds);
        }

        return $this->db->order_by('b.created_at', 'DESC')->order_by('b.id', 'DESC')->limit(2000)->get()->result_array();
    }

    public function insertBlacklist(array $data): int
    {
        $this->db->insert(self::BLACKLIST, $data);

        return (int) $this->db->insert_id();
    }

    public function updateBlacklist(int $branchId, int $id, array $data): void
    {
        $this->db->where('fk_branchID', $branchId)->where('id', $id)->update(self::BLACKLIST, $data);
    }

    /** Only for a request whose approval could not be started (no workflow instance yet). */
    public function deleteBlacklist(int $branchId, int $id): void
    {
        $this->db->where('fk_branchID', $branchId)->where('id', $id)->where('workflow_instance_id IS NULL', null, false)->delete(self::BLACKLIST);
    }

    public function blacklistRow(int $branchId, int $id): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('id', $id)->get(self::BLACKLIST)->row_array();

        return $row ?: null;
    }

    /** Active debarments whose period has ended. */
    public function endedBlacklists(int $branchId, string $today): array
    {
        return $this->db->select('id, vendor_id')->where('fk_branchID', $branchId)->where('status', 'active')->where('to_date IS NOT NULL', null, false)
            ->where('to_date <', $today)->get(self::BLACKLIST)->result_array();
    }

    /** Vendors with a debarment in force today (active, started, not ended). */
    public function debarredVendorIds(int $branchId, string $today, ?int $vendorId = null): array
    {
        $this->db->select('DISTINCT vendor_id', false)->where('fk_branchID', $branchId)->where('status', 'active')->where('from_date <=', $today)
            ->group_start()->where('to_date IS NULL', null, false)->or_where('to_date >=', $today)->group_end();
        if ($vendorId !== null) {
            $this->db->where('vendor_id', $vendorId);
        }

        return array_map('intval', array_column($this->db->get(self::BLACKLIST)->result_array(), 'vendor_id'));
    }

    /** Purchase orders (M8) of the vendor that are not finished: shown as a warning when it is blacklisted. */
    public function openPurchaseOrders(int $branchId, int $vendorId): array
    {
        if (!$this->db->table_exists('proc_orders')) {
            return [];
        }

        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'po_no' => $r['po_no'], 'status' => $r['status'], 'grand_total' => $r['grand_total']],
            $this->db->select('id, po_no, status, grand_total')->where('fk_branchID', $branchId)->where('vendor_id', $vendorId)
                ->where_in('status', ['draft', 'pending', 'returned', 'approved', 'partly_received'])->order_by('id', 'ASC')->get('proc_orders')->result_array());
    }

    /** University vendors currently marked blacklisted. */
    public function blacklistedProfiles(int $branchId): array
    {
        return array_map('intval', array_column($this->db->select('vendor_id')->where('fk_branchID', $branchId)->where('status', 'blacklisted')->get(self::PROFILES)->result_array(), 'vendor_id'));
    }

    public function openBlacklistFor(int $vendorId): bool
    {
        return $this->db->where('vendor_id', $vendorId)->where('status', 'in_approval')->count_all_results(self::BLACKLIST) > 0;
    }

    // --------------------------------------------------------------- ratings

    public function ratings(int $vendorId): array
    {
        return $this->db->where('vendor_id', $vendorId)->order_by('rated_at', 'DESC')->order_by('id', 'DESC')->limit(500)->get(self::RATINGS)->result_array();
    }

    /** {count, quality, delivery, service, overall} averages as strings with 2 decimals */
    public function ratingSummary(int $vendorId): array
    {
        $row = $this->db->select('COUNT(*) AS n, ROUND(AVG(quality), 2) AS quality, ROUND(AVG(delivery), 2) AS delivery, ROUND(AVG(service), 2) AS service, ROUND(AVG(overall), 2) AS overall', false)
            ->where('vendor_id', $vendorId)->get(self::RATINGS)->row_array();

        return ['count' => (int) ($row['n'] ?? 0), 'quality' => $row['quality'] ?? null, 'delivery' => $row['delivery'] ?? null, 'service' => $row['service'] ?? null, 'overall' => $row['overall'] ?? null];
    }

    public function insertRating(array $data): int
    {
        $this->db->insert(self::RATINGS, $data);

        return (int) $this->db->insert_id();
    }

    // ------------------------------------------------------------ complaints

    /** Filters: vendor_id, status, ids */
    public function complaints(int $branchId, array $filters, ?array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }
        $this->db->select('c.*, v.business_name, p.vendor_code, p.org_unit_id')->from(self::COMPLAINTS . ' c')
            ->join(self::VENDOR . ' v', 'v.id = c.vendor_id')->join(self::PROFILES . ' p', 'p.vendor_id = c.vendor_id')
            ->where('c.fk_branchID', $branchId);
        foreach (['vendor_id', 'status'] as $key) {
            if (isset($filters[$key])) {
                $this->db->where('c.' . $key, $filters[$key]);
            }
        }
        if (!empty($filters['ids'])) {
            $this->db->where_in('c.id', $filters['ids']);
        }
        if ($unitIds !== null) {
            $this->db->where_in('p.org_unit_id', $unitIds);
        }

        return $this->db->order_by('c.raised_at', 'DESC')->order_by('c.id', 'DESC')->limit(2000)->get()->result_array();
    }

    public function insertComplaint(array $data): int
    {
        $this->db->insert(self::COMPLAINTS, $data);

        return (int) $this->db->insert_id();
    }

    public function updateComplaint(int $branchId, int $id, array $data): void
    {
        $this->db->where('fk_branchID', $branchId)->where('id', $id)->update(self::COMPLAINTS, $data);
    }

    public function openComplaints(int $vendorId): int
    {
        return $this->db->where('vendor_id', $vendorId)->where_in('status', ['open', 'under_review'])->count_all_results(self::COMPLAINTS);
    }

    // --------------------------------------------------------- number series

    public function numberSeries(int $branchId, string $key): ?array
    {
        $row = $this->db->where('fk_branchID', $branchId)->where('series_key', $key)->get(self::SERIES)->row_array();

        return $row ?: null;
    }

    public function saveNumberSeries(int $branchId, string $key, array $data): void
    {
        if ($this->numberSeries($branchId, $key) === null) {
            $this->db->insert(self::SERIES, $data + ['fk_branchID' => $branchId, 'series_key' => $key]);

            return;
        }
        $this->db->where('fk_branchID', $branchId)->where('series_key', $key)->update(self::SERIES, $data);
    }

    /** Next counter value for the scope; the row stays locked until commit. */
    public function nextCounter(int $seriesId, string $scopeKey): int
    {
        $this->db->query('INSERT IGNORE INTO ' . self::COUNTERS . ' (series_id, scope_key, last_number) VALUES (?, ?, 0)', [$seriesId, $scopeKey]);
        $row = $this->db->query('SELECT last_number FROM ' . self::COUNTERS . ' WHERE series_id = ? AND scope_key = ? FOR UPDATE', [$seriesId, $scopeKey])->row_array();
        $next = (int) ($row['last_number'] ?? 0) + 1;
        $this->db->query('UPDATE ' . self::COUNTERS . ' SET last_number = ? WHERE series_id = ? AND scope_key = ?', [$next, $seriesId, $scopeKey]);

        return $next;
    }

    public function codeTaken(int $branchId, string $code): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('vendor_code', $code)->count_all_results(self::PROFILES) > 0;
    }

    public function complaintNoTaken(int $branchId, string $no): bool
    {
        return $this->db->where('fk_branchID', $branchId)->where('complaint_no', $no)->count_all_results(self::COMPLAINTS) > 0;
    }
}
