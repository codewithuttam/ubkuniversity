<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPhdSupport.php';
require_once __DIR__ . '/UniversityPhdSetupService.php';

/**
 * U8 reports (design section F): dashboard, scholar register, supervisor
 * load against quota, progress reports due, minimum / maximum period alerts,
 * theses under evaluation with reports overdue (PhD cell), fellowships, and
 * the PhD figures for NAAC, NIRF and AISHE with the records behind each one.
 * Staff who are not the PhD cell see only the scholars they may see.
 */
class UniversityPhdReportService
{
    use UniversityFacultySupport;
    use UniversityResearchSupport;
    use UniversityPhdSupport;

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit = null;
    private $today;
    private $now;
    private ?string $phdRoot = null;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityPhd';
    }

    private function visible(array $actor): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $ids = $this->visibleScholarIds($actor);

        return $this->model->scholars($actor['branch_id'], $ids === null ? [] : ['ids' => $ids], ($this->today)());
    }

    public function dashboard(array $actor): array
    {
        $rows = $this->visible($actor);
        $today = ($this->today)();
        $settings = $this->phdSettings($actor['branch_id']);
        $stages = array_fill_keys(UniversityPhdSetupService::STAGES, 0);
        $out = ['flagged' => 0, 'progress_overdue' => 0, 'near_maximum' => 0, 'past_maximum' => 0, 'can_submit' => 0, 'full_time' => 0, 'part_time' => 0];
        foreach ($rows as $s) {
            $stages[$s['stage']]++;
            if (in_array($s['stage'], ['awarded', 'withdrawn', 'cancelled'], true)) {
                continue;
            }
            $out[$s['mode']]++;
            $out['flagged'] += (int) $s['flagged'];
            if ($this->progressDue($s, $settings) !== null && $this->progressDue($s, $settings) < self::addMonths($today, -1)) {
                $out['progress_overdue']++;
            }
            if ($s['max_date'] < $today) {
                $out['past_maximum']++;
            } elseif ($s['max_date'] <= self::addDays($today, 180)) {
                $out['near_maximum']++;
            }
            if (in_array($s['stage'], ['research', 'pre_submission'], true) && $s['min_date'] <= $today) {
                $out['can_submit']++;
            }
        }
        $ids = array_map(static fn ($s) => (int) $s['id'], $rows);
        $theses = $ids === [] ? [] : $this->model->db->select('status, COUNT(*) AS n', false)->where_in('scholar_id', $ids)->group_by('status')->get(UniversityPhdModel::THESES)->result_array();
        $fellow = $ids === [] ? [] : $this->model->db->select('sc.payer, COUNT(*) AS n', false)->from(UniversityPhdModel::FELLOWSHIPS . ' f')
            ->join(UniversityPhdModel::SCHEMES . ' sc', 'sc.id = f.scheme_id')->where_in('f.scholar_id', $ids)->where('f.status', 'active')->group_by('sc.payer')->get()->result_array();
        $shodh = $ids === [] ? 0 : $this->model->db->where_in('scholar_id', $ids)->where('status', 'approved')->where('shodhganga_sent_on IS NULL', null, false)
            ->where('notification_date <', self::addDays($today, -(int) $settings['shodhganga_days']))->count_all_results(UniversityPhdModel::AWARDS);

        return ['as_of' => $today, 'scholars' => count($rows), 'stages' => $stages] + $out + [
            'theses' => array_column(array_map(static fn ($r) => [$r['status'], (int) $r['n']], $theses), 1, 0),
            'active_fellowships' => array_column(array_map(static fn ($r) => [$r['payer'], (int) $r['n']], $fellow), 1, 0),
            'shodhganga_overdue' => $shodh];
    }

    /** Filters: stage, org_unit_id, mode, route, admitted_from, admitted_to. */
    public function register(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $f = [];
        foreach (['stage' => UniversityPhdSetupService::STAGES, 'mode' => ['full_time', 'part_time'], 'route' => ['net_jrf', 'entrance', 'other']] as $k => $allowed) {
            if (in_array($filters[$k] ?? null, $allowed, true)) {
                $f[$k] = $filters[$k];
            }
        }
        if (($v = self::id($filters['org_unit_id'] ?? null)) !== null) {
            $f['org_unit_id'] = $v;
        }
        foreach (['admitted_from', 'admitted_to'] as $k) {
            if (is_string($filters[$k] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters[$k])) {
                $f[$k] = $filters[$k];
            }
        }
        $ids = $this->visibleScholarIds($actor);
        if ($ids !== null) {
            $f['ids'] = $ids;
        }
        $settings = $this->phdSettings($actor['branch_id']);

        return array_map(function ($s) use ($settings) {
            $sup = array_values(array_filter($this->model->supervisionsOf((int) $s['id']), static fn ($v) => $v['role'] === 'supervisor'));

            return ['id' => (int) $s['id'], 'scholar_no' => $s['scholar_no'], 'name' => $s['student_name'], 'enrolment_no' => $s['enrolment_no'], 'unit_name' => $s['unit_name'],
                'route' => $s['route'], 'mode' => $s['mode'], 'admission_date' => $s['admission_date'], 'registration_date' => $s['registration_date'], 'title' => $s['title'],
                'supervisor' => $sup[0]['supervisor_name'] ?? null, 'stage' => $s['stage'], 'min_date' => $s['min_date'], 'max_date' => $s['max_date'], 'flagged' => (int) $s['flagged'] === 1,
                'next_progress_due' => $this->progressDue($s, $settings)];
        }, $this->model->scholars($actor['branch_id'], $f, ($this->today)()));
    }

    /** Supervisors with rank, quota, main and co load, vacancies. */
    public function supervisorLoad(array $actor): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $settings = $this->phdSettings($actor['branch_id']);

        return array_map(function ($r) use ($settings) {
            $quota = $this->quotaOf($settings, $r);

            return ['supervisor_id' => (int) $r['id'], 'name' => $r['display_name'], 'kind' => $r['kind'], 'unit_name' => $r['unit_name'], 'rank' => self::rankOf($r), 'quota' => $quota,
                'main_load' => (int) $r['main_load'], 'co_load' => (int) $r['co_load'], 'over_quota' => $quota !== null && (int) $r['main_load'] > $quota,
                'vacancies' => $quota === null || $r['kind'] !== 'staff' ? 0 : max(0, $quota - (int) $r['main_load']), 'retirement_date' => $r['retirement_date']];
        }, $this->model->supervisorLoads($actor['branch_id']));
    }

    /** {days?} Scholars whose next progress report is due within the days (default 30) or overdue. */
    public function progressDueList(array $actor, array $filters = []): array
    {
        $days = max(0, min(365, (int) ($filters['days'] ?? 30)));
        $today = ($this->today)();
        $settings = $this->phdSettings($actor['branch_id']);
        $out = [];
        foreach ($this->visible($actor) as $s) {
            $due = $this->progressDue($s, $settings);
            if ($due !== null && $due <= self::addDays($today, $days)) {
                $out[] = ['id' => (int) $s['id'], 'scholar_no' => $s['scholar_no'], 'name' => $s['student_name'], 'unit_name' => $s['unit_name'], 'stage' => $s['stage'], 'due' => $due,
                    'overdue_days' => $due < $today ? self::daysBetween($due, $today) : 0];
            }
        }
        usort($out, static fn ($a, $b) => strcmp($a['due'], $b['due']));

        return $out;
    }

    /** {days?} Scholars past or within the days (default 180) of the maximum date, and those who reached the minimum date and may submit. */
    public function periodAlerts(array $actor, array $filters = []): array
    {
        $days = max(0, min(1095, (int) ($filters['days'] ?? 180)));
        $today = ($this->today)();
        $out = ['past_maximum' => [], 'near_maximum' => [], 'can_submit' => []];
        foreach ($this->visible($actor) as $s) {
            if (in_array($s['stage'], ['awarded', 'withdrawn', 'cancelled'], true)) {
                continue;
            }
            $p = ['id' => (int) $s['id'], 'scholar_no' => $s['scholar_no'], 'name' => $s['student_name'], 'unit_name' => $s['unit_name'], 'stage' => $s['stage'], 'min_date' => $s['min_date'],
                'max_date' => $s['max_date'], 'extension_months' => (int) $s['extension_months'], 'leave_days' => (int) $s['leave_days']];
            if (in_array($s['stage'], ['submitted', 'under_evaluation', 'viva'], true)) {
                continue;
            }
            if ($s['max_date'] < $today) {
                $out['past_maximum'][] = $p;
            } elseif ($s['max_date'] <= self::addDays($today, $days)) {
                $out['near_maximum'][] = $p;
            }
            if (in_array($s['stage'], ['research', 'pre_submission'], true) && $s['min_date'] <= $today) {
                $out['can_submit'][] = $p;
            }
        }

        return $out;
    }

    /** PhD cell: theses under evaluation, with reports outstanding and overdue. */
    public function evaluation(array $actor): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $today = ($this->today)();
        $out = [];
        foreach ($this->model->thesisList($actor['branch_id'], ['status' => 'under_evaluation']) as $t) {
            $panel = array_values(array_filter($this->model->panelOf((int) $t['id']), static fn ($p) => $p['role'] === 'appointed'));
            $out[] = ['thesis_id' => (int) $t['id'], 'scholar_no' => $t['scholar_no'], 'name' => $t['student_name'], 'version' => (int) $t['version'],
                'appointed' => count($panel), 'reports_in' => count(array_filter($panel, static fn ($p) => $p['report_received_on'] !== null)),
                'overdue' => array_map(static fn ($p) => ['panel_id' => (int) $p['id'], 'examiner' => $p['name'], 'due_on' => $p['due_on']],
                    array_values(array_filter($panel, static fn ($p) => $p['report_received_on'] === null && $p['due_on'] !== null && $p['due_on'] < $today)))];
        }

        return $out;
    }

    /**
     * {from, to} (default the current academic year, July to June). NAAC: recognised guides, scholars per guide, PhDs awarded (and per guide);
     * NIRF: full-time / part-time PhD students on the to date, PhDs graduated by mode; AISHE: enrolment and out-turn by gender and category.
     * Each figure lists the scholar ids behind it.
     */
    public function figures(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $b = $actor['branch_id'];
        $today = ($this->today)();
        $y = (int) substr($today, 0, 4) - ((int) substr($today, 5, 2) < 7 ? 1 : 0);
        $from = is_string($filters['from'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['from']) ? $filters['from'] : $y . '-07-01';
        $to = is_string($filters['to'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['to']) ? $filters['to'] : ($y + 1) . '-06-30';
        if ($to < $from) {
            throw UniversityException::validation(['to' => 'To must be after from.']);
        }
        $guides = array_values(array_filter($this->model->supervisors($b, ['status' => 'active', 'kind' => 'staff']), static fn ($r) => $r['recognised_on'] <= $to));
        $onRoll = array_values(array_filter($this->model->scholarsForFigures($b, $from, $to), static fn ($s) => !in_array($s['stage'], ['awarded', 'withdrawn', 'cancelled'], true)));
        $awards = $this->model->awardsBetween($b, $from, $to);
        $ids = static fn (array $rows, string $key = 'id') => array_map(static fn ($r) => (int) $r[$key], $rows);
        $by = static function (array $rows, string $key): array {
            $out = [];
            foreach ($rows as $r) {
                $k = $r[$key] === null || $r[$key] === '' ? 'unknown' : (string) $r[$key];
                $out[$k] = ($out[$k] ?? 0) + 1;
            }
            ksort($out);

            return $out;
        };
        $guideCount = count($guides);

        return ['from' => $from, 'to' => $to,
            'naac' => ['recognised_guides' => $guideCount, 'guide_ids' => $ids($guides),
                'scholars_on_roll' => count($onRoll), 'scholars_per_guide' => $guideCount === 0 ? null : round(count($onRoll) / $guideCount, 2), 'scholar_ids' => $ids($onRoll),
                'phds_awarded' => count($awards), 'phds_awarded_per_guide' => $guideCount === 0 ? null : round(count($awards) / $guideCount, 2), 'awarded_scholar_ids' => $ids($awards, 'scholar_id')],
            'nirf' => ['full_time_students' => count(array_filter($onRoll, static fn ($s) => $s['mode'] === 'full_time')),
                'part_time_students' => count(array_filter($onRoll, static fn ($s) => $s['mode'] === 'part_time')),
                'graduated_full_time' => count(array_filter($awards, static fn ($w) => $w['mode'] === 'full_time')),
                'graduated_part_time' => count(array_filter($awards, static fn ($w) => $w['mode'] === 'part_time'))],
            'aishe' => ['enrolment_by_gender' => $by($onRoll, 'gender'), 'enrolment_by_category' => $by($onRoll, 'category_id'),
                'outturn_by_gender' => $by($awards, 'gender'), 'outturn_by_category' => $by($awards, 'category_id')]];
    }

    private function progressDue(array $s, array $settings): ?string
    {
        if (!in_array($s['stage'], ['proposal', 'research', 'pre_submission'], true)) {
            return null;
        }
        $last = $this->model->lastProgressTo((int) $s['id']);

        return self::addMonths($last ?? ($s['registration_date'] ?? $s['admission_date']), (int) $settings['progress_months']);
    }
}
