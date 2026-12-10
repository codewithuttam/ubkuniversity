<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFinanceSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';

/**
 * M5 reports by tag (M5-Q9). They read the same voucher tables as the
 * existing accounts reports, so with no tag filter the totals equal the
 * existing trial balance; untagged amounts appear on a "Not tagged" row.
 *
 * Access: the finance office sees everything. Other staff (Dean, HOD, centre
 * head) see lines tagged with units in their M3 scope, and the statement of
 * a project of their unit or where they are the principal investigator.
 */
class UniversityFinanceReportService
{
    use UniversityFinanceSupport;

    /** group_by value => [line column, tag list kind] */
    private const GROUPS = [
        'fund'        => ['fund_id', 'fund'],
        'cost_centre' => ['cost_centre_id', 'cost_centre'],
        'org_unit'    => ['org_unit_id', 'org_unit'],
        'campus'      => ['campus_id', 'org_unit'],
        'budget_head' => ['budget_head_id', 'budget_head'],
        'project'     => ['project_id', 'project'],
    ];

    private $model;
    private ?UniversityScopeService $scopes;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
    }

    /** {from_date, to_date | period_id, group_by?, fund_id?, cost_centre_id?, org_unit_id?, campus_id?, budget_head_id?, project_id?} */
    public function trialBalance(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        [$from, $to] = $this->range($actor, $filters);
        $group = $filters['group_by'] ?? null;
        if ($group !== null && $group !== '' && !isset(self::GROUPS[$group])) {
            throw UniversityException::validation(['group_by' => 'Group by one of: ' . implode(', ', array_keys(self::GROUPS)) . '.']);
        }
        $group = $group === '' ? null : $group;
        $where = $this->tagFilters($actor, $filters);
        $rows = $this->model->totalsBy($actor['branch_id'], $group === null ? null : self::GROUPS[$group][0], $from, $to, $where);

        $groups = [];
        $debit = 0;
        $credit = 0;
        foreach ($rows as $r) {
            $key = $r['group_id'] === null ? 0 : (int) $r['group_id'];
            $d = self::dbPaise($r['debit']);
            $c = self::dbPaise($r['credit']);
            $groups[$key] ??= ['debit' => 0, 'credit' => 0, 'ledgers' => []];
            $groups[$key]['debit'] += $d;
            $groups[$key]['credit'] += $c;
            $groups[$key]['ledgers'][] = ['ledger_id' => (int) $r['ledger_id'], 'ledger_name' => $r['ledger_name'], 'ledger_code' => $r['ledger_code'], 'nature' => $r['nature'],
                'debit' => self::rupees($d), 'credit' => self::rupees($c), 'lines' => (int) $r['line_count']];
            $debit += $d;
            $credit += $c;
        }
        $labels = $group === null ? [] : $this->labels($actor['branch_id'], self::GROUPS[$group][1], array_keys($groups));
        $out = [];
        foreach ($groups as $key => $g) {
            $out[] = ['group_id' => $key === 0 ? null : $key, 'code' => $labels[$key]['code'] ?? null,
                'name' => $group === null ? 'All lines' : ($key === 0 ? 'Not tagged' : ($labels[$key]['name'] ?? '#' . $key)),
                'debit' => self::rupees($g['debit']), 'credit' => self::rupees($g['credit']), 'ledgers' => $g['ledgers']];
        }
        usort($out, static fn ($a, $b) => [$a['group_id'] === null, (string) $a['code']] <=> [$b['group_id'] === null, (string) $b['code']]);

        return ['from_date' => $from, 'to_date' => $to, 'group_by' => $group, 'groups' => $out,
            'totals' => ['debit' => self::rupees($debit), 'credit' => self::rupees($credit), 'balanced' => $debit === $credit]];
    }

    /** {from_date, to_date | period_id} Income, expense and balance per fund. */
    public function fundStatement(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        [$from, $to] = $this->range($actor, $filters);
        $rows = $this->model->totalsBy($actor['branch_id'], 'fund_id', $from, $to, $this->tagFilters($actor, $filters));
        $funds = [];
        foreach ($rows as $r) {
            $key = $r['group_id'] === null ? 0 : (int) $r['group_id'];
            $funds[$key] ??= ['income' => 0, 'expense' => 0];
            $net = self::dbPaise($r['debit']) - self::dbPaise($r['credit']);
            if ($r['nature'] === 'income') {
                $funds[$key]['income'] -= $net;
            } elseif ($r['nature'] === 'expense') {
                $funds[$key]['expense'] += $net;
            }
        }
        $labels = $this->labels($actor['branch_id'], 'fund', array_keys($funds));
        $out = [];
        $totals = ['income' => 0, 'expense' => 0];
        foreach ($funds as $key => $f) {
            $out[] = ['fund_id' => $key === 0 ? null : $key, 'code' => $labels[$key]['code'] ?? null, 'name' => $key === 0 ? 'Not tagged' : ($labels[$key]['name'] ?? '#' . $key),
                'fund_type' => $labels[$key]['fund_type'] ?? null, 'income' => self::rupees($f['income']), 'expense' => self::rupees($f['expense']), 'surplus' => self::rupees($f['income'] - $f['expense'])];
            $totals['income'] += $f['income'];
            $totals['expense'] += $f['expense'];
        }
        usort($out, static fn ($a, $b) => [$a['fund_id'] === null, (string) $a['code']] <=> [$b['fund_id'] === null, (string) $b['code']]);

        return ['from_date' => $from, 'to_date' => $to, 'funds' => $out,
            'totals' => ['income' => self::rupees($totals['income']), 'expense' => self::rupees($totals['expense']), 'surplus' => self::rupees($totals['income'] - $totals['expense'])]];
    }

    /** {from_date?, to_date?} Spent (expense ledgers) and received (income ledgers) against the sanctioned amount, by budget head. */
    public function projectStatement(array $actor, int $projectId, array $filters): array
    {
        $this->assertReady($actor);
        $project = $projectId > 0 ? $this->model->listRow('project', $actor['branch_id'], $projectId) : null;
        if ($project === null) {
            throw UniversityException::notFound('Project not found.');
        }
        if (!$this->isFinance($actor) && (int) ($project['pi_staff_id'] ?? 0) !== $actor['id'] && !in_array((int) $project['org_unit_id'], $this->units($actor), true)) {
            throw new UniversityException(403, 'This project belongs to a unit outside your scope.', 'FORBIDDEN');
        }
        $errors = [];
        $from = $this->date($filters['from_date'] ?? null, 'from_date', $errors, false, 'From date') ?? ($project['start_date'] ?? '2000-01-01');
        $to = $this->date($filters['to_date'] ?? null, 'to_date', $errors, false, 'To date') ?? ($this->today)();
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $heads = [];
        foreach ($this->model->totalsBy($actor['branch_id'], 'budget_head_id', $from, $to, ['project_id' => $projectId]) as $r) {
            $key = $r['group_id'] === null ? 0 : (int) $r['group_id'];
            $heads[$key] ??= ['spent' => 0, 'received' => 0];
            $net = self::dbPaise($r['debit']) - self::dbPaise($r['credit']);
            if ($r['nature'] === 'expense') {
                $heads[$key]['spent'] += $net;
            } elseif ($r['nature'] === 'income') {
                $heads[$key]['received'] -= $net;
            }
        }
        $labels = $this->labels($actor['branch_id'], 'budget_head', array_keys($heads));
        $out = [];
        $spent = 0;
        $received = 0;
        foreach ($heads as $key => $h) {
            $out[] = ['budget_head_id' => $key === 0 ? null : $key, 'code' => $labels[$key]['code'] ?? null, 'name' => $key === 0 ? 'No budget head' : ($labels[$key]['name'] ?? '#' . $key),
                'spent' => self::rupees($h['spent']), 'received' => self::rupees($h['received'])];
            $spent += $h['spent'];
            $received += $h['received'];
        }
        $sanctioned = self::dbPaise($project['sanctioned_amount']);

        return ['project' => ['id' => (int) $project['id'], 'code' => $project['code'], 'title' => $project['title'], 'fund_code' => $project['fund_code'], 'sponsor' => $project['sponsor'],
            'sanction_no' => $project['sanction_no'], 'sanctioned_amount' => $project['sanctioned_amount'], 'start_date' => $project['start_date'], 'end_date' => $project['end_date'], 'status' => $project['status']],
            'from_date' => $from, 'to_date' => $to, 'budget_heads' => $out,
            'totals' => ['spent' => self::rupees($spent), 'received' => self::rupees($received), 'balance_of_sanction' => self::rupees($sanctioned - $spent),
                'utilisation_percent' => $sanctioned > 0 ? self::rupees(intdiv($spent * 10000, $sanctioned)) : null]];
    }

    /** {from_date, to_date | period_id} Untagged lines per ledger. Finance office only. */
    public function untagged(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        [$from, $to] = $this->range($actor, $filters);
        $out = [];
        $lines = 0;
        foreach ($this->model->totalsBy($actor['branch_id'], null, $from, $to, ['untagged_only' => true]) as $r) {
            $out[] = ['ledger_id' => (int) $r['ledger_id'], 'ledger_name' => $r['ledger_name'], 'ledger_code' => $r['ledger_code'], 'nature' => $r['nature'],
                'debit' => self::rupees(self::dbPaise($r['debit'])), 'credit' => self::rupees(self::dbPaise($r['credit'])), 'lines' => (int) $r['line_count']];
            $lines += (int) $r['line_count'];
        }
        usort($out, static fn ($a, $b) => strcmp((string) $a['ledger_name'], (string) $b['ledger_name']));

        return ['from_date' => $from, 'to_date' => $to, 'untagged_lines' => $lines, 'ledgers' => $out];
    }

    /** Vouchers of a closed month created or changed after it was closed, and ledgers whose totals differ from the close snapshot (M5-Q7). Finance office only. */
    public function changedAfterClose(array $actor, int $periodId): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $period = $periodId > 0 ? $this->model->period($actor['branch_id'], $periodId) : null;
        if ($period === null) {
            throw UniversityException::notFound('Period not found.');
        }
        if ($period['closed_at'] === null) {
            throw UniversityException::conflict('This month has never been closed.', 'NOT_CLOSED');
        }
        $snapshot = array_column($this->model->snapshot($periodId), null, 'ledger_id');
        $current = array_column($this->model->ledgerTotals($period['start_date'], $period['end_date']), null, 'ledger_id');
        $ledgerIds = array_values(array_unique(array_map('intval', array_merge(array_keys($snapshot), array_keys($current)))));
        $names = $this->model->ledgers($ledgerIds);
        $diffs = [];
        foreach ($ledgerIds as $id) {
            $was = [self::dbPaise($snapshot[$id]['debit'] ?? null), self::dbPaise($snapshot[$id]['credit'] ?? null)];
            $now = [self::dbPaise($current[$id]['debit'] ?? null), self::dbPaise($current[$id]['credit'] ?? null)];
            if ($was !== $now) {
                $diffs[] = ['ledger_id' => $id, 'ledger_name' => $names[$id]['name'] ?? null, 'debit_at_close' => self::rupees($was[0]), 'credit_at_close' => self::rupees($was[1]),
                    'debit_now' => self::rupees($now[0]), 'credit_now' => self::rupees($now[1])];
            }
        }
        $vouchers = array_map(static fn ($v) => ['voucher_id' => (int) $v['id'], 'voucher_no' => $v['voucher_no'], 'voucher_type' => $v['voucher_type'], 'transaction_date' => $v['transaction_date'],
            'reference_module' => $v['reference_module'], 'reference_id' => $v['reference_id'] === null ? null : (int) $v['reference_id'], 'created_at' => $v['created_at'], 'updated_at' => $v['updated_at']],
            $this->model->vouchersChangedSince($period['start_date'], $period['end_date'], $period['closed_at']));

        return ['period' => ['id' => (int) $period['id'], 'year_code' => $period['year_code'], 'period_no' => (int) $period['period_no'], 'start_date' => $period['start_date'],
            'end_date' => $period['end_date'], 'status' => $period['status'], 'closed_at' => $period['closed_at']],
            'unchanged' => $diffs === [] && $vouchers === [], 'ledger_differences' => $diffs, 'vouchers_changed' => $vouchers,
            'note' => 'Deleted vouchers do not appear in the voucher list; they show as ledger differences.'];
    }

    /** @return array{0:string, 1:string} */
    private function range(array $actor, array $filters): array
    {
        $errors = [];
        $periodId = $filters['period_id'] ?? null;
        if ($periodId !== null && $periodId !== '') {
            $period = ctype_digit((string) $periodId) ? $this->model->period($actor['branch_id'], (int) $periodId) : null;
            if ($period === null) {
                throw UniversityException::notFound('Period not found.');
            }

            return [$period['start_date'], $period['end_date']];
        }
        $from = $this->date($filters['from_date'] ?? null, 'from_date', $errors, true, 'From date');
        $to = $this->date($filters['to_date'] ?? null, 'to_date', $errors, true, 'To date');
        if ($from !== null && $to !== null && $to < $from) {
            $errors['to_date'] = 'To date must be on or after from date.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$from, $to];
    }

    /** Tag filters from the request, plus the unit scope of non-finance staff. */
    private function tagFilters(array $actor, array $filters): array
    {
        $where = [];
        foreach (array_merge(UniversityFinanceModel::TAG_COLUMNS, ['campus_id']) as $column) {
            $value = $filters[$column] ?? null;
            if ($value !== null && $value !== '') {
                if (!ctype_digit((string) $value) || (int) $value <= 0) {
                    throw UniversityException::validation([$column => 'Must be an id.']);
                }
                $where[$column] = (int) $value;
            }
        }
        if (!$this->isFinance($actor)) {
            $units = $this->units($actor);
            if ($units === []) {
                throw new UniversityException(403, 'Finance reports are for the finance office and for staff with a unit scope.', 'FORBIDDEN');
            }
            $where['org_unit_ids'] = $units;
        }

        return $where;
    }

    /** @return list<int> */
    private function units(array $actor): array
    {
        return $this->scopes === null ? [] : $this->scopes->unitIdsFor($actor['branch_id'], $actor['id']);
    }

    /** @return array<int, array{code:?string, name:?string, fund_type?:?string}> */
    private function labels(int $branchId, string $kind, array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $rows = $kind === 'org_unit' ? array_values($this->model->orgUnits($branchId, $ids)) : $this->model->listRows($kind, $branchId, ['ids' => $ids]);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['id']] = ['code' => $r['code'], 'name' => $r['title'] ?? $r['name'], 'fund_type' => $r['fund_type'] ?? null];
        }

        return $out;
    }
}
