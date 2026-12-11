<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFacultySupport.php';
require_once __DIR__ . '/UniversityResearchControl.php';
require_once __DIR__ . '/UniversityPostingAdapter.php';

/**
 * Shared pieces of the M13 research services (design
 * docs/university/E6_M13_Research_Projects_Design.html). Used together with
 * UniversityFacultySupport (input and money helpers). Expects $this->model
 * (UniversityResearchModel), $this->scopes, $this->audit, $this->today,
 * $this->now; posting services also $this->finance (UniversityFinanceModel)
 * and $this->poster; file and PDF services $this->fileRoot and $this->pdf.
 *
 * Who (M13-Q1): the research cell (administrator, M3 positions dean_research
 * and research_officer) runs M13; the finance office (administrator or
 * finance_officer) records money; a PI or co-PI works on their own
 * projects; staff whose M3 scope covers a unit see that unit's records.
 */
trait UniversityResearchSupport
{
    private static array $RSH_DEFAULTS = ['is_live' => '0', 'overhead_basis' => 'receipt', 'available_basis' => 'released', 'consultancy_institution_pct' => '30.00',
        'royalty_inventor_pct' => '50.00', 'reappropriation_free_pct' => '10.00', 'late_equipment_months' => '3', 'uc_due_months' => '3', 'ending_alert_days' => '90', 'university_gstin' => null,
        'proposal_prefix' => 'RP', 'engagement_prefix' => 'PSE', 'consultancy_prefix' => 'CONS', 'invoice_prefix' => 'CINV', 'uc_prefix' => 'UC', 'live_by' => null, 'live_at' => null];

    private function assertRshReady(array $actor): void
    {
        if (!$this->model->isRshAvailable()) {
            throw new UniversityException(503, 'University research projects are not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('Research projects are only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
    }

    private function rshSettings(int $branchId): array
    {
        return array_intersect_key(($this->model->rshSettings($branchId) ?? []) + self::$RSH_DEFAULTS, self::$RSH_DEFAULTS);
    }

    private function isRshLive(int $branchId): bool
    {
        return (int) $this->rshSettings($branchId)['is_live'] === 1;
    }

    private function assertRshLive(int $branchId): void
    {
        if (!$this->isRshLive($branchId)) {
            throw UniversityException::conflict('Research projects are not switched on yet. The research cell switches M13 on after the setup check (rsh-setup-check).', 'RESEARCH_NOT_LIVE');
        }
    }

    // ------------------------------------------------------------------ access

    private function isCell(array $actor): bool
    {
        if (!empty($actor['is_admin'])) {
            return true;
        }
        $today = ($this->today)();

        return $this->model->holdsPosition($actor['branch_id'], (int) $actor['id'], 'dean_research', $today)
            || $this->model->holdsPosition($actor['branch_id'], (int) $actor['id'], 'research_officer', $today);
    }

    private function assertCell(array $actor): void
    {
        if (!$this->isCell($actor)) {
            throw new UniversityException(403, 'Only the research cell (administrator, Dean of Research or Research Officer) can do this.', 'FORBIDDEN');
        }
    }

    private function isFinance(array $actor): bool
    {
        return !empty($actor['is_admin']) || $this->model->holdsPosition($actor['branch_id'], (int) $actor['id'], 'finance_officer', ($this->today)());
    }

    private function assertFinance(array $actor): void
    {
        if (!$this->isFinance($actor)) {
            throw new UniversityException(403, 'Only the finance office (administrator or Finance Officer) can record money.', 'FORBIDDEN');
        }
    }

    /** Unit ids in the actor's M3 scope (empty for administrators, who see everything anyway). */
    private function rshUnits(array $actor): array
    {
        return $this->scopes === null || !empty($actor['is_admin']) ? [] : $this->scopes->unitIdsFor($actor['branch_id'], (int) $actor['id']);
    }

    /** List filter for non-office users: their units or rows they are a person on. */
    private function listScope(array $actor): array
    {
        if ($this->isCell($actor) || $this->isFinance($actor)) {
            return [];
        }

        return ['unit_ids' => $this->rshUnits($actor), 'staff_id' => (int) $actor['id']];
    }

    private function isPerson(array $actor, int $projectId): bool
    {
        return empty($actor['is_admin']) && in_array($projectId, $this->model->projectIdsOfPerson((int) $actor['id'], ($this->today)()), true);
    }

    private function canSeeProject(array $actor, array $p): bool
    {
        return $this->isCell($actor) || $this->isFinance($actor) || $this->isPerson($actor, (int) $p['id'])
            || in_array((int) $p['org_unit_id'], $this->rshUnits($actor), true);
    }

    private function requireProject(array $actor, $id, bool $lock = false): array
    {
        $pid = self::id($id);
        $p = $pid === null ? null : $this->model->project($actor['branch_id'], $pid, $lock);
        if ($p === null || !$this->canSeeProject($actor, $p)) {
            throw UniversityException::notFound('Project not found.');
        }

        return $p;
    }

    /** The research cell or a current PI / co-PI of the project. */
    private function assertCanManage(array $actor, array $p): void
    {
        if (!$this->isCell($actor) && !$this->isPerson($actor, (int) $p['id'])) {
            throw new UniversityException(403, 'Only the research cell or the project\'s PI / co-PI can do this.', 'FORBIDDEN');
        }
    }

    private function assertProjectActive(array $p): void
    {
        if ($p['status'] !== 'active') {
            throw UniversityException::conflict('Project ' . $p['code'] . ' is ' . $p['status'] . '.', 'PROJECT_CLOSED');
        }
    }

    /** Unit used to route an approval: the given unit, else the university root. */
    private function routeUnit(int $branchId, ?int $unitId): int
    {
        $unit = $unitId ?? $this->model->rootUnitId($branchId);
        if ($unit === null) {
            throw UniversityException::conflict('Create the university org unit tree first (approvals need a unit).', 'NO_ORG_UNIT');
        }

        return $unit;
    }

    private function needWorkflow(): void
    {
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
    }

    /** Sends a document into M4, or resubmits a returned one. Returns the instance id. */
    private function sendForApproval(array $actor, string $type, int $id, ?int $instanceId, int $unitId, string $ref, ?string $amount = null): int
    {
        $this->needWorkflow();
        if ($instanceId !== null && ($this->workflow->instanceDetail($actor, $instanceId)['status'] ?? null) === 'returned') {
            $this->workflow->resubmit($actor, $instanceId, $amount === null ? [] : ['amount' => $amount]);

            return $instanceId;
        }
        $i = $this->workflow->submit($actor, ['document_type' => $type, 'document_id' => $id, 'org_unit_id' => $unitId, 'document_ref' => mb_substr($ref, 0, 60)]
            + ($amount === null ? [] : ['amount' => $amount]), true);

        return (int) $i['id'];
    }

    // ------------------------------------------------------------------ numbers and money

    private function takeNo(int $branchId, string $kind): string
    {
        $s = $this->rshSettings($branchId);
        $seq = $this->model->takeNumber($branchId, 'next_' . $kind . '_no');

        return $s[$kind . '_prefix'] . '/' . substr(($this->today)(), 0, 4) . '/' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    private function amountIn($value, string $field, array &$errors, bool $required, string $label, bool $allowZero = false): ?int
    {
        if ($value === null || $value === '') {
            if ($required) {
                $errors[$field] = $label . ' is required.';
            }

            return null;
        }
        $p = self::paise($value);
        if ($p === null || (!$allowZero && $p <= 0) || $p > 99999999999999) {
            $errors[$field] = $label . ': ' . ($allowZero ? '0 or more' : 'more than 0') . ', with up to 2 decimals.';

            return null;
        }

        return $p;
    }

    private function pctIn($value, string $field, array &$errors, ?string $default, string $label): ?string
    {
        if (($value === null || $value === '') && $default !== null) {
            return $default;
        }

        return $this->decimal($value, 2, '100', $field, $errors, true, $label);
    }

    private function control(): UniversityResearchControl
    {
        return new UniversityResearchControl($this->model, $this->today);
    }

    private function adapter(): UniversityPostingAdapter
    {
        if ($this->finance === null || $this->poster === null) {
            throw new RuntimeException('Posting adapter not configured.');
        }

        return new UniversityPostingAdapter($this->finance, $this->poster, $this->audit, $this->today, $this->now);
    }

    /** Date the project tag of M13's own lines is checked on: the posting date kept within the project's dates (refunds and the final journal come after the end). */
    private static function tagDate(array $p, string $date): string
    {
        if ($p['end_date'] !== null && $date > $p['end_date']) {
            return (string) $p['end_date'];
        }

        return $p['start_date'] !== null && $date < $p['start_date'] ? (string) $p['start_date'] : $date;
    }

    private static function money(int $paise): string
    {
        return self::rupees($paise);
    }

    // ------------------------------------------------------------------ files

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

    /** Stores an upload under secure/unirsh/{branch}/{folder}/ and records it. {doc_kind?, title?} */
    private function storeDocument(array $actor, string $ownerColumn, int $ownerId, array $input, ?array $file): int
    {
        if ($this->fileRoot === null) {
            throw new RuntimeException('Research file storage is not configured.');
        }
        $errors = [];
        $kind = $this->text($input['doc_kind'] ?? 'other', 40, 'doc_kind', $errors, true, 'Kind');
        if ($kind !== null && !preg_match('/^[a-z][a-z0-9_]{1,39}$/', $kind)) {
            $errors['doc_kind'] = 'Kind: lower-case letters, digits and _ (e.g. sanction_letter).';
        }
        $title = $this->text($input['title'] ?? null, 200, 'title', $errors, false, 'Title');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $upload = $this->readUpload($file);
        $relative = $actor['branch_id'] . '/' . str_replace('_id', '', $ownerColumn) . '/' . bin2hex(random_bytes(16)) . '.bin';
        $full = rtrim($this->fileRoot, '/\\') . '/' . $relative;
        if (!is_dir(dirname($full)) && !mkdir(dirname($full), 0750, true) && !is_dir(dirname($full))) {
            throw new RuntimeException('Cannot create the research file folder.');
        }
        if (file_put_contents($full, $upload['content'], LOCK_EX) !== strlen($upload['content'])) {
            throw new RuntimeException('Cannot write the research file.');
        }

        return $this->model->insert(UniversityResearchModel::DOCS, ['fk_branchID' => $actor['branch_id'], $ownerColumn => $ownerId, 'doc_kind' => $kind, 'title' => $title,
            'file_name' => $upload['name'], 'file_path' => $relative, 'mime' => $upload['mime'], 'size_bytes' => strlen($upload['content']), 'sha256' => hash('sha256', $upload['content']),
            'uploaded_by' => (int) $actor['id'], 'uploaded_at' => ($this->now)()]);
    }

    private function readDocument(array $d): array
    {
        $full = rtrim((string) $this->fileRoot, '/\\') . '/' . $d['file_path'];
        if (str_contains((string) $d['file_path'], '..') || !is_file($full)) {
            throw UniversityException::notFound('The file is missing from storage.');
        }
        $content = (string) file_get_contents($full);
        if (!hash_equals((string) $d['sha256'], hash('sha256', $content))) {
            throw UniversityException::conflict('The stored file does not match its checksum.', 'FILE_CHANGED');
        }

        return ['content' => $content, 'name' => $d['file_name'], 'mime' => $d['mime']];
    }

    private static function presentDocument(array $d): array
    {
        return ['id' => (int) $d['id'], 'doc_kind' => $d['doc_kind'], 'title' => $d['title'], 'file_name' => $d['file_name'], 'mime' => $d['mime'], 'size_bytes' => (int) $d['size_bytes'],
            'uploaded_by' => (int) $d['uploaded_by'], 'uploaded_at' => $d['uploaded_at']];
    }

    private function pdfOf(string $name, string $body): array
    {
        if ($this->pdf === null) {
            throw new RuntimeException('PDF renderer not configured.');
        }
        $html = '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px}table{border-collapse:collapse;width:100%}td,th{border:1px solid #999;padding:3px;text-align:left}th{background:#eee}.r{text-align:right}</style></head><body>'
            . $body . '<p style="color:#666">Generated ' . self::h(($this->now)()) . '.</p></body></html>';

        return ['filename' => preg_replace('/[^A-Za-z0-9_-]+/', '-', $name) . '.pdf', 'pdf' => $this->pdf->render($html)];
    }

    private static function h($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    // ------------------------------------------------------------------ U11a outputs kept by M13

    /**
     * Makes or refreshes the verified U11a output M13 keeps for a project, consultancy or IPR (M13-Q9, Q10), so appraisal and CAS count it.
     * @param list<array{staff_id:?int, external_name:?string, author_role:string}> $authors in order; at least one staff member, else nothing is kept
     */
    private function keepOutput(array $actor, string $column, int $id, string $kind, string $title, ?string $venue, string $date, ?string $amount, array $authors): ?int
    {
        $authors = array_values($authors);
        $outputId = $this->model->generatedOutput($column, $id);
        if (array_filter($authors, static fn ($a) => $a['staff_id'] !== null) === []) {
            return $outputId;
        }
        $row = ['output_kind' => $kind, 'title' => mb_substr($title, 0, 500), 'venue' => $venue === null ? null : mb_substr($venue, 0, 300), 'published_on' => $date, 'amount' => $amount,
            'status' => 'verified', 'verified_by' => (int) $actor['id'], 'verified_at' => ($this->now)(), 'verify_remarks' => 'Kept by M13'];
        if ($outputId === null) {
            $outputId = $this->model->insert(UniversityResearchModel::OUTPUTS, $row + ['fk_branchID' => $actor['branch_id'], 'created_by' => (int) $actor['id']]);
            $this->model->insert(UniversityResearchModel::OUTPUT_LINKS, ['output_id' => $outputId, $column => $id, 'is_generated' => 1, 'created_by' => (int) $actor['id']]);
        } else {
            $this->model->update(UniversityResearchModel::OUTPUTS, ['id' => $outputId], $row);
        }
        $list = [];
        foreach ($authors as $n => $a) {
            $list[] = ['staff_id' => $a['staff_id'], 'external_name' => $a['staff_id'] === null ? mb_substr((string) $a['external_name'], 0, 200) : null, 'author_order' => $n + 1,
                'author_role' => $a['author_role']];
        }
        $this->model->replaceAuthors($outputId, $list);

        return $outputId;
    }
}
