<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultySupport.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * Shared pieces of the U6 services (design
 * docs/university/E6_U6_Degrees_Transcripts_Convocation_Design.html). Used
 * together with UniversityFacultySupport (input and money helpers). Expects
 * $this->model (UniversityAwardModel), $this->scopes, $this->audit,
 * $this->today, $this->now; workflow services $this->workflow; document
 * services $this->secret, $this->verifyBase, $this->pdf; file services
 * $this->fileRoot.
 *
 * Who (U6-Q1): the exam office (administrator or M3 position coe) runs
 * clearance setup, eligibility, award lists, documents, medals and NAD; the
 * registrar's office (administrator or registrar) runs convocations and
 * migration certificates; both read everything. Staff whose M3 scope covers
 * a programme's unit read its students; clearance signers act on their own
 * section items; a student (student login) reads and requests their own.
 */
trait UniversityAwardSupport
{
    use UniversityFacultySupport;

    public const DOC_TYPES = ['uni_award_list', 'uni_document_request', 'uni_medal_list', 'uni_award_withdrawal'];
    public const DOC_KINDS = ['transcript', 'marksheet', 'provisional', 'degree', 'migration', 'medal'];
    public const DEFAULT_PATTERNS = ['transcript' => 'TR{YY}{SEQ6}', 'marksheet' => 'CM{YY}{SEQ6}', 'provisional' => 'PC{YY}{SEQ6}', 'degree' => 'DG{YY}{SEQ6}',
        'migration' => 'MG{YY}{SEQ6}', 'medal' => 'MD{YY}{SEQ4}'];

    private static array $AWD_DEFAULTS = ['is_live' => '0', 'university_name' => null, 'address_line' => null, 'tagline' => null, 'logo_file' => null, 'seal_file' => null,
        'signatories' => null, 'degree_print_mode' => 'full', 'stationery_layout' => null, 'name_confirmation' => '1', 'fee_transcript' => '0.00', 'feetype_transcript_id' => null,
        'fee_migration' => '0.00', 'feetype_migration_id' => null, 'fee_duplicate' => '0.00', 'feetype_duplicate_id' => null, 'fee_correction' => '0.00',
        'feetype_correction_id' => null, 'fee_absentia_degree' => '0.00', 'feetype_absentia_id' => null, 'feetype_convocation_id' => null, 'guest_limit' => '2',
        'nad_columns' => null, 'list_prefix' => 'AWL', 'notification_prefix' => 'AWN', 'request_prefix' => 'DRQ', 'nad_prefix' => 'NAD', 'live_by' => null, 'live_at' => null];

    private array $officeCache = [];

    private function assertAwdReady(array $actor): void
    {
        if (!$this->model->isAwardAvailable()) {
            throw new UniversityException(503, 'Degrees and convocation are not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('Degrees and convocation are only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
    }

    private function awdSettings(int $branchId): array
    {
        return array_intersect_key(($this->model->awdSettings($branchId) ?? []) + self::$AWD_DEFAULTS, self::$AWD_DEFAULTS);
    }

    private function isAwdLive(int $branchId): bool
    {
        return (int) $this->awdSettings($branchId)['is_live'] === 1;
    }

    private function assertAwdLive(int $branchId): void
    {
        if (!$this->isAwdLive($branchId)) {
            throw UniversityException::conflict('Degrees and convocation are not switched on yet. The exam office switches U6 on after the setup check (award-settings/check).', 'AWARDS_NOT_LIVE');
        }
    }

    // ------------------------------------------------------------------ who

    private static function isStudent(array $actor): bool
    {
        return ($actor['role'] ?? '') === 'student';
    }

    private static function actorKind(array $actor): string
    {
        return self::isStudent($actor) ? 'student' : (!empty($actor['is_admin']) ? 'admin' : 'staff');
    }

    private function holds(array $actor, string $position): bool
    {
        if (self::isStudent($actor)) {
            return false;
        }
        if (!empty($actor['is_admin'])) {
            return true;
        }

        return $this->officeCache[$position . ':' . $actor['id']] ??= $this->model->holdsPosition($actor['branch_id'], (int) $actor['id'], $position, ($this->today)());
    }

    private function isExamOffice(array $actor): bool
    {
        return $this->holds($actor, 'coe');
    }

    private function isRegistrarOffice(array $actor): bool
    {
        return $this->holds($actor, 'registrar');
    }

    private function isOffice(array $actor): bool
    {
        return $this->isExamOffice($actor) || $this->isRegistrarOffice($actor);
    }

    private function assertExamOffice(array $actor): void
    {
        if (!$this->isExamOffice($actor)) {
            throw new UniversityException(403, 'Only the exam office (administrator or Controller of Examinations) can do this.', 'FORBIDDEN');
        }
    }

    private function assertRegistrarOffice(array $actor): void
    {
        if (!$this->isRegistrarOffice($actor)) {
            throw new UniversityException(403, 'Only the registrar\'s office (administrator or Registrar) can do this.', 'FORBIDDEN');
        }
    }

    private function assertOffice(array $actor): void
    {
        if (!$this->isOffice($actor)) {
            throw new UniversityException(403, 'Only the exam office or the registrar\'s office can do this.', 'FORBIDDEN');
        }
    }

    private function assertStaffLogin(array $actor): void
    {
        if (self::isStudent($actor)) {
            throw new UniversityException(403, 'A student cannot do this.', 'FORBIDDEN');
        }
    }

    /** Units a staff member reads (M3 scope); null = everything (the offices). */
    private function readUnits(array $actor): ?array
    {
        if ($this->isOffice($actor)) {
            return null;
        }

        return $this->scopes === null || self::isStudent($actor) ? [] : $this->scopes->unitIdsFor($actor['branch_id'], (int) $actor['id']);
    }

    private function canSeeAcademic(array $actor, array $a): bool
    {
        if (self::isStudent($actor)) {
            return (int) $a['student_id'] === (int) $actor['id'];
        }
        $units = $this->readUnits($actor);

        return $units === null || in_array((int) $a['org_unit_id'], $units, true);
    }

    private function requireAcademic(array $actor, $id, bool $lock = false): array
    {
        $aid = self::id($id);
        $a = $aid === null ? null : $this->model->academic($actor['branch_id'], $aid, $lock);
        if ($a === null || !$this->canSeeAcademic($actor, $a)) {
            throw UniversityException::notFound('Student not found.');
        }

        return $a;
    }

    /** The student's own U3 records (newest first); NOT_FOUND when they have none. */
    private function ownAcademics(array $actor): array
    {
        $rows = $this->model->academicsOfStudent($actor['branch_id'], (int) $actor['id']);
        if ($rows === []) {
            throw UniversityException::notFound('You have no university student record.');
        }

        return $rows;
    }

    private function requireAward(array $actor, $id, bool $lock = false): array
    {
        $wid = self::id($id);
        $w = $wid === null ? null : $this->model->award($actor['branch_id'], $wid, $lock);
        if ($w === null) {
            throw UniversityException::notFound('Award not found.');
        }
        if (self::isStudent($actor) ? (int) $w['student_id'] !== (int) $actor['id'] : !$this->canSeeAcademic($actor, $w)) {
            throw UniversityException::notFound('Award not found.');
        }

        return $w;
    }

    private static function studentName(array $row): string
    {
        return trim(($row['firstname'] ?? '') . ' ' . ($row['lastname'] ?? ''));
    }

    // ------------------------------------------------------------------ history

    private function addAwdEvent(array $actor, int $branchId, ?int $academicId, string $event, ?string $refTable = null, ?int $refId = null, array $details = []): void
    {
        $this->model->insert(UniversityAwardModel::AWD_EVENTS, ['fk_branchID' => $branchId, 'student_academic_id' => $academicId, 'event' => mb_substr($event, 0, 40),
            'ref_table' => $refTable, 'ref_id' => $refId, 'details' => $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE),
            'actor_id' => isset($actor['id']) ? (int) $actor['id'] : null, 'actor_type' => $actor === [] ? 'system' : self::actorKind($actor), 'created_at' => ($this->now)()]);
    }

    // ------------------------------------------------------------------ numbers

    /** AWL/2026/0001 style number from a settings sequence. */
    private function takeAwdNo(int $branchId, string $kind): string
    {
        $s = $this->awdSettings($branchId);
        $seq = $this->model->takeAwdNumber($branchId, 'next_' . $kind . '_no');

        return $s[$kind . '_prefix'] . '/' . substr(($this->today)(), 0, 4) . '/' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /** Document serial from number series {kind} (default pattern seeded on first use); running number per calendar year or for ever. */
    private function nextSerial(int $branchId, string $kind, ?string $programmeCode, int $actorId): string
    {
        $series = $this->model->numberSeries($branchId, $kind);
        if ($series === null) {
            $this->model->saveNumberSeries($branchId, $kind, ['pattern' => self::DEFAULT_PATTERNS[$kind], 'seq_scope' => 'year', 'updated_by' => $actorId]);
            $series = $this->model->numberSeries($branchId, $kind);
        }
        $year = substr(($this->today)(), 0, 4);
        $scopeKey = $series['seq_scope'] === 'year' ? 'Y' . $year : 'ALL';
        $prog = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $programmeCode));
        for ($i = 0; $i < 50; $i++) {
            $seq = $this->model->nextCounter((int) $series['id'], $scopeKey);
            $serial = (string) preg_replace_callback('/\{(YYYY|YY|PROG|SEQ([3-6]))\}/', static function (array $m) use ($year, $prog, $seq): string {
                if ($m[1] === 'YYYY') {
                    return $year;
                }
                if ($m[1] === 'YY') {
                    return substr($year, 2);
                }

                return $m[1] === 'PROG' ? $prog : str_pad((string) $seq, (int) $m[2], '0', STR_PAD_LEFT);
            }, (string) $series['pattern']);
            if (strlen($serial) > 40) {
                throw UniversityException::conflict('The ' . $kind . ' number pattern makes numbers longer than 40 characters. Shorten it.', 'PATTERN_TOO_LONG');
            }
            if (!$this->model->serialTaken($branchId, $serial)) {
                return $serial;
            }
        }
        throw UniversityException::conflict('Could not find a free ' . $kind . ' number. Check the pattern.', 'SERIES_EXHAUSTED');
    }

    // ------------------------------------------------------------------ QR token (shared with the public exam-verify page)

    private function docToken(int $branchId, string $serial): string
    {
        if (strlen((string) $this->secret) < 16) {
            throw UniversityException::conflict('Documents need the exam key (UNIVEXAM_SECRET_KEY) or the application encryption key to be set on the server. Please contact support.', 'NOT_CONFIGURED');
        }

        return $branchId . '-D' . substr(rtrim(strtr(base64_encode(hash_hmac('sha256', 'uniawd-document|' . $branchId . '|' . $serial, $this->secret, true)), '+/', '-_'), '='), 0, 43);
    }

    private static function docTokenHash(string $token): string
    {
        return hash('sha256', substr($token, (int) strpos($token, '-') + 1));
    }

    private function verifyUrl(int $branchId, string $serial): string
    {
        return rtrim((string) $this->verifyBase, '/') . '/' . rawurlencode($this->docToken($branchId, $serial));
    }

    // ------------------------------------------------------------------ approvals

    private function needWorkflow(): void
    {
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
    }

    private function routeUnit(int $branchId, ?int $unitId): int
    {
        $unit = $unitId ?? $this->model->rootUnitId($branchId);
        if ($unit === null) {
            throw UniversityException::conflict('Create the university org unit tree first (approvals need a unit).', 'NO_ORG_UNIT');
        }

        return $unit;
    }

    /** Sends a document into M4, or resubmits a returned one. Returns the instance id. */
    private function sendForApproval(array $actor, string $type, int $id, ?int $instanceId, int $unitId, string $ref): int
    {
        $this->needWorkflow();
        if ($instanceId !== null && ($this->workflow->instanceDetail($actor, $instanceId)['status'] ?? null) === 'returned') {
            $this->workflow->resubmit($actor, $instanceId, []);

            return $instanceId;
        }
        $i = $this->workflow->submit($actor, ['document_type' => $type, 'document_id' => $id, 'org_unit_id' => $unitId, 'document_ref' => mb_substr($ref, 0, 60)], true);

        return (int) $i['id'];
    }

    // ------------------------------------------------------------------ other modules

    /** Raises a U7 manual demand (U6-Q7, Q9) when the amount is above 0, the fee type is set and U7 is installed. @return int|null demand id */
    private function raiseFee(array $actor, array $academic, ?string $feetypeId, int $paise, string $description): ?int
    {
        if ($paise <= 0 || $feetypeId === null || !$this->model->db->table_exists('uni_fee_demands')) {
            return null;
        }
        require_once __DIR__ . '/UniversityFeeDemandService.php';
        require_once APPPATH . 'models/UniversityFeeModel.php';
        $fees = new UniversityFeeDemandService(new UniversityFeeModel(), null, $this->audit, null, null, $this->today, $this->now);
        $d = $fees->createDemand(['id' => (int) ($actor['id'] ?? 0), 'branch_id' => (int) $academic['fk_branchID'], 'is_admin' => true, 'ip' => null],
            ['student_academic_id' => (int) $academic['id'], 'kind' => 'manual', 'remarks' => mb_substr('U6: ' . $description, 0, 500),
                'lines' => [['feetype_id' => (int) $feetypeId, 'description' => mb_substr($description, 0, 200), 'due_date' => ($this->today)(), 'amount' => self::rupees($paise)]]]);

        return (int) $d['id'];
    }

    /** Paid (settled) or waived (written off); true when there is no demand. */
    private function feeCleared(?int $demandId): bool
    {
        if ($demandId === null) {
            return true;
        }
        $d = $this->model->demand($demandId);

        return $d === null || in_array($d['status'], ['settled', 'written_off'], true);
    }

    private function cancelFee(array $actor, ?int $demandId, string $reason): void
    {
        if ($demandId === null) {
            return;
        }
        $d = $this->model->demand($demandId);
        if ($d === null || $d['status'] !== 'open') {
            return;
        }
        require_once __DIR__ . '/UniversityFeeDemandService.php';
        require_once APPPATH . 'models/UniversityFeeModel.php';
        $fees = new UniversityFeeDemandService(new UniversityFeeModel(), null, $this->audit, null, null, $this->today, $this->now);
        try {
            $fees->cancelDemand(['id' => (int) ($actor['id'] ?? 0), 'branch_id' => (int) $d['fk_branchID'], 'is_admin' => true, 'ip' => null], $demandId, ['reason' => mb_substr($reason, 0, 500)]);
        } catch (UniversityException $e) {
            // A demand with money received stays: the fee office refunds it in U7.
        }
    }

    /** U3 status of the record (U6-Q4): passed_out on award, exited for an NEP exit award. Skipped when U3 already moved it. */
    private function u3Status(array $actor, array $academic, string $event, string $date, string $reason, ?string $reference = null): bool
    {
        require_once __DIR__ . '/UniversityStudentService.php';
        require_once APPPATH . 'models/UniversityStudentModel.php';
        require_once APPPATH . 'models/UniversityScopeModel.php';
        $row = $this->model->row('uni_student_academic', ['id' => (int) $academic['id']]);
        if ($row === null || !in_array($row['status'], UniversityStudentService::EVENTS[$event][0], true)) {
            return false;
        }
        $u3 = new UniversityStudentService(new UniversityStudentModel(), new UniversityScopeService(new UniversityScopeModel()), $this->audit, $this->today);
        $u3->changeStatusFromAward(['id' => (int) ($actor['id'] ?? 0), 'branch_id' => (int) $academic['fk_branchID'], 'ip' => null], (int) $academic['id'],
            ['event' => $event, 'effective_date' => min($date, ($this->today)()), 'reason' => mb_substr('U6: ' . $reason, 0, 500), 'reference_no' => $reference]);

        return true;
    }

    // ------------------------------------------------------------------ files and PDF

    private function readUpload(?array $file): array
    {
        $path = is_array($file) ? (string) ($file['path'] ?? '') : '';
        if ($path === '' || !is_file($path)) {
            throw UniversityException::validation(['file' => 'Attach the file.']);
        }
        $size = (int) filesize($path);
        if ($size <= 0 || $size > 10485760) {
            throw UniversityException::validation(['file' => 'The file must be between 1 byte and 10 MB.']);
        }
        $content = (string) file_get_contents($path);
        foreach ([['%PDF-', 'application/pdf'], ["\xFF\xD8\xFF", 'image/jpeg'], ["\x89PNG\r\n\x1A\n", 'image/png']] as [$magic, $mime]) {
            if (str_starts_with($content, $magic)) {
                $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) ($file['name'] ?? 'file')));

                return ['content' => $content, 'name' => mb_substr($name !== '' ? $name : 'file', 0, 150), 'mime' => $mime];
            }
        }
        throw UniversityException::validation(['file' => 'The file must be PDF, JPEG or PNG.']);
    }

    /** Writes bytes under secure/uniawd/{branch}/{folder}/ and returns the relative path. */
    private function storeFile(int $branchId, string $folder, string $content, string $ext = 'bin'): string
    {
        if ($this->fileRoot === null) {
            throw new RuntimeException('Award file storage is not configured.');
        }
        $relative = $branchId . '/' . $folder . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        $full = rtrim($this->fileRoot, '/\\') . '/' . $relative;
        if (!is_dir(dirname($full)) && !mkdir(dirname($full), 0750, true) && !is_dir(dirname($full))) {
            throw new RuntimeException('Cannot create the award file folder.');
        }
        if (file_put_contents($full, $content, LOCK_EX) !== strlen($content)) {
            throw new RuntimeException('Cannot write the award file.');
        }

        return $relative;
    }

    private function readStored(string $relative, ?string $sha256 = null): string
    {
        $full = rtrim((string) $this->fileRoot, '/\\') . '/' . $relative;
        if (str_contains($relative, '..') || !is_file($full)) {
            throw UniversityException::notFound('The file is missing from storage.');
        }
        $content = (string) file_get_contents($full);
        if ($sha256 !== null && !hash_equals($sha256, hash('sha256', $content))) {
            throw UniversityException::conflict('The stored file does not match its checksum.', 'FILE_CHANGED');
        }

        return $content;
    }

    /** data: URI of a stored image (logo, seal, signature), or null. */
    private function imageUri(?string $relative): ?string
    {
        if ($relative === null || $relative === '' || $this->fileRoot === null) {
            return null;
        }
        try {
            $content = $this->readStored($relative);
        } catch (Throwable $e) {
            return null;
        }
        $mime = str_starts_with($content, "\x89PNG") ? 'image/png' : 'image/jpeg';

        return 'data:' . $mime . ';base64,' . base64_encode($content);
    }

    private static function h($v): string
    {
        return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    }

    private function renderPdf(string $name, string $css, array $pages): array
    {
        if ($this->pdf === null) {
            throw new RuntimeException('PDF renderer not configured.');
        }
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>' . $css . '</style></head><body>' . implode('<div style="page-break-after:always"></div>', $pages) . '</body></html>';

        return ['filename' => preg_replace('/[^A-Za-z0-9_-]+/', '-', $name) . '.pdf', 'pdf' => $this->pdf->render($html)];
    }

    private static function monthYear(?string $date): string
    {
        return $date === null ? '' : date('F Y', (int) strtotime($date));
    }

    private static function intOrNull($v): ?int
    {
        return $v === null ? null : (int) $v;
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
