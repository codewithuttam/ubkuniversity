<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityRecruitmentSupport.php';

/**
 * U11b reports (design section F): vacancy position, roster register and
 * backlog, advertisement pipeline, fees, committee composition, time to
 * hire and lapsed offers, and a candidate's score sheet. HR office.
 */
class UniversityRecruitmentReportService
{
    use UniversityFacultySupport;
    use UniversityRecruitmentSupport;

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit = null;
    private $today;
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityRecruitment';
    }

    /** Sanctioned, filled, in process and vacant by unit, designation and level (HR all; others their units). */
    public function vacancies(array $actor): array
    {
        $this->assertRecReady($actor);
        $f = $this->isHr($actor) ? [] : ['unit_ids' => $this->scopeUnits($actor)];
        $rows = [];
        $total = ['sanctioned' => 0, 'filled' => 0, 'in_process' => 0, 'vacant' => 0];
        foreach ($this->model->posts($actor['branch_id'], $f + ['status' => 'active']) as $p) {
            $filled = $this->model->filledCount($actor['branch_id'], (int) $p['org_unit_id'], (int) $p['designation_id']);
            $process = $this->model->inProcessCount((int) $p['id']);
            $vacant = max(0, (int) $p['sanctioned'] - $filled - $process);
            $rows[] = ['post_id' => (int) $p['id'], 'unit_name' => $p['unit_name'], 'designation_name' => $p['designation_name'], 'level_code' => $p['level_code'], 'cadre' => $p['cadre'],
                'sanctioned' => (int) $p['sanctioned'], 'filled' => $filled, 'in_process' => $process, 'vacant' => $vacant, 'over_filled' => $filled > (int) $p['sanctioned']];
            foreach (['sanctioned' => (int) $p['sanctioned'], 'filled' => $filled, 'in_process' => $process, 'vacant' => $vacant] as $k => $v) {
                $total[$k] += $v;
            }
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /** Every roster with points by category and status, and the backlog (reserved points advertised and not filled). */
    public function rosterRegister(array $actor): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $out = [];
        foreach ($this->model->rosters($actor['branch_id']) as $r) {
            $by = [];
            $backlog = [];
            foreach ($this->model->points((int) $r['id']) as $p) {
                $code = $p['category_code'] ?? 'none';
                $by[$code] ??= ['category' => $code, 'points' => 0, 'open' => 0, 'earmarked' => 0, 'filled' => 0, 'backlog' => 0];
                $by[$code]['points']++;
                $by[$code][$p['status']]++;
                if ($p['status'] === 'backlog') {
                    $backlog[] = ['point_no' => (int) $p['point_no'], 'category' => $code];
                }
            }
            $out[] = ['roster_id' => (int) $r['id'], 'name' => $r['name'], 'designation_name' => $r['designation_name'], 'unit_name' => $r['unit_name'], 'roster_kind' => $r['roster_kind'],
                'status' => $r['status'], 'by_category' => array_values($by), 'backlog' => $backlog];
        }

        return $out;
    }

    /** Applications by line, status and category, and fees, for one advertisement or all live ones. Filters: advert_id. */
    public function pipeline(array $actor, array $filters = []): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $f = ($id = self::id($filters['advert_id'] ?? null)) !== null ? ['advert_id' => $id] : [];
        $lines = [];
        foreach ($this->model->applications($actor['branch_id'], $f) as $a) {
            $key = (int) $a['line_id'];
            $lines[$key] ??= ['advert_id' => (int) $a['advert_id'], 'line_id' => $key, 'line_no' => (int) $a['line_no'], 'designation_name' => $a['designation_name'], 'unit_name' => $a['unit_name'],
                'by_status' => [], 'by_category' => [], 'fees_paid' => 0];
            $lines[$key]['by_status'][$a['status']] = ($lines[$key]['by_status'][$a['status']] ?? 0) + 1;
            if ($a['status'] !== 'draft') {
                $lines[$key]['by_category'][$a['category_code']] = ($lines[$key]['by_category'][$a['category_code']] ?? 0) + 1;
            }
        }
        foreach ($this->model->payments($actor['branch_id'], ['status' => 'paid']) as $p) {
            if (isset($lines[(int) $p['line_id']])) {
                $lines[(int) $p['line_id']]['fees_paid'] += self::dbPaise($p['amount']);
            }
        }

        return array_values(array_map(static fn ($l) => ['fees_paid' => self::rupees($l['fees_paid'])] + $l, $lines));
    }

    /** Fees collected and refunded between dates (paid dates), by mode, with refundable fees outstanding. Filters: from, to. */
    public function fees(array $actor, array $filters = []): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $errors = [];
        $from = $this->date($filters['from'] ?? null, 'from', $errors, false) ?? substr(($this->today)(), 0, 8) . '01';
        $to = $this->date($filters['to'] ?? null, 'to', $errors, false) ?? ($this->today)();
        $byMode = [];
        $collected = 0;
        $refunded = 0;
        foreach ($this->model->payments($actor['branch_id'], ['from' => $from, 'to' => $to]) as $p) {
            if (!in_array($p['status'], ['paid', 'refunded'], true)) {
                continue;
            }
            $amount = self::dbPaise($p['amount']);
            $byMode[$p['mode']] = ($byMode[$p['mode']] ?? 0) + $amount;
            $collected += $amount;
            if ($p['status'] === 'refunded') {
                $refunded += self::dbPaise($p['refund_amount']);
            }
        }
        $refundable = 0;
        foreach ($this->model->payments($actor['branch_id'], ['status' => 'paid']) as $p) {
            $a = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => (int) $p['application_id']]);
            if ($a['status'] === 'cancelled') {
                $refundable += self::dbPaise($p['amount']);
            }
        }

        return ['from' => $from, 'to' => $to, 'collected' => self::rupees($collected), 'refunded' => self::rupees($refunded),
            'by_mode' => array_map([self::class, 'rupees'], $byMode), 'refundable_now' => self::rupees($refundable)];
    }

    /** Lines past shortlisting with their committee problems (U11b-Q9). */
    public function committees(array $actor): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        require_once __DIR__ . '/UniversityRecruitmentSelectionService.php';
        $selection = new UniversityRecruitmentSelectionService($this->model, $this->scopes, null, null, null, $this->today, $this->now);
        $out = [];
        foreach ($this->model->adverts($actor['branch_id']) as $a) {
            foreach ($this->model->lines([(int) $a['id']]) as $l) {
                if (in_array($l['stage'], ['final', 'shortlisted', 'selection'], true)) {
                    $c = $selection->committee($actor, (int) $l['id']);
                    $out[] = ['advert_no' => $a['advert_no'], 'line_id' => (int) $l['id'], 'line_no' => (int) $l['line_no'], 'designation_name' => $l['designation_name'], 'stage' => $l['stage'],
                        'members' => count($c['members']), 'ok' => $c['composition']['ok'], 'problems' => $c['composition']['problems']];
                }
            }
        }

        return $out;
    }

    /** Offers with days from advertisement to joining; lapsed and declined offers. */
    public function hiring(array $actor): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $joined = [];
        $lost = [];
        foreach ($this->model->offers($actor['branch_id']) as $o) {
            $line = $this->model->row(UniversityRecruitmentModel::LINES, ['id' => (int) $o['line_id']]);
            $advert = $this->model->row(UniversityRecruitmentModel::ADVERTS, ['id' => (int) $line['advert_id']]);
            if ($o['status'] === 'joined') {
                $joined[] = ['letter_no' => $o['letter_no'], 'candidate_name' => $o['candidate_name'], 'advert_no' => $advert['advert_no'], 'published_on' => substr((string) $advert['published_at'], 0, 10),
                    'joined_on' => $o['joined_on'], 'days' => $advert['published_at'] === null ? null : self::daysBetween(substr((string) $advert['published_at'], 0, 10), (string) $o['joined_on'])];
            } elseif (in_array($o['status'], ['lapsed', 'declined', 'withdrawn'], true)) {
                $lost[] = ['letter_no' => $o['letter_no'], 'candidate_name' => $o['candidate_name'], 'advert_no' => $advert['advert_no'], 'status' => $o['status'], 'remarks' => $o['remarks']];
            }
        }
        $days = array_values(array_filter(array_column($joined, 'days'), static fn ($d) => $d !== null));

        return ['joined' => $joined, 'average_days' => $days === [] ? null : (int) round(array_sum($days) / count($days)), 'lost' => $lost];
    }

    /** A candidate's score sheet for one application (screening items, interview marks by member, final, rank): for information requests. */
    public function scoreSheet(array $actor, int $applicationId): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $a = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => $applicationId, 'fk_branchID' => $actor['branch_id']]);
        if ($a === null || $a['status'] === 'draft') {
            throw UniversityException::notFound('Application not found.');
        }
        $line = $this->model->row(UniversityRecruitmentModel::LINES, ['id' => (int) $a['line_id']]);
        $items = json_decode((string) $line['scheme_snapshot'], true) ?: [];
        $scores = $this->model->scoresOf([$applicationId])[$applicationId] ?? [];
        $members = [];
        foreach ($this->model->committeeMembers((int) $a['line_id']) as $m) {
            $members[(int) $m['id']] = ['role' => $m['role'], 'name' => $m['member_kind'] === 'staff' ? self::personName(['name' => $m['staff_name'], 'surname' => $m['staff_surname']]) : $m['external_name']];
        }
        $sel = $this->model->row(UniversityRecruitmentModel::SELECTIONS, ['line_id' => (int) $a['line_id']]);
        $entry = $sel === null ? null : $this->model->row(UniversityRecruitmentModel::MERIT, ['selection_id' => (int) $sel['id'], 'application_id' => $applicationId]);

        return ['application_no' => $a['application_no'], 'status' => $a['status'], 'eligibility_reason' => $a['eligibility_reason'],
            'screening' => array_map(static fn ($i) => ['item_code' => $i['code'], 'label' => $i['label'], 'max_points' => $i['max_points'], 'points' => $scores[$i['code']]['points'] ?? null,
                'source' => $scores[$i['code']]['source'] ?? null], $items),
            'screening_score' => $a['screening_score'], 'interview' => array_map(static fn ($m) => ['member' => $m['member_id'] === null ? 'Consolidated sheet' : ($members[(int) $m['member_id']]['name'] ?? null),
                'role' => $m['member_id'] === null ? null : ($members[(int) $m['member_id']]['role'] ?? null), 'marks' => $m['marks']], $this->model->interviewMarks([$applicationId])[$applicationId] ?? []),
            'interview_score' => $a['interview_score'], 'final_score' => $a['final_score'], 'weights' => ['screening' => $line['screening_weight'], 'interview' => $line['interview_weight']],
            'merit' => $entry === null ? null : ['list_kind' => $entry['list_kind'], 'rank_no' => (int) $entry['rank_no'], 'seat_category_id' => (int) $entry['category_id']]];
    }
}
