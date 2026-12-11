<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExpenseSupport.php';

/**
 * Vendor expense bills and recurring schedules (module M9; design
 * docs/university/E5_M9_Expenses_Advances_Design.html, M9-Q9).
 *
 * A bill is spend that needs no purchase order (utilities, rent, phone, fees,
 * subscriptions, hospitality, outside experts' honorarium), raised by the
 * unit office (staff whose scope covers the unit) or the finance office for
 * an approved, not blacklisted M7 vendor. Lines carry a category (the
 * procurement guard and line limit apply), GST (input credit flag as M8b) and
 * budget tags. Sending reserves the budget per head and fund (cost to the
 * university: the total, or the taxable amount with GST credit); approval
 * (M4 uni_exp_bill) posts one journal (Dr expense / capital by tags, Dr GST
 * input, Cr vendor_payable), moves the budget to actual and makes the bill
 * payable through M8b vendor payments (TDS there). An approved bill not paid
 * and on no live payment can be cancelled by the finance office (journal
 * reversed).
 *
 * A schedule (monthly, quarterly, half-yearly, yearly) makes one draft bill
 * per due date from its line template when run (finance office: all; unit
 * office: its units); a due date is never made twice (unique key). The unit
 * enters the vendor's bill number and the actual amounts, then sends it.
 */
class UniversityExpenseBillService
{
    use UniversityExpenseSupport;

    public const FREQUENCIES = ['monthly' => 1, 'quarterly' => 3, 'half_yearly' => 6, 'yearly' => 12];
    private const MAX_LINES = 50;
    private const FILE_KINDS = ['bill', 'approval', 'other'];

    private string $auditModule = 'UniversityExpense';
    private $model;
    private ?UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    private UniversityBudgetControl $control;
    /** @var callable|null */
    private $poster;
    private ?string $fileRoot;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?callable $poster, ?callable $audit = null, ?callable $today = null,
        ?callable $now = null, ?string $fileRoot = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->poster = $poster;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->fileRoot = $fileRoot;
        $this->control = new UniversityBudgetControl($model, $workflow, $audit, $this->today, $this->now, $scopes);
    }

    /** @return array<string, callable> listener for uni_exp_bill */
    public static function workflowListeners($model, ?callable $poster, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_exp_bill' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $poster, $today, $now): void {
                (new self($model, null, null, $poster, null, $today, $now))->decideBill($branchId, $id, $status, $instanceId);
            },
        ];
    }

    /** @return array<string, callable> project PI resolver (M4 approver type project_pi) */
    public static function piResolvers($model): array
    {
        return [
            'uni_exp_bill' => static function (int $branchId, int $id) use ($model): ?array {
                $projects = array_filter(array_column($model->billLines($id), 'project_id'));

                return $projects === [] ? null : $model->projectPis($projects);
            },
        ];
    }

    // =================================================================== bills

    /** Filters: vendor_id, status, schedule_id, q. Staff see their units' bills. */
    public function bills(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        foreach (['status', 'q'] as $key) {
            if (is_string($filters[$key] ?? null) && trim($filters[$key]) !== '') {
                $where[$key] = mb_substr(trim($filters[$key]), 0, 60);
            }
        }
        foreach (['vendor_id', 'schedule_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }
        if (($units = $this->listUnits($actor)) !== null) {
            $where['unit_ids'] = $units;
        }

        return array_map(fn ($b) => $this->presentBill($b, false), $this->model->bills($actor['branch_id'], $where));
    }

    public function bill(array $actor, int $id): array
    {
        $this->assertReady($actor);

        return $this->presentBill($this->requireBill($actor, $id), true);
    }

    /** {vendor_id, org_unit_id, vendor_bill_no?, vendor_bill_date?, description, lines: [{category_id, description, taxable_amount, gst_rate?, gst_type?, gst_credit?, budget_head_id?, fund_id?, project_id?}]} */
    public function createBill(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $unit = $this->activeUnit($branch, $input['org_unit_id'] ?? null, $errors);
        $vendorId = self::id($input['vendor_id'] ?? null);
        if ($vendorId === null || $this->model->vendor($vendorId) === null) {
            $errors['vendor_id'] = 'Choose the vendor.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->assertUnitOffice($actor, $unit);
        $id = $this->model->transaction(function () use ($actor, $branch, $unit, $vendorId, $input) {
            $year = $this->finYear($branch, ($this->today)());
            [$row, $lines] = $this->fields($branch, $unit, $vendorId, (int) $year['id'], $input, null);
            $id = $this->model->insertBill($row + ['fk_branchID' => $branch, 'bill_no' => $this->nextNumber($branch, (int) $actor['id'], 'uni_exp_bill', $year), 'year_id' => (int) $year['id'],
                'vendor_id' => $vendorId, 'org_unit_id' => $unit, 'status' => 'draft', 'created_by' => $actor['id']]);
            $this->model->replaceBillLines($id, $lines);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['vendor_id' => $vendorId, 'org_unit_id' => $unit], 'Expense bill drafted');

        return $this->bill($actor, $id);
    }

    /** Same fields as create (not vendor_id, org_unit_id) while draft or returned. */
    public function updateBill(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $current = $this->requireBill($actor, $id);
        $this->model->transaction(function () use ($branch, $id, $input, $current) {
            $b = $this->model->bill($branch, $id, true);
            if (!in_array($b['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned bill can be changed; this one is ' . $b['status'] . '.', 'INVALID_STATUS');
            }
            [$row, $lines] = $this->fields($branch, (int) $b['org_unit_id'], (int) $b['vendor_id'], (int) $b['year_id'], $input, $current);
            $this->model->updateBill($id, $row);
            $this->model->replaceBillLines($id, $lines);
        });
        $this->log($actor, 'UPDATE', $id, [], ['bill_total' => $this->model->bill($branch, $id)['bill_total']], 'Expense bill changed');

        return $this->bill($actor, $id);
    }

    /** Sends a draft (or resubmits a returned) bill into uni_exp_bill; the budget is reserved per head and fund. */
    public function submitBill(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->requireBill($actor, $id);
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $warnings = $this->model->transaction(function () use ($actor, $branch, $id) {
            $b = $this->model->bill($branch, $id, true);
            if (!in_array($b['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned bill can be sent; this one is ' . $b['status'] . '.', 'INVALID_STATUS');
            }
            if ($b['vendor_bill_no'] === null || $b['vendor_bill_date'] === null) {
                throw UniversityException::validation(['vendor_bill_no' => 'Enter the vendor\'s bill number and date before sending.']);
            }
            $lines = $this->model->billLines($id);
            if ($lines === []) {
                throw UniversityException::validation(['lines' => 'Add at least one line.']);
            }
            if (($why = $this->vendorProblem($branch, (int) $b['vendor_id'], ($this->today)())) !== null) {
                throw UniversityException::conflict($why, 'VENDOR_NOT_ALLOWED');
            }
            $projectWarnings = $this->projectCheck($branch, array_map(static fn ($l) => ['project_id' => $l['project_id'], 'budget_head_id' => (int) $l['budget_head_id'],
                'amount' => self::dbPaise($l['budget_amount']), 'date' => $b['vendor_bill_date'], 'field' => 'lines.' . ((int) $l['line_no'] - 1) . '.project_id'], $lines), ['uni_exp_bill' => $id]);
            $round = (int) $b['submit_round'] + 1;
            $warnings = array_merge($this->reserveRound($actor, 'uni_exp_bill', $id, $b['bill_no'], $round, (int) $b['org_unit_id'], self::groupsOf($lines), ($this->today)()), $projectWarnings);
            $this->model->updateBill($id, ['submit_round' => $round]);
            if ($b['status'] === 'returned') {
                $this->workflow->resubmit($actor, (int) $b['workflow_instance_id'], ['amount' => $b['bill_total']]);
            } else {
                $this->workflow->submit($actor, ['document_type' => 'uni_exp_bill', 'document_id' => $id, 'org_unit_id' => (int) $b['org_unit_id'], 'amount' => $b['bill_total'],
                    'document_ref' => mb_substr($b['bill_no'] . ' ' . $b['vendor_name'], 0, 60)], true);
            }

            return $warnings;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'pending'], 'Expense bill sent for approval');

        return $this->bill($actor, $id) + ['warnings' => array_values(array_unique($warnings))];
    }

    /** {reason, date?} Draft / returned: cancelled. Approved (finance office), not paid and on no live payment: the journal is reversed on date. */
    public function cancelBill(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        $date = $this->date($input['date'] ?? ($this->today)(), 'date', $errors, true, 'Reversal date');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->requireBill($actor, $id);
        $this->model->transaction(function () use ($actor, $branch, $id, $reason, $date) {
            $b = $this->model->bill($branch, $id, true);
            $cancel = ['status' => 'cancelled', 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)(), 'cancel_reason' => $reason];
            if (in_array($b['status'], ['draft', 'returned'], true)) {
                $this->model->updateBill($id, $cancel);

                return;
            }
            if ($b['status'] !== 'approved') {
                throw UniversityException::conflict('This bill is ' . $b['status'] . '; ' . ($b['status'] === 'pending' ? 'withdraw it from the approvals screen.' : 'it cannot be cancelled.'), 'INVALID_STATUS');
            }
            $this->assertFinance($actor);
            if (self::dbPaise($b['paid_amount']) > 0 || ($pv = $this->model->livePaymentsOfBill($id)) !== []) {
                throw UniversityException::conflict('This bill is on vendor payment ' . ($pv[0] ?? '') . '; cancel that payment first.', 'BILL_PAID');
            }
            if ($date < substr((string) $b['approved_at'], 0, 10)) {
                throw UniversityException::validation(['date' => 'The reversal cannot be dated before the approval.']);
            }
            $reversal = $this->adapter()->reverse($actor, 'uni_exp_bill', $id, 'approved', 'cancelled', $date, 'Cancelled expense bill ' . $b['bill_no'] . ': ' . $reason);
            $this->model->updateBill($id, $cancel + ['reversal_posting_id' => $reversal['posting_id']]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason], 'Expense bill cancelled');

        return $this->bill($actor, $id);
    }

    /** Listener body for uni_exp_bill. */
    public function decideBill(int $branchId, int $id, string $status, int $instanceId): void
    {
        $b = $this->model->bill($branchId, $id, true);
        if ($b === null) {
            return;
        }
        if ($status !== 'approved') {
            if (in_array($status, ['returned', 'rejected', 'cancelled'], true)) {
                $this->cancelRound($this->approverActor($branchId, $instanceId), 'uni_exp_bill', $id, (int) $b['submit_round']);
            }
            $this->model->updateBill($id, ['workflow_instance_id' => $instanceId, 'status' => ['cancelled' => 'draft'][$status] ?? $status]);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $round = (int) $b['submit_round'];
        $this->assertNoOverride($branchId, 'uni_exp_bill', $id, $round, 'Bill ' . $b['bill_no']);
        $date = ($this->today)();
        $lines = $this->model->billLines($id);
        $debits = [];
        $gst = ['cgst' => 0, 'sgst' => 0, 'igst' => 0];
        foreach ($lines as $l) {
            $role = $this->expenseRole($branchId, 'uni_exp_bill', (int) $l['budget_head_id'], $date);
            $k = $role . ':' . $l['budget_head_id'] . ':' . $l['fund_id'] . ':' . ($l['project_id'] ?? '');
            $debits[$k] ??= ['role' => $role, 'entry_type' => 'Dr', 'amount' => 0, 'tags' => ['org_unit_id' => (int) $b['org_unit_id'], 'budget_head_id' => (int) $l['budget_head_id'],
                'fund_id' => (int) $l['fund_id'], 'project_id' => $l['project_id'] === null ? null : (int) $l['project_id']]];
            $debits[$k]['amount'] += self::dbPaise($l['budget_amount']);
            if ((int) $l['gst_credit'] === 1) {
                foreach ($gst as $t => $v) {
                    $gst[$t] += self::dbPaise($l[$t . '_amount']);
                }
            }
        }
        $postLines = array_values($debits);
        foreach ($gst as $t => $v) {
            if ($v > 0) {
                $postLines[] = ['role' => 'gst_input_' . $t, 'entry_type' => 'Dr', 'amount' => $v];
            }
        }
        $postLines[] = ['role' => 'vendor_payable', 'entry_type' => 'Cr', 'amount' => self::dbPaise($b['bill_total'])];
        $posting = $this->adapter()->post($actor, ['source_module' => 'uni_exp_bill', 'document_id' => $id, 'event' => 'approved', 'date' => $date, 'voucher_type' => 'Journal',
            'narration' => 'Expense bill ' . $b['bill_no'] . ' (' . $b['vendor_name'] . ' no. ' . $b['vendor_bill_no'] . ' of ' . $b['vendor_bill_date'] . '): ' . $b['description'],
            'lines' => array_map(static fn ($l) => ['amount' => self::rupees($l['amount'])] + $l, $postLines)]);
        $this->releaseRound($actor, 'uni_exp_bill', $id, $round, self::groupsOf($lines));
        $this->model->updateBill($id, ['status' => 'approved', 'workflow_instance_id' => $instanceId, 'posting_id' => $posting['posting_id'], 'approved_at' => ($this->now)()]);
    }

    /** {kind} + multipart "file". */
    public function addFile(array $actor, int $id, array $input, ?array $file): array
    {
        $this->assertReady($actor);
        $b = $this->requireBill($actor, $id);
        if (in_array($b['status'], ['cancelled', 'rejected'], true)) {
            throw UniversityException::conflict('This bill is ' . $b['status'] . '.', 'INVALID_STATUS');
        }
        $fileId = $this->storeFile($actor, 'bill_id', $id, 'exb/' . $id, array_diff_key($input, ['claim_line_no' => 1]), $file, self::FILE_KINDS);
        $this->log($actor, 'CREATE', $fileId, [], ['bill_id' => $id, 'kind' => $input['kind'] ?? 'other'], 'Expense bill file added');

        return self::presentFile($this->model->expFile($actor['branch_id'], $fileId));
    }

    /** @return array{content:string, name:string, mime:string} */
    public function downloadFile(array $actor, int $fileId): array
    {
        $this->assertReady($actor);
        $f = $this->model->expFile($actor['branch_id'], $fileId);
        if ($f === null || $f['bill_id'] === null) {
            throw UniversityException::notFound('File not found.');
        }
        $this->requireBill($actor, (int) $f['bill_id']);

        return ['content' => $this->readFile($f['file_path'], $f['sha256']), 'name' => $f['original_name'], 'mime' => $f['mime_type']];
    }

    // =============================================================== schedules

    /** Filters: status, vendor_id. */
    public function schedules(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        if (is_string($filters['status'] ?? null) && $filters['status'] !== '') {
            $where['status'] = $filters['status'];
        }
        if (($v = self::id($filters['vendor_id'] ?? null)) !== null) {
            $where['vendor_id'] = $v;
        }
        if (($units = $this->listUnits($actor)) !== null) {
            $where['unit_ids'] = $units;
        }

        return array_map(fn ($s) => $this->presentSchedule($s), $this->model->schedules($actor['branch_id'], $where));
    }

    /** {vendor_id, org_unit_id, title, frequency, start_date, end_date?, lines: [as bill lines]} */
    public function createSchedule(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $unit = $this->activeUnit($branch, $input['org_unit_id'] ?? null, $errors);
        $vendorId = self::id($input['vendor_id'] ?? null);
        if ($vendorId === null || $this->model->vendor($vendorId) === null) {
            $errors['vendor_id'] = 'Choose the vendor.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->assertUnitOffice($actor, $unit);
        $row = $this->scheduleFields($branch, $unit, $input, null);
        $id = $this->model->insertSchedule($row + ['fk_branchID' => $branch, 'vendor_id' => $vendorId, 'org_unit_id' => $unit, 'status' => 'active', 'created_by' => $actor['id']]);
        $this->log($actor, 'CREATE', $id, [], $row + ['vendor_id' => $vendorId], 'Bill schedule added');

        return $this->presentSchedule($this->model->schedule($branch, $id));
    }

    /** {title?, end_date?, lines?, status?: active|paused|ended} The start date and frequency stay (due dates already made depend on them). */
    public function updateSchedule(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $s = $this->model->schedule($branch, $id);
        if ($s === null || (!$this->isFinance($actor) && !$this->inScope($actor, (int) $s['org_unit_id']))) {
            throw UniversityException::notFound('Schedule not found.');
        }
        $row = $this->scheduleFields($branch, (int) $s['org_unit_id'], array_diff_key($input, ['frequency' => 1, 'start_date' => 1]) + ['frequency' => $s['frequency'], 'start_date' => $s['start_date']], $s);
        unset($row['frequency'], $row['start_date']);
        $status = $input['status'] ?? $s['status'];
        if (!in_array($status, ['active', 'paused', 'ended'], true)) {
            throw UniversityException::validation(['status' => 'Status: active, paused or ended.']);
        }
        $this->model->updateSchedule($id, $row + ['status' => $status]);
        $this->log($actor, 'UPDATE', $id, [], $row + ['status' => $status], 'Bill schedule changed');

        return $this->presentSchedule($this->model->schedule($branch, $id));
    }

    /** {as_of?} Makes the draft bills of every due date up to as_of (finance office: all schedules; unit office: its units). */
    public function runSchedules(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $asOf = $this->date($input['as_of'] ?? ($this->today)(), 'as_of', $errors, true, 'As of');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $where = ['status' => 'active'];
        if (($units = $this->listUnits($actor)) !== null) {
            $where['unit_ids'] = $units;
        }
        $made = [];
        foreach ($this->model->schedules($branch, $where) as $listed) {
            $made = array_merge($made, $this->model->transaction(function () use ($actor, $branch, $listed, $asOf) {
                $s = $this->model->schedule($branch, (int) $listed['id'], true);
                if ($s['status'] !== 'active') {
                    return [];
                }
                $out = [];
                $months = self::FREQUENCIES[$s['frequency']];
                for ($k = 0; $k < 1200; $k++) {
                    $due = self::addMonths($s['start_date'], $k * $months);
                    if ($s['last_due_on'] !== null && $due <= $s['last_due_on']) {
                        continue;
                    }
                    if (($s['end_date'] !== null && $due > $s['end_date']) || $due > $asOf) {
                        break;
                    }
                    if (!$this->model->scheduleBillExists((int) $s['id'], $due)) {
                        $year = $this->finYear($branch, $due);
                        [$row, $lines] = $this->fields($branch, (int) $s['org_unit_id'], (int) $s['vendor_id'], (int) $year['id'],
                            ['description' => mb_substr($s['title'] . ' (due ' . $due . ')', 0, 500), 'lines' => json_decode($s['lines_json'], true)], null, false);
                        $id = $this->model->insertBill($row + ['fk_branchID' => $branch, 'bill_no' => $this->nextNumber($branch, (int) $actor['id'], 'uni_exp_bill', $year), 'year_id' => (int) $year['id'],
                            'vendor_id' => (int) $s['vendor_id'], 'org_unit_id' => (int) $s['org_unit_id'], 'schedule_id' => (int) $s['id'], 'due_on' => $due, 'status' => 'draft', 'created_by' => $actor['id']]);
                        $this->model->replaceBillLines($id, $lines);
                        $out[] = $id;
                    }
                    $this->model->updateSchedule((int) $s['id'], ['last_due_on' => $due]);
                    $s['last_due_on'] = $due;
                }
                if ($s['end_date'] !== null && self::nextDue($s) > $s['end_date']) {
                    $this->model->updateSchedule((int) $s['id'], ['status' => 'ended']);
                }

                return $out;
            }));
        }
        if ($made !== []) {
            $this->log($actor, 'CREATE', 0, [], ['bills' => $made, 'as_of' => $asOf], 'Scheduled bills made');
        }

        return ['as_of' => $asOf, 'bills' => array_map(fn ($id) => $this->presentBill($this->model->bill($branch, $id), false), $made)];
    }

    // ================================================================ private

    /** Unit office (scope covers the unit) or finance office. */
    private function assertUnitOffice(array $actor, int $unitId): void
    {
        if (!$this->isFinance($actor) && !$this->inScope($actor, $unitId)) {
            throw new UniversityException(403, 'Only the unit office (scope over the unit) or the finance office raises vendor bills for it.', 'FORBIDDEN');
        }
    }

    private function requireBill(array $actor, int $id): array
    {
        $b = $id > 0 ? $this->model->bill($actor['branch_id'], $id) : null;
        if ($b === null || (!$this->isFinance($actor) && !$this->inScope($actor, (int) $b['org_unit_id']))) {
            throw UniversityException::notFound('Bill not found.');
        }

        return $b;
    }

    /** @return array<string, array{head:int, fund:int, amount:int}> */
    private static function groupsOf(array $lines): array
    {
        return self::budgetGroups(array_map(static fn ($l) => ['head' => (int) $l['budget_head_id'], 'fund' => (int) $l['fund_id'], 'amount' => self::dbPaise($l['budget_amount'])], $lines));
    }

    /**
     * Header and line rows of a bill with GST worked out. $guard: procurement guard, splitting flag and duplicate bill checks (not for drafts made
     * by a schedule, which are checked when edited and sent).
     * @return array{0: array, 1: list<array>}
     */
    private function fields(int $branchId, int $unitId, int $vendorId, int $yearId, array $input, ?array $current, bool $guard = true): array
    {
        $errors = [];
        $today = ($this->today)();
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $row = ['vendor_bill_no' => $this->text($pick('vendor_bill_no'), 40, 'vendor_bill_no', $errors, false, 'Vendor bill number'),
            'vendor_bill_date' => $this->date($pick('vendor_bill_date'), 'vendor_bill_date', $errors, false, 'Vendor bill date'),
            'description' => $this->text($pick('description'), 500, 'description', $errors, true, 'Description')];
        if ($row['vendor_bill_date'] !== null && $row['vendor_bill_date'] > $today) {
            $errors['vendor_bill_date'] = 'The bill date cannot be in the future.';
        }
        $given = $input['lines'] ?? ($current === null ? null : array_map(static fn ($l) => array_intersect_key($l, array_flip(['category_id', 'description', 'taxable_amount', 'gst_rate', 'gst_type',
            'gst_credit', 'budget_head_id', 'fund_id', 'project_id'])), $this->model->billLines((int) $current['id'])));
        if (!is_array($given) || $given === [] || count($given) > self::MAX_LINES) {
            $errors['lines'] = 'List 1 to ' . self::MAX_LINES . ' lines.';
            $given = [];
        }
        $settings = $this->expSettingsRow($branchId);
        $categories = array_column($this->model->categories($branchId), null, 'id');
        $exceptBill = $current === null ? 0 : (int) $current['id'];
        $date = $row['vendor_bill_date'] ?? $today;
        $lines = [];
        $flags = [];
        $inBill = [];
        $totals = ['taxable' => 0, 'gst' => 0];
        foreach (array_values($given) as $n => $l) {
            $f = "lines.$n.";
            $l = is_array($l) ? $l : [];
            $before = count($errors);
            $catId = self::id($l['category_id'] ?? null);
            $cat = $catId === null ? null : ($categories[$catId] ?? null);
            $taxable = $this->amountIn($l['taxable_amount'] ?? null, $f . 'taxable_amount', $errors, false, 'Taxable amount');
            $rate = self::moneyOrZero($l['gst_rate'] ?? null);
            if ($rate === null || $rate > 4000) {
                $errors[$f . 'gst_rate'] = 'GST rate from 0 to 40 %.';
            }
            $type = $l['gst_type'] ?? 'intra';
            if (!in_array($type, ['intra', 'inter'], true)) {
                $errors[$f . 'gst_type'] = 'GST type: intra (CGST + SGST) or inter (IGST).';
            }
            $tags = $this->lineTags($branchId, $unitId, $l['budget_head_id'] ?? ($cat['budget_head_id'] ?? null), $l['fund_id'] ?? null, $l['project_id'] ?? null, $date, $errors, $f);
            $desc = $this->text($l['description'] ?? null, 255, $f . 'description', $errors, true, 'Description');
            if ($guard && $taxable !== null) {
                $this->checkCategory($branchId, $cat, $taxable, $date, $settings, function (string $from, string $to) use ($vendorId, $catId, $exceptBill, &$inBill): int {
                    return self::dbPaise($this->model->vendorCategorySpend($vendorId, (int) $catId, $from, $to, $exceptBill)) + ($inBill[$catId] ?? 0);
                }, $errors, $f, $flags);
                $inBill[$catId] = ($inBill[$catId] ?? 0) + $taxable;
            } elseif ($cat === null || $cat['status'] !== 'active') {
                $errors[$f . 'category_id'] = 'Choose an active expense category.';
            }
            if (count($errors) > $before) {
                continue;
            }
            $credit = self::bool($l['gst_credit'] ?? false);
            $cgst = $type === 'intra' ? self::mulDiv($taxable, $rate, 20000) : 0;
            $igst = $type === 'inter' ? self::mulDiv($taxable, $rate, 10000) : 0;
            $total = $taxable + 2 * $cgst + $igst;
            $totals['taxable'] += $taxable;
            $totals['gst'] += 2 * $cgst + $igst;
            $lines[] = ['line_no' => $n + 1, 'category_id' => $catId, 'description' => $desc, 'taxable_amount' => self::rupees($taxable), 'gst_rate' => self::rupees($rate), 'gst_type' => $type,
                'gst_credit' => $credit ? 1 : 0, 'cgst_amount' => self::rupees($cgst), 'sgst_amount' => self::rupees($cgst), 'igst_amount' => self::rupees($igst), 'line_total' => self::rupees($total),
                'budget_amount' => self::rupees($credit ? $taxable : $total)] + $tags;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($guard && $row['vendor_bill_no'] !== null) {
            if (($dup = $this->model->vendorBillTaken($vendorId, $yearId, $row['vendor_bill_no'], $exceptBill)) !== null) {
                throw new UniversityException(409, 'Bill ' . $row['vendor_bill_no'] . ' of this vendor is already on ' . $dup . '.', 'DUPLICATE_BILL',
                    [['field' => 'vendor_bill_no', 'message' => 'Already entered.', 'code' => 'DUPLICATE_BILL']]);
            }
            $v = $this->model->vendor($vendorId);
            if (!empty($v['gst']) && ($dup = $this->model->duplicateBill((string) $v['gst'], $row['vendor_bill_no'], $row['vendor_bill_date'], 0, $exceptBill)) !== null) {
                throw new UniversityException(409, 'Bill ' . $row['vendor_bill_no'] . ' of this vendor is already on ' . $dup . '.', 'DUPLICATE_BILL',
                    [['field' => 'vendor_bill_no', 'message' => 'Already entered.', 'code' => 'DUPLICATE_BILL']]);
            }
        }

        return [$row + ['taxable_total' => self::rupees($totals['taxable']), 'gst_total' => self::rupees($totals['gst']), 'bill_total' => self::rupees($totals['taxable'] + $totals['gst']),
            'flags' => self::flagText($flags)], $lines];
    }

    private function scheduleFields(int $branchId, int $unitId, array $input, ?array $current): array
    {
        $errors = [];
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $row = ['title' => $this->text($pick('title'), 255, 'title', $errors, true, 'Title'), 'frequency' => $pick('frequency'),
            'start_date' => $this->date($pick('start_date'), 'start_date', $errors, true, 'First due date'), 'end_date' => $this->date($pick('end_date'), 'end_date', $errors, false, 'End date')];
        if (!isset(self::FREQUENCIES[$row['frequency']])) {
            $errors['frequency'] = 'Frequency: ' . implode(', ', array_keys(self::FREQUENCIES)) . '.';
        }
        if ($row['start_date'] !== null && $row['end_date'] !== null && $row['end_date'] < $row['start_date']) {
            $errors['end_date'] = 'The end date cannot be before the first due date.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $template = array_key_exists('lines', $input) ? $input['lines'] : json_decode((string) ($current['lines_json'] ?? '[]'), true);
        [, $lines] = $this->fields($branchId, $unitId, 0, 0, ['description' => $row['title'], 'lines' => $template], null, false);
        $row['lines_json'] = json_encode(array_map(static fn ($l) => ['category_id' => (int) $l['category_id'], 'description' => $l['description'], 'taxable_amount' => $l['taxable_amount'],
            'gst_rate' => $l['gst_rate'], 'gst_type' => $l['gst_type'], 'gst_credit' => (int) $l['gst_credit'], 'budget_head_id' => $l['budget_head_id'], 'fund_id' => $l['fund_id'],
            'project_id' => $l['project_id']], $lines), JSON_UNESCAPED_UNICODE);

        return $row;
    }

    /** Date + months, the day clamped to the month's end (31 Jan + 1 month = 28 / 29 Feb). */
    private static function addMonths(string $date, int $months): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        $index = $y * 12 + ($m - 1) + $months;
        $year = intdiv($index, 12);
        $month = $index % 12 + 1;
        $last = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->format('t');

        return sprintf('%04d-%02d-%02d', $year, $month, min($d, $last));
    }

    private static function nextDue(array $s): string
    {
        $months = self::FREQUENCIES[$s['frequency']];
        for ($k = 0; $k < 1200; $k++) {
            $due = self::addMonths($s['start_date'], $k * $months);
            if ($s['last_due_on'] === null || $due > $s['last_due_on']) {
                return $due;
            }
        }

        return '9999-12-31';
    }

    private function presentBill(array $b, bool $detail): array
    {
        $out = ['id' => (int) $b['id'], 'bill_no' => $b['bill_no'], 'year_code' => $b['year_code'], 'vendor_id' => (int) $b['vendor_id'], 'vendor_name' => $b['vendor_name'],
            'org_unit_id' => (int) $b['org_unit_id'], 'org_unit_name' => $b['org_unit_name'], 'schedule_id' => $b['schedule_id'] === null ? null : (int) $b['schedule_id'], 'due_on' => $b['due_on'],
            'vendor_bill_no' => $b['vendor_bill_no'], 'vendor_bill_date' => $b['vendor_bill_date'], 'description' => $b['description'], 'taxable_total' => $b['taxable_total'],
            'gst_total' => $b['gst_total'], 'bill_total' => $b['bill_total'], 'paid_amount' => $b['paid_amount'], 'payment_status' => $b['payment_status'],
            'flags' => $b['flags'] === null ? [] : explode(',', $b['flags']), 'status' => $b['status'], 'approval_status' => $b['approval_status'],
            'workflow_instance_id' => $b['workflow_instance_id'] === null ? null : (int) $b['workflow_instance_id'], 'posting_id' => $b['posting_id'] === null ? null : (int) $b['posting_id'],
            'reversal_posting_id' => $b['reversal_posting_id'] === null ? null : (int) $b['reversal_posting_id'], 'approved_at' => $b['approved_at'], 'cancelled_at' => $b['cancelled_at'],
            'cancel_reason' => $b['cancel_reason'], 'created_at' => $b['created_at']];
        if ($detail) {
            $out['lines'] = array_map(static fn ($l) => ['line_no' => (int) $l['line_no'], 'category_id' => (int) $l['category_id'], 'category_name' => $l['category_name'], 'description' => $l['description'],
                'taxable_amount' => $l['taxable_amount'], 'gst_rate' => $l['gst_rate'], 'gst_type' => $l['gst_type'], 'gst_credit' => (int) $l['gst_credit'] === 1, 'cgst_amount' => $l['cgst_amount'],
                'sgst_amount' => $l['sgst_amount'], 'igst_amount' => $l['igst_amount'], 'line_total' => $l['line_total'], 'budget_amount' => $l['budget_amount'], 'budget_head_id' => (int) $l['budget_head_id'],
                'fund_id' => (int) $l['fund_id'], 'project_id' => $l['project_id'] === null ? null : (int) $l['project_id']], $this->model->billLines((int) $b['id']));
            $out['files'] = array_map(static fn ($f) => self::presentFile($f), $this->model->expFiles('bill_id', (int) $b['id']));
        }

        return $out;
    }

    private function presentSchedule(array $s): array
    {
        return ['id' => (int) $s['id'], 'vendor_id' => (int) $s['vendor_id'], 'vendor_name' => $s['vendor_name'], 'org_unit_id' => (int) $s['org_unit_id'], 'org_unit_name' => $s['org_unit_name'],
            'title' => $s['title'], 'frequency' => $s['frequency'], 'start_date' => $s['start_date'], 'end_date' => $s['end_date'], 'last_due_on' => $s['last_due_on'], 'next_due_on' => self::nextDue($s),
            'lines' => json_decode($s['lines_json'], true), 'status' => $s['status']];
    }
}
