<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityInventorySupport.php';
require_once __DIR__ . '/UniversityPostingAdapter.php';
require_once __DIR__ . '/UniversityDepreciationEngine.php';

/**
 * Shared pieces of the M11 fixed asset services (design
 * docs/university/E5_M11_Fixed_Assets_Design.html). Expects $this->model
 * (UniversityAssetModel), $this->scopes, $this->audit, $this->today,
 * $this->now and, for postings, $this->poster.
 *
 * Who (M11-Q10): the asset officer (administrator or M3 position
 * asset_officer) registers, moves and condemns assets and keeps contracts;
 * the finance office (administrator or finance_officer) sets category rules,
 * the opening register, depreciation runs and disposals; staff see and
 * propose for the units in their M3 scope.
 *
 * Money is integer paise.
 */
trait UniversityAssetSupport
{
    use UniversityInventorySupport;

    private static array $AST_DEFAULTS = ['is_live' => '0', 'opening_date' => null, 'expiry_alert_days' => '60', 'live_by' => null, 'live_at' => null];

    private static array $AST_PATTERNS = ['ast_condemn' => 'CON/{FY}/{SEQ4}', 'ast_auction' => 'AUC/{FY}/{SEQ4}', 'ast_dep_run' => 'DEP/{FY}/{SEQ4}', 'ast_disposal' => 'DSP/{FY}/{SEQ4}'];

    /** Tag columns carried by an asset and its postings. */
    private static array $AST_TAGS = ['org_unit_id', 'cost_centre_id', 'fund_id', 'budget_head_id', 'project_id'];

    private function astSettingsRow(int $branchId): array
    {
        $row = $this->model->astSettings($branchId);

        return array_intersect_key(($row ?? []) + self::$AST_DEFAULTS, self::$AST_DEFAULTS);
    }

    private function isAstLive(int $branchId): bool
    {
        return (int) $this->astSettingsRow($branchId)['is_live'] === 1;
    }

    private function assertAstLive(int $branchId): void
    {
        if (!$this->isAstLive($branchId)) {
            throw UniversityException::conflict('University fixed assets are not switched on yet. The finance office switches them on after the opening register.', 'ASSETS_NOT_LIVE');
        }
    }

    // ------------------------------------------------------------------ access

    /** Administrator, or staff holding the M3 position asset_officer. */
    private function isAssetOfficer(array $actor): bool
    {
        return !empty($actor['is_admin']) || $this->model->holdsPosition($actor['branch_id'], (int) $actor['id'], 'asset_officer', ($this->today)());
    }

    private function assertAssetOfficer(array $actor): void
    {
        if (!$this->isAssetOfficer($actor)) {
            throw new UniversityException(403, 'Only the asset officer (administrator or Asset Officer) can do this.', 'FORBIDDEN');
        }
    }

    /** Asset officer, finance office, or staff whose scope covers the asset's unit. */
    private function canSeeAsset(array $actor, array $asset): bool
    {
        return $this->isAssetOfficer($actor) || $this->isFinance($actor) || ($asset['org_unit_id'] !== null && in_array((int) $asset['org_unit_id'], $this->scopeUnits($actor), true));
    }

    /** Null when the actor sees every unit, otherwise the unit ids of the actor's scope. */
    private function visibleUnits(array $actor): ?array
    {
        return $this->isAssetOfficer($actor) || $this->isFinance($actor) ? null : $this->scopeUnits($actor);
    }

    // ----------------------------------------------------------------- lookups

    private function requireAsset(int $branchId, $id, string $field = 'asset_id', bool $profiled = true): array
    {
        $assetId = self::id($id);
        $a = $assetId === null ? null : $this->model->asset($branchId, $assetId);
        if ($a === null) {
            throw UniversityException::notFound('Asset not found.');
        }
        if ($profiled && $a['source'] === null) {
            throw UniversityException::conflict('Asset ' . $a['asset_code'] . ' has not been taken over into university assets yet.', 'NOT_TAKEN_OVER');
        }

        return $a;
    }

    private function requireRule(int $branchId, int $categoryId): array
    {
        $c = $this->model->assetCategory($branchId, $categoryId);
        if ($c === null) {
            throw UniversityException::validation(['asset_category_id' => 'Choose a category of this institution.']);
        }
        $rule = $this->model->categoryRule($categoryId);
        if ($rule === null) {
            throw UniversityException::conflict('Category ' . $c['name'] . ' has no capitalisation rule. The finance office adds it first.', 'NO_CATEGORY_RULE');
        }

        return $rule;
    }

    private function astNumber(int $branchId, int $actorId, string $key, string $date): string
    {
        if ($this->model->numberSeries($branchId, $key) === null) {
            $this->model->saveNumberSeries($branchId, $key, ['pattern' => self::$AST_PATTERNS[$key], 'seq_scope' => 'year', 'updated_by' => $actorId]);
        }

        return $this->nextNumber($branchId, $actorId, $key, $this->invYear($branchId, $date));
    }

    private function adapter(): UniversityPostingAdapter
    {
        if ($this->poster === null) {
            throw new RuntimeException('Voucher poster not configured.');
        }

        return new UniversityPostingAdapter($this->model, $this->poster, $this->audit, $this->today, $this->now);
    }

    private function engine(): UniversityDepreciationEngine
    {
        return new UniversityDepreciationEngine($this->model);
    }

    // ------------------------------------------------------------------- tags

    /** Validates asset tags (unit required) and fills what follows (cost centre -> unit, project -> fund). */
    private function assetTags(int $branchId, array $input, array $default, string $date, array &$errors, string $prefix = ''): ?array
    {
        $tags = [];
        foreach (self::$AST_TAGS as $column) {
            $tags[$column] = array_key_exists($column, $input) ? (self::id($input[$column]) ?? null) : ($default[$column] ?? null);
        }
        if ($tags['org_unit_id'] === null && $tags['cost_centre_id'] === null) {
            $errors[$prefix . 'org_unit_id'] = 'Choose the unit that owns the asset.';

            return null;
        }
        [$resolved, $problems] = $this->resolveTags($branchId, $tags, null, $date);
        if ($problems !== []) {
            $errors[$prefix . 'tags'] = implode(' ', array_column($problems, 'message'));

            return null;
        }

        return array_intersect_key($resolved, array_flip(self::$AST_TAGS));
    }

    /** Posting tags of a tag row (asset profile or depreciation line). */
    private static function postingTags(array $row): array
    {
        $out = [];
        foreach (self::$AST_TAGS as $column) {
            $out[$column] = $row[$column] === null ? null : (int) $row[$column];
        }

        return $out;
    }

    // ------------------------------------------------------------------ values

    private function syncCurrentValue(int $assetId, int $costPaise, int $accumulatedPaise): void
    {
        $this->model->updateAssetRow($assetId, ['current_value' => self::rupees($costPaise - $accumulatedPaise)]);
    }

    /** Residual value in paise: cost x residual % (straight line only). */
    private static function residualOf(int $costPaise, array $rule, string $method): int
    {
        return $method === 'slm' ? self::mulDiv($costPaise, (int) round(((float) $rule['residual_pct']) * 100), 10000) : 0;
    }

    private static function isLowValue(int $costPaise, array $rule): bool
    {
        return $costPaise < self::dbPaise($rule['threshold']);
    }

    /**
     * Fixes the cost of GRN assets from the approved invoices of their order lines (M11-Q3): invoice lines are
     * taken oldest first, unit k of an invoice line of q units and amount t gets round(t k / q) - round(t (k - 1) / q),
     * and the assets of the order line take those units in registration order. Assets already depreciated keep
     * their cost. Runs inside the caller's transaction.
     *
     * @return int assets whose cost was fixed
     */
    private function fixCosts(array $actor, int $branchId, array $orderLineIds): int
    {
        $fixed = 0;
        foreach (array_values(array_unique(array_map('intval', $orderLineIds))) as $orderLineId) {
            $profiles = $this->model->profilesOfOrderLine($orderLineId);
            if ($profiles === [] || array_filter($profiles, static fn ($p) => (int) $p['cost_fixed'] === 0) === []) {
                continue;
            }
            $unitCosts = [];
            foreach ($this->model->approvedInvoiceLines($orderLineId) as $il) {
                $q = intdiv(self::dbMilli($il['quantity']), 1000);
                $t = self::dbPaise($il['budget_amount']);
                for ($k = 1; $k <= $q; $k++) {
                    $unitCosts[] = self::mulDiv($t, $k, $q) - self::mulDiv($t, $k - 1, $q);
                }
            }
            $locked = $this->model->lockAssets($branchId, array_map(static fn ($p) => (int) $p['asset_id'], $profiles));
            foreach ($profiles as $n => $p) {
                $assetId = (int) $p['asset_id'];
                $a = $locked[$assetId] ?? null;
                if ($a === null || (int) $a['cost_fixed'] === 1 || !isset($unitCosts[$n])) {
                    continue;
                }
                $cost = $unitCosts[$n];
                $rule = $this->model->categoryRule((int) $a['asset_category_id']) ?? ['threshold' => '0', 'residual_pct' => '0'];
                $residual = self::residualOf($cost, $rule, $a['method']);
                $this->model->updateProfile($assetId, ['cost' => self::rupees($cost), 'cost_fixed' => 1, 'residual_value' => self::rupees($residual),
                    'low_value' => self::isLowValue($cost, $rule) ? 1 : 0, 'status' => $a['status'] === 'awaiting_invoice' ? 'in_use' : $a['status']]);
                $this->model->updateAssetRow($assetId, ['purchase_price' => self::rupees($cost)]);
                $this->syncCurrentValue($assetId, $cost, self::dbPaise($a['accumulated_depreciation']));
                $this->model->addEvent($branchId, $assetId, 'cost_fixed', ($this->today)(), ['provisional' => $a['cost'], 'invoiced' => self::rupees($cost)], (int) $actor['id']);
                $fixed++;
            }
        }

        return $fixed;
    }

    // ----------------------------------------------------------------- present

    private function presentAsset(array $a): array
    {
        $cost = $a['cost'] === null ? null : self::dbPaise($a['cost']);
        $acc = $a['accumulated_depreciation'] === null ? null : self::dbPaise($a['accumulated_depreciation']);
        $out = ['id' => (int) $a['id'], 'asset_code' => $a['asset_code'], 'asset_name' => $a['asset_name'], 'category_id' => (int) $a['asset_category_id'], 'category_name' => $a['category_name'],
            'serial_number' => $a['serial_number'], 'model_number' => $a['model_number'], 'manufacturer' => $a['manufacturer'], 'location_id' => $a['location_id'] === null ? null : (int) $a['location_id'],
            'location_name' => $a['location_name'], 'asset_status' => $a['asset_status'], 'condition_status' => $a['condition_status'], 'taken_over' => $a['source'] !== null];
        if ($a['source'] === null) {
            return $out + ['purchase_price' => $a['purchase_price'], 'current_value' => $a['current_value'], 'purchase_date' => $a['purchase_date']];
        }

        return $out + ['source' => $a['source'], 'status' => $a['status'], 'acquired_on' => $a['acquired_on'], 'put_to_use_date' => $a['put_to_use_date'],
            'cost' => self::rupees($cost), 'cost_fixed' => (int) $a['cost_fixed'] === 1, 'low_value' => (int) $a['low_value'] === 1, 'method' => $a['method'],
            'life_years' => $a['life_years'], 'rate_pct' => $a['rate_pct'], 'residual_value' => $a['residual_value'], 'opening_depreciation' => $a['opening_depreciation'],
            'accumulated_depreciation' => self::rupees($acc), 'book_value' => self::rupees($cost - $acc), 'depreciated_to' => $a['depreciated_to'],
            'org_unit_id' => (int) $a['org_unit_id'], 'org_unit_code' => $a['org_unit_code'], 'org_unit_name' => $a['org_unit_name'],
            'cost_centre_id' => $a['cost_centre_id'] === null ? null : (int) $a['cost_centre_id'], 'fund_id' => $a['fund_id'] === null ? null : (int) $a['fund_id'], 'fund_code' => $a['fund_code'],
            'budget_head_id' => $a['budget_head_id'] === null ? null : (int) $a['budget_head_id'], 'budget_head_code' => $a['budget_head_code'],
            'project_id' => $a['project_id'] === null ? null : (int) $a['project_id'], 'custodian_staff_id' => $a['custodian_staff_id'] === null ? null : (int) $a['custodian_staff_id'],
            'receipt_line_id' => $a['receipt_line_id'] === null ? null : (int) $a['receipt_line_id'], 'order_line_id' => $a['order_line_id'] === null ? null : (int) $a['order_line_id'],
            'donor_name' => $a['donor_name'], 'dead_stock_page' => $a['dead_stock_page'], 'warranty_end_date' => $a['warranty_end_date']];
    }

    private static function addDays(string $date, int $days): string
    {
        return (new DateTimeImmutable($date))->modify(($days >= 0 ? '+' : '') . $days . ' day')->format('Y-m-d');
    }
}
