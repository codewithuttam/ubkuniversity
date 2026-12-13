<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityLegalSupport.php';

/**
 * U13a reports (U13-Q12) for the legal office: pending cases by court,
 * subject, department, role and age; contingent liability (money at stake on
 * pending cases, for the notes to accounts); advocate fees per case and per
 * advocate with what is billed and paid through M9; and "My legal work" for
 * any staff member (cases where they are the nodal officer, their tasks, the
 * coming hearings, judgments waiting for their appeal decision).
 */
class UniversityLegalReportService
{
    use UniversityLegalSupport;

    public const REPORTS = ['pending', 'contingent-liability', 'fees'];
    private const AGE_BUCKETS = ['under_1_year' => 1, '1_to_3_years' => 3, '3_to_5_years' => 5, '5_to_10_years' => 10, 'over_10_years' => PHP_INT_MAX];

    private $model;
    private $audit;
    private $today;
    private $now;
    private $vault = null;
    private ?string $fileRoot = null;
    private $workflow = null;
    private $pdf = null;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    public function report(array $actor, string $name, array $f): array
    {
        $this->assertLegalReady($actor);
        $this->assertLegalOffice($actor);
        switch ($name) {
            case 'pending':
                return $this->pending($actor);
            case 'contingent-liability':
                return $this->contingent($actor);
            case 'fees':
                return $this->fees($actor, $f);
        }
        throw UniversityException::notFound('Unknown report. Reports: ' . implode(', ', self::REPORTS) . '.');
    }

    /** Pending cases of the branch the actor may see (not those they are a party to). */
    private function pendingCases(array $actor): array
    {
        $rows = $this->model->legalCases($actor['branch_id'], ['status' => 'pending']);
        if (!empty($actor['is_admin'])) {
            return $rows;
        }
        $mine = array_flip($this->model->caseIdsWithStaff((int) $actor['id']));

        return array_values(array_filter($rows, static fn ($c) => !isset($mine[(int) $c['id']])));
    }

    private function ageBucket(array $c): string
    {
        $start = $c['filed_on'] ?? $c['notice_on'] ?? substr((string) $c['created_at'], 0, 10);
        $years = self::daysBetween($start, ($this->today)()) / 365.25;
        foreach (self::AGE_BUCKETS as $k => $limit) {
            if ($years < $limit) {
                return $k;
            }
        }

        return 'over_10_years';
    }

    private function pending(array $actor): array
    {
        $rows = $this->pendingCases($actor);
        $by = ['court' => [], 'subject' => [], 'department' => [], 'university_role' => [], 'age' => array_fill_keys(array_keys(self::AGE_BUCKETS), 0)];
        $today = ($this->today)();
        $contempt = array_flip($this->model->contemptCaseIds($actor['branch_id'], $today, array_map(static fn ($c) => (int) $c['id'], $rows)));
        foreach ($rows as $c) {
            $court = self::courtLabel($c);
            $by['court'][$court] = ($by['court'][$court] ?? 0) + 1;
            $by['subject'][$c['subject']] = ($by['subject'][$c['subject']] ?? 0) + 1;
            $by['department'][$c['unit_name']] = ($by['department'][$c['unit_name']] ?? 0) + 1;
            $by['university_role'][$c['university_role']] = ($by['university_role'][$c['university_role']] ?? 0) + 1;
            $by['age'][$this->ageBucket($c)]++;
        }
        $pairs = static function (array $m, string $key): array {
            arsort($m);
            $out = [];
            foreach ($m as $k => $n) {
                $out[] = [$key => (string) $k, 'cases' => $n];
            }

            return $out;
        };

        return ['as_on' => $today, 'total_pending' => count($rows), 'contempt_risk' => count($contempt),
            'by_court' => $pairs($by['court'], 'court'), 'by_subject' => $pairs($by['subject'], 'subject'), 'by_department' => $pairs($by['department'], 'department'),
            'by_role' => $pairs($by['university_role'], 'university_role'), 'by_age' => array_map(static fn ($k, $n) => ['age' => $k, 'cases' => $n], array_keys($by['age']), $by['age'])];
    }

    private function contingent(array $actor): array
    {
        $rows = array_filter($this->pendingCases($actor), static fn ($c) => $c['claim_direction'] !== null);
        $tot = ['payable' => ['claim' => 0, 'costs' => 0, 'cases' => 0], 'receivable' => ['claim' => 0, 'costs' => 0, 'cases' => 0]];
        $bySubject = [];
        $lines = [];
        foreach ($rows as $c) {
            $d = $c['claim_direction'];
            $claim = self::dbPaise($c['claim_amount']);
            $costs = self::dbPaise($c['costs_claimed']);
            $tot[$d]['claim'] += $claim;
            $tot[$d]['costs'] += $costs;
            $tot[$d]['cases']++;
            if ($d === 'payable') {
                $bySubject[$c['subject']] = ($bySubject[$c['subject']] ?? 0) + $claim + $costs;
            }
            $lines[] = ['case_id' => (int) $c['id'], 'case_no' => $c['case_no'], 'court' => self::courtLabel($c), 'court_number' => self::courtNumber($c), 'title' => $c['title'],
                'subject' => $c['subject'], 'direction' => $d, 'claim_amount' => self::rupees($claim), 'costs_claimed' => self::rupees($costs), 'total' => self::rupees($claim + $costs)];
        }
        arsort($bySubject);
        $money = static fn (array $t) => ['cases' => $t['cases'], 'claim' => self::rupees($t['claim']), 'costs' => self::rupees($t['costs']), 'total' => self::rupees($t['claim'] + $t['costs'])];

        return ['as_on' => ($this->today)(), 'contingent_liability' => $money($tot['payable']), 'contingent_asset' => $money($tot['receivable']),
            'liability_by_subject' => array_map(static fn ($k, $p) => ['subject' => $k, 'amount' => self::rupees($p)], array_keys($bySubject), $bySubject), 'cases' => $lines];
    }

    /** (?from, ?to fee dates) — per case and per advocate: entered, on a bill, paid (bill fully paid). */
    private function fees(array $actor, array $f): array
    {
        $errors = [];
        $filters = [];
        $from = $this->date($f['from'] ?? null, 'from', $errors, false, 'From');
        $to = $this->date($f['to'] ?? null, 'to', $errors, false, 'To');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($from !== null) {
            $filters['from'] = $from;
        }
        if ($to !== null) {
            $filters['to'] = $to;
        }
        $mine = empty($actor['is_admin']) ? array_flip($this->model->caseIdsWithStaff((int) $actor['id'])) : [];
        $byCase = [];
        $byAdv = [];
        $total = ['entered' => 0, 'billed' => 0, 'paid' => 0];
        foreach ($this->model->fees($actor['branch_id'], $filters) as $r) {
            if (isset($mine[(int) $r['case_id']])) {
                continue;
            }
            $p = self::dbPaise($r['amount']);
            $billed = $r['bill_id'] !== null && !in_array($r['bill_status'], ['rejected', 'cancelled'], true) ? $p : 0;
            $paid = $billed > 0 && $r['payment_status'] === 'paid' ? $p : 0;
            $add = static function (array $map, int $k, array $head) use ($p, $billed, $paid): array {
                $map[$k] ??= $head + ['entered' => 0, 'billed' => 0, 'paid' => 0];
                $map[$k]['entered'] += $p;
                $map[$k]['billed'] += $billed;
                $map[$k]['paid'] += $paid;

                return $map;
            };
            $byCase = $add($byCase, (int) $r['case_id'], ['case_id' => (int) $r['case_id'], 'case_no' => $r['case_no'], 'title' => $r['case_title']]);
            $byAdv = $add($byAdv, (int) $r['advocate_id'], ['advocate_id' => (int) $r['advocate_id'], 'advocate_name' => $r['advocate_name']]);
            $total['entered'] += $p;
            $total['billed'] += $billed;
            $total['paid'] += $paid;
        }
        $fmt = static fn (array $r) => array_merge($r, ['entered' => self::rupees($r['entered']), 'billed' => self::rupees($r['billed']), 'paid' => self::rupees($r['paid']),
            'not_billed' => self::rupees($r['entered'] - $r['billed'])]);

        return ['from' => $from, 'to' => $to, 'total' => $fmt($total), 'by_case' => array_values(array_map($fmt, $byCase)), 'by_advocate' => array_values(array_map($fmt, $byAdv))];
    }

    /** "My legal work" — any staff login. */
    public function myWork(array $actor): array
    {
        $this->assertLegalReady($actor);
        if (!empty($actor['is_admin'])) {
            throw UniversityException::conflict('"My legal work" is for staff logins. The administrator uses the legal attention list.', 'STAFF_ONLY');
        }
        $b = $actor['branch_id'];
        $staffId = (int) $actor['id'];
        $today = ($this->today)();
        $mine = array_flip($this->model->caseIdsWithStaff($staffId));
        $nodal = array_values(array_filter($this->model->legalCases($b, ['nodal_staff_id' => $staffId, 'sensitive' => 0]),
            static fn ($c) => !isset($mine[(int) $c['id']]) && in_array($c['status'], ['pending', 'disposed'], true)));
        $ids = array_map(static fn ($c) => (int) $c['id'], $nodal);
        $next = $this->model->nextHearingDates($ids, $today);
        $contempt = array_flip($this->model->contemptCaseIds($b, $today, $ids));
        $days = (int) $this->settingsOf($b)['cause_list_days'];
        $hearings = array_values(array_filter($this->model->causeList($b, $today, self::addDays($today, $days - 1)), static fn ($h) => in_array((int) $h['case_id'], $ids, true)));
        $decisions = [];
        $s = $this->settingsOf($b);
        if ($this->model->holdsPosition($b, $staffId, (string) $s['competent_position_code'], $today) || $this->model->holdsPosition($b, $staffId, (string) $s['alternate_position_code'], $today)) {
            foreach ($this->model->awaitingAppealDecision($b) as $c) {
                if ($this->legalAccess($actor, $c)['competent']) {
                    $decisions[] = $this->presentCaseLine($c) + ['limitation_date' => $c['limitation_date']];
                }
            }
        }

        return [
            'nodal_cases' => array_map(fn ($c) => $this->presentCaseLine($c) + ['next_hearing' => $next[(int) $c['id']] ?? null, 'contempt_risk' => isset($contempt[(int) $c['id']])], $nodal),
            'tasks' => array_map(static fn ($t) => ['id' => (int) $t['id'], 'case_id' => (int) $t['case_id'], 'case_no' => $t['case_no'],
                'case_title' => (int) $t['is_sensitive'] === 1 ? null : $t['case_title'], 'kind' => $t['kind'], 'title' => $t['title'], 'due_on' => $t['due_on'],
                'overdue' => $t['due_on'] < $today, 'contempt_risk' => $t['kind'] === 'compliance' && $t['order_id'] !== null && $t['due_on'] < $today],
                $this->model->tasks($b, ['responsible_staff_id' => $staffId, 'status' => 'open'])),
            'coming_hearings' => array_map(static fn ($h) => ['hearing_id' => (int) $h['id'], 'case_id' => (int) $h['case_id'], 'case_no' => $h['case_no'], 'hearing_date' => $h['hearing_date'],
                'stage' => $h['stage'], 'court' => self::courtLabel($h), 'title' => $h['title']], $hearings),
            'appeal_decisions_due' => $decisions,
        ];
    }
}
