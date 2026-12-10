<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityBudgetControl.php';
require_once __DIR__ . '/UniversityScopeService.php';

/**
 * M6 budget reports (M6-Q9). Actual spend is read from the books through the
 * M5 tags (debit - credit of lines tagged with the allocation's unit, budget
 * head and fund, dated in the financial year), so it always agrees with the
 * accounts.
 *
 * Forecast for the year = the larger of (actual + committed) and
 * (actual so far / months started * 12).
 *
 * Access: the finance office sees everything; unit heads see their scope's
 * units (spending without a unit tag is finance-only).
 */
class UniversityBudgetReportService
{
    use UniversityBudgetSupport;

    public const ROLL_UP = ['unit', 'budget_head'];

    private string $auditModule = 'UniversityBudget';
    private $model;
    private ?UniversityScopeService $scopes;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $today = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = null;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
    }

    /** {year_id?, org_unit_id?, budget_head_id?, fund_id?, roll_up?: unit|budget_head} */
    public function budgetVsActual(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $year = $this->year($branch, $filters['year_id'] ?? null);
        $rollUp = $filters['roll_up'] ?? null;
        if ($rollUp !== null && $rollUp !== '' && !in_array($rollUp, self::ROLL_UP, true)) {
            throw UniversityException::validation(['roll_up' => 'Roll up by one of: ' . implode(', ', self::ROLL_UP) . '.']);
        }
        $where = $this->where($actor, $filters) + ['year_id' => (int) $year['id']];
        $elapsed = $this->monthsStarted($year);
        $allocations = $this->model->allocations($branch, $where);
        $actuals = $this->actuals($year, $where);
        $rows = [];
        $totals = array_fill_keys(['original', 'current', 'committed', 'actual', 'available', 'forecast'], 0);
        $covered = [];
        foreach ($allocations as $a) {
            $key = $a['org_unit_id'] . '-' . $a['budget_head_id'] . '-' . $a['fund_id'];
            $covered[$key] = true;
            $actual = $actuals[$key]['actual'] ?? 0;
            $f = self::figures($a, $actual);
            $forecast = $this->forecast($f['actual'], $f['committed'], $elapsed);
            $rows[] = $this->presentAllocation($a, $actual, ['forecast' => self::rupees($forecast), 'forecast_over_budget' => $forecast > $f['current'], 'over_spent' => $f['available'] < 0]);
            foreach (['original', 'current', 'committed', 'actual', 'available'] as $k) {
                $totals[$k] += $f[$k];
            }
            $totals['forecast'] += $forecast;
        }
        $without = $this->withoutBudget($branch, $actuals, $covered);
        $out = ['year_id' => (int) $year['id'], 'year_code' => $year['code'], 'months_started' => $elapsed, 'allocations' => $rows,
            'spent_without_budget' => $without['rows'], 'totals' => self::money($totals) + ['spent_without_budget' => self::rupees($without['total'])]];
        if ($rollUp === 'unit' || $rollUp === 'budget_head') {
            $out['roll_up'] = $this->rollUp($branch, $rollUp, $allocations, $actuals);
        }

        return $out;
    }

    /** {year_id?, org_unit_id?, budget_head_id?, fund_id?} Actual spend on keys with no budget (and lines tagged with a head but no unit or fund). */
    public function spentWithoutBudget(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $year = $this->year($branch, $filters['year_id'] ?? null);
        $where = $this->where($actor, $filters) + ['year_id' => (int) $year['id']];
        $covered = [];
        foreach ($this->model->allocations($branch, $where) as $a) {
            $covered[$a['org_unit_id'] . '-' . $a['budget_head_id'] . '-' . $a['fund_id']] = true;
        }
        $without = $this->withoutBudget($branch, $this->actuals($year, $where), $covered);

        return ['year_id' => (int) $year['id'], 'year_code' => $year['code'], 'rows' => $without['rows'], 'total' => self::rupees($without['total'])];
    }

    /** {year_id?, status?, source_module?, org_unit_id?} The commitment register. */
    public function commitments(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $where = [];
        foreach (['status', 'source_module'] as $key) {
            if (is_string($filters[$key] ?? null) && $filters[$key] !== '') {
                $where[$key] = $filters[$key];
            }
        }
        if (is_scalar($filters['year_id'] ?? null) && ctype_digit((string) $filters['year_id'])) {
            $where['year_id'] = (int) $filters['year_id'];
        }
        $units = $this->where($actor, $filters)['org_unit_ids'] ?? null;
        if ($units !== null) {
            $where['org_unit_ids'] = $units;
        }
        $control = new UniversityBudgetControl($this->model);
        $rows = array_map(static fn ($c) => $control->presentCommitment($c), $this->model->commitments($branch, $where));
        $open = 0;
        foreach ($rows as $r) {
            $open += self::dbPaise($r['open']);
        }

        return ['commitments' => $rows, 'total_open' => self::rupees($open), 'count' => count($rows)];
    }

    /** {year_id?} Finance office: allocations whose totals differ from their events, or whose committed differs from open commitments. Should be empty. */
    public function consistency(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $yearId = is_scalar($filters['year_id'] ?? null) && ctype_digit((string) $filters['year_id']) ? (int) $filters['year_id'] : null;
        $sums = [];
        foreach ($this->model->eventSums($branch, $yearId) as $r) {
            $id = (int) $r['allocation_id'];
            $sums[$id][$r['event_type']] = ['budget' => self::dbPaise($r['budget']), 'committed' => self::dbPaise($r['committed'])];
        }
        $open = array_map(static fn ($v) => self::dbPaise($v), $this->model->openCommitmentSums($branch, $yearId));
        $problems = [];
        $checked = 0;
        foreach ($this->model->allocations($branch, $yearId === null ? [] : ['year_id' => $yearId]) as $a) {
            $checked++;
            $id = (int) $a['id'];
            $expected = array_fill_keys(array_values(array_filter(UniversityBudgetModel::EVENT_COLUMNS)), 0);
            $committed = 0;
            foreach ($sums[$id] ?? [] as $type => $s) {
                $column = UniversityBudgetModel::EVENT_COLUMNS[$type];
                if ($column !== null) {
                    $expected[$column] += in_array($column, UniversityBudgetModel::DECREASING, true) ? -$s['budget'] : $s['budget'];
                }
                $committed += $s['committed'];
            }
            $diff = [];
            foreach ($expected as $column => $value) {
                if (self::dbPaise($a[$column]) !== $value) {
                    $diff[$column] = ['allocation' => $a[$column], 'events' => self::rupees($value)];
                }
            }
            if (self::dbPaise($a['committed_amount']) !== $committed) {
                $diff['committed_amount'] = ['allocation' => $a['committed_amount'], 'events' => self::rupees($committed)];
            }
            if (self::dbPaise($a['committed_amount']) !== ($open[$id] ?? 0)) {
                $diff['open_commitments'] = ['allocation' => $a['committed_amount'], 'commitments' => self::rupees($open[$id] ?? 0)];
            }
            if ($diff !== []) {
                $problems[] = ['allocation_id' => $id, 'year_code' => $a['year_code'], 'org_unit_name' => $a['org_unit_name'], 'head_code' => $a['head_code'], 'fund_code' => $a['fund_code'], 'differences' => $diff];
            }
        }

        return ['checked' => $checked, 'consistent' => $problems === [], 'problems' => $problems];
    }

    // ---------------------------------------------------------------- private

    private function year(int $branchId, $value): array
    {
        $year = $value !== null && $value !== '' ? (is_scalar($value) && ctype_digit((string) $value) ? $this->model->year($branchId, (int) $value) : null)
            : $this->model->yearCovering($branchId, ($this->today)());
        if ($year === null) {
            throw UniversityException::validation(['year_id' => 'Choose a financial year.']);
        }

        return $year;
    }

    /** Request filters plus the unit scope of staff. */
    private function where(array $actor, array $filters): array
    {
        $where = [];
        foreach (['budget_head_id', 'fund_id', 'org_unit_id'] as $key) {
            $v = $filters[$key] ?? null;
            if ($v !== null && $v !== '') {
                if (!is_scalar($v) || !ctype_digit((string) $v) || (int) $v <= 0) {
                    throw UniversityException::validation([$key => 'Must be an id.']);
                }
                $where[$key] = (int) $v;
            }
        }
        if (isset($where['org_unit_id'])) {
            $where['org_unit_ids'] = [$where['org_unit_id']];
            unset($where['org_unit_id']);
        }
        if (!$this->isFinance($actor)) {
            $scope = $this->scopeUnits($actor);
            if ($scope === []) {
                throw new UniversityException(403, 'Budget reports are for the finance office and for staff with a unit scope.', 'FORBIDDEN');
            }
            $where['org_unit_ids'] = isset($where['org_unit_ids']) ? array_values(array_intersect($where['org_unit_ids'], $scope)) : $scope;
            if ($where['org_unit_ids'] === []) {
                $where['org_unit_ids'] = [0];
            }
        }

        return $where;
    }

    /** @return array<string, array{actual:int, row:array}> "unit-head-fund" => actual */
    private function actuals(array $year, array $where): array
    {
        $filters = [];
        if (!empty($where['org_unit_ids'])) {
            $filters['org_unit_ids'] = $where['org_unit_ids'];
        }
        if (!empty($where['budget_head_id'])) {
            $filters['budget_head_ids'] = [$where['budget_head_id']];
        }
        if (!empty($where['fund_id'])) {
            $filters['fund_id'] = $where['fund_id'];
        }
        $map = [];
        foreach ($this->model->actuals($year['start_date'], $year['end_date'], $filters) as $r) {
            $map[$r['org_unit_id'] . '-' . $r['budget_head_id'] . '-' . $r['fund_id']] = ['actual' => self::dbPaise($r['actual']), 'row' => $r];
        }

        return $map;
    }

    private function withoutBudget(int $branchId, array $actuals, array $covered): array
    {
        $rows = [];
        $total = 0;
        $units = [];
        $heads = [];
        $funds = [];
        foreach ($actuals as $key => $a) {
            if (isset($covered[$key]) || $a['actual'] === 0) {
                continue;
            }
            $units[] = (int) $a['row']['org_unit_id'];
            $heads[] = (int) $a['row']['budget_head_id'];
            $funds[] = (int) $a['row']['fund_id'];
        }
        $unitRows = $this->model->orgUnits($branchId, array_values(array_filter($units)));
        $headRows = array_column($heads === [] ? [] : $this->model->listRows('budget_head', $branchId, ['ids' => array_values(array_unique($heads))]), null, 'id');
        $fundRows = array_filter($funds) === [] ? [] : array_column($this->model->listRows('fund', $branchId, ['ids' => array_values(array_unique(array_filter($funds)))]), null, 'id');
        foreach ($actuals as $key => $a) {
            if (isset($covered[$key]) || $a['actual'] === 0) {
                continue;
            }
            $r = $a['row'];
            $unit = $r['org_unit_id'] === null ? null : ($unitRows[(int) $r['org_unit_id']] ?? null);
            $head = $headRows[(int) $r['budget_head_id']] ?? null;
            $fund = $r['fund_id'] === null ? null : ($fundRows[(int) $r['fund_id']] ?? null);
            $rows[] = ['org_unit_id' => $r['org_unit_id'] === null ? null : (int) $r['org_unit_id'], 'org_unit_name' => $unit['name'] ?? 'No unit tag',
                'budget_head_id' => (int) $r['budget_head_id'], 'head_code' => $head['code'] ?? null, 'head_name' => $head['name'] ?? null,
                'fund_id' => $r['fund_id'] === null ? null : (int) $r['fund_id'], 'fund_code' => $fund['code'] ?? 'No fund tag', 'actual' => self::rupees($a['actual']), 'lines' => (int) $r['line_count']];
            $total += $a['actual'];
        }

        return ['rows' => $rows, 'total' => $total];
    }

    private function monthsStarted(array $year): int
    {
        $today = ($this->today)();
        if ($today < $year['start_date']) {
            return 0;
        }
        $start = new DateTimeImmutable($year['start_date']);
        $end = new DateTimeImmutable(min($today, $year['end_date']));
        $months = ((int) $end->format('Y') - (int) $start->format('Y')) * 12 + (int) $end->format('n') - (int) $start->format('n') + 1;

        return max(1, min(12, $months));
    }

    private function forecast(int $actual, int $committed, int $months): int
    {
        $runRate = $months > 0 ? intdiv($actual * 12 + intdiv($months, 2), $months) : 0;

        return max($actual + $committed, $runRate);
    }

    /** Sums per unit (with every unit above it) or per budget head (with every head above it). */
    private function rollUp(int $branchId, string $by, array $allocations, array $actuals): array
    {
        $nodes = [];
        foreach ($allocations as $a) {
            $f = self::figures($a, $actuals[$a['org_unit_id'] . '-' . $a['budget_head_id'] . '-' . $a['fund_id']]['actual'] ?? 0);
            $ids = $by === 'unit' ? array_values(array_filter(array_map('intval', explode('/', (string) $a['org_unit_path']))))
                : $this->model->budgetHeadAncestors($branchId, (int) $a['budget_head_id']);
            foreach ($ids as $id) {
                $nodes[$id] ??= ['current' => 0, 'committed' => 0, 'actual' => 0, 'available' => 0];
                foreach (array_keys($nodes[$id]) as $k) {
                    $nodes[$id][$k] += $f[$k];
                }
            }
        }
        $labels = $by === 'unit' ? $this->model->orgUnits($branchId, array_keys($nodes))
            : array_column($nodes === [] ? [] : $this->model->listRows('budget_head', $branchId, ['ids' => array_keys($nodes)]), null, 'id');
        $out = [];
        foreach ($nodes as $id => $sums) {
            $l = $labels[$id] ?? [];
            $out[] = ['id' => $id, 'code' => $l['code'] ?? null, 'name' => $l['name'] ?? null,
                'parent_id' => $by === 'budget_head' ? (isset($l['parent_id']) ? (int) $l['parent_id'] : null) : null] + self::money($sums);
        }
        usort($out, static fn ($a, $b) => strcmp((string) $a['code'], (string) $b['code']));

        return $out;
    }
}
