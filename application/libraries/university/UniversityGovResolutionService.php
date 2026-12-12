<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityGovSupport.php';

/**
 * M15 resolutions and minutes (M15-Q4, Q7, Q8, Q11): the secretary records
 * one decision per item (allowed decisions follow the body's power), with
 * votes, dissent and members left out for an interest; amendment or
 * rescission of a resolution in force by a later one of the same or a higher
 * body. The chair approves the minutes: resolutions come into force with
 * their numbers and follow-ups (next body's item, M4 task, ratification,
 * confirmation, action taken report). Then circulation for comments,
 * confirmation at the next meeting (locked), the signed copy, the minutes and
 * certified extract PDFs, and the resolution register.
 */
class UniversityGovResolutionService
{
    use UniversityGovSupport;

    private $model;
    private $audit;
    private $today;
    private $now;
    private $workflow;
    private $pdf;
    private ?string $fileRoot;

    public function __construct($model, ?callable $audit = null, ?UniversityWorkflowService $workflow = null, ?callable $today = null, ?callable $now = null, $pdf = null,
        ?string $fileRoot = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->pdf = $pdf;
        $this->fileRoot = $fileRoot;
        $this->auditModule = 'UniversityGovernance';
    }

    // ---------------------------------------------------------------- recording decisions

    /**
     * {decision, resolution_text?, recommend_to_body_id?, decided_how?, votes?: {for, against, abstain}, amends_resolution_id?, amend_kind?: amend|rescind,
     *  dissents?: [{member_id, note}]} — secretary, for an item on a held meeting until the minutes are approved. Saves (or replaces) the draft resolution.
     */
    public function record(array $actor, int $itemId, array $input): array
    {
        $this->assertGovReady($actor);
        $item = $this->requireItem($actor, $itemId);
        $b = $actor['branch_id'];
        $body = $this->model->body($b, (int) $item['body_id']);
        $this->assertSecretary($actor, $body);
        if ($item['meeting_id'] === null || $item['status'] !== 'placed') {
            throw UniversityException::conflict('Decisions are recorded for items on a held meeting.', 'NOT_ON_MEETING');
        }
        $m = $this->model->meeting($b, (int) $item['meeting_id']);
        if ($m['status'] !== 'held' || !in_array($m['minutes_status'], ['none', 'draft'], true)) {
            throw UniversityException::conflict('The meeting must be held and its minutes not yet approved.', 'INVALID_STATUS');
        }
        [$allowed, $power] = $this->allowedDecisions($item);
        $errors = [];
        $decision = $this->choice($input['decision'] ?? null, $allowed, 'decision', $errors, null, 'Decision');
        $row = ['decision' => $decision, 'recommend_to_body_id' => null, 'votes_for' => null, 'votes_against' => null, 'votes_abstain' => null,
            'amends_resolution_id' => null, 'amend_kind' => null];
        $row['resolution_text'] = self::longText($input['resolution_text'] ?? $item['proposal'], 30000, 'resolution_text', $errors, $decision !== 'deferred', 'Resolution text')
            ?? 'Deferred.';
        if ($decision === 'recommended') {
            $to = self::id($input['recommend_to_body_id'] ?? null) ?? ($power === null ? null : self::intOrNull($power['next_body_id']));
            $toBody = $to === null ? null : $this->model->body($b, $to);
            if ($toBody === null || $toBody['status'] !== 'active' || $to === (int) $body['id']) {
                $errors['recommend_to_body_id'] = 'Choose the active body the recommendation goes to.';
            } elseif ($power !== null && $to !== (int) $power['next_body_id'] && !in_array($to, $this->model->bodiesAbove($b, (int) $power['next_body_id']), true)) {
                $errors['recommend_to_body_id'] = 'This body recommends ' . ($item['matter_name'] ?? 'this matter') . ' to the '
                    . ($this->model->body($b, (int) $power['next_body_id'])['name'] ?? 'next body') . ' (or a body above it).';
            }
            $row['recommend_to_body_id'] = $to;
        }
        $row['decided_how'] = $this->choice($input['decided_how'] ?? null, ['unanimous', 'consensus', 'vote'], 'decided_how', $errors, 'consensus', 'How decided');
        $interested = array_map(static fn ($x) => (int) $x['member_id'], $this->model->interests([$itemId]));
        $attendance = $this->model->attendance((int) $m['id']);
        $present = [];
        foreach ($attendance as $a) {
            if (in_array($a['status'], ['present', 'present_online'], true)) {
                $present[(int) $a['member_id']] = $a;
            }
        }
        if ($row['decided_how'] === 'vote') {
            $v = is_array($input['votes'] ?? null) ? $input['votes'] : [];
            foreach (['for', 'against', 'abstain'] as $k) {
                $row['votes_' . $k] = $this->intIn($v[$k] ?? null, 0, 999, 'votes.' . $k, $errors, 'Votes ' . $k);
            }
            $eligible = count(array_filter($present, static fn ($a, $sid) => (int) $a['is_voting'] === 1 && !in_array($sid, $interested, true), ARRAY_FILTER_USE_BOTH));
            if (!isset($errors['votes.for']) && (int) $row['votes_for'] + (int) $row['votes_against'] + (int) $row['votes_abstain'] > $eligible) {
                $errors['votes'] = 'More votes than voting members present without an interest (' . $eligible . ').';
            }
        }
        $amends = $input['amends_resolution_id'] ?? null;
        if ($amends !== null && $amends !== '') {
            $old = self::id($amends) === null ? null : $this->model->resolution($b, (int) self::id($amends));
            $kind = $this->choice($input['amend_kind'] ?? null, ['amend', 'rescind'], 'amend_kind', $errors, null, 'Amend or rescind');
            if ($old === null || $old['status'] !== 'in_force' || $old['resolution_no'] === null) {
                $errors['amends_resolution_id'] = 'Choose a numbered resolution in force.';
            } elseif ((int) $old['body_id'] !== (int) $body['id'] && !in_array((int) $body['id'], $this->model->bodiesAbove($b, (int) $old['body_id']), true)) {
                $errors['amends_resolution_id'] = 'Only the same body or a body above it can amend or rescind this resolution.';
            } elseif (in_array($decision, ['deferred', 'not_approved', 'not_ratified', 'referred_back'], true)) {
                $errors['amends_resolution_id'] = 'Only a resolution that is passed can amend or rescind another.';
            }
            $row['amends_resolution_id'] = $old === null ? null : (int) $old['id'];
            $row['amend_kind'] = $kind;
        }
        $dissents = [];
        foreach (is_array($input['dissents'] ?? null) ? array_values($input['dissents']) : [] as $i => $d) {
            $d = is_array($d) ? $d : [];
            $sid = self::id($d['member_id'] ?? null);
            $note = self::longText($d['note'] ?? null, 5000, 'dissents.' . $i . '.note', $errors, true, 'Dissent note');
            if ($sid === null || !isset($present[$sid])) {
                $errors['dissents.' . $i . '.member_id'] = 'A dissent is recorded for a member present at the meeting.';
            } elseif (in_array($sid, $interested, true)) {
                $errors['dissents.' . $i . '.member_id'] = 'This member declared an interest and took no part.';
            } else {
                $dissents[$sid] = ['member_id' => $sid, 'person_name' => $present[$sid]['person_name'], 'note' => $note];
            }
        }
        if ($decision === 'approved' && $item['kind'] === 'confirmation') {
            $earlier = $this->model->meeting($b, (int) $item['confirms_meeting_id']);
            if ($earlier === null || !in_array($earlier['minutes_status'], ['approved', 'circulated'], true)) {
                $errors['decision'] = 'The minutes to be confirmed have not been approved by their chair yet; defer this item.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $rid = (int) $this->model->transaction(function () use ($actor, $b, $item, $m, $body, $row, $dissents) {
            $this->model->body($b, (int) $body['id'], true);
            $existing = $this->model->row(UniversityGovModel::RESOLUTIONS, ['item_id' => (int) $item['id'], 'meeting_id' => (int) $m['id']], true);
            $data = $row + ['recorded_by' => (int) $actor['id'], 'recorded_at' => ($this->now)()];
            if ($existing === null) {
                $rid = $this->model->insert(UniversityGovModel::RESOLUTIONS, $data + ['fk_branchID' => $b, 'body_id' => (int) $body['id'], 'item_id' => (int) $item['id'],
                    'meeting_id' => (int) $m['id'], 'item_no' => (int) $item['item_no'], 'source' => 'meeting', 'status' => 'draft']);
            } else {
                $rid = (int) $existing['id'];
                $this->model->update(UniversityGovModel::RESOLUTIONS, ['id' => $rid], $data);
                $this->model->delete(UniversityGovModel::DISSENTS, ['resolution_id' => $rid]);
            }
            foreach ($dissents as $d) {
                $this->model->insert(UniversityGovModel::DISSENTS, $d + ['resolution_id' => $rid, 'recorded_by' => (int) $actor['id'], 'recorded_at' => ($this->now)()]);
            }
            if ($m['minutes_status'] === 'none') {
                $this->model->update(UniversityGovModel::MEETINGS, ['id' => (int) $m['id']], ['minutes_status' => 'draft']);
            }

            return $rid;
        });
        $this->log($actor, 'UPDATE', $rid, [], $row, 'Governance resolution recorded');

        return $this->resolution($actor, $rid);
    }

    /** {proceedings} — secretary, while the minutes are a draft. */
    public function saveProceedings(array $actor, int $meetingId, array $input): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $meetingId);
        $this->assertSecretary($actor, $this->model->body($actor['branch_id'], (int) $m['body_id']));
        if ($m['status'] !== 'held' || !in_array($m['minutes_status'], ['none', 'draft'], true)) {
            throw UniversityException::conflict('The minutes can be written for a held meeting until the chair approves them.', 'INVALID_STATUS');
        }
        $errors = [];
        $text = self::longText($input['proceedings'] ?? null, 30000, 'proceedings', $errors, false, 'Proceedings');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->update(UniversityGovModel::MEETINGS, ['id' => $meetingId], ['proceedings' => $text, 'minutes_status' => 'draft', 'updated_by' => (int) $actor['id']]);

        return $this->presentMeeting($this->model->meeting($actor['branch_id'], $meetingId));
    }

    // ---------------------------------------------------------------- minutes

    /**
     * The chair approves the minutes (M15-Q8): every item on the meeting must have a decision. Resolutions come into force in item order with
     * their numbers and follow-ups; one transaction, so an M4 chain that cannot move stops the whole approval.
     */
    public function approveMinutes(array $actor, int $meetingId): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $meetingId);
        $b = $actor['branch_id'];
        $body = $this->model->body($b, (int) $m['body_id']);
        if (!$this->isChairOf($actor, $body, $m['meeting_date'])) {
            throw new UniversityException(403, 'Only the chair of ' . $body['name'] . ' approves its minutes.', 'FORBIDDEN');
        }
        $this->model->transaction(function () use ($actor, $b, $m) {
            $body = $this->model->body($b, (int) $m['body_id'], true);
            $m = $this->model->meeting($b, (int) $m['id'], true);
            if ($m['status'] !== 'held' || $m['minutes_status'] !== 'draft') {
                throw UniversityException::conflict('Only draft minutes of a held meeting can be approved.', 'INVALID_STATUS');
            }
            $resolutions = [];
            foreach ($this->model->resolutions($b, ['meeting_id' => (int) $m['id']]) as $r) {
                $resolutions[(int) $r['item_id']] = $r;
            }
            $missing = [];
            foreach ($this->model->items($b, ['meeting_id' => (int) $m['id'], 'status' => 'placed']) as $item) {
                if (!isset($resolutions[(int) $item['id']])) {
                    $missing[] = self::itemNumber($item) ?? $item['title'];
                }
            }
            if ($missing !== []) {
                throw UniversityException::conflict('Record a decision (or deferral) for every item first: ' . implode(', ', $missing) . '.', 'DECISIONS_MISSING');
            }
            foreach ($this->model->items($b, ['meeting_id' => (int) $m['id'], 'status' => 'placed']) as $item) {
                $this->bringIntoForce($actor, $resolutions[(int) $item['id']], $body, $m);
            }
            $this->model->update(UniversityGovModel::MEETINGS, ['id' => (int) $m['id']], ['minutes_status' => 'approved', 'minutes_approved_by' => (int) $actor['id'],
                'minutes_approved_at' => ($this->now)(), 'updated_by' => (int) $actor['id']]);

            return true;
        });
        $this->log($actor, 'UPDATE', $meetingId, [], [], 'Governance minutes approved');

        return $this->presentMeeting($this->model->meeting($b, $meetingId));
    }

    /** Sends approved minutes to members for comments for the body's comment days — secretary. */
    public function circulateMinutes(array $actor, int $meetingId): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $meetingId);
        $body = $this->model->body($actor['branch_id'], (int) $m['body_id']);
        $this->assertSecretary($actor, $body);
        if ($m['minutes_status'] !== 'approved') {
            throw UniversityException::conflict('Only approved minutes (not yet circulated or confirmed) can be circulated.', 'INVALID_STATUS');
        }
        $this->model->update(UniversityGovModel::MEETINGS, ['id' => $meetingId], ['minutes_status' => 'circulated', 'circulated_at' => ($this->now)(),
            'comments_until' => self::addDays(($this->today)(), (int) $body['comment_days']), 'updated_by' => (int) $actor['id']]);

        return $this->presentMeeting($this->model->meeting($actor['branch_id'], $meetingId));
    }

    /** {comment, resolution_id?, member_id? (secretary, for a member who wrote in)} — a member comments on approved minutes until they are confirmed. */
    public function comment(array $actor, int $meetingId, array $input): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $meetingId);
        if (!in_array($m['minutes_status'], ['approved', 'circulated'], true)) {
            throw UniversityException::conflict('Comments are taken on approved minutes until they are confirmed.', 'INVALID_STATUS');
        }
        if ($m['minutes_status'] === 'circulated' && $m['comments_until'] !== null && ($this->today)() > $m['comments_until']) {
            throw UniversityException::conflict('The time for comments ended on ' . $m['comments_until'] . '.', 'COMMENTS_CLOSED');
        }
        $errors = [];
        $text = self::longText($input['comment'] ?? null, 5000, 'comment', $errors, true, 'Comment');
        $rid = self::id($input['resolution_id'] ?? null);
        if ($rid !== null) {
            $r = $this->model->resolution($actor['branch_id'], $rid);
            if ($r === null || (int) $r['meeting_id'] !== $meetingId) {
                $errors['resolution_id'] = 'Choose a resolution of this meeting.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $seatId = self::id($input['member_id'] ?? null);
        $onBehalf = 0;
        if ($seatId !== null) {
            $this->assertSecretary($actor, $this->model->body($actor['branch_id'], (int) $m['body_id']));
            $seat = $this->model->seat($seatId);
            if ($seat === null || (int) $seat['body_id'] !== (int) $m['body_id']) {
                throw UniversityException::validation(['member_id' => 'Choose a seat of this body.']);
            }
            $onBehalf = 1;
        } else {
            $seat = $this->mySeats($actor, (int) $m['body_id'])[0] ?? $this->mySeats($actor, (int) $m['body_id'], $m['meeting_date'])[0] ?? null;
            if ($seat === null) {
                throw new UniversityException(403, 'Only members of the body comment on its minutes.', 'FORBIDDEN');
            }
        }
        $this->model->insert(UniversityGovModel::COMMENTS, ['meeting_id' => $meetingId, 'member_id' => (int) $seat['id'], 'resolution_id' => $rid, 'comment' => $text,
            'on_behalf' => $onBehalf, 'created_by' => (int) $actor['id'], 'created_at' => ($this->now)()]);

        return ['comments' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'member_id' => (int) $c['member_id'], 'resolution_id' => self::intOrNull($c['resolution_id']),
            'comment' => $c['comment'], 'on_behalf' => (int) $c['on_behalf'] === 1, 'created_at' => $c['created_at']], $this->model->comments($meetingId))];
    }

    /** Multipart: file — secretary, once the minutes are approved. */
    public function uploadSigned(array $actor, int $meetingId, ?array $file): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $meetingId);
        $this->assertSecretary($actor, $this->model->body($actor['branch_id'], (int) $m['body_id']));
        if (!in_array($m['minutes_status'], ['approved', 'circulated', 'confirmed'], true)) {
            throw UniversityException::conflict('Upload the signed copy after the chair approves the minutes.', 'INVALID_STATUS');
        }
        $u = $this->readUpload($file);
        $path = $this->storeFile($actor['branch_id'], 'minutes', $u['content'], $u['ext']);
        $this->model->update(UniversityGovModel::MEETINGS, ['id' => $meetingId], ['signed_file_name' => $u['name'], 'signed_file_path' => $path,
            'signed_sha256' => hash('sha256', $u['content']), 'updated_by' => (int) $actor['id']]);

        return $this->presentMeeting($this->model->meeting($actor['branch_id'], $meetingId));
    }

    /** @return array{content: string, name: string} — members and the office. */
    public function signedFile(array $actor, int $meetingId): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $meetingId);
        if (!$this->canSeeMeetingPapers($actor, $m) || $m['signed_file_path'] === null) {
            throw UniversityException::notFound('Signed minutes not found.');
        }

        return ['content' => $this->readStored($m['signed_file_path'], $m['signed_sha256']), 'name' => $m['signed_file_name']];
    }

    // ---------------------------------------------------------------- reads

    /**
     * Resolution register (M15-Q12). Filters: body_id, matter_type_id, decision, from, to, q, status (in_force | rescinded | draft (secretaries / office)).
     * Confidential items only for members of the body and the office.
     */
    public function resolutions(array $actor, array $f): array
    {
        $this->assertGovReady($actor);
        $clean = ['confidential_bodies' => $this->confidentialBodies($actor), 'numbered' => true, 'status' => ['in_force', 'rescinded']];
        foreach (['body_id', 'matter_type_id'] as $k) {
            if (self::id($f[$k] ?? null) !== null) {
                $clean[$k] = self::id($f[$k]);
            }
        }
        if (isset($f['decision']) && in_array($f['decision'], self::DECISIONS, true)) {
            $clean['decision'] = $f['decision'];
        }
        if (isset($f['status']) && in_array($f['status'], ['in_force', 'rescinded'], true)) {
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
        if (isset($f['q']) && is_string($f['q'])) {
            $clean['q'] = mb_substr(trim($f['q']), 0, 100);
        }

        return array_map([$this, 'presentResolution'], $this->model->resolutions($actor['branch_id'], $clean));
    }

    public function resolution(array $actor, int $id): array
    {
        $this->assertGovReady($actor);
        $r = $this->requireResolution($actor, $id);
        $b = $actor['branch_id'];
        $from = $this->model->resolutionCreating((int) $r['item_id']);

        return $this->presentResolution($r) + [
            'dissents' => array_map(static fn ($d) => ['member_id' => (int) $d['member_id'], 'person_name' => $d['person_name'], 'note' => $d['note']], $this->model->dissents([$id])),
            'actions' => array_map(static fn ($a) => ['id' => (int) $a['id'], 'description' => $a['description'], 'status' => $a['status'], 'due_date' => $a['due_date']],
                $this->model->actions($b, ['resolution_id' => $id])),
            'recommended_by_resolution_id' => $from === null ? null : (int) $from['id'],
            'amends' => $r['amends_resolution_id'] === null ? null : $this->brief($b, (int) $r['amends_resolution_id']),
            'amended_by' => $r['amended_by_id'] === null ? null : $this->brief($b, (int) $r['amended_by_id']),
            'rescinded_by' => $r['rescinded_by_id'] === null ? null : $this->brief($b, (int) $r['rescinded_by_id'])];
    }

    private function brief(int $b, int $id): ?array
    {
        $r = $this->model->resolution($b, $id);

        return $r === null ? null : ['id' => (int) $r['id'], 'resolution_no' => $r['resolution_no'], 'body_code' => $r['body_code'], 'decision' => $r['decision'], 'in_force_at' => $r['in_force_at']];
    }

    /** A draft is seen by members and the office; in force and not confidential by everyone. */
    private function requireResolution(array $actor, int $id): array
    {
        $r = $id > 0 ? $this->model->resolution($actor['branch_id'], $id) : null;
        if ($r === null) {
            throw UniversityException::notFound('Resolution not found.');
        }
        $inner = $this->isGovOffice($actor) || $this->isMemberOf($actor, (int) $r['body_id'], $r['meeting_date']);
        if (!$inner) {
            $item = $this->model->item($actor['branch_id'], (int) $r['item_id']);
            if ($r['status'] === 'draft' || (int) $r['is_confidential'] === 1) {
                if ($item === null || !$this->isProposer($actor, $item) || $r['status'] === 'draft') {
                    throw UniversityException::notFound('Resolution not found.');
                }
            }
        }

        return $r;
    }

    // ---------------------------------------------------------------- PDFs

    /** Minutes (members and the office; drafts are marked DRAFT). */
    public function minutesPdf(array $actor, int $meetingId): array
    {
        $this->assertGovReady($actor);
        $m = $this->requireMeeting($actor, $meetingId);
        $b = $actor['branch_id'];
        if (!$this->canSeeMeetingPapers($actor, $m)) {
            throw UniversityException::notFound('Meeting not found.');
        }
        if ($m['status'] !== 'held') {
            throw UniversityException::conflict('Minutes are written for a held meeting.', 'INVALID_STATUS');
        }
        $body = $this->model->body($b, (int) $m['body_id']);
        $html = ($m['minutes_status'] === 'draft' ? '<p class="right"><b>DRAFT</b></p>' : '')
            . '<p>Minutes of the ' . self::h(self::meetingLabel($m)) . ' of the ' . self::h($body['name']) . ' held on ' . self::h(date('d F Y', (int) strtotime($m['meeting_date'])))
            . ($m['venue'] ? ' at ' . self::h($m['venue']) : '') . '.</p><h3>Present</h3><ol>';
        $absent = [];
        foreach ($this->model->attendance($meetingId) as $a) {
            if (in_array($a['status'], ['present', 'present_online'], true)) {
                $html .= '<li>' . self::h($a['person_name']) . ' (' . self::h(str_replace('_', ' ', $a['role'])) . ')' . ($a['status'] === 'present_online' ? ', online' : '') . '</li>';
            } else {
                $absent[] = self::h($a['person_name']) . ($a['status'] === 'leave_granted' ? ' (leave granted)' : '');
            }
        }
        $html .= '</ol>' . ($absent !== [] ? '<p><b>Absent:</b> ' . implode('; ', $absent) . '</p>' : '');
        if ($m['proceedings']) {
            $html .= '<p>' . self::nl($m['proceedings']) . '</p>';
        }
        $resolutions = [];
        foreach ($this->model->resolutions($b, ['meeting_id' => $meetingId]) as $r) {
            $resolutions[(int) $r['item_id']] = $r;
        }
        $dissents = [];
        foreach ($this->model->dissents(array_map(static fn ($r) => (int) $r['id'], $resolutions)) as $d) {
            $dissents[(int) $d['resolution_id']][] = $d;
        }
        foreach ($this->meetingAgenda($b, $m) as $item) {
            $r = $resolutions[(int) $item['id']] ?? null;
            $html .= '<h3>Item ' . self::h(self::itemNumber($item)) . ': ' . self::h($item['title']) . '</h3>';
            if ($r === null) {
                $html .= '<p class="muted">No decision recorded.</p>';
                continue;
            }
            $html .= '<p><b>' . self::h(self::DECISION_WORDS[$r['decision']]) . ($r['resolution_no'] ? ' — Resolution ' . self::h($r['resolution_no']) : '') . '</b>'
                . ($r['decision'] === 'recommended' ? ' to the ' . self::h($r['recommend_to_name']) : '') . '</p><p>' . self::nl($r['resolution_text']) . '</p>';
            if ($r['decided_how'] === 'vote') {
                $html .= '<p class="muted">By vote: ' . (int) $r['votes_for'] . ' for, ' . (int) $r['votes_against'] . ' against, ' . (int) $r['votes_abstain'] . ' abstaining.</p>';
            } elseif ($r['decided_how'] === 'unanimous') {
                $html .= '<p class="muted">Resolved unanimously.</p>';
            }
            foreach ($dissents[(int) $r['id']] ?? [] as $d) {
                $html .= '<p class="muted">Dissent of ' . self::h($d['person_name']) . ': ' . self::nl($d['note']) . '</p>';
            }
        }
        $html .= '<p class="sign">Member Secretary<span style="float:right">Chair</span></p>';

        return $this->renderPdf($b, $body['code'] . '-' . $m['meeting_no'] . '-minutes', 'Minutes', $html);
    }

    /** Certified extract of one resolution in force: number, date, text, the secretary's name. */
    public function extractPdf(array $actor, int $id): array
    {
        $this->assertGovReady($actor);
        $r = $this->requireResolution($actor, $id);
        if ($r['status'] === 'draft' || $r['resolution_no'] === null) {
            throw UniversityException::conflict('Extracts are issued for numbered resolutions in force.', 'NOT_IN_FORCE');
        }
        $b = $actor['branch_id'];
        $body = $this->model->body($b, (int) $r['body_id']);
        $secretary = '';
        foreach ($this->model->seats((int) $body['id'], ($this->today)()) as $s) {
            if (in_array($s['role'], self::SECRETARY_ROLES, true)) {
                $secretary = $this->holderOf($s, ($this->today)())['name'];
                break;
            }
        }
        $where = $r['meeting_id'] === null ? 'by circulation, in force from ' . substr((string) $r['in_force_at'], 0, 10)
            : 'at its ' . self::h($r['meeting_no'] . self::ordinal((int) $r['meeting_no'])) . ' meeting held on ' . self::h($r['meeting_date']) . ' (item ' . self::h($r['meeting_no'] . '.' . $r['item_no']) . ')';
        $html = '<p>Extract of the resolution passed by the ' . self::h($body['name']) . ' ' . $where . '.</p>'
            . '<table><tr><th style="width:25%">Resolution no.</th><td>' . self::h($r['resolution_no']) . '</td></tr><tr><th>Subject</th><td>' . self::h($r['item_title']) . '</td></tr>'
            . '<tr><th>Decision</th><td>' . self::h(self::DECISION_WORDS[$r['decision']]) . ($r['decision'] === 'recommended' ? ' to the ' . self::h($r['recommend_to_name']) : '') . '</td></tr>'
            . '<tr><th>Resolution</th><td>' . self::nl($r['resolution_text']) . '</td></tr></table>'
            . ($r['status'] === 'rescinded' ? '<p><b>This resolution has since been rescinded.</b></p>' : ($r['amended_by_id'] !== null ? '<p><b>This resolution has since been amended.</b></p>' : ''))
            . '<p class="sign right">Certified true extract<br><br>' . self::h($secretary) . '<br>Member Secretary, ' . self::h($body['name']) . '<br>Date: ' . self::h(($this->today)()) . '</p>';

        return $this->renderPdf($b, 'extract-' . $r['resolution_no'], 'Extract of resolution', $html);
    }
}
