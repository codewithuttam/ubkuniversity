<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityCaseSupport.php';

/**
 * M18 cases (M18-Q3, Q4, Q6, Q7, Q9): filing by the office (paper, email, UGC
 * portal) or by a student / staff member from "My cases", routing to a cell,
 * the register as each person may see it, case detail with the access log
 * entry, moving a case before the inquiry, acknowledgement with the filing
 * window and the panel, parties, deadline extensions, withdrawal and
 * conciliation requests, closing, and the case's own access log.
 */
class UniversityCaseService
{
    use UniversityCaseSupport;

    private $model;
    private $audit;
    private $today;
    private $now;
    private $vault;
    private ?string $fileRoot;
    private $workflow = null;
    private $pdf = null;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?UniversityCaseVault $vault = null, ?string $fileRoot = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->vault = $vault;
        $this->fileRoot = $fileRoot;
        $this->auditModule = 'UniversityCases';
    }

    // ---------------------------------------------------------------- filing

    /**
     * Office: {type_id, category_id?, subject, details, incident_date?, received_on?, channel, external_ref?, related_case_id?, complainants: [party], respondents: [party]}.
     * Self ("My cases"): {type_id, category_id?, subject, details, incident_date?, related_case_id?, respondents: [party]}; the actor is the complainant.
     * party: {party_kind: student|staff|external|unit, student_id | staff_id | org_unit_id | ext_name, ext_contact?, ext_address?}
     */
    public function file(array $actor, array $input, bool $self): array
    {
        $this->assertCaseReady($actor, $self);
        if (!$self) {
            $this->assertCaseOffice($actor);
        } elseif (!empty($actor['is_admin'])) {
            throw new UniversityException(403, 'The administrator login enters complaints for others through the office screen.', 'FORBIDDEN');
        }
        $b = $actor['branch_id'];
        $today = ($this->today)();
        $errors = [];
        $tid = self::id($input['type_id'] ?? null);
        $type = $tid === null ? null : $this->model->type($b, $tid);
        if ($type === null || (int) $type['is_active'] !== 1) {
            throw UniversityException::validation(['type_id' => 'Choose an active case type.']);
        }
        $categoryId = null;
        if (!empty($input['category_id'])) {
            $categoryId = self::id($input['category_id']);
            $cat = $categoryId === null ? null : $this->model->row(UniversityCaseModel::CATEGORIES, ['id' => $categoryId, 'type_id' => (int) $type['id'], 'is_active' => 1]);
            if ($cat === null) {
                $errors['category_id'] = 'Choose a category of this case type.';
            }
        }
        $subject = $this->text($input['subject'] ?? null, 200, 'subject', $errors, true, 'Subject');
        $details = self::longText($input['details'] ?? null, 60000, 'details', $errors, true, 'Details');
        $received = $self ? $today : $this->date($input['received_on'] ?? $today, 'received_on', $errors, true, 'Received on');
        $incident = $this->date($input['incident_date'] ?? null, 'incident_date', $errors, false, 'Incident date');
        if ($received !== null && $received > $today) {
            $errors['received_on'] = 'Received on cannot be in the future.';
        }
        if ($incident !== null && $received !== null && $incident > $received) {
            $errors['incident_date'] = 'The incident date cannot be after the complaint was received.';
        }
        $channel = $self ? 'portal' : $this->choice($input['channel'] ?? null, self::CHANNELS, 'channel', $errors, null, 'Channel');
        $externalRef = $self ? null : $this->text($input['external_ref'] ?? null, 100, 'external_ref', $errors, false, 'External reference');
        $related = null;
        if (!empty($input['related_case_id'])) {
            $related = self::id($input['related_case_id']);
            if ($related === null || $this->model->caseRow($b, $related) === null) {
                $errors['related_case_id'] = 'Unknown earlier case.';
            }
        }
        $complainantKinds = explode(',', (string) $type['complainant_kinds']);
        if ($self) {
            $kind = self::isStudent($actor) ? 'student' : 'staff';
            if ((int) $type['allows_self_filing'] !== 1 || !in_array($kind, $complainantKinds, true)) {
                throw UniversityException::conflict('Complaints of this type are taken by the grievance office, not online.', 'SELF_FILING_CLOSED');
            }
            $complainants = [$kind === 'student' ? ['party_kind' => 'student', 'student_id' => (int) $actor['id']] : ['party_kind' => 'staff', 'staff_id' => (int) $actor['id']]];
        } else {
            $complainants = $this->parties($b, $input['complainants'] ?? null, 'complainants', $complainantKinds, $errors, true);
        }
        $respondents = $this->parties($b, $input['respondents'] ?? [], 'respondents', explode(',', (string) $type['respondent_kinds']), $errors, false);
        foreach ($respondents as $i => $r) {
            foreach ($complainants as $c) {
                if (self::samePerson($c, $r)) {
                    $errors["respondents.$i"] = 'A complainant cannot also be a respondent.';
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->assertKeyFor($type);
        $first = $complainants[0];
        $unit = $first['party_kind'] === 'student' ? $this->model->studentUnit($b, (int) $first['student_id'])
            : ($first['party_kind'] === 'staff' ? $this->model->staffUnit($b, (int) $first['staff_id'], $today) : null);
        $body = $this->model->body($b, $this->routeBody($type, $unit));
        $this->assertBodyCanHandle($body);
        $id = $this->model->transaction(function () use ($actor, $type, $body, $categoryId, $subject, $details, $incident, $received, $channel, $externalRef, $related,
            $complainants, $respondents, $self) {
            $type = $this->model->type((int) $type['fk_branchID'], (int) $type['id'], true);
            $no = $this->takeCaseNo($type);
            [$stored, $enc] = $this->seal(['confidentiality' => $type['confidentiality']], $details);
            $due = self::addDays($received, (int) $type['ack_days']);
            $id = $this->model->insert(UniversityCaseModel::CASES, ['fk_branchID' => (int) $type['fk_branchID'], 'type_id' => (int) $type['id'], 'case_no' => $no,
                'category_id' => $categoryId, 'body_id' => (int) $body['id'], 'subject' => $subject, 'details' => $stored, 'is_encrypted' => $enc, 'incident_date' => $incident,
                'received_on' => $received, 'channel' => $channel, 'external_ref' => $externalRef, 'on_behalf' => $self ? 0 : 1, 'filed_by' => (int) $actor['id'],
                'filed_by_type' => self::actorType($actor), 'related_case_id' => $related, 'status' => 'received', 'due_on' => $due, 'due_what' => 'acknowledge',
                'created_at' => ($this->now)()]);
            foreach ([['complainant', $complainants], ['respondent', $respondents]] as [$role, $list]) {
                foreach ($list as $p) {
                    $this->model->insert(UniversityCaseModel::PARTIES, $p + ['case_id' => $id, 'role' => $role, 'added_by' => (int) $actor['id'], 'created_at' => ($this->now)()]);
                }
            }
            $this->event($actor, $id, 'filed', null, 'received', 'Case ' . $no . ' received (' . $channel . ') and sent to ' . $body['name'] . '.', null, $due);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['type_id' => (int) $type['id'], 'body_id' => (int) $body['id'], 'channel' => $channel], 'Case filed');
        $this->forgetAccess();

        return $this->detail($actor, $id, false);
    }

    /** Validated party rows for insert. */
    private function parties(int $branchId, $list, string $field, array $kinds, array &$errors, bool $required): array
    {
        if ($list === null || $list === []) {
            if ($required) {
                $errors[$field] = 'Give at least one.';
            }

            return [];
        }
        if (!is_array($list) || !array_is_list($list) || count($list) > 20) {
            $errors[$field] = 'Give a list of up to 20 parties.';

            return [];
        }
        $out = [];
        foreach ($list as $i => $p) {
            $k = "$field.$i";
            $kind = is_array($p) ? ($p['party_kind'] ?? null) : null;
            if (!is_string($kind) || !in_array($kind, $kinds, true)) {
                $errors["$k.party_kind"] = 'Allowed for this case type: ' . implode(', ', $kinds) . '.';
                continue;
            }
            $row = ['party_kind' => $kind];
            switch ($kind) {
                case 'student':
                    $sid = self::id($p['student_id'] ?? null);
                    if ($sid === null || $this->model->studentRow($sid) === null) {
                        $errors["$k.student_id"] = 'Unknown student.';
                        continue 2;
                    }
                    $row['student_id'] = $sid;
                    break;
                case 'staff':
                    $sid = self::id($p['staff_id'] ?? null);
                    if ($sid === null || $this->model->staffRow($branchId, $sid) === null) {
                        $errors["$k.staff_id"] = 'Unknown staff member.';
                        continue 2;
                    }
                    $row['staff_id'] = $sid;
                    break;
                case 'unit':
                    $uid = self::id($p['org_unit_id'] ?? null);
                    if ($uid === null || $this->model->unitRow($branchId, $uid) === null) {
                        $errors["$k.org_unit_id"] = 'Unknown office or department.';
                        continue 2;
                    }
                    $row['org_unit_id'] = $uid;
                    break;
                default:
                    $row['ext_name'] = $this->text($p['ext_name'] ?? null, 150, "$k.ext_name", $errors, true, 'Name');
                    $row['ext_contact'] = $this->text($p['ext_contact'] ?? null, 150, "$k.ext_contact", $errors, false, 'Contact');
                    $row['ext_address'] = $this->text($p['ext_address'] ?? null, 300, "$k.ext_address", $errors, false, 'Address');
            }
            foreach ($out as $o) {
                if (self::samePerson($o, $row)) {
                    $errors[$k] = 'Listed twice.';
                    continue 2;
                }
            }
            $out[] = $row;
        }

        return $out;
    }

    private static function samePerson(array $a, array $b): bool
    {
        if ($a['party_kind'] !== $b['party_kind']) {
            return false;
        }
        foreach (['student_id', 'staff_id', 'org_unit_id'] as $k) {
            if (isset($a[$k], $b[$k])) {
                return (int) $a[$k] === (int) $b[$k];
            }
        }

        return false;
    }

    // ---------------------------------------------------------------- reading

    /** GET one case as the actor may see it; every opening is logged (M18-Q7). */
    public function detail(array $actor, int $id, bool $log = true): array
    {
        $this->assertCaseReady($actor, true);
        [$case, $access] = $this->requireCase($actor, $id);
        if ($log) {
            $this->logAccess($actor, $case, $access, 'case');
        }

        return $this->presentCase($actor, $case, $access);
    }

    /**
     * Register (?type_id, body_id, status, open, overdue, from, to, q): the office sees every case (strict: the register line only); a member of a
     * cell or appellate body its cases; a panel member their panel's cases; the competent authority cases reported to it. Parties use "My cases".
     */
    public function register(array $actor, array $f): array
    {
        $this->assertCaseReady($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $filters = ['open' => !empty($f['open']) && $f['open'] !== '0'];
        foreach (['type_id', 'body_id'] as $k) {
            if (!empty($f[$k])) {
                $filters[$k] = self::id($f[$k]);
            }
        }
        if (!empty($f['status'])) {
            $filters['status'] = $this->choice($f['status'], self::CASE_STATUSES, 'status', $errors, null, 'Status');
        }
        foreach (['from', 'to'] as $k) {
            if (!empty($f[$k])) {
                $filters[$k] = $this->date($f[$k], $k, $errors, false, ucfirst($k));
            }
        }
        if (!empty($f['overdue']) && $f['overdue'] !== '0') {
            $filters['overdue_on'] = ($this->today)();
        }
        if (isset($f['q']) && is_string($f['q'])) {
            $filters['q'] = mb_substr(trim($f['q']), 0, 60);
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if (!$this->isCaseOffice($actor)) {
            $filters['ids'] = $this->candidateIds($actor);
        }
        $out = [];
        foreach ($this->model->cases($b, $filters) as $c) {
            $access = $this->access($actor, $c);
            if (in_array($access['level'], ['none', 'party'], true)) {
                continue;
            }
            $row = $this->presentRegister($c) + ['access' => $access['level'], 'manage' => $access['manage']];
            if ($access['level'] !== 'register') {
                $row['subject'] = $c['subject'];
            }
            $out[] = $row;
        }

        return $out;
    }

    /** Cases a non-office staff member may find in the register: their bodies' cases, panel cases, appeals before their bodies, competent-authority types. */
    private function candidateIds(array $actor): array
    {
        $b = $actor['branch_id'];
        $staffId = (int) $actor['id'];
        $today = ($this->today)();
        $seats = $this->model->seatsOfStaff($b, $staffId, $today);
        $bodyIds = array_values(array_unique(array_map(static fn ($s) => (int) $s['body_id'], $seats)));
        $ids = [];
        foreach ($bodyIds as $bid) {
            foreach ($this->model->cases($b, ['body_id' => $bid]) as $c) {
                $ids[] = (int) $c['id'];
            }
            foreach ($this->model->rows(UniversityCaseModel::APPEALS, ['appellate_body_id' => $bid]) as $a) {
                $ids[] = (int) $a['case_id'];
            }
        }
        $seatIds = array_merge(array_map(static fn ($s) => (int) $s['id'], $seats), $this->model->staffSeatIds($b, $staffId));
        $ids = array_merge($ids, $this->model->panelCaseIds(array_values(array_unique($seatIds))));
        foreach ($this->model->types($b) as $t) {
            if ($t['competent_position_code'] !== null && $this->model->holdsPosition($b, $staffId, (string) $t['competent_position_code'], $today)) {
                foreach ($this->model->cases($b, ['type_id' => (int) $t['id']]) as $c) {
                    $ids[] = (int) $c['id'];
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /** "My cases": cases where the student or staff member is complainant, or respondent once served (M18-Q9). */
    public function mine(array $actor): array
    {
        $this->assertCaseReady($actor, true);
        if (!empty($actor['is_admin'])) {
            throw new UniversityException(403, 'The administrator login has no cases of its own.', 'FORBIDDEN');
        }
        $b = $actor['branch_id'];
        $ids = self::isStudent($actor) ? $this->model->partyCaseIds($b, (int) $actor['id'], null, [])
            : $this->model->partyCaseIds($b, null, (int) $actor['id'], $this->headedUnits($actor));
        $out = [];
        foreach ($this->model->cases($b, ['ids' => $ids]) as $c) {
            $access = $this->access($actor, $c);
            if ($access['level'] !== 'party') {
                continue;
            }
            $out[] = ['id' => (int) $c['id'], 'case_no' => $c['case_no'], 'type' => $c['type_name'], 'body' => $c['body_name'], 'subject' => $c['subject'],
                'status' => $c['status'], 'stage' => $c['stage'], 'received_on' => $c['received_on'], 'due_on' => $c['due_on'], 'my_role' => $access['party_role']];
        }

        return $out;
    }

    /** "My cases / panel": cases where the staff member sits on the inquiry panel (not recused). */
    public function panelCases(array $actor): array
    {
        $this->assertCaseReady($actor);
        if (!empty($actor['is_admin'])) {
            return [];
        }
        $b = $actor['branch_id'];
        $seats = $this->model->seatsOfStaff($b, (int) $actor['id'], ($this->today)());
        $seatIds = array_values(array_unique(array_merge(array_map(static fn ($s) => (int) $s['id'], $seats), $this->model->staffSeatIds($b, (int) $actor['id']))));
        $out = [];
        foreach ($this->model->cases($b, ['ids' => $this->model->panelCaseIds($seatIds)]) as $c) {
            $access = $this->access($actor, $c);
            if ($access['level'] !== 'full' || $access['as'] !== 'panel') {
                continue;
            }
            $out[] = $this->presentRegister($c) + ['subject' => $c['subject'], 'presiding' => $access['presiding'], 'manage' => $access['manage']];
        }

        return $out;
    }

    /** The case's access log: standard types — anyone with full access; strict types — the presiding officer only (M18-Q7). */
    public function accessLog(array $actor, int $id): array
    {
        $this->assertCaseReady($actor);
        [$case, $access] = $this->requireCase($actor, $id);
        $allowed = $case['confidentiality'] === 'strict' ? $access['presiding'] : $access['level'] === 'full';
        if (!$allowed) {
            throw new UniversityException(403, $case['confidentiality'] === 'strict' ? 'Only the presiding officer sees who opened a confidential case.'
                : 'You cannot see who opened this case.', 'FORBIDDEN');
        }
        $staff = $this->model->staffNames(array_map(static fn ($r) => (int) $r['actor_id'], array_filter($this->model->accessLog($id), static fn ($r) => $r['actor_type'] === 'staff')));

        return array_map(static fn ($r) => ['what' => $r['what'], 'ref_id' => self::intOrNull($r['ref_id']), 'access_as' => $r['access_as'], 'actor_type' => $r['actor_type'],
            'actor_id' => (int) $r['actor_id'], 'name' => $r['actor_type'] === 'staff' ? ($staff[(int) $r['actor_id']] ?? null) : null, 'ip' => $r['ip'], 'at' => $r['created_at']],
            $this->model->accessLog($id));
    }

    // ---------------------------------------------------------------- moving and acknowledging

    /** {body_id, reason} — office, before the inquiry starts (M18-Q3). */
    public function move(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor);
        $this->assertCaseOffice($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        $bid = self::id($input['body_id'] ?? null);
        $body = $bid === null ? null : $this->model->body($actor['branch_id'], $bid);
        if ($body === null) {
            $errors['body_id'] = 'Choose a committee or cell.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $body, $reason) {
            [$case] = $this->requireCase($actor, $id, true);
            self::assertStatus($case, ['received', 'acknowledged'], 'move the case');
            if ((int) $case['body_id'] === (int) $body['id']) {
                throw UniversityException::conflict('The case is already with ' . $body['name'] . '.', 'NO_CHANGE');
            }
            $this->assertBodyCanHandle($body);
            if ($this->model->count(UniversityCaseModel::HEARINGS, ['case_id' => (int) $case['id']]) > 0) {
                throw UniversityException::conflict('Hearings are recorded; the case can no longer move.', 'INQUIRY_STARTED');
            }
            $this->model->update(UniversityCaseModel::CASES, ['id' => (int) $case['id']], ['body_id' => (int) $body['id']]);
            if ($case['status'] === 'acknowledged') {
                $this->model->delete(UniversityCaseModel::PANEL, ['case_id' => (int) $case['id'], 'stage' => 'first']);
                $this->createPanel($actor, $case, (int) $body['id'], 'first', ($this->today)());
            }
            $this->event($actor, (int) $case['id'], 'moved', $case['status'], $case['status'], 'Moved from ' . $case['body_name'] . ' to ' . $body['name'] . ': ' . $reason);

            return true;
        });
        $this->forgetAccess();
        $this->log($actor, 'UPDATE', $id, [], ['body_id' => (int) $body['id'], 'reason' => $reason], 'Case moved');

        return $this->detail($actor, $id, false);
    }

    /** {late_reason?} — the cell: checks the filing window, creates the panel, sets the decision deadline (M18-Q4, Q5). */
    public function acknowledge(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor);
        $this->model->transaction(function () use ($actor, $id, $input) {
            [$case] = $this->requireManager($actor, $id);
            self::assertStatus($case, ['received'], 'acknowledge');
            $type = $this->caseType($actor['branch_id'], (int) $case['type_id']);
            $errors = [];
            $late = null;
            if ($type['filing_days'] !== null && $case['incident_date'] !== null) {
                $limit = self::addDays($case['incident_date'], (int) $type['filing_days']);
                if ($case['received_on'] > $limit) {
                    if ($case['received_on'] > self::addDays($limit, (int) $type['filing_extension_days'])) {
                        throw UniversityException::conflict('The complaint came after the filing window and its extension (' . $type['filing_days'] . ' + ' . $type['filing_extension_days']
                            . ' days after the incident). Decide it as not maintainable.', 'FILING_WINDOW_OVER');
                    }
                    $late = $this->text($input['late_reason'] ?? null, 1000, 'late_reason', $errors, true, 'Why the late complaint is admitted');
                }
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $today = ($this->today)();
            $this->createPanel($actor, $case, (int) $case['body_id'], 'first', $today);
            $due = self::addDays($case['received_on'], (int) $type['decision_days']);
            $this->moveTo($actor, $case, 'acknowledged', $due, 'decision', 'acknowledged', $late === null ? 'Acknowledged.' : 'Acknowledged; late complaint admitted: ' . $late,
                ['acknowledged_on' => max($today, $case['received_on']), 'late_reason' => $late]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'acknowledged'], 'Case acknowledged');

        return $this->detail($actor, $id, false);
    }

    /** {role, party_kind, …} — the cell adds a complainant or respondent before the decision. */
    public function addParty(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor);
        $this->model->transaction(function () use ($actor, $id, $input) {
            [$case] = $this->requireManager($actor, $id);
            self::assertStatus($case, self::BEFORE_DECISION, 'add a party');
            $type = $this->caseType($actor['branch_id'], (int) $case['type_id']);
            $errors = [];
            $role = $this->choice($input['role'] ?? null, ['complainant', 'respondent'], 'role', $errors, null, 'Role');
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $kinds = explode(',', (string) ($role === 'complainant' ? $type['complainant_kinds'] : $type['respondent_kinds']));
            $rows = $this->parties($actor['branch_id'], [$input], 'party', $kinds, $errors, true);
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            foreach ($this->model->parties((int) $case['id']) as $p) {
                if (self::samePerson($p, $rows[0])) {
                    throw UniversityException::conflict('This person is already a party.', 'DUPLICATE');
                }
            }
            $pid = $this->model->insert(UniversityCaseModel::PARTIES, $rows[0] + ['case_id' => (int) $case['id'], 'role' => $role, 'added_by' => (int) $actor['id'],
                'created_at' => ($this->now)()]);
            $party = $this->model->row(UniversityCaseModel::PARTIES, ['id' => $pid]);
            // A panel member who becomes a party is recused at once.
            foreach ($this->model->panel((int) $case['id']) as $row) {
                if ($row['recused_on'] === null && (($party['staff_id'] !== null && $this->staffInSeat((int) $party['staff_id'], $row))
                    || ($party['student_id'] !== null && $row['seat_kind'] === 'student' && (int) $row['student_id'] === (int) $party['student_id']))) {
                    $this->model->update(UniversityCaseModel::PANEL, ['id' => (int) $row['id']], ['recused_on' => ($this->today)(), 'recusal_reason' => 'Party to the case',
                        'role' => $row['role'] === 'presiding' ? 'member' : $row['role']]);
                }
            }
            $this->event($actor, (int) $case['id'], 'party_added', $case['status'], $case['status'], ucfirst($role) . ' added.');

            return true;
        });
        $this->forgetAccess();

        return $this->detail($actor, $id, false);
    }

    /** {due_on, reason} — the cell extends the current deadline (M18-Q10). */
    public function extend(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor);
        $errors = [];
        $due = $this->date($input['due_on'] ?? null, 'due_on', $errors, true, 'New due date');
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $due, $reason) {
            [$case] = $this->requireManager($actor, $id);
            self::assertOpen($case);
            if ($case['due_on'] === null) {
                throw UniversityException::conflict('The case has no deadline to extend.', 'NO_DEADLINE');
            }
            if ($due <= $case['due_on']) {
                throw UniversityException::validation(['due_on' => 'The new date must be after ' . $case['due_on'] . '.']);
            }
            $this->model->update(UniversityCaseModel::CASES, ['id' => (int) $case['id']], ['due_on' => $due]);
            $this->event($actor, (int) $case['id'], 'extended', $case['status'], $case['status'], 'Deadline (' . $case['due_what'] . ') extended: ' . $reason, $case['due_on'], $due);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['due_on' => $due, 'reason' => $reason], 'Case deadline extended');

        return $this->detail($actor, $id, false);
    }

    // ---------------------------------------------------------------- withdrawal, conciliation request, close

    /** Complainant asks to withdraw or for conciliation ("My cases"): {kind: withdraw|conciliation, reason}. */
    public function request(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor, true);
        $errors = [];
        $kind = $this->choice($input['kind'] ?? null, ['withdraw', 'conciliation'], 'kind', $errors, null, 'Request');
        $reason = $this->text($input['reason'] ?? null, 1000, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $kind, $reason) {
            [$case, $access] = $this->requireCase($actor, $id, true);
            if ($access['level'] !== 'party' || $access['party_role'] !== 'complainant') {
                throw new UniversityException(403, 'Only the complainant can ask for this.', 'FORBIDDEN');
            }
            self::assertStatus($case, self::BEFORE_DECISION, 'ask for this');
            $type = $this->caseType($actor['branch_id'], (int) $case['type_id']);
            if ($kind === 'conciliation' && (int) $type['allows_conciliation'] !== 1) {
                throw UniversityException::conflict('Conciliation is not available for this kind of complaint.', 'NOT_ALLOWED');
            }
            $col = $kind === 'withdraw' ? 'withdraw_requested_on' : 'conciliation_requested_on';
            if ($case[$col] !== null) {
                throw UniversityException::conflict('You have already asked for this.', 'DUPLICATE');
            }
            $this->model->update(UniversityCaseModel::CASES, ['id' => (int) $case['id']], [$col => ($this->today)()]);
            [$text, $enc] = $this->seal($case, ($kind === 'withdraw' ? 'Request to withdraw the complaint: ' : 'Request for conciliation: ') . $reason);
            $this->model->insert(UniversityCaseModel::STATEMENTS, ['case_id' => (int) $case['id'], 'stage' => $case['stage'], 'party_id' => $access['party_ids'][0],
                'kind' => 'submission', 'body' => $text, 'is_encrypted' => $enc, 'via' => 'portal', 'submitted_by' => (int) $actor['id'],
                'submitted_by_type' => self::actorType($actor), 'created_at' => ($this->now)()]);
            $this->event($actor, (int) $case['id'], $kind . '_requested', $case['status'], $case['status'], null);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['request' => $kind], 'Case request by complainant');

        return $this->detail($actor, $id, false);
    }

    /** {accept: bool, note} — the cell accepts a withdrawal (case withdrawn) or continues on its own (M18-Q5). */
    public function decideWithdrawal(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor);
        $errors = [];
        $note = $this->text($input['note'] ?? null, 2000, 'note', $errors, true, 'Note');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $accept = self::flag($input['accept'] ?? 0) === 1;
        $this->model->transaction(function () use ($actor, $id, $accept, $note) {
            [$case] = $this->requireManager($actor, $id);
            self::assertStatus($case, self::BEFORE_DECISION, 'decide the withdrawal');
            if ($case['withdraw_requested_on'] === null) {
                throw UniversityException::conflict('The complainant has not asked to withdraw.', 'NO_REQUEST');
            }
            if (!$accept) {
                $this->model->update(UniversityCaseModel::CASES, ['id' => (int) $case['id']], ['withdraw_requested_on' => null]);
                $this->event($actor, (int) $case['id'], 'withdrawal_refused', $case['status'], $case['status'], 'The cell continues the inquiry: ' . $note);

                return true;
            }
            [$text, $enc] = $this->seal($case, $note);
            $today = ($this->today)();
            $this->model->insert(UniversityCaseModel::DECISIONS, ['case_id' => (int) $case['id'], 'stage' => 'first', 'outcome' => 'withdrawn', 'findings' => $text,
                'is_encrypted' => $enc, 'decided_on' => $today, 'decided_by' => (int) $actor['id'], 'decided_by_type' => self::actorType($actor) === 'admin' ? 'admin' : 'staff']);
            $this->moveTo($actor, $case, 'withdrawn', null, null, 'withdrawn', 'Withdrawal accepted.', ['outcome' => 'withdrawn', 'closed_on' => $today]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['withdrawal' => $accept ? 'accepted' : 'refused'], 'Case withdrawal decided');

        return $this->detail($actor, $id, false);
    }

    /** {note?} — the cell (or, for standard types, the office) closes a finished case (M18-Q6). */
    public function close(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor);
        $errors = [];
        $note = $this->text($input['note'] ?? null, 500, 'note', $errors, false, 'Note');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $note) {
            [$case] = $this->requireManager($actor, $id);
            self::assertOpen($case);
            $type = $this->caseType($actor['branch_id'], (int) $case['type_id']);
            $today = ($this->today)();
            $windowOpen = $case['stage'] === 'first' && $case['appeal_until'] !== null && $today <= $case['appeal_until'];
            $ok = false;
            switch ($case['status']) {
                case 'decided':
                    $d = $this->model->decision((int) $case['id'], 'first');
                    $ok = $d !== null && $d['issued_on'] !== null && !$windowOpen && $type['outcome_mode'] === 'decides';
                    break;
                case 'action_taken':
                    $ok = !$windowOpen;
                    break;
                case 'appeal_decided':
                    $d = $this->model->decision((int) $case['id'], 'appeal');
                    $ok = $d !== null && $d['issued_on'] !== null && ($type['outcome_mode'] === 'decides' || $this->model->actionsTaken((int) $case['id']) !== []);
                    break;
            }
            if (!$ok) {
                throw UniversityException::conflict($windowOpen ? 'The appeal window is open until ' . $case['appeal_until'] . '.'
                    : 'The case can be closed once the decision is issued' . ($type['outcome_mode'] === 'recommends' ? ' and the competent authority has acted' : '') . '.', 'NOT_FINISHED');
            }
            $this->moveTo($actor, $case, 'closed', null, null, 'closed', $note, ['closed_on' => $today, 'close_note' => $note]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'closed'], 'Case closed');

        return $this->detail($actor, $id, false);
    }
}
