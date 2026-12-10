<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFinanceSupport.php';

/**
 * Shared pieces of the M6 budget classes (UniversityBudgetControl,
 * UniversityBudgetService, UniversityBudgetReportService). Expects
 * $this->model (UniversityBudgetModel), $this->audit, $this->today and, for
 * scope, $this->scopes. Money is integer paise.
 *
 * Available = current budget - committed - actual (M6-Q7), where current =
 * original + supplementary - reduction + transfer in - transfer out
 * + carried in - carried out.
 */
trait UniversityBudgetSupport
{
    use UniversityFinanceSupport;

    /** @return array<string, int> paise */
    private static function figures(array $a, int $actual): array
    {
        $p = static fn (string $k): int => self::dbPaise($a[$k] ?? null);
        $current = $p('original_amount') + $p('supplementary_amount') - $p('reduction_amount') + $p('transfer_in') - $p('transfer_out') + $p('carried_in') - $p('carried_out');
        $committed = $p('committed_amount');

        return ['original' => $p('original_amount'), 'supplementary' => $p('supplementary_amount'), 'reduction' => $p('reduction_amount'), 'transfer_in' => $p('transfer_in'),
            'transfer_out' => $p('transfer_out'), 'carried_in' => $p('carried_in'), 'carried_out' => $p('carried_out'), 'current' => $current, 'committed' => $committed,
            'actual' => $actual, 'available' => $current - $committed - $actual];
    }

    /** Actual spend of an allocation row (with year_start / year_end) from the books, in paise. */
    private function actualOf(array $a): int
    {
        return self::dbPaise($this->model->actualFor($a['year_start'], $a['year_end'], (int) $a['org_unit_id'], (int) $a['budget_head_id'], (int) $a['fund_id']));
    }

    private static function money(array $figures): array
    {
        return array_map(static fn (int $v): string => self::rupees($v), $figures);
    }

    private function presentAllocation(array $a, int $actual, array $extra = []): array
    {
        $f = self::figures($a, $actual);

        return ['id' => (int) $a['id'], 'year_id' => (int) $a['year_id'], 'year_code' => $a['year_code'], 'org_unit_id' => (int) $a['org_unit_id'], 'org_unit_code' => $a['org_unit_code'],
            'org_unit_name' => $a['org_unit_name'], 'budget_head_id' => (int) $a['budget_head_id'], 'head_code' => $a['head_code'], 'head_name' => $a['head_name'],
            'fund_id' => (int) $a['fund_id'], 'fund_code' => $a['fund_code'], 'fund_name' => $a['fund_name'], 'status' => $a['status'],
            'used_percent' => $f['current'] > 0 ? sprintf('%.2f', ($f['committed'] + $f['actual']) * 100 / $f['current']) : null] + self::money($f) + $extra;
    }

    /** Over-budget control of a head: its own setting, else the nearest parent's, else block at 90 %. */
    private function controlFor(int $branchId, int $headId, ?array $settings = null): array
    {
        $settings ??= $this->model->headSettings($branchId);
        foreach ($this->model->budgetHeadAncestors($branchId, $headId) as $id) {
            if (isset($settings[$id])) {
                return ['control_mode' => $settings[$id]['control_mode'], 'warn_percent' => (int) $settings[$id]['warn_percent'], 'set_on_head_id' => (int) $id];
            }
        }

        return ['control_mode' => 'block', 'warn_percent' => 90, 'set_on_head_id' => null];
    }

    /** Does the fund carry unspent budget into the next year? Setting row, else yes for earmarked / plan grants. */
    private static function carriesUnspent(array $fund, array $settings): bool
    {
        if (isset($settings[(int) $fund['id']])) {
            return (int) $settings[(int) $fund['id']]['carry_unspent'] === 1;
        }

        return in_array($fund['fund_type'], ['earmarked_grant', 'plan_grant'], true);
    }

    /** @return array{actor_id:int, actor_type:string} */
    private static function actorRow(array $actor): array
    {
        return ['actor_id' => (int) $actor['id'], 'actor_type' => !empty($actor['is_admin']) ? 'admin' : 'staff'];
    }

    /**
     * Validates a budget key (org unit, lowest-level budget head, fund). Field errors go to $errors; a
     * restricted fund that does not allow the head throws FUND_RESTRICTED.
     *
     * @return array{0:?int, 1:?int, 2:?int} [unit, head, fund]
     */
    private function budgetKey(int $branchId, array $input, array &$errors, string $prefix = '', bool $allowInactive = false): array
    {
        $id = static function ($v): ?int {
            if (is_int($v) && $v > 0) {
                return $v;
            }

            return is_string($v) && ctype_digit($v) && (int) $v > 0 ? (int) $v : null;
        };
        $unitId = $id($input['org_unit_id'] ?? null);
        $headId = $id($input['budget_head_id'] ?? null);
        $fundId = $id($input['fund_id'] ?? null);
        $unit = $unitId === null ? null : $this->model->orgUnit($branchId, $unitId);
        if ($unit === null || (!$allowInactive && $unit['status'] !== 'active')) {
            $errors[$prefix . 'org_unit_id'] = 'Choose an active unit.';
            $unitId = null;
        }
        $head = $headId === null ? null : $this->model->listRow('budget_head', $branchId, $headId);
        if ($head === null || (!$allowInactive && $head['status'] !== 'active')) {
            $errors[$prefix . 'budget_head_id'] = 'Choose an active budget head.';
            $headId = null;
        } elseif (($this->model->headChildCounts($branchId)[$headId] ?? 0) > 0) {
            $errors[$prefix . 'budget_head_id'] = 'Budgets are held on lowest-level heads; ' . $head['code'] . ' has sub-heads. Choose one of them.';
            $headId = null;
        }
        $fund = $fundId === null ? null : $this->model->listRow('fund', $branchId, $fundId);
        if ($fund === null || (!$allowInactive && $fund['status'] !== 'active')) {
            $errors[$prefix . 'fund_id'] = 'Choose an active fund.';
            $fundId = null;
        }
        if ($headId !== null && $fund !== null && $fundId !== null && (int) $fund['is_restricted'] === 1) {
            $allowed = $this->model->fundBudgetHeads([$fundId])[$fundId];
            if ($allowed !== [] && !in_array($headId, $allowed, true)) {
                throw UniversityException::conflict('Fund ' . $fund['code'] . ' is restricted to its listed budget heads; ' . $head['code'] . ' is not one of them.', 'FUND_RESTRICTED');
            }
        }

        return [$unitId, $headId, $fundId];
    }

    /** A positive amount (paise) with up to 2 decimals; $signed allows a leading minus (not zero). */
    private function amountIn($value, string $field, array &$errors, bool $signed = false, string $label = 'Amount'): ?int
    {
        $text = is_string($value) ? trim($value) : (is_int($value) ? (string) $value : (is_float($value) ? sprintf('%.2f', $value) : ''));
        $negative = $signed && str_starts_with($text, '-');
        $paise = self::paise($negative ? substr($text, 1) : $text);
        if ($paise === null || $paise === 0 || $paise > 999999999999999) {
            $errors[$field] = $label . ' must be ' . ($signed ? 'a non-zero amount' : 'more than 0') . ', with up to 2 decimals.';

            return null;
        }

        return $negative ? -$paise : $paise;
    }

    /** Unit ids in the actor's M3 scope. */
    private function scopeUnits(array $actor): array
    {
        return $this->scopes === null ? [] : $this->scopes->unitIdsFor($actor['branch_id'], $actor['id']);
    }

    /** Finance office, or staff whose scope covers every unit given. */
    private function assertUnits(array $actor, array $unitIds, string $message = 'You can only do this for units in your scope.'): void
    {
        if ($this->isFinance($actor)) {
            return;
        }
        $scope = $this->scopeUnits($actor);
        foreach ($unitIds as $unitId) {
            if (!in_array((int) $unitId, $scope, true)) {
                throw new UniversityException(403, $message, 'FORBIDDEN');
            }
        }
    }
}
