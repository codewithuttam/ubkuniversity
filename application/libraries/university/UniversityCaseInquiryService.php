<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityCaseSupport.php';

/**
 * M18 inquiry (M18-Q5): the panel and recusals, notices to parties (a
 * respondent sees the case from the day a notice is served), replies and
 * statements (from "My cases" or recorded by the panel), panel notes,
 * hearings, evidence files (encrypted for strict types) and interim relief
 * (asked by the complainant, recommended by the cell, decided by the
 * competent authority).
 */
class UniversityCaseInquiryService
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

    /** Statuses in which the current stage is still being inquired into. */
    private static function assertInquiring(array $case): void
    {
        $ok = $case['stage'] === 'first' ? in_array($case['status'], ['acknowledged', 'under_inquiry'], true) : $case['status'] === 'appealed';
        if (!$ok) {
            throw UniversityException::conflict($case['status'] === 'received' ? 'Acknowledge the case first.' : 'The inquiry of this stage is over.', 'WRONG_STATUS');
        }
    }

    private function startInquiry(array $actor, array $case, string $why): void
    {
        if ($case['status'] === 'acknowledged') {
            $this->moveTo($actor, $case, 'under_inquiry', $case['due_on'], $case['due_what'], 'inquiry_started', $why);
        }
    }

    // ---------------------------------------------------------------- panel

    /** {seat_ids, presiding_seat_id} — chooses a smaller panel from the stage's panel (before any hearing of the stage). */
    public function setPanel(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor);
        $this->model->transaction(function () use ($actor, $id, $input) {
            [$case] = $this->requireManager($actor, $id);
            self::assertInquiring($case);
            $stage = $case['stage'];
            if ($this->model->count(UniversityCaseModel::HEARINGS, ['case_id' => (int) $case['id'], 'stage' => $stage]) > 0) {
                throw UniversityException::conflict('Hearings are recorded; the panel can no longer change (recuse a member instead).', 'INQUIRY_STARTED');
            }
            $keep = is_array($input['seat_ids'] ?? null) ? array_values(array_unique(array_filter(array_map([self::class, 'id'], $input['seat_ids'])))) : [];
            $presiding = self::id($input['presiding_seat_id'] ?? null);
            $rows = [];
            foreach ($this->model->panel((int) $case['id'], $stage) as $r) {
                $rows[(int) $r['seat_id']] = $r;
            }
            $errors = [];
            if ($keep === [] || array_diff($keep, array_keys($rows)) !== []) {
                $errors['seat_ids'] = 'Choose members from the panel of this stage.';
            }
            if ($presiding === null || !in_array($presiding, $keep, true)) {
                $errors['presiding_seat_id'] = 'The presiding officer must be one of the chosen members.';
            } elseif ($rows[$presiding]['recused_on'] !== null || in_array($rows[$presiding]['seat_kind'], ['external', 'student'], true)) {
                $errors['presiding_seat_id'] = 'The presiding officer must be a staff member who is not recused.';
            }
            foreach ($keep as $s) {
                if (isset($rows[$s]) && $rows[$s]['recused_on'] !== null) {
                    $errors['seat_ids'] = 'A recused member cannot be chosen.';
                }
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            foreach ($rows as $seatId => $r) {
                if ($r['recused_on'] !== null) {
                    continue;
                }
                if (!in_array($seatId, $keep, true)) {
                    $this->model->delete(UniversityCaseModel::PANEL, ['id' => (int) $r['id']]);
                    continue;
                }
                $role = $seatId === $presiding ? 'presiding' : ($r['seat_kind'] === 'external' ? 'external_member' : 'member');
                $this->model->update(UniversityCaseModel::PANEL, ['id' => (int) $r['id']], ['role' => $role]);
            }
            $this->event($actor, (int) $case['id'], 'panel_set', $case['status'], $case['status'], count($keep) . ' members on the ' . $stage . ' stage panel.');

            return true;
        });
        $this->forgetAccess();
        $this->log($actor, 'UPDATE', $id, [], ['panel' => $input['seat_ids'] ?? null], 'Case panel set');

        return $this->detail($actor, $id);
    }

    /** {panel_id, reason} — the cell recuses a member (M18-Q5). */
    public function recuse(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        $pid = self::id($input['panel_id'] ?? null);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $pid, $reason) {
            [$case] = $this->requireManager($actor, $id);
            self::assertOpen($case);
            $row = $pid === null ? null : $this->model->row(UniversityCaseModel::PANEL, ['id' => $pid, 'case_id' => (int) $case['id']]);
            if ($row === null) {
                throw UniversityException::notFound('Panel member not found.');
            }
            if ($row['recused_on'] !== null) {
                throw UniversityException::conflict('Already recused.', 'DUPLICATE');
            }
            $this->recuseRow($actor, $case, $row, $reason);

            return true;
        });
        $this->forgetAccess();

        return $this->detail($actor, $id);
    }

    /** {reason} — a panel member declares a conflict and is recused at once; they lose access to the case. */
    public function declareConflict(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $n = $this->model->transaction(function () use ($actor, $id, $reason) {
            [$case, $access] = $this->requireCase($actor, $id, true);
            if ($access['as'] !== 'panel' || !empty($actor['is_admin'])) {
                throw new UniversityException(403, 'Only a member of the panel can declare a conflict.', 'FORBIDDEN');
            }
            $n = 0;
            foreach ($this->model->panel((int) $case['id']) as $row) {
                if ($row['recused_on'] === null && $this->staffInSeat((int) $actor['id'], $row)) {
                    $this->recuseRow($actor, $case, $row, 'Conflict declared: ' . $reason);
                    $n++;
                }
            }

            return $n;
        });
        $this->forgetAccess();
        $this->log($actor, 'UPDATE', $id, [], ['recused_rows' => $n], 'Conflict declared on a case');

        return ['recused' => $n, 'message' => 'You are recused from this case and can no longer open it.'];
    }

    private function recuseRow(array $actor, array $case, array $row, string $reason): void
    {
        $this->model->update(UniversityCaseModel::PANEL, ['id' => (int) $row['id']], ['recused_on' => ($this->today)(), 'recusal_reason' => mb_substr($reason, 0, 500),
            'role' => $row['role'] === 'presiding' ? 'member' : $row['role']]);
        $this->event($actor, (int) $case['id'], 'recused', $case['status'], $case['status'], 'A panel member was recused' . ($row['role'] === 'presiding'
            ? ' (the presiding officer; choose a new one)' : '') . '.');
    }

    // ---------------------------------------------------------------- notices and statements

    /** {party_id, text, served_on?} — the cell serves a notice; for a respondent this starts the reply period (M18-Q5). */
    public function notice(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor);
        $errors = [];
        $text = self::longText($input['text'] ?? null, 20000, 'text', $errors, true, 'Notice text');
        $served = $this->date($input['served_on'] ?? ($this->today)(), 'served_on', $errors, true, 'Served on');
        if ($served !== null && $served > ($this->today)()) {
            $errors['served_on'] = 'Served on cannot be in the future.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $input, $text, $served) {
            [$case] = $this->requireManager($actor, $id);
            self::assertInquiring($case);
            $party = $this->partyOf($case, $input['party_id'] ?? null);
            $type = $this->caseType($actor['branch_id'], (int) $case['type_id']);
            [$stored, $enc] = $this->seal($case, $text);
            $this->model->insert(UniversityCaseModel::STATEMENTS, ['case_id' => (int) $case['id'], 'stage' => $case['stage'], 'party_id' => (int) $party['id'], 'kind' => 'notice',
                'body' => $stored, 'is_encrypted' => $enc, 'via' => 'panel', 'submitted_by' => (int) $actor['id'], 'submitted_by_type' => self::actorType($actor),
                'created_at' => ($this->now)()]);
            if ($party['role'] === 'respondent' && $party['served_on'] === null) {
                $this->model->update(UniversityCaseModel::PARTIES, ['id' => (int) $party['id']], ['served_on' => max($served, (string) $case['received_on']),
                    'reply_due' => self::addDays(max($served, (string) $case['received_on']), (int) $type['reply_days'])]);
            }
            $this->event($actor, (int) $case['id'], 'notice', $case['status'], $case['status'], 'Notice served on a ' . $party['role'] . '.');
            $this->startInquiry($actor, $case, 'Notice served.');

            return true;
        });
        $this->forgetAccess();
        $this->log($actor, 'CREATE', $id, [], ['notice_to' => $input['party_id'] ?? null], 'Case notice served');

        return $this->detail($actor, $id);
    }

    private function partyOf(array $case, $partyId): array
    {
        $pid = self::id($partyId);
        $p = $pid === null ? null : $this->model->row(UniversityCaseModel::PARTIES, ['id' => $pid, 'case_id' => (int) $case['id']]);
        if ($p === null) {
            throw UniversityException::validation(['party_id' => 'Choose a party of this case.']);
        }

        return $p;
    }

    /**
     * {kind, text, party_id?} — a party sends a reply, statement or submission from "My cases"; the panel records one for a party
     * (via panel) or adds a panel note (kind note, no party).
     */
    public function statement(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor, true);
        $errors = [];
        $text = self::longText($input['text'] ?? null, 60000, 'text', $errors, true, 'Text');
        $kind = $this->choice($input['kind'] ?? null, ['reply', 'statement', 'submission', 'note'], 'kind', $errors, null, 'Kind');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $sid = $this->model->transaction(function () use ($actor, $id, $input, $text, $kind) {
            [$case, $access] = $this->requireCase($actor, $id, true);
            self::assertOpen($case);
            if ($access['level'] === 'party') {
                if ($kind === 'note') {
                    throw UniversityException::validation(['kind' => 'Choose reply, statement or submission.']);
                }
                if (!in_array($case['status'], array_merge(self::BEFORE_DECISION, ['appealed']), true)) {
                    throw UniversityException::conflict('The inquiry of this stage is over.', 'WRONG_STATUS');
                }
                $partyId = $access['party_ids'][0];
                $via = 'portal';
            } elseif ($access['level'] === 'full' && $kind === 'note' && in_array($access['as'], ['panel', 'body', 'appellate', 'office'], true)) {
                $partyId = null;
                $via = 'panel';
            } elseif ($access['manage']) {
                self::assertInquiring($case);
                $partyId = (int) $this->partyOf($case, $input['party_id'] ?? null)['id'];
                $via = 'panel';
            } else {
                throw new UniversityException(403, 'You cannot add to this case.', 'FORBIDDEN');
            }
            [$stored, $enc] = $this->seal($case, $text);
            $sid = $this->model->insert(UniversityCaseModel::STATEMENTS, ['case_id' => (int) $case['id'], 'stage' => $case['stage'], 'party_id' => $partyId, 'kind' => $kind,
                'body' => $stored, 'is_encrypted' => $enc, 'via' => $via, 'submitted_by' => (int) $actor['id'], 'submitted_by_type' => self::actorType($actor),
                'created_at' => ($this->now)()]);
            $this->event($actor, (int) $case['id'], 'statement', $case['status'], $case['status'], ucfirst($kind) . ' added (' . $via . ').');
            if ($via === 'panel' && $kind !== 'note') {
                $this->startInquiry($actor, $case, 'Statement recorded.');
            }

            return $sid;
        });
        $this->forgetAccess();
        $this->log($actor, 'CREATE', $sid, [], ['case_id' => $id, 'kind' => $kind], 'Case statement added');

        return $this->detail($actor, $id);
    }

    // ---------------------------------------------------------------- hearings

    /** {hearing_date, mode?, venue?, attendees?, proceedings?, adjourned?, next_date?} — the cell records a hearing. */
    public function hearing(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor);
        $errors = [];
        $date = $this->date($input['hearing_date'] ?? null, 'hearing_date', $errors, true, 'Hearing date');
        $mode = $this->choice($input['mode'] ?? null, ['in_person', 'online', 'hybrid'], 'mode', $errors, 'in_person', 'Mode');
        $venue = $this->text($input['venue'] ?? null, 200, 'venue', $errors, false, 'Venue');
        $attendees = $this->text($input['attendees'] ?? null, 1000, 'attendees', $errors, false, 'Attendees');
        $proceedings = self::longText($input['proceedings'] ?? null, 60000, 'proceedings', $errors, false, 'Proceedings');
        $next = $this->date($input['next_date'] ?? null, 'next_date', $errors, false, 'Next date');
        if ($date !== null && $next !== null && $next <= $date) {
            $errors['next_date'] = 'The next date must be after the hearing date.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $hid = $this->model->transaction(function () use ($actor, $id, $date, $mode, $venue, $attendees, $proceedings, $input, $next) {
            [$case] = $this->requireManager($actor, $id);
            self::assertInquiring($case);
            if ($date < (string) $case['received_on']) {
                throw UniversityException::validation(['hearing_date' => 'The hearing cannot be before the complaint was received.']);
            }
            [$stored, $enc] = $this->seal($case, $proceedings);
            $hid = $this->model->insert(UniversityCaseModel::HEARINGS, ['case_id' => (int) $case['id'], 'stage' => $case['stage'], 'hearing_date' => $date, 'mode' => $mode,
                'venue' => $venue, 'attendees' => $attendees, 'proceedings' => $stored, 'is_encrypted' => $enc, 'adjourned' => self::flag($input['adjourned'] ?? 0),
                'next_date' => $next, 'recorded_by' => (int) $actor['id']]);
            $this->event($actor, (int) $case['id'], 'hearing', $case['status'], $case['status'], 'Hearing on ' . $date . ' recorded.');
            $this->startInquiry($actor, $case, 'Hearing recorded.');

            return $hid;
        });
        $this->forgetAccess();
        $this->log($actor, 'CREATE', $hid, [], ['case_id' => $id, 'hearing_date' => $date], 'Case hearing recorded');

        return $this->detail($actor, $id);
    }

    // ---------------------------------------------------------------- files

    /**
     * Upload {kind?, party_visible?, statement_id?} + file — the panel (any kind; chooses whether parties see it) or a party (evidence or reply,
     * seen by the panel and themselves until the panel shares it).
     */
    public function upload(array $actor, int $id, array $input, ?array $file): array
    {
        $this->assertCaseReady($actor, true);
        $up = $this->readCaseUpload($file);
        $errors = [];
        $kind = $this->choice($input['kind'] ?? null, ['evidence', 'reply', 'signed_decision', 'letter', 'other'], 'kind', $errors, 'evidence', 'Kind');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $fid = $this->model->transaction(function () use ($actor, $id, $input, $up, $kind) {
            [$case, $access] = $this->requireCase($actor, $id, true);
            self::assertOpen($case);
            if ($access['level'] === 'party') {
                if (!in_array($kind, ['evidence', 'reply'], true)) {
                    throw UniversityException::validation(['kind' => 'Choose evidence or reply.']);
                }
                $visible = 0;
            } elseif ($access['manage'] || ($access['level'] === 'full' && $access['as'] === 'panel')) {
                $visible = self::flag($input['party_visible'] ?? 0);
            } else {
                throw new UniversityException(403, 'You cannot add files to this case.', 'FORBIDDEN');
            }
            $statementId = null;
            if (!empty($input['statement_id'])) {
                $statementId = self::id($input['statement_id']);
                if ($statementId === null || $this->model->row(UniversityCaseModel::STATEMENTS, ['id' => $statementId, 'case_id' => (int) $case['id']]) === null) {
                    throw UniversityException::validation(['statement_id' => 'Unknown statement of this case.']);
                }
            }
            [$path, $enc] = $this->storeCaseFile($case, $up['content'], $up['ext']);
            $fid = $this->model->insert(UniversityCaseModel::FILES, ['case_id' => (int) $case['id'], 'stage' => $case['stage'], 'statement_id' => $statementId, 'kind' => $kind,
                'file_path' => $path, 'file_name' => $up['name'], 'mime_type' => $up['mime'], 'size_bytes' => $up['size'], 'sha256' => hash('sha256', $up['content']),
                'is_encrypted' => $enc, 'party_visible' => $visible, 'uploaded_by' => (int) $actor['id'], 'uploaded_by_type' => self::actorType($actor),
                'created_at' => ($this->now)()]);
            $this->event($actor, (int) $case['id'], 'file', $case['status'], $case['status'], ucfirst($kind) . ' file added.');

            return $fid;
        });
        $this->log($actor, 'CREATE', $fid, [], ['case_id' => $id, 'kind' => $kind], 'Case file uploaded');

        return $this->detail($actor, $id, false);
    }

    /** {party_visible} — the panel shares a file with the parties or stops sharing it. */
    public function fileVisibility(array $actor, int $id, int $fileId, array $input): array
    {
        $this->assertCaseReady($actor);
        $this->model->transaction(function () use ($actor, $id, $fileId, $input) {
            [$case] = $this->requireManager($actor, $id);
            $f = $this->model->row(UniversityCaseModel::FILES, ['id' => $fileId, 'case_id' => (int) $case['id']]);
            if ($f === null) {
                throw UniversityException::notFound('File not found.');
            }
            $this->model->update(UniversityCaseModel::FILES, ['id' => $fileId], ['party_visible' => self::flag($input['party_visible'] ?? 0)]);

            return true;
        });

        return $this->detail($actor, $id, false);
    }

    /** The file if the actor may open it (logged): full access any file; a party shared files and their own; the competent authority signed decisions. */
    public function download(array $actor, int $id, int $fileId): array
    {
        $this->assertCaseReady($actor, true);
        [$case, $access] = $this->requireCase($actor, $id);
        $f = $this->model->row(UniversityCaseModel::FILES, ['id' => $fileId, 'case_id' => (int) $case['id']]);
        $ok = $f !== null && ($access['level'] === 'full'
            || ($access['level'] === 'party' && ((int) $f['party_visible'] === 1 || ((int) $f['uploaded_by'] === (int) $actor['id'] && $f['uploaded_by_type'] === self::actorType($actor))))
            || ($access['level'] === 'competent' && $f['kind'] === 'signed_decision'));
        if (!$ok) {
            throw UniversityException::notFound('File not found.');
        }
        $content = $this->readCaseFile($f);
        $this->logAccess($actor, $case, $access, 'file', $fileId);

        return ['content' => $content, 'name' => $f['file_name'], 'mime' => $f['mime_type']];
    }

    // ---------------------------------------------------------------- interim relief

    /** {measure, party_id?} — the complainant asks ("My cases"), or the cell records a request for a party. */
    public function requestInterim(array $actor, int $id, array $input): array
    {
        $this->assertCaseReady($actor, true);
        $errors = [];
        $measure = $this->text($input['measure'] ?? null, 500, 'measure', $errors, true, 'Relief asked for');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $input, $measure) {
            [$case, $access] = $this->requireCase($actor, $id, true);
            self::assertStatus($case, self::BEFORE_DECISION, 'ask for interim relief');
            $type = $this->caseType($actor['branch_id'], (int) $case['type_id']);
            if ($type['competent_position_code'] === null) {
                throw UniversityException::conflict('Interim relief needs a competent authority on the case type.', 'NOT_ALLOWED');
            }
            if ($access['level'] === 'party' && $access['party_role'] === 'complainant') {
                $partyId = $access['party_ids'][0];
            } elseif ($access['manage']) {
                $partyId = (int) $this->partyOf($case, $input['party_id'] ?? null)['id'];
            } else {
                throw new UniversityException(403, 'Only the complainant or the cell can ask for interim relief.', 'FORBIDDEN');
            }
            $this->model->insert(UniversityCaseModel::INTERIM, ['case_id' => (int) $case['id'], 'measure' => $measure, 'requested_on' => ($this->today)(),
                'requested_by_party_id' => $partyId, 'status' => 'requested']);
            $this->event($actor, (int) $case['id'], 'interim_requested', $case['status'], $case['status'], null);

            return true;
        });
        $this->forgetAccess();

        return $this->detail($actor, $id, false);
    }

    /** {recommendation} — the cell recommends the relief to the competent authority. */
    public function recommendInterim(array $actor, int $id, int $interimId, array $input): array
    {
        $this->assertCaseReady($actor);
        $errors = [];
        $text = $this->text($input['recommendation'] ?? null, 1000, 'recommendation', $errors, true, 'Recommendation');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $interimId, $text) {
            [$case] = $this->requireManager($actor, $id);
            $row = $this->model->row(UniversityCaseModel::INTERIM, ['id' => $interimId, 'case_id' => (int) $case['id']]);
            if ($row === null) {
                throw UniversityException::notFound('Interim relief request not found.');
            }
            if ($row['status'] !== 'requested') {
                throw UniversityException::conflict('This request is already ' . $row['status'] . '.', 'WRONG_STATUS');
            }
            $this->model->update(UniversityCaseModel::INTERIM, ['id' => $interimId], ['status' => 'recommended', 'recommendation' => $text, 'recommended_on' => ($this->today)()]);
            $this->event($actor, (int) $case['id'], 'interim_recommended', $case['status'], $case['status'], null);

            return true;
        });
        $this->forgetAccess();

        return $this->detail($actor, $id, false);
    }

    /** {grant, note} — the competent authority grants or refuses recommended relief. */
    public function decideInterim(array $actor, int $id, int $interimId, array $input): array
    {
        $this->assertCaseReady($actor);
        $errors = [];
        $note = $this->text($input['note'] ?? null, 1000, 'note', $errors, true, 'Note');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $grant = self::flag($input['grant'] ?? 0) === 1;
        $this->model->transaction(function () use ($actor, $id, $interimId, $note, $grant) {
            [$case, $access] = $this->requireCase($actor, $id, true);
            if (!$access['competent']) {
                throw new UniversityException(403, 'Only the competent authority decides interim relief.', 'FORBIDDEN');
            }
            $row = $this->model->row(UniversityCaseModel::INTERIM, ['id' => $interimId, 'case_id' => (int) $case['id']]);
            if ($row === null) {
                throw UniversityException::notFound('Interim relief request not found.');
            }
            if ($row['status'] !== 'recommended') {
                throw UniversityException::conflict('The cell has to recommend the relief first.', 'WRONG_STATUS');
            }
            $this->model->update(UniversityCaseModel::INTERIM, ['id' => $interimId], ['status' => $grant ? 'granted' : 'refused', 'decided_by' => (int) $actor['id'],
                'decided_on' => ($this->today)(), 'decision_note' => $note]);
            $this->event($actor, (int) $case['id'], $grant ? 'interim_granted' : 'interim_refused', $case['status'], $case['status'], null);

            return true;
        });
        $this->forgetAccess();
        $this->log($actor, 'UPDATE', $interimId, [], ['granted' => $grant], 'Interim relief decided');

        return $this->detail($actor, $id, false);
    }

    private function detail(array $actor, int $id, bool $log = false): array
    {
        [$case, $access] = $this->requireCase($actor, $id);
        if ($log) {
            $this->logAccess($actor, $case, $access, 'case');
        }

        return $this->presentCase($actor, $case, $access);
    }
}
