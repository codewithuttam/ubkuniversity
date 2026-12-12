<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityWelfareSupport.php';
require_once __DIR__ . '/UniversityPenaltyService.php';

/**
 * U12a discipline and anti-ragging (U12-Q1, Q3, Q6): welfare settings (switching
 * penalty effects on applies the pending ones), police intimation and FIR on a
 * ragging case with the 24-hour flag, the ragging and misconduct registers,
 * Anti-Ragging Squad surprise visits and on-the-spot inquiry reports (an
 * encrypted panel note on the ragging case), and the yearly anti-ragging
 * figures.
 */
class UniversityDisciplineService
{
    use UniversityWelfareSupport;

    private $model;
    private $audit;
    private $today;
    private $now;
    private $vault;
    private ?string $fileRoot;
    private $workflow = null;
    private $pdf = null;
    private ?UniversityPenaltyService $penalties;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?UniversityCaseVault $vault = null, ?string $fileRoot = null,
        ?UniversityPenaltyService $penalties = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->vault = $vault;
        $this->fileRoot = $fileRoot;
        $this->penalties = $penalties;
        $this->auditModule = 'UniversityWelfare';
    }

    // ---------------------------------------------------------------- settings

    public function settings(array $actor): array
    {
        $this->assertWelReady($actor);
        $this->assertWelfareOffice($actor);
        $s = $this->model->welSettings($actor['branch_id']);
        $ft = $s['fine_feetype_id'] === null ? null : $this->model->feetypeRow((int) $s['fine_feetype_id']);
        $pending = count(array_filter($this->model->penalties($actor['branch_id'], ['status' => 'in_force']), static fn ($p) => $p['effect_status'] === 'pending'));

        return ['penalty_effects_live' => (int) $s['penalty_effects_live'] === 1, 'affidavit_blocks_registration' => (int) $s['affidavit_blocks_registration'] === 1,
            'fine_feetype' => $ft === null ? null : ['id' => (int) $ft['id'], 'name' => $ft['type'] ?? ($ft['name'] ?? null)], 'pending_effects' => $pending,
            'penalty_kinds' => self::PENALTY_KINDS, 'effect_kinds' => self::EFFECT_KINDS, 'listed_kinds' => self::LISTED_KINDS];
    }

    /** {penalty_effects_live?, affidavit_blocks_registration?, fine_feetype_id?} — office. Switching effects on applies the pending ones. */
    public function saveSettings(array $actor, array $input): array
    {
        $this->assertWelReady($actor);
        $this->assertWelfareOffice($actor);
        $errors = [];
        $row = [];
        foreach (['penalty_effects_live', 'affidavit_blocks_registration'] as $k) {
            if (array_key_exists($k, $input)) {
                $row[$k] = self::flag($input[$k]);
            }
        }
        if (array_key_exists('fine_feetype_id', $input)) {
            $fid = $input['fine_feetype_id'] === null || $input['fine_feetype_id'] === '' ? null : self::id($input['fine_feetype_id']);
            if ($input['fine_feetype_id'] !== null && $input['fine_feetype_id'] !== '' && ($fid === null || $this->model->feetypeRow($fid) === null)) {
                $errors['fine_feetype_id'] = 'Choose a fee type.';
            }
            $row['fine_feetype_id'] = $fid;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $applied = $this->model->transaction(function () use ($actor, $row) {
            $cur = $this->model->lockWelSettings($actor['branch_id']);
            $this->model->update(UniversityWelfareModel::WEL_SETTINGS, ['fk_branchID' => $actor['branch_id']], $row + ['updated_by' => (int) $actor['id']]);
            if (($row['penalty_effects_live'] ?? 0) === 1 && (int) $cur['penalty_effects_live'] !== 1) {
                return $this->penaltyService()->applyPending($actor);
            }

            return 0;
        });
        $this->log($actor, 'UPDATE', (int) $actor['branch_id'], [], $row, 'Welfare settings saved');

        return $this->settings($actor) + ['effects_applied_now' => $applied];
    }

    private function penaltyService(): UniversityPenaltyService
    {
        return $this->penalties ??= new UniversityPenaltyService($this->model, $this->audit, $this->today, $this->now, $this->vault);
    }

    // ---------------------------------------------------------------- ragging details

    /** {is_cognizable, police_informed_at?, police_station?, fir_no?, fir_date?, collective?} — the cell handling the ragging case, or the welfare office. */
    public function saveRagging(array $actor, int $caseId, array $input): array
    {
        $this->assertWelReady($actor);
        $errors = [];
        $informed = null;
        if (!empty($input['police_informed_at'])) {
            $t = is_string($input['police_informed_at']) ? DateTime::createFromFormat('Y-m-d H:i', substr($input['police_informed_at'], 0, 16)) : false;
            if (!$t) {
                $errors['police_informed_at'] = 'Police informed at: date and time (YYYY-MM-DD HH:MM).';
            } else {
                $informed = $t->format('Y-m-d H:i:00');
            }
        }
        $station = $this->text($input['police_station'] ?? null, 150, 'police_station', $errors, false, 'Police station');
        $fir = $this->text($input['fir_no'] ?? null, 60, 'fir_no', $errors, false, 'FIR number');
        $firDate = $this->date($input['fir_date'] ?? null, 'fir_date', $errors, $fir !== null, 'FIR date');
        if ($fir !== null && $informed === null) {
            $errors['police_informed_at'] = 'Give when the police were informed.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $caseId, $input, $informed, $station, $fir, $firDate) {
            $this->model->lockWelSettings($actor['branch_id']);
            [$case, $access] = $this->requireDisciplineCase($actor, $caseId, true);
            if ($case['template_key'] !== 'ragging') {
                throw UniversityException::conflict('Police and FIR details belong to ragging cases.', 'NOT_RAGGING');
            }
            if (!$access['manage'] && !$this->isWelfareOffice($actor)) {
                throw new UniversityException(403, 'Only the Anti-Ragging Committee or the welfare office records this.', 'FORBIDDEN');
            }
            $row = ['is_cognizable' => self::flag($input['is_cognizable'] ?? 0), 'police_informed_at' => $informed, 'police_station' => $station, 'fir_no' => $fir,
                'fir_date' => $firDate, 'collective' => self::flag($input['collective'] ?? 0), 'updated_by' => (int) $actor['id']];
            if ($this->model->raggingDetails((int) $case['id']) === null) {
                $this->model->insert(UniversityWelfareModel::RAGGING, $row + ['case_id' => (int) $case['id']]);
            } else {
                $this->model->update(UniversityWelfareModel::RAGGING, ['case_id' => (int) $case['id']], $row);
            }
            $this->event($actor, (int) $case['id'], 'police_details', $case['status'], $case['status'], $fir !== null ? 'FIR recorded.' : ($informed !== null ? 'Police informed.' : 'Ragging details saved.'));

            return true;
        });
        $this->log($actor, 'UPDATE', $caseId, [], ['fir' => $fir !== null], 'Ragging police details saved');

        return $this->raggingLine($actor['branch_id'], $this->model->caseRow($actor['branch_id'], $caseId));
    }

    /** Register line of a ragging case with the police / FIR state and the 24-hour flag. */
    private function raggingLine(int $branchId, array $c): array
    {
        $d = $this->model->raggingDetails((int) $c['id']);
        $limit = self::addDays($c['received_on'], 1);
        $late = $d !== null && (int) $d['is_cognizable'] === 1
            && ($d['police_informed_at'] === null ? ($this->today)() > $limit : substr((string) $d['police_informed_at'], 0, 10) > $limit);

        return $this->presentRegister($c) + ['police' => $d === null ? null : ['is_cognizable' => (int) $d['is_cognizable'] === 1, 'police_informed_at' => $d['police_informed_at'],
            'police_station' => $d['police_station'], 'fir_no' => $d['fir_no'], 'fir_date' => $d['fir_date'], 'collective' => (int) $d['collective'] === 1],
            'police_late' => $late, 'penalties' => count($this->model->penalties($branchId, ['case_id' => (int) $c['id']]))];
    }

    /** Members today of a body made from one of the templates. */
    private function seatInTemplate(array $actor, array $templates): bool
    {
        if (self::isStudent($actor) || !empty($actor['is_admin'])) {
            return false;
        }
        foreach ($this->model->seatsOfStaff($actor['branch_id'], (int) $actor['id'], ($this->today)()) as $s) {
            $b = $this->model->body($actor['branch_id'], (int) $s['body_id']);
            if ($b !== null && in_array($b['template_key'], $templates, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Register (?kind=ragging|discipline, open, from, to): register lines only (M18 rules decide who opens a case). Welfare office: both kinds;
     * proctor: misconduct; members of the Anti-Ragging Committee or Squad: ragging.
     */
    public function register(array $actor, array $f): array
    {
        $this->assertWelReady($actor);
        $kinds = [];
        if ($this->isWelfareOffice($actor)) {
            $kinds = self::DISCIPLINE_TEMPLATES;
        } else {
            if ($this->holds($actor, 'proctor')) {
                $kinds[] = 'discipline';
            }
            if ($this->seatInTemplate($actor, ['anti_ragging', 'anti_ragging_squad'])) {
                $kinds[] = 'ragging';
            }
        }
        if ($kinds === []) {
            throw new UniversityException(403, 'You cannot see the discipline register.', 'FORBIDDEN');
        }
        if (!empty($f['kind'])) {
            $kinds = array_values(array_intersect($kinds, [(string) $f['kind']]));
        }
        $errors = [];
        $filters = ['open' => !empty($f['open']) && $f['open'] !== '0'];
        foreach (['from', 'to'] as $k) {
            if (!empty($f[$k])) {
                $filters[$k] = $this->date($f[$k], $k, $errors, false, ucfirst($k));
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $out = [];
        foreach ($this->model->types($actor['branch_id']) as $t) {
            if (!in_array($t['template_key'], $kinds, true)) {
                continue;
            }
            foreach ($this->model->cases($actor['branch_id'], $filters + ['type_id' => (int) $t['id']]) as $c) {
                $out[] = $t['template_key'] === 'ragging' ? $this->raggingLine($actor['branch_id'], $c)
                    : $this->presentRegister($c) + ['penalties' => count($this->model->penalties($actor['branch_id'], ['case_id' => (int) $c['id']]))];
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- squad

    /** {body_id, visit_date, visit_time?, places, findings, seat_ids, case_id?} — a member of that squad today, or the welfare office. */
    public function addVisit(array $actor, array $input): array
    {
        $this->assertWelReady($actor);
        $errors = [];
        $bid = self::id($input['body_id'] ?? null);
        $body = $bid === null ? null : $this->model->body($actor['branch_id'], $bid);
        if ($body === null || $body['template_key'] !== 'anti_ragging_squad') {
            $errors['body_id'] = 'Choose the Anti-Ragging Squad.';
        }
        $date = $this->date($input['visit_date'] ?? null, 'visit_date', $errors, true, 'Visit date');
        if ($date !== null && $date > ($this->today)()) {
            $errors['visit_date'] = 'The visit date cannot be in the future.';
        }
        $time = null;
        if (!empty($input['visit_time'])) {
            $time = is_string($input['visit_time']) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $input['visit_time']) ? $input['visit_time'] . ':00' : null;
            if ($time === null) {
                $errors['visit_time'] = 'Time as HH:MM.';
            }
        }
        $places = $this->text($input['places'] ?? null, 500, 'places', $errors, true, 'Places visited');
        $findings = self::longText($input['findings'] ?? null, 20000, 'findings', $errors, true, 'Findings');
        $caseId = null;
        if (!empty($input['case_id'])) {
            $caseId = self::id($input['case_id']);
            $c = $caseId === null ? null : $this->model->caseRow($actor['branch_id'], $caseId);
            if ($c === null || $c['template_key'] !== 'ragging') {
                $errors['case_id'] = 'Choose a ragging case.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if (!$this->isWelfareOffice($actor) && $this->mySeats($actor, (int) $body['id']) === []) {
            throw new UniversityException(403, 'Only a member of ' . $body['name'] . ' or the welfare office records its visits.', 'FORBIDDEN');
        }
        $valid = array_map(static fn ($s) => (int) $s['id'], $this->model->seats((int) $body['id'], $date));
        $seatIds = is_array($input['seat_ids'] ?? null) ? array_values(array_unique(array_filter(array_map([self::class, 'id'], $input['seat_ids'])))) : [];
        if ($seatIds === [] || array_diff($seatIds, $valid) !== []) {
            throw UniversityException::validation(['seat_ids' => 'Choose the squad members present (seats of the squad on the visit date).']);
        }
        $id = $this->model->transaction(function () use ($actor, $body, $date, $time, $places, $findings, $caseId, $seatIds) {
            $this->model->lockWelSettings($actor['branch_id']);
            $id = $this->model->insert(UniversityWelfareModel::VISITS, ['fk_branchID' => $actor['branch_id'], 'body_id' => (int) $body['id'], 'visit_date' => $date,
                'visit_time' => $time, 'places' => $places, 'findings' => $findings, 'case_id' => $caseId, 'recorded_by' => (int) $actor['id']]);
            foreach ($seatIds as $s) {
                $this->model->insert(UniversityWelfareModel::VISIT_MEMBERS, ['visit_id' => $id, 'seat_id' => $s]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['body_id' => (int) $body['id'], 'visit_date' => $date], 'Anti-ragging squad visit recorded');

        return $this->visits($actor, ['body_id' => (int) $body['id']])[0];
    }

    /** (?body_id, from, to) — welfare office, members of the Anti-Ragging Committee or Squad. */
    public function visits(array $actor, array $f): array
    {
        $this->assertWelReady($actor);
        if (!$this->isWelfareOffice($actor) && !$this->seatInTemplate($actor, ['anti_ragging', 'anti_ragging_squad'])) {
            throw new UniversityException(403, 'You cannot see the squad visits.', 'FORBIDDEN');
        }
        $filters = [];
        if (!empty($f['body_id'])) {
            $filters['body_id'] = self::id($f['body_id']);
        }
        foreach (['from', 'to'] as $k) {
            if (!empty($f[$k]) && is_string($f[$k])) {
                $filters[$k] = $f[$k];
            }
        }

        return array_map(function ($v) {
            $seats = array_map(fn ($sid) => $this->holderOf($this->model->seat($sid), (string) $v['visit_date'])['name'], $this->model->visitSeatIds((int) $v['id']));

            return ['id' => (int) $v['id'], 'body_id' => (int) $v['body_id'], 'body_name' => $v['body_name'], 'visit_date' => $v['visit_date'], 'visit_time' => $v['visit_time'],
                'places' => $v['places'], 'findings' => $v['findings'], 'members_present' => $seats, 'case_id' => self::intOrNull($v['case_id']), 'case_no' => $v['case_no']];
        }, $this->model->squadVisits($actor['branch_id'], $filters));
    }

    /**
     * {text} + optional file — a squad member files an on-the-spot inquiry report on a ragging case. It is stored as an encrypted panel note (and file),
     * so the committee reads it on the case; the squad member does not get access to the case by filing it.
     */
    public function inquiryReport(array $actor, int $caseId, array $input, ?array $file): array
    {
        $this->assertWelReady($actor);
        $errors = [];
        $text = self::longText($input['text'] ?? null, 60000, 'text', $errors, true, 'Report');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if (!$this->seatInTemplate($actor, ['anti_ragging_squad'])) {
            throw new UniversityException(403, 'Only a member of the Anti-Ragging Squad files inquiry reports.', 'FORBIDDEN');
        }
        $up = $file === null ? null : $this->readCaseUpload($file);
        $out = $this->model->transaction(function () use ($actor, $caseId, $text, $up) {
            $case = $this->model->caseRow($actor['branch_id'], $caseId, true);
            if ($case === null || $case['template_key'] !== 'ragging') {
                throw UniversityException::notFound('Ragging case not found.');
            }
            self::assertOpen($case);
            [$stored, $enc] = $this->seal($case, 'Squad inquiry report: ' . $text);
            $sid = $this->model->insert(UniversityCaseModel::STATEMENTS, ['case_id' => (int) $case['id'], 'stage' => $case['stage'], 'party_id' => null, 'kind' => 'note',
                'body' => $stored, 'is_encrypted' => $enc, 'via' => 'panel', 'submitted_by' => (int) $actor['id'], 'submitted_by_type' => 'staff', 'created_at' => ($this->now)()]);
            $fid = null;
            if ($up !== null) {
                [$path, $fenc] = $this->storeCaseFile($case, $up['content'], $up['ext']);
                $fid = $this->model->insert(UniversityCaseModel::FILES, ['case_id' => (int) $case['id'], 'stage' => $case['stage'], 'statement_id' => $sid, 'kind' => 'evidence',
                    'file_path' => $path, 'file_name' => $up['name'], 'mime_type' => $up['mime'], 'size_bytes' => $up['size'], 'sha256' => hash('sha256', $up['content']),
                    'is_encrypted' => $fenc, 'party_visible' => 0, 'uploaded_by' => (int) $actor['id'], 'uploaded_by_type' => 'staff', 'created_at' => ($this->now)()]);
            }
            $this->event($actor, (int) $case['id'], 'squad_report', $case['status'], $case['status'], 'Squad inquiry report filed.');

            return ['case_no' => $case['case_no'], 'statement_id' => $sid, 'file_id' => $fid];
        });
        $this->log($actor, 'CREATE', $caseId, [], ['statement_id' => $out['statement_id']], 'Squad inquiry report filed');

        return $out + ['message' => 'Report filed with the Anti-Ragging Committee.'];
    }

    // ---------------------------------------------------------------- report

    /** Anti-ragging figures (?year=YYYY or from/to, academy_year_id for affidavits) — welfare office. Counts only. */
    public function antiRaggingReport(array $actor, array $f): array
    {
        $this->assertWelReady($actor);
        $this->assertWelfareOffice($actor);
        $errors = [];
        $year = $this->intIn($f['year'] ?? null, 2000, 2100, 'year', $errors, 'Year', (int) substr(($this->today)(), 0, 4));
        $from = !empty($f['from']) ? $this->date($f['from'], 'from', $errors, false, 'From') : $year . '-01-01';
        $to = !empty($f['to']) ? $this->date($f['to'], 'to', $errors, false, 'To') : $year . '-12-31';
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $b = $actor['branch_id'];
        $received = $cognizable = $fir = $late = $closed = 0;
        $penaltyKinds = [];
        foreach ($this->model->types($b, ['template_key' => 'ragging']) as $t) {
            foreach ($this->model->cases($b, ['type_id' => (int) $t['id'], 'from' => $from, 'to' => $to], 100000) as $c) {
                $received++;
                $line = $this->raggingLine($b, $c);
                $cognizable += ($line['police']['is_cognizable'] ?? false) ? 1 : 0;
                $fir += ($line['police']['fir_no'] ?? null) !== null ? 1 : 0;
                $late += $line['police_late'] ? 1 : 0;
                $closed += $c['closed_on'] !== null ? 1 : 0;
                foreach ($this->model->penalties($b, ['case_id' => (int) $c['id']]) as $p) {
                    $penaltyKinds[$p['kind']] = ($penaltyKinds[$p['kind']] ?? 0) + 1;
                }
            }
        }
        $visits = count($this->model->squadVisits($b, ['from' => $from, 'to' => $to]));
        $aff = null;
        $yid = !empty($f['academy_year_id']) ? self::id($f['academy_year_id']) : (($y = $this->model->yearOn($b, ($this->today)())) === null ? null : (int) $y['id']);
        if ($yid !== null) {
            $rows = $this->model->affidavitCompliance($b, $yid);
            $verified = count(array_filter($rows, static fn ($r) => $r['affidavit_status'] === 'verified'));
            $aff = ['academy_year_id' => $yid, 'active_students' => count($rows), 'verified' => $verified, 'submitted' => count(array_filter($rows, static fn ($r) => $r['affidavit_status'] === 'submitted')),
                'missing' => count(array_filter($rows, static fn ($r) => $r['affidavit_status'] === null || $r['affidavit_status'] === 'pending' || $r['affidavit_status'] === 'rejected')),
                'verified_percent' => count($rows) === 0 ? null : round($verified * 100 / count($rows), 1)];
        }

        return ['from' => $from, 'to' => $to, 'complaints' => $received, 'cognizable' => $cognizable, 'firs' => $fir, 'police_late' => $late, 'closed' => $closed,
            'penalties' => $penaltyKinds, 'squad_visits' => $visits, 'affidavits' => $aff];
    }
}
