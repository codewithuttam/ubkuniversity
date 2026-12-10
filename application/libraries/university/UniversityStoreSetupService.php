<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityInventorySupport.php';

/**
 * M10 set-up (design docs/university/E5_M10_Inventory_Stores_Design.html,
 * M10-Q1..Q5): settings and switching stores on, stores with their linked
 * warehouse row and system bins, bins, store keepers, item settings
 * (tracking, expiry, default budget head), reorder rules and the legacy sync.
 *
 * Access: the stores officer (administrator or finance_officer) sets up;
 * keepers add bins and reorder rules of their store; anyone of the
 * institution reads the lists.
 */
class UniversityStoreSetupService
{
    use UniversityInventorySupport;

    public const KINDS = ['central', 'campus', 'department', 'lab'];
    public const TRACKING = ['none', 'batch', 'serial'];
    public const METHODS = ['weighted_average', 'fifo'];

    private string $auditModule = 'UniversityStores';
    private $model;
    private ?UniversityScopeService $scopes;
    private UniversityBudgetControl $control;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->control = new UniversityBudgetControl($model, null, $audit, $this->today, $this->now, $scopes);
    }

    public function options(array $actor): array
    {
        $this->assertReady($actor);

        return ['store_kinds' => self::KINDS, 'tracking' => self::TRACKING, 'valuation_methods' => self::METHODS, 'settings' => $this->settings($actor),
            'stores' => array_map(static fn ($s) => ['id' => (int) $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'store_kind' => $s['store_kind'], 'org_unit_id' => (int) $s['org_unit_id'],
                'can_receive' => (int) $s['can_receive'] === 1], $this->model->stores($actor['branch_id'], ['status' => 'active'])),
            'my_stores' => $this->keptStores($actor), 'is_stores_officer' => $this->isStoreOfficer($actor),
            'adjust_kinds' => ['damage', 'expiry', 'loss', 'found', 'correction']];
    }

    // ---------------------------------------------------------------- settings

    public function settings(array $actor): array
    {
        $this->assertReady($actor);
        $s = $this->invSettingsRow($actor['branch_id']);

        return ['stores_live' => (int) $s['stores_live'] === 1, 'live_from' => $s['live_from'], 'valuation_method' => $s['valuation_method'], 'valuation_set_by' => $s['valuation_set_by'] === null ? null : (int) $s['valuation_set_by'],
            'valuation_set_at' => $s['valuation_set_at'], 'valuation_locked' => $s['valuation_locked_at'] !== null, 'valuation_locked_at' => $s['valuation_locked_at'],
            'allow_negative' => (int) $s['allow_negative'] === 1, 'default_store_id' => $s['default_store_id'] === null ? null : (int) $s['default_store_id'],
            'expiry_warn_days' => (int) $s['expiry_warn_days'], 'non_moving_days' => (int) $s['non_moving_days'], 'blind_count' => (int) $s['blind_count'] === 1];
    }

    /** {valuation_method?, allow_negative?, default_store_id?, expiry_warn_days?, non_moving_days?, blind_count?} */
    public function saveSettings(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertStoreOfficer($actor);
        $branch = $actor['branch_id'];
        $old = $this->model->transaction(function () use ($actor, $branch, $input) {
            $old = $this->invSettingsRow($branch, true);
            $row = [];
            $errors = [];
            if (array_key_exists('valuation_method', $input)) {
                if (!in_array($input['valuation_method'], self::METHODS, true)) {
                    $errors['valuation_method'] = 'Valuation: weighted_average or fifo.';
                } elseif ($input['valuation_method'] !== $old['valuation_method']) {
                    if ($old['valuation_locked_at'] !== null) {
                        throw UniversityException::conflict('The valuation method is fixed since the first stock movement (' . $old['valuation_locked_at'] . ').', 'VALUATION_LOCKED');
                    }
                    $row += ['valuation_method' => $input['valuation_method'], 'valuation_set_by' => $actor['id'], 'valuation_set_at' => ($this->now)()];
                }
            }
            if (array_key_exists('allow_negative', $input)) {
                $row['allow_negative'] = self::flag($input['allow_negative']) ? 1 : 0;
            }
            if (array_key_exists('blind_count', $input)) {
                $row['blind_count'] = self::flag($input['blind_count']) ? 1 : 0;
            }
            foreach (['expiry_warn_days' => [1, 3650], 'non_moving_days' => [1, 3650]] as $key => [$min, $max]) {
                if (array_key_exists($key, $input)) {
                    $n = self::qty($input[$key]);
                    if ($n === null || $n < $min || $n > $max) {
                        $errors[$key] = 'Whole number from ' . $min . ' to ' . $max . '.';
                        continue;
                    }
                    $row[$key] = $n;
                }
            }
            if (array_key_exists('default_store_id', $input)) {
                $s = $this->requireStore($branch, $input['default_store_id'], 'default_store_id');
                if ((int) $old['stores_live'] === 1 && (int) $s['id'] !== (int) $old['default_store_id']) {
                    throw UniversityException::conflict('The default store cannot change once stores are live.', 'STORES_LIVE');
                }
                $row['default_store_id'] = (int) $s['id'];
            }
            if ($errors !== [] || $row === []) {
                throw UniversityException::validation($errors ?: ['settings' => 'Send at least one setting.']);
            }
            $this->model->saveInvSettings($branch, $row + ['updated_by' => $actor['id']]);

            return [$old, $row];
        });
        $this->log($actor, 'UPDATE', 0, $old[0], $old[1], 'Store settings saved');

        return $this->settings($actor);
    }

    /**
     * Switches stores on (M10-Q1, Q6): valuation and default store set, no store item with negative product stock; then whatever the
     * products show beyond the store balances goes into the default store (legacy sync). From now on receipts come only from GRN.
     */
    public function goLive(array $actor): array
    {
        $this->assertReady($actor);
        $this->assertStoreOfficer($actor);
        $branch = $actor['branch_id'];
        $sync = $this->model->transaction(function () use ($actor, $branch) {
            $s = $this->invSettingsRow($branch, true);
            if ((int) $s['stores_live'] === 1) {
                throw UniversityException::conflict('Stores are already live since ' . $s['live_from'] . '.', 'STORES_LIVE');
            }
            if ($s['valuation_method'] === null || $s['default_store_id'] === null) {
                throw UniversityException::conflict('Choose the valuation method and the default store first.', 'SETTINGS_INCOMPLETE');
            }
            $items = array_map('intval', array_column($this->model->items($branch), 'product_id'));
            $locked = $this->model->lockProducts($items);
            $negative = array_values(array_map(static fn ($p) => $p['name'] . ' (' . $p['quantity'] . ')', array_filter($locked, static fn ($p) => (int) $p['quantity'] < 0)));
            if ($negative !== []) {
                throw UniversityException::conflict('Correct the negative stock of these items first: ' . implode(', ', $negative) . '.', 'NEGATIVE_STOCK');
            }
            if ($this->model->documents($branch, ['doc_type' => 'opening', 'statuses' => ['pending']], 1) !== []) {
                throw UniversityException::conflict('An opening stock document is still waiting for approval.', 'OPENING_PENDING');
            }
            $this->model->saveInvSettings($branch, ['stores_live' => 1, 'live_from' => ($this->now)(), 'updated_by' => $actor['id']]);

            return $items === [] ? null : $this->poster()->syncItems($actor, $branch, $items, ($this->today)());
        });
        $this->log($actor, 'UPDATE', 0, ['stores_live' => 0], ['stores_live' => 1, 'legacy_sync_document_id' => $sync], 'University stores switched on');

        return $this->settings($actor) + ['legacy_sync_document_id' => $sync];
    }

    /** {product_ids?} Writes what the existing store screens changed since the last movement into the default store now. */
    public function syncNow(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertStoreOfficer($actor);
        $branch = $actor['branch_id'];
        $this->assertLive($branch);
        $ids = self::idList($input['product_ids'] ?? []);
        $doc = $this->model->transaction(function () use ($actor, $branch, $ids) {
            $items = array_map('intval', array_column($this->model->items($branch, $ids === [] ? [] : ['ids' => $ids]), 'product_id'));

            return $items === [] ? null : $this->poster()->syncItems($actor, $branch, $items, ($this->today)());
        });
        if ($doc !== null) {
            $this->log($actor, 'CREATE', $doc, [], ['legacy_sync' => true], 'Legacy store changes synced');
        }

        return ['legacy_sync_document_id' => $doc];
    }

    // ------------------------------------------------------------------ stores

    /** Filters: status, store_kind, org_unit_id. */
    public function stores(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        foreach (['status', 'store_kind'] as $key) {
            if (is_string($filters[$key] ?? null) && $filters[$key] !== '') {
                $where[$key] = $filters[$key];
            }
        }
        if (($u = self::id($filters['org_unit_id'] ?? null)) !== null) {
            $where['org_unit_id'] = $u;
        }
        $default = $this->invSettingsRow($actor['branch_id'])['default_store_id'];

        return array_map(fn ($s) => $this->presentStore($s, $default, false), $this->model->stores($actor['branch_id'], $where));
    }

    public function store(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $s = $this->model->store($actor['branch_id'], $id);
        if ($s === null) {
            throw UniversityException::notFound('Store not found.');
        }

        return $this->presentStore($s, $this->invSettingsRow($actor['branch_id'])['default_store_id'], true);
    }

    /** {code, name, store_kind, parent_id?, org_unit_id, can_receive?} Makes the linked warehouse row and the GENERAL and IN-TRANSIT bins. */
    public function createStore(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertStoreOfficer($actor);
        $branch = $actor['branch_id'];
        $row = $this->storeFields($branch, $input, null);
        $id = $this->model->transaction(function () use ($actor, $branch, $row) {
            $warehouse = $this->model->insertWarehouse($branch, $row['code'] . ' - ' . $row['name'], 'University store (' . $row['store_kind'] . ')');
            $id = $this->model->insertStore($row + ['fk_branchID' => $branch, 'warehouse_id' => $warehouse, 'created_by' => $actor['id']]);
            $this->model->insertBin(['store_id' => $id, 'code' => 'GENERAL', 'name' => 'General', 'bin_kind' => 'general']);
            $this->model->insertBin(['store_id' => $id, 'code' => 'IN-TRANSIT', 'name' => 'In transit', 'bin_kind' => 'transit']);
            $settings = $this->model->invSettings($branch);
            if ($settings === null || $settings['default_store_id'] === null) {
                $this->model->saveInvSettings($branch, ['default_store_id' => $id, 'updated_by' => $actor['id']]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'Store added');

        return $this->store($actor, $id);
    }

    /** Same fields as create, and status. A store with stock, active child stores or being the default store cannot go inactive. */
    public function updateStore(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertStoreOfficer($actor);
        $branch = $actor['branch_id'];
        $current = $this->model->store($branch, $id);
        if ($current === null) {
            throw UniversityException::notFound('Store not found.');
        }
        $row = $this->storeFields($branch, $input, $current);
        if ($row['status'] === 'inactive' && $current['status'] === 'active') {
            if ((int) $this->invSettingsRow($branch)['default_store_id'] === $id) {
                throw UniversityException::conflict('The default store cannot be made inactive.', 'DEFAULT_STORE');
            }
            if ($this->model->storeStockCount($id) > 0 || $this->model->childStoreCount($id) > 0) {
                throw UniversityException::conflict('Move the stock out and close the stores under it first.', 'STORE_IN_USE');
            }
        }
        $this->model->transaction(function () use ($id, $row, $current) {
            $this->model->updateStore($id, $row);
            if ($current['warehouse_id'] !== null) {
                $this->model->updateWarehouse((int) $current['warehouse_id'], $row['code'] . ' - ' . $row['name']);
            }
        });
        $this->log($actor, 'UPDATE', $id, $current, $row, 'Store changed');

        return $this->store($actor, $id);
    }

    private function storeFields(int $branch, array $input, ?array $current): array
    {
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $errors = [];
        $code = strtoupper(trim((string) ($pick('code') ?? '')));
        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,19}$/', $code)) {
            $errors['code'] = 'Code: up to 20 letters, digits, _ or -.';
        } elseif ($this->model->storeCodeTaken($branch, $code, (int) ($current['id'] ?? 0))) {
            $errors['code'] = 'Code ' . $code . ' is taken.';
        }
        $row = ['code' => $code, 'name' => $this->text($pick('name'), 150, 'name', $errors, true, 'Name'), 'store_kind' => $pick('store_kind'), 'status' => $pick('status') ?? 'active'];
        if (!in_array($row['store_kind'], self::KINDS, true)) {
            $errors['store_kind'] = 'Kind: ' . implode(', ', self::KINDS) . '.';
        }
        if (!in_array($row['status'], ['active', 'inactive'], true)) {
            $errors['status'] = 'Status: active or inactive.';
        }
        $unitId = self::id($pick('org_unit_id'));
        $unit = $unitId === null ? null : $this->model->orgUnit($branch, $unitId);
        if ($unit === null || $unit['status'] !== 'active') {
            $errors['org_unit_id'] = 'Choose the active unit that owns the store.';
        }
        $row['org_unit_id'] = $unitId;
        $parent = $pick('parent_id');
        $row['parent_id'] = $parent === null || $parent === '' ? null : self::id($parent);
        if ($parent !== null && $parent !== '') {
            $p = $row['parent_id'] === null ? null : $this->model->store($branch, $row['parent_id']);
            if ($p === null || $p['status'] !== 'active') {
                $errors['parent_id'] = 'Choose an active parent store.';
            } elseif ($current !== null) {
                for ($walk = $p, $n = 0; $walk !== null && $n < 50; $walk = $walk['parent_id'] === null ? null : $this->model->store($branch, (int) $walk['parent_id']), $n++) {
                    if ((int) $walk['id'] === (int) $current['id']) {
                        $errors['parent_id'] = 'A store cannot be under itself.';
                        break;
                    }
                }
            }
        }
        $receive = $pick('can_receive');
        $row['can_receive'] = $receive === null ? (in_array($row['store_kind'], ['central', 'campus'], true) ? 1 : 0) : (self::flag($receive) ? 1 : 0);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    private function presentStore(array $s, $defaultId, bool $detail): array
    {
        $out = ['id' => (int) $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'store_kind' => $s['store_kind'], 'parent_id' => $s['parent_id'] === null ? null : (int) $s['parent_id'],
            'parent_code' => $s['parent_code'], 'org_unit_id' => (int) $s['org_unit_id'], 'org_unit_name' => $s['org_unit_name'], 'warehouse_id' => $s['warehouse_id'] === null ? null : (int) $s['warehouse_id'],
            'can_receive' => (int) $s['can_receive'] === 1, 'status' => $s['status'], 'is_default' => $defaultId !== null && (int) $defaultId === (int) $s['id']];
        if ($detail) {
            $today = ($this->today)();
            $out['bins'] = array_map(static fn ($b) => ['id' => (int) $b['id'], 'code' => $b['code'], 'name' => $b['name'], 'bin_kind' => $b['bin_kind'], 'status' => $b['status']], $this->model->bins((int) $s['id']));
            $out['keepers'] = array_map(static fn ($k) => ['id' => (int) $k['id'], 'staff_id' => (int) $k['staff_id'], 'staff_name' => $k['staff_name'], 'from_date' => $k['from_date'], 'to_date' => $k['to_date'],
                'current' => $k['from_date'] <= $today && ($k['to_date'] === null || $k['to_date'] >= $today)], $this->model->keepers((int) $s['id']));
        }

        return $out;
    }

    // -------------------------------------------------------------------- bins

    /** {code, name} Store keeper or stores officer. */
    public function addBin(array $actor, int $storeId, array $input): array
    {
        $this->assertReady($actor);
        $s = $this->requireStore($actor['branch_id'], $storeId);
        if (!$this->isStoreOfficer($actor)) {
            $this->assertKeeper($actor, $storeId, 'add bins to this store');
        }
        $errors = [];
        $code = strtoupper(trim((string) ($input['code'] ?? '')));
        if (!preg_match('/^[A-Z0-9][A-Z0-9_.\/-]{0,29}$/', $code)) {
            $errors['code'] = 'Code: up to 30 letters, digits, _ . / or -.';
        } elseif ($this->model->binCodeTaken($storeId, $code)) {
            $errors['code'] = 'Bin ' . $code . ' exists in this store.';
        }
        $name = $this->text($input['name'] ?? $code, 100, 'name', $errors, true, 'Name');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->insertBin(['store_id' => $storeId, 'code' => $code, 'name' => $name, 'bin_kind' => 'normal']);
        $this->log($actor, 'CREATE', $id, [], ['store' => $s['code'], 'bin' => $code], 'Bin added');

        return $this->store($actor, $storeId);
    }

    /** {name?, status?} A system bin cannot be made inactive; a bin with stock neither. */
    public function updateBin(array $actor, int $binId, array $input): array
    {
        $this->assertReady($actor);
        $b = $this->model->bin($binId);
        if ($b === null || (int) $b['fk_branchID'] !== $actor['branch_id']) {
            throw UniversityException::notFound('Bin not found.');
        }
        if (!$this->isStoreOfficer($actor)) {
            $this->assertKeeper($actor, (int) $b['store_id'], 'change bins of this store');
        }
        $errors = [];
        $row = [];
        if (array_key_exists('name', $input)) {
            $row['name'] = $this->text($input['name'], 100, 'name', $errors, true, 'Name');
        }
        if (array_key_exists('status', $input)) {
            if (!in_array($input['status'], ['active', 'inactive'], true)) {
                $errors['status'] = 'Status: active or inactive.';
            } elseif ($input['status'] === 'inactive' && ($b['bin_kind'] !== 'normal' || $this->model->binStock($binId) > 0)) {
                throw UniversityException::conflict('A system bin, or a bin holding stock, cannot be made inactive.', 'BIN_IN_USE');
            }
            $row['status'] = $input['status'];
        }
        if ($errors !== [] || $row === []) {
            throw UniversityException::validation($errors ?: ['name' => 'Send name or status.']);
        }
        $this->model->updateBin($binId, $row);
        $this->log($actor, 'UPDATE', $binId, $b, $row, 'Bin changed');

        return $this->store($actor, (int) $b['store_id']);
    }

    // ----------------------------------------------------------------- keepers

    /** {staff_id, from_date?} The staff member must hold the M3 position store_keeper. */
    public function addKeeper(array $actor, int $storeId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertStoreOfficer($actor);
        $branch = $actor['branch_id'];
        $s = $this->requireStore($branch, $storeId);
        $errors = [];
        $staffId = self::id($input['staff_id'] ?? null);
        $staff = $staffId === null ? null : $this->model->staffBasic($branch, $staffId);
        if ($staff === null || $staff['status'] !== 'Active') {
            $errors['staff_id'] = 'Choose an active staff member.';
        }
        $from = $this->date($input['from_date'] ?? ($this->today)(), 'from_date', $errors, true, 'From date');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if (!$this->model->holdsPosition($branch, $staffId, 'store_keeper', $from)) {
            throw UniversityException::conflict($staff['name'] . ' does not hold the Store Keeper position (M3) on ' . $from . '.', 'NOT_A_STORE_KEEPER');
        }
        foreach ($this->model->keepers($storeId) as $k) {
            if ((int) $k['staff_id'] === $staffId && ($k['to_date'] === null || $k['to_date'] >= $from)) {
                throw UniversityException::conflict($staff['name'] . ' is already a keeper of this store.', 'ALREADY_KEEPER');
            }
        }
        $id = $this->model->insertKeeper(['store_id' => $storeId, 'staff_id' => $staffId, 'from_date' => $from, 'created_by' => $actor['id']]);
        $this->log($actor, 'CREATE', $id, [], ['store' => $s['code'], 'staff_id' => $staffId, 'from_date' => $from], 'Store keeper named');

        return $this->store($actor, $storeId);
    }

    /** {to_date?} */
    public function endKeeper(array $actor, int $keeperId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertStoreOfficer($actor);
        $k = $this->model->keeper($keeperId);
        $s = $k === null ? null : $this->model->store($actor['branch_id'], (int) $k['store_id']);
        if ($s === null) {
            throw UniversityException::notFound('Store keeper not found.');
        }
        $errors = [];
        $to = $this->date($input['to_date'] ?? ($this->today)(), 'to_date', $errors, true, 'To date');
        if ($errors === [] && $to < $k['from_date']) {
            $errors['to_date'] = 'Not before ' . $k['from_date'] . '.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->updateKeeper($keeperId, ['to_date' => $to]);
        $this->log($actor, 'UPDATE', $keeperId, $k, ['to_date' => $to], 'Store keeper ended');

        return $this->store($actor, (int) $k['store_id']);
    }

    // ------------------------------------------------------------------- items

    /** Filters: status, tracking, q. */
    public function items(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        foreach (['status', 'tracking', 'q'] as $key) {
            if (is_string($filters[$key] ?? null) && $filters[$key] !== '') {
                $where[$key] = $filters[$key];
            }
        }

        return array_map(fn ($i) => $this->presentItem($i), $this->model->items($actor['branch_id'], $where));
    }

    /** {tracking?, expiry_required?, budget_head_id?, status?} Makes the item settings of a product when missing. Tracking only changes while the item has no M10 movement. */
    public function saveItem(array $actor, int $productId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertStoreOfficer($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch, $productId, $input) {
            $p = $this->model->productRow($branch, $productId);
            if ($p === null) {
                throw UniversityException::notFound('Item (product) not found.');
            }
            if ($p['item_id'] === null) {
                $this->model->insertItem(['product_id' => $productId, 'fk_branchID' => $branch, 'tracking' => 'none', 'created_by' => $actor['id']]);
                $p = $this->model->productRow($branch, $productId);
            }
            $errors = [];
            $row = [];
            if (array_key_exists('tracking', $input)) {
                if (!in_array($input['tracking'], self::TRACKING, true)) {
                    $errors['tracking'] = 'Tracking: none, batch or serial.';
                } elseif ($input['tracking'] !== $p['tracking']) {
                    if ($this->model->itemHasStock($productId)) {
                        throw UniversityException::conflict('Tracking of ' . $p['name'] . ' cannot change: it already has store movements.', 'ITEM_HAS_STOCK');
                    }
                    $row['tracking'] = $input['tracking'];
                }
            }
            $tracking = $row['tracking'] ?? $p['tracking'];
            if (array_key_exists('expiry_required', $input)) {
                $row['expiry_required'] = self::flag($input['expiry_required']) ? 1 : 0;
            }
            if (($row['expiry_required'] ?? (int) $p['expiry_required']) === 1 && $tracking !== 'batch') {
                $errors['expiry_required'] = 'Only batch-tracked items can require an expiry date.';
            }
            if (array_key_exists('budget_head_id', $input)) {
                $head = $input['budget_head_id'] === null || $input['budget_head_id'] === '' ? null : self::id($input['budget_head_id']);
                if ($input['budget_head_id'] !== null && $input['budget_head_id'] !== '' && ($head === null || $this->model->listRow('budget_head', $branch, $head) === null)) {
                    $errors['budget_head_id'] = 'Choose a budget head.';
                }
                $row['budget_head_id'] = $head;
            }
            if (array_key_exists('status', $input)) {
                if (!in_array($input['status'], ['active', 'inactive'], true)) {
                    $errors['status'] = 'Status: active or inactive.';
                }
                $row['status'] = $input['status'];
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            if ($row !== []) {
                $this->model->updateItem($productId, $row + ['updated_by' => $actor['id']]);
            }
        });
        $this->log($actor, 'UPDATE', $productId, [], $input, 'Store item settings saved');

        return $this->presentItem($this->model->items($branch, ['ids' => [$productId]])[0]);
    }

    private function presentItem(array $i): array
    {
        return ['product_id' => (int) $i['product_id'], 'product_name' => $i['product_name'], 'unit_name' => $i['unit_name'], 'tracking' => $i['tracking'],
            'expiry_required' => (int) $i['expiry_required'] === 1, 'budget_head_id' => $i['budget_head_id'] === null ? null : (int) $i['budget_head_id'],
            'budget_head_code' => $i['budget_head_code'], 'status' => $i['status'], 'product_quantity' => (int) $i['product_quantity'], 'cost_price' => $i['cost_price']];
    }

    // ----------------------------------------------------------------- reorder

    /** Filters: store_id, product_id. */
    public function reorderRules(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        foreach (['store_id', 'product_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }

        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'store_id' => (int) $r['store_id'], 'store_code' => $r['store_code'], 'product_id' => (int) $r['product_id'],
            'product_name' => $r['product_name'], 'min_quantity' => (int) $r['min_quantity'], 'reorder_level' => (int) $r['reorder_level'], 'reorder_quantity' => (int) $r['reorder_quantity'],
            'max_quantity' => $r['max_quantity'] === null ? null : (int) $r['max_quantity']], $this->model->reorderRules($actor['branch_id'], $where));
    }

    /** {store_id, product_id, min_quantity?, reorder_level, reorder_quantity, max_quantity?} Store keeper or stores officer; one rule per store and item. */
    public function saveReorderRule(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $s = $this->requireStore($branch, $input['store_id'] ?? null);
        if (!$this->isStoreOfficer($actor)) {
            $this->assertKeeper($actor, (int) $s['id'], 'set reorder rules of this store');
        }
        $errors = [];
        $item = $this->itemOf($branch, (int) $actor['id'], $input['product_id'] ?? null, 'product_id', $errors, true);
        $min = array_key_exists('min_quantity', $input) && $input['min_quantity'] !== null && $input['min_quantity'] !== '' ? (self::qty($input['min_quantity']) ?? ($input['min_quantity'] === 0 || $input['min_quantity'] === '0' ? 0 : -1)) : 0;
        $level = self::qty($input['reorder_level'] ?? null);
        $reorder = self::qty($input['reorder_quantity'] ?? null);
        $max = ($input['max_quantity'] ?? null) === null || $input['max_quantity'] === '' ? null : (self::qty($input['max_quantity']) ?? -1);
        if ($min < 0) {
            $errors['min_quantity'] = 'Whole number 0 or more.';
        }
        if ($level === null || $level < $min) {
            $errors['reorder_level'] = 'Whole number, at least the minimum.';
        }
        if ($reorder === null) {
            $errors['reorder_quantity'] = 'Whole number more than 0.';
        }
        if ($max !== null && ($max < 0 || ($level !== null && $max < $level))) {
            $errors['max_quantity'] = 'Whole number, at least the reorder level, or empty.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $row = ['store_id' => (int) $s['id'], 'product_id' => (int) $item['id'], 'min_quantity' => $min, 'reorder_level' => $level, 'reorder_quantity' => $reorder, 'max_quantity' => $max, 'updated_by' => $actor['id']];
        $this->model->saveReorderRule($row);
        $this->log($actor, 'UPDATE', (int) $item['id'], [], $row, 'Reorder rule saved');

        return $this->reorderRules($actor, ['store_id' => (string) $s['id'], 'product_id' => (string) $item['id']])[0];
    }

    public function deleteReorderRule(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $r = $this->model->reorderRules($actor['branch_id'], ['ids' => [$id]])[0] ?? null;
        if ($r === null) {
            throw UniversityException::notFound('Reorder rule not found.');
        }
        if (!$this->isStoreOfficer($actor)) {
            $this->assertKeeper($actor, (int) $r['store_id'], 'change reorder rules of this store');
        }
        $this->model->deleteReorderRule($id);
        $this->log($actor, 'DELETE', $id, $r, [], 'Reorder rule removed');

        return ['deleted' => true];
    }
}
