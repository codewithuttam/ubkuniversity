<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityCaseSupport.php';

/**
 * M18 reports and the public page (M18-Q9, Q10). Reports are for the grievance
 * office: register, pendency, overdue, time taken, and the annual report of a
 * case type (UGC SGRC figures, POSH section 21, SC/ST). Strict types show
 * counts and register lines only, never names or subjects. The public page
 * lists the cells, their members, how to complain, the deadlines and the
 * year's totals; it shows no case data.
 */
class UniversityCaseReportService
{
    use UniversityCaseSupport;

    public const REPORTS = ['register', 'pendency', 'overdue', 'time-taken', 'annual'];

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
        $this->auditModule = 'UniversityCases';
    }

    /** (?type_id, body_id, from, to, year) — office. */
    public function report(array $actor, string $name, array $f): array
    {
        $this->assertCaseReady($actor);
        $this->assertCaseOffice($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $today = ($this->today)();
        $year = $this->intIn($f['year'] ?? null, 2000, 2100, 'year', $errors, 'Year', (int) substr($today, 0, 4));
        $from = !empty($f['from']) ? $this->date($f['from'], 'from', $errors, false, 'From') : $year . '-01-01';
        $to = !empty($f['to']) ? $this->date($f['to'], 'to', $errors, false, 'To') : $year . '-12-31';
        $typeId = !empty($f['type_id']) ? self::id($f['type_id']) : null;
        $bodyId = !empty($f['body_id']) ? self::id($f['body_id']) : null;
        if (!in_array($name, self::REPORTS, true)) {
            throw UniversityException::notFound('Unknown report. Use one of ' . implode(', ', self::REPORTS) . '.');
        }
        if ($name === 'annual' && $typeId === null) {
            $errors['type_id'] = 'Choose the case type.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $base = array_filter(['type_id' => $typeId, 'body_id' => $bodyId], static fn ($v) => $v !== null);
        $line = function (array $c): array {
            $row = $this->presentRegister($c);
            if ($c['confidentiality'] !== 'strict') {
                $row['subject'] = $c['subject'];
            }

            return $row;
        };
        switch ($name) {
            case 'register':
                return ['from' => $from, 'to' => $to, 'rows' => array_map($line, $this->model->cases($b, $base + ['from' => $from, 'to' => $to], 5000))];
            case 'overdue':
                return ['on' => $today, 'rows' => array_map($line, $this->model->cases($b, $base + ['overdue_on' => $today], 5000))];
            case 'pendency':
                $out = [];
                foreach ($this->model->cases($b, $base + ['open' => true], 5000) as $c) {
                    $k = (int) $c['body_id'];
                    $out[$k] ??= ['body_id' => $k, 'body_code' => $c['body_code'], 'body_name' => $c['body_name'], 'open' => 0, 'overdue' => 0, 'by_status' => []];
                    $out[$k]['open']++;
                    $out[$k]['overdue'] += $this->isOverdue($c) ? 1 : 0;
                    $out[$k]['by_status'][$c['status']] = ($out[$k]['by_status'][$c['status']] ?? 0) + 1;
                }

                return ['on' => $today, 'rows' => array_values($out)];
            case 'time-taken':
                $out = [];
                foreach ($this->model->cases($b, $base + ['from' => $from, 'to' => $to], 5000) as $c) {
                    $type = $this->caseType($b, (int) $c['type_id']);
                    $k = (int) $c['type_id'];
                    $out[$k] ??= ['type_id' => $k, 'type_code' => $c['type_code'], 'type_name' => $c['type_name'], 'decision_days' => (int) $type['decision_days'],
                        'issued' => 0, 'within_deadline' => 0, 'average_days' => null, 'total_days' => 0];
                    $d = $this->model->decision((int) $c['id'], 'first');
                    if ($d !== null && $d['issued_on'] !== null) {
                        $days = self::daysBetween($c['received_on'], $d['issued_on']);
                        $out[$k]['issued']++;
                        $out[$k]['total_days'] += $days;
                        $out[$k]['within_deadline'] += $days <= (int) $type['decision_days'] ? 1 : 0;
                    }
                }
                foreach ($out as &$r) {
                    $r['average_days'] = $r['issued'] === 0 ? null : round($r['total_days'] / $r['issued'], 1);
                    unset($r['total_days']);
                }
                unset($r);

                return ['from' => $from, 'to' => $to, 'rows' => array_values($out)];
            default:
                return $this->annual($b, $typeId, $from, $to);
        }
    }

    /** Annual figures of a case type: UGC SGRC, POSH section 21 or the SC/ST cell report. Counts only. */
    private function annual(int $branchId, int $typeId, string $from, string $to): array
    {
        $type = $this->model->type($branchId, $typeId);
        if ($type === null) {
            throw UniversityException::notFound('Case type not found.');
        }
        $all = $this->model->cases($branchId, ['type_id' => $typeId], 100000);
        $received = $disposed = $pendingEnd = $pendingOver90 = $appealsFiled = $appealsDecided = 0;
        $outcomes = [];
        $actions = [];
        $byCategory = [];
        $over90From = self::addDays($to, -90);
        foreach ($all as $c) {
            $id = (int) $c['id'];
            if ($c['received_on'] >= $from && $c['received_on'] <= $to) {
                $received++;
                $cat = $c['category_name'] ?? 'Not given';
                $byCategory[$cat] = ($byCategory[$cat] ?? 0) + 1;
            }
            $first = $this->model->decision($id, 'first');
            $disposedOn = $first !== null && $first['issued_on'] !== null ? $first['issued_on'] : ($c['closed_on'] ?? null);
            if ($disposedOn !== null && $disposedOn >= $from && $disposedOn <= $to) {
                $disposed++;
                $o = $first['outcome'] ?? $c['outcome'] ?? 'closed';
                $outcomes[$o] = ($outcomes[$o] ?? 0) + 1;
            }
            if ($c['received_on'] <= $to && ($disposedOn === null || $disposedOn > $to)) {
                $pendingEnd++;
                if ($c['received_on'] < $over90From) {
                    $pendingOver90++;
                }
            }
            $appeal = $this->model->appeal($id);
            if ($appeal !== null && $appeal['filed_on'] >= $from && $appeal['filed_on'] <= $to) {
                $appealsFiled++;
            }
            $ad = $this->model->decision($id, 'appeal');
            if ($ad !== null && $ad['issued_on'] !== null && $ad['issued_on'] >= $from && $ad['issued_on'] <= $to) {
                $appealsDecided++;
            }
            foreach ($this->model->actionsTaken($id) as $a) {
                if ($a['order_date'] >= $from && $a['order_date'] <= $to) {
                    $actions[$a['action_kind']] = ($actions[$a['action_kind']] ?? 0) + 1;
                }
            }
        }
        $bodies = array_values(array_unique(array_merge([(int) $type['body_id']], array_map(static fn ($r) => (int) $r['body_id'], $this->model->typeBodies($typeId)))));
        $programmes = [];
        foreach ($bodies as $bid) {
            foreach ($this->model->awareness($branchId, ['body_id' => $bid, 'from' => $from, 'to' => $to]) as $w) {
                $programmes[] = ['held_on' => $w['held_on'], 'title' => $w['title'], 'body' => $w['body_name'], 'participants' => (int) $w['participants']];
            }
        }

        return ['type' => ['id' => (int) $type['id'], 'code' => $type['code'], 'name' => $type['name'], 'template_key' => $type['template_key']], 'from' => $from, 'to' => $to,
            'received' => $received, 'disposed' => $disposed, 'pending_at_end' => $pendingEnd, 'pending_over_90_days' => $pendingOver90,
            'appeals_filed' => $appealsFiled, 'appeals_decided' => $appealsDecided, 'outcomes' => $outcomes, 'actions' => $actions, 'by_category' => $byCategory,
            'awareness_programmes' => $programmes, 'awareness_count' => count($programmes)];
    }

    /** Public page (no login): active cells that take complaints, their members today, deadlines and the calendar year's totals. */
    public function publicPage(int $branchId): array
    {
        if (!$this->model->isCaseAvailable()) {
            throw new UniversityException(503, 'Not installed.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($branchId) !== 'university') {
            throw UniversityException::conflict('Not a university.', 'NOT_A_UNIVERSITY');
        }
        $today = ($this->today)();
        $year = substr($today, 0, 4);
        $members = function (int $bodyId) use ($today): array {
            $out = [];
            foreach ($this->model->seats($bodyId, $today) as $s) {
                $h = $this->holderOf($s, $today);
                if ($h['vacant']) {
                    continue;
                }
                $out[] = ['role' => $s['role'], 'name' => $s['seat_kind'] === 'student' ? 'Student representative' : $h['name'],
                    'designation' => $s['seat_kind'] === 'external' ? trim(implode(', ', array_filter([$s['ext_designation'], $s['ext_organisation']]))) : self::seatLabel($s)];
            }

            return $out;
        };
        $cells = [];
        foreach ($this->model->types($branchId, ['active' => 1]) as $t) {
            $cases = $this->model->cases($branchId, ['type_id' => (int) $t['id'], 'from' => $year . '-01-01', 'to' => $year . '-12-31'], 100000);
            $decided = count(array_filter($cases, static fn ($c) => !in_array($c['status'], self::BEFORE_DECISION, true)));
            $cells[] = ['name' => $t['name'], 'cell' => ['name' => $t['body_name'], 'members' => $members((int) $t['body_id'])],
                'appeal_to' => $t['appellate_body_id'] === null ? null : ['name' => $t['appellate_name'], 'members' => $members((int) $t['appellate_body_id']),
                    'within_days' => (int) $t['appeal_days']],
                'who_may_complain' => explode(',', (string) $t['complainant_kinds']), 'online' => (int) $t['allows_self_filing'] === 1,
                'how' => (int) $t['allows_self_filing'] === 1 ? 'Students and staff: log in and open "My cases". Others: write to the grievance office.' : 'Write to the grievance office.',
                'filing_within_days' => self::intOrNull($t['filing_days']), 'decision_within_days' => (int) $t['decision_days'],
                'confidential' => $t['confidentiality'] === 'strict',
                'totals' => ['year' => (int) $year, 'received' => count($cases), 'decided' => $decided, 'pending' => count($cases) - $decided]];
        }

        return ['institution' => $this->model->branchName($branchId), 'cells' => $cells];
    }
}
