<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';
require_once APPPATH . 'models/UniversityResearchModel.php';

/**
 * Project head check of M13 (M13-Q4), used by M8 requisitions, M9 requests /
 * claims / bills and M13 engagements and pay sheets.
 *
 * For a project kept by M13 (a uni_rsh_projects row) in a branch where M13
 * is live:
 * - spent = posted voucher lines tagged with the project and a budget head,
 *   counted under the agency head that covers the budget head;
 * - committed = live documents naming the project that are not posted yet
 *   (M9 requests, claims, bills; M8 requisition lines; M13 pay sheets in
 *   approval and the remaining cost of engagements);
 * - head available = sanction of the head up to the current project year -
 *   spent - committed; with the "released" basis also never more than the
 *   money received (net of overhead, less refunds) - spent - committed.
 * Block mode refuses (409 PROJECT_HEAD_EXCEEDED), warn mode returns
 * warnings. The overhead head is never spent by documents (409
 * OVERHEAD_HEAD); a budget head no agency head covers is refused in block
 * mode (409 PROJECT_HEAD_UNMAPPED); a project needing a clearance without a
 * valid one is refused (409 CLEARANCE_MISSING). Projects not kept by M13, or
 * a branch where M13 is not live, are not checked. Money is integer paise.
 */
class UniversityResearchControl
{
    private ?UniversityResearchModel $model;
    /** @var callable */
    private $today;

    public function __construct(?UniversityResearchModel $model = null, ?callable $today = null)
    {
        $this->model = $model;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
    }

    private function model(): UniversityResearchModel
    {
        return $this->model ??= new UniversityResearchModel();
    }

    /** M13 tables exist and the branch switched M13 on. */
    public function isLive(int $branchId): bool
    {
        $db = $this->model()->db;
        if (!$db->table_exists(UniversityResearchModel::RSH_SETTINGS)) {
            return false;
        }
        $row = $db->select('is_live')->where('fk_branchID', $branchId)->get(UniversityResearchModel::RSH_SETTINGS)->row_array();

        return $row !== null && (int) $row['is_live'] === 1;
    }

    /** The M13 project (with its M5 row) or null when the project is not kept by M13. */
    public function managed(int $branchId, int $projectId): ?array
    {
        if (!$this->model()->db->table_exists(UniversityResearchModel::PROJECTS)) {
            return null;
        }

        return $this->model()->project($branchId, $projectId);
    }

    /** Project year (1-based) of a date, capped at the number of project years. */
    public static function projectYear(array $p, string $date): int
    {
        if ($p['start_date'] === null || $date < $p['start_date']) {
            return 1;
        }
        $years = (int) (new DateTime($p['start_date']))->diff(new DateTime($date))->y;

        return max(1, min((int) $p['project_years'], $years + 1));
    }

    /**
     * Head-wise position of a project.
     * @param array<string,int> $exclude [source => document id] left out of committed (the document being checked)
     */
    public function position(int $branchId, int $projectId, array $exclude = [], ?string $date = null): array
    {
        $m = $this->model();
        $p = $m->project($branchId, $projectId);
        if ($p === null) {
            throw UniversityException::notFound('Project not found.');
        }
        $date ??= ($this->today)();
        $year = self::projectYear($p, $date);
        $map = [];
        foreach ($m->headTypeBudgetHeads($branchId) as $typeId => $heads) {
            foreach ($heads as $h) {
                $map[(int) $h['id']] = (int) $typeId;
            }
        }
        $heads = [];
        foreach ($m->projectHeads($projectId) as $h) {
            $t = (int) $h['head_type_id'];
            $heads[$t] ??= ['head_type_id' => $t, 'code' => $h['head_code'], 'name' => $h['head_name'], 'kind' => $h['kind'], 'is_capital' => (int) $h['is_capital'] === 1,
                'sanctioned' => 0, 'sanctioned_to_date' => 0, 'by_year' => [], 'spent' => 0, 'committed' => 0];
            $amount = self::paise($h['sanctioned']);
            $heads[$t]['sanctioned'] += $amount;
            $heads[$t]['by_year'][(int) $h['year_no']] = $amount;
            if ((int) $h['year_no'] <= $year) {
                $heads[$t]['sanctioned_to_date'] += $amount;
            }
        }
        $unmapped = ['spent' => 0, 'committed' => 0];
        $add = function (?int $type, string $key, int $amount) use (&$heads, &$unmapped): void {
            if ($type !== null && isset($heads[$type])) {
                $heads[$type][$key] += $amount;
            } else {
                $unmapped[$key] += $amount;
            }
        };
        foreach ($m->spentByBudgetHead($projectId) as $budgetHead => $s) {
            $add($map[$budgetHead] ?? null, 'spent', self::paise($s['amount']));
        }
        $documents = [];
        foreach ($m->commitments($projectId, $exclude) as $c) {
            $amount = self::paise($c['amount']);
            $add($map[$c['budget_head_id']] ?? null, 'committed', $amount);
            $documents[] = $c + ['head_type_id' => $map[$c['budget_head_id']] ?? null];
        }
        $manpowerType = null;
        foreach ($heads as $t => $h) {
            if ($h['kind'] === 'manpower') {
                $manpowerType = $t;
                break;
            }
        }
        $mp = $m->manpowerCommitted($projectId, (int) ($exclude['uni_rsh_pay_sheet'] ?? 0), (int) ($exclude['uni_rsh_engagement'] ?? 0));
        $manpower = self::paise($mp['sheets']);
        // A pay sheet being checked pays its month: engagements count from the month after it.
        $through = isset($exclude['paid_through']) ? (string) $exclude['paid_through'] : null;
        foreach ($mp['engagements'] as $e) {
            $last = $mp['last_paid'][(int) $e['id']] ?? null;
            if ($through !== null && ($last === null || $through > $last)) {
                $last = $through;
            }
            $manpower += self::engagementRemaining($e, $last);
        }
        if ($manpower > 0) {
            $add($manpowerType, 'committed', $manpower);
            $documents[] = ['source' => 'uni_rsh_manpower', 'document_id' => $projectId, 'budget_head_id' => null, 'amount' => self::rupees($manpower), 'head_type_id' => $manpowerType];
        }
        $receipts = $m->receiptTotals($projectId);
        $refunds = $m->refundTotals($projectId);
        $received = self::paise($receipts['spendable']) - self::paise($refunds['unspent']);
        $spent = $unmapped['spent'];
        $committed = $unmapped['committed'];
        foreach ($heads as $h) {
            $spent += $h['spent'];
            $committed += $h['committed'];
        }
        $funds = $received - $spent - $committed;
        $basis = $p['available_basis'];
        foreach ($heads as $t => $h) {
            $own = $h['sanctioned_to_date'] - $h['spent'] - $h['committed'];
            $heads[$t]['available'] = $basis === 'released' ? min($own, $funds) : $own;
        }

        return ['project' => $p, 'year' => $year, 'basis' => $basis, 'heads' => $heads, 'unmapped' => $unmapped, 'documents' => $documents,
            'totals' => ['sanctioned' => self::paise($p['sanctioned_amount']), 'received' => self::paise($receipts['grant_received']), 'spendable_received' => $received,
                'overhead' => self::paise($receipts['overhead']), 'interest' => self::paise($receipts['interest']), 'interest_held' => self::paise($receipts['interest_held']),
                'refunded' => self::paise($refunds['unspent']) + self::paise($refunds['interest']), 'spent' => $spent, 'committed' => $committed, 'funds_available' => $funds]];
    }

    /** Estimated cost of an engagement from the month after the last paid month to its end (whole months, HRA included). */
    public static function engagementRemaining(array $e, ?string $lastPaidMonth): int
    {
        $first = substr((string) $e['from_date'], 0, 7);
        if ($lastPaidMonth !== null && $lastPaidMonth >= $first) {
            $first = (new DateTime($lastPaidMonth . '-01'))->modify('+1 month')->format('Y-m');
        }
        $last = substr((string) $e['to_date'], 0, 7);
        if ($first > $last) {
            return 0;
        }
        [$y1, $m1] = array_map('intval', explode('-', $first));
        [$y2, $m2] = array_map('intval', explode('-', $last));
        $months = ($y2 - $y1) * 12 + ($m2 - $m1) + 1;
        $monthly = self::paise($e['monthly_amount']);

        return $months * ($monthly + (int) round($monthly * (float) $e['hra_pct'] / 100));
    }

    /**
     * Checks spending about to be committed or posted.
     * @param list<array{project_id:int, budget_head_id?:?int, head_type_id?:?int, amount:int, date:string, field?:string}> $items amounts in paise
     * @param array<string,int> $exclude [source => document id]
     * @return list<string> warnings (warn mode, late equipment)
     */
    public function check(int $branchId, array $items, array $exclude = []): array
    {
        $items = array_values(array_filter($items, static fn ($i) => (int) ($i['project_id'] ?? 0) > 0 && (int) $i['amount'] > 0));
        if ($items === [] || !$this->isLive($branchId)) {
            return [];
        }
        $byProject = [];
        foreach ($items as $i) {
            $byProject[(int) $i['project_id']][] = $i;
        }
        $warnings = [];
        $settings = $this->model()->rshSettings($branchId) ?? ['late_equipment_months' => 3];
        foreach ($byProject as $projectId => $list) {
            $p = $this->managed($branchId, $projectId);
            if ($p === null) {
                continue;
            }
            $field = $list[0]['field'] ?? 'project_id';
            if ($p['status'] !== 'active') {
                throw self::refuse('Project ' . $p['code'] . ' is ' . $p['status'] . '; nothing more can be spent on it.', 'PROJECT_CLOSED', $field);
            }
            $date = max(array_column($list, 'date'));
            if ((int) $p['needs_clearance'] === 1 && $this->model()->validClearanceCount($projectId, $date) === 0) {
                throw self::refuse('Project ' . $p['code'] . ' needs an ethics / biosafety clearance valid on ' . $date . ' before anything is spent.', 'CLEARANCE_MISSING', $field);
            }
            $pos = $this->position($branchId, $projectId, $exclude, $date);
            $map = [];
            foreach ($this->model()->headTypeBudgetHeads($branchId) as $typeId => $heads) {
                foreach ($heads as $h) {
                    $map[(int) $h['id']] = (int) $typeId;
                }
            }
            $want = [];
            $fields = [];
            foreach ($list as $i) {
                $type = isset($i['head_type_id']) && $i['head_type_id'] !== null ? (int) $i['head_type_id'] : ($map[(int) ($i['budget_head_id'] ?? 0)] ?? null);
                $f = $i['field'] ?? 'project_id';
                if ($type === null || !isset($pos['heads'][$type])) {
                    $msg = 'Project ' . $p['code'] . ': the budget head is not covered by any head sanctioned for the project.';
                    if ($p['control_mode'] === 'block') {
                        throw self::refuse($msg, 'PROJECT_HEAD_UNMAPPED', $f);
                    }
                    $warnings[] = $msg;
                    continue;
                }
                if ($pos['heads'][$type]['kind'] === 'overhead' && empty($i['allow_overhead'])) {
                    throw self::refuse('Project ' . $p['code'] . ': the overhead head is used only for the institution\'s share; it cannot be spent.', 'OVERHEAD_HEAD', $f);
                }
                $want[$type] = ($want[$type] ?? 0) + (int) $i['amount'];
                $fields[$type] ??= $f;
                if ($pos['heads'][$type]['is_capital'] && $p['end_date'] !== null
                    && $i['date'] >= (new DateTime($p['end_date']))->modify('-' . (int) $settings['late_equipment_months'] . ' months')->format('Y-m-d')) {
                    $warnings[] = 'Project ' . $p['code'] . ': equipment in the last ' . (int) $settings['late_equipment_months'] . ' months of the project.';
                }
            }
            foreach ($want as $type => $amount) {
                $h = $pos['heads'][$type];
                if ($amount <= $h['available']) {
                    continue;
                }
                $msg = 'Project ' . $p['code'] . ', head ' . $h['code'] . ': ' . self::rupees($amount) . ' asked, ' . self::rupees(max(0, $h['available'])) . ' available ('
                    . ($pos['basis'] === 'released' ? 'money received and the head sanction to project year ' . $pos['year'] : 'head sanction to project year ' . $pos['year']) . ').';
                if ($p['control_mode'] === 'block') {
                    throw self::refuse($msg, 'PROJECT_HEAD_EXCEEDED', $fields[$type]);
                }
                $warnings[] = 'Over the project head. ' . $msg;
            }
        }

        return array_values(array_unique($warnings));
    }

    private static function refuse(string $message, string $code, string $field): UniversityException
    {
        return new UniversityException(409, $message, $code, [['field' => $field, 'message' => $message, 'code' => $code]]);
    }

    public static function paise($value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        $text = trim((string) $value);
        $negative = str_starts_with($text, '-');
        $text = ltrim($text, '-');
        if (!preg_match('/^(\d+)(?:\.(\d{1,2}))?/', $text, $m)) {
            return 0;
        }
        $v = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');

        return $negative ? -$v : $v;
    }

    public static function rupees(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $paise = abs($paise);

        return $sign . intdiv($paise, 100) . '.' . str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
    }
}
