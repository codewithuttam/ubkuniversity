<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultySupport.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * Shared pieces of the M15 services (design
 * docs/university/E7_M15_Committees_Governance_Design.html). Used together
 * with UniversityFacultySupport (input helpers, audit log). Expects
 * $this->model (UniversityGovModel), $this->audit, $this->today, $this->now;
 * services that bring resolutions into force also $this->workflow; file and
 * PDF services $this->fileRoot and $this->pdf.
 *
 * Who (M15-Q1): the governance office (administrator or M3 position
 * registrar) sets up bodies and sees everything. The member secretary or
 * convener of a body (a seat with that role, resolved today) runs its
 * meetings, agenda, minutes and actions; the chair (or, with no chair on the
 * date, the vice-chair) approves the minutes. Members read their bodies'
 * agenda, papers and minutes, comment, vote on circulations and declare
 * interests. Any staff member proposes items for units in their M3 scope.
 * Everyone sees bodies, members and non-confidential resolutions in force;
 * a confidential item is seen only by members, the office and its proposer.
 */
trait UniversityGovSupport
{
    use UniversityFacultySupport;

    public const BODY_KINDS = ['statutory', 'standing', 'ad_hoc', 'cell'];
    public const ROLES = ['chair', 'vice_chair', 'member_secretary', 'convener', 'member', 'special_invitee'];
    public const SEAT_KINDS = ['ex_officio', 'staff', 'student', 'external'];
    public const END_REASONS = ['term_over', 'resigned', 'removed', 'deceased', 'reconstituted', 'ceased_office'];
    public const ITEM_KINDS = ['approval', 'recommendation', 'information', 'ratification', 'confirmation', 'action_taken', 'other'];
    public const DECISIONS = ['approved', 'recommended', 'not_approved', 'deferred', 'noted', 'ratified', 'not_ratified', 'referred_back'];
    public const DEFAULT_MATTER_TYPES = ['syllabus' => 'Syllabus', 'regulation' => 'Regulation', 'scheme' => 'Scheme of examination', 'programme' => 'New programme',
        'appointment' => 'Appointment', 'budget' => 'Budget', 'accounts' => 'Annual accounts', 'rules' => 'Rules and ordinances', 'condemnation' => 'Condemnation',
        'fee' => 'Fee structure', 'mou' => 'MoU', 'other' => 'Other'];
    private const DECISION_WORDS = ['approved' => 'Approved', 'recommended' => 'Recommended', 'not_approved' => 'Not approved', 'deferred' => 'Deferred', 'noted' => 'Noted',
        'ratified' => 'Ratified', 'not_ratified' => 'Not ratified', 'referred_back' => 'Referred back'];
    private const SECRETARY_ROLES = ['member_secretary', 'convener'];

    private array $govOfficeCache = [];
    private array $seatCache = [];
    private array $holderCache = [];

    private function assertGovReady(array $actor): void
    {
        if (!$this->model->isGovAvailable()) {
            throw new UniversityException(503, 'Committees and governance are not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('Committees and governance are only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
        if (($actor['role'] ?? '') === 'student') {
            throw new UniversityException(403, 'A student login cannot use committees and governance.', 'FORBIDDEN');
        }
    }

    // ------------------------------------------------------------------ who

    private static function actorKind(array $actor): string
    {
        return !empty($actor['is_admin']) ? 'admin' : 'staff';
    }

    private function isGovOffice(array $actor): bool
    {
        if (!empty($actor['is_admin'])) {
            return true;
        }

        return $this->govOfficeCache[(int) $actor['id']] ??= $this->model->holdsPosition($actor['branch_id'], (int) $actor['id'], 'registrar', ($this->today)());
    }

    private function assertGovOffice(array $actor): void
    {
        if (!$this->isGovOffice($actor)) {
            throw new UniversityException(403, 'Only the governance office (administrator or Registrar) can do this.', 'FORBIDDEN');
        }
    }

    /** Seats the actor holds in the body on the date (none for the administrator login). */
    private function mySeats(array $actor, int $bodyId, ?string $date = null): array
    {
        if (!empty($actor['is_admin'])) {
            return [];
        }
        $date ??= ($this->today)();

        return $this->seatCache[$bodyId . ':' . $date . ':' . $actor['id']] ??= $this->model->seatsOfStaff($actor['branch_id'], (int) $actor['id'], $date, $bodyId);
    }

    private function hasRole(array $actor, int $bodyId, array $roles, ?string $date = null): bool
    {
        foreach ($this->mySeats($actor, $bodyId, $date) as $s) {
            if (in_array($s['role'], $roles, true)) {
                return true;
            }
        }

        return false;
    }

    private function isMemberOf(array $actor, int $bodyId, ?string $date = null): bool
    {
        return $this->mySeats($actor, $bodyId) !== [] || ($date !== null && $this->mySeats($actor, $bodyId, $date) !== []);
    }

    private function isSecretaryOf(array $actor, int $bodyId): bool
    {
        return $this->isGovOffice($actor) || $this->hasRole($actor, $bodyId, self::SECRETARY_ROLES);
    }

    private function assertSecretary(array $actor, array $body): void
    {
        if (!$this->isSecretaryOf($actor, (int) $body['id'])) {
            throw new UniversityException(403, 'Only the member secretary or convener of ' . $body['name'] . ' (or the governance office) can do this.', 'FORBIDDEN');
        }
    }

    /** Chair today or on the meeting date; the vice-chair when no chair holds the seat on that date. */
    private function isChairOf(array $actor, array $body, string $meetingDate): bool
    {
        $bodyId = (int) $body['id'];
        foreach ([($this->today)(), $meetingDate] as $date) {
            if ($this->hasRole($actor, $bodyId, ['chair'], $date)) {
                return true;
            }
            if ($this->hasRole($actor, $bodyId, ['vice_chair'], $date) && !$this->roleFilled($bodyId, 'chair', $date)) {
                return true;
            }
        }

        return false;
    }

    private function roleFilled(int $bodyId, string $role, string $date): bool
    {
        foreach ($this->model->seats($bodyId, $date) as $s) {
            if ($s['role'] === $role && !$this->holderOf($s, $date)['vacant']) {
                return true;
            }
        }

        return false;
    }

    /** Body ids whose confidential items the actor may see (member today); null = all (office). */
    private function confidentialBodies(array $actor): ?array
    {
        if ($this->isGovOffice($actor)) {
            return null;
        }

        return array_values(array_unique(array_map(static fn ($s) => (int) $s['body_id'], $this->model->seatsOfStaff($actor['branch_id'], (int) $actor['id'], ($this->today)()))));
    }

    private function isProposer(array $actor, array $item): bool
    {
        return (int) $item['proposed_by'] === (int) $actor['id'] && $item['proposed_by_type'] === self::actorKind($actor);
    }

    /** M15-Q1: office, members (today or on the meeting date) and the proposer see an item; anyone sees a non-confidential decided item. */
    private function canSeeItem(array $actor, array $item): bool
    {
        if ($this->isGovOffice($actor) || $this->isProposer($actor, $item) || $this->isMemberOf($actor, (int) $item['body_id'], $item['meeting_date'] ?? null)) {
            return true;
        }

        return (int) $item['is_confidential'] === 0 && $item['status'] === 'decided';
    }

    private function requireItem(array $actor, $id, bool $lock = false): array
    {
        $iid = self::id($id);
        $item = $iid === null ? null : $this->model->item($actor['branch_id'], $iid, $lock);
        if ($item === null || !$this->canSeeItem($actor, $item)) {
            throw UniversityException::notFound('Agenda item not found.');
        }

        return $item;
    }

    private function requireBody(array $actor, $id, bool $lock = false): array
    {
        $bid = self::id($id);
        $body = $bid === null ? null : $this->model->body($actor['branch_id'], $bid, $lock);
        if ($body === null) {
            throw UniversityException::notFound('Body not found.');
        }

        return $body;
    }

    private function requireMeeting(array $actor, $id, bool $lock = false): array
    {
        $mid = self::id($id);
        $m = $mid === null ? null : $this->model->meeting($actor['branch_id'], $mid, $lock);
        if ($m === null) {
            throw UniversityException::notFound('Meeting not found.');
        }

        return $m;
    }

    private function canSeeMeetingPapers(array $actor, array $meeting): bool
    {
        return $this->isGovOffice($actor) || $this->isMemberOf($actor, (int) $meeting['body_id'], $meeting['meeting_date']);
    }

    private static function assertBodyActive(array $body): void
    {
        if ($body['status'] !== 'active') {
            throw UniversityException::conflict($body['name'] . ' is dissolved.', 'BODY_DISSOLVED');
        }
    }

    // ------------------------------------------------------------------ seats and people

    /**
     * The person in a seat on the date (M15-Q3). Ex officio: whoever holds the position in the unit in M3 that day.
     * @return array{staff_id: ?int, student_id: ?int, name: string, vacant: bool}
     */
    private function holderOf(array $seat, string $date): array
    {
        $key = $seat['id'] . ':' . $date;
        if (isset($this->holderCache[$key])) {
            return $this->holderCache[$key];
        }
        switch ($seat['seat_kind']) {
            case 'ex_officio':
                $ids = $this->model->holdersOn((int) $seat['org_unit_id'], (string) $seat['position_code'], $date);
                $staffId = $ids[0] ?? null;
                $name = $staffId === null ? '' : ($this->model->staffNames([$staffId])[$staffId] ?? '');
                $out = ['staff_id' => $staffId, 'student_id' => null, 'name' => $name, 'vacant' => $staffId === null];
                break;
            case 'staff':
                $out = ['staff_id' => (int) $seat['staff_id'], 'student_id' => null, 'name' => $this->model->staffNames([(int) $seat['staff_id']])[(int) $seat['staff_id']] ?? '', 'vacant' => false];
                break;
            case 'student':
                $out = ['staff_id' => null, 'student_id' => (int) $seat['student_id'], 'name' => $this->model->studentNames([(int) $seat['student_id']])[(int) $seat['student_id']] ?? '', 'vacant' => false];
                break;
            default:
                $out = ['staff_id' => null, 'student_id' => null, 'name' => (string) $seat['ext_name'], 'vacant' => false];
        }

        return $this->holderCache[$key] = $out;
    }

    private static function seatLabel(array $seat): string
    {
        if ($seat['seat_kind'] === 'ex_officio') {
            return trim(($seat['position_name'] ?? $seat['position_code']) . ', ' . ($seat['seat_unit_name'] ?? '')) . ' (ex officio)';
        }
        if ($seat['seat_kind'] === 'external') {
            return trim(implode(', ', array_filter([$seat['ext_designation'], $seat['ext_organisation']])));
        }

        return (string) ($seat['category'] ?? '');
    }

    private function presentSeat(array $s, ?string $date = null): array
    {
        $date ??= ($this->today)();
        $holder = $this->holderOf($s, $date);

        return ['id' => (int) $s['id'], 'body_id' => (int) $s['body_id'], 'constitution_id' => (int) $s['constitution_id'], 'seat_kind' => $s['seat_kind'],
            'position_code' => $s['position_code'], 'position_name' => $s['position_name'] ?? null, 'org_unit_id' => self::intOrNull($s['org_unit_id']),
            'org_unit_name' => $s['seat_unit_name'] ?? null, 'staff_id' => self::intOrNull($s['staff_id']), 'student_id' => self::intOrNull($s['student_id']),
            'external' => $s['seat_kind'] === 'external' ? ['name' => $s['ext_name'], 'designation' => $s['ext_designation'], 'organisation' => $s['ext_organisation'],
                'email' => $s['ext_email'], 'mobile' => $s['ext_mobile']] : null,
            'role' => $s['role'], 'category' => $s['category'], 'label' => self::seatLabel($s), 'is_voting' => (int) $s['is_voting'] === 1,
            'nomination_ref' => $s['nomination_ref'], 'term_from' => $s['term_from'], 'term_to' => $s['term_to'], 'ended_on' => $s['ended_on'], 'end_reason' => $s['end_reason'],
            'end_note' => $s['end_note'], 'holder' => ['on' => $date] + $holder];
    }

    /** Voting seats active on the date, less those with an interest in the item. */
    private function votingSeats(int $bodyId, string $date, array $excludeSeatIds = []): array
    {
        return array_values(array_filter($this->model->seats($bodyId, $date), static fn ($s) => (int) $s['is_voting'] === 1 && !in_array((int) $s['id'], $excludeSeatIds, true)));
    }

    /** The actor's seat in the body today that may vote / comment (first voting seat, else any seat). */
    private function myVotingSeat(array $actor, int $bodyId): ?array
    {
        $seats = $this->mySeats($actor, $bodyId);
        foreach ($seats as $s) {
            if ((int) $s['is_voting'] === 1) {
                return $s;
            }
        }

        return $seats[0] ?? null;
    }

    // ------------------------------------------------------------------ presenting

    private function presentBody(array $b): array
    {
        return ['id' => (int) $b['id'], 'code' => $b['code'], 'name' => $b['name'], 'name_hi' => $b['name_hi'], 'kind' => $b['kind'], 'template_key' => $b['template_key'],
            'org_unit_id' => (int) $b['org_unit_id'], 'org_unit_name' => $b['unit_name'] ?? null, 'reports_to_body_id' => self::intOrNull($b['reports_to_body_id']),
            'reports_to' => $b['reports_to_body_id'] === null ? null : ['code' => $b['reports_to_code'] ?? null, 'name' => $b['reports_to_name'] ?? null],
            'statute_ref' => $b['statute_ref'], 'purpose' => $b['purpose'],
            'quorum' => ['kind' => $b['quorum_kind'], 'number' => self::intOrNull($b['quorum_number']), 'fraction' => $b['quorum_fraction'],
                'adjourned_needs_quorum' => (int) $b['adjourned_needs_quorum'] === 1],
            'notice_days' => (int) $b['notice_days'], 'min_meetings_per_year' => (int) $b['min_meetings_per_year'], 'term_months' => self::intOrNull($b['term_months']),
            'comment_days' => (int) $b['comment_days'], 'confidential_default' => (int) $b['confidential_default'] === 1,
            'allows_circulation' => (int) $b['allows_circulation'] === 1, 'circulation_rule' => $b['circulation_rule'],
            'resolution_pattern' => $b['resolution_pattern'], 'circulation_pattern' => $b['circulation_pattern'], 'next_meeting_no' => (int) $b['next_meeting_no'],
            'ends_on' => $b['ends_on'], 'status' => $b['status'], 'dissolved_on' => $b['dissolved_on'], 'dissolved_reason' => $b['dissolved_reason']];
    }

    private static function meetingLabel(array $m): string
    {
        return $m['meeting_no'] . self::ordinal((int) $m['meeting_no']) . ' meeting' . ((int) $m['sitting_no'] > 1 ? ' (adjourned sitting ' . $m['sitting_no'] . ')' : '');
    }

    private static function ordinal(int $n): string
    {
        if (in_array($n % 100, [11, 12, 13], true)) {
            return 'th';
        }

        return ['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th';
    }

    private function presentMeeting(array $m): array
    {
        return ['id' => (int) $m['id'], 'body_id' => (int) $m['body_id'], 'body_code' => $m['body_code'] ?? null, 'body_name' => $m['body_name'] ?? null,
            'meeting_no' => (int) $m['meeting_no'], 'sitting_no' => (int) $m['sitting_no'], 'label' => self::meetingLabel($m),
            'adjourned_from_id' => self::intOrNull($m['adjourned_from_id']), 'kind' => $m['kind'], 'meeting_date' => $m['meeting_date'], 'start_time' => $m['start_time'],
            'venue' => $m['venue'], 'mode' => $m['mode'], 'link' => $m['link'], 'status' => $m['status'], 'notice_date' => $m['notice_date'],
            'short_notice_reason' => $m['short_notice_reason'], 'quorum_required' => self::intOrNull($m['quorum_required']), 'voting_seats' => self::intOrNull($m['voting_seats']),
            'voting_present' => self::intOrNull($m['voting_present']), 'quorum_met' => $m['quorum_met'] === null ? null : (int) $m['quorum_met'] === 1,
            'held_at' => $m['held_at'], 'cancel_reason' => $m['cancel_reason'], 'minutes_status' => $m['minutes_status'], 'proceedings' => $m['proceedings'],
            'minutes_approved_by' => self::intOrNull($m['minutes_approved_by']), 'minutes_approved_at' => $m['minutes_approved_at'], 'circulated_at' => $m['circulated_at'],
            'comments_until' => $m['comments_until'], 'confirmed_in_meeting_id' => self::intOrNull($m['confirmed_in_meeting_id']), 'confirmed_at' => $m['confirmed_at'],
            'has_signed_copy' => $m['signed_file_path'] !== null];
    }

    /** Items of a meeting in number order, including items deferred there (which went back to the pool), numbered as at that meeting. */
    private function meetingAgenda(int $branchId, array $meeting): array
    {
        $rows = [];
        foreach ($this->model->items($branchId, ['meeting_id' => (int) $meeting['id']]) as $i) {
            $rows[(int) $i['id']] = $i;
        }
        foreach ($this->model->resolutions($branchId, ['meeting_id' => (int) $meeting['id']]) as $r) {
            if (!isset($rows[(int) $r['item_id']])) {
                $i = $this->model->item($branchId, (int) $r['item_id']);
                $rows[(int) $i['id']] = ['meeting_no' => $meeting['meeting_no'], 'item_no' => $r['item_no'], 'meeting_date' => $meeting['meeting_date']] + $i;
            }
        }
        uasort($rows, static fn ($a, $b) => [(int) ($a['item_no'] ?? 9999), (int) $a['sort_order'], (int) $a['id']] <=> [(int) ($b['item_no'] ?? 9999), (int) $b['sort_order'], (int) $b['id']]);

        return array_values($rows);
    }

    private static function itemNumber(array $item): ?string
    {
        return $item['item_no'] === null || $item['meeting_no'] === null ? null : $item['meeting_no'] . '.' . $item['item_no'];
    }

    private function presentItem(array $i, bool $full = true): array
    {
        $out = ['id' => (int) $i['id'], 'body_id' => (int) $i['body_id'], 'body_code' => $i['body_code'] ?? null, 'meeting_id' => self::intOrNull($i['meeting_id']),
            'number' => self::itemNumber($i), 'kind' => $i['kind'], 'matter_type_id' => self::intOrNull($i['matter_type_id']), 'matter_name' => $i['matter_name'] ?? null,
            'title' => $i['title'], 'is_confidential' => (int) $i['is_confidential'] === 1, 'is_supplementary' => (int) $i['is_supplementary'] === 1, 'source' => $i['source'],
            'status' => $i['status'], 'proposing_unit_id' => self::intOrNull($i['proposing_unit_id']), 'proposing_unit_name' => $i['proposing_unit_name'] ?? null,
            'document' => $i['document_type'] === null ? null : ['type' => $i['document_type'], 'id' => self::intOrNull($i['document_id']), 'ref' => $i['document_ref']],
            'workflow_task_id' => self::intOrNull($i['workflow_task_id']), 'workflow_instance_id' => self::intOrNull($i['workflow_instance_id'])];
        if ($full) {
            $out += ['background' => $i['background'], 'proposal' => $i['proposal'], 'return_reason' => $i['return_reason'],
                'confirms_meeting_id' => self::intOrNull($i['confirms_meeting_id']), 'proposed_by' => (int) $i['proposed_by'], 'proposed_by_type' => $i['proposed_by_type'],
                'accepted_by' => self::intOrNull($i['accepted_by']), 'accepted_at' => $i['accepted_at'], 'created_at' => $i['created_at']];
        }

        return $out;
    }

    private function presentResolution(array $r): array
    {
        return ['id' => (int) $r['id'], 'body_id' => (int) $r['body_id'], 'body_code' => $r['body_code'] ?? null, 'body_name' => $r['body_name'] ?? null,
            'item_id' => (int) $r['item_id'], 'item_title' => $r['item_title'] ?? null, 'item_number' => isset($r['meeting_no'], $r['item_no']) ? $r['meeting_no'] . '.' . $r['item_no'] : null,
            'meeting_id' => self::intOrNull($r['meeting_id']), 'meeting_date' => $r['meeting_date'] ?? null, 'source' => $r['source'], 'resolution_no' => $r['resolution_no'],
            'decision' => $r['decision'], 'decision_words' => self::DECISION_WORDS[$r['decision']] ?? $r['decision'],
            'recommend_to_body_id' => self::intOrNull($r['recommend_to_body_id']), 'recommend_to_name' => $r['recommend_to_name'] ?? null,
            'next_item_id' => self::intOrNull($r['next_item_id']), 'resolution_text' => $r['resolution_text'], 'decided_how' => $r['decided_how'],
            'votes' => $r['decided_how'] === 'vote' ? ['for' => (int) $r['votes_for'], 'against' => (int) $r['votes_against'], 'abstain' => (int) $r['votes_abstain']] : null,
            'status' => $r['status'], 'in_force_at' => $r['in_force_at'], 'amends_resolution_id' => self::intOrNull($r['amends_resolution_id']), 'amend_kind' => $r['amend_kind'],
            'amended_by_id' => self::intOrNull($r['amended_by_id']), 'rescinded_by_id' => self::intOrNull($r['rescinded_by_id']),
            'matter_name' => $r['matter_name'] ?? null, 'is_confidential' => (int) ($r['is_confidential'] ?? 0) === 1,
            'workflow' => $r['workflow_outcome'] === null ? null : ['outcome' => $r['workflow_outcome'], 'note' => $r['workflow_note']]];
    }

    // ------------------------------------------------------------------ numbers

    /** Number from a pattern with {CODE} {MEETING} {ITEM} {YYYY} {YY} {SEQ3..6}. */
    private static function formatNumber(string $pattern, string $code, ?int $meetingNo, ?int $itemNo, string $year, ?int $seq): string
    {
        return (string) preg_replace_callback('/\{(CODE|MEETING|ITEM|YYYY|YY|SEQ([3-6]))\}/', static function (array $m) use ($code, $meetingNo, $itemNo, $year, $seq): string {
            switch ($m[1]) {
                case 'CODE':
                    return $code;
                case 'MEETING':
                    return (string) $meetingNo;
                case 'ITEM':
                    return (string) $itemNo;
                case 'YYYY':
                    return $year;
                case 'YY':
                    return substr($year, 2);
                default:
                    return str_pad((string) $seq, (int) $m[2], '0', STR_PAD_LEFT);
            }
        }, $pattern);
    }

    /** Pattern check: known tokens only; unique per body by {ITEM} with {MEETING}, or a {SEQ}. Circulations have no meeting, so {SEQ} is required there. */
    private static function patternError(string $pattern, bool $circulation): ?string
    {
        if ($pattern === '' || mb_strlen($pattern) > 60) {
            return 'A pattern of up to 60 characters is required.';
        }
        $rest = preg_replace('/\{(CODE|MEETING|ITEM|YYYY|YY|SEQ[3-6])\}/', '', $pattern);
        if (str_contains((string) $rest, '{') || str_contains((string) $rest, '}')) {
            return 'Use only the tokens {CODE}, {MEETING}, {ITEM}, {YYYY}, {YY} and {SEQ3} to {SEQ6}.';
        }
        $seq = (bool) preg_match('/\{SEQ[3-6]\}/', $pattern);
        if ($circulation) {
            return $seq && !preg_match('/\{(MEETING|ITEM)\}/', $pattern) ? null : 'A circulation pattern needs {SEQ3} (to {SEQ6}) and cannot use {MEETING} or {ITEM}.';
        }

        return $seq || (str_contains($pattern, '{MEETING}') && str_contains($pattern, '{ITEM}')) ? null : 'The pattern needs {MEETING} and {ITEM}, or a {SEQ} token, so numbers do not repeat.';
    }

    /** Takes the number of a resolution (body row locked by the caller). */
    private function takeResolutionNo(array $body, ?array $meeting, ?int $itemNo, bool $circulation): string
    {
        $year = substr(($this->today)(), 0, 4);
        $pattern = $circulation ? (string) $body['circulation_pattern'] : (string) $body['resolution_pattern'];
        for ($i = 0; $i < 50; $i++) {
            $seq = preg_match('/\{SEQ[3-6]\}/', $pattern) ? $this->model->takeBodySeq((int) $body['id'], $circulation ? 'next_circulation_seq' : 'next_resolution_seq', (int) $year) : null;
            $no = self::formatNumber($pattern, (string) $body['code'], $meeting === null ? null : (int) $meeting['meeting_no'], $itemNo, $year, $seq);
            if (mb_strlen($no) > 60) {
                throw UniversityException::conflict('The resolution number pattern of ' . $body['name'] . ' makes numbers longer than 60 characters.', 'PATTERN_TOO_LONG');
            }
            if (!$this->model->resolutionNoTaken((int) $body['fk_branchID'], $no)) {
                return $no;
            }
            if ($seq === null) {
                throw UniversityException::conflict('Resolution number ' . $no . ' is already taken. Change the number pattern of ' . $body['name'] . ' (add {SEQ3}).', 'NUMBER_TAKEN');
            }
        }
        throw UniversityException::conflict('Could not find a free resolution number. Check the pattern.', 'SERIES_EXHAUSTED');
    }

    // ------------------------------------------------------------------ decisions

    /**
     * Decisions allowed on an item (M15-Q4): from the item kind, then from the body's power for the matter type.
     * @return array{0: list<string>, 1: ?array} decisions and the power row
     */
    private function allowedDecisions(array $item): array
    {
        switch ($item['kind']) {
            case 'ratification':
                return [['ratified', 'not_ratified', 'deferred'], null];
            case 'confirmation':
                return [['approved', 'deferred'], null];
            case 'information':
            case 'action_taken':
                return [['noted', 'deferred'], null];
        }
        $power = $item['matter_type_id'] === null ? null : $this->model->power((int) $item['body_id'], (int) $item['matter_type_id']);
        if ($power === null) {
            return [['noted', 'recommended', 'deferred', 'referred_back'], null];
        }
        switch ($power['power']) {
            case 'approve':
                return [['approved', 'not_approved', 'deferred', 'referred_back', 'noted'], $power];
            case 'recommend':
                return [['recommended', 'not_approved', 'deferred', 'referred_back', 'noted'], $power];
            default:
                return [['noted', 'deferred'], $power];
        }
    }

    /**
     * Brings one resolution into force and runs its follow-ups (M15-Q4, Q7, Q9, Q10, Q11): number, item status, the next body's item for a
     * recommendation (the M4 task travels with it), the M4 task for a final decision, emergency ratification, confirmation of earlier minutes,
     * the action taken report, amendment / rescission. Runs inside the caller's transaction with the body row locked.
     */
    private function bringIntoForce(array $actor, array $res, array $body, ?array $meeting): void
    {
        $now = ($this->now)();
        $item = $this->model->item((int) $body['fk_branchID'], (int) $res['item_id'], true);
        $id = (int) $res['id'];
        if ($res['decision'] === 'deferred') {
            $this->model->update(UniversityGovModel::RESOLUTIONS, ['id' => $id], ['status' => 'in_force', 'in_force_at' => $now]);
            $this->model->update(UniversityGovModel::ITEMS, ['id' => (int) $item['id']], ['status' => 'deferred', 'meeting_id' => null, 'item_no' => null, 'sort_order' => 0]);

            return;
        }
        $no = $this->takeResolutionNo($body, $meeting, $res['item_no'] === null ? null : (int) $res['item_no'], $meeting === null);
        $this->model->update(UniversityGovModel::RESOLUTIONS, ['id' => $id], ['status' => 'in_force', 'in_force_at' => $now, 'resolution_no' => $no]);
        $this->model->update(UniversityGovModel::ITEMS, ['id' => (int) $item['id']], ['status' => 'decided']);
        $dated = $meeting === null ? substr($now, 0, 10) : $meeting['meeting_date'];
        $quote = $body['name'] . ' resolution ' . $no . ' dated ' . $dated . ': ' . self::DECISION_WORDS[$res['decision']] . '.';

        if ($res['decision'] === 'recommended') {
            $to = $this->model->body((int) $body['fk_branchID'], (int) $res['recommend_to_body_id']);
            $nextPower = $item['matter_type_id'] === null ? null : $this->model->power((int) $to['id'], (int) $item['matter_type_id']);
            $nextId = $this->model->insert(UniversityGovModel::ITEMS, ['fk_branchID' => (int) $body['fk_branchID'], 'body_id' => (int) $to['id'],
                'kind' => ($nextPower['power'] ?? '') === 'approve' ? 'approval' : 'recommendation', 'matter_type_id' => $item['matter_type_id'], 'title' => $item['title'],
                'background' => mb_substr(trim('Recommended by ' . $quote . "\n\n" . (string) $item['background']), 0, 60000), 'proposal' => $res['resolution_text'],
                'proposing_unit_id' => (int) $body['org_unit_id'], 'is_confidential' => (int) $item['is_confidential'], 'source' => 'recommendation', 'status' => 'proposed',
                'workflow_task_id' => $item['workflow_task_id'], 'workflow_instance_id' => $item['workflow_instance_id'], 'document_type' => $item['document_type'],
                'document_id' => $item['document_id'], 'document_ref' => $item['document_ref'], 'proposed_by' => (int) ($actor['id'] ?? 0),
                'proposed_by_type' => $actor === [] ? 'system' : self::actorKind($actor), 'created_at' => $now]);
            $this->model->update(UniversityGovModel::RESOLUTIONS, ['id' => $id], ['next_item_id' => $nextId]);
        } elseif ($item['workflow_task_id'] !== null) {
            $map = ['approved' => 'approve', 'ratified' => 'approve', 'not_approved' => 'reject', 'not_ratified' => 'reject', 'referred_back' => 'return'];
            if (isset($map[$res['decision']])) {
                if ($this->workflow === null) {
                    throw new RuntimeException('Approval engine not configured.');
                }
                $r = $this->workflow->actAsAssignee((int) $body['fk_branchID'], (int) $item['workflow_task_id'], $map[$res['decision']], $quote);
                $this->model->update(UniversityGovModel::RESOLUTIONS, ['id' => $id], ['workflow_outcome' => $r['done'] ? 'done' : 'skipped', 'workflow_note' => mb_substr($r['note'], 0, 300)]);
            } else {
                $this->model->update(UniversityGovModel::RESOLUTIONS, ['id' => $id], ['workflow_outcome' => 'skipped', 'workflow_note' => 'Noted only; the approval task is still open.']);
            }
        }
        if ($item['source'] === 'emergency' && in_array($res['decision'], ['ratified', 'not_ratified'], true)) {
            $this->model->update(UniversityGovModel::EMERGENCIES, ['item_id' => (int) $item['id']], ['status' => $res['decision'], 'resolution_id' => $id]);
        }
        if ($item['kind'] === 'confirmation' && $res['decision'] === 'approved' && $meeting !== null) {
            $earlier = $this->model->meeting((int) $body['fk_branchID'], (int) $item['confirms_meeting_id'], true);
            if ($earlier !== null && in_array($earlier['minutes_status'], ['approved', 'circulated'], true)) {
                $this->model->update(UniversityGovModel::MEETINGS, ['id' => (int) $earlier['id']], ['minutes_status' => 'confirmed', 'confirmed_at' => $now,
                    'confirmed_in_meeting_id' => (int) $meeting['id']]);
            }
        }
        if ($item['kind'] === 'action_taken' && $meeting !== null) {
            foreach ($this->model->atrActions((int) $body['fk_branchID'], (int) $body['id'], (int) $meeting['id']) as $a) {
                if ($a['status'] !== 'open') {
                    $this->model->update(UniversityGovModel::ACTIONS, ['id' => (int) $a['id']], ['reported_meeting_id' => (int) $meeting['id']]);
                }
            }
        }
        if ($res['amends_resolution_id'] !== null) {
            $this->model->update(UniversityGovModel::RESOLUTIONS, ['id' => (int) $res['amends_resolution_id']], $res['amend_kind'] === 'rescind'
                ? ['status' => 'rescinded', 'rescinded_by_id' => $id] : ['amended_by_id' => $id]);
        }
    }

    // ------------------------------------------------------------------ files and PDF

    private function readUpload(?array $file): array
    {
        $path = is_array($file) ? (string) ($file['path'] ?? '') : '';
        if ($path === '' || !is_file($path)) {
            throw UniversityException::validation(['file' => 'Attach the file.']);
        }
        $size = (int) filesize($path);
        if ($size <= 0 || $size > 20971520) {
            throw UniversityException::validation(['file' => 'The file must be between 1 byte and 20 MB.']);
        }
        $content = (string) file_get_contents($path);
        foreach ([['%PDF-', 'application/pdf', 'pdf'], ["\xFF\xD8\xFF", 'image/jpeg', 'jpg'], ["\x89PNG\r\n\x1A\n", 'image/png', 'png']] as [$magic, $mime, $ext]) {
            if (str_starts_with($content, $magic)) {
                $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) ($file['name'] ?? 'file')));

                return ['content' => $content, 'name' => mb_substr($name !== '' ? $name : 'file', 0, 150), 'mime' => $mime, 'ext' => $ext, 'size' => $size];
            }
        }
        throw UniversityException::validation(['file' => 'The file must be PDF, JPEG or PNG.']);
    }

    /** Writes bytes under secure/unigov/{branch}/{folder}/ and returns the relative path. */
    private function storeFile(int $branchId, string $folder, string $content, string $ext): string
    {
        if ($this->fileRoot === null) {
            throw new RuntimeException('Governance file storage is not configured.');
        }
        $relative = $branchId . '/' . $folder . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        $full = rtrim($this->fileRoot, '/\\') . '/' . $relative;
        if (!is_dir(dirname($full)) && !mkdir(dirname($full), 0750, true) && !is_dir(dirname($full))) {
            throw new RuntimeException('Cannot create the governance file folder.');
        }
        if (file_put_contents($full, $content, LOCK_EX) !== strlen($content)) {
            throw new RuntimeException('Cannot write the governance file.');
        }

        return $relative;
    }

    private function readStored(string $relative, string $sha256): string
    {
        $full = rtrim((string) $this->fileRoot, '/\\') . '/' . $relative;
        if (str_contains($relative, '..') || !is_file($full)) {
            throw UniversityException::notFound('The file is missing from storage.');
        }
        $content = (string) file_get_contents($full);
        if (!hash_equals($sha256, hash('sha256', $content))) {
            throw UniversityException::conflict('The stored file does not match its checksum.', 'FILE_CHANGED');
        }

        return $content;
    }

    private static function h($v): string
    {
        return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    }

    private static function nl($v): string
    {
        return nl2br(self::h($v));
    }

    private const PDF_CSS = 'body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#111}h1{font-size:15px;text-align:center;margin:0}h2{font-size:13px;text-align:center;margin:4px 0 10px}
        h3{font-size:12px;margin:12px 0 4px}table{width:100%;border-collapse:collapse}td,th{border:1px solid #777;padding:4px;vertical-align:top;text-align:left}
        .muted{color:#555}.right{text-align:right}.sign{margin-top:40px}';

    private function renderPdf(int $branchId, string $name, string $title, string $html): array
    {
        if ($this->pdf === null) {
            throw new RuntimeException('PDF renderer not configured.');
        }
        $header = $this->model->branchName($branchId);
        $doc = '<!doctype html><html><head><meta charset="utf-8"><style>' . self::PDF_CSS . '</style></head><body><h1>' . self::h($header) . '</h1><h2>' . self::h($title) . '</h2>'
            . $html . '</body></html>';

        return ['filename' => preg_replace('/[^A-Za-z0-9_-]+/', '-', $name) . '.pdf', 'pdf' => $this->pdf->render($doc)];
    }

    private static function intOrNull($v): ?int
    {
        return $v === null ? null : (int) $v;
    }

    private static function longText($value, int $max, string $field, array &$errors, bool $required, string $label): ?string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';
        if ($text === '') {
            if ($required) {
                $errors[$field] = $label . ' is required.';
            }

            return null;
        }
        if (mb_strlen($text) > $max) {
            $errors[$field] = $label . ' can be up to ' . $max . ' characters.';

            return null;
        }

        return $text;
    }
}
