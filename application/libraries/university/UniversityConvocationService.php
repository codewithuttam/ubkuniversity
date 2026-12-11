<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityAwardSupport.php';
require_once __DIR__ . '/UniversityAwardDocumentService.php';

/**
 * Convocation and medals (U6-Q9, Q10).
 *
 * - A convocation (registrar's office) covers approved award lists; its
 *   awardees who have not received the degree elsewhere register in person
 *   or in absentia (student or office). The fee is a U7 demand; the
 *   registration is confirmed once it is paid or waived (or when there is no
 *   fee). Status: planning -> registration -> closed -> held -> completed
 *   (or cancelled).
 * - Seats in degree-roll order (faculty, programme, level, name); the degree
 *   roll (JSON / CSV / PDF) lists medal winners first; degrees are printed in
 *   bulk with the convocation on them; attendance, gowns, and the degree
 *   handed over, posted or collected.
 * - Medals (exam office): a rule per medal; the list per convocation is
 *   worked out with the tie-break (percentage, credit points, earlier
 *   completion), a tie left over names everyone tied, and goes through M4
 *   uni_medal_list; approved winners get a medal certificate.
 */
class UniversityConvocationService
{
    use UniversityAwardSupport;

    private const STATUS_NEXT = ['planning' => ['registration', 'cancelled'], 'registration' => ['closed', 'cancelled'], 'closed' => ['registration', 'held', 'cancelled'],
        'held' => ['completed'], 'completed' => [], 'cancelled' => []];

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private ?UniversityWorkflowService $workflow;
    private $today;
    private $now;
    private ?UniversityAwardDocumentService $docs;
    private $pdf;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?UniversityWorkflowService $workflow = null, ?callable $today = null, ?callable $now = null,
        ?UniversityAwardDocumentService $docs = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->docs = $docs;
        $this->pdf = $docs === null ? null : $docs->renderer();
        $this->auditModule = 'UniversityAwards';
    }

    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null, ?callable $audit = null): array
    {
        return [
            'uni_medal_list' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now, $audit): void {
                (new self($model, null, $audit, null, $today, $now))->decideMedalList($branchId, $id, $status, $instanceId);
            },
        ];
    }

    private function docs(): UniversityAwardDocumentService
    {
        if ($this->docs === null) {
            throw new RuntimeException('Document service not configured.');
        }

        return $this->docs;
    }

    // ---------------------------------------------------------------- convocations

    public function convocations(array $actor): array
    {
        $this->assertAwdReady($actor);

        return array_map([$this, 'presentConvocation'], $this->model->rows(UniversityAwardModel::CONVOCATIONS, ['fk_branchID' => $actor['branch_id']], 'convocation_date DESC'));
    }

    private function presentConvocation(array $c): array
    {
        return ['id' => (int) $c['id'], 'number' => (int) $c['number'], 'title' => $c['title'], 'convocation_date' => $c['convocation_date'], 'venue' => $c['venue'],
            'chief_guest' => $c['chief_guest'], 'reg_from' => $c['reg_from'], 'reg_to' => $c['reg_to'], 'fee_in_person' => $c['fee_in_person'], 'fee_absentia' => $c['fee_absentia'],
            'status' => $c['status'], 'registration_open' => $c['status'] === 'registration' && ($this->today)() >= $c['reg_from'] && ($this->today)() <= $c['reg_to']];
    }

    private function requireConvocation(array $actor, $id, bool $lock = false): array
    {
        $cid = self::id($id);
        $c = $cid === null ? null : $this->model->row(UniversityAwardModel::CONVOCATIONS, ['id' => $cid, 'fk_branchID' => $actor['branch_id']], $lock);
        if ($c === null) {
            throw UniversityException::notFound('Convocation not found.');
        }

        return $c;
    }

    public function convocation(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $c = $this->requireConvocation($actor, $id);
        $out = $this->presentConvocation($c);
        if (!self::isStudent($actor)) {
            $this->confirmPaid($id);
            $regs = $this->model->registrations($id, ['live' => true]);
            $out['lists'] = array_map(fn ($lid) => array_intersect_key($this->model->row(UniversityAwardModel::LISTS, ['id' => $lid]), array_flip(['id', 'list_no', 'title', 'kind', 'notification_no'])),
                $this->model->convocationListIds($id));
            $out['counts'] = ['eligible' => count($this->eligibleAwards($actor['branch_id'], $id)), 'registered' => count($regs),
                'confirmed' => count(array_filter($regs, static fn ($r) => $r['status'] === 'confirmed')),
                'in_person' => count(array_filter($regs, static fn ($r) => $r['mode'] === 'in_person')), 'absentia' => count(array_filter($regs, static fn ($r) => $r['mode'] === 'absentia'))];
            $out['medal_lists'] = array_map(fn ($l) => $this->presentMedalList($l), $this->model->rows(UniversityAwardModel::MEDAL_LISTS, ['convocation_id' => $id]));
        }

        return $out;
    }

    /** {id?, number, title, convocation_date, venue, chief_guest?, reg_from, reg_to, fee_in_person?, fee_absentia?} — registrar's office, while planning or registration. */
    public function saveConvocation(array $actor, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertRegistrarOffice($actor);
        $this->assertAwdLive($actor['branch_id']);
        $id = isset($input['id']) ? self::id($input['id']) : null;
        $old = $id === null ? null : $this->requireConvocation($actor, $id);
        if ($old !== null && !in_array($old['status'], ['planning', 'registration'], true)) {
            throw UniversityException::conflict('A convocation is changed while planning or registration.', 'INVALID_STATUS');
        }
        $errors = [];
        $row = [];
        $row['number'] = $this->intIn($input['number'] ?? $old['number'] ?? null, 1, 999, 'number', $errors, 'Number');
        $row['title'] = $this->text($input['title'] ?? $old['title'] ?? null, 200, 'title', $errors, true, 'Title');
        $row['convocation_date'] = $this->date($input['convocation_date'] ?? $old['convocation_date'] ?? null, 'convocation_date', $errors, true, 'Convocation date');
        $row['venue'] = $this->text($input['venue'] ?? $old['venue'] ?? null, 200, 'venue', $errors, true, 'Venue');
        $row['chief_guest'] = $this->text($input['chief_guest'] ?? $old['chief_guest'] ?? null, 200, 'chief_guest', $errors, false, 'Chief guest');
        $row['reg_from'] = $this->date($input['reg_from'] ?? $old['reg_from'] ?? null, 'reg_from', $errors, true, 'Registration from');
        $row['reg_to'] = $this->date($input['reg_to'] ?? $old['reg_to'] ?? null, 'reg_to', $errors, true, 'Registration to');
        foreach (['fee_in_person', 'fee_absentia'] as $k) {
            $p = self::paise($input[$k] ?? $old[$k] ?? '0');
            if ($p === null) {
                $errors[$k] = 'Fee: 0 or more, with up to 2 decimals.';
            }
            $row[$k] = self::rupees((int) $p);
        }
        if ($row['reg_from'] !== null && $row['reg_to'] !== null && $row['convocation_date'] !== null && ($row['reg_from'] > $row['reg_to'] || $row['reg_to'] > $row['convocation_date'])) {
            $errors['reg_to'] = 'Registration closes on or after it opens and on or before the convocation.';
        }
        if ((self::paise($row['fee_in_person']) > 0 || self::paise($row['fee_absentia']) > 0) && $this->awdSettings($actor['branch_id'])['feetype_convocation_id'] === null) {
            $errors['fee_in_person'] = 'Set the U7 fee type of the convocation fee in the settings first (feetype_convocation_id).';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $id, $row) {
            $this->model->lockAwdSettings($actor['branch_id']);
            if ($this->model->db->where('fk_branchID', $actor['branch_id'])->where('number', $row['number'])->where('id <>', (int) $id)->count_all_results(UniversityAwardModel::CONVOCATIONS) > 0) {
                throw UniversityException::validation(['number' => 'There is already a convocation with this number.']);
            }
            if ($id === null) {
                return $this->model->insert(UniversityAwardModel::CONVOCATIONS, $row + ['fk_branchID' => $actor['branch_id'], 'created_by' => (int) $actor['id']]);
            }
            $this->model->update(UniversityAwardModel::CONVOCATIONS, ['id' => $id], $row);

            return $id;
        });
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $id, $old ?? [], $row, 'Convocation saved');

        return $this->convocation($actor, $id);
    }

    /** {list_ids: [...], remove?: true} — registrar's office: approved award lists the convocation covers. */
    public function setLists(array $actor, int $id, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertRegistrarOffice($actor);
        $ids = self::idList($input['list_ids'] ?? null, 'list_ids', 100);
        $remove = !empty($input['remove']);
        $this->model->transaction(function () use ($actor, $id, $ids, $remove) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $c = $this->requireConvocation($actor, $id, true);
            if (!in_array($c['status'], ['planning', 'registration'], true)) {
                throw UniversityException::conflict('Lists are changed while planning or registration.', 'INVALID_STATUS');
            }
            foreach ($ids as $lid) {
                $l = $this->model->row(UniversityAwardModel::LISTS, ['id' => $lid, 'fk_branchID' => $actor['branch_id']]);
                if ($l === null || $l['status'] !== 'approved') {
                    throw UniversityException::validation(['list_ids' => 'List ' . $lid . ' is not an approved award list.']);
                }
                if ($remove) {
                    $used = $this->model->db->from(UniversityAwardModel::REGISTRATIONS . ' g')->join(UniversityAwardModel::AWARDS . ' w', 'w.id = g.award_id')
                        ->where('g.convocation_id', $id)->where('w.list_id', $lid)->where('g.status <>', 'cancelled')->count_all_results();
                    if ($used > 0) {
                        throw UniversityException::conflict('List ' . $l['list_no'] . ' has registrations.', 'IN_USE');
                    }
                    $this->model->delete(UniversityAwardModel::CONVOCATION_LISTS, ['convocation_id' => $id, 'list_id' => $lid]);
                } elseif ($this->model->row(UniversityAwardModel::CONVOCATION_LISTS, ['convocation_id' => $id, 'list_id' => $lid]) === null) {
                    $this->model->insert(UniversityAwardModel::CONVOCATION_LISTS, ['convocation_id' => $id, 'list_id' => $lid]);
                }
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['list_ids' => $ids, 'remove' => $remove], 'Convocation lists changed');

        return $this->convocation($actor, $id);
    }

    /** {status} — registrar's office; cancelling a convocation cancels its open registrations and their unpaid fees. */
    public function setStatus(array $actor, int $id, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertRegistrarOffice($actor);
        $c = $this->requireConvocation($actor, $id);
        $errors = [];
        $to = $this->choice($input['status'] ?? null, array_keys(self::STATUS_NEXT), 'status', $errors, null, 'Status');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if (!in_array($to, self::STATUS_NEXT[$c['status']], true)) {
            throw UniversityException::conflict('A convocation that is ' . $c['status'] . ' can go to: ' . (implode(', ', self::STATUS_NEXT[$c['status']]) ?: 'nothing') . '.', 'INVALID_TRANSITION');
        }
        if ($to === 'registration' && $this->model->convocationListIds($id) === []) {
            throw UniversityException::conflict('Add the approved award lists first.', 'NO_LISTS');
        }
        if ($to === 'held' && ($this->today)() < $c['convocation_date']) {
            throw UniversityException::conflict('The convocation is on ' . $c['convocation_date'] . '.', 'TOO_EARLY');
        }
        $this->model->transaction(function () use ($actor, $id, $c, $to) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $this->model->update(UniversityAwardModel::CONVOCATIONS, ['id' => $id], ['status' => $to]);
            if ($to === 'cancelled') {
                foreach ($this->model->registrations($id, ['live' => true]) as $g) {
                    $this->model->update(UniversityAwardModel::REGISTRATIONS, ['id' => (int) $g['id']], ['status' => 'cancelled', 'seat_no' => null]);
                    $this->cancelFee($actor, self::intOrNull($g['fee_demand_id']), 'Convocation ' . $c['number'] . ' cancelled');
                }
            }
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $c['status']], ['status' => $to], 'Convocation status changed');

        return $this->convocation($actor, $id);
    }

    /** Awarded, not withdrawn awards of the convocation's lists whose degree was not received elsewhere. */
    private function eligibleAwards(int $branchId, int $convocationId): array
    {
        $lists = $this->model->convocationListIds($convocationId);
        if ($lists === []) {
            return [];
        }
        $awards = $this->model->awards($branchId, ['list_ids' => $lists, 'status' => 'awarded']);
        $received = $this->model->degreeReceivedAwardIds(array_map(static fn ($w) => (int) $w['id'], $awards), $convocationId);

        return array_values(array_filter($awards, static fn ($w) => !in_array((int) $w['id'], $received, true)));
    }

    public function eligible(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $this->assertOffice($actor);
        $this->requireConvocation($actor, $id);
        $regs = [];
        foreach ($this->model->registrations($id, ['live' => true]) as $g) {
            $regs[(int) $g['award_id']] = $g;
        }

        return array_map(static fn ($w) => ['award_id' => (int) $w['id'], 'student_academic_id' => (int) $w['student_academic_id'], 'enrolment_no' => $w['enrolment_no'],
            'name_printed' => $w['name_printed'], 'programme_code' => $w['programme_code'], 'award_name' => $w['award_name'], 'name_confirmed' => $w['name_confirmed_at'] !== null,
            'registration_id' => isset($regs[(int) $w['id']]) ? (int) $regs[(int) $w['id']]['id'] : null, 'mode' => $regs[(int) $w['id']]['mode'] ?? null,
            'registration_status' => $regs[(int) $w['id']]['status'] ?? null], $this->eligibleAwards($actor['branch_id'], $id));
    }

    /** Student: convocations in registration (or later) that cover one of their awards, with their registration. */
    public function myConvocations(array $actor): array
    {
        $this->assertAwdReady($actor);
        if (!self::isStudent($actor)) {
            throw new UniversityException(403, 'Only a student login can use this.', 'FORBIDDEN');
        }
        $out = [];
        foreach ($this->model->rows(UniversityAwardModel::CONVOCATIONS, ['fk_branchID' => $actor['branch_id']], 'convocation_date DESC') as $c) {
            if (in_array($c['status'], ['planning', 'cancelled'], true)) {
                continue;
            }
            $this->confirmPaid((int) $c['id']);
            $mine = array_values(array_filter($this->eligibleAwards($actor['branch_id'], (int) $c['id']), static fn ($w) => (int) $w['student_id'] === (int) $actor['id']));
            $regs = array_values(array_filter($this->model->registrations((int) $c['id'], ['live' => true]), fn ($g) => in_array((int) $g['award_id'], array_map(static fn ($w) => (int) $w['id'], $mine), true)
                || (int) ($this->model->row(UniversityAwardModel::AWARDS, ['id' => (int) $g['award_id']])['student_id'] ?? 0) === (int) $actor['id']));
            if ($mine === [] && $regs === []) {
                continue;
            }
            $out[] = $this->presentConvocation($c) + ['award_ids' => array_map(static fn ($w) => (int) $w['id'], $mine),
                'registrations' => array_map([$this, 'presentRegistration'], $regs)];
        }

        return $out;
    }

    // ---------------------------------------------------------------- registration

    /** Registrations whose fee is now paid or waived become confirmed. */
    private function confirmPaid(int $convocationId): void
    {
        foreach ($this->model->rows(UniversityAwardModel::REGISTRATIONS, ['convocation_id' => $convocationId, 'status' => 'registered']) as $g) {
            if ($this->feeCleared(self::intOrNull($g['fee_demand_id']))) {
                $this->model->update(UniversityAwardModel::REGISTRATIONS, ['id' => (int) $g['id']], ['status' => 'confirmed']);
            }
        }
    }

    /**
     * {award_id, mode: in_person|absentia, guests?, gown_size?} — the student (own award, inside the registration window) or the registrar's office
     * (while registration or closed). The fee for the mode is raised as a U7 demand; no fee confirms at once.
     */
    public function register(array $actor, int $convocationId, array $input): array
    {
        $this->assertAwdReady($actor);
        if (!self::isStudent($actor)) {
            $this->assertRegistrarOffice($actor);
        }
        $c = $this->requireConvocation($actor, $convocationId);
        $today = ($this->today)();
        if (self::isStudent($actor) ? !($c['status'] === 'registration' && $today >= $c['reg_from'] && $today <= $c['reg_to']) : !in_array($c['status'], ['registration', 'closed'], true)) {
            throw UniversityException::conflict('Registration for this convocation is not open.', 'REGISTRATION_CLOSED');
        }
        $w = $this->requireAward($actor, $input['award_id'] ?? null);
        $errors = [];
        $mode = $this->choice($input['mode'] ?? null, ['in_person', 'absentia'], 'mode', $errors, null, 'Mode');
        $limit = (int) $this->awdSettings($actor['branch_id'])['guest_limit'];
        $guests = $mode === 'in_person' ? $this->intIn($input['guests'] ?? 0, 0, $limit, 'guests', $errors, 'Guests', 0) : 0;
        $gown = $mode === 'in_person' ? $this->choice($input['gown_size'] ?? null, ['S', 'M', 'L', 'XL', 'XXL'], 'gown_size', $errors, null, 'Gown size') : null;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if (!in_array((int) $w['id'], array_map(static fn ($x) => (int) $x['id'], $this->eligibleAwards($actor['branch_id'], $convocationId)), true)) {
            throw UniversityException::conflict('This award is not in this convocation, or its degree was already received.', 'NOT_ELIGIBLE');
        }
        $id = $this->model->transaction(function () use ($actor, $convocationId, $c, $w, $mode, $guests, $gown) {
            $this->model->lockAwdSettings($actor['branch_id']);
            if ($this->model->db->where('convocation_id', $convocationId)->where('award_id', (int) $w['id'])->where('status <>', 'cancelled')->count_all_results(UniversityAwardModel::REGISTRATIONS) > 0) {
                throw UniversityException::conflict('Already registered for this convocation.', 'ALREADY_REGISTERED');
            }
            $fee = self::dbPaise($mode === 'in_person' ? $c['fee_in_person'] : $c['fee_absentia']);
            $a = $this->model->academic($actor['branch_id'], (int) $w['student_academic_id']);
            $feetype = $this->awdSettings($actor['branch_id'])['feetype_convocation_id'];
            $demand = $this->raiseFee($actor, $a, $feetype === null ? null : (string) $feetype, $fee, self::ordinal((int) $c['number']) . ' convocation fee (' . str_replace('_', ' ', $mode) . ')');
            $id = $this->model->insert(UniversityAwardModel::REGISTRATIONS, ['convocation_id' => $convocationId, 'award_id' => (int) $w['id'], 'mode' => $mode, 'guests' => $guests,
                'gown_size' => $gown, 'fee_amount' => self::rupees($fee), 'fee_demand_id' => $demand, 'status' => $demand === null ? 'confirmed' : 'registered',
                'created_by' => (int) $actor['id'], 'created_by_type' => self::actorKind($actor)]);
            $this->addAwdEvent($actor, $actor['branch_id'], (int) $w['student_academic_id'], 'convocation_registered', UniversityAwardModel::REGISTRATIONS, $id, ['mode' => $mode, 'demand_id' => $demand]);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['convocation_id' => $convocationId, 'award_id' => (int) $w['id'], 'mode' => $mode], 'Convocation registration');

        return $this->registration($actor, $id);
    }

    public function registrations(array $actor, int $convocationId, array $filters): array
    {
        $this->assertAwdReady($actor);
        $this->assertOffice($actor);
        $this->requireConvocation($actor, $convocationId);
        $this->confirmPaid($convocationId);
        $f = [];
        foreach (['status', 'mode'] as $k) {
            if (isset($filters[$k]) && $filters[$k] !== '') {
                $f[$k] = (string) $filters[$k];
            }
        }

        return array_map([$this, 'presentRegistration'], $this->model->registrations($convocationId, $f));
    }

    private function presentRegistration(array $g): array
    {
        return ['id' => (int) $g['id'], 'convocation_id' => (int) $g['convocation_id'], 'award_id' => (int) $g['award_id'], 'enrolment_no' => $g['enrolment_no'] ?? null,
            'name_printed' => $g['name_printed'] ?? null, 'programme_code' => $g['programme_code'] ?? null, 'award_name' => $g['award_name'] ?? null, 'mode' => $g['mode'],
            'guests' => (int) $g['guests'], 'gown_size' => $g['gown_size'], 'seat_no' => $g['seat_no'], 'fee_amount' => $g['fee_amount'], 'fee_demand_id' => self::intOrNull($g['fee_demand_id']),
            'status' => $g['status'], 'attended' => $g['attended'] === null ? null : (int) $g['attended'] === 1, 'gown_issued_at' => $g['gown_issued_at'], 'gown_returned_at' => $g['gown_returned_at'],
            'degree_status' => $g['degree_status'], 'degree_document_id' => self::intOrNull($g['degree_document_id']), 'handed_at' => $g['handed_at'], 'post_tracking' => $g['post_tracking'],
            'posted_on' => $g['posted_on'], 'collected_by' => $g['collected_by'], 'collected_on' => $g['collected_on']];
    }

    public function registration(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $g = $this->requireRegistration($actor, $id);
        $this->confirmPaid((int) $g['convocation_id']);
        $row = array_values(array_filter($this->model->registrations((int) $g['convocation_id'], ['award_id' => (int) $g['award_id']]), static fn ($x) => (int) $x['id'] === $id))[0];

        return $this->presentRegistration($row);
    }

    private function requireRegistration(array $actor, $id, bool $lock = false): array
    {
        $gid = self::id($id);
        $g = $gid === null ? null : $this->model->row(UniversityAwardModel::REGISTRATIONS, ['id' => $gid], $lock);
        if ($g === null || $this->model->row(UniversityAwardModel::CONVOCATIONS, ['id' => (int) $g['convocation_id'], 'fk_branchID' => $actor['branch_id']]) === null) {
            throw UniversityException::notFound('Registration not found.');
        }
        $this->requireAward($actor, (int) $g['award_id']);

        return $g;
    }

    /** {reason} — the student (own, while registration is open) or the registrar's office; the unpaid fee demand is cancelled. */
    public function cancelRegistration(array $actor, int $id, array $input): array
    {
        $this->assertAwdReady($actor);
        $g = $this->requireRegistration($actor, $id);
        if (!self::isStudent($actor)) {
            $this->assertRegistrarOffice($actor);
        }
        $c = $this->model->row(UniversityAwardModel::CONVOCATIONS, ['id' => (int) $g['convocation_id']]);
        if (!in_array($c['status'], self::isStudent($actor) ? ['registration'] : ['registration', 'closed'], true) || $g['status'] === 'cancelled' || $g['degree_status'] !== 'pending') {
            throw UniversityException::conflict('This registration cannot be cancelled now.', 'INVALID_STATUS');
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 300, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $g, $reason) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $this->model->update(UniversityAwardModel::REGISTRATIONS, ['id' => $id], ['status' => 'cancelled', 'seat_no' => null]);
            $this->cancelFee($actor, self::intOrNull($g['fee_demand_id']), 'Convocation registration cancelled: ' . $reason);
            $w = $this->model->row(UniversityAwardModel::AWARDS, ['id' => (int) $g['award_id']]);
            $this->addAwdEvent($actor, $actor['branch_id'], (int) $w['student_academic_id'], 'convocation_cancelled', UniversityAwardModel::REGISTRATIONS, $id, ['reason' => $reason]);
        });

        return $this->registration($actor, $id);
    }

    /** Seats for the confirmed in-person registrations in degree-roll order, {prefix?: 'A'} — registrar's office, while registration or closed. */
    public function assignSeats(array $actor, int $id, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertRegistrarOffice($actor);
        $prefix = is_string($input['prefix'] ?? null) && preg_match('/^[A-Z]{1,3}$/', $input['prefix']) ? $input['prefix'] : 'A';
        $n = $this->model->transaction(function () use ($actor, $id, $prefix) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $c = $this->requireConvocation($actor, $id, true);
            if (!in_array($c['status'], ['registration', 'closed'], true)) {
                throw UniversityException::conflict('Seats are given before the convocation is held.', 'INVALID_STATUS');
            }
            $this->confirmPaid($id);
            $this->model->db->query('UPDATE ' . UniversityAwardModel::REGISTRATIONS . ' SET seat_no = NULL WHERE convocation_id = ?', [$id]);
            $n = 0;
            foreach ($this->rollOrder($actor['branch_id'], $id) as $g) {
                if ($g['mode'] === 'in_person' && $g['status'] === 'confirmed') {
                    $this->model->update(UniversityAwardModel::REGISTRATIONS, ['id' => (int) $g['id']], ['seat_no' => $prefix . '-' . str_pad((string) ++$n, 3, '0', STR_PAD_LEFT)]);
                }
            }

            return $n;
        });
        $this->log($actor, 'UPDATE', $id, [], ['seats' => $n], 'Convocation seats assigned');

        return ['seats' => $n, 'registrations' => $this->registrations($actor, $id, [])];
    }

    /** Confirmed registrations, medal winners first (approved lists), then faculty, programme, award level and name. */
    private function rollOrder(int $branchId, int $convocationId): array
    {
        $winners = [];
        foreach ($this->model->rows(UniversityAwardModel::MEDAL_LISTS, ['convocation_id' => $convocationId, 'status' => 'approved']) as $l) {
            $medal = $this->model->row(UniversityAwardModel::MEDALS, ['id' => (int) $l['medal_id']]);
            foreach ($this->model->medalWinners((int) $l['id']) as $mw) {
                if ((int) $mw['removed'] === 0) {
                    $winners[(int) $mw['award_id']][] = $medal['name'];
                }
            }
        }
        $faculty = [];
        $rows = $this->model->registrations($convocationId, ['live' => true]);
        foreach ($rows as &$g) {
            $pid = $g['unit_parent_id'] === null ? null : (int) $g['unit_parent_id'];
            $g['faculty'] = $pid === null ? $g['unit_name'] : ($faculty[$pid] ??= ($this->model->orgUnit($branchId, $pid)['name'] ?? $g['unit_name']));
            $g['medals'] = $winners[(int) $g['award_id']] ?? [];
        }
        unset($g);
        usort($rows, static fn ($x, $y) => [$x['medals'] === [] ? 1 : 0, $x['faculty'], $x['programme_code'], $x['award_level'], $x['name_printed']]
            <=> [$y['medals'] === [] ? 1 : 0, $y['faculty'], $y['programme_code'], $y['award_level'], $y['name_printed']]);

        return $rows;
    }

    /** format json | csv | pdf — the offices. */
    public function degreeRoll(array $actor, int $id, string $format = 'json'): array
    {
        $this->assertAwdReady($actor);
        $this->assertOffice($actor);
        $c = $this->requireConvocation($actor, $id);
        $this->confirmPaid($id);
        $rows = array_values(array_filter($this->rollOrder($actor['branch_id'], $id), static fn ($g) => $g['status'] === 'confirmed'));
        $lines = array_map(static fn ($g, $i) => ['sl' => $i + 1, 'seat_no' => $g['seat_no'], 'enrolment_no' => $g['enrolment_no'], 'name' => $g['name_printed'], 'faculty' => $g['faculty'],
            'programme_code' => $g['programme_code'], 'award_name' => $g['award_name'], 'specialization' => $g['specialization'], 'cgpa' => $g['cgpa'], 'division' => $g['division_name'],
            'mode' => $g['mode'], 'medals' => $g['medals']], $rows, array_keys($rows));
        if ($format === 'csv') {
            $out = fopen('php://temp', 'r+');
            fputcsv($out, ['Sl', 'Seat', 'Enrolment no', 'Name', 'Faculty', 'Programme', 'Award', 'Specialisation', 'CGPA', 'Division', 'Mode', 'Medals']);
            foreach ($lines as $l) {
                fputcsv($out, [$l['sl'], $l['seat_no'], $l['enrolment_no'], $l['name'], $l['faculty'], $l['programme_code'], $l['award_name'], $l['specialization'], $l['cgpa'], $l['division'],
                    $l['mode'], implode('; ', $l['medals'])]);
            }
            rewind($out);

            return ['filename' => 'degree-roll-' . $c['number'] . '.csv', 'csv' => (string) stream_get_contents($out)];
        }
        if ($format === 'pdf') {
            $body = '<h1>' . self::h($c['title']) . '</h1><h2>Degree roll, ' . self::h(date('d F Y', (int) strtotime((string) $c['convocation_date']))) . ', ' . self::h($c['venue']) . '</h2>'
                . '<table><tr><th>Sl</th><th>Seat</th><th>Enrolment no</th><th>Name</th><th>Programme</th><th>Award</th><th>CGPA</th><th>Mode</th></tr>';
            foreach ($lines as $l) {
                $body .= '<tr><td>' . $l['sl'] . '</td><td>' . self::h($l['seat_no']) . '</td><td>' . self::h($l['enrolment_no']) . '</td><td>' . self::h($l['name'])
                    . ($l['medals'] !== [] ? '<br><i>' . self::h(implode(', ', $l['medals'])) . '</i>' : '') . '</td><td>' . self::h($l['programme_code']) . '</td><td>' . self::h($l['award_name'])
                    . '</td><td>' . self::h($l['cgpa']) . '</td><td>' . self::h(str_replace('_', ' ', $l['mode'])) . '</td></tr>';
            }

            return $this->renderPdf('degree-roll-' . $c['number'], 'body{font-family:"DejaVu Sans",sans-serif;font-size:10px}h1{font-size:15px;text-align:center}h2{font-size:12px;text-align:center}'
                . 'table{border-collapse:collapse;width:100%}th,td{border:1px solid #777;padding:3px}th{background:#eee}', [$body . '</table>']);
        }

        return ['convocation' => $this->presentConvocation($c), 'rows' => $lines];
    }

    /** Issues (or reuses) the degree of every confirmed registration with the convocation printed on it — the offices. Names not confirmed are reported. */
    public function printDegrees(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $this->assertOffice($actor);
        $c = $this->requireConvocation($actor, $id);
        if (!in_array($c['status'], ['closed', 'held', 'completed'], true)) {
            throw UniversityException::conflict('Degrees are printed after registration closes.', 'INVALID_STATUS');
        }
        $this->confirmPaid($id);
        $needName = (int) $this->awdSettings($actor['branch_id'])['name_confirmation'] === 1;
        $skipped = [];
        $done = $this->model->transaction(function () use ($actor, $id, $c, $needName, &$skipped) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $done = [];
            foreach ($this->model->registrations($id, ['status' => 'confirmed']) as $g) {
                if ($g['degree_document_id'] !== null) {
                    $done[] = (int) $g['degree_document_id'];
                    continue;
                }
                $w = $this->model->award($actor['branch_id'], (int) $g['award_id'], true);
                if (($needName && $w['name_confirmed_at'] === null) || (int) $w['result_changed'] === 1) {
                    $skipped[] = ['registration_id' => (int) $g['id'], 'enrolment_no' => $g['enrolment_no'], 'reason' => (int) $w['result_changed'] === 1 ? 'RESULT_CHANGED' : 'NAME_NOT_CONFIRMED'];
                    continue;
                }
                $doc = $this->docs()->degreeFor($actor, $w, ['convocation' => ['number' => (int) $c['number'], 'date' => $c['convocation_date'], 'title' => $c['title']]]);
                $this->model->update(UniversityAwardModel::REGISTRATIONS, ['id' => (int) $g['id']], ['degree_document_id' => $doc]);
                $done[] = $doc;
            }

            return $done;
        });
        $this->log($actor, 'CREATE', $id, [], ['degrees' => count($done), 'skipped' => count($skipped)], 'Convocation degrees issued');

        return ['degrees' => count($done), 'document_ids' => $done, 'skipped' => $skipped];
    }

    /** {entries: [{registration_id, attended?, gown_issued?, gown_returned?}]} — registrar's office, on the day (closed or held). */
    public function attendance(array $actor, int $id, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertRegistrarOffice($actor);
        $c = $this->requireConvocation($actor, $id);
        if (!in_array($c['status'], ['closed', 'held'], true)) {
            throw UniversityException::conflict('Attendance is marked on the day (closed or held).', 'INVALID_STATUS');
        }
        $entries = is_array($input['entries'] ?? null) && array_is_list($input['entries']) ? $input['entries'] : null;
        if ($entries === null || $entries === [] || count($entries) > 2000) {
            throw UniversityException::validation(['entries' => 'Send 1 to 2000 entries.']);
        }
        $now = ($this->now)();
        $this->model->transaction(function () use ($actor, $id, $entries, $now) {
            $this->model->lockAwdSettings($actor['branch_id']);
            foreach ($entries as $e) {
                $g = $this->model->row(UniversityAwardModel::REGISTRATIONS, ['id' => (int) ($e['registration_id'] ?? 0), 'convocation_id' => $id], true);
                if ($g === null || $g['status'] !== 'confirmed') {
                    throw UniversityException::validation(['entries' => 'Registration ' . ($e['registration_id'] ?? '?') . ' is not a confirmed registration of this convocation.']);
                }
                $row = [];
                if (array_key_exists('attended', $e)) {
                    $row['attended'] = self::flag($e['attended']);
                }
                if (!empty($e['gown_issued']) && $g['gown_issued_at'] === null) {
                    $row['gown_issued_at'] = $now;
                }
                if (!empty($e['gown_returned']) && $g['gown_returned_at'] === null) {
                    $row['gown_returned_at'] = $now;
                }
                if ($row !== []) {
                    $this->model->update(UniversityAwardModel::REGISTRATIONS, ['id' => (int) $g['id']], $row);
                }
            }
        });

        return $this->registrations($actor, $id, []);
    }

    /**
     * {action: handed_over | posted | collected, post_tracking?, posted_on?, collected_by?, collected_id_proof?, collected_on?} — registrar's office.
     * The degree must be printed (print-degrees).
     */
    public function deliverDegree(array $actor, int $regId, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertRegistrarOffice($actor);
        $g = $this->requireRegistration($actor, $regId);
        $errors = [];
        $action = $this->choice($input['action'] ?? null, ['handed_over', 'posted', 'collected'], 'action', $errors, null, 'Action');
        $row = ['degree_status' => $action];
        if ($action === 'handed_over') {
            $row['handed_at'] = ($this->now)();
        } elseif ($action === 'posted') {
            $row['post_tracking'] = $this->text($input['post_tracking'] ?? null, 60, 'post_tracking', $errors, true, 'Tracking number');
            $row['posted_on'] = $this->date($input['posted_on'] ?? ($this->today)(), 'posted_on', $errors, true, 'Posted on');
        } elseif ($action === 'collected') {
            $row['collected_by'] = $this->text($input['collected_by'] ?? null, 150, 'collected_by', $errors, true, 'Collected by');
            $row['collected_id_proof'] = $this->text($input['collected_id_proof'] ?? null, 100, 'collected_id_proof', $errors, false, 'ID seen');
            $row['collected_on'] = $this->date($input['collected_on'] ?? ($this->today)(), 'collected_on', $errors, true, 'Collected on');
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($g['status'] !== 'confirmed' || $g['degree_document_id'] === null || $g['degree_status'] !== 'pending') {
            throw UniversityException::conflict('The degree must be printed for a confirmed registration and not yet delivered.', 'INVALID_STATUS');
        }
        if ($action === 'handed_over' && $g['mode'] !== 'in_person') {
            throw UniversityException::conflict('An absentia degree is posted or collected.', 'INVALID_STATUS');
        }
        $this->model->transaction(function () use ($actor, $regId, $row, $g) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $this->model->update(UniversityAwardModel::REGISTRATIONS, ['id' => $regId], $row);
            $w = $this->model->row(UniversityAwardModel::AWARDS, ['id' => (int) $g['award_id']]);
            $this->addAwdEvent($actor, $actor['branch_id'], (int) $w['student_academic_id'], 'degree_' . $row['degree_status'], UniversityAwardModel::REGISTRATIONS, $regId, $row);
        });
        $this->log($actor, 'UPDATE', $regId, [], $row, 'Degree delivered');

        return $this->registration($actor, $regId);
    }

    private static function ordinal(int $n): string
    {
        $suffix = in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');

        return $n . $suffix;
    }

    // ---------------------------------------------------------------- medals

    public function medals(array $actor): array
    {
        $this->assertAwdReady($actor);
        $this->assertStaffLogin($actor);

        return array_map([$this, 'presentMedal'], $this->model->rows(UniversityAwardModel::MEDALS, ['fk_branchID' => $actor['branch_id']], 'code ASC'));
    }

    private function presentMedal(array $m): array
    {
        return ['id' => (int) $m['id'], 'code' => $m['code'], 'name' => $m['name'], 'kind' => $m['kind'], 'donor_name' => $m['donor_name'], 'citation' => $m['citation'],
            'programme_id' => self::intOrNull($m['programme_id']), 'level' => $m['level'], 'basis' => $m['basis'], 'course_id' => self::intOrNull($m['course_id']),
            'first_attempt_only' => (int) $m['first_attempt_only'] === 1, 'min_cgpa' => $m['min_cgpa'], 'winners' => (int) $m['winners'], 'is_active' => (int) $m['is_active'] === 1];
    }

    /** {id?, code, name, kind?, donor_name?, citation?, programme_id? | level?, basis?, course_id?, first_attempt_only?, min_cgpa?, winners?, is_active?} — exam office. */
    public function saveMedal(array $actor, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $b = $actor['branch_id'];
        $id = isset($input['id']) ? self::id($input['id']) : null;
        $old = $id === null ? null : $this->model->row(UniversityAwardModel::MEDALS, ['id' => $id, 'fk_branchID' => $b]);
        if ($id !== null && $old === null) {
            throw UniversityException::notFound('Medal not found.');
        }
        $v = fn (string $k, $d = null) => array_key_exists($k, $input) ? $input[$k] : ($old[$k] ?? $d);
        $errors = [];
        $row = [];
        $row['code'] = strtoupper((string) $this->text($v('code'), 20, 'code', $errors, true, 'Code'));
        $row['name'] = $this->text($v('name'), 200, 'name', $errors, true, 'Name');
        $row['kind'] = $this->choice($v('kind'), ['university', 'endowment'], 'kind', $errors, 'university', 'Kind');
        $row['donor_name'] = $this->text($v('donor_name'), 200, 'donor_name', $errors, $row['kind'] === 'endowment', 'Donor');
        $row['citation'] = $this->text($v('citation'), 500, 'citation', $errors, false, 'Citation');
        $row['programme_id'] = self::id($v('programme_id'));
        if ($row['programme_id'] !== null && $this->model->row('uni_programmes', ['id' => $row['programme_id'], 'fk_branchID' => $b]) === null) {
            $errors['programme_id'] = 'Choose a programme.';
        }
        $row['level'] = $row['programme_id'] !== null ? null
            : $this->choice($v('level'), ['certificate', 'diploma', 'ug', 'pg', 'pg_diploma', 'integrated', 'mphil', 'phd'], 'level', $errors, '', 'Level');
        $row['level'] = $row['level'] === '' ? null : $row['level'];
        $row['basis'] = $this->choice($v('basis'), ['cgpa', 'course'], 'basis', $errors, 'cgpa', 'Basis');
        $row['course_id'] = $row['basis'] === 'course' ? self::id($v('course_id')) : null;
        if ($row['basis'] === 'course' && ($row['course_id'] === null || $this->model->row('uni_courses', ['id' => $row['course_id']]) === null)) {
            $errors['course_id'] = 'Choose the course.';
        }
        $row['first_attempt_only'] = self::flag($v('first_attempt_only', 1));
        $row['min_cgpa'] = $this->decimal($v('min_cgpa'), 2, '10', 'min_cgpa', $errors, false, 'Minimum CGPA');
        $row['winners'] = $this->intIn($v('winners', 1), 1, 10, 'winners', $errors, 'Winners', 1);
        $row['is_active'] = self::flag($v('is_active', 1));
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $id, $row) {
            $this->model->lockAwdSettings($b);
            if ($this->model->db->where('fk_branchID', $b)->where('code', $row['code'])->where('id <>', (int) $id)->count_all_results(UniversityAwardModel::MEDALS) > 0) {
                throw UniversityException::validation(['code' => 'This code is taken.']);
            }
            if ($id === null) {
                return $this->model->insert(UniversityAwardModel::MEDALS, $row + ['fk_branchID' => $b, 'created_by' => (int) $actor['id']]);
            }
            $this->model->update(UniversityAwardModel::MEDALS, ['id' => $id], $row);

            return $id;
        });
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $id, $old ?? [], $row, 'Medal saved');

        return $this->presentMedal($this->model->row(UniversityAwardModel::MEDALS, ['id' => $id]));
    }

    private function presentMedalList(array $l): array
    {
        $m = $this->model->row(UniversityAwardModel::MEDALS, ['id' => (int) $l['medal_id']]);

        return ['id' => (int) $l['id'], 'convocation_id' => (int) $l['convocation_id'], 'medal_id' => (int) $l['medal_id'], 'medal_code' => $m['code'], 'medal_name' => $m['name'],
            'status' => $l['status'], 'workflow_instance_id' => self::intOrNull($l['workflow_instance_id']), 'generated_at' => $l['generated_at'], 'approved_at' => $l['approved_at'],
            'winners' => array_map(static fn ($w) => ['id' => (int) $w['id'], 'award_id' => (int) $w['award_id'], 'enrolment_no' => $w['enrolment_no'], 'name_printed' => $w['name_printed'],
                'programme_code' => $w['programme_code'], 'rank_no' => (int) $w['rank_no'], 'score' => $w['score'], 'tie_break' => $w['tie_break'] === null ? null : json_decode((string) $w['tie_break'], true),
                'tied' => (int) $w['tied'] === 1, 'removed' => (int) $w['removed'] === 1, 'removed_reason' => $w['removed_reason'], 'document_id' => self::intOrNull($w['document_id'])],
                $this->model->medalWinners((int) $l['id']))];
    }

    public function medalList(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $this->assertStaffLogin($actor);

        return $this->presentMedalList($this->requireMedalList($actor, $id));
    }

    private function requireMedalList(array $actor, $id, bool $lock = false): array
    {
        $lid = self::id($id);
        $l = $lid === null ? null : $this->model->row(UniversityAwardModel::MEDAL_LISTS, ['id' => $lid, 'fk_branchID' => $actor['branch_id']], $lock);
        if ($l === null) {
            throw UniversityException::notFound('Medal list not found.');
        }

        return $l;
    }

    /** {medal_id} — exam office: works the list out (again) from the convocation's awardees, while draft or rejected. */
    public function generateMedalList(array $actor, int $convocationId, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $c = $this->requireConvocation($actor, $convocationId);
        if (in_array($c['status'], ['completed', 'cancelled'], true)) {
            throw UniversityException::conflict('The convocation is ' . $c['status'] . '.', 'INVALID_STATUS');
        }
        $mid = self::id($input['medal_id'] ?? null);
        $m = $mid === null ? null : $this->model->row(UniversityAwardModel::MEDALS, ['id' => $mid, 'fk_branchID' => $actor['branch_id'], 'is_active' => 1]);
        if ($m === null) {
            throw UniversityException::validation(['medal_id' => 'Choose an active medal.']);
        }
        $ranked = $this->rank($actor['branch_id'], $convocationId, $m);
        $id = $this->model->transaction(function () use ($actor, $convocationId, $m, $ranked) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $l = $this->model->row(UniversityAwardModel::MEDAL_LISTS, ['convocation_id' => $convocationId, 'medal_id' => (int) $m['id']], true);
            if ($l !== null && !in_array($l['status'], ['draft', 'rejected'], true)) {
                throw UniversityException::conflict('The medal list is ' . str_replace('_', ' ', $l['status']) . '.', 'INVALID_STATUS');
            }
            if ($l === null) {
                $id = $this->model->insert(UniversityAwardModel::MEDAL_LISTS, ['fk_branchID' => $actor['branch_id'], 'convocation_id' => $convocationId, 'medal_id' => (int) $m['id'],
                    'generated_at' => ($this->now)(), 'created_by' => (int) $actor['id']]);
            } else {
                $id = (int) $l['id'];
                $this->model->delete(UniversityAwardModel::MEDAL_WINNERS, ['medal_list_id' => $id]);
                $this->model->update(UniversityAwardModel::MEDAL_LISTS, ['id' => $id], ['status' => 'draft', 'generated_at' => ($this->now)()]);
            }
            foreach ($ranked as $r) {
                $this->model->insert(UniversityAwardModel::MEDAL_WINNERS, ['medal_list_id' => $id, 'award_id' => $r['award_id'], 'rank_no' => $r['rank'], 'score' => $r['score'],
                    'tie_break' => json_encode($r['tie_break']), 'tied' => $r['tied'] ? 1 : 0]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['medal' => $m['code'], 'winners' => count($ranked)], 'Medal list worked out');

        return $this->medalList($actor, $id);
    }

    /** Ranked winners: score, then percentage, credit points, earlier completion; ties left at the cut-off are all named (tied). */
    private function rank(int $branchId, int $convocationId, array $m): array
    {
        $candidates = [];
        foreach ($this->eligibleAwards($branchId, $convocationId) as $w) {
            if ($m['programme_id'] !== null && (int) $w['programme_id'] !== (int) $m['programme_id']) {
                continue;
            }
            if ($m['level'] !== null && $w['programme_level'] !== $m['level']) {
                continue;
            }
            if ($w['cgpa'] === null || ($m['min_cgpa'] !== null && (float) $w['cgpa'] < (float) $m['min_cgpa'])) {
                continue;
            }
            $standings = $this->model->standings((int) $w['student_academic_id']);
            if ((int) $m['first_attempt_only'] === 1 && array_filter($standings, static fn ($s) => (int) $s['first_attempt'] !== 1) !== []) {
                continue;
            }
            $candidates[(int) $w['student_academic_id']] = ['award_id' => (int) $w['id'], 'score' => (float) $w['cgpa'], 'tie_break' => ['percentage' => $w['percentage'],
                'credit_points' => number_format(array_sum(array_map(static fn ($s) => (float) $s['credit_points'], $standings)), 3, '.', ''), 'completed_on' => $w['completed_on']]];
        }
        if ($m['basis'] === 'course') {
            $scores = $this->model->courseScores(array_keys($candidates), (int) $m['course_id']);
            foreach ($candidates as $aid => &$c) {
                $c['score'] = isset($scores[$aid]) ? (float) $scores[$aid] : null;
            }
            unset($c);
            $candidates = array_filter($candidates, static fn ($c) => $c['score'] !== null);
        }
        $key = static fn ($c) => [-$c['score'], -(float) ($c['tie_break']['percentage'] ?? 0), -(float) $c['tie_break']['credit_points'], (string) $c['tie_break']['completed_on']];
        $list = array_values($candidates);
        usort($list, static fn ($x, $y) => $key($x) <=> $key($y));
        $out = [];
        $rank = 0;
        $prev = null;
        foreach ($list as $i => $c) {
            $k = $key($c);
            if ($k !== $prev) {
                $rank = $i + 1;
            }
            if ($rank > (int) $m['winners']) {
                break;
            }
            $out[] = $c + ['rank' => $rank, 'tied' => false];
            $prev = $k;
        }
        $counts = array_count_values(array_map(static fn ($o) => $o['rank'], $out));
        foreach ($out as &$o) {
            $o['tied'] = $counts[$o['rank']] > 1;
            $o['score'] = number_format($o['score'], 2, '.', '');
        }
        unset($o);

        return $out;
    }

    /** {reason} — exam office: takes a winner off a draft list (the next is not moved up automatically; generate again to rank afresh). */
    public function removeWinner(array $actor, int $winnerId, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $listId = $this->model->transaction(function () use ($actor, $winnerId, $reason) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $mw = $this->model->row(UniversityAwardModel::MEDAL_WINNERS, ['id' => $winnerId], true);
            $l = $mw === null ? null : $this->requireMedalList($actor, (int) $mw['medal_list_id'], true);
            if ($l === null || !in_array($l['status'], ['draft', 'rejected'], true)) {
                throw UniversityException::conflict('Winners are removed from a draft list.', 'INVALID_STATUS');
            }
            $this->model->update(UniversityAwardModel::MEDAL_WINNERS, ['id' => $winnerId], ['removed' => 1, 'removed_reason' => $reason]);

            return (int) $l['id'];
        });
        $this->log($actor, 'UPDATE', $winnerId, [], ['removed' => 1, 'reason' => $reason], 'Medal winner removed');

        return $this->medalList($actor, $listId);
    }

    /** Exam office: into M4 uni_medal_list. */
    public function submitMedalList(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $this->model->transaction(function () use ($actor, $id) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $l = $this->requireMedalList($actor, $id, true);
            if (!in_array($l['status'], ['draft', 'rejected'], true)) {
                throw UniversityException::conflict('The medal list is ' . str_replace('_', ' ', $l['status']) . '.', 'INVALID_STATUS');
            }
            if ($this->model->db->where('medal_list_id', $id)->where('removed', 0)->count_all_results(UniversityAwardModel::MEDAL_WINNERS) === 0) {
                throw UniversityException::conflict('The list has no winner.', 'EMPTY_LIST');
            }
            $m = $this->model->row(UniversityAwardModel::MEDALS, ['id' => (int) $l['medal_id']]);
            $this->model->update(UniversityAwardModel::MEDAL_LISTS, ['id' => $id], ['status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_medal_list', $id, $l['status'] === 'rejected' ? null : self::intOrNull($l['workflow_instance_id']),
                $this->routeUnit($actor['branch_id'], null), 'Medal ' . $m['code']);
            $this->model->update(UniversityAwardModel::MEDAL_LISTS, ['id' => $id], ['workflow_instance_id' => $instance]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'in_approval'], 'Medal list sent for approval');

        return $this->medalList($actor, $id);
    }

    public function decideMedalList(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return;
        }
        $this->model->lockAwdSettings($branchId);
        $l = $this->model->row(UniversityAwardModel::MEDAL_LISTS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($l === null || $l['status'] !== 'in_approval') {
            return;
        }
        $this->model->update(UniversityAwardModel::MEDAL_LISTS, ['id' => $id], $status === 'approved' ? ['status' => 'approved', 'approved_at' => ($this->now)(), 'workflow_instance_id' => $instanceId]
            : ['status' => $status === 'rejected' ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId]);
    }

    /** Exam office: a medal certificate for each approved winner (once). */
    public function medalCertificates(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $made = $this->model->transaction(function () use ($actor, $id) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $l = $this->requireMedalList($actor, $id, true);
            if ($l['status'] !== 'approved') {
                throw UniversityException::conflict('The medal list is not approved.', 'NOT_APPROVED');
            }
            $m = $this->model->row(UniversityAwardModel::MEDALS, ['id' => (int) $l['medal_id']]);
            $c = $this->model->row(UniversityAwardModel::CONVOCATIONS, ['id' => (int) $l['convocation_id']]);
            $made = [];
            foreach ($this->model->medalWinners($id) as $mw) {
                if ((int) $mw['removed'] === 1 || $mw['document_id'] !== null) {
                    continue;
                }
                $w = $this->model->award($actor['branch_id'], (int) $mw['award_id']);
                $a = $this->model->academic($actor['branch_id'], (int) $w['student_academic_id']);
                $snapshot = $this->docs()->snapshot('medal', $a, $w, ['medal' => ['code' => $m['code'], 'name' => $m['name'], 'citation' => $m['citation'], 'donor' => $m['donor_name']],
                    'convocation' => ['number' => (int) $c['number'], 'date' => $c['convocation_date'], 'title' => $c['title']]]);
                $doc = $this->docs()->write($actor, 'medal', $a, $w, $snapshot);
                $this->model->update(UniversityAwardModel::MEDAL_WINNERS, ['id' => (int) $mw['id']], ['document_id' => $doc]);
                $made[] = $doc;
            }

            return $made;
        });

        return ['issued' => count($made), 'document_ids' => $made, 'list' => $this->medalList($actor, $id)];
    }
}
