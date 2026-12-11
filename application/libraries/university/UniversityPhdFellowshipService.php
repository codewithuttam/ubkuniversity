<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPhdSupport.php';
require_once __DIR__ . '/UniversityResearchStaffService.php';

/**
 * Fellowships, continuation certificates and contingency (U8-Q10), and
 * examiner honorarium and travel (U8-Q11).
 *
 * No second payroll: a fellowship whose scheme the university pays runs as
 * an M13 engagement (person kind student, post JRF / SRF) on the scheme's M13
 * project; U8 makes, ends and replaces the engagement on award, upgrade,
 * suspension, resumption and end, and M13 pays it through its monthly pay
 * sheets. Agency-direct fellowships (e.g. UGC / CSIR by DBT) are recorded
 * only. U8 asks M13 on the PhD cell's behalf, so M13's head check and its
 * approval (uni_rsh_engagement) still apply.
 *
 * Contingency claims (M4 uni_phd_contingency) are posted uni_phd_contingency /
 * posted: Dr contingency_expense (tagged with the scheme's M13 project and
 * its contingency budget head when there is one), Cr bank. Examiner payments
 * (M4 uni_phd_examiner_pay) are posted uni_phd_examiner_pay / posted: Dr
 * examiner_honorarium, Dr examiner_travel, Cr tds_payable (194J once the
 * year's honorarium passes the threshold), Cr bank.
 */
class UniversityPhdFellowshipService
{
    use UniversityFacultySupport;
    use UniversityResearchSupport;
    use UniversityPhdSupport;

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private ?UniversityWorkflowService $workflow;
    private $today;
    private $now;
    private $finance;
    private $poster;
    private $pdf;
    private ?string $phdRoot = null;
    private ?string $fileRoot = null;

    public function __construct($model, ?UniversityScopeService $scopes, $finance, ?callable $poster, ?callable $audit = null, ?UniversityWorkflowService $workflow = null,
        ?callable $today = null, ?callable $now = null, $pdf = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->finance = $finance;
        $this->poster = $poster;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->pdf = $pdf;
        $this->auditModule = 'UniversityPhd';
    }

    public static function workflowListeners($model, $finance, ?callable $poster, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_phd_contingency' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $finance, $poster, $today, $now): void {
                (new self($model, null, $finance, $poster, null, null, $today, $now))->decideClaim($branchId, $id, $status, $instanceId);
            },
            'uni_phd_examiner_pay' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $finance, $poster, $today, $now): void {
                (new self($model, null, $finance, $poster, null, null, $today, $now))->decidePay($branchId, $id, $status, $instanceId);
            },
        ];
    }

    public static function piResolvers($model): array
    {
        return [
            'uni_phd_contingency' => static function (int $branchId, int $id) use ($model): ?array {
                $c = $model->row(UniversityPhdModel::CLAIMS, ['id' => $id, 'fk_branchID' => $branchId]);

                return $c === null ? null : $model->supervisorStaffIds([(int) $c['scholar_id']]);
            },
            'uni_phd_examiner_pay' => static fn (int $branchId, int $id): ?array => null, // no supervisor step: examiner payments are confidential
        ];
    }

    // =============================================================== fellowships

    /** Filters: scholar_id, status, scheme_id, level. The finance office sees all. */
    public function fellowships(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $f = $this->isFinance($actor) && !self::isStudent($actor) ? [] : $this->scopeFilterOf($actor);
        foreach (['scholar_id', 'scheme_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $f[$k] = $v;
            }
        }
        if (in_array($filters['status'] ?? null, ['active', 'suspended', 'ended'], true)) {
            $f['status'] = $filters['status'];
        }
        if (in_array($filters['level'] ?? null, ['jrf', 'srf'], true)) {
            $f['level'] = $filters['level'];
        }

        return array_map(fn ($x) => $this->presentFellowship($x, false), $this->model->fellowshipList($actor['branch_id'], $f));
    }

    public function fellowship(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);

        return $this->presentFellowship($this->requireFellowship($actor, $id), true);
    }

    /**
     * {scheme_id, from_date, to_date? (default from + the scheme's tenure), level?: jrf | srf, award_ref?, award_date?} PhD cell. One running fellowship per scholar.
     * A university-paid scheme with its M13 project gets its engagement made and sent for M13 approval at once.
     */
    public function award(array $actor, int $scholarId, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $s = $this->requireScholar($actor, $scholarId);
        $this->assertStage($s, ['coursework', 'proposal', 'research', 'pre_submission', 'submitted', 'under_evaluation', 'viva'], 'A fellowship');
        $errors = [];
        $scheme = ($v = self::id($input['scheme_id'] ?? null)) === null ? null : $this->model->row(UniversityPhdModel::SCHEMES, ['id' => $v, 'fk_branchID' => $actor['branch_id'], 'status' => 'active']);
        if ($scheme === null) {
            $errors['scheme_id'] = 'Choose an active fellowship scheme.';
        }
        $row = ['from_date' => $this->date($input['from_date'] ?? null, 'from_date', $errors, true, 'From date'),
            'level' => $this->choice($input['level'] ?? 'jrf', ['jrf', 'srf'], 'level', $errors, null, 'Level'),
            'award_ref' => $this->text($input['award_ref'] ?? null, 100, 'award_ref', $errors, false, 'Award letter'),
            'award_date' => $this->date($input['award_date'] ?? null, 'award_date', $errors, false, 'Award date')];
        $row['to_date'] = $this->date($input['to_date'] ?? ($row['from_date'] !== null && $scheme !== null
            ? self::addDays(self::addYearsExact($row['from_date'], (int) $scheme['tenure_years']), -1) : null), 'to_date', $errors, true, 'To date');
        if ($row['from_date'] !== null && $row['to_date'] !== null && $row['to_date'] < $row['from_date']) {
            $errors['to_date'] = 'To date must be after from date.';
        }
        if ($row['from_date'] !== null && $row['from_date'] < $s['admission_date']) {
            $errors['from_date'] = 'The fellowship cannot start before admission.';
        }
        if ($scheme !== null && $row['from_date'] !== null && $this->model->rateOfScheme((int) $scheme['id'], $row['from_date']) === null) {
            $errors['scheme_id'] = 'The scheme has no rate on ' . $row['from_date'] . '.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        [$id, $note] = $this->model->transaction(function () use ($actor, $scholarId, $scheme, $row) {
            $this->model->lockPhdSettings($actor['branch_id']);
            if ($this->model->db->where('scholar_id', $scholarId)->where_in('status', ['active', 'suspended'])->count_all_results(UniversityPhdModel::FELLOWSHIPS) > 0) {
                throw UniversityException::conflict('The scholar has a running fellowship; end it first.', 'FELLOWSHIP_EXISTS');
            }
            $id = $this->model->insert(UniversityPhdModel::FELLOWSHIPS, $row + ['fk_branchID' => $actor['branch_id'], 'scholar_id' => $scholarId, 'scheme_id' => (int) $scheme['id'],
                'created_by' => (int) $actor['id']]);
            $this->fellowEvent($actor, $id, 'awarded', $row['from_date'], $scheme['code'] . ' ' . strtoupper($row['level']) . ($row['award_ref'] ? ', ' . $row['award_ref'] : ''));
            $this->addPhdEvent($actor, $scholarId, 'fellowship_awarded', $row['from_date'], null, null, UniversityPhdModel::FELLOWSHIPS, $id, $scheme['code']);
            $note = $this->startEngagement($actor, $id, $row['from_date']);

            return [$id, $note];
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['scheme_id' => (int) $scheme['id']], 'PhD fellowship awarded');

        return $this->fellowship($actor, $id) + ['engagement_note' => $note];
    }

    /** {date, remarks?} PhD cell: JRF to SRF after the assessment (the last rated progress report must be satisfactory); the M13 engagement is replaced at the SRF rate. */
    public function upgrade(array $actor, int $id, array $input): array
    {
        return $this->change($actor, $id, $input, 'upgraded', function (array $f, string $date) {
            if ($f['status'] !== 'active' || $f['level'] !== 'jrf') {
                throw UniversityException::conflict('Only an active JRF fellowship is upgraded.', 'INVALID_STATUS');
            }
            $last = $this->model->db->select('rating')->where('scholar_id', (int) $f['scholar_id'])->where('status', 'rated')->order_by('period_from', 'DESC')->limit(1)
                ->get(UniversityPhdModel::PROGRESS)->row_array();
            if (!$last || $last['rating'] !== 'satisfactory') {
                throw UniversityException::conflict('The upgrade needs a satisfactory RAC assessment (the last rated progress report).', 'ASSESSMENT_NEEDED');
            }

            return ['level' => 'srf'];
        });
    }

    /** {date, remarks} PhD cell: fellowship stops (leave without fellowship, unsatisfactory progress); the M13 engagement ends the day before. */
    public function suspend(array $actor, int $id, array $input): array
    {
        return $this->change($actor, $id, $input, 'suspended', static function (array $f) {
            if ($f['status'] !== 'active') {
                throw UniversityException::conflict('Only an active fellowship is suspended.', 'INVALID_STATUS');
            }

            return ['status' => 'suspended'];
        }, true);
    }

    /** {date, remarks?} PhD cell: a suspended fellowship resumes; a new M13 engagement starts on the date. */
    public function resume(array $actor, int $id, array $input): array
    {
        return $this->change($actor, $id, $input, 'resumed', static function (array $f) {
            if ($f['status'] !== 'suspended') {
                throw UniversityException::conflict('Only a suspended fellowship resumes.', 'INVALID_STATUS');
            }

            return ['status' => 'active'];
        });
    }

    /** {date, remarks} PhD cell: the fellowship ends (tenure over, scholar left, another fellowship); the M13 engagement ends. */
    public function endFellowship(array $actor, int $id, array $input): array
    {
        return $this->change($actor, $id, $input, 'ended', static function (array $f, string $date) {
            if ($f['status'] === 'ended') {
                throw UniversityException::conflict('The fellowship has ended already.', 'INVALID_STATUS');
            }

            return ['status' => 'ended', 'to_date' => max((string) $f['from_date'], min((string) $f['to_date'], $date))];
        }, true);
    }

    /** PhD cell: makes the M13 engagement of a running university-paid fellowship that has none (e.g. M13 went live later). */
    public function makeEngagement(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $f = $this->requireFellowship($actor, $id);
        if ($f['status'] !== 'active' || $f['engagement_id'] !== null && !in_array($this->model->engagement((int) $f['engagement_id'])['status'] ?? 'ended', ['ended', 'rejected', 'cancelled'], true)) {
            throw UniversityException::conflict('The fellowship is not active or has a live engagement.', 'INVALID_STATUS');
        }
        $note = $this->model->transaction(function () use ($actor, $id, $f) {
            $this->model->lockPhdSettings($actor['branch_id']);

            return $this->startEngagement($actor, $id, max((string) $f['from_date'], ($this->today)()), true);
        });

        return $this->fellowship($actor, $id) + ['engagement_note' => $note];
    }

    private function change(array $actor, int $id, array $input, string $event, callable $apply, bool $endsEngagement = false): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $f = $this->requireFellowship($actor, $id);
        $errors = [];
        $date = $this->date($input['date'] ?? ($this->today)(), 'date', $errors, true, 'Date');
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, in_array($event, ['suspended', 'ended'], true), 'Remarks');
        if ($date !== null && ($date < $f['from_date'] || ($event !== 'ended' && $date > $f['to_date']))) {
            $errors['date'] = 'The date must be within the fellowship (' . $f['from_date'] . ' to ' . $f['to_date'] . ').';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $note = $this->model->transaction(function () use ($actor, $id, $event, $apply, $date, $remarks, $endsEngagement) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $f = $this->model->row(UniversityPhdModel::FELLOWSHIPS, ['id' => $id], true);
            $set = $apply($f, $date);
            $note = null;
            if ($f['engagement_id'] !== null && ($endsEngagement || $event === 'upgraded')) {
                $note = $this->endEngagement((int) $f['engagement_id'], self::addDays($date, -1) < $f['from_date'] ? $date : self::addDays($date, -1), 'U8 fellowship ' . $event);
                $note = $note === null ? null : 'Engagement ' . $note . '.';
            }
            $this->model->update(UniversityPhdModel::FELLOWSHIPS, ['id' => $id], $set);
            $this->fellowEvent($actor, $id, $event, $date, $remarks ?? ($event === 'upgraded' ? 'JRF to SRF' : null));
            $this->addPhdEvent($actor, (int) $f['scholar_id'], 'fellowship_' . $event, $date, null, null, UniversityPhdModel::FELLOWSHIPS, $id, $remarks);
            if (in_array($event, ['upgraded', 'resumed'], true)) {
                $note = trim(($note ?? '') . ' ' . $this->startEngagement($actor, $id, $date));
            }

            return $note;
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $f['status'], 'level' => $f['level']], ['event' => $event, 'date' => $date], 'PhD fellowship ' . $event);

        return $this->fellowship($actor, $id) + ['engagement_note' => $note];
    }

    /**
     * Makes and sends the M13 engagement of a university-paid fellowship from a date (U8-Q10). Returns a note: what was done or why nothing was.
     * @param bool $strict refuse (409) instead of returning a note when it cannot be made
     */
    private function startEngagement(array $actor, int $fellowshipId, string $from, bool $strict = false): string
    {
        $f = $this->model->row(UniversityPhdModel::FELLOWSHIPS, ['id' => $fellowshipId]);
        $scheme = $this->model->row(UniversityPhdModel::SCHEMES, ['id' => (int) $f['scheme_id']]);
        $why = null;
        $p = null;
        if ($scheme['payer'] !== 'university') {
            $why = 'Paid by the agency directly: recorded only.';
        } elseif ($scheme['project_id'] === null) {
            $why = 'The scheme names no M13 project: no engagement made.';
        } elseif (!(new UniversityResearchControl($this->model))->isLive((int) $f['fk_branchID'])) {
            $why = 'M13 is not live: no engagement made (make it later with fellowships/{id}/engagement).';
        } else {
            $p = $this->model->project((int) $f['fk_branchID'], (int) $scheme['project_id']);
            if ($p === null || $p['status'] !== 'active') {
                $why = 'The scheme\'s M13 project is not active: no engagement made.';
            }
        }
        if ($why !== null) {
            if ($strict) {
                throw UniversityException::conflict($why, 'NO_ENGAGEMENT');
            }

            return $why;
        }
        $s = $this->model->row(UniversityPhdModel::SCHOLARS, ['id' => (int) $f['scholar_id']]);
        $rate = $this->model->rateOfScheme((int) $scheme['id'], $from);
        $to = min((string) $f['to_date'], (string) $p['end_date']);
        $start = max($from, (string) $p['start_date']);
        if ($rate === null || $to < $start) {
            if ($strict) {
                throw UniversityException::conflict('No scheme rate on ' . $from . ' or the fellowship lies outside the project.', 'NO_ENGAGEMENT');
            }

            return 'No scheme rate on ' . $from . ' or the fellowship lies outside the project: no engagement made.';
        }
        $m13 = new UniversityResearchStaffService($this->model, $this->scopes, $this->finance, $this->poster, $this->audit, $this->workflow, $this->today, $this->now, $this->pdf);
        // On the PhD cell's behalf: M13's own head check and approval chain still apply.
        $cell = ['id' => (int) ($actor['id'] ?? 0), 'branch_id' => (int) $f['fk_branchID'], 'is_admin' => true, 'ip' => $actor['ip'] ?? null];
        $e = $m13->createEngagement($cell, (int) $p['id'], ['post' => $f['level'], 'post_title' => strtoupper($f['level']) . ' (' . $scheme['code'] . ')', 'person_kind' => 'student',
            'student_id' => (int) $s['student_id'], 'from_date' => $start, 'to_date' => $to, 'monthly_amount' => $f['level'] === 'srf' ? $rate['srf_monthly'] : $rate['jrf_monthly'],
            'hra_pct' => (int) $scheme['hra_allowed'] === 1 ? $rate['hra_pct'] : '0.00', 'rate_override_reason' => 'U8 fellowship scheme ' . $scheme['code'] . ' rate from ' . $rate['effective_from']]);
        $m13->submitEngagement($cell, (int) $e['id']);
        $this->model->update(UniversityPhdModel::FELLOWSHIPS, ['id' => $fellowshipId], ['engagement_id' => (int) $e['id']]);
        $this->model->insert(UniversityPhdModel::FELLOWSHIP_EVENTS, ['fellowship_id' => $fellowshipId, 'event' => 'engagement', 'event_date' => $start, 'engagement_id' => (int) $e['id'],
            'remarks' => 'M13 engagement ' . $e['engagement_no'] . ' sent for approval', 'created_by' => (int) ($actor['id'] ?? 0)]);

        return 'M13 engagement ' . $e['engagement_no'] . ' made and sent for approval.';
    }

    private function fellowEvent(array $actor, int $fellowshipId, string $event, string $date, ?string $remarks): void
    {
        $this->model->insert(UniversityPhdModel::FELLOWSHIP_EVENTS, ['fellowship_id' => $fellowshipId, 'event' => $event, 'event_date' => $date,
            'remarks' => $remarks === null ? null : mb_substr($remarks, 0, 500), 'created_by' => (int) ($actor['id'] ?? 0)]);
    }

    private function requireFellowship(array $actor, int $id): array
    {
        $row = $this->model->row(UniversityPhdModel::FELLOWSHIPS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($row === null) {
            throw UniversityException::notFound('Fellowship not found.');
        }
        if (!($this->isFinance($actor) && !self::isStudent($actor))) {
            $this->requireScholar($actor, (int) $row['scholar_id']);
        }
        foreach ($this->model->fellowshipList($actor['branch_id'], ['scholar_id' => (int) $row['scholar_id']]) as $x) {
            if ((int) $x['id'] === $id) {
                return $x;
            }
        }

        return $row;
    }

    private function presentFellowship(array $x, bool $detail): array
    {
        $today = ($this->today)();
        $rate = $this->model->rateOfScheme((int) $x['scheme_id'], min($today, (string) $x['to_date']));
        $out = ['id' => (int) $x['id'], 'scholar_id' => (int) $x['scholar_id'], 'scholar_no' => $x['scholar_no'] ?? null, 'student_name' => $x['student_name'] ?? null,
            'scheme_id' => (int) $x['scheme_id'], 'scheme_code' => $x['scheme_code'] ?? null, 'scheme_name' => $x['scheme_name'] ?? null, 'payer' => $x['payer'] ?? null,
            'award_ref' => $x['award_ref'], 'award_date' => $x['award_date'], 'from_date' => $x['from_date'], 'to_date' => $x['to_date'], 'level' => $x['level'], 'status' => $x['status'],
            'monthly' => $rate === null ? null : ($x['level'] === 'srf' ? $rate['srf_monthly'] : $rate['jrf_monthly']), 'engagement_id' => self::intOrNull($x['engagement_id'])];
        if (!$detail) {
            return $out;
        }
        $e = $x['engagement_id'] === null ? null : $this->model->engagement((int) $x['engagement_id']);
        $out['engagement'] = $e === null ? null : ['id' => (int) $e['id'], 'engagement_no' => $e['engagement_no'], 'project_id' => (int) $e['project_id'], 'post' => $e['post'],
            'monthly_amount' => $e['monthly_amount'], 'from_date' => $e['from_date'], 'to_date' => $e['to_date'], 'status' => $e['status']];
        $fy = self::finYear($today);
        $out['contingency'] = ['fin_year' => $fy, 'entitlement' => $rate['contingency_yearly'] ?? '0.00', 'claimed' => $this->model->contingencyClaimed((int) $x['id'], $fy)];
        $out['events'] = array_map(static fn ($ev) => ['id' => (int) $ev['id'], 'event' => $ev['event'], 'event_date' => $ev['event_date'], 'engagement_id' => self::intOrNull($ev['engagement_id']),
            'remarks' => $ev['remarks']], $this->model->rows(UniversityPhdModel::FELLOWSHIP_EVENTS, ['fellowship_id' => (int) $x['id']]));
        $out['continuations'] = array_map([$this, 'presentContinuation'], $this->model->rows(UniversityPhdModel::CONTINUATIONS, ['fellowship_id' => (int) $x['id']], 'period_from ASC'));

        return $out;
    }

    // =============================================================== continuation certificates

    /**
     * {attendance_ok, progress_ok, period_from?, period_to?, remarks?} The supervisor (or PhD cell) confirms a running fellowship for the next period
     * (monthly or quarterly, settings); a numbered certificate (PDF) for the agency.
     */
    public function confirmContinuation(array $actor, int $fellowshipId, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $f = $this->requireFellowship($actor, $fellowshipId);
        $s = $this->requireScholar($actor, (int) $f['scholar_id']);
        if (!$this->isPhdCell($actor) && !$this->isSupervisorOf($actor, (int) $s['id'])) {
            throw new UniversityException(403, 'Only the supervisor or the PhD cell confirms the continuation.', 'FORBIDDEN');
        }
        if ($f['status'] !== 'active') {
            throw UniversityException::conflict('Only an active fellowship is continued.', 'INVALID_STATUS');
        }
        $settings = $this->phdSettings($actor['branch_id']);
        $last = $this->model->db->select('MAX(period_to) AS d', false)->where('fellowship_id', $fellowshipId)->get(UniversityPhdModel::CONTINUATIONS)->row_array()['d'] ?? null;
        $defFrom = $last === null ? (string) $f['from_date'] : self::addDays((string) $last, 1);
        $errors = [];
        $from = $this->date($input['period_from'] ?? $defFrom, 'period_from', $errors, true, 'Period from');
        $defTo = $from === null ? null : min((string) $f['to_date'], self::addDays(self::addMonths(substr($from, 0, 8) . '01', $settings['continuation_interval'] === 'quarterly' ? 3 : 1), -1));
        $to = $this->date($input['period_to'] ?? $defTo, 'period_to', $errors, true, 'Period to');
        $row = ['attendance_ok' => self::flag($input['attendance_ok'] ?? 0), 'progress_ok' => self::flag($input['progress_ok'] ?? 0),
            'remarks' => $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks')];
        if ($from !== null && $to !== null && ($to < $from || $to > ($this->today)() && $to > self::addDays(($this->today)(), 31))) {
            $errors['period_to'] = 'Confirm a period that has ended or ends this month.';
        }
        if ($last !== null && $from !== null && $from <= $last) {
            $errors['period_from'] = 'Continuation is confirmed up to ' . $last . ' already.';
        }
        if (($row['attendance_ok'] === 0 || $row['progress_ok'] === 0) && $row['remarks'] === null) {
            $errors['remarks'] = 'Explain why attendance or progress is not confirmed.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $fellowshipId, $f, $from, $to, $row) {
            $this->model->lockPhdSettings($actor['branch_id']);

            $id = $this->model->insert(UniversityPhdModel::CONTINUATIONS, $row + ['fk_branchID' => $actor['branch_id'], 'fellowship_id' => $fellowshipId, 'period_from' => $from, 'period_to' => $to,
                'certificate_no' => $this->takePhdNo($actor['branch_id'], 'continuation'), 'confirmed_by' => (int) $actor['id'], 'confirmed_at' => ($this->now)()]);
            if ($row['attendance_ok'] === 0 || $row['progress_ok'] === 0) {
                $this->addPhdEvent($actor, (int) $f['scholar_id'], 'continuation_not_confirmed', $to, null, null, UniversityPhdModel::CONTINUATIONS, $id, $row['remarks']);
            }

            return $id;
        });

        return $this->presentContinuation($this->model->row(UniversityPhdModel::CONTINUATIONS, ['id' => $id]));
    }

    public function continuationCertificate(array $actor, int $id, string $universityName): array
    {
        $this->assertPhdReady($actor);
        $c = $this->model->row(UniversityPhdModel::CONTINUATIONS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($c === null) {
            throw UniversityException::notFound('Continuation certificate not found.');
        }
        $f = $this->requireFellowship($actor, (int) $c['fellowship_id']);
        $s = $this->model->scholar($actor['branch_id'], (int) $f['scholar_id']);
        $body = '<h2>' . self::h($universityName) . '</h2><h3>Fellowship continuation certificate</h3><p>No. ' . self::h($c['certificate_no']) . ' &nbsp; Date '
            . self::h(substr((string) $c['confirmed_at'], 0, 10)) . '</p><p>Certified that <b>' . self::h($s['student_name']) . '</b> (Scholar No. ' . self::h($s['scholar_no']) . '), '
            . strtoupper((string) $f['level']) . ' under ' . self::h($f['scheme_name']) . ($f['award_ref'] ? ' (award ' . self::h($f['award_ref']) . ')' : '') . ', working in the '
            . self::h($s['unit_name']) . ', was ' . ((int) $c['attendance_ok'] === 1 ? 'regular in attendance' : '<b>not</b> regular in attendance') . ' and '
            . ((int) $c['progress_ok'] === 1 ? 'made satisfactory progress' : 'did <b>not</b> make satisfactory progress') . ' from ' . self::h($c['period_from']) . ' to ' . self::h($c['period_to'])
            . '.</p>' . ($c['remarks'] ? '<p>Remarks: ' . self::h($c['remarks']) . '</p>' : '') . '<p><br>Supervisor &nbsp;&nbsp;&nbsp;&nbsp; Head of Department &nbsp;&nbsp;&nbsp;&nbsp; Registrar</p>';

        return $this->pdfOf('continuation-' . $c['certificate_no'], $body);
    }

    private function presentContinuation(array $c): array
    {
        return ['id' => (int) $c['id'], 'fellowship_id' => (int) $c['fellowship_id'], 'period_from' => $c['period_from'], 'period_to' => $c['period_to'],
            'attendance_ok' => (int) $c['attendance_ok'] === 1, 'progress_ok' => (int) $c['progress_ok'] === 1, 'remarks' => $c['remarks'], 'certificate_no' => $c['certificate_no'],
            'confirmed_by' => (int) $c['confirmed_by'], 'confirmed_at' => $c['confirmed_at']];
    }

    // =============================================================== contingency claims

    /** Filters: scholar_id, status, fellowship_id, fin_year. The finance office sees all. */
    public function claims(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $f = $this->isFinance($actor) && !self::isStudent($actor) ? [] : $this->scopeFilterOf($actor);
        foreach (['scholar_id', 'fellowship_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $f[$k] = $v;
            }
        }
        if (in_array($filters['status'] ?? null, ['draft', 'submitted', 'in_approval', 'posted', 'rejected', 'cancelled'], true)) {
            $f['status'] = $filters['status'];
        }
        if (is_string($filters['fin_year'] ?? null) && preg_match('/^\d{4}-\d{2}$/', $filters['fin_year'])) {
            $f['fin_year'] = $filters['fin_year'];
        }

        return array_map(fn ($c) => $this->presentClaim($c, false), $this->model->claimList($actor['branch_id'], $f));
    }

    public function claim(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);

        return $this->presentClaim($this->requireClaim($actor, $id), true);
    }

    /** {fellowship_id, fin_year? (default the current one), lines: [{bill_date, description, amount, bill_no?, document_id?}]} The scholar or a guide; within the year's entitlement. */
    public function createClaim(array $actor, int $scholarId, array $input): array
    {
        $this->assertPhdReady($actor);
        $s = $this->requireScholar($actor, $scholarId);
        $this->assertOwnerOrGuide($actor, $s);
        [$fellowshipId, $fy, $lines] = $this->validateClaim($actor, $s, $input, 0);
        $id = $this->model->transaction(function () use ($actor, $scholarId, $fellowshipId, $fy, $lines) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $this->assertEntitlement($fellowshipId, $fy, array_sum(array_column($lines, 'paise')), 0);
            $id = $this->model->insert(UniversityPhdModel::CLAIMS, ['fk_branchID' => $actor['branch_id'], 'claim_no' => $this->takePhdNo($actor['branch_id'], 'claim'), 'scholar_id' => $scholarId,
                'fellowship_id' => $fellowshipId, 'fin_year' => $fy, 'created_by' => (int) $actor['id'], 'created_by_type' => self::actorKind($actor)]);
            $this->replaceClaimLines($id, $lines);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['scholar_id' => $scholarId, 'fin_year' => $fy, 'lines' => count($lines)], 'PhD contingency claim drafted');

        return $this->claim($actor, $id);
    }

    public function updateClaim(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $c = $this->requireClaim($actor, $id);
        $s = $this->requireScholar($actor, (int) $c['scholar_id']);
        $this->assertOwnerOrGuide($actor, $s);
        if (!($c['status'] === 'draft' || ($c['status'] === 'submitted' && !self::isStudent($actor)))) {
            throw UniversityException::conflict('Only a draft claim can be changed.', 'INVALID_STATUS');
        }
        [$fellowshipId, $fy, $lines] = $this->validateClaim($actor, $s, $input + ['fellowship_id' => $c['fellowship_id'], 'fin_year' => $c['fin_year']], $id);
        $this->model->transaction(function () use ($actor, $id, $fellowshipId, $fy, $lines) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $this->assertEntitlement($fellowshipId, $fy, array_sum(array_column($lines, 'paise')), $id);
            $this->model->update(UniversityPhdModel::CLAIMS, ['id' => $id], ['fellowship_id' => $fellowshipId, 'fin_year' => $fy]);
            $this->replaceClaimLines($id, $lines);
        });

        return $this->claim($actor, $id);
    }

    public function submitClaim(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $c = $this->requireClaim($actor, $id);
        $this->assertOwnerOrGuide($actor, $this->requireScholar($actor, (int) $c['scholar_id']));
        if ($c['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft claim can be submitted.', 'INVALID_STATUS');
        }
        $this->model->update(UniversityPhdModel::CLAIMS, ['id' => $id], ['status' => 'submitted']);

        return $this->claim($actor, $id);
    }

    /** Supervisor, coordinator or PhD cell: sends the claim into M4 uni_phd_contingency (M13 head check when the scheme's project pays). */
    public function forwardClaim(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $c = $this->requireClaim($actor, $id);
        $s = $this->requireScholar($actor, (int) $c['scholar_id']);
        $this->assertStaffLogin($actor);
        $this->assertCanGuide($actor, $s);
        $warnings = $this->model->transaction(function () use ($actor, $id, $s) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $c = $this->model->row(UniversityPhdModel::CLAIMS, ['id' => $id], true);
            if (!in_array($c['status'], ['draft', 'submitted'], true)) {
                throw UniversityException::conflict('Only a draft or submitted claim can be forwarded.', 'INVALID_STATUS');
            }
            if (self::dbPaise($c['total']) <= 0) {
                throw UniversityException::validation(['lines' => 'The claim has no amount.']);
            }
            $this->assertEntitlement((int) $c['fellowship_id'], $c['fin_year'], self::dbPaise($c['total']), $id);
            [$project, $headType] = $this->claimProject($c);
            $warnings = $project === null || $headType === null ? [] : $this->control()->check($actor['branch_id'], [['project_id' => (int) $project['id'], 'head_type_id' => $headType,
                'date' => ($this->today)(), 'amount' => self::dbPaise($c['total']), 'field' => 'lines']], ['uni_phd_contingency' => $id]);
            $this->model->update(UniversityPhdModel::CLAIMS, ['id' => $id], ['status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_phd_contingency', $id, self::intOrNull($c['workflow_instance_id']), (int) $s['org_unit_id'], $c['claim_no'], $c['total']);
            $this->model->update(UniversityPhdModel::CLAIMS, ['id' => $id], ['workflow_instance_id' => $instance]);

            return $warnings;
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $c['status']], ['status' => 'in_approval'], 'PhD contingency claim forwarded');

        return $this->claim($actor, $id) + ['warnings' => $warnings];
    }

    public function cancelClaim(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $c = $this->requireClaim($actor, $id);
        $this->assertOwnerOrGuide($actor, $this->requireScholar($actor, (int) $c['scholar_id']));
        if (!in_array($c['status'], ['draft', 'submitted'], true)) {
            throw UniversityException::conflict('Only a draft or submitted claim can be cancelled.', 'INVALID_STATUS');
        }
        $this->model->update(UniversityPhdModel::CLAIMS, ['id' => $id], ['status' => 'cancelled']);

        return $this->claim($actor, $id);
    }

    public function decideClaim(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return;
        }
        $this->model->lockPhdSettings($branchId);
        $c = $this->model->row(UniversityPhdModel::CLAIMS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($c === null || $c['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->update(UniversityPhdModel::CLAIMS, ['id' => $id], ['workflow_instance_id' => $instanceId, 'status' => $status === 'rejected' ? 'rejected' : 'draft']);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $s = $this->model->row(UniversityPhdModel::SCHOLARS, ['id' => (int) $c['scholar_id']]);
        $date = ($this->today)();
        [$project, $headType] = $this->claimProject($c);
        $tags = ['org_unit_id' => (int) $s['org_unit_id']];
        if ($project !== null) {
            $tags = ['project_id' => (int) $project['id'], 'org_unit_id' => (int) $project['org_unit_id']];
            foreach ($headType === null ? [] : ($this->model->headTypeBudgetHeads($branchId)[$headType] ?? []) as $h) {
                $tags['budget_head_id'] = (int) $h['id'];
                break;
            }
            $date = self::tagDate($project, $date);
        }
        $posting = $this->adapter()->post($actor, ['source_module' => 'uni_phd_contingency', 'document_id' => $id, 'event' => 'posted', 'date' => $date, 'voucher_type' => 'Payment',
            'narration' => mb_substr('PhD contingency ' . $c['claim_no'] . ' ' . $s['scholar_no'], 0, 255),
            'lines' => [['role' => 'contingency_expense', 'entry_type' => 'Dr', 'amount' => $c['total'], 'tags' => $tags], ['role' => 'bank', 'entry_type' => 'Cr', 'amount' => $c['total']]]]);
        $this->model->update(UniversityPhdModel::CLAIMS, ['id' => $id], ['status' => 'posted', 'workflow_instance_id' => $instanceId, 'posting_id' => $posting['posting_id'], 'posted_on' => $date]);
    }

    /** {payment_ref, paid_on?} Finance office, on a posted claim. */
    public function recordClaimPayment(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertFinance($actor);
        $c = $this->requireClaim($actor, $id);
        if ($c['status'] !== 'posted') {
            throw UniversityException::conflict('Payment is recorded on a posted claim.', 'INVALID_STATUS');
        }
        $errors = [];
        $row = ['payment_ref' => $this->text($input['payment_ref'] ?? null, 60, 'payment_ref', $errors, true, 'Payment reference'),
            'paid_on' => $this->date($input['paid_on'] ?? ($this->today)(), 'paid_on', $errors, true, 'Paid on')];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->update(UniversityPhdModel::CLAIMS, ['id' => $id], $row);

        return $this->claim($actor, $id);
    }

    /** @return array{0:int,1:string,2:list<array>} fellowship id, financial year, lines */
    private function validateClaim(array $actor, array $s, array $input, int $exceptId): array
    {
        $errors = [];
        $f = ($v = self::id($input['fellowship_id'] ?? null)) === null ? null : $this->model->row(UniversityPhdModel::FELLOWSHIPS, ['id' => $v, 'scholar_id' => (int) $s['id']]);
        if ($f === null) {
            $errors['fellowship_id'] = 'Choose a fellowship of the scholar.';
        } elseif ($f['status'] === 'ended' && $f['to_date'] < self::finYearRange(self::finYear(($this->today)()))[0]) {
            $errors['fellowship_id'] = 'The fellowship ended in an earlier financial year.';
        }
        $fy = is_string($input['fin_year'] ?? null) && preg_match('/^\d{4}-\d{2}$/', $input['fin_year']) ? $input['fin_year'] : self::finYear(($this->today)());
        if ((int) substr($fy, 5, 2) !== ((int) substr($fy, 0, 4) + 1) % 100) {
            $errors['fin_year'] = 'Financial year: e.g. 2026-27.';
        }
        $list = is_array($input['lines'] ?? null) ? array_values($input['lines']) : [];
        if ($list === [] || count($list) > 50) {
            $errors['lines'] = 'Lines: 1 to 50 bills {bill_date, description, amount, bill_no?, document_id?}.';
        }
        [$fyFrom, $fyTo] = self::finYearRange($fy);
        $lines = [];
        foreach ($list as $n => $l) {
            $l = is_array($l) ? $l : [];
            $row = ['bill_no' => $this->text($l['bill_no'] ?? null, 60, "lines.$n.bill_no", $errors, false, 'Bill number'),
                'bill_date' => $this->date($l['bill_date'] ?? null, "lines.$n.bill_date", $errors, true, 'Bill date'),
                'description' => $this->text($l['description'] ?? null, 300, "lines.$n.description", $errors, true, 'Description'),
                'document_id' => $this->scholarDocIn($s, $l['document_id'] ?? null, "lines.$n.document_id", $errors, false, 'Bill')];
            $amount = $this->amountIn($l['amount'] ?? null, "lines.$n.amount", $errors, true, 'Amount');
            if ($row['bill_date'] !== null && ($row['bill_date'] < $fyFrom || $row['bill_date'] > $fyTo || $row['bill_date'] > ($this->today)())) {
                $errors["lines.$n.bill_date"] = 'The bill must be of financial year ' . $fy . ' and not in the future.';
            }
            if ($amount !== null) {
                $lines[] = $row + ['amount' => self::rupees($amount), 'paise' => $amount];
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [(int) $f['id'], $fy, $lines];
    }

    private function assertEntitlement(int $fellowshipId, string $fy, int $paise, int $exceptClaim): void
    {
        $f = $this->model->row(UniversityPhdModel::FELLOWSHIPS, ['id' => $fellowshipId]);
        $rate = $this->model->rateOfScheme((int) $f['scheme_id'], min((string) $f['to_date'], self::finYearRange($fy)[1]));
        $cap = $rate === null ? 0 : self::dbPaise($rate['contingency_yearly']);
        $used = self::dbPaise($this->model->contingencyClaimed($fellowshipId, $fy, $exceptClaim));
        if ($used + $paise > $cap) {
            throw UniversityException::conflict('Contingency for ' . $fy . ' is ' . self::rupees($cap) . '; claimed ' . self::rupees($used) . ', this claim ' . self::rupees($paise) . '.', 'CONTINGENCY_EXCEEDED');
        }
    }

    private function replaceClaimLines(int $claimId, array $lines): void
    {
        $this->model->db->where('claim_id', $claimId)->delete(UniversityPhdModel::CLAIM_LINES);
        $total = 0;
        foreach ($lines as $l) {
            $total += $l['paise'];
            unset($l['paise']);
            $this->model->insert(UniversityPhdModel::CLAIM_LINES, $l + ['claim_id' => $claimId]);
        }
        $this->model->update(UniversityPhdModel::CLAIMS, ['id' => $claimId], ['total' => self::rupees($total)]);
    }

    /** The M13 project paying the claim's fellowship and its contingency head type, when the scheme is university-paid through a project. */
    private function claimProject(array $c): array
    {
        $f = $this->model->row(UniversityPhdModel::FELLOWSHIPS, ['id' => (int) $c['fellowship_id']]);
        $scheme = $this->model->row(UniversityPhdModel::SCHEMES, ['id' => (int) $f['scheme_id']]);
        if ($scheme['payer'] !== 'university' || $scheme['project_id'] === null) {
            return [null, null];
        }
        $p = $this->model->project((int) $c['fk_branchID'], (int) $scheme['project_id']);
        $type = null;
        foreach ($p === null ? [] : $this->model->projectHeads((int) $p['id']) as $h) {
            if ($h['kind'] === 'contingency') {
                $type = (int) $h['head_type_id'];
                break;
            }
        }

        return [$p, $type];
    }

    private function requireClaim(array $actor, int $id): array
    {
        $c = $this->model->row(UniversityPhdModel::CLAIMS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($c === null) {
            throw UniversityException::notFound('Claim not found.');
        }
        if (!($this->isFinance($actor) && !self::isStudent($actor))) {
            $this->requireScholar($actor, (int) $c['scholar_id']);
        }
        $s = $this->model->row(UniversityPhdModel::SCHOLARS, ['id' => (int) $c['scholar_id']]);

        return $c + ['scholar_no' => $s['scholar_no']];
    }

    private function presentClaim(array $c, bool $detail): array
    {
        $out = ['id' => (int) $c['id'], 'claim_no' => $c['claim_no'], 'scholar_id' => (int) $c['scholar_id'], 'scholar_no' => $c['scholar_no'] ?? null, 'student_name' => $c['student_name'] ?? null,
            'fellowship_id' => (int) $c['fellowship_id'], 'fin_year' => $c['fin_year'], 'total' => $c['total'], 'status' => $c['status'],
            'workflow_instance_id' => self::intOrNull($c['workflow_instance_id']), 'posting_id' => self::intOrNull($c['posting_id']), 'posted_on' => $c['posted_on'],
            'payment_ref' => $c['payment_ref'], 'paid_on' => $c['paid_on'], 'created_by_type' => $c['created_by_type']];
        if ($detail) {
            $out['lines'] = array_map(static fn ($l) => ['id' => (int) $l['id'], 'bill_no' => $l['bill_no'], 'bill_date' => $l['bill_date'], 'description' => $l['description'],
                'amount' => $l['amount'], 'document_id' => self::intOrNull($l['document_id'])], $this->model->rows(UniversityPhdModel::CLAIM_LINES, ['claim_id' => (int) $c['id']]));
        }

        return $out;
    }

    // =============================================================== examiner payments (U8-Q11)

    /** Filters: thesis_id, examiner_id, status. PhD cell or finance office. */
    public function pays(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $this->assertCellOrFinance($actor);
        $where = ['fk_branchID' => $actor['branch_id']];
        foreach (['thesis_id', 'examiner_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $where[$k] = $v;
            }
        }
        if (in_array($filters['status'] ?? null, ['draft', 'in_approval', 'posted', 'rejected', 'cancelled'], true)) {
            $where['status'] = $filters['status'];
        }

        return array_map([$this, 'presentPay'], $this->model->rows(UniversityPhdModel::EXAMINER_PAYS, $where, 'id DESC'));
    }

    public function pay(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $this->assertCellOrFinance($actor);

        return $this->presentPay($this->requirePay($actor, $id));
    }

    /**
     * {examiner_id, honorarium_thesis?, honorarium_viva?, travel?, override_reason?} PhD cell. Defaults: the thesis honorarium for an examiner who reported, the viva
     * honorarium for the external examiner of a held viva (settings). Amounts that differ need the reason. TDS is worked out when sent.
     */
    public function createPay(array $actor, int $thesisId, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $t = $this->model->row(UniversityPhdModel::THESES, ['id' => $thesisId, 'fk_branchID' => $actor['branch_id']]);
        if ($t === null) {
            throw UniversityException::notFound('Thesis not found.');
        }
        $row = $this->validatePay($actor, $t, $input);
        $id = $this->model->transaction(function () use ($actor, $thesisId, $row) {
            $this->model->lockPhdSettings($actor['branch_id']);
            if ($this->model->row(UniversityPhdModel::EXAMINER_PAYS, ['live_key' => $thesisId . ':' . $row['examiner_id']]) !== null) {
                throw UniversityException::conflict('A payment for this examiner and thesis exists.', 'DUPLICATE');
            }

            return $this->model->insert(UniversityPhdModel::EXAMINER_PAYS, $row + ['fk_branchID' => $actor['branch_id'], 'pay_no' => $this->takePhdNo($actor['branch_id'], 'pay'),
                'thesis_id' => $thesisId, 'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'PhD examiner payment drafted');

        return $this->pay($actor, $id);
    }

    public function submitPay(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $p = $this->requirePay($actor, $id);
        $s = $this->model->row(UniversityPhdModel::SCHOLARS, ['id' => (int) $this->model->row(UniversityPhdModel::THESES, ['id' => (int) $p['thesis_id']])['scholar_id']]);
        $this->model->transaction(function () use ($actor, $id, $s) {
            $settings = $this->model->lockPhdSettings($actor['branch_id']) + self::$PHD_DEFAULTS;
            $p = $this->model->row(UniversityPhdModel::EXAMINER_PAYS, ['id' => $id], true);
            if ($p['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft payment can be sent for approval.', 'INVALID_STATUS');
            }
            $tds = $this->tdsFor($settings, $p);
            $gross = self::dbPaise($p['gross']);
            $this->model->update(UniversityPhdModel::EXAMINER_PAYS, ['id' => $id], ['tds' => self::rupees($tds), 'net' => self::rupees($gross - $tds), 'status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_phd_examiner_pay', $id, self::intOrNull($p['workflow_instance_id']), (int) $s['org_unit_id'], $p['pay_no'], $p['gross']);
            $this->model->update(UniversityPhdModel::EXAMINER_PAYS, ['id' => $id], ['workflow_instance_id' => $instance]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'PhD examiner payment sent for approval');

        return $this->pay($actor, $id);
    }

    public function cancelPay(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $p = $this->requirePay($actor, $id);
        if ($p['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft payment can be cancelled.', 'INVALID_STATUS');
        }
        $this->model->update(UniversityPhdModel::EXAMINER_PAYS, ['id' => $id], ['status' => 'cancelled']);

        return $this->pay($actor, $id);
    }

    public function decidePay(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return;
        }
        $this->model->lockPhdSettings($branchId);
        $p = $this->model->row(UniversityPhdModel::EXAMINER_PAYS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($p === null || $p['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->update(UniversityPhdModel::EXAMINER_PAYS, ['id' => $id], ['workflow_instance_id' => $instanceId, 'status' => $status === 'rejected' ? 'rejected' : 'draft']);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $t = $this->model->row(UniversityPhdModel::THESES, ['id' => (int) $p['thesis_id']]);
        $s = $this->model->row(UniversityPhdModel::SCHOLARS, ['id' => (int) $t['scholar_id']]);
        $hon = self::dbPaise($p['honorarium_thesis']) + self::dbPaise($p['honorarium_viva']);
        $tags = ['org_unit_id' => (int) $s['org_unit_id']];
        $lines = [];
        if ($hon > 0) {
            $lines[] = ['role' => 'examiner_honorarium', 'entry_type' => 'Dr', 'amount' => self::rupees($hon), 'tags' => $tags];
        }
        if (self::dbPaise($p['travel']) > 0) {
            $lines[] = ['role' => 'examiner_travel', 'entry_type' => 'Dr', 'amount' => $p['travel'], 'tags' => $tags];
        }
        if (self::dbPaise($p['tds']) > 0) {
            $lines[] = ['role' => 'tds_payable', 'entry_type' => 'Cr', 'amount' => $p['tds']];
        }
        $lines[] = ['role' => 'bank', 'entry_type' => 'Cr', 'amount' => $p['net']];
        $date = ($this->today)();
        $posting = $this->adapter()->post($actor, ['source_module' => 'uni_phd_examiner_pay', 'document_id' => $id, 'event' => 'posted', 'date' => $date, 'voucher_type' => 'Payment',
            'narration' => mb_substr('PhD examiner payment ' . $p['pay_no'] . ' (' . $s['scholar_no'] . ')', 0, 255), 'lines' => $lines]);
        $this->model->update(UniversityPhdModel::EXAMINER_PAYS, ['id' => $id], ['status' => 'posted', 'workflow_instance_id' => $instanceId, 'posting_id' => $posting['posting_id'], 'posted_on' => $date]);
    }

    /** {payment_ref, paid_on?} Finance office, on a posted payment. */
    public function recordPayPayment(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertFinance($actor);
        $p = $this->requirePay($actor, $id);
        if ($p['status'] !== 'posted') {
            throw UniversityException::conflict('Payment is recorded on a posted examiner payment.', 'INVALID_STATUS');
        }
        $errors = [];
        $row = ['payment_ref' => $this->text($input['payment_ref'] ?? null, 60, 'payment_ref', $errors, true, 'Payment reference'),
            'paid_on' => $this->date($input['paid_on'] ?? ($this->today)(), 'paid_on', $errors, true, 'Paid on')];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->update(UniversityPhdModel::EXAMINER_PAYS, ['id' => $id], $row);

        return $this->pay($actor, $id);
    }

    private function validatePay(array $actor, array $t, array $input): array
    {
        $settings = $this->phdSettings($actor['branch_id']);
        $errors = [];
        $eid = self::id($input['examiner_id'] ?? null);
        $panel = $eid === null ? null : $this->model->row(UniversityPhdModel::PANEL, ['thesis_id' => (int) $t['id'], 'examiner_id' => $eid]);
        if ($panel === null) {
            throw UniversityException::validation(['examiner_id' => 'Choose an examiner of this thesis panel.']);
        }
        $vivaHeld = $this->model->db->where('thesis_id', (int) $t['id'])->where('external_examiner_id', $eid)->where_in('outcome', ['passed', 'not_passed'])
            ->count_all_results(UniversityPhdModel::VIVAS) > 0;
        $defThesis = $panel['report_received_on'] !== null ? self::dbPaise($settings['honorarium_thesis']) : 0;
        $defViva = $vivaHeld ? self::dbPaise($settings['honorarium_viva']) : 0;
        $thesis = ($input['honorarium_thesis'] ?? null) === null || $input['honorarium_thesis'] === '' ? $defThesis
            : $this->amountIn($input['honorarium_thesis'], 'honorarium_thesis', $errors, true, 'Thesis honorarium', true);
        $viva = ($input['honorarium_viva'] ?? null) === null || $input['honorarium_viva'] === '' ? $defViva
            : $this->amountIn($input['honorarium_viva'], 'honorarium_viva', $errors, true, 'Viva honorarium', true);
        $travel = $this->amountIn($input['travel'] ?? '0', 'travel', $errors, true, 'Travel', true);
        $reason = $this->text($input['override_reason'] ?? null, 300, 'override_reason', $errors, false, 'Reason');
        if ($thesis !== null && $viva !== null && ($thesis !== $defThesis || $viva !== $defViva) && $reason === null) {
            $errors['override_reason'] = 'The honorarium differs from the settings (thesis ' . self::rupees($defThesis) . ', viva ' . self::rupees($defViva) . '): give the reason.';
        }
        if ($thesis !== null && $viva !== null && $travel !== null && $thesis + $viva + $travel <= 0) {
            $errors['honorarium_thesis'] = 'Nothing to pay: the examiner has no report or viva recorded; enter the amounts with a reason.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return ['examiner_id' => $eid, 'honorarium_thesis' => self::rupees($thesis), 'honorarium_viva' => self::rupees($viva), 'travel' => self::rupees($travel),
            'gross' => self::rupees($thesis + $viva + $travel), 'tds' => '0.00', 'net' => self::rupees($thesis + $viva + $travel), 'override_reason' => $reason];
    }

    /** Section 194J: TDS on the honorarium once the examiner's honorarium in the financial year (with this one) passes the threshold; travel is reimbursement. */
    private function tdsFor(array $settings, array $p): int
    {
        $hon = self::dbPaise($p['honorarium_thesis']) + self::dbPaise($p['honorarium_viva']);
        [$from, $to] = self::finYearRange(self::finYear(($this->today)()));
        $before = self::dbPaise($this->model->examinerPaidInYear((int) $p['examiner_id'], $from, $to, (int) $p['id']));
        if ($hon <= 0 || $before + $hon <= self::dbPaise($settings['tds_threshold'])) {
            return 0;
        }

        return self::percentOf($hon, (string) $settings['tds_pct']);
    }

    private function assertCellOrFinance(array $actor): void
    {
        if (!$this->isPhdCell($actor) && !($this->isFinance($actor) && !self::isStudent($actor))) {
            throw new UniversityException(403, 'Only the PhD cell or the finance office can see examiner payments.', 'FORBIDDEN');
        }
    }

    private function requirePay(array $actor, int $id): array
    {
        $p = $this->model->row(UniversityPhdModel::EXAMINER_PAYS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($p === null) {
            throw UniversityException::notFound('Examiner payment not found.');
        }

        return $p;
    }

    private function presentPay(array $p): array
    {
        $e = $this->model->row(UniversityPhdModel::EXAMINERS, ['id' => (int) $p['examiner_id']]);

        return ['id' => (int) $p['id'], 'pay_no' => $p['pay_no'], 'thesis_id' => (int) $p['thesis_id'], 'examiner_id' => (int) $p['examiner_id'], 'examiner_name' => $e['name'] ?? null,
            'pan' => $e['pan'] ?? null, 'bank_account' => ($e['bank_account'] ?? null) === null ? null : str_repeat('X', max(0, strlen($e['bank_account']) - 4)) . substr($e['bank_account'], -4),
            'ifsc' => $e['ifsc'] ?? null, 'honorarium_thesis' => $p['honorarium_thesis'], 'honorarium_viva' => $p['honorarium_viva'], 'travel' => $p['travel'], 'gross' => $p['gross'],
            'tds' => $p['tds'], 'net' => $p['net'], 'override_reason' => $p['override_reason'], 'status' => $p['status'], 'workflow_instance_id' => self::intOrNull($p['workflow_instance_id']),
            'posting_id' => self::intOrNull($p['posting_id']), 'posted_on' => $p['posted_on'], 'payment_ref' => $p['payment_ref'], 'paid_on' => $p['paid_on']];
    }
}
