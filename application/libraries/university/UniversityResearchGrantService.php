<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityResearchSupport.php';

/**
 * M13 proposals, sponsored projects and their changes (M13-Q2, Q3, Q4, Q7, Q10).
 *
 * - Proposal (PI or research cell): agency, scheme, investigators, amount by
 *   agency head and year -> M4 uni_rsh_proposal; approval forwards it with a
 *   numbered forwarding letter (PDF). The result (sanctioned, declined,
 *   withdrawn) is recorded; a sanctioned proposal pre-fills the project.
 * - Project (research cell): registered in M13 and written to the M5 master
 *   uni_fin_projects in one transaction (or an existing M5 project of type
 *   research / grant is adopted). Heads per project year; while nothing is
 *   received or spent the heads can be replaced, afterwards only revisions
 *   change them. M13 keeps a verified U11a output (research_project) for the
 *   staff investigators.
 * - Revision -> M4 uni_rsh_revision: re-appropriation (sums to 0; a head may
 *   grow by the free % of its original sanction without the agency letter),
 *   additional grant, cut (never below spent + committed), no-cost extension,
 *   PI change. Applied when approved.
 * - Clearances (ethics, animal ethics, biosafety) and documents.
 */
class UniversityResearchGrantService
{
    use UniversityFacultySupport;
    use UniversityResearchSupport;

    public const PROPOSAL_STATUSES = ['draft', 'in_approval', 'forwarded', 'rejected', 'sanctioned', 'declined', 'withdrawn'];
    public const REVISION_KINDS = ['reappropriation', 'additional_grant', 'cut', 'extension', 'pi_change'];
    public const CLEARANCE_KINDS = ['human_ethics', 'animal_ethics', 'biosafety', 'other'];

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private ?UniversityWorkflowService $workflow;
    private $today;
    private $now;
    private ?string $fileRoot;
    private $pdf;
    private $finance = null;
    private $poster = null;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?UniversityWorkflowService $workflow = null, ?callable $today = null, ?callable $now = null,
        ?string $fileRoot = null, $pdf = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->fileRoot = $fileRoot;
        $this->pdf = $pdf;
        $this->auditModule = 'UniversityResearch';
    }

    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_rsh_proposal' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, $today, $now))->decideProposal($branchId, $id, $status, $instanceId);
            },
            'uni_rsh_revision' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, $today, $now))->decideRevision($branchId, $id, $status, $instanceId);
            },
        ];
    }

    /** PIs of the project a revision belongs to; the proposal's PI (M4 approver type project_pi). */
    public static function piResolvers($model): array
    {
        return [
            'uni_rsh_proposal' => static function (int $branchId, int $id) use ($model): ?array {
                $p = $model->row(UniversityResearchModel::PROPOSALS, ['id' => $id, 'fk_branchID' => $branchId]);

                return $p === null ? null : [(int) $p['pi_staff_id']];
            },
            'uni_rsh_revision' => static function (int $branchId, int $id) use ($model): ?array {
                $r = $model->row(UniversityResearchModel::REVISIONS, ['id' => $id, 'fk_branchID' => $branchId]);

                return $r === null ? null : $model->projectPis([(int) $r['project_id']]);
            },
        ];
    }

    // =============================================================== proposals

    /** Filters: status, agency_id, org_unit_id. */
    public function proposals(array $actor, array $filters = []): array
    {
        $this->assertRshReady($actor);
        $f = $this->proposalScope($actor);
        if (in_array($filters['status'] ?? null, self::PROPOSAL_STATUSES, true)) {
            $f['status'] = $filters['status'];
        }
        foreach (['agency_id', 'org_unit_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $f[$k] = $v;
            }
        }

        return array_map(fn ($p) => $this->presentProposal($p, false), $this->model->proposals($actor['branch_id'], $f));
    }

    public function proposal(array $actor, int $id): array
    {
        $this->assertRshReady($actor);

        return $this->presentProposal($this->requireProposal($actor, $id), true);
    }

    /**
     * {title, agency_id, scheme?, call_ref?, project_type?, org_unit_id, pi_staff_id?, duration_months, needs_clearance?, summary?,
     *  co_investigators?: [{staff_id | external_name, external_affiliation?}], heads: [{head_type_id, year_no, amount}]}
     * A staff member is the PI of their own proposal; the research cell may enter one for any PI.
     */
    public function createProposal(array $actor, array $input): array
    {
        $this->assertRshReady($actor);
        [$row, $people, $heads] = $this->validateProposal($actor, $input, null);
        $id = $this->model->transaction(function () use ($actor, $row, $people, $heads) {
            $this->model->lockRshSettings($actor['branch_id']);
            $id = $this->model->insert(UniversityResearchModel::PROPOSALS, $row + ['fk_branchID' => $actor['branch_id'], 'proposal_no' => $this->takeNo($actor['branch_id'], 'proposal'),
                'created_by' => (int) $actor['id']]);
            $this->replaceProposalChildren($id, $people, $heads);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'Research proposal drafted');

        return $this->proposal($actor, $id);
    }

    public function updateProposal(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $old = $this->requireProposal($actor, $id);
        $this->assertProposalEditor($actor, $old);
        if ($old['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft proposal can be changed.', 'INVALID_STATUS');
        }
        $keep = array_intersect_key($old, array_flip(['title', 'agency_id', 'scheme', 'call_ref', 'project_type', 'org_unit_id', 'pi_staff_id', 'duration_months', 'needs_clearance', 'summary']));
        if (!array_key_exists('co_investigators', $input)) {
            $input['co_investigators'] = array_map(static fn ($p) => ['staff_id' => $p['staff_id'], 'external_name' => $p['external_name'], 'external_affiliation' => $p['external_affiliation']],
                array_values(array_filter($this->model->rows(UniversityResearchModel::PROPOSAL_PEOPLE, ['proposal_id' => $id]), static fn ($p) => $p['role'] === 'co_pi')));
        }
        if (!array_key_exists('heads', $input)) {
            $input['heads'] = $this->model->rows(UniversityResearchModel::PROPOSAL_HEADS, ['proposal_id' => $id]);
        }
        [$row, $people, $heads] = $this->validateProposal($actor, $input + $keep, $old);
        $this->model->transaction(function () use ($actor, $id, $row, $people, $heads) {
            $this->model->lockRshSettings($actor['branch_id']);
            $this->model->update(UniversityResearchModel::PROPOSALS, ['id' => $id], $row);
            $this->replaceProposalChildren($id, $people, $heads);
        });
        $this->log($actor, 'UPDATE', $id, $keep, $row, 'Research proposal changed');

        return $this->proposal($actor, $id);
    }

    public function submitProposal(array $actor, int $id): array
    {
        $this->assertRshReady($actor);
        $p = $this->requireProposal($actor, $id);
        $this->assertProposalEditor($actor, $p);
        $this->model->transaction(function () use ($actor, $id) {
            $this->model->lockRshSettings($actor['branch_id']);
            $p = $this->model->row(UniversityResearchModel::PROPOSALS, ['id' => $id], true);
            if ($p['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft proposal can be sent for approval.', 'INVALID_STATUS');
            }
            if ($this->model->count(UniversityResearchModel::PROPOSAL_HEADS, ['proposal_id' => $id]) === 0) {
                throw UniversityException::validation(['heads' => 'Enter the amount requested by head and year.']);
            }
            // In approval before M4 starts: a chain that approves at once must find the document waiting.
            $this->model->update(UniversityResearchModel::PROPOSALS, ['id' => $id], ['status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_rsh_proposal', $id, $p['workflow_instance_id'] === null ? null : (int) $p['workflow_instance_id'], (int) $p['org_unit_id'],
                $p['proposal_no'], $p['amount_requested']);
            $this->model->update(UniversityResearchModel::PROPOSALS, ['id' => $id], ['workflow_instance_id' => $instance]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Research proposal sent for approval');

        return $this->proposal($actor, $id);
    }

    public function decideProposal(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return; // sent or resubmitted: the service set in_approval itself
        }
        $this->model->lockRshSettings($branchId);
        $p = $this->model->row(UniversityResearchModel::PROPOSALS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($p === null || $p['status'] !== 'in_approval') {
            return;
        }
        $row = ['workflow_instance_id' => $instanceId, 'status' => $status === 'approved' ? 'forwarded' : ($status === 'rejected' ? 'rejected' : 'draft')];
        if ($status === 'approved') {
            $row += ['letter_no' => mb_substr($p['proposal_no'] . '/FWD', 0, 40), 'forwarded_at' => ($this->now)()];
        }
        $this->model->update(UniversityResearchModel::PROPOSALS, ['id' => $id], $row);
    }

    /** {result: sanctioned | declined | withdrawn, result_date?, remarks?} sanctioned / declined after forwarding; withdrawn from draft or forwarded. PI or research cell. */
    public function proposalResult(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $p = $this->requireProposal($actor, $id);
        $this->assertProposalEditor($actor, $p);
        $errors = [];
        $result = $this->choice($input['result'] ?? null, ['sanctioned', 'declined', 'withdrawn'], 'result', $errors, null, 'Result');
        $date = $this->date($input['result_date'] ?? ($this->today)(), 'result_date', $errors, true, 'Result date');
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $allowed = $result === 'withdrawn' ? ['draft', 'forwarded'] : ['forwarded'];
        if (!in_array($p['status'], $allowed, true)) {
            throw UniversityException::conflict('A ' . $p['status'] . ' proposal cannot be marked ' . $result . '.', 'INVALID_STATUS');
        }
        $this->model->update(UniversityResearchModel::PROPOSALS, ['id' => $id], ['status' => $result, 'result_date' => $date, 'result_remarks' => $remarks]);
        $this->log($actor, 'UPDATE', $id, ['status' => $p['status']], ['status' => $result, 'remarks' => $remarks], 'Research proposal result recorded');

        return $this->proposal($actor, $id);
    }

    /** Forwarding / endorsement letter of a forwarded proposal. */
    public function forwardingLetter(array $actor, int $id, string $universityName): array
    {
        $this->assertRshReady($actor);
        $p = $this->requireProposal($actor, $id);
        if ($p['letter_no'] === null) {
            throw UniversityException::conflict('The proposal has not been forwarded yet.', 'NOT_FORWARDED');
        }
        $people = $this->model->rows(UniversityResearchModel::PROPOSAL_PEOPLE, ['proposal_id' => $id]);
        $names = $this->model->staffNames(array_column($people, 'staff_id'));
        $list = implode(', ', array_map(static fn ($x) => ($x['staff_id'] !== null ? ($names[(int) $x['staff_id']] ?? '') : $x['external_name']) . ($x['role'] === 'pi' ? ' (PI)' : ''), $people));
        $body = '<h2>' . self::h($universityName) . '</h2><p>Letter No. ' . self::h($p['letter_no']) . ' &nbsp; Date ' . self::h(substr((string) $p['forwarded_at'], 0, 10)) . '</p>'
            . '<p>To,<br>' . self::h($p['agency_name']) . '</p><p><b>Subject:</b> Forwarding of the research proposal "' . self::h($p['title']) . '"' . ($p['scheme'] ? ' under ' . self::h($p['scheme']) : '') . '</p>'
            . '<p>The proposal ' . self::h($p['proposal_no']) . ' of ' . self::h($p['unit_name']) . ', investigators ' . self::h($list) . ', for ' . (int) $p['duration_months']
            . ' months and Rs. ' . self::h($p['amount_requested']) . ', is forwarded. The university will provide the basic facilities, administer the grant under its rules and the agency\'s terms, and submit utilisation certificates and statements of expenditure when due.</p>'
            . '<p><br>Registrar / Dean, Research and Development</p>';

        return $this->pdfOf('forwarding-' . $p['proposal_no'], $body);
    }

    private function proposalScope(array $actor): array
    {
        return $this->listScope($actor);
    }

    private function requireProposal(array $actor, int $id): array
    {
        $rows = $this->model->proposals($actor['branch_id'], ['id' => $id] + $this->proposalScope($actor));
        $p = null;
        foreach ($rows as $r) {
            if ((int) $r['id'] === $id) {
                $p = $r;
            }
        }
        if ($p === null) {
            throw UniversityException::notFound('Proposal not found.');
        }

        return $p;
    }

    private function assertProposalEditor(array $actor, array $p): void
    {
        if (!$this->isCell($actor) && (!empty($actor['is_admin']) || (int) $p['pi_staff_id'] !== (int) $actor['id'])) {
            throw new UniversityException(403, 'Only the PI or the research cell can do this.', 'FORBIDDEN');
        }
    }

    private function validateProposal(array $actor, array $input, ?array $old): array
    {
        $b = $actor['branch_id'];
        $errors = [];
        $row = ['title' => $this->text($input['title'] ?? null, 500, 'title', $errors, true, 'Title'), 'scheme' => $this->text($input['scheme'] ?? null, 200, 'scheme', $errors, false, 'Scheme'),
            'call_ref' => $this->text($input['call_ref'] ?? null, 100, 'call_ref', $errors, false, 'Call reference'),
            'project_type' => $this->choice($input['project_type'] ?? null, ['research', 'grant'], 'project_type', $errors, 'research', 'Type'),
            'duration_months' => $this->intIn($input['duration_months'] ?? null, 1, 120, 'duration_months', $errors, 'Duration (months)'),
            'needs_clearance' => self::flag($input['needs_clearance'] ?? 0), 'summary' => $this->text($input['summary'] ?? null, 2000, 'summary', $errors, false, 'Summary')];
        $agency = ($aid = self::id($input['agency_id'] ?? null)) === null ? null : $this->model->row(UniversityResearchModel::AGENCIES, ['id' => $aid, 'fk_branchID' => $b]);
        if ($agency === null || $agency['status'] !== 'active') {
            $errors['agency_id'] = 'Choose an active agency.';
        }
        $row['agency_id'] = $aid;
        $unit = ($uid = self::id($input['org_unit_id'] ?? null)) === null ? null : $this->model->orgUnit($b, $uid);
        if ($unit === null || $unit['status'] !== 'active') {
            $errors['org_unit_id'] = 'Choose an active unit.';
        }
        $row['org_unit_id'] = $uid;
        $pi = self::id($input['pi_staff_id'] ?? null) ?? (empty($actor['is_admin']) ? (int) $actor['id'] : null);
        if ($pi === null || $this->model->staff($b, $pi) === null) {
            $errors['pi_staff_id'] = 'Choose the PI (a staff member).';
        } elseif (!$this->isCell($actor) && $pi !== (int) $actor['id']) {
            $errors['pi_staff_id'] = 'You can only enter your own proposals as PI (the research cell can enter any).';
        }
        $row['pi_staff_id'] = $pi;
        [$people, $peopleErrors] = $this->peopleList($b, $input['co_investigators'] ?? [], $pi, 'co_investigators');
        $errors += $peopleErrors;
        [$heads, $total, $headErrors] = $this->headList($b, $input['heads'] ?? null, $row['duration_months'] === null ? 10 : (int) ceil($row['duration_months'] / 12), 'heads', false);
        $errors += $headErrors;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $row['amount_requested'] = self::rupees($total);

        return [$row, $people, $heads];
    }

    private function replaceProposalChildren(int $id, array $people, array $heads): void
    {
        $p = $this->model->row(UniversityResearchModel::PROPOSALS, ['id' => $id]);
        $this->model->delete(UniversityResearchModel::PROPOSAL_PEOPLE, ['proposal_id' => $id]);
        $this->model->insert(UniversityResearchModel::PROPOSAL_PEOPLE, ['proposal_id' => $id, 'role' => 'pi', 'staff_id' => (int) $p['pi_staff_id']]);
        foreach ($people as $x) {
            $this->model->insert(UniversityResearchModel::PROPOSAL_PEOPLE, ['proposal_id' => $id, 'role' => 'co_pi'] + $x);
        }
        $this->model->delete(UniversityResearchModel::PROPOSAL_HEADS, ['proposal_id' => $id]);
        foreach ($heads as $h) {
            $this->model->insert(UniversityResearchModel::PROPOSAL_HEADS, ['proposal_id' => $id, 'head_type_id' => $h['head_type_id'], 'year_no' => $h['year_no'], 'amount' => self::rupees($h['amount'])]);
        }
    }

    /** Co-investigators: staff or external names. @return array{0: list<array>, 1: array} */
    private function peopleList(int $branchId, $value, ?int $piId, string $field): array
    {
        $errors = [];
        $out = [];
        if ($value === null || $value === '') {
            return [[], []];
        }
        if (!is_array($value) || !array_is_list($value) || count($value) > 20) {
            return [[], [$field => 'A list of up to 20 co-investigators.']];
        }
        $seen = [];
        foreach ($value as $n => $x) {
            $x = is_array($x) ? $x : [];
            if (($x['staff_id'] ?? null) !== null && $x['staff_id'] !== '') {
                $sid = self::id($x['staff_id']);
                if ($sid === null || $this->model->staff($branchId, $sid) === null) {
                    $errors["$field.$n.staff_id"] = 'Choose a staff member.';
                } elseif ($sid === $piId || isset($seen[$sid])) {
                    $errors["$field.$n.staff_id"] = 'This person is listed already.';
                } else {
                    $seen[$sid] = true;
                    $out[] = ['staff_id' => $sid, 'external_name' => null, 'external_affiliation' => null];
                }
            } else {
                $name = $this->text($x['external_name'] ?? null, 200, "$field.$n.external_name", $errors, true, 'Name');
                $aff = $this->text($x['external_affiliation'] ?? null, 300, "$field.$n.external_affiliation", $errors, false, 'Affiliation');
                $out[] = ['staff_id' => null, 'external_name' => $name, 'external_affiliation' => $aff];
            }
        }

        return [$out, $errors];
    }

    /** Heads by year. @return array{0: list<array{head_type_id:int, year_no:int, amount:int}>, 1: int total paise, 2: array errors} */
    private function headList(int $branchId, $value, int $maxYear, string $field, bool $allowEmpty): array
    {
        $errors = [];
        if (!is_array($value) || !array_is_list($value) || ($value === [] && !$allowEmpty) || count($value) > 100) {
            return [[], 0, [$field => 'Heads: a list of {head_type_id, year_no, amount} (1 to 100).']];
        }
        $types = array_column($this->model->headTypes($branchId, true), null, 'id');
        $out = [];
        $total = 0;
        foreach ($value as $n => $h) {
            $h = is_array($h) ? $h : [];
            $tid = self::id($h['head_type_id'] ?? null);
            if ($tid === null || !isset($types[$tid])) {
                $errors["$field.$n.head_type_id"] = 'Choose an active agency head.';
                continue;
            }
            $year = $this->intIn($h['year_no'] ?? null, 1, $maxYear, "$field.$n.year_no", $errors, 'Project year');
            $amount = $this->amountIn($h['amount'] ?? null, "$field.$n.amount", $errors, true, 'Amount', true);
            if ($year === null || $amount === null) {
                continue;
            }
            if (isset($out[$tid . ':' . $year])) {
                $errors["$field.$n.year_no"] = 'This head and year are listed twice.';
                continue;
            }
            $out[$tid . ':' . $year] = ['head_type_id' => $tid, 'year_no' => $year, 'amount' => $amount];
            $total += $amount;
        }

        return [array_values($out), $total, $errors];
    }

    private function presentProposal(array $p, bool $detail): array
    {
        $out = ['id' => (int) $p['id'], 'proposal_no' => $p['proposal_no'], 'title' => $p['title'], 'agency_id' => (int) $p['agency_id'], 'agency_name' => $p['agency_name'],
            'agency_type' => $p['agency_type'], 'scheme' => $p['scheme'], 'call_ref' => $p['call_ref'], 'project_type' => $p['project_type'], 'org_unit_id' => (int) $p['org_unit_id'],
            'unit_name' => $p['unit_name'], 'pi_staff_id' => (int) $p['pi_staff_id'], 'pi_name' => $p['pi_name'], 'duration_months' => (int) $p['duration_months'],
            'amount_requested' => $p['amount_requested'], 'needs_clearance' => (int) $p['needs_clearance'] === 1, 'status' => $p['status'],
            'workflow_instance_id' => $p['workflow_instance_id'] === null ? null : (int) $p['workflow_instance_id'], 'letter_no' => $p['letter_no'], 'forwarded_at' => $p['forwarded_at'],
            'result_date' => $p['result_date'], 'result_remarks' => $p['result_remarks'], 'project_id' => $p['project_id'] === null ? null : (int) $p['project_id'], 'created_at' => $p['created_at']];
        if ($detail) {
            $people = $this->model->rows(UniversityResearchModel::PROPOSAL_PEOPLE, ['proposal_id' => (int) $p['id']]);
            $names = $this->model->staffNames(array_column($people, 'staff_id'));
            $types = array_column($this->model->headTypes((int) $p['fk_branchID']), null, 'id');
            $out += ['summary' => $p['summary'],
                'people' => array_map(static fn ($x) => ['role' => $x['role'], 'staff_id' => $x['staff_id'] === null ? null : (int) $x['staff_id'],
                    'name' => $x['staff_id'] === null ? $x['external_name'] : ($names[(int) $x['staff_id']] ?? null), 'external_affiliation' => $x['external_affiliation']], $people),
                'heads' => array_map(static fn ($h) => ['head_type_id' => (int) $h['head_type_id'], 'head_code' => $types[$h['head_type_id']]['code'] ?? null, 'year_no' => (int) $h['year_no'],
                    'amount' => $h['amount']], $this->model->rows(UniversityResearchModel::PROPOSAL_HEADS, ['proposal_id' => (int) $p['id']], 'head_type_id ASC, year_no ASC')),
                'documents' => array_map([self::class, 'presentDocument'], $this->model->projectDocuments('proposal_id', (int) $p['id']))];
        }

        return $out;
    }

    // =============================================================== projects

    /** Filters: status, agency_id, org_unit_id, project_type, q. */
    public function projects(array $actor, array $filters = []): array
    {
        $this->assertRshReady($actor);
        $f = $this->listScope($actor);
        if (in_array($filters['status'] ?? null, ['active', 'closed', 'inactive'], true)) {
            $f['status'] = $filters['status'];
        }
        if (in_array($filters['project_type'] ?? null, ['research', 'grant'], true)) {
            $f['project_type'] = $filters['project_type'];
        }
        foreach (['agency_id', 'org_unit_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $f[$k] = $v;
            }
        }
        if (is_string($filters['q'] ?? null)) {
            $f['q'] = mb_substr(trim($filters['q']), 0, 60);
        }

        return array_map(fn ($p) => $this->presentProject($p, false), $this->model->projects($actor['branch_id'], $f));
    }

    public function project(array $actor, int $id): array
    {
        $this->assertRshReady($actor);

        return $this->presentProject($this->requireProject($actor, $id), true);
    }

    /** Projects where the logged-in staff member is a current PI / co-PI. */
    public function myProjects(array $actor): array
    {
        $this->assertRshReady($actor);
        if (!empty($actor['is_admin'])) {
            throw UniversityException::conflict('This is for staff logins.', 'NOT_STAFF');
        }
        $ids = $this->model->projectIdsOfPerson((int) $actor['id'], ($this->today)());

        return array_values(array_map(fn ($p) => $this->presentProject($p, false), array_filter($this->model->projects($actor['branch_id'], []), static fn ($p) => in_array((int) $p['id'], $ids, true))));
    }

    /**
     * Research cell; M13 live. {code, title, project_type?, agency_id, scheme?, proposal_id?, fin_project_id? (adopt an M5 project), fund_id, org_unit_id, pi_staff_id,
     *  co_investigators?, sponsor?, sanction_no, sanction_date, start_date, end_date, project_years?, overhead_pct?, overhead_basis?, available_basis?, control_mode?,
     *  interest_rule?, needs_clearance?, agency_file_no?, pfms_ref?, remarks?, heads: [{head_type_id, year_no, amount}]} The sanctioned amount is the sum of the heads.
     */
    public function registerProject(array $actor, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $b = $actor['branch_id'];
        $this->assertRshLive($b);
        $s = $this->rshSettings($b);
        $errors = [];
        $adopt = null;
        if (($input['fin_project_id'] ?? null) !== null) {
            $adopt = ($fid = self::id($input['fin_project_id'])) === null ? null : $this->model->finProject($b, $fid);
            if ($adopt === null || !in_array($adopt['project_type'], ['research', 'grant'], true) || $adopt['status'] !== 'active') {
                $errors['fin_project_id'] = 'Choose an active M5 project of type research or grant.';
            } elseif ($this->model->row(UniversityResearchModel::PROJECTS, ['project_id' => (int) $adopt['id']]) !== null) {
                $errors['fin_project_id'] = 'This project is already kept by M13.';
            }
        }
        $proposal = null;
        if (($input['proposal_id'] ?? null) !== null) {
            $proposal = ($pid = self::id($input['proposal_id'])) === null ? null : $this->model->row(UniversityResearchModel::PROPOSALS, ['id' => $pid, 'fk_branchID' => $b]);
            if ($proposal === null || !in_array($proposal['status'], ['forwarded', 'sanctioned'], true) || $proposal['project_id'] !== null) {
                $errors['proposal_id'] = 'Choose a forwarded or sanctioned proposal without a project.';
                $proposal = null;
            }
        }
        $d = $proposal ?? [];
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($d[$k] ?? ($adopt[$k] ?? null));
        $fin = ['code' => $this->text($pick('code'), 30, 'code', $errors, true, 'Code'), 'title' => $this->text($pick('title'), 255, 'title', $errors, true, 'Title'),
            'project_type' => $this->choice($pick('project_type'), ['research', 'grant'], 'project_type', $errors, 'research', 'Type'),
            'sponsor' => $this->text($pick('sponsor'), 150, 'sponsor', $errors, false, 'Sponsor'),
            'sanction_no' => $this->text($pick('sanction_no'), 60, 'sanction_no', $errors, true, 'Sanction number'),
            'sanction_date' => $this->date($pick('sanction_date'), 'sanction_date', $errors, true, 'Sanction date'),
            'start_date' => $this->date($pick('start_date'), 'start_date', $errors, true, 'Start date'), 'end_date' => $this->date($pick('end_date'), 'end_date', $errors, true, 'End date'),
            'remarks' => $this->text($pick('remarks'), 500, 'remarks', $errors, false, 'Remarks')];
        if ($fin['code'] !== null && ($dup = $this->model->finProjectByCode($b, $fin['code'])) !== null && (int) $dup['id'] !== (int) ($adopt['id'] ?? 0)) {
            $errors['code'] = 'A project with this code exists (M5).';
        }
        if ($fin['start_date'] !== null && $fin['end_date'] !== null && $fin['end_date'] < $fin['start_date']) {
            $errors['end_date'] = 'The end date must be on or after the start date.';
        }
        $fund = ($fundId = self::id($pick('fund_id'))) === null ? null : $this->model->fund($b, $fundId);
        if ($fund === null || $fund['status'] !== 'active' || (int) $fund['is_restricted'] !== 1 || (int) $fund['requires_project'] !== 1) {
            $errors['fund_id'] = 'Choose an active restricted fund that requires a project (e.g. Sponsored research).';
        }
        $unit = ($unitId = self::id($pick('org_unit_id'))) === null ? null : $this->model->orgUnit($b, $unitId);
        if ($unit === null || $unit['status'] !== 'active') {
            $errors['org_unit_id'] = 'Choose an active unit.';
        }
        $pi = self::id($pick('pi_staff_id'));
        if ($pi === null || $this->model->staff($b, $pi) === null) {
            $errors['pi_staff_id'] = 'Choose the PI (a staff member).';
        }
        $agency = ($aid = self::id($pick('agency_id'))) === null ? null : $this->model->row(UniversityResearchModel::AGENCIES, ['id' => $aid, 'fk_branchID' => $b]);
        if ($agency === null) {
            $errors['agency_id'] = 'Choose the agency.';
        }
        $years = $fin['start_date'] !== null && $fin['end_date'] !== null ? (int) (new DateTime($fin['start_date']))->diff(new DateTime($fin['end_date']))->y + 1 : 1;
        $rsh = ['scheme' => $this->text($pick('scheme'), 200, 'scheme', $errors, false, 'Scheme'), 'agency_file_no' => $this->text($pick('agency_file_no'), 100, 'agency_file_no', $errors, false, 'Agency file number'),
            'pfms_ref' => $this->text($pick('pfms_ref'), 60, 'pfms_ref', $errors, false, 'PFMS reference'),
            'project_years' => $this->intIn($input['project_years'] ?? null, 1, 10, 'project_years', $errors, 'Project years', min(10, $years)),
            'overhead_pct' => $this->pctIn($input['overhead_pct'] ?? null, 'overhead_pct', $errors, '0.00', 'Overhead %'),
            'overhead_basis' => $this->choice($input['overhead_basis'] ?? null, ['receipt', 'sanction'], 'overhead_basis', $errors, $s['overhead_basis'], 'Overhead basis'),
            'available_basis' => $this->choice($input['available_basis'] ?? null, ['released', 'sanctioned'], 'available_basis', $errors, $s['available_basis'], 'Available basis'),
            'control_mode' => $this->choice($input['control_mode'] ?? null, ['block', 'warn'], 'control_mode', $errors, 'block', 'Control mode'),
            'interest_rule' => $this->choice($input['interest_rule'] ?? null, ['refundable', 'add_to_project', 'university'], 'interest_rule', $errors, 'refundable', 'Interest rule'),
            'needs_clearance' => self::flag($pick('needs_clearance') ?? 0)];
        [$people, $peopleErrors] = $this->peopleList($b, $input['co_investigators'] ?? ($proposal === null ? [] : array_map(static fn ($x) => ['staff_id' => $x['staff_id'],
            'external_name' => $x['external_name'], 'external_affiliation' => $x['external_affiliation']], array_values(array_filter($this->model->rows(UniversityResearchModel::PROPOSAL_PEOPLE,
            ['proposal_id' => (int) $proposal['id']]), static fn ($x) => $x['role'] === 'co_pi')))), $pi, 'co_investigators');
        $errors += $peopleErrors;
        $headInput = $input['heads'] ?? ($proposal === null ? null : $this->model->rows(UniversityResearchModel::PROPOSAL_HEADS, ['proposal_id' => (int) $proposal['id']]));
        [$heads, $total, $headErrors] = $this->headList($b, $headInput, (int) ($rsh['project_years'] ?? 10), 'heads', false);
        $errors += $headErrors;
        if ($total <= 0 && !isset($errors['heads'])) {
            $errors['heads'] = 'The sanctioned amount (sum of the heads) must be more than 0.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $fin += ['fund_id' => $fundId, 'org_unit_id' => $unitId, 'pi_staff_id' => $pi, 'sanctioned_amount' => self::rupees($total), 'status' => 'active'];
        $fin['sponsor'] ??= mb_substr($agency['name'], 0, 150);
        $id = $this->model->transaction(function () use ($actor, $b, $adopt, $proposal, $fin, $rsh, $aid, $people, $heads) {
            $this->model->lockRshSettings($b);
            if ($adopt === null) {
                $id = $this->model->insert(UniversityResearchModel::FIN_PROJECTS, $fin + ['fk_branchID' => $b, 'created_by' => (int) $actor['id']]);
            } else {
                $id = (int) $adopt['id'];
                $this->model->update(UniversityResearchModel::FIN_PROJECTS, ['id' => $id], $fin);
            }
            $this->model->insert(UniversityResearchModel::PROJECTS, $rsh + ['project_id' => $id, 'fk_branchID' => $b, 'agency_id' => $aid, 'proposal_id' => $proposal === null ? null : (int) $proposal['id'],
                'original_end_date' => $fin['end_date'], 'created_by' => (int) $actor['id']]);
            $this->model->insert(UniversityResearchModel::PEOPLE, ['project_id' => $id, 'role' => 'pi', 'staff_id' => $fin['pi_staff_id'], 'from_date' => $fin['start_date']]);
            foreach ($people as $x) {
                $this->model->insert(UniversityResearchModel::PEOPLE, ['project_id' => $id, 'role' => 'co_pi', 'from_date' => $fin['start_date']] + $x);
            }
            foreach ($heads as $h) {
                $amount = self::rupees($h['amount']);
                $this->model->insert(UniversityResearchModel::PROJECT_HEADS, ['project_id' => $id, 'head_type_id' => $h['head_type_id'], 'year_no' => $h['year_no'], 'sanctioned' => $amount, 'original' => $amount]);
            }
            if ($proposal !== null) {
                $this->model->update(UniversityResearchModel::PROPOSALS, ['id' => (int) $proposal['id']], ['status' => 'sanctioned', 'project_id' => $id,
                    'result_date' => $proposal['result_date'] ?? $fin['sanction_date']]);
            }
            $this->keepProjectOutput($actor, $id);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $fin + $rsh, $adopt === null ? 'Research project registered' : 'M5 project adopted by M13');

        return $this->project($actor, $id);
    }

    /**
     * Research cell. {title?, scheme?, sponsor?, sanction_no?, sanction_date?, agency_file_no?, pfms_ref?, control_mode?, available_basis?, needs_clearance?, remarks?,
     *  overhead_pct?, overhead_basis?, interest_rule? (these three only before the first receipt), heads? (only before anything is received or spent)}
     */
    public function updateProject(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $p = $this->requireProject($actor, $id);
        $this->assertProjectActive($p);
        $b = $actor['branch_id'];
        $errors = [];
        $has = static fn (string $k) => array_key_exists($k, $input);
        $fin = [];
        $rsh = [];
        foreach ([['title', 255, true], ['sponsor', 150, false], ['sanction_no', 60, true], ['remarks', 500, false]] as [$k, $max, $req]) {
            if ($has($k)) {
                $fin[$k] = $this->text($input[$k], $max, $k, $errors, $req, ucfirst(str_replace('_', ' ', $k)));
            }
        }
        if ($has('sanction_date')) {
            $fin['sanction_date'] = $this->date($input['sanction_date'], 'sanction_date', $errors, true, 'Sanction date');
        }
        foreach ([['scheme', 200], ['agency_file_no', 100], ['pfms_ref', 60]] as [$k, $max]) {
            if ($has($k)) {
                $rsh[$k] = $this->text($input[$k], $max, $k, $errors, false, ucfirst(str_replace('_', ' ', $k)));
            }
        }
        if ($has('control_mode')) {
            $rsh['control_mode'] = $this->choice($input['control_mode'], ['block', 'warn'], 'control_mode', $errors, null, 'Control mode');
        }
        if ($has('available_basis')) {
            $rsh['available_basis'] = $this->choice($input['available_basis'], ['released', 'sanctioned'], 'available_basis', $errors, null, 'Available basis');
        }
        if ($has('needs_clearance')) {
            $rsh['needs_clearance'] = self::flag($input['needs_clearance']);
        }
        $received = $this->model->count(UniversityResearchModel::RECEIPTS, ['project_id' => $id, 'status' => 'posted']) > 0;
        foreach (['overhead_pct', 'overhead_basis', 'interest_rule'] as $k) {
            if ($has($k) && $received) {
                $errors[$k] = 'Money has been received; ' . str_replace('_', ' ', $k) . ' cannot change.';
            }
        }
        if ($has('overhead_pct')) {
            $rsh['overhead_pct'] = $this->decimal($input['overhead_pct'], 2, '100', 'overhead_pct', $errors, true, 'Overhead %');
        }
        if ($has('overhead_basis')) {
            $rsh['overhead_basis'] = $this->choice($input['overhead_basis'], ['receipt', 'sanction'], 'overhead_basis', $errors, null, 'Overhead basis');
        }
        if ($has('interest_rule')) {
            $rsh['interest_rule'] = $this->choice($input['interest_rule'], ['refundable', 'add_to_project', 'university'], 'interest_rule', $errors, null, 'Interest rule');
        }
        $heads = null;
        if ($has('heads')) {
            $pos = $this->control()->position($b, $id);
            if ($received || $pos['totals']['spent'] !== 0 || $pos['totals']['committed'] !== 0) {
                $errors['heads'] = 'Money has been received, spent or committed; heads change only through a revision.';
            } else {
                [$heads, $total, $headErrors] = $this->headList($b, $input['heads'], (int) $p['project_years'], 'heads', false);
                $errors += $headErrors;
                $fin['sanctioned_amount'] = self::rupees($total);
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($b, $id, $fin, $rsh, $heads, $actor) {
            $this->model->lockRshSettings($b);
            if ($fin !== []) {
                $this->model->update(UniversityResearchModel::FIN_PROJECTS, ['id' => $id], $fin);
            }
            if ($rsh !== []) {
                $this->model->update(UniversityResearchModel::PROJECTS, ['project_id' => $id], $rsh);
            }
            if ($heads !== null) {
                $this->model->delete(UniversityResearchModel::PROJECT_HEADS, ['project_id' => $id]);
                foreach ($heads as $h) {
                    $amount = self::rupees($h['amount']);
                    $this->model->insert(UniversityResearchModel::PROJECT_HEADS, ['project_id' => $id, 'head_type_id' => $h['head_type_id'], 'year_no' => $h['year_no'], 'sanctioned' => $amount, 'original' => $amount]);
                }
            }
            $this->keepProjectOutput($actor, $id);
        });
        $this->log($actor, 'UPDATE', $id, [], $fin + $rsh + ['heads' => $heads === null ? null : count($heads)], 'Research project changed');

        return $this->project($actor, $id);
    }

    /** POST {staff_id | external_name, external_affiliation?, from_date?} adds a co-PI; {person_id, to_date} ends one. Research cell or PI. A PI change is a revision. */
    public function savePerson(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $p = $this->requireProject($actor, $id);
        $this->assertCanManage($actor, $p);
        $this->assertProjectActive($p);
        $errors = [];
        if (($input['person_id'] ?? null) !== null) {
            $x = $this->model->row(UniversityResearchModel::PEOPLE, ['id' => (int) self::id($input['person_id']), 'project_id' => $id]);
            if ($x === null || $x['role'] !== 'co_pi') {
                throw UniversityException::notFound('Co-investigator not found (a PI change is a revision).');
            }
            $to = $this->date($input['to_date'] ?? ($this->today)(), 'to_date', $errors, true, 'To date');
            if ($to !== null && $to < $x['from_date']) {
                $errors['to_date'] = 'To date must be on or after the from date.';
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $this->model->update(UniversityResearchModel::PEOPLE, ['id' => (int) $x['id']], ['to_date' => $to]);
            $this->log($actor, 'UPDATE', $id, $x, ['to_date' => $to], 'Co-investigator ended');
        } else {
            [$list, $errors] = $this->peopleList($actor['branch_id'], [$input], (int) $p['pi_staff_id'], 'person');
            $from = $this->date($input['from_date'] ?? ($this->today)(), 'from_date', $errors, true, 'From date');
            if ($list !== [] && $list[0]['staff_id'] !== null && in_array((int) $list[0]['staff_id'], array_map(static fn ($x) => (int) $x['staff_id'],
                array_filter($this->model->people($id), static fn ($x) => $x['to_date'] === null)), true)) {
                $errors['person.0.staff_id'] = 'This person is already on the project.';
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $this->model->insert(UniversityResearchModel::PEOPLE, ['project_id' => $id, 'role' => 'co_pi', 'from_date' => $from] + $list[0]);
            $this->log($actor, 'CREATE', $id, [], $list[0], 'Co-investigator added');
        }
        $this->model->transaction(fn () => $this->keepProjectOutput($actor, $id));

        return $this->project($actor, $id);
    }

    /** {kind, ref_no, issued_on, valid_to?, document_id?} Research cell or PI. */
    public function addClearance(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $p = $this->requireProject($actor, $id);
        $this->assertCanManage($actor, $p);
        $errors = [];
        $row = ['kind' => $this->choice($input['kind'] ?? null, self::CLEARANCE_KINDS, 'kind', $errors, null, 'Kind'),
            'ref_no' => $this->text($input['ref_no'] ?? null, 100, 'ref_no', $errors, true, 'Reference number'),
            'issued_on' => $this->date($input['issued_on'] ?? null, 'issued_on', $errors, true, 'Issued on'), 'valid_to' => $this->date($input['valid_to'] ?? null, 'valid_to', $errors, false, 'Valid to'),
            'document_id' => null];
        if ($row['issued_on'] !== null && $row['valid_to'] !== null && $row['valid_to'] < $row['issued_on']) {
            $errors['valid_to'] = 'Valid to must be on or after the issue date.';
        }
        if (($input['document_id'] ?? null) !== null) {
            $doc = ($did = self::id($input['document_id'])) === null ? null : $this->model->row(UniversityResearchModel::DOCS, ['id' => $did, 'project_id' => $id]);
            if ($doc === null) {
                $errors['document_id'] = 'Choose a document of this project.';
            }
            $row['document_id'] = $did;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $cid = $this->model->insert(UniversityResearchModel::CLEARANCES, $row + ['project_id' => $id, 'created_by' => (int) $actor['id']]);
        $this->log($actor, 'CREATE', $cid, [], $row + ['project_id' => $id], 'Project clearance recorded');

        return $this->project($actor, $id);
    }

    /** multipart {doc_kind?, title?} + file. owner: proposal | project | centre. Research cell, the PI, or (project) the finance office; centres the research cell. */
    public function uploadDocument(array $actor, string $owner, int $id, array $input, ?array $file): array
    {
        $this->assertRshReady($actor);
        if ($owner === 'proposal') {
            $this->assertProposalEditor($actor, $this->requireProposal($actor, $id));
            $docId = $this->storeDocument($actor, 'proposal_id', $id, $input, $file);
        } elseif ($owner === 'centre') {
            $this->assertCell($actor);
            if ($this->model->row(UniversityResearchModel::CENTRES, ['org_unit_id' => $id, 'fk_branchID' => $actor['branch_id']]) === null) {
                throw UniversityException::conflict('Save the centre profile first.', 'NO_CENTRE_PROFILE');
            }
            $docId = $this->storeDocument($actor, 'centre_id', $id, $input, $file);
        } else {
            $p = $this->requireProject($actor, $id);
            if (!$this->isFinance($actor)) {
                $this->assertCanManage($actor, $p);
            }
            $docId = $this->storeDocument($actor, 'project_id', $id, $input, $file);
        }
        $this->log($actor, 'CREATE', $docId, [], ['owner' => $owner, 'owner_id' => $id], 'Research document uploaded');

        return self::presentDocument($this->model->row(UniversityResearchModel::DOCS, ['id' => $docId]));
    }

    /** Any M13 document the actor may see (proposal, project, consultancy, IPR or centre). */
    public function downloadDocument(array $actor, int $docId): array
    {
        $this->assertRshReady($actor);
        $d = $this->model->row(UniversityResearchModel::DOCS, ['id' => $docId, 'fk_branchID' => $actor['branch_id']]);
        if ($d === null) {
            throw UniversityException::notFound('Document not found.');
        }
        if ($d['proposal_id'] !== null) {
            $this->requireProposal($actor, (int) $d['proposal_id']);
        } elseif ($d['project_id'] !== null) {
            $this->requireProject($actor, (int) $d['project_id']);
        } elseif (!$this->isCell($actor) && !$this->isFinance($actor)) {
            $ok = false;
            if ($d['consultancy_id'] !== null) {
                $ok = $this->model->count(UniversityResearchModel::CONSULTANTS, ['consultancy_id' => (int) $d['consultancy_id'], 'staff_id' => (int) $actor['id']]) > 0;
            } elseif ($d['ipr_id'] !== null) {
                $ok = $this->model->count(UniversityResearchModel::INVENTORS, ['ipr_id' => (int) $d['ipr_id'], 'staff_id' => (int) $actor['id']]) > 0;
            } else {
                $ok = true;
            }
            if (!$ok) {
                throw UniversityException::notFound('Document not found.');
            }
        }

        return $this->readDocument($d);
    }

    /** Keeps the U11a output (kind research_project) of a project: PI first, then co-PIs. */
    private function keepProjectOutput(array $actor, int $id): void
    {
        $p = $this->model->finProject($actor['branch_id'], $id);
        $r = $this->model->row(UniversityResearchModel::PROJECTS, ['project_id' => $id]);
        $agency = $this->model->row(UniversityResearchModel::AGENCIES, ['id' => (int) $r['agency_id']]);
        $authors = [];
        $seen = [];
        $people = $this->model->people($id);
        usort($people, static fn ($a, $b2) => (int) ($b2['role'] === 'pi' && $b2['to_date'] === null) <=> (int) ($a['role'] === 'pi' && $a['to_date'] === null));
        foreach ($people as $x) {
            if ($x['staff_id'] !== null && isset($seen[(int) $x['staff_id']])) {
                continue;
            }
            if ($x['staff_id'] !== null) {
                $seen[(int) $x['staff_id']] = true;
            }
            $authors[] = ['staff_id' => $x['staff_id'] === null ? null : (int) $x['staff_id'], 'external_name' => $x['external_name'], 'author_role' => $authors === [] ? 'first' : 'co'];
        }
        $date = min((string) $p['start_date'], ($this->today)());
        $this->keepOutput($actor, 'project_id', $id, 'research_project', $p['title'], $agency['name'] ?? null, $date, $p['sanctioned_amount'], array_slice($authors, 0, 50));
    }

    private function presentProject(array $p, bool $detail): array
    {
        $out = ['id' => (int) $p['id'], 'code' => $p['code'], 'title' => $p['title'], 'project_type' => $p['project_type'], 'status' => $p['status'], 'agency_id' => (int) $p['agency_id'],
            'agency_name' => $p['agency_name'], 'agency_type' => $p['agency_type'], 'scheme' => $p['scheme'], 'org_unit_id' => (int) $p['org_unit_id'], 'unit_name' => $p['unit_name'],
            'fund_id' => (int) $p['fund_id'], 'fund_code' => $p['fund_code'], 'pi_staff_id' => $p['pi_staff_id'] === null ? null : (int) $p['pi_staff_id'], 'pi_name' => $p['pi_name'],
            'sponsor' => $p['sponsor'], 'sanction_no' => $p['sanction_no'], 'sanction_date' => $p['sanction_date'], 'sanctioned_amount' => $p['sanctioned_amount'], 'start_date' => $p['start_date'],
            'end_date' => $p['end_date'], 'original_end_date' => $p['original_end_date'], 'project_years' => (int) $p['project_years'], 'overhead_pct' => $p['overhead_pct'],
            'overhead_basis' => $p['overhead_basis'], 'available_basis' => $p['available_basis'], 'control_mode' => $p['control_mode'], 'interest_rule' => $p['interest_rule'],
            'needs_clearance' => (int) $p['needs_clearance'] === 1, 'proposal_id' => $p['proposal_id'] === null ? null : (int) $p['proposal_id'], 'closed_at' => $p['closed_at']];
        if ($detail) {
            $id = (int) $p['id'];
            $out += ['agency_file_no' => $p['agency_file_no'], 'pfms_ref' => $p['pfms_ref'], 'remarks' => $p['remarks'], 'asset_decision' => $p['asset_decision'], 'closure_remarks' => $p['closure_remarks'],
                'people' => array_map(static fn ($x) => ['id' => (int) $x['id'], 'role' => $x['role'], 'staff_id' => $x['staff_id'] === null ? null : (int) $x['staff_id'],
                    'name' => $x['staff_id'] === null ? $x['external_name'] : $x['staff_name'], 'external_affiliation' => $x['external_affiliation'], 'from_date' => $x['from_date'], 'to_date' => $x['to_date']],
                    $this->model->people($id)),
                'heads' => array_map(static fn ($h) => ['head_type_id' => (int) $h['head_type_id'], 'head_code' => $h['head_code'], 'head_name' => $h['head_name'], 'kind' => $h['kind'],
                    'year_no' => (int) $h['year_no'], 'sanctioned' => $h['sanctioned'], 'original' => $h['original']], $this->model->projectHeads($id)),
                'clearances' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'kind' => $c['kind'], 'ref_no' => $c['ref_no'], 'issued_on' => $c['issued_on'], 'valid_to' => $c['valid_to'],
                    'document_id' => $c['document_id'] === null ? null : (int) $c['document_id']], $this->model->rows(UniversityResearchModel::CLEARANCES, ['project_id' => $id])),
                'revisions' => array_map([$this, 'presentRevision'], $this->model->rows(UniversityResearchModel::REVISIONS, ['project_id' => $id], 'revision_no DESC')),
                'documents' => array_map([self::class, 'presentDocument'], $this->model->projectDocuments('project_id', $id)),
                'position' => self::presentPosition($this->control()->position((int) $p['fk_branchID'], $id))];
        }

        return $out;
    }

    public static function presentPosition(array $pos): array
    {
        $r = [self::class, 'rupees'];
        $heads = [];
        foreach ($pos['heads'] as $h) {
            $heads[] = ['head_type_id' => $h['head_type_id'], 'code' => $h['code'], 'name' => $h['name'], 'kind' => $h['kind'], 'sanctioned' => $r($h['sanctioned']),
                'sanctioned_to_date' => $r($h['sanctioned_to_date']), 'spent' => $r($h['spent']), 'committed' => $r($h['committed']), 'available' => $r($h['available'])];
        }
        $t = $pos['totals'];

        return ['project_year' => $pos['year'], 'basis' => $pos['basis'], 'heads' => $heads, 'unmapped_spent' => $r($pos['unmapped']['spent']), 'unmapped_committed' => $r($pos['unmapped']['committed']),
            'totals' => array_map($r, $t),
            'documents' => array_map(static fn ($d) => ['source' => $d['source'], 'document_id' => $d['document_id'], 'head_type_id' => $d['head_type_id'], 'amount' => $d['amount']], $pos['documents'])];
    }

    // =============================================================== revisions

    /**
     * {kind, reason, agency_letter_no?, agency_letter_date?, new_end_date? (extension), new_pi_staff_id? + effective_from? (pi_change),
     *  lines?: [{head_type_id, year_no, delta}] (reappropriation, additional_grant, cut)} Research cell or PI; checked again when sent.
     */
    public function createRevision(array $actor, int $projectId, array $input): array
    {
        $this->assertRshReady($actor);
        $p = $this->requireProject($actor, $projectId);
        $this->assertCanManage($actor, $p);
        $this->assertProjectActive($p);
        [$row, $lines] = $this->validateRevision($actor, $p, $input);
        $id = $this->model->transaction(function () use ($actor, $projectId, $row, $lines) {
            $this->model->lockRshSettings($actor['branch_id']);
            $no = $this->model->maxOf(UniversityResearchModel::REVISIONS, 'revision_no', ['project_id' => $projectId]) + 1;
            $id = $this->model->insert(UniversityResearchModel::REVISIONS, $row + ['fk_branchID' => $actor['branch_id'], 'project_id' => $projectId, 'revision_no' => $no, 'created_by' => (int) $actor['id']]);
            foreach ($lines as $l) {
                $this->model->insert(UniversityResearchModel::REVISION_LINES, ['revision_id' => $id, 'head_type_id' => $l['head_type_id'], 'year_no' => $l['year_no'], 'delta' => self::rupees($l['delta'])]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['lines' => count($lines)], 'Project revision drafted');

        return $this->revision($actor, $id);
    }

    public function revision(array $actor, int $id): array
    {
        $this->assertRshReady($actor);
        $r = $this->model->row(UniversityResearchModel::REVISIONS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($r === null) {
            throw UniversityException::notFound('Revision not found.');
        }
        $this->requireProject($actor, (int) $r['project_id']);

        return $this->presentRevision($r);
    }

    public function submitRevision(array $actor, int $id): array
    {
        $this->assertRshReady($actor);
        $r = $this->model->row(UniversityResearchModel::REVISIONS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($r === null) {
            throw UniversityException::notFound('Revision not found.');
        }
        $p = $this->requireProject($actor, (int) $r['project_id']);
        $this->assertCanManage($actor, $p);
        $this->assertProjectActive($p);
        $this->model->transaction(function () use ($actor, $id, $p) {
            $this->model->lockRshSettings($actor['branch_id']);
            $r = $this->model->row(UniversityResearchModel::REVISIONS, ['id' => $id], true);
            if ($r['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft revision can be sent for approval.', 'INVALID_STATUS');
            }
            $this->checkRevision($p, $r, $this->model->rows(UniversityResearchModel::REVISION_LINES, ['revision_id' => $id]));
            // In approval before M4 starts: a chain that approves at once must find the document waiting.
            $this->model->update(UniversityResearchModel::REVISIONS, ['id' => $id], ['status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_rsh_revision', $id, $r['workflow_instance_id'] === null ? null : (int) $r['workflow_instance_id'], (int) $p['org_unit_id'],
                $p['code'] . ' rev ' . $r['revision_no'] . ' ' . $r['kind']);
            $this->model->update(UniversityResearchModel::REVISIONS, ['id' => $id], ['workflow_instance_id' => $instance]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Project revision sent for approval');

        return $this->revision($actor, $id);
    }

    public function cancelRevision(array $actor, int $id): array
    {
        $this->assertRshReady($actor);
        $r = $this->model->row(UniversityResearchModel::REVISIONS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($r === null) {
            throw UniversityException::notFound('Revision not found.');
        }
        $this->assertCanManage($actor, $this->requireProject($actor, (int) $r['project_id']));
        if ($r['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft revision can be cancelled (withdraw one in approval first).', 'INVALID_STATUS');
        }
        $this->model->update(UniversityResearchModel::REVISIONS, ['id' => $id], ['status' => 'cancelled']);
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'cancelled'], 'Project revision cancelled');

        return $this->revision($actor, $id);
    }

    /** Applies an approved revision to the heads, the M5 project (amount, end date, PI) and the kept output. */
    public function decideRevision(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return; // sent or resubmitted: the service set in_approval itself
        }
        $this->model->lockRshSettings($branchId);
        $r = $this->model->row(UniversityResearchModel::REVISIONS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($r === null || $r['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->update(UniversityResearchModel::REVISIONS, ['id' => $id], ['status' => $status === 'rejected' ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId,
                'decided_at' => $status === 'rejected' ? ($this->now)() : null]);

            return;
        }
        $pid = (int) $r['project_id'];
        $p = $this->model->project($branchId, $pid, true);
        $lines = $this->model->rows(UniversityResearchModel::REVISION_LINES, ['revision_id' => $id]);
        $this->checkRevision($p, $r, $lines);
        $sum = 0;
        foreach ($lines as $l) {
            $delta = self::dbPaise($l['delta']);
            $sum += $delta;
            $h = $this->model->row(UniversityResearchModel::PROJECT_HEADS, ['project_id' => $pid, 'head_type_id' => (int) $l['head_type_id'], 'year_no' => (int) $l['year_no']]);
            if ($h === null) {
                $this->model->insert(UniversityResearchModel::PROJECT_HEADS, ['project_id' => $pid, 'head_type_id' => (int) $l['head_type_id'], 'year_no' => (int) $l['year_no'],
                    'sanctioned' => self::rupees($delta), 'original' => '0.00']);
            } else {
                $this->model->update(UniversityResearchModel::PROJECT_HEADS, ['id' => (int) $h['id']], ['sanctioned' => self::rupees(self::dbPaise($h['sanctioned']) + $delta)]);
            }
        }
        $fin = [];
        if ($sum !== 0) {
            $fin['sanctioned_amount'] = self::rupees(self::dbPaise($p['sanctioned_amount']) + $sum);
        }
        if ($r['kind'] === 'extension') {
            $fin['end_date'] = $r['new_end_date'];
            $years = (int) (new DateTime($p['start_date']))->diff(new DateTime($r['new_end_date']))->y + 1;
            if ($years > (int) $p['project_years']) {
                $this->model->update(UniversityResearchModel::PROJECTS, ['project_id' => $pid], ['project_years' => min(10, $years)]);
            }
        }
        if ($r['kind'] === 'pi_change') {
            $from = $r['effective_from'] ?? ($this->today)();
            $before = (new DateTime($from))->modify('-1 day')->format('Y-m-d');
            foreach ($this->model->people($pid) as $x) {
                if ($x['role'] === 'pi' && $x['to_date'] === null) {
                    $this->model->update(UniversityResearchModel::PEOPLE, ['id' => (int) $x['id']], ['to_date' => max($before, $x['from_date'])]);
                }
                if ($x['role'] === 'co_pi' && $x['to_date'] === null && (int) $x['staff_id'] === (int) $r['new_pi_staff_id']) {
                    $this->model->update(UniversityResearchModel::PEOPLE, ['id' => (int) $x['id']], ['to_date' => max($before, $x['from_date'])]);
                }
            }
            $this->model->insert(UniversityResearchModel::PEOPLE, ['project_id' => $pid, 'role' => 'pi', 'staff_id' => (int) $r['new_pi_staff_id'], 'from_date' => $from]);
            $fin['pi_staff_id'] = (int) $r['new_pi_staff_id'];
        }
        if ($fin !== []) {
            $this->model->update(UniversityResearchModel::FIN_PROJECTS, ['id' => $pid], $fin);
        }
        $this->model->update(UniversityResearchModel::REVISIONS, ['id' => $id], ['status' => 'approved', 'workflow_instance_id' => $instanceId, 'decided_at' => ($this->now)()]);
        $this->keepProjectOutput($this->approverActor($branchId, $instanceId), $pid);
    }

    private function validateRevision(array $actor, array $p, array $input): array
    {
        $b = $actor['branch_id'];
        $errors = [];
        $row = ['kind' => $this->choice($input['kind'] ?? null, self::REVISION_KINDS, 'kind', $errors, null, 'Kind'),
            'reason' => $this->text($input['reason'] ?? null, 1000, 'reason', $errors, true, 'Reason'),
            'agency_letter_no' => $this->text($input['agency_letter_no'] ?? null, 100, 'agency_letter_no', $errors, false, 'Agency letter number'),
            'agency_letter_date' => $this->date($input['agency_letter_date'] ?? null, 'agency_letter_date', $errors, false, 'Agency letter date'),
            'new_end_date' => null, 'new_pi_staff_id' => null, 'effective_from' => null];
        $lines = [];
        if ($row['kind'] === 'extension') {
            $row['new_end_date'] = $this->date($input['new_end_date'] ?? null, 'new_end_date', $errors, true, 'New end date');
        }
        if ($row['kind'] === 'pi_change') {
            $sid = self::id($input['new_pi_staff_id'] ?? null);
            if ($sid === null || $this->model->staff($b, $sid) === null) {
                $errors['new_pi_staff_id'] = 'Choose the new PI (a staff member).';
            }
            $row['new_pi_staff_id'] = $sid;
            $row['effective_from'] = $this->date($input['effective_from'] ?? ($this->today)(), 'effective_from', $errors, true, 'Effective from');
        }
        if (in_array($row['kind'], ['reappropriation', 'additional_grant', 'cut'], true)) {
            $list = $input['lines'] ?? null;
            if (!is_array($list) || !array_is_list($list) || $list === [] || count($list) > 100) {
                $errors['lines'] = 'Lines: a list of {head_type_id, year_no, delta}.';
            } else {
                $types = array_column($this->model->headTypes($b, true), null, 'id');
                foreach ($list as $n => $l) {
                    $l = is_array($l) ? $l : [];
                    $tid = self::id($l['head_type_id'] ?? null);
                    if ($tid === null || !isset($types[$tid])) {
                        $errors["lines.$n.head_type_id"] = 'Choose an active agency head.';
                        continue;
                    }
                    $year = $this->intIn($l['year_no'] ?? null, 1, 10, "lines.$n.year_no", $errors, 'Project year');
                    $text = is_scalar($l['delta'] ?? null) ? trim((string) $l['delta']) : '';
                    $neg = str_starts_with($text, '-');
                    $abs = self::paise(ltrim($text, '-+'));
                    if ($abs === null || $abs === 0) {
                        $errors["lines.$n.delta"] = 'Delta: a non-zero amount (negative to reduce), with up to 2 decimals.';
                        continue;
                    }
                    if ($year === null) {
                        continue;
                    }
                    if (isset($lines[$tid . ':' . $year])) {
                        $errors["lines.$n.year_no"] = 'This head and year are listed twice.';
                        continue;
                    }
                    $lines[$tid . ':' . $year] = ['head_type_id' => $tid, 'year_no' => $year, 'delta' => $neg ? -$abs : $abs];
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $lines = array_values($lines);
        $this->checkRevision($p, $row, array_map(static fn ($l) => ['delta' => self::rupees($l['delta'])] + $l, $lines));

        return [$row, $lines];
    }

    /** Rules of a revision against the project now (when drafted, sent and approved). */
    private function checkRevision(array $p, array $r, array $lines): void
    {
        $errors = [];
        $s = $this->rshSettings((int) $p['fk_branchID']);
        $deltas = array_map(static fn ($l) => self::dbPaise($l['delta']), $lines);
        $letter = $r['agency_letter_no'] !== null && $r['agency_letter_no'] !== '';
        switch ($r['kind']) {
            case 'reappropriation':
                if (count($lines) < 2 || array_sum($deltas) !== 0) {
                    $errors['lines'] = 'A re-appropriation moves money between heads: at least two lines adding up to 0.';
                }
                break;
            case 'additional_grant':
                if (array_filter($deltas, static fn ($d) => $d <= 0) !== []) {
                    $errors['lines'] = 'An additional grant only adds to heads.';
                }
                break;
            case 'cut':
                if (array_filter($deltas, static fn ($d) => $d >= 0) !== []) {
                    $errors['lines'] = 'A cut only reduces heads.';
                }
                break;
            case 'extension':
                if ($r['new_end_date'] <= $p['end_date']) {
                    $errors['new_end_date'] = 'The new end date must be after ' . $p['end_date'] . '.';
                } elseif ($r['new_end_date'] > (new DateTime($p['start_date']))->modify('+10 years -1 day')->format('Y-m-d')) {
                    $errors['new_end_date'] = 'A project runs at most 10 years.';
                }
                break;
            case 'pi_change':
                if ((int) $r['new_pi_staff_id'] === (int) $p['pi_staff_id']) {
                    $errors['new_pi_staff_id'] = 'This person is the PI already.';
                }
                break;
        }
        if ($r['kind'] !== 'reappropriation' && !$letter) {
            $errors['agency_letter_no'] = 'The agency letter is needed for this change.';
        }
        if (in_array($r['kind'], ['reappropriation', 'cut'], true) && $lines !== [] && !isset($errors['lines'])) {
            $pos = $this->control()->position((int) $p['fk_branchID'], (int) $p['id']);
            $heads = $this->model->projectHeads((int) $p['id']);
            foreach ($lines as $n => $l) {
                $t = (int) $l['head_type_id'];
                $total = 0;
                $original = 0;
                foreach ($heads as $h) {
                    if ((int) $h['head_type_id'] === $t) {
                        $total += self::dbPaise($h['sanctioned']);
                        $original += self::dbPaise($h['original']);
                    }
                }
                $d = self::dbPaise($l['delta']);
                if ($d < 0 && $total + $d < ($pos['heads'][$t]['spent'] ?? 0) + ($pos['heads'][$t]['committed'] ?? 0)) {
                    $errors["lines.$n.delta"] = 'The head would fall below what is spent and committed on it.';
                }
                if ($r['kind'] === 'reappropriation' && $d > 0 && !$letter && $d > self::percentOf($original, $s['reappropriation_free_pct'])) {
                    $errors["lines.$n.delta"] = 'More than ' . $s['reappropriation_free_pct'] . '% of the head\'s original sanction: the agency letter is needed.';
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
    }

    private function presentRevision(array $r): array
    {
        return ['id' => (int) $r['id'], 'project_id' => (int) $r['project_id'], 'revision_no' => (int) $r['revision_no'], 'kind' => $r['kind'], 'reason' => $r['reason'],
            'agency_letter_no' => $r['agency_letter_no'], 'agency_letter_date' => $r['agency_letter_date'], 'new_end_date' => $r['new_end_date'],
            'new_pi_staff_id' => $r['new_pi_staff_id'] === null ? null : (int) $r['new_pi_staff_id'], 'effective_from' => $r['effective_from'], 'status' => $r['status'],
            'workflow_instance_id' => $r['workflow_instance_id'] === null ? null : (int) $r['workflow_instance_id'], 'decided_at' => $r['decided_at'],
            'lines' => array_map(static fn ($l) => ['head_type_id' => (int) $l['head_type_id'], 'year_no' => (int) $l['year_no'], 'delta' => $l['delta']],
                $this->model->rows(UniversityResearchModel::REVISION_LINES, ['revision_id' => (int) $r['id']]))];
    }
}
