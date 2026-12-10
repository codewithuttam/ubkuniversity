<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultySupport.php';

/**
 * U11a reports (design section F): staff strength, increments due, probation,
 * retirements, appraisal status, research summary, NPS / GPF contribution
 * statement, long leave and bonds, and the consistency check against the old
 * payroll and staff tables. HR / IQAC.
 */
class UniversityFacultyReportService
{
    use UniversityFacultySupport;

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private $today;
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    /** Active profiles counted by cadre, employment type, level and unit. */
    public function strength(array $actor): array
    {
        $this->ready($actor);
        $by = ['cadre' => [], 'employment_type' => [], 'level' => [], 'unit' => []];
        $rows = $this->model->profiles($actor['branch_id'], ['status' => 'active']);
        foreach ($rows as $p) {
            $by['cadre'][$p['cadre']] = ($by['cadre'][$p['cadre']] ?? 0) + 1;
            $by['employment_type'][$p['employment_type']] = ($by['employment_type'][$p['employment_type']] ?? 0) + 1;
            $level = $p['level_code'] ?? 'none';
            $by['level'][$level] = ($by['level'][$level] ?? 0) + 1;
            $unit = $p['unit_name'] ?? 'No unit';
            $by['unit'][$unit] = ($by['unit'][$unit] ?? 0) + 1;
        }

        return ['total' => count($rows)] + array_map(static fn ($g) => array_map(static fn ($k, $v) => ['key' => (string) $k, 'count' => $v], array_keys($g), $g), $by);
    }

    /** ?month=YYYY-MM (default this month): regular staff whose next increment falls in or before the month, with the cell it moves to. */
    public function incrementsDue(array $actor, array $filters): array
    {
        $this->ready($actor);
        $month = is_string($filters['month'] ?? null) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $filters['month']) ? $filters['month'] : substr(($this->today)(), 0, 7);
        $end = date('Y-m-t', strtotime($month . '-01'));
        $out = [];
        foreach ($this->model->profiles($actor['branch_id'], ['status' => 'active', 'employment_type' => 'regular']) as $p) {
            if ($p['next_increment_date'] === null || $p['next_increment_date'] > $end) {
                continue;
            }
            $next = $p['cell_id'] === null ? null : $this->nextCell((int) $p['cell_id']);
            $out[] = ['staff_id' => (int) $p['staff_id'], 'name' => self::personName($p), 'employee_id' => $p['employee_id'], 'level_code' => $p['level_code'],
                'cell_no' => $p['cell_no'] === null ? null : (int) $p['cell_no'], 'basic_pay' => $p['basic_pay'], 'next_increment_date' => $p['next_increment_date'],
                'next_cell_no' => $next === null ? null : (int) $next['cell_no'], 'next_basic' => $next['amount'] ?? null,
                'withheld' => $this->model->incrementWithheld((int) $p['staff_id'], $p['next_increment_date']), 'overdue' => $p['next_increment_date'] < $month . '-01'];
        }

        return ['month' => $month, 'rows' => $out];
    }

    /** ?within_days=90: not yet confirmed and the probation ends within the days (or has ended). */
    public function probationDue(array $actor, array $filters): array
    {
        $this->ready($actor);
        $errors = [];
        $days = $this->intIn($filters['within_days'] ?? null, 0, 730, 'within_days', $errors, 'Days', 90) ?? 90;
        $limit = self::addDays(($this->today)(), $days);
        $out = [];
        foreach ($this->model->profiles($actor['branch_id'], ['status' => 'active']) as $p) {
            if ($p['confirmation_date'] === null && $p['probation_end'] !== null && $p['probation_end'] <= $limit) {
                $out[] = ['staff_id' => (int) $p['staff_id'], 'name' => self::personName($p), 'employee_id' => $p['employee_id'], 'appointment_date' => $p['appointment_date'],
                    'probation_end' => $p['probation_end'], 'overdue' => $p['probation_end'] < ($this->today)()];
            }
        }

        return $out;
    }

    /** ?months=24: retirement dates within the months. */
    public function retirements(array $actor, array $filters): array
    {
        $this->ready($actor);
        $errors = [];
        $months = $this->intIn($filters['months'] ?? null, 1, 120, 'months', $errors, 'Months', 24) ?? 24;
        $limit = self::addMonths(($this->today)(), $months);
        $out = [];
        foreach ($this->model->profiles($actor['branch_id'], ['status' => 'active']) as $p) {
            if ($p['retirement_date'] !== null && $p['retirement_date'] <= $limit) {
                $out[] = ['staff_id' => (int) $p['staff_id'], 'name' => self::personName($p), 'employee_id' => $p['employee_id'], 'cadre' => $p['cadre'], 'unit_name' => $p['unit_name'],
                    'superannuation_age' => (int) $p['superannuation_age'], 'retirement_date' => $p['retirement_date'], 'pension_scheme' => $p['pension_scheme']];
            }
        }
        usort($out, static fn ($a, $b) => strcmp($a['retirement_date'], $b['retirement_date']));

        return $out;
    }

    /** ?academic_year=2025-26: every active teacher with the appraisal status and grade, and the grade counts. */
    public function appraisalStatus(array $actor, array $filters): array
    {
        $this->ready($actor);
        $year = is_string($filters['academic_year'] ?? null) && preg_match('/^\d{4}-\d{2}$/', $filters['academic_year']) ? $filters['academic_year'] : null;
        if ($year === null) {
            throw UniversityException::validation(['academic_year' => 'Choose an academic year, e.g. 2025-26.']);
        }
        $byStaff = [];
        foreach ($this->model->appraisals($actor['branch_id'], ['academic_year' => $year]) as $a) {
            $byStaff[(int) $a['staff_id']] = $a;
        }
        $rows = [];
        $grades = [];
        foreach ($this->model->profiles($actor['branch_id'], ['status' => 'active', 'cadre' => 'teaching']) as $p) {
            $a = $byStaff[(int) $p['staff_id']] ?? null;
            $status = $a['status'] ?? 'not_opened';
            if ($a !== null && $a['grade'] !== null) {
                $grades[$a['grade']] = ($grades[$a['grade']] ?? 0) + 1;
            }
            $rows[] = ['staff_id' => (int) $p['staff_id'], 'name' => self::personName($p), 'unit_name' => $p['unit_name'], 'appraisal_id' => $a === null ? null : (int) $a['id'],
                'status' => $status, 'grade' => $a['grade'] ?? null, 'research_score' => $a['research_score'] ?? null];
        }

        return ['academic_year' => $year, 'grades' => $grades, 'rows' => $rows];
    }

    /** ?from=&to= (default the last 12 months): verified outputs by unit and kind, with indexing counts. */
    public function research(array $actor, array $filters): array
    {
        $this->ready($actor);
        $errors = [];
        $to = $this->date($filters['to'] ?? null, 'to', $errors, false) ?? ($this->today)();
        $from = $this->date($filters['from'] ?? null, 'from', $errors, false) ?? self::addYearsExact($to, -1);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $outputs = $this->model->outputs($actor['branch_id'], ['status' => 'verified', 'from' => $from, 'to' => $to]);
        $authors = $this->model->authorsOf(array_map(static fn ($o) => (int) $o['id'], $outputs));
        $units = [];
        foreach ($this->model->profiles($actor['branch_id'], []) as $p) {
            $units[(int) $p['staff_id']] = $p['unit_name'] ?? 'No unit';
        }
        $byKind = [];
        $byUnit = [];
        $index = ['ugc_care' => 0, 'scopus' => 0, 'wos' => 0];
        foreach ($outputs as $o) {
            $byKind[$o['output_kind']] = ($byKind[$o['output_kind']] ?? 0) + 1;
            $index['ugc_care'] += (int) $o['is_ugc_care'];
            $index['scopus'] += (int) $o['is_scopus'];
            $index['wos'] += (int) $o['is_wos'];
            $seen = [];
            foreach ($authors[(int) $o['id']] ?? [] as $a) {
                $u = $a['staff_id'] === null ? null : ($units[(int) $a['staff_id']] ?? null);
                if ($u !== null && !isset($seen[$u])) {
                    $seen[$u] = true;
                    $byUnit[$u][$o['output_kind']] = ($byUnit[$u][$o['output_kind']] ?? 0) + 1;
                }
            }
        }

        return ['from' => $from, 'to' => $to, 'total' => count($outputs), 'by_kind' => $byKind, 'indexed' => $index,
            'by_unit' => array_map(static fn ($u, $k) => ['unit_name' => $u, 'by_kind' => $k, 'total' => array_sum($k)], array_keys($byUnit), $byUnit)];
    }

    /**
     * ?month=YYYY-MM: NPS (employee and employer share of basic + DA), GPF minimum subscription (on basic) and CPF / EPF members, at the month's DA rate (U11-Q10).
     * A statement only: the old payroll deductions are not changed.
     */
    public function contributions(array $actor, array $filters): array
    {
        $this->ready($actor);
        $month = is_string($filters['month'] ?? null) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $filters['month']) ? $filters['month'] : substr(($this->today)(), 0, 7);
        $s = $this->facSettings($actor['branch_id']);
        $da = $this->model->daRateOn($actor['branch_id'], $month . '-01');
        $rows = [];
        $tot = ['basic' => 0, 'da' => 0, 'nps_employee' => 0, 'nps_employer' => 0, 'gpf' => 0];
        foreach ($this->model->profiles($actor['branch_id'], ['status' => 'active']) as $p) {
            if (!in_array($p['pension_scheme'], ['nps', 'ops_gpf', 'cpf', 'epf'], true)) {
                continue;
            }
            $basic = self::dbPaise($p['basic_pay']);
            $daAmt = $da === null ? 0 : self::percentOf($basic, (string) $da['percent']);
            $row = ['staff_id' => (int) $p['staff_id'], 'name' => self::personName($p), 'employee_id' => $p['employee_id'], 'scheme' => $p['pension_scheme'],
                'account' => $p['pension_scheme'] === 'nps' ? $p['pran'] : ($p['pension_scheme'] === 'ops_gpf' ? $p['gpf_no'] : $p['cpf_epf_no']),
                'basic' => self::rupees($basic), 'da' => self::rupees($daAmt), 'nps_employee' => null, 'nps_employer' => null, 'gpf_minimum' => null];
            $tot['basic'] += $basic;
            $tot['da'] += $daAmt;
            if ($p['pension_scheme'] === 'nps') {
                $e = self::percentOf($basic + $daAmt, (string) $s['nps_employee_percent']);
                $r = self::percentOf($basic + $daAmt, (string) $s['nps_employer_percent']);
                $row['nps_employee'] = self::rupees($e);
                $row['nps_employer'] = self::rupees($r);
                $tot['nps_employee'] += $e;
                $tot['nps_employer'] += $r;
            } elseif ($p['pension_scheme'] === 'ops_gpf') {
                $g = self::percentOf($basic, (string) $s['gpf_min_percent']);
                $row['gpf_minimum'] = self::rupees($g);
                $tot['gpf'] += $g;
            }
            $rows[] = $row;
        }

        return ['month' => $month, 'da_percent' => $da['percent'] ?? null, 'rates' => ['nps_employee' => $s['nps_employee_percent'], 'nps_employer' => $s['nps_employer_percent'], 'gpf_minimum' => $s['gpf_min_percent']],
            'rows' => $rows, 'totals' => array_map([self::class, 'rupees'], $tot), 'missing_account' => count(array_filter($rows, static fn ($r) => $r['account'] === null))];
    }

    /** ?date= (default today): people on long leave that day. */
    public function onLeave(array $actor, array $filters): array
    {
        $this->ready($actor);
        $errors = [];
        $date = $this->date($filters['date'] ?? null, 'date', $errors, false) ?? ($this->today)();

        return array_map(static fn ($l) => ['id' => (int) $l['id'], 'staff_id' => (int) $l['staff_id'], 'name' => trim($l['name'] . ' ' . $l['surname']), 'leave_kind' => $l['leave_kind'],
            'from_date' => $l['from_date'], 'to_date' => $l['to_date'], 'status' => $l['status']],
            array_values(array_filter($this->model->leaves($actor['branch_id'], ['on_date' => $date]), static fn ($l) => in_array($l['status'], ['approved', 'returned_to_duty'], true))));
    }

    /** Study leave and sabbatical bonds still running, and bonds broken by a separation before they ended. */
    public function bonds(array $actor): array
    {
        $this->ready($actor);
        $today = ($this->today)();
        $out = [];
        foreach ($this->model->leaves($actor['branch_id'], []) as $l) {
            if ($l['bond_years'] === null || !in_array($l['status'], ['approved', 'returned_to_duty'], true)) {
                continue;
            }
            $until = self::addMonths($l['actual_return'] ?? self::addDays($l['to_date'], 1), (int) round((float) $l['bond_years'] * 12));
            $p = $this->model->profile($actor['branch_id'], (int) $l['staff_id']);
            $broken = $p['status'] === 'separated' && $p['separated_on'] !== null && $p['separated_on'] < $until;
            if ($until >= $today || $broken) {
                $out[] = ['leave_id' => (int) $l['id'], 'staff_id' => (int) $l['staff_id'], 'name' => trim($l['name'] . ' ' . $l['surname']), 'leave_kind' => $l['leave_kind'],
                    'bond_amount' => $l['bond_amount'], 'bond_years' => $l['bond_years'], 'bond_until' => $until, 'separated_on' => $p['separated_on'], 'broken' => $broken];
            }
        }

        return $out;
    }

    /**
     * Profiles whose basic pay differs from staff_payroll, staff who left in the old tables while the profile is active, approved pay changes past their date
     * that are not applied, and regular staff whose increment is more than a month overdue.
     */
    public function consistency(array $actor): array
    {
        $this->ready($actor);
        $today = ($this->today)();
        $payroll = [];
        $left = [];
        foreach ($this->model->staffOverview($actor['branch_id']) as $r) {
            if ($r['profile_id'] === null || $r['profile_status'] !== 'active') {
                continue;
            }
            if ($r['payroll_basic'] !== null && self::dbPaise($r['payroll_basic']) !== self::dbPaise($r['basic_pay'])) {
                $payroll[] = ['staff_id' => (int) $r['id'], 'name' => trim($r['name'] . ' ' . $r['surname']), 'profile_basic' => $r['basic_pay'], 'payroll_basic' => $r['payroll_basic']];
            }
            $leaving = is_string($r['date_of_leaving']) && preg_match('/^\d{4}-\d{2}-\d{2}/', $r['date_of_leaving']) && !str_starts_with($r['date_of_leaving'], '0000') ? substr($r['date_of_leaving'], 0, 10) : null;
            if ($r['status'] !== 'Active' || ($leaving !== null && $leaving < $today)) {
                $left[] = ['staff_id' => (int) $r['id'], 'name' => trim($r['name'] . ' ' . $r['surname']), 'staff_status' => $r['status'], 'date_of_leaving' => $leaving];
            }
        }
        $stale = array_map(static fn ($c) => ['pay_change_id' => (int) $c['id'], 'staff_id' => (int) $c['staff_id'], 'name' => trim($c['name'] . ' ' . $c['surname']),
            'change_kind' => $c['change_kind'], 'effective_date' => $c['effective_date']], $this->model->payChanges($actor['branch_id'], ['status' => 'approved', 'due_by' => $today]));
        $overdue = [];
        $limit = self::addMonths($today, -1);
        foreach ($this->model->profiles($actor['branch_id'], ['status' => 'active', 'employment_type' => 'regular']) as $p) {
            if ($p['next_increment_date'] !== null && $p['next_increment_date'] < $limit && $p['cell_id'] !== null && $this->nextCell((int) $p['cell_id']) !== null && !$this->model->incrementWithheld((int) $p['staff_id'], $p['next_increment_date'])) {
                $overdue[] = ['staff_id' => (int) $p['staff_id'], 'name' => self::personName($p), 'next_increment_date' => $p['next_increment_date']];
            }
        }

        return ['ok' => $payroll === [] && $left === [] && $stale === [] && $overdue === [], 'payroll_mismatch' => $payroll, 'left_but_active' => $left,
            'approved_not_applied' => $stale, 'increments_overdue' => $overdue];
    }

    private function ready(array $actor): void
    {
        $this->assertFacReady($actor);
        $this->assertIqac($actor);
    }
}
