<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityAssetSupport.php';

/**
 * M11 depreciation runs (design docs/university/E5_M11_Fixed_Assets_Design.html,
 * M11-Q5). The finance office makes a run up to a date (a draft that can be
 * checked line by line), then posts it: the lines are worked out again under
 * the locks (so nothing that changed since the draft is missed) and one
 * journal goes through the M5 adapter (Dr depreciation expense, Cr
 * accumulated depreciation, per role and tags). Only the latest posted run
 * can be undone, while its period is open. The settings row is the lock: one
 * run at a time, never two live runs for a date, never overlapping days.
 */
class UniversityAssetDepreciationService
{
    use UniversityAssetSupport;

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

    /** Filters: status. Finance office and asset officer. */
    public function runs(array $actor, array $filters): array
    {
        $this->assertReader($actor);
        $where = is_string($filters['status'] ?? null) && $filters['status'] !== '' ? ['status' => $filters['status']] : [];

        return array_map(fn ($r) => $this->presentRun($r, false), $this->model->runs($actor['branch_id'], $where));
    }

    public function run(array $actor, int $id): array
    {
        $this->assertReader($actor);
        $r = $this->model->run($actor['branch_id'], $id);
        if ($r === null) {
            throw UniversityException::notFound('Depreciation run not found.');
        }

        return $this->presentRun($r, true);
    }

    /** {up_to} Finance office: a draft run. */
    public function createRun(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $this->assertAstLive($branch);
        $errors = [];
        $upTo = $this->date($input['up_to'] ?? null, 'up_to', $errors, true, 'Up to');
        if ($upTo !== null && $upTo > ($this->today)()) {
            $errors['up_to'] = 'A run cannot go beyond today.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $upTo) {
            $this->model->lockAstSettings($branch);
            if (($draft = $this->model->latestRun($branch, ['draft'])) !== null) {
                throw UniversityException::conflict('Run ' . $draft['run_no'] . ' (up to ' . $draft['up_to'] . ') is still a draft. Post or discard it first.', 'RUN_DRAFT_EXISTS');
            }
            if (($last = $this->model->latestRun($branch, ['posted'])) !== null && $upTo <= $last['up_to']) {
                throw UniversityException::conflict('Depreciation is posted up to ' . $last['up_to'] . '; a new run must go beyond it.', 'RUN_BEFORE_LAST');
            }
            $year = $this->invYear($branch, $upTo);
            $this->fixCosts($actor, $branch, $this->model->orderLinesAwaitingInvoice($branch));
            [$lines, $total, $assets] = $this->compute($branch, $upTo, false);
            $id = $this->model->insertRun(['fk_branchID' => $branch, 'run_no' => $this->astNumber($branch, (int) $actor['id'], 'ast_dep_run', $upTo), 'up_to' => $upTo, 'year_id' => (int) $year['id'],
                'total' => self::rupees($total), 'assets_charged' => $assets, 'assets_skipped' => $this->model->awaitingInvoiceCount($branch, $upTo), 'created_by' => $actor['id']]);
            $this->model->insertDepLines(array_map(static fn ($l) => $l + ['run_id' => $id], $lines));

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['up_to' => $upTo], 'Depreciation run calculated');

        return $this->run($actor, $id);
    }

    /** Finance office: a draft run is dropped (its lines go with it). */
    public function discardRun(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($branch, $id) {
            $this->model->lockAstSettings($branch);
            $r = $this->requireRun($branch, $id);
            if ($r['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft run can be discarded; this one is ' . $r['status'] . '.', 'INVALID_STATUS');
            }
            $this->model->deleteRunLines($id);
            $this->model->updateRun($id, ['status' => 'discarded', 'total' => '0.00', 'assets_charged' => 0]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'discarded'], 'Depreciation run discarded');

        return $this->run($actor, $id);
    }

    /** Finance office: worked out again under the locks and posted as one journal. */
    public function postRun(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $result = $this->model->transaction(function () use ($actor, $branch, $id) {
            $this->model->lockAstSettings($branch);
            $r = $this->requireRun($branch, $id);
            if ($r['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft run can be posted; this one is ' . $r['status'] . '.', 'INVALID_STATUS');
            }
            $this->fixCosts($actor, $branch, $this->model->orderLinesAwaitingInvoice($branch));
            [$lines, $total, $assets] = $this->compute($branch, $r['up_to'], true);
            if ($lines === []) {
                throw UniversityException::conflict('Nothing to depreciate up to ' . $r['up_to'] . '. Discard the run.', 'NOTHING_TO_POST');
            }
            $recalculated = $total !== self::dbPaise($r['total']);
            $this->model->deleteRunLines($id);
            $this->model->insertDepLines(array_map(static fn ($l) => $l + ['run_id' => $id], $lines));
            $posting = $this->adapter()->post($actor, ['source_module' => 'uni_ast_depreciation', 'document_id' => $id, 'event' => 'posted', 'date' => $r['up_to'],
                'narration' => 'Depreciation ' . $r['run_no'] . ' up to ' . $r['up_to'], 'lines' => $this->journal($lines)]);
            $byAsset = [];
            foreach ($lines as $l) {
                $byAsset[$l['asset_id']] ??= ['amount' => 0, 'to' => $l['to_date']];
                $byAsset[$l['asset_id']]['amount'] += self::dbPaise($l['amount']);
                $byAsset[$l['asset_id']]['to'] = max($byAsset[$l['asset_id']]['to'], $l['to_date']);
            }
            $profiles = $this->model->lockAssets($branch, array_keys($byAsset));
            foreach ($byAsset as $assetId => $x) {
                $p = $profiles[$assetId];
                $acc = self::dbPaise($p['accumulated_depreciation']) + $x['amount'];
                $this->model->updateProfile($assetId, ['accumulated_depreciation' => self::rupees($acc), 'depreciated_to' => $x['to']]);
                $this->syncCurrentValue($assetId, self::dbPaise($p['cost']), $acc);
                $this->model->addEvent($branch, $assetId, 'depreciated', $r['up_to'], ['run' => $r['run_no'], 'amount' => self::rupees($x['amount'])], (int) $actor['id']);
            }
            $this->model->updateRun($id, ['status' => 'posted', 'total' => self::rupees($total), 'assets_charged' => $assets, 'assets_skipped' => $this->model->awaitingInvoiceCount($branch, $r['up_to']),
                'posting_id' => $posting['posting_id'], 'posted_by' => $actor['id'], 'posted_at' => ($this->now)()]);

            return ['recalculated' => $recalculated, 'voucher_id' => $posting['voucher_id']];
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'posted'] + $result, 'Depreciation run posted');

        return $this->run($actor, $id) + $result;
    }

    /** Finance office: the latest posted run is reversed (its period must be open); assets go back to where they were. */
    public function undoRun(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $this->model->lockAstSettings($branch);
            $r = $this->requireRun($branch, $id);
            $latest = $this->model->latestRun($branch, ['posted']);
            if ($r['status'] !== 'posted' || $latest === null || (int) $latest['id'] !== $id) {
                throw UniversityException::conflict('Only the latest posted run can be undone.', 'NOT_LATEST_RUN');
            }
            $lines = $this->model->depLines(['run_id' => $id]);
            $byAsset = [];
            foreach ($lines as $l) {
                $byAsset[(int) $l['asset_id']] ??= ['amount' => 0, 'from' => $l['from_date']];
                $byAsset[(int) $l['asset_id']]['amount'] += self::dbPaise($l['amount']);
                $byAsset[(int) $l['asset_id']]['from'] = min($byAsset[(int) $l['asset_id']]['from'], $l['from_date']);
            }
            $profiles = $this->model->lockAssets($branch, array_keys($byAsset));
            $disposed = array_filter($profiles, static fn ($p) => $p['status'] === 'disposed');
            if ($disposed !== []) {
                throw UniversityException::conflict('Assets of this run were disposed since (' . implode(', ', array_column($disposed, 'asset_code')) . '); the run can no longer be undone.', 'ASSET_DISPOSED');
            }
            $reversal = $this->adapter()->reverse($actor, 'uni_ast_depreciation', $id, 'posted', 'reversed', $r['up_to'], 'Undo of depreciation ' . $r['run_no']);
            foreach ($byAsset as $assetId => $x) {
                $p = $profiles[$assetId];
                $acc = self::dbPaise($p['accumulated_depreciation']) - $x['amount'];
                $back = self::addDays($x['from'], -1);
                $this->model->updateProfile($assetId, ['accumulated_depreciation' => self::rupees($acc), 'depreciated_to' => $back < $p['put_to_use_date'] ? null : $back]);
                $this->syncCurrentValue($assetId, self::dbPaise($p['cost']), $acc);
                $this->model->addEvent($branch, $assetId, 'depreciation_reversed', $r['up_to'], ['run' => $r['run_no'], 'amount' => self::rupees($x['amount'])], (int) $actor['id']);
            }
            $this->model->updateRun($id, ['status' => 'reversed', 'reversal_posting_id' => $reversal['posting_id'], 'reversed_by' => $actor['id'], 'reversed_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'posted'], ['status' => 'reversed'], 'Depreciation run undone');

        return $this->run($actor, $id);
    }

    // ================================================================ helpers

    /** Lines (rows for uni_ast_dep_lines without run_id), total paise, assets charged. $lock: lock the profiles first. */
    private function compute(int $branch, string $upTo, bool $lock): array
    {
        $profiles = $this->model->depreciable($branch, $upTo);
        if ($lock && $profiles !== []) {
            $this->model->lockAssets($branch, array_map(static fn ($p) => (int) $p['asset_id'], $profiles));
            $profiles = $this->model->depreciable($branch, $upTo);
        }
        $engine = $this->engine();
        $rules = [];
        $lines = [];
        $total = 0;
        $assets = 0;
        foreach ($profiles as $p) {
            $cat = (int) $p['asset_category_id'];
            $rules[$cat] ??= $this->model->categoryRule($cat) ?? ['expense_role' => 'depreciation_expense', 'accdep_role' => 'accumulated_depreciation'];
            $slices = $engine->slices($p, $upTo);
            if ($slices !== []) {
                $assets++;
            }
            foreach ($slices as $s) {
                $lines[] = ['asset_id' => (int) $p['asset_id'], 'from_date' => $s['from_date'], 'to_date' => $s['to_date'], 'days' => $s['days'], 'base_amount' => self::rupees($s['base']),
                    'amount' => self::rupees($s['amount']), 'expense_role' => $rules[$cat]['expense_role'], 'accdep_role' => $rules[$cat]['accdep_role']] + $s['tags'];
                $total += $s['amount'];
            }
        }

        return [$lines, $total, $assets];
    }

    /** Dr expense / Cr accumulated depreciation, summed per role and tags. */
    private function journal(array $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            $tags = self::postingTags($l);
            $key = json_encode($tags);
            foreach ([['expense_role', 'Dr'], ['accdep_role', 'Cr']] as [$roleKey, $side]) {
                $k = $side . ':' . $l[$roleKey] . ':' . $key;
                $out[$k] ??= ['role' => $l[$roleKey], 'entry_type' => $side, 'amount' => 0, 'tags' => $tags];
                $out[$k]['amount'] += self::dbPaise($l['amount']);
            }
        }

        return array_values(array_map(static fn ($x) => ['amount' => self::rupees($x['amount'])] + $x, $out));
    }

    private function requireRun(int $branch, int $id): array
    {
        $r = $this->model->run($branch, $id, true);
        if ($r === null) {
            throw UniversityException::notFound('Depreciation run not found.');
        }

        return $r;
    }

    private function assertReader(array $actor): void
    {
        $this->assertReady($actor);
        if (!$this->isFinance($actor) && !$this->isAssetOfficer($actor)) {
            throw new UniversityException(403, 'Only the finance office or the asset officer can see depreciation runs.', 'FORBIDDEN');
        }
    }

    private function presentRun(array $r, bool $lines): array
    {
        $out = ['id' => (int) $r['id'], 'run_no' => $r['run_no'], 'up_to' => $r['up_to'], 'year_id' => (int) $r['year_id'], 'year_code' => $r['year_code'], 'status' => $r['status'], 'total' => $r['total'],
            'assets_charged' => (int) $r['assets_charged'], 'assets_skipped' => (int) $r['assets_skipped'], 'posting_id' => $r['posting_id'] === null ? null : (int) $r['posting_id'],
            'reversal_posting_id' => $r['reversal_posting_id'] === null ? null : (int) $r['reversal_posting_id'], 'created_by' => (int) $r['created_by'], 'created_at' => $r['created_at'],
            'posted_at' => $r['posted_at'], 'reversed_at' => $r['reversed_at']];
        if ($lines) {
            $out['lines'] = array_map(static fn ($l) => ['asset_id' => (int) $l['asset_id'], 'asset_code' => $l['asset_code'], 'asset_name' => $l['asset_name'], 'from_date' => $l['from_date'],
                'to_date' => $l['to_date'], 'days' => (int) $l['days'], 'base_amount' => $l['base_amount'], 'amount' => $l['amount'], 'org_unit_code' => $l['org_unit_code'],
                'fund_id' => $l['fund_id'] === null ? null : (int) $l['fund_id'], 'budget_head_id' => $l['budget_head_id'] === null ? null : (int) $l['budget_head_id'],
                'expense_role' => $l['expense_role'], 'accdep_role' => $l['accdep_role']], $this->model->depLines(['run_id' => (int) $r['id']]));
        }

        return $out;
    }
}
