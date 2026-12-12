<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityGovSupport.php';

/**
 * M15 reports and "My committees" (M15-Q12). Reports for the governance
 * office: bodies and current members, terms ending, meeting register,
 * attendance, open and overdue actions, statutory compliance, items waiting
 * in each pool, vacancies. The resolution trail of an item or a document is
 * open to everyone, without the steps they may not see. "My committees"
 * lists the staff member's seats (ex officio seats resolved today), upcoming
 * meetings, minutes open for comment, circulations to vote on, items they
 * proposed and their open actions.
 */
class UniversityGovReportService
{
    use UniversityGovSupport;

    public const REPORTS = ['bodies', 'terms-ending', 'meetings', 'attendance', 'actions', 'compliance', 'pool', 'vacancies'];

    private $model;
    private $audit;
    private $today;
    private $now;
    private $workflow = null;
    private $pdf = null;
    private ?string $fileRoot = null;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityGovernance';
    }

    /** Filters per report: body_id, from, to, year, days. Office only. */
    public function report(array $actor, string $name, array $f): array
    {
        $this->assertGovReady($actor);
        if (!in_array($name, self::REPORTS, true)) {
            throw UniversityException::notFound('Unknown report.');
        }
        $this->assertGovOffice($actor);
        $b = $actor['branch_id'];
        $today = ($this->today)();
        $errors = [];
        $from = $this->date($f['from'] ?? null, 'from', $errors, false, 'From');
        $to = $this->date($f['to'] ?? null, 'to', $errors, false, 'To');
        $bodyId = self::id($f['body_id'] ?? null);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        switch ($name) {
            case 'bodies':
                return array_map(fn ($body) => $this->presentBody($body) + ['seats' => array_map(fn ($s) => $this->presentSeat($s, $today), $this->model->seats((int) $body['id'], $today))],
                    $this->model->bodies($b, ['status' => 'active'] + ($bodyId === null ? [] : ['ids' => [$bodyId]])));
            case 'terms-ending':
                $days = $this->intIn($f['days'] ?? null, 1, 365, 'days', $errors, 'Days', 60);
                if ($errors !== []) {
                    throw UniversityException::validation($errors);
                }

                return array_map(fn ($s) => $this->presentSeat($s, $today) + ['body_code' => $s['body_code'], 'body_name' => $s['body_name']],
                    $this->model->seatsEnding($b, $today, self::addDays($today, $days)));
            case 'meetings':
                return array_map([$this, 'presentMeeting'], $this->model->meetings($b, array_filter(['body_id' => $bodyId, 'from' => $from, 'to' => $to], static fn ($v) => $v !== null), 2000));
            case 'attendance':
                return array_map(static fn ($r) => ['member_id' => (int) $r['member_id'], 'staff_id' => self::intOrNull($r['staff_id']), 'person_name' => $r['person_name'],
                    'body_code' => $r['body_code'], 'body_name' => $r['body_name'], 'meetings' => (int) $r['meetings'], 'present' => (int) $r['present'], 'absent' => (int) $r['absent'],
                    'leave_granted' => (int) $r['leave_granted']], $this->model->attendanceReport($b, array_filter(['body_id' => $bodyId, 'from' => $from, 'to' => $to], static fn ($v) => $v !== null)));
            case 'actions':
                $rows = $this->model->actions($b, array_filter(['body_id' => $bodyId, 'status' => 'open'], static fn ($v) => $v !== null));

                return array_map(fn ($a) => ['id' => (int) $a['id'], 'body_code' => $a['body_code'], 'resolution_no' => $a['resolution_no'], 'description' => $a['description'],
                    'owner' => $a['owner_kind'] === 'staff' ? ($this->model->staffNames([(int) $a['owner_staff_id']])[(int) $a['owner_staff_id']] ?? '')
                        : trim(($a['owner_position_name'] ?? $a['owner_position_code']) . ', ' . ($a['owner_unit_name'] ?? '')),
                    'due_date' => $a['due_date'], 'overdue' => $a['due_date'] !== null && $a['due_date'] < $today], $rows);
            case 'compliance':
                return $this->compliance($b, $f, $errors);
            case 'pool':
                return array_map(static fn ($r) => ['body_id' => (int) $r['body_id'], 'body_code' => $r['body_code'], 'body_name' => $r['body_name'], 'status' => $r['status'], 'count' => (int) $r['n']],
                    $this->model->poolCounts($b));
            default:
                return $this->vacancies($b, $today);
        }
    }

    /** Bodies that met fewer times than their minimum in the calendar year, minutes approved but not confirmed, ad hoc committees past their end date. */
    private function compliance(int $b, array $f, array &$errors): array
    {
        $year = $this->intIn($f['year'] ?? null, 2000, 2100, 'year', $errors, 'Year', (int) substr(($this->today)(), 0, 4));
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $counts = $this->model->heldMeetingCounts($b, $year . '-01-01', $year . '-12-31');
        $short = [];
        $overdue = [];
        foreach ($this->model->bodies($b, ['status' => 'active']) as $body) {
            $held = $counts[(int) $body['id']] ?? 0;
            if ($held < (int) $body['min_meetings_per_year']) {
                $short[] = ['body_id' => (int) $body['id'], 'code' => $body['code'], 'name' => $body['name'], 'required' => (int) $body['min_meetings_per_year'], 'held' => $held];
            }
            if ($body['kind'] === 'ad_hoc' && $body['ends_on'] !== null && $body['ends_on'] < ($this->today)()) {
                $overdue[] = ['body_id' => (int) $body['id'], 'code' => $body['code'], 'name' => $body['name'], 'ends_on' => $body['ends_on']];
            }
        }

        return ['year' => $year, 'too_few_meetings' => $short, 'minutes_not_confirmed' => array_map([$this, 'presentMeeting'], $this->model->unconfirmedMinutes($b)),
            'ad_hoc_past_end_date' => $overdue];
    }

    /** Active bodies without a chair or a member secretary / convener today, and ex officio seats nobody holds. */
    private function vacancies(int $b, string $today): array
    {
        $out = [];
        foreach ($this->model->bodies($b, ['status' => 'active']) as $body) {
            $roles = [];
            $vacant = [];
            foreach ($this->model->seats((int) $body['id'], $today) as $s) {
                $h = $this->holderOf($s, $today);
                if ($h['vacant']) {
                    $vacant[] = ['seat_id' => (int) $s['id'], 'label' => self::seatLabel($s), 'role' => $s['role']];
                    continue;
                }
                $roles[$s['role']] = true;
            }
            $missing = [];
            if (!isset($roles['chair'])) {
                $missing[] = 'chair';
            }
            if (!isset($roles['member_secretary']) && !isset($roles['convener'])) {
                $missing[] = 'member_secretary';
            }
            if ($missing !== [] || $vacant !== []) {
                $out[] = ['body_id' => (int) $body['id'], 'code' => $body['code'], 'name' => $body['name'], 'missing_roles' => $missing, 'vacant_ex_officio_seats' => $vacant];
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- trail

    /**
     * {item_id} or {document_type, document_id}: the chain from proposal to final decision across bodies (M15-Q4), oldest first. Steps the actor may
     * not see are shown only as "confidential".
     */
    public function trail(array $actor, array $f): array
    {
        $this->assertGovReady($actor);
        $b = $actor['branch_id'];
        $itemId = self::id($f['item_id'] ?? null);
        if ($itemId !== null) {
            $start = $this->model->item($b, $itemId);
            if ($start === null) {
                throw UniversityException::notFound('Agenda item not found.');
            }
            // Walk back to the first item of the chain, then forward.
            $first = $start;
            $guard = 0;
            while (($r = $this->model->resolutionCreating((int) $first['id'])) !== null && $guard++ < 50) {
                $first = $this->model->item($b, (int) $r['item_id']);
            }
            $chain = [];
            $current = $first;
            $guard = 0;
            while ($current !== null && $guard++ < 50) {
                $chain[] = $current;
                $next = null;
                foreach ($this->model->resolutions($b, ['item_id' => (int) $current['id']]) as $r) {
                    if ($r['next_item_id'] !== null) {
                        $next = $this->model->item($b, (int) $r['next_item_id']);
                    }
                }
                $current = $next;
            }
        } else {
            $type = is_string($f['document_type'] ?? null) ? trim($f['document_type']) : '';
            $docId = self::id($f['document_id'] ?? null);
            if ($type === '' || $docId === null) {
                throw UniversityException::validation(['item_id' => 'Give an item id, or a document type and id.']);
            }
            $chain = $this->model->itemsOfDocument($b, mb_substr($type, 0, 60), $docId);
        }

        return array_map(function (array $item) use ($actor, $b) {
            if (!$this->canSeeItem($actor, $item)) {
                return ['item_id' => (int) $item['id'], 'body_code' => $item['body_code'], 'confidential' => true];
            }

            return ['item_id' => (int) $item['id'], 'body_id' => (int) $item['body_id'], 'body_code' => $item['body_code'], 'body_name' => $item['body_name'], 'title' => $item['title'],
                'status' => $item['status'], 'source' => $item['source'], 'confidential' => false,
                'resolutions' => array_map(fn ($r) => ['id' => (int) $r['id'], 'resolution_no' => $r['resolution_no'], 'decision' => $r['decision'], 'status' => $r['status'],
                    'meeting_date' => $r['meeting_date'], 'in_force_at' => $r['in_force_at'], 'recommend_to' => $r['recommend_to_code'], 'next_item_id' => self::intOrNull($r['next_item_id']),
                    'workflow' => $r['workflow_outcome'] === null ? null : ['outcome' => $r['workflow_outcome'], 'note' => $r['workflow_note']]],
                    $this->model->resolutions($b, ['item_id' => (int) $item['id']]))];
        }, $chain);
    }

    // ---------------------------------------------------------------- my committees

    /** "My committees" for the signed-in staff member (M15-Q12). */
    public function mine(array $actor): array
    {
        $this->assertGovReady($actor);
        if (!empty($actor['is_admin'])) {
            throw new UniversityException(403, '"My committees" is for staff logins.', 'FORBIDDEN');
        }
        $b = $actor['branch_id'];
        $today = ($this->today)();
        $seats = $this->model->seatsOfStaff($b, (int) $actor['id'], $today);
        $bodyIds = array_values(array_unique(array_map(static fn ($s) => (int) $s['body_id'], $seats)));
        $meetings = $bodyIds === [] ? [] : $this->model->meetings($b, ['body_ids' => $bodyIds, 'status' => ['scheduled', 'noticed'], 'from' => $today]);
        $minutes = $bodyIds === [] ? [] : array_values(array_filter($this->model->meetings($b, ['body_ids' => $bodyIds, 'minutes_status' => ['approved', 'circulated']]),
            static fn ($m) => $m['comments_until'] === null || $m['comments_until'] >= $today));
        $circulations = [];
        foreach ($bodyIds === [] ? [] : $this->model->circulations($b, ['body_ids' => $bodyIds, 'status' => 'open']) as $c) {
            $seat = $this->myVotingSeat($actor, (int) $c['body_id']);
            $voted = $seat !== null && $this->model->row(UniversityGovModel::VOTES, ['circulation_id' => (int) $c['id'], 'member_id' => (int) $seat['id']]) !== null;
            $circulations[] = ['id' => (int) $c['id'], 'body_code' => $c['body_code'], 'item_title' => $c['item_title'], 'closes_on' => $c['closes_on'], 'voted' => $voted,
                'can_vote' => $seat !== null && (int) $seat['is_voting'] === 1];
        }
        $actions = $this->model->actions($b, ['status' => 'open', 'owner_staff_id' => (int) $actor['id'], 'owner_pairs' => $this->model->positionsOfStaff($b, (int) $actor['id'], $today)]);

        return [
            'seats' => array_map(fn ($s) => $this->presentSeat($s, $today) + ['body_code' => $s['body_code'], 'body_name' => $s['body_name']], $seats),
            'upcoming_meetings' => array_map([$this, 'presentMeeting'], array_reverse($meetings)),
            'minutes_for_comment' => array_map([$this, 'presentMeeting'], $minutes),
            'circulations' => $circulations,
            'my_items' => array_map(fn ($i) => $this->presentItem($i, false), $this->model->items($b, ['proposed_by' => (int) $actor['id'], 'proposed_by_type' => 'staff'], 100)),
            'my_actions' => array_map(static fn ($a) => ['id' => (int) $a['id'], 'body_code' => $a['body_code'], 'resolution_no' => $a['resolution_no'], 'description' => $a['description'],
                'due_date' => $a['due_date'], 'overdue' => $a['due_date'] !== null && $a['due_date'] < $today], $actions)];
    }
}
