<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityAwardSupport.php';
require_once __DIR__ . '/UniversityAwardClearanceService.php';

/**
 * Eligibility, award lists and the award register (U6-Q2, Q4, Q8).
 *
 * - The check (seven items) reads U3, U5c standing, U2 scheme / exit awards
 *   and the award clearance; only max_duration and extra_requirement can be
 *   overridden, with a reason shown to the approvers.
 * - An award list (degree, exit) goes through M4 uni_award_list; on approval
 *   it gets its notification, its awards become awarded and U3 sets the
 *   students passed_out (exited for exit awards). Historic lists record
 *   awards made before U6 (no M4). PhD awards arrive from U8 (fromPhdAward).
 * - A newer U5c result after the award flags it (result_changed); recheck
 *   says whether anything printed changes; the document service reissues.
 * - Withdrawal through M4 uni_award_withdrawal cancels every document.
 */
class UniversityAwardService
{
    use UniversityAwardSupport;

    public const CHECKS = ['status', 'semesters', 'credits', 'pending', 'max_duration', 'clearance', 'extra_requirement'];
    public const OVERRIDABLE = ['max_duration', 'extra_requirement'];
    private const MAX_BULK = 500;
    private const EXIT_LEVELS = ['certificate', 'diploma', 'degree', 'honours', 'honours_research'];

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private ?UniversityWorkflowService $workflow;
    private $today;
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?UniversityWorkflowService $workflow = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityAwards';
    }

    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null, ?callable $audit = null): array
    {
        return [
            'uni_award_list' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now, $audit): void {
                (new self($model, null, $audit, null, $today, $now))->decideList($branchId, $id, $status, $instanceId);
            },
            'uni_award_withdrawal' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now, $audit): void {
                (new self($model, null, $audit, null, $today, $now))->decideWithdrawal($branchId, $id, $status, $instanceId);
            },
        ];
    }

    private function clearanceService(): UniversityAwardClearanceService
    {
        return new UniversityAwardClearanceService($this->model, $this->scopes, $this->audit, $this->today, $this->now);
    }

    // ---------------------------------------------------------------- eligibility

    /** GET students/{id}/award-check {exit_award_id?} — the offices and scoped staff. */
    public function check(array $actor, int $academicId, array $input = []): array
    {
        $this->assertAwdReady($actor);
        $this->assertStaffLogin($actor);
        $a = $this->requireAcademic($actor, $academicId);

        return $this->evaluate($a, self::id($input['exit_award_id'] ?? null), (array) ($input['overrides'] ?? []), null);
    }

    /**
     * The eligibility check of one record for its final award or an exit award.
     * @param array<string,string> $overrides check code => reason (only OVERRIDABLE codes count)
     */
    private function evaluate(array $a, ?int $exitAwardId, array $overrides, ?int $exceptAwardId): array
    {
        if ($a['programme_level'] === 'phd') {
            throw UniversityException::conflict('PhD degrees are awarded through the PhD module (U8) and enter the register from there.', 'PHD_VIA_U8');
        }
        $target = $this->target($a, $exitAwardId);
        $standings = [];
        foreach ($this->model->standings((int) $a['id']) as $s) {
            $standings[(int) $s['semester_no']] = $s;
        }
        $from = max(1, (int) $a['entry_semester_no']);
        $to = $target['semester'];
        $checks = [];
        $add = static function (string $code, bool $ok, string $message) use (&$checks, $overrides): void {
            $reason = in_array($code, self::OVERRIDABLE, true) && is_string($overrides[$code] ?? null) && trim($overrides[$code]) !== '' ? mb_substr(trim($overrides[$code]), 0, 300) : null;
            $checks[] = ['code' => $code, 'ok' => $ok, 'message' => $message, 'overridable' => in_array($code, self::OVERRIDABLE, true), 'override_reason' => $ok ? null : $reason];
        };

        $live = $this->model->db->where('student_academic_id', (int) $a['id'])->where('award_level', $target['level'])->where_in('status', ['draft', 'awarded'])
            ->where('id <>', (int) $exceptAwardId)->get(UniversityAwardModel::AWARDS)->row_array();
        $statusOk = $a['status'] === 'active' && $live === null;
        $add('status', $statusOk, $live !== null ? 'Already ' . ($live['status'] === 'awarded' ? 'awarded' : 'in a draft award list') . ' at this level.'
            : ($a['status'] === 'active' ? 'Student is active.' : 'Student is ' . str_replace('_', ' ', $a['status']) . ' in U3 (must be active).'));

        $missing = [];
        $notCleared = [];
        for ($sem = $from; $sem <= $to; $sem++) {
            if (!isset($standings[$sem])) {
                $missing[] = $sem;
            } elseif ((int) $standings[$sem]['cleared'] !== 1) {
                $notCleared[] = $sem;
            }
        }
        $add('semesters', $missing === [] && $notCleared === [], $missing === [] && $notCleared === [] ? 'Semesters ' . $from . ' to ' . $to . ' are cleared.'
            : trim(($missing !== [] ? 'No published result for semester ' . implode(', ', $missing) . '. ' : '') . ($notCleared !== [] ? 'Semester ' . implode(', ', $notCleared) . ' not cleared.' : '')));

        $earned = 0;
        $points = 0;
        foreach ($standings as $sem => $s) {
            if ($sem <= $to) {
                $earned += self::scaled((string) $s['credits_earned'], 1);
                $points += (int) round((float) $s['credit_points'] * 1000);
            }
        }
        $transfers = 0;
        foreach ($this->model->creditTransfers((int) $a['id']) as $t) {
            if ($t['semester_no'] === null || (int) $t['semester_no'] <= $to) {
                $transfers += self::scaled((string) $t['credits'], 1);
            }
        }
        $total = $earned + $transfers;
        $min = $target['min_credits'] === null ? null : self::scaled((string) $target['min_credits'], 1);
        $add('credits', $min === null || $total >= $min, 'Credits earned ' . self::tenth($total) . ($transfers > 0 ? ' (including ' . self::tenth($transfers) . ' transferred)' : '')
            . ($min === null ? '; the scheme sets no minimum.' : ' of ' . self::tenth($min) . ' needed.'));

        $p = $this->model->pendingExamMatters((int) $a['id']);
        $add('pending', $p['withheld'] === 0 && $p['ufm'] === 0 && $p['recheck'] === 0, $p['withheld'] + $p['ufm'] + $p['recheck'] === 0 ? 'No withheld result, UFM case or recheck open.'
            : trim(($p['withheld'] > 0 ? $p['withheld'] . ' withheld result(s). ' : '') . ($p['ufm'] > 0 ? $p['ufm'] . ' open UFM case(s). ' : '') . ($p['recheck'] > 0 ? $p['recheck'] . ' open recheck(s).' : '')));

        $completed = null;
        foreach ($standings as $sem => $s) {
            if ($sem <= $to && $s['published_at'] !== null) {
                $completed = max($completed ?? '', substr((string) $s['published_at'], 0, 10));
            }
        }
        $maxSem = $a['max_duration_semesters'] === null ? null : (int) $a['max_duration_semesters'];
        if ($maxSem === null || $a['batch_start'] === null || $completed === null) {
            $add('max_duration', true, $maxSem === null ? 'The programme sets no maximum duration.' : 'Checked once the results are complete.');
        } else {
            $limit = self::addMonths((string) $a['batch_start'], ($maxSem - ($from - 1)) * 6);
            $add('max_duration', $completed <= $limit, 'Completed ' . $completed . '; the maximum duration ends ' . $limit . '.');
        }

        $clearance = $this->clearanceService()->summary((int) $a['fk_branchID'], (int) $a['id'], 'award');
        $add('clearance', $clearance !== null && $clearance['status'] === 'complete', $clearance === null ? 'The no-dues clearance for the award is not opened.'
            : ($clearance['status'] === 'complete' ? 'No-dues clearance complete.' : 'No-dues clearance open: ' . implode('; ', array_map(static fn ($i) => $i['section_name'] . ' ' . $i['status']
                . ($i['note'] !== null ? ' (' . $i['note'] . ')' : ''), array_filter($clearance['items'], static fn ($i) => $i['status'] !== 'cleared'))) . '.'));

        $extra = $target['extra_requirement'];
        $add('extra_requirement', $extra === null, $extra === null ? 'No extra requirement.' : 'Extra requirement to confirm: ' . $extra);

        $blocking = array_values(array_filter($checks, static fn ($c) => !$c['ok'] && $c['override_reason'] === null));
        $last = $standings[$to] ?? null;

        return [
            'student_academic_id' => (int) $a['id'], 'enrolment_no' => $a['enrolment_no'], 'student_name' => self::studentName($a), 'eligible' => $blocking === [],
            'checks' => $checks, 'blocking' => array_column($blocking, 'code'),
            'award' => ['award_level' => $target['level'], 'award_name' => $target['name'], 'exit_award_id' => $target['exit_award_id'], 'semester' => $to,
                'specialization' => $a['specialization'], 'cgpa' => $last['cgpa'] ?? null, 'percentage' => $last['percentage'] ?? null,
                'division_id' => $last === null ? null : self::intOrNull($last['division_id']), 'division_name' => $last['division_name'] ?? null,
                'credits_earned' => self::tenth($total), 'credit_points' => number_format($points / 1000, 3, '.', ''), 'completed_on' => $completed,
                'result_id' => $last === null ? null : (int) $last['result_id']],
        ];
    }

    /** Final award (by nep_track among the scheme's awards for the last semester) or the chosen exit award. */
    private function target(array $a, ?int $exitAwardId): array
    {
        $exits = $this->model->exitAwards((int) $a['scheme_id']);
        if ($exitAwardId !== null) {
            foreach ($exits as $e) {
                if ((int) $e['id'] === $exitAwardId) {
                    return ['level' => $e['award_level'], 'name' => $e['award_name'], 'semester' => (int) $e['after_semester_no'], 'min_credits' => $e['min_credits'],
                        'exit_award_id' => (int) $e['id'], 'extra_requirement' => $e['extra_requirement'], 'is_final' => (int) $e['after_semester_no'] >= (int) $a['duration_semesters']];
                }
            }
            throw UniversityException::validation(['exit_award_id' => 'Choose an exit award of scheme ' . $a['scheme_code'] . '.']);
        }
        $final = array_values(array_filter($exits, static fn ($e) => (int) $e['after_semester_no'] === (int) $a['duration_semesters']));
        $pick = null;
        $prefer = $a['nep_track'] === 'research' ? ['honours_research', 'honours', 'degree'] : ($a['nep_track'] === 'honours' ? ['honours', 'degree', 'honours_research'] : ['degree', 'honours', 'honours_research']);
        foreach ($prefer as $level) {
            foreach ($final as $e) {
                if ($pick === null && $e['award_level'] === $level) {
                    $pick = $e;
                }
            }
        }
        if ($pick !== null) {
            return ['level' => $pick['award_level'], 'name' => $pick['award_name'], 'semester' => (int) $a['duration_semesters'], 'min_credits' => $pick['min_credits'],
                'exit_award_id' => (int) $pick['id'], 'extra_requirement' => $pick['extra_requirement'], 'is_final' => true];
        }

        return ['level' => 'degree', 'name' => (string) ($a['degree_name'] ?: $a['programme_name']), 'semester' => (int) $a['duration_semesters'], 'min_credits' => $a['min_credits_award'],
            'exit_award_id' => null, 'extra_requirement' => null, 'is_final' => true];
    }

    private static function tenth(int $tenths): string
    {
        return intdiv($tenths, 10) . '.' . ($tenths % 10);
    }

    // ---------------------------------------------------------------- lists

    public function lists(array $actor, array $filters): array
    {
        $this->assertAwdReady($actor);
        $this->assertStaffLogin($actor);
        $f = [];
        foreach (['status', 'kind'] as $k) {
            if (isset($filters[$k]) && $filters[$k] !== '') {
                $f[$k] = (string) $filters[$k];
            }
        }

        return array_map([$this, 'presentList'], $this->model->lists($actor['branch_id'], $f));
    }

    private function presentList(array $l): array
    {
        return ['id' => (int) $l['id'], 'list_no' => $l['list_no'], 'title' => $l['title'], 'kind' => $l['kind'], 'status' => $l['status'],
            'workflow_instance_id' => self::intOrNull($l['workflow_instance_id']), 'notification_no' => $l['notification_no'], 'notification_date' => $l['notification_date'],
            'approved_at' => $l['approved_at'], 'awards' => isset($l['awards']) ? (int) $l['awards'] : null, 'created_at' => $l['created_at']];
    }

    public function awardList(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $this->assertStaffLogin($actor);
        $l = $this->requireList($actor, $id);
        $f = ['list_id' => $id];
        $units = $this->readUnits($actor);
        if ($units !== null) {
            $f['unit_ids'] = $units;
        }

        return $this->presentList($l) + ['entries' => array_map([$this, 'presentAward'], $this->model->awards($actor['branch_id'], $f))];
    }

    private function requireList(array $actor, int $id, bool $lock = false): array
    {
        $l = $this->model->row(UniversityAwardModel::LISTS, ['id' => $id, 'fk_branchID' => $actor['branch_id']], $lock);
        if ($l === null) {
            throw UniversityException::notFound('Award list not found.');
        }

        return $l;
    }

    /** {title, kind: degree|exit|historic} — exam office. */
    public function createList(array $actor, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $errors = [];
        $title = $this->text($input['title'] ?? null, 200, 'title', $errors, true, 'Title');
        $kind = $this->choice($input['kind'] ?? null, ['degree', 'exit', 'historic'], 'kind', $errors, 'degree', 'Kind');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($kind !== 'historic') {
            $this->assertAwdLive($actor['branch_id']);
        }
        $id = $this->model->transaction(function () use ($actor, $title, $kind) {
            $this->model->lockAwdSettings($actor['branch_id']);

            return $this->model->insert(UniversityAwardModel::LISTS, ['fk_branchID' => $actor['branch_id'], 'list_no' => $this->takeAwdNo($actor['branch_id'], 'list'), 'title' => $title,
                'kind' => $kind, 'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], ['title' => $title, 'kind' => $kind], 'Award list created');

        return $this->awardList($actor, $id);
    }

    /**
     * {student_academic_ids: [...], exit_award_id? (exit lists), overrides?: {student_academic_id: {check: reason}}} — exam office.
     * Each student is checked; the eligible ones are added, the others are reported with the failed checks.
     */
    public function addStudents(array $actor, int $listId, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $this->assertAwdLive($actor['branch_id']);
        $l = $this->requireList($actor, $listId);
        if (!in_array($l['kind'], ['degree', 'exit'], true)) {
            throw UniversityException::conflict('Add historic awards with historic-awards; PhD awards arrive from U8.', 'INVALID_KIND');
        }
        if (!in_array($l['status'], ['draft', 'rejected'], true)) {
            throw UniversityException::conflict('The list is ' . str_replace('_', ' ', $l['status']) . '.', 'INVALID_STATUS');
        }
        $ids = self::idList($input['student_academic_ids'] ?? null, 'student_academic_ids', self::MAX_BULK);
        $exitId = self::id($input['exit_award_id'] ?? null);
        if ($l['kind'] === 'exit' && $exitId === null) {
            throw UniversityException::validation(['exit_award_id' => 'An exit list needs the exit award (U2 scheme exit award).']);
        }
        if ($l['kind'] === 'degree' && $exitId !== null) {
            throw UniversityException::validation(['exit_award_id' => 'A degree list gives the final award; use an exit list for exit awards.']);
        }
        $overrides = is_array($input['overrides'] ?? null) ? $input['overrides'] : [];
        $added = [];
        $refused = [];
        foreach ($ids as $id) {
            $a = $this->requireAcademic($actor, $id);
            try {
                $ev = $this->evaluate($a, $exitId, (array) ($overrides[$id] ?? $overrides[(string) $id] ?? []), null);
            } catch (UniversityException $e) {
                $refused[] = ['student_academic_id' => $id, 'reasons' => [$e->getMessage()]];
                continue;
            }
            if (!$ev['eligible']) {
                $refused[] = ['student_academic_id' => $id, 'enrolment_no' => $a['enrolment_no'], 'student_name' => $ev['student_name'],
                    'reasons' => array_values(array_map(static fn ($c) => $c['code'] . ': ' . $c['message'], array_filter($ev['checks'], static fn ($c) => !$c['ok'] && $c['override_reason'] === null)))];
                continue;
            }
            $added[] = [$a, $ev];
        }
        $made = $this->model->transaction(function () use ($actor, $listId, $added) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $l = $this->requireList($actor, $listId, true);
            if (!in_array($l['status'], ['draft', 'rejected'], true)) {
                throw UniversityException::conflict('The list is ' . str_replace('_', ' ', $l['status']) . '.', 'INVALID_STATUS');
            }
            $made = [];
            foreach ($added as [$a, $ev]) {
                $w = $ev['award'];
                $overrides = [];
                foreach ($ev['checks'] as $c) {
                    if (!$c['ok'] && $c['override_reason'] !== null) {
                        $overrides[$c['code']] = $c['override_reason'];
                    }
                }
                $made[] = $this->model->insert(UniversityAwardModel::AWARDS, ['fk_branchID' => $actor['branch_id'], 'list_id' => $listId, 'student_academic_id' => (int) $a['id'],
                    'student_id' => (int) $a['student_id'], 'award_level' => $w['award_level'], 'award_name' => mb_substr($w['award_name'], 0, 200),
                    'specialization' => $w['specialization'], 'programme_id' => (int) $a['programme_id'], 'scheme_id' => (int) $a['scheme_id'], 'exit_award_id' => $w['exit_award_id'],
                    'result_id' => $w['result_id'], 'cgpa' => $w['cgpa'], 'percentage' => $w['percentage'], 'division_id' => $w['division_id'], 'division_name' => $w['division_name'],
                    'credits_earned' => $w['credits_earned'], 'completed_on' => $w['completed_on'], 'checks' => json_encode($ev['checks'], JSON_UNESCAPED_UNICODE),
                    'overrides' => $overrides === [] ? null : json_encode($overrides, JSON_UNESCAPED_UNICODE), 'name_printed' => mb_substr(self::studentName($a), 0, 150),
                    'father_name' => $a['father_name'] === null || $a['father_name'] === '' ? null : mb_substr((string) $a['father_name'], 0, 150),
                    'mother_name' => $a['mother_name'] === null || $a['mother_name'] === '' ? null : mb_substr((string) $a['mother_name'], 0, 150), 'created_by' => (int) $actor['id']]);
                $this->addAwdEvent($actor, $actor['branch_id'], (int) $a['id'], 'award_listed', UniversityAwardModel::LISTS, $listId, ['level' => $w['award_level'], 'overrides' => $overrides]);
            }

            return $made;
        });
        $this->log($actor, 'UPDATE', $listId, [], ['added' => count($made), 'refused' => count($refused)], 'Students added to the award list');

        return ['added' => count($made), 'refused' => $refused, 'list' => $this->awardList($actor, $listId)];
    }

    /** Removes a draft award from a draft or rejected list — exam office. */
    public function removeAward(array $actor, int $awardId): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $w = $this->requireAward($actor, $awardId);
        $listId = (int) $w['list_id'];
        $this->model->transaction(function () use ($actor, $awardId, $listId) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $l = $this->requireList($actor, $listId, true);
            $w = $this->model->row(UniversityAwardModel::AWARDS, ['id' => $awardId], true);
            if ($w['status'] !== 'draft' || !in_array($l['status'], ['draft', 'rejected'], true)) {
                throw UniversityException::conflict('Only a draft award of a draft list can be removed.', 'INVALID_STATUS');
            }
            $this->model->delete(UniversityAwardModel::AWARDS, ['id' => $awardId]);
            $this->addAwdEvent($actor, $actor['branch_id'], (int) $w['student_academic_id'], 'award_removed', UniversityAwardModel::LISTS, $listId);
        });
        $this->log($actor, 'DELETE', $awardId, ['list_id' => $listId], [], 'Award removed from the list');

        return $this->awardList($actor, $listId);
    }

    /** Re-checks every award and sends the list into M4 uni_award_list — exam office. */
    public function submitList(array $actor, int $listId): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $this->assertAwdLive($actor['branch_id']);
        $l = $this->requireList($actor, $listId);
        if (!in_array($l['kind'], ['degree', 'exit'], true) || !in_array($l['status'], ['draft', 'rejected'], true)) {
            throw UniversityException::conflict('Only a draft degree or exit list can be submitted.', 'INVALID_STATUS');
        }
        $awards = $this->model->awards($actor['branch_id'], ['list_id' => $listId]);
        if ($awards === []) {
            throw UniversityException::conflict('The list has no students.', 'EMPTY_LIST');
        }
        $stale = [];
        foreach ($awards as $w) {
            $ev = $this->evaluate($this->model->academic($actor['branch_id'], (int) $w['student_academic_id']), self::intOrNull($w['exit_award_id']),
                $w['overrides'] === null ? [] : (array) json_decode((string) $w['overrides'], true), (int) $w['id']);
            if ($l['kind'] === 'degree' && $w['exit_award_id'] !== null && $ev['award']['exit_award_id'] !== (int) $w['exit_award_id']) {
                $ev['eligible'] = false;
            }
            if (!$ev['eligible']) {
                $stale[] = ['award_id' => (int) $w['id'], 'enrolment_no' => $w['enrolment_no'], 'student_name' => $w['name_printed'], 'blocking' => $ev['blocking']];
            }
        }
        if ($stale !== []) {
            throw new UniversityException(409, count($stale) . ' student(s) are no longer eligible. Remove them or fix the cause, then submit again.', 'NOT_ELIGIBLE', ['students' => $stale]);
        }
        $this->model->transaction(function () use ($actor, $listId, $l) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $locked = $this->requireList($actor, $listId, true);
            if (!in_array($locked['status'], ['draft', 'rejected'], true)) {
                throw UniversityException::conflict('The list is ' . $locked['status'] . '.', 'INVALID_STATUS');
            }
            $this->model->update(UniversityAwardModel::LISTS, ['id' => $listId], ['status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_award_list', $listId, $l['status'] === 'rejected' ? null : self::intOrNull($l['workflow_instance_id']),
                $this->routeUnit($actor['branch_id'], null), $l['list_no'] . ' ' . $l['title']);
            $this->model->update(UniversityAwardModel::LISTS, ['id' => $listId], ['workflow_instance_id' => $instance]);
        });
        $this->log($actor, 'UPDATE', $listId, ['status' => $l['status']], ['status' => 'in_approval'], 'Award list sent for approval');

        return $this->awardList($actor, $listId);
    }

    /** M4 decision on an award list: approval notifies and awards; rejection keeps the list for changes. */
    public function decideList(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return;
        }
        $this->model->lockAwdSettings($branchId);
        $l = $this->model->row(UniversityAwardModel::LISTS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($l === null || $l['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->update(UniversityAwardModel::LISTS, ['id' => $id], ['status' => $status === 'rejected' ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId]);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $today = ($this->today)();
        $notification = $this->takeAwdNo($branchId, 'notification');
        $this->model->update(UniversityAwardModel::LISTS, ['id' => $id], ['status' => 'approved', 'workflow_instance_id' => $instanceId, 'notification_no' => $notification,
            'notification_date' => $today, 'approved_at' => ($this->now)()]);
        $this->awardAll($actor, $branchId, $l, $notification, $today);
    }

    /** Marks the list's draft awards awarded and moves U3 (inside the caller's transaction). */
    private function awardAll(array $actor, int $branchId, array $l, string $notification, string $date): void
    {
        foreach ($this->model->rows(UniversityAwardModel::AWARDS, ['list_id' => (int) $l['id'], 'status' => 'draft']) as $w) {
            $this->model->update(UniversityAwardModel::AWARDS, ['id' => (int) $w['id']], ['status' => 'awarded', 'awarded_on' => $date]);
            $a = $this->model->academic($branchId, (int) $w['student_academic_id']);
            $event = $l['kind'] === 'exit' ? 'exited' : 'passed_out';
            $moved = $this->u3Status($actor, $a, $event, $date, $w['award_name'] . ' awarded, notification ' . $notification, $notification);
            $this->addAwdEvent($actor, $branchId, (int) $w['student_academic_id'], 'awarded', UniversityAwardModel::AWARDS, (int) $w['id'],
                ['notification_no' => $notification, 'level' => $w['award_level'], 'u3' => $moved ? $event : 'unchanged']);
        }
    }

    // ---------------------------------------------------------------- historic awards

    /**
     * {student_academic_id, award_level, award_name, specialization?, cgpa?, percentage?, division_name?, completed_on?, legacy_certificate_no?} — exam office.
     * Awards made before U6, so duplicates and verification work for them. Added to a historic list.
     */
    public function addHistoric(array $actor, int $listId, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $l = $this->requireList($actor, $listId);
        if ($l['kind'] !== 'historic' || $l['status'] !== 'draft') {
            throw UniversityException::conflict('Historic awards go into a draft historic list.', 'INVALID_KIND');
        }
        $a = $this->requireAcademic($actor, $input['student_academic_id'] ?? null);
        $errors = [];
        $level = $this->choice($input['award_level'] ?? null, self::EXIT_LEVELS, 'award_level', $errors, 'degree', 'Level');
        $name = $this->text($input['award_name'] ?? ($a['degree_name'] ?: null), 200, 'award_name', $errors, true, 'Award name');
        $spec = $this->text($input['specialization'] ?? $a['specialization'], 150, 'specialization', $errors, false, 'Specialisation');
        $cgpa = $this->decimal($input['cgpa'] ?? null, 2, '10', 'cgpa', $errors, false, 'CGPA');
        $pct = $this->decimal($input['percentage'] ?? null, 2, '100', 'percentage', $errors, false, 'Percentage');
        $division = $this->text($input['division_name'] ?? null, 100, 'division_name', $errors, false, 'Division');
        $completed = $this->date($input['completed_on'] ?? null, 'completed_on', $errors, false, 'Completed on');
        $legacy = $this->text($input['legacy_certificate_no'] ?? null, 60, 'legacy_certificate_no', $errors, false, 'Old certificate number');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $listId, $a, $level, $name, $spec, $cgpa, $pct, $division, $completed, $legacy) {
            $this->model->lockAwdSettings($actor['branch_id']);
            if ($this->model->db->where('student_academic_id', (int) $a['id'])->where('award_level', $level)->where_in('status', ['draft', 'awarded'])->count_all_results(UniversityAwardModel::AWARDS) > 0) {
                throw UniversityException::conflict('The student already has a ' . $level . ' award in the register.', 'ALREADY_AWARDED');
            }
            $id = $this->model->insert(UniversityAwardModel::AWARDS, ['fk_branchID' => $actor['branch_id'], 'list_id' => $listId, 'student_academic_id' => (int) $a['id'],
                'student_id' => (int) $a['student_id'], 'award_level' => $level, 'award_name' => $name, 'specialization' => $spec, 'programme_id' => (int) $a['programme_id'],
                'scheme_id' => (int) $a['scheme_id'], 'cgpa' => $cgpa, 'percentage' => $pct, 'division_name' => $division, 'completed_on' => $completed,
                'checks' => json_encode([['code' => 'historic', 'ok' => true, 'message' => 'Awarded before U6; entered from the old records.']]),
                'name_printed' => mb_substr(self::studentName($a), 0, 150), 'father_name' => $a['father_name'] ?: null, 'mother_name' => $a['mother_name'] ?: null,
                'legacy_certificate_no' => $legacy, 'created_by' => (int) $actor['id']]);
            $this->addAwdEvent($actor, $actor['branch_id'], (int) $a['id'], 'historic_listed', UniversityAwardModel::AWARDS, $id, ['legacy_certificate_no' => $legacy]);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['list_id' => $listId, 'legacy_certificate_no' => $legacy], 'Historic award entered');

        return $this->award($actor, $id);
    }

    /** {notification_no, notification_date} — exam office: closes a historic list with the original notification (no approval chain). */
    public function closeHistoric(array $actor, int $listId, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $errors = [];
        $no = $this->text($input['notification_no'] ?? null, 60, 'notification_no', $errors, true, 'Notification number');
        $date = $this->date($input['notification_date'] ?? null, 'notification_date', $errors, true, 'Notification date');
        if ($date !== null && $date > ($this->today)()) {
            $errors['notification_date'] = 'A historic notification cannot be in the future.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $listId, $no, $date) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $l = $this->requireList($actor, $listId, true);
            if ($l['kind'] !== 'historic' || $l['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft historic list can be closed.', 'INVALID_STATUS');
            }
            if ($this->model->count(UniversityAwardModel::AWARDS, ['list_id' => $listId]) === 0) {
                throw UniversityException::conflict('The list has no awards.', 'EMPTY_LIST');
            }
            if ($this->model->db->where('fk_branchID', $actor['branch_id'])->where('notification_no', $no)->count_all_results(UniversityAwardModel::LISTS) > 0) {
                throw UniversityException::validation(['notification_no' => 'This notification number is already used.']);
            }
            $this->model->update(UniversityAwardModel::LISTS, ['id' => $listId], ['status' => 'approved', 'notification_no' => $no, 'notification_date' => $date, 'approved_at' => ($this->now)()]);
            $this->awardAll($actor, $actor['branch_id'], $l, $no, $date);
        });
        $this->log($actor, 'UPDATE', $listId, [], ['notification_no' => $no], 'Historic award list closed');

        return $this->awardList($actor, $listId);
    }

    // ---------------------------------------------------------------- PhD from U8

    /**
     * Called by U8 when uni_phd_award is approved (inside its transaction): the award enters the register as awarded, in a PhD list
     * carrying U8's notification, without any check of its own (U6-Q4).
     */
    public static function fromPhdAward(int $branchId, int $phdAwardId, array $actor, ?callable $today = null, ?callable $now = null, ?callable $audit = null): ?int
    {
        require_once APPPATH . 'models/UniversityAwardModel.php';
        $model = new UniversityAwardModel();
        if (!$model->isAwardAvailable()) {
            return null;
        }
        $self = new self($model, null, $audit, null, $today, $now);

        return $self->registerPhd($branchId, $phdAwardId, $actor);
    }

    private function registerPhd(int $branchId, int $phdAwardId, array $actor): ?int
    {
        $p = $this->model->row('uni_phd_awards', ['id' => $phdAwardId, 'fk_branchID' => $branchId]);
        if ($p === null || $p['status'] !== 'approved' || $this->model->row(UniversityAwardModel::AWARDS, ['phd_award_id' => $phdAwardId]) !== null) {
            return null;
        }
        $s = $this->model->row('uni_phd_scholars', ['id' => (int) $p['scholar_id']]);
        $a = $this->model->academic($branchId, (int) $s['student_academic_id']);
        $viva = $this->model->row('uni_phd_vivas', ['id' => (int) $p['viva_id']]);
        $this->model->lockAwdSettings($branchId);
        $listId = $this->model->insert(UniversityAwardModel::LISTS, ['fk_branchID' => $branchId, 'list_no' => $this->takeAwdNo($branchId, 'list'),
            'title' => mb_substr('PhD award ' . $s['scholar_no'], 0, 200), 'kind' => 'phd', 'status' => 'approved', 'notification_no' => $p['notification_no'],
            'notification_date' => $p['notification_date'], 'approved_at' => ($this->now)(), 'created_by' => (int) ($actor['id'] ?? 0)]);
        $id = $this->model->insert(UniversityAwardModel::AWARDS, ['fk_branchID' => $branchId, 'list_id' => $listId, 'student_academic_id' => (int) $a['id'],
            'student_id' => (int) $a['student_id'], 'award_level' => 'phd', 'award_name' => 'Doctor of Philosophy', 'specialization' => mb_substr((string) $a['unit_name'], 0, 150),
            'programme_id' => (int) $a['programme_id'], 'scheme_id' => (int) $a['scheme_id'], 'phd_award_id' => $phdAwardId,
            'completed_on' => $viva['viva_date'] ?? $p['notification_date'], 'checks' => json_encode([['code' => 'u8', 'ok' => true, 'message' => 'Awarded through U8 (' . $p['notification_no'] . ').']]),
            'name_printed' => mb_substr(self::studentName($a), 0, 150), 'father_name' => $a['father_name'] ?: null, 'mother_name' => $a['mother_name'] ?: null,
            'status' => 'awarded', 'awarded_on' => $p['notification_date'], 'created_by' => (int) ($actor['id'] ?? 0)]);
        $this->addAwdEvent($actor, $branchId, (int) $a['id'], 'awarded', UniversityAwardModel::AWARDS, $id, ['source' => 'U8', 'notification_no' => $p['notification_no']]);

        return $id;
    }

    // ---------------------------------------------------------------- register

    /** Filters: list_id, status, programme_id, award_level, result_changed, q. Scoped staff see their units. */
    public function awards(array $actor, array $filters): array
    {
        $this->assertAwdReady($actor);
        $this->assertStaffLogin($actor);
        $f = [];
        foreach (['list_id', 'programme_id'] as $k) {
            if (isset($filters[$k]) && self::id($filters[$k]) !== null) {
                $f[$k] = self::id($filters[$k]);
            }
        }
        foreach (['status', 'award_level', 'q'] as $k) {
            if (isset($filters[$k]) && $filters[$k] !== '') {
                $f[$k] = (string) $filters[$k];
            }
        }
        if (isset($filters['result_changed']) && $filters['result_changed'] !== '') {
            $f['result_changed'] = self::flag($filters['result_changed']);
        }
        $units = $this->readUnits($actor);
        if ($units !== null) {
            $f['unit_ids'] = $units;
        }

        return array_map([$this, 'presentAward'], $this->model->awards($actor['branch_id'], $f));
    }

    public function presentAward(array $w): array
    {
        return ['id' => (int) $w['id'], 'list_id' => (int) $w['list_id'], 'list_no' => $w['list_no'], 'list_kind' => $w['list_kind'], 'notification_no' => $w['list_status'] === 'approved' ? $w['notification_no'] : null,
            'notification_date' => $w['list_status'] === 'approved' ? $w['notification_date'] : null, 'student_academic_id' => (int) $w['student_academic_id'], 'student_id' => (int) $w['student_id'],
            'enrolment_no' => $w['enrolment_no'], 'student_name' => $w['student_name'], 'programme_id' => (int) $w['programme_id'], 'programme_code' => $w['programme_code'],
            'programme_name' => $w['programme_name'], 'award_level' => $w['award_level'], 'award_name' => $w['award_name'], 'specialization' => $w['specialization'],
            'cgpa' => $w['cgpa'], 'percentage' => $w['percentage'], 'division_name' => $w['division_name'], 'credits_earned' => $w['credits_earned'], 'completed_on' => $w['completed_on'],
            'name_printed' => $w['name_printed'], 'name_hi' => $w['name_hi'], 'father_name' => $w['father_name'], 'mother_name' => $w['mother_name'],
            'name_confirmed_at' => $w['name_confirmed_at'], 'name_confirmed_by_type' => $w['name_confirmed_by_type'], 'status' => $w['status'], 'awarded_on' => $w['awarded_on'],
            'overrides' => $w['overrides'] === null ? null : json_decode((string) $w['overrides'], true), 'result_changed' => (int) $w['result_changed'] === 1,
            'legacy_certificate_no' => $w['legacy_certificate_no'], 'exit_award_id' => self::intOrNull($w['exit_award_id']), 'phd_award_id' => self::intOrNull($w['phd_award_id'])];
    }

    public function award(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $w = $this->requireAward($actor, $id);
        $out = $this->presentAward($w);
        if (!self::isStudent($actor)) {
            $out['checks'] = $w['checks'] === null ? [] : json_decode((string) $w['checks'], true);
            $out['events'] = array_map(static fn ($e) => ['event' => $e['event'], 'ref_table' => $e['ref_table'], 'ref_id' => self::intOrNull($e['ref_id']),
                'details' => $e['details'] === null ? null : json_decode((string) $e['details'], true), 'actor_type' => $e['actor_type'], 'created_at' => $e['created_at']],
                $this->model->events((int) $w['student_academic_id'], 100));
            $out['withdrawals'] = array_map(static fn ($x) => ['id' => (int) $x['id'], 'status' => $x['status'], 'order_no' => $x['order_no'], 'order_date' => $x['order_date'],
                'reason' => $x['reason']], $this->model->rows(UniversityAwardModel::WITHDRAWALS, ['award_id' => $id]));
        }
        $out['documents'] = array_map(static fn ($d) => ['id' => (int) $d['id'], 'kind' => $d['kind'], 'serial_no' => $d['serial_no'], 'status' => $d['status'],
            'is_duplicate' => (int) $d['is_duplicate'] === 1, 'issued_at' => $d['issued_at']], $this->model->documents($actor['branch_id'], ['award_id' => $id]));
        $out['in_digilocker'] = in_array($id, $this->model->nadConfirmed([$id]), true);

        return $out;
    }

    /**
     * {name_printed?, father_name?, mother_name?, name_hi?} — the student confirms as is; the offices may also correct the names while no
     * provisional, degree or marksheet is valid (afterwards a correction request is needed).
     */
    public function confirmName(array $actor, int $awardId, array $input): array
    {
        $this->assertAwdReady($actor);
        $w = $this->requireAward($actor, $awardId);
        if (!self::isStudent($actor)) {
            $this->assertOffice($actor);
        }
        if ($w['status'] === 'withdrawn') {
            throw UniversityException::conflict('The award is withdrawn.', 'INVALID_STATUS');
        }
        $errors = [];
        $row = [];
        foreach (['name_printed' => true, 'father_name' => false, 'mother_name' => false, 'name_hi' => false] as $k => $required) {
            if (array_key_exists($k, $input) && $input[$k] !== $w[$k]) {
                if (self::isStudent($actor)) {
                    $errors[$k] = 'Ask for a correction (document-requests, kind correction) to change a name.';
                    continue;
                }
                $row[$k] = $this->text($input[$k], 150, $k, $errors, $required, ucfirst(str_replace('_', ' ', $k)));
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($row !== [] && array_filter(['marksheet', 'provisional', 'degree'], fn ($k) => $this->model->validDocument((int) $w['student_academic_id'], $awardId, $k) !== null) !== []) {
            throw UniversityException::conflict('Documents with the name are already issued. Ask for a correction instead.', 'NAME_LOCKED');
        }
        $this->model->transaction(function () use ($actor, $awardId, $row, $w) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $this->model->update(UniversityAwardModel::AWARDS, ['id' => $awardId], $row + ['name_confirmed_at' => ($this->now)(), 'name_confirmed_by' => (int) $actor['id'],
                'name_confirmed_by_type' => self::actorKind($actor)]);
            $this->addAwdEvent($actor, $actor['branch_id'], (int) $w['student_academic_id'], 'name_confirmed', UniversityAwardModel::AWARDS, $awardId, $row);
        });
        $this->log($actor, 'UPDATE', $awardId, array_intersect_key($w, $row), $row, 'Name on the award confirmed');

        return $this->award($actor, $awardId);
    }

    /** Student self-service: own records with their awards (and documents), award and migration clearances. */
    public function myOverview(array $actor): array
    {
        $this->assertAwdReady($actor);
        if (!self::isStudent($actor)) {
            throw new UniversityException(403, 'Only a student login can use this.', 'FORBIDDEN');
        }
        $out = [];
        $clearances = $this->clearanceService();
        foreach ($this->ownAcademics($actor) as $a) {
            $awards = $this->model->awards((int) $actor['branch_id'], ['student_academic_id' => (int) $a['id']]);
            $confirmed = $this->model->nadConfirmed(array_map(static fn ($w) => (int) $w['id'], $awards));
            $out[] = ['student_academic_id' => (int) $a['id'], 'enrolment_no' => $a['enrolment_no'], 'programme_code' => $a['programme_code'], 'programme_name' => $a['programme_name'],
                'status' => $a['status'],
                'awards' => array_map(fn ($w) => $this->presentAward($w) + ['in_digilocker' => in_array((int) $w['id'], $confirmed, true)], $awards),
                'documents' => array_map(static fn ($d) => ['id' => (int) $d['id'], 'kind' => $d['kind'], 'serial_no' => $d['serial_no'], 'status' => $d['status'],
                    'issued_at' => $d['issued_at'], 'digital_copy' => $d['status'] === 'valid' && in_array($d['kind'], ['transcript', 'provisional', 'marksheet'], true)],
                    $this->model->documents((int) $actor['branch_id'], ['student_academic_id' => (int) $a['id']])),
                'clearance' => ['award' => $clearances->summary((int) $a['fk_branchID'], (int) $a['id'], 'award'),
                    'migration' => $clearances->summary((int) $a['fk_branchID'], (int) $a['id'], 'migration')]];
        }

        return ['records' => $out];
    }

    // ---------------------------------------------------------------- result changes (U6-Q8)

    /** U5c calls this when a version is published: awarded awards of the record are flagged. Inside U5c's transaction. */
    public static function flagResultChange($db, int $academicId, string $now): void
    {
        if (!$db->table_exists('uni_awd_awards')) {
            return;
        }
        $db->query("UPDATE uni_awd_awards SET result_changed = 1, result_changed_at = ? WHERE student_academic_id = ? AND status = 'awarded' AND phd_award_id IS NULL",
            [$now, $academicId]);
    }

    /** The award's values worked out again from the current results; changed = something printed differs. */
    public function recheck(array $actor, int $awardId): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $w = $this->requireAward($actor, $awardId);
        $diff = $this->valueDiff($w);
        if ($diff['changed'] === false && (int) $w['result_changed'] === 1) {
            $this->model->transaction(function () use ($actor, $awardId, $w) {
                $this->model->lockAwdSettings($actor['branch_id']);
                $this->model->update(UniversityAwardModel::AWARDS, ['id' => $awardId], ['result_changed' => 0, 'result_changed_at' => null]);
                $this->addAwdEvent($actor, $actor['branch_id'], (int) $w['student_academic_id'], 'result_rechecked', UniversityAwardModel::AWARDS, $awardId, ['changed' => false]);
            });
        }

        return $diff + ['award' => $this->award($actor, $awardId)];
    }

    /** @return array{changed: bool, old: array, new: array} */
    public function valueDiff(array $w): array
    {
        if ($w['phd_award_id'] !== null || $w['list_kind'] === 'historic') {
            return ['changed' => false, 'old' => [], 'new' => []];
        }
        $a = $this->model->academic((int) $w['fk_branchID'], (int) $w['student_academic_id']);
        $ev = $this->evaluate($a, self::intOrNull($w['exit_award_id']), [], (int) $w['id']);
        $keys = ['cgpa', 'percentage', 'division_name', 'credits_earned'];
        $old = array_intersect_key($w, array_flip($keys));
        $new = array_intersect_key($ev['award'], array_flip($keys));
        $changed = false;
        foreach ($keys as $k) {
            if ((string) ($old[$k] ?? '') !== (string) ($new[$k] ?? '')) {
                $changed = true;
            }
        }

        return ['changed' => $changed, 'old' => $old, 'new' => $new, 'values' => $ev['award']];
    }

    // ---------------------------------------------------------------- withdrawal

    /** {award_id, reason, order_no, order_date} — exam office; goes straight into M4 uni_award_withdrawal. */
    public function createWithdrawal(array $actor, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $w = $this->requireAward($actor, $input['award_id'] ?? null);
        if ($w['status'] !== 'awarded') {
            throw UniversityException::conflict('Only an awarded award can be withdrawn.', 'INVALID_STATUS');
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 1000, 'reason', $errors, true, 'Reason');
        $order = $this->text($input['order_no'] ?? null, 60, 'order_no', $errors, true, 'Order number');
        $date = $this->date($input['order_date'] ?? null, 'order_date', $errors, true, 'Order date');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $w, $reason, $order, $date) {
            $this->model->lockAwdSettings($actor['branch_id']);
            if ($this->model->db->where('award_id', (int) $w['id'])->where_in('status', ['draft', 'in_approval', 'approved'])->count_all_results(UniversityAwardModel::WITHDRAWALS) > 0) {
                throw UniversityException::conflict('A withdrawal of this award is already open.', 'ALREADY_OPEN');
            }
            $id = $this->model->insert(UniversityAwardModel::WITHDRAWALS, ['fk_branchID' => $actor['branch_id'], 'award_id' => (int) $w['id'], 'reason' => $reason, 'order_no' => $order,
                'order_date' => $date, 'status' => 'in_approval', 'created_by' => (int) $actor['id']]);
            $instance = $this->sendForApproval($actor, 'uni_award_withdrawal', $id, null, $this->routeUnit($actor['branch_id'], (int) $w['org_unit_id']),
                'Withdraw ' . $w['enrolment_no'] . ' ' . $w['award_level']);
            $this->model->update(UniversityAwardModel::WITHDRAWALS, ['id' => $id], ['workflow_instance_id' => $instance]);
            $this->addAwdEvent($actor, $actor['branch_id'], (int) $w['student_academic_id'], 'withdrawal_submitted', UniversityAwardModel::WITHDRAWALS, $id, ['order_no' => $order]);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['award_id' => (int) $w['id'], 'order_no' => $order], 'Award withdrawal sent for approval');

        return $this->withdrawal($actor, $id);
    }

    public function withdrawal(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $this->assertStaffLogin($actor);
        $x = $this->model->row(UniversityAwardModel::WITHDRAWALS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($x === null) {
            throw UniversityException::notFound('Withdrawal not found.');
        }
        $this->requireAward($actor, (int) $x['award_id']);

        return ['id' => $id, 'award_id' => (int) $x['award_id'], 'reason' => $x['reason'], 'order_no' => $x['order_no'], 'order_date' => $x['order_date'], 'status' => $x['status'],
            'workflow_instance_id' => self::intOrNull($x['workflow_instance_id']), 'decided_at' => $x['decided_at'], 'created_at' => $x['created_at']];
    }

    /** Resubmits a returned withdrawal, or cancels it ({cancel: true}) — exam office. */
    public function resubmitWithdrawal(array $actor, int $id, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $this->model->transaction(function () use ($actor, $id, $input) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $x = $this->model->row(UniversityAwardModel::WITHDRAWALS, ['id' => $id, 'fk_branchID' => $actor['branch_id']], true);
            if ($x === null || $x['status'] !== 'draft') {
                throw UniversityException::conflict('Only a returned withdrawal can be resubmitted or cancelled.', 'INVALID_STATUS');
            }
            if (!empty($input['cancel'])) {
                $this->model->update(UniversityAwardModel::WITHDRAWALS, ['id' => $id], ['status' => 'cancelled', 'decided_at' => ($this->now)()]);

                return;
            }
            $this->model->update(UniversityAwardModel::WITHDRAWALS, ['id' => $id], ['status' => 'in_approval']);
            $this->sendForApproval($actor, 'uni_award_withdrawal', $id, self::intOrNull($x['workflow_instance_id']), $this->routeUnit($actor['branch_id'], null), 'Withdrawal ' . $x['order_no']);
        });

        return $this->withdrawal($actor, $id);
    }

    /** M4 decision: approval withdraws the award and every document of it. */
    public function decideWithdrawal(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return;
        }
        $this->model->lockAwdSettings($branchId);
        $x = $this->model->row(UniversityAwardModel::WITHDRAWALS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($x === null || $x['status'] !== 'in_approval') {
            return;
        }
        $now = ($this->now)();
        if ($status !== 'approved') {
            $this->model->update(UniversityAwardModel::WITHDRAWALS, ['id' => $id], ['status' => $status === 'rejected' ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId,
                'decided_at' => $status === 'rejected' ? $now : null]);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $w = $this->model->row(UniversityAwardModel::AWARDS, ['id' => (int) $x['award_id']], true);
        $this->model->update(UniversityAwardModel::WITHDRAWALS, ['id' => $id], ['status' => 'approved', 'workflow_instance_id' => $instanceId, 'decided_at' => $now]);
        $this->model->update(UniversityAwardModel::AWARDS, ['id' => (int) $w['id']], ['status' => 'withdrawn']);
        $this->model->db->query('UPDATE ' . UniversityAwardModel::DOCS . " SET status = 'withdrawn', status_changed_at = ? WHERE award_id = ? AND status = 'valid'", [$now, (int) $w['id']]);
        $this->addAwdEvent($actor, $branchId, (int) $w['student_academic_id'], 'award_withdrawn', UniversityAwardModel::WITHDRAWALS, $id, ['order_no' => $x['order_no']]);
    }
}
