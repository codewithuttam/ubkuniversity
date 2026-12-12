<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityGovSupport.php';

/**
 * M15 meetings (M15-Q5, Q6): meetings numbered per body with the automatic
 * confirmation and action-taken items, agenda placement and order, notice
 * (short notice only for special or emergency meetings, with a reason),
 * attendance with ex officio seats resolved on the meeting date, quorum,
 * adjourned sittings under the same number, cancellation, and the notice and
 * attendance-sheet PDFs. The member secretary or convener (or the office)
 * writes; members read the agenda; everyone sees the meeting register.
 */
class UniversityGovMeetingService
{
    use UniversityGovSupport;

    private $model;
    private $audit;
    private $today;
    private $now;
    private $pdf;
    private ?string $fileRoot = null;
    private $workflow = null;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null, $pdf = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->pdf = $pdf;
        $this->auditModule = 'UniversityGovernance';
    }

    // ---------------------------------------------------------------- reads

    /** Filters: body_id, status, from, to. The register is open to every staff member. */
    public function meetings(array $actor, array $f): array
    {
        $this->assertGovReady($actor);
        $clean = [];
        if (self::id($f['body_id'] ?? null) !== null) {
            $clean['body_id'] = self::id($f['body_id']);
        }
        if (isset($f['status']) && in_array($f['status'], ['scheduled', 'noticed', 'held', 'adjourned', 'cancelled'], true)) {
            $clean['status'] = $f['status'];
        }
        $errors = [];
        foreach (['from', 'to'] as $k) {
            $d = $this->date($f[$k] ?? null, $k, $errors, false, ucfirst($k));
            if ($d !== null) {
                $clean[$k] = $d;
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return array_map([$this, 'presentMeeting'], $this->model->meetings($actor['branch_id'], $clean));
    }

    public function meeting(array $actor, int $id): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $id);
        $body = $this->model->body($actor['branch_id'], (int) $m['body_id']);
        $papers = $this->canSeeMeetingPapers($actor, $m);
        $out = $this->presentMeeting($m) + ['can_manage' => $this->isSecretaryOf($actor, (int) $m['body_id']), 'is_chair' => $this->isChairOf($actor, $body, $m['meeting_date']),
            'is_member' => $papers];
        $items = $this->meetingAgenda($actor['branch_id'], $m);
        $resolutions = [];
        foreach ($this->model->resolutions($actor['branch_id'], ['meeting_id' => $id]) as $r) {
            $resolutions[(int) $r['item_id']] = $r;
        }
        if (!$papers) {
            // Non-members see the decisions in force that are not confidential (M15-Q1).
            $out['items'] = [];
            foreach ($items as $i) {
                $r = $resolutions[(int) $i['id']] ?? null;
                if ($r !== null && $r['status'] !== 'draft' && (int) $i['is_confidential'] === 0) {
                    $out['items'][] = $this->presentItem($i, false) + ['resolution' => $this->presentResolution($r)];
                }
            }

            return $out;
        }
        $ids = array_map(static fn ($i) => (int) $i['id'], $items);
        $paperRows = [];
        foreach ($this->model->papers($ids) as $p) {
            $paperRows[(int) $p['item_id']][] = ['id' => (int) $p['id'], 'title' => $p['title'], 'file_name' => $p['file_name'], 'size_bytes' => (int) $p['size_bytes']];
        }
        $interestRows = [];
        foreach ($this->model->interests($ids) as $x) {
            $interestRows[(int) $x['item_id']][] = ['member_id' => (int) $x['member_id'], 'nature' => $x['nature']];
        }
        $out['items'] = array_map(fn ($i) => $this->presentItem($i) + ['papers' => $paperRows[(int) $i['id']] ?? [], 'interests' => $interestRows[(int) $i['id']] ?? [],
            'resolution' => isset($resolutions[(int) $i['id']]) ? $this->presentResolution($resolutions[(int) $i['id']]) : null], $items);
        $out['seats'] = array_map(fn ($s) => $this->presentSeat($s, $m['meeting_date']), $this->model->seats((int) $m['body_id'], $m['meeting_date']));
        $out['attendance'] = array_map(static fn ($a) => ['member_id' => (int) $a['member_id'], 'staff_id' => self::intOrNull($a['staff_id']), 'person_name' => $a['person_name'],
            'role' => $a['role'], 'is_voting' => (int) $a['is_voting'] === 1, 'status' => $a['status']], $this->model->attendance($id));
        $out['action_taken_report'] = array_map(static fn ($a) => ['id' => (int) $a['id'], 'resolution_no' => $a['resolution_no'], 'description' => $a['description'],
            'status' => $a['status'], 'due_date' => $a['due_date'], 'action_taken' => $a['action_taken'], 'drop_reason' => $a['drop_reason']],
            $this->model->atrActions($actor['branch_id'], (int) $m['body_id'], $id));
        $out['comments'] = array_map(static fn ($c) => ['id' => (int) $c['id'], 'member_id' => (int) $c['member_id'], 'resolution_id' => self::intOrNull($c['resolution_id']),
            'comment' => $c['comment'], 'on_behalf' => (int) $c['on_behalf'] === 1, 'created_at' => $c['created_at']], $this->model->comments($id));

        return $out;
    }

    // ---------------------------------------------------------------- schedule

    /** {body_id, kind?, meeting_date, start_time?, venue?, mode?, link?, meeting_no? (first meeting only)} — secretary. */
    public function createMeeting(array $actor, array $input): array
    {
        $this->assertGovReady($actor);
        $body = $this->requireBody($actor, $input['body_id'] ?? null);
        self::assertBodyActive($body);
        $this->assertSecretary($actor, $body);
        $errors = [];
        $row = $this->meetingFields($input, null, $errors);
        $firstNo = $input['meeting_no'] ?? null;
        if ($firstNo !== null && $firstNo !== '') {
            $firstNo = $this->intIn($firstNo, 1, 99999, 'meeting_no', $errors, 'Meeting number');
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = (int) $this->model->transaction(function () use ($actor, $body, $row, $firstNo) {
            $b = (int) $body['fk_branchID'];
            $body = $this->model->body($b, (int) $body['id'], true);
            $no = (int) $body['next_meeting_no'];
            if ($firstNo !== null && $firstNo !== '') {
                if ($this->model->meetingCount((int) $body['id']) > 0) {
                    throw UniversityException::validation(['meeting_no' => 'Meetings are numbered in turn; only the first meeting can take a number (to continue from paper records).']);
                }
                $no = (int) $firstNo;
            }
            $now = ($this->now)();
            $id = $this->model->insert(UniversityGovModel::MEETINGS, $row + ['fk_branchID' => $b, 'body_id' => (int) $body['id'], 'meeting_no' => $no, 'sitting_no' => 1,
                'status' => 'scheduled', 'created_by' => (int) $actor['id']]);
            $this->model->update(UniversityGovModel::BODIES, ['id' => (int) $body['id']], ['next_meeting_no' => $no + 1]);
            // M15-Q6: confirmation of the previous minutes and the action taken report come first.
            $previous = $this->model->lastHeldMeeting((int) $body['id'], $id);
            if ($previous !== null) {
                $base = ['fk_branchID' => $b, 'body_id' => (int) $body['id'], 'meeting_id' => $id, 'source' => 'system', 'status' => 'placed', 'is_confidential' => 0,
                    'proposing_unit_id' => (int) $body['org_unit_id'], 'proposed_by' => (int) $actor['id'], 'proposed_by_type' => self::actorKind($actor), 'created_at' => $now];
                if ($previous['minutes_status'] !== 'confirmed') {
                    $this->model->insert(UniversityGovModel::ITEMS, $base + ['kind' => 'confirmation', 'sort_order' => 1, 'confirms_meeting_id' => (int) $previous['id'],
                        'title' => 'Confirmation of the minutes of the ' . self::meetingLabel($previous) . ' held on ' . $previous['meeting_date'],
                        'proposal' => 'The minutes of the ' . self::meetingLabel($previous) . ' held on ' . $previous['meeting_date'] . ' are confirmed.']);
                }
                $this->model->insert(UniversityGovModel::ITEMS, $base + ['kind' => 'action_taken', 'sort_order' => 2,
                    'title' => 'Action taken report on the decisions of earlier meetings', 'proposal' => 'The action taken report is noted.']);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'Governance meeting of ' . $body['code']);

        return $this->meeting($actor, $id);
    }

    private function meetingFields(array $input, ?array $current, array &$errors): array
    {
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($current[$k] ?? null);
        $row = ['kind' => $this->choice($pick('kind'), ['ordinary', 'special', 'emergency'], 'kind', $errors, 'ordinary', 'Kind'),
            'meeting_date' => $this->date($pick('meeting_date'), 'meeting_date', $errors, true, 'Meeting date'),
            'venue' => $this->text($pick('venue'), 200, 'venue', $errors, false, 'Venue'),
            'mode' => $this->choice($pick('mode'), ['in_person', 'online', 'hybrid'], 'mode', $errors, 'in_person', 'Mode'),
            'link' => $this->text($pick('link'), 500, 'link', $errors, false, 'Meeting link')];
        $time = $pick('start_time');
        $row['start_time'] = null;
        if ($time !== null && $time !== '') {
            if (!is_string($time) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time)) {
                $errors['start_time'] = 'Start time: HH:MM.';
            } else {
                $row['start_time'] = strlen($time) === 5 ? $time . ':00' : $time;
            }
        }
        if ($row['mode'] !== 'in_person' && $row['link'] === null) {
            $errors['link'] = 'An online or hybrid meeting needs the meeting link.';
        }

        return $row;
    }

    /** Same fields as create — secretary, before the meeting is held. */
    public function updateMeeting(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $id);
        $body = $this->model->body($actor['branch_id'], (int) $m['body_id']);
        $this->assertSecretary($actor, $body);
        if (!in_array($m['status'], ['scheduled', 'noticed'], true)) {
            throw UniversityException::conflict('This meeting is ' . $m['status'] . '.', 'INVALID_STATUS');
        }
        $errors = [];
        $row = $this->meetingFields($input, $m, $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($m['status'] === 'noticed' && $row['meeting_date'] !== $m['meeting_date']) {
            $this->assertNoticePeriod($body, $row['kind'], (string) $m['notice_date'], $row['meeting_date'], $input['short_notice_reason'] ?? $m['short_notice_reason']);
            $row['short_notice_reason'] = is_scalar($input['short_notice_reason'] ?? null) ? mb_substr(trim((string) $input['short_notice_reason']), 0, 500) : $m['short_notice_reason'];
        }
        $this->model->update(UniversityGovModel::MEETINGS, ['id' => $id], $row + ['updated_by' => (int) $actor['id']]);
        $this->log($actor, 'UPDATE', $id, $m, $row, 'Governance meeting updated');

        return $this->meeting($actor, $id);
    }

    /** {item_ids} — secretary. Pool items (accepted or deferred) of the body; after the notice they are supplementary and numbered at the end. */
    public function placeItems(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $id);
        $body = $this->model->body($actor['branch_id'], (int) $m['body_id']);
        $this->assertSecretary($actor, $body);
        $ids = $this->idList($input['item_ids'] ?? null, 'item_ids', 100);
        $this->model->transaction(function () use ($actor, $m, $ids) {
            $b = (int) $m['fk_branchID'];
            $m = $this->model->meeting($b, (int) $m['id'], true);
            if (!in_array($m['status'], ['scheduled', 'noticed'], true)) {
                throw UniversityException::conflict('Items can only be placed before the meeting is held.', 'INVALID_STATUS');
            }
            $sort = $this->model->maxSortOrder((int) $m['id']);
            $no = $this->model->maxItemNo((int) $m['id']);
            foreach ($ids as $itemId) {
                $item = $this->model->item($b, $itemId, true);
                if ($item === null || (int) $item['body_id'] !== (int) $m['body_id'] || !in_array($item['status'], ['accepted', 'deferred'], true)) {
                    throw UniversityException::validation(['item_ids' => 'Item ' . $itemId . ' is not waiting in this body\'s pool (accept it first).']);
                }
                if ($this->model->count(UniversityGovModel::CIRCULATIONS, ['item_id' => $itemId, 'status' => 'open']) > 0) {
                    throw UniversityException::conflict('Item ' . $itemId . ' is out for a circulation vote.', 'IN_CIRCULATION');
                }
                $row = ['meeting_id' => (int) $m['id'], 'status' => 'placed', 'sort_order' => ++$sort, 'is_supplementary' => $m['status'] === 'noticed' ? 1 : 0];
                if ($m['status'] === 'noticed') {
                    $row['item_no'] = ++$no;
                }
                $this->model->update(UniversityGovModel::ITEMS, ['id' => $itemId], $row);
            }

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['item_ids' => $ids], 'Governance items placed on a meeting');

        return $this->meeting($actor, $id);
    }

    /** Takes an item off a meeting before it is held: back to the pool (automatic items are withdrawn) — secretary. */
    public function removeItem(array $actor, int $id, int $itemId): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $id);
        $this->assertSecretary($actor, $this->model->body($actor['branch_id'], (int) $m['body_id']));
        $this->model->transaction(function () use ($m, $itemId) {
            $b = (int) $m['fk_branchID'];
            $m = $this->model->meeting($b, (int) $m['id'], true);
            $item = $this->model->item($b, $itemId, true);
            if ($item === null || (int) $item['meeting_id'] !== (int) $m['id'] || $item['status'] !== 'placed') {
                throw UniversityException::notFound('The item is not on this meeting.');
            }
            if (!in_array($m['status'], ['scheduled', 'noticed'], true)) {
                throw UniversityException::conflict('The meeting has been held; record the item as deferred instead.', 'INVALID_STATUS');
            }
            $this->model->update(UniversityGovModel::ITEMS, ['id' => $itemId], ['meeting_id' => null, 'item_no' => null, 'sort_order' => 0, 'is_supplementary' => 0,
                'status' => $item['source'] === 'system' ? 'withdrawn' : 'accepted']);

            return true;
        });

        return $this->meeting($actor, $id);
    }

    /** {item_ids: in the new order} — secretary, before the notice. */
    public function orderItems(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $id);
        $this->assertSecretary($actor, $this->model->body($actor['branch_id'], (int) $m['body_id']));
        if ($m['status'] !== 'scheduled') {
            throw UniversityException::conflict('The order is fixed once the notice is issued.', 'INVALID_STATUS');
        }
        $ids = $this->idList($input['item_ids'] ?? null, 'item_ids', 200);
        $current = array_map(static fn ($i) => (int) $i['id'], $this->model->items($actor['branch_id'], ['meeting_id' => $id, 'status' => 'placed']));
        sort($current);
        $sorted = $ids;
        sort($sorted);
        if ($sorted !== $current) {
            throw UniversityException::validation(['item_ids' => 'Send every item on the meeting exactly once.']);
        }
        $this->model->transaction(function () use ($ids) {
            foreach ($ids as $i => $itemId) {
                $this->model->update(UniversityGovModel::ITEMS, ['id' => $itemId], ['sort_order' => $i + 1]);
            }

            return true;
        });

        return $this->meeting($actor, $id);
    }

    // ---------------------------------------------------------------- notice

    private function assertNoticePeriod(array $body, string $kind, string $noticeDate, string $meetingDate, $reason): void
    {
        $days = self::daysBetween($noticeDate, $meetingDate);
        if ($days >= (int) $body['notice_days']) {
            return;
        }
        if ($kind === 'ordinary') {
            throw UniversityException::conflict('The notice period of ' . $body['name'] . ' is ' . $body['notice_days'] . ' days (' . max(0, $days) . ' given). Hold it as a special or emergency meeting with a reason, or move the date.', 'SHORT_NOTICE');
        }
        if (!is_scalar($reason) || trim((string) $reason) === '') {
            throw UniversityException::validation(['short_notice_reason' => 'Give the reason for the short notice.']);
        }
    }

    /** {notice_date? (default today; earlier only to record a past meeting), short_notice_reason?} — secretary. Numbers the items and fixes the agenda sent. */
    public function issueNotice(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $id);
        $body = $this->model->body($actor['branch_id'], (int) $m['body_id']);
        self::assertBodyActive($body);
        $this->assertSecretary($actor, $body);
        $errors = [];
        $date = $this->date($input['notice_date'] ?? ($this->today)(), 'notice_date', $errors, true, 'Notice date');
        $reason = $this->text($input['short_notice_reason'] ?? null, 500, 'short_notice_reason', $errors, false, 'Reason for short notice');
        if ($date !== null && ($date > ($this->today)() || $date > $m['meeting_date'])) {
            $errors['notice_date'] = 'The notice date cannot be after today or after the meeting.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->assertNoticePeriod($body, $m['kind'], $date, $m['meeting_date'], $reason);
        $this->model->transaction(function () use ($actor, $m, $date, $reason) {
            $b = (int) $m['fk_branchID'];
            $m = $this->model->meeting($b, (int) $m['id'], true);
            if ($m['status'] !== 'scheduled') {
                throw UniversityException::conflict('The notice has already been issued.', 'INVALID_STATUS');
            }
            $items = $this->model->items($b, ['meeting_id' => (int) $m['id'], 'status' => 'placed']);
            if ($items === []) {
                throw UniversityException::conflict('Place at least one item on the agenda first.', 'EMPTY_AGENDA');
            }
            $agenda = [];
            foreach ($items as $n => $item) {
                $this->model->update(UniversityGovModel::ITEMS, ['id' => (int) $item['id']], ['item_no' => $n + 1, 'sort_order' => $n + 1]);
                $agenda[] = ['item_id' => (int) $item['id'], 'number' => $m['meeting_no'] . '.' . ($n + 1), 'title' => $item['title'], 'kind' => $item['kind']];
            }
            $this->model->update(UniversityGovModel::MEETINGS, ['id' => (int) $m['id']], ['status' => 'noticed', 'notice_date' => $date, 'notice_issued_by' => (int) $actor['id'],
                'short_notice_reason' => $reason, 'agenda_snapshot' => json_encode($agenda, JSON_UNESCAPED_UNICODE), 'updated_by' => (int) $actor['id']]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['notice_date' => $date], 'Governance meeting notice issued');

        return $this->meeting($actor, $id);
    }

    // ---------------------------------------------------------------- attendance and quorum

    /** {attendance: [{member_id, status: present|present_online|absent|leave_granted}]} — secretary, on or after the meeting date. Seats not sent are absent. */
    public function recordAttendance(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $id);
        $this->assertSecretary($actor, $this->model->body($actor['branch_id'], (int) $m['body_id']));
        $list = $input['attendance'] ?? null;
        if (!is_array($list) || !array_is_list($list) || count($list) > 500) {
            throw UniversityException::validation(['attendance' => 'Send a list of {member_id, status}.']);
        }
        $seats = [];
        foreach ($this->model->seats((int) $m['body_id'], $m['meeting_date']) as $s) {
            $seats[(int) $s['id']] = $s;
        }
        $errors = [];
        $status = [];
        foreach ($list as $i => $a) {
            $a = is_array($a) ? $a : [];
            $sid = self::id($a['member_id'] ?? null);
            if ($sid === null || !isset($seats[$sid])) {
                $errors['attendance.' . $i . '.member_id'] = 'Not a seat of the body on the meeting date.';
                continue;
            }
            $status[$sid] = $this->choice($a['status'] ?? null, ['present', 'present_online', 'absent', 'leave_granted'], 'attendance.' . $i . '.status', $errors, null, 'Status');
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $m, $seats, $status) {
            $b = (int) $m['fk_branchID'];
            $m = $this->model->meeting($b, (int) $m['id'], true);
            if (!in_array($m['status'], ['noticed', 'held'], true) || !in_array($m['minutes_status'], ['none', 'draft'], true)) {
                throw UniversityException::conflict('Attendance is recorded for a noticed meeting, until the minutes are approved.', 'INVALID_STATUS');
            }
            if ($m['meeting_date'] > ($this->today)()) {
                throw UniversityException::conflict('The meeting date has not come yet.', 'TOO_EARLY');
            }
            $this->model->delete(UniversityGovModel::ATTENDANCE, ['meeting_id' => (int) $m['id']]);
            foreach ($seats as $sid => $s) {
                $h = $this->holderOf($s, $m['meeting_date']);
                if ($h['vacant']) {
                    continue;
                }
                $this->model->insert(UniversityGovModel::ATTENDANCE, ['meeting_id' => (int) $m['id'], 'member_id' => $sid, 'staff_id' => $h['staff_id'],
                    'person_name' => mb_substr($h['name'] !== '' ? $h['name'] : self::seatLabel($s), 0, 200), 'is_voting' => (int) $s['is_voting'],
                    'status' => $status[$sid] ?? 'absent', 'recorded_by' => (int) $actor['id'], 'recorded_at' => ($this->now)()]);
            }
            if ($m['status'] === 'held') {
                $this->model->update(UniversityGovModel::MEETINGS, ['id' => (int) $m['id']], $this->quorumRow($m, $this->model->body($b, (int) $m['body_id'])));
            }

            return true;
        });

        return $this->meeting($actor, $id);
    }

    /** Quorum figures of a meeting from its attendance (M15-Q5). */
    private function quorumRow(array $m, array $body): array
    {
        $voting = count($this->votingSeats((int) $body['id'], $m['meeting_date']));
        $present = 0;
        foreach ($this->model->attendance((int) $m['id']) as $a) {
            if ((int) $a['is_voting'] === 1 && in_array($a['status'], ['present', 'present_online'], true)) {
                $present++;
            }
        }
        $required = (int) $m['sitting_no'] > 1 && (int) $body['adjourned_needs_quorum'] === 0 ? null
            : ($body['quorum_kind'] === 'number' ? (int) $body['quorum_number'] : max(1, (int) ceil(round($voting * (float) $body['quorum_fraction'], 6))));

        return ['voting_seats' => $voting, 'voting_present' => $present, 'quorum_required' => $required, 'quorum_met' => $required === null || $present >= $required ? 1 : 0];
    }

    /** Opens the meeting after attendance: held when the quorum is met, else adjourned for want of quorum — secretary. */
    public function open(array $actor, int $id): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $id);
        $this->assertSecretary($actor, $this->model->body($actor['branch_id'], (int) $m['body_id']));
        $this->model->transaction(function () use ($actor, $m) {
            $b = (int) $m['fk_branchID'];
            $body = $this->model->body($b, (int) $m['body_id'], true);
            $m = $this->model->meeting($b, (int) $m['id'], true);
            if ($m['status'] !== 'noticed') {
                throw UniversityException::conflict('Only a noticed meeting can be opened.', 'INVALID_STATUS');
            }
            if ($this->model->count(UniversityGovModel::ATTENDANCE, ['meeting_id' => (int) $m['id']]) === 0) {
                throw UniversityException::conflict('Record the attendance first.', 'NO_ATTENDANCE');
            }
            $q = $this->quorumRow($m, $body);
            $this->model->update(UniversityGovModel::MEETINGS, ['id' => (int) $m['id']], $q + ['status' => $q['quorum_met'] === 1 ? 'held' : 'adjourned',
                'held_at' => ($this->now)(), 'updated_by' => (int) $actor['id']]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], [], 'Governance meeting opened');

        return $this->meeting($actor, $id);
    }

    /** {meeting_date, start_time?, venue?, mode?, link?} — secretary. A new sitting under the same number for a meeting adjourned for want of quorum; its items move over. */
    public function adjournedSitting(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $id);
        $body = $this->model->body($actor['branch_id'], (int) $m['body_id']);
        self::assertBodyActive($body);
        $this->assertSecretary($actor, $body);
        $errors = [];
        $row = $this->meetingFields($input + ['kind' => $m['kind']], null, $errors);
        if ($row['meeting_date'] !== null && $row['meeting_date'] < $m['meeting_date']) {
            $errors['meeting_date'] = 'The adjourned sitting cannot be before the first sitting.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $newId = (int) $this->model->transaction(function () use ($actor, $m, $row) {
            $b = (int) $m['fk_branchID'];
            $this->model->body($b, (int) $m['body_id'], true);
            $m = $this->model->meeting($b, (int) $m['id'], true);
            if ($m['status'] !== 'adjourned') {
                throw UniversityException::conflict('Only a meeting adjourned for want of quorum gets an adjourned sitting.', 'INVALID_STATUS');
            }
            if ($this->model->count(UniversityGovModel::MEETINGS, ['adjourned_from_id' => (int) $m['id']]) > 0) {
                throw UniversityException::conflict('This sitting already has an adjourned sitting.', 'ALREADY_ADJOURNED');
            }
            $newId = $this->model->insert(UniversityGovModel::MEETINGS, $row + ['fk_branchID' => $b, 'body_id' => (int) $m['body_id'], 'meeting_no' => (int) $m['meeting_no'],
                'sitting_no' => (int) $m['sitting_no'] + 1, 'adjourned_from_id' => (int) $m['id'], 'status' => 'noticed', 'notice_date' => min(($this->today)(), $row['meeting_date']),
                'notice_issued_by' => (int) $actor['id'], 'agenda_snapshot' => $m['agenda_snapshot'], 'created_by' => (int) $actor['id']]);
            foreach ($this->model->items($b, ['meeting_id' => (int) $m['id'], 'status' => 'placed']) as $item) {
                $this->model->update(UniversityGovModel::ITEMS, ['id' => (int) $item['id']], ['meeting_id' => $newId]);
            }

            return $newId;
        });
        $this->log($actor, 'UPDATE', $id, [], ['adjourned_sitting_id' => $newId], 'Governance meeting adjourned sitting');

        return $this->meeting($actor, $newId);
    }

    /** {reason} — secretary, before the meeting is held. Items go back to the pool; automatic items are withdrawn. */
    public function cancel(array $actor, int $id, array $input): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $id);
        $this->assertSecretary($actor, $this->model->body($actor['branch_id'], (int) $m['body_id']));
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $m, $reason) {
            $b = (int) $m['fk_branchID'];
            $m = $this->model->meeting($b, (int) $m['id'], true);
            if (!in_array($m['status'], ['scheduled', 'noticed'], true)) {
                throw UniversityException::conflict('Only a meeting not yet held can be cancelled.', 'INVALID_STATUS');
            }
            foreach ($this->model->items($b, ['meeting_id' => (int) $m['id'], 'status' => 'placed']) as $item) {
                $this->model->update(UniversityGovModel::ITEMS, ['id' => (int) $item['id']], ['meeting_id' => null, 'item_no' => null, 'sort_order' => 0, 'is_supplementary' => 0,
                    'status' => $item['source'] === 'system' ? 'withdrawn' : 'accepted']);
            }
            $this->model->update(UniversityGovModel::MEETINGS, ['id' => (int) $m['id']], ['status' => 'cancelled', 'cancel_reason' => $reason, 'updated_by' => (int) $actor['id']]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['reason' => $reason], 'Governance meeting cancelled');

        return $this->meeting($actor, $id);
    }

    // ---------------------------------------------------------------- PDFs

    /** Notice with agenda (members and the office). */
    public function noticePdf(array $actor, int $id): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $id);
        if (!$this->canSeeMeetingPapers($actor, $m)) {
            throw UniversityException::notFound('Meeting not found.');
        }
        if ($m['status'] === 'scheduled') {
            throw UniversityException::conflict('The notice has not been issued yet.', 'NOT_NOTICED');
        }
        $body = $this->model->body($actor['branch_id'], (int) $m['body_id']);
        $html = '<p>Notice is hereby given that the ' . self::h(self::meetingLabel($m)) . ' of the ' . self::h($body['name']) . ' will be held on <b>'
            . self::h(date('d F Y', (int) strtotime($m['meeting_date']))) . '</b>' . ($m['start_time'] ? ' at ' . self::h(substr($m['start_time'], 0, 5)) : '')
            . ($m['venue'] ? ' in ' . self::h($m['venue']) : '') . ($m['mode'] !== 'in_person' ? ' (' . self::h(str_replace('_', ' ', $m['mode'])) . ': ' . self::h($m['link']) . ')' : '') . '.</p>';
        if ($m['short_notice_reason']) {
            $html .= '<p class="muted">Short notice: ' . self::h($m['short_notice_reason']) . '</p>';
        }
        $html .= '<h3>Agenda</h3><table><tr><th style="width:12%">Item</th><th>Subject</th></tr>';
        foreach ($this->model->items($actor['branch_id'], ['meeting_id' => $id]) as $item) {
            $html .= '<tr><td>' . self::h(self::itemNumber($item)) . '</td><td>' . self::h($item['title']) . ((int) $item['is_supplementary'] === 1 ? ' <i>(supplementary)</i>' : '')
                . ((int) $item['is_confidential'] === 1 ? ' <i>(confidential)</i>' : '') . '</td></tr>';
        }
        $html .= '</table><p class="sign right">Member Secretary<br>' . self::h($body['name']) . '<br>Date: ' . self::h($m['notice_date']) . '</p>';

        return $this->renderPdf($actor['branch_id'], $body['code'] . '-' . $m['meeting_no'] . '-notice', 'Notice of meeting', $html);
    }

    /** Attendance sheet for signatures (members and the office). */
    public function attendanceSheet(array $actor, int $id): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $id);
        if (!$this->canSeeMeetingPapers($actor, $m)) {
            throw UniversityException::notFound('Meeting not found.');
        }
        $body = $this->model->body($actor['branch_id'], (int) $m['body_id']);
        $html = '<p>' . self::h($body['name']) . ', ' . self::h(self::meetingLabel($m)) . ', ' . self::h($m['meeting_date']) . '</p><table><tr><th>#</th><th>Name</th><th>Seat</th><th>Role</th><th style="width:25%">Signature</th></tr>';
        $n = 0;
        foreach ($this->model->seats((int) $m['body_id'], $m['meeting_date']) as $s) {
            $h = $this->holderOf($s, $m['meeting_date']);
            $html .= '<tr><td>' . (++$n) . '</td><td>' . self::h($h['vacant'] ? '(vacant)' : $h['name']) . '</td><td>' . self::h(self::seatLabel($s)) . '</td><td>'
                . self::h(str_replace('_', ' ', $s['role'])) . '</td><td></td></tr>';
        }

        return $this->renderPdf($actor['branch_id'], $body['code'] . '-' . $m['meeting_no'] . '-attendance', 'Attendance sheet', $html . '</table>');
    }

    private static function idList($value, string $field, int $max): array
    {
        if (!is_array($value) || !array_is_list($value) || $value === [] || count($value) > $max) {
            throw UniversityException::validation([$field => 'Send a list of 1 to ' . $max . ' ids.']);
        }
        $ids = [];
        foreach ($value as $v) {
            $id = self::id(is_int($v) ? $v : (string) $v);
            if ($id === null) {
                throw UniversityException::validation([$field => 'Every entry must be an id.']);
            }
            $ids[] = $id;
        }

        return array_values(array_unique($ids));
    }
}
