<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityResearchSupport.php';

/**
 * Consultancy (M13-Q8) and the distribution of consultancy and royalty money
 * to people (M13-Q8, Q9).
 *
 * - Assignment (research cell, or a staff member leading it): client, scope,
 *   unit, consultants with shares adding up to 100, fee, GST %, SAC, dates,
 *   institution share -> M4 uni_rsh_consultancy. Approval makes the M5
 *   project of type consultancy (code = the assignment number) under the
 *   chosen consultancy fund, and a verified U11a output (kind consultancy).
 * - Invoices in the M13 series (never more than the fee); receipts by the
 *   finance office, uni_rsh_cons_receipt / received: Dr bank (net of TDS),
 *   Dr tds_receivable, Cr consultancy_income (tagged), Cr gst_output.
 * - Distribution (research cell): receipts not yet distributed, less GST and
 *   direct spending tagged to the assignment (consultancy), less the
 *   institution share; the rest split by the shares. M4 uni_rsh_distribution;
 *   approval posts uni_rsh_distribution / posted: Dr share_expense, Cr
 *   staff_payable (net), Cr tds_payable. The institution share simply stays
 *   in the income ledger. Royalty distributions take the IPR's inventors.
 */
class UniversityResearchConsultancyService
{
    use UniversityFacultySupport;
    use UniversityResearchSupport;

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private ?UniversityWorkflowService $workflow;
    private $today;
    private $now;
    private $finance;
    private $poster;
    private ?string $fileRoot;
    private $pdf;

    public function __construct($model, ?UniversityScopeService $scopes, $finance, ?callable $poster, ?callable $audit = null, ?UniversityWorkflowService $workflow = null,
        ?callable $today = null, ?callable $now = null, ?string $fileRoot = null, $pdf = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->finance = $finance;
        $this->poster = $poster;
        $this->audit = $audit;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->fileRoot = $fileRoot;
        $this->pdf = $pdf;
        $this->auditModule = 'UniversityResearch';
    }

    public static function workflowListeners($model, $finance, ?callable $poster, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_rsh_consultancy' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $finance, $poster, $today, $now): void {
                (new self($model, null, $finance, $poster, null, null, $today, $now))->decideConsultancy($branchId, $id, $status, $instanceId);
            },
            'uni_rsh_distribution' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $finance, $poster, $today, $now): void {
                (new self($model, null, $finance, $poster, null, null, $today, $now))->decideDistribution($branchId, $id, $status, $instanceId);
            },
        ];
    }

    public static function piResolvers($model): array
    {
        return [
            'uni_rsh_consultancy' => static function (int $branchId, int $id) use ($model): ?array {
                $c = $model->row(UniversityResearchModel::CONSULTANCIES, ['id' => $id, 'fk_branchID' => $branchId]);

                return $c === null ? null : [(int) $c['lead_staff_id']];
            },
        ];
    }

    // =============================================================== assignments

    /** Filters: status, client_id, org_unit_id. */
    public function consultancies(array $actor, array $filters = []): array
    {
        $this->assertRshReady($actor);
        $f = $this->listScope($actor);
        if (in_array($filters['status'] ?? null, ['draft', 'in_approval', 'active', 'completed', 'rejected', 'cancelled'], true)) {
            $f['status'] = $filters['status'];
        }
        foreach (['client_id', 'org_unit_id'] as $k) {
            if (($v = self::id($filters[$k] ?? null)) !== null) {
                $f[$k] = $v;
            }
        }

        return array_map(fn ($c) => $this->presentConsultancy($c, false), $this->model->consultancies($actor['branch_id'], $f));
    }

    public function consultancy(array $actor, int $id): array
    {
        $this->assertRshReady($actor);

        return $this->presentConsultancy($this->requireConsultancy($actor, $id), true);
    }

    /**
     * {title, client_id, scope?, org_unit_id, lead_staff_id?, fund_id, fee, gst_pct?, sac?, start_date, end_date, institution_pct?, consultants: [{staff_id, share_pct}]}
     * The lead is one of the consultants; shares add up to 100. M13 live.
     */
    public function createConsultancy(array $actor, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertRshLive($actor['branch_id']);
        [$row, $people] = $this->validateConsultancy($actor, $input);
        $id = $this->model->transaction(function () use ($actor, $row, $people) {
            $this->model->lockRshSettings($actor['branch_id']);
            $id = $this->model->insert(UniversityResearchModel::CONSULTANCIES, $row + ['fk_branchID' => $actor['branch_id'], 'consultancy_no' => $this->takeNo($actor['branch_id'], 'consultancy'),
                'created_by' => (int) $actor['id']]);
            foreach ($people as $x) {
                $this->model->insert(UniversityResearchModel::CONSULTANTS, $x + ['consultancy_id' => $id]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'Consultancy drafted');

        return $this->consultancy($actor, $id);
    }

    public function updateConsultancy(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $c = $this->requireConsultancy($actor, $id);
        $this->assertConsultancyEditor($actor, $c);
        if ($c['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft consultancy can be changed.', 'INVALID_STATUS');
        }
        if (!array_key_exists('consultants', $input)) {
            $input['consultants'] = array_map(static fn ($x) => ['staff_id' => (int) $x['staff_id'], 'share_pct' => $x['share_pct']], $this->model->consultants($id));
        }
        [$row, $people] = $this->validateConsultancy($actor, $input + $c);
        $this->model->transaction(function () use ($actor, $id, $row, $people) {
            $this->model->lockRshSettings($actor['branch_id']);
            $this->model->update(UniversityResearchModel::CONSULTANCIES, ['id' => $id], $row);
            $this->model->delete(UniversityResearchModel::CONSULTANTS, ['consultancy_id' => $id]);
            foreach ($people as $x) {
                $this->model->insert(UniversityResearchModel::CONSULTANTS, $x + ['consultancy_id' => $id]);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], $row, 'Consultancy changed');

        return $this->consultancy($actor, $id);
    }

    public function submitConsultancy(array $actor, int $id): array
    {
        $this->assertRshReady($actor);
        $c = $this->requireConsultancy($actor, $id);
        $this->assertConsultancyEditor($actor, $c);
        $this->model->transaction(function () use ($actor, $id) {
            $this->model->lockRshSettings($actor['branch_id']);
            $c = $this->model->row(UniversityResearchModel::CONSULTANCIES, ['id' => $id], true);
            if ($c['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft consultancy can be sent for approval.', 'INVALID_STATUS');
            }
            // In approval before M4 starts: a chain that approves at once must find the document waiting.
            $this->model->update(UniversityResearchModel::CONSULTANCIES, ['id' => $id], ['status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_rsh_consultancy', $id, $c['workflow_instance_id'] === null ? null : (int) $c['workflow_instance_id'], (int) $c['org_unit_id'],
                $c['consultancy_no'], $c['fee']);
            $this->model->update(UniversityResearchModel::CONSULTANCIES, ['id' => $id], ['workflow_instance_id' => $instance]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Consultancy sent for approval');

        return $this->consultancy($actor, $id);
    }

    /** Approval makes the M5 project and the kept U11a output. */
    public function decideConsultancy(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return; // sent or resubmitted: the service set in_approval itself
        }
        $this->model->lockRshSettings($branchId);
        $c = $this->model->row(UniversityResearchModel::CONSULTANCIES, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($c === null || $c['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->update(UniversityResearchModel::CONSULTANCIES, ['id' => $id], ['status' => $status === 'rejected' ? 'rejected' : 'draft', 'workflow_instance_id' => $instanceId]);

            return;
        }
        $client = $this->model->row(UniversityResearchModel::AGENCIES, ['id' => (int) $c['client_id']]);
        $code = mb_substr($c['consultancy_no'], 0, 30);
        if ($this->model->finProjectByCode($branchId, $code) !== null) {
            throw UniversityException::conflict('An M5 project with code ' . $code . ' exists already.', 'DUPLICATE');
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $pid = $this->model->insert(UniversityResearchModel::FIN_PROJECTS, ['fk_branchID' => $branchId, 'code' => $code, 'title' => mb_substr($c['title'], 0, 255), 'project_type' => 'consultancy',
            'fund_id' => (int) $c['fund_id'], 'org_unit_id' => (int) $c['org_unit_id'], 'pi_staff_id' => (int) $c['lead_staff_id'], 'sponsor' => mb_substr((string) $client['name'], 0, 150),
            'sanction_no' => $code, 'sanction_date' => min(($this->today)(), (string) $c['start_date']), 'sanctioned_amount' => $c['fee'], 'start_date' => $c['start_date'],
            'end_date' => $c['end_date'], 'status' => 'active', 'created_by' => (int) $actor['id']]);
        $this->model->update(UniversityResearchModel::CONSULTANCIES, ['id' => $id], ['status' => 'active', 'workflow_instance_id' => $instanceId, 'project_id' => $pid]);
        $authors = [];
        foreach ($this->model->consultants($id) as $x) {
            $authors[] = ['staff_id' => (int) $x['staff_id'], 'external_name' => null, 'author_role' => (int) $x['staff_id'] === (int) $c['lead_staff_id'] ? 'first' : 'co'];
        }
        usort($authors, static fn ($a, $b) => ($a['author_role'] === 'first' ? 0 : 1) <=> ($b['author_role'] === 'first' ? 0 : 1));
        $this->keepOutput($actor, 'consultancy_id', $id, 'consultancy', $c['title'], $client['name'] ?? null, min(($this->today)(), (string) $c['start_date']), $c['fee'], $authors);
    }

    /** Research cell or the lead: an active assignment with every invoice settled or cancelled is completed and its M5 project closed. */
    public function completeConsultancy(array $actor, int $id): array
    {
        $this->assertRshReady($actor);
        $c = $this->requireConsultancy($actor, $id);
        $this->assertConsultancyEditor($actor, $c);
        if ($c['status'] !== 'active') {
            throw UniversityException::conflict('Only an active consultancy can be completed.', 'INVALID_STATUS');
        }
        if ($this->model->db->where('consultancy_id', $id)->where_in('status', ['issued', 'part_paid'])->count_all_results(UniversityResearchModel::INVOICES) > 0) {
            throw UniversityException::conflict('Invoices are still unpaid.', 'INVOICES_OPEN');
        }
        $this->model->transaction(function () use ($id, $c) {
            $this->model->update(UniversityResearchModel::CONSULTANCIES, ['id' => $id], ['status' => 'completed']);
            $this->model->update(UniversityResearchModel::FIN_PROJECTS, ['id' => (int) $c['project_id']], ['status' => 'closed']);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'active'], ['status' => 'completed'], 'Consultancy completed');

        return $this->consultancy($actor, $id);
    }

    public function cancelConsultancy(array $actor, int $id): array
    {
        $this->assertRshReady($actor);
        $c = $this->requireConsultancy($actor, $id);
        $this->assertConsultancyEditor($actor, $c);
        if ($c['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft consultancy can be cancelled.', 'INVALID_STATUS');
        }
        $this->model->update(UniversityResearchModel::CONSULTANCIES, ['id' => $id], ['status' => 'cancelled']);
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'cancelled'], 'Consultancy cancelled');

        return $this->consultancy($actor, $id);
    }

    /** multipart {doc_kind?, title?} + file. Research cell, finance office or a consultant. */
    public function uploadDocument(array $actor, int $id, array $input, ?array $file): array
    {
        $this->assertRshReady($actor);
        $this->requireConsultancy($actor, $id);
        $docId = $this->storeDocument($actor, 'consultancy_id', $id, $input, $file);
        $this->log($actor, 'CREATE', $docId, [], ['consultancy_id' => $id], 'Consultancy document uploaded');

        return self::presentDocument($this->model->row(UniversityResearchModel::DOCS, ['id' => $docId]));
    }

    private function validateConsultancy(array $actor, array $input): array
    {
        $b = $actor['branch_id'];
        $s = $this->rshSettings($b);
        $errors = [];
        $row = ['title' => $this->text($input['title'] ?? null, 500, 'title', $errors, true, 'Title'), 'scope' => $this->text($input['scope'] ?? null, 2000, 'scope', $errors, false, 'Scope'),
            'gst_pct' => $this->decimal($input['gst_pct'] ?? '18', 2, '28', 'gst_pct', $errors, true, 'GST %'), 'sac' => $this->text($input['sac'] ?? null, 8, 'sac', $errors, false, 'SAC'),
            'start_date' => $this->date($input['start_date'] ?? null, 'start_date', $errors, true, 'Start date'), 'end_date' => $this->date($input['end_date'] ?? null, 'end_date', $errors, true, 'End date'),
            'institution_pct' => $this->pctIn($input['institution_pct'] ?? null, 'institution_pct', $errors, $s['consultancy_institution_pct'], 'Institution share %')];
        if ($row['sac'] !== null && !preg_match('/^[0-9]{4,8}$/', $row['sac'])) {
            $errors['sac'] = 'SAC: 4 to 8 digits.';
        }
        if ($row['start_date'] !== null && $row['end_date'] !== null && $row['end_date'] < $row['start_date']) {
            $errors['end_date'] = 'The end date must be on or after the start date.';
        }
        $client = ($cid = self::id($input['client_id'] ?? null)) === null ? null : $this->model->row(UniversityResearchModel::AGENCIES, ['id' => $cid, 'fk_branchID' => $b]);
        if ($client === null || $client['status'] !== 'active') {
            $errors['client_id'] = 'Choose an active client (agency list).';
        }
        $row['client_id'] = $cid;
        $unit = ($uid = self::id($input['org_unit_id'] ?? null)) === null ? null : $this->model->orgUnit($b, $uid);
        if ($unit === null || $unit['status'] !== 'active') {
            $errors['org_unit_id'] = 'Choose an active unit.';
        }
        $row['org_unit_id'] = $uid;
        $fund = ($fid = self::id($input['fund_id'] ?? null)) === null ? null : $this->model->fund($b, $fid);
        if ($fund === null || $fund['status'] !== 'active' || (int) $fund['is_restricted'] !== 1 || (int) $fund['requires_project'] !== 1) {
            $errors['fund_id'] = 'Choose an active restricted fund that requires a project (e.g. Consultancy).';
        }
        $row['fund_id'] = $fid;
        $fee = $this->amountIn($input['fee'] ?? null, 'fee', $errors, true, 'Fee');
        $lead = self::id($input['lead_staff_id'] ?? null) ?? (empty($actor['is_admin']) ? (int) $actor['id'] : null);
        if ($lead === null || $this->model->staff($b, $lead) === null) {
            $errors['lead_staff_id'] = 'Choose the lead consultant (a staff member).';
        } elseif (!$this->isCell($actor) && $lead !== (int) $actor['id']) {
            $errors['lead_staff_id'] = 'You can only enter consultancy you lead (the research cell can enter any).';
        }
        $row['lead_staff_id'] = $lead;
        $people = [];
        $total = 0;
        $list = $input['consultants'] ?? null;
        if (!is_array($list) || !array_is_list($list) || $list === [] || count($list) > 30) {
            $errors['consultants'] = 'Consultants: a list of {staff_id, share_pct}, adding up to 100.';
        } else {
            foreach ($list as $n => $x) {
                $x = is_array($x) ? $x : [];
                $sid = self::id($x['staff_id'] ?? null);
                if ($sid === null || $this->model->staff($b, $sid) === null) {
                    $errors["consultants.$n.staff_id"] = 'Choose a staff member.';
                    continue;
                }
                if (isset($people[$sid])) {
                    $errors["consultants.$n.staff_id"] = 'This person is listed twice.';
                    continue;
                }
                $share = $this->decimal($x['share_pct'] ?? null, 2, '100', "consultants.$n.share_pct", $errors, true, 'Share %');
                if ($share === null || self::scaled($share, 2) === 0) {
                    $errors["consultants.$n.share_pct"] ??= 'Share must be more than 0.';
                    continue;
                }
                $people[$sid] = ['staff_id' => $sid, 'share_pct' => $share];
                $total += self::scaled($share, 2);
            }
            if (!isset($errors['consultants']) && $people !== [] && $total !== 10000) {
                $errors['consultants'] = 'Shares add up to ' . self::hundredths($total) . '; they must add up to 100.';
            }
            if ($lead !== null && $people !== [] && !isset($people[$lead])) {
                $errors['consultants'] = 'The lead must be one of the consultants.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $row['fee'] = self::rupees($fee);

        return [$row, array_values($people)];
    }

    private function requireConsultancy(array $actor, int $id): array
    {
        $rows = $this->model->consultancies($actor['branch_id'], $this->listScope($actor));
        foreach ($rows as $c) {
            if ((int) $c['id'] === $id) {
                return $c;
            }
        }
        throw UniversityException::notFound('Consultancy not found.');
    }

    private function assertConsultancyEditor(array $actor, array $c): void
    {
        if (!$this->isCell($actor) && (!empty($actor['is_admin']) || (int) $c['lead_staff_id'] !== (int) $actor['id'])) {
            throw new UniversityException(403, 'Only the lead consultant or the research cell can do this.', 'FORBIDDEN');
        }
    }

    private function presentConsultancy(array $c, bool $detail): array
    {
        $out = ['id' => (int) $c['id'], 'consultancy_no' => $c['consultancy_no'], 'title' => $c['title'], 'client_id' => (int) $c['client_id'], 'client_name' => $c['client_name'],
            'org_unit_id' => (int) $c['org_unit_id'], 'unit_name' => $c['unit_name'], 'lead_staff_id' => (int) $c['lead_staff_id'], 'lead_name' => $c['lead_name'], 'fund_id' => (int) $c['fund_id'],
            'fee' => $c['fee'], 'gst_pct' => $c['gst_pct'], 'sac' => $c['sac'], 'start_date' => $c['start_date'], 'end_date' => $c['end_date'], 'institution_pct' => $c['institution_pct'],
            'status' => $c['status'], 'workflow_instance_id' => $c['workflow_instance_id'] === null ? null : (int) $c['workflow_instance_id'],
            'project_id' => $c['project_id'] === null ? null : (int) $c['project_id'], 'project_code' => $c['project_code']];
        if ($detail) {
            $id = (int) $c['id'];
            $out += ['scope' => $c['scope'],
                'consultants' => array_map(static fn ($x) => ['staff_id' => (int) $x['staff_id'], 'name' => $x['staff_name'], 'share_pct' => $x['share_pct']], $this->model->consultants($id)),
                'invoices' => array_map([$this, 'presentInvoice'], $this->model->rows(UniversityResearchModel::INVOICES, ['consultancy_id' => $id], 'invoice_date ASC, id ASC')),
                'receipts' => array_map([$this, 'presentConsReceipt'], $this->model->consReceipts($id)),
                'distributions' => array_map(fn ($d) => $this->presentDistribution($d, false), $this->model->rows(UniversityResearchModel::DISTRIBUTIONS, ['consultancy_id' => $id], 'id DESC')),
                'documents' => array_map([self::class, 'presentDocument'], $this->model->projectDocuments('consultancy_id', $id))];
        }

        return $out;
    }

    // =============================================================== invoices and receipts

    /** Research cell or finance office. {invoice_date?, taxable_amount, description?} Active assignment; total invoiced (taxable) never above the fee. */
    public function createInvoice(array $actor, int $consultancyId, array $input): array
    {
        $this->assertRshReady($actor);
        if (!$this->isCell($actor) && !$this->isFinance($actor)) {
            throw new UniversityException(403, 'Only the research cell or the finance office can invoice.', 'FORBIDDEN');
        }
        $c = $this->requireConsultancy($actor, $consultancyId);
        if ($c['status'] !== 'active') {
            throw UniversityException::conflict('Only an active consultancy is invoiced.', 'INVALID_STATUS');
        }
        $errors = [];
        $date = $this->date($input['invoice_date'] ?? ($this->today)(), 'invoice_date', $errors, true, 'Invoice date');
        $desc = $this->text($input['description'] ?? null, 500, 'description', $errors, false, 'Description');
        $taxable = $this->amountIn($input['taxable_amount'] ?? null, 'taxable_amount', $errors, true, 'Taxable amount');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $c, $consultancyId, $date, $desc, $taxable) {
            $this->model->lockRshSettings($actor['branch_id']);
            $done = 0;
            foreach ($this->model->rows(UniversityResearchModel::INVOICES, ['consultancy_id' => $consultancyId]) as $i) {
                if ($i['status'] !== 'cancelled') {
                    $done += self::dbPaise($i['taxable_amount']);
                }
            }
            if ($done + $taxable > self::dbPaise($c['fee'])) {
                throw UniversityException::conflict('Invoices would exceed the fee (' . $c['fee'] . '; invoiced ' . self::rupees($done) . ').', 'FEE_EXCEEDED');
            }
            $gst = self::percentOf($taxable, (string) $c['gst_pct']);

            return $this->model->insert(UniversityResearchModel::INVOICES, ['fk_branchID' => $actor['branch_id'], 'consultancy_id' => $consultancyId, 'invoice_no' => $this->takeNo($actor['branch_id'], 'invoice'),
                'invoice_date' => $date, 'description' => $desc, 'taxable_amount' => self::rupees($taxable), 'gst_amount' => self::rupees($gst), 'total' => self::rupees($taxable + $gst),
                'created_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], ['consultancy_id' => $consultancyId, 'taxable' => self::rupees($taxable)], 'Consultancy invoice issued');

        return $this->presentInvoice($this->model->row(UniversityResearchModel::INVOICES, ['id' => $id]));
    }

    /** {reason} An invoice without receipts. */
    public function cancelInvoice(array $actor, int $invoiceId, array $input): array
    {
        $this->assertRshReady($actor);
        if (!$this->isCell($actor) && !$this->isFinance($actor)) {
            throw new UniversityException(403, 'Only the research cell or the finance office can cancel an invoice.', 'FORBIDDEN');
        }
        $i = $this->requireInvoice($actor, $invoiceId);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 300, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($i['status'] !== 'issued' || $this->model->count(UniversityResearchModel::CONS_RECEIPTS, ['invoice_id' => $invoiceId, 'status' => 'posted']) > 0) {
            throw UniversityException::conflict('Only an unpaid invoice can be cancelled.', 'INVALID_STATUS');
        }
        $this->model->update(UniversityResearchModel::INVOICES, ['id' => $invoiceId], ['status' => 'cancelled', 'cancel_reason' => $reason]);
        $this->log($actor, 'UPDATE', $invoiceId, ['status' => 'issued'], ['status' => 'cancelled', 'reason' => $reason], 'Consultancy invoice cancelled');

        return $this->presentInvoice($this->model->row(UniversityResearchModel::INVOICES, ['id' => $invoiceId]));
    }

    public function invoicePdf(array $actor, int $invoiceId, string $universityName, ?string $universityGstin): array
    {
        $this->assertRshReady($actor);
        $i = $this->requireInvoice($actor, $invoiceId);
        $c = $this->requireConsultancy($actor, (int) $i['consultancy_id']);
        $client = $this->model->row(UniversityResearchModel::AGENCIES, ['id' => (int) $c['client_id']]);
        $body = '<h2>' . self::h($universityName) . '</h2>' . ($universityGstin ? '<p>GSTIN ' . self::h($universityGstin) . '</p>' : '')
            . '<h3>' . ($universityGstin ? 'Tax invoice' : 'Invoice') . ' ' . self::h($i['invoice_no']) . '</h3><p>Date ' . self::h($i['invoice_date']) . '</p>'
            . '<p>To: ' . self::h($client['name']) . ($client['gstin'] ? ' (GSTIN ' . self::h($client['gstin']) . ')' : '') . '<br>' . self::h((string) $client['address']) . '</p>'
            . '<table><tr><th>Description</th><th>SAC</th><th>Taxable</th><th>GST ' . self::h($c['gst_pct']) . '%</th><th>Total</th></tr><tr><td>'
            . self::h(($i['description'] ?: $c['title']) . ' (' . $c['consultancy_no'] . ')') . '</td><td>' . self::h((string) $c['sac']) . '</td><td class="r">' . self::h($i['taxable_amount'])
            . '</td><td class="r">' . self::h($i['gst_amount']) . '</td><td class="r">' . self::h($i['total']) . '</td></tr></table><p><br>Authorised signatory</p>';

        return $this->pdfOf('invoice-' . $i['invoice_no'], $body);
    }

    /** Finance office. {received_on?, amount (gross, TDS by the client included), tds_by_client?, utr?} */
    public function recordReceipt(array $actor, int $invoiceId, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertFinance($actor);
        $i = $this->requireInvoice($actor, $invoiceId);
        $c = $this->requireConsultancy($actor, (int) $i['consultancy_id']);
        $errors = [];
        $date = $this->date($input['received_on'] ?? ($this->today)(), 'received_on', $errors, true, 'Received on');
        $utr = $this->text($input['utr'] ?? null, 60, 'utr', $errors, false, 'UTR');
        $amount = $this->amountIn($input['amount'] ?? null, 'amount', $errors, true, 'Amount');
        $tds = $this->amountIn($input['tds_by_client'] ?? '0', 'tds_by_client', $errors, true, 'TDS', true);
        if ($amount !== null && $tds !== null && $tds >= $amount) {
            $errors['tds_by_client'] = 'TDS must be less than the amount.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $invoiceId, $c, $date, $utr, $amount, $tds) {
            $this->model->lockRshSettings($actor['branch_id']);
            $i = $this->model->row(UniversityResearchModel::INVOICES, ['id' => $invoiceId], true);
            if (!in_array($i['status'], ['issued', 'part_paid'], true)) {
                throw UniversityException::conflict('The invoice is ' . $i['status'] . '.', 'INVALID_STATUS');
            }
            $due = self::dbPaise($i['total']) - self::dbPaise($i['received_amount']);
            if ($amount > $due) {
                throw UniversityException::validation(['amount' => 'Only ' . self::rupees($due) . ' is due on this invoice.']);
            }
            $gst = intdiv($amount * self::dbPaise($i['gst_amount']) + intdiv(self::dbPaise($i['total']), 2), self::dbPaise($i['total']));
            $id = $this->model->insert(UniversityResearchModel::CONS_RECEIPTS, ['invoice_id' => $invoiceId, 'received_on' => $date, 'amount' => self::rupees($amount), 'tds_by_client' => self::rupees($tds),
                'gst_part' => self::rupees($gst), 'utr' => $utr, 'status' => 'posted', 'created_by' => (int) $actor['id']]);
            $lines = [['role' => 'bank', 'entry_type' => 'Dr', 'amount' => self::rupees($amount - $tds)]];
            if ($tds > 0) {
                $lines[] = ['role' => 'tds_receivable', 'entry_type' => 'Dr', 'amount' => self::rupees($tds)];
            }
            $lines[] = ['role' => 'consultancy_income', 'entry_type' => 'Cr', 'amount' => self::rupees($amount - $gst), 'tags' => ['project_id' => (int) $c['project_id']]];
            if ($gst > 0) {
                $lines[] = ['role' => 'gst_output', 'entry_type' => 'Cr', 'amount' => self::rupees($gst)];
            }
            $posting = $this->adapter()->post($actor, ['source_module' => 'uni_rsh_cons_receipt', 'document_id' => $id, 'event' => 'received', 'date' => $date, 'voucher_type' => 'Receipt',
                'narration' => mb_substr($c['consultancy_no'] . ' ' . $i['invoice_no'] . ($utr ? ' UTR ' . $utr : ''), 0, 255), 'lines' => $lines]);
            $this->model->update(UniversityResearchModel::CONS_RECEIPTS, ['id' => $id], ['posting_id' => $posting['posting_id']]);
            $received = self::dbPaise($i['received_amount']) + $amount;
            $this->model->update(UniversityResearchModel::INVOICES, ['id' => $invoiceId], ['received_amount' => self::rupees($received),
                'status' => $received >= self::dbPaise($i['total']) ? 'paid' : 'part_paid']);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['invoice_id' => $invoiceId, 'amount' => self::rupees($amount)], 'Consultancy receipt posted');

        return $this->presentConsReceipt($this->model->row(UniversityResearchModel::CONS_RECEIPTS, ['id' => $id]));
    }

    /** Finance office. A receipt not taken by a distribution. */
    public function cancelReceipt(array $actor, int $receiptId): array
    {
        $this->assertRshReady($actor);
        $this->assertFinance($actor);
        $r = $this->model->row(UniversityResearchModel::CONS_RECEIPTS, ['id' => $receiptId]);
        $i = $r === null ? null : $this->requireInvoice($actor, (int) $r['invoice_id']);
        if ($r === null || $i === null) {
            throw UniversityException::notFound('Receipt not found.');
        }
        $this->model->transaction(function () use ($actor, $receiptId, $i) {
            $this->model->lockRshSettings($actor['branch_id']);
            $r = $this->model->row(UniversityResearchModel::CONS_RECEIPTS, ['id' => $receiptId], true);
            if ($r['status'] !== 'posted' || $r['distribution_id'] !== null) {
                throw UniversityException::conflict('Only a posted receipt not taken by a distribution can be cancelled.', 'INVALID_STATUS');
            }
            $rev = $this->adapter()->reverse($actor, 'uni_rsh_cons_receipt', $receiptId, 'received', 'cancelled', ($this->today)(), $i['invoice_no'] . ' receipt cancelled');
            $this->model->update(UniversityResearchModel::CONS_RECEIPTS, ['id' => $receiptId], ['status' => 'cancelled', 'cancel_posting_id' => $rev['posting_id']]);
            $inv = $this->model->row(UniversityResearchModel::INVOICES, ['id' => (int) $i['id']], true);
            $received = self::dbPaise($inv['received_amount']) - self::dbPaise($r['amount']);
            $this->model->update(UniversityResearchModel::INVOICES, ['id' => (int) $i['id']], ['received_amount' => self::rupees($received), 'status' => $received > 0 ? 'part_paid' : 'issued']);
        });
        $this->log($actor, 'UPDATE', $receiptId, ['status' => 'posted'], ['status' => 'cancelled'], 'Consultancy receipt cancelled');

        return $this->presentConsReceipt($this->model->row(UniversityResearchModel::CONS_RECEIPTS, ['id' => $receiptId]));
    }

    private function requireInvoice(array $actor, int $id): array
    {
        $i = $this->model->row(UniversityResearchModel::INVOICES, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($i === null) {
            throw UniversityException::notFound('Invoice not found.');
        }
        $this->requireConsultancy($actor, (int) $i['consultancy_id']);

        return $i;
    }

    private function presentInvoice(array $i): array
    {
        return ['id' => (int) $i['id'], 'consultancy_id' => (int) $i['consultancy_id'], 'invoice_no' => $i['invoice_no'], 'invoice_date' => $i['invoice_date'], 'description' => $i['description'],
            'taxable_amount' => $i['taxable_amount'], 'gst_amount' => $i['gst_amount'], 'total' => $i['total'], 'received_amount' => $i['received_amount'], 'status' => $i['status'],
            'cancel_reason' => $i['cancel_reason']];
    }

    private function presentConsReceipt(array $r): array
    {
        return ['id' => (int) $r['id'], 'invoice_id' => (int) $r['invoice_id'], 'invoice_no' => $r['invoice_no'] ?? null, 'received_on' => $r['received_on'], 'amount' => $r['amount'],
            'tds_by_client' => $r['tds_by_client'], 'gst_part' => $r['gst_part'], 'utr' => $r['utr'], 'status' => $r['status'],
            'posting_id' => $r['posting_id'] === null ? null : (int) $r['posting_id'], 'distribution_id' => $r['distribution_id'] === null ? null : (int) $r['distribution_id']];
    }

    // =============================================================== distributions

    /** Research cell. {kind: consultancy, consultancy_id} or {kind: royalty, ipr_id}: takes every posted receipt not yet distributed. */
    public function createDistribution(array $actor, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $kind = $this->choice($input['kind'] ?? null, ['consultancy', 'royalty'], 'kind', $errors, null, 'Kind');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $c = null;
        $ipr = null;
        if ($kind === 'consultancy') {
            $c = $this->requireConsultancy($actor, (int) self::id($input['consultancy_id'] ?? null));
            if (!in_array($c['status'], ['active', 'completed'], true)) {
                throw UniversityException::conflict('Only an approved consultancy is distributed.', 'INVALID_STATUS');
            }
        } else {
            $ipr = ($iid = self::id($input['ipr_id'] ?? null)) === null ? null : $this->model->row(UniversityResearchModel::IPRS, ['id' => $iid, 'fk_branchID' => $b]);
            if ($ipr === null) {
                throw UniversityException::notFound('IPR not found.');
            }
        }
        $id = $this->model->transaction(function () use ($actor, $b, $kind, $c, $ipr) {
            $this->model->lockRshSettings($b);
            if ($kind === 'consultancy') {
                $receipts = array_filter($this->model->consReceipts((int) $c['id']), static fn ($r) => $r['status'] === 'posted' && $r['distribution_id'] === null);
                $gross = array_sum(array_map(static fn ($r) => self::dbPaise($r['amount']) - self::dbPaise($r['gst_part']), $receipts));
                $spent = 0;
                foreach ($this->model->spentByBudgetHead((int) $c['project_id']) as $s) {
                    $spent += self::dbPaise($s['amount']);
                }
                $before = 0;
                foreach ($this->model->rows(UniversityResearchModel::DISTRIBUTIONS, ['consultancy_id' => (int) $c['id'], 'status' => 'posted']) as $d) {
                    $before += self::dbPaise($d['expenses']);
                }
                $expenses = max(0, min($gross, $spent - $before));
                $pct = (string) $c['institution_pct'];
                $people = array_map(static fn ($x) => ['staff_id' => (int) $x['staff_id'], 'person_name' => (string) $x['staff_name'], 'share_pct' => $x['share_pct']], $this->model->consultants((int) $c['id']));
                $owner = ['consultancy_id' => (int) $c['id']];
                $table = UniversityResearchModel::CONS_RECEIPTS;
            } else {
                $receipts = array_filter($this->model->royaltyReceipts((int) $ipr['id']), static fn ($r) => $r['status'] === 'posted' && $r['distribution_id'] === null);
                $gross = array_sum(array_map(static fn ($r) => self::dbPaise($r['amount']), $receipts));
                $expenses = 0;
                $pct = self::hundredths(10000 - self::scaled((string) $ipr['inventor_pct'], 2));
                $people = array_map(static fn ($v) => ['staff_id' => $v['staff_id'] === null ? null : (int) $v['staff_id'],
                    'person_name' => (string) ($v['staff_id'] !== null ? $v['staff_name'] : ($v['student_id'] !== null ? $v['student_name'] : $v['external_name'])), 'share_pct' => $v['share_pct']],
                    array_values(array_filter($this->model->inventors((int) $ipr['id']), static fn ($v) => (float) $v['share_pct'] > 0)));
                $owner = ['ipr_id' => (int) $ipr['id']];
                $table = UniversityResearchModel::ROYALTIES;
            }
            if ($receipts === []) {
                throw UniversityException::conflict('Nothing has been received since the last distribution.', 'NOTHING_TO_DISTRIBUTE');
            }
            if ($people === []) {
                throw UniversityException::conflict('There is nobody with a share.', 'NO_SHARES');
            }
            $net = max(0, $gross - $expenses);
            $institution = self::percentOf($net, $pct);
            $peopleAmount = $net - $institution;
            $id = $this->model->insert(UniversityResearchModel::DISTRIBUTIONS, $owner + ['fk_branchID' => $b, 'kind' => $kind, 'gross_received' => self::rupees($gross), 'expenses' => self::rupees($expenses),
                'net' => self::rupees($net), 'institution_pct' => $pct, 'institution_amount' => self::rupees($institution), 'people_amount' => self::rupees($peopleAmount), 'created_by' => (int) $actor['id']]);
            $shares = array_map(static fn ($x) => self::scaled((string) $x['share_pct'], 2), $people);
            $totalShare = array_sum($shares);
            $given = 0;
            foreach ($people as $n => $x) {
                $amount = $n === count($people) - 1 ? $peopleAmount - $given : intdiv($peopleAmount * $shares[$n], max(1, $totalShare));
                $given += $amount;
                $this->model->insert(UniversityResearchModel::DIST_LINES, ['distribution_id' => $id, 'staff_id' => $x['staff_id'], 'person_name' => mb_substr($x['person_name'] ?: '-', 0, 200),
                    'share_pct' => $x['share_pct'], 'gross' => self::rupees($amount), 'tds' => '0.00', 'net' => self::rupees($amount)]);
            }
            foreach ($receipts as $r) {
                $this->model->update($table, ['id' => (int) $r['id']], ['distribution_id' => $id]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['kind' => $kind], 'Distribution drafted');

        return $this->distribution($actor, $id);
    }

    public function distribution(array $actor, int $id): array
    {
        $this->assertRshReady($actor);

        return $this->presentDistribution($this->requireDistribution($actor, $id), true);
    }

    /** {lines: [{line_id, tds}]} draft only. */
    public function updateDistributionLines(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $d = $this->requireDistribution($actor, $id);
        if ($d['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft distribution can be changed.', 'INVALID_STATUS');
        }
        $errors = [];
        $updates = [];
        foreach (is_array($input['lines'] ?? null) ? array_values($input['lines']) : [] as $n => $x) {
            $x = is_array($x) ? $x : [];
            $l = ($lid = self::id($x['line_id'] ?? null)) === null ? null : $this->model->row(UniversityResearchModel::DIST_LINES, ['id' => $lid, 'distribution_id' => $id]);
            $tds = $this->amountIn($x['tds'] ?? '0', "lines.$n.tds", $errors, true, 'TDS', true);
            if ($l === null) {
                $errors["lines.$n.line_id"] = 'Line not found.';
                continue;
            }
            if ($tds !== null && $tds > self::dbPaise($l['gross'])) {
                $errors["lines.$n.tds"] = 'TDS cannot exceed the gross.';
                continue;
            }
            $updates[(int) $l['id']] = ['tds' => self::rupees((int) $tds), 'net' => self::rupees(self::dbPaise($l['gross']) - (int) $tds)];
        }
        if ($updates === [] && $errors === []) {
            $errors['lines'] = 'Lines: a list of {line_id, tds}.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        foreach ($updates as $lid => $u) {
            $this->model->update(UniversityResearchModel::DIST_LINES, ['id' => $lid], $u);
        }
        $this->log($actor, 'UPDATE', $id, [], ['lines' => count($updates)], 'Distribution changed');

        return $this->distribution($actor, $id);
    }

    public function submitDistribution(array $actor, int $id): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $this->requireDistribution($actor, $id);
        $this->model->transaction(function () use ($actor, $id) {
            $this->model->lockRshSettings($actor['branch_id']);
            $d = $this->model->row(UniversityResearchModel::DISTRIBUTIONS, ['id' => $id], true);
            if ($d['status'] !== 'draft') {
                throw UniversityException::conflict('Only a draft distribution can be sent for approval.', 'INVALID_STATUS');
            }
            $unit = $d['kind'] === 'consultancy' ? (int) $this->model->row(UniversityResearchModel::CONSULTANCIES, ['id' => (int) $d['consultancy_id']])['org_unit_id']
                : (int) $this->model->row(UniversityResearchModel::IPRS, ['id' => (int) $d['ipr_id']])['org_unit_id'];
            // In approval before M4 starts: a chain that approves at once must find the document waiting.
            $this->model->update(UniversityResearchModel::DISTRIBUTIONS, ['id' => $id], ['status' => 'in_approval']);
            $instance = $this->sendForApproval($actor, 'uni_rsh_distribution', $id, $d['workflow_instance_id'] === null ? null : (int) $d['workflow_instance_id'], $unit,
                $d['kind'] . ' distribution ' . $id, $d['people_amount']);
            $this->model->update(UniversityResearchModel::DISTRIBUTIONS, ['id' => $id], ['workflow_instance_id' => $instance]);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Distribution sent for approval');

        return $this->distribution($actor, $id);
    }

    /** Approval posts the shares; rejection gives the receipts back. */
    public function decideDistribution(int $branchId, int $id, string $status, int $instanceId): void
    {
        if ($status === 'pending') {
            return; // sent or resubmitted: the service set in_approval itself
        }
        $this->model->lockRshSettings($branchId);
        $d = $this->model->row(UniversityResearchModel::DISTRIBUTIONS, ['id' => $id, 'fk_branchID' => $branchId], true);
        if ($d === null || $d['status'] !== 'in_approval') {
            return;
        }
        if ($status === 'returned' || ($status !== 'approved' && $status !== 'rejected')) {
            $this->model->update(UniversityResearchModel::DISTRIBUTIONS, ['id' => $id], ['status' => 'draft', 'workflow_instance_id' => $instanceId]);

            return;
        }
        if ($status === 'rejected') {
            $this->release($id);
            $this->model->update(UniversityResearchModel::DISTRIBUTIONS, ['id' => $id], ['status' => 'rejected', 'workflow_instance_id' => $instanceId]);

            return;
        }
        $row = ['status' => 'posted', 'workflow_instance_id' => $instanceId];
        if (self::dbPaise($d['people_amount']) > 0) {
            $tds = 0;
            $net = 0;
            foreach ($this->model->rows(UniversityResearchModel::DIST_LINES, ['distribution_id' => $id]) as $l) {
                $tds += self::dbPaise($l['tds']);
                $net += self::dbPaise($l['net']);
            }
            $tags = [];
            if ($d['kind'] === 'consultancy') {
                $tags = ['project_id' => (int) $this->model->row(UniversityResearchModel::CONSULTANCIES, ['id' => (int) $d['consultancy_id']])['project_id']];
            }
            $lines = [['role' => 'share_expense', 'entry_type' => 'Dr', 'amount' => $d['people_amount'], 'tags' => $tags]];
            if ($net > 0) {
                $lines[] = ['role' => 'staff_payable', 'entry_type' => 'Cr', 'amount' => self::rupees($net)];
            }
            if ($tds > 0) {
                $lines[] = ['role' => 'tds_payable', 'entry_type' => 'Cr', 'amount' => self::rupees($tds)];
            }
            $posting = $this->adapter()->post($this->approverActor($branchId, $instanceId), ['source_module' => 'uni_rsh_distribution', 'document_id' => $id, 'event' => 'posted',
                'date' => ($this->today)(), 'voucher_type' => 'Journal', 'narration' => $d['kind'] . ' share distribution ' . $id, 'lines' => $lines]);
            $row['posting_id'] = $posting['posting_id'];
        }
        $this->model->update(UniversityResearchModel::DISTRIBUTIONS, ['id' => $id], $row);
    }

    public function cancelDistribution(array $actor, int $id): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $d = $this->requireDistribution($actor, $id);
        if ($d['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft distribution can be cancelled.', 'INVALID_STATUS');
        }
        $this->model->transaction(function () use ($id) {
            $this->release($id);
            $this->model->update(UniversityResearchModel::DISTRIBUTIONS, ['id' => $id], ['status' => 'cancelled']);
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'cancelled'], 'Distribution cancelled');

        return $this->distribution($actor, $id);
    }

    /** Finance office. {lines: [{line_id, payment_ref, paid_on?}]} on a posted distribution. */
    public function recordDistributionPayments(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertFinance($actor);
        $d = $this->requireDistribution($actor, $id);
        if ($d['status'] !== 'posted') {
            throw UniversityException::conflict('Payments are recorded on a posted distribution.', 'INVALID_STATUS');
        }
        $errors = [];
        $updates = [];
        foreach (is_array($input['lines'] ?? null) ? array_values($input['lines']) : [] as $n => $x) {
            $x = is_array($x) ? $x : [];
            $l = ($lid = self::id($x['line_id'] ?? null)) === null ? null : $this->model->row(UniversityResearchModel::DIST_LINES, ['id' => $lid, 'distribution_id' => $id]);
            if ($l === null) {
                $errors["lines.$n.line_id"] = 'Line not found.';
                continue;
            }
            $updates[(int) $l['id']] = ['payment_ref' => $this->text($x['payment_ref'] ?? null, 60, "lines.$n.payment_ref", $errors, true, 'Payment reference'),
                'paid_on' => $this->date($x['paid_on'] ?? ($this->today)(), "lines.$n.paid_on", $errors, true, 'Paid on')];
        }
        if ($updates === [] && $errors === []) {
            $errors['lines'] = 'Lines: a list of {line_id, payment_ref, paid_on?}.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        foreach ($updates as $lid => $u) {
            $this->model->update(UniversityResearchModel::DIST_LINES, ['id' => $lid], $u);
        }
        $this->log($actor, 'UPDATE', $id, [], ['payments' => count($updates)], 'Distribution payments recorded');

        return $this->distribution($actor, $id);
    }

    private function release(int $distributionId): void
    {
        $this->model->update(UniversityResearchModel::CONS_RECEIPTS, ['distribution_id' => $distributionId], ['distribution_id' => null]);
        $this->model->update(UniversityResearchModel::ROYALTIES, ['distribution_id' => $distributionId], ['distribution_id' => null]);
    }

    private function requireDistribution(array $actor, int $id): array
    {
        $d = $this->model->row(UniversityResearchModel::DISTRIBUTIONS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($d === null) {
            throw UniversityException::notFound('Distribution not found.');
        }
        if (!$this->isCell($actor) && !$this->isFinance($actor)) {
            if ($this->model->count(UniversityResearchModel::DIST_LINES, ['distribution_id' => $id, 'staff_id' => (int) $actor['id']]) === 0 || !empty($actor['is_admin'])) {
                throw UniversityException::notFound('Distribution not found.');
            }
        }

        return $d;
    }

    private function presentDistribution(array $d, bool $detail): array
    {
        $out = ['id' => (int) $d['id'], 'kind' => $d['kind'], 'consultancy_id' => $d['consultancy_id'] === null ? null : (int) $d['consultancy_id'],
            'ipr_id' => $d['ipr_id'] === null ? null : (int) $d['ipr_id'], 'gross_received' => $d['gross_received'], 'expenses' => $d['expenses'], 'net' => $d['net'],
            'institution_pct' => $d['institution_pct'], 'institution_amount' => $d['institution_amount'], 'people_amount' => $d['people_amount'], 'status' => $d['status'],
            'workflow_instance_id' => $d['workflow_instance_id'] === null ? null : (int) $d['workflow_instance_id'], 'posting_id' => $d['posting_id'] === null ? null : (int) $d['posting_id']];
        if ($detail) {
            $out['lines'] = array_map(static fn ($l) => ['id' => (int) $l['id'], 'staff_id' => $l['staff_id'] === null ? null : (int) $l['staff_id'], 'person_name' => $l['person_name'],
                'share_pct' => $l['share_pct'], 'gross' => $l['gross'], 'tds' => $l['tds'], 'net' => $l['net'], 'payment_ref' => $l['payment_ref'], 'paid_on' => $l['paid_on']],
                $this->model->rows(UniversityResearchModel::DIST_LINES, ['distribution_id' => (int) $d['id']]));
        }

        return $out;
    }
}
