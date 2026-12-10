<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityFeeSupport.php';
require_once __DIR__ . '/UniversityFeeConcessionService.php';
require_once __DIR__ . '/UniversityScholarshipService.php';

/**
 * U7 demands (design docs/university/E6_U7_Student_Finance_Design.html,
 * U7-Q1, Q6, Q8, Q10): the semester demand raised from the fee masters when
 * a semester registration is made, opening and manual demands, revisions,
 * instalments (template plans and plans for one student through M4
 * uni_fee_instalment), the student fee account, and the fee status recheck.
 */
class UniversityFeeDemandService
{
    use UniversityFeeSupport;

    private const MAX_BULK = 500;
    private const SINGLE = ['one_time', 'one_time_without_admission', 'yearly', 'half_yearly'];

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

    /** M4 listener for one-student instalment plans. */
    public static function workflowListeners($model, ?callable $today = null, ?callable $now = null): array
    {
        return [
            'uni_fee_instalment' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $today, $now): void {
                (new self($model, null, null, null, null, $today, $now))->decidePlan($branchId, $id, $status, $instanceId);
            },
        ];
    }

    private function concessions(): UniversityFeeConcessionService
    {
        return new UniversityFeeConcessionService($this->model, $this->scopes, $this->audit, $this->poster, $this->workflow, $this->today, $this->now);
    }

    private function scholarships(): UniversityScholarshipService
    {
        return new UniversityScholarshipService($this->model, $this->scopes, $this->audit, $this->poster, $this->workflow, $this->today, $this->now);
    }

    // ---------------------------------------------------------------- reading

    /** Filters: student_academic_id, status, kind, academy_year_id, programme_id, semester_no, class_id, limit, offset. */
    public function demands(array $actor, array $filters): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeReader($actor);
        $where = [];
        foreach (['student_academic_id', 'academy_year_id', 'programme_id', 'semester_no', 'class_id'] as $key) {
            if (($v = self::id($filters[$key] ?? null)) !== null) {
                $where[$key] = $v;
            }
        }
        foreach (['status' => ['open', 'settled', 'written_off', 'cancelled'], 'kind' => ['semester', 'opening', 'manual']] as $key => $allowed) {
            if (in_array($filters[$key] ?? null, $allowed, true)) {
                $where[$key] = $filters[$key];
            }
        }
        $limit = min(500, max(1, (int) ($filters['limit'] ?? 100)));
        $rows = $this->model->demands($actor['branch_id'], $where, $limit, max(0, (int) ($filters['offset'] ?? 0)));
        if (!$this->isFeeOfficer($actor) && !$this->isFinance($actor)) {
            $units = $this->scopeUnits($actor);
            $rows = array_filter($rows, fn ($d) => in_array((int) ($this->model->academic($actor['branch_id'], (int) $d['student_academic_id'])['org_unit_id'] ?? 0), $units, true));
        }

        return array_values(array_map(fn ($d) => $this->presentDemand($d, false), $rows));
    }

    public function demand(array $actor, int $id): array
    {
        $this->assertFeeReady($actor);

        return $this->presentDemand($this->requireDemand($actor, $id), true);
    }

    /** The fee account of one student record: demands with lines, receipts, advance, concessions, scholarships, refunds and the money trail. */
    public function account(array $actor, int $academicId): array
    {
        $this->assertFeeReady($actor);
        $a = $this->requireStudentRecord($actor, $academicId);

        return $this->accountOf($actor['branch_id'], $a);
    }

    /** Also used by the student self-service (no actor scope; the caller checked the student owns the record). */
    public function accountOf(int $branchId, array $a): array
    {
        $demands = array_map(fn ($d) => $this->presentDemand($d, true), $this->model->demands($branchId, ['student_academic_id' => (int) $a['id']], 200));
        $due = array_sum(array_map(static fn ($d) => self::dbPaise($d['totals']['due']), array_filter($demands, static fn ($d) => $d['status'] === 'open')));
        $overdue = array_sum(array_map(static fn ($d) => self::dbPaise($d['totals']['overdue_today']), array_filter($demands, static fn ($d) => $d['status'] === 'open')));

        return [
            'student' => ['student_academic_id' => (int) $a['id'], 'student_id' => (int) $a['student_id'], 'name' => self::studentName($a), 'enrolment_no' => $a['enrolment_no'],
                'admission_no' => $a['admission_no'], 'programme_code' => $a['programme_code'], 'current_semester_no' => $a['current_semester_no'] === null ? null : (int) $a['current_semester_no'],
                'status' => $a['status'], 'category_id' => $a['category_id'] === null ? null : (int) $a['category_id']],
            'summary' => ['due' => self::rupees($due), 'overdue_today' => self::rupees($overdue), 'advance' => $this->model->advanceTotal((int) $a['id'])],
            'demands' => $demands,
            'receipts' => array_map(fn ($r) => $this->presentReceipt($r, true), $this->model->receipts($branchId, ['student_academic_id' => (int) $a['id']], 200)),
            'concessions' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'scheme_code' => $c['scheme_code'], 'scheme_name' => $c['scheme_name'], 'status' => $c['status'],
                'from_semester' => $c['from_semester'] === null ? null : (int) $c['from_semester'], 'to_semester' => $c['to_semester'] === null ? null : (int) $c['to_semester']],
                $this->model->concessions($branchId, ['student_academic_id' => (int) $a['id']])),
            'scholarships' => array_map(static fn ($w) => ['id' => (int) $w['id'], 'scheme_code' => $w['scheme_code'], 'scheme_name' => $w['scheme_name'], 'source' => $w['source'], 'payee' => $w['payee'],
                'academy_year_id' => (int) $w['academy_year_id'], 'portal_app_id' => $w['portal_app_id'], 'status' => $w['status'], 'amount_sanctioned' => $w['amount_sanctioned'],
                'amount_received' => $w['amount_received']], $this->model->scholarships($branchId, ['student_academic_id' => (int) $a['id']])),
            'refunds' => array_map(static fn ($f) => ['id' => (int) $f['id'], 'refund_no' => $f['refund_no'], 'kind' => $f['kind'], 'status' => $f['status'], 'approved_amount' => $f['approved_amount'],
                'paid_on' => $f['paid_on']], $this->model->refunds($branchId, ['student_academic_id' => (int) $a['id']])),
            'events' => array_map(static fn ($e) => ['id' => (int) $e['id'], 'event' => $e['event'], 'ref_type' => $e['ref_type'], 'ref_id' => (int) $e['ref_id'], 'amount' => $e['amount'],
                'details' => $e['details'] === null ? null : json_decode((string) $e['details'], true), 'created_at' => $e['created_at']], $this->model->events((int) $a['id'], 100)),
        ];
    }

    // ---------------------------------------------------------------- raising

    /**
     * {registration_ids?: [...]} or {academy_year_id?, term?, programme_id?, class_id?}: raises the semester demand of registrations that
     * have none (U7-Q1). Fee office. Failures are reported per registration.
     */
    public function raise(array $actor, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        if (array_key_exists('registration_ids', $input)) {
            $ids = self::ids($input['registration_ids'], self::MAX_BULK);
            if ($ids === null || $ids === []) {
                throw UniversityException::validation(['registration_ids' => 'Send a list of up to ' . self::MAX_BULK . ' registration ids.']);
            }
        } else {
            $filters = [];
            foreach (['academy_year_id', 'programme_id', 'class_id'] as $key) {
                if (($v = self::id($input[$key] ?? null)) !== null) {
                    $filters[$key] = $v;
                }
            }
            if (in_array($input['term'] ?? null, ['odd', 'even'], true)) {
                $filters['term'] = $input['term'];
            }
            $ids = $this->model->registrationsWithoutDemand($branch, $filters, self::MAX_BULK);
        }
        $done = [];
        $failed = [];
        foreach ($ids as $regId) {
            try {
                $id = $this->model->transaction(fn () => $this->raiseForRegistration($actor, $regId));
                $done[] = ['registration_id' => $regId, 'demand_id' => $id];
            } catch (UniversityException $e) {
                $failed[] = ['registration_id' => $regId, 'code' => $e->getErrorCode(), 'message' => $e->getMessage()];
            }
        }
        $this->log($actor, 'CREATE', 0, [], ['raised' => count($done), 'failed' => count($failed)], 'Semester fee demands raised');

        return ['raised' => $done, 'failed' => $failed];
    }

    /**
     * Raises the semester demand of one registration; returns the demand id (the existing one when already raised). Runs inside the caller's
     * transaction (U3 registration or the bulk raise). Everything is worked out before the first write.
     */
    public function raiseForRegistration(array $actor, int $registrationId): int
    {
        $branch = $actor['branch_id'];
        $settings = $this->model->lockFeeSettings($branch);
        $reg = $this->model->registration($branch, $registrationId, true);
        if ($reg === null) {
            throw UniversityException::notFound('Semester registration not found.');
        }
        if ($reg['status'] === 'cancelled') {
            throw UniversityException::conflict('The registration is cancelled.', 'INVALID_STATUS');
        }
        if (($existing = $this->model->demandOfRegistration($registrationId)) !== null) {
            return (int) $existing['id'];
        }
        $academic = $this->model->academic($branch, (int) $reg['student_academic_id']);
        $categoryId = $academic['category_id'] === null ? 0 : (int) $academic['category_id'];
        [$start, $end] = $this->teachingPeriod($branch, $academic['programme_id'] === null ? null : (int) $academic['programme_id'], (int) $reg['academy_year_id'], (string) $reg['term']);
        $rows = array_merge($this->model->feeRows($branch, (int) $reg['class_id'], (int) $reg['academy_year_id'], $categoryId),
            $this->model->extraFeeRows($branch, (int) $reg['academy_year_id'], (int) $academic['student_id']));
        $lines = [];
        foreach ($rows as $row) {
            foreach ($this->expand($row, $start, $end) as $line) {
                $lines[] = $line;
            }
        }
        $plan = $this->model->matchingPlan($branch, $academic['programme_id'] === null ? null : (int) $academic['programme_id'], (int) $reg['semester_no']);
        if ($plan === null && $settings['default_plan_id'] !== null) {
            $plan = $this->model->plan($branch, (int) $settings['default_plan_id']);
        }
        $parts = $plan === null ? [] : $this->model->planParts((int) $plan['id']);
        $total = array_sum(array_column($lines, 'paise'));

        $demandId = $this->model->insertDemand(['fk_branchID' => $branch, 'student_id' => (int) $academic['student_id'], 'student_academic_id' => (int) $academic['id'],
            'registration_id' => $registrationId, 'active_registration_id' => $registrationId, 'kind' => 'semester', 'academy_year_id' => (int) $reg['academy_year_id'], 'term' => $reg['term'],
            'semester_no' => (int) $reg['semester_no'], 'class_id' => (int) $reg['class_id'], 'category_id' => $academic['category_id'] === null ? null : (int) $academic['category_id'],
            'plan_id' => $parts === [] ? null : (int) $plan['id'], 'status' => $total > 0 ? 'open' : 'settled', 'total_amount' => self::rupees($total), 'created_by' => $actor['id'], 'created_at' => ($this->now)()]);
        foreach ($lines as $line) {
            $this->model->insertLine(['demand_id' => $demandId, 'fk_branchID' => $branch, 'line_kind' => 'fee', 'fee_group_feetype_id' => $line['fee_group_feetype_id'], 'feetype_id' => $line['feetype_id'],
                'description' => $line['description'], 'period_start' => $line['period_start'], 'due_date' => $line['due_date'], 'amount' => self::rupees($line['paise']), 'created_by' => $actor['id']]);
        }
        if ($parts !== [] && $total > 0) {
            $shares = UniversityFeeLedger::split($total, array_map(static fn ($p) => self::dbPaise($p['percent']), $parts));
            foreach ($parts as $k => $p) {
                $this->model->insertInstalment(['demand_id' => $demandId, 'instalment_no' => (int) $p['part_no'], 'due_date' => self::shift($start, (int) $p['due_offset_days']),
                    'amount' => self::rupees($shares[$k]), 'created_by' => $actor['id']]);
            }
        }
        $this->ledger()->event($branch, (int) $academic['student_id'], (int) $academic['id'], 'raised', 'demand', $demandId, $total,
            ['registration_id' => $registrationId, 'semester_no' => (int) $reg['semester_no'], 'lines' => count($lines), 'plan_id' => $parts === [] ? null : (int) $plan['id']], (int) $actor['id']);
        $this->concessions()->applyToDemand($actor, $demandId);
        $this->scholarships()->applyToDemand($actor, $demandId);
        $this->ledger()->refresh($branch, $demandId, (int) $actor['id']);

        return $demandId;
    }

    /** [start, end] of the semester: the U4 term calendar's teaching dates, else the academic year. */
    private function teachingPeriod(int $branchId, ?int $programmeId, int $yearId, string $term): array
    {
        $cal = $this->model->publishedCalendar($branchId, $programmeId, $yearId, $term);
        if ($cal !== null && $cal['teaching_start'] !== null && $cal['teaching_end'] !== null) {
            return [(string) $cal['teaching_start'], (string) $cal['teaching_end']];
        }
        $year = $this->model->academyYear($yearId);
        if ($year === null || $year['start_date'] === null) {
            throw UniversityException::conflict('Academic year ' . $yearId . ' has no dates and there is no published term calendar.', 'NO_TERM_DATES');
        }

        return [(string) $year['start_date'], (string) ($year['end_date'] ?? $year['start_date'])];
    }

    /** Lines of one fee master row: one line, or one per month / quarter of the semester (U7-Q1). */
    private function expand(array $row, string $start, string $end): array
    {
        $paise = self::dbPaise($row['amount']);
        $base = ['fee_group_feetype_id' => (int) $row['id'], 'feetype_id' => (int) $row['feetype_id'], 'paise' => $paise];
        if (in_array($row['duration'], self::SINGLE, true) || !in_array($row['duration'], ['monthly', 'quarterly'], true)) {
            return [$base + ['description' => (string) $row['feetype_name'], 'period_start' => null, 'due_date' => $row['due_date'] ?: $start]];
        }
        $step = $row['duration'] === 'monthly' ? 1 : 3;
        $day = $row['due_date'] ? (int) substr((string) $row['due_date'], 8, 2) : 1;
        $out = [];
        $month = new DateTimeImmutable(substr($start, 0, 7) . '-01');
        $last = new DateTimeImmutable(substr($end, 0, 7) . '-01');
        for ($n = 0; $month <= $last && $n < 60; $n++, $month = $month->modify('+' . $step . ' month')) {
            $due = $month->format('Y-m-') . str_pad((string) min($day, (int) $month->format('t')), 2, '0', STR_PAD_LEFT);
            $out[] = $base + ['description' => $row['feetype_name'] . ' ' . $month->format('M Y'), 'period_start' => $month->format('Y-m-d'), 'due_date' => $due];
        }

        return $out;
    }

    private static function shift(string $date, int $days): string
    {
        return (new DateTimeImmutable($date))->modify(($days >= 0 ? '+' : '') . $days . ' day')->format('Y-m-d');
    }

    // ------------------------------------------------------ opening / manual

    /**
     * {student_academic_id, kind: opening|manual, academy_year_id?, remarks, lines: [{feetype_id?, fee_group_feetype_id?, description, due_date, amount}]}
     * Opening dues from the old system (U7-Q10) or one-off charges (fine, ID card, duplicate certificate). Fee office.
     */
    public function createDemand(array $actor, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $a = $this->requireStudentRecord($actor, $input['student_academic_id'] ?? null);
        $errors = [];
        $kind = self::choice($input['kind'] ?? null, ['opening', 'manual'], 'kind', $errors);
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, true, 'Remarks');
        $yearId = ($input['academy_year_id'] ?? null) === null ? null : self::id($input['academy_year_id']);
        if ($yearId !== null && $this->model->academyYear($yearId) === null) {
            $errors['academy_year_id'] = 'Choose an academic year.';
        }
        $lines = $this->lineInputs($branch, $input['lines'] ?? null, 'lines', $errors, $kind === 'opening' ? 'opening' : 'manual');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $a, $kind, $remarks, $yearId, $lines) {
            $this->model->lockFeeSettings($branch);
            $total = array_sum(array_column($lines, 'paise'));
            $id = $this->model->insertDemand(['fk_branchID' => $branch, 'student_id' => (int) $a['student_id'], 'student_academic_id' => (int) $a['id'], 'kind' => $kind,
                'academy_year_id' => $yearId, 'category_id' => $a['category_id'] === null ? null : (int) $a['category_id'], 'status' => 'open', 'total_amount' => self::rupees($total),
                'remarks' => $remarks, 'created_by' => $actor['id'], 'created_at' => ($this->now)()]);
            foreach ($lines as $l) {
                $this->model->insertLine($l['row'] + ['demand_id' => $id, 'fk_branchID' => $branch, 'created_by' => $actor['id']]);
            }
            $this->ledger()->event($branch, (int) $a['student_id'], (int) $a['id'], 'raised', 'demand', $id, $total, ['kind' => $kind, 'lines' => count($lines)], (int) $actor['id']);
            $this->ledger()->refresh($branch, $id, (int) $actor['id']);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['kind' => $kind, 'student_academic_id' => (int) $a['id'], 'lines' => count($lines)], ucfirst($kind) . ' fee demand');

        return $this->demand($actor, $id);
    }

    /** Validated new lines: [{row, paise}]. */
    private function lineInputs(int $branchId, $value, string $field, array &$errors, string $kind): array
    {
        $list = is_array($value) ? array_values($value) : [];
        if ($list === [] || count($list) > 100) {
            $errors[$field] = 'Send 1 to 100 lines.';

            return [];
        }
        $out = [];
        foreach ($list as $i => $l) {
            $f = "$field.$i";
            $l = is_array($l) ? $l : [];
            $feetypeId = ($l['feetype_id'] ?? null) === null ? null : self::id($l['feetype_id']);
            $type = $feetypeId === null ? null : $this->model->feeType($branchId, $feetypeId);
            if ($feetypeId !== null && $type === null) {
                $errors["$f.feetype_id"] = 'Choose a fee type of this institution.';
            }
            $rowId = ($l['fee_group_feetype_id'] ?? null) === null ? null : self::id($l['fee_group_feetype_id']);
            $feeRow = $rowId === null ? null : $this->model->feeRow($branchId, $rowId);
            if ($rowId !== null && ($feeRow === null || ($feetypeId !== null && (int) $feeRow['feetype_id'] !== $feetypeId))) {
                $errors["$f.fee_group_feetype_id"] = 'Choose a fee master row of this institution (and of the fee type).';
            }
            $desc = $this->text($l['description'] ?? ($type['type'] ?? null), 200, "$f.description", $errors, true, 'Description');
            $due = $this->date($l['due_date'] ?? null, "$f.due_date", $errors, true, 'Due date');
            $amount = $this->amountIn($l['amount'] ?? null, "$f.amount", $errors);
            if ($amount === null || $desc === null || $due === null) {
                continue;
            }
            $out[] = ['paise' => $amount, 'row' => ['line_kind' => $kind, 'feetype_id' => $feetypeId ?? ($feeRow === null ? null : (int) $feeRow['feetype_id']),
                'fee_group_feetype_id' => $rowId, 'description' => $desc, 'due_date' => $due, 'amount' => self::rupees($amount)]];
        }

        return $out;
    }

    // -------------------------------------------------------------- revisions

    /**
     * Revision of a demand (U7-Q1), audited, with a reason:
     *   {action: add, lines: [...]}                         new manual lines
     *   {action: reduce, line_id, amount}                   lowers the line amount (paid excess goes to the advance)
     *   {action: increase, line_id, amount}                 raises the line amount
     *   {action: cancel_line, line_id}                      the whole line goes (nothing may be paid on it)
     *   {action: write_off, line_id, amount}                writes off part of what is owed
     * Fee office; write-offs of more than 0 need the finance office too.
     */
    public function revise(array $actor, int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $action = self::choice($input['action'] ?? null, ['add', 'reduce', 'increase', 'cancel_line', 'write_off'], 'action', $errors);
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        $newLines = $action === 'add' ? $this->lineInputs($branch, $input['lines'] ?? null, 'lines', $errors, 'manual') : [];
        $amount = in_array($action, ['reduce', 'increase', 'write_off'], true) ? $this->amountIn($input['amount'] ?? null, 'amount', $errors) : null;
        $lineId = in_array($action, ['reduce', 'increase', 'cancel_line', 'write_off'], true) ? self::id($input['line_id'] ?? null) : null;
        if (in_array($action, ['reduce', 'increase', 'cancel_line', 'write_off'], true) && $lineId === null) {
            $errors['line_id'] = 'Choose the line.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($action === 'write_off') {
            $this->assertFinance($actor);
        }
        $this->model->transaction(function () use ($actor, $branch, $id, $action, $reason, $newLines, $amount, $lineId) {
            $this->model->lockFeeSettings($branch);
            $d = $this->requireDemand($actor, $id, true);
            if (!in_array($d['status'], ['open', 'settled'], true)) {
                throw UniversityException::conflict('The demand is ' . $d['status'] . '.', 'INVALID_STATUS');
            }
            $ledger = $this->ledger();
            $date = ($this->today)();
            if ($action === 'add') {
                foreach ($newLines as $l) {
                    $this->model->insertLine($l['row'] + ['demand_id' => $id, 'fk_branchID' => $branch, 'created_by' => $actor['id']]);
                }
                $change = array_sum(array_column($newLines, 'paise'));
                if ($d['status'] === 'settled') {
                    $this->model->updateDemand($id, ['status' => 'open']);
                }
            } else {
                $line = $this->model->linesByIds($branch, [$lineId], true)[$lineId] ?? null;
                if ($line === null || (int) $line['demand_id'] !== $id || $line['status'] !== 'active') {
                    throw UniversityException::notFound('Line not found on this demand.');
                }
                if ($action === 'increase') {
                    $ledger->adjust($branch, $line, 'revision', $amount, (int) $actor['id'], $reason);
                    $change = $amount;
                } elseif ($action === 'cancel_line') {
                    if (self::dbPaise($line['paid']) > 0 || self::dbPaise($line['scholarship']) > 0 || self::dbPaise($line['deferred']) > 0) {
                        throw UniversityException::conflict('Money or a scholarship is on this line; reduce it instead.', 'LINE_IN_USE');
                    }
                    $this->model->updateLine($lineId, ['status' => 'cancelled']);
                    $change = -self::dbPaise($line['amount']);
                } else {
                    $limit = $action === 'reduce' ? self::dbPaise($line['amount']) - self::dbPaise($line['concession']) - self::dbPaise($line['scholarship']) - self::dbPaise($line['written_off'])
                        : UniversityFeeLedger::open($line);
                    if ($amount > $limit) {
                        throw UniversityException::conflict('At most ' . self::rupees($limit) . ' can be ' . ($action === 'reduce' ? 'taken off' : 'written off') . ' on this line.', 'LINE_LIMIT');
                    }
                    $moves = $ledger->makeRoom($branch, $line, $amount, (int) $actor['id'], $reason);
                    $ledger->adjust($branch, $line, $action === 'reduce' ? 'revision' : 'write_off', $action === 'reduce' ? -$amount : $amount, (int) $actor['id'], $reason);
                    $this->postAdvanceMoves($actor, $moves, $date, 'Fee revision of demand ' . $id . ': paid excess to student advance');
                    $change = -$amount;
                }
            }
            $ledger->event($branch, (int) $d['student_id'], (int) $d['student_academic_id'], $action === 'write_off' ? 'written_off' : 'revised', 'demand', $id, $change,
                ['action' => $action, 'line_id' => $lineId, 'reason' => $reason], (int) $actor['id']);
            $ledger->refresh($branch, $id, (int) $actor['id']);
        });
        $this->log($actor, 'UPDATE', $id, [], ['action' => $action, 'line_id' => $lineId, 'amount' => $amount === null ? null : self::rupees($amount), 'reason' => $reason], 'Fee demand revised');

        return $this->demand($actor, $id);
    }

    /** {reason} Cancels a demand on which nothing was paid, settled or deferred. Fee office. */
    public function cancelDemand(array $actor, int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $reason) {
            $this->model->lockFeeSettings($actor['branch_id']);
            $d = $this->requireDemand($actor, $id, true);
            $this->cancelLocked($actor, $d, $reason);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason], 'Fee demand cancelled');

        return $this->demand($actor, $id);
    }

    private function cancelLocked(array $actor, array $d, string $reason): void
    {
        if (!in_array($d['status'], ['open', 'settled'], true)) {
            throw UniversityException::conflict('The demand is ' . $d['status'] . '.', 'INVALID_STATUS');
        }
        foreach ($this->model->lines((int) $d['id']) as $l) {
            if (self::dbPaise($l['paid']) > 0 || self::dbPaise($l['scholarship']) > 0 || self::dbPaise($l['deferred']) > 0 || self::dbPaise($l['refunded']) > 0) {
                throw UniversityException::conflict('Money, a scholarship or a refund is recorded on this demand: ask for a withdrawal refund instead.', 'DEMAND_IN_USE');
            }
        }
        $this->model->updateDemand((int) $d['id'], ['status' => 'cancelled', 'active_registration_id' => null, 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)(), 'cancel_reason' => $reason]);
        $this->ledger()->event($actor['branch_id'], (int) $d['student_id'], (int) $d['student_academic_id'], 'cancelled', 'demand', (int) $d['id'], self::dbPaise($d['total_amount']), ['reason' => $reason], (int) $actor['id']);
    }

    // ----------------------------------------------------------- instalments

    /**
     * {instalments: [{due_date, amount}], reason} A plan for one student (U7-Q6): the amounts must add up to what the instalments cover now.
     * Goes through M4 uni_fee_instalment. Fee office.
     */
    public function proposePlan(array $actor, int $id, array $input): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        if ($this->workflow === null) {
            throw new RuntimeException('Workflow engine not configured.');
        }
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        $list = is_array($input['instalments'] ?? null) ? array_values($input['instalments']) : [];
        if (count($list) < 1 || count($list) > 12) {
            $errors['instalments'] = 'A plan has 1 to 12 instalments.';
        }
        $parts = [];
        foreach ($list as $i => $p) {
            $due = $this->date(is_array($p) ? ($p['due_date'] ?? null) : null, "instalments.$i.due_date", $errors, true, 'Due date');
            $amount = $this->amountIn(is_array($p) ? ($p['amount'] ?? null) : null, "instalments.$i.amount", $errors);
            if ($due !== null && $amount !== null) {
                $parts[] = [$due, $amount];
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        usort($parts, static fn ($a, $b) => $a[0] <=> $b[0]);
        $this->model->transaction(function () use ($actor, $branch, $id, $parts, $reason) {
            $this->model->lockFeeSettings($branch);
            $d = $this->requireDemand($actor, $id, true);
            if ($d['status'] !== 'open' || $d['plan_status'] === 'in_approval') {
                throw UniversityException::conflict($d['plan_status'] === 'in_approval' ? 'A plan for this demand is already in approval.' : 'The demand is ' . $d['status'] . '.', 'INVALID_STATUS');
            }
            $covered = array_filter($this->model->lines($id), static fn ($l) => $l['status'] === 'active' && $l['line_kind'] !== 'late_fee');
            $net = array_sum(array_map([UniversityFeeLedger::class, 'net'], $covered));
            if (array_sum(array_column($parts, 1)) !== $net) {
                throw UniversityException::validation(['instalments' => 'The instalments must add up to ' . self::rupees($net) . ' (the demand less concessions, scholarships and write-offs).']);
            }
            $this->model->deleteProposedInstalments($id);
            foreach ($parts as $k => [$due, $amount]) {
                $this->model->insertInstalment(['demand_id' => $id, 'instalment_no' => $k + 1, 'due_date' => $due, 'amount' => self::rupees($amount), 'state' => 'proposed', 'created_by' => $actor['id']]);
            }
            $academic = $this->model->academic($branch, (int) $d['student_academic_id']);
            $unit = $academic['org_unit_id'] !== null ? (int) $academic['org_unit_id'] : $this->model->rootUnitId($branch);
            if ($unit === null) {
                throw UniversityException::conflict('Create the university org unit tree first (approvals need a unit).', 'NO_ORG_UNIT');
            }
            $i = $this->workflow->submit($actor, ['document_type' => 'uni_fee_instalment', 'document_id' => $id, 'org_unit_id' => $unit, 'amount' => self::rupees($net),
                'document_ref' => mb_substr('Plan ' . self::studentName($d) . ' sem ' . ($d['semester_no'] ?? '-'), 0, 60)], true);
            $this->model->updateDemand($id, ['plan_status' => 'in_approval', 'plan_workflow_instance_id' => (int) $i['id']]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['plan' => array_map(static fn ($p) => [$p[0], self::rupees($p[1])], $parts), 'reason' => $reason], 'Instalment plan sent for approval');

        return $this->demand($actor, $id);
    }

    /** M4 decision on a one-student plan: approved = the proposed instalments replace the active ones. */
    public function decidePlan(int $branchId, int $id, string $status, int $instanceId): void
    {
        $this->model->lockFeeSettings($branchId);
        $d = $this->model->demand($branchId, $id, true);
        if ($d === null || $d['plan_status'] !== 'in_approval') {
            return;
        }
        if ($status === 'approved') {
            $actor = $this->approverActor($branchId, $instanceId);
            $this->model->setInstalmentState($id, 'active', 'replaced');
            $this->model->setInstalmentState($id, 'proposed', 'active');
            $this->model->updateDemand($id, ['plan_status' => 'custom', 'plan_workflow_instance_id' => $instanceId]);
            $this->ledger()->event($branchId, (int) $d['student_id'], (int) $d['student_academic_id'], 'revised', 'demand', $id, null, ['instalment_plan' => 'approved'], (int) $actor['id']);
            $this->ledger()->refresh($branchId, $id, (int) $actor['id']);

            return;
        }
        if ($status === 'returned') {
            return;
        }
        $this->model->deleteProposedInstalments($id);
        $this->model->updateDemand($id, ['plan_status' => $this->model->instalments($id) === [] || $d['plan_id'] !== null ? 'standard' : 'custom', 'plan_workflow_instance_id' => $instanceId]);
    }

    // ------------------------------------------------------------ fee status

    /** Daily recheck (U7-Q8): refreshes the fee status of every live registration with a demand (instalments falling due). Fee office (cron with an admin token). */
    public function recheck(array $actor): array
    {
        $this->assertFeeReady($actor);
        $this->assertFeeOfficer($actor);
        $branch = $actor['branch_id'];
        $this->assertFeeLive($branch);
        $changed = 0;
        $ids = $this->model->registrationsWithDemand($branch);
        foreach (array_chunk($ids, 100) as $chunk) {
            $this->model->transaction(function () use ($actor, $branch, $chunk, &$changed) {
                $this->model->lockFeeSettings($branch);
                foreach ($chunk as $demandId) {
                    $d = $this->model->demand($branch, $demandId);
                    $before = $d['fee_status'];
                    $after = $this->ledger()->refresh($branch, $demandId, (int) $actor['id']);
                    $changed += $after !== null && $after !== $before ? 1 : 0;
                }
            });
        }

        return ['checked' => count($ids), 'changed' => $changed];
    }

    // -------------------------------------------------------- U3 / U5a hooks

    /** U3 hook: raises the demand of a new registration when U7 is live. A failure is returned as a warning, never thrown. */
    public function onRegistrationCreated(array $actor, int $registrationId): ?string
    {
        if (!$this->model->isAvailable() || !$this->isFeeLive($actor['branch_id'])) {
            return null;
        }
        try {
            $this->raiseForRegistration($actor, $registrationId);

            return null;
        } catch (UniversityException $e) {
            return 'The fee demand was not raised (' . $e->getMessage() . '). The fee office raises it from the fee demands screen.';
        }
    }

    /** U3 hook: a cancelled registration cancels its demand when nothing was paid; otherwise the fee office starts a withdrawal refund. */
    public function onRegistrationCancelled(array $actor, int $registrationId): ?string
    {
        if (!$this->model->isAvailable()) {
            return null;
        }
        $d = $this->model->demandOfRegistration($registrationId);
        if ($d === null) {
            return null;
        }
        $this->model->lockFeeSettings($actor['branch_id']);
        $locked = $this->model->demand($actor['branch_id'], (int) $d['id'], true);
        try {
            $this->cancelLocked($actor, $locked, 'Semester registration cancelled');

            return null;
        } catch (UniversityException $e) {
            return 'Fees were paid or settled for this semester: the fee office asks for a withdrawal refund (UGC slabs) to close the demand.';
        }
    }

    /** U3 hook: after a manual fee status change back to pending, U7 sets it from the demand again. */
    public function onFeeStatusReset(array $actor, int $registrationId): void
    {
        if (!$this->model->isAvailable() || !$this->isFeeLive($actor['branch_id'])) {
            return;
        }
        $d = $this->model->demandOfRegistration($registrationId);
        if ($d !== null) {
            $this->model->lockFeeSettings($actor['branch_id']);
            $this->ledger()->refresh($actor['branch_id'], (int) $d['id'], (int) $actor['id']);
        }
    }

    public function feesLive(int $branchId): bool
    {
        return $this->model->isAvailable() && $this->isFeeLive($branchId);
    }

    /** U5a: live overdue amount of a registration's semester demand; null when U7 is not live or there is no demand. */
    public function overdueOf(int $branchId, int $registrationId): ?int
    {
        if (!$this->feesLive($branchId)) {
            return null;
        }

        return $this->ledger()->overdueOfRegistration($registrationId);
    }
}
