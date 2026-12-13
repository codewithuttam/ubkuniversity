<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityGovSupport.php';
require_once __DIR__ . '/UniversityCaseVault.php';

/**
 * Shared pieces of the U13a legal case services (design
 * docs/university/E7_U13_Legal_Cases_RTI_Design.html). Built on
 * UniversityGovSupport (number patterns, files, PDF) and
 * UniversityFacultySupport (input helpers, audit log). Expects $this->model
 * (UniversityLegalModel), $this->audit, $this->today, $this->now; file and PDF
 * services also $this->vault (UniversityCaseVault or null), $this->fileRoot
 * and $this->pdf.
 *
 * Who (U13-Q2), decided in legalAccess() only:
 * - A staff member who is a party to the case or linked to it never sees it,
 *   whatever position they hold (the university's litigation file is not
 *   shown to the other side).
 * - Legal office = administrator, registrar or legal_officer today: every
 *   case, sensitive ones included, and every write.
 * - Competent authority = the holder today of the settings' competent
 *   position (registrar), or of the alternate position (VC) when a holder of
 *   the competent position is a party to or linked with the case. Reads the
 *   case and records the appeal / accept decision and settlements. The
 *   administrator counts as the competent authority too.
 * - Nodal officer of a case that is not sensitive: reads it, schedules and
 *   records hearings, records orders and uploads files.
 * - The person responsible for a task sees that task in "my legal work" and
 *   marks it done.
 */
trait UniversityLegalSupport
{
    use UniversityGovSupport;

    public const LEVELS = ['supreme', 'high', 'district', 'tribunal', 'commission', 'other'];
    public const ROLES_IN_CASE = ['petitioner', 'respondent', 'appellant', 'third_party'];
    public const SUBJECTS = ['service', 'admission', 'examination', 'fees', 'discipline', 'contract', 'property', 'recovery', 'consumer', 'criminal', 'other'];
    public const CASE_STATUSES_L = ['pending', 'disposed', 'withdrawn', 'transferred'];
    public const RESULTS = ['in_favour', 'against', 'partly', 'dismissed', 'withdrawn', 'settled'];
    public const RELATIONS = ['appeal', 'transfer', 'revision', 'review', 'other'];
    public const SIDES = ['petitioner', 'respondent', 'other'];
    public const PARTY_KINDS = ['person', 'organisation', 'government'];
    public const LINK_KINDS = ['student', 'staff', 'grievance_case'];
    public const STAGES = ['admission', 'notice', 'pleadings', 'evidence', 'arguments', 'reserved', 'judgment', 'other'];
    public const OUTCOMES_H = ['held', 'adjourned', 'not_taken_up'];
    public const ORDER_KINDS = ['interim', 'final', 'other'];
    public const TASK_KINDS = ['counter_affidavit', 'written_statement', 'reply', 'rejoinder', 'documents', 'compliance', 'other'];
    public const ENGAGEMENT_ROLES = ['lead', 'associate', 'senior_counsel'];
    public const FEE_KINDS = ['retainer', 'appearance', 'drafting', 'clerkage', 'other'];
    public const FILE_KINDS = ['pleading', 'notice', 'order', 'judgment', 'evidence', 'correspondence', 'other'];
    private const RESULT_WORDS = ['in_favour' => 'In favour of the university', 'against' => 'Against the university', 'partly' => 'Partly in favour', 'dismissed' => 'Dismissed',
        'withdrawn' => 'Withdrawn', 'settled' => 'Settled'];

    private array $legalOfficeCache = [];
    private array $staffOnCaseCache = [];
    private ?array $legalSettingsCache = null;

    private function assertLegalReady(array $actor): void
    {
        if (!$this->model->isLegalAvailable()) {
            throw new UniversityException(503, 'Legal case management is not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('Legal case management is only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
        if (($actor['role'] ?? '') === 'student') {
            throw new UniversityException(403, 'Legal case management is for staff logins only.', 'FORBIDDEN');
        }
    }

    // ------------------------------------------------------------------ who

    private static function legalActorType(array $actor): string
    {
        return !empty($actor['is_admin']) ? 'admin' : 'staff';
    }

    /** Legal office (U13-Q2): administrator, registrar or legal_officer today. */
    private function isLegalOffice(array $actor): bool
    {
        if (!empty($actor['is_admin'])) {
            return true;
        }
        $id = (int) $actor['id'];
        if (!isset($this->legalOfficeCache[$id])) {
            $today = ($this->today)();
            $this->legalOfficeCache[$id] = $this->model->holdsPosition($actor['branch_id'], $id, 'registrar', $today)
                || $this->model->holdsPosition($actor['branch_id'], $id, 'legal_officer', $today);
        }

        return $this->legalOfficeCache[$id];
    }

    private function assertLegalOffice(array $actor): void
    {
        if (!$this->isLegalOffice($actor)) {
            throw new UniversityException(403, 'Only the legal office (administrator, Registrar or Legal Officer) can do this.', 'FORBIDDEN');
        }
    }

    private function settingsOf(int $branchId): array
    {
        return $this->legalSettingsCache ??= ($this->model->legalSettings($branchId)
            ?? ['fk_branchID' => $branchId, 'number_pattern' => 'LEG/{YYYY}/{SEQ4}', 'seq_year' => null, 'seq_no' => 0, 'cause_list_days' => 7,
                'competent_position_code' => 'registrar', 'alternate_position_code' => 'vc']);
    }

    private function staffOnCase(int $caseId): array
    {
        return $this->staffOnCaseCache[$caseId] ??= $this->model->staffOnCase($caseId);
    }

    /** The position that decides for this case: the competent one, or the alternate when one of its holders is on the case. */
    private function competentCode(array $case): string
    {
        $s = $this->settingsOf((int) $case['fk_branchID']);
        $holders = $this->model->staffWithPosition((int) $case['fk_branchID'], (string) $s['competent_position_code'], ($this->today)());

        return array_intersect($holders, $this->staffOnCase((int) $case['id'])) === [] ? (string) $s['competent_position_code'] : (string) $s['alternate_position_code'];
    }

    /**
     * @return array{level: string, office: bool, competent: bool, nodal: bool, write: bool}
     *         level none | full; write = may schedule / record hearings, orders and files
     */
    private function legalAccess(array $actor, array $case): array
    {
        $none = ['level' => 'none', 'office' => false, 'competent' => false, 'nodal' => false, 'write' => false];
        $admin = !empty($actor['is_admin']);
        $staffId = $admin ? 0 : (int) $actor['id'];
        if ($staffId > 0 && in_array($staffId, $this->staffOnCase((int) $case['id']), true)) {
            return $none;
        }
        $office = $this->isLegalOffice($actor);
        $competent = $admin || ($staffId > 0 && $this->model->holdsPosition($actor['branch_id'], $staffId, $this->competentCode($case), ($this->today)()));
        $nodal = $staffId > 0 && (int) $case['is_sensitive'] === 0 && $case['nodal_staff_id'] !== null && (int) $case['nodal_staff_id'] === $staffId;
        if (!$office && !$competent && !$nodal) {
            return $none;
        }

        return ['level' => 'full', 'office' => $office, 'competent' => $competent, 'nodal' => $nodal, 'write' => $office || $nodal];
    }

    /** The case if the actor may see it; 404 otherwise. @return array{0: array, 1: array} */
    private function requireLegalCase(array $actor, $id, bool $lock = false): array
    {
        $cid = self::id($id);
        $case = $cid === null ? null : $this->model->legalCase($actor['branch_id'], $cid, $lock);
        if ($case === null) {
            throw UniversityException::notFound('Legal case not found.');
        }
        $access = $this->legalAccess($actor, $case);
        if ($access['level'] === 'none') {
            throw UniversityException::notFound('Legal case not found.');
        }

        return [$case, $access];
    }

    /** The case for a legal office write (404 when not visible, 403 when visible but not the office). */
    private function requireOfficeCase(array $actor, $id, bool $lock = true): array
    {
        [$case, $access] = $this->requireLegalCase($actor, $id, $lock);
        if (!$access['office']) {
            throw new UniversityException(403, 'Only the legal office (administrator, Registrar or Legal Officer) can do this.', 'FORBIDDEN');
        }

        return [$case, $access];
    }

    /** The case for a diary write: the legal office or the nodal officer. */
    private function requireWriterCase(array $actor, $id, bool $lock = true): array
    {
        [$case, $access] = $this->requireLegalCase($actor, $id, $lock);
        if (!$access['write']) {
            throw new UniversityException(403, 'Only the legal office or the nodal officer of this case can do this.', 'FORBIDDEN');
        }

        return [$case, $access];
    }

    private static function assertPending(array $case, string $what): void
    {
        if ($case['status'] !== 'pending') {
            throw UniversityException::conflict('Cannot ' . $what . ': case ' . $case['case_no'] . ' is ' . $case['status'] . '.', 'CASE_CLOSED');
        }
    }

    /** Disposed cases still take tasks (compliance of the judgment); withdrawn and transferred cases do not. */
    private static function assertNotClosed(array $case, string $what): void
    {
        if (in_array($case['status'], ['withdrawn', 'transferred'], true)) {
            throw UniversityException::conflict('Cannot ' . $what . ': case ' . $case['case_no'] . ' is ' . $case['status'] . '.', 'CASE_CLOSED');
        }
    }

    // ------------------------------------------------------------------ history, numbers, money

    private function legalEvent(array $actor, int $caseId, string $event, ?string $note = null): void
    {
        $this->model->insert(UniversityLegalModel::L_EVENTS, ['case_id' => $caseId, 'event' => $event, 'note' => $note === null ? null : mb_substr($note, 0, 1000),
            'actor_id' => $actor === [] ? null : (int) $actor['id'], 'actor_type' => $actor === [] ? 'system' : self::legalActorType($actor), 'created_at' => ($this->now)()]);
    }

    /** Pattern check for the internal number: {YYYY}, {YY} and one {SEQ3}-{SEQ6}; at most 40 characters once filled in. */
    private static function legalPatternError(string $pattern): ?string
    {
        if ($pattern === '' || mb_strlen($pattern) > 60) {
            return 'A pattern of up to 60 characters is required.';
        }
        $rest = (string) preg_replace('/\{(YYYY|YY|SEQ[3-6])\}/', '', $pattern);
        if (str_contains($rest, '{') || str_contains($rest, '}')) {
            return 'Use only the tokens {YYYY}, {YY} and {SEQ3} to {SEQ6}.';
        }
        if (preg_match_all('/\{SEQ[3-6]\}/', $pattern) !== 1) {
            return 'The pattern needs exactly one {SEQ3} to {SEQ6}.';
        }
        if (!preg_match('/^[A-Za-z0-9\/\-_.{}]+$/', $pattern)) {
            return 'Use letters, digits, "/", "-", "_" and "." around the tokens.';
        }
        if (strlen(self::formatNumber($pattern, '', null, null, '2099', 999999)) > 40) {
            return 'The number would be longer than 40 characters.';
        }

        return null;
    }

    /** Takes the next internal number (settings row locked by the caller). */
    private function takeLegalNo(int $branchId, array $settings): string
    {
        $year = substr(($this->today)(), 0, 4);
        for ($i = 0; $i < 50; $i++) {
            $no = self::formatNumber((string) $settings['number_pattern'], '', null, null, $year, $this->model->takeLegalSeq($branchId, (int) $year));
            if (!$this->model->legalCaseNoTaken($branchId, $no)) {
                return $no;
            }
        }
        throw UniversityException::conflict('Could not find a free case number. Check the number pattern in the legal settings.', 'NUMBER_EXHAUSTED');
    }

    /** Money input: up to 13 digits and 2 decimals, as a canonical string, or null. */
    private function money($value, string $field, array &$errors, bool $required, string $label, bool $positive = false): ?string
    {
        $v = $this->decimal($value, 2, '9999999999999.99', $field, $errors, $required, $label);
        if ($v !== null && $positive && self::paise($v) === 0) {
            $errors[$field] = $label . ' must be more than 0.';

            return null;
        }

        return $v;
    }

    private function activeStaff(int $branchId, $value, string $field, array &$errors, bool $required, string $label): ?int
    {
        if ($value === null || $value === '') {
            if ($required) {
                $errors[$field] = 'Choose the ' . $label . '.';
            }

            return null;
        }
        $id = self::id($value);
        $row = $id === null ? null : $this->model->staffRow($branchId, $id);
        if ($row === null || strcasecmp((string) $row['status'], 'Active') !== 0) {
            $errors[$field] = 'Choose an active staff member as the ' . $label . '.';

            return null;
        }

        return $id;
    }

    // ------------------------------------------------------------------ files

    /** Stores a case file: in the M18 vault (encrypted) for a sensitive case, plain under secure/unilegal/ otherwise. @return array{0: string, 1: int} */
    private function storeLegalFile(array $case, string $content, string $ext): array
    {
        if ((int) $case['is_sensitive'] === 1) {
            if ($this->vault === null || !$this->vault->configured()) {
                throw UniversityException::conflict('Files of sensitive cases are encrypted with the case key (' . UniversityCaseVault::ENV_KEY . '), which is not configured on the server. Please contact support.', 'NOT_CONFIGURED');
            }

            return [$this->vault->put((int) $case['fk_branchID'] . '/legal/' . (int) $case['id'], $content), 1];
        }

        return [$this->storeFile((int) $case['fk_branchID'], 'case/' . (int) $case['id'], $content, $ext), 0];
    }

    private function readLegalFile(array $file): string
    {
        if ((int) $file['is_encrypted'] === 1) {
            if ($this->vault === null) {
                throw UniversityException::conflict('The case key (' . UniversityCaseVault::ENV_KEY . ') is not configured on the server. Please contact support.', 'NOT_CONFIGURED');
            }

            return $this->vault->get((string) $file['file_path'], (string) $file['sha256']);
        }

        return $this->readStored((string) $file['file_path'], (string) $file['sha256']);
    }

    // ------------------------------------------------------------------ presenting

    private static function courtLabel(array $c): string
    {
        $name = (string) ($c['court_name'] ?? $c['name']);
        $bench = (string) ($c['court_bench'] ?? $c['bench'] ?? '');

        return $bench === '' ? $name : $name . ', ' . $bench . ' Bench';
    }

    private static function courtNumber(array $c): ?string
    {
        if ($c['court_case_no'] === null) {
            return null;
        }

        return $c['case_type'] . ' No. ' . $c['court_case_no'] . ($c['case_year'] !== null ? ' of ' . $c['case_year'] : '');
    }

    private function presentCaseLine(array $c): array
    {
        return ['id' => (int) $c['id'], 'case_no' => $c['case_no'], 'court_id' => (int) $c['court_id'], 'court' => self::courtLabel($c), 'court_level' => $c['court_level'],
            'case_type' => $c['case_type'], 'court_case_no' => $c['court_case_no'], 'case_year' => self::intOrNull($c['case_year']), 'court_number' => self::courtNumber($c),
            'title' => $c['title'], 'university_role' => $c['university_role'], 'subject' => $c['subject'], 'org_unit_id' => (int) $c['org_unit_id'],
            'unit_name' => $c['unit_name'], 'nodal_staff_id' => self::intOrNull($c['nodal_staff_id']),
            'nodal_name' => $c['nodal_staff_id'] === null ? null : trim($c['nodal_first'] . ' ' . $c['nodal_last']), 'is_sensitive' => (int) $c['is_sensitive'] === 1,
            'claim_amount' => $c['claim_amount'], 'costs_claimed' => $c['costs_claimed'], 'claim_direction' => $c['claim_direction'], 'status' => $c['status'],
            'result' => $c['result'], 'result_words' => $c['result'] === null ? null : self::RESULT_WORDS[$c['result']], 'disposed_on' => $c['disposed_on'],
            'parent_case_id' => self::intOrNull($c['parent_case_id']), 'parent_case_no' => $c['parent_case_no'], 'parent_relation' => $c['parent_relation'],
            'filed_on' => $c['filed_on'], 'notice_on' => $c['notice_on']];
    }

    private function log(array $actor, string $action, int $id, array $old, array $new, string $remarks): void
    {
        if ($this->audit === null) {
            return;
        }
        try {
            ($this->audit)(['user_id' => $actor['id'], 'user_type' => self::legalActorType($actor), 'module' => 'UniversityLegal', 'action_type' => $action,
                'record_id' => $id, 'old_data' => $old, 'new_data' => $new, 'remarks' => $remarks]);
        } catch (Throwable $e) {
            log_message('error', 'University legal audit: ' . $e->getMessage());
        }
    }
}
