<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFeeSupport.php';

/**
 * U7 reports (design docs/university/E6_U7_Student_Finance_Design.html,
 * section F): dues, overdue by age, defaulters, collection register, fee
 * type income, concession, scholarship and refund registers, advances held,
 * and the consistency report. Fee office and finance office.
 */
class UniversityFeeReportService
{
    use UniversityFeeSupport;

    public const REPORTS = ['dues', 'ageing', 'defaulters', 'collections', 'income', 'concessions', 'scholarships', 'refunds', 'advances', 'consistency'];

    private string $auditModule = 'UniversityFees';
    private $model;
    private ?UniversityScopeService $scopes;
    /** @var callable|null */
    private $audit;
    /** @var callable|null */
    private $poster = null;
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
    }

    public function report(array $actor, string $name, array $filters): array
    {
        $this->assertFeeReady($actor);
        if (!$this->isFeeOfficer($actor) && !$this->isFinance($actor)) {
            throw new UniversityException(403, 'Only the fee office or the finance office can see fee reports.', 'FORBIDDEN');
        }
        if (!in_array($name, self::REPORTS, true)) {
            throw UniversityException::notFound('Unknown report.');
        }
        $f = [];
        foreach (['programme_id', 'semester_no', 'category_id', 'academy_year_id', 'scheme_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $f[$key] = $v;
            }
        }
        $errors = [];
        $from = $this->date($filters['from'] ?? substr(($this->today)(), 0, 8) . '01', 'from', $errors, true, 'From');
        $to = $this->date($filters['to'] ?? ($this->today)(), 'to', $errors, true, 'To');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $branch = $actor['branch_id'];

        switch ($name) {
            case 'dues':
                return $this->dues($branch, $f, in_array($filters['group_by'] ?? null, ['programme', 'semester', 'category', 'student'], true) ? $filters['group_by'] : 'programme');
            case 'ageing':
                return $this->ageing($branch, $f);
            case 'defaulters':
                return $this->defaulters($branch, $f, self::paise($filters['min_overdue'] ?? '0.01') ?? 1);
            case 'collections':
                return $this->collections($branch, $from, $to, in_array($filters['group_by'] ?? null, ['day', 'mode', 'account_role', 'source'], true) ? $filters['group_by'] : 'day');
            case 'income':
                return ['from' => $from, 'to' => $to, 'rows' => array_map(static fn ($r) => ['feetype_id' => $r['feetype_id'] === null ? null : (int) $r['feetype_id'],
                    'feetype_name' => $r['line_kind'] === 'late_fee' ? 'Late fee' : ($r['feetype_name'] ?? 'Other'), 'line_kind' => $r['line_kind'], 'amount' => self::rupees(self::dbPaise($r['amount']))],
                    $this->model->incomeByFeeType($branch, $from, $to))];
            case 'concessions':
                return $this->concessionRegister($branch, $f);
            case 'scholarships':
                return $this->scholarshipRegister($branch, $f);
            case 'refunds':
                return ['rows' => array_map(static fn ($r) => ['id' => (int) $r['id'], 'refund_no' => $r['refund_no'], 'kind' => $r['kind'], 'student_name' => trim($r['firstname'] . ' ' . $r['lastname']),
                    'enrolment_no' => $r['enrolment_no'], 'request_date' => $r['request_date'], 'calculated_amount' => $r['calculated_amount'], 'approved_amount' => $r['approved_amount'],
                    'status' => $r['status'], 'paid_on' => $r['paid_on']], $this->model->refunds($branch, []))];
            case 'advances':
                $rows = $this->model->advances($branch);

                return ['total' => self::rupees(array_sum(array_map(static fn ($r) => self::dbPaise($r['advance']), $rows))),
                    'rows' => array_map(static fn ($r) => ['student_academic_id' => (int) $r['student_academic_id'], 'student_name' => trim($r['firstname'] . ' ' . $r['lastname']),
                        'enrolment_no' => $r['enrolment_no'], 'advance' => self::rupees(self::dbPaise($r['advance']))], $rows)];
            default:
                return $this->consistency($branch);
        }
    }

    /** Due and overdue per demand of open demands, grouped. */
    private function perDemand(int $branchId, array $f): array
    {
        $byDemand = [];
        foreach ($this->model->openLines($branchId, $f) as $l) {
            $byDemand[(int) $l['demand_id']][] = $l + ['status' => 'active', 'line_kind' => $l['line_kind'], 'refunded' => '0'];
        }
        $today = ($this->today)();
        $out = [];
        foreach ($byDemand as $demandId => $lines) {
            $instalments = $this->model->instalments($demandId);
            $out[$demandId] = ['lines' => $lines, 'first' => $lines[0], 'due' => array_sum(array_map([UniversityFeeLedger::class, 'open'], $lines)),
                'overdue' => UniversityFeeLedger::overdue($lines, $instalments, $today), 'units' => UniversityFeeLedger::units($lines, $instalments)];
        }

        return $out;
    }

    private function dues(int $branchId, array $f, string $groupBy): array
    {
        $groups = [];
        foreach ($this->perDemand($branchId, $f) as $d) {
            $l = $d['first'];
            $key = ['programme' => (string) $l['programme_code'], 'semester' => $l['programme_code'] . ' / ' . $l['semester_no'], 'category' => (string) ($l['category_id'] ?? 'none'),
                'student' => (string) $l['student_academic_id']][$groupBy];
            $g = $groups[$key] ?? ['group' => $key, 'students' => [], 'due' => 0, 'overdue' => 0] + ($groupBy === 'student' ? ['student_name' => trim($l['firstname'] . ' ' . $l['lastname']), 'enrolment_no' => $l['enrolment_no']] : []);
            $g['students'][(int) $l['student_academic_id']] = true;
            $g['due'] += $d['due'];
            $g['overdue'] += $d['overdue'];
            $groups[$key] = $g;
        }
        ksort($groups);

        return ['group_by' => $groupBy, 'rows' => array_values(array_map(static fn ($g) => ['students' => count($g['students']), 'due' => self::rupees($g['due']), 'overdue' => self::rupees($g['overdue'])] + $g, $groups))];
    }

    private function ageing(int $branchId, array $f): array
    {
        $buckets = ['0-30' => 0, '31-60' => 0, '61-90' => 0, '91+' => 0];
        $today = new DateTimeImmutable(($this->today)());
        foreach ($this->perDemand($branchId, $f) as $d) {
            foreach ($d['units'] as $u) {
                if ($u['open'] <= 0 || $u['due_date'] > $today->format('Y-m-d')) {
                    continue;
                }
                $days = (int) (new DateTimeImmutable($u['due_date']))->diff($today)->format('%a');
                $buckets[$days <= 30 ? '0-30' : ($days <= 60 ? '31-60' : ($days <= 90 ? '61-90' : '91+'))] += $u['open'];
            }
        }

        return ['rows' => array_map(static fn ($k, $v) => ['days_overdue' => $k, 'amount' => self::rupees($v)], array_keys($buckets), $buckets)];
    }

    private function defaulters(int $branchId, array $f, int $min): array
    {
        $students = [];
        foreach ($this->perDemand($branchId, $f) as $d) {
            $l = $d['first'];
            $s = $students[(int) $l['student_academic_id']] ?? ['student_academic_id' => (int) $l['student_academic_id'], 'student_name' => trim($l['firstname'] . ' ' . $l['lastname']),
                'enrolment_no' => $l['enrolment_no'], 'admission_no' => $l['admission_no'], 'programme_code' => $l['programme_code'], 'overdue' => 0, 'due' => 0];
            $s['overdue'] += $d['overdue'];
            $s['due'] += $d['due'];
            $students[(int) $l['student_academic_id']] = $s;
        }
        $rows = array_values(array_filter($students, static fn ($s) => $s['overdue'] >= $min));
        usort($rows, static fn ($a, $b) => $b['overdue'] <=> $a['overdue']);

        return ['rows' => array_map(static fn ($s) => ['overdue' => self::rupees($s['overdue']), 'due' => self::rupees($s['due'])] + $s, $rows)];
    }

    private function collections(int $branchId, string $from, string $to, string $groupBy): array
    {
        $groups = [];
        foreach ($this->model->receipts($branchId, ['from' => $from, 'to' => $to, 'status' => 'active'], 100000) as $r) {
            $key = ['day' => $r['receipt_date'], 'mode' => $r['mode'], 'account_role' => $r['account_role'], 'source' => $r['source']][$groupBy];
            $g = $groups[$key] ?? ['group' => $key, 'receipts' => 0, 'amount' => 0, 'late_fee' => 0, 'advance' => 0];
            $g['receipts']++;
            $g['amount'] += self::dbPaise($r['amount']);
            $g['late_fee'] += self::dbPaise($r['late_fee']);
            $g['advance'] += self::dbPaise($r['unallocated']);
            $groups[$key] = $g;
        }
        ksort($groups);
        $total = array_sum(array_column($groups, 'amount'));

        return ['from' => $from, 'to' => $to, 'group_by' => $groupBy, 'total' => self::rupees($total),
            'rows' => array_values(array_map(static fn ($g) => ['amount' => self::rupees($g['amount']), 'late_fee' => self::rupees($g['late_fee']), 'advance' => self::rupees($g['advance'])] + $g, $groups))];
    }

    private function concessionRegister(int $branchId, array $f): array
    {
        $rows = [];
        foreach ($this->model->concessions($branchId, isset($f['scheme_id']) ? ['scheme_id' => $f['scheme_id']] : []) as $c) {
            if (isset($f['category_id']) && (int) $c['category_id'] !== $f['category_id']) {
                continue;
            }
            $given = array_sum(array_map([self::class, 'dbPaise'], $this->model->adjustmentTotals('concession_id', (int) $c['id'], ['concession'])));
            $rows[] = ['id' => (int) $c['id'], 'scheme_code' => $c['scheme_code'], 'scheme_kind' => $c['scheme_kind'], 'student_name' => trim($c['firstname'] . ' ' . $c['lastname']),
                'enrolment_no' => $c['enrolment_no'], 'category_id' => $c['category_id'] === null ? null : (int) $c['category_id'], 'status' => $c['status'], 'given' => self::rupees($given)];
        }

        return ['total_given' => self::rupees(array_sum(array_map(static fn ($r) => self::dbPaise($r['given']), $rows))), 'rows' => $rows];
    }

    private function scholarshipRegister(int $branchId, array $f): array
    {
        $groups = [];
        foreach ($this->model->scholarships($branchId, array_intersect_key($f, ['scheme_id' => 1, 'academy_year_id' => 1])) as $w) {
            $key = $w['scheme_code'] . '|' . $w['status'];
            $g = $groups[$key] ?? ['scheme_code' => $w['scheme_code'], 'source' => $w['source'], 'payee' => $w['payee'], 'status' => $w['status'], 'awards' => 0, 'applied' => 0, 'sanctioned' => 0, 'received' => 0];
            $g['awards']++;
            $g['applied'] += self::dbPaise($w['amount_applied']);
            $g['sanctioned'] += self::dbPaise($w['amount_sanctioned']);
            $g['received'] += self::dbPaise($w['amount_received']);
            $groups[$key] = $g;
        }
        ksort($groups);

        return ['rows' => array_values(array_map(static fn ($g) => ['applied' => self::rupees($g['applied']), 'sanctioned' => self::rupees($g['sanctioned']), 'received' => self::rupees($g['received']),
            'pending' => self::rupees(max(0, $g['sanctioned'] - $g['received']))] + $g, $groups))];
    }

    /** Lines against allocations and adjustments, receipts against allocations / advance / refunds and their legacy rows, vouchers against receipts. */
    private function consistency(int $branchId): array
    {
        $lines = $this->model->lineMismatches($branchId);
        $receipts = $this->model->receiptMismatches($branchId);
        $postings = $this->model->postingMismatches($branchId);
        $demands = $this->model->demandTotalMismatches($branchId);

        return ['ok' => $lines === [] && $receipts === [] && $postings === [] && $demands === [], 'lines' => $lines, 'receipts' => $receipts, 'postings' => $postings, 'demands' => $demands];
    }
}
