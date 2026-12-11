<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityResearchSupport.php';

/**
 * Shared pieces of the U8 PhD services (design
 * docs/university/E6_U8_PhD_Scholars_Design.html). Used together with
 * UniversityFacultySupport (input and money helpers) and
 * UniversityResearchSupport (approval, PDF, posting helpers). Expects
 * $this->model (UniversityPhdModel), $this->scopes, $this->audit,
 * $this->today, $this->now; file services also $this->phdRoot.
 *
 * Who (U8-Q1): the PhD cell (administrator, M3 positions phd_cell and
 * dean_research) runs U8; a department's PhD coordinator / DRC convener acts
 * for that department; a supervisor or co-supervisor works on their own
 * scholars, and RAC members read them; staff whose M3 scope covers the
 * department read its scholars; a scholar (student login, role student)
 * reads and fills their own record. Examiner names and reports are for the
 * PhD cell only.
 */
trait UniversityPhdSupport
{
    private static array $PHD_DEFAULTS = ['is_live' => '0', 'quota_professor' => '8', 'quota_associate' => '6', 'quota_assistant' => '4', 'min_years' => '3', 'max_years' => '6',
        'extension_years' => '2', 'extra_years' => '2', 'leave_days_max' => '240', 'coursework_semesters' => '2', 'coursework_min_pct' => '55.00', 'coursework_min_cgpa' => '5.50',
        'progress_months' => '6', 'rac_min_others' => '2', 'plagiarism_max_pct' => '10.00', 'plagiarism_valid_months' => '6', 'panel_min_suggested' => '6', 'examiners_min' => '2',
        'foreign_examiner_required' => '0', 'report_days' => '60', 'co_supervisor_age' => '70', 'shodhganga_days' => '30', 'thesis_fee' => '0.00', 'thesis_feetype_id' => null,
        'honorarium_thesis' => '0.00', 'honorarium_viva' => '0.00', 'tds_threshold' => '30000.00', 'tds_pct' => '10.00', 'continuation_interval' => 'monthly',
        'scholar_prefix' => 'PHD', 'notification_prefix' => 'PHDN', 'certificate_prefix' => 'PHDC', 'continuation_prefix' => 'FCC', 'claim_prefix' => 'PCC', 'pay_prefix' => 'PEP',
        'live_by' => null, 'live_at' => null];

    private function assertPhdReady(array $actor): void
    {
        if (!$this->model->isPhdAvailable()) {
            throw new UniversityException(503, 'PhD scholar management is not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('PhD scholar management is only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
    }

    private function phdSettings(int $branchId): array
    {
        return array_intersect_key(($this->model->phdSettings($branchId) ?? []) + self::$PHD_DEFAULTS, self::$PHD_DEFAULTS);
    }

    private function isPhdLive(int $branchId): bool
    {
        return (int) $this->phdSettings($branchId)['is_live'] === 1;
    }

    private function assertPhdLive(int $branchId): void
    {
        if (!$this->isPhdLive($branchId)) {
            throw UniversityException::conflict('PhD scholar management is not switched on yet. The PhD cell switches U8 on after the setup check (phd-setup-check).', 'PHD_NOT_LIVE');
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

    private function isPhdCell(array $actor): bool
    {
        if (self::isStudent($actor)) {
            return false;
        }
        if (!empty($actor['is_admin'])) {
            return true;
        }
        $today = ($this->today)();

        return $this->model->holdsPosition($actor['branch_id'], (int) $actor['id'], 'phd_cell', $today)
            || $this->model->holdsPosition($actor['branch_id'], (int) $actor['id'], 'dean_research', $today);
    }

    private function assertPhdCell(array $actor): void
    {
        if (!$this->isPhdCell($actor)) {
            throw new UniversityException(403, 'Only the PhD cell (administrator, PhD Section or Dean of Research) can do this.', 'FORBIDDEN');
        }
    }

    private function assertStaffLogin(array $actor): void
    {
        if (self::isStudent($actor)) {
            throw new UniversityException(403, 'A scholar cannot do this.', 'FORBIDDEN');
        }
    }

    /** PhD coordinator of the department (M3 position phd_coordinator in its scope) or the convener of its active DRC. */
    private function isCoordinatorOf(array $actor, int $unitId): bool
    {
        if (self::isStudent($actor)) {
            return false;
        }
        $id = (int) $actor['id'];
        if ($this->scopes !== null && in_array($id, $this->scopes->holdersFor($actor['branch_id'], $unitId, 'phd_coordinator', true), true)) {
            return true;
        }

        return in_array($id, $this->model->drcStaff($actor['branch_id'], $unitId, ($this->today)(), true), true);
    }

    private function phdUnits(array $actor): array
    {
        return $this->scopes === null || !empty($actor['is_admin']) || self::isStudent($actor) ? [] : $this->scopes->unitIdsFor($actor['branch_id'], (int) $actor['id']);
    }

    private function isSupervisorOf(array $actor, int $scholarId): bool
    {
        return !self::isStudent($actor) && empty($actor['is_admin'])
            && in_array($scholarId, $this->model->scholarIdsOfStaff($actor['branch_id'], (int) $actor['id'], ($this->today)(), true), true);
    }

    private function canSeeScholar(array $actor, array $s): bool
    {
        if (self::isStudent($actor)) {
            return (int) $s['student_id'] === (int) $actor['id'];
        }

        return $this->isPhdCell($actor) || in_array((int) $s['org_unit_id'], $this->phdUnits($actor), true) || $this->isCoordinatorOf($actor, (int) $s['org_unit_id'])
            || in_array((int) $s['id'], $this->model->scholarIdsOfStaff($actor['branch_id'], (int) $actor['id'], ($this->today)()), true);
    }

    private function requireScholar(array $actor, $id, bool $lock = false): array
    {
        $sid = self::id($id);
        $s = $sid === null ? null : $this->model->scholar($actor['branch_id'], $sid, $lock);
        if ($s === null || !$this->canSeeScholar($actor, $s)) {
            throw UniversityException::notFound('Scholar not found.');
        }

        return $s;
    }

    /** The PhD cell, the department's coordinator, or a current supervisor / co-supervisor of the scholar. */
    private function canGuide(array $actor, array $s): bool
    {
        return $this->isPhdCell($actor) || $this->isCoordinatorOf($actor, (int) $s['org_unit_id']) || $this->isSupervisorOf($actor, (int) $s['id']);
    }

    private function assertCanGuide(array $actor, array $s): void
    {
        if (!$this->canGuide($actor, $s)) {
            throw new UniversityException(403, 'Only the PhD cell, the department\'s PhD coordinator or the scholar\'s supervisor can do this.', 'FORBIDDEN');
        }
    }

    private function assertCellOrCoordinator(array $actor, array $s): void
    {
        if (!$this->isPhdCell($actor) && !$this->isCoordinatorOf($actor, (int) $s['org_unit_id'])) {
            throw new UniversityException(403, 'Only the PhD cell or the department\'s PhD coordinator can do this.', 'FORBIDDEN');
        }
    }

    /** The scholar themself (student login) or someone who can guide them. */
    private function assertOwnerOrGuide(array $actor, array $s): void
    {
        if (self::isStudent($actor)) {
            if ((int) $s['student_id'] !== (int) $actor['id']) {
                throw UniversityException::notFound('Scholar not found.');
            }

            return;
        }
        $this->assertCanGuide($actor, $s);
    }

    /** Scholar filter for lists; null = everything (PhD cell). */
    private function visibleScholarIds(array $actor): ?array
    {
        if ($this->isPhdCell($actor)) {
            return null;
        }
        if (self::isStudent($actor)) {
            $s = $this->model->scholarOfStudent($actor['branch_id'], (int) $actor['id']);

            return $s === null ? [] : [(int) $s['id']];
        }
        $units = $this->phdUnits($actor);
        foreach ($this->model->drcs($actor['branch_id'], ['status' => 'active']) as $d) {
            if ($this->isCoordinatorOf($actor, (int) $d['org_unit_id'])) {
                $units[] = (int) $d['org_unit_id'];
            }
        }

        return array_map(static fn ($r) => (int) $r['id'], $this->model->scholars($actor['branch_id'], ['unit_ids' => array_values(array_unique($units)), 'staff_id' => (int) $actor['id']], ($this->today)()));
    }

    private function scopeFilterOf(array $actor): array
    {
        $ids = $this->visibleScholarIds($actor);

        return $ids === null ? [] : ['scholar_ids' => $ids];
    }

    // ------------------------------------------------------------------ stage and history

    private function addPhdEvent(array $actor, int $scholarId, string $event, string $date, ?string $from = null, ?string $to = null, ?string $refTable = null, ?int $refId = null,
        ?string $remarks = null): void
    {
        $this->model->insert(UniversityPhdModel::PHD_EVENTS, ['scholar_id' => $scholarId, 'event' => mb_substr($event, 0, 40), 'event_date' => $date, 'from_stage' => $from, 'to_stage' => $to,
            'ref_table' => $refTable, 'ref_id' => $refId, 'remarks' => $remarks === null ? null : mb_substr($remarks, 0, 1000),
            'actor_id' => isset($actor['id']) ? (int) $actor['id'] : null, 'actor_type' => $actor === [] ? 'system' : self::actorKind($actor), 'created_at' => ($this->now)()]);
    }

    private function setStage(array $actor, array $s, string $to, string $date, string $event, ?string $refTable = null, ?int $refId = null, ?string $remarks = null): void
    {
        $this->model->update(UniversityPhdModel::SCHOLARS, ['id' => (int) $s['id']], ['stage' => $to, 'stage_date' => $date]);
        $this->addPhdEvent($actor, (int) $s['id'], $event, $date, $s['stage'], $to, $refTable, $refId, $remarks);
    }

    private function assertStage(array $s, array $stages, string $what): void
    {
        if (!in_array($s['stage'], $stages, true)) {
            throw UniversityException::conflict($what . ' is not possible while the scholar is at stage ' . str_replace('_', ' ', $s['stage']) . '.', 'INVALID_STAGE');
        }
    }

    /**
     * Minimum and maximum dates (U8-Q7): admission + min years; admission + max years + approved extension months + extra years (woman / PwD)
     * + approved maternity / child-care leave days.
     * @return array{0:string,1:string}
     */
    private function periodLimits(array $settings, string $admission, string $extraBasis, int $leaveDays, int $extensionMonths): array
    {
        $min = self::addYearsExact($admission, (int) $settings['min_years']);
        $years = (int) $settings['max_years'] + ($extraBasis === 'none' ? 0 : (int) $settings['extra_years']);
        $max = self::addMonths(self::addYearsExact($admission, $years), $extensionMonths);
        if ($leaveDays > 0) {
            $max = self::addDays($max, $leaveDays);
        }

        return [$min, $max];
    }

    private function refreshLimits(int $scholarId): void
    {
        $s = $this->model->row(UniversityPhdModel::SCHOLARS, ['id' => $scholarId], true);
        [$min, $max] = $this->periodLimits($this->phdSettings((int) $s['fk_branchID']), $s['admission_date'], $s['extra_basis'], (int) $s['leave_days'], (int) $s['extension_months']);
        $this->model->update(UniversityPhdModel::SCHOLARS, ['id' => $scholarId], ['min_date' => $min, 'max_date' => $max]);
    }

    // ------------------------------------------------------------------ supervisors

    /** professor | associate | assistant | null (from the override, else U11a academic_stage 5-6 / 4 / 1-3). */
    private static function rankOf(array $sup): ?string
    {
        if ($sup['rank_override'] !== null) {
            return $sup['rank_override'];
        }
        $stage = $sup['academic_stage'] === null ? 0 : (int) $sup['academic_stage'];

        return $stage >= 5 ? 'professor' : ($stage === 4 ? 'associate' : ($stage >= 1 ? 'assistant' : null));
    }

    private function quotaOf(array $settings, array $sup): ?int
    {
        if ($sup['quota_override'] !== null) {
            return (int) $sup['quota_override'];
        }
        $rank = self::rankOf($sup);

        return $rank === null ? null : (int) $settings['quota_' . $rank];
    }

    // ------------------------------------------------------------------ numbers

    private function takePhdNo(int $branchId, string $kind): string
    {
        $s = $this->phdSettings($branchId);
        $seq = $this->model->takePhdNumber($branchId, 'next_' . $kind . '_no');

        return $s[$kind . '_prefix'] . '/' . substr(($this->today)(), 0, 4) . '/' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /** Indian financial year of a date, e.g. 2026-27. */
    private static function finYear(string $date): string
    {
        $y = (int) substr($date, 0, 4);
        $start = (int) substr($date, 5, 2) >= 4 ? $y : $y - 1;

        return $start . '-' . substr((string) ($start + 1), 2, 2);
    }

    /** @return array{0:string,1:string} first and last day of a financial year text */
    private static function finYearRange(string $fy): array
    {
        $start = (int) substr($fy, 0, 4);

        return [$start . '-04-01', ($start + 1) . '-03-31'];
    }

    // ------------------------------------------------------------------ files

    /** Stores an upload under secure/uniphd/{branch}/{owner}/ and records it. {doc_kind?, title?} */
    private function storePhdDocument(array $actor, string $ownerColumn, int $ownerId, array $input, ?array $file, bool $confidential = false): int
    {
        if ($this->phdRoot === null) {
            throw new RuntimeException('PhD file storage is not configured.');
        }
        $errors = [];
        $kind = $this->text($input['doc_kind'] ?? 'other', 40, 'doc_kind', $errors, true, 'Kind');
        if ($kind !== null && !preg_match('/^[a-z][a-z0-9_]{1,39}$/', $kind)) {
            $errors['doc_kind'] = 'Kind: lower-case letters, digits and _ (e.g. synopsis).';
        }
        $title = $this->text($input['title'] ?? null, 200, 'title', $errors, false, 'Title');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $upload = $this->readUpload($file);
        $relative = $actor['branch_id'] . '/' . str_replace('_id', '', $ownerColumn) . '/' . bin2hex(random_bytes(16)) . '.bin';
        $full = rtrim($this->phdRoot, '/\\') . '/' . $relative;
        if (!is_dir(dirname($full)) && !mkdir(dirname($full), 0750, true) && !is_dir(dirname($full))) {
            throw new RuntimeException('Cannot create the PhD file folder.');
        }
        if (file_put_contents($full, $upload['content'], LOCK_EX) !== strlen($upload['content'])) {
            throw new RuntimeException('Cannot write the PhD file.');
        }

        return $this->model->insert(UniversityPhdModel::PHD_DOCS, ['fk_branchID' => $actor['branch_id'], $ownerColumn => $ownerId, 'doc_kind' => $kind,
            'confidential' => ($confidential || $kind === 'examiner_report') ? 1 : 0, 'title' => $title, 'file_name' => $upload['name'], 'file_path' => $relative, 'mime' => $upload['mime'],
            'size_bytes' => strlen($upload['content']), 'sha256' => hash('sha256', $upload['content']), 'uploaded_by' => (int) $actor['id'], 'uploaded_by_type' => self::actorKind($actor),
            'uploaded_at' => ($this->now)()]);
    }

    private function readPhdDocument(array $d): array
    {
        $full = rtrim((string) $this->phdRoot, '/\\') . '/' . $d['file_path'];
        if (str_contains((string) $d['file_path'], '..') || !is_file($full)) {
            throw UniversityException::notFound('The file is missing from storage.');
        }
        $content = (string) file_get_contents($full);
        if (!hash_equals((string) $d['sha256'], hash('sha256', $content))) {
            throw UniversityException::conflict('The stored file does not match its checksum.', 'FILE_CHANGED');
        }

        return ['content' => $content, 'name' => $d['file_name'], 'mime' => $d['mime']];
    }

    /** A document of the scholar given in a field (synopsis_document_id ...), or null when not sent. */
    private function scholarDocIn(array $s, $value, string $field, array &$errors, bool $required, string $label): ?int
    {
        if ($value === null || $value === '') {
            if ($required) {
                $errors[$field] = $label . ': upload the file first (documents) and send its id.';
            }

            return null;
        }
        $id = self::id($value);
        $d = $id === null ? null : $this->model->row(UniversityPhdModel::PHD_DOCS, ['id' => $id, 'scholar_id' => (int) $s['id']]);
        if ($d === null || (int) $d['confidential'] === 1) {
            $errors[$field] = $label . ': choose a document of this scholar.';

            return null;
        }

        return $id;
    }

    private static function presentPhdDocument(array $d): array
    {
        return ['id' => (int) $d['id'], 'doc_kind' => $d['doc_kind'], 'confidential' => (int) $d['confidential'] === 1, 'title' => $d['title'], 'file_name' => $d['file_name'],
            'mime' => $d['mime'], 'size_bytes' => (int) $d['size_bytes'], 'uploaded_by' => (int) $d['uploaded_by'], 'uploaded_by_type' => $d['uploaded_by_type'], 'uploaded_at' => $d['uploaded_at']];
    }

    private static function intOrNull($v): ?int
    {
        return $v === null ? null : (int) $v;
    }

    // ------------------------------------------------------------------ other modules

    /** U3 status of the scholar's academic record (U8-Q3): passed_out on award, dropped on withdrawal, cancelled on cancellation. */
    private function u3Status(array $actor, array $s, string $event, string $date, string $reason, ?string $reference = null): void
    {
        require_once __DIR__ . '/UniversityStudentService.php';
        require_once APPPATH . 'models/UniversityStudentModel.php';
        require_once APPPATH . 'models/UniversityScopeModel.php';
        $academic = $this->model->row('uni_student_academic', ['id' => (int) $s['student_academic_id']]);
        if ($academic === null || !in_array($academic['status'], UniversityStudentService::EVENTS[$event][0], true)) {
            return; // already moved in U3 (e.g. passed out by the exam office): nothing to do
        }
        $u3 = new UniversityStudentService(new UniversityStudentModel(), new UniversityScopeService(new UniversityScopeModel()), $this->audit, $this->today);
        $u3->changeStatusFromPhd(['id' => (int) ($actor['id'] ?? 0), 'branch_id' => (int) $s['fk_branchID'], 'ip' => null], (int) $s['student_academic_id'],
            ['event' => $event, 'effective_date' => min($date, ($this->today)()), 'reason' => mb_substr('U8: ' . $reason, 0, 500), 'reference_no' => $reference]);
    }

    /** Ends (or cancels, if not approved yet) the M13 engagement of a fellowship on a date, never inside a month already on a pay sheet. */
    private function endEngagement(int $engagementId, string $on, string $reason): ?string
    {
        $e = $this->model->row(UniversityPhdModel::ENGAGEMENTS, ['id' => $engagementId], true);
        if ($e === null || in_array($e['status'], ['ended', 'rejected', 'cancelled'], true)) {
            return null;
        }
        if (in_array($e['status'], ['draft', 'in_approval'], true)) {
            // An approval still open finds the engagement cancelled and does nothing (M13 listener acts only on in_approval).
            $this->model->update(UniversityPhdModel::ENGAGEMENTS, ['id' => $engagementId], ['status' => 'cancelled', 'end_reason' => mb_substr($reason, 0, 300)]);

            return 'cancelled';
        }
        $row = $this->model->db->select('MAX(s.month) AS m', false)->from(UniversityPhdModel::PAY_LINES . ' l')->join(UniversityPhdModel::PAY_SHEETS . ' s', 's.id = l.sheet_id')
            ->where('l.engagement_id', $engagementId)->where_in('s.status', ['draft', 'in_approval', 'posted'])->get()->row_array();
        $paid = $row && $row['m'] !== null ? (new DateTime($row['m'] . '-01'))->modify('last day of this month')->format('Y-m-d') : null;
        $end = max($on, (string) $e['from_date'], $paid ?? '0000-00-00');
        if ($end >= (string) $e['to_date']) {
            return 'runs to its end';
        }
        $this->model->update(UniversityPhdModel::ENGAGEMENTS, ['id' => $engagementId], ['status' => 'ended', 'to_date' => $end, 'ended_on' => $end, 'end_reason' => mb_substr($reason, 0, 300)]);

        return 'ended on ' . $end;
    }

    /** Ends what runs for a scholar who leaves (withdrawal, cancellation, award): supervisions, RAC, fellowships and their M13 engagements. */
    private function closeScholar(array $actor, array $s, string $on, string $reason): void
    {
        $this->model->db->query('UPDATE ' . UniversityPhdModel::SUPERVISIONS . " SET status = 'ended', to_date = GREATEST(from_date, ?), end_reason = ? WHERE scholar_id = ? AND status = 'active'",
            [$on, mb_substr($reason, 0, 300), (int) $s['id']]);
        $this->model->db->query('UPDATE ' . UniversityPhdModel::SUPERVISIONS . " SET status = 'cancelled', end_reason = ? WHERE scholar_id = ? AND status = 'draft'", [mb_substr($reason, 0, 300), (int) $s['id']]);
        $this->model->db->query('UPDATE ' . UniversityPhdModel::RAC . ' SET to_date = GREATEST(from_date, ?) WHERE scholar_id = ? AND (to_date IS NULL OR to_date > ?)', [$on, (int) $s['id'], $on]);
        foreach ($this->model->rows(UniversityPhdModel::FELLOWSHIPS, ['scholar_id' => (int) $s['id']]) as $f) {
            if ($f['status'] === 'ended') {
                continue;
            }
            $note = $f['engagement_id'] === null ? null : $this->endEngagement((int) $f['engagement_id'], $on, $reason);
            $this->model->update(UniversityPhdModel::FELLOWSHIPS, ['id' => (int) $f['id']], ['status' => 'ended', 'to_date' => max((string) $f['from_date'], min((string) $f['to_date'], $on))]);
            $this->model->insert(UniversityPhdModel::FELLOWSHIP_EVENTS, ['fellowship_id' => (int) $f['id'], 'event' => 'ended', 'event_date' => $on,
                'remarks' => mb_substr($reason . ($note === null ? '' : ' (M13 engagement ' . $note . ')'), 0, 500), 'created_by' => (int) ($actor['id'] ?? 0)]);
        }
    }
}
