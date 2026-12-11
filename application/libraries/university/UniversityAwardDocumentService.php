<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityAwardSupport.php';
require_once __DIR__ . '/UniversityAwardService.php';
require_once __DIR__ . '/UniversityAwardClearanceService.php';

/**
 * Documents and requests (U6-Q5 to Q8, Q12).
 *
 * - Documents: transcript (any time there is a published result), consolidated
 *   marksheet, provisional and degree certificate (after the award), migration
 *   certificate (after leaving, migration clearance complete). Each stores
 *   the values it printed (snapshot + SHA-256) and a serial from number series
 *   {kind}; the QR token "<branch>-D<43 chars>" is an HMAC of the serial with
 *   the exam key, stored only as a hash and checked on the public exam-verify
 *   page. One valid marksheet / provisional / degree per award and one valid
 *   migration certificate per record.
 * - Requests: transcript (copies, delivery), migration, absentia degree (no
 *   approval), duplicate and correction (M4 uni_document_request). Fees are
 *   U7 manual demands raised on submission; issue waits until they are paid or
 *   waived. A duplicate gets a new serial marked DUPLICATE and the original
 *   becomes replaced; a correction supersedes the document.
 * - Reissue after a result change (U6-Q8): new values, documents superseded,
 *   new ones issued free.
 */
class UniversityAwardDocumentService
{
    use UniversityAwardSupport;

    public const REQUEST_KINDS = ['transcript', 'migration', 'duplicate', 'correction', 'absentia_degree'];
    private const LEAVING = ['passed_out', 'exited', 'transferred_out', 'migrated_out'];
    private const FILE_KINDS = ['affidavit', 'fir', 'id_proof', 'evidence', 'other'];
    private const MAX_PRINT = 300;
    private const AWARD_KINDS = ['marksheet', 'provisional', 'degree'];

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private ?UniversityWorkflowService $workflow;
    private $today;
    private $now;
    private string $secret;
    private string $verifyBase;
    private $pdf;
    private ?string $fileRoot;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?UniversityWorkflowService $workflow = null, ?callable $today = null, ?callable $now = null,
        string $secret = '', string $verifyBase = '', $pdf = null, ?string $fileRoot = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->secret = $secret;
        $this->verifyBase = $verifyBase;
        $this->pdf = $pdf;
        $this->fileRoot = $fileRoot;
        $this->auditModule = 'UniversityAwards';
    }

    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null, ?callable $audit = null): array
    {
        return [
            'uni_document_request' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now, $audit): void {
                (new self($model, null, $audit, null, $today, $now))->decideRequest($branchId, $id, $status, $instanceId);
            },
        ];
    }

    private function awards(): UniversityAwardService
    {
        return new UniversityAwardService($this->model, $this->scopes, $this->audit, $this->workflow, $this->today, $this->now);
    }

    // ---------------------------------------------------------------- snapshots

    private function university(int $branchId): array
    {
        $s = $this->awdSettings($branchId);
        $h = $this->model->branchHeader($branchId);

        return ['name' => $s['university_name'] ?? $h['name'], 'address' => $s['address_line'] ?? $h['address'], 'tagline' => $s['tagline']];
    }

    private function signatories(int $branchId, string $kind): array
    {
        $s = $this->awdSettings($branchId);
        $all = $s['signatories'] === null ? [] : (array) json_decode((string) $s['signatories'], true);

        return array_map(static fn ($p) => ['name' => $p['name'], 'designation' => $p['designation'], 'signature_file' => $p['signature_file'] ?? null], (array) ($all[$kind] ?? []));
    }

    private static function studentBlock(array $a, ?array $w = null): array
    {
        return ['name' => $w['name_printed'] ?? self::studentName($a), 'father_name' => $w === null ? ($a['father_name'] ?: null) : $w['father_name'],
            'mother_name' => $w === null ? ($a['mother_name'] ?: null) : $w['mother_name'], 'enrolment_no' => $a['enrolment_no'], 'abc_id' => $a['abc_id'], 'apaar_id' => $a['apaar_id'],
            'programme_code' => $a['programme_code'], 'programme_name' => $a['programme_name'], 'specialization' => $w['specialization'] ?? $a['specialization'],
            'batch' => $a['batch_name'], 'entry_type' => $a['entry_type']];
    }

    /** Every published semester with its courses (and marks for the marksheet), credit transfers and the grading scale. */
    private function academicRecord(array $a, bool $marks): array
    {
        $standings = $this->model->standings((int) $a['id']);
        $entries = $this->model->resultCourses(array_map(static fn ($s) => (int) $s['result_id'], $standings));
        $semesters = [];
        $last = null;
        foreach ($standings as $s) {
            $semesters[] = ['semester_no' => (int) $s['semester_no'], 'sgpa' => $s['sgpa'], 'cgpa' => $s['cgpa'], 'result' => $s['result'], 'credits_registered' => $s['credits_registered'],
                'credits_earned' => $s['credits_earned'], 'published_on' => $s['published_at'] === null ? null : substr((string) $s['published_at'], 0, 10),
                'courses' => array_map(static fn ($e) => ['code' => $e['course_code'], 'title' => $e['course_title'], 'credits' => $e['credits'], 'grade' => $e['grade'],
                    'grade_point' => $e['grade_point'], 'grace' => (float) $e['grace'] > 0, 'attempt' => (int) $e['attempt']]
                    + ($marks ? ['internal' => $e['internal_marks'], 'internal_max' => $e['internal_max'], 'external' => $e['external_marks'], 'external_max' => $e['external_max'],
                        'total' => $e['total'], 'max_total' => $e['max_total']] : []), $entries[(int) $s['result_id']] ?? [])];
            $last = $s;
        }
        $regulation = $last === null ? (int) ($a['regulation_id'] ?? 0) : (int) $last['regulation_id'];

        return ['semesters' => $semesters, 'transfers' => array_map(static fn ($t) => ['source' => $t['source_institution'] ?? $t['source_type'], 'course' => $t['source_course_title'],
            'credits' => $t['credits'], 'grade' => $t['grade'], 'semester_no' => self::intOrNull($t['semester_no'])], $this->model->creditTransfers((int) $a['id'])),
            'cgpa' => $last['cgpa'] ?? null, 'percentage' => $last['percentage'] ?? null,
            'grade_scale' => array_map(static fn ($g) => ['grade' => $g['grade'], 'grade_point' => $g['grade_point'], 'from_pct' => $g['min_pct'], 'to_pct' => $g['max_pct']],
                $regulation > 0 ? $this->model->gradeScale($regulation) : [])];
    }

    private static function awardBlock(?array $w): ?array
    {
        return $w === null ? null : ['level' => $w['award_level'], 'name' => $w['award_name'], 'specialization' => $w['specialization'], 'cgpa' => $w['cgpa'],
            'percentage' => $w['percentage'], 'division' => $w['division_name'], 'credits_earned' => $w['credits_earned'], 'completed_on' => $w['completed_on'],
            'awarded_on' => $w['awarded_on'], 'notification_no' => $w['notification_no'], 'notification_date' => $w['notification_date']];
    }

    /** The values a document prints, without the serial (added on issue). */
    public function snapshot(string $kind, array $a, ?array $w, array $extra = []): array
    {
        $base = ['kind' => $kind, 'university' => $this->university((int) $a['fk_branchID']), 'student' => self::studentBlock($a, $w), 'issued_on' => ($this->today)(),
            'signatories' => array_map(static fn ($p) => ['name' => $p['name'], 'designation' => $p['designation']], $this->signatories((int) $a['fk_branchID'], $kind))];
        switch ($kind) {
            case 'transcript':
            case 'marksheet':
                $awardFor = $w;
                if ($kind === 'transcript' && $awardFor === null) {
                    foreach ($this->model->awards((int) $a['fk_branchID'], ['student_academic_id' => (int) $a['id'], 'status' => 'awarded']) as $x) {
                        $awardFor = $x;
                    }
                }

                return $base + ['record' => $this->academicRecord($a, $kind === 'marksheet'), 'award' => self::awardBlock($awardFor), 'in_progress' => $awardFor === null];
            case 'provisional':
            case 'degree':
                return $base + ['award' => self::awardBlock($w)] + $extra;
            case 'migration':
                return $base + ['status' => $a['status'], 'left_on' => $a['status_date'], 'programme_from' => $a['batch_start']];
            case 'medal':
                return $base + ['award' => self::awardBlock($w)] + $extra;
        }
        throw new InvalidArgumentException('Unknown document kind ' . $kind);
    }

    // ---------------------------------------------------------------- issue

    /**
     * Writes one document (inside the caller's transaction): serial, token hash, snapshot and hash. $replace = [old document, 'replaced'|'superseded'].
     * @return int document id
     */
    public function write(array $actor, string $kind, array $a, ?array $w, array $snapshot, array $options = [], ?array $replace = null): int
    {
        $b = (int) $a['fk_branchID'];
        $serial = $this->nextSerial($b, $kind, $a['programme_code'], (int) ($actor['id'] ?? 0));
        $snapshot['serial_no'] = $serial;
        $snapshot['paper_serial'] = $options['paper_serial'] ?? null;
        $snapshot['copies'] = $options['copies'] ?? 1;
        $snapshot['is_duplicate'] = !empty($options['is_duplicate']);
        $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE);
        if ($replace !== null) {
            // Free the one-valid slot first; the old row points to the new one once it exists.
            $this->model->update(UniversityAwardModel::DOCS, ['id' => (int) $replace[0]['id']], ['status' => 'replaced', 'status_changed_at' => ($this->now)()]);
        }
        $id = $this->model->insert(UniversityAwardModel::DOCS, ['fk_branchID' => $b, 'kind' => $kind, 'student_academic_id' => (int) $a['id'], 'award_id' => $w === null ? null : (int) $w['id'],
            'serial_no' => $serial, 'paper_serial' => $options['paper_serial'] ?? null, 'token_hash' => self::docTokenHash($this->docToken($b, $serial)), 'snapshot' => $json,
            'snapshot_hash' => hash('sha256', (string) $json), 'copies' => $options['copies'] ?? 1, 'is_duplicate' => !empty($options['is_duplicate']) ? 1 : 0,
            'replaces_id' => $replace === null ? null : (int) $replace[0]['id'], 'issued_by' => (int) ($actor['id'] ?? 0),
            'issued_by_type' => $actor === [] ? 'system' : (!empty($actor['is_admin']) ? 'admin' : 'staff'), 'issued_at' => ($this->now)()]);
        if ($replace !== null && $replace[1] === 'superseded') {
            $this->model->update(UniversityAwardModel::DOCS, ['id' => (int) $replace[0]['id']], ['status' => 'superseded', 'superseded_by' => $id]);
        }
        $this->addAwdEvent($actor, $b, (int) $a['id'], 'document_issued', UniversityAwardModel::DOCS, $id, ['kind' => $kind, 'serial_no' => $serial,
            'replaces' => $replace === null ? null : $replace[0]['serial_no']]);

        return $id;
    }

    /**
     * {kind: transcript|marksheet|provisional|degree|migration, award_id (award kinds) | student_academic_id (transcript, migration), paper_serial?, copies? (transcript)}
     * Exam office (registrar's office for migration certificates). An award kind already valid is refused (ALREADY_ISSUED): use a duplicate or correction request.
     */
    public function issue(array $actor, array $input): array
    {
        $this->assertAwdReady($actor);
        $errors = [];
        $kind = $this->choice($input['kind'] ?? null, ['transcript', 'marksheet', 'provisional', 'degree', 'migration'], 'kind', $errors, null, 'Document');
        $paper = $this->text($input['paper_serial'] ?? null, 40, 'paper_serial', $errors, false, 'Paper serial');
        $copies = $this->intIn($input['copies'] ?? 1, 1, 20, 'copies', $errors, 'Copies', 1);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $kind === 'migration' ? $this->assertRegistrarOffice($actor) : $this->assertExamOffice($actor);
        $this->assertAwdLive($actor['branch_id']);
        $id = $this->model->transaction(function () use ($actor, $input, $kind, $paper, $copies) {
            $this->model->lockAwdSettings($actor['branch_id']);
            if (in_array($kind, self::AWARD_KINDS, true)) {
                $w = $this->requireAward($actor, $input['award_id'] ?? null, true);
                $a = $this->model->academic($actor['branch_id'], (int) $w['student_academic_id']);

                return $this->issueForAward($actor, $kind, $a, $w, ['paper_serial' => $paper]);
            }
            $a = $this->requireAcademic($actor, $input['student_academic_id'] ?? null, true);

            return $kind === 'transcript' ? $this->issueTranscript($actor, $a, $copies) : $this->issueMigration($actor, $a, $paper);
        });
        $this->log($actor, 'CREATE', $id, [], ['kind' => $kind], 'Document issued');

        return $this->document($actor, $id);
    }

    private function issueTranscript(array $actor, array $a, int $copies): int
    {
        if ($this->model->standings((int) $a['id']) === []) {
            throw UniversityException::conflict('The student has no published result yet.', 'NO_RESULTS');
        }

        return $this->write($actor, 'transcript', $a, null, $this->snapshot('transcript', $a, null), ['copies' => $copies]);
    }

    private function issueMigration(array $actor, array $a, ?string $paper): int
    {
        if (!in_array($a['status'], self::LEAVING, true)) {
            throw UniversityException::conflict('A migration certificate is issued after the student leaves (passed out, exited, transferred or migrated out); the student is ' . $a['status'] . '.', 'NOT_LEFT');
        }
        if (!(new UniversityAwardClearanceService($this->model, $this->scopes, $this->audit, $this->today, $this->now))->isComplete((int) $a['id'], 'migration')) {
            throw UniversityException::conflict('The no-dues clearance for the migration certificate is not complete.', 'CLEARANCE_OPEN');
        }
        $old = $this->model->validDocument((int) $a['id'], null, 'migration');
        if ($old !== null) {
            throw UniversityException::conflict('A migration certificate (' . $old['serial_no'] . ') is already issued. Ask for a duplicate.', 'ALREADY_ISSUED');
        }

        return $this->write($actor, 'migration', $a, null, $this->snapshot('migration', $a, null), ['paper_serial' => $paper]);
    }

    /** Marksheet, provisional or degree of an awarded award (inside the caller's transaction). */
    public function issueForAward(array $actor, string $kind, array $a, array $w, array $options = []): int
    {
        if ($w['status'] !== 'awarded') {
            throw UniversityException::conflict('The award is ' . $w['status'] . '; documents follow the award notification.', 'NOT_AWARDED');
        }
        if ((int) $w['result_changed'] === 1) {
            throw UniversityException::conflict('A newer result was published after the award. Recheck the award (awards/{id}/recheck) and reissue first.', 'RESULT_CHANGED');
        }
        if ($kind === 'marksheet' && ($w['phd_award_id'] !== null || $w['list_kind'] === 'historic')) {
            throw UniversityException::conflict('There is no consolidated marksheet for a PhD or historic award.', 'NOT_APPLICABLE');
        }
        if ($kind === 'provisional' && $w['phd_award_id'] !== null) {
            throw UniversityException::conflict('The PhD provisional certificate is issued by U8.', 'NOT_APPLICABLE');
        }
        if ($kind === 'degree' && (int) $this->awdSettings((int) $a['fk_branchID'])['name_confirmation'] === 1 && $w['name_confirmed_at'] === null) {
            throw UniversityException::conflict('The name on the degree is not confirmed yet (awards/{id}/confirm-name).', 'NAME_NOT_CONFIRMED');
        }
        $old = $this->model->validDocument((int) $a['id'], (int) $w['id'], $kind);
        if ($old !== null) {
            throw UniversityException::conflict('A valid ' . $kind . ' (' . $old['serial_no'] . ') is already issued. Ask for a duplicate or correction.', 'ALREADY_ISSUED');
        }

        return $this->write($actor, $kind, $a, $w, $this->snapshot($kind, $a, $w, $options['extra'] ?? []), $options);
    }

    /** The degree of an award for a convocation: the valid one, or a new one (inside the caller's transaction). */
    public function degreeFor(array $actor, array $w, array $extra): int
    {
        $old = $this->model->validDocument((int) $w['student_academic_id'], (int) $w['id'], 'degree');
        if ($old !== null) {
            return (int) $old['id'];
        }
        $a = $this->model->academic((int) $w['fk_branchID'], (int) $w['student_academic_id']);

        return $this->issueForAward($actor, 'degree', $a, $w, ['extra' => $extra]);
    }

    // ---------------------------------------------------------------- reads

    public function documents(array $actor, array $filters): array
    {
        $this->assertAwdReady($actor);
        $this->assertStaffLogin($actor);
        $f = [];
        foreach (['kind', 'status'] as $k) {
            if (isset($filters[$k]) && $filters[$k] !== '') {
                $f[$k] = (string) $filters[$k];
            }
        }
        foreach (['student_academic_id', 'award_id'] as $k) {
            if (isset($filters[$k]) && self::id($filters[$k]) !== null) {
                $f[$k] = self::id($filters[$k]);
            }
        }
        $units = $this->readUnits($actor);
        $rows = $this->model->documents($actor['branch_id'], $f);
        if ($units !== null) {
            $rows = array_values(array_filter($rows, static fn ($d) => in_array((int) $d['org_unit_id'], $units, true)));
        }

        return array_map([$this, 'presentDocument'], $rows);
    }

    private function presentDocument(array $d): array
    {
        return ['id' => (int) $d['id'], 'kind' => $d['kind'], 'student_academic_id' => (int) $d['student_academic_id'], 'award_id' => self::intOrNull($d['award_id']),
            'student_name' => $d['student_name'] ?? null, 'enrolment_no' => $d['enrolment_no'] ?? null, 'serial_no' => $d['serial_no'], 'paper_serial' => $d['paper_serial'],
            'copies' => (int) $d['copies'], 'is_duplicate' => (int) $d['is_duplicate'] === 1, 'replaces_id' => self::intOrNull($d['replaces_id']), 'superseded_by' => self::intOrNull($d['superseded_by']),
            'status' => $d['status'], 'prints' => (int) $d['prints'], 'digital_copies' => (int) $d['digital_copies'], 'issued_at' => $d['issued_at'], 'cancel_reason' => $d['cancel_reason']];
    }

    public function document(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $d = $this->requireDocument($actor, $id);
        $row = $this->model->documents($actor['branch_id'], ['ids' => [$id]])[0];

        return $this->presentDocument($row) + ['snapshot' => json_decode((string) $d['snapshot'], true),
            'verification_url' => $this->verifyUrl((int) $d['fk_branchID'], (string) $d['serial_no'])];
    }

    private function requireDocument(array $actor, $id, bool $lock = false): array
    {
        $did = self::id($id);
        $d = $did === null ? null : $this->model->document($actor['branch_id'], $did, $lock);
        if ($d === null) {
            throw UniversityException::notFound('Document not found.');
        }
        $a = $this->model->academic($actor['branch_id'], (int) $d['student_academic_id']);
        if (!$this->canSeeAcademic($actor, $a)) {
            throw UniversityException::notFound('Document not found.');
        }

        return $d;
    }

    /** Transcript preview (not issued) of a record — the offices and scoped staff. */
    public function transcriptPreview(array $actor, int $academicId): array
    {
        $this->assertAwdReady($actor);
        $this->assertStaffLogin($actor);
        $a = $this->requireAcademic($actor, $academicId);

        return $this->snapshot('transcript', $a, null);
    }

    /** {reason} — exam office (registrar's office for migration). */
    public function cancel(array $actor, int $id, array $input): array
    {
        $this->assertAwdReady($actor);
        $d = $this->requireDocument($actor, $id);
        $d['kind'] === 'migration' ? $this->assertRegistrarOffice($actor) : $this->assertExamOffice($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 255, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $reason) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $d = $this->model->document($actor['branch_id'], $id, true);
            if ($d['status'] !== 'valid') {
                throw UniversityException::conflict('Only a valid document can be cancelled.', 'INVALID_STATUS');
            }
            $this->model->update(UniversityAwardModel::DOCS, ['id' => $id], ['status' => 'cancelled', 'cancel_reason' => $reason, 'status_changed_at' => ($this->now)()]);
            $this->addAwdEvent($actor, $actor['branch_id'], (int) $d['student_academic_id'], 'document_cancelled', UniversityAwardModel::DOCS, $id, ['reason' => $reason]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'valid'], ['status' => 'cancelled', 'reason' => $reason], 'Document cancelled');

        return $this->document($actor, $id);
    }

    // ---------------------------------------------------------------- reissue after a result change (U6-Q8)

    /** Exam office: new award values from the current results; its valid marksheet, provisional and degree are superseded by new ones, free. */
    public function reissue(array $actor, int $awardId): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $w = $this->requireAward($actor, $awardId);
        if ((int) $w['result_changed'] !== 1) {
            throw UniversityException::conflict('No newer result was published after the award.', 'NOTHING_TO_REISSUE');
        }
        $diff = $this->awards()->valueDiff($w);
        $issued = $this->model->transaction(function () use ($actor, $awardId, $diff) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $w = $this->model->award($actor['branch_id'], $awardId, true);
            $v = $diff['values'] ?? [];
            $this->model->update(UniversityAwardModel::AWARDS, ['id' => $awardId], ($diff['changed'] ? ['cgpa' => $v['cgpa'], 'percentage' => $v['percentage'], 'division_id' => $v['division_id'],
                'division_name' => $v['division_name'], 'credits_earned' => $v['credits_earned'], 'completed_on' => $v['completed_on'], 'result_id' => $v['result_id']] : [])
                + ['result_changed' => 0, 'result_changed_at' => null]);
            $this->addAwdEvent($actor, $actor['branch_id'], (int) $w['student_academic_id'], 'award_revised', UniversityAwardModel::AWARDS, $awardId, ['old' => $diff['old'], 'new' => $diff['new']]);
            if (!$diff['changed']) {
                return [];
            }
            $w = $this->model->award($actor['branch_id'], $awardId);
            $a = $this->model->academic($actor['branch_id'], (int) $w['student_academic_id']);
            $issued = [];
            foreach (self::AWARD_KINDS as $kind) {
                $old = $this->model->validDocument((int) $a['id'], $awardId, $kind);
                if ($old !== null) {
                    $extra = array_intersect_key((array) json_decode((string) $old['snapshot'], true), ['convocation' => true]);
                    $issued[] = $this->write($actor, $kind, $a, $w, $this->snapshot($kind, $a, $w, $extra), ['paper_serial' => null], [$old, 'superseded']);
                }
            }

            return $issued;
        });
        $this->log($actor, 'UPDATE', $awardId, $diff['old'], $diff['new'], 'Award revised after a result change');

        return ['changed' => $diff['changed'], 'old' => $diff['old'], 'new' => $diff['new'], 'documents' => array_map(fn ($id) => $this->document($actor, $id), $issued)];
    }

    // ---------------------------------------------------------------- PDF

    /** {document_ids} up to 300 — the offices. Counts each print. */
    public function pdf(array $actor, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertOffice($actor);
        $ids = self::idList($input['document_ids'] ?? null, 'document_ids', self::MAX_PRINT);
        $docs = [];
        foreach ($ids as $id) {
            $d = $this->requireDocument($actor, $id);
            if (!in_array($d['status'], ['valid'], true)) {
                throw UniversityException::conflict('Document ' . $d['serial_no'] . ' is ' . $d['status'] . ' and cannot be printed.', 'INVALID_STATUS');
            }
            $docs[] = $d;
        }
        $pages = $this->model->transaction(function () use ($docs) {
            $pages = [];
            foreach ($docs as $d) {
                $this->model->update(UniversityAwardModel::DOCS, ['id' => (int) $d['id']], ['prints' => (int) $d['prints'] + 1, 'last_printed_at' => ($this->now)()]);
                $pages = array_merge($pages, $this->pagesOf($d, (int) $d['prints'] > 0 ? 'REPRINT' : null));
            }

            return $pages;
        });
        $this->log($actor, 'UPDATE', 0, [], ['document_ids' => $ids], 'Documents printed');

        return $this->renderPdf(count($docs) === 1 ? $docs[0]['kind'] . '-' . $docs[0]['serial_no'] : 'documents-' . ($this->today)(), self::CSS, $pages);
    }

    /** Student: a digital copy of their own valid transcript, provisional certificate or marksheet, marked "Digital copy". */
    public function digitalCopy(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        if (!self::isStudent($actor)) {
            throw new UniversityException(403, 'Only the student downloads digital copies.', 'FORBIDDEN');
        }
        $d = $this->requireDocument($actor, $id);
        if (!in_array($d['kind'], ['transcript', 'provisional', 'marksheet'], true) || $d['status'] !== 'valid') {
            throw UniversityException::conflict('Digital copies are given of valid transcripts, provisional certificates and marksheets.', 'NOT_AVAILABLE');
        }
        $this->model->db->query('UPDATE ' . UniversityAwardModel::DOCS . ' SET digital_copies = digital_copies + 1 WHERE id = ?', [$id]);

        return $this->renderPdf($d['kind'] . '-' . $d['serial_no'] . '-digital', self::CSS, $this->pagesOf($d, 'DIGITAL COPY'));
    }

    /** The PDF renderer (shared with the convocation degree roll). */
    public function renderer()
    {
        return $this->pdf;
    }

    /** PDF bytes of one valid document, not counted as a print (NAD bundle). */
    public function pdfBytes(int $branchId, int $id): string
    {
        $d = $this->model->document($branchId, $id);
        if ($d === null) {
            throw UniversityException::notFound('Document not found.');
        }

        return $this->renderPdf('doc', self::CSS, $this->pagesOf($d, null))['pdf'];
    }

    private const CSS = 'body{font-family:"DejaVu Sans",sans-serif;font-size:10.5px;color:#111}h1{font-size:17px;margin:0;text-align:center}h2{font-size:14px;margin:6px 0;text-align:center}'
        . '.c{text-align:center}.r{text-align:right}.sub{text-align:center;color:#333}.mark{color:#a00;font-weight:bold;font-size:13px;text-align:center}'
        . 'table{border-collapse:collapse;width:100%;margin-top:6px}th,td{border:1px solid #777;padding:3px 4px;text-align:left}th{background:#eee}.plain td{border:none;padding:1px 6px 1px 0}'
        . '.qr{width:80px;height:80px}.logo{height:60px}.sign{margin-top:36px;display:table;width:100%}.sign>div{display:table-cell;text-align:center;vertical-align:bottom}'
        . '.sig{height:36px}.big{font-size:15px;line-height:1.8;text-align:center;margin:18px 30px}.abs{position:absolute;white-space:nowrap}';

    /** @return list<string> HTML pages of one document (transcript copies repeat). */
    private function pagesOf(array $d, ?string $mark): array
    {
        $s = (array) json_decode((string) $d['snapshot'], true);
        $branch = (int) $d['fk_branchID'];
        $qr = $this->pdf === null ? '' : $this->pdf->qrDataUri($this->verifyUrl($branch, (string) $d['serial_no']));
        $settings = $this->awdSettings($branch);
        if ($d['kind'] === 'degree' && $settings['degree_print_mode'] === 'stationery' && $mark !== 'DIGITAL COPY') {
            return [$this->stationeryHtml($s, $qr, (array) json_decode((string) $settings['stationery_layout'], true))];
        }
        $head = $this->headHtml($s, $settings, $qr, $mark, (int) $d['is_duplicate'] === 1);
        $signs = $this->signHtml($branch, (string) $d['kind']);
        switch ($d['kind']) {
            case 'transcript':
            case 'marksheet':
                $body = $this->recordHtml($s, $d['kind'] === 'marksheet');
                break;
            case 'provisional':
                $body = $this->provisionalHtml($s);
                break;
            case 'degree':
                $body = $this->degreeHtml($s);
                break;
            case 'migration':
                $body = $this->migrationHtml($s);
                break;
            default:
                $body = $this->medalHtml($s);
        }
        $page = $head . $body . $signs;
        $copies = $d['kind'] === 'transcript' ? (int) $d['copies'] : 1;
        $pages = [];
        for ($i = 1; $i <= $copies; $i++) {
            $pages[] = $page . ($copies > 1 ? '<div class="c">Copy ' . $i . ' of ' . $copies . '</div>' : '');
        }

        return $pages;
    }

    private const TITLES = ['transcript' => 'TRANSCRIPT OF ACADEMIC RECORD', 'marksheet' => 'CONSOLIDATED MARKSHEET', 'provisional' => 'PROVISIONAL CERTIFICATE',
        'degree' => '', 'migration' => 'MIGRATION CERTIFICATE', 'medal' => 'MEDAL CERTIFICATE'];

    private function headHtml(array $s, array $settings, string $qr, ?string $mark, bool $duplicate): string
    {
        $logo = $this->imageUri($settings['logo_file']);
        $u = $s['university'];

        return '<table class="plain"><tr><td style="width:90px">' . ($logo !== null ? '<img class="logo" src="' . $logo . '">' : '') . '</td><td><h1>' . self::h($u['name']) . '</h1>'
            . ($u['tagline'] ? '<div class="sub">' . self::h($u['tagline']) . '</div>' : '') . '<div class="sub">' . self::h($u['address']) . '</div>'
            . (self::TITLES[$s['kind']] !== '' ? '<h2>' . self::TITLES[$s['kind']] . '</h2>' : '') . '</td><td style="width:90px" class="r">'
            . ($qr !== '' ? '<img class="qr" src="' . $qr . '">' : '') . '</td></tr></table>'
            . ($duplicate ? '<div class="mark">DUPLICATE</div>' : '') . ($mark !== null ? '<div class="mark">' . self::h($mark) . '</div>' : '')
            . '<table class="plain"><tr><td>Serial no: <b>' . self::h($s['serial_no']) . '</b>' . ($s['paper_serial'] ? ' (paper ' . self::h($s['paper_serial']) . ')' : '')
            . '</td><td class="r">Date: ' . self::h(date('d-m-Y', (int) strtotime((string) $s['issued_on']))) . '</td></tr></table>';
    }

    private function signHtml(int $branchId, string $kind): string
    {
        $people = $this->signatories($branchId, $kind);
        if ($people === []) {
            return '';
        }
        $cells = '';
        foreach ($people as $p) {
            $sig = $this->imageUri($p['signature_file']);
            $cells .= '<div>' . ($sig !== null ? '<img class="sig" src="' . $sig . '"><br>' : '') . self::h($p['name']) . '<br>' . self::h($p['designation']) . '</div>';
        }

        return '<div class="sign">' . $cells . '</div>';
    }

    private function studentHtml(array $st): string
    {
        return '<table class="plain"><tr><td>Name: <b>' . self::h($st['name']) . '</b></td><td>Enrolment no: <b>' . self::h($st['enrolment_no']) . '</b></td></tr>'
            . '<tr><td>Father: ' . self::h($st['father_name'] ?? '-') . '</td><td>Mother: ' . self::h($st['mother_name'] ?? '-') . '</td></tr>'
            . '<tr><td>Programme: ' . self::h($st['programme_name']) . ' (' . self::h($st['programme_code']) . ')' . ($st['specialization'] ? ', ' . self::h($st['specialization']) : '')
            . '</td><td>' . ($st['abc_id'] ? 'ABC ID: ' . self::h($st['abc_id']) : '') . '</td></tr></table>';
    }

    private function recordHtml(array $s, bool $marks): string
    {
        $html = $this->studentHtml($s['student']);
        foreach ($s['record']['semesters'] as $sem) {
            $html .= '<table><tr><th colspan="' . ($marks ? 9 : 5) . '">Semester ' . (int) $sem['semester_no'] . ' &nbsp; SGPA ' . self::h($sem['sgpa'] ?? '-') . ' &nbsp; Credits '
                . self::h($sem['credits_earned']) . '/' . self::h($sem['credits_registered']) . ' &nbsp; Result ' . self::h(strtoupper((string) $sem['result'])) . '</th></tr><tr><th>Code</th><th>Course</th><th class="r">Credits</th>'
                . ($marks ? '<th class="r">Internal</th><th class="r">External</th><th class="r">Total</th><th class="r">Max</th>' : '') . '<th>Grade</th><th class="r">GP</th></tr>';
            foreach ($sem['courses'] as $c) {
                $html .= '<tr><td>' . self::h($c['code']) . '</td><td>' . self::h($c['title']) . '</td><td class="r">' . self::h($c['credits']) . '</td>'
                    . ($marks ? '<td class="r">' . self::h($c['internal'] ?? '-') . '</td><td class="r">' . self::h($c['external'] ?? '-') . '</td><td class="r">' . self::h($c['total'] ?? '-')
                        . '</td><td class="r">' . self::h($c['max_total']) . '</td>' : '') . '<td>' . self::h($c['grade']) . ($c['grace'] ? '*' : '') . '</td><td class="r">' . self::h($c['grade_point']) . '</td></tr>';
            }
            $html .= '</table>';
        }
        if ($s['record']['transfers'] !== []) {
            $html .= '<table><tr><th colspan="4">Credits transferred</th></tr>';
            foreach ($s['record']['transfers'] as $t) {
                $html .= '<tr><td>' . self::h($t['source']) . '</td><td>' . self::h($t['course']) . '</td><td class="r">' . self::h($t['credits']) . '</td><td>' . self::h($t['grade'] ?? '') . '</td></tr>';
            }
            $html .= '</table>';
        }
        $a = $s['award'];
        $html .= '<table class="plain" style="margin-top:8px"><tr><td>CGPA: <b>' . self::h($a['cgpa'] ?? $s['record']['cgpa'] ?? '-') . '</b></td>'
            . (($a['percentage'] ?? $s['record']['percentage']) !== null ? '<td>Percentage: ' . self::h($a['percentage'] ?? $s['record']['percentage']) . '</td>' : '')
            . ($a !== null && $a['division'] ? '<td>' . self::h($a['division']) . '</td>' : '') . '</tr></table>'
            . ($a !== null ? '<div>Award: <b>' . self::h($a['name']) . '</b>, notification ' . self::h($a['notification_no']) . ' dated ' . self::h($a['notification_date']) . '.</div>'
                : '<div><b>Programme in progress.</b></div>');
        if ($s['record']['grade_scale'] !== []) {
            $html .= '<div style="font-size:9px;margin-top:6px">Grading: ' . implode('; ', array_map(static fn ($g) => self::h($g['grade']) . ' = ' . self::h($g['grade_point']) . ' ('
                . self::h($g['from_pct']) . '-' . self::h($g['to_pct']) . '%)', $s['record']['grade_scale'])) . '. * passed with grace marks.</div>';
        }

        return $html;
    }

    private function provisionalHtml(array $s): string
    {
        $a = $s['award'];
        $st = $s['student'];

        return $this->studentHtml($st) . '<div class="big">This is to certify that <b>' . self::h($st['name']) . '</b> has passed the examination for the award of <b>'
            . self::h($a['name']) . '</b>' . ($a['specialization'] ? ' (' . self::h($a['specialization']) . ')' : '') . ' in ' . self::h(self::monthYear($a['completed_on']))
            . ($a['cgpa'] !== null ? ' with CGPA <b>' . self::h($a['cgpa']) . '</b>' : '') . ($a['division'] ? ', <b>' . self::h($a['division']) . '</b>' : '') . '.</div>'
            . '<div>Awarded vide notification ' . self::h($a['notification_no']) . ' dated ' . self::h($a['notification_date']) . '. This certificate is valid until the degree is conferred.</div>';
    }

    private function degreeHtml(array $s): string
    {
        $a = $s['award'];
        $st = $s['student'];
        $when = isset($s['convocation']) ? 'at its ' . self::ordinal((int) $s['convocation']['number']) . ' Convocation held on ' . date('d F Y', (int) strtotime((string) $s['convocation']['date']))
            : 'on ' . date('d F Y', (int) strtotime((string) $a['awarded_on']));

        return '<div class="big" style="margin-top:30px">The ' . self::h($s['university']['name']) . ' hereby confers upon<br><span style="font-size:20px"><b>' . self::h($st['name']) . '</b></span><br>'
            . 'Enrolment no ' . self::h($st['enrolment_no']) . '<br>the degree of<br><span style="font-size:19px"><b>' . self::h($a['name']) . '</b></span>'
            . ($a['specialization'] ? '<br>in ' . self::h($a['specialization']) : '') . '<br>' . ($a['division'] ? self::h($a['division']) . ($a['cgpa'] !== null ? ' (CGPA ' . self::h($a['cgpa']) . ')' : '')
                : ($a['cgpa'] !== null ? 'with CGPA ' . self::h($a['cgpa']) : '')) . '<br>having passed the examination held in ' . self::h(self::monthYear($a['completed_on']))
            . '<br>Given under the seal of the University ' . $when . '.</div>';
    }

    private function migrationHtml(array $s): string
    {
        $st = $s['student'];

        return $this->studentHtml($st) . '<div class="big">This is to certify that the University has no objection to <b>' . self::h($st['name']) . '</b> (Enrolment no '
            . self::h($st['enrolment_no']) . '), a student of ' . self::h($st['programme_name']) . ' (batch ' . self::h($st['batch'] ?? '-') . '), who left the University on '
            . self::h($s['left_on'] ? date('d F Y', (int) strtotime((string) $s['left_on'])) : '-') . ', joining any other University or Board.</div>';
    }

    private function medalHtml(array $s): string
    {
        $st = $s['student'];

        return '<div class="big" style="margin-top:30px">This is to certify that <b>' . self::h($st['name']) . '</b> of ' . self::h($st['programme_name']) . ' is awarded the<br><b>'
            . self::h($s['medal']['name'] ?? '') . '</b><br>' . self::h($s['medal']['citation'] ?? '') . (isset($s['convocation']) ? '<br>at the ' . self::ordinal((int) $s['convocation']['number'])
                . ' Convocation held on ' . date('d F Y', (int) strtotime((string) $s['convocation']['date'])) : '') . '.</div>';
    }

    /** Only the variable fields, at the configured positions, for pre-printed security paper. */
    private function stationeryHtml(array $s, string $qr, array $layout): string
    {
        $a = $s['award'];
        $values = ['serial_no' => $s['serial_no'], 'name' => $s['student']['name'], 'award_name' => $a['name'], 'specialization' => $a['specialization'],
            'division' => $a['division'], 'cgpa' => $a['cgpa'], 'month_year' => self::monthYear($a['completed_on']), 'enrolment_no' => $s['student']['enrolment_no'],
            'convocation' => isset($s['convocation']) ? self::ordinal((int) $s['convocation']['number']) . ' Convocation, ' . date('d F Y', (int) strtotime((string) $s['convocation']['date'])) : null];
        $html = '';
        foreach ($layout as $field => $pos) {
            $style = 'left:' . (float) $pos['x_mm'] . 'mm;top:' . (float) $pos['y_mm'] . 'mm;font-size:' . (float) $pos['font_pt'] . 'pt;' . ($pos['width_mm'] !== null ? 'width:' . (float) $pos['width_mm'] . 'mm;' : '');
            $html .= $field === 'qr' ? ($qr !== '' ? '<img class="abs qr" style="' . $style . '" src="' . $qr . '">' : '')
                : '<div class="abs" style="' . $style . '">' . self::h($values[$field] ?? '') . '</div>';
        }

        return $html;
    }

    private static function ordinal(int $n): string
    {
        $suffix = in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');

        return $n . $suffix;
    }

    // ---------------------------------------------------------------- public verification

    /**
     * Public check behind the QR code (no login). The caller has switched to the tenant of the token's branch. Unknown or foreign tokens give
     * the same 404. Shows the document type, name, enrolment no, award and status; superseded / replaced documents name the current serial.
     */
    public function verify(int $branchId, string $token): array
    {
        $notFound = new UniversityException(404, 'This document could not be verified.', 'VERIFICATION_FAILED');
        if (!$this->model->isAwardAvailable()) {
            throw $notFound;
        }
        $d = $this->model->documentByHash(self::docTokenHash($token));
        if ($d === null || (int) $d['fk_branchID'] !== $branchId || !hash_equals($this->docToken($branchId, (string) $d['serial_no']), $token)) {
            throw $notFound;
        }
        $s = (array) json_decode((string) $d['snapshot'], true);
        $out = ['valid' => $d['status'] === 'valid', 'status' => $d['status'], 'document' => $d['kind'], 'serial_no' => $d['serial_no'], 'issued_at' => substr((string) $d['issued_at'], 0, 10),
            'is_duplicate' => (int) $d['is_duplicate'] === 1, 'university' => $s['university']['name'] ?? null, 'name' => $s['student']['name'] ?? null,
            'enrolment_no' => $s['student']['enrolment_no'] ?? null, 'programme' => ($s['student']['programme_name'] ?? '') . ' (' . ($s['student']['programme_code'] ?? '') . ')'];
        if (isset($s['award']) && $s['award'] !== null) {
            $out['award'] = ['name' => $s['award']['name'], 'cgpa' => $s['award']['cgpa'], 'division' => $s['award']['division'], 'notification_no' => $s['award']['notification_no'],
                'awarded_on' => $s['award']['awarded_on']];
        }
        if ($d['status'] === 'superseded' && $d['superseded_by'] !== null) {
            $out['current_serial_no'] = $this->model->row(UniversityAwardModel::DOCS, ['id' => (int) $d['superseded_by']])['serial_no'] ?? null;
        }
        if ($d['status'] === 'replaced') {
            $dup = $this->model->db->select('serial_no')->where('replaces_id', (int) $d['id'])->order_by('id', 'DESC')->limit(1)->get(UniversityAwardModel::DOCS)->row_array();
            $out['replaced_by_serial_no'] = $dup['serial_no'] ?? null;
        }
        if ($d['status'] === 'withdrawn') {
            $out['message'] = 'The award on this document has been withdrawn by the University.';
        }

        return $out;
    }

    // ---------------------------------------------------------------- requests

    public function requests(array $actor, array $filters): array
    {
        $this->assertAwdReady($actor);
        $f = [];
        foreach (['kind', 'status'] as $k) {
            if (isset($filters[$k]) && $filters[$k] !== '') {
                $f[$k] = (string) $filters[$k];
            }
        }
        if (self::isStudent($actor)) {
            $f['ids'] = array_map(static fn ($a) => (int) $a['id'], $this->ownAcademics($actor));
        } else {
            if (isset($filters['student_academic_id']) && self::id($filters['student_academic_id']) !== null) {
                $f['student_academic_id'] = self::id($filters['student_academic_id']);
            }
        }
        $rows = $this->model->requests($actor['branch_id'], $f);
        $units = self::isStudent($actor) ? null : $this->readUnits($actor);
        if ($units !== null) {
            $rows = array_values(array_filter($rows, static fn ($r) => in_array((int) $r['org_unit_id'], $units, true)));
        }

        return array_map([$this, 'presentRequest'], $rows);
    }

    private function presentRequest(array $r): array
    {
        return ['id' => (int) $r['id'], 'request_no' => $r['request_no'], 'kind' => $r['kind'], 'student_academic_id' => (int) $r['student_academic_id'],
            'student_name' => $r['student_name'] ?? null, 'enrolment_no' => $r['enrolment_no'] ?? null, 'award_id' => self::intOrNull($r['award_id']),
            'document_id' => self::intOrNull($r['document_id']), 'copies' => (int) $r['copies'], 'purpose' => $r['purpose'], 'delivery' => $r['delivery'], 'address' => $r['address'],
            'email' => $r['email'], 'reason' => $r['reason'], 'correction' => $r['correction'] === null ? null : json_decode((string) $r['correction'], true), 'status' => $r['status'],
            'fee_amount' => $r['fee_amount'], 'fee_demand_id' => self::intOrNull($r['fee_demand_id']), 'fee_cleared' => $this->feeCleared(self::intOrNull($r['fee_demand_id'])),
            'workflow_instance_id' => self::intOrNull($r['workflow_instance_id']), 'issued_document_id' => self::intOrNull($r['issued_document_id']), 'dispatched_on' => $r['dispatched_on'],
            'dispatch_ref' => $r['dispatch_ref'], 'created_by_type' => $r['created_by_type'], 'created_at' => $r['created_at'], 'submitted_at' => $r['submitted_at'],
            'issued_at' => $r['issued_at'], 'cancel_reason' => $r['cancel_reason']];
    }

    public function request(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $r = $this->requireRequest($actor, $id);
        $row = $this->model->requests($actor['branch_id'], ['student_academic_id' => (int) $r['student_academic_id']]);
        $row = array_values(array_filter($row, static fn ($x) => (int) $x['id'] === $id))[0];

        return $this->presentRequest($row) + ['files' => array_map(static fn ($f) => ['id' => (int) $f['id'], 'file_kind' => $f['file_kind'], 'file_name' => $f['file_name'],
            'mime' => $f['mime'], 'size_bytes' => (int) $f['size_bytes'], 'uploaded_by_type' => $f['uploaded_by_type'], 'uploaded_at' => $f['uploaded_at']],
            $this->model->rows(UniversityAwardModel::REQUEST_FILES, ['request_id' => $id]))];
    }

    private function requireRequest(array $actor, $id, bool $lock = false): array
    {
        $rid = self::id($id);
        $r = $rid === null ? null : $this->model->row(UniversityAwardModel::REQUESTS, ['id' => $rid, 'fk_branchID' => $actor['branch_id']], $lock);
        if ($r === null) {
            throw UniversityException::notFound('Request not found.');
        }
        $this->requireAcademic($actor, (int) $r['student_academic_id']);

        return $r;
    }

    /**
     * {kind, student_academic_id (staff) | own record (student), award_id? (absentia_degree), document_id? (duplicate, correction), copies?, purpose?, delivery?, address?,
     *  email?, reason?, correction?: {name_printed?, father_name?, mother_name?, name_hi?}} — the student or the offices. Created as a draft: attach files, then submit.
     */
    public function createRequest(array $actor, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertAwdLive($actor['branch_id']);
        if (!self::isStudent($actor)) {
            $this->assertOffice($actor);
        }
        $errors = [];
        $kind = $this->choice($input['kind'] ?? null, self::REQUEST_KINDS, 'kind', $errors, null, 'Kind');
        if (self::isStudent($actor)) {
            $own = $this->ownAcademics($actor);
            $a = $own[0];
            if (isset($input['student_academic_id'])) {
                $a = $this->requireAcademic($actor, $input['student_academic_id']);
            }
        } else {
            $a = $this->requireAcademic($actor, $input['student_academic_id'] ?? null);
        }
        $row = ['copies' => 1, 'delivery' => 'collect'];
        $row['purpose'] = $this->text($input['purpose'] ?? null, 200, 'purpose', $errors, false, 'Purpose');
        $row['reason'] = $this->text($input['reason'] ?? null, 1000, 'reason', $errors, in_array($kind, ['duplicate', 'correction'], true), 'Reason');
        $row['delivery'] = $this->choice($input['delivery'] ?? null, ['collect', 'post', 'email'], 'delivery', $errors, 'collect', 'Delivery');
        $row['address'] = $this->text($input['address'] ?? null, 500, 'address', $errors, $row['delivery'] === 'post', 'Postal address');
        $row['email'] = $this->text($input['email'] ?? null, 150, 'email', $errors, $row['delivery'] === 'email', 'Email');
        if ($row['email'] !== null && !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email: a valid address.';
        }
        if ($kind === 'transcript') {
            $row['copies'] = $this->intIn($input['copies'] ?? 1, 1, 20, 'copies', $errors, 'Copies', 1);
        }
        if (in_array($kind, ['duplicate', 'correction'], true)) {
            $did = self::id($input['document_id'] ?? null);
            $d = $did === null ? null : $this->model->document($actor['branch_id'], $did);
            if ($d === null || (int) $d['student_academic_id'] !== (int) $a['id'] || $d['status'] !== 'valid' || !in_array($d['kind'], ['marksheet', 'provisional', 'degree', 'migration'], true)) {
                $errors['document_id'] = 'Choose a valid marksheet, provisional, degree or migration certificate of the student.';
            } else {
                $row['document_id'] = $did;
                $row['award_id'] = self::intOrNull($d['award_id']);
            }
        }
        if ($kind === 'correction') {
            $corr = [];
            foreach ((array) ($input['correction'] ?? []) as $k => $v) {
                if (!in_array($k, ['name_printed', 'father_name', 'mother_name', 'name_hi'], true)) {
                    $errors['correction'] = 'Corrections: name_printed, father_name, mother_name, name_hi.';
                    continue;
                }
                $corr[$k] = $this->text($v, 150, 'correction.' . $k, $errors, $k === 'name_printed', ucfirst(str_replace('_', ' ', $k)));
            }
            if ($corr === [] && !isset($errors['correction'])) {
                $errors['correction'] = 'Say what is to be corrected.';
            }
            if (($row['award_id'] ?? null) === null && !isset($errors['document_id'])) {
                $errors['document_id'] = 'Corrections are made to award documents (marksheet, provisional, degree).';
            }
            $row['correction'] = json_encode($corr, JSON_UNESCAPED_UNICODE);
        }
        if ($kind === 'absentia_degree') {
            $wid = self::id($input['award_id'] ?? null);
            $w = $wid === null ? null : $this->model->award($actor['branch_id'], $wid);
            if ($w === null || (int) $w['student_academic_id'] !== (int) $a['id'] || $w['status'] !== 'awarded') {
                $errors['award_id'] = 'Choose an awarded award of the student.';
            } elseif ($this->model->degreeReceivedAwardIds([$wid], 0) !== []) {
                $errors['award_id'] = 'The degree of this award has already been received.';
            } else {
                $row['award_id'] = $wid;
            }
        }
        if ($kind === 'migration' && !in_array($a['status'], self::LEAVING, true)) {
            $errors['kind'] = 'A migration certificate is given after leaving the University (passed out, exited, transferred or migrated out).';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $kind, $a, $row) {
            $this->model->lockAwdSettings($actor['branch_id']);
            if (in_array($kind, ['migration', 'absentia_degree', 'duplicate', 'correction'], true)
                && $this->model->db->where('student_academic_id', (int) $a['id'])->where('kind', $kind)->where_in('status', ['draft', 'submitted', 'in_approval', 'approved'])
                    ->count_all_results(UniversityAwardModel::REQUESTS) > 0) {
                throw UniversityException::conflict('A ' . str_replace('_', ' ', $kind) . ' request of this student is already open.', 'ALREADY_OPEN');
            }
            $id = $this->model->insert(UniversityAwardModel::REQUESTS, $row + ['fk_branchID' => $actor['branch_id'], 'request_no' => $this->takeAwdNo($actor['branch_id'], 'request'),
                'kind' => $kind, 'student_academic_id' => (int) $a['id'], 'created_by' => (int) $actor['id'], 'created_by_type' => self::actorKind($actor)]);
            $this->addAwdEvent($actor, $actor['branch_id'], (int) $a['id'], 'request_created', UniversityAwardModel::REQUESTS, $id, ['kind' => $kind]);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['kind' => $kind, 'student_academic_id' => (int) $a['id']], 'Document request created');

        return $this->request($actor, $id);
    }

    /** Multipart {file_kind} + file, while the request is a draft — the student or the offices. */
    public function addFile(array $actor, int $id, array $input, ?array $file): array
    {
        $this->assertAwdReady($actor);
        $r = $this->requireRequest($actor, $id);
        if (!self::isStudent($actor)) {
            $this->assertOffice($actor);
        }
        if ($r['status'] !== 'draft') {
            throw UniversityException::conflict('Files are added while the request is a draft.', 'INVALID_STATUS');
        }
        $errors = [];
        $kind = $this->choice($input['file_kind'] ?? null, self::FILE_KINDS, 'file_kind', $errors, null, 'File kind');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $upload = $this->readUpload($file);
        $path = $this->storeFile($actor['branch_id'], 'requests', $upload['content']);
        $this->model->insert(UniversityAwardModel::REQUEST_FILES, ['request_id' => $id, 'file_kind' => $kind, 'file_name' => $upload['name'], 'file_path' => $path, 'mime' => $upload['mime'],
            'size_bytes' => strlen($upload['content']), 'sha256' => hash('sha256', $upload['content']), 'uploaded_by' => (int) $actor['id'], 'uploaded_by_type' => self::actorKind($actor),
            'uploaded_at' => ($this->now)()]);

        return $this->request($actor, $id);
    }

    public function file(array $actor, int $requestId, int $fileId): array
    {
        $this->assertAwdReady($actor);
        $this->requireRequest($actor, $requestId);
        $f = $this->model->row(UniversityAwardModel::REQUEST_FILES, ['id' => $fileId, 'request_id' => $requestId]);
        if ($f === null) {
            throw UniversityException::notFound('File not found.');
        }

        return ['content' => $this->readStored((string) $f['file_path'], (string) $f['sha256']), 'name' => $f['file_name'], 'mime' => $f['mime']];
    }

    /**
     * Submits a draft: the fee (settings, per copy for transcripts) is raised as a U7 demand; duplicates and corrections go into M4
     * uni_document_request (they need an affidavit, or evidence for a correction); the rest wait for the office to issue.
     */
    public function submitRequest(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $r = $this->requireRequest($actor, $id);
        if (!self::isStudent($actor)) {
            $this->assertOffice($actor);
        }
        if ($r['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft request can be submitted.', 'INVALID_STATUS');
        }
        $files = array_column($this->model->rows(UniversityAwardModel::REQUEST_FILES, ['request_id' => $id]), 'file_kind');
        if ($r['kind'] === 'duplicate' && !in_array('affidavit', $files, true)) {
            throw UniversityException::conflict('Attach the affidavit (file_kind affidavit) first.', 'FILES_MISSING');
        }
        if ($r['kind'] === 'correction' && !in_array('evidence', $files, true)) {
            throw UniversityException::conflict('Attach the evidence for the correction (file_kind evidence) first.', 'FILES_MISSING');
        }
        $this->model->transaction(function () use ($actor, $id) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $r = $this->model->row(UniversityAwardModel::REQUESTS, ['id' => $id], true);
            if ($r['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft request can be submitted.', 'INVALID_STATUS');
            }
            $a = $this->model->academic($actor['branch_id'], (int) $r['student_academic_id']);
            $s = $this->awdSettings($actor['branch_id']);
            $col = ['transcript' => ['fee_transcript', 'feetype_transcript_id'], 'migration' => ['fee_migration', 'feetype_migration_id'],
                'duplicate' => ['fee_duplicate', 'feetype_duplicate_id'], 'correction' => ['fee_correction', 'feetype_correction_id'],
                'absentia_degree' => ['fee_absentia_degree', 'feetype_absentia_id']][$r['kind']];
            $fee = self::dbPaise($s[$col[0]]) * ($r['kind'] === 'transcript' ? (int) $r['copies'] : 1);
            $demand = $r['fee_demand_id'] !== null ? (int) $r['fee_demand_id']
                : $this->raiseFee($actor, $a, $s[$col[1]] === null ? null : (string) $s[$col[1]], $fee, str_replace('_', ' ', ucfirst($r['kind'])) . ' request ' . $r['request_no']);
            $approval = in_array($r['kind'], ['duplicate', 'correction'], true);
            $this->model->update(UniversityAwardModel::REQUESTS, ['id' => $id], ['status' => $approval ? 'in_approval' : 'submitted', 'fee_amount' => self::rupees($fee),
                'fee_demand_id' => $demand, 'submitted_at' => ($this->now)()]);
            if ($approval) {
                $instance = $this->sendForApproval($actor, 'uni_document_request', $id, self::intOrNull($r['workflow_instance_id']), $this->routeUnit($actor['branch_id'], (int) $a['org_unit_id']),
                    $r['request_no'] . ' ' . $r['kind'] . ' ' . $a['enrolment_no']);
                $this->model->update(UniversityAwardModel::REQUESTS, ['id' => $id], ['workflow_instance_id' => $instance]);
            }
            if ($r['kind'] === 'migration') {
                (new UniversityAwardClearanceService($this->model, $this->scopes, $this->audit, $this->today, $this->now))->ensure($actor, $a, 'migration');
            }
            $this->addAwdEvent($actor, $actor['branch_id'], (int) $a['id'], 'request_submitted', UniversityAwardModel::REQUESTS, $id, ['fee' => self::rupees($fee), 'demand_id' => $demand]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'submitted'], 'Document request submitted');

        return $this->request($actor, $id);
    }

    /** M4 decision on a duplicate or correction. Rejection cancels the fee demand if nothing was paid. */
    public function decideRequest(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return;
        }
        $this->model->lockAwdSettings($branchId);
        $r = $this->model->row(UniversityAwardModel::REQUESTS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($r === null || $r['status'] !== 'in_approval') {
            return;
        }
        $next = $status === 'approved' ? 'approved' : ($status === 'rejected' ? 'rejected' : 'draft');
        $this->model->update(UniversityAwardModel::REQUESTS, ['id' => $id], ['status' => $next, 'workflow_instance_id' => $instanceId]);
        $actor = $this->approverActor($branchId, $instanceId);
        if ($next === 'rejected') {
            $this->cancelFee($actor, self::intOrNull($r['fee_demand_id']), 'Request ' . $r['request_no'] . ' rejected');
        }
        $this->addAwdEvent($actor, $branchId, (int) $r['student_academic_id'], 'request_' . $next, UniversityAwardModel::REQUESTS, $id);
    }

    /** {paper_serial?} — the offices issue a submitted (or approved) request once its fee is paid or waived. */
    public function issueRequest(array $actor, int $id, array $input): array
    {
        $this->assertAwdReady($actor);
        $r = $this->requireRequest($actor, $id);
        $r['kind'] === 'migration' ? $this->assertRegistrarOffice($actor) : $this->assertExamOffice($actor);
        $errors = [];
        $paper = $this->text($input['paper_serial'] ?? null, 40, 'paper_serial', $errors, false, 'Paper serial');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $docId = $this->model->transaction(function () use ($actor, $id, $paper) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $r = $this->model->row(UniversityAwardModel::REQUESTS, ['id' => $id], true);
            $ready = in_array($r['kind'], ['duplicate', 'correction'], true) ? 'approved' : 'submitted';
            if ($r['status'] !== $ready) {
                throw UniversityException::conflict('The request is ' . str_replace('_', ' ', $r['status']) . ($ready === 'approved' ? '; it is issued after approval.' : '.'), 'INVALID_STATUS');
            }
            if (!$this->feeCleared(self::intOrNull($r['fee_demand_id']))) {
                throw UniversityException::conflict('The fee (U7 demand ' . $r['fee_demand_id'] . ') is not paid yet.', 'FEE_DUE');
            }
            $a = $this->model->academic($actor['branch_id'], (int) $r['student_academic_id'], true);
            switch ($r['kind']) {
                case 'transcript':
                    $docId = $this->issueTranscript($actor, $a, (int) $r['copies']);
                    break;
                case 'migration':
                    $docId = $this->issueMigration($actor, $a, $paper);
                    break;
                case 'absentia_degree':
                    $w = $this->model->award($actor['branch_id'], (int) $r['award_id'], true);
                    $docId = $this->degreeFor($actor, $w, []);
                    break;
                case 'duplicate':
                    $old = $this->model->document($actor['branch_id'], (int) $r['document_id'], true);
                    if ($old['status'] !== 'valid') {
                        throw UniversityException::conflict('The original is ' . $old['status'] . '.', 'INVALID_STATUS');
                    }
                    $w = $old['award_id'] === null ? null : $this->model->award($actor['branch_id'], (int) $old['award_id']);
                    $snapshot = (array) json_decode((string) $old['snapshot'], true);
                    $snapshot['issued_on'] = ($this->today)();
                    $snapshot['original_serial_no'] = $old['serial_no'];
                    $docId = $this->write($actor, (string) $old['kind'], $a, $w, $snapshot, ['paper_serial' => $paper, 'is_duplicate' => true], [$old, 'replaced']);
                    break;
                default:
                    $old = $this->model->document($actor['branch_id'], (int) $r['document_id'], true);
                    if ($old['status'] !== 'valid') {
                        throw UniversityException::conflict('The document to correct is ' . $old['status'] . '.', 'INVALID_STATUS');
                    }
                    $corr = (array) json_decode((string) $r['correction'], true);
                    $this->model->update(UniversityAwardModel::AWARDS, ['id' => (int) $old['award_id']], $corr + ['name_confirmed_at' => ($this->now)(), 'name_confirmed_by' => (int) $actor['id'],
                        'name_confirmed_by_type' => self::actorKind($actor)]);
                    $w = $this->model->award($actor['branch_id'], (int) $old['award_id']);
                    $extra = array_intersect_key((array) json_decode((string) $old['snapshot'], true), ['convocation' => true, 'medal' => true]);
                    $docId = $this->write($actor, (string) $old['kind'], $a, $w, $this->snapshot((string) $old['kind'], $a, $w, $extra), ['paper_serial' => $paper], [$old, 'superseded']);
            }
            $this->model->update(UniversityAwardModel::REQUESTS, ['id' => $id], ['status' => 'issued', 'issued_document_id' => $docId, 'issued_at' => ($this->now)()]);

            return $docId;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'issued', 'document_id' => $docId], 'Document request issued');

        return $this->request($actor, $id) + ['document' => $this->document($actor, $docId)];
    }

    /** {dispatched_on, dispatch_ref} — post tracking number, the email it went to, or who collected it. */
    public function dispatch(array $actor, int $id, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertOffice($actor);
        $r = $this->requireRequest($actor, $id);
        if ($r['status'] !== 'issued') {
            throw UniversityException::conflict('Only an issued request is dispatched.', 'INVALID_STATUS');
        }
        $errors = [];
        $on = $this->date($input['dispatched_on'] ?? ($this->today)(), 'dispatched_on', $errors, true, 'Dispatched on');
        $ref = $this->text($input['dispatch_ref'] ?? null, 100, 'dispatch_ref', $errors, true, 'Tracking no / email / collected by');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->update(UniversityAwardModel::REQUESTS, ['id' => $id], ['dispatched_on' => $on, 'dispatch_ref' => $ref]);
        $this->addAwdEvent($actor, $actor['branch_id'], (int) $r['student_academic_id'], 'request_dispatched', UniversityAwardModel::REQUESTS, $id, ['ref' => $ref]);

        return $this->request($actor, $id);
    }

    /** {reason} — the student (own draft or submitted) or the offices; an unpaid fee demand is cancelled. */
    public function cancelRequest(array $actor, int $id, array $input): array
    {
        $this->assertAwdReady($actor);
        $r = $this->requireRequest($actor, $id);
        if (!self::isStudent($actor)) {
            $this->assertOffice($actor);
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $allowed = self::isStudent($actor) ? ['draft', 'submitted'] : ['draft', 'submitted', 'approved'];
        $this->model->transaction(function () use ($actor, $id, $reason, $allowed) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $r = $this->model->row(UniversityAwardModel::REQUESTS, ['id' => $id], true);
            if (!in_array($r['status'], $allowed, true)) {
                throw UniversityException::conflict('A request that is ' . str_replace('_', ' ', $r['status']) . ' cannot be cancelled here.', 'INVALID_STATUS');
            }
            $this->model->update(UniversityAwardModel::REQUESTS, ['id' => $id], ['status' => 'cancelled', 'cancel_reason' => $reason]);
            $this->cancelFee($actor, self::intOrNull($r['fee_demand_id']), 'Request ' . $r['request_no'] . ' cancelled');
            $this->addAwdEvent($actor, $actor['branch_id'], (int) $r['student_academic_id'], 'request_cancelled', UniversityAwardModel::REQUESTS, $id, ['reason' => $reason]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $r['status']], ['status' => 'cancelled'], 'Document request cancelled');

        return $this->request($actor, $id);
    }
}
