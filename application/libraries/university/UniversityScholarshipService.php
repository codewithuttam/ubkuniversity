<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFeeSupport.php';

/**
 * U7 scholarships (design docs/university/E6_U7_Student_Finance_Design.html,
 * U7-Q5).
 *
 * - Government / private schemes (nsp, state, private, other): awards with the
 *   portal application id and status, updated by hand or CSV import. Paid to
 *   the university: from sanction the covered dues are deferred up to the
 *   sanctioned amount (the student is fee-clear), and a bulk scholarship
 *   receipt settles them; rejection or a short payment ends the deferral.
 *   Paid to the student: tracking only, unless the scheme defers dues until
 *   the money is disbursed.
 * - Institutional, merit and need schemes: sanctioned through M4
 *   uni_fee_scholarship and settled at once, by a journal Dr
 *   scholarship_expense (scheme fund) Cr fee income, or with no voucher when
 *   the scheme acts as a concession.
 */
class UniversityScholarshipService
{
    use UniversityFeeSupport;

    private const INSTITUTIONAL = ['institutional', 'merit', 'need'];
    private const STATUSES = ['applied', 'verified', 'in_approval', 'sanctioned', 'disbursed', 'rejected', 'cancelled'];
    private const MAX_IMPORT = 2000;

    private string $auditModule = 'UniversityFees';
    private $model;
    private ?UniversityScopeService $scopes;
    /** @var callable|null */
    private $audit;
    /** @var callable|null */
    private $poster;
    private ?UniversityWorkflowService $workflow;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $poster = null, ?UniversityWorkflowService $workflow = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->poster = $poster;
        $this->workflow = $workflow;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    public static function workflowListeners($model, callable $poster, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_fee_scholarship' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $poster, $today, $now): void {
                (new self($model, null, null, $poster, null, $today, $now))->decide($branchId, $id, $status, $instanceId);
            },
        ];
    }

    // ---------------------------------------------------------------- reading

    /** Filters: student_academic_id, scheme_id, status, academy_year_id, source, portal_app_id. */
    public function awards(array $actor, array $filters): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeReader($actor);
        $where = [];
        foreach (['student_academic_id', 'scheme_id', 'academy_year_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }
        if (in_array($filters['status'] ?? null, self::STATUSES, true)) {
            $where['status'] = $filters['status'];
        }
        if (is_string($filters['source'] ?? null) && $filters['source'] !== '') {
            $where['source'] = $filters['source'];
        }
        if (is_string($filters['portal_app_id'] ?? null) && $filters['portal_app_id'] !== '') {
            $where['portal_app_id'] = trim($filters['portal_app_id']);
        }
        if (isset($where['student_academic_id'])) {
            $this->requireStudentRecord($actor, $where['student_academic_id']);
        } elseif (!$this->isFeeOfficer($actor) && !$this->isFinance($actor)) {
            throw UniversityException::validation(['student_academic_id' => 'Choose a student.']);
        }

        return array_map(fn ($w) => $this->present($w, false), $this->model->scholarships($actor['branch_id'], $where));
    }

    public function award(array $actor, int $id): array
    {
        $this->assertFeeReady($actor);

        return $this->present($this->requireAward($actor, $id), true);
    }

    // ------------------------------------------------------------------ awards

    /**
     * {student_academic_id, scheme_id, academy_year_id, portal_app_id?, status?: applied|verified, amount_applied?, applied_on?, remarks?}
     * One live award per scheme, student and year. Fee office.
     */
    public function create(array $actor, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $a = $this->requireStudentRecord($actor, $input['student_academic_id'] ?? null);
        $errors = [];
        $scheme = ($sid = self::id($input['scheme_id'] ?? null)) === null ? null : $this->model->scheme('scholarship', $branch, $sid);
        if ($scheme === null || $scheme['status'] !== 'active') {
            $errors['scheme_id'] = 'Choose an active scholarship scheme.';
        }
        $yearId = self::id($input['academy_year_id'] ?? null);
        if ($yearId === null || $this->model->academyYear($yearId) === null) {
            $errors['academy_year_id'] = 'Choose the academic year of the award.';
        }
        $row = ['portal_app_id' => $this->text($input['portal_app_id'] ?? null, 60, 'portal_app_id', $errors, false, 'Portal application id'),
            'status' => self::choice($input['status'] ?? null, ['applied', 'verified'], 'status', $errors, 'applied'),
            'applied_on' => $this->date($input['applied_on'] ?? null, 'applied_on', $errors, false, 'Applied on'),
            'remarks' => $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, false, 'Remarks')];
        $applied = ($input['amount_applied'] ?? null) === null || $input['amount_applied'] === '' ? null : $this->amountIn($input['amount_applied'], 'amount_applied', $errors);
        $row['amount_applied'] = $applied === null ? null : self::rupees($applied);
        if ($scheme !== null && $applied !== null && $scheme['max_amount'] !== null && $applied > self::dbPaise($scheme['max_amount'])) {
            $errors['amount_applied'] = 'The scheme gives at most ' . $scheme['max_amount'] . '.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $a, $scheme, $yearId, $row) {
            $this->model->lockFeeSettings($branch);
            if ($this->model->liveAwardExists((int) $scheme['id'], (int) $a['id'], $yearId)) {
                throw UniversityException::conflict('The student already has a live award of this scheme for the year.', 'DUPLICATE_AWARD');
            }
            $id = $this->model->insertScholarship($row + ['fk_branchID' => $branch, 'scheme_id' => (int) $scheme['id'], 'student_id' => (int) $a['student_id'], 'student_academic_id' => (int) $a['id'],
                'academy_year_id' => $yearId, 'created_by' => $actor['id']]);
            $this->syncDeferral($actor, $id);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['scheme' => $scheme['code'], 'student_academic_id' => (int) $a['id']] + $row, 'Scholarship recorded');

        return $this->award($actor, $id);
    }

    /**
     * {status, amount_sanctioned?, sanctioned_on?, disbursed_on?, amount_applied?, portal_app_id?, remarks?} Portal status of a government /
     * private award: verified, sanctioned (amount required), disbursed (paid to the student; for awards paid to the university it means no
     * more money comes), rejected, cancelled. Fee office.
     */
    public function update(array $actor, int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        [$old, $new] = $this->model->transaction(function () use ($actor, $branch, $id, $input) {
            $this->model->lockFeeSettings($branch);
            $w = $this->requireAward($actor, $id, true);
            $row = $this->statusChange($w, $input);
            $this->model->updateScholarship($id, $row);
            $this->syncDeferral($actor, $id);
            $this->ledger()->event($branch, (int) $w['student_id'], (int) $w['student_academic_id'], 'adjusted', 'scholarship', $id, null,
                ['status' => $row['status'] ?? $w['status'], 'from' => $w['status']], (int) $actor['id']);

            return [['status' => $w['status'], 'amount_sanctioned' => $w['amount_sanctioned']], $row];
        });
        $this->log($actor, 'UPDATE', $id, $old, $new, 'Scholarship status');

        return $this->award($actor, $id);
    }

    /** Validated change of an award (shared by update and the CSV import). */
    private function statusChange(array $w, array $input): array
    {
        $errors = [];
        $row = [];
        if (in_array($w['status'], ['rejected', 'cancelled', 'in_approval'], true) || ($w['status'] === 'disbursed' && in_array($w['source'], self::INSTITUTIONAL, true))) {
            throw UniversityException::conflict('This award is ' . $w['status'] . ' and cannot change here.', 'INVALID_STATUS');
        }
        $institutional = in_array($w['source'], self::INSTITUTIONAL, true);
        if (array_key_exists('status', $input) && $input['status'] !== $w['status']) {
            $allowed = $institutional ? ['verified', 'rejected', 'cancelled'] : ['verified', 'sanctioned', 'disbursed', 'rejected', 'cancelled'];
            $row['status'] = self::choice($input['status'], $allowed, 'status', $errors);
            if ($institutional && $input['status'] === 'sanctioned') {
                $errors['status'] = 'Institutional, merit and need scholarships are sanctioned through approval (submit).';
            }
            if ($w['status'] === 'disbursed' && $row['status'] !== null) {
                $errors['status'] = 'A disbursed award does not change status.';
            }
        }
        foreach (['portal_app_id' => 60, 'remarks' => 500] as $key => $max) {
            if (array_key_exists($key, $input)) {
                $row[$key] = $this->text($input[$key], $max, $key, $errors, false, $key === 'remarks' ? 'Remarks' : 'Portal application id');
            }
        }
        if (array_key_exists('amount_applied', $input)) {
            $v = $input['amount_applied'] === null || $input['amount_applied'] === '' ? null : $this->amountIn($input['amount_applied'], 'amount_applied', $errors);
            $row['amount_applied'] = $v === null ? null : self::rupees($v);
        }
        $status = $row['status'] ?? $w['status'];
        if ($status === 'sanctioned' || array_key_exists('amount_sanctioned', $input)) {
            $v = $this->amountIn($input['amount_sanctioned'] ?? $w['amount_sanctioned'], 'amount_sanctioned', $errors, false, 'Sanctioned amount');
            if ($v !== null && $w['max_amount'] !== null && $v > self::dbPaise($w['max_amount'])) {
                $errors['amount_sanctioned'] = 'The scheme gives at most ' . $w['max_amount'] . '.';
            }
            if ($v !== null && $v < self::dbPaise($w['amount_received'])) {
                $errors['amount_sanctioned'] = 'Already received ' . $w['amount_received'] . '.';
            }
            $row['amount_sanctioned'] = $v === null ? null : self::rupees($v);
            $row['sanctioned_on'] = $this->date($input['sanctioned_on'] ?? $w['sanctioned_on'] ?? ($this->today)(), 'sanctioned_on', $errors, true, 'Sanctioned on');
        }
        if ($status === 'disbursed') {
            $row['disbursed_on'] = $this->date($input['disbursed_on'] ?? ($this->today)(), 'disbursed_on', $errors, true, 'Disbursed on');
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    /** Sends an institutional / merit / need award for sanction (M4 uni_fee_scholarship) with {amount_sanctioned}. Fee office. */
    public function submit(array $actor, int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        if ($this->workflow === null) {
            throw new RuntimeException('Workflow engine not configured.');
        }
        $branch = $actor['branch_id'];
        $errors = [];
        $amount = $this->amountIn($input['amount_sanctioned'] ?? null, 'amount_sanctioned', $errors, false, 'Amount to sanction');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $amount) {
            $this->model->lockFeeSettings($branch);
            $w = $this->requireAward($actor, $id, true);
            if (!in_array($w['source'], self::INSTITUTIONAL, true) || !in_array($w['status'], ['applied', 'verified'], true)) {
                throw UniversityException::conflict('Only an applied or verified institutional, merit or need award is sent for sanction.', 'INVALID_STATUS');
            }
            if ($w['max_amount'] !== null && $amount > self::dbPaise($w['max_amount'])) {
                throw UniversityException::validation(['amount_sanctioned' => 'The scheme gives at most ' . $w['max_amount'] . '.']);
            }
            $unit = $w['org_unit_id'] !== null ? (int) $w['org_unit_id'] : $this->model->rootUnitId($branch);
            if ($unit === null) {
                throw UniversityException::conflict('Create the university org unit tree first (approvals need a unit).', 'NO_ORG_UNIT');
            }
            $i = $this->workflow->submit($actor, ['document_type' => 'uni_fee_scholarship', 'document_id' => $id, 'org_unit_id' => $unit, 'amount' => self::rupees($amount),
                'document_ref' => mb_substr($w['scheme_code'] . ' ' . self::studentName($w), 0, 60)], true);
            $this->model->updateScholarship($id, ['status' => 'in_approval', 'amount_sanctioned' => self::rupees($amount), 'workflow_instance_id' => (int) $i['id']]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'in_approval', 'amount_sanctioned' => self::rupees($amount)], 'Scholarship sent for sanction');

        return $this->award($actor, $id);
    }

    /** M4 decision on an institutional award: approved = sanctioned and settled against the student's dues of the year. */
    public function decide(int $branchId, int $id, string $status, int $instanceId): void
    {
        $this->model->lockFeeSettings($branchId);
        $w = $this->model->scholarship($branchId, $id, true);
        if ($w === null || $w['status'] !== 'in_approval') {
            return;
        }
        if ($status !== 'approved') {
            $this->model->updateScholarship($id, ['status' => $status === 'rejected' ? 'rejected' : 'verified', 'workflow_instance_id' => $instanceId]);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $date = ($this->today)();
        $ledger = $this->ledger();
        $left = self::dbPaise($w['amount_sanctioned']);
        $moves = [];
        $parts = [];
        $settled = 0;
        $demands = [];
        // First what is still unpaid (oldest first); only then lines already paid, whose paid money moves to the student advance.
        $lines = $this->coveredLines($branchId, $w);
        foreach ([false, true] as $paidPart) {
            foreach ($lines as &$line) {
                $room = self::dbPaise($line['amount']) - self::dbPaise($line['concession']) - self::dbPaise($line['scholarship']) - self::dbPaise($line['written_off']);
                $take = min($left, $paidPart ? $room : $room - self::dbPaise($line['paid']));
                if ($take <= 0) {
                    continue;
                }
                array_push($moves, ...$ledger->makeRoom($branchId, $line, $take, (int) $actor['id'], 'Scholarship ' . $w['scheme_code']));
                $ledger->adjust($branchId, $line, 'scholarship', $take, (int) $actor['id'], 'Scholarship ' . $w['scheme_code'], ['scholarship_id' => $id]);
                $parts[] = [$this->incomeRole($branchId, $line, 'uni_fee_sch', 'settled', $date), 'Cr', $take];
                $settled += $take;
                $left -= $take;
                $demands[(int) $line['demand_id']] = true;
            }
            unset($line);
        }
        $this->postAdvanceMoves($actor, $moves, $date, 'Scholarship ' . $w['scheme_code'] . ' after payment: paid excess to student advance');
        $postingId = null;
        if ($settled > 0 && $w['post_as'] === 'expense') {
            $parts[] = ['scholarship_expense', 'Dr', $settled];
            $result = $this->adapter()->post($actor, ['source_module' => 'uni_fee_sch', 'document_id' => $id, 'event' => 'settled', 'date' => $date, 'voucher_type' => 'Journal',
                'narration' => 'Scholarship ' . $w['scheme_code'] . ' - ' . self::studentName($w),
                'lines' => array_map(fn ($l) => $l + ($l['role'] === 'scholarship_expense' && $w['fund_id'] !== null ? ['tags' => ['fund_id' => (int) $w['fund_id']]] : []),
                    self::postingLines($parts, 'Scholarship ' . $w['scheme_code']))]);
            $postingId = (int) $result['posting_id'];
        }
        $this->model->updateScholarship($id, ['status' => 'disbursed', 'workflow_instance_id' => $instanceId, 'sanctioned_on' => $date, 'disbursed_on' => $date,
            'amount_received' => self::rupees($settled), 'settlement_posting_id' => $postingId]);
        foreach (array_keys($demands) as $demandId) {
            $ledger->refresh($branchId, $demandId, (int) $actor['id']);
        }
        $ledger->event($branchId, (int) $w['student_id'], (int) $w['student_academic_id'], 'adjusted', 'scholarship', $id, $settled, ['settled' => true, 'scheme' => $w['scheme_code']], (int) $actor['id']);
    }

    // --------------------------------------------------------------- deferral

    /** Active covered lines of the student's open demands of the award's year, oldest due first, locked. */
    private function coveredLines(int $branchId, array $w): array
    {
        $types = $this->model->schemeTypes('scholarship', (int) $w['scheme_id']);
        $out = [];
        foreach ($this->model->demands($branchId, ['student_academic_id' => (int) $w['student_academic_id'], 'academy_year_id' => (int) $w['academy_year_id'], 'status' => ['open', 'settled']], 100) as $d) {
            foreach ($this->model->lines((int) $d['id'], true) as $l) {
                if ($l['status'] === 'active' && $l['line_kind'] !== 'late_fee' && ($types === [] || ($l['feetype_id'] !== null && in_array((int) $l['feetype_id'], $types, true)))) {
                    $out[] = $l;
                }
            }
        }
        usort($out, static fn ($a, $b) => [$a['due_date'], (int) $a['id']] <=> [$b['due_date'], (int) $b['id']]);

        return $out;
    }

    /** The deferral an award should hold now (U7-Q5). */
    private static function deferralTarget(array $w): int
    {
        $pending = in_array($w['status'], ['applied', 'verified'], true);
        if ($w['payee'] === 'university' && $w['status'] === 'sanctioned' && !in_array($w['source'], self::INSTITUTIONAL, true)) {
            return max(0, self::dbPaise($w['amount_sanctioned']) - self::dbPaise($w['amount_received']));
        }
        if ((int) $w['defer_while_pending'] === 1 && ($pending || ($w['payee'] === 'student' && $w['status'] === 'sanctioned'))) {
            return self::dbPaise($w['status'] === 'sanctioned' ? $w['amount_sanctioned'] : ($w['amount_applied'] ?? '0'));
        }

        return 0;
    }

    /** Brings the award's deferral on its covered lines to the target (more: oldest lines first; less: newest first). */
    private function syncDeferral(array $actor, int $id): void
    {
        $branch = $actor['branch_id'];
        $w = $this->model->scholarship($branch, $id);
        $target = self::deferralTarget($w);
        $lines = $this->coveredLines($branch, $w);
        $ledger = $this->ledger();
        $standing = [];
        foreach ($lines as $l) {
            $standing[(int) $l['id']] = self::dbPaise($this->model->deferralsOfLine((int) $l['id'])[$id] ?? '0');
        }
        $diff = $target - array_sum($standing);
        $demands = [];
        if ($diff > 0) {
            foreach ($lines as $line) {
                $take = min($diff, UniversityFeeLedger::payable($line));
                if ($take > 0) {
                    $ledger->adjust($branch, $line, 'deferral', $take, (int) $actor['id'], 'Scholarship ' . $w['scheme_code'] . ' pending', ['scholarship_id' => $id]);
                    $diff -= $take;
                    $demands[(int) $line['demand_id']] = true;
                }
            }
        } elseif ($diff < 0) {
            foreach (array_reverse($lines) as $line) {
                $take = min(-$diff, $standing[(int) $line['id']]);
                if ($take > 0) {
                    $ledger->adjust($branch, $line, 'deferral_end', -$take, (int) $actor['id'], 'Scholarship ' . $w['scheme_code'] . ' ' . $w['status'], ['scholarship_id' => $id]);
                    $diff += $take;
                    $demands[(int) $line['demand_id']] = true;
                }
            }
        }
        foreach (array_keys($demands) as $demandId) {
            $ledger->refresh($branch, $demandId, (int) $actor['id']);
        }
    }

    /** Deferrals of the student's live awards for a new demand (called when a demand is raised). */
    public function applyToDemand(array $actor, int $demandId): void
    {
        $d = $this->model->demand($actor['branch_id'], $demandId);
        foreach ($this->model->scholarships($actor['branch_id'], ['student_academic_id' => (int) $d['student_academic_id'], 'academy_year_id' => (int) $d['academy_year_id'],
            'status' => ['applied', 'verified', 'sanctioned']]) as $w) {
            $this->syncDeferral($actor, (int) $w['id']);
        }
    }

    // ------------------------------------------------------------------ batches

    /**
     * {scheme_id, received_on, bank_reference, account_role (bank_*), items: [{scholarship_id, amount}]} One bank credit for many students
     * (U7-Q5): per award its deferral ends, the money settles the covered dues (oldest first) and any excess is the student's advance; one
     * receipt per student (legacy series), one voucher for the batch (uni_fee_batch / received). Finance office.
     */
    public function receiveBatch(array $actor, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $this->assertFeeLive($branch);
        $errors = [];
        $scheme = ($sid = self::id($input['scheme_id'] ?? null)) === null ? null : $this->model->scheme('scholarship', $branch, $sid);
        if ($scheme === null || $scheme['payee'] !== 'university') {
            $errors['scheme_id'] = 'Choose a scholarship scheme paid to the university.';
        }
        $date = $this->date($input['received_on'] ?? null, 'received_on', $errors, true, 'Received on');
        if ($date !== null && $date > ($this->today)()) {
            $errors['received_on'] = 'The date cannot be in the future.';
        }
        $reference = $this->text($input['bank_reference'] ?? null, 100, 'bank_reference', $errors, true, 'Bank reference');
        $role = $this->accountRole($input['account_role'] ?? null, 'account_role', $errors, 'bank_transfer');
        $items = [];
        $list = is_array($input['items'] ?? null) ? array_values($input['items']) : [];
        if ($list === [] || count($list) > 1000) {
            $errors['items'] = 'Send 1 to 1000 awards.';
        }
        foreach ($list as $i => $it) {
            $wid = is_array($it) ? self::id($it['scholarship_id'] ?? null) : null;
            $amount = is_array($it) ? $this->amountIn($it['amount'] ?? null, "items.$i.amount", $errors) : null;
            if ($wid === null) {
                $errors["items.$i.scholarship_id"] = 'Choose the award.';
            } elseif (isset($items[$wid])) {
                $errors["items.$i.scholarship_id"] = 'Each award once per batch.';
            } elseif ($amount !== null) {
                $items[$wid] = $amount;
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $scheme, $date, $reference, $role, $items) {
            $this->model->lockFeeSettings($branch);
            $total = array_sum($items);
            $batchNo = $this->feeNumber($branch, (int) $actor['id'], 'fee_sch_batch', $date);
            $batchId = $this->model->insertBatch(['fk_branchID' => $branch, 'batch_no' => $batchNo, 'scheme_id' => (int) $scheme['id'], 'received_on' => $date, 'bank_reference' => $reference,
                'account_role' => $role, 'amount' => self::rupees($total), 'created_by' => $actor['id'], 'created_at' => ($this->now)()]);
            $parts = [[$role, 'Dr', $total]];
            $receiptIds = [];
            foreach ($items as $wid => $amount) {
                $w = $this->model->scholarship($branch, $wid, true);
                if ($w === null || (int) $w['scheme_id'] !== (int) $scheme['id'] || !in_array($w['status'], ['sanctioned', 'disbursed'], true)) {
                    throw UniversityException::validation(['items' => 'Award ' . $wid . ' is not a sanctioned award of scheme ' . $scheme['code'] . '.']);
                }
                $ledger = $this->ledger();
                $lines = $this->coveredLines($branch, $w);
                foreach ($lines as &$line) {
                    $ledger->endDeferral($branch, $line, $wid, (int) $actor['id'], 'Scholarship money received (' . $batchNo . ')');
                }
                unset($line);
                [$plan] = self::plan(array_map(fn ($l) => $l + ['academy_year_id' => (int) $w['academy_year_id']], $lines), $amount);
                $a = $this->model->academic($branch, (int) $w['student_academic_id']);
                $receiptId = $this->recordReceipt($actor, $a, $plan, $amount, ['receipt_date' => $date, 'source' => 'scholarship_batch', 'batch_id' => $batchId, 'mode' => 'scholarship',
                    'account_role' => $role, 'instrument_no' => mb_substr($reference, 0, 60), 'role_type' => self::legacyRole($actor),
                    'remarks' => 'Scholarship ' . $scheme['code'] . ' (' . $batchNo . ')' . ($w['portal_app_id'] ? ' app ' . $w['portal_app_id'] : '')], false);
                $receiptIds[] = $receiptId;
                foreach ($plan as $p) {
                    $parts[] = [$this->incomeRole($branch, $p['line'], 'uni_fee_batch', 'received', $date), 'Cr', $p['amount']];
                }
                $parts[] = ['fee_advance', 'Cr', $amount - array_sum(array_column($plan, 'amount'))];
                $this->model->insertBatchItem(['batch_id' => $batchId, 'scholarship_id' => $wid, 'receipt_id' => $receiptId, 'amount' => self::rupees($amount)]);
                $received = self::dbPaise($w['amount_received']) + $amount;
                $this->model->updateScholarship($wid, ['amount_received' => self::rupees($received)]
                    + ($received >= self::dbPaise($w['amount_sanctioned']) ? ['status' => 'disbursed', 'disbursed_on' => $date] : []));
                $this->syncDeferral($actor, $wid);
            }
            $postingId = $this->post($actor, 'uni_fee_batch', $batchId, 'received', $date, 'Receipt', 'Scholarship ' . $scheme['code'] . ' received ' . $batchNo . ' (' . $reference . ')', $parts);
            $this->model->updateBatch($batchId, ['posting_id' => $postingId]);
            foreach ($receiptIds as $rid) {
                $this->model->updateReceipt($rid, ['posting_id' => $postingId]);
            }

            return $batchId;
        });
        $this->log($actor, 'CREATE', $id, [], ['scheme' => $scheme['code'], 'awards' => count($items), 'amount' => self::rupees(array_sum($items))], 'Scholarship batch received');

        return $this->batch($actor, $id);
    }

    /** {reason} Cancels a batch: every receipt is taken back, the voucher reversed, and the awards defer their dues again. Finance office. */
    public function cancelBatch(array $actor, int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $reason) {
            $this->model->lockFeeSettings($branch);
            $b = $this->model->batch($branch, $id, true);
            if ($b === null) {
                throw UniversityException::notFound('Batch not found.');
            }
            if ($b['status'] !== 'posted') {
                throw UniversityException::conflict('The batch is already cancelled.', 'INVALID_STATUS');
            }
            $demands = [];
            foreach ($this->model->batchItems($id) as $item) {
                $r = $this->model->receipt($branch, (int) $item['receipt_id'], true);
                foreach ($this->unwindReceipt($actor, $r, 'Batch ' . $b['batch_no'] . ' cancelled: ' . $reason) as $demandId) {
                    $demands[$demandId] = true;
                }
                $w = $this->model->scholarship($branch, (int) $item['scholarship_id'], true);
                $this->model->updateScholarship((int) $w['id'], ['amount_received' => self::rupees(max(0, self::dbPaise($w['amount_received']) - self::dbPaise($item['amount']))), 'status' => 'sanctioned', 'disbursed_on' => null]);
                $this->syncDeferral($actor, (int) $w['id']);
            }
            $rev = $this->adapter()->reverse($actor, 'uni_fee_batch', $id, 'received', 'cancelled', ($this->today)(), 'Cancelled scholarship batch ' . $b['batch_no'] . ': ' . $reason);
            $this->model->updateBatch($id, ['status' => 'cancelled', 'reversal_posting_id' => (int) $rev['posting_id'], 'cancel_reason' => $reason, 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)()]);
            foreach (array_keys($demands) as $demandId) {
                $this->ledger()->refresh($branch, $demandId, (int) $actor['id']);
            }
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'posted'], ['status' => 'cancelled', 'reason' => $reason], 'Scholarship batch cancelled');

        return $this->batch($actor, $id);
    }

    public function batches(array $actor, array $filters): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeReader($actor);
        $where = ($v = self::id($filters['scheme_id'] ?? null)) === null ? [] : ['scheme_id' => $v];

        return array_map(fn ($b) => $this->presentBatch($b, false), $this->model->batches($actor['branch_id'], $where));
    }

    public function batch(array $actor, int $id): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeReader($actor);
        $b = $this->model->batch($actor['branch_id'], $id);
        if ($b === null) {
            throw UniversityException::notFound('Batch not found.');
        }

        return $this->presentBatch($b, true);
    }

    // ------------------------------------------------------------------ import

    /**
     * CSV import of portal statuses (U7-Q5): columns portal_app_id, status, amount_sanctioned?, sanctioned_on?, disbursed_on?, remarks?, for one
     * scheme {scheme_id, csv (text)}. Rows are matched on the portal application id only; rows that do not match or fail are reported, never guessed.
     * Fee office.
     */
    public function import(array $actor, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $scheme = ($sid = self::id($input['scheme_id'] ?? null)) === null ? null : $this->model->scheme('scholarship', $branch, $sid);
        if ($scheme === null) {
            throw UniversityException::validation(['scheme_id' => 'Choose the scheme the file is for.']);
        }
        $text = is_string($input['csv'] ?? null) ? $input['csv'] : '';
        $rows = array_values(array_filter(array_map('str_getcsv', preg_split('/\r\n|\n|\r/', trim($text))), static fn ($r) => $r !== [null] && implode('', $r) !== ''));
        if (count($rows) < 2 || count($rows) > self::MAX_IMPORT + 1) {
            throw UniversityException::validation(['csv' => 'Send a header row and 1 to ' . self::MAX_IMPORT . ' rows.']);
        }
        $head = array_map(static fn ($h) => strtolower(trim((string) $h)), array_shift($rows));
        if (!in_array('portal_app_id', $head, true) || !in_array('status', $head, true)) {
            throw UniversityException::validation(['csv' => 'The header needs portal_app_id and status.']);
        }
        $done = [];
        $unmatched = [];
        $failed = [];
        foreach ($rows as $n => $cells) {
            $r = [];
            foreach ($head as $k => $col) {
                $r[$col] = isset($cells[$k]) ? trim((string) $cells[$k]) : null;
            }
            $appId = (string) ($r['portal_app_id'] ?? '');
            $match = $appId === '' ? [] : $this->model->scholarships($branch, ['scheme_id' => (int) $scheme['id'], 'portal_app_id' => $appId]);
            if (count($match) !== 1) {
                $unmatched[] = ['row' => $n + 2, 'portal_app_id' => $appId, 'message' => $match === [] ? 'No award with this application id.' : 'More than one award matches.'];
                continue;
            }
            $change = array_filter(['status' => strtolower((string) ($r['status'] ?? '')), 'amount_sanctioned' => $r['amount_sanctioned'] ?? null, 'sanctioned_on' => $r['sanctioned_on'] ?? null,
                'disbursed_on' => $r['disbursed_on'] ?? null, 'remarks' => $r['remarks'] ?? null], static fn ($v) => $v !== null && $v !== '');
            try {
                $this->model->transaction(function () use ($actor, $branch, $match, $change) {
                    $this->model->lockFeeSettings($branch);
                    $w = $this->model->scholarship($branch, (int) $match[0]['id'], true);
                    if (($change['status'] ?? null) === $w['status']) {
                        unset($change['status']);
                    }
                    $row = $this->statusChange($w, $change);
                    if ($row !== []) {
                        $this->model->updateScholarship((int) $w['id'], $row);
                        $this->syncDeferral($actor, (int) $w['id']);
                    }
                });
                $done[] = ['row' => $n + 2, 'portal_app_id' => $appId, 'scholarship_id' => (int) $match[0]['id']];
            } catch (UniversityException $e) {
                $failed[] = ['row' => $n + 2, 'portal_app_id' => $appId, 'message' => $e->getMessage(), 'errors' => $e->getErrors()];
            }
        }
        $this->log($actor, 'UPDATE', (int) $scheme['id'], [], ['updated' => count($done), 'unmatched' => count($unmatched), 'failed' => count($failed)], 'Scholarship portal import');

        return ['updated' => $done, 'unmatched' => $unmatched, 'failed' => $failed];
    }

    // ------------------------------------------------------------------ helpers

    private function requireAward(array $actor, int $id, bool $lock = false): array
    {
        $w = $this->model->scholarship($actor['branch_id'], $id, $lock);
        if ($w === null) {
            throw UniversityException::notFound('Scholarship not found.');
        }
        $this->requireStudentRecord($actor, (int) $w['student_academic_id']);

        return $w;
    }

    private function present(array $w, bool $detail): array
    {
        $out = ['id' => (int) $w['id'], 'scheme_id' => (int) $w['scheme_id'], 'scheme_code' => $w['scheme_code'], 'scheme_name' => $w['scheme_name'], 'source' => $w['source'], 'payee' => $w['payee'],
            'student_academic_id' => (int) $w['student_academic_id'], 'student_name' => self::studentName($w), 'enrolment_no' => $w['enrolment_no'], 'academy_year_id' => (int) $w['academy_year_id'],
            'portal_app_id' => $w['portal_app_id'], 'status' => $w['status'], 'amount_applied' => $w['amount_applied'], 'amount_sanctioned' => $w['amount_sanctioned'],
            'amount_received' => $w['amount_received'], 'applied_on' => $w['applied_on'], 'sanctioned_on' => $w['sanctioned_on'], 'disbursed_on' => $w['disbursed_on'], 'remarks' => $w['remarks'],
            'workflow_instance_id' => $w['workflow_instance_id'] === null ? null : (int) $w['workflow_instance_id'],
            'settlement_posting_id' => $w['settlement_posting_id'] === null ? null : (int) $w['settlement_posting_id']];
        if ($detail) {
            $deferred = 0;
            foreach ($this->coveredLinesRead((int) $w['fk_branchID'], $w) as $l) {
                $deferred += self::dbPaise($this->model->deferralsOfLine((int) $l['id'])[(int) $w['id']] ?? '0');
            }
            $out['deferred_now'] = self::rupees($deferred);
            $out['settled'] = self::rupees(array_sum(array_map([self::class, 'dbPaise'], $this->model->adjustmentTotals('scholarship_id', (int) $w['id'], ['scholarship']))));
        }

        return $out;
    }

    private function coveredLinesRead(int $branchId, array $w): array
    {
        $out = [];
        foreach ($this->model->demands($branchId, ['student_academic_id' => (int) $w['student_academic_id'], 'academy_year_id' => (int) $w['academy_year_id']], 100) as $d) {
            array_push($out, ...$this->model->lines((int) $d['id']));
        }

        return $out;
    }

    private function presentBatch(array $b, bool $detail): array
    {
        $out = ['id' => (int) $b['id'], 'batch_no' => $b['batch_no'], 'scheme_id' => (int) $b['scheme_id'], 'scheme_code' => $b['scheme_code'], 'received_on' => $b['received_on'],
            'bank_reference' => $b['bank_reference'], 'account_role' => $b['account_role'], 'amount' => $b['amount'], 'status' => $b['status'],
            'posting_id' => $b['posting_id'] === null ? null : (int) $b['posting_id'], 'reversal_posting_id' => $b['reversal_posting_id'] === null ? null : (int) $b['reversal_posting_id'],
            'cancel_reason' => $b['cancel_reason'], 'created_at' => $b['created_at']];
        if ($detail) {
            $out['items'] = array_map(static fn ($i) => ['scholarship_id' => (int) $i['scholarship_id'], 'student_name' => trim($i['firstname'] . ' ' . $i['lastname']), 'enrolment_no' => $i['enrolment_no'],
                'portal_app_id' => $i['portal_app_id'], 'amount' => $i['amount'], 'receipt_id' => $i['receipt_id'] === null ? null : (int) $i['receipt_id']], $this->model->batchItems((int) $b['id']));
        }

        return $out;
    }
}
