<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPhdSupport.php';
require_once __DIR__ . '/UniversityPhdSetupService.php';

/**
 * Research proposal (U8-Q6, M4 uni_phd_proposal), six-monthly progress
 * reports with the RAC rating (U8-Q7), requests (U8-Q7, M4 uni_phd_request:
 * extension, leave, mode / title change, withdrawal, cancellation) and the
 * pre-submission seminar (U8-Q8).
 *
 * A scholar (student login) drafts and submits; "submitted" means it waits
 * for the supervisor, who forwards it into M4 (students never start an M4
 * approval). The PhD cell, the department's coordinator or a supervisor may
 * also draft and forward directly.
 */
class UniversityPhdProgressService
{
    use UniversityFacultySupport;
    use UniversityResearchSupport;
    use UniversityPhdSupport;

    public const REQUEST_KINDS = UniversityPhdProgressSupportLists::REQUEST_KINDS;
    private const LEAVE_COUNTED = ['maternity_leave', 'child_care_leave'];
    private const LIVE_STAGES = ['coursework', 'proposal', 'research', 'pre_submission', 'submitted', 'under_evaluation', 'viva'];

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private ?UniversityWorkflowService $workflow;
    private $today;
    private $now;
    private ?string $phdRoot = null;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?UniversityWorkflowService $workflow = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityPhd';
    }

    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null, ?callable $audit = null): array
    {
        return [
            'uni_phd_proposal' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, $today, $now))->decideProposal($branchId, $id, $status, $instanceId);
            },
            'uni_phd_request' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now, $audit): void {
                (new self($model, null, $audit, null, $today, $now))->decideRequest($branchId, $id, $status, $instanceId);
            },
        ];
    }

    public static function piResolvers($model): array
    {
        $of = static fn (string $table) => static function (int $branchId, int $id) use ($model, $table): ?array {
            $r = $model->row($table, ['id' => $id, 'fk_branchID' => $branchId]);

            return $r === null ? null : $model->supervisorStaffIds([(int) $r['scholar_id']]);
        };

        return ['uni_phd_proposal' => $of(UniversityPhdModel::PHD_PROPOSALS), 'uni_phd_request' => $of(UniversityPhdModel::REQUESTS)];
    }

    // =============================================================== proposals (U8-Q6)

    /** Filters: scholar_id, status. */
    public function proposals(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $f = $this->scopeFilterOf($actor) + $this->idFilters($filters, ['scholar_id']);
        if (in_array($filters['status'] ?? null, ['draft', 'submitted', 'in_approval', 'approved', 'rejected', 'withdrawn'], true)) {
            $f['status'] = $filters['status'];
        }

        return array_map([$this, 'presentProposal'], $this->model->proposalList($actor['branch_id'], $f));
    }

    public function proposal(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);

        return $this->presentProposal($this->requireRow($actor, UniversityPhdModel::PHD_PROPOSALS, $id, 'Proposal'));
    }

    /** {title, abstract?, synopsis_document_id?} The scholar or a guide, while the scholar is in coursework or proposal stage. */
    public function createProposal(array $actor, int $scholarId, array $input): array
    {
        $this->assertPhdReady($actor);
        $s = $this->requireScholar($actor, $scholarId);
        $this->assertOwnerOrGuide($actor, $s);
        $this->assertStage($s, ['coursework', 'proposal'], 'A research proposal');
        $row = $this->validateProposal($s, $input);
        $id = $this->model->transaction(function () use ($actor, $scholarId, $row) {
            $this->model->lockPhdSettings($actor['branch_id']);
            if ($this->model->db->where('scholar_id', $scholarId)->where_in('status', ['draft', 'submitted', 'in_approval'])->count_all_results(UniversityPhdModel::PHD_PROPOSALS) > 0) {
                throw UniversityException::conflict('The scholar has a proposal in progress; change or withdraw it first.', 'PROPOSAL_OPEN');
            }
            $version = $this->model->maxOf(UniversityPhdModel::PHD_PROPOSALS, 'version', ['scholar_id' => $scholarId]) + 1;

            return $this->model->insert(UniversityPhdModel::PHD_PROPOSALS, $row + ['fk_branchID' => $actor['branch_id'], 'scholar_id' => $scholarId, 'version' => $version,
                'created_by' => (int) $actor['id'], 'created_by_type' => self::actorKind($actor)]);
        });
        $this->log($actor, 'CREATE', $id, [], ['scholar_id' => $scholarId, 'title' => $row['title']], 'PhD proposal drafted');

        return $this->proposal($actor, $id);
    }

    public function updateProposal(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $p = $this->requireRow($actor, UniversityPhdModel::PHD_PROPOSALS, $id, 'Proposal');
        $s = $this->requireScholar($actor, (int) $p['scholar_id']);
        $this->assertOwnerOrGuide($actor, $s);
        $this->assertEditable($actor, $p['status']);
        $row = $this->validateProposal($s, $input + $p);
        $this->model->update(UniversityPhdModel::PHD_PROPOSALS, ['id' => $id], $row);
        $this->log($actor, 'UPDATE', $id, [], ['title' => $row['title']], 'PhD proposal changed');

        return $this->proposal($actor, $id);
    }

    /** The scholar hands the draft to the supervisor. */
    public function submitProposal(array $actor, int $id): array
    {
        return $this->handOver($actor, UniversityPhdModel::PHD_PROPOSALS, $id, 'Proposal', function (array $p) {
            if ($p['synopsis_document_id'] === null) {
                throw UniversityException::validation(['synopsis_document_id' => 'Attach the synopsis before submitting.']);
            }
        }, fn () => $this->proposal($actor, $id));
    }

    /** {rac_meeting_id?, drc_meeting_id?} Supervisor, coordinator or PhD cell: sends the proposal into M4 uni_phd_proposal (stage proposal: coursework cleared). */
    public function forwardProposal(array $actor, int $id, array $input = []): array
    {
        $this->assertPhdReady($actor);
        $p = $this->requireRow($actor, UniversityPhdModel::PHD_PROPOSALS, $id, 'Proposal');
        $s = $this->requireScholar($actor, (int) $p['scholar_id']);
        $this->assertStaffLogin($actor);
        $this->assertCanGuide($actor, $s);
        $this->assertStage($s, ['proposal'], 'Forwarding the proposal (coursework must be cleared)');
        $errors = [];
        $meetings = ['rac_meeting_id' => $this->meetingIn($s, 'rac', $input['rac_meeting_id'] ?? $p['rac_meeting_id'], 'rac_meeting_id', $errors),
            'drc_meeting_id' => $this->meetingIn($s, 'drc', $input['drc_meeting_id'] ?? $p['drc_meeting_id'], 'drc_meeting_id', $errors)];
        if ($p['synopsis_document_id'] === null) {
            $errors['synopsis_document_id'] = 'Attach the synopsis first.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $s, $meetings) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $p = $this->model->row(UniversityPhdModel::PHD_PROPOSALS, ['id' => $id], true);
            if (!in_array($p['status'], ['draft', 'submitted'], true)) {
                throw UniversityException::conflict('Only a draft or submitted proposal can be forwarded.', 'INVALID_STATUS');
            }
            $this->model->update(UniversityPhdModel::PHD_PROPOSALS, ['id' => $id], $meetings + ['status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_phd_proposal', $id, self::intOrNull($p['workflow_instance_id']), (int) $s['org_unit_id'], $s['scholar_no'] . ' proposal v' . $p['version']);
            $this->model->update(UniversityPhdModel::PHD_PROPOSALS, ['id' => $id], ['workflow_instance_id' => $instance]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $p['status']], ['status' => 'in_approval'], 'PhD proposal forwarded');

        return $this->proposal($actor, $id);
    }

    public function withdrawProposal(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $p = $this->requireRow($actor, UniversityPhdModel::PHD_PROPOSALS, $id, 'Proposal');
        $this->assertOwnerOrGuide($actor, $this->requireScholar($actor, (int) $p['scholar_id']));
        if (!in_array($p['status'], ['draft', 'submitted'], true)) {
            throw UniversityException::conflict('Only a draft or submitted proposal can be withdrawn.', 'INVALID_STATUS');
        }
        $this->model->update(UniversityPhdModel::PHD_PROPOSALS, ['id' => $id], ['status' => 'withdrawn']);

        return $this->proposal($actor, $id);
    }

    /** Approval sets the title and the registration date and moves the scholar to research; a return gives back the draft. */
    public function decideProposal(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return;
        }
        $this->model->lockPhdSettings($branchId);
        $p = $this->model->row(UniversityPhdModel::PHD_PROPOSALS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($p === null || $p['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->update(UniversityPhdModel::PHD_PROPOSALS, ['id' => $id], ['workflow_instance_id' => $instanceId, 'status' => $status === 'rejected' ? 'rejected' : 'draft']
                + ($status === 'rejected' ? ['decided_on' => ($this->today)()] : []));

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $today = ($this->today)();
        $this->model->update(UniversityPhdModel::PHD_PROPOSALS, ['id' => $id], ['status' => 'approved', 'decided_on' => $today, 'workflow_instance_id' => $instanceId]);
        $s = $this->model->scholar($branchId, (int) $p['scholar_id'], true);
        $this->model->update(UniversityPhdModel::SCHOLARS, ['id' => (int) $s['id']], ['title' => $p['title'], 'title_approved_on' => $today, 'registration_date' => $s['registration_date'] ?? $today]);
        if ($s['stage'] === 'proposal') {
            $this->setStage($actor, $s, 'research', $today, 'proposal_approved', UniversityPhdModel::PHD_PROPOSALS, $id, $p['title']);
        } else {
            $this->addPhdEvent($actor, (int) $s['id'], 'proposal_approved', $today, null, null, UniversityPhdModel::PHD_PROPOSALS, $id, $p['title']);
        }
    }

    private function validateProposal(array $s, array $input): array
    {
        $errors = [];
        $row = ['title' => $this->text($input['title'] ?? null, 500, 'title', $errors, true, 'Title'),
            'abstract' => is_scalar($input['abstract'] ?? null) && trim((string) $input['abstract']) !== '' ? mb_substr(trim((string) $input['abstract']), 0, 20000) : null,
            'synopsis_document_id' => $this->scholarDocIn($s, $input['synopsis_document_id'] ?? null, 'synopsis_document_id', $errors, false, 'Synopsis')];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    private function presentProposal(array $p): array
    {
        return ['id' => (int) $p['id'], 'scholar_id' => (int) $p['scholar_id'], 'scholar_no' => $p['scholar_no'] ?? null, 'student_name' => $p['student_name'] ?? null, 'version' => (int) $p['version'],
            'title' => $p['title'], 'abstract' => $p['abstract'], 'synopsis_document_id' => self::intOrNull($p['synopsis_document_id']), 'status' => $p['status'],
            'rac_meeting_id' => self::intOrNull($p['rac_meeting_id']), 'drc_meeting_id' => self::intOrNull($p['drc_meeting_id']), 'workflow_instance_id' => self::intOrNull($p['workflow_instance_id']),
            'decided_on' => $p['decided_on'], 'created_by_type' => $p['created_by_type'], 'created_at' => $p['created_at']];
    }

    // =============================================================== progress reports (U8-Q7)

    /** Filters: scholar_id, status, rating. */
    public function progressReports(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $f = $this->scopeFilterOf($actor) + $this->idFilters($filters, ['scholar_id']);
        if (in_array($filters['status'] ?? null, ['draft', 'submitted', 'reviewed', 'rated'], true)) {
            $f['status'] = $filters['status'];
        }
        if (in_array($filters['rating'] ?? null, ['satisfactory', 'not_satisfactory'], true)) {
            $f['rating'] = $filters['rating'];
        }

        return array_map([$this, 'presentProgress'], $this->model->progressList($actor['branch_id'], $f));
    }

    public function progressReport(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);

        return $this->presentProgress($this->requireRow($actor, UniversityPhdModel::PROGRESS, $id, 'Progress report'));
    }

    /** {period_from?, period_to?, report_text?, document_id?} The scholar or a guide; the period defaults to the next one after the last report. */
    public function createProgress(array $actor, int $scholarId, array $input): array
    {
        $this->assertPhdReady($actor);
        $s = $this->requireScholar($actor, $scholarId);
        $this->assertOwnerOrGuide($actor, $s);
        $this->assertStage($s, ['proposal', 'research', 'pre_submission', 'submitted'], 'A progress report');
        $settings = $this->phdSettings($actor['branch_id']);
        $last = $this->model->db->select('MAX(period_to) AS d', false)->where('scholar_id', $scholarId)->get(UniversityPhdModel::PROGRESS)->row_array()['d'] ?? null;
        $defFrom = $last === null ? ($s['registration_date'] ?? $s['admission_date']) : self::addDays((string) $last, 1);
        $errors = [];
        $from = $this->date($input['period_from'] ?? $defFrom, 'period_from', $errors, true, 'Period from');
        $to = $this->date($input['period_to'] ?? ($from === null ? null : self::addDays(self::addMonths($from, (int) $settings['progress_months']), -1)), 'period_to', $errors, true, 'Period to');
        if ($from !== null && $to !== null && $to < $from) {
            $errors['period_to'] = 'Period to must be after period from.';
        }
        if ($last !== null && $from !== null && $from <= $last) {
            $errors['period_from'] = 'A report covers up to ' . $last . ' already.';
        }
        $row = ['period_from' => $from, 'period_to' => $to, 'report_text' => is_scalar($input['report_text'] ?? null) && trim((string) $input['report_text']) !== ''
            ? mb_substr(trim((string) $input['report_text']), 0, 20000) : null,
            'document_id' => $this->scholarDocIn($s, $input['document_id'] ?? null, 'document_id', $errors, false, 'Report file')];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $scholarId, $row) {
            $this->model->lockPhdSettings($actor['branch_id']);
            if ($this->model->row(UniversityPhdModel::PROGRESS, ['scholar_id' => $scholarId, 'period_from' => $row['period_from']]) !== null) {
                throw UniversityException::conflict('A report for this period exists.', 'DUPLICATE');
            }

            return $this->model->insert(UniversityPhdModel::PROGRESS, $row + ['fk_branchID' => $actor['branch_id'], 'scholar_id' => $scholarId, 'created_by' => (int) $actor['id'],
                'created_by_type' => self::actorKind($actor)]);
        });

        return $this->progressReport($actor, $id);
    }

    public function updateProgress(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $r = $this->requireRow($actor, UniversityPhdModel::PROGRESS, $id, 'Progress report');
        $s = $this->requireScholar($actor, (int) $r['scholar_id']);
        $this->assertOwnerOrGuide($actor, $s);
        $this->assertEditable($actor, $r['status']);
        $errors = [];
        $row = [];
        if (array_key_exists('report_text', $input)) {
            $row['report_text'] = is_scalar($input['report_text']) && trim((string) $input['report_text']) !== '' ? mb_substr(trim((string) $input['report_text']), 0, 20000) : null;
        }
        if (array_key_exists('document_id', $input)) {
            $row['document_id'] = $this->scholarDocIn($s, $input['document_id'], 'document_id', $errors, false, 'Report file');
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($row !== []) {
            $this->model->update(UniversityPhdModel::PROGRESS, ['id' => $id], $row);
        }

        return $this->progressReport($actor, $id);
    }

    public function submitProgress(array $actor, int $id): array
    {
        return $this->handOver($actor, UniversityPhdModel::PROGRESS, $id, 'Progress report', function (array $r) {
            if ($r['report_text'] === null && $r['document_id'] === null) {
                throw UniversityException::validation(['report_text' => 'Write the report or attach it.']);
            }
        }, fn () => $this->progressReport($actor, $id), ['submitted_at' => ($this->now)()]);
    }

    /** {remarks} The supervisor (or PhD cell / coordinator) reviews a submitted report. */
    public function reviewProgress(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $r = $this->requireRow($actor, UniversityPhdModel::PROGRESS, $id, 'Progress report');
        $s = $this->requireScholar($actor, (int) $r['scholar_id']);
        $this->assertStaffLogin($actor);
        $this->assertCanGuide($actor, $s);
        if ($r['status'] !== 'submitted') {
            throw UniversityException::conflict('Only a submitted report can be reviewed.', 'INVALID_STATUS');
        }
        $errors = [];
        $remarks = $this->text($input['remarks'] ?? null, 1000, 'remarks', $errors, true, 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->update(UniversityPhdModel::PROGRESS, ['id' => $id], ['status' => 'reviewed', 'supervisor_remarks' => $remarks, 'reviewed_by' => (int) $actor['id'], 'reviewed_at' => ($this->now)()]);

        return $this->progressReport($actor, $id);
    }

    /**
     * {rating: satisfactory | not_satisfactory, recommendation?: continue | upgrade_fellowship | warning | cancellation, rac_meeting_id?} The RAC's rating, recorded by the
     * supervisor, the coordinator or the PhD cell. Two consecutive not-satisfactory ratings flag the scholar for the DRC (nothing is cancelled automatically).
     */
    public function rateProgress(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $r = $this->requireRow($actor, UniversityPhdModel::PROGRESS, $id, 'Progress report');
        $s = $this->requireScholar($actor, (int) $r['scholar_id']);
        $this->assertStaffLogin($actor);
        $this->assertCanGuide($actor, $s);
        if (!in_array($r['status'], ['submitted', 'reviewed'], true)) {
            throw UniversityException::conflict('Only a submitted or reviewed report can be rated.', 'INVALID_STATUS');
        }
        $errors = [];
        $rating = $this->choice($input['rating'] ?? null, ['satisfactory', 'not_satisfactory'], 'rating', $errors, null, 'Rating');
        $rec = $this->choice($input['recommendation'] ?? ($rating === 'satisfactory' ? 'continue' : 'warning'), ['continue', 'upgrade_fellowship', 'warning', 'cancellation'],
            'recommendation', $errors, null, 'Recommendation');
        $meeting = $this->meetingIn($s, 'rac', $input['rac_meeting_id'] ?? null, 'rac_meeting_id', $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $flagged = $this->model->transaction(function () use ($actor, $id, $s, $r, $rating, $rec, $meeting) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $this->model->update(UniversityPhdModel::PROGRESS, ['id' => $id], ['status' => 'rated', 'rating' => $rating, 'recommendation' => $rec, 'rac_meeting_id' => $meeting,
                'rated_by' => (int) $actor['id'], 'rated_at' => ($this->now)()]);
            $this->addPhdEvent($actor, (int) $s['id'], 'progress_rated', ($this->today)(), null, null, UniversityPhdModel::PROGRESS, $id,
                $r['period_from'] . ' to ' . $r['period_to'] . ': ' . str_replace('_', ' ', (string) $rating) . ', ' . str_replace('_', ' ', (string) $rec));
            if ($rating === 'not_satisfactory' && $this->model->twoUnsatisfactory((int) $s['id'])) {
                $this->model->update(UniversityPhdModel::SCHOLARS, ['id' => (int) $s['id']], ['flagged' => 1, 'flag_reason' => 'Two consecutive progress reports not satisfactory']);
                $this->addPhdEvent($actor, (int) $s['id'], 'flagged', ($this->today)(), null, null, null, null, 'Two consecutive progress reports not satisfactory: for the DRC');

                return true;
            }

            return false;
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $r['status']], ['rating' => $rating, 'recommendation' => $rec], 'PhD progress rated');

        return $this->progressReport($actor, $id) + ['scholar_flagged' => $flagged];
    }

    private function presentProgress(array $r): array
    {
        return ['id' => (int) $r['id'], 'scholar_id' => (int) $r['scholar_id'], 'scholar_no' => $r['scholar_no'] ?? null, 'student_name' => $r['student_name'] ?? null,
            'period_from' => $r['period_from'], 'period_to' => $r['period_to'], 'report_text' => $r['report_text'], 'document_id' => self::intOrNull($r['document_id']), 'status' => $r['status'],
            'submitted_at' => $r['submitted_at'], 'supervisor_remarks' => $r['supervisor_remarks'], 'reviewed_by' => self::intOrNull($r['reviewed_by']), 'reviewed_at' => $r['reviewed_at'],
            'rac_meeting_id' => self::intOrNull($r['rac_meeting_id']), 'rating' => $r['rating'], 'recommendation' => $r['recommendation'], 'rated_at' => $r['rated_at']];
    }

    // =============================================================== requests (U8-Q7)

    /** Filters: scholar_id, status, kind. */
    public function requests(array $actor, array $filters = []): array
    {
        $this->assertPhdReady($actor);
        $f = $this->scopeFilterOf($actor) + $this->idFilters($filters, ['scholar_id']);
        if (in_array($filters['status'] ?? null, ['draft', 'submitted', 'in_approval', 'approved', 'rejected', 'cancelled'], true)) {
            $f['status'] = $filters['status'];
        }
        if (in_array($filters['kind'] ?? null, self::REQUEST_KINDS, true)) {
            $f['kind'] = $filters['kind'];
        }

        return array_map([$this, 'presentRequest'], $this->model->requestList($actor['branch_id'], $f));
    }

    public function request(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);

        return $this->presentRequest($this->requireRow($actor, UniversityPhdModel::REQUESTS, $id, 'Request'));
    }

    /**
     * {kind, reason, from_date?, to_date? (leave), months? (extension), new_mode? + employer? (mode change), new_title? (title change), document_id?}
     * The scholar or a guide; a cancellation only by the PhD cell or the coordinator (DRC decision).
     */
    public function createRequest(array $actor, int $scholarId, array $input): array
    {
        $this->assertPhdReady($actor);
        $s = $this->requireScholar($actor, $scholarId);
        $this->assertOwnerOrGuide($actor, $s);
        $this->assertStage($s, self::LIVE_STAGES, 'A request');
        $row = $this->validateRequest($actor, $s, $input);
        $id = $this->model->insert(UniversityPhdModel::REQUESTS, $row + ['fk_branchID' => $actor['branch_id'], 'scholar_id' => $scholarId, 'created_by' => (int) $actor['id'],
            'created_by_type' => self::actorKind($actor)]);
        $this->log($actor, 'CREATE', $id, [], $row, 'PhD request drafted');

        return $this->request($actor, $id);
    }

    public function updateRequest(array $actor, int $id, array $input): array
    {
        $this->assertPhdReady($actor);
        $r = $this->requireRow($actor, UniversityPhdModel::REQUESTS, $id, 'Request');
        $s = $this->requireScholar($actor, (int) $r['scholar_id']);
        $this->assertOwnerOrGuide($actor, $s);
        $this->assertEditable($actor, $r['status']);
        $row = $this->validateRequest($actor, $s, $input + $r, $id);
        $this->model->update(UniversityPhdModel::REQUESTS, ['id' => $id], $row);

        return $this->request($actor, $id);
    }

    public function submitRequest(array $actor, int $id): array
    {
        return $this->handOver($actor, UniversityPhdModel::REQUESTS, $id, 'Request', static function () {
        }, fn () => $this->request($actor, $id));
    }

    /** Supervisor, coordinator or PhD cell: sends the request into M4 uni_phd_request. */
    public function forwardRequest(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $r = $this->requireRow($actor, UniversityPhdModel::REQUESTS, $id, 'Request');
        $s = $this->requireScholar($actor, (int) $r['scholar_id']);
        $this->assertStaffLogin($actor);
        $this->assertCanGuide($actor, $s);
        $this->assertStage($s, self::LIVE_STAGES, 'A request');
        $this->model->transaction(function () use ($actor, $id, $s) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $r = $this->model->row(UniversityPhdModel::REQUESTS, ['id' => $id], true);
            if (!in_array($r['status'], ['draft', 'submitted'], true)) {
                throw UniversityException::conflict('Only a draft or submitted request can be forwarded.', 'INVALID_STATUS');
            }
            if ($this->model->db->where('scholar_id', (int) $s['id'])->where('kind', $r['kind'])->where('status', 'in_approval')->count_all_results(UniversityPhdModel::REQUESTS) > 0) {
                throw UniversityException::conflict('A request of this kind is already in approval.', 'ALREADY_IN_APPROVAL');
            }
            $this->model->update(UniversityPhdModel::REQUESTS, ['id' => $id], ['status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_phd_request', $id, self::intOrNull($r['workflow_instance_id']), (int) $s['org_unit_id'],
                $s['scholar_no'] . ' ' . str_replace('_', ' ', $r['kind']));
            $this->model->update(UniversityPhdModel::REQUESTS, ['id' => $id], ['workflow_instance_id' => $instance]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => $r['status']], ['status' => 'in_approval'], 'PhD request forwarded');

        return $this->request($actor, $id);
    }

    public function cancelRequest(array $actor, int $id): array
    {
        $this->assertPhdReady($actor);
        $r = $this->requireRow($actor, UniversityPhdModel::REQUESTS, $id, 'Request');
        $this->assertOwnerOrGuide($actor, $this->requireScholar($actor, (int) $r['scholar_id']));
        if (!in_array($r['status'], ['draft', 'submitted'], true)) {
            throw UniversityException::conflict('Only a draft or submitted request can be cancelled.', 'INVALID_STATUS');
        }
        $this->model->update(UniversityPhdModel::REQUESTS, ['id' => $id], ['status' => 'cancelled']);

        return $this->request($actor, $id);
    }

    /**
     * Approval applies the request: extension and maternity / child-care leave move the maximum date; mode and title change the record; withdrawal and cancellation
     * close the scholar (U3 dropped / cancelled, supervisions, RAC, fellowships and their M13 engagements end).
     */
    public function decideRequest(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return;
        }
        $settings = $this->model->lockPhdSettings($branchId) + self::$PHD_DEFAULTS;
        $r = $this->model->row(UniversityPhdModel::REQUESTS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($r === null || $r['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->update(UniversityPhdModel::REQUESTS, ['id' => $id], ['workflow_instance_id' => $instanceId, 'status' => $status === 'rejected' ? 'rejected' : 'draft']);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $today = ($this->today)();
        $s = $this->model->scholar($branchId, (int) $r['scholar_id'], true);
        $effect = 'recorded';
        switch ($r['kind']) {
            case 'extension':
                $this->model->update(UniversityPhdModel::SCHOLARS, ['id' => (int) $s['id']], ['extension_months' => (int) $s['extension_months'] + (int) $r['months']]);
                $this->refreshLimits((int) $s['id']);
                $effect = 'maximum date now ' . $this->model->row(UniversityPhdModel::SCHOLARS, ['id' => (int) $s['id']])['max_date'];
                break;
            case 'maternity_leave':
            case 'child_care_leave':
                $days = self::daysBetween((string) $r['from_date'], (string) $r['to_date']) + 1;
                $this->model->update(UniversityPhdModel::SCHOLARS, ['id' => (int) $s['id']], ['leave_days' => min((int) $settings['leave_days_max'], (int) $s['leave_days'] + $days)]);
                $this->refreshLimits((int) $s['id']);
                $effect = $days . ' day(s); maximum date now ' . $this->model->row(UniversityPhdModel::SCHOLARS, ['id' => (int) $s['id']])['max_date'];
                break;
            case 'mode_change':
                $this->model->update(UniversityPhdModel::SCHOLARS, ['id' => (int) $s['id']], ['mode' => $r['new_mode'], 'employer' => $r['new_mode'] === 'part_time' ? $r['employer'] : null]);
                $effect = 'mode ' . str_replace('_', '-', (string) $r['new_mode']);
                break;
            case 'title_change':
                $this->model->update(UniversityPhdModel::SCHOLARS, ['id' => (int) $s['id']], ['title' => $r['new_title'], 'title_approved_on' => $today]);
                $effect = 'title changed';
                break;
            case 'withdrawal':
            case 'cancellation':
                $to = $r['kind'] === 'withdrawal' ? 'withdrawn' : 'cancelled';
                $this->closeScholar($actor, $s, $today, ucfirst($r['kind']) . ' approved');
                $this->setStage($actor, $s, $to, $today, $r['kind'] . '_approved', UniversityPhdModel::REQUESTS, $id, $r['reason']);
                $this->u3Status($actor, $s, $r['kind'] === 'withdrawal' ? 'dropped' : 'cancelled', $today, ucfirst($r['kind']) . ': ' . $r['reason']);
                $effect = 'scholar ' . $to;
                break;
        }
        if (!in_array($r['kind'], ['withdrawal', 'cancellation'], true)) {
            $this->addPhdEvent($actor, (int) $s['id'], $r['kind'] . '_approved', $today, null, null, UniversityPhdModel::REQUESTS, $id, $effect);
        }
        $this->model->update(UniversityPhdModel::REQUESTS, ['id' => $id], ['status' => 'approved', 'workflow_instance_id' => $instanceId, 'applied_effect' => mb_substr($effect, 0, 300)]);
    }

    private function validateRequest(array $actor, array $s, array $input, int $exceptId = 0): array
    {
        $settings = $this->phdSettings($actor['branch_id']);
        $errors = [];
        $kind = $this->choice($input['kind'] ?? null, self::REQUEST_KINDS, 'kind', $errors, null, 'Kind');
        $row = ['kind' => $kind, 'from_date' => null, 'to_date' => null, 'months' => null, 'new_mode' => null, 'employer' => null, 'new_title' => null,
            'reason' => $this->text($input['reason'] ?? null, 1000, 'reason', $errors, true, 'Reason'),
            'document_id' => $this->scholarDocIn($s, $input['document_id'] ?? null, 'document_id', $errors, false, 'Document')];
        if ($kind === 'cancellation' && !$this->isPhdCell($actor) && !$this->isCoordinatorOf($actor, (int) $s['org_unit_id'])) {
            throw new UniversityException(403, 'A cancellation is raised by the PhD cell or the department\'s PhD coordinator (DRC decision).', 'FORBIDDEN');
        }
        if ($kind === 'extension') {
            $left = (int) $settings['extension_years'] * 12 - (int) $s['extension_months'];
            $row['months'] = $this->intIn($input['months'] ?? null, 1, max(1, $left), 'months', $errors, 'Months');
            if ($left <= 0) {
                $errors['months'] = 'The scholar has used the whole extension (' . $settings['extension_years'] . ' years).';
            }
        } elseif ($kind !== null && str_ends_with($kind, '_leave')) {
            $row['from_date'] = $this->date($input['from_date'] ?? null, 'from_date', $errors, true, 'From date');
            $row['to_date'] = $this->date($input['to_date'] ?? null, 'to_date', $errors, true, 'To date');
            if ($row['from_date'] !== null && $row['to_date'] !== null) {
                if ($row['to_date'] < $row['from_date']) {
                    $errors['to_date'] = 'To date must be on or after from date.';
                } elseif (in_array($kind, self::LEAVE_COUNTED, true)) {
                    $days = self::daysBetween($row['from_date'], $row['to_date']) + 1;
                    $pending = (int) ($this->model->db->select('COALESCE(SUM(DATEDIFF(to_date, from_date) + 1), 0) AS d', false)->where('scholar_id', (int) $s['id'])
                        ->where_in('kind', self::LEAVE_COUNTED)->where_in('status', ['submitted', 'in_approval'])->where('id <>', $exceptId)->get(UniversityPhdModel::REQUESTS)->row_array()['d']);
                    if ((int) $s['leave_days'] + $pending + $days > (int) $settings['leave_days_max']) {
                        $errors['to_date'] = 'Maternity / child-care leave is limited to ' . $settings['leave_days_max'] . ' days in the PhD (used ' . $s['leave_days']
                            . ($pending > 0 ? ', ' . $pending . ' asked' : '') . ').';
                    }
                }
            }
        } elseif ($kind === 'mode_change') {
            $row['new_mode'] = $this->choice($input['new_mode'] ?? null, ['full_time', 'part_time'], 'new_mode', $errors, null, 'New mode');
            $row['employer'] = $this->text($input['employer'] ?? null, 200, 'employer', $errors, $row['new_mode'] === 'part_time', 'Employer');
            if ($row['new_mode'] !== null && $row['new_mode'] === $s['mode']) {
                $errors['new_mode'] = 'The scholar is already ' . str_replace('_', '-', $s['mode']) . '.';
            }
            if ($row['new_mode'] === 'part_time' && $row['document_id'] === null) {
                $errors['document_id'] = 'Attach the employer\'s NOC.';
            }
        } elseif ($kind === 'title_change') {
            $row['new_title'] = $this->text($input['new_title'] ?? null, 500, 'new_title', $errors, true, 'New title');
            if ($s['title'] === null) {
                $errors['kind'] = 'The scholar has no approved title yet; use the research proposal.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    private function presentRequest(array $r): array
    {
        return ['id' => (int) $r['id'], 'scholar_id' => (int) $r['scholar_id'], 'scholar_no' => $r['scholar_no'] ?? null, 'student_name' => $r['student_name'] ?? null, 'kind' => $r['kind'],
            'from_date' => $r['from_date'], 'to_date' => $r['to_date'], 'months' => self::intOrNull($r['months']), 'new_mode' => $r['new_mode'], 'employer' => $r['employer'],
            'new_title' => $r['new_title'], 'reason' => $r['reason'], 'document_id' => self::intOrNull($r['document_id']), 'status' => $r['status'],
            'workflow_instance_id' => self::intOrNull($r['workflow_instance_id']), 'applied_effect' => $r['applied_effect'], 'created_by_type' => $r['created_by_type'], 'created_at' => $r['created_at']];
    }

    // =============================================================== pre-submission seminar (U8-Q8)

    public function seminars(array $actor, int $scholarId): array
    {
        $this->assertPhdReady($actor);
        $this->requireScholar($actor, $scholarId);

        return array_map(static fn ($m) => ['id' => (int) $m['id'], 'seminar_date' => $m['seminar_date'], 'venue' => $m['venue'], 'attendees' => self::intOrNull($m['attendees']),
            'outcome' => $m['outcome'], 'rac_meeting_id' => self::intOrNull($m['rac_meeting_id']), 'document_id' => self::intOrNull($m['document_id']), 'remarks' => $m['remarks']],
            $this->model->rows(UniversityPhdModel::SEMINARS, ['scholar_id' => $scholarId], 'seminar_date ASC'));
    }

    /** {seminar_date, outcome: go_ahead | revise, venue?, attendees?, rac_meeting_id?, document_id?, remarks?} Supervisor, coordinator or PhD cell; go_ahead moves the scholar to pre_submission. */
    public function recordSeminar(array $actor, int $scholarId, array $input): array
    {
        $this->assertPhdReady($actor);
        $s = $this->requireScholar($actor, $scholarId);
        $this->assertStaffLogin($actor);
        $this->assertCanGuide($actor, $s);
        $this->assertStage($s, ['research', 'pre_submission'], 'The pre-submission seminar');
        $errors = [];
        $row = ['seminar_date' => $this->date($input['seminar_date'] ?? null, 'seminar_date', $errors, true, 'Seminar date'),
            'venue' => $this->text($input['venue'] ?? null, 200, 'venue', $errors, false, 'Venue'),
            'attendees' => ($input['attendees'] ?? null) === null || $input['attendees'] === '' ? null : $this->intIn($input['attendees'], 0, 5000, 'attendees', $errors, 'Attendees'),
            'outcome' => $this->choice($input['outcome'] ?? null, ['go_ahead', 'revise'], 'outcome', $errors, null, 'Outcome'),
            'rac_meeting_id' => $this->meetingIn($s, 'rac', $input['rac_meeting_id'] ?? null, 'rac_meeting_id', $errors),
            'document_id' => $this->scholarDocIn($s, $input['document_id'] ?? null, 'document_id', $errors, false, 'Document'),
            'remarks' => $this->text($input['remarks'] ?? null, 1000, 'remarks', $errors, false, 'Remarks')];
        if ($row['seminar_date'] !== null && $row['seminar_date'] > ($this->today)()) {
            $errors['seminar_date'] = 'Record a seminar that has taken place.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $scholarId, $row) {
            $this->model->lockPhdSettings($actor['branch_id']);
            $s = $this->model->scholar($actor['branch_id'], $scholarId, true);
            $id = $this->model->insert(UniversityPhdModel::SEMINARS, $row + ['fk_branchID' => $actor['branch_id'], 'scholar_id' => $scholarId, 'created_by' => (int) $actor['id']]);
            if ($row['outcome'] === 'go_ahead' && $s['stage'] === 'research') {
                $this->setStage($actor, $s, 'pre_submission', $row['seminar_date'], 'pre_submission_seminar', UniversityPhdModel::SEMINARS, $id, 'Go-ahead to submit');
            } else {
                $this->addPhdEvent($actor, $scholarId, 'pre_submission_seminar', $row['seminar_date'], null, null, UniversityPhdModel::SEMINARS, $id, str_replace('_', ' ', (string) $row['outcome']));
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['scholar_id' => $scholarId], 'PhD pre-submission seminar');

        return $this->seminars($actor, $scholarId);
    }

    // =============================================================== helpers

    private function idFilters(array $filters, array $keys): array
    {
        $f = [];
        foreach ($keys as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $f[$k] = $v;
            }
        }

        return $f;
    }

    private function requireRow(array $actor, string $table, int $id, string $label): array
    {
        $r = $this->model->row($table, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($r === null) {
            throw UniversityException::notFound($label . ' not found.');
        }
        $s = $this->requireScholar($actor, (int) $r['scholar_id']);

        return $r + ['scholar_no' => $s['scholar_no'], 'student_name' => $s['student_name']];
    }

    /** A scholar edits a draft; a guide edits a draft or a submitted one. */
    private function assertEditable(array $actor, string $status): void
    {
        if ($status === 'draft' || ($status === 'submitted' && !self::isStudent($actor))) {
            return;
        }
        throw UniversityException::conflict('It can be changed only as a draft' . (self::isStudent($actor) ? '' : ' or while with the supervisor') . '.', 'INVALID_STATUS');
    }

    /** Draft -> submitted (with the supervisor), by the scholar or a guide. */
    private function handOver(array $actor, string $table, int $id, string $label, callable $precheck, callable $present, array $extra = []): array
    {
        $this->assertPhdReady($actor);
        $r = $this->requireRow($actor, $table, $id, $label);
        $this->assertOwnerOrGuide($actor, $this->requireScholar($actor, (int) $r['scholar_id']));
        if ($r['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft can be submitted.', 'INVALID_STATUS');
        }
        $precheck($r);
        $this->model->update($table, ['id' => $id], ['status' => 'submitted'] + $extra);
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'submitted'], $label . ' submitted to the supervisor');

        return $present();
    }

    /** A meeting of the scholar's RAC or of the DRC of the scholar's department, or null. */
    private function meetingIn(array $s, string $body, $value, string $field, array &$errors): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $m = ($id = self::id($value)) === null ? null : $this->model->row(UniversityPhdModel::MEETINGS, ['id' => $id, 'fk_branchID' => (int) $s['fk_branchID'], 'body' => $body]);
        $ok = $m !== null && ($body === 'rac' ? (int) $m['scholar_id'] === (int) $s['id']
            : (int) ($this->model->row(UniversityPhdModel::DRCS, ['id' => (int) $m['drc_id']])['org_unit_id'] ?? 0) === (int) $s['org_unit_id']);
        if (!$ok) {
            $errors[$field] = 'Choose a ' . strtoupper($body) . ' meeting of this scholar' . ($body === 'drc' ? '\'s department' : '') . '.';

            return null;
        }

        return (int) $m['id'];
    }
}
