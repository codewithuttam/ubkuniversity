<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityGovSupport.php';
require_once __DIR__ . '/UniversityCaseVault.php';

/**
 * Shared pieces of the M18 services (design
 * docs/university/E7_M18_Grievance_Case_Management_Design.html). Built on
 * UniversityGovSupport (M15 seats resolved on a date, number patterns, PDF)
 * and UniversityFacultySupport (input helpers, audit log). Expects
 * $this->model (UniversityCaseModel), $this->audit, $this->today, $this->now,
 * $this->vault (UniversityCaseVault or null), $this->fileRoot and $this->pdf.
 *
 * Who sees a case (M18-Q7) is decided in access() only. A party (complainant,
 * or respondent once served; the head of a respondent unit) gets the party
 * view whatever else they are. Otherwise: the inquiry panel (not recused), the
 * chair / vice-chair / member secretary / convener of the handling body, and
 * after an appeal the appellate body see everything; for standard types also
 * the grievance office (administrator, registrar, grievance_officer) and the
 * other members of the handling body. The competent authority sees decisions,
 * interim relief and actions; for strict types the office and other members
 * see only the register line. A recused member loses everything but that line.
 */
trait UniversityCaseSupport
{
    use UniversityGovSupport;

    public const CASE_STATUSES = ['received', 'acknowledged', 'under_inquiry', 'decided', 'reported', 'action_taken', 'appealed', 'appeal_decided', 'closed', 'conciliated', 'withdrawn'];
    public const OUTCOMES = ['upheld', 'partly_upheld', 'dismissed', 'not_maintainable', 'false_complaint', 'conciliated', 'withdrawn'];
    public const DECIDE_OUTCOMES = ['upheld', 'partly_upheld', 'dismissed', 'not_maintainable', 'false_complaint'];
    public const CHANNELS = ['portal', 'paper', 'email', 'ugc_portal', 'referred'];
    public const ACTION_KINDS = ['warning', 'apology', 'withhold_increment', 'suspension', 'termination', 'debarment', 'counselling', 'compensation', 'none', 'other'];
    public const COMPLAINANT_KINDS = ['student', 'staff', 'external'];
    public const RESPONDENT_KINDS = ['student', 'staff', 'external', 'unit'];
    public const STATEMENT_KINDS = ['notice', 'reply', 'statement', 'submission', 'note'];
    private const TERMINAL = ['closed', 'conciliated', 'withdrawn'];
    private const BEFORE_DECISION = ['received', 'acknowledged', 'under_inquiry'];
    private const MANAGER_ROLES = ['chair', 'vice_chair', 'member_secretary', 'convener'];
    private const OUTCOME_WORDS = ['upheld' => 'Upheld', 'partly_upheld' => 'Partly upheld', 'dismissed' => 'Dismissed', 'not_maintainable' => 'Not maintainable',
        'false_complaint' => 'False or malicious complaint', 'conciliated' => 'Settled by conciliation', 'withdrawn' => 'Withdrawn'];

    private array $accessCache = [];
    private array $caseOfficeCache = [];
    private array $typeCache = [];
    private array $headsCache = [];

    private function assertCaseReady(array $actor, bool $allowStudent = false): void
    {
        if (!$this->model->isCaseAvailable()) {
            throw new UniversityException(503, 'Grievance and case management is not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('Grievance and case management is only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
        if (!$allowStudent && self::isStudent($actor)) {
            throw new UniversityException(403, 'A student login can only use "My cases".', 'FORBIDDEN');
        }
    }

    // ------------------------------------------------------------------ who

    private static function isStudent(array $actor): bool
    {
        return ($actor['role'] ?? '') === 'student';
    }

    private static function actorType(array $actor): string
    {
        if (self::isStudent($actor)) {
            return 'student';
        }

        return !empty($actor['is_admin']) ? 'admin' : 'staff';
    }

    /** Grievance office (M18-Q1): administrator, registrar or grievance_officer today. */
    private function isCaseOffice(array $actor): bool
    {
        if (self::isStudent($actor)) {
            return false;
        }
        if (!empty($actor['is_admin'])) {
            return true;
        }
        $id = (int) $actor['id'];
        if (!isset($this->caseOfficeCache[$id])) {
            $today = ($this->today)();
            $this->caseOfficeCache[$id] = $this->model->holdsPosition($actor['branch_id'], $id, 'registrar', $today)
                || $this->model->holdsPosition($actor['branch_id'], $id, 'grievance_officer', $today);
        }

        return $this->caseOfficeCache[$id];
    }

    private function assertCaseOffice(array $actor): void
    {
        if (!$this->isCaseOffice($actor)) {
            throw new UniversityException(403, 'Only the grievance office (administrator, Registrar or Grievance Officer) can do this.', 'FORBIDDEN');
        }
    }

    private function caseType(int $branchId, int $typeId): array
    {
        return $this->typeCache[$typeId] ??= $this->model->type($branchId, $typeId);
    }

    /** True when the staff member is the person in the seat today (named staff seat whatever its term; ex officio: holder today). */
    private function staffInSeat(int $staffId, array $seat): bool
    {
        if ($seat['seat_kind'] === 'staff') {
            return (int) $seat['staff_id'] === $staffId;
        }
        if ($seat['seat_kind'] === 'ex_officio') {
            return in_array($staffId, $this->model->holdersOn((int) $seat['org_unit_id'], (string) $seat['position_code'], ($this->today)()), true);
        }

        return false;
    }

    private function headedUnits(array $actor): array
    {
        return $this->headsCache[(int) $actor['id']] ??= $this->model->unitsHeadedBy($actor['branch_id'], (int) $actor['id'], ($this->today)());
    }

    /** Parties the actor is in this case (respondents also before service; the caller decides). */
    private function myParties(array $actor, array $parties): array
    {
        $out = [];
        foreach ($parties as $p) {
            if (self::isStudent($actor)) {
                if ($p['student_id'] !== null && (int) $p['student_id'] === (int) $actor['id']) {
                    $out[] = $p;
                }
            } elseif (empty($actor['is_admin'])) {
                if (($p['staff_id'] !== null && (int) $p['staff_id'] === (int) $actor['id'])
                    || ($p['org_unit_id'] !== null && in_array((int) $p['org_unit_id'], $this->headedUnits($actor), true))) {
                    $out[] = $p;
                }
            }
        }

        return $out;
    }

    /**
     * What the actor may see and do in the case (M18-Q7).
     * @return array{level: string, as: ?string, manage: bool, competent: bool, office: bool, recused: bool, party_ids: list<int>, party_role: ?string, presiding: bool}
     */
    private function access(array $actor, array $case): array
    {
        $key = (int) $case['id'] . ':' . $case['status'] . ':' . $case['stage'] . ':' . $case['body_id'];
        if (isset($this->accessCache[$key])) {
            return $this->accessCache[$key];
        }
        $out = ['level' => 'none', 'as' => null, 'manage' => false, 'competent' => false, 'office' => false, 'recused' => false, 'party_ids' => [], 'party_role' => null,
            'presiding' => false];
        $parties = $this->myParties($actor, $this->model->parties((int) $case['id']));
        if ($parties !== []) {
            $visible = array_values(array_filter($parties, static fn ($p) => $p['role'] === 'complainant' || $p['served_on'] !== null));
            if ($visible !== []) {
                $out['level'] = 'party';
                $out['party_ids'] = array_map(static fn ($p) => (int) $p['id'], $visible);
                $out['party_role'] = in_array('complainant', array_column($visible, 'role'), true) ? 'complainant' : 'respondent';
                $out['as'] = $out['party_role'];
            }

            return $this->accessCache[$key] = $out;
        }
        if (self::isStudent($actor)) {
            return $this->accessCache[$key] = $out;
        }
        $strict = $case['confidentiality'] === 'strict';
        $type = $this->caseType((int) $case['fk_branchID'], (int) $case['type_id']);
        $office = $this->isCaseOffice($actor);
        $out['office'] = $office;
        $staffId = empty($actor['is_admin']) ? (int) $actor['id'] : 0;
        $today = ($this->today)();
        $mine = [];
        foreach ($this->model->panel((int) $case['id']) as $row) {
            if ($staffId > 0 && $this->staffInSeat($staffId, $row)) {
                if ($row['recused_on'] !== null) {
                    $out['recused'] = true;
                } else {
                    $mine[] = $row;
                }
            }
        }
        $roleIn = function (int $bodyId, array $roles) use ($actor, $staffId, $today): ?bool {
            if ($staffId === 0) {
                return null;
            }
            $seats = $this->model->seatsOfStaff($actor['branch_id'], $staffId, $today, $bodyId);
            if ($seats === []) {
                return null;
            }
            foreach ($seats as $s) {
                if (in_array($s['role'], $roles, true)) {
                    return true;
                }
            }

            return false;
        };
        $bodyRole = $roleIn((int) $case['body_id'], self::MANAGER_ROLES);
        $appeal = $case['stage'] === 'appeal' ? $this->model->appeal((int) $case['id']) : null;
        $appRole = $appeal === null ? null : $roleIn((int) $appeal['appellate_body_id'], self::MANAGER_ROLES);
        $presiding = static fn (string $stage) => in_array(true, array_map(static fn ($r) => $r['stage'] === $stage && $r['role'] === 'presiding', $mine), true);
        if ($out['recused']) {
            $bodyRole = null;
            $appRole = null;
            $mine = [];
        }
        $panel = $mine !== [];
        $full = $panel || $bodyRole === true || $appRole !== null || (!$strict && ($office || $bodyRole !== null));
        if ($full) {
            $out['level'] = 'full';
            $out['as'] = $panel ? 'panel' : ($appRole !== null ? 'appellate' : ($bodyRole !== null ? 'body' : 'office'));
            $out['presiding'] = $presiding($case['stage']);
            $out['manage'] = $case['stage'] === 'first'
                ? ($out['presiding'] || $bodyRole === true || (!$strict && $office))
                : ($out['presiding'] || $appRole === true || (!$strict && $office));
        }
        // The competent authority comes in only once a report is issued or interim relief is asked for.
        if ($type['competent_position_code'] !== null && $staffId > 0 && $this->model->holdsPosition($actor['branch_id'], $staffId, (string) $type['competent_position_code'], $today)) {
            $issued = array_filter($this->model->decisions((int) $case['id']), static fn ($d) => $d['issued_on'] !== null);
            $out['competent'] = $issued !== [] || $this->model->interims((int) $case['id']) !== [];
        }
        if ($out['level'] === 'none') {
            if ($out['competent']) {
                $out['level'] = 'competent';
                $out['as'] = 'competent';
            } elseif ($office || $bodyRole !== null || $out['recused']) {
                $out['level'] = 'register';
                $out['as'] = $office ? 'office' : 'body';
            }
        }

        return $this->accessCache[$key] = $out;
    }

    private function forgetAccess(): void
    {
        $this->accessCache = [];
    }

    /** The case if the actor may see it at all; 404 otherwise (a case's existence is not confirmed to outsiders). */
    private function requireCase(array $actor, $id, bool $lock = false): array
    {
        $cid = self::id($id);
        $case = $cid === null ? null : $this->model->caseRow($actor['branch_id'], $cid, $lock);
        if ($case === null) {
            throw UniversityException::notFound('Case not found.');
        }
        $access = $this->access($actor, $case);
        if ($access['level'] === 'none') {
            throw UniversityException::notFound('Case not found.');
        }

        return [$case, $access];
    }

    private function requireManager(array $actor, $id, bool $lock = true): array
    {
        [$case, $access] = $this->requireCase($actor, $id, $lock);
        if (!$access['manage']) {
            throw new UniversityException(403, $case['confidentiality'] === 'strict'
                ? 'Only the presiding officer, chair or member secretary of the cell handling this case can do this.'
                : 'Only the cell handling this case (or the grievance office) can do this.', 'FORBIDDEN');
        }

        return [$case, $access];
    }

    private static function assertOpen(array $case): void
    {
        if (in_array($case['status'], self::TERMINAL, true)) {
            throw UniversityException::conflict('Case ' . $case['case_no'] . ' is ' . $case['status'] . '.', 'CASE_CLOSED');
        }
    }

    private static function assertStatus(array $case, array $allowed, string $what): void
    {
        if (!in_array($case['status'], $allowed, true)) {
            throw UniversityException::conflict('Cannot ' . $what . ' while the case is ' . str_replace('_', ' ', $case['status']) . '.', 'WRONG_STATUS');
        }
    }

    // ------------------------------------------------------------------ encryption and files

    /** Strict types need the case key before anything is stored (M18-Q8). */
    private function assertKeyFor(array $typeOrCase): void
    {
        if (($typeOrCase['confidentiality'] ?? 'standard') === 'strict' && ($this->vault === null || !$this->vault->configured())) {
            throw UniversityException::conflict('Confidential case types need the case key (' . UniversityCaseVault::ENV_KEY . ') on the server. Please contact support.', 'NOT_CONFIGURED');
        }
    }

    /** @return array{0: ?string, 1: int} stored text and is_encrypted */
    private function seal(array $case, ?string $text): array
    {
        if ($text === null || $case['confidentiality'] !== 'strict') {
            return [$text, 0];
        }
        $this->assertKeyFor($case);

        return [$this->vault->encryptText($text), 1];
    }

    private function unseal(?string $text, $encrypted): ?string
    {
        if ($text === null || (int) $encrypted !== 1) {
            return $text;
        }
        if ($this->vault === null) {
            throw UniversityException::conflict('The case key (' . UniversityCaseVault::ENV_KEY . ') is not configured on the server. Please contact support.', 'NOT_CONFIGURED');
        }

        return $this->vault->decryptText($text);
    }

    /** PDF, JPEG, PNG, MP3 or MP4 up to 20 MB (M18-Q5). */
    private function readCaseUpload(?array $file): array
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
        $kind = null;
        if (str_starts_with($content, '%PDF-')) {
            $kind = ['application/pdf', 'pdf'];
        } elseif (str_starts_with($content, "\xFF\xD8\xFF")) {
            $kind = ['image/jpeg', 'jpg'];
        } elseif (str_starts_with($content, "\x89PNG\r\n\x1A\n")) {
            $kind = ['image/png', 'png'];
        } elseif (str_starts_with($content, 'ID3') || str_starts_with($content, "\xFF\xFB") || str_starts_with($content, "\xFF\xF3")) {
            $kind = ['audio/mpeg', 'mp3'];
        } elseif (strlen($content) > 12 && substr($content, 4, 4) === 'ftyp') {
            $kind = ['video/mp4', 'mp4'];
        }
        if ($kind === null) {
            throw UniversityException::validation(['file' => 'The file must be PDF, JPEG, PNG, MP3 or MP4.']);
        }
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) ($file['name'] ?? 'file')));

        return ['content' => $content, 'name' => mb_substr($name !== '' ? $name : 'file', 0, 150), 'mime' => $kind[0], 'ext' => $kind[1], 'size' => $size];
    }

    /** Stores a case file: encrypted in the vault for strict types, plain under secure/unicase/ otherwise. @return array{0: string, 1: int} */
    private function storeCaseFile(array $case, string $content, string $ext): array
    {
        if ($case['confidentiality'] === 'strict') {
            $this->assertKeyFor($case);

            return [$this->vault->put((int) $case['fk_branchID'] . '/case/' . (int) $case['id'], $content), 1];
        }

        return [$this->storeFile((int) $case['fk_branchID'], 'case/' . (int) $case['id'], $content, $ext), 0];
    }

    private function readCaseFile(array $file): string
    {
        if ((int) $file['is_encrypted'] === 1) {
            if ($this->vault === null) {
                throw UniversityException::conflict('The case key (' . UniversityCaseVault::ENV_KEY . ') is not configured on the server. Please contact support.', 'NOT_CONFIGURED');
            }

            return $this->vault->get((string) $file['file_path'], (string) $file['sha256']);
        }

        return $this->readStored((string) $file['file_path'], (string) $file['sha256']);
    }

    // ------------------------------------------------------------------ history, deadlines, access log

    private function event(array $actor, int $caseId, string $event, ?string $from, ?string $to, ?string $note, ?string $oldDue = null, ?string $newDue = null): void
    {
        $this->model->insert(UniversityCaseModel::EVENTS, ['case_id' => $caseId, 'event' => $event, 'from_status' => $from, 'to_status' => $to, 'old_due' => $oldDue,
            'new_due' => $newDue, 'note' => $note === null ? null : mb_substr($note, 0, 1000), 'actor_id' => $actor === [] ? null : (int) $actor['id'],
            'actor_type' => $actor === [] ? 'system' : self::actorType($actor), 'created_at' => ($this->now)()]);
    }

    /** Moves the case to a status with its next deadline, and writes the history row. */
    private function moveTo(array $actor, array $case, string $status, ?string $dueOn, ?string $dueWhat, string $event, ?string $note, array $extra = []): void
    {
        $this->model->update(UniversityCaseModel::CASES, ['id' => (int) $case['id']], ['status' => $status, 'due_on' => $dueOn, 'due_what' => $dueOn === null ? null : $dueWhat] + $extra);
        $this->event($actor, (int) $case['id'], $event, $case['status'], $status, $note, $case['due_on'], $dueOn);
        $this->forgetAccess();
    }

    private function logAccess(array $actor, array $case, array $access, string $what, ?int $refId = null): void
    {
        $this->model->insert(UniversityCaseModel::ACCESS_LOG, ['fk_branchID' => (int) $case['fk_branchID'], 'case_id' => (int) $case['id'], 'what' => $what, 'ref_id' => $refId,
            'access_as' => (string) $access['as'], 'actor_id' => (int) $actor['id'], 'actor_type' => self::actorType($actor),
            'ip' => isset($actor['ip']) ? mb_substr((string) $actor['ip'], 0, 45) : null, 'created_at' => ($this->now)()]);
    }

    private function isOverdue(array $case): bool
    {
        return $case['closed_on'] === null && $case['due_on'] !== null && $case['due_on'] < ($this->today)();
    }

    // ------------------------------------------------------------------ numbers and routing

    /** Takes the next case number (type row locked by the caller). */
    private function takeCaseNo(array $type): string
    {
        $year = substr(($this->today)(), 0, 4);
        $pattern = (string) $type['number_pattern'];
        for ($i = 0; $i < 50; $i++) {
            $seq = $this->model->takeTypeSeq((int) $type['id'], (int) $year);
            $no = self::formatNumber($pattern, (string) $type['code'], null, null, $year, $seq);
            if (!$this->model->caseNoTaken((int) $type['fk_branchID'], $no)) {
                return $no;
            }
        }
        throw UniversityException::conflict('Could not find a free case number. Check the number pattern of ' . $type['name'] . '.', 'SERIES_EXHAUSTED');
    }

    /** Handling body for a complainant unit (M18-Q3): nearest mapped unit up the M2 tree, else the type's default body. */
    private function routeBody(array $type, ?int $unitId): int
    {
        if ($unitId !== null) {
            $map = [];
            foreach ($this->model->typeBodies((int) $type['id']) as $r) {
                $map[(int) $r['org_unit_id']] = (int) $r['body_id'];
            }
            foreach ($this->model->unitChain((int) $type['fk_branchID'], $unitId) as $u) {
                if (isset($map[$u])) {
                    return $map[$u];
                }
            }
        }

        return (int) $type['body_id'];
    }

    // ------------------------------------------------------------------ panel

    /**
     * A body that can take a case today: active, with a chair, vice-chair, member secretary or convener seat filled. An appellate body of a standard
     * type may instead have any filled seat (an outside Ombudsperson cannot be chair; the grievance office records the appeal for them).
     */
    private function assertBodyCanHandle(array $body, bool $officeMayRun = false): void
    {
        self::assertBodyActive($body);
        $today = ($this->today)();
        $filled = false;
        foreach ($this->model->seats((int) $body['id'], $today) as $s) {
            if ($this->holderOf($s, $today)['vacant']) {
                continue;
            }
            $filled = true;
            if (in_array($s['role'], self::MANAGER_ROLES, true)) {
                return;
            }
        }
        if ($officeMayRun && $filled) {
            return;
        }
        throw UniversityException::conflict($body['name'] . ' has no chair or member secretary today, so it cannot take a case.', 'BODY_NOT_READY');
    }

    /**
     * Creates the panel of a stage from the body's voting seats on the date (M18-Q5): presiding = chair seat (else vice-chair, member secretary,
     * convener); outsiders as external members; seat holders who are parties are recused at once.
     */
    private function createPanel(array $actor, array $case, int $bodyId, string $stage, string $date): void
    {
        $seats = array_values(array_filter($this->model->seats($bodyId, $date), static fn ($s) => (int) $s['is_voting'] === 1));
        $parties = $this->model->parties((int) $case['id']);
        $partyStaff = array_map('intval', array_filter(array_column($parties, 'staff_id')));
        $partyStudents = array_map('intval', array_filter(array_column($parties, 'student_id')));
        $presidingSeat = null;
        foreach (['chair', 'vice_chair', 'member_secretary', 'convener'] as $role) {
            foreach ($seats as $s) {
                if ($s['role'] === $role && !$this->holderOf($s, $date)['vacant']) {
                    $presidingSeat = (int) $s['id'];
                    break 2;
                }
            }
        }
        $staffIds = [];
        $studentIds = [];
        foreach ($seats as $s) {
            $h = $this->holderOf($s, $date);
            if ($h['staff_id'] !== null) {
                $staffIds[] = $h['staff_id'];
            }
            if ($h['student_id'] !== null) {
                $studentIds[] = $h['student_id'];
            }
        }
        $sg = $this->model->staffGenders($staffIds);
        $tg = $this->model->studentGenders($studentIds);
        foreach ($seats as $s) {
            $h = $this->holderOf($s, $date);
            $gender = $h['staff_id'] !== null ? ($sg[$h['staff_id']] ?? null) : ($h['student_id'] !== null ? ($tg[$h['student_id']] ?? null) : null);
            $isParty = ($h['staff_id'] !== null && in_array($h['staff_id'], $partyStaff, true)) || ($h['student_id'] !== null && in_array($h['student_id'], $partyStudents, true));
            $this->model->db->query('INSERT IGNORE INTO ' . UniversityCaseModel::PANEL . ' (case_id, stage, body_id, seat_id, role, is_woman, recused_on, recusal_reason, added_by, created_at)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [(int) $case['id'], $stage, $bodyId, (int) $s['id'],
                (int) $s['id'] === $presidingSeat && !$isParty ? 'presiding' : ($s['seat_kind'] === 'external' ? 'external_member' : 'member'),
                $gender === null ? null : (strtolower((string) $gender) === 'female' ? 1 : 0), $isParty ? $date : null, $isParty ? 'Party to the case' : null,
                (int) $actor['id'], ($this->now)()]);
        }
        $this->forgetAccess();
    }

    /** ICC composition (POSH section 4 / UGC 2015): at least half women and the external member on the panel. Warnings only. */
    private function compositionWarnings(array $case, string $stage): array
    {
        if (($case['template_key'] ?? null) !== 'icc' || $stage !== 'first') {
            return [];
        }
        $rows = array_values(array_filter($this->model->panel((int) $case['id'], $stage), static fn ($r) => $r['recused_on'] === null));
        $out = [];
        if ($rows === []) {
            return ['The panel is empty.'];
        }
        $women = count(array_filter($rows, static fn ($r) => (int) $r['is_woman'] === 1));
        if ($women * 2 < count($rows)) {
            $out[] = 'Fewer than half of the panel members are women (' . $women . ' of ' . count($rows) . ').';
        }
        if (!in_array('external_member', array_column($rows, 'role'), true)) {
            $out[] = 'The external member (NGO or person familiar with sexual harassment issues) is not on the panel.';
        }
        if (!in_array('presiding', array_column($rows, 'role'), true)) {
            $out[] = 'No presiding officer on the panel.';
        }

        return $out;
    }

    // ------------------------------------------------------------------ presenting

    private function partyName(array $p): string
    {
        switch ($p['party_kind']) {
            case 'student':
                return $this->model->studentNames([(int) $p['student_id']])[(int) $p['student_id']] ?? '';
            case 'staff':
                return $this->model->staffNames([(int) $p['staff_id']])[(int) $p['staff_id']] ?? '';
            case 'unit':
                return (string) ($p['unit_name'] ?? '');
            default:
                return (string) $p['ext_name'];
        }
    }

    private function presentParty(array $p, bool $contacts): array
    {
        $out = ['id' => (int) $p['id'], 'role' => $p['role'], 'party_kind' => $p['party_kind'], 'name' => $this->partyName($p),
            'student_id' => self::intOrNull($p['student_id']), 'staff_id' => self::intOrNull($p['staff_id']), 'org_unit_id' => self::intOrNull($p['org_unit_id']),
            'served_on' => $p['served_on'], 'reply_due' => $p['reply_due']];
        if ($contacts) {
            $out['contact'] = $p['ext_contact'];
            $out['address'] = $p['ext_address'];
        }

        return $out;
    }

    private function presentRegister(array $c): array
    {
        return ['id' => (int) $c['id'], 'case_no' => $c['case_no'], 'type' => ['id' => (int) $c['type_id'], 'code' => $c['type_code'], 'name' => $c['type_name'],
            'confidentiality' => $c['confidentiality']], 'body' => ['id' => (int) $c['body_id'], 'code' => $c['body_code'], 'name' => $c['body_name']],
            'status' => $c['status'], 'stage' => $c['stage'], 'received_on' => $c['received_on'], 'acknowledged_on' => $c['acknowledged_on'],
            'due_on' => $c['due_on'], 'due_what' => $c['due_what'], 'overdue' => $this->isOverdue($c), 'closed_on' => $c['closed_on']];
    }

    private function presentDecision(array $d, bool $withFindings = true): array
    {
        $out = ['id' => (int) $d['id'], 'stage' => $d['stage'], 'outcome' => $d['outcome'], 'outcome_words' => self::OUTCOME_WORDS[$d['outcome']] ?? $d['outcome'],
            'relief' => $d['relief'], 'dissent' => $d['dissent'], 'decided_on' => $d['decided_on'], 'letter_no' => $d['letter_no'], 'issued_on' => $d['issued_on']];
        if ($withFindings) {
            $out['findings'] = $this->unseal($d['findings'], $d['is_encrypted']);
        }

        return $out;
    }

    private function presentFile(array $f): array
    {
        return ['id' => (int) $f['id'], 'stage' => $f['stage'], 'kind' => $f['kind'], 'statement_id' => self::intOrNull($f['statement_id']), 'file_name' => $f['file_name'],
            'mime_type' => $f['mime_type'], 'size_bytes' => (int) $f['size_bytes'], 'party_visible' => (int) $f['party_visible'] === 1, 'encrypted' => (int) $f['is_encrypted'] === 1,
            'uploaded_by_type' => $f['uploaded_by_type'], 'created_at' => $f['created_at']];
    }

    private function presentStatement(array $s): array
    {
        return ['id' => (int) $s['id'], 'stage' => $s['stage'], 'party_id' => self::intOrNull($s['party_id']), 'kind' => $s['kind'], 'text' => $this->unseal($s['body'], $s['is_encrypted']),
            'via' => $s['via'], 'submitted_by_type' => $s['submitted_by_type'], 'created_at' => $s['created_at']];
    }

    private function presentInterim(array $i): array
    {
        return ['id' => (int) $i['id'], 'measure' => $i['measure'], 'requested_on' => $i['requested_on'], 'requested_by_party_id' => self::intOrNull($i['requested_by_party_id']),
            'status' => $i['status'], 'recommendation' => $i['recommendation'], 'recommended_on' => $i['recommended_on'], 'decided_on' => $i['decided_on'],
            'decision_note' => $i['decision_note']];
    }

    private function presentAction(array $a): array
    {
        return ['id' => (int) $a['id'], 'decision_id' => (int) $a['decision_id'], 'action_kind' => $a['action_kind'], 'details' => $a['details'], 'order_no' => $a['order_no'],
            'order_date' => $a['order_date']];
    }

    private function presentPanelRow(array $r): array
    {
        $holder = $this->holderOf(['id' => (int) $r['seat_id']] + $r, ($this->today)());

        return ['id' => (int) $r['id'], 'stage' => $r['stage'], 'body_id' => (int) $r['body_id'], 'seat_id' => (int) $r['seat_id'], 'role' => $r['role'],
            'seat_role' => $r['seat_role'], 'seat_kind' => $r['seat_kind'], 'name' => $holder['name'], 'staff_id' => $holder['staff_id'],
            'is_woman' => $r['is_woman'] === null ? null : (int) $r['is_woman'] === 1, 'recused_on' => $r['recused_on'], 'recusal_reason' => $r['recusal_reason']];
    }

    /** The case as this actor may see it (M18-Q7). */
    private function presentCase(array $actor, array $c, array $access): array
    {
        $out = $this->presentRegister($c) + ['access' => ['level' => $access['level'], 'as' => $access['as'], 'manage' => $access['manage'], 'competent' => $access['competent'],
            'presiding' => $access['presiding']]];
        $id = (int) $c['id'];
        $level = $access['level'];
        if ($level === 'register') {
            return $out;
        }
        $type = $this->caseType((int) $c['fk_branchID'], (int) $c['type_id']);
        $out['subject'] = $c['subject'];
        $out['outcome_mode'] = $c['outcome_mode'];
        $parties = $this->model->parties($id);
        $decisions = $this->model->decisions($id);
        if ($level === 'competent') {
            $out['parties'] = array_map(fn ($p) => $this->presentParty($p, false), $parties);
            $out['decisions'] = array_map(fn ($d) => $this->presentDecision($d), array_values(array_filter($decisions, static fn ($d) => $d['issued_on'] !== null)));
            $out['interim'] = array_map([$this, 'presentInterim'], $this->model->interims($id));
            $out['actions'] = array_map([$this, 'presentAction'], $this->model->actionsTaken($id));

            return $out;
        }
        if ($level === 'party') {
            $mine = $access['party_ids'];
            $out['my_role'] = $access['party_role'];
            $out['my_party_ids'] = $mine;
            $issued = array_values(array_filter($decisions, static fn ($d) => $d['issued_on'] !== null));
            $out['outcome'] = $issued === [] ? null : $c['outcome'];
            $out['appeal_until'] = $issued === [] ? null : $c['appeal_until'];
            $out['can_appeal'] = $type['appellate_body_id'] !== null && $c['appeal_until'] !== null && ($this->today)() <= $c['appeal_until']
                && in_array($c['status'], ['decided', 'reported', 'action_taken'], true) && $this->model->appeal($id) === null;
            $out['category'] = $c['category_name'];
            $out['incident_date'] = $c['incident_date'];
            if ($access['party_role'] === 'complainant') {
                $out['details'] = $this->unseal($c['details'], $c['is_encrypted']);
                $out['withdraw_requested_on'] = $c['withdraw_requested_on'];
                $out['conciliation_requested_on'] = $c['conciliation_requested_on'];
                $out['allows_conciliation'] = (int) $type['allows_conciliation'] === 1;
            }
            $out['parties'] = array_map(fn ($p) => $this->presentParty($p, false), array_values(array_filter($parties,
                static fn ($p) => $p['role'] === 'complainant' || $p['served_on'] !== null)));
            $out['statements'] = array_map([$this, 'presentStatement'], array_values(array_filter($this->model->statements($id),
                static fn ($s) => $s['party_id'] !== null && in_array((int) $s['party_id'], $mine, true))));
            $me = [(int) $actor['id'], self::actorType($actor)];
            $out['files'] = array_map([$this, 'presentFile'], array_values(array_filter($this->model->files($id),
                static fn ($f) => (int) $f['party_visible'] === 1 || [(int) $f['uploaded_by'], $f['uploaded_by_type']] === $me)));
            $out['decisions'] = array_map(fn ($d) => $this->presentDecision($d), $issued);
            $out['interim'] = array_map([$this, 'presentInterim'], array_values(array_filter($this->model->interims($id),
                static fn ($i) => $i['requested_by_party_id'] !== null && in_array((int) $i['requested_by_party_id'], $mine, true))));
            $appeal = $this->model->appeal($id);
            $out['appeal'] = $appeal === null ? null : ['filed_on' => $appeal['filed_on'], 'status' => $appeal['status'], 'due_on' => $appeal['due_on'],
                'mine' => in_array((int) $appeal['party_id'], $mine, true)];

            return $out;
        }
        $appeal = $this->model->appeal($id);
        $out += ['category_id' => self::intOrNull($c['category_id']), 'category' => $c['category_name'], 'details' => $this->unseal($c['details'], $c['is_encrypted']),
            'incident_date' => $c['incident_date'], 'channel' => $c['channel'], 'external_ref' => $c['external_ref'], 'on_behalf' => (int) $c['on_behalf'] === 1,
            'late_reason' => $c['late_reason'], 'outcome' => $c['outcome'], 'appeal_until' => $c['appeal_until'], 'withdraw_requested_on' => $c['withdraw_requested_on'],
            'conciliation_requested_on' => $c['conciliation_requested_on'], 'close_note' => $c['close_note'], 'related_case_id' => self::intOrNull($c['related_case_id']),
            'parties' => array_map(fn ($p) => $this->presentParty($p, true), $parties),
            'panel' => array_map([$this, 'presentPanelRow'], $this->model->panel($id)),
            'composition_warnings' => $this->compositionWarnings($c, 'first'),
            'hearings' => array_map(fn ($h) => ['id' => (int) $h['id'], 'stage' => $h['stage'], 'hearing_date' => $h['hearing_date'], 'mode' => $h['mode'], 'venue' => $h['venue'],
                'attendees' => $h['attendees'], 'proceedings' => $this->unseal($h['proceedings'], $h['is_encrypted']), 'adjourned' => (int) $h['adjourned'] === 1,
                'next_date' => $h['next_date']], $this->model->hearings($id)),
            'statements' => array_map([$this, 'presentStatement'], $this->model->statements($id)),
            'files' => array_map([$this, 'presentFile'], $this->model->files($id)),
            'interim' => array_map([$this, 'presentInterim'], $this->model->interims($id)),
            'decisions' => array_map(fn ($d) => $this->presentDecision($d), $decisions),
            'actions' => array_map([$this, 'presentAction'], $this->model->actionsTaken($id)),
            'appeal' => $appeal === null ? null : ['id' => (int) $appeal['id'], 'party_id' => (int) $appeal['party_id'], 'grounds' => $this->unseal($appeal['grounds'], $appeal['is_encrypted']),
                'filed_on' => $appeal['filed_on'], 'appellate_body_id' => (int) $appeal['appellate_body_id'], 'due_on' => $appeal['due_on'], 'status' => $appeal['status']],
            'events' => array_map(static fn ($e) => ['event' => $e['event'], 'from' => $e['from_status'], 'to' => $e['to_status'], 'old_due' => $e['old_due'], 'new_due' => $e['new_due'],
                'note' => $e['note'], 'actor_type' => $e['actor_type'], 'at' => $e['created_at']], $this->model->events($id))];

        return $out;
    }

    /** Audit log with the student actor type (overrides the faculty helper). */
    private function log(array $actor, string $action, int $id, array $old, array $new, string $remarks): void
    {
        if ($this->audit === null) {
            return;
        }
        try {
            ($this->audit)(['user_id' => $actor['id'], 'user_type' => self::actorType($actor), 'module' => $this->auditModule, 'action_type' => $action,
                'record_id' => $id, 'old_data' => $old, 'new_data' => $new, 'remarks' => $remarks]);
        } catch (Throwable $e) {
            log_message('error', 'University case audit: ' . $e->getMessage());
        }
    }
}
