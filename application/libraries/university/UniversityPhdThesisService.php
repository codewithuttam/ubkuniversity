<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPhdSupport.php';
require_once __DIR__ . '/UniversityPhdSetupService.php';

/**
 * Submission and evaluation (U8-Q8, Q9): plagiarism checks with the UGC 2018
 * levels, thesis submission (minimum / maximum period, a level-0 check within
 * its validity, the U7 thesis fee and no-dues), the confidential examiner
 * panel (suggested by the supervisor, appointed through M4 uni_phd_panel),
 * examiners' reports with reserve and second-opinion examiners, the viva, and
 * the award (M4 uni_phd_award): notification and provisional certificate,
 * U3 passed out, U11a phd_guided outputs for the supervisors, fellowships
 * ended; then the Shodhganga deposit.
 *
 * Thesis status: submitted -> accepted (PhD cell, fee paid and no-dues) ->
 * under_evaluation (panel approved and sent) -> evaluated | revise (new
 * version) | rejected -> viva_done -> awarded; returned by the PhD cell.
 */
class UniversityPhdThesisService
{
    use UniversityFacultySupport;
    use UniversityResearchSupport;
    use UniversityPhdSupport;

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private ?UniversityWorkflowService $workflow;
    private $today;
    private $now;
    private ?string $phdRoot;
    private $pdf;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?UniversityWorkflowService $workflow = null, ?callable $today = null, ?callable $now = null,
        ?string $phdRoot = null, $pdf = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->phdRoot = $phdRoot;
        $this->pdf = $pdf;
        $this->auditModule = 'UniversityPhd';
    }

    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null, ?callable $audit = null): array
    {
        return [
            'uni_phd_panel' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, $today, $now))->decidePanel($branchId, $id, $status, $instanceId);
            },
            'uni_phd_award' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now, $audit): void {
                (new self($model, null, $audit, null, $today, $now))->decideAward($branchId, $id, $status, $instanceId);
            },
        ];
    }

    /** project_pi on the panel and the award: the scholar's supervisors (a step they raised themselves is skipped by M4). */
    public static function piResolvers($model): array
    {
        return [
            'uni_phd_panel' => static function (int $branchId, int $id) use ($model): ?array {
                $t = $model->row(UniversityPhdModel::THESES, ['id' => $id, 'fk_branchID' => $branchId]);

                return $t === null ? null : $model->supervisorStaffIds([(int) $t['scholar_id']]);
            },
            'uni_phd_award' => static function (int $branchId, int $id) use ($model): ?array {
                $w = $model->row(UniversityPhdModel::AWARDS, ['id' => $id, 'fk_branchID' => $branchId]);

                return $w === null ? null : $model->supervisorStaffIds([(int) $w['scholar_id']]);
            },
        ];
    }

    // =============================================================== plagiarism (U8-Q8)

    public function plagiarismChecks(array $actor, int $scholarId): array
    {
        $this->assertPhdReady($actor);
        $this->requireScholar($actor, $scholarId);

        return array_map([$this, 'presentCheck'], $this->model->rows(UniversityPhdModel::PLAGIARISM, ['scholar_id' => $scholarId], 'checked_on ASC, id ASC'));
    }

    /** {subject: synopsis | thesis, tool, checked_on?, similarity_pct, document_id? (the tool's report, a scholar document), action_taken? (needed above level 0)} PhD cell or coordinator. */
    public function recordCheck(array $actor, int $scholarId, array $input): array
    {
        $this->assertPhdReady($actor);
        $s = $this->requireScholar($actor, $scholarId);
        $this->assertCellOrCoordinator($actor, $s);
        $this->assertStage($s, ['proposal', 'research', 'pre_submission', 'submitted', 'under_evaluation'], 'A plagiarism check');
        $settings = $this->phdSettings($actor['branch_id']);
        $errors = [];
        $row = ['subject' => $this->choice($input['subject'] ?? 'thesis', ['synopsis', 'thesis'], 'subject', $errors, null, 'Subject'),
            'tool' => $this->text($input['tool'] ?? null, 60, 'tool', $errors, true, 'Tool'),
            'checked_on' => $this->date($input['checked_on'] ?? ($this->today)(), 'checked_on', $errors, true, 'Checked on'),
            'similarity_pct' => $this->decimal($input['similarity_pct'] ?? null, 2, '100', 'similarity_pct', $errors, true, 'Similarity %'),
            'document_id' => $this->scholarDocIn($s, $input['document_id'] ?? null, 'document_id', $errors, false, 'Report'),
            'action_taken' => $this->text($input['action_taken'] ?? null, 500, 'action_taken', $errors, false, 'Action taken')];
        if ($row['checked_on'] !== null && $row['checked_on'] > ($this->today)()) {
            $errors['checked_on'] = 'The check date cannot be in the future.';
        }
        $level = $row['similarity_pct'] === null ? null : self::plagiarismLevel((string) $row['similarity_pct'], (string) $settings['plagiarism_max_pct']);
        if ($level !== null && $level > 0 && $row['action_taken'] === null) {
            $errors['action_taken'] = 'Level ' . $level . ' (UGC 2018): record the action taken (e.g. revise and resubmit within 6 months).';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $scholarId, $row, $level) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $id = $this->model->insert(UniversityPhdModel::PLAGIARISM, $row + ['fk_branchID' => $actor['branch_id'], 'scholar_id' => $scholarId, 'level' => $level, 'checked_by' => (int) $actor['id']]);
            $this->addPhdEvent($actor, $scholarId, 'plagiarism_check', $row['checked_on'], null, null, UniversityPhdModel::PLAGIARISM, $id,
                $row['subject'] . ': ' . $row['similarity_pct'] . '% (level ' . $level . ')');

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['level' => $level], 'PhD plagiarism check recorded');

        return $this->presentCheck($this->model->row(UniversityPhdModel::PLAGIARISM, ['id' => $id]));
    }

    /** UGC 2018: level 0 up to the limit (10%), 1 up to 40%, 2 up to 60%, 3 above. */
    private static function plagiarismLevel(string $pct, string $limit): int
    {
        $p = self::scaled($pct, 2);

        return $p <= self::scaled($limit, 2) ? 0 : ($p <= 4000 ? 1 : ($p <= 6000 ? 2 : 3));
    }

    private function presentCheck(array $c): array
    {
        return ['id' => (int) $c['id'], 'subject' => $c['subject'], 'tool' => $c['tool'], 'checked_on' => $c['checked_on'], 'similarity_pct' => $c['similarity_pct'], 'level' => (int) $c['level'],
            'document_id' => self::intOrNull($c['document_id']), 'action_taken' => $c['action_taken']];
    }

    // =============================================================== thesis (U8-Q8)

    /** Filters: scholar_id, status, panel_status. */
    public function theses(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $f = $this->scopeFilterOf($actor);
        if (($v = self::id($filters['scholar_id'] ?? null)) !== null) {
            $f['scholar_id'] = $v;
        }
        if (in_array($filters['status'] ?? null, ['submitted', 'accepted', 'under_evaluation', 'revise', 'evaluated', 'viva_done', 'awarded', 'returned', 'rejected'], true)) {
            $f['status'] = $filters['status'];
        }
        if (in_array($filters['panel_status'] ?? null, ['none', 'suggested', 'in_approval', 'approved'], true)) {
            $f['panel_status'] = $filters['panel_status'];
        }

        return array_map(fn ($t) => $this->presentThesis($actor, $t, false), $this->model->thesisList($actor['branch_id'], $f));
    }

    public function thesis(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);

        return $this->presentThesis($actor, $this->requireThesis($actor, $id), true);
    }

    /**
     * {title?, thesis_document_id, abstract_document_id?, certificate_document_id?} The scholar or a guide (stage pre_submission). Refused before the minimum date
     * (first version), after the maximum date, without a level-0 thesis check within its validity, or while another version is live. Raises the U7 thesis fee.
     */
    public function submitThesis(array $actor, int $scholarId, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdLive($actor['branch_id']);
        $s = $this->requireScholar($actor, $scholarId);
        $this->assertOwnerOrGuide($actor, $s);
        $this->assertStage($s, ['pre_submission'], 'Thesis submission (the pre-submission seminar gives the go-ahead)');
        $settings = $this->phdSettings($actor['branch_id']);
        $today = ($this->today)();
        $errors = [];
        $row = ['title' => $this->text($input['title'] ?? $s['title'], 500, 'title', $errors, true, 'Title'),
            'thesis_document_id' => $this->scholarDocIn($s, $input['thesis_document_id'] ?? null, 'thesis_document_id', $errors, true, 'Thesis'),
            'abstract_document_id' => $this->scholarDocIn($s, $input['abstract_document_id'] ?? null, 'abstract_document_id', $errors, false, 'Abstract'),
            'certificate_document_id' => $this->scholarDocIn($s, $input['certificate_document_id'] ?? null, 'certificate_document_id', $errors, false, 'Supervisor certificate')];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $first = $this->model->count(UniversityPhdModel::THESES, ['scholar_id' => $scholarId]) === 0;
        if ($first && $today < $s['min_date']) {
            throw UniversityException::conflict('The thesis can be submitted from ' . $s['min_date'] . ' (minimum period).', 'TOO_EARLY');
        }
        if ($today > $s['max_date']) {
            throw UniversityException::conflict('The maximum period ended on ' . $s['max_date'] . '; an extension is needed first.', 'PERIOD_OVER');
        }
        $check = $this->model->db->where('scholar_id', $scholarId)->where('subject', 'thesis')->order_by('checked_on', 'DESC')->order_by('id', 'DESC')->limit(1)
            ->get(UniversityPhdModel::PLAGIARISM)->row_array();
        if (!$check || (int) $check['level'] !== 0 || $check['checked_on'] < self::addMonths($today, -(int) $settings['plagiarism_valid_months'])) {
            throw UniversityException::conflict('Thesis submission needs a level-0 plagiarism check (up to ' . $settings['plagiarism_max_pct'] . '%) from the last '
                . $settings['plagiarism_valid_months'] . ' months.', 'PLAGIARISM_CHECK');
        }
        $id = $this->model->transaction(function () use ($actor, $scholarId, $row, $check, $today, $settings) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $s = $this->model->scholar($actor['branch_id'], $scholarId, true);
            if ($s['stage'] !== 'pre_submission') {
                throw UniversityException::conflict('The scholar is not at the submission stage.', 'INVALID_STAGE');
            }
            if ($this->model->db->where('scholar_id', $scholarId)->where_in('status', ['submitted', 'accepted', 'under_evaluation', 'evaluated', 'viva_done'])
                ->count_all_results(UniversityPhdModel::THESES) > 0) {
                throw UniversityException::conflict('A thesis of this scholar is already under process.', 'THESIS_OPEN');
            }
            $version = $this->model->maxOf(UniversityPhdModel::THESES, 'version', ['scholar_id' => $scholarId]) + 1;
            $id = $this->model->insert(UniversityPhdModel::THESES, $row + ['fk_branchID' => $actor['branch_id'], 'scholar_id' => $scholarId, 'version' => $version, 'submitted_on' => $today,
                'plagiarism_check_id' => (int) $check['id'], 'created_by' => (int) $actor['id'], 'created_by_type' => self::actorKind($actor)]);
            $demand = $this->raiseThesisFee($actor, $s, $settings, $today, $version);
            if ($demand !== null) {
                $this->model->update(UniversityPhdModel::THESES, ['id' => $id], ['fee_demand_id' => $demand]);
            }
            $this->setStage($actor, $s, 'submitted', $today, 'thesis_submitted', UniversityPhdModel::THESES, $id, 'Version ' . $version);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['scholar_id' => $scholarId, 'title' => $row['title']], 'PhD thesis submitted');

        return $this->thesis($actor, $id);
    }

    /** {no_dues_on?} PhD cell: library / laboratory / hostel no-dues collected. */
    public function recordNoDues(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $t = $this->requireThesis($actor, $id);
        if (!in_array($t['status'], ['submitted', 'accepted'], true)) {
            throw UniversityException::conflict('No-dues is recorded for a submitted thesis.', 'INVALID_STATUS');
        }
        $errors = [];
        $on = $this->date($input['no_dues_on'] ?? ($this->today)(), 'no_dues_on', $errors, true, 'No-dues date');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->update(UniversityPhdModel::THESES, ['id' => $id], ['no_dues_on' => $on, 'no_dues_by' => (int) $actor['id']]);

        return $this->thesis($actor, $id);
    }

    /** PhD cell: the thesis is accepted for evaluation once no-dues is recorded and the U7 thesis fee demand is settled. */
    public function acceptThesis(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $t = $this->requireThesis($actor, $id);
        if ($t['status'] !== 'submitted') {
            throw UniversityException::conflict('Only a submitted thesis can be accepted.', 'INVALID_STATUS');
        }
        if ($t['no_dues_on'] === null) {
            throw UniversityException::conflict('Record the no-dues first.', 'NO_DUES_MISSING');
        }
        if ($t['fee_demand_id'] !== null) {
            $d = $this->model->row('uni_fee_demands', ['id' => (int) $t['fee_demand_id']]);
            if ($d !== null && $d['status'] !== 'settled') {
                throw UniversityException::conflict('The thesis fee (U7 demand ' . $t['fee_demand_id'] . ') is not paid yet.', 'FEE_DUE');
            }
        }
        $this->model->update(UniversityPhdModel::THESES, ['id' => $id], ['status' => 'accepted', 'accepted_by' => (int) $actor['id'], 'accepted_at' => ($this->now)()]);
        $this->addPhdEvent($actor, (int) $t['scholar_id'], 'thesis_accepted', ($this->today)(), null, null, UniversityPhdModel::THESES, $id, 'Version ' . $t['version']);
        $this->log($actor, 'UPDATE', $id, ['status' => 'submitted'], ['status' => 'accepted'], 'PhD thesis accepted');

        return $this->thesis($actor, $id);
    }

    /** {reason} PhD cell: a submitted or accepted thesis goes back (incomplete papers); the scholar returns to pre_submission. */
    public function returnThesis(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $t = $this->requireThesis($actor, $id);
        if (!in_array($t['status'], ['submitted', 'accepted'], true) || $t['panel_status'] === 'in_approval') {
            throw UniversityException::conflict('Only a submitted or accepted thesis whose panel is not in approval can be returned.', 'INVALID_STATUS');
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $t, $reason) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $this->model->update(UniversityPhdModel::THESES, ['id' => $id], ['status' => 'returned', 'return_reason' => $reason]);
            $s = $this->model->scholar($actor['branch_id'], (int) $t['scholar_id'], true);
            $this->setStage($actor, $s, 'pre_submission', ($this->today)(), 'thesis_returned', UniversityPhdModel::THESES, $id, $reason);
        });

        return $this->thesis($actor, $id);
    }

    /** Raises the thesis fee as a U7 manual demand (U8-Q8) when a fee and fee type are set and U7 is installed. @return int|null demand id */
    private function raiseThesisFee(array $actor, array $s, array $settings, string $today, int $version): ?int
    {
        if (self::dbPaise($settings['thesis_fee']) <= 0 || $settings['thesis_feetype_id'] === null || !$this->model->db->table_exists('uni_fee_demands')) {
            return null;
        }
        require_once __DIR__ . '/UniversityFeeDemandService.php';
        require_once APPPATH . 'models/UniversityFeeModel.php';
        $fees = new UniversityFeeDemandService(new UniversityFeeModel(), null, $this->audit, null, null, $this->today, $this->now);
        $d = $fees->createDemand(['id' => (int) $actor['id'], 'branch_id' => (int) $s['fk_branchID'], 'is_admin' => true, 'ip' => null],
            ['student_academic_id' => (int) $s['student_academic_id'], 'kind' => 'manual', 'remarks' => 'PhD thesis submission fee (U8, ' . $s['scholar_no'] . ' version ' . $version . ')',
                'lines' => [['feetype_id' => (int) $settings['thesis_feetype_id'], 'description' => 'PhD thesis submission fee', 'due_date' => $today, 'amount' => $settings['thesis_fee']]]]);

        return (int) $d['id'];
    }

    private function requireThesis(array $actor, int $id, bool $lock = false): array
    {
        $t = $this->model->row(UniversityPhdModel::THESES, ['id' => $id, 'fk_branchID' => $actor['branch_id']], $lock);
        if ($t === null) {
            throw UniversityException::notFound('Thesis not found.');
        }
        $s = $this->requireScholar($actor, (int) $t['scholar_id']);

        return $t + ['scholar_no' => $s['scholar_no'], 'student_name' => $s['student_name'], 'org_unit_id' => (int) $s['org_unit_id']];
    }

    private function presentThesis(array $actor, array $t, bool $detail): array
    {
        $out = ['id' => (int) $t['id'], 'scholar_id' => (int) $t['scholar_id'], 'scholar_no' => $t['scholar_no'] ?? null, 'student_name' => $t['student_name'] ?? null, 'version' => (int) $t['version'],
            'title' => $t['title'], 'submitted_on' => $t['submitted_on'], 'status' => $t['status'], 'panel_status' => $t['panel_status'],
            'thesis_document_id' => (int) $t['thesis_document_id'], 'abstract_document_id' => self::intOrNull($t['abstract_document_id']),
            'certificate_document_id' => self::intOrNull($t['certificate_document_id']), 'plagiarism_check_id' => (int) $t['plagiarism_check_id'],
            'fee_demand_id' => self::intOrNull($t['fee_demand_id']), 'no_dues_on' => $t['no_dues_on'], 'accepted_at' => $t['accepted_at'], 'return_reason' => $t['return_reason']];
        if ($detail) {
            $out['fee_status'] = $t['fee_demand_id'] === null ? null : ($this->model->row('uni_fee_demands', ['id' => (int) $t['fee_demand_id']])['status'] ?? null);
            $out['vivas'] = array_map(fn ($v) => $this->presentViva($v, $this->isPhdCell($actor)), $this->model->rows(UniversityPhdModel::VIVAS, ['thesis_id' => (int) $t['id']], 'viva_date ASC'));
            if ($this->isPhdCell($actor)) {
                $out['panel'] = $this->panelRows((int) $t['id']);
                $out['evaluation'] = $this->evaluationState((int) $t['id']);
            } else {
                $out['panel_suggested_count'] = count(array_filter($this->model->panelOf((int) $t['id']), static fn ($p) => $p['role'] !== 'dropped'));
            }
        }

        return $out;
    }

    // =============================================================== examiner panel (U8-Q9)

    /**
     * {examiners: [{examiner_id} | {name, institution, email, country?, is_foreign?, designation?, area?}]} The supervisor (or PhD cell) suggests the panel for an accepted
     * thesis; new names go into the confidential register (matched by email). Replaces earlier suggestions; at least panel_min_suggested names.
     */
    public function suggestPanel(array $actor, int $thesisId, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $t = $this->requireThesis($actor, $thesisId);
        $s = $this->requireScholar($actor, (int) $t['scholar_id']);
        if (!$this->isPhdCell($actor) && !$this->isSupervisorOf($actor, (int) $s['id'])) {
            throw new UniversityException(403, 'Only the supervisor or the PhD cell suggests the examiner panel.', 'FORBIDDEN');
        }
        if (!in_array($t['status'], ['submitted', 'accepted'], true) || !in_array($t['panel_status'], ['none', 'suggested'], true)) {
            throw UniversityException::conflict('The panel is suggested for a submitted or accepted thesis before it goes for approval.', 'INVALID_STATUS');
        }
        $settings = $this->phdSettings($actor['branch_id']);
        $list = is_array($input['examiners'] ?? null) ? array_values($input['examiners']) : [];
        $errors = [];
        if (count($list) < (int) $settings['panel_min_suggested'] || count($list) > 20) {
            $errors['examiners'] = 'Suggest ' . $settings['panel_min_suggested'] . ' to 20 examiners.';
        }
        $entries = [];
        foreach ($list as $n => $e) {
            $e = is_array($e) ? $e : [];
            if (($e['examiner_id'] ?? null) !== null && $e['examiner_id'] !== '') {
                if (!$this->isPhdCell($actor)) {
                    $errors["examiners.$n.examiner_id"] = 'Give the examiner\'s details (the register is confidential).';
                    continue;
                }
                $x = ($v = self::id($e['examiner_id'])) === null ? null : $this->model->row(UniversityPhdModel::EXAMINERS, ['id' => $v, 'fk_branchID' => $actor['branch_id'], 'status' => 'active']);
                if ($x === null) {
                    $errors["examiners.$n.examiner_id"] = 'Choose an active examiner.';
                    continue;
                }
                $entries[] = ['id' => (int) $x['id']];
                continue;
            }
            $row = ['name' => $this->text($e['name'] ?? null, 150, "examiners.$n.name", $errors, true, 'Name'),
                'institution' => $this->text($e['institution'] ?? null, 200, "examiners.$n.institution", $errors, true, 'Institution'),
                'email' => $this->text($e['email'] ?? null, 150, "examiners.$n.email", $errors, true, 'Email'),
                'country' => $this->text($e['country'] ?? 'India', 60, "examiners.$n.country", $errors, true, 'Country'), 'is_foreign' => self::flag($e['is_foreign'] ?? 0),
                'designation' => $this->text($e['designation'] ?? null, 100, "examiners.$n.designation", $errors, false, 'Designation'),
                'area' => $this->text($e['area'] ?? null, 200, "examiners.$n.area", $errors, false, 'Area')];
            if ($row['email'] !== null) {
                $row['email'] = mb_strtolower($row['email']);
                if (!filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
                    $errors["examiners.$n.email"] = 'Email is not valid.';
                }
            }
            $entries[] = $row;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $thesisId, $entries) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $ids = [];
            foreach ($entries as $e) {
                if (isset($e['id'])) {
                    $ids[$e['id']] = true;
                    continue;
                }
                $x = $this->model->row(UniversityPhdModel::EXAMINERS, ['fk_branchID' => $actor['branch_id'], 'email' => $e['email']]);
                $ids[$x === null ? $this->model->insert(UniversityPhdModel::EXAMINERS, $e + ['fk_branchID' => $actor['branch_id'], 'created_by' => (int) $actor['id']]) : (int) $x['id']] = true;
            }
            if (count($ids) !== count($entries)) {
                throw UniversityException::validation(['examiners' => 'An examiner is listed twice.']);
            }
            $this->model->db->where('thesis_id', $thesisId)->where('role', 'suggested')->delete(UniversityPhdModel::PANEL);
            foreach (array_keys($ids) as $eid) {
                if ($this->model->row(UniversityPhdModel::PANEL, ['thesis_id' => $thesisId, 'examiner_id' => $eid]) === null) {
                    $this->model->insert(UniversityPhdModel::PANEL, ['thesis_id' => $thesisId, 'examiner_id' => $eid, 'role' => 'suggested', 'suggested_by' => (int) $actor['id']]);
                }
            }
            $this->model->update(UniversityPhdModel::THESES, ['id' => $thesisId], ['panel_status' => 'suggested']);
        });
        $this->log($actor, 'UPDATE', $thesisId, [], ['panel_suggested' => count($entries)], 'PhD examiner panel suggested');

        return $this->thesis($actor, $thesisId);
    }

    /** PhD cell: the whole panel with roles, dates and reports. */
    public function panel(array $actor, int $thesisId): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $this->requireThesis($actor, $thesisId);

        return ['panel' => $this->panelRows($thesisId), 'evaluation' => $this->evaluationState($thesisId)];
    }

    /**
     * {appointed: [{examiner_id, preference?}], reserve?: [{examiner_id, preference?}]} PhD cell: the examiners chosen from the suggested panel go to M4 uni_phd_panel
     * (the Vice-Chancellor approves). At least examiners_min appointed; a foreign examiner when the settings require one. The thesis must be accepted.
     */
    public function submitPanel(array $actor, int $thesisId, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $t = $this->requireThesis($actor, $thesisId);
        if ($t['status'] !== 'accepted' || !in_array($t['panel_status'], ['suggested'], true)) {
            throw UniversityException::conflict('The panel goes for approval once the thesis is accepted and the panel suggested.', 'INVALID_STATUS');
        }
        $settings = $this->phdSettings($actor['branch_id']);
        $suggested = [];
        foreach ($this->model->panelOf($thesisId) as $p) {
            $suggested[(int) $p['examiner_id']] = $p;
        }
        $errors = [];
        $pick = function ($value, string $field) use ($suggested, &$errors): array {
            $out = [];
            foreach (is_array($value) ? array_values($value) : [] as $n => $x) {
                $x = is_array($x) ? $x : [];
                $eid = self::id($x['examiner_id'] ?? null);
                if ($eid === null || !isset($suggested[$eid])) {
                    $errors["$field.$n.examiner_id"] = 'Choose an examiner from the suggested panel.';
                    continue;
                }
                $out[$eid] = ($x['preference'] ?? null) === null || $x['preference'] === '' ? $n + 1 : max(1, min(99, (int) $x['preference']));
            }

            return $out;
        };
        $appointed = $pick($input['appointed'] ?? null, 'appointed');
        $reserve = $pick($input['reserve'] ?? null, 'reserve');
        if (array_intersect_key($appointed, $reserve) !== []) {
            $errors['reserve'] = 'An examiner cannot be both appointed and reserve.';
        }
        if (count($appointed) < (int) $settings['examiners_min']) {
            $errors['appointed'] = 'Appoint at least ' . $settings['examiners_min'] . ' external examiners.';
        }
        if ((int) $settings['foreign_examiner_required'] === 1 && array_filter(array_keys($appointed), static fn ($e) => (int) $suggested[$e]['is_foreign'] === 1) === []) {
            $errors['appointed'] = 'One appointed examiner must be from abroad (settings).';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $thesisId, $t, $appointed, $reserve) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $th = $this->model->row(UniversityPhdModel::THESES, ['id' => $thesisId], true);
            if ($th['panel_status'] !== 'suggested') {
                throw UniversityException::conflict('The panel is already in approval.', 'ALREADY_IN_APPROVAL');
            }
            $this->model->db->where('thesis_id', $thesisId)->where_in('role', ['appointed', 'reserve'])->update(UniversityPhdModel::PANEL, ['role' => 'suggested', 'preference' => null]);
            foreach ([['appointed', $appointed], ['reserve', $reserve]] as [$role, $list]) {
                foreach ($list as $eid => $pref) {
                    $this->model->update(UniversityPhdModel::PANEL, ['thesis_id' => $thesisId, 'examiner_id' => $eid], ['role' => $role, 'preference' => $pref]);
                }
            }
            $this->model->update(UniversityPhdModel::THESES, ['id' => $thesisId], ['panel_status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_phd_panel', $thesisId, self::intOrNull($th['panel_workflow_instance_id']), (int) $t['org_unit_id'], $t['scholar_no'] . ' examiner panel');
            $this->model->update(UniversityPhdModel::THESES, ['id' => $thesisId], ['panel_workflow_instance_id' => $instance]);
        });
        $this->log($actor, 'UPDATE', $thesisId, [], ['appointed' => count($appointed), 'reserve' => count($reserve)], 'PhD examiner panel sent for approval');

        return $this->panel($actor, $thesisId);
    }

    public function decidePanel(int $branchId, int $thesisId, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return;
        }
        $this->model->lockPhdSettings($branchId);
        $t = $this->model->row(UniversityPhdModel::THESES, ['id' => $thesisId, 'fk_branchID' => $branchId], true);
        if ($t === null || $t['panel_status'] !== 'in_approval') {
            return;
        }
        $this->model->update(UniversityPhdModel::THESES, ['id' => $thesisId], ['panel_status' => $status === 'approved' ? 'approved' : 'suggested', 'panel_workflow_instance_id' => $instanceId]);
        if ($status === 'approved') {
            $this->addPhdEvent($this->approverActor($branchId, $instanceId), (int) $t['scholar_id'], 'panel_approved', ($this->today)(), null, null, UniversityPhdModel::THESES, $thesisId);
        }
    }

    /** {sent_on?} PhD cell: sends the thesis to the appointed examiners not sent yet (due = sent + report_days); the thesis goes under evaluation. */
    public function sendToExaminers(array $actor, int $thesisId, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $t = $this->requireThesis($actor, $thesisId);
        if ($t['panel_status'] !== 'approved' || !in_array($t['status'], ['accepted', 'under_evaluation'], true)) {
            throw UniversityException::conflict('The panel must be approved and the thesis accepted.', 'INVALID_STATUS');
        }
        $errors = [];
        $on = $this->date($input['sent_on'] ?? ($this->today)(), 'sent_on', $errors, true, 'Sent on');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $due = self::addDays((string) $on, (int) $this->phdSettings($actor['branch_id'])['report_days']);
        $this->model->transaction(function () use ($actor, $thesisId, $t, $on, $due) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $this->model->db->where('thesis_id', $thesisId)->where('role', 'appointed')->where('sent_on IS NULL', null, false)
                ->update(UniversityPhdModel::PANEL, ['sent_on' => $on, 'due_on' => $due]);
            if ($t['status'] === 'accepted') {
                $this->model->update(UniversityPhdModel::THESES, ['id' => $thesisId], ['status' => 'under_evaluation']);
                $s = $this->model->scholar($actor['branch_id'], (int) $t['scholar_id'], true);
                $this->setStage($actor, $s, 'under_evaluation', (string) $on, 'thesis_sent', UniversityPhdModel::THESES, $thesisId);
            }
        });

        return $this->panel($actor, $thesisId);
    }

    /**
     * Multipart {received_on?, recommendation: accept | minor_changes | revise_resubmit | reject, file?} PhD cell: an appointed examiner's report (kept confidential).
     * When every appointed examiner has reported: no reject and no revise -> evaluated; a revise -> the scholar resubmits (new version); one reject outvoted by
     * examiners_min others -> evaluated; otherwise the PhD cell adds a reserve for a second opinion or rejects.
     */
    public function recordReport(array $actor, int $panelId, array $input, ?array $file): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $p = $this->model->row(UniversityPhdModel::PANEL, ['id' => $panelId]);
        $t = $p === null ? null : $this->requireThesis($actor, (int) $p['thesis_id']);
        if ($p === null || $t === null) {
            throw UniversityException::notFound('Panel entry not found.');
        }
        if ($p['role'] !== 'appointed' || $p['sent_on'] === null || $t['status'] !== 'under_evaluation') {
            throw UniversityException::conflict('Reports are recorded for appointed examiners the thesis was sent to, while it is under evaluation.', 'INVALID_STATUS');
        }
        if ($p['report_received_on'] !== null) {
            throw UniversityException::conflict('This examiner\'s report is recorded already.', 'ALREADY_RECORDED');
        }
        $errors = [];
        $on = $this->date($input['received_on'] ?? ($this->today)(), 'received_on', $errors, true, 'Received on');
        $rec = $this->choice($input['recommendation'] ?? null, ['accept', 'minor_changes', 'revise_resubmit', 'reject'], 'recommendation', $errors, null, 'Recommendation');
        if ($on !== null && $on < $p['sent_on']) {
            $errors['received_on'] = 'The report cannot come before the thesis was sent.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $outcome = $this->model->transaction(function () use ($actor, $panelId, $p, $t, $on, $rec, $input, $file) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $doc = $file === null ? null : $this->storePhdDocument($actor, 'scholar_id', (int) $t['scholar_id'], ['doc_kind' => 'examiner_report', 'title' => 'Examiner report'], $file, true);
            $this->model->update(UniversityPhdModel::PANEL, ['id' => $panelId], ['report_received_on' => $on, 'recommendation' => $rec, 'report_document_id' => $doc]);

            return $this->applyEvaluation($actor, (int) $p['thesis_id']);
        });
        $this->log($actor, 'UPDATE', $panelId, [], ['recommendation' => $rec, 'received_on' => $on], 'PhD examiner report recorded');

        return $this->panel($actor, (int) $p['thesis_id']) + ['outcome' => $outcome];
    }

    /** {reason, examiner_id? (a reserve; default the first by preference), keep_current?: true for a second opinion} PhD cell: drops an examiner (or keeps them) and sends to a reserve. */
    public function addReserve(array $actor, int $thesisId, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $t = $this->requireThesis($actor, $thesisId);
        if ($t['status'] !== 'under_evaluation') {
            throw UniversityException::conflict('A reserve examiner is used while the thesis is under evaluation.', 'INVALID_STATUS');
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 300, 'reason', $errors, true, 'Reason');
        $dropId = ($input['drop_panel_id'] ?? null) === null || $input['drop_panel_id'] === '' ? null : self::id($input['drop_panel_id']);
        $drop = $dropId === null ? null : $this->model->row(UniversityPhdModel::PANEL, ['id' => $dropId, 'thesis_id' => $thesisId, 'role' => 'appointed']);
        if ($dropId !== null && ($drop === null || $drop['report_received_on'] !== null)) {
            $errors['drop_panel_id'] = 'Choose an appointed examiner whose report has not come.';
        }
        $reserves = array_values(array_filter($this->model->panelOf($thesisId), static fn ($p) => $p['role'] === 'reserve'));
        $want = ($input['examiner_id'] ?? null) === null || $input['examiner_id'] === '' ? null : self::id($input['examiner_id']);
        $next = null;
        foreach ($reserves as $r) {
            if ($want === null || (int) $r['examiner_id'] === $want) {
                $next = $r;
                break;
            }
        }
        if ($next === null) {
            $errors['examiner_id'] = $reserves === [] ? 'No reserve examiner is left on the approved panel.' : 'Choose a reserve examiner of the panel.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $due = self::addDays(($this->today)(), (int) $this->phdSettings($actor['branch_id'])['report_days']);
        $this->model->transaction(function () use ($actor, $thesisId, $drop, $next, $reason, $due) {
            $this->model->lockPhdSettings($actor['branch_id']);
            if ($drop !== null) {
                $this->model->update(UniversityPhdModel::PANEL, ['id' => (int) $drop['id']], ['role' => 'dropped', 'dropped_reason' => $reason]);
            }
            $this->model->update(UniversityPhdModel::PANEL, ['id' => (int) $next['id']], ['role' => 'appointed', 'sent_on' => ($this->today)(), 'due_on' => $due]);
            $t = $this->model->row(UniversityPhdModel::THESES, ['id' => $thesisId]);
            $this->addPhdEvent($actor, (int) $t['scholar_id'], $drop === null ? 'second_opinion' : 'examiner_replaced', ($this->today)(), null, null, UniversityPhdModel::THESES, $thesisId, $reason);
        });

        return $this->panel($actor, $thesisId);
    }

    /** {reason} PhD cell: the thesis is rejected after the reports (and any second opinion); the scholar returns to research for the DRC to decide. */
    public function rejectThesis(array $actor, int $thesisId, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $t = $this->requireThesis($actor, $thesisId);
        $state = $this->evaluationState($thesisId);
        if ($t['status'] !== 'under_evaluation' || $state['decision'] !== 'needs_decision') {
            throw UniversityException::conflict('A thesis is rejected only when every appointed examiner has reported and a reject is not outvoted.', 'INVALID_STATUS');
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $thesisId, $t, $reason) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $this->model->update(UniversityPhdModel::THESES, ['id' => $thesisId], ['status' => 'rejected', 'return_reason' => $reason]);
            $s = $this->model->scholar($actor['branch_id'], (int) $t['scholar_id'], true);
            $this->setStage($actor, $s, 'research', ($this->today)(), 'thesis_rejected', UniversityPhdModel::THESES, $thesisId, $reason);
        });

        return $this->thesis($actor, $thesisId);
    }

    /** @return array{decision: string, reports: int, appointed: int, rejects: int, revise: int, positive: int} */
    private function evaluationState(int $thesisId): array
    {
        $settings = $this->phdSettings((int) $this->model->row(UniversityPhdModel::THESES, ['id' => $thesisId])['fk_branchID']);
        $appointed = array_values(array_filter($this->model->panelOf($thesisId), static fn ($p) => $p['role'] === 'appointed'));
        $reports = array_values(array_filter($appointed, static fn ($p) => $p['recommendation'] !== null));
        $count = static fn (array $recs) => count(array_filter($reports, static fn ($p) => in_array($p['recommendation'], $recs, true)));
        $rejects = $count(['reject']);
        $revise = $count(['revise_resubmit']);
        $positive = $count(['accept', 'minor_changes']);
        if ($appointed === [] || count($reports) < count($appointed)) {
            $decision = 'waiting';
        } elseif ($rejects === 0) {
            $decision = $revise > 0 ? 'revise' : 'evaluated';
        } elseif ($rejects === 1 && $revise === 0 && $positive >= (int) $settings['examiners_min']) {
            $decision = 'evaluated';
        } else {
            $decision = 'needs_decision';
        }

        return ['decision' => $decision, 'appointed' => count($appointed), 'reports' => count($reports), 'rejects' => $rejects, 'revise' => $revise, 'positive' => $positive];
    }

    private function applyEvaluation(array $actor, int $thesisId): string
    {
        $state = $this->evaluationState($thesisId);
        $t = $this->model->row(UniversityPhdModel::THESES, ['id' => $thesisId], true);
        if ($state['decision'] === 'evaluated') {
            $this->model->update(UniversityPhdModel::THESES, ['id' => $thesisId], ['status' => 'evaluated']);
            $this->addPhdEvent($actor, (int) $t['scholar_id'], 'thesis_evaluated', ($this->today)(), null, null, UniversityPhdModel::THESES, $thesisId, 'Reports allow the viva');
        } elseif ($state['decision'] === 'revise') {
            $this->model->update(UniversityPhdModel::THESES, ['id' => $thesisId], ['status' => 'revise']);
            $s = $this->model->scholar((int) $t['fk_branchID'], (int) $t['scholar_id'], true);
            $this->setStage($actor, $s, 'pre_submission', ($this->today)(), 'thesis_revise', UniversityPhdModel::THESES, $thesisId, 'An examiner asked to revise and resubmit');
        }

        return $state['decision'];
    }

    private function panelRows(int $thesisId): array
    {
        return array_map(static fn ($p) => ['id' => (int) $p['id'], 'examiner_id' => (int) $p['examiner_id'], 'name' => $p['name'], 'designation' => $p['designation'],
            'institution' => $p['institution'], 'country' => $p['country'], 'is_foreign' => (int) $p['is_foreign'] === 1, 'email' => $p['email'], 'role' => $p['role'],
            'preference' => self::intOrNull($p['preference']), 'sent_on' => $p['sent_on'], 'due_on' => $p['due_on'], 'report_received_on' => $p['report_received_on'],
            'recommendation' => $p['recommendation'], 'report_document_id' => self::intOrNull($p['report_document_id']), 'dropped_reason' => $p['dropped_reason']], $this->model->panelOf($thesisId));
    }

    // =============================================================== viva (U8-Q9)

    /** {viva_date, external_examiner_id (an appointed examiner who did not reject), mode?, venue?, board?} PhD cell: the thesis must be evaluated. */
    public function scheduleViva(array $actor, int $thesisId, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $t = $this->requireThesis($actor, $thesisId);
        if ($t['status'] !== 'evaluated') {
            throw UniversityException::conflict('The viva is scheduled once the reports allow it.', 'INVALID_STATUS');
        }
        if ($this->model->db->where('thesis_id', $thesisId)->where('outcome', 'scheduled')->count_all_results(UniversityPhdModel::VIVAS) > 0) {
            throw UniversityException::conflict('A viva is already scheduled; change it instead.', 'VIVA_SCHEDULED');
        }
        $row = $this->validateViva($thesisId, $input, null);
        $id = $this->model->transaction(function () use ($actor, $thesisId, $t, $row) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $id = $this->model->insert(UniversityPhdModel::VIVAS, $row + ['fk_branchID' => $actor['branch_id'], 'thesis_id' => $thesisId, 'created_by' => (int) $actor['id']]);
            $s = $this->model->scholar($actor['branch_id'], (int) $t['scholar_id'], true);
            if ($s['stage'] === 'under_evaluation') {
                $this->setStage($actor, $s, 'viva', $row['viva_date'], 'viva_scheduled', UniversityPhdModel::VIVAS, $id, $row['mode']);
            }

            return $id;
        });

        return $this->presentViva($this->model->row(UniversityPhdModel::VIVAS, ['id' => $id]), true);
    }

    /** {viva_date?, mode?, venue?, board?, external_examiner_id?, outcome?: passed | not_passed | postponed, minutes_document_id?, remarks?} PhD cell. passed -> thesis viva_done. */
    public function updateViva(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $v = $this->model->row(UniversityPhdModel::VIVAS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($v === null) {
            throw UniversityException::notFound('Viva not found.');
        }
        $t = $this->requireThesis($actor, (int) $v['thesis_id']);
        if ($v['outcome'] !== 'scheduled') {
            throw UniversityException::conflict('The viva is ' . $v['outcome'] . '; schedule a new one if needed.', 'INVALID_STATUS');
        }
        $row = $this->validateViva((int) $v['thesis_id'], $input + $v, $v);
        $errors = [];
        $outcome = ($input['outcome'] ?? null) === null ? 'scheduled' : $this->choice($input['outcome'], ['scheduled', 'passed', 'not_passed', 'postponed'], 'outcome', $errors, null, 'Outcome');
        $s = $this->requireScholar($actor, (int) $t['scholar_id']);
        $minutes = $this->scholarDocIn($s, $input['minutes_document_id'] ?? $v['minutes_document_id'], 'minutes_document_id', $errors, $outcome === 'passed', 'Viva minutes');
        $remarks = $this->text($input['remarks'] ?? $v['remarks'], 1000, 'remarks', $errors, $outcome === 'not_passed', 'Remarks');
        if ($outcome !== 'scheduled' && $row['viva_date'] > ($this->today)() && $outcome !== 'postponed') {
            $errors['outcome'] = 'Record the outcome after the viva date.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $t, $row, $outcome, $minutes, $remarks) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $this->model->update(UniversityPhdModel::VIVAS, ['id' => $id], $row + ['outcome' => $outcome, 'minutes_document_id' => $minutes, 'remarks' => $remarks]);
            if ($outcome === 'passed') {
                $this->model->update(UniversityPhdModel::THESES, ['id' => (int) $t['id']], ['status' => 'viva_done']);
            }
            if ($outcome !== 'scheduled') {
                $this->addPhdEvent($actor, (int) $t['scholar_id'], 'viva_' . $outcome, $row['viva_date'], null, null, UniversityPhdModel::VIVAS, $id, $remarks);
            }
        });
        $this->log($actor, 'UPDATE', $id, ['outcome' => 'scheduled'], ['outcome' => $outcome], 'PhD viva updated');

        return $this->presentViva($this->model->row(UniversityPhdModel::VIVAS, ['id' => $id]), true);
    }

    private function validateViva(int $thesisId, array $input, ?array $old): array
    {
        $errors = [];
        $row = ['viva_date' => $this->date($input['viva_date'] ?? null, 'viva_date', $errors, true, 'Viva date'),
            'mode' => $this->choice($input['mode'] ?? 'in_person', ['in_person', 'online', 'hybrid'], 'mode', $errors, null, 'Mode'),
            'venue' => $this->text($input['venue'] ?? null, 200, 'venue', $errors, false, 'Venue'), 'board' => $this->text($input['board'] ?? null, 1000, 'board', $errors, false, 'Board'),
            'external_examiner_id' => null];
        $eid = self::id($input['external_examiner_id'] ?? null);
        $p = $eid === null ? null : $this->model->row(UniversityPhdModel::PANEL, ['thesis_id' => $thesisId, 'examiner_id' => $eid, 'role' => 'appointed']);
        if ($p === null || $p['recommendation'] === null || $p['recommendation'] === 'reject') {
            $errors['external_examiner_id'] = 'Choose an appointed examiner who reported in favour (the viva board has the supervisor and at least one external examiner).';
        } else {
            $row['external_examiner_id'] = $eid;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    private function presentViva(array $v, bool $withExaminer): array
    {
        return ['id' => (int) $v['id'], 'thesis_id' => (int) $v['thesis_id'], 'viva_date' => $v['viva_date'], 'mode' => $v['mode'], 'venue' => $v['venue'],
            'external_examiner_id' => $withExaminer ? (int) $v['external_examiner_id'] : null, 'board' => $withExaminer ? $v['board'] : null, 'outcome' => $v['outcome'],
            'minutes_document_id' => self::intOrNull($v['minutes_document_id']), 'remarks' => $v['remarks']];
    }

    // =============================================================== award (U8-Q9)

    /** Filters: status, from, to (notification date), shodhganga_pending. */
    public function awards(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $this->assertStaffLogin($actor);
        $ids = $this->visibleScholarIds($actor);
        $this->model->db->select('w.*, s.scholar_no')->from(UniversityPhdModel::AWARDS . ' w')->join(UniversityPhdModel::SCHOLARS . ' s', 's.id = w.scholar_id')
            ->where('w.fk_branchID', $actor['branch_id']);
        if ($ids !== null) {
            $this->model->db->where($ids === [] ? '1 = 0' : 'w.scholar_id IN (' . implode(',', array_map('intval', $ids)) . ')', null, false);
        }
        if (in_array($filters['status'] ?? null, ['draft', 'in_approval', 'approved', 'rejected'], true)) {
            $this->model->db->where('w.status', $filters['status']);
        }
        if (($d = $this->filterDate($filters['from'] ?? null)) !== null) {
            $this->model->db->where('w.notification_date >=', $d);
        }
        if (($d = $this->filterDate($filters['to'] ?? null)) !== null) {
            $this->model->db->where('w.notification_date <=', $d);
        }
        if (self::flag($filters['shodhganga_pending'] ?? 0) === 1) {
            $this->model->db->where('w.status', 'approved')->where('w.shodhganga_sent_on IS NULL', null, false);
        }

        return array_map([$this, 'presentAward'], $this->model->db->order_by('w.id', 'DESC')->limit(1000)->get()->result_array());
    }

    /** PhD cell: the thesis passed its viva; the award goes to M4 uni_phd_award (Dean Research, CoE, Vice-Chancellor). A returned award is sent again. */
    public function proposeAward(array $actor, int $thesisId): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $t = $this->requireThesis($actor, $thesisId);
        if ($t['status'] !== 'viva_done') {
            throw UniversityException::conflict('The award follows a passed viva.', 'INVALID_STATUS');
        }
        $viva = $this->model->db->where('thesis_id', $thesisId)->where('outcome', 'passed')->order_by('viva_date', 'DESC')->limit(1)->get(UniversityPhdModel::VIVAS)->row_array();
        $id = $this->model->transaction(function () use ($actor, $t, $thesisId, $viva) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $w = $this->model->row(UniversityPhdModel::AWARDS, ['scholar_id' => (int) $t['scholar_id']], true);
            if ($w !== null && !in_array($w['status'], ['draft', 'rejected'], true)) {
                throw UniversityException::conflict('The award is ' . $w['status'] . '.', $w['status'] === 'in_approval' ? 'ALREADY_IN_APPROVAL' : 'INVALID_STATUS');
            }
            if ($w === null) {
                $id = $this->model->insert(UniversityPhdModel::AWARDS, ['fk_branchID' => $actor['branch_id'], 'scholar_id' => (int) $t['scholar_id'], 'thesis_id' => $thesisId,
                    'viva_id' => (int) $viva['id'], 'created_by' => (int) $actor['id']]);
                $w = $this->model->row(UniversityPhdModel::AWARDS, ['id' => $id]);
            } else {
                $id = (int) $w['id'];
                $this->model->update(UniversityPhdModel::AWARDS, ['id' => $id], ['thesis_id' => $thesisId, 'viva_id' => (int) $viva['id']]);
            }
            $this->model->update(UniversityPhdModel::AWARDS, ['id' => $id], ['status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_phd_award', $id, $w['status'] === 'rejected' ? null : self::intOrNull($w['workflow_instance_id']), (int) $t['org_unit_id'],
                $t['scholar_no'] . ' award');
            $this->model->update(UniversityPhdModel::AWARDS, ['id' => $id], ['workflow_instance_id' => $instance]);

            return $id;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'in_approval', 'thesis_id' => $thesisId], 'PhD award sent for approval');

        return $this->award($actor, $id);
    }

    public function award(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);

        return $this->presentAward($this->requireAward($actor, $id));
    }

    /**
     * Approval: notification number and date, provisional certificate number, thesis awarded, scholar awarded; then U11a phd_guided outputs for the staff supervisors,
     * supervisions / RAC / fellowships closed, and U3 passed out.
     */
    public function decideAward(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return;
        }
        $this->model->lockPhdSettings($branchId);
        $w = $this->model->row(UniversityPhdModel::AWARDS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($w === null || $w['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->update(UniversityPhdModel::AWARDS, ['id' => $id], ['status' => $status === 'rejected' ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId]);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $today = ($this->today)();
        $s = $this->model->scholar($branchId, (int) $w['scholar_id'], true);
        $t = $this->model->row(UniversityPhdModel::THESES, ['id' => (int) $w['thesis_id']]);
        $notification = $this->takePhdNo($branchId, 'notification');
        $certificate = $this->takePhdNo($branchId, 'certificate');
        $this->model->update(UniversityPhdModel::AWARDS, ['id' => $id], ['status' => 'approved', 'workflow_instance_id' => $instanceId, 'notification_no' => $notification,
            'notification_date' => $today, 'certificate_no' => $certificate]);
        $this->model->update(UniversityPhdModel::THESES, ['id' => (int) $t['id']], ['status' => 'awarded']);
        $this->model->update(UniversityPhdModel::SCHOLARS, ['id' => (int) $s['id']], ['title' => $t['title']]);
        foreach ($this->model->supervisionsOf((int) $s['id']) as $v) {
            if ($v['staff_id'] === null) {
                continue;
            }
            $outputId = $this->model->insert(UniversityPhdModel::OUTPUTS, ['fk_branchID' => $branchId, 'output_kind' => 'phd_guided', 'title' => mb_substr($s['student_name'] . ': ' . $t['title'], 0, 500),
                'venue' => mb_substr((string) $s['unit_name'], 0, 300), 'published_on' => $today, 'status' => 'verified', 'verified_by' => (int) $actor['id'], 'verified_at' => ($this->now)(),
                'verify_remarks' => mb_substr('Kept by U8 (award ' . $notification . ', ' . ($v['role'] === 'supervisor' ? 'supervisor' : 'co-supervisor') . ')', 0, 500),
                'created_by' => (int) $actor['id']]);
            $this->model->replaceAuthors($outputId, [['staff_id' => (int) $v['staff_id'], 'external_name' => null, 'author_order' => 1, 'author_role' => 'supervisor']]);
        }
        $this->closeScholar($actor, $s, $today, 'PhD awarded (' . $notification . ')');
        $this->setStage($actor, $s, 'awarded', $today, 'awarded', UniversityPhdModel::AWARDS, $id, $notification);
        $this->u3Status($actor, $s, 'passed_out', $today, 'PhD awarded, notification ' . $notification, $notification);
        // U6-Q4: the award enters the U6 register (degree certificate, convocation) without a check of its own.
        if ($this->model->db->table_exists('uni_awd_awards')) {
            require_once __DIR__ . '/UniversityAwardService.php';
            UniversityAwardService::fromPhdAward($branchId, $id, $actor, $this->today, $this->now, $this->audit);
        }
    }

    /** Provisional certificate (PDF) of an approved award. The scholar can download their own. */
    public function certificate(array $actor, int $id, string $universityName): array
    {
        $this->assertPhdReady($actor);
        $w = $this->requireAward($actor, $id);
        if ($w['status'] !== 'approved') {
            throw UniversityException::conflict('The award is not approved yet.', 'NOT_APPROVED');
        }
        $s = $this->model->scholar($actor['branch_id'], (int) $w['scholar_id']);
        $t = $this->model->row(UniversityPhdModel::THESES, ['id' => (int) $w['thesis_id']]);
        $body = '<h2 style="text-align:center">' . self::h($universityName) . '</h2><h3 style="text-align:center">PROVISIONAL CERTIFICATE</h3>'
            . '<p>No. ' . self::h($w['certificate_no']) . ' &nbsp; Date ' . self::h($w['notification_date']) . '</p>'
            . '<p>This is to certify that <b>' . self::h($s['student_name']) . '</b> (Scholar No. ' . self::h($s['scholar_no']) . ', Enrolment No. ' . self::h($s['enrolment_no']) . ') of the '
            . self::h($s['unit_name']) . ' has been awarded the degree of <b>Doctor of Philosophy</b> on the thesis entitled <b>"' . self::h($t['title']) . '"</b>, vide notification No. '
            . self::h($w['notification_no']) . ' dated ' . self::h($w['notification_date']) . '.</p>'
            . '<p>The degree has been awarded in accordance with the provisions of the UGC (Minimum Standards and Procedures for Award of Ph.D. Degree) Regulations, 2022.</p>'
            . '<p>This certificate is issued pending the award of the degree at the convocation.</p><p><br><br>Controller of Examinations &nbsp;&nbsp;&nbsp;&nbsp; Registrar</p>';

        return $this->pdfOf('phd-provisional-' . $w['certificate_no'], $body);
    }

    /** {sent_on, handle?} PhD cell: the e-thesis deposited with INFLIBNET (Shodhganga). */
    public function recordShodhganga(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $this->assertPhdCell($actor);
        $w = $this->requireAward($actor, $id);
        if ($w['status'] !== 'approved') {
            throw UniversityException::conflict('The award is not approved yet.', 'NOT_APPROVED');
        }
        $errors = [];
        $on = $this->date($input['sent_on'] ?? null, 'sent_on', $errors, true, 'Sent on');
        $handle = $this->text($input['handle'] ?? null, 300, 'handle', $errors, false, 'Handle / URL');
        if ($on !== null && $on < (string) $w['notification_date']) {
            $errors['sent_on'] = 'The deposit follows the award.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->update(UniversityPhdModel::AWARDS, ['id' => $id], ['shodhganga_sent_on' => $on, 'shodhganga_handle' => $handle]);
        $this->addPhdEvent($actor, (int) $w['scholar_id'], 'shodhganga', (string) $on, null, null, UniversityPhdModel::AWARDS, $id, $handle);

        return $this->award($actor, $id);
    }

    private function requireAward(array $actor, int $id): array
    {
        $w = $this->model->row(UniversityPhdModel::AWARDS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($w === null) {
            throw UniversityException::notFound('Award not found.');
        }
        $s = $this->requireScholar($actor, (int) $w['scholar_id']);

        return $w + ['scholar_no' => $s['scholar_no']];
    }

    private function presentAward(array $w): array
    {
        $days = (int) $this->phdSettings((int) $w['fk_branchID'])['shodhganga_days'];

        return ['id' => (int) $w['id'], 'scholar_id' => (int) $w['scholar_id'], 'scholar_no' => $w['scholar_no'] ?? null, 'thesis_id' => (int) $w['thesis_id'], 'viva_id' => (int) $w['viva_id'],
            'status' => $w['status'], 'workflow_instance_id' => self::intOrNull($w['workflow_instance_id']), 'notification_no' => $w['notification_no'], 'notification_date' => $w['notification_date'],
            'certificate_no' => $w['certificate_no'], 'shodhganga_sent_on' => $w['shodhganga_sent_on'], 'shodhganga_handle' => $w['shodhganga_handle'],
            'shodhganga_overdue' => $w['status'] === 'approved' && $w['shodhganga_sent_on'] === null && self::addDays((string) $w['notification_date'], $days) < ($this->today)()];
    }

    private function filterDate($v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }
}
