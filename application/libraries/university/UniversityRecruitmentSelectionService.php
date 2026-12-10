<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityRecruitmentSupport.php';

/**
 * U11b selection, offer and joining (U11b-Q9, Q10).
 *
 * - Committee per line: staff or external members with roles; conflict of
 *   interest declared by every member. Before a merit list: a chair, enough
 *   external subject experts, the quorum present, and a member for every
 *   group (SC, ST, OBC, women, PwD) a shortlisted candidate belongs to
 *   (409 COMPOSITION) — an administrator may override with a reason.
 * - Marks out of 100 per present, unconflicted member (or one consolidated
 *   sheet). Final = screening % x screening weight + interview x interview
 *   weight. Merit: open seats by overall merit, then each reserved
 *   category's seats from that category; PwD seats filled within the
 *   category; the rest of each category is the wait list.
 * - Merit list -> M4 uni_rec_selection -> published to candidates.
 * - Offer (level, cell, probation, join-by) -> candidate accepts in the
 *   portal -> HR records joining: staff row, payroll row, U11a profile,
 *   appointment entry in the service book, roster point filled.
 */
class UniversityRecruitmentSelectionService
{
    use UniversityFacultySupport;
    use UniversityRecruitmentSupport;

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private ?UniversityWorkflowService $workflow;
    private $sms;
    private $today;
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?UniversityWorkflowService $workflow = null, ?callable $sms = null,
        ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->sms = $sms;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityRecruitment';
    }

    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_rec_selection' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, null, $today, $now))->decideSelection($branchId, $id, $status, $instanceId);
            },
        ];
    }

    // --------------------------------------------------------------- committee

    public function committee(array $actor, int $lineId): array
    {
        $this->assertRecReady($actor);
        $line = $this->requireLine($actor, $lineId);

        return ['line_id' => $lineId, 'members' => array_map([$this, 'presentMember'], $this->members($lineId)), 'composition' => $this->composition($actor['branch_id'], $line)];
    }

    /** HR: {member_kind: staff|external, staff_id | external_name + external_affiliation, role, is_external_expert?, represents?: [sc, st, obc, minority, women, pwd]} */
    public function addMember(array $actor, int $lineId, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $line = $this->requireLine($actor, $lineId);
        $this->assertCommitteeOpen($lineId, $line);
        $errors = [];
        $kind = $this->choice($input['member_kind'] ?? null, ['staff', 'external'], 'member_kind', $errors, null, 'Member kind');
        $row = ['member_kind' => $kind, 'role' => $this->choice($input['role'] ?? null, self::MEMBER_ROLES, 'role', $errors, null, 'Role'),
            'is_external_expert' => $kind === 'external' ? self::flag($input['is_external_expert'] ?? 1) : 0,
            'represents' => $this->represents($input['represents'] ?? [], $errors), 'staff_id' => null, 'external_name' => null, 'external_affiliation' => null];
        if ($kind === 'staff') {
            $staff = ($sid = self::id($input['staff_id'] ?? null)) === null ? null : $this->model->staff($b, $sid);
            $staff === null ? $errors['staff_id'] = 'Choose a staff member.' : $row['staff_id'] = (int) $staff['id'];
        } elseif ($kind === 'external') {
            $row['external_name'] = $this->text($input['external_name'] ?? null, 150, 'external_name', $errors, true, 'Name');
            $row['external_affiliation'] = $this->text($input['external_affiliation'] ?? null, 255, 'external_affiliation', $errors, true, 'Affiliation');
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $lineId, $row) {
            $this->model->lockRecSettings($b);
            if ($row['role'] === 'chair' && $this->model->count(UniversityRecruitmentModel::MEMBERS, ['line_id' => $lineId, 'role' => 'chair']) > 0) {
                throw UniversityException::conflict('The committee has a chair already.', 'CHAIR_EXISTS');
            }
            $dup = $row['member_kind'] === 'staff' ? $this->model->row(UniversityRecruitmentModel::MEMBERS, ['line_id' => $lineId, 'staff_id' => $row['staff_id']])
                : $this->model->row(UniversityRecruitmentModel::MEMBERS, ['line_id' => $lineId, 'member_kind' => 'external', 'external_name' => $row['external_name']]);
            if ($dup !== null) {
                throw UniversityException::conflict('This member is on the committee already.', 'MEMBER_EXISTS');
            }

            return $this->model->insert(UniversityRecruitmentModel::MEMBERS, $row + ['line_id' => $lineId, 'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['line_id' => $lineId], 'Selection committee member added');

        return $this->committee($actor, $lineId);
    }

    /** HR: removes a member who has entered no marks. */
    public function removeMember(array $actor, int $lineId, int $memberId): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $line = $this->requireLine($actor, $lineId);
        $this->assertCommitteeOpen($lineId, $line);
        $this->model->transaction(function () use ($actor, $lineId, $memberId) {
            $this->model->lockRecSettings($actor['branch_id']);
            $m = $this->model->row(UniversityRecruitmentModel::MEMBERS, ['id' => $memberId, 'line_id' => $lineId], true);
            if ($m === null) {
                throw UniversityException::notFound('Member not found.');
            }
            if ($this->model->count(UniversityRecruitmentModel::INTERVIEW_SCORES, ['member_id' => $memberId]) > 0) {
                throw UniversityException::conflict('This member has entered marks.', 'MEMBER_HAS_MARKS');
            }
            $this->model->delete(UniversityRecruitmentModel::MEMBERS, ['id' => $memberId]);
        });
        $this->log($actor, 'DELETE', $memberId, ['line_id' => $lineId], [], 'Selection committee member removed');

        return $this->committee($actor, $lineId);
    }

    /**
     * {conflict: bool, remarks?} The member's conflict-of-interest declaration (a relative or close associate among the candidates). Staff members
     * declare for themselves; HR records it for external members. A conflicted member gives no marks and does not count for the quorum.
     */
    public function declareConflict(array $actor, int $lineId, int $memberId, array $input): array
    {
        $this->assertRecReady($actor);
        $line = $this->requireLine($actor, $lineId);
        $this->assertCommitteeOpen($lineId, $line);
        $m = $this->model->row(UniversityRecruitmentModel::MEMBERS, ['id' => $memberId, 'line_id' => $lineId]);
        if ($m === null) {
            throw UniversityException::notFound('Member not found.');
        }
        $self = $m['member_kind'] === 'staff' && empty($actor['is_admin']) && (int) $m['staff_id'] === (int) $actor['id'];
        if (!$self && !($this->isHr($actor) && $m['member_kind'] === 'external')) {
            throw new UniversityException(403, 'Staff members declare for themselves; HR records the declaration of external members.', 'FORBIDDEN');
        }
        $errors = [];
        if (!array_key_exists('conflict', $input)) {
            $errors['conflict'] = 'Say whether there is a conflict of interest.';
        }
        $conflict = self::flag($input['conflict'] ?? 0);
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, $conflict === 1, 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $memberId, $conflict, $remarks) {
            $this->model->lockRecSettings($actor['branch_id']);
            if ($conflict === 1 && $this->model->count(UniversityRecruitmentModel::INTERVIEW_SCORES, ['member_id' => $memberId]) > 0) {
                throw UniversityException::conflict('This member has entered marks; HR removes them first.', 'MEMBER_HAS_MARKS');
            }
            $this->model->update(UniversityRecruitmentModel::MEMBERS, ['id' => $memberId], ['coi_declared' => 1, 'coi_conflict' => $conflict, 'coi_remarks' => $remarks]);
        });
        $this->log($actor, 'UPDATE', $memberId, [], ['coi_conflict' => $conflict], 'Conflict of interest declared');

        return $this->committee($actor, $lineId);
    }

    /** HR: {members?: [{member_id, present}], candidates?: [{application_id, attended}]} */
    public function attendance(array $actor, int $lineId, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $line = $this->requireLine($actor, $lineId);
        if ($line['stage'] !== 'shortlisted') {
            throw UniversityException::conflict('Attendance is taken at the interviews of a shortlisted line.', 'INVALID_STAGE');
        }
        $errors = [];
        $members = [];
        foreach (is_array($input['members'] ?? null) ? array_values($input['members']) : [] as $i => $m) {
            $id = self::id(is_array($m) ? ($m['member_id'] ?? null) : null);
            if ($id === null || $this->model->row(UniversityRecruitmentModel::MEMBERS, ['id' => $id, 'line_id' => $lineId]) === null) {
                $errors["members.$i.member_id"] = 'Choose a member of this committee.';
                continue;
            }
            $members[$id] = self::flag($m['present'] ?? 0);
        }
        $cands = [];
        foreach (is_array($input['candidates'] ?? null) ? array_values($input['candidates']) : [] as $i => $c) {
            $id = self::id(is_array($c) ? ($c['application_id'] ?? null) : null);
            if ($id === null || $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => $id, 'line_id' => $lineId, 'status' => 'shortlisted']) === null) {
                $errors["candidates.$i.application_id"] = 'Choose a shortlisted application of this line.';
                continue;
            }
            $cands[$id] = self::flag($c['attended'] ?? 0);
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $members, $cands) {
            $this->model->lockRecSettings($actor['branch_id']);
            foreach ($members as $id => $present) {
                $this->model->update(UniversityRecruitmentModel::MEMBERS, ['id' => $id], ['present' => $present]);
            }
            foreach ($cands as $id => $attended) {
                $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => $id], ['attended' => $attended]);
            }
        });
        $this->log($actor, 'UPDATE', $lineId, [], ['members' => $members, 'candidates' => $cands], 'Interview attendance recorded');

        return $this->committee($actor, $lineId);
    }

    /**
     * {marks: [{application_id, member_id? (null: one consolidated sheet), marks (0-100), remarks?}]} HR for anyone; a staff member for their own member id.
     * Only attended candidates; only present members without a conflict.
     */
    public function enterMarks(array $actor, int $lineId, array $input): array
    {
        $this->assertRecReady($actor);
        $line = $this->requireLine($actor, $lineId);
        if ($line['stage'] !== 'shortlisted') {
            throw UniversityException::conflict('Marks are entered for a shortlisted line before its merit list.', 'INVALID_STAGE');
        }
        $hr = $this->isHr($actor);
        $errors = [];
        $rows = [];
        foreach (is_array($input['marks'] ?? null) ? array_values($input['marks']) : [] as $i => $m) {
            $m = is_array($m) ? $m : [];
            $appId = self::id($m['application_id'] ?? null);
            $a = $appId === null ? null : $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => $appId, 'line_id' => $lineId, 'status' => 'shortlisted']);
            if ($a === null || (int) $a['attended'] !== 1) {
                $errors["marks.$i.application_id"] = 'Choose a shortlisted candidate of this line who attended.';
                continue;
            }
            $memberId = self::id($m['member_id'] ?? null);
            if ($memberId === null) {
                if (!$hr) {
                    $errors["marks.$i.member_id"] = 'Give your member id.';
                    continue;
                }
            } else {
                $member = $this->model->row(UniversityRecruitmentModel::MEMBERS, ['id' => $memberId, 'line_id' => $lineId]);
                if ($member === null || (int) $member['present'] !== 1 || (int) $member['coi_conflict'] === 1 || (int) $member['coi_declared'] !== 1) {
                    $errors["marks.$i.member_id"] = 'Marks come from a present member who has declared no conflict of interest.';
                    continue;
                }
                if (!$hr && !($member['member_kind'] === 'staff' && (int) $member['staff_id'] === (int) $actor['id'] && empty($actor['is_admin']))) {
                    $errors["marks.$i.member_id"] = 'You can enter only your own marks.';
                    continue;
                }
            }
            $marks = $this->decimal($m['marks'] ?? null, 2, '100', "marks.$i.marks", $errors, true, 'Marks');
            $rows[] = ['application_id' => $appId, 'member_id' => $memberId, 'marks' => $marks, 'remarks' => $this->text($m['remarks'] ?? null, 500, "marks.$i.remarks", $errors, false, 'Remarks')];
        }
        if ($rows === [] && $errors === []) {
            $errors['marks'] = 'Send the marks.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $rows) {
            $this->model->lockRecSettings($actor['branch_id']);
            foreach ($rows as $r) {
                $where = ['application_id' => $r['application_id']] + ($r['member_id'] === null ? [] : ['member_id' => $r['member_id']]);
                $r['member_id'] === null ? $this->model->deleteSheet($r['application_id']) : $this->model->delete(UniversityRecruitmentModel::INTERVIEW_SCORES, $where);
                $this->model->insert(UniversityRecruitmentModel::INTERVIEW_SCORES, $r + ['entered_by' => (int) $actor['id'], 'entered_at' => ($this->now)()]);
            }
        });
        $this->log($actor, 'UPDATE', $lineId, [], ['marks' => count($rows)], 'Interview marks entered');

        return ['line_id' => $lineId, 'entered' => count($rows)];
    }

    // ------------------------------------------------------------------- merit

    /**
     * HR: computes interview and final scores and the merit list (draft), replacing a draft or rejected one. {override_reason?} lets an
     * administrator go ahead although the committee composition check fails (recorded on the selection).
     */
    public function computeMerit(array $actor, int $lineId, array $input = []): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $line = $this->requireLine($actor, $lineId);
        if (!in_array($line['stage'], ['shortlisted', 'selection'], true)) {
            throw UniversityException::conflict('The merit list is made after shortlisting and interviews.', 'INVALID_STAGE');
        }
        $composition = $this->composition($b, $line);
        $override = null;
        if ($composition['problems'] !== []) {
            $errors = [];
            $override = !empty($actor['is_admin']) ? $this->text($input['override_reason'] ?? null, 500, 'override_reason', $errors, false, 'Override reason') : null;
            if ($override === null) {
                throw UniversityException::conflict('Selection committee: ' . implode(' ', $composition['problems']), 'COMPOSITION');
            }
        }
        $items = json_decode((string) $line['scheme_snapshot'], true) ?: [];
        $schemeMax = array_sum(array_map(static fn ($i) => self::scaled((string) $i['max_points'], 2), $items));
        $sw = self::scaled((string) $line['screening_weight'], 2);
        $iw = self::scaled((string) $line['interview_weight'], 2);
        $apps = $this->model->rows(UniversityRecruitmentModel::APPLICATIONS, ['line_id' => $lineId, 'status' => 'shortlisted']);
        $present = [];
        foreach ($this->members($lineId) as $m) {
            if ((int) $m['present'] === 1 && (int) $m['coi_conflict'] === 0) {
                $present[(int) $m['id']] = true;
            }
        }
        $marks = $this->model->interviewMarks(array_map(static fn ($a) => (int) $a['id'], $apps));
        $scored = [];
        $missing = [];
        foreach ($apps as $a) {
            if ((int) $a['attended'] !== 1) {
                continue;
            }
            $sheet = array_values(array_filter($marks[(int) $a['id']] ?? [], static fn ($m) => $m['member_id'] === null));
            $byMember = array_values(array_filter($marks[(int) $a['id']] ?? [], static fn ($m) => $m['member_id'] !== null && isset($present[(int) $m['member_id']])));
            if ($sheet !== []) {
                $interview = self::scaled((string) $sheet[0]['marks'], 2);
            } elseif ($byMember !== [] && count($byMember) === count($present)) {
                $interview = intdiv(array_sum(array_map(static fn ($m) => self::scaled((string) $m['marks'], 2), $byMember)) + intdiv(count($byMember), 2), count($byMember));
            } else {
                $missing[] = $a['application_no'];
                continue;
            }
            $screenPct = $schemeMax > 0 && $a['screening_score'] !== null ? intdiv(self::scaled((string) $a['screening_score'], 2) * 10000 + intdiv($schemeMax, 2), $schemeMax) : 0;
            $final = intdiv($screenPct * $sw + $interview * $iw + 5000, 10000);
            $scored[] = $a + ['_interview' => $interview, '_final' => $final];
        }
        if ($missing !== []) {
            throw UniversityException::conflict('Interview marks are missing for: ' . implode(', ', $missing) . ' (every present member, or one consolidated sheet).', 'MARKS_MISSING');
        }
        $merit = $this->allocate($b, $lineId, $scored);
        $id = $this->model->transaction(function () use ($actor, $b, $lineId, $apps, $scored, $merit, $override) {
            $this->model->lockRecSettings($b);
            $sel = $this->model->row(UniversityRecruitmentModel::SELECTIONS, ['line_id' => $lineId], true);
            if ($sel !== null && !in_array($sel['status'], ['draft', 'rejected'], true)) {
                throw UniversityException::conflict('The merit list is ' . $sel['status'] . '.', 'INVALID_STATUS');
            }
            foreach ($apps as $a) {
                $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => (int) $a['id']], ['interview_score' => null, 'final_score' => null]);
            }
            foreach ($scored as $a) {
                $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => (int) $a['id']], ['interview_score' => self::hundredths($a['_interview']), 'final_score' => self::hundredths($a['_final'])]);
            }
            if ($sel === null) {
                $id = $this->model->insert(UniversityRecruitmentModel::SELECTIONS, ['fk_branchID' => $b, 'line_id' => $lineId, 'status' => 'draft', 'composition_override' => $override, 'created_by' => (int) $actor['id']]);
            } else {
                $id = (int) $sel['id'];
                $this->model->delete(UniversityRecruitmentModel::MERIT, ['selection_id' => $id]);
                $this->model->update(UniversityRecruitmentModel::SELECTIONS, ['id' => $id], ['status' => 'draft', 'composition_override' => $override]);
            }
            foreach ($merit as $m) {
                $this->model->insert(UniversityRecruitmentModel::MERIT, $m + ['selection_id' => $id]);
            }
            $this->model->update(UniversityRecruitmentModel::LINES, ['id' => $lineId], ['stage' => 'selection']);

            return $id;
        });
        $this->log($actor, 'UPDATE', $id, [], ['line_id' => $lineId, 'entries' => count($merit), 'override' => $override], 'Merit list made');

        return $this->selection($actor, $lineId);
    }

    public function selection(array $actor, int $lineId): array
    {
        $this->assertRecReady($actor);
        $line = $this->requireLine($actor, $lineId);
        $sel = $this->model->row(UniversityRecruitmentModel::SELECTIONS, ['line_id' => $lineId]);
        if ($sel === null) {
            throw UniversityException::notFound('This line has no merit list yet.');
        }
        $cats = $this->categoryMap($actor['branch_id']);
        $apps = [];
        foreach ($this->model->applications($actor['branch_id'], ['line_id' => $lineId]) as $a) {
            $apps[(int) $a['id']] = $a;
        }
        $offers = [];
        foreach ($this->model->offers($actor['branch_id'], ['line_id' => $lineId]) as $o) {
            $offers[(int) $o['merit_entry_id']][] = ['id' => (int) $o['id'], 'letter_no' => $o['letter_no'], 'status' => $o['status'], 'join_by' => $o['join_by'],
                'staff_id' => $o['staff_id'] === null ? null : (int) $o['staff_id']];
        }

        return ['id' => (int) $sel['id'], 'line_id' => $lineId, 'stage' => $line['stage'], 'status' => $sel['status'], 'waitlist_until' => $sel['waitlist_until'],
            'composition_override' => $sel['composition_override'], 'workflow_instance_id' => $sel['workflow_instance_id'] === null ? null : (int) $sel['workflow_instance_id'],
            'published_at' => $sel['published_at'],
            'entries' => array_map(static fn ($m) => ['id' => (int) $m['id'], 'application_id' => (int) $m['application_id'], 'application_no' => $apps[(int) $m['application_id']]['application_no'] ?? null,
                'candidate_name' => $apps[(int) $m['application_id']]['candidate_name'] ?? null, 'claimed_category' => $apps[(int) $m['application_id']]['category_code'] ?? null,
                'is_pwd' => (int) ($apps[(int) $m['application_id']]['is_pwd'] ?? 0) === 1, 'seat_category' => $cats[(int) $m['category_id']]['code'] ?? null, 'list_kind' => $m['list_kind'],
                'rank_no' => (int) $m['rank_no'], 'final_score' => $m['final_score'], 'roster_point_id' => $m['roster_point_id'] === null ? null : (int) $m['roster_point_id'],
                'offers' => $offers[(int) $m['id']] ?? []], $this->model->rows(UniversityRecruitmentModel::MERIT, ['selection_id' => (int) $sel['id']], "list_kind = 'wait', category_id ASC, rank_no ASC"))];
    }

    /** HR: draft (or returned) merit list -> M4 uni_rec_selection. */
    public function submitSelection(array $actor, int $lineId): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        if ($this->workflow === null) {
            throw new RuntimeException('Workflow engine not configured.');
        }
        $line = $this->requireLine($actor, $lineId);
        $this->model->transaction(function () use ($actor, $lineId, $line) {
            $this->model->lockRecSettings($actor['branch_id']);
            $sel = $this->model->row(UniversityRecruitmentModel::SELECTIONS, ['line_id' => $lineId], true);
            if ($sel === null || $sel['status'] !== 'draft') {
                throw UniversityException::conflict('Make the merit list first (only a draft is sent for approval).', 'INVALID_STATUS');
            }
            if ($sel['workflow_instance_id'] !== null && ($this->workflow->instanceDetail($actor, (int) $sel['workflow_instance_id'])['status'] ?? null) === 'returned') {
                $this->workflow->resubmit($actor, (int) $sel['workflow_instance_id'], []);
                $this->model->update(UniversityRecruitmentModel::SELECTIONS, ['id' => (int) $sel['id']], ['status' => 'in_approval']);

                return;
            }
            $i = $this->workflow->submit($actor, ['document_type' => 'uni_rec_selection', 'document_id' => (int) $sel['id'], 'org_unit_id' => (int) $line['org_unit_id'],
                'document_ref' => mb_substr($line['advert']['advert_no'] . ' line ' . $line['line_no'], 0, 60)], true);
            $this->model->update(UniversityRecruitmentModel::SELECTIONS, ['id' => (int) $sel['id']], ['status' => 'in_approval', 'workflow_instance_id' => (int) $i['id']]);
        });
        $this->log($actor, 'UPDATE', $lineId, ['status' => 'draft'], ['status' => 'in_approval'], 'Merit list sent for approval');

        return $this->selection($actor, $lineId);
    }

    public function decideSelection(int $branchId, int $id, string $status, int $instanceId): void
    {
        $s = $this->model->lockRecSettings($branchId);
        $sel = $this->model->row(UniversityRecruitmentModel::SELECTIONS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($sel === null || $sel['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->update(UniversityRecruitmentModel::SELECTIONS, ['id' => $id], ['status' => $status === 'rejected' ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId]);

            return;
        }
        $kinds = [];
        foreach ($this->model->rows(UniversityRecruitmentModel::MERIT, ['selection_id' => $id]) as $m) {
            $kinds[(int) $m['application_id']] = $m['list_kind'];
        }
        foreach ($this->model->rows(UniversityRecruitmentModel::APPLICATIONS, ['line_id' => (int) $sel['line_id'], 'status' => 'shortlisted']) as $a) {
            $kind = $kinds[(int) $a['id']] ?? null;
            $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => (int) $a['id']], ['status' => $kind === 'select' ? 'selected' : ($kind === 'wait' ? 'waitlisted' : 'not_selected')]);
        }
        $this->model->update(UniversityRecruitmentModel::SELECTIONS, ['id' => $id], ['status' => 'approved', 'workflow_instance_id' => $instanceId, 'decided_at' => ($this->now)(),
            'waitlist_until' => self::addMonths(($this->today)(), (int) ($s['waitlist_months'] ?? 12))]);
    }

    /** HR: approved -> published; candidates see their result and score sheet (SMS). */
    public function publishSelection(array $actor, int $lineId): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $this->requireLine($actor, $lineId);
        $this->model->transaction(function () use ($b, $lineId) {
            $this->model->lockRecSettings($b);
            $sel = $this->model->row(UniversityRecruitmentModel::SELECTIONS, ['line_id' => $lineId], true);
            if ($sel === null || $sel['status'] !== 'approved') {
                throw UniversityException::conflict('Only an approved merit list is published.', 'INVALID_STATUS');
            }
            $this->model->update(UniversityRecruitmentModel::SELECTIONS, ['id' => (int) $sel['id']], ['status' => 'published', 'published_at' => ($this->now)()]);
        });
        $this->log($actor, 'UPDATE', $lineId, ['status' => 'approved'], ['status' => 'published'], 'Recruitment result published');
        foreach ($this->model->applications($b, ['line_id' => $lineId, 'statuses' => ['selected', 'waitlisted', 'not_selected']]) as $a) {
            $this->sendSms($b, (string) $a['mobile'], 'Result of ' . $a['application_no'] . ' is published. See the recruitment portal.');
        }

        return $this->selection($actor, $lineId);
    }

    // ------------------------------------------------------------------ offers

    /** Filters: status, line_id. HR. */
    public function offers(array $actor, array $filters = []): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $f = [];
        if (in_array($filters['status'] ?? null, ['issued', 'accepted', 'declined', 'lapsed', 'joined', 'withdrawn'], true)) {
            $f['status'] = $filters['status'];
        }
        if (($l = self::id($filters['line_id'] ?? null)) !== null) {
            $f['line_id'] = $l;
        }

        return array_map([$this, 'presentOffer'], $this->model->offers($actor['branch_id'], $f));
    }

    /**
     * HR: {merit_entry_id, letter_no, join_by, issued_on?, cell_no? (default the level's first), cell_reason? (required above the first cell), basic_pay? (lines without a
     * pay level), probation_months? (default 12), remarks?} A select-list entry, or a wait-list entry (while the wait list is valid) when an offer of its category lapsed or was declined.
     */
    public function issueOffer(array $actor, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $entryId = self::id($input['merit_entry_id'] ?? null);
        $letter = $this->text($input['letter_no'] ?? null, 60, 'letter_no', $errors, true, 'Letter number');
        $issued = $this->date($input['issued_on'] ?? ($this->today)(), 'issued_on', $errors, true, 'Issued on');
        $joinBy = $this->date($input['join_by'] ?? null, 'join_by', $errors, true, 'Join by');
        $probation = $this->intIn($input['probation_months'] ?? null, 0, 36, 'probation_months', $errors, 'Probation months', 12);
        $cellNo = $this->intIn($input['cell_no'] ?? null, 1, 60, 'cell_no', $errors, 'Cell', 1);
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks');
        if ($joinBy !== null && $issued !== null && $joinBy < $issued) {
            $errors['join_by'] = 'Join-by is on or after the issue date.';
        }
        $entry = $entryId === null ? null : $this->model->row(UniversityRecruitmentModel::MERIT, ['id' => $entryId]);
        $sel = $entry === null ? null : $this->model->row(UniversityRecruitmentModel::SELECTIONS, ['id' => (int) $entry['selection_id'], 'fk_branchID' => $b]);
        if ($sel === null) {
            $errors['merit_entry_id'] = 'Choose an entry of a merit list.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $line = $this->requireLine($actor, (int) $sel['line_id']);
        $level = $line['level_id'] === null ? null : $this->levelRow($b, (int) $line['level_id']);
        $cell = null;
        $basic = null;
        if ($level !== null) {
            $cell = $this->model->cellByNo((int) $level['id'], $cellNo);
            if ($cell === null) {
                throw UniversityException::validation(['cell_no' => 'Level ' . $level['code'] . ' has no cell ' . $cellNo . '.']);
            }
            $basic = self::dbPaise($cell['amount']);
            if ($cellNo > 1 && $this->text($input['cell_reason'] ?? null, 500, 'cell_reason', $errors, true, 'Reason for the higher cell') === null) {
                throw UniversityException::validation($errors);
            }
        } else {
            $basic = self::paise($input['basic_pay'] ?? null);
            if ($basic === null || $basic <= 0) {
                throw UniversityException::validation(['basic_pay' => 'This post has no pay level: give the basic (consolidated) pay.']);
            }
        }
        $cellReason = $cellNo > 1 ? mb_substr(trim((string) $input['cell_reason']), 0, 500) : null;
        $id = $this->model->transaction(function () use ($actor, $b, $entry, $sel, $line, $letter, $issued, $joinBy, $probation, $level, $cell, $basic, $cellReason, $remarks) {
            $this->model->lockRecSettings($b);
            $sel = $this->model->row(UniversityRecruitmentModel::SELECTIONS, ['id' => (int) $sel['id']], true);
            if ($sel['status'] !== 'published') {
                throw UniversityException::conflict('Offers are issued after the result is published.', 'INVALID_STATUS');
            }
            if ($this->model->row(UniversityRecruitmentModel::OFFERS, ['fk_branchID' => $b, 'letter_no' => $letter]) !== null) {
                throw UniversityException::validation(['letter_no' => 'This letter number is used already.']);
            }
            foreach ($this->model->rows(UniversityRecruitmentModel::OFFERS, ['merit_entry_id' => (int) $entry['id']]) as $o) {
                if (in_array($o['status'], ['issued', 'accepted', 'joined'], true)) {
                    throw UniversityException::conflict('This candidate has an offer already.', 'OFFER_EXISTS');
                }
                throw UniversityException::conflict('This candidate\'s offer was ' . $o['status'] . '; offer the seat to the next on the wait list.', 'OFFER_CLOSED');
            }
            $pointId = $entry['roster_point_id'] === null ? null : (int) $entry['roster_point_id'];
            if ($entry['list_kind'] === 'wait') {
                if ($sel['waitlist_until'] !== null && ($this->today)() > $sel['waitlist_until']) {
                    throw UniversityException::conflict('The wait list expired on ' . $sel['waitlist_until'] . '.', 'WAITLIST_EXPIRED');
                }
                $freed = $this->freedSeat((int) $sel['id'], (int) $entry['category_id']);
                if ($freed === null) {
                    throw UniversityException::conflict('No seat of this category is free: a wait-listed candidate is offered a seat when an offer of the same category lapses or is declined.', 'NO_FREE_SEAT');
                }
                foreach ($this->model->rows(UniversityRecruitmentModel::MERIT, ['selection_id' => (int) $sel['id'], 'category_id' => (int) $entry['category_id'], 'list_kind' => 'wait'], 'rank_no ASC') as $w) {
                    if ((int) $w['rank_no'] >= (int) $entry['rank_no']) {
                        break;
                    }
                    if ($this->model->count(UniversityRecruitmentModel::OFFERS, ['merit_entry_id' => (int) $w['id']]) === 0) {
                        throw UniversityException::conflict('Offer the wait list in order: rank ' . $w['rank_no'] . ' comes first.', 'WAITLIST_ORDER');
                    }
                }
                $pointId = $freed === 0 ? null : $freed;
            }

            return $this->model->insert(UniversityRecruitmentModel::OFFERS, ['fk_branchID' => $b, 'application_id' => (int) $entry['application_id'], 'merit_entry_id' => (int) $entry['id'],
                'roster_point_id' => $pointId, 'letter_no' => $letter, 'issued_on' => $issued, 'level_id' => $level === null ? null : (int) $level['id'], 'cell_id' => $cell === null ? null : (int) $cell['id'],
                'basic_pay' => self::rupees($basic), 'cell_reason' => $cellReason, 'probation_months' => $probation, 'join_by' => $joinBy, 'remarks' => $remarks, 'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], ['merit_entry_id' => (int) $entry['id'], 'letter_no' => $letter, 'basic_pay' => self::rupees($basic)], 'Offer issued');
        $a = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => (int) $entry['application_id']]);
        $c = $this->model->row(UniversityRecruitmentModel::CANDIDATES, ['id' => (int) $a['candidate_id']]);
        $this->sendSms($b, (string) $c['mobile'], 'Offer ' . $letter . ' for ' . $a['application_no'] . ' is in the recruitment portal. Accept it and join by ' . $joinBy . '.');

        return $this->offer($actor, $id);
    }

    public function offer(array $actor, int $id): array
    {
        foreach ($this->model->offers($actor['branch_id']) as $o) {
            if ((int) $o['id'] === $id) {
                return $this->presentOffer($o);
            }
        }
        throw UniversityException::notFound('Offer not found.');
    }

    /** HR: {reason} An issued or accepted offer not taken up (or declined) is closed as lapsed; its seat can go to the wait list. */
    public function lapseOffer(array $actor, int $id, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $reason) {
            $this->model->lockRecSettings($actor['branch_id']);
            $o = $this->model->row(UniversityRecruitmentModel::OFFERS, ['id' => $id, 'fk_branchID' => $actor['branch_id']], true);
            if ($o === null) {
                throw UniversityException::notFound('Offer not found.');
            }
            if (!in_array($o['status'], ['issued', 'accepted'], true)) {
                throw UniversityException::conflict('Only an issued or accepted offer can lapse.', 'INVALID_STATUS');
            }
            if ($o['status'] === 'accepted' && ($this->today)() <= $o['join_by']) {
                throw UniversityException::conflict('The candidate accepted and may still join until ' . $o['join_by'] . '.', 'STILL_VALID');
            }
            $this->model->update(UniversityRecruitmentModel::OFFERS, ['id' => $id], ['status' => 'lapsed', 'remarks' => mb_substr(trim(($o['remarks'] ?? '') . ' Lapsed: ' . $reason), 0, 500)]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'lapsed', 'reason' => $reason], 'Offer lapsed');

        return $this->offer($actor, $id);
    }

    /**
     * HR: {employee_id, role_id, joining_date, shift_id?, department?, pension_scheme?} for an accepted offer (U11 live). In one transaction:
     * the staff row (same rule as StaffModel::add_staff: the mobile is used once), the payroll row, the U11a profile with an appointment entry,
     * qualifications copied, and the roster point filled. Returns the staff id and a one-time password, as the old add-staff screen does.
     */
    public function join(array $actor, int $offerId, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $this->assertFacLive($b);
        $errors = [];
        $employeeId = $this->text($input['employee_id'] ?? null, 50, 'employee_id', $errors, true, 'Employee number');
        $roleId = self::id($input['role_id'] ?? null);
        if ($roleId === null || !$this->model->roleExists($roleId)) {
            $errors['role_id'] = 'Choose the login role.';
        }
        $date = $this->date($input['joining_date'] ?? null, 'joining_date', $errors, true, 'Joining date');
        $shift = self::id($input['shift_id'] ?? null);
        $department = $this->text($input['department'] ?? null, 100, 'department', $errors, false, 'Department (old staff screen)');
        $pension = $this->choice($input['pension_scheme'] ?? null, ['nps', 'ops_gpf', 'cpf', 'epf', 'none'], 'pension_scheme', $errors, 'none', 'Pension scheme');
        if ($date !== null && $date > ($this->today)()) {
            $errors['joining_date'] = 'Joining is recorded on or after the day the person joins.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $password = bin2hex(random_bytes(5));
        $result = $this->model->transaction(function () use ($actor, $b, $offerId, $employeeId, $roleId, $date, $shift, $department, $pension, $password) {
            $this->model->lockRecSettings($b);
            $this->model->lockSettings($b);
            $o = $this->model->row(UniversityRecruitmentModel::OFFERS, ['id' => $offerId, 'fk_branchID' => $b], true);
            if ($o === null) {
                throw UniversityException::notFound('Offer not found.');
            }
            if ($o['status'] !== 'accepted') {
                throw UniversityException::conflict('Joining is recorded for an accepted offer (now ' . $o['status'] . ').', 'INVALID_STATUS');
            }
            if ($date > $o['join_by']) {
                throw UniversityException::conflict('The offer allowed joining until ' . $o['join_by'] . '.', 'OFFER_EXPIRED');
            }
            $a = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => (int) $o['application_id']], true);
            $line = $this->model->row(UniversityRecruitmentModel::LINES, ['id' => (int) $a['line_id']]);
            $snapshot = json_decode((string) $a['snapshot'], true) ?: [];
            $cand = $snapshot['candidate'] ?? [];
            if ($this->model->employeeIdInUse($b, $employeeId)) {
                throw UniversityException::validation(['employee_id' => 'This employee number is used already.']);
            }
            if ($this->model->contactInUse($b, (string) $cand['mobile'])) {
                throw UniversityException::conflict('A staff member with mobile ' . $cand['mobile'] . ' exists already (the old staff screen allows a mobile once).', 'MOBILE_IN_USE');
            }
            $level = $o['level_id'] === null ? null : $this->levelRow($b, (int) $o['level_id']);
            $cell = $o['cell_id'] === null ? null : $this->model->cell((int) $o['cell_id']);
            $basic = self::dbPaise($o['basic_pay']);
            $highest = self::highestOf($snapshot['qualifications'] ?? []);
            [$first, $last] = array_pad(explode(' ', trim((string) $cand['name']), 2), 2, '');
            $staffId = $this->model->insert('staff', ['employee_id' => $employeeId, 'fk_roleid' => $roleId, 'fk_branchID' => $b, 'shift_id' => $shift === null ? '' : (string) $shift,
                'department' => $department ?? '', 'designation' => (string) $line['designation_id'], 'qualification' => mb_substr((string) ($highest['degree'] ?? ''), 0, 200), 'work_exp' => '',
                'name' => mb_substr($first, 0, 200), 'surname' => mb_substr($last, 0, 200), 'father_name' => (string) ($cand['father_name'] ?? ''), 'mother_name' => '',
                'contact_no' => (string) $cand['mobile'], 'emergency_contact_no' => '', 'email' => (string) ($cand['email'] ?? ''), 'dob' => (string) $cand['dob'], 'marital_status' => '',
                'date_of_joining' => $date, 'date_of_leaving' => '0000-00-00', 'address' => mb_substr((string) ($cand['address'] ?? ''), 0, 300), 'note' => 'Joined through recruitment ' . $a['application_no'],
                'image' => '', 'password' => password_hash($password, PASSWORD_DEFAULT), 'gender' => ucfirst((string) ($cand['gender'] ?? '')), 'account_title' => '', 'bank_account_no' => '',
                'bank_name' => '', 'ifsc_code' => '', 'bank_branch' => '', 'payscale' => (string) self::payscaleText($level['code'] ?? null, $cell === null ? null : (int) $cell['cell_no']),
                'basic_salary' => self::legacyAmount($basic), 'epf_no' => '', 'contract_type' => $line['engagement'], 'shift' => '', 'location' => '', 'resume' => '', 'joining_letter' => '',
                'resignation_letter' => '', 'other_document_name' => '', 'other_document_file' => '', 'user_id' => 0, 'is_active' => 1, 'adhar_no' => '', 'bio_deviceno' => 0,
                'fb_serverkey' => '', 'blood_group' => '', 'steps' => '1', 'status' => 'Active']);
            if ($shift !== null) {
                $this->model->insertShiftHistory(['fk_branchID' => $b, 'staff_id' => $staffId, 'shift_id' => $shift, 'effective_from' => $date, 'effective_to' => null,
                    'created_at' => ($this->now)(), 'created_by' => (int) $actor['id']]);
            }
            $this->model->insert('staff_payroll', ['fk_staffID' => $staffId, 'fk_branchID' => $b, 'basic_pay' => self::legacyAmount($basic), 'it_declarationPERyear' => '',
                'type' => $line['engagement'] === 'regular' ? 'Permanent' : 'Nonpermanent', 'salary_type' => 'Permanent', 'net_amount' => self::rupees($basic)]);
            $settings = $this->facSettings($b);
            $map = $this->model->row(UniversityFacultyModel::DESIGNATION_MAP, ['designation_id' => (int) $line['designation_id']]);
            $post = $line['post_id'] === null ? null : $this->model->row(UniversityRecruitmentModel::POSTS, ['id' => (int) $line['post_id']]);
            $cadre = $map['cadre'] ?? ($post['cadre'] ?? 'teaching');
            $age = (int) ($cadre === 'teaching' ? $settings['superannuation_teaching'] : $settings['superannuation_other']);
            $net = (int) ($cand['jrf_qualified'] ?? 0) === 1 ? 'jrf' : ((int) ($cand['net_qualified'] ?? 0) === 1 ? 'net' : ((int) ($cand['set_qualified'] ?? 0) === 1 ? 'set' : 'none'));
            $profile = ['staff_id' => $staffId, 'fk_branchID' => $b, 'cadre' => $cadre, 'employment_type' => $line['engagement'], 'org_unit_id' => (int) $line['org_unit_id'],
                'appointment_date' => $date, 'probation_end' => (int) $o['probation_months'] > 0 ? self::addDays(self::addMonths($date, (int) $o['probation_months']), -1) : null,
                'level_id' => $level === null ? null : (int) $level['id'], 'cell_id' => $cell === null ? null : (int) $cell['id'], 'basic_pay' => self::rupees($basic),
                'level_since' => $level === null ? null : $date, 'academic_stage' => $map['academic_stage'] ?? null,
                'next_increment_date' => $line['engagement'] === 'regular' && $cell !== null ? $this->firstIncrementDate($settings, $date) : null,
                'highest_qualification' => in_array($highest['degree_level'] ?? null, ['phd', 'mphil', 'pg_professional', 'pg', 'ug'], true) ? $highest['degree_level'] : ($highest === null ? null : 'other'),
                'phd_awarded_on' => $cand['phd_awarded_on'] ?? null, 'net_set' => $net, 'pension_scheme' => $pension, 'superannuation_age' => $age,
                'retirement_date' => self::retirementDate((string) $cand['dob'], $age), 'created_by' => (int) $actor['id']];
            $this->model->insert(UniversityFacultyModel::PROFILES, $profile);
            $p = $this->model->profile($b, $staffId);
            foreach ($snapshot['qualifications'] ?? [] as $q) {
                $this->model->insert(UniversityFacultyModel::QUALIFICATIONS, ['staff_id' => $staffId, 'degree_level' => in_array($q['degree_level'], ['phd', 'mphil', 'pg_professional', 'pg', 'ug', 'diploma'], true)
                    ? $q['degree_level'] : 'other', 'degree' => $q['degree'], 'subject' => $q['subject'], 'university' => $q['university'], 'year' => $q['year'],
                    'result' => $q['percent'] === null ? null : $q['percent'] . '%', 'created_by' => (int) $actor['id']]);
            }
            $advert = $this->model->row(UniversityRecruitmentModel::ADVERTS, ['id' => (int) $line['advert_id']]);
            $this->addEvent($actor, $p, 'appointment', $date, ['order_no' => $o['letter_no'], 'order_date' => $o['issued_on'], 'to_level_id' => $p['level_id'],
                'to_cell_no' => $cell === null ? null : (int) $cell['cell_no'], 'to_basic' => $p['basic_pay'], 'to_designation_id' => (int) $line['designation_id'], 'to_unit_id' => (int) $line['org_unit_id'],
                'detail' => mb_substr('Appointed through advertisement ' . $advert['advert_no'] . ' (application ' . $a['application_no'] . ')' . ($o['cell_reason'] ? '; cell: ' . $o['cell_reason'] : ''), 0, 1000)]);
            if ($o['roster_point_id'] !== null) {
                $this->model->update(UniversityRecruitmentModel::POINTS, ['id' => (int) $o['roster_point_id']], ['status' => 'filled', 'staff_id' => $staffId, 'filled_on' => $date, 'prior_status' => null]);
            }
            $this->fillPwdPoint((int) $line['id'], $a, $staffId, $date);
            foreach ($snapshot['experience'] ?? [] as $e) {
                // The old staff experience list (previous employers): name, from, to.
                $this->model->addLegacyExperience($b, $staffId, mb_substr($e['employer'] . ' (' . $e['post'] . ')', 0, 255), $e['from_date'], $e['to_date'] ?? $date);
            }
            $this->model->update(UniversityRecruitmentModel::OFFERS, ['id' => $offerId], ['status' => 'joined', 'joined_on' => $date, 'staff_id' => $staffId]);

            return ['staff_id' => $staffId];
        });
        $this->log($actor, 'CREATE', $result['staff_id'], [], ['offer_id' => $offerId, 'employee_id' => $employeeId, 'joining_date' => $date], 'Joined through recruitment');

        return ['staff_id' => $result['staff_id'], 'employee_id' => $employeeId, 'password' => $password, 'offer' => $this->offer($actor, $offerId)];
    }

    /** HR: closes a line whose result is published and whose offers are all settled; unfilled earmarked points go back (reserved -> backlog). */
    public function closeLine(array $actor, int $lineId): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $this->requireLine($actor, $lineId);
        $this->model->transaction(function () use ($actor, $lineId) {
            $this->model->lockRecSettings($actor['branch_id']);
            $l = $this->model->row(UniversityRecruitmentModel::LINES, ['id' => $lineId], true);
            $sel = $this->model->row(UniversityRecruitmentModel::SELECTIONS, ['line_id' => $lineId]);
            if ($l['stage'] !== 'selection' || $sel === null || $sel['status'] !== 'published') {
                throw UniversityException::conflict('A line is closed after its result is published.', 'INVALID_STAGE');
            }
            foreach ($this->model->offers($actor['branch_id'], ['line_id' => $lineId]) as $o) {
                if (in_array($o['status'], ['issued', 'accepted'], true)) {
                    throw UniversityException::conflict('Offer ' . $o['letter_no'] . ' is still ' . $o['status'] . ' (record joining or let it lapse).', 'OFFERS_OPEN');
                }
            }
            foreach ($this->model->rows(UniversityRecruitmentModel::POINTS, ['line_id' => $lineId, 'status' => 'earmarked']) as $p) {
                $cat = $p['category_id'] === null ? null : $this->model->row(UniversityRecruitmentModel::CATEGORIES, ['id' => (int) $p['category_id']]);
                $this->model->update(UniversityRecruitmentModel::POINTS, ['id' => (int) $p['id']], ['status' => $cat !== null && (int) $cat['is_unreserved'] !== 1 ? 'backlog' : 'open',
                    'line_id' => null, 'prior_status' => null]);
            }
            $this->model->update(UniversityRecruitmentModel::LINES, ['id' => $lineId], ['stage' => 'closed']);
            if ($this->model->liveLineCount((int) $l['advert_id']) === 0) {
                $this->model->update(UniversityRecruitmentModel::ADVERTS, ['id' => (int) $l['advert_id']], ['status' => 'closed', 'closed_at' => ($this->now)()]);
            }
        });
        $this->log($actor, 'UPDATE', $lineId, [], ['stage' => 'closed'], 'Advertisement line closed');

        return ['line_id' => $lineId, 'stage' => 'closed'];
    }

    // ----------------------------------------------------------------- helpers

    /**
     * Merit allocation: open seats by overall merit (any category), then each reserved category's seats from its own candidates;
     * within a category, PwD seats go to PwD candidates (the lowest selected non-PwD gives way). The rest of each category is its wait list.
     * Ties: higher interview marks, then the earlier application.
     */
    private function allocate(int $branchId, int $lineId, array $scored): array
    {
        usort($scored, static fn ($x, $y) => [$y['_final'], $y['_interview'], (int) $x['id']] <=> [$x['_final'], $x['_interview'], (int) $y['id']]);
        $cats = $this->categoryMap($branchId);
        $seats = $this->model->seats([$lineId]);
        $points = [];
        foreach ($this->model->rows(UniversityRecruitmentModel::POINTS, ['line_id' => $lineId, 'status' => 'earmarked'], 'point_no ASC') as $p) {
            $roster = $this->model->row(UniversityRecruitmentModel::ROSTERS, ['id' => (int) $p['roster_id']]);
            if ($roster['roster_kind'] === 'vertical') {
                $points[(int) $p['category_id']][] = (int) $p['id'];
            }
        }
        $taken = [];
        $select = [];
        usort($seats, static fn ($a, $b) => (int) $b['is_unreserved'] <=> (int) $a['is_unreserved']);
        foreach ($seats as $s) {
            $cid = (int) $s['category_id'];
            $pool = array_values(array_filter($scored, static fn ($a) => !isset($taken[(int) $a['id']]) && ((int) $s['is_unreserved'] === 1 || (int) $a['category_id'] === $cid)));
            $chosen = array_slice($pool, 0, (int) $s['seats']);
            $pwdNeed = (int) $s['pwd_seats'] - count(array_filter($chosen, static fn ($a) => (int) $a['is_pwd'] === 1));
            if ($pwdNeed > 0) {
                $pwdPool = array_values(array_filter(array_slice($pool, (int) $s['seats']), static fn ($a) => (int) $a['is_pwd'] === 1));
                for ($k = 0; $k < $pwdNeed && $pwdPool !== []; $k++) {
                    $in = array_shift($pwdPool);
                    for ($j = count($chosen) - 1; $j >= 0; $j--) {
                        if ((int) $chosen[$j]['is_pwd'] !== 1) {
                            array_splice($chosen, $j, 1);
                            break;
                        }
                    }
                    $chosen[] = $in;
                }
                usort($chosen, static fn ($x, $y) => [$y['_final'], $y['_interview'], (int) $x['id']] <=> [$x['_final'], $x['_interview'], (int) $y['id']]);
            }
            foreach ($chosen as $i => $a) {
                $taken[(int) $a['id']] = true;
                $select[] = ['application_id' => (int) $a['id'], 'category_id' => $cid, 'list_kind' => 'select', 'rank_no' => $i + 1,
                    'roster_point_id' => $points[$cid][$i] ?? null, 'final_score' => self::hundredths($a['_final'])];
            }
        }
        $wait = [];
        $ranks = [];
        foreach ($scored as $a) {
            if (isset($taken[(int) $a['id']])) {
                continue;
            }
            $cid = (int) $a['category_id'];
            $hasSeat = false;
            foreach ($seats as $s) {
                $hasSeat = $hasSeat || (int) $s['category_id'] === $cid;
            }
            if (!$hasSeat) {
                $cid = (int) ($this->unreservedCategory($branchId)['id'] ?? $cid);
            }
            $ranks[$cid] = ($ranks[$cid] ?? 0) + 1;
            $wait[] = ['application_id' => (int) $a['id'], 'category_id' => $cid, 'list_kind' => 'wait', 'rank_no' => $ranks[$cid], 'roster_point_id' => null,
                'final_score' => self::hundredths($a['_final'])];
        }

        return array_merge($select, $wait);
    }

    /**
     * A seat of a category freed by a lapsed, declined or withdrawn offer and not offered again: its roster point id,
     * 0 for a freed seat without a point (contract and guest lines), or null when no seat is free.
     */
    private function freedSeat(int $selectionId, int $categoryId): ?int
    {
        $deadPoints = [];
        $livePoints = [];
        $deadWithout = 0;
        $liveWaitWithout = 0;
        foreach ($this->model->rows(UniversityRecruitmentModel::MERIT, ['selection_id' => $selectionId, 'category_id' => $categoryId]) as $m) {
            foreach ($this->model->rows(UniversityRecruitmentModel::OFFERS, ['merit_entry_id' => (int) $m['id']]) as $o) {
                $dead = in_array($o['status'], ['lapsed', 'declined', 'withdrawn'], true);
                if ($o['roster_point_id'] === null) {
                    $dead ? $deadWithout++ : ($m['list_kind'] === 'wait' ? $liveWaitWithout++ : null);
                } else {
                    $dead ? $deadPoints[(int) $o['roster_point_id']] = true : $livePoints[(int) $o['roster_point_id']] = true;
                }
            }
        }
        foreach (array_keys($deadPoints) as $point) {
            if (!isset($livePoints[$point])) {
                return $point;
            }
        }

        return $deadWithout > $liveWaitWithout ? 0 : null;
    }

    /** Fills one earmarked PwD roster point of the line when a PwD candidate joins on a PwD seat. */
    private function fillPwdPoint(int $lineId, array $application, int $staffId, string $date): void
    {
        if ((int) $application['is_pwd'] !== 1) {
            return;
        }
        foreach ($this->model->rows(UniversityRecruitmentModel::POINTS, ['line_id' => $lineId, 'status' => 'earmarked'], 'point_no ASC') as $p) {
            $roster = $this->model->row(UniversityRecruitmentModel::ROSTERS, ['id' => (int) $p['roster_id']]);
            if ($roster['roster_kind'] === 'pwd' && $p['category_id'] !== null) {
                $this->model->update(UniversityRecruitmentModel::POINTS, ['id' => (int) $p['id']], ['status' => 'filled', 'staff_id' => $staffId, 'filled_on' => $date, 'prior_status' => null]);

                return;
            }
        }
    }

    /** Problems of a line's committee against U11b-Q9 (empty = fine). */
    private function composition(int $branchId, array $line): array
    {
        $s = $this->recSettingsRow($branchId);
        $members = $this->members((int) $line['id']);
        $problems = [];
        $active = array_values(array_filter($members, static fn ($m) => (int) $m['coi_conflict'] === 0));
        if (count(array_filter($active, static fn ($m) => $m['role'] === 'chair')) === 0) {
            $problems[] = 'No chair.';
        }
        $experts = count(array_filter($active, static fn ($m) => (int) $m['is_external_expert'] === 1 && $m['member_kind'] === 'external'));
        if ($experts < (int) $s['min_external_experts']) {
            $problems[] = 'External subject experts: ' . $experts . ' of ' . $s['min_external_experts'] . ' needed.';
        }
        $undeclared = count(array_filter($members, static fn ($m) => (int) $m['coi_declared'] !== 1));
        if ($undeclared > 0) {
            $problems[] = $undeclared . ' member(s) have not declared conflict of interest.';
        }
        $attendanceTaken = count(array_filter($members, static fn ($m) => $m['present'] !== null)) > 0;
        $present = array_values(array_filter($active, static fn ($m) => (int) $m['present'] === 1));
        $count = $attendanceTaken ? count($present) : count($active);
        if ($count < (int) $s['quorum']) {
            $problems[] = ($attendanceTaken ? 'Present' : 'Members') . ': ' . $count . ', quorum ' . $s['quorum'] . '.';
        }
        if ($attendanceTaken && count(array_filter($present, static fn ($m) => (int) $m['is_external_expert'] === 1 && $m['member_kind'] === 'external')) < (int) $s['min_external_experts']) {
            $problems[] = 'Fewer than ' . $s['min_external_experts'] . ' external experts were present.';
        }
        $covered = [];
        foreach ($active as $m) {
            foreach (array_filter(explode(',', (string) $m['represents'])) as $g) {
                $covered[$g] = true;
            }
        }
        $needed = [];
        foreach ($this->model->applications($branchId, ['line_id' => (int) $line['id'], 'statuses' => ['shortlisted']]) as $a) {
            $code = strtolower((string) $a['category_code']);
            if (in_array($code, ['sc', 'st', 'obc'], true)) {
                $needed[$code] = true;
            }
            if ($a['gender'] === 'female') {
                $needed['women'] = true;
            }
            if ((int) $a['is_pwd'] === 1) {
                $needed['pwd'] = true;
            }
        }
        $gaps = array_keys(array_diff_key($needed, $covered));
        if ($gaps !== []) {
            $problems[] = 'No member represents: ' . implode(', ', $gaps) . ' (shortlisted candidates belong to these groups).';
        }

        return ['ok' => $problems === [], 'problems' => $problems, 'groups_needed' => array_keys($needed)];
    }

    private function members(int $lineId): array
    {
        return $this->model->committeeMembers($lineId);
    }

    private function assertCommitteeOpen(int $lineId, array $line): void
    {
        if (in_array($line['stage'], ['closed', 'cancelled'], true)) {
            throw UniversityException::conflict('The line is ' . $line['stage'] . '.', 'INVALID_STAGE');
        }
        $sel = $this->model->row(UniversityRecruitmentModel::SELECTIONS, ['line_id' => $lineId]);
        if ($sel !== null && !in_array($sel['status'], ['draft', 'rejected'], true)) {
            throw UniversityException::conflict('The merit list is ' . $sel['status'] . '; the committee can no longer change.', 'INVALID_STATUS');
        }
    }

    private function represents($value, array &$errors): ?string
    {
        $list = is_array($value) ? $value : (is_string($value) && $value !== '' ? explode(',', $value) : []);
        $list = array_values(array_unique(array_map(static fn ($v) => strtolower(trim((string) $v)), $list)));
        $bad = array_diff($list, self::REPRESENTS);
        if ($bad !== []) {
            $errors['represents'] = 'Represents: any of ' . implode(', ', self::REPRESENTS) . '.';
        }

        return $list === [] ? null : implode(',', array_intersect($list, self::REPRESENTS));
    }

    private static function highestOf(array $qualifications): ?array
    {
        $order = ['phd' => 6, 'mphil' => 5, 'pg_professional' => 4, 'pg' => 4, 'ug' => 3, 'diploma' => 2, 'school' => 1, 'other' => 0];
        $best = null;
        foreach ($qualifications as $q) {
            if ($best === null || ($order[$q['degree_level']] ?? 0) > ($order[$best['degree_level']] ?? 0)) {
                $best = $q;
            }
        }

        return $best;
    }

    private function sendSms(int $branchId, string $mobile, string $text): void
    {
        if ($this->sms === null) {
            return;
        }
        try {
            ($this->sms)($mobile, 'Recruitment Status', ['status' => $text, '$status' => $text], $branchId);
        } catch (Throwable $e) {
            log_message('error', 'Recruitment SMS: ' . $e->getMessage());
        }
    }

    private function presentMember(array $m): array
    {
        return ['id' => (int) $m['id'], 'member_kind' => $m['member_kind'], 'staff_id' => $m['staff_id'] === null ? null : (int) $m['staff_id'],
            'name' => $m['member_kind'] === 'staff' ? self::personName(['name' => $m['staff_name'], 'surname' => $m['staff_surname']]) : $m['external_name'],
            'external_affiliation' => $m['external_affiliation'], 'role' => $m['role'], 'is_external_expert' => (int) $m['is_external_expert'] === 1,
            'represents' => array_values(array_filter(explode(',', (string) $m['represents']))), 'coi_declared' => (int) $m['coi_declared'] === 1, 'coi_conflict' => (int) $m['coi_conflict'] === 1,
            'coi_remarks' => $m['coi_remarks'], 'present' => $m['present'] === null ? null : (int) $m['present'] === 1];
    }

    private function presentOffer(array $o): array
    {
        return ['id' => (int) $o['id'], 'application_id' => (int) $o['application_id'], 'application_no' => $o['application_no'], 'candidate_name' => $o['candidate_name'], 'mobile' => $o['mobile'],
            'line_id' => (int) $o['line_id'], 'merit_entry_id' => (int) $o['merit_entry_id'], 'list_kind' => $o['list_kind'], 'rank_no' => (int) $o['rank_no'], 'category_code' => $o['category_code'],
            'roster_point_id' => $o['roster_point_id'] === null ? null : (int) $o['roster_point_id'], 'letter_no' => $o['letter_no'], 'issued_on' => $o['issued_on'], 'level_code' => $o['level_code'],
            'cell_id' => $o['cell_id'] === null ? null : (int) $o['cell_id'], 'basic_pay' => $o['basic_pay'], 'cell_reason' => $o['cell_reason'], 'probation_months' => (int) $o['probation_months'],
            'join_by' => $o['join_by'], 'status' => $o['status'], 'responded_at' => $o['responded_at'], 'joined_on' => $o['joined_on'], 'staff_id' => $o['staff_id'] === null ? null : (int) $o['staff_id'],
            'remarks' => $o['remarks']];
    }
}
