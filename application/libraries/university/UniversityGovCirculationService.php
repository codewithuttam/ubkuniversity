<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityGovSupport.php';

/**
 * M15 circulation resolutions and emergency action (M15-Q9). The secretary
 * circulates one pool item with a closing date; voting members (less those
 * with an interest) record agree / disagree / abstain, or the secretary
 * records a reply received by email. On close it passes by the body's rule
 * (majority of voting seats, two thirds, or all), comes into force at once
 * with a number from the circulation pattern, and is placed for noting at
 * the next meeting. The governance office records action taken under
 * emergency powers; a for-ratification item goes into the body's pool.
 */
class UniversityGovCirculationService
{
    use UniversityGovSupport;

    private $model;
    private $audit;
    private $today;
    private $now;
    private $workflow;
    private $pdf = null;
    private ?string $fileRoot = null;

    public function __construct($model, ?callable $audit = null, ?UniversityWorkflowService $workflow = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityGovernance';
    }

    // ---------------------------------------------------------------- circulations

    /** Filters: body_id, status. The office sees all; members see their bodies'. */
    public function circulations(array $actor, array $f): array
    {
        $this->assertGovReady($actor);
        $clean = [];
        if (self::id($f['body_id'] ?? null) !== null) {
            $clean['body_id'] = self::id($f['body_id']);
        }
        if (isset($f['status']) && in_array($f['status'], ['open', 'passed', 'failed', 'withdrawn'], true)) {
            $clean['status'] = $f['status'];
        }
        $bodies = $this->confidentialBodies($actor);
        if ($bodies !== null) {
            $clean['body_ids'] = $bodies;
        }

        return array_map([$this, 'presentCirculation'], $this->model->circulations($actor['branch_id'], $clean));
    }

    private function presentCirculation(array $c): array
    {
        return ['id' => (int) $c['id'], 'body_id' => (int) $c['body_id'], 'body_code' => $c['body_code'], 'item_id' => (int) $c['item_id'], 'item_title' => $c['item_title'],
            'closes_on' => $c['closes_on'], 'pass_rule' => $c['pass_rule'], 'status' => $c['status'], 'voting_seats' => self::intOrNull($c['voting_seats']),
            'votes' => $c['votes_agree'] === null ? null : ['agree' => (int) $c['votes_agree'], 'disagree' => (int) $c['votes_disagree'], 'abstain' => (int) $c['votes_abstain']],
            'resolution_id' => self::intOrNull($c['resolution_id']), 'resolution_no' => $c['resolution_no'], 'noting_item_id' => self::intOrNull($c['noting_item_id']),
            'circulated_at' => $c['circulated_at'], 'closed_at' => $c['closed_at'], 'close_note' => $c['close_note']];
    }

    public function circulation(array $actor, int $id): array
    {
        $this->assertGovReady($actor);
        $c = $this->requireCirculation($actor, $id);
        $mine = $this->myVotingSeat($actor, (int) $c['body_id']);
        $votes = $this->model->votes($id);

        return $this->presentCirculation($c) + [
            'votes_cast' => array_map(static fn ($v) => ['member_id' => (int) $v['member_id'], 'person_name' => $v['person_name'], 'vote' => $v['vote'], 'remark' => $v['remark'],
                'on_behalf' => (int) $v['on_behalf'] === 1, 'recorded_at' => $v['recorded_at']], $votes),
            'item' => $this->presentItem($this->model->item($actor['branch_id'], (int) $c['item_id'])),
            'my_seat_id' => $mine === null ? null : (int) $mine['id'],
            'my_vote' => $mine === null ? null : (array_values(array_filter($votes, static fn ($v) => (int) $v['member_id'] === (int) $mine['id']))[0]['vote'] ?? null),
            'can_manage' => $this->isSecretaryOf($actor, (int) $c['body_id'])];
    }

    private function requireCirculation(array $actor, int $id, bool $lock = false): array
    {
        $c = $id > 0 ? $this->model->circulation($actor['branch_id'], $id, $lock) : null;
        if ($c === null || (!$this->isGovOffice($actor) && !$this->isMemberOf($actor, (int) $c['body_id']))) {
            throw UniversityException::notFound('Circulation not found.');
        }

        return $c;
    }

    /** {item_id, closes_on, pass_rule?} — secretary, for a pool item of a body that allows circulation. */
    public function start(array $actor, array $input): array
    {
        $this->assertGovReady($actor);
        $item = $this->requireItem($actor, $input['item_id'] ?? null);
        $b = $actor['branch_id'];
        $body = $this->model->body($b, (int) $item['body_id']);
        self::assertBodyActive($body);
        $this->assertSecretary($actor, $body);
        if ((int) $body['allows_circulation'] !== 1) {
            throw UniversityException::conflict($body['name'] . ' does not take decisions by circulation.', 'NO_CIRCULATION');
        }
        if (!in_array($item['status'], ['accepted', 'deferred'], true) || in_array($item['kind'], ['ratification', 'confirmation', 'action_taken'], true)) {
            throw UniversityException::conflict('Only an accepted item waiting in the pool (not a ratification, confirmation or action taken item) can be circulated.', 'INVALID_STATUS');
        }
        if ($this->circulationDecision($item) === null) {
            throw UniversityException::conflict('Set the body\'s power for this matter type first: a circulation needs to know whether it approves, recommends or notes.', 'NO_POWER');
        }
        $errors = [];
        $closes = $this->date($input['closes_on'] ?? null, 'closes_on', $errors, true, 'Closing date');
        if ($closes !== null && $closes < ($this->today)()) {
            $errors['closes_on'] = 'The closing date cannot be in the past.';
        }
        $rule = $this->choice($input['pass_rule'] ?? null, ['majority', 'two_thirds', 'all'], 'pass_rule', $errors, $body['circulation_rule'], 'Pass rule');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = (int) $this->model->transaction(function () use ($actor, $b, $body, $item, $closes, $rule) {
            $this->model->body($b, (int) $body['id'], true);
            if ($this->model->count(UniversityGovModel::CIRCULATIONS, ['item_id' => (int) $item['id'], 'status' => 'open']) > 0) {
                throw UniversityException::conflict('This item is already out for circulation.', 'IN_CIRCULATION');
            }

            return $this->model->insert(UniversityGovModel::CIRCULATIONS, ['fk_branchID' => $b, 'body_id' => (int) $body['id'], 'item_id' => (int) $item['id'], 'closes_on' => $closes,
                'pass_rule' => $rule, 'status' => 'open', 'circulated_by' => (int) $actor['id'], 'circulated_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['item_id' => (int) $item['id'], 'closes_on' => $closes], 'Governance circulation started');

        return $this->circulation($actor, $id);
    }

    /** What a passed circulation decides: approved, recommended (to the next body) or noted, from the item kind and the body's power. */
    private function circulationDecision(array $item): ?array
    {
        [$allowed, $power] = $this->allowedDecisions($item);
        if (in_array('approved', $allowed, true)) {
            return ['approved', null];
        }
        if ($power !== null && $power['power'] === 'recommend') {
            return ['recommended', (int) $power['next_body_id']];
        }
        if ($power !== null || $item['kind'] === 'information') {
            return ['noted', null];
        }

        return null;
    }

    /** {vote: agree|disagree|abstain, remark?, member_id? (secretary, for a member who replied by email)} — while open, until the closing date. */
    public function vote(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $c = $this->requireCirculation($actor, $id);
        $errors = [];
        $vote = $this->choice($input['vote'] ?? null, ['agree', 'disagree', 'abstain'], 'vote', $errors, null, 'Vote');
        $remark = $this->text($input['remark'] ?? null, 1000, 'remark', $errors, false, 'Remark');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $today = ($this->today)();
        $seatId = self::id($input['member_id'] ?? null);
        $onBehalf = 0;
        if ($seatId !== null) {
            $this->assertSecretary($actor, $this->model->body($actor['branch_id'], (int) $c['body_id']));
            $seat = null;
            foreach ($this->votingSeats((int) $c['body_id'], $today) as $s) {
                if ((int) $s['id'] === $seatId) {
                    $seat = $s;
                }
            }
            $onBehalf = 1;
        } else {
            $seat = $this->myVotingSeat($actor, (int) $c['body_id']);
        }
        if ($seat === null || (int) $seat['is_voting'] !== 1) {
            throw new UniversityException(403, 'Only voting members of the body vote on a circulation.', 'FORBIDDEN');
        }
        if ($this->model->row(UniversityGovModel::INTERESTS, ['item_id' => (int) $c['item_id'], 'member_id' => (int) $seat['id']]) !== null) {
            throw UniversityException::conflict('This member declared an interest in the item and takes no part.', 'HAS_INTEREST');
        }
        $this->model->transaction(function () use ($actor, $c, $seat, $vote, $remark, $onBehalf, $today) {
            $c = $this->model->circulation($actor['branch_id'], (int) $c['id'], true);
            if ($c['status'] !== 'open' || $today > $c['closes_on']) {
                throw UniversityException::conflict('Voting on this circulation has closed.', 'CIRCULATION_CLOSED');
            }
            $h = $this->holderOf($seat, $today);
            $row = ['staff_id' => $h['staff_id'], 'person_name' => mb_substr($h['name'] !== '' ? $h['name'] : self::seatLabel($seat), 0, 200), 'vote' => $vote, 'remark' => $remark,
                'on_behalf' => $onBehalf, 'recorded_by' => (int) $actor['id'], 'recorded_at' => ($this->now)()];
            if ($this->model->row(UniversityGovModel::VOTES, ['circulation_id' => (int) $c['id'], 'member_id' => (int) $seat['id']]) === null) {
                $this->model->insert(UniversityGovModel::VOTES, $row + ['circulation_id' => (int) $c['id'], 'member_id' => (int) $seat['id']]);
            } else {
                $this->model->update(UniversityGovModel::VOTES, ['circulation_id' => (int) $c['id'], 'member_id' => (int) $seat['id']], $row);
            }

            return true;
        });

        return $this->circulation($actor, $id);
    }

    /** Closes after the closing date, or earlier once every voting seat has voted — secretary. Passed: in force at once, numbered, placed for noting. */
    public function close(array $actor, int $id): array
    {
        $this->assertGovReady($actor);
        $c = $this->requireCirculation($actor, $id);
        $b = $actor['branch_id'];
        $this->assertSecretary($actor, $this->model->body($b, (int) $c['body_id']));
        $this->model->transaction(function () use ($actor, $b, $c) {
            $body = $this->model->body($b, (int) $c['body_id'], true);
            $c = $this->model->circulation($b, (int) $c['id'], true);
            if ($c['status'] !== 'open') {
                throw UniversityException::conflict('This circulation is ' . $c['status'] . '.', 'INVALID_STATUS');
            }
            $today = ($this->today)();
            $interested = array_map(static fn ($x) => (int) $x['member_id'], $this->model->interests([(int) $c['item_id']]));
            $seats = array_map(static fn ($s) => (int) $s['id'], $this->votingSeats((int) $body['id'], $today, $interested));
            $counts = ['agree' => 0, 'disagree' => 0, 'abstain' => 0];
            foreach ($this->model->votes((int) $c['id']) as $v) {
                if (in_array((int) $v['member_id'], $seats, true)) {
                    $counts[$v['vote']]++;
                }
            }
            if ($today <= $c['closes_on'] && array_sum($counts) < count($seats)) {
                throw UniversityException::conflict('Voting is open until ' . $c['closes_on'] . ' and not every member has voted.', 'STILL_OPEN');
            }
            $n = count($seats);
            $passed = $n > 0 && ($c['pass_rule'] === 'all' ? $counts['agree'] === $n : ($c['pass_rule'] === 'two_thirds' ? $counts['agree'] * 3 >= $n * 2 : $counts['agree'] * 2 > $n));
            $row = ['voting_seats' => $n, 'votes_agree' => $counts['agree'], 'votes_disagree' => $counts['disagree'], 'votes_abstain' => $counts['abstain'],
                'closed_by' => (int) $actor['id'], 'closed_at' => ($this->now)()];
            if (!$passed) {
                $this->model->update(UniversityGovModel::CIRCULATIONS, ['id' => (int) $c['id']], $row + ['status' => 'failed']);

                return true;
            }
            $item = $this->model->item($b, (int) $c['item_id'], true);
            [$decision, $to] = $this->circulationDecision($item);
            $rid = $this->model->insert(UniversityGovModel::RESOLUTIONS, ['fk_branchID' => $b, 'body_id' => (int) $body['id'], 'item_id' => (int) $item['id'], 'meeting_id' => null,
                'source' => 'circulation', 'decision' => $decision, 'recommend_to_body_id' => $to, 'resolution_text' => (string) ($item['proposal'] ?? $item['title']),
                'decided_how' => 'vote', 'votes_for' => $counts['agree'], 'votes_against' => $counts['disagree'], 'votes_abstain' => $counts['abstain'], 'status' => 'draft',
                'recorded_by' => (int) $actor['id'], 'recorded_at' => ($this->now)()]);
            $this->model->update(UniversityGovModel::CIRCULATIONS, ['id' => (int) $c['id']], $row + ['status' => 'passed', 'resolution_id' => $rid]);
            $this->bringIntoForce($actor, $this->model->row(UniversityGovModel::RESOLUTIONS, ['id' => $rid]), $body, null);
            $no = $this->model->row(UniversityGovModel::RESOLUTIONS, ['id' => $rid])['resolution_no'];
            $noting = $this->model->insert(UniversityGovModel::ITEMS, ['fk_branchID' => $b, 'body_id' => (int) $body['id'], 'kind' => 'information', 'matter_type_id' => $item['matter_type_id'],
                'title' => mb_substr('Resolution by circulation ' . $no . ': ' . $item['title'], 0, 300), 'background' => 'Passed by circulation: ' . $counts['agree'] . ' of ' . $n
                . ' voting members agreed (' . str_replace('_', ' ', $c['pass_rule']) . ').', 'proposal' => 'Resolution by circulation ' . $no . ' is noted.',
                'proposing_unit_id' => (int) $body['org_unit_id'], 'is_confidential' => (int) $item['is_confidential'], 'source' => 'circulation', 'status' => 'accepted',
                'proposed_by' => (int) $actor['id'], 'proposed_by_type' => self::actorKind($actor), 'accepted_by' => (int) $actor['id'], 'accepted_at' => ($this->now)(),
                'created_at' => ($this->now)()]);
            $this->model->update(UniversityGovModel::CIRCULATIONS, ['id' => (int) $c['id']], ['noting_item_id' => $noting]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], [], 'Governance circulation closed');

        return $this->circulation($actor, $id);
    }

    /** {reason} — secretary, while open. The item stays in the pool. */
    public function withdraw(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $c = $this->requireCirculation($actor, $id);
        $this->assertSecretary($actor, $this->model->body($actor['branch_id'], (int) $c['body_id']));
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $c, $reason) {
            $c = $this->model->circulation($actor['branch_id'], (int) $c['id'], true);
            if ($c['status'] !== 'open') {
                throw UniversityException::conflict('This circulation is ' . $c['status'] . '.', 'INVALID_STATUS');
            }
            $this->model->update(UniversityGovModel::CIRCULATIONS, ['id' => (int) $c['id']], ['status' => 'withdrawn', 'close_note' => $reason, 'closed_by' => (int) $actor['id'],
                'closed_at' => ($this->now)()]);

            return true;
        });

        return $this->circulation($actor, $id);
    }

    // ---------------------------------------------------------------- emergency action

    /** Filters: body_id, status. Office; members see their bodies'. */
    public function emergencies(array $actor, array $f): array
    {
        $this->assertGovReady($actor);
        $clean = [];
        if (self::id($f['body_id'] ?? null) !== null) {
            $clean['body_id'] = self::id($f['body_id']);
        }
        if (isset($f['status']) && in_array($f['status'], ['pending', 'ratified', 'not_ratified'], true)) {
            $clean['status'] = $f['status'];
        }
        $bodies = $this->confidentialBodies($actor);
        $rows = $this->model->emergencies($actor['branch_id'], $clean);
        if ($bodies !== null) {
            $rows = array_values(array_filter($rows, static fn ($e) => in_array((int) $e['body_id'], $bodies, true)));
        }

        return array_map([$this, 'presentEmergency'], $rows);
    }

    private function presentEmergency(array $e): array
    {
        return ['id' => (int) $e['id'], 'body_id' => (int) $e['body_id'], 'body_code' => $e['body_code'] ?? null, 'authority' => $e['authority'],
            'authority_staff_id' => self::intOrNull($e['authority_staff_id']), 'statute_ref' => $e['statute_ref'], 'order_no' => $e['order_no'], 'order_date' => $e['order_date'],
            'subject' => $e['subject'], 'action_text' => $e['action_text'], 'item_id' => (int) $e['item_id'], 'status' => $e['status'],
            'resolution_id' => self::intOrNull($e['resolution_id']), 'resolution_no' => $e['resolution_no'] ?? null, 'needs_undo' => $e['status'] === 'not_ratified' && $e['undone_at'] === null,
            'undo_note' => $e['undo_note'], 'undone_at' => $e['undone_at']];
    }

    /** {body_id, authority, authority_staff_id?, statute_ref, order_no, order_date, subject, action_text, matter_type_id?} — office. */
    public function recordEmergency(array $actor, array $input): array
    {
        $this->assertGovReady($actor);
        $this->assertGovOffice($actor);
        $body = $this->requireBody($actor, $input['body_id'] ?? null);
        self::assertBodyActive($body);
        $b = $actor['branch_id'];
        $errors = [];
        $row = ['authority' => $this->text($input['authority'] ?? null, 150, 'authority', $errors, true, 'Authority'),
            'statute_ref' => $this->text($input['statute_ref'] ?? null, 300, 'statute_ref', $errors, true, 'Statute reference of the emergency power'),
            'order_no' => $this->text($input['order_no'] ?? null, 100, 'order_no', $errors, true, 'Order number'),
            'order_date' => $this->date($input['order_date'] ?? null, 'order_date', $errors, true, 'Order date'),
            'subject' => $this->text($input['subject'] ?? null, 300, 'subject', $errors, true, 'Subject'),
            'action_text' => self::longText($input['action_text'] ?? null, 30000, 'action_text', $errors, true, 'Action taken')];
        $row['authority_staff_id'] = self::id($input['authority_staff_id'] ?? null);
        if ($row['authority_staff_id'] !== null && $this->model->staffRow($b, $row['authority_staff_id']) === null) {
            $errors['authority_staff_id'] = 'Choose a staff member.';
        }
        $mt = self::id($input['matter_type_id'] ?? null);
        if ($mt !== null && $this->model->row(UniversityGovModel::MATTER_TYPES, ['id' => $mt, 'fk_branchID' => $b]) === null) {
            $errors['matter_type_id'] = 'Choose a matter type.';
        }
        if ($row['order_date'] !== null && $row['order_date'] > ($this->today)()) {
            $errors['order_date'] = 'The order date cannot be in the future.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = (int) $this->model->transaction(function () use ($actor, $b, $body, $row, $mt) {
            $now = ($this->now)();
            $itemId = $this->model->insert(UniversityGovModel::ITEMS, ['fk_branchID' => $b, 'body_id' => (int) $body['id'], 'kind' => 'ratification', 'matter_type_id' => $mt,
                'title' => mb_substr('Ratification of action taken by the ' . $row['authority'] . ': ' . $row['subject'], 0, 300),
                'background' => 'Order ' . $row['order_no'] . ' dated ' . $row['order_date'] . ' under ' . $row['statute_ref'] . ".\n\n" . $row['action_text'],
                'proposal' => 'The action taken by the ' . $row['authority'] . ' under ' . $row['statute_ref'] . ' (order ' . $row['order_no'] . ' dated ' . $row['order_date'] . ') is ratified.',
                'proposing_unit_id' => (int) $body['org_unit_id'], 'is_confidential' => (int) $body['confidential_default'], 'source' => 'emergency', 'status' => 'accepted',
                'proposed_by' => (int) $actor['id'], 'proposed_by_type' => self::actorKind($actor), 'accepted_by' => (int) $actor['id'], 'accepted_at' => $now, 'created_at' => $now]);

            return $this->model->insert(UniversityGovModel::EMERGENCIES, $row + ['fk_branchID' => $b, 'body_id' => (int) $body['id'], 'item_id' => $itemId, 'status' => 'pending',
                'created_by' => (int) $actor['id'], 'created_at' => $now]);
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'Governance emergency action recorded for ' . $body['code']);

        return $this->presentEmergency($this->model->emergencies($b, ['body_id' => (int) $body['id']])[0]);
    }

    /** {undo_note} — office, after the body refused to ratify: what was done to undo the action. */
    public function recordUndo(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $this->assertGovOffice($actor);
        $e = $this->model->row(UniversityGovModel::EMERGENCIES, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($e === null) {
            throw UniversityException::notFound('Emergency action not found.');
        }
        if ($e['status'] !== 'not_ratified' || $e['undone_at'] !== null) {
            throw UniversityException::conflict('Only an action the body did not ratify, not yet undone, needs this.', 'INVALID_STATUS');
        }
        $errors = [];
        $note = $this->text($input['undo_note'] ?? null, 1000, 'undo_note', $errors, true, 'What was done');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->update(UniversityGovModel::EMERGENCIES, ['id' => $id], ['undo_note' => $note, 'undone_at' => ($this->now)()]);
        foreach ($this->model->emergencies($actor['branch_id'], ['body_id' => (int) $e['body_id']]) as $row) {
            if ((int) $row['id'] === $id) {
                return $this->presentEmergency($row);
            }
        }

        return [];
    }
}
