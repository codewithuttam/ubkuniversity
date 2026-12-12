<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityWelfareSupport.php';

/**
 * U12 penalties (U12-Q4, Q6): imposed by the competent authority on a decided
 * ragging or misconduct case (M18), one or more per respondent student, with
 * the M18 action written too. Effects, when the welfare office has switched
 * them on: U3 status (rustication -> dropped, expulsion -> cancelled), U3
 * registration refused during a suspension or rustication (checked there),
 * U5a exam form refused for a debarred session (checked there), U7 demand for
 * a fine. Other kinds are listed for the exam, scholarship, hostel or sports
 * office. Lifting ends a penalty early; an appeal allowed for the student
 * revokes the case's penalties (U3 status is listed, not reversed; an unpaid
 * fine demand is cancelled).
 */
class UniversityPenaltyService
{
    use UniversityWelfareSupport;

    private const ACTION_OF = ['warning' => 'warning', 'apology' => 'apology', 'counselling' => 'counselling', 'suspension' => 'suspension', 'hostel_suspension' => 'suspension',
        'rustication' => 'debarment', 'expulsion' => 'debarment', 'debar_exam' => 'debarment', 'debar_representation' => 'debarment'];

    private $model;
    private $audit;
    private $today;
    private $now;
    private $vault;
    private ?string $fileRoot = null;
    private $workflow = null;
    private $pdf = null;
    /** @var callable|null fn(array $actor, int $academicId, array $input): void — U3 status change */
    private $statusChanger;
    /** @var object|null with createDemand(array $actor, array $input): array and cancelDemand(array $actor, int $id, array $input): array — U7 */
    private $fees;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?UniversityCaseVault $vault = null,
        ?callable $statusChanger = null, $fees = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->vault = $vault;
        $this->statusChanger = $statusChanger;
        $this->fees = $fees;
        $this->auditModule = 'UniversityWelfare';
    }

    // ---------------------------------------------------------------- impose

    /**
     * {order_no?, order_date?, penalties: [{party_id, kind, details, amount?, from_date?, to_date?, semesters?, exam_session_id?}]} — the competent authority, after the
     * report is issued (reported / appeal_decided / action_taken).
     */
    public function impose(array $actor, int $caseId, array $input): array
    {
        $this->assertWelReady($actor);
        $errors = [];
        $orderNo = $this->text($input['order_no'] ?? null, 60, 'order_no', $errors, false, 'Order number');
        $orderDate = $this->date($input['order_date'] ?? ($this->today)(), 'order_date', $errors, true, 'Order date');
        $list = $input['penalties'] ?? null;
        if (!is_array($list) || $list === [] || !array_is_list($list) || count($list) > 20) {
            $errors['penalties'] = 'Give a list of 1 to 20 penalties.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $ids = $this->model->transaction(function () use ($actor, $caseId, $orderNo, $orderDate, $list) {
            $settings = $this->model->lockWelSettings($actor['branch_id']);
            [$case, $access] = $this->requireDisciplineCase($actor, $caseId, true);
            if (!$access['competent']) {
                throw new UniversityException(403, 'Only the competent authority of this case imposes penalties.', 'FORBIDDEN');
            }
            self::assertStatus($case, ['reported', 'appeal_decided', 'action_taken'], 'impose penalties');
            $decision = $this->model->decision((int) $case['id'], 'appeal');
            if ($decision === null || $decision['issued_on'] === null) {
                $decision = $this->model->decision((int) $case['id'], 'first');
            }
            if ($orderDate < (string) $decision['issued_on']) {
                throw UniversityException::validation(['order_date' => 'The order cannot be dated before the report (' . $decision['issued_on'] . ').']);
            }
            $rows = $this->validatePenalties($actor, $case, $list, $orderDate);
            $ids = [];
            foreach ($rows as $r) {
                $words = self::PENALTY_WORDS[$r['kind']] . ': ' . $r['student_name'];
                $actionId = $this->model->insert(UniversityCaseModel::ACTIONS_TAKEN, ['case_id' => (int) $case['id'], 'decision_id' => (int) $decision['id'],
                    'action_kind' => self::ACTION_OF[$r['kind']] ?? 'other', 'details' => mb_substr($words . '. ' . $r['details'], 0, 2000), 'order_no' => $orderNo,
                    'order_date' => $orderDate, 'taken_by' => (int) $actor['id'], 'taken_by_type' => empty($actor['is_admin']) ? 'staff' : 'admin', 'created_at' => ($this->now)()]);
                unset($r['student_name']);
                $id = $this->model->insert(UniversityWelfareModel::PENALTIES, $r + ['fk_branchID' => (int) $case['fk_branchID'], 'case_id' => (int) $case['id'],
                    'case_action_id' => $actionId, 'order_no' => $orderNo, 'order_date' => $orderDate, 'status' => 'in_force', 'imposed_by' => (int) $actor['id'],
                    'imposed_by_type' => empty($actor['is_admin']) ? 'staff' : 'admin', 'created_at' => ($this->now)()]);
                $this->penaltyEvent($actor, $id, 'imposed', $words . ($orderNo === null ? '' : ' (order ' . $orderNo . ')'));
                $this->applyEffect($actor, $this->model->penalty((int) $case['fk_branchID'], $id), $settings);
                $ids[] = $id;
            }
            if ($case['status'] !== 'action_taken') {
                $this->moveTo($actor, $case, 'action_taken', null, null, 'action_taken', count($ids) . ' penalt' . (count($ids) === 1 ? 'y' : 'ies') . ' imposed by the competent authority.');
            } else {
                $this->event($actor, (int) $case['id'], 'action_taken', $case['status'], $case['status'], 'Further penalties imposed.');
            }

            return $ids;
        });
        $this->log($actor, 'CREATE', $caseId, [], ['penalty_ids' => $ids], 'Penalties imposed');

        return $this->casePenalties($actor, $caseId);
    }

    /** Validated penalty rows (with student_name for the action text). */
    private function validatePenalties(array $actor, array $case, array $list, string $orderDate): array
    {
        $errors = [];
        $out = [];
        $parties = [];
        foreach ($this->model->parties((int) $case['id']) as $p) {
            $parties[(int) $p['id']] = $p;
        }
        foreach ($list as $i => $in) {
            $k = "penalties.$i";
            $in = is_array($in) ? $in : [];
            $pid = self::id($in['party_id'] ?? null);
            $party = $pid === null ? null : ($parties[$pid] ?? null);
            if ($party === null || $party['role'] !== 'respondent' || $party['party_kind'] !== 'student') {
                $errors["$k.party_id"] = 'Choose a respondent student of this case.';
                continue;
            }
            $kind = $this->choice($in['kind'] ?? null, self::PENALTY_KINDS, "$k.kind", $errors, null, 'Penalty');
            $details = $this->text($in['details'] ?? null, 2000, "$k.details", $errors, true, 'Details');
            $from = $this->date($in['from_date'] ?? $orderDate, "$k.from_date", $errors, true, 'From');
            $to = $this->date($in['to_date'] ?? null, "$k.to_date", $errors, false, 'To');
            if ($kind === null || $from === null) {
                continue;
            }
            $row = ['party_id' => $pid, 'student_id' => (int) $party['student_id'], 'kind' => $kind, 'details' => $details, 'from_date' => $from, 'to_date' => null,
                'amount' => null, 'semesters' => null, 'exam_session_id' => null];
            $academic = $this->model->academicOfStudent((int) $case['fk_branchID'], (int) $party['student_id']);
            $row['student_academic_id'] = $academic === null ? null : (int) $academic['id'];
            if (in_array($kind, ['suspension', 'hostel_suspension', 'rustication'], true)) {
                if ($to === null) {
                    $errors["$k.to_date"] = 'Give the last day of the ' . str_replace('_', ' ', $kind) . '.';
                } elseif ($to < $from) {
                    $errors["$k.to_date"] = 'The last day cannot be before the first.';
                }
                $row['to_date'] = $to;
            }
            if ($kind === 'rustication') {
                $row['semesters'] = $this->intIn($in['semesters'] ?? null, 1, 4, "$k.semesters", $errors, 'Semesters');
            }
            if ($kind === 'fine') {
                $amount = $this->decimal($in['amount'] ?? null, 2, '9999999999', "$k.amount", $errors, true, 'Amount');
                if ($amount !== null && (float) $amount <= 0) {
                    $errors["$k.amount"] = 'The fine must be above 0.';
                }
                $row['amount'] = $amount;
            }
            if ($kind === 'debar_exam') {
                $sid = self::id($in['exam_session_id'] ?? null);
                if ($sid === null || $this->model->examSession((int) $case['fk_branchID'], $sid) === null) {
                    $errors["$k.exam_session_id"] = 'Choose the examination session.';
                }
                $row['exam_session_id'] = $sid;
            }
            if (in_array($kind, ['fine', 'suspension', 'debar_exam', 'rustication', 'expulsion'], true) && $academic === null) {
                $errors["$k.party_id"] = 'This student has no university record (U3); this penalty needs one.';
            }
            $row['student_name'] = $this->partyName($party);
            $out[] = $row;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $out;
    }

    /** Applies (or marks pending / listed) the effect of one penalty. Runs inside the caller's transaction with the settings row locked. */
    private function applyEffect(array $actor, array $p, array $settings): void
    {
        $id = (int) $p['id'];
        $listed = in_array($p['kind'], array_merge(...array_values(self::LISTED_KINDS)), true);
        if ($p['kind'] === 'counselling' && $this->model->db->table_exists(UniversityWelfareModel::COUNSEL_REQUESTS)) {
            // U12b: a counselling penalty opens a referral to the counsellors (whether effects are live or not; it restricts nothing).
            $rid = $this->openReferral($actor, (int) $p['fk_branchID'], (int) $p['student_id'], 'penalty', $id, 'other', false, null);
            $this->model->update(UniversityWelfareModel::PENALTIES, ['id' => $id], ['effect_status' => 'applied']);
            $this->penaltyEvent($actor, $id, 'effect_applied', 'Counselling referral ' . $rid . ' opened.');

            return;
        }
        if (!in_array($p['kind'], self::EFFECT_KINDS, true)) {
            $this->model->update(UniversityWelfareModel::PENALTIES, ['id' => $id], ['effect_status' => $listed ? 'listed' : 'none']);

            return;
        }
        if ((int) $settings['penalty_effects_live'] !== 1) {
            $this->model->update(UniversityWelfareModel::PENALTIES, ['id' => $id], ['effect_status' => 'pending']);

            return;
        }
        $branch = (int) $p['fk_branchID'];
        switch ($p['kind']) {
            case 'suspension':
            case 'debar_exam':
                $this->model->update(UniversityWelfareModel::PENALTIES, ['id' => $id], ['effect_status' => 'applied']);
                $this->penaltyEvent($actor, $id, 'effect_applied', $p['kind'] === 'suspension' ? 'U3 semester registration refused until ' . $p['to_date'] . '.'
                    : 'U5 exam form refused for the session.');
                break;
            case 'fine':
                if ($settings['fine_feetype_id'] === null || !$this->model->db->table_exists('uni_fee_demands')) {
                    $this->model->update(UniversityWelfareModel::PENALTIES, ['id' => $id], ['effect_status' => 'listed']);
                    $this->penaltyEvent($actor, $id, 'effect_listed', 'No fee demand raised: set the fine fee type in the welfare settings (and install U7), then raise it by hand.');
                    break;
                }
                $d = $this->fees()->createDemand(self::systemActor($actor, $branch), ['student_academic_id' => (int) $p['student_academic_id'], 'kind' => 'manual',
                    'remarks' => mb_substr('Fine, case ' . $p['case_no'] . ($p['order_no'] !== null ? ', order ' . $p['order_no'] : ''), 0, 500),
                    'lines' => [['feetype_id' => (int) $settings['fine_feetype_id'], 'description' => 'Disciplinary fine (' . $p['case_no'] . ')', 'due_date' => ($this->today)(),
                        'amount' => $p['amount']]]]);
                $this->model->update(UniversityWelfareModel::PENALTIES, ['id' => $id], ['effect_status' => 'applied', 'fee_demand_id' => (int) $d['id']]);
                $this->penaltyEvent($actor, $id, 'effect_applied', 'U7 fee demand ' . (int) $d['id'] . ' raised.');
                break;
            default:
                $event = $p['kind'] === 'rustication' ? 'dropped' : 'cancelled';
                $academic = $this->model->row('uni_student_academic', ['id' => (int) $p['student_academic_id']]);
                require_once __DIR__ . '/UniversityStudentService.php';
                if ($academic === null || !in_array($academic['status'], UniversityStudentService::EVENTS[$event][0], true)) {
                    $this->model->update(UniversityWelfareModel::PENALTIES, ['id' => $id], ['effect_status' => 'listed']);
                    $this->penaltyEvent($actor, $id, 'effect_listed', 'U3 status not changed: the student is ' . ($academic['status'] ?? 'without a record') . '. The student office decides.');
                    break;
                }
                $this->changeStatus(self::systemActor($actor, $branch), (int) $academic['id'], ['event' => $event, 'effective_date' => min((string) $p['from_date'], ($this->today)()),
                    'reason' => mb_substr('U12: ' . self::PENALTY_WORDS[$p['kind']] . ' in case ' . $p['case_no'] . ($p['kind'] === 'rustication' ? ' until ' . $p['to_date'] : ''), 0, 500),
                    'reference_no' => $p['order_no']]);
                $this->model->update(UniversityWelfareModel::PENALTIES, ['id' => $id], ['effect_status' => 'applied',
                    'status_event_id' => $this->model->latestStatusEventId((int) $academic['id'])]);
                $this->penaltyEvent($actor, $id, 'effect_applied', 'U3 status: ' . $event . '.');
        }
    }

    private static function systemActor(array $actor, int $branchId): array
    {
        return ['id' => (int) ($actor['id'] ?? 0), 'branch_id' => $branchId, 'is_admin' => true, 'ip' => null];
    }

    private function changeStatus(array $actor, int $academicId, array $input): void
    {
        if ($this->statusChanger !== null) {
            ($this->statusChanger)($actor, $academicId, $input);

            return;
        }
        require_once __DIR__ . '/UniversityStudentService.php';
        require_once __DIR__ . '/UniversityScopeService.php';
        require_once APPPATH . 'models/UniversityStudentModel.php';
        require_once APPPATH . 'models/UniversityScopeModel.php';
        (new UniversityStudentService(new UniversityStudentModel(), new UniversityScopeService(new UniversityScopeModel()), $this->audit, $this->today))
            ->changeStatusFromDiscipline($actor, $academicId, $input);
    }

    private function fees()
    {
        if ($this->fees === null) {
            require_once __DIR__ . '/UniversityFeeDemandService.php';
            require_once APPPATH . 'models/UniversityFeeModel.php';
            $this->fees = new UniversityFeeDemandService(new UniversityFeeModel(), null, $this->audit, null, null, $this->today, $this->now);
        }

        return $this->fees;
    }

    /** Applies the effects of penalties imposed while effects were off (called when the office switches them on). */
    public function applyPending(array $actor): int
    {
        $n = 0;
        $settings = $this->model->lockWelSettings($actor['branch_id']);
        foreach ($this->model->penalties($actor['branch_id'], ['status' => 'in_force']) as $p) {
            if ($p['effect_status'] === 'pending' && ($p['to_date'] === null || $p['to_date'] >= ($this->today)())) {
                $this->applyEffect($actor, $p, $settings);
                $n++;
            }
        }

        return $n;
    }

    // ---------------------------------------------------------------- end early

    /** {reason} — the competent authority lifts a penalty in force. An unpaid fine demand is cancelled; a U3 status change stays (readmission is a U3 decision). */
    public function lift(array $actor, int $id, array $input): array
    {
        $this->assertWelReady($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $reason) {
            $this->model->lockWelSettings($actor['branch_id']);
            $p = $this->model->penalty($actor['branch_id'], $id, true);
            if ($p === null) {
                throw UniversityException::notFound('Penalty not found.');
            }
            [, $access] = $this->requireDisciplineCase($actor, (int) $p['case_id']);
            if (!$access['competent']) {
                throw new UniversityException(403, 'Only the competent authority lifts a penalty.', 'FORBIDDEN');
            }
            if ($p['status'] !== 'in_force') {
                throw UniversityException::conflict('The penalty is ' . $p['status'] . '.', 'WRONG_STATUS');
            }
            $this->endPenalty($actor, $p, 'lifted', $reason);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'lifted', 'reason' => $reason], 'Penalty lifted');

        return $this->presentPenalty($this->model->penalty($actor['branch_id'], $id));
    }

    /** M18 appeal listener: an appeal by a respondent student, allowed (upheld), revokes that student's penalties in the case. */
    public function onAppealDecided(array $actor, array $case, array $decision): void
    {
        if (!in_array($case['template_key'] ?? null, self::DISCIPLINE_TEMPLATES, true) || $decision['outcome'] !== 'upheld' || !$this->model->db->table_exists(UniversityWelfareModel::PENALTIES)) {
            return;
        }
        $appeal = $this->model->appeal((int) $case['id']);
        $party = $appeal === null ? null : $this->model->row(UniversityCaseModel::PARTIES, ['id' => (int) $appeal['party_id']]);
        if ($party === null || $party['role'] !== 'respondent') {
            return;
        }
        $this->model->lockWelSettings((int) $case['fk_branchID']);
        foreach ($this->model->penalties((int) $case['fk_branchID'], ['case_id' => (int) $case['id'], 'status' => 'in_force']) as $p) {
            if ((int) $p['party_id'] === (int) $party['id']) {
                $this->endPenalty($actor, $p, 'revoked', 'Appeal allowed (' . ($decision['letter_no'] ?? $case['case_no']) . ').');
            }
        }
    }

    private function endPenalty(array $actor, array $p, string $status, string $reason): void
    {
        $id = (int) $p['id'];
        $this->model->update(UniversityWelfareModel::PENALTIES, ['id' => $id], ['status' => $status, 'ended_on' => max(($this->today)(), (string) $p['from_date']),
            'end_reason' => mb_substr($reason, 0, 500), 'ended_by' => (int) ($actor['id'] ?? 0)]);
        $this->penaltyEvent($actor, $id, $status, $reason);
        if ($p['fee_demand_id'] !== null) {
            $d = $this->model->feeDemandRow((int) $p['fee_demand_id']);
            if ($d !== null && $d['status'] === 'open') {
                try {
                    $this->fees()->cancelDemand(self::systemActor($actor, (int) $p['fk_branchID']), (int) $d['id'], ['reason' => mb_substr('Fine ' . $status . ': ' . $reason, 0, 500)]);
                    $this->penaltyEvent($actor, $id, 'demand_cancelled', 'U7 fee demand ' . (int) $d['id'] . ' cancelled.');
                } catch (UniversityException $e) {
                    $this->penaltyEvent($actor, $id, 'effect_listed', 'U7 fee demand ' . (int) $d['id'] . ' not cancelled (' . $e->getMessage() . '). The fee office decides on a refund.');
                }
            } elseif ($d !== null && $d['status'] !== 'cancelled') {
                $this->penaltyEvent($actor, $id, 'effect_listed', 'U7 fee demand ' . (int) $d['id'] . ' is ' . $d['status'] . '. The fee office decides on a refund.');
            }
        }
        if ($p['status_event_id'] !== null) {
            $this->penaltyEvent($actor, $id, 'effect_listed', 'U3 status was changed by this penalty; readmission is a separate decision of the student office.');
        }
    }

    // ---------------------------------------------------------------- reading

    /** Penalties of one case: anyone with the full or competent view of the case, and the welfare office. */
    public function casePenalties(array $actor, int $caseId): array
    {
        $this->assertWelReady($actor);
        [$case, $access] = $this->requireDisciplineCase($actor, $caseId);
        if (!in_array($access['level'], ['full', 'competent'], true) && !$this->isWelfareOffice($actor)) {
            throw new UniversityException(403, 'You cannot see the penalties of this case.', 'FORBIDDEN');
        }

        return ['case_id' => (int) $case['id'], 'case_no' => $case['case_no'], 'status' => $this->model->caseRow($actor['branch_id'], $caseId)['status'],
            'penalties' => array_map(fn ($p) => $this->presentPenalty($p, false) + ['events' => array_map(static fn ($e) => ['event' => $e['event'], 'note' => $e['note'],
                'at' => $e['created_at']], $this->model->penaltyEvents((int) $p['id']))], $this->model->penalties($actor['branch_id'], ['case_id' => $caseId]))];
    }

    /** Register (?status, kind, student_id): welfare office all; proctor misconduct penalties only. */
    public function register(array $actor, array $f): array
    {
        $this->assertWelReady($actor);
        $filters = [];
        if ($this->isWelfareOffice($actor)) {
            $filters['templates'] = self::DISCIPLINE_TEMPLATES;
        } elseif ($this->holds($actor, 'proctor')) {
            $filters['templates'] = ['discipline'];
        } else {
            throw new UniversityException(403, 'Only the welfare office or the proctor sees the penalties register.', 'FORBIDDEN');
        }
        $errors = [];
        if (!empty($f['kind'])) {
            $filters['kind'] = $this->choice($f['kind'], self::PENALTY_KINDS, 'kind', $errors, null, 'Kind');
        }
        if (!empty($f['student_id'])) {
            $filters['student_id'] = self::id($f['student_id']);
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $rows = array_map(fn ($p) => $this->presentPenalty($p), $this->model->penalties($actor['branch_id'], $filters));
        if (!empty($f['status'])) {
            $rows = array_values(array_filter($rows, static fn ($r) => $r['status'] === $f['status']));
        }

        return $rows;
    }

    /** Penalties to act on (?area=exam|scholarship|hostel|sports): student, kind, period, order — no case details. Exam: coe or office; others: office. */
    public function toAct(array $actor, array $f): array
    {
        $this->assertWelReady($actor);
        $area = is_string($f['area'] ?? null) ? $f['area'] : 'exam';
        if (!isset(self::LISTED_KINDS[$area])) {
            throw UniversityException::validation(['area' => 'One of ' . implode(', ', array_keys(self::LISTED_KINDS)) . '.']);
        }
        $ok = $this->isWelfareOffice($actor) || ($area === 'exam' && $this->holds($actor, 'coe'));
        if (!$ok) {
            throw new UniversityException(403, 'You cannot see this list.', 'FORBIDDEN');
        }
        $kinds = $area === 'exam' ? array_merge(self::LISTED_KINDS['exam'], ['debar_exam']) : self::LISTED_KINDS[$area];
        $out = [];
        foreach ($this->model->penalties($actor['branch_id'], ['status' => 'in_force', 'kinds' => $kinds]) as $p) {
            if ($p['to_date'] !== null && $p['to_date'] < ($this->today)()) {
                continue;
            }
            $out[] = ['penalty_id' => (int) $p['id'], 'student_id' => (int) $p['student_id'], 'student_name' => trim($p['firstname'] . ' ' . $p['lastname']),
                'enrolment_no' => $p['enrolment_no'], 'kind' => $p['kind'], 'kind_words' => self::PENALTY_WORDS[$p['kind']], 'from_date' => $p['from_date'], 'to_date' => $p['to_date'],
                'exam_session_id' => self::intOrNull($p['exam_session_id']), 'order_no' => $p['order_no'], 'order_date' => $p['order_date']];
        }

        return $out;
    }

    /** A student's own penalties ("My welfare"). */
    public function mine(array $actor): array
    {
        $this->assertWelReady($actor, true);
        if (!self::isStudent($actor)) {
            throw new UniversityException(403, 'Only a student login has penalties of its own.', 'FORBIDDEN');
        }

        return array_map(fn ($p) => $this->presentPenalty($p), $this->model->penalties($actor['branch_id'], ['student_id' => (int) $actor['id']]));
    }
}
