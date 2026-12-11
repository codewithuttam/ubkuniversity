<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityResearchSupport.php';

/**
 * Project staff and their pay (M13-Q6). Not on the school payroll.
 *
 * - Engagement (research cell or PI): post, person (staff, student or a
 *   named outsider with PAN and bank), dates within the project, monthly
 *   amount (the rate list on the start date unless overridden with a
 *   reason) and HRA % -> M4 uni_rsh_engagement; the whole cost is checked
 *   against the manpower head when sent. Approval makes it active with a
 *   letter (PDF); it ends on its end date or earlier by the cell / PI.
 * - Pay sheet per project and month: lines for the engagements running in
 *   the month, pro-rated by days; TDS and other deductions per line ->
 *   M4 uni_rsh_pay_sheet (checked against the manpower head). Approval posts
 *   uni_rsh_pay / posted: Dr manpower (project + the manpower head's first
 *   budget head), Cr tds_payable, Cr other_deductions, Cr bank (net). The
 *   finance office records the payment reference of each line.
 */
class UniversityResearchStaffService
{
    use UniversityFacultySupport;
    use UniversityResearchSupport;

    public const POSTS = ['jrf', 'srf', 'ra', 'project_associate', 'project_assistant', 'field_worker', 'other'];

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private ?UniversityWorkflowService $workflow;
    private $today;
    private $now;
    private $finance;
    private $poster;
    private ?string $fileRoot = null;
    private $pdf;

    public function __construct($model, ?UniversityScopeService $scopes, $finance, ?callable $poster, ?callable $audit = null, ?UniversityWorkflowService $workflow = null,
        ?callable $today = null, ?callable $now = null, $pdf = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->finance = $finance;
        $this->poster = $poster;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->pdf = $pdf;
        $this->auditModule = 'UniversityResearch';
    }

    public static function workflowListeners($model, $finance, ?callable $poster, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_rsh_engagement' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $finance, $poster, $today, $now): void {
                (new self($model, null, $finance, $poster, null, null, $today, $now))->decideEngagement($branchId, $id, $status, $instanceId);
            },
            'uni_rsh_pay_sheet' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $finance, $poster, $today, $now): void {
                (new self($model, null, $finance, $poster, null, null, $today, $now))->decidePaySheet($branchId, $id, $status, $instanceId);
            },
        ];
    }

    public static function piResolvers($model): array
    {
        return [
            'uni_rsh_engagement' => static function (int $branchId, int $id) use ($model): ?array {
                $e = $model->row(UniversityResearchModel::ENGAGEMENTS, ['id' => $id, 'fk_branchID' => $branchId]);

                return $e === null ? null : $model->projectPis([(int) $e['project_id']]);
            },
            'uni_rsh_pay_sheet' => static function (int $branchId, int $id) use ($model): ?array {
                $s = $model->row(UniversityResearchModel::PAY_SHEETS, ['id' => $id, 'fk_branchID' => $branchId]);

                return $s === null ? null : $model->projectPis([(int) $s['project_id']]);
            },
        ];
    }

    // =============================================================== engagements

    /** Filters: project_id, status, post. */
    public function engagements(array $actor, array $filters = []): array
    {
        $this->assertRshReady($actor);
        $this->endDue($actor['branch_id']);
        $f = $this->projectFilter($actor);
        if (($v = self::id($filters['project_id'] ?? null)) !== null) {
            $f['project_id'] = $v;
        }
        if (in_array($filters['status'] ?? null, ['draft', 'in_approval', 'active', 'ended', 'rejected', 'cancelled'], true)) {
            $f['status'] = $filters['status'];
        }
        if (in_array($filters['post'] ?? null, self::POSTS, true)) {
            $f['post'] = $filters['post'];
        }

        return array_map([$this, 'presentEngagement'], $this->model->engagements($actor['branch_id'], $f));
    }

    public function engagement(array $actor, int $id): array
    {
        $this->assertRshReady($actor);

        return $this->presentEngagement($this->requireEngagement($actor, $id));
    }

    /**
     * {post, post_title?, person_kind: staff | student | outsider, staff_id? | student_id? | person_name, pan?, bank_account?, ifsc?, bank_name?, from_date, to_date,
     *  monthly_amount?, hra_pct?, rate_override_reason?} Research cell or PI.
     */
    public function createEngagement(array $actor, int $projectId, array $input): array
    {
        $this->assertRshReady($actor);
        $p = $this->requireProject($actor, $projectId);
        $this->assertCanManage($actor, $p);
        $this->assertProjectActive($p);
        $row = $this->validateEngagement($actor, $p, $input, null);
        $id = $this->model->transaction(function () use ($actor, $projectId, $row) {
            $this->model->lockRshSettings($actor['branch_id']);

            return $this->model->insert(UniversityResearchModel::ENGAGEMENTS, $row + ['fk_branchID' => $actor['branch_id'], 'project_id' => $projectId,
                'engagement_no' => $this->takeNo($actor['branch_id'], 'engagement'), 'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], array_diff_key($row, ['bank_account' => 1, 'pan' => 1]), 'Project staff engagement drafted');

        return $this->engagement($actor, $id);
    }

    public function updateEngagement(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $e = $this->requireEngagement($actor, $id);
        $p = $this->requireProject($actor, (int) $e['project_id']);
        $this->assertCanManage($actor, $p);
        if ($e['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft engagement can be changed.', 'INVALID_STATUS');
        }
        $row = $this->validateEngagement($actor, $p, $input + $e, $e);
        $this->model->update(UniversityResearchModel::ENGAGEMENTS, ['id' => $id], $row);
        $this->log($actor, 'UPDATE', $id, [], array_diff_key($row, ['bank_account' => 1, 'pan' => 1]), 'Project staff engagement changed');

        return $this->engagement($actor, $id);
    }

    public function submitEngagement(array $actor, int $id): array
    {
        $this->assertRshReady($actor);
        $e = $this->requireEngagement($actor, $id);
        $p = $this->requireProject($actor, (int) $e['project_id']);
        $this->assertCanManage($actor, $p);
        $this->assertProjectActive($p);
        $warnings = $this->model->transaction(function () use ($actor, $id, $p) {
            $this->model->lockRshSettings($actor['branch_id']);
            $e = $this->model->row(UniversityResearchModel::ENGAGEMENTS, ['id' => $id], true);
            if ($e['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft engagement can be sent for approval.', 'INVALID_STATUS');
            }
            $warnings = $this->control()->check($actor['branch_id'], [['project_id' => (int) $p['id'], 'head_type_id' => $this->manpowerType($p), 'date' => $e['from_date'],
                'amount' => UniversityResearchControl::engagementRemaining($e, null), 'field' => 'monthly_amount']], ['uni_rsh_engagement' => $id]);
            // In approval before M4 starts: a chain that approves at once must find the document waiting.
            $this->model->update(UniversityResearchModel::ENGAGEMENTS, ['id' => $id], ['status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_rsh_engagement', $id, $e['workflow_instance_id'] === null ? null : (int) $e['workflow_instance_id'], (int) $p['org_unit_id'],
                $e['engagement_no'] . ' ' . $e['person_name'], $e['monthly_amount']);
            $this->model->update(UniversityResearchModel::ENGAGEMENTS, ['id' => $id], ['workflow_instance_id' => $instance]);

            return $warnings;
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Project staff engagement sent for approval');

        return $this->engagement($actor, $id) + ['warnings' => $warnings];
    }

    public function decideEngagement(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return; // sent or resubmitted: the service set in_approval itself
        }
        $this->model->lockRshSettings($branchId);
        $e = $this->model->row(UniversityResearchModel::ENGAGEMENTS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($e === null || $e['status'] !== 'in_approval') {
            return;
        }
        $this->model->update(UniversityResearchModel::ENGAGEMENTS, ['id' => $id], ['workflow_instance_id' => $instanceId,
            'status' => $status === 'approved' ? 'active' : ($status === 'rejected' ? 'rejected' : 'draft')] + ($status === 'approved' ? ['letter_no' => $e['engagement_no']] : []));
    }

    /** {ended_on?, reason} Research cell or PI: an active engagement ends early. A draft is cancelled instead. */
    public function endEngagement(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $e = $this->requireEngagement($actor, $id);
        $this->assertCanManage($actor, $this->requireProject($actor, (int) $e['project_id']));
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 300, 'reason', $errors, true, 'Reason');
        if ($e['status'] === 'draft') {
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $this->model->update(UniversityResearchModel::ENGAGEMENTS, ['id' => $id], ['status' => 'cancelled', 'end_reason' => $reason]);
            $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'cancelled'], 'Project staff engagement cancelled');

            return $this->engagement($actor, $id);
        }
        $on = $this->date($input['ended_on'] ?? ($this->today)(), 'ended_on', $errors, true, 'Ended on');
        if ($e['status'] !== 'active') {
            throw UniversityException::conflict('Only an active engagement can end.', 'INVALID_STATUS');
        }
        if ($on !== null && ($on < $e['from_date'] || $on > $e['to_date'])) {
            $errors['ended_on'] = 'The end must be within ' . $e['from_date'] . ' and ' . $e['to_date'] . '.';
        }
        if ($on !== null && ($paid = $this->lastPaidDay($id)) !== null && $on < $paid) {
            $errors['ended_on'] = 'Pay sheets cover this engagement up to ' . $paid . '.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->update(UniversityResearchModel::ENGAGEMENTS, ['id' => $id], ['status' => 'ended', 'to_date' => $on, 'ended_on' => $on, 'end_reason' => $reason]);
        $this->log($actor, 'UPDATE', $id, ['status' => 'active', 'to_date' => $e['to_date']], ['status' => 'ended', 'ended_on' => $on, 'reason' => $reason], 'Project staff engagement ended');

        return $this->engagement($actor, $id);
    }

    public function engagementLetter(array $actor, int $id, string $universityName): array
    {
        $this->assertRshReady($actor);
        $e = $this->requireEngagement($actor, $id);
        if ($e['letter_no'] === null) {
            throw UniversityException::conflict('The engagement is not approved yet.', 'NOT_APPROVED');
        }
        $p = $this->model->project($actor['branch_id'], (int) $e['project_id']);
        $body = '<h2>' . self::h($universityName) . '</h2><p>No. ' . self::h($e['letter_no']) . ' &nbsp; Date ' . self::h(($this->today)()) . '</p>'
            . '<p>To,<br>' . self::h($e['person_name']) . '</p><p><b>Subject:</b> Engagement as ' . self::h($e['post_title'] ?: strtoupper(str_replace('_', ' ', $e['post']))) . ' in the project '
            . self::h($p['code'] . ' — ' . $p['title']) . ' (' . self::h($p['agency_name']) . ')</p><p>You are engaged from ' . self::h($e['from_date']) . ' to ' . self::h($e['to_date'])
            . ' on a consolidated monthly amount of Rs. ' . self::h($e['monthly_amount']) . ((float) $e['hra_pct'] > 0 ? ' plus HRA at ' . self::h($e['hra_pct']) . '%' : '')
            . '. The engagement is co-terminus with the project and gives no claim to a post in the university.</p><p><br>Principal Investigator &nbsp;&nbsp;&nbsp;&nbsp; Registrar</p>';

        return $this->pdfOf('engagement-' . $e['engagement_no'], $body);
    }

    private function validateEngagement(array $actor, array $p, array $input, ?array $old): array
    {
        $b = $actor['branch_id'];
        $errors = [];
        $row = ['post' => $this->choice($input['post'] ?? null, self::POSTS, 'post', $errors, null, 'Post'),
            'post_title' => $this->text($input['post_title'] ?? null, 100, 'post_title', $errors, false, 'Post title'),
            'person_kind' => $this->choice($input['person_kind'] ?? null, ['staff', 'student', 'outsider'], 'person_kind', $errors, null, 'Person'),
            'staff_id' => null, 'student_id' => null,
            'pan' => $this->text($input['pan'] ?? null, 10, 'pan', $errors, false, 'PAN'), 'bank_account' => $this->text($input['bank_account'] ?? null, 30, 'bank_account', $errors, false, 'Bank account'),
            'ifsc' => $this->text($input['ifsc'] ?? null, 11, 'ifsc', $errors, false, 'IFSC'), 'bank_name' => $this->text($input['bank_name'] ?? null, 100, 'bank_name', $errors, false, 'Bank'),
            'from_date' => $this->date($input['from_date'] ?? null, 'from_date', $errors, true, 'From date'), 'to_date' => $this->date($input['to_date'] ?? null, 'to_date', $errors, true, 'To date'),
            'hra_pct' => ($input['hra_pct'] ?? null) === null || $input['hra_pct'] === '' ? null : $this->decimal($input['hra_pct'], 2, '100', 'hra_pct', $errors, true, 'HRA %'),
            'rate_override_reason' => $this->text($input['rate_override_reason'] ?? null, 300, 'rate_override_reason', $errors, false, 'Reason')];
        $name = null;
        if ($row['person_kind'] === 'staff') {
            $sid = self::id($input['staff_id'] ?? null);
            $s = $sid === null ? null : $this->model->staff($b, $sid);
            if ($s === null) {
                $errors['staff_id'] = 'Choose a staff member.';
            } else {
                $row['staff_id'] = $sid;
                $name = trim(($s['name'] ?? '') . ' ' . ($s['surname'] ?? ''));
            }
        } elseif ($row['person_kind'] === 'student') {
            $stid = self::id($input['student_id'] ?? null);
            $st = $stid === null ? null : $this->model->student($stid);
            if ($st === null) {
                $errors['student_id'] = 'Choose a student (scholar).';
            } else {
                $row['student_id'] = $stid;
                $name = $st['name'];
            }
        }
        $row['person_name'] = $this->text($input['person_name'] ?? $name, 150, 'person_name', $errors, true, 'Name');
        if ($row['pan'] !== null) {
            $row['pan'] = strtoupper($row['pan']);
            if (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $row['pan'])) {
                $errors['pan'] = 'PAN: 10 characters (AAAAA9999A).';
            }
        }
        if ($row['ifsc'] !== null) {
            $row['ifsc'] = strtoupper($row['ifsc']);
            if (!preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $row['ifsc'])) {
                $errors['ifsc'] = 'IFSC: 11 characters (AAAA0XXXXXX).';
            }
        }
        if ($row['person_kind'] === 'outsider' && ($row['bank_account'] === null || $row['ifsc'] === null)) {
            $errors['bank_account'] = 'Bank account and IFSC are needed to pay an outsider.';
        }
        if ($row['from_date'] !== null && $row['to_date'] !== null) {
            if ($row['to_date'] < $row['from_date']) {
                $errors['to_date'] = 'To date must be on or after from date.';
            } elseif ($row['from_date'] < (string) $p['start_date'] || $row['to_date'] > (string) $p['end_date']) {
                $errors['to_date'] = 'The engagement must lie within the project (' . $p['start_date'] . ' to ' . $p['end_date'] . ').';
            }
        }
        $rate = $row['post'] !== null && $row['from_date'] !== null ? $this->model->rateOn($b, $row['post'], $row['from_date']) : null;
        $amount = ($input['monthly_amount'] ?? null) === null || $input['monthly_amount'] === '' ? ($rate === null ? null : self::dbPaise($rate['monthly_amount']))
            : $this->amountIn($input['monthly_amount'], 'monthly_amount', $errors, true, 'Monthly amount');
        if ($amount === null && !isset($errors['monthly_amount'])) {
            $errors['monthly_amount'] = 'Monthly amount is required (no rate is listed for this post on the start date).';
        }
        $row['hra_pct'] ??= $rate['hra_pct'] ?? '0.00';
        if ($amount !== null && $rate !== null && ($amount !== self::dbPaise($rate['monthly_amount']) || $row['hra_pct'] !== $rate['hra_pct']) && $row['rate_override_reason'] === null) {
            $errors['rate_override_reason'] = 'The amount differs from the rate list (' . $rate['monthly_amount'] . ', HRA ' . $rate['hra_pct'] . '%): give the reason.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $row['monthly_amount'] = self::rupees($amount);

        return $row;
    }

    private function requireEngagement(array $actor, int $id): array
    {
        $e = $this->model->row(UniversityResearchModel::ENGAGEMENTS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($e === null) {
            throw UniversityException::notFound('Engagement not found.');
        }
        $this->requireProject($actor, (int) $e['project_id']);

        return $e;
    }

    /** Active engagements past their end date become ended. */
    private function endDue(int $branchId): void
    {
        $today = ($this->today)();
        $this->model->db->query('UPDATE ' . UniversityResearchModel::ENGAGEMENTS . " SET status = 'ended', ended_on = to_date WHERE fk_branchID = ? AND status = 'active' AND to_date < ?", [$branchId, $today]);
    }

    private function lastPaidDay(int $engagementId): ?string
    {
        $row = $this->model->db->select('MAX(s.month) AS m', false)->from(UniversityResearchModel::PAY_LINES . ' l')->join(UniversityResearchModel::PAY_SHEETS . ' s', 's.id = l.sheet_id')
            ->where('l.engagement_id', $engagementId)->where_in('s.status', ['draft', 'in_approval', 'posted'])->get()->row_array();

        return $row && $row['m'] !== null ? (new DateTime($row['m'] . '-01'))->modify('last day of this month')->format('Y-m-d') : null;
    }

    private function projectFilter(array $actor): array
    {
        if ($this->isCell($actor) || $this->isFinance($actor)) {
            return [];
        }
        $ids = array_map(static fn ($p) => (int) $p['id'], $this->model->projects($actor['branch_id'], $this->listScope($actor)));

        return ['project_ids' => $ids];
    }

    private function manpowerType(array $p): ?int
    {
        foreach ($this->model->projectHeads((int) $p['id']) as $h) {
            if ($h['kind'] === 'manpower') {
                return (int) $h['head_type_id'];
            }
        }
        throw UniversityException::conflict('Project ' . $p['code'] . ' has no manpower head sanctioned.', 'NO_MANPOWER_HEAD');
    }

    private function presentEngagement(array $e): array
    {
        return ['id' => (int) $e['id'], 'engagement_no' => $e['engagement_no'], 'project_id' => (int) $e['project_id'], 'project_code' => $e['project_code'] ?? null, 'post' => $e['post'],
            'post_title' => $e['post_title'], 'person_kind' => $e['person_kind'], 'staff_id' => $e['staff_id'] === null ? null : (int) $e['staff_id'],
            'student_id' => $e['student_id'] === null ? null : (int) $e['student_id'], 'person_name' => $e['person_name'], 'pan' => $e['pan'],
            'bank_account' => $e['bank_account'] === null ? null : str_repeat('X', max(0, strlen($e['bank_account']) - 4)) . substr($e['bank_account'], -4), 'ifsc' => $e['ifsc'],
            'bank_name' => $e['bank_name'], 'from_date' => $e['from_date'], 'to_date' => $e['to_date'], 'monthly_amount' => $e['monthly_amount'], 'hra_pct' => $e['hra_pct'],
            'rate_override_reason' => $e['rate_override_reason'], 'status' => $e['status'], 'workflow_instance_id' => $e['workflow_instance_id'] === null ? null : (int) $e['workflow_instance_id'],
            'letter_no' => $e['letter_no'], 'ended_on' => $e['ended_on'], 'end_reason' => $e['end_reason']];
    }

    // =============================================================== pay sheets

    /** Filters: project_id, status, month. */
    public function paySheets(array $actor, array $filters = []): array
    {
        $this->assertRshReady($actor);
        $f = $this->projectFilter($actor);
        if (($v = self::id($filters['project_id'] ?? null)) !== null) {
            $f['project_id'] = $v;
        }
        if (in_array($filters['status'] ?? null, ['draft', 'in_approval', 'posted', 'rejected', 'cancelled'], true)) {
            $f['status'] = $filters['status'];
        }
        if (is_string($filters['month'] ?? null) && preg_match('/^\d{4}-\d{2}$/', $filters['month'])) {
            $f['month'] = $filters['month'];
        }

        return array_map(fn ($s) => $this->presentSheet($s, false), $this->model->paySheets($actor['branch_id'], $f));
    }

    public function paySheet(array $actor, int $id): array
    {
        $this->assertRshReady($actor);

        return $this->presentSheet($this->requireSheet($actor, $id), true);
    }

    /** {month: YYYY-MM} Research cell or PI: lines for the engagements running in the month and not on another live sheet of it. */
    public function createPaySheet(array $actor, int $projectId, array $input): array
    {
        $this->assertRshReady($actor);
        $p = $this->requireProject($actor, $projectId);
        $this->assertCanManage($actor, $p);
        $this->assertProjectActive($p);
        $this->endDue($actor['branch_id']);
        $month = is_string($input['month'] ?? null) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $input['month']) ? $input['month'] : null;
        if ($month === null) {
            throw UniversityException::validation(['month' => 'Month: YYYY-MM.']);
        }
        if ($month > substr(($this->today)(), 0, 7)) {
            throw UniversityException::validation(['month' => 'Pay is made for a month that has started.']);
        }
        $first = $month . '-01';
        $last = (new DateTime($first))->modify('last day of this month')->format('Y-m-d');
        $daysInMonth = (int) substr($last, 8, 2);
        $id = $this->model->transaction(function () use ($actor, $projectId, $month, $first, $last, $daysInMonth) {
            $this->model->lockRshSettings($actor['branch_id']);
            if ($this->model->row(UniversityResearchModel::PAY_SHEETS, ['live_key' => $projectId . ':' . $month]) !== null) {
                throw UniversityException::conflict('A pay sheet for ' . $month . ' exists for this project.', 'SHEET_EXISTS');
            }
            $lines = [];
            foreach ($this->model->db->where('project_id', $projectId)->where_in('status', ['active', 'ended'])->where('from_date <=', $last)->where('to_date >=', $first)
                ->get(UniversityResearchModel::ENGAGEMENTS)->result_array() as $e) {
                $from = max($first, $e['from_date']);
                $to = min($last, $e['to_date']);
                $days = (int) (new DateTime($from))->diff(new DateTime($to))->days + 1;
                $base = intdiv(self::dbPaise($e['monthly_amount']) * $days + intdiv($daysInMonth, 2), $daysInMonth);
                $hra = self::percentOf($base, (string) $e['hra_pct']);
                $lines[] = ['engagement_id' => (int) $e['id'], 'days_payable' => $days, 'days_in_month' => $daysInMonth, 'base_amount' => self::rupees($base), 'hra_amount' => self::rupees($hra),
                    'gross' => self::rupees($base + $hra), 'tds' => '0.00', 'other_deduction' => '0.00', 'net' => self::rupees($base + $hra)];
            }
            if ($lines === []) {
                throw UniversityException::conflict('No approved engagement runs in ' . $month . '.', 'NO_ENGAGEMENTS');
            }
            $id = $this->model->insert(UniversityResearchModel::PAY_SHEETS, ['fk_branchID' => $actor['branch_id'], 'project_id' => $projectId, 'month' => $month, 'created_by' => (int) $actor['id']]);
            foreach ($lines as $l) {
                $this->model->insert(UniversityResearchModel::PAY_LINES, $l + ['sheet_id' => $id]);
            }
            $this->retotal($id);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['project_id' => $projectId, 'month' => $month], 'Project pay sheet made');

        return $this->paySheet($actor, $id);
    }

    /** {lines: [{line_id, days_payable?, tds?, other_deduction?}]} draft only. */
    public function updatePayLines(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $s = $this->requireSheet($actor, $id);
        $this->assertCanManage($actor, $this->requireProject($actor, (int) $s['project_id']));
        if ($s['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft pay sheet can be changed.', 'INVALID_STATUS');
        }
        $list = $input['lines'] ?? null;
        if (!is_array($list) || !array_is_list($list) || $list === []) {
            throw UniversityException::validation(['lines' => 'Lines: a list of {line_id, days_payable?, tds?, other_deduction?}.']);
        }
        $errors = [];
        $updates = [];
        foreach ($list as $n => $x) {
            $x = is_array($x) ? $x : [];
            $l = ($lid = self::id($x['line_id'] ?? null)) === null ? null : $this->model->row(UniversityResearchModel::PAY_LINES, ['id' => $lid, 'sheet_id' => $id]);
            if ($l === null) {
                $errors["lines.$n.line_id"] = 'Line not found on this sheet.';
                continue;
            }
            $e = $this->model->row(UniversityResearchModel::ENGAGEMENTS, ['id' => (int) $l['engagement_id']]);
            $days = array_key_exists('days_payable', $x) ? $this->intIn($x['days_payable'], 0, (int) $l['days_in_month'], "lines.$n.days_payable", $errors, 'Days') : (int) $l['days_payable'];
            $tds = array_key_exists('tds', $x) ? $this->amountIn($x['tds'], "lines.$n.tds", $errors, true, 'TDS', true) : self::dbPaise($l['tds']);
            $other = array_key_exists('other_deduction', $x) ? $this->amountIn($x['other_deduction'], "lines.$n.other_deduction", $errors, true, 'Other deduction', true) : self::dbPaise($l['other_deduction']);
            if ($days === null || $tds === null || $other === null) {
                continue;
            }
            $base = intdiv(self::dbPaise($e['monthly_amount']) * $days + intdiv((int) $l['days_in_month'], 2), (int) $l['days_in_month']);
            $hra = self::percentOf($base, (string) $e['hra_pct']);
            if ($tds + $other > $base + $hra) {
                $errors["lines.$n.tds"] = 'Deductions cannot exceed the gross.';
                continue;
            }
            $updates[(int) $l['id']] = ['days_payable' => $days, 'base_amount' => self::rupees($base), 'hra_amount' => self::rupees($hra), 'gross' => self::rupees($base + $hra),
                'tds' => self::rupees($tds), 'other_deduction' => self::rupees($other), 'net' => self::rupees($base + $hra - $tds - $other)];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($id, $updates) {
            foreach ($updates as $lid => $u) {
                $this->model->update(UniversityResearchModel::PAY_LINES, ['id' => $lid], $u);
            }
            $this->retotal($id);
        });
        $this->log($actor, 'UPDATE', $id, [], ['lines' => count($updates)], 'Project pay sheet changed');

        return $this->paySheet($actor, $id);
    }

    public function submitPaySheet(array $actor, int $id): array
    {
        $this->assertRshReady($actor);
        $s = $this->requireSheet($actor, $id);
        $p = $this->requireProject($actor, (int) $s['project_id']);
        $this->assertCanManage($actor, $p);
        $this->assertProjectActive($p);
        $warnings = $this->model->transaction(function () use ($actor, $id, $p) {
            $this->model->lockRshSettings($actor['branch_id']);
            $s = $this->model->row(UniversityResearchModel::PAY_SHEETS, ['id' => $id], true);
            if ($s['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft pay sheet can be sent for approval.', 'INVALID_STATUS');
            }
            $date = min((new DateTime($s['month'] . '-01'))->modify('last day of this month')->format('Y-m-d'), ($this->today)());
            $warnings = $this->control()->check($actor['branch_id'], [['project_id' => (int) $p['id'], 'head_type_id' => $this->manpowerType($p), 'date' => $date,
                'amount' => self::dbPaise($s['total_gross']), 'field' => 'lines']], ['uni_rsh_pay_sheet' => $id, 'paid_through' => $s['month']]);
            // In approval before M4 starts: a chain that approves at once must find the document waiting.
            $this->model->update(UniversityResearchModel::PAY_SHEETS, ['id' => $id], ['status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_rsh_pay_sheet', $id, $s['workflow_instance_id'] === null ? null : (int) $s['workflow_instance_id'], (int) $p['org_unit_id'],
                $p['code'] . ' pay ' . $s['month'], $s['total_gross']);
            $this->model->update(UniversityResearchModel::PAY_SHEETS, ['id' => $id], ['workflow_instance_id' => $instance]);

            return $warnings;
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Project pay sheet sent for approval');

        return $this->paySheet($actor, $id) + ['warnings' => $warnings];
    }

    /** Approval posts the sheet (approver as the actor); a return gives back the draft. */
    public function decidePaySheet(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return; // sent or resubmitted: the service set in_approval itself
        }
        $this->model->lockRshSettings($branchId);
        $s = $this->model->row(UniversityResearchModel::PAY_SHEETS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($s === null || $s['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->update(UniversityResearchModel::PAY_SHEETS, ['id' => $id], ['status' => $status === 'rejected' ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId]);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $p = $this->model->project($branchId, (int) $s['project_id']);
        $budgetHead = null;
        $type = $this->manpowerType($p);
        foreach ($this->model->headTypeBudgetHeads($branchId)[$type] ?? [] as $h) {
            $budgetHead = (int) $h['id'];
            break;
        }
        if ($budgetHead === null) {
            throw UniversityException::conflict('The manpower head covers no M5 budget head; the research cell maps it first.', 'HEAD_UNMAPPED');
        }
        $tds = 0;
        $other = 0;
        foreach ($this->model->rows(UniversityResearchModel::PAY_LINES, ['sheet_id' => $id]) as $l) {
            $tds += self::dbPaise($l['tds']);
            $other += self::dbPaise($l['other_deduction']);
        }
        $date = min((new DateTime($s['month'] . '-01'))->modify('last day of this month')->format('Y-m-d'), ($this->today)());
        $lines = [['role' => 'manpower', 'entry_type' => 'Dr', 'amount' => $s['total_gross'], 'tags' => ['project_id' => (int) $p['id'], 'budget_head_id' => $budgetHead, 'org_unit_id' => (int) $p['org_unit_id']]]];
        if ($tds > 0) {
            $lines[] = ['role' => 'tds_payable', 'entry_type' => 'Cr', 'amount' => self::rupees($tds)];
        }
        if ($other > 0) {
            $lines[] = ['role' => 'other_deductions', 'entry_type' => 'Cr', 'amount' => self::rupees($other)];
        }
        if (self::dbPaise($s['total_net']) > 0) {
            $lines[] = ['role' => 'bank', 'entry_type' => 'Cr', 'amount' => $s['total_net']];
        }
        $posting = $this->adapter()->post($actor, ['source_module' => 'uni_rsh_pay', 'document_id' => $id, 'event' => 'posted', 'date' => $date, 'voucher_type' => 'Payment',
            'narration' => mb_substr($p['code'] . ' project staff pay ' . $s['month'], 0, 255), 'lines' => $lines]);
        $this->model->update(UniversityResearchModel::PAY_SHEETS, ['id' => $id], ['status' => 'posted', 'workflow_instance_id' => $instanceId, 'posting_id' => $posting['posting_id'], 'posted_on' => $date]);
    }

    public function cancelPaySheet(array $actor, int $id): array
    {
        $this->assertRshReady($actor);
        $s = $this->requireSheet($actor, $id);
        $this->assertCanManage($actor, $this->requireProject($actor, (int) $s['project_id']));
        if ($s['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft pay sheet can be cancelled.', 'INVALID_STATUS');
        }
        $this->model->update(UniversityResearchModel::PAY_SHEETS, ['id' => $id], ['status' => 'cancelled']);
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'cancelled'], 'Project pay sheet cancelled');

        return $this->paySheet($actor, $id);
    }

    /** Finance office. {lines: [{line_id, payment_ref, paid_on?}]} on a posted sheet. */
    public function recordPayments(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertFinance($actor);
        $s = $this->requireSheet($actor, $id);
        if ($s['status'] !== 'posted') {
            throw UniversityException::conflict('Payments are recorded on a posted pay sheet.', 'INVALID_STATUS');
        }
        $list = $input['lines'] ?? null;
        if (!is_array($list) || !array_is_list($list) || $list === []) {
            throw UniversityException::validation(['lines' => 'Lines: a list of {line_id, payment_ref, paid_on?}.']);
        }
        $errors = [];
        $updates = [];
        foreach ($list as $n => $x) {
            $x = is_array($x) ? $x : [];
            $l = ($lid = self::id($x['line_id'] ?? null)) === null ? null : $this->model->row(UniversityResearchModel::PAY_LINES, ['id' => $lid, 'sheet_id' => $id]);
            if ($l === null) {
                $errors["lines.$n.line_id"] = 'Line not found on this sheet.';
                continue;
            }
            $updates[(int) $l['id']] = ['payment_ref' => $this->text($x['payment_ref'] ?? null, 60, "lines.$n.payment_ref", $errors, true, 'Payment reference'),
                'paid_on' => $this->date($x['paid_on'] ?? ($this->today)(), "lines.$n.paid_on", $errors, true, 'Paid on')];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        foreach ($updates as $lid => $u) {
            $this->model->update(UniversityResearchModel::PAY_LINES, ['id' => $lid], $u);
        }
        $this->log($actor, 'UPDATE', $id, [], ['payments' => count($updates)], 'Project pay sheet payments recorded');

        return $this->paySheet($actor, $id);
    }

    private function retotal(int $sheetId): void
    {
        $gross = 0;
        $ded = 0;
        foreach ($this->model->rows(UniversityResearchModel::PAY_LINES, ['sheet_id' => $sheetId]) as $l) {
            $gross += self::dbPaise($l['gross']);
            $ded += self::dbPaise($l['tds']) + self::dbPaise($l['other_deduction']);
        }
        $this->model->update(UniversityResearchModel::PAY_SHEETS, ['id' => $sheetId], ['total_gross' => self::rupees($gross), 'total_deductions' => self::rupees($ded), 'total_net' => self::rupees($gross - $ded)]);
    }

    private function requireSheet(array $actor, int $id): array
    {
        $s = $this->model->row(UniversityResearchModel::PAY_SHEETS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($s === null) {
            throw UniversityException::notFound('Pay sheet not found.');
        }
        $this->requireProject($actor, (int) $s['project_id']);

        return $s;
    }

    private function presentSheet(array $s, bool $detail): array
    {
        $out = ['id' => (int) $s['id'], 'project_id' => (int) $s['project_id'], 'project_code' => $s['project_code'] ?? null, 'month' => $s['month'], 'status' => $s['status'],
            'total_gross' => $s['total_gross'], 'total_deductions' => $s['total_deductions'], 'total_net' => $s['total_net'],
            'workflow_instance_id' => $s['workflow_instance_id'] === null ? null : (int) $s['workflow_instance_id'], 'posting_id' => $s['posting_id'] === null ? null : (int) $s['posting_id'],
            'posted_on' => $s['posted_on']];
        if ($detail) {
            $out['lines'] = array_map(static fn ($l) => ['id' => (int) $l['id'], 'engagement_id' => (int) $l['engagement_id'], 'engagement_no' => $l['engagement_no'], 'person_name' => $l['person_name'],
                'post' => $l['post'], 'days_payable' => (int) $l['days_payable'], 'days_in_month' => (int) $l['days_in_month'], 'base_amount' => $l['base_amount'], 'hra_amount' => $l['hra_amount'],
                'gross' => $l['gross'], 'tds' => $l['tds'], 'other_deduction' => $l['other_deduction'], 'net' => $l['net'], 'payment_ref' => $l['payment_ref'], 'paid_on' => $l['paid_on']],
                $this->model->payLines((int) $s['id']));
        }

        return $out;
    }
}
