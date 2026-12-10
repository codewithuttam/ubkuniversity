<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityAssetSupport.php';

/**
 * M11 reports (design docs/university/E5_M11_Fixed_Assets_Design.html,
 * section F): fixed asset schedule per category, register summary per unit,
 * dead stock register, assets waiting for their invoice, contracts expiring,
 * assets without cover, condemned assets waiting for disposal, disposals with
 * gain or loss, and the consistency check of the register.
 *
 * Read only. The finance office and the asset officer see everything; the
 * dead stock register is also open to staff for the units of their scope.
 */
class UniversityAssetReportService
{
    use UniversityAssetSupport;

    private string $auditModule = 'UniversityAssets';
    private $model;
    private ?UniversityScopeService $scopes;
    /** @var callable|null */
    private $poster = null;
    /** @var callable|null */
    private $audit = null;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    /**
     * {from?, to?} (default: the financial year of today). Per category: gross block (opening, additions, disposals,
     * closing), depreciation (opening, for the period, on additions taken over with depreciation, on disposals,
     * closing) and net block.
     */
    public function schedule(array $actor, array $input): array
    {
        $this->assertReader($actor);
        $branch = $actor['branch_id'];
        [$from, $to] = $this->period($branch, $input);
        $disposedOn = [];
        foreach ($this->model->disposalLinesBetween($branch, '1000-01-01', $to) as $l) {
            $disposedOn[(int) $l['asset_id']] = $l;
        }
        $depBefore = [];
        $depDuring = [];
        foreach ($this->model->postedDepLinesBetween($branch, '1000-01-01', $to) as $d) {
            $bucket = $d['to_date'] < $from ? 'before' : 'during';
            $assetId = (int) $d['asset_id'];
            if ($bucket === 'before') {
                $depBefore[$assetId] = ($depBefore[$assetId] ?? 0) + self::dbPaise($d['amount']);
            } else {
                $depDuring[$assetId] = ($depDuring[$assetId] ?? 0) + self::dbPaise($d['amount']);
            }
        }
        $keys = ['opening_cost', 'additions', 'disposals_cost', 'closing_cost', 'opening_depreciation', 'depreciation', 'depreciation_on_additions', 'depreciation_on_disposals',
            'closing_depreciation', 'opening_net', 'closing_net'];
        $rows = [];
        foreach ($this->model->allProfiles($branch) as $p) {
            $assetId = (int) $p['asset_id'];
            if ($p['acquired_on'] > $to) {
                continue;
            }
            $disp = $disposedOn[$assetId] ?? null;
            if ($disp !== null && $disp['disposal_date'] < $from) {
                continue;
            }
            $cat = (int) $p['asset_category_id'];
            $rows[$cat] ??= ['category_id' => $cat, 'category_name' => $p['category_name'], 'assets' => 0] + array_fill_keys($keys, 0);
            $r = &$rows[$cat];
            $r['assets']++;
            $cost = self::dbPaise($p['cost']);
            $openingDep = self::dbPaise($p['opening_depreciation']);
            if ($p['acquired_on'] < $from) {
                $r['opening_cost'] += $cost;
                $r['opening_depreciation'] += $openingDep + ($depBefore[$assetId] ?? 0);
            } else {
                $r['additions'] += $cost;
                $r['depreciation_on_additions'] += $openingDep;
            }
            $r['depreciation'] += $depDuring[$assetId] ?? 0;
            if ($disp !== null) {
                $r['disposals_cost'] += self::dbPaise($disp['cost']);
                $r['depreciation_on_disposals'] += self::dbPaise($disp['accumulated_depreciation']);
            }
            unset($r);
        }
        $total = ['category_id' => null, 'category_name' => 'Total', 'assets' => 0] + array_fill_keys($keys, 0);
        foreach ($rows as &$r) {
            $r['closing_cost'] = $r['opening_cost'] + $r['additions'] - $r['disposals_cost'];
            $r['closing_depreciation'] = $r['opening_depreciation'] + $r['depreciation'] + $r['depreciation_on_additions'] - $r['depreciation_on_disposals'];
            $r['opening_net'] = $r['opening_cost'] - $r['opening_depreciation'];
            $r['closing_net'] = $r['closing_cost'] - $r['closing_depreciation'];
            foreach ($keys as $k) {
                $total[$k] += $r[$k];
            }
            $total['assets'] += $r['assets'];
        }
        unset($r);
        $money = static function (array $r) use ($keys): array {
            foreach ($keys as $k) {
                $r[$k] = self::rupees($r[$k]);
            }

            return $r;
        };
        ksort($rows);

        return ['from' => $from, 'to' => $to, 'categories' => array_map($money, array_values($rows)), 'total' => $money($total)];
    }

    /** Count, cost, depreciation and book value of assets not disposed, per unit and category. */
    public function registerSummary(array $actor): array
    {
        $this->assertReader($actor);
        $out = [];
        foreach ($this->model->assets($actor['branch_id'], ['profiled' => 1, 'status' => ['awaiting_invoice', 'in_use', 'condemned']]) as $a) {
            $k = $a['org_unit_id'] . ':' . $a['asset_category_id'];
            $out[$k] ??= ['org_unit_id' => (int) $a['org_unit_id'], 'org_unit_code' => $a['org_unit_code'], 'org_unit_name' => $a['org_unit_name'], 'category_id' => (int) $a['asset_category_id'],
                'category_name' => $a['category_name'], 'assets' => 0, 'cost' => 0, 'accumulated_depreciation' => 0];
            $out[$k]['assets']++;
            $out[$k]['cost'] += self::dbPaise($a['cost']);
            $out[$k]['accumulated_depreciation'] += self::dbPaise($a['accumulated_depreciation']);
        }

        return array_values(array_map(static fn ($r) => ['cost' => self::rupees($r['cost']), 'accumulated_depreciation' => self::rupees($r['accumulated_depreciation']),
            'book_value' => self::rupees($r['cost'] - $r['accumulated_depreciation'])] + $r, $out));
    }

    /** {org_unit_id?, location_id?} Dead stock register: durable articles with page, receipt, cost, condemnation and disposal reference. */
    public function deadStock(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $where = ['profiled' => 1];
        $units = $this->visibleUnits($actor);
        if (($unit = self::id($filters['org_unit_id'] ?? null)) !== null) {
            $units = $units === null || in_array($unit, $units, true) ? [$unit] : [];
        }
        if ($units !== null) {
            $where['org_unit_ids'] = $units;
        }
        if (($loc = self::id($filters['location_id'] ?? null)) !== null) {
            $where['location_id'] = $loc;
        }
        [$condemned, $disposed] = $this->model->deadStockRefs($branch);

        return array_map(static fn ($a) => ['asset_id' => (int) $a['id'], 'dead_stock_page' => $a['dead_stock_page'], 'received_on' => $a['acquired_on'], 'asset_code' => $a['asset_code'],
            'description' => trim($a['asset_name'] . ($a['model_number'] ? ' ' . $a['model_number'] : '') . ($a['serial_number'] ? ' (S/N ' . $a['serial_number'] . ')' : '')),
            'category_name' => $a['category_name'], 'org_unit_code' => $a['org_unit_code'], 'location_name' => $a['location_name'], 'quantity' => 1, 'cost' => $a['cost'], 'status' => $a['status'],
            'condemnation' => isset($condemned[(int) $a['id']]) ? $condemned[(int) $a['id']]['condemn_no'] : null,
            'disposal' => isset($disposed[(int) $a['id']]) ? $disposed[(int) $a['id']]['disposal_no'] . ' (' . $disposed[(int) $a['id']]['disposal_date'] . ')' : null],
            $this->model->assets($branch, $where));
    }

    /** GRN lines still to register, and registered assets whose invoice is not approved yet (cost provisional, not depreciated). */
    public function awaiting(array $actor): array
    {
        $this->assertReader($actor);
        $branch = $actor['branch_id'];

        return [
            'queue' => array_map(static fn ($q) => ['id' => (int) $q['id'], 'receipt_line_id' => (int) $q['receipt_line_id'], 'accepted_on' => $q['accepted_on'],
                'quantity' => (int) $q['quantity'], 'registered' => (int) $q['registered']], $this->model->queue($branch, ['open' => true])),
            'awaiting_invoice' => array_map(static fn ($a) => ['asset_id' => (int) $a['id'], 'asset_code' => $a['asset_code'], 'asset_name' => $a['asset_name'], 'order_line_id' => (int) $a['order_line_id'],
                'provisional_cost' => $a['cost'], 'put_to_use_date' => $a['put_to_use_date']], $this->model->assets($branch, ['status' => 'awaiting_invoice'])),
        ];
    }

    /** {days?} (default: the alert days of the settings) Active contracts ending from today to today + days. */
    public function expiring(array $actor, array $filters): array
    {
        $this->assertReader($actor);
        $branch = $actor['branch_id'];
        $days = filter_var($filters['days'] ?? $this->astSettingsRow($branch)['expiry_alert_days'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 3650]]);
        if ($days === false) {
            throw UniversityException::validation(['days' => 'Days: 0 to 3650.']);
        }
        $today = ($this->today)();
        $rows = $this->model->contracts($branch, ['status' => 'active', 'ending_from' => $today, 'ending_by' => self::addDays($today, $days)]);

        return ['days' => $days, 'contracts' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'contract_kind' => $c['contract_kind'], 'party_name' => $c['party_name'],
            'reference_no' => $c['reference_no'], 'end_date' => $c['end_date'], 'asset_count' => (int) $c['asset_count'], 'visits_per_year' => $c['visits_per_year'] === null ? null : (int) $c['visits_per_year']], $rows)];
    }

    /** {contract_kind: warranty|amc|insurance, date?} Assets not disposed without an active contract of that kind on the date. */
    public function uncovered(array $actor, array $filters): array
    {
        $this->assertReader($actor);
        $branch = $actor['branch_id'];
        $kind = $filters['contract_kind'] ?? 'insurance';
        if (!in_array($kind, ['warranty', 'amc', 'insurance'], true)) {
            throw UniversityException::validation(['contract_kind' => 'Choose one of: warranty, amc, insurance.']);
        }
        $errors = [];
        $date = $this->date($filters['date'] ?? ($this->today)(), 'date', $errors, true, 'Date');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $ids = array_map(static fn ($r) => (int) $r['asset_id'], $this->model->uncoveredAssets($branch, $kind, $date));

        return ['contract_kind' => $kind, 'date' => $date, 'assets' => $ids === [] ? [] : array_map(static fn ($a) => ['asset_id' => (int) $a['id'], 'asset_code' => $a['asset_code'],
            'asset_name' => $a['asset_name'], 'org_unit_code' => $a['org_unit_code'], 'cost' => $a['cost'], 'status' => $a['status']], $this->model->assets($branch, ['ids' => $ids]))];
    }

    /** Condemned assets waiting for disposal, with the auction they are in (if any). */
    public function condemned(array $actor): array
    {
        $this->assertReader($actor);
        $branch = $actor['branch_id'];
        $assets = $this->model->assets($branch, ['status' => 'condemned']);
        $inLots = array_flip($this->model->assetsInLiveLots($branch, array_map(static fn ($a) => (int) $a['id'], $assets)));
        [$condemned] = $this->model->deadStockRefs($branch);

        return array_map(static fn ($a) => ['asset_id' => (int) $a['id'], 'asset_code' => $a['asset_code'], 'asset_name' => $a['asset_name'], 'org_unit_code' => $a['org_unit_code'],
            'cost' => $a['cost'], 'book_value' => self::rupees(self::dbPaise($a['cost']) - self::dbPaise($a['accumulated_depreciation'])),
            'condemnation' => $condemned[(int) $a['id']]['condemn_no'] ?? null, 'in_auction' => isset($inLots[(int) $a['id']])], $assets);
    }

    /** {from?, to?} Disposed assets with book value, proceeds and gain or loss. */
    public function disposed(array $actor, array $input): array
    {
        $this->assertReader($actor);
        $branch = $actor['branch_id'];
        [$from, $to] = $this->period($branch, $input);
        $lines = $this->model->disposalLinesBetween($branch, $from, $to);
        $sum = ['cost' => 0, 'accumulated_depreciation' => 0, 'book_value' => 0, 'proceeds' => 0, 'gain_loss' => 0];
        foreach ($lines as $l) {
            foreach (array_keys($sum) as $k) {
                $sum[$k] += self::dbPaise($l[$k]);
            }
        }

        return ['from' => $from, 'to' => $to, 'lines' => array_map(static fn ($l) => ['asset_id' => (int) $l['asset_id'], 'disposal_id' => (int) $l['disposal_id'], 'disposal_date' => $l['disposal_date'],
            'cost' => $l['cost'], 'accumulated_depreciation' => $l['accumulated_depreciation'], 'book_value' => $l['book_value'], 'proceeds' => $l['proceeds'], 'gain_loss' => $l['gain_loss']], $lines),
            'total' => array_map(static fn ($v) => self::rupees($v), $sum)];
    }

    /**
     * Consistency of the register: accumulated depreciation = opening + posted lines, "depreciated up to" = last posted
     * line, current value = cost - depreciation (0 once disposed), statuses of assets and profiles agree, run totals and
     * disposal proceeds agree with their lines, queue counts agree with the assets registered.
     */
    public function consistency(array $actor): array
    {
        $this->assertReader($actor);
        $branch = $actor['branch_id'];
        $posted = $this->model->postedDepreciationByAsset($branch);
        $lastTo = $this->model->lastDepreciatedTo($branch);
        $problems = [];
        foreach ($this->model->allProfiles($branch) as $p) {
            $assetId = (int) $p['asset_id'];
            $cost = self::dbPaise($p['cost']);
            $acc = self::dbPaise($p['accumulated_depreciation']);
            $expected = self::dbPaise($p['opening_depreciation']) + ($posted[$assetId] ?? 0);
            if ($acc !== $expected) {
                $problems[] = ['check' => 'accumulated_depreciation', 'asset_code' => $p['asset_code'], 'found' => self::rupees($acc), 'expected' => self::rupees($expected)];
            }
            if (isset($lastTo[$assetId]) && $p['depreciated_to'] !== $lastTo[$assetId]) {
                $problems[] = ['check' => 'depreciated_to', 'asset_code' => $p['asset_code'], 'found' => $p['depreciated_to'], 'expected' => $lastTo[$assetId]];
            }
            $value = $p['status'] === 'disposed' ? 0 : $cost - $acc;
            if (self::dbPaise($p['current_value']) !== $value) {
                $problems[] = ['check' => 'current_value', 'asset_code' => $p['asset_code'], 'found' => $p['current_value'], 'expected' => self::rupees($value)];
            }
            if (($p['status'] === 'disposed') !== ($p['asset_status'] === 'disposed')) {
                $problems[] = ['check' => 'status', 'asset_code' => $p['asset_code'], 'found' => $p['asset_status'], 'expected' => $p['status'] === 'disposed' ? 'disposed' : 'not disposed'];
            }
            if ($acc > $cost) {
                $problems[] = ['check' => 'over_depreciated', 'asset_code' => $p['asset_code'], 'found' => self::rupees($acc), 'expected' => '<= ' . self::rupees($cost)];
            }
        }
        $docs = $this->model->documentMismatches($branch);
        foreach ($docs['runs'] as $r) {
            $problems[] = ['check' => 'run_total', 'asset_code' => null, 'found' => $r['ref'] . ': ' . $r['total'], 'expected' => $r['line_total']];
        }
        foreach ($docs['disposals'] as $d) {
            $problems[] = ['check' => 'disposal_proceeds', 'asset_code' => null, 'found' => $d['ref'] . ': ' . $d['total'], 'expected' => $d['line_total']];
        }
        foreach ($this->model->queueMismatches($branch) as $q) {
            $problems[] = ['check' => 'queue_registered', 'asset_code' => null, 'found' => 'queue ' . $q['id'] . ': ' . $q['registered'], 'expected' => $q['assets']];
        }

        return ['ok' => $problems === [], 'unprofiled_assets' => $this->model->countUnprofiled($branch), 'problems' => $problems];
    }

    // ================================================================ helpers

    /** [from, to] from the input, or the financial year of today. */
    private function period(int $branch, array $input): array
    {
        $errors = [];
        $from = $this->date($input['from'] ?? null, 'from', $errors, false, 'From');
        $to = $this->date($input['to'] ?? null, 'to', $errors, false, 'To');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($from === null || $to === null) {
            $y = $this->model->yearCovering($branch, ($this->today)());
            $start = $y['start_date'] ?? ((int) substr(($this->today)(), 0, 4) - (substr(($this->today)(), 5) < '04-01' ? 1 : 0)) . '-04-01';
            $from ??= $start;
            $to ??= $y['end_date'] ?? self::addDays((string) ((int) substr($start, 0, 4) + 1) . '-04-01', -1);
        }
        if ($to < $from) {
            throw UniversityException::validation(['to' => 'The end of the period cannot be before its start.']);
        }

        return [$from, $to];
    }

    private function assertReader(array $actor): void
    {
        $this->assertReady($actor);
        if (!$this->isFinance($actor) && !$this->isAssetOfficer($actor)) {
            throw new UniversityException(403, 'Only the finance office or the asset officer can see asset reports.', 'FORBIDDEN');
        }
    }
}
