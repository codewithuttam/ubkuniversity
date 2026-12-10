<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityCurriculumSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';
require_once __DIR__ . '/UniversityVendorVault.php';

/**
 * University vendor management (module M7; tenant migration 20261209_012).
 *
 * - The existing `vendor` row is the vendor's identity (owner decision
 *   2026-12-09): school screens, products, expenses and asset purchases keep
 *   pointing at it. Business name, contact name, email, phone, GSTIN and the
 *   one-line address live only there; this service writes them, and the
 *   primary address / primary bank account (masked) are copied into it so the
 *   school screens show the same values. vendor.vendor_status is 'active'
 *   only while the university vendor is approved.
 * - A vendor is a draft until submitted to the M4 approval engine (document
 *   type uni_vendor_approval, raised by the profile's org unit). PAN, GSTIN,
 *   legal type and business name are locked once approved; the administrator
 *   reopens the vendor to change them (it then needs a new approval).
 * - Duplicates (same PAN, GSTIN or bank account) are refused unless the
 *   caller confirms; every check is written to uni_vendor_verifications.
 * - Bank account numbers and documents are encrypted (UniversityVendorVault,
 *   key UNIVENDOR_SECRET_KEY). Lists only show the last 4 digits.
 * - Blacklisting goes through the M4 chain uni_vendor_blacklist; while a
 *   debarment is in force the vendor is 'blacklisted'. Ended periods expire
 *   on the next read.
 *
 * Access: the administrator does everything. Staff see and work on vendors
 * registered by an org unit in their scope; status changes, reopening,
 * attaching an existing school vendor, bank / document verification, lifting
 * a debarment and number settings are administrator only.
 */
class UniversityVendorService
{
    use UniversityCurriculumSupport;

    public const LEGAL_TYPES = ['individual', 'proprietorship', 'partnership', 'llp', 'private_company', 'public_company', 'trust_society', 'government', 'psu', 'other'];
    public const SUPPLY_TYPES = ['goods', 'services', 'works', 'goods_services'];
    public const MSME_CATEGORIES = ['none', 'micro', 'small', 'medium'];
    public const STATUSES = ['draft', 'in_approval', 'approved', 'rejected', 'suspended', 'blacklisted', 'inactive'];
    public const ADDRESS_TYPES = ['registered', 'billing', 'shipping', 'branch'];
    public const ACCOUNT_TYPES = ['current', 'savings', 'cash_credit', 'overdraft', 'other'];
    public const DOC_TYPES = ['pan', 'gst_certificate', 'msme_certificate', 'cancelled_cheque', 'incorporation', 'trade_licence', 'iso_certificate', 'oem_authorisation', 'other'];
    public const CHECK_TYPES = ['pan', 'gstin', 'bank', 'msme', 'documents', 'duplicate', 'manual'];
    public const SEVERITIES = ['low', 'medium', 'high'];
    public const COMPLAINT_STATUSES = ['open', 'under_review', 'resolved', 'closed'];
    public const BLACKLIST_STATUSES = ['in_approval', 'active', 'rejected', 'lifted', 'expired'];
    public const DEFAULT_CODE_PATTERN = 'V{SEQ5}';
    public const DEFAULT_COMPLAINT_PATTERN = 'VC/{YYYY}/{SEQ4}';
    /** Maximum payment terms for micro and small enterprises (MSMED Act 2006, s.15). */
    public const MSME_MAX_DAYS = 45;
    private const MAX_DOC_BYTES = 10 * 1048576;
    private const PAN = '/^[A-Z]{5}[0-9]{4}[A-Z]$/';
    private const GSTIN = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';
    private const IFSC = '/^[A-Z]{4}0[A-Z0-9]{6}$/';
    private const UDYAM = '/^UDYAM-[A-Z]{2}-[0-9]{2}-[0-9]{7}$/';

    private $model;
    private UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    private ?UniversityVendorVault $vault;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?UniversityVendorVault $vault, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->vault = $vault;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    /**
     * Listeners for UniversityWorkflowService: keep a vendor's approval status
     * and a blacklist request in step with their approval runs (same transaction).
     *
     * @return array<string, callable>
     */
    public static function workflowListeners($model, ?callable $now = null): array
    {
        $now = $now ?? static fn (): string => date('Y-m-d H:i:s');

        return [
            'uni_vendor_approval' => static function (int $branchId, int $vendorId, string $status, int $instanceId) use ($model, $now): void {
                $map = ['pending' => ['status' => 'in_approval'], 'approved' => ['status' => 'approved', 'approved_at' => $now()], 'rejected' => ['status' => 'rejected']];
                $change = ($map[$status] ?? ['status' => 'draft']) + ['workflow_instance_id' => $instanceId];
                $model->updateProfile($branchId, $vendorId, $change);
                $model->updateVendor($branchId, $vendorId, ['vendor_status' => $change['status'] === 'approved' ? 'active' : 'inactive']);
            },
            'uni_vendor_blacklist' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $now): void {
                $map = ['pending' => 'in_approval', 'approved' => 'active'];
                $model->updateBlacklist($branchId, $id, ['status' => $map[$status] ?? 'rejected', 'workflow_instance_id' => $instanceId]);
                $row = $model->blacklistRow($branchId, $id);
                $today = substr($now(), 0, 10);
                if ($status === 'approved' && $row !== null && in_array((int) $row['vendor_id'], $model->debarredVendorIds($branchId, $today, (int) $row['vendor_id']), true)) {
                    $model->updateProfile($branchId, (int) $row['vendor_id'], ['status' => 'blacklisted']);
                    $model->updateVendor($branchId, (int) $row['vendor_id'], ['vendor_status' => 'inactive']);
                }
            },
        ];
    }

    // --------------------------------------------------------------- options

    public function options(array $actor): array
    {
        $this->assertReady($actor);

        return [
            'legal_types' => self::LEGAL_TYPES, 'supply_types' => self::SUPPLY_TYPES, 'msme_categories' => self::MSME_CATEGORIES, 'statuses' => self::STATUSES,
            'address_types' => self::ADDRESS_TYPES, 'account_types' => self::ACCOUNT_TYPES, 'document_types' => self::DOC_TYPES, 'check_types' => self::CHECK_TYPES,
            'severities' => self::SEVERITIES, 'complaint_statuses' => self::COMPLAINT_STATUSES, 'blacklist_statuses' => self::BLACKLIST_STATUSES,
            'msme_max_payment_days' => self::MSME_MAX_DAYS, 'max_document_mb' => intdiv(self::MAX_DOC_BYTES, 1048576),
            'vault_configured' => $this->vault !== null && $this->vault->isConfigured(),
            'approval_document_types' => ['uni_vendor_approval', 'uni_vendor_blacklist'],
        ];
    }

    /** Number patterns for vendor codes and complaint numbers. */
    public function numberSettings(array $actor): array
    {
        $this->assertReady($actor);
        $out = [];
        foreach (['vendor' => self::DEFAULT_CODE_PATTERN, 'vendor_complaint' => self::DEFAULT_COMPLAINT_PATTERN] as $key => $default) {
            $row = $this->model->numberSeries($actor['branch_id'], $key);
            $out[$key] = ['pattern' => $row['pattern'] ?? $default, 'seq_scope' => $row['seq_scope'] ?? ($key === 'vendor' ? 'branch' : 'year'), 'saved' => $row !== null];
        }

        return $out + ['tokens' => ['{YYYY}' => 'Current year', '{YY}' => 'Current year, 2 digits', '{SEQ3}..{SEQ6}' => 'Running number (exactly one)'], 'seq_scopes' => ['branch', 'year']];
    }

    /** {vendor?: {pattern, seq_scope}, vendor_complaint?: {pattern, seq_scope}} Administrator only. */
    public function saveNumberSettings(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $errors = [];
        $save = [];
        foreach (['vendor', 'vendor_complaint'] as $key) {
            if (!isset($input[$key])) {
                continue;
            }
            $item = is_array($input[$key]) ? $input[$key] : [];
            $pattern = is_string($item['pattern'] ?? null) ? trim($item['pattern']) : '';
            if ($pattern === '' || strlen($pattern) > 40 || preg_match_all('/\{SEQ[3-6]\}/', $pattern) !== 1
                || preg_match('/^[A-Za-z0-9\/\-_.]*$/', (string) preg_replace('/\{(YYYY|YY|SEQ[3-6])\}/', '', $pattern)) !== 1) {
                $errors[$key . '.pattern'] = 'Use letters, digits, - / _ . and the tokens {YYYY} {YY}, with exactly one {SEQ3}..{SEQ6}; up to 40 characters.';
            }
            $scope = $this->choice($item['seq_scope'] ?? null, ['branch', 'year'], $key . '.seq_scope', $errors, 'branch');
            $save[$key] = ['pattern' => $pattern, 'seq_scope' => $scope, 'updated_by' => $actor['id']];
        }
        if ($save === []) {
            $errors['vendor'] = 'Send vendor and / or vendor_complaint.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        foreach ($save as $key => $data) {
            $this->model->saveNumberSeries($actor['branch_id'], $key, $data);
        }
        $this->log($actor, 'UPDATE', 0, [], $save, 'Vendor number settings');

        return $this->numberSettings($actor);
    }

    // --------------------------------------------------------------- vendors

    /** Filters: status, msme_category, supply_type, org_unit_id, q */
    public function vendors(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->refreshBlacklists($actor['branch_id']);
        $clean = [];
        foreach (['status' => self::STATUSES, 'msme_category' => self::MSME_CATEGORIES, 'supply_type' => self::SUPPLY_TYPES] as $key => $allowed) {
            if (in_array($filters[$key] ?? null, $allowed, true)) {
                $clean[$key] = $filters[$key];
            }
        }
        if (($unit = $this->positiveInt($filters['org_unit_id'] ?? null)) !== null) {
            $clean['org_unit_id'] = $unit;
        }
        if (is_string($filters['q'] ?? null) && trim($filters['q']) !== '') {
            $clean['q'] = mb_substr(trim($filters['q']), 0, 60);
        }

        return array_map(fn ($r) => $this->present($r), $this->model->vendors($actor['branch_id'], $clean, $this->unitScope($actor)));
    }

    /** School vendors without a university profile (to attach). Administrator only. */
    public function legacyVendors(array $actor, ?string $q): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $q = is_string($q) && trim($q) !== '' ? mb_substr(trim($q), 0, 60) : null;

        return array_map(static fn ($r) => ['vendor_id' => (int) $r['id'], 'name' => $r['name'], 'business_name' => $r['business_name'], 'email' => $r['email'],
            'phone' => $r['phone'], 'gstin' => $r['gst'], 'vendor_status' => $r['vendor_status']], $this->model->legacyVendors($actor['branch_id'], $q));
    }

    public function detail(array $actor, int $vendorId): array
    {
        $this->assertReady($actor);
        $this->refreshBlacklists($actor['branch_id']);
        $row = $this->requireVendor($actor, $vendorId);
        $debarments = array_values(array_filter($this->model->blacklist($actor['branch_id'], ['vendor_id' => $vendorId], null), static fn ($b) => in_array($b['status'], ['in_approval', 'active'], true)));

        return $this->present($row) + [
            'contacts' => array_map(fn ($r) => $this->presentContact($r), $this->model->contacts($vendorId)),
            'addresses' => array_map(fn ($r) => $this->presentAddress($r), $this->model->addresses($vendorId)),
            'bank_accounts' => array_map(fn ($r) => $this->presentBank($r), $this->model->bankAccounts($vendorId)),
            'documents' => array_map(fn ($r) => $this->presentDocument($r), $this->model->documents($vendorId)),
            'rating' => $this->model->ratingSummary($vendorId),
            'open_complaints' => $this->model->openComplaints($vendorId),
            'debarments' => array_map(fn ($b) => $this->presentBlacklist($b), $debarments),
        ];
    }

    /**
     * {business_name, name, phone, org_unit_id, email?, gstin?, address?, legal_type?, supply_type?, pan?, cin_llpin?, gem_seller_id?,
     *  msme_category?, udyam_number?, msme_valid_till?, tds_section?, payment_terms_days?, remarks?,
     *  vendor_id? (attach an existing school vendor; administrator only), confirm_duplicate?}
     */
    public function create(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $legacy = null;
        if (($input['vendor_id'] ?? null) !== null && $input['vendor_id'] !== '') {
            $this->assertAdmin($actor);
            $legacyId = $this->positiveInt($input['vendor_id']);
            $legacy = $legacyId === null ? null : $this->model->legacyVendor($actor['branch_id'], $legacyId);
            if ($legacy === null) {
                throw UniversityException::validation(['vendor_id' => 'Choose an existing vendor of this institution.']);
            }
            if ($this->model->hasProfile((int) $legacy['id'])) {
                throw UniversityException::conflict('This vendor is already a university vendor.', 'ALREADY_REGISTERED');
            }
            $input += ['business_name' => $legacy['business_name'], 'name' => $legacy['name'], 'phone' => $legacy['phone'], 'email' => $legacy['email'],
                'gstin' => $legacy['gst'], 'address' => $legacy['address']];
        }
        [$shared, $profile] = $this->vendorFields($actor, $input, null);
        $vendorId = $legacy === null ? 0 : (int) $legacy['id'];
        $warnings = $this->duplicateCheck($actor, $vendorId, $profile['pan'], $shared['gst'], !empty($input['confirm_duplicate']));

        $vendorId = (int) $this->model->transaction(function () use ($actor, $legacy, $shared, $profile, $warnings, $vendorId) {
            if ($legacy === null) {
                $vendorId = $this->model->insertVendor($shared + ['vendor_img' => '', 'vendor_status' => 'inactive', 'cin_number' => 0, 'cardNumber' => '', 'ifsc_code' => '',
                    'acc_holder_name' => '', 'acc_number' => '', 'upi_id' => '', 'fk_branchID' => $actor['branch_id']]);
            } else {
                $this->model->updateVendor($actor['branch_id'], $vendorId, $shared + ['vendor_status' => 'inactive']);
            }
            $this->model->insertProfile($profile + ['fk_branchID' => $actor['branch_id'], 'vendor_id' => $vendorId, 'status' => 'draft', 'created_by' => $actor['id'],
                'vendor_code' => $this->nextNumber($actor, 'vendor', self::DEFAULT_CODE_PATTERN, 'branch', fn ($c) => $this->model->codeTaken($actor['branch_id'], $c))]);
            $this->recordDuplicateCheck($actor, $vendorId, $warnings);

            return $vendorId;
        });
        $this->log($actor, 'CREATE', $vendorId, [], $shared + $profile, $legacy === null ? 'University vendor registered' : 'School vendor attached as university vendor');

        return $this->detail($actor, $vendorId);
    }

    /** Same fields as create (all optional); confirm_duplicate? */
    public function update(array $actor, int $vendorId, array $input): array
    {
        $this->assertReady($actor);
        $current = $this->requireVendor($actor, $vendorId);
        if ($current['status'] === 'in_approval') {
            throw UniversityException::conflict('The vendor is in approval and cannot be changed now.', 'IN_APPROVAL');
        }
        $locked = in_array($current['status'], ['approved', 'suspended', 'inactive', 'blacklisted'], true);
        $merged = $input + [
            'business_name' => $current['business_name'], 'name' => $current['name'], 'phone' => $current['phone'], 'email' => $current['email'], 'gstin' => $current['gst'],
            'address' => $current['address'], 'org_unit_id' => $current['org_unit_id'], 'legal_type' => $current['legal_type'], 'supply_type' => $current['supply_type'],
            'pan' => $current['pan'], 'cin_llpin' => $current['cin_llpin'], 'gem_seller_id' => $current['gem_seller_id'], 'msme_category' => $current['msme_category'],
            'udyam_number' => $current['udyam_number'], 'msme_valid_till' => $current['msme_valid_till'], 'tds_section' => $current['tds_section'],
            'payment_terms_days' => $current['payment_terms_days'], 'remarks' => $current['remarks'],
        ];
        [$shared, $profile] = $this->vendorFields($actor, $merged, $current);
        $old = ['business_name' => $current['business_name'], 'gstin' => $this->normalGstin($current['gst']), 'pan' => $current['pan'], 'legal_type' => $current['legal_type']];
        $new = ['business_name' => $shared['business_name'], 'gstin' => $shared['gst'], 'pan' => $profile['pan'], 'legal_type' => $profile['legal_type']];
        $changedIdentity = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)));
        if ($locked && $changedIdentity !== []) {
            throw UniversityException::conflict('Business name, GSTIN, PAN and legal type of an approved vendor cannot be changed (' . implode(', ', $changedIdentity) . '). Ask the administrator to reopen the vendor.', 'APPROVED_LOCKED');
        }
        $warnings = in_array('pan', $changedIdentity, true) || in_array('gstin', $changedIdentity, true)
            ? $this->duplicateCheck($actor, $vendorId, $profile['pan'], $shared['gst'], !empty($input['confirm_duplicate'])) : null;
        if ($current['status'] === 'rejected') {
            $profile['status'] = 'draft';
        }
        $this->model->transaction(function () use ($actor, $vendorId, $shared, $profile, $warnings) {
            $this->model->updateVendor($actor['branch_id'], $vendorId, $shared);
            $this->model->updateProfile($actor['branch_id'], $vendorId, $profile);
            if ($warnings !== null) {
                $this->recordDuplicateCheck($actor, $vendorId, $warnings);
            }
        });
        $this->log($actor, 'UPDATE', $vendorId, array_intersect_key($current, $profile), $shared + $profile, 'University vendor updated');

        return $this->detail($actor, $vendorId);
    }

    public function submit(array $actor, int $vendorId): array
    {
        $this->assertReady($actor);
        $current = $this->requireVendor($actor, $vendorId);
        if (!in_array($current['status'], ['draft', 'rejected'], true)) {
            throw UniversityException::conflict('Only a draft or rejected vendor can be submitted; this one is ' . str_replace('_', ' ', $current['status']) . '.', 'NOT_DRAFT');
        }
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $errors = [];
        if ($current['pan'] === null && !in_array($current['legal_type'], ['government', 'psu'], true)) {
            $errors['pan'] = 'Add the PAN before submitting.';
        }
        if ($this->model->addresses($vendorId) === []) {
            $errors['addresses'] = 'Add at least one address before submitting.';
        }
        if (array_filter($this->model->bankAccounts($vendorId), static fn ($b) => $b['status'] === 'active') === []) {
            $errors['bank_accounts'] = 'Add an active bank account before submitting.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $warnings = $this->duplicateCheck($actor, $vendorId, $current['pan'], $this->normalGstin($current['gst']), true);
        $this->recordDuplicateCheck($actor, $vendorId, $warnings);
        $this->workflow->submit($actor, ['document_type' => 'uni_vendor_approval', 'document_id' => $vendorId, 'org_unit_id' => (int) $current['org_unit_id'],
            'document_ref' => $current['vendor_code'] . ' ' . mb_substr((string) $current['business_name'], 0, 40)], true);
        $this->log($actor, 'UPDATE', $vendorId, ['status' => $current['status']], ['status' => 'submitted'], 'University vendor submitted for approval');

        return $this->detail($actor, $vendorId);
    }

    /** {status: approved|suspended|inactive, reason} Administrator only; approved here means re-activate a vendor approved before. */
    public function setStatus(array $actor, int $vendorId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireVendor($actor, $vendorId);
        $errors = [];
        $status = $this->choice($input['status'] ?? null, ['approved', 'suspended', 'inactive'], 'status', $errors);
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $allowed = ['approved' => ['suspended', 'inactive'], 'suspended' => ['approved', 'inactive'], 'inactive' => ['approved', 'suspended']];
        if (!in_array($status, $allowed[$current['status']] ?? [], true)) {
            throw UniversityException::conflict('A vendor that is ' . str_replace('_', ' ', $current['status']) . ' cannot be made ' . $status . ' here.', 'INVALID_STATUS');
        }
        $this->model->transaction(function () use ($actor, $vendorId, $status, $reason) {
            $this->model->updateProfile($actor['branch_id'], $vendorId, ['status' => $status, 'remarks' => $reason]);
            $this->model->updateVendor($actor['branch_id'], $vendorId, ['vendor_status' => $status === 'approved' ? 'active' : 'inactive']);
        });
        $this->log($actor, 'UPDATE', $vendorId, ['status' => $current['status']], ['status' => $status, 'reason' => $reason], 'University vendor status changed');

        return $this->detail($actor, $vendorId);
    }

    /** {reason} Administrator only: an approved / suspended / inactive vendor goes back to draft and needs a new approval. */
    public function reopen(array $actor, int $vendorId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireVendor($actor, $vendorId);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if (!in_array($current['status'], ['approved', 'suspended', 'inactive'], true)) {
            throw UniversityException::conflict('Only an approved, suspended or inactive vendor can be reopened.', 'INVALID_STATUS');
        }
        $this->model->transaction(function () use ($actor, $vendorId, $reason) {
            $this->model->updateProfile($actor['branch_id'], $vendorId, ['status' => 'draft', 'remarks' => $reason]);
            $this->model->updateVendor($actor['branch_id'], $vendorId, ['vendor_status' => 'inactive']);
        });
        $this->log($actor, 'UPDATE', $vendorId, ['status' => $current['status']], ['status' => 'draft', 'reason' => $reason], 'University vendor reopened');

        return $this->detail($actor, $vendorId);
    }

    private function requireVendor(array $actor, int $vendorId): array
    {
        $row = $vendorId > 0 ? $this->model->vendor($actor['branch_id'], $vendorId) : null;
        if ($row === null) {
            throw UniversityException::notFound('Vendor not found.');
        }
        $this->assertInScope($actor, (int) $row['org_unit_id']);

        return $row;
    }

    /** @return array{0: array, 1: array} [vendor table columns, profile columns] */
    private function vendorFields(array $actor, array $input, ?array $current): array
    {
        $errors = [];
        $shared = [
            'business_name' => $this->latinText($input['business_name'] ?? null, 100, 'business_name', $errors, true, 'Business name'),
            'name'          => $this->latinText($input['name'] ?? null, 120, 'name', $errors, true, 'Contact name'),
            'phone'         => $this->text($input['phone'] ?? null, 20, 'phone', $errors, true, 'Phone'),
            'email'         => $this->text($input['email'] ?? null, 150, 'email', $errors, false, 'Email') ?? '',
            'gst'           => $this->normalGstin($input['gstin'] ?? null),
            'address'       => $this->latinText($input['address'] ?? null, 500, 'address', $errors, false, 'Address') ?? '',
        ];
        if ($shared['phone'] !== null && !preg_match('/^\+?[0-9][0-9 \-]{5,18}$/', $shared['phone'])) {
            $errors['phone'] = 'Phone: digits, spaces and - only.';
        }
        if ($shared['email'] !== '' && filter_var($shared['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if ($shared['gst'] !== '' && !preg_match(self::GSTIN, $shared['gst'])) {
            $errors['gstin'] = 'GSTIN must be 15 characters, e.g. 27ABCDE1234F1Z5.';
        }
        $pan = is_scalar($input['pan'] ?? null) ? strtoupper(trim((string) $input['pan'])) : '';
        $udyam = is_scalar($input['udyam_number'] ?? null) ? strtoupper(trim((string) $input['udyam_number'])) : '';
        $profile = [
            'legal_type'    => $this->choice($input['legal_type'] ?? null, self::LEGAL_TYPES, 'legal_type', $errors, 'proprietorship'),
            'supply_type'   => $this->choice($input['supply_type'] ?? null, self::SUPPLY_TYPES, 'supply_type', $errors, 'goods'),
            'pan'           => $pan === '' ? null : $pan,
            'cin_llpin'     => null,
            'gem_seller_id' => $this->text($input['gem_seller_id'] ?? null, 40, 'gem_seller_id', $errors, false, 'GeM seller ID'),
            'msme_category' => $this->choice($input['msme_category'] ?? null, self::MSME_CATEGORIES, 'msme_category', $errors, 'none'),
            'udyam_number'  => $udyam === '' ? null : $udyam,
            'msme_valid_till' => null,
            'tds_section'   => null,
            'payment_terms_days' => $this->intIn($input['payment_terms_days'] ?? null, 0, 365, 'payment_terms_days', $errors, true, 'Payment terms (days)') ?? 30,
            'remarks'       => $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks'),
            'org_unit_id'   => null,
        ];
        if ($profile['pan'] !== null && !preg_match(self::PAN, $profile['pan'])) {
            $errors['pan'] = 'PAN must be 10 characters, e.g. ABCDE1234F.';
        } elseif ($profile['pan'] !== null && $shared['gst'] !== '' && substr($shared['gst'], 2, 10) !== $profile['pan']) {
            $errors['gstin'] = 'The GSTIN does not contain this PAN (characters 3 to 12).';
        }
        $cin = is_scalar($input['cin_llpin'] ?? null) ? strtoupper(trim((string) $input['cin_llpin'])) : '';
        if ($cin !== '') {
            if (!preg_match('/^([LU][0-9]{5}[A-Z]{2}[0-9]{4}[A-Z]{3}[0-9]{6}|[A-Z]{3}-[0-9]{4})$/', $cin)) {
                $errors['cin_llpin'] = 'CIN must be 21 characters (e.g. U72900MH2010PTC123456) or LLPIN like AAB-1234.';
            }
            $profile['cin_llpin'] = $cin;
        }
        if ($profile['msme_category'] !== null && $profile['msme_category'] !== 'none') {
            if ($profile['udyam_number'] === null || !preg_match(self::UDYAM, $profile['udyam_number'])) {
                $errors['udyam_number'] = 'Udyam registration number is required for an MSME, e.g. UDYAM-MH-26-0012345.';
            }
            if (($input['msme_valid_till'] ?? null) !== null && $input['msme_valid_till'] !== '') {
                $profile['msme_valid_till'] = $this->dateOnly($input['msme_valid_till'], 'msme_valid_till', $errors, 'MSME valid till');
            }
            if (in_array($profile['msme_category'], ['micro', 'small'], true) && $profile['payment_terms_days'] !== null && $profile['payment_terms_days'] > self::MSME_MAX_DAYS) {
                $errors['payment_terms_days'] = 'Micro and small enterprises must be paid within ' . self::MSME_MAX_DAYS . ' days.';
            }
        } else {
            $profile['udyam_number'] = null;
        }
        $tds = is_scalar($input['tds_section'] ?? null) ? strtoupper(trim((string) $input['tds_section'])) : '';
        if ($tds !== '') {
            if (!preg_match('/^[0-9]{3}[A-Z]{0,3}(\([0-9A-Z]{1,3}\))?$/', $tds)) {
                $errors['tds_section'] = 'TDS section like 194C or 194J.';
            }
            $profile['tds_section'] = $tds;
        }
        $unitId = $this->positiveInt($input['org_unit_id'] ?? null);
        $unit = $unitId === null ? null : $this->model->orgUnit($actor['branch_id'], $unitId);
        if ($unit === null || ($unit['status'] !== 'active' && ($current === null || (int) $current['org_unit_id'] !== $unitId))) {
            $errors['org_unit_id'] = 'Choose the active org unit registering the vendor.';
        } else {
            $scope = $this->unitScope($actor);
            if ($scope !== null && !in_array($unitId, $scope, true)) {
                $errors['org_unit_id'] = 'You can only register vendors for units in your scope.';
            }
            $profile['org_unit_id'] = $unitId;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$shared, $profile];
    }

    /**
     * Other vendors with the same PAN / GSTIN. Refused (409) unless confirmed.
     *
     * @return list<array{check:string, vendor_id:int, business_name:string}>
     */
    private function duplicateCheck(array $actor, int $vendorId, ?string $pan, string $gstin, bool $confirmed): array
    {
        $found = [];
        if ($pan !== null) {
            foreach ($this->model->vendorsWithPan($actor['branch_id'], $pan, $vendorId) as $r) {
                $found[] = ['check' => 'pan', 'vendor_id' => (int) $r['vendor_id'], 'business_name' => (string) $r['business_name']];
            }
        }
        if ($gstin !== '') {
            foreach ($this->model->vendorsWithGstin($actor['branch_id'], $gstin, $vendorId) as $r) {
                $found[] = ['check' => 'gstin', 'vendor_id' => (int) $r['vendor_id'], 'business_name' => (string) $r['business_name']];
            }
        }
        if ($found !== [] && !$confirmed) {
            throw new UniversityException(409, 'Another vendor already has this ' . implode(' / ', array_unique(array_map(static fn ($f) => strtoupper($f['check']), $found)))
                . '. Use that vendor, or send confirm_duplicate = true to register anyway.', 'DUPLICATE_VENDOR',
                array_map(static fn ($f) => ['field' => $f['check'] === 'pan' ? 'pan' : 'gstin', 'message' => 'Same as vendor ' . $f['vendor_id'] . ' (' . $f['business_name'] . ').', 'code' => 'DUPLICATE', 'vendor_id' => $f['vendor_id']], $found));
        }

        return $found;
    }

    private function recordDuplicateCheck(array $actor, int $vendorId, array $found): void
    {
        $this->model->insertVerification(['vendor_id' => $vendorId, 'check_type' => 'duplicate', 'result' => $found === [] ? 'pass' : 'warning',
            'reference' => $found === [] ? null : mb_substr(implode(', ', array_map(static fn ($f) => $f['check'] . ':' . $f['vendor_id'], $found)), 0, 120),
            'remarks' => $found === [] ? 'No other vendor with this PAN / GSTIN.' : 'Registered although another vendor has the same PAN / GSTIN.', 'checked_by' => $actor['id'], 'checked_at' => ($this->now)()]);
    }

    private function present(array $r): array
    {
        return [
            'vendor_id' => (int) $r['vendor_id'], 'vendor_code' => $r['vendor_code'], 'business_name' => $r['business_name'], 'name' => $r['name'], 'email' => $r['email'],
            'phone' => $r['phone'], 'gstin' => $r['gst'] === '' ? null : $r['gst'], 'address' => $r['address'], 'org_unit_id' => (int) $r['org_unit_id'], 'org_unit_name' => $r['org_unit_name'],
            'legal_type' => $r['legal_type'], 'supply_type' => $r['supply_type'], 'pan' => $r['pan'], 'cin_llpin' => $r['cin_llpin'], 'gem_seller_id' => $r['gem_seller_id'],
            'msme_category' => $r['msme_category'], 'udyam_number' => $r['udyam_number'], 'msme_valid_till' => $r['msme_valid_till'], 'tds_section' => $r['tds_section'],
            'payment_terms_days' => (int) $r['payment_terms_days'], 'status' => $r['status'], 'vendor_status' => $r['vendor_status'],
            'workflow_instance_id' => $r['workflow_instance_id'] === null ? null : (int) $r['workflow_instance_id'], 'approved_at' => $r['approved_at'],
            'remarks' => $r['remarks'], 'created_at' => $r['created_at'], 'updated_at' => $r['updated_at'],
        ];
    }

    // ---------------------------------------------------- contacts / addresses

    /** {name, designation?, email?, phone?, is_primary?} */
    public function addContact(array $actor, int $vendorId, array $input): array
    {
        $this->assertReady($actor);
        $this->requireVendor($actor, $vendorId);
        $data = $this->contactFields($input);
        $id = $this->model->transaction(function () use ($vendorId, $data) {
            $id = $this->model->insertChild('contact', $data + ['vendor_id' => $vendorId]);
            if ($data['is_primary'] === 1) {
                $this->model->clearPrimary('contact', $vendorId, $id);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $vendorId, [], $data, 'Vendor contact added');

        return $this->presentContact($this->model->child('contact', $vendorId, (int) $id));
    }

    public function updateContact(array $actor, int $vendorId, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->requireVendor($actor, $vendorId);
        $current = $this->requireChild('contact', $vendorId, $id, 'Contact');
        $data = $this->contactFields($input + $current);
        $this->model->transaction(function () use ($vendorId, $id, $data) {
            $this->model->updateChild('contact', $vendorId, $id, $data);
            if ($data['is_primary'] === 1) {
                $this->model->clearPrimary('contact', $vendorId, $id);
            }
        });
        $this->log($actor, 'UPDATE', $vendorId, array_intersect_key($current, $data), $data, 'Vendor contact updated');

        return $this->presentContact($this->model->child('contact', $vendorId, $id));
    }

    public function deleteContact(array $actor, int $vendorId, int $id): array
    {
        $this->assertReady($actor);
        $this->requireVendor($actor, $vendorId);
        $current = $this->requireChild('contact', $vendorId, $id, 'Contact');
        $this->model->deleteChild('contact', $vendorId, $id);
        $this->log($actor, 'DELETE', $vendorId, $current, [], 'Vendor contact deleted');

        return ['id' => $id, 'deleted' => true];
    }

    private function contactFields(array $input): array
    {
        $errors = [];
        $data = [
            'name' => $this->text($input['name'] ?? null, 120, 'name', $errors, true, 'Name'),
            'designation' => $this->text($input['designation'] ?? null, 80, 'designation', $errors, false, 'Designation'),
            'email' => $this->text($input['email'] ?? null, 150, 'email', $errors, false, 'Email'),
            'phone' => $this->text($input['phone'] ?? null, 20, 'phone', $errors, false, 'Phone'),
            'is_primary' => $this->flag($input['is_primary'] ?? null, false),
        ];
        if ($data['email'] !== null && filter_var($data['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if ($data['phone'] !== null && !preg_match('/^\+?[0-9][0-9 \-]{5,18}$/', $data['phone'])) {
            $errors['phone'] = 'Phone: digits, spaces and - only.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $data;
    }

    private function presentContact(array $r): array
    {
        return ['id' => (int) $r['id'], 'name' => $r['name'], 'designation' => $r['designation'], 'email' => $r['email'], 'phone' => $r['phone'], 'is_primary' => (bool) (int) $r['is_primary']];
    }

    /** {address_type?, line1, line2?, city, district?, state_code, pincode?, gstin?, is_primary?} */
    public function addAddress(array $actor, int $vendorId, array $input): array
    {
        $this->assertReady($actor);
        $this->requireVendor($actor, $vendorId);
        $data = $this->addressFields($input);
        $first = $this->model->addresses($vendorId) === [];
        if ($first) {
            $data['is_primary'] = 1;
        }
        $id = $this->model->transaction(function () use ($actor, $vendorId, $data) {
            $id = $this->model->insertChild('address', $data + ['vendor_id' => $vendorId]);
            if ($data['is_primary'] === 1) {
                $this->model->clearPrimary('address', $vendorId, $id);
                $this->model->updateVendor($actor['branch_id'], $vendorId, ['address' => $this->addressLine($data)]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $vendorId, [], $data, 'Vendor address added');

        return $this->presentAddress($this->model->child('address', $vendorId, (int) $id));
    }

    public function updateAddress(array $actor, int $vendorId, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->requireVendor($actor, $vendorId);
        $current = $this->requireChild('address', $vendorId, $id, 'Address');
        $data = $this->addressFields($input + $current);
        if ((int) $current['is_primary'] === 1 && $data['is_primary'] === 0) {
            throw UniversityException::validation(['is_primary' => 'Make another address primary instead.']);
        }
        $this->model->transaction(function () use ($actor, $vendorId, $id, $data) {
            $this->model->updateChild('address', $vendorId, $id, $data);
            if ($data['is_primary'] === 1) {
                $this->model->clearPrimary('address', $vendorId, $id);
                $this->model->updateVendor($actor['branch_id'], $vendorId, ['address' => $this->addressLine($data)]);
            }
        });
        $this->log($actor, 'UPDATE', $vendorId, array_intersect_key($current, $data), $data, 'Vendor address updated');

        return $this->presentAddress($this->model->child('address', $vendorId, $id));
    }

    public function deleteAddress(array $actor, int $vendorId, int $id): array
    {
        $this->assertReady($actor);
        $vendor = $this->requireVendor($actor, $vendorId);
        $current = $this->requireChild('address', $vendorId, $id, 'Address');
        if ((int) $current['is_primary'] === 1 && count($this->model->addresses($vendorId)) > 1) {
            throw UniversityException::conflict('Make another address primary before deleting this one.', 'PRIMARY');
        }
        if (count($this->model->addresses($vendorId)) === 1 && !in_array($vendor['status'], ['draft', 'rejected'], true)) {
            throw UniversityException::conflict('An approved vendor must keep at least one address.', 'LAST_ADDRESS');
        }
        $this->model->deleteChild('address', $vendorId, $id);
        $this->log($actor, 'DELETE', $vendorId, $current, [], 'Vendor address deleted');

        return ['id' => $id, 'deleted' => true];
    }

    private function addressFields(array $input): array
    {
        $errors = [];
        $gstin = $this->normalGstin($input['gstin'] ?? null);
        $data = [
            'address_type' => $this->choice($input['address_type'] ?? null, self::ADDRESS_TYPES, 'address_type', $errors, 'registered'),
            'line1' => $this->latinText($input['line1'] ?? null, 200, 'line1', $errors, true, 'Address line 1'),
            'line2' => $this->latinText($input['line2'] ?? null, 200, 'line2', $errors, false, 'Address line 2'),
            'city' => $this->latinText($input['city'] ?? null, 80, 'city', $errors, true, 'City'),
            'district' => $this->text($input['district'] ?? null, 80, 'district', $errors, false, 'District'),
            'state_code' => is_scalar($input['state_code'] ?? null) ? str_pad(trim((string) $input['state_code']), 2, '0', STR_PAD_LEFT) : '',
            'pincode' => $this->text($input['pincode'] ?? null, 6, 'pincode', $errors, false, 'Pincode'),
            'gstin' => $gstin === '' ? null : $gstin,
            'is_primary' => $this->flag($input['is_primary'] ?? null, false),
        ];
        if (!preg_match('/^(0[1-9]|[1-9][0-9])$/', $data['state_code']) || (int) $data['state_code'] > 99) {
            $errors['state_code'] = 'GST state code, e.g. 27 for Maharashtra.';
        }
        if ($data['pincode'] !== null && !preg_match('/^[1-9][0-9]{5}$/', $data['pincode'])) {
            $errors['pincode'] = 'Pincode must be 6 digits.';
        }
        if ($data['gstin'] !== null) {
            if (!preg_match(self::GSTIN, $data['gstin'])) {
                $errors['gstin'] = 'GSTIN must be 15 characters, e.g. 27ABCDE1234F1Z5.';
            } elseif (substr($data['gstin'], 0, 2) !== $data['state_code']) {
                $errors['gstin'] = 'The GSTIN belongs to state ' . substr($data['gstin'], 0, 2) . ', not ' . $data['state_code'] . '.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $data;
    }

    private function addressLine(array $a): string
    {
        return mb_substr(implode(', ', array_filter([$a['line1'], $a['line2'], $a['city'], $a['pincode']], static fn ($p) => $p !== null && $p !== '')), 0, 500);
    }

    private function presentAddress(array $r): array
    {
        return ['id' => (int) $r['id'], 'address_type' => $r['address_type'], 'line1' => $r['line1'], 'line2' => $r['line2'], 'city' => $r['city'], 'district' => $r['district'],
            'state_code' => $r['state_code'], 'pincode' => $r['pincode'], 'country' => $r['country'], 'gstin' => $r['gstin'], 'is_primary' => (bool) (int) $r['is_primary']];
    }

    private function requireChild(string $kind, int $vendorId, int $id, string $label): array
    {
        $row = $id > 0 ? $this->model->child($kind, $vendorId, $id) : null;
        if ($row === null) {
            throw UniversityException::notFound($label . ' not found.');
        }

        return $row;
    }

    // --------------------------------------------------------- bank accounts

    /** {account_holder, account_number, ifsc, bank_name?, branch_name?, account_type?, is_primary?, confirm_duplicate?} */
    public function addBankAccount(array $actor, int $vendorId, array $input): array
    {
        $this->assertReady($actor);
        $this->requireVendor($actor, $vendorId);
        $vault = $this->vaultOrFail();
        $errors = [];
        $number = is_scalar($input['account_number'] ?? null) ? preg_replace('/\s+/', '', (string) $input['account_number']) : '';
        if (!preg_match('/^[0-9]{9,18}$/', $number)) {
            $errors['account_number'] = 'Account number must be 9 to 18 digits.';
        }
        $data = $this->bankFields($input, $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $hash = $vault->hash($number);
        $owners = $this->model->vendorsWithAccountHash($actor['branch_id'], $hash, 0);
        if (in_array($vendorId, array_map(static fn ($r) => (int) $r['vendor_id'], $owners), true)) {
            throw UniversityException::conflict('This account is already added for the vendor.', 'ALREADY_ADDED');
        }
        $others = $owners;
        if ($others !== [] && empty($input['confirm_duplicate'])) {
            throw new UniversityException(409, 'Another vendor already has this bank account. Send confirm_duplicate = true to add it anyway.', 'DUPLICATE_ACCOUNT',
                array_map(static fn ($r) => ['field' => 'account_number', 'message' => 'Same as vendor ' . $r['vendor_id'] . ' (' . $r['business_name'] . ').', 'code' => 'DUPLICATE', 'vendor_id' => (int) $r['vendor_id']], $others));
        }
        if ($this->model->bankAccounts($vendorId) === []) {
            $data['is_primary'] = 1;
        }
        $row = $data + ['vendor_id' => $vendorId, 'account_number_enc' => $vault->encrypt($number), 'account_last4' => substr($number, -4), 'account_hash' => $hash,
            'verification_status' => 'unverified', 'status' => 'active', 'created_by' => $actor['id']];
        $id = $this->model->transaction(function () use ($actor, $vendorId, $row, $others) {
            $id = $this->model->insertChild('bank', $row);
            if ($row['is_primary'] === 1) {
                $this->model->clearPrimary('bank', $vendorId, $id);
                $this->syncLegacyBank($actor, $vendorId, $row);
            }
            if ($others !== []) {
                $this->model->insertVerification(['vendor_id' => $vendorId, 'check_type' => 'duplicate', 'result' => 'warning',
                    'reference' => mb_substr('bank:' . implode(',', array_map(static fn ($r) => $r['vendor_id'], $others)), 0, 120),
                    'remarks' => 'Bank account XXXX' . $row['account_last4'] . ' added although another vendor has it.', 'checked_by' => $actor['id'], 'checked_at' => ($this->now)()]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $vendorId, [], array_diff_key($row, ['account_number_enc' => 1, 'account_hash' => 1]), 'Vendor bank account added');

        return $this->presentBank($this->bankRow($vendorId, (int) $id));
    }

    /** {account_holder?, ifsc?, bank_name?, branch_name?, account_type?, is_primary?, status?: active|inactive} Number cannot change: add a new account. */
    public function updateBankAccount(array $actor, int $vendorId, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->requireVendor($actor, $vendorId);
        $current = $this->requireChild('bank', $vendorId, $id, 'Bank account');
        if (isset($input['account_number'])) {
            throw UniversityException::validation(['account_number' => 'The account number cannot be changed. Add a new account and make this one inactive.']);
        }
        $errors = [];
        $data = $this->bankFields($input + $current, $errors);
        $data['status'] = $this->choice($input['status'] ?? $current['status'], ['active', 'inactive'], 'status', $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($data['status'] === 'inactive') {
            $data['is_primary'] = 0;
        }
        if ($data['ifsc'] !== $current['ifsc'] || $data['account_holder'] !== $current['account_holder']) {
            $data += ['verification_status' => 'unverified', 'verified_by' => null, 'verified_at' => null];
        }
        $this->model->transaction(function () use ($actor, $vendorId, $id, $data, $current) {
            $this->model->updateChild('bank', $vendorId, $id, $data);
            if ($data['is_primary'] === 1) {
                $this->model->clearPrimary('bank', $vendorId, $id);
                $this->syncLegacyBank($actor, $vendorId, $data + $current);
            }
        });
        $this->log($actor, 'UPDATE', $vendorId, array_intersect_key($current, $data), $data, 'Vendor bank account updated');

        return $this->presentBank($this->bankRow($vendorId, $id));
    }

    /** {result: verified|failed, remarks?} Administrator only (e.g. after a penny-drop or cheque check). */
    public function verifyBankAccount(array $actor, int $vendorId, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $this->requireVendor($actor, $vendorId);
        $current = $this->requireChild('bank', $vendorId, $id, 'Bank account');
        $errors = [];
        $result = $this->choice($input['result'] ?? null, ['verified', 'failed'], 'result', $errors);
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, $result === 'failed', 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $now = ($this->now)();
        $this->model->transaction(function () use ($actor, $vendorId, $id, $result, $remarks, $current, $now) {
            $this->model->updateChild('bank', $vendorId, $id, ['verification_status' => $result, 'verified_by' => $actor['id'], 'verified_at' => $now]);
            $this->model->insertVerification(['vendor_id' => $vendorId, 'check_type' => 'bank', 'result' => $result === 'verified' ? 'pass' : 'fail',
                'reference' => 'XXXX' . $current['account_last4'] . ' ' . $current['ifsc'], 'remarks' => $remarks, 'checked_by' => $actor['id'], 'checked_at' => $now]);
        });
        $this->log($actor, 'UPDATE', $vendorId, ['verification_status' => $current['verification_status']], ['verification_status' => $result, 'bank_account_id' => $id], 'Vendor bank account verified');

        return $this->presentBank($this->bankRow($vendorId, $id));
    }

    private function bankFields(array $input, array &$errors): array
    {
        $data = [
            'account_holder' => $this->text($input['account_holder'] ?? null, 150, 'account_holder', $errors, true, 'Account holder'),
            'ifsc' => is_scalar($input['ifsc'] ?? null) ? strtoupper(trim((string) $input['ifsc'])) : '',
            'bank_name' => $this->text($input['bank_name'] ?? null, 100, 'bank_name', $errors, false, 'Bank name'),
            'branch_name' => $this->text($input['branch_name'] ?? null, 100, 'branch_name', $errors, false, 'Branch name'),
            'account_type' => $this->choice($input['account_type'] ?? null, self::ACCOUNT_TYPES, 'account_type', $errors, 'current'),
            'is_primary' => $this->flag($input['is_primary'] ?? null, false),
        ];
        if (!preg_match(self::IFSC, $data['ifsc'])) {
            $errors['ifsc'] = 'IFSC must be 11 characters, e.g. SBIN0001234.';
        }

        return $data;
    }

    /** The school vendor screen shows the primary account, masked (the full number never leaves the vault). */
    private function syncLegacyBank(array $actor, int $vendorId, array $bank): void
    {
        $this->model->updateVendor($actor['branch_id'], $vendorId, ['acc_holder_name' => mb_substr((string) $bank['account_holder'], 0, 255), 'ifsc_code' => $bank['ifsc'],
            'acc_number' => 'XXXXXX' . $bank['account_last4']]);
    }

    private function bankRow(int $vendorId, int $id): array
    {
        foreach ($this->model->bankAccounts($vendorId) as $row) {
            if ((int) $row['id'] === $id) {
                return $row;
            }
        }
        throw UniversityException::notFound('Bank account not found.');
    }

    private function presentBank(array $r): array
    {
        return ['id' => (int) $r['id'], 'account_holder' => $r['account_holder'], 'account_number_masked' => 'XXXXXX' . $r['account_last4'], 'ifsc' => $r['ifsc'],
            'bank_name' => $r['bank_name'], 'branch_name' => $r['branch_name'], 'account_type' => $r['account_type'], 'is_primary' => (bool) (int) $r['is_primary'],
            'verification_status' => $r['verification_status'], 'verified_at' => $r['verified_at'], 'status' => $r['status'], 'created_at' => $r['created_at']];
    }

    private function vaultOrFail(): UniversityVendorVault
    {
        if ($this->vault === null || !$this->vault->isConfigured()) {
            throw UniversityException::conflict('The vendor key (' . UniversityVendorVault::ENV_KEY . ') is not configured on the server, so bank accounts and vendor documents cannot be stored. Please contact support.', 'NOT_CONFIGURED');
        }

        return $this->vault;
    }

    // ------------------------------------------------------------- documents

    /** Multipart: file (PDF / JPEG / PNG, up to 10 MB), doc_type, valid_till? */
    public function uploadDocument(array $actor, int $vendorId, array $input, ?array $file): array
    {
        $this->assertReady($actor);
        $this->requireVendor($actor, $vendorId);
        $vault = $this->vaultOrFail();
        $errors = [];
        $type = $this->choice($input['doc_type'] ?? null, self::DOC_TYPES, 'doc_type', $errors);
        $validTill = ($input['valid_till'] ?? '') === '' || !isset($input['valid_till']) ? null : $this->dateOnly($input['valid_till'], 'valid_till', $errors, 'Valid till');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $upload = $this->uploadedDocument($file);
        $path = $vault->put('docs/' . $vendorId, $upload['content']);
        $row = ['vendor_id' => $vendorId, 'doc_type' => $type, 'file_path' => $path, 'original_name' => $upload['name'], 'mime_type' => $upload['mime'],
            'size_bytes' => strlen($upload['content']), 'sha256' => hash('sha256', $upload['content']), 'valid_till' => $validTill, 'status' => 'pending',
            'uploaded_by' => $actor['id'], 'uploaded_at' => ($this->now)()];
        $id = $this->model->transaction(function () use ($vendorId, $type, $row) {
            $id = $this->model->insertDocument($row);
            if ($type !== 'other') {
                $this->model->supersedeDocuments($vendorId, $type, $id);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $vendorId, [], array_diff_key($row, ['file_path' => 1]), 'Vendor document uploaded');

        return $this->presentDocument($this->model->document($vendorId, (int) $id));
    }

    /** @return array{content:string, name:string, mime:string} */
    public function downloadDocument(array $actor, int $vendorId, int $id): array
    {
        $this->assertReady($actor);
        $this->requireVendor($actor, $vendorId);
        $doc = $id > 0 ? $this->model->document($vendorId, $id) : null;
        if ($doc === null) {
            throw UniversityException::notFound('Document not found.');
        }
        $content = $this->vaultOrFail()->get($doc['file_path'], $doc['sha256']);
        $this->log($actor, 'UPDATE', $vendorId, [], ['document_id' => $id, 'downloaded' => true], 'Vendor document downloaded');

        return ['content' => $content, 'name' => $doc['original_name'], 'mime' => $doc['mime_type']];
    }

    /** {status: accepted|rejected, remarks?} Administrator only. */
    public function reviewDocument(array $actor, int $vendorId, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $this->requireVendor($actor, $vendorId);
        $doc = $id > 0 ? $this->model->document($vendorId, $id) : null;
        if ($doc === null) {
            throw UniversityException::notFound('Document not found.');
        }
        if ($doc['status'] === 'superseded') {
            throw UniversityException::conflict('A newer document of this type was uploaded; review that one.', 'SUPERSEDED');
        }
        $errors = [];
        $status = $this->choice($input['status'] ?? null, ['accepted', 'rejected'], 'status', $errors);
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, $status === 'rejected', 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $vendorId, $id, $status, $remarks, $doc) {
            $this->model->updateDocument($vendorId, $id, ['status' => $status]);
            $this->model->insertVerification(['vendor_id' => $vendorId, 'check_type' => 'documents', 'result' => $status === 'accepted' ? 'pass' : 'fail',
                'reference' => $doc['doc_type'] . ' #' . $id, 'remarks' => $remarks, 'checked_by' => $actor['id'], 'checked_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $vendorId, ['status' => $doc['status']], ['status' => $status, 'document_id' => $id], 'Vendor document reviewed');

        return $this->presentDocument($this->model->document($vendorId, $id));
    }

    /** Checks size and the leading bytes (PDF, JPEG, PNG) instead of trusting the browser. */
    private function uploadedDocument(?array $file): array
    {
        $path = is_array($file) ? (string) ($file['path'] ?? '') : '';
        if ($path === '' || !is_file($path)) {
            throw UniversityException::validation(['file' => 'Attach the file.']);
        }
        $size = (int) filesize($path);
        if ($size <= 0 || $size > self::MAX_DOC_BYTES) {
            throw UniversityException::validation(['file' => 'The file must be between 1 byte and ' . intdiv(self::MAX_DOC_BYTES, 1048576) . ' MB.']);
        }
        $content = (string) file_get_contents($path);
        foreach ([['%PDF-', 'application/pdf'], ["\xFF\xD8\xFF", 'image/jpeg'], ["\x89PNG\r\n\x1A\n", 'image/png']] as [$magic, $mime]) {
            if (str_starts_with($content, $magic)) {
                $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) ($file['name'] ?? 'file')));

                return ['content' => $content, 'name' => mb_substr($name !== '' ? $name : 'file', 0, 150), 'mime' => $mime];
            }
        }
        throw UniversityException::validation(['file' => 'The file must be PDF, JPEG or PNG.']);
    }

    private function presentDocument(array $r): array
    {
        return ['id' => (int) $r['id'], 'doc_type' => $r['doc_type'], 'original_name' => $r['original_name'], 'mime_type' => $r['mime_type'], 'size_bytes' => (int) $r['size_bytes'],
            'valid_till' => $r['valid_till'], 'expired' => $r['valid_till'] !== null && $r['valid_till'] < ($this->today)(), 'status' => $r['status'],
            'uploaded_by' => (int) $r['uploaded_by'], 'uploaded_at' => $r['uploaded_at']];
    }

    // --------------------------------------------------------- verifications

    public function verifications(array $actor, int $vendorId): array
    {
        $this->assertReady($actor);
        $this->requireVendor($actor, $vendorId);

        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'check_type' => $r['check_type'], 'result' => $r['result'], 'reference' => $r['reference'],
            'remarks' => $r['remarks'], 'checked_by' => (int) $r['checked_by'], 'checked_at' => $r['checked_at']], $this->model->verifications($vendorId));
    }

    /** {check_type: pan|gstin|msme|manual, result: pass|fail|warning, reference?, remarks?} Administrator only (e.g. PAN or GSTIN checked on the government portal). */
    public function addVerification(array $actor, int $vendorId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $this->requireVendor($actor, $vendorId);
        $errors = [];
        $data = [
            'check_type' => $this->choice($input['check_type'] ?? null, ['pan', 'gstin', 'msme', 'manual'], 'check_type', $errors),
            'result' => $this->choice($input['result'] ?? null, ['pass', 'fail', 'warning'], 'result', $errors),
            'reference' => $this->text($input['reference'] ?? null, 120, 'reference', $errors, false, 'Reference'),
            'remarks' => $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks'),
        ];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->insertVerification($data + ['vendor_id' => $vendorId, 'checked_by' => $actor['id'], 'checked_at' => ($this->now)()]);
        $this->log($actor, 'CREATE', $vendorId, [], $data, 'Vendor verification recorded');

        return $this->verifications($actor, $vendorId);
    }

    // ------------------------------------------------------------- blacklist

    /** Filters: vendor_id, status */
    public function blacklist(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->refreshBlacklists($actor['branch_id']);
        $clean = [];
        if (($id = $this->positiveInt($filters['vendor_id'] ?? null)) !== null) {
            $clean['vendor_id'] = $id;
        }
        if (in_array($filters['status'] ?? null, self::BLACKLIST_STATUSES, true)) {
            $clean['status'] = $filters['status'];
        }

        return array_map(fn ($r) => $this->presentBlacklist($r), $this->model->blacklist($actor['branch_id'], $clean, $this->unitScope($actor)));
    }

    /** {reason, from_date?, to_date?, order_reference?} Sent to the M4 chain uni_vendor_blacklist. */
    public function requestBlacklist(array $actor, int $vendorId, array $input): array
    {
        $this->assertReady($actor);
        $vendor = $this->requireVendor($actor, $vendorId);
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        if ($vendor['status'] === 'blacklisted' || $this->model->openBlacklistFor($vendorId)) {
            throw UniversityException::conflict('This vendor is already blacklisted or has a blacklist request in approval.', 'ALREADY_BLACKLISTED');
        }
        $errors = [];
        $data = [
            'reason' => $this->text($input['reason'] ?? null, 1000, 'reason', $errors, true, 'Reason'),
            'order_reference' => $this->text($input['order_reference'] ?? null, 120, 'order_reference', $errors, false, 'Order reference'),
            'from_date' => ($input['from_date'] ?? '') === '' || !isset($input['from_date']) ? ($this->today)() : $this->dateOnly($input['from_date'], 'from_date', $errors, 'From date'),
            'to_date' => ($input['to_date'] ?? '') === '' || !isset($input['to_date']) ? null : $this->dateOnly($input['to_date'], 'to_date', $errors, 'To date'),
        ];
        if ($data['from_date'] !== null && $data['to_date'] !== null && $data['to_date'] < $data['from_date']) {
            $errors['to_date'] = 'To date must be on or after the from date.';
        }
        if ($data['to_date'] !== null && $data['to_date'] < ($this->today)()) {
            $errors['to_date'] = 'The period has already ended.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->insertBlacklist($data + ['fk_branchID' => $actor['branch_id'], 'vendor_id' => $vendorId, 'status' => 'in_approval', 'created_by' => $actor['id']]);
        try {
            $this->workflow->submit($actor, ['document_type' => 'uni_vendor_blacklist', 'document_id' => $id, 'org_unit_id' => (int) $vendor['org_unit_id'],
                'document_ref' => 'Blacklist ' . $vendor['vendor_code'] . ' ' . mb_substr((string) $vendor['business_name'], 0, 30)], true);
        } catch (Throwable $e) {
            // Not submitted (e.g. no active chain): the request is withdrawn, not left half-made.
            $this->model->deleteBlacklist($actor['branch_id'], $id);
            throw $e;
        }
        $this->log($actor, 'CREATE', $vendorId, [], $data + ['blacklist_id' => $id], 'Vendor blacklist requested');

        // Open purchase orders (M8) are not cancelled by a blacklisting; the purchase office decides about them.
        return $this->presentBlacklist($this->model->blacklist($actor['branch_id'], ['ids' => [$id]], null)[0])
            + ['open_purchase_orders' => $this->model->openPurchaseOrders($actor['branch_id'], $vendorId)];
    }

    /** {reason} Administrator only: ends an active debarment early. */
    public function liftBlacklist(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $row = $id > 0 ? $this->model->blacklistRow($actor['branch_id'], $id) : null;
        if ($row === null) {
            throw UniversityException::notFound('Blacklist entry not found.');
        }
        if ($row['status'] !== 'active') {
            throw UniversityException::conflict('Only an active debarment can be lifted.', 'NOT_ACTIVE');
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $row, $reason) {
            $this->model->updateBlacklist($actor['branch_id'], $id, ['status' => 'lifted', 'lifted_by' => $actor['id'], 'lifted_at' => ($this->now)(), 'lift_reason' => $reason]);
            $this->restoreIfClear($actor['branch_id'], (int) $row['vendor_id']);
        });
        $this->log($actor, 'UPDATE', (int) $row['vendor_id'], ['status' => 'active'], ['status' => 'lifted', 'blacklist_id' => $id, 'reason' => $reason], 'Vendor blacklist lifted');

        return $this->presentBlacklist($this->model->blacklist($actor['branch_id'], ['ids' => [$id]], null)[0]);
    }

    /**
     * Applies debarments that started and expires those that ended, so the
     * vendor status is right on every read (no cron needed).
     */
    private function refreshBlacklists(int $branchId): void
    {
        $today = ($this->today)();
        $ended = $this->model->endedBlacklists($branchId, $today);
        $debarred = $this->model->debarredVendorIds($branchId, $today);
        $marked = $this->model->blacklistedProfiles($branchId);
        $toMark = array_diff($debarred, $marked);
        $toClear = array_diff($marked, $debarred);
        if ($ended === [] && $toMark === [] && $toClear === []) {
            return;
        }
        $this->model->transaction(function () use ($branchId, $ended, $toMark, $toClear) {
            foreach ($ended as $row) {
                $this->model->updateBlacklist($branchId, (int) $row['id'], ['status' => 'expired']);
            }
            foreach ($toMark as $vendorId) {
                $this->model->updateProfile($branchId, (int) $vendorId, ['status' => 'blacklisted']);
                $this->model->updateVendor($branchId, (int) $vendorId, ['vendor_status' => 'inactive']);
            }
            foreach ($toClear as $vendorId) {
                $this->restoreIfClear($branchId, (int) $vendorId);
            }
        });
    }

    /** A vendor without a debarment in force goes back to approved (or draft if never approved). */
    private function restoreIfClear(int $branchId, int $vendorId): void
    {
        if ($this->model->debarredVendorIds($branchId, ($this->today)(), $vendorId) !== []) {
            return;
        }
        $profile = $this->model->lockProfile($branchId, $vendorId);
        if ($profile === null || $profile['status'] !== 'blacklisted') {
            return;
        }
        $status = $profile['approved_at'] !== null ? 'approved' : 'draft';
        $this->model->updateProfile($branchId, $vendorId, ['status' => $status]);
        $this->model->updateVendor($branchId, $vendorId, ['vendor_status' => $status === 'approved' ? 'active' : 'inactive']);
    }

    private function presentBlacklist(array $r): array
    {
        return ['id' => (int) $r['id'], 'vendor_id' => (int) $r['vendor_id'], 'vendor_code' => $r['vendor_code'] ?? null, 'business_name' => $r['business_name'] ?? null,
            'reason' => $r['reason'], 'order_reference' => $r['order_reference'], 'from_date' => $r['from_date'], 'to_date' => $r['to_date'], 'status' => $r['status'],
            'workflow_instance_id' => $r['workflow_instance_id'] === null ? null : (int) $r['workflow_instance_id'], 'created_at' => $r['created_at'],
            'lifted_at' => $r['lifted_at'], 'lift_reason' => $r['lift_reason']];
    }

    // --------------------------------------------------------------- ratings

    public function ratings(array $actor, int $vendorId): array
    {
        $this->assertReady($actor);
        $this->requireVendor($actor, $vendorId);

        return ['summary' => $this->model->ratingSummary($vendorId), 'ratings' => array_map(static fn ($r) => ['id' => (int) $r['id'], 'source_type' => $r['source_type'],
            'source_id' => $r['source_id'] === null ? null : (int) $r['source_id'], 'quality' => (int) $r['quality'], 'delivery' => (int) $r['delivery'], 'service' => (int) $r['service'],
            'overall' => $r['overall'], 'remarks' => $r['remarks'], 'rated_by' => (int) $r['rated_by'], 'rated_at' => $r['rated_at']], $this->model->ratings($vendorId))];
    }

    /** {quality, delivery, service (1-5 each), remarks?} Manual rating; purchase orders and receipts rate automatically later (M8). */
    public function addRating(array $actor, int $vendorId, array $input): array
    {
        $this->assertReady($actor);
        $vendor = $this->requireVendor($actor, $vendorId);
        if ($vendor['approved_at'] === null) {
            throw UniversityException::conflict('Only a vendor that has been approved can be rated.', 'NOT_APPROVED');
        }
        $errors = [];
        $data = [
            'quality' => $this->intIn($input['quality'] ?? null, 1, 5, 'quality', $errors, false, 'Quality'),
            'delivery' => $this->intIn($input['delivery'] ?? null, 1, 5, 'delivery', $errors, false, 'Delivery'),
            'service' => $this->intIn($input['service'] ?? null, 1, 5, 'service', $errors, false, 'Service'),
            'remarks' => $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks'),
        ];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        // Average with 2 decimals, rounded half up, without floats.
        $data['overall'] = self::unscale(intdiv(($data['quality'] + $data['delivery'] + $data['service']) * 200 + 3, 6), 2);
        $id = $this->model->insertRating($data + ['vendor_id' => $vendorId, 'source_type' => 'manual', 'source_id' => null, 'rated_by' => $actor['id'], 'rated_at' => ($this->now)()]);
        $this->log($actor, 'CREATE', $vendorId, [], $data + ['rating_id' => $id], 'Vendor rated');

        return $this->ratings($actor, $vendorId);
    }

    // ------------------------------------------------------------ complaints

    /** Filters: vendor_id, status */
    public function complaints(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        if (($id = $this->positiveInt($filters['vendor_id'] ?? null)) !== null) {
            $clean['vendor_id'] = $id;
        }
        if (in_array($filters['status'] ?? null, self::COMPLAINT_STATUSES, true)) {
            $clean['status'] = $filters['status'];
        }

        return array_map(fn ($r) => $this->presentComplaint($r), $this->model->complaints($actor['branch_id'], $clean, $this->unitScope($actor)));
    }

    /** {subject, details, severity?} */
    public function addComplaint(array $actor, int $vendorId, array $input): array
    {
        $this->assertReady($actor);
        $this->requireVendor($actor, $vendorId);
        $errors = [];
        $data = [
            'subject' => $this->text($input['subject'] ?? null, 200, 'subject', $errors, true, 'Subject'),
            'details' => $this->text($input['details'] ?? null, 5000, 'details', $errors, true, 'Details'),
            'severity' => $this->choice($input['severity'] ?? null, self::SEVERITIES, 'severity', $errors, 'medium'),
        ];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = (int) $this->model->transaction(function () use ($actor, $vendorId, $data) {
            $no = $this->nextNumber($actor, 'vendor_complaint', self::DEFAULT_COMPLAINT_PATTERN, 'year', fn ($c) => $this->model->complaintNoTaken($actor['branch_id'], $c));

            return $this->model->insertComplaint($data + ['fk_branchID' => $actor['branch_id'], 'vendor_id' => $vendorId, 'complaint_no' => $no, 'status' => 'open',
                'raised_by' => $actor['id'], 'raised_at' => ($this->now)()]);
        });
        $this->log($actor, 'CREATE', $vendorId, [], $data + ['complaint_id' => $id], 'Vendor complaint raised');

        return $this->presentComplaint($this->model->complaints($actor['branch_id'], ['ids' => [$id]], null)[0]);
    }

    /** {status: under_review|resolved|closed, resolution? (required for resolved / closed)} */
    public function updateComplaint(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $rows = $id > 0 ? $this->model->complaints($actor['branch_id'], ['ids' => [$id]], $this->unitScope($actor)) : [];
        if ($rows === []) {
            throw UniversityException::notFound('Complaint not found.');
        }
        $current = $rows[0];
        $errors = [];
        $status = $this->choice($input['status'] ?? null, ['under_review', 'resolved', 'closed'], 'status', $errors);
        $resolution = $this->text($input['resolution'] ?? $current['resolution'], 1000, 'resolution', $errors, in_array($status, ['resolved', 'closed'], true), 'Resolution');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $next = ['open' => ['under_review', 'resolved', 'closed'], 'under_review' => ['resolved', 'closed'], 'resolved' => ['closed', 'under_review'], 'closed' => []];
        if (!in_array($status, $next[$current['status']], true)) {
            throw UniversityException::conflict('A complaint that is ' . str_replace('_', ' ', $current['status']) . ' cannot become ' . str_replace('_', ' ', $status) . '.', 'INVALID_STATUS');
        }
        $data = ['status' => $status, 'resolution' => $resolution];
        if (in_array($status, ['resolved', 'closed'], true) && $current['resolved_at'] === null) {
            $data += ['resolved_by' => $actor['id'], 'resolved_at' => ($this->now)()];
        }
        if ($status === 'under_review') {
            $data += ['resolved_by' => null, 'resolved_at' => null];
        }
        $this->model->updateComplaint($actor['branch_id'], $id, $data);
        $this->log($actor, 'UPDATE', (int) $current['vendor_id'], ['status' => $current['status']], $data + ['complaint_id' => $id], 'Vendor complaint updated');

        return $this->presentComplaint($this->model->complaints($actor['branch_id'], ['ids' => [$id]], null)[0]);
    }

    private function presentComplaint(array $r): array
    {
        return ['id' => (int) $r['id'], 'complaint_no' => $r['complaint_no'], 'vendor_id' => (int) $r['vendor_id'], 'vendor_code' => $r['vendor_code'], 'business_name' => $r['business_name'],
            'subject' => $r['subject'], 'details' => $r['details'], 'severity' => $r['severity'], 'status' => $r['status'], 'resolution' => $r['resolution'],
            'raised_by' => (int) $r['raised_by'], 'raised_at' => $r['raised_at'], 'resolved_at' => $r['resolved_at']];
    }

    // --------------------------------------------------------------- helpers

    /** Next number of a series (created with the default pattern on first use); runs inside the caller's transaction. */
    private function nextNumber(array $actor, string $key, string $defaultPattern, string $defaultScope, callable $taken): string
    {
        $series = $this->model->numberSeries($actor['branch_id'], $key);
        if ($series === null) {
            $this->model->saveNumberSeries($actor['branch_id'], $key, ['pattern' => $defaultPattern, 'seq_scope' => $defaultScope, 'updated_by' => $actor['id']]);
            $series = $this->model->numberSeries($actor['branch_id'], $key);
        }
        $year = substr(($this->today)(), 0, 4);
        $scopeKey = $series['seq_scope'] === 'year' ? 'Y' . $year : 'B';
        for ($try = 0; $try < 50; $try++) {
            $n = $this->model->nextCounter((int) $series['id'], $scopeKey);
            $value = (string) preg_replace_callback('/\{(YYYY|YY|SEQ([3-6]))\}/', static function ($m) use ($year, $n) {
                if ($m[1] === 'YYYY') {
                    return $year;
                }
                if ($m[1] === 'YY') {
                    return substr($year, 2);
                }

                return str_pad((string) $n, (int) $m[2], '0', STR_PAD_LEFT);
            }, (string) $series['pattern']);
            if (!$taken($value)) {
                return $value;
            }
        }
        throw UniversityException::conflict('Could not find a free number for ' . $key . '. Check the number pattern.', 'NUMBER_EXHAUSTED');
    }

    /** Text stored in the existing vendor table, which is latin1: other scripts would be saved as "?". */
    private function latinText($value, int $max, string $field, array &$errors, bool $required, string $label): ?string
    {
        $text = $this->text($value, $max, $field, $errors, $required, $label);
        if ($text !== null && preg_match('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{00FF}]/u', $text)) {
            $errors[$field] = $label . ' must use English letters (the vendor master cannot store other scripts).';

            return null;
        }

        return $text;
    }

    private function normalGstin($value): string
    {
        return is_scalar($value) ? strtoupper(str_replace(' ', '', trim((string) $value))) : '';
    }

    private function dateOnly($value, string $field, array &$errors, string $label): ?string
    {
        $text = is_string($value) ? trim($value) : '';
        $date = DateTime::createFromFormat('!Y-m-d', $text);
        if ($date === false || $date->format('Y-m-d') !== $text) {
            $errors[$field] = $label . ' must be a date (YYYY-MM-DD).';

            return null;
        }

        return $text;
    }

    private function assertReady(array $actor): void
    {
        if (!$this->model->isAvailable()) {
            throw new UniversityException(503, 'Vendor management is not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('University vendor management is only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
    }

    private function assertAdmin(array $actor): void
    {
        if (empty($actor['is_admin'])) {
            throw new UniversityException(403, 'Only the university administrator can do this.', 'FORBIDDEN');
        }
    }

    /** @return list<int>|null null = every unit (administrator) */
    private function unitScope(array $actor): ?array
    {
        return !empty($actor['is_admin']) ? null : $this->scopes->unitIdsFor($actor['branch_id'], $actor['id']);
    }

    private function assertInScope(array $actor, int $orgUnitId): void
    {
        $units = $this->unitScope($actor);
        if ($units !== null && !in_array($orgUnitId, $units, true)) {
            throw new UniversityException(403, 'This vendor belongs to a unit outside your scope.', 'FORBIDDEN');
        }
    }

    private function log(array $actor, string $action, int $id, array $old, array $new, string $remarks): void
    {
        if ($this->audit === null) {
            return;
        }
        try {
            ($this->audit)(['user_id' => $actor['id'], 'user_type' => !empty($actor['is_admin']) ? 'admin' : 'staff', 'module' => 'UniversityVendors', 'action_type' => $action, 'record_id' => $id, 'old_data' => $old, 'new_data' => $new, 'remarks' => $remarks]);
        } catch (Throwable $e) {
            log_message('error', 'University vendors audit: ' . $e->getMessage());
        }
    }
}
