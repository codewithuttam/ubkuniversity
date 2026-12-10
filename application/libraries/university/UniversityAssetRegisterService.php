<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityAssetSupport.php';

/**
 * M11 asset register (design docs/university/E5_M11_Fixed_Assets_Design.html,
 * M11-Q1 to Q4, Q6, Q10): settings and going live, capitalisation rules per
 * category, the queue of capital GRN lines (filled by the M8b acceptance hook)
 * and registration from it, the opening register (new opening assets and the
 * school assets taken over), donated assets, the university view of an asset,
 * and moves between units, funds, projects, locations and custodians.
 */
class UniversityAssetRegisterService
{
    use UniversityAssetSupport;

    public const METHODS = ['slm', 'wdv'];
    private const ROLE = '/^[a-z][a-z0-9_]{1,39}$/';
    private const OLD_METHOD = ['slm' => 'straight_line', 'wdv' => 'written_down_value'];

    private string $auditModule = 'UniversityAssets';
    private $model;
    private ?UniversityScopeService $scopes;
    /** @var callable|null */
    private $poster;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $poster = null, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->poster = $poster;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    // ================================================================ settings

    public function options(array $actor): array
    {
        $this->assertReady($actor);
        $s = $this->astSettingsRow($actor['branch_id']);

        return ['settings' => ['is_live' => (int) $s['is_live'] === 1, 'opening_date' => $s['opening_date'], 'expiry_alert_days' => (int) $s['expiry_alert_days'], 'live_at' => $s['live_at']],
            'methods' => self::METHODS, 'sources' => ['grn', 'opening', 'takeover', 'donation'], 'statuses' => ['awaiting_invoice', 'in_use', 'condemned', 'disposed'],
            'contract_kinds' => ['warranty', 'amc', 'insurance'], 'condemnation_grounds' => ['beyond_repair', 'obsolete', 'lost', 'life_over', 'other'],
            'write_off_reasons' => ['damaged', 'expired', 'obsolete', 'lost', 'scrapped', 'other'],
            'posting' => ['uni_ast_depreciation / posted' => 'expense and accumulated depreciation roles of the category rules',
                'uni_ast_disposal / posted' => 'cost and accumulated depreciation roles of the category rules, depreciation_expense roles, sale_proceeds, disposal_loss, disposal_gain',
                'uni_ast_donation / posted' => 'cost role of the category rule, donated_asset_reserve'],
            'you' => ['asset_officer' => $this->isAssetOfficer($actor), 'finance' => $this->isFinance($actor)]];
    }

    /** {opening_date?, expiry_alert_days?} Finance office; the opening date is fixed once live. */
    public function saveSettings(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $row = [];
        if (array_key_exists('opening_date', $input)) {
            if ($this->isAstLive($branch)) {
                throw UniversityException::conflict('Fixed assets are live; the opening date cannot change.', 'ASSETS_LIVE');
            }
            $row['opening_date'] = $this->date($input['opening_date'], 'opening_date', $errors, true, 'Opening date');
        }
        if (array_key_exists('expiry_alert_days', $input)) {
            $days = filter_var($input['expiry_alert_days'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
            $days === false ? $errors['expiry_alert_days'] = 'Days between 1 and 365.' : $row['expiry_alert_days'] = $days;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $old = $this->astSettingsRow($branch);
        $this->model->saveAstSettings($branch, $row + ['updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $branch, $old, $row, 'Asset settings saved');

        return $this->options($actor)['settings'];
    }

    /** Finance office. Refused while assets are not taken over or categories in use have no rule. */
    public function goLive(array $actor): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch) {
            $s = $this->model->lockAstSettings($branch);
            if ((int) $s['is_live'] === 1) {
                throw UniversityException::conflict('Fixed assets are already live.', 'ASSETS_LIVE');
            }
            $problems = [];
            if ($s['opening_date'] === null) {
                $problems[] = 'Set the opening date.';
            }
            if (($n = $this->model->countUnprofiled($branch)) > 0) {
                $problems[] = $n . ' existing asset(s) are not taken over yet.';
            }
            if (($missing = $this->model->categoriesWithoutRule($branch)) !== []) {
                $problems[] = 'No capitalisation rule for: ' . implode(', ', array_column($missing, 'name')) . '.';
            }
            if ($problems !== []) {
                throw UniversityException::conflict(implode(' ', $problems), 'NOT_READY');
            }
            $this->model->saveAstSettings($branch, ['is_live' => 1, 'live_by' => $actor['id'], 'live_at' => ($this->now)(), 'updated_by' => $actor['id']]);
        });
        $this->log($actor, 'UPDATE', $branch, ['is_live' => 0], ['is_live' => 1], 'University fixed assets switched on');

        return $this->options($actor)['settings'];
    }

    // =========================================================== category rules

    public function categories(array $actor): array
    {
        $this->assertReady($actor);

        return array_map(static fn ($c) => ['id' => (int) $c['id'], 'name' => $c['name'], 'code' => $c['code'], 'status' => $c['status'], 'asset_count' => (int) $c['asset_count'],
            'rule' => $c['method'] === null ? null : ['threshold' => $c['threshold'], 'method' => $c['method'], 'life_years' => $c['life_years'], 'rate_pct' => $c['rate_pct'],
                'residual_pct' => $c['residual_pct'], 'cost_role' => $c['cost_role'], 'accdep_role' => $c['accdep_role'], 'expense_role' => $c['expense_role']]], $this->model->assetCategories($actor['branch_id']));
    }

    /** {threshold, method: slm|wdv, life_years (slm), rate_pct (wdv), residual_pct?, cost_role?, accdep_role?, expense_role?} Finance office. Assets keep the rule they were capitalised with. */
    public function saveRule(array $actor, int $categoryId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        if ($this->model->assetCategory($branch, $categoryId) === null) {
            throw UniversityException::notFound('Category not found.');
        }
        $errors = [];
        $method = $input['method'] ?? null;
        if (!in_array($method, self::METHODS, true)) {
            $errors['method'] = 'Method: slm (straight line) or wdv (written-down value).';
        }
        $threshold = self::moneyOrZero($input['threshold'] ?? null);
        if ($threshold === null) {
            $errors['threshold'] = 'Threshold: an amount of 0 or more.';
        }
        $row = ['fk_branchID' => $branch, 'method' => $method, 'threshold' => $threshold === null ? null : self::rupees($threshold), 'life_years' => null, 'rate_pct' => null, 'residual_pct' => '0.00'];
        if ($method === 'slm') {
            $life = is_numeric($input['life_years'] ?? null) ? round((float) $input['life_years'], 2) : 0.0;
            $life > 0 && $life <= 100 ? $row['life_years'] = sprintf('%.2f', $life) : $errors['life_years'] = 'Useful life: more than 0 and up to 100 years.';
            $res = is_numeric($input['residual_pct'] ?? 0) ? round((float) ($input['residual_pct'] ?? 0), 2) : -1.0;
            $res >= 0 && $res < 100 ? $row['residual_pct'] = sprintf('%.2f', $res) : $errors['residual_pct'] = 'Residual value: 0 to less than 100 %.';
        } elseif ($method === 'wdv') {
            $rate = is_numeric($input['rate_pct'] ?? null) ? round((float) $input['rate_pct'], 2) : 0.0;
            $rate > 0 && $rate <= 100 ? $row['rate_pct'] = sprintf('%.2f', $rate) : $errors['rate_pct'] = 'Rate: more than 0 and up to 100 % a year.';
        }
        foreach (['cost_role' => 'asset_cost', 'accdep_role' => 'accumulated_depreciation', 'expense_role' => 'depreciation_expense'] as $key => $default) {
            $value = is_string($input[$key] ?? null) && $input[$key] !== '' ? $input[$key] : $default;
            preg_match(self::ROLE, $value) ? $row[$key] = $value : $errors[$key] = 'Role: lower-case letters, digits and _.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $old = $this->model->categoryRule($categoryId) ?? [];
        $this->model->saveCategoryRule($categoryId, $row + ['updated_by' => $actor['id']]);
        $this->log($actor, $old === [] ? 'CREATE' : 'UPDATE', $categoryId, $old, $row, 'Capitalisation rule saved');

        return array_values(array_filter($this->categories($actor), static fn ($c) => $c['id'] === $categoryId))[0];
    }

    // ================================================================== queue

    /**
     * M8b acceptance hook (M11-Q3): when M11 is live, capital lines (catalogue or goods) of an accepted GRN go to the
     * asset queue instead of store stock. Returns the order line ids taken. Runs in the acceptance transaction.
     */
    public function receiveGrn(array $actor, array $receipt, array $grnLines, string $acceptedOn): array
    {
        if (!$this->model->isAvailable() || !$this->isAstLive($actor['branch_id'])) {
            return [];
        }
        $taken = [];
        foreach ($grnLines as $l) {
            $qty = intdiv(self::dbMilli($l['accepted_quantity']), 1000);
            if (($l['item_class'] ?? '') !== 'capital' || $l['line_kind'] === 'service' || $qty <= 0) {
                continue;
            }
            $this->model->insertQueue(['fk_branchID' => $actor['branch_id'], 'receipt_line_id' => (int) $l['id'], 'order_line_id' => (int) $l['order_line_id'], 'accepted_on' => $acceptedOn, 'quantity' => $qty]);
            $taken[] = (int) $l['order_line_id'];
        }

        return $taken;
    }

    /** Filters: open (1). Asset officer and finance office. */
    public function queue(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        if (!$this->isAssetOfficer($actor) && !$this->isFinance($actor)) {
            throw new UniversityException(403, 'Only the asset officer or the finance office can see the asset queue.', 'FORBIDDEN');
        }

        return array_map(static fn ($q) => ['id' => (int) $q['id'], 'grn_no' => $q['grn_no'], 'receipt_id' => (int) $q['receipt_id'], 'po_no' => $q['po_no'], 'order_id' => (int) $q['order_id'],
            'vendor_name' => $q['vendor_name'], 'order_line_id' => (int) $q['order_line_id'], 'description' => $q['description'], 'unit_name' => $q['unit_name'], 'accepted_on' => $q['accepted_on'],
            'quantity' => (int) $q['quantity'], 'registered' => (int) $q['registered'], 'waiting' => (int) $q['quantity'] - (int) $q['registered']],
            $this->model->queue($actor['branch_id'], !empty($filters['open']) ? ['open' => 1] : []));
    }

    /**
     * {asset_category_id, asset_type_id?, put_to_use_date?, units: [{serial_number?, asset_name?, location_id?, custodian_staff_id?}] | count,
     *  org_unit_id? cost_centre_id? fund_id? budget_head_id? project_id? (default: the requisition line), model_number?, manufacturer?, warranty_months?}
     * Asset officer; one assets row per unit, cost from the order until the invoice is approved.
     */
    public function register(array $actor, int $queueId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAssetOfficer($actor);
        $branch = $actor['branch_id'];
        $this->assertAstLive($branch);
        $ids = $this->model->transaction(function () use ($actor, $branch, $queueId, $input) {
            $this->model->lockAstSettings($branch);
            $q = $this->model->lockQueue($queueId);
            if ($q === null || (int) $q['fk_branchID'] !== $branch) {
                throw UniversityException::notFound('Queue line not found.');
            }
            $waiting = (int) $q['quantity'] - (int) $q['registered'];
            $errors = [];
            $units = $this->unitsInput($input, $waiting, $errors);
            $categoryId = self::id($input['asset_category_id'] ?? null);
            if ($categoryId === null) {
                $errors['asset_category_id'] = 'Choose the asset category.';
            }
            $put = $this->date($input['put_to_use_date'] ?? $q['accepted_on'], 'put_to_use_date', $errors, true, 'Put-to-use date');
            if ($put !== null && ($put < $q['accepted_on'] || $put > ($this->today)())) {
                $errors['put_to_use_date'] = 'From the acceptance date (' . $q['accepted_on'] . ') to today.';
            }
            $tags = $this->assetTags($branch, $input, $this->model->orderLineTags((int) $q['order_line_id']) ?? [], $put ?? $q['accepted_on'], $errors);
            $months = $input['warranty_months'] ?? null;
            if ($months !== null && $months !== '' && filter_var($months, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 120]]) === false) {
                $errors['warranty_months'] = 'Warranty: 1 to 120 months.';
            }
            $typeId = self::id($input['asset_type_id'] ?? null);
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $rule = $this->requireRule($branch, $categoryId);
            $ol = $this->model->orderLineCosts([(int) $q['order_line_id']])[(int) $q['order_line_id']];
            $unitCost = self::mulDiv(self::dbPaise($ol['budget_amount']), 1000, max(1, self::dbMilli($ol['quantity'])));
            $line = array_values(array_filter($this->model->queue($branch, ['ids' => [$queueId]])))[0];
            $made = [];
            foreach ($units as $n => $u) {
                $made[] = $this->createAsset($actor, $branch, [
                    'asset_category_id' => $categoryId, 'asset_type_id' => $typeId, 'asset_name' => $u['asset_name'] ?? mb_substr($line['description'], 0, 200), 'serial_number' => $u['serial_number'],
                    'model_number' => $input['model_number'] ?? null, 'manufacturer' => $input['manufacturer'] ?? null, 'location_id' => $u['location_id'], 'vendor_id' => (int) $line['vendor_id'],
                    'purchase_date' => $q['accepted_on'], 'description' => 'GRN ' . $line['grn_no'] . ', ' . $line['po_no'],
                ], ['source' => 'grn', 'status' => 'awaiting_invoice', 'acquired_on' => $q['accepted_on'], 'put_to_use_date' => $put, 'cost' => $unitCost, 'cost_fixed' => 0,
                    'custodian_staff_id' => $u['custodian_staff_id'], 'receipt_line_id' => (int) $q['receipt_line_id'], 'order_line_id' => (int) $q['order_line_id']], $tags, $rule, 'registered',
                    ['grn' => $line['grn_no'], 'po' => $line['po_no']], "units.$n.");
            }
            $this->model->addRegistered($queueId, count($made));
            if ($months !== null && $months !== '') {
                $end = self::addDays((new DateTimeImmutable($put))->modify('+' . (int) $months . ' month')->format('Y-m-d'), -1);
                $contractId = $this->model->insertContract(['fk_branchID' => $branch, 'contract_kind' => 'warranty', 'vendor_id' => (int) $line['vendor_id'], 'party_name' => mb_substr((string) $line['vendor_name'], 0, 200),
                    'reference_no' => $line['po_no'], 'start_date' => $put, 'end_date' => $end, 'remarks' => 'From GRN ' . $line['grn_no'], 'created_by' => $actor['id']]);
                $this->model->replaceContractAssets($contractId, $made);
                foreach ($made as $assetId) {
                    $this->model->updateAssetRow($assetId, ['warranty_start_date' => $put, 'warranty_end_date' => $end]);
                }
            }
            $this->fixCosts($actor, $branch, [(int) $q['order_line_id']]);

            return $made;
        });
        $this->log($actor, 'CREATE', $queueId, [], ['assets' => $ids], 'Assets registered from GRN queue');

        return array_map(fn ($id) => $this->presentAsset($this->model->asset($branch, $id)), $ids);
    }

    /** Fixes the cost of every asset whose invoice has been approved since (asset officer or finance office). */
    public function fixCostsNow(array $actor): array
    {
        $this->assertReady($actor);
        if (!$this->isAssetOfficer($actor) && !$this->isFinance($actor)) {
            throw new UniversityException(403, 'Only the asset officer or the finance office can do this.', 'FORBIDDEN');
        }
        $branch = $actor['branch_id'];
        $n = $this->model->transaction(function () use ($actor, $branch) {
            $this->model->lockAstSettings($branch);

            return $this->fixCosts($actor, $branch, $this->model->orderLinesAwaitingInvoice($branch));
        });

        return ['fixed' => $n];
    }

    // ======================================================= opening register

    /**
     * {asset_category_id, asset_name, cost, opening_depreciation, put_to_use_date, tags..., serial_number?, location_id?, custodian_staff_id?, model_number?, manufacturer?, dead_stock_page?}
     * Finance office, before going live: an asset owned before M11, depreciated up to the opening date. No posting.
     */
    public function createOpening(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $opening = $this->openingDate($branch);
        $errors = [];
        [$asset, $profile, $tags, $rule] = $this->manualInput($branch, $input, $opening, $errors, true);
        $id = $this->model->transaction(function () use ($actor, $branch, $asset, $profile, $tags, $rule, $opening) {
            $this->model->lockAstSettings($branch);

            return $this->createAsset($actor, $branch, $asset, $profile + ['source' => 'opening', 'status' => 'in_use', 'cost_fixed' => 1,
                'acquired_on' => $profile['put_to_use_date'], 'depreciated_to' => $opening], $tags, $rule, 'opening', ['opening_date' => $opening]);
        });
        $this->log($actor, 'CREATE', $id, [], ['cost' => self::rupees($profile['cost']), 'opening_depreciation' => self::rupees($profile['opening_depreciation'])], 'Opening asset');

        return $this->presentAsset($this->model->asset($branch, $id));
    }

    /** {cost?, opening_depreciation?, put_to_use_date?, tags..., custodian_staff_id?, dead_stock_page?} Finance office, before going live: an existing school asset. */
    public function takeOver(array $actor, int $assetId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $opening = $this->openingDate($branch);
        $a = $this->requireAsset($branch, $assetId, 'asset_id', false);
        if ($a['source'] !== null) {
            throw UniversityException::conflict('Asset ' . $a['asset_code'] . ' is already taken over.', 'ALREADY_TAKEN_OVER');
        }
        if ($a['asset_status'] === 'disposed') {
            throw UniversityException::conflict('Asset ' . $a['asset_code'] . ' is disposed; nothing to take over.', 'INVALID_STATUS');
        }
        $input += ['asset_category_id' => (int) $a['asset_category_id'], 'cost' => $a['purchase_price'], 'put_to_use_date' => $a['purchase_date'],
            'opening_depreciation' => self::rupees(max(0, self::dbPaise($a['purchase_price']) - self::dbPaise($a['current_value'])))];
        $input['asset_category_id'] = (int) $a['asset_category_id'];
        $errors = [];
        [, $profile, $tags, $rule] = $this->manualInput($branch, $input, $opening, $errors, false);
        $this->model->transaction(function () use ($actor, $branch, $a, $profile, $tags, $rule, $opening) {
            $this->model->lockAstSettings($branch);
            $this->model->lockAssets($branch, [(int) $a['id']]);
            if ($this->model->asset($branch, (int) $a['id'])['source'] !== null) {
                throw UniversityException::conflict('Asset ' . $a['asset_code'] . ' is already taken over.', 'ALREADY_TAKEN_OVER');
            }
            $this->insertProfile($actor, $branch, (int) $a['id'], $profile + ['source' => 'takeover', 'status' => 'in_use', 'cost_fixed' => 1, 'acquired_on' => $profile['put_to_use_date'],
                'depreciated_to' => $opening], $tags, $rule);
            $this->model->updateAssetRow((int) $a['id'], ['depreciation_method' => self::OLD_METHOD[$rule['method']], 'useful_life_years' => $rule['life_years'] ?? 0, 'depreciation_rate' => $rule['rate_pct'] ?? 0]);
            $this->model->addEvent($branch, (int) $a['id'], 'taken_over', $opening, ['cost' => self::rupees($profile['cost']), 'opening_depreciation' => self::rupees($profile['opening_depreciation'])], (int) $actor['id']);
        });
        $this->log($actor, 'UPDATE', (int) $a['id'], [], ['cost' => self::rupees($profile['cost']), 'opening_depreciation' => self::rupees($profile['opening_depreciation'])], 'School asset taken over');

        return $this->presentAsset($this->model->asset($branch, (int) $a['id']));
    }

    /**
     * {asset_category_id, asset_name, cost (fair value), donor_name, received_on, put_to_use_date?, tags..., serial_number?, location_id?, custodian_staff_id?}
     * Finance office: posted as Dr asset cost, Cr donated_asset_reserve.
     */
    public function createDonation(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $received = $this->date($input['received_on'] ?? null, 'received_on', $errors, true, 'Date received');
        if ($received !== null && $received > ($this->today)()) {
            $errors['received_on'] = 'The date received cannot be in the future.';
        }
        $donor = $this->text($input['donor_name'] ?? null, 200, 'donor_name', $errors, true, 'Donor');
        $input += ['put_to_use_date' => $received];
        [$asset, $profile, $tags, $rule] = $this->manualInput($branch, ['opening_depreciation' => '0'] + $input, null, $errors, true, $received);
        if ($profile['cost'] <= 0) {
            throw UniversityException::validation(['cost' => 'Fair value must be more than 0.']);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $asset, $profile, $tags, $rule, $received, $donor) {
            $this->model->lockAstSettings($branch);
            $id = $this->createAsset($actor, $branch, $asset + ['purchase_date' => $received, 'description' => 'Donated by ' . $donor], $profile + ['source' => 'donation', 'status' => 'in_use',
                'cost_fixed' => 1, 'acquired_on' => $received, 'donor_name' => $donor], $tags, $rule, 'donated', ['donor' => $donor]);
            $lineTags = $tags;
            $posting = $this->adapter()->post($actor, ['source_module' => 'uni_ast_donation', 'document_id' => $id, 'event' => 'posted', 'date' => $received,
                'narration' => 'Donated asset ' . $asset['asset_name'] . ' from ' . $donor, 'lines' => [
                    ['role' => $rule['cost_role'], 'entry_type' => 'Dr', 'amount' => self::rupees($profile['cost']), 'tags' => $lineTags],
                    ['role' => 'donated_asset_reserve', 'entry_type' => 'Cr', 'amount' => self::rupees($profile['cost']), 'tags' => $lineTags]]]);
            $this->model->updateProfile($id, ['donation_posting_id' => $posting['posting_id']]);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['cost' => self::rupees($profile['cost']), 'donor' => $donor], 'Donated asset');

        return $this->presentAsset($this->model->asset($branch, $id));
    }

    // ================================================================= assets

    /** Filters: status, category_id, location_id, org_unit_id, fund_id, project_id, custodian_staff_id, taken_over (0/1), q. */
    public function assets(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        foreach (['status', 'q'] as $key) {
            if (is_string($filters[$key] ?? null) && $filters[$key] !== '') {
                $where[$key] = $filters[$key];
            }
        }
        foreach (['category_id', 'location_id', 'fund_id', 'project_id', 'custodian_staff_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }
        if (isset($filters['taken_over']) && $filters['taken_over'] !== '' && $filters['taken_over'] !== null) {
            $where['profiled'] = self::flag($filters['taken_over']);
        }
        $units = $this->visibleUnits($actor);
        if (($u = self::id($filters['org_unit_id'] ?? null)) !== null) {
            $units = $units === null ? [$u] : array_values(array_intersect($units, [$u]));
        }
        if ($units !== null) {
            $where['org_unit_ids'] = $units;
        }

        return array_map(fn ($a) => $this->presentAsset($a), $this->model->assets($actor['branch_id'], $where));
    }

    public function asset(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $a = $this->requireAsset($actor['branch_id'], $id, 'asset_id', false);
        if ($a['source'] === null ? !($this->isAssetOfficer($actor) || $this->isFinance($actor)) : !$this->canSeeAsset($actor, $a)) {
            throw UniversityException::notFound('Asset not found.');
        }
        $out = $this->presentAsset($a);
        if ($a['source'] !== null) {
            $out['events'] = array_map(static fn ($e) => ['event' => $e['event'], 'event_date' => $e['event_date'], 'details' => json_decode((string) $e['details'], true), 'actor_id' => (int) $e['actor_id'],
                'at' => $e['created_at']], $this->model->assetEvents($id));
            $out['moves'] = array_map(fn ($m) => $this->presentMove($m), $this->model->moves($actor['branch_id'], ['asset_id' => $id]));
            $out['contracts'] = array_map(static fn ($c) => ['id' => (int) $c['id'], 'contract_kind' => $c['contract_kind'], 'party_name' => $c['party_name'], 'reference_no' => $c['reference_no'],
                'start_date' => $c['start_date'], 'end_date' => $c['end_date'], 'status' => $c['status']], $this->model->contracts($actor['branch_id'], ['asset_id' => $id]));
            $out['depreciation'] = array_map(static fn ($d) => ['run_id' => $d['run_id'] === null ? null : (int) $d['run_id'], 'disposal_id' => $d['disposal_id'] === null ? null : (int) $d['disposal_id'],
                'from_date' => $d['from_date'], 'to_date' => $d['to_date'], 'days' => (int) $d['days'], 'amount' => $d['amount'], 'org_unit_code' => $d['org_unit_code']], $this->model->depLines(['asset_id' => $id]));
        }

        return $out;
    }

    /** {asset_name?, serial_number?, model_number?, manufacturer?, condition_status?, dead_stock_page?, method?, life_years?, rate_pct?} Asset officer; method only before the first depreciation. */
    public function updateAsset(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAssetOfficer($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch, $id, $input) {
            $this->model->lockAstSettings($branch);
            $a = $this->model->lockAssets($branch, [$id])[$id] ?? null;
            if ($a === null || $a['source'] === null) {
                throw UniversityException::notFound('Asset not found.');
            }
            if ($a['status'] === 'disposed') {
                throw UniversityException::conflict('A disposed asset cannot be changed.', 'INVALID_STATUS');
            }
            $errors = [];
            $assetRow = [];
            $profile = [];
            foreach (['asset_name' => 200, 'model_number' => 150, 'manufacturer' => 150] as $key => $max) {
                if (array_key_exists($key, $input)) {
                    $assetRow[$key] = $this->text($input[$key], $max, $key, $errors, $key === 'asset_name', ucfirst(str_replace('_', ' ', $key)));
                }
            }
            if (array_key_exists('serial_number', $input)) {
                $serial = $this->text($input['serial_number'], 150, 'serial_number', $errors, false, 'Serial number');
                if ($serial !== null && $this->model->assetSerialTaken($branch, $serial, $id)) {
                    $errors['serial_number'] = 'Serial number ' . $serial . ' is on another asset.';
                }
                $assetRow['serial_number'] = $serial;
            }
            if (array_key_exists('condition_status', $input)) {
                in_array($input['condition_status'], ['new', 'good', 'fair', 'poor', 'damaged'], true) ? $assetRow['condition_status'] = $input['condition_status']
                    : $errors['condition_status'] = 'Condition: new, good, fair, poor or damaged.';
            }
            if (array_key_exists('dead_stock_page', $input)) {
                $profile['dead_stock_page'] = $this->text($input['dead_stock_page'], 40, 'dead_stock_page', $errors, false, 'Dead stock page');
            }
            if (array_key_exists('method', $input) || array_key_exists('life_years', $input) || array_key_exists('rate_pct', $input)) {
                if ($this->model->depLines(['asset_id' => $id]) !== [] || $a['source'] === 'opening' || $a['source'] === 'takeover') {
                    throw UniversityException::conflict('The method is fixed once the asset has been depreciated (or taken over with depreciation).', 'METHOD_LOCKED');
                }
                $method = $input['method'] ?? $a['method'];
                if ($method === 'slm') {
                    $life = round((float) ($input['life_years'] ?? $a['life_years'] ?? 0), 2);
                    $life > 0 && $life <= 100 ? $profile += ['method' => 'slm', 'life_years' => sprintf('%.2f', $life), 'rate_pct' => null] : $errors['life_years'] = 'Useful life: more than 0 and up to 100 years.';
                } elseif ($method === 'wdv') {
                    $rate = round((float) ($input['rate_pct'] ?? $a['rate_pct'] ?? 0), 2);
                    $rate > 0 && $rate <= 100 ? $profile += ['method' => 'wdv', 'rate_pct' => sprintf('%.2f', $rate), 'life_years' => null, 'residual_value' => '0.00'] : $errors['rate_pct'] = 'Rate: more than 0 and up to 100 %.';
                } else {
                    $errors['method'] = 'Method: slm or wdv.';
                }
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            if (isset($profile['method'])) {
                $assetRow += ['depreciation_method' => self::OLD_METHOD[$profile['method']], 'useful_life_years' => $profile['life_years'] ?? 0, 'depreciation_rate' => $profile['rate_pct'] ?? 0];
            }
            if ($assetRow !== []) {
                $this->model->updateAssetRow($id, $assetRow);
            }
            if ($profile !== []) {
                $this->model->updateProfile($id, $profile);
            }
            $this->model->addEvent($branch, $id, 'updated', ($this->today)(), $assetRow + $profile, (int) $actor['id']);
        });
        $this->log($actor, 'UPDATE', $id, [], $input, 'Asset updated');

        return $this->presentAsset($this->model->asset($branch, $id));
    }

    // ================================================================== moves

    /** Filters: status, asset_id. */
    public function moves(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        if (is_string($filters['status'] ?? null) && $filters['status'] !== '') {
            $where['status'] = $filters['status'];
        }
        if (($v = self::id($filters['asset_id'] ?? null)) !== null) {
            $where['asset_id'] = $v;
        }
        if (($units = $this->visibleUnits($actor)) !== null) {
            $where['org_unit_ids'] = $units;
        }

        return array_map(fn ($m) => $this->presentMove($m), $this->model->moves($actor['branch_id'], $where));
    }

    /**
     * {move_date, reason, to_org_unit_id?, to_cost_centre_id?, to_fund_id?, to_budget_head_id?, to_project_id?, to_location_id?, to_custodian_id?}
     * Asset officer, or staff of the asset's unit. A move to another unit by anyone but the asset officer waits for the receiving unit.
     */
    public function createMove(array $actor, int $assetId, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $id = $this->model->transaction(function () use ($actor, $branch, $assetId, $input) {
            $this->model->lockAstSettings($branch);
            $a = $this->model->lockAssets($branch, [$assetId])[$assetId] ?? null;
            if ($a === null || $a['source'] === null || !$this->canSeeAsset($actor, $a)) {
                throw UniversityException::notFound('Asset not found.');
            }
            if (!$this->isAssetOfficer($actor) && !in_array((int) $a['org_unit_id'], $this->scopeUnits($actor), true)) {
                throw new UniversityException(403, 'Only the asset officer or the unit holding the asset can move it.', 'FORBIDDEN');
            }
            if ($a['status'] === 'disposed') {
                throw UniversityException::conflict('A disposed asset cannot be moved.', 'INVALID_STATUS');
            }
            if ($this->model->pendingMoveOf($assetId) !== null) {
                throw UniversityException::conflict('A move of this asset is waiting to be accepted.', 'MOVE_PENDING');
            }
            $errors = [];
            $date = $this->date($input['move_date'] ?? ($this->today)(), 'move_date', $errors, true, 'Move date');
            $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
            $this->checkMoveDate($a, $date, $errors);
            $tagInput = [];
            foreach (self::$AST_TAGS as $column) {
                if (array_key_exists('to_' . $column, $input)) {
                    $tagInput[$column] = $input['to_' . $column];
                }
            }
            $to = $this->assetTags($branch, $tagInput, $a, $date ?? ($this->today)(), $errors, 'to_');
            $location = array_key_exists('to_location_id', $input) ? self::id($input['to_location_id']) : ($a['location_id'] === null ? null : (int) $a['location_id']);
            if ($location !== null && $this->model->location($branch, $location) === null) {
                $errors['to_location_id'] = 'Choose a location of this institution.';
            }
            $custodian = array_key_exists('to_custodian_id', $input) ? self::id($input['to_custodian_id']) : ($a['custodian_staff_id'] === null ? null : (int) $a['custodian_staff_id']);
            if ($custodian !== null && (($s = $this->model->staffBasic($branch, $custodian)) === null || $s['status'] !== 'Active')) {
                $errors['to_custodian_id'] = 'Choose active staff of this institution.';
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $row = ['fk_branchID' => $branch, 'asset_id' => $assetId, 'move_date' => $date, 'reason' => $reason, 'requested_by' => $actor['id'],
                'from_location_id' => $a['location_id'], 'to_location_id' => $location, 'from_custodian_id' => $a['custodian_staff_id'], 'to_custodian_id' => $custodian];
            foreach (self::$AST_TAGS as $column) {
                $row['from_' . $column] = $a[$column];
                $row['to_' . $column] = $to[$column];
            }
            $same = true;
            foreach (['org_unit_id', 'cost_centre_id', 'fund_id', 'budget_head_id', 'project_id', 'location_id', 'custodian_id'] as $c) {
                $same = $same && (string) ($row['from_' . $c] ?? '') === (string) ($row['to_' . $c] ?? '');
            }
            if ($same) {
                throw UniversityException::validation(['to_org_unit_id' => 'Nothing changes: give the new unit, fund, project, location or custodian.']);
            }
            $id = $this->model->insertMove($row);
            if ((int) $row['to_org_unit_id'] === (int) $row['from_org_unit_id'] || $this->isAssetOfficer($actor)) {
                $this->applyMove($actor, $branch, $id);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $input, 'Asset move');

        return $this->presentMove($this->model->move($branch, $id));
    }

    /** Asset officer, or staff of the receiving unit. */
    public function acceptMove(array $actor, int $id): array
    {
        return $this->decideMove($actor, $id, 'accepted');
    }

    public function rejectMove(array $actor, int $id): array
    {
        return $this->decideMove($actor, $id, 'rejected');
    }

    /** The person who asked, or the asset officer. */
    public function cancelMove(array $actor, int $id): array
    {
        return $this->decideMove($actor, $id, 'cancelled');
    }

    private function decideMove(array $actor, int $id, string $to): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch, $id, $to) {
            $this->model->lockAstSettings($branch);
            $m = $this->model->move($branch, $id);
            if ($m === null) {
                throw UniversityException::notFound('Move not found.');
            }
            $this->model->lockAssets($branch, [(int) $m['asset_id']]);
            $m = $this->model->move($branch, $id, true);
            if ($m['status'] !== 'pending') {
                throw UniversityException::conflict('This move is already ' . $m['status'] . '.', 'INVALID_STATUS');
            }
            $receiving = $this->isAssetOfficer($actor) || in_array((int) $m['to_org_unit_id'], $this->scopeUnits($actor), true);
            if ($to === 'cancelled' ? !($this->isAssetOfficer($actor) || (int) $m['requested_by'] === (int) $actor['id']) : !$receiving) {
                throw new UniversityException(403, $to === 'cancelled' ? 'Only the person who asked or the asset officer can cancel the move.' : 'Only the receiving unit or the asset officer can decide.', 'FORBIDDEN');
            }
            if ($to === 'accepted') {
                $this->applyMove($actor, $branch, $id);

                return;
            }
            $this->model->updateMove($id, ['status' => $to, 'decided_by' => $actor['id'], 'decided_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'pending'], ['status' => $to], 'Asset move ' . $to);

        return $this->presentMove($this->model->move($branch, $id));
    }

    /** Puts a move into effect: profile tags, location, custodian, old asset_transfers history. Asset locked by the caller. */
    private function applyMove(array $actor, int $branch, int $id): void
    {
        $m = $this->model->move($branch, $id);
        $a = $this->model->asset($branch, (int) $m['asset_id']);
        $errors = [];
        $this->checkMoveDate($a, $m['move_date'], $errors);
        if ($errors !== []) {
            throw UniversityException::conflict($errors['move_date'], 'MOVE_BEFORE_DEPRECIATION');
        }
        $profile = ['custodian_staff_id' => $m['to_custodian_id']];
        foreach (self::$AST_TAGS as $column) {
            $profile[$column] = $m['to_' . $column];
        }
        $this->model->updateProfile((int) $m['asset_id'], $profile);
        $unit = $this->model->orgUnit($branch, (int) $m['to_org_unit_id']);
        $this->model->updateAssetRow((int) $m['asset_id'], ['location_id' => $m['to_location_id'], 'department_id' => $unit['department_id'] ?? null]);
        $fromUnit = $this->model->orgUnit($branch, (int) $m['from_org_unit_id']);
        $transfer = $this->model->insertTransfer(['fk_branchID' => $branch, 'asset_id' => (int) $m['asset_id'], 'from_location_id' => $m['from_location_id'], 'to_location_id' => $m['to_location_id'],
            'from_staff_id' => $m['from_custodian_id'], 'to_staff_id' => $m['to_custodian_id'], 'from_department_id' => $fromUnit['department_id'] ?? null, 'to_department_id' => $unit['department_id'] ?? null,
            'transfer_date' => $m['move_date'], 'reason' => mb_substr((string) $m['reason'], 0, 255), 'transferred_by' => $actor['id']]);
        $this->model->updateMove($id, ['status' => 'accepted', 'asset_transfer_id' => $transfer, 'decided_by' => $actor['id'], 'decided_at' => ($this->now)()]);
        $this->model->addEvent($branch, (int) $m['asset_id'], 'moved', $m['move_date'], ['move_id' => $id, 'from_unit' => (int) $m['from_org_unit_id'], 'to_unit' => (int) $m['to_org_unit_id']], (int) $actor['id']);
    }

    private function checkMoveDate(array $a, ?string $date, array &$errors): void
    {
        if ($date === null) {
            return;
        }
        if ($date > ($this->today)()) {
            $errors['move_date'] = 'The move date cannot be in the future.';
        } elseif ($a['depreciated_to'] !== null && $date <= $a['depreciated_to']) {
            $errors['move_date'] = 'The asset is depreciated up to ' . $a['depreciated_to'] . '; a move must be dated after it.';
        } elseif (($last = $this->model->lastAcceptedMoveDate((int) $a['id'])) !== null && $date < $last) {
            $errors['move_date'] = 'The asset was last moved on ' . $last . '; a move cannot be dated before it.';
        }
    }

    private function presentMove(array $m): array
    {
        $out = ['id' => (int) $m['id'], 'asset_id' => (int) $m['asset_id'], 'asset_code' => $m['asset_code'] ?? null, 'move_date' => $m['move_date'], 'reason' => $m['reason'], 'status' => $m['status'],
            'from_unit_code' => $m['from_unit_code'] ?? null, 'to_unit_code' => $m['to_unit_code'] ?? null, 'asset_transfer_id' => $m['asset_transfer_id'] === null ? null : (int) $m['asset_transfer_id'],
            'requested_by' => (int) $m['requested_by'], 'decided_by' => $m['decided_by'] === null ? null : (int) $m['decided_by'], 'decided_at' => $m['decided_at']];
        foreach (['org_unit_id', 'cost_centre_id', 'fund_id', 'budget_head_id', 'project_id', 'location_id', 'custodian_id'] as $c) {
            $out['from_' . $c] = $m['from_' . $c] === null ? null : (int) $m['from_' . $c];
            $out['to_' . $c] = $m['to_' . $c] === null ? null : (int) $m['to_' . $c];
        }

        return $out;
    }

    // ================================================================ helpers

    private function openingDate(int $branch): string
    {
        $s = $this->astSettingsRow($branch);
        if ((int) $s['is_live'] === 1) {
            throw UniversityException::conflict('Fixed assets are live: the opening register is closed. Use a donation or a GRN.', 'ASSETS_LIVE');
        }
        if ($s['opening_date'] === null) {
            throw UniversityException::conflict('Set the opening date first (asset settings).', 'NO_OPENING_DATE');
        }

        return $s['opening_date'];
    }

    /** Units of a registration: {units: [...]} or {count}. */
    private function unitsInput(array $input, int $waiting, array &$errors): array
    {
        $units = [];
        if (is_array($input['units'] ?? null)) {
            foreach (array_values($input['units']) as $n => $u) {
                $u = is_array($u) ? $u : [];
                $units[] = ['serial_number' => $this->text($u['serial_number'] ?? null, 150, "units.$n.serial_number", $errors, false, 'Serial number'),
                    'asset_name' => $this->text($u['asset_name'] ?? null, 200, "units.$n.asset_name", $errors, false, 'Name'),
                    'location_id' => self::id($u['location_id'] ?? null), 'custodian_staff_id' => self::id($u['custodian_staff_id'] ?? null)];
            }
        } else {
            $count = filter_var($input['count'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $units = $count === false ? [] : array_fill(0, $count, ['serial_number' => null, 'asset_name' => null, 'location_id' => self::id($input['location_id'] ?? null),
                'custodian_staff_id' => self::id($input['custodian_staff_id'] ?? null)]);
        }
        if ($units === []) {
            $errors['units'] = 'Give the units to register (units or count).';
        } elseif (count($units) > $waiting) {
            $errors['units'] = 'Only ' . $waiting . ' unit(s) of this line are waiting.';
        }
        $serials = array_filter(array_column($units, 'serial_number'));
        if (count($serials) !== count(array_unique($serials))) {
            $errors['units'] = 'The same serial number is given twice.';
        }

        return $units;
    }

    /** Input of an opening / donated asset (or a take-over when $newAsset is false): [asset row, profile, tags, rule]. Throws on errors. */
    private function manualInput(int $branch, array $input, ?string $opening, array &$errors, bool $newAsset, ?string $tagDate = null): array
    {
        $categoryId = self::id($input['asset_category_id'] ?? null);
        if ($categoryId === null) {
            $errors['asset_category_id'] = 'Choose the asset category.';
        }
        $asset = [];
        if ($newAsset) {
            $asset = ['asset_category_id' => $categoryId, 'asset_type_id' => self::id($input['asset_type_id'] ?? null),
                'asset_name' => $this->text($input['asset_name'] ?? null, 200, 'asset_name', $errors, true, 'Asset name'),
                'serial_number' => $this->text($input['serial_number'] ?? null, 150, 'serial_number', $errors, false, 'Serial number'),
                'model_number' => $input['model_number'] ?? null, 'manufacturer' => $input['manufacturer'] ?? null, 'location_id' => self::id($input['location_id'] ?? null)];
        }
        $cost = self::moneyOrZero($input['cost'] ?? null, null);
        if ($cost === null) {
            $errors['cost'] = 'Cost: an amount of 0 or more.';
        }
        $dep = self::moneyOrZero($input['opening_depreciation'] ?? '0');
        if ($dep === null || ($cost !== null && $dep > $cost)) {
            $errors['opening_depreciation'] = 'Depreciation to the opening date: 0 up to the cost.';
        }
        $put = $this->date($input['put_to_use_date'] ?? null, 'put_to_use_date', $errors, true, 'Put-to-use date');
        if ($put !== null && $opening !== null && $put > $opening) {
            $errors['put_to_use_date'] = 'An opening asset was put to use on or before the opening date (' . $opening . ').';
        }
        if ($put !== null && $tagDate !== null && $put < $tagDate) {
            $errors['put_to_use_date'] = 'Put to use on or after the date received.';
        }
        $tags = $this->assetTags($branch, $input, [], $opening ?? $tagDate ?? ($this->today)(), $errors);
        $custodian = self::id($input['custodian_staff_id'] ?? null);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $rule = $this->requireRule($branch, $categoryId);

        return [$asset, ['put_to_use_date' => $put, 'cost' => $cost, 'opening_depreciation' => $dep, 'custodian_staff_id' => $custodian,
            'dead_stock_page' => is_scalar($input['dead_stock_page'] ?? null) ? mb_substr(trim((string) $input['dead_stock_page']), 0, 40) : null], $tags, $rule];
    }

    /** Inserts the assets row and its profile; $profile['cost'] is paise. Returns the asset id. */
    private function createAsset(array $actor, int $branch, array $asset, array $profile, array $tags, array $rule, string $event, array $details, string $prefix = ''): int
    {
        $errors = [];
        if (($asset['serial_number'] ?? null) !== null && $this->model->assetSerialTaken($branch, $asset['serial_number'])) {
            $errors[$prefix . 'serial_number'] = 'Serial number ' . $asset['serial_number'] . ' is on another asset.';
        }
        if (($asset['location_id'] ?? null) !== null && $this->model->location($branch, (int) $asset['location_id']) === null) {
            $errors[$prefix . 'location_id'] = 'Choose a location of this institution.';
        }
        if (($profile['custodian_staff_id'] ?? null) !== null && (($s = $this->model->staffBasic($branch, (int) $profile['custodian_staff_id'])) === null || $s['status'] !== 'Active')) {
            $errors[$prefix . 'custodian_staff_id'] = 'Choose active staff of this institution.';
        }
        if (($asset['asset_type_id'] ?? null) !== null) {
            $type = $this->model->assetType($branch, (int) $asset['asset_type_id']);
            if (!$type || (int) $type['category_id'] !== (int) $asset['asset_category_id']) {
                $errors['asset_type_id'] = 'Choose a type of this category.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $cost = $profile['cost'];
        $unit = $this->model->orgUnit($branch, (int) $tags['org_unit_id']);
        $id = $this->model->insertAsset(['fk_branchID' => $branch, 'asset_category_id' => $asset['asset_category_id'], 'asset_type_id' => $asset['asset_type_id'] ?? null,
            'asset_code' => $this->model->nextAssetCode($branch), 'asset_name' => $asset['asset_name'], 'serial_number' => $asset['serial_number'] ?? null,
            'model_number' => is_scalar($asset['model_number'] ?? null) ? mb_substr((string) $asset['model_number'], 0, 150) : null,
            'manufacturer' => is_scalar($asset['manufacturer'] ?? null) ? mb_substr((string) $asset['manufacturer'], 0, 150) : null,
            'purchase_date' => $asset['purchase_date'] ?? $profile['put_to_use_date'], 'purchase_price' => self::rupees($cost), 'current_value' => self::rupees($cost - ($profile['opening_depreciation'] ?? 0)),
            'salvage_value' => self::rupees(self::residualOf($cost, $rule, $rule['method'])), 'depreciation_method' => self::OLD_METHOD[$rule['method']],
            'useful_life_years' => $rule['life_years'] ?? 0, 'depreciation_rate' => $rule['rate_pct'] ?? 0, 'vendor_id' => $asset['vendor_id'] ?? null,
            'location_id' => $asset['location_id'] ?? null, 'department_id' => $unit['department_id'] ?? null, 'status' => 'available', 'condition_status' => 'new',
            'description' => isset($asset['description']) ? mb_substr((string) $asset['description'], 0, 1000) : null, 'created_by' => $actor['id']]);
        $this->insertProfile($actor, $branch, $id, $profile, $tags, $rule);
        $this->model->addEvent($branch, $id, $event, $profile['acquired_on'], $details + ['cost' => self::rupees($cost)], (int) $actor['id']);

        return $id;
    }

    private function insertProfile(array $actor, int $branch, int $assetId, array $profile, array $tags, array $rule): void
    {
        $cost = $profile['cost'];
        $dep = $profile['opening_depreciation'] ?? 0;
        $this->model->insertProfile(['asset_id' => $assetId, 'fk_branchID' => $branch, 'source' => $profile['source'], 'status' => $profile['status'], 'acquired_on' => $profile['acquired_on'],
            'put_to_use_date' => $profile['put_to_use_date'], 'cost' => self::rupees($cost), 'cost_fixed' => $profile['cost_fixed'], 'low_value' => self::isLowValue($cost, $rule) ? 1 : 0,
            'method' => $rule['method'], 'life_years' => $rule['life_years'], 'rate_pct' => $rule['rate_pct'], 'residual_value' => self::rupees(self::residualOf($cost, $rule, $rule['method'])),
            'opening_depreciation' => self::rupees($dep), 'accumulated_depreciation' => self::rupees($dep), 'depreciated_to' => $profile['depreciated_to'] ?? null,
            'custodian_staff_id' => $profile['custodian_staff_id'] ?? null, 'receipt_line_id' => $profile['receipt_line_id'] ?? null, 'order_line_id' => $profile['order_line_id'] ?? null,
            'donor_name' => $profile['donor_name'] ?? null, 'dead_stock_page' => $profile['dead_stock_page'] ?? null, 'created_by' => $actor['id']] + $tags);
        $this->syncCurrentValue($assetId, $cost, $dep);
    }
}
