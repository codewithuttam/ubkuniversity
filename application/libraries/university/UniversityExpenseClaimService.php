<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExpenseSupport.php';

/**
 * Requests (prior sanction with an optional advance) and claims (general,
 * travel, imprest top-up) of university staff (module M9; design
 * docs/university/E5_M9_Expenses_Advances_Design.html, M9-Q2..Q8, Q10).
 *
 * Request: claimant, unit, purpose, dates, estimate, advance asked, budget
 * tags; M4 uni_exp_request. On approval the estimate is reserved in M6 (block
 * mode can fail the approval) and the advance (at most advance_max_pct of the
 * estimate) is made, due request end + settle_days. A request cannot be sent
 * while the claimant has an overdue advance or max_open_advances open ones.
 *
 * Claim: lines by expense category; a travel claim adds journeys, stays and
 * local travel and the system adds the fare lines and the daily allowance
 * from the TA/DA rules of the claimant's grade (designation -> grade, or the
 * default grade) in force on the first journey. A line above its entitlement
 * is capped (approved amount) and flagged; an approver holding the open task
 * may reduce a line with a reason, or allow more than the entitlement (up to
 * what was claimed) with a reason; never more than claimed. Guards: category
 * line limit, procurement required above the threshold (PROCUREMENT_REQUIRED),
 * splitting flag, duplicate bill (DUPLICATE_BILL), bill file per line above
 * the category's bill-needed amount (BILL_MISSING), spend older than the
 * limit needs the finance office (TIME_BARRED), imprest bill limit.
 *
 * The claim is sent to M4 uni_exp_claim in the claimant's name, so the
 * claimant can never approve it even when an office raised it. On approval:
 * one journal (Dr expense per budget head / fund / project, Cr staff_advance
 * by the part set off against the request's advance, Cr staff_payable for
 * the rest), the M6 round is released and closed, the request is closed. An
 * approved claim not yet paid can be cancelled by the finance office: the
 * journal is reversed, the set-off undone and the request open again.
 *
 * Access: see UniversityExpenseSupport.
 */
class UniversityExpenseClaimService
{
    use UniversityExpenseSupport;

    public const CLAIM_KINDS = ['general', 'travel', 'imprest'];
    public const PURPOSES = ['tour', 'conference', 'event', 'other'];
    private const CLASS_RANK = ['air' => ['economy' => 1, 'premium_economy' => 2, 'business' => 3], 'rail' => ['sleeper' => 1, 'ac3' => 2, 'ac2' => 3, 'ac1' => 4],
        'road' => ['ordinary' => 1, 'deluxe' => 2, 'ac' => 3, 'taxi' => 4]];
    private const MAX_LINES = 100;
    private const FILE_KINDS = ['bill', 'ticket', 'boarding_pass', 'approval', 'other'];

    private string $auditModule = 'UniversityExpense';
    private $model;
    private ?UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    private UniversityBudgetControl $control;
    /** @var callable|null */
    private $poster;
    private ?string $fileRoot;
    /** @var object|null renderer with render(string $html): string */
    private $pdf;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?callable $poster, ?callable $audit = null, ?callable $today = null,
        ?callable $now = null, ?string $fileRoot = null, $pdf = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->poster = $poster;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->fileRoot = $fileRoot;
        $this->pdf = $pdf;
        $this->control = new UniversityBudgetControl($model, $workflow, $audit, $this->today, $this->now, $scopes);
    }

    /**
     * @param callable(): ?UniversityWorkflowService $workflow the engine (the request listener may raise an over-budget approval)
     * @return array<string, callable> listeners for uni_exp_request and uni_exp_claim
     */
    public static function workflowListeners($model, ?callable $poster, ?callable $workflow = null, ?callable $today = null, ?callable $now = null): array
    {
        $make = static fn () => new self($model, null, $workflow === null ? null : $workflow(), $poster, null, $today, $now);

        return [
            'uni_exp_request' => static function (int $branchId, int $id, string $status, int $instanceId) use ($make): void {
                $make()->decideRequest($branchId, $id, $status, $instanceId);
            },
            'uni_exp_claim' => static function (int $branchId, int $id, string $status, int $instanceId) use ($make): void {
                $make()->decideClaim($branchId, $id, $status, $instanceId);
            },
        ];
    }

    /** @return array<string, callable> project PI resolvers (M4 approver type project_pi, M9-Q10) */
    public static function piResolvers($model): array
    {
        return [
            'uni_exp_request' => static function (int $branchId, int $id) use ($model): ?array {
                $r = $model->request($branchId, $id);

                return $r === null || $r['project_id'] === null ? null : $model->projectPis([(int) $r['project_id']]);
            },
            'uni_exp_claim' => static function (int $branchId, int $id) use ($model): ?array {
                $c = $model->claim($branchId, $id);
                if ($c === null) {
                    return null;
                }
                $projects = array_filter(array_merge([$c['project_id']], array_column($model->claimLines($id), 'project_id')));

                return $projects === [] ? null : $model->projectPis($projects);
            },
        ];
    }

    // ================================================================ requests

    /** Filters: staff_id, status, q, mine (only my own). */
    public function requests(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = $this->listFilters($actor, $filters);

        return array_values(array_map(fn ($r) => $this->presentRequest($r, false), array_filter($this->model->requests($actor['branch_id'], $where), fn ($r) => $this->canSee($actor, $r))));
    }

    public function request(array $actor, int $id): array
    {
        $this->assertReady($actor);

        return $this->presentRequest($this->requireRequest($actor, $id), true);
    }

    /** {staff_id?, org_unit_id, purpose_kind, purpose, place?, start_date, end_date, estimated_amount, advance_amount?, budget_head_id, fund_id, project_id?} */
    public function createRequest(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $unit = $this->activeUnit($branch, $input['org_unit_id'] ?? null, $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $staffId = $this->claimantFor($actor, $input['staff_id'] ?? null, $unit);
        $row = $this->requestFields($branch, $unit, $input, null);
        $id = $this->model->transaction(function () use ($actor, $branch, $staffId, $unit, $row) {
            $year = $this->finYear($branch, ($this->today)());

            return $this->model->insertRequest($row + ['fk_branchID' => $branch, 'request_no' => $this->nextNumber($branch, (int) $actor['id'], 'uni_exp_request', $year),
                'year_id' => (int) $year['id'], 'staff_id' => $staffId, 'raised_by' => $actor['id'], 'org_unit_id' => $unit, 'status' => 'draft']);
        });
        $this->log($actor, 'CREATE', $id, [], $row + ['staff_id' => $staffId], 'Expense request drafted');

        return $this->request($actor, $id);
    }

    /** Same fields as create (not staff_id, org_unit_id) while draft or returned. */
    public function updateRequest(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $current = $this->requireRequest($actor, $id, true);
        $row = $this->requestFields($branch, (int) $current['org_unit_id'], $input, $current);
        $this->model->transaction(function () use ($branch, $id, $row) {
            $r = $this->model->request($branch, $id, true);
            if (!in_array($r['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned request can be changed; this one is ' . $r['status'] . '.', 'INVALID_STATUS');
            }
            $this->model->updateRequest($id, $row);
        });
        $this->log($actor, 'UPDATE', $id, [], $row, 'Expense request changed');

        return $this->request($actor, $id);
    }

    /** Sends a draft (or resubmits a returned) request into uni_exp_request, in the claimant's name. */
    public function submitRequest(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->requireRequest($actor, $id, true);
        $this->needWorkflow();
        $this->model->transaction(function () use ($branch, $id) {
            $r = $this->model->request($branch, $id, true);
            if (!in_array($r['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned request can be sent; this one is ' . $r['status'] . '.', 'INVALID_STATUS');
            }
            if (self::dbPaise($r['advance_amount']) > 0) {
                $this->assertAdvanceAllowed($branch, (int) $r['staff_id']);
            }
            $this->projectCheck($branch, [['project_id' => $r['project_id'], 'budget_head_id' => (int) $r['budget_head_id'], 'amount' => self::dbPaise($r['estimated_amount']),
                'date' => $r['start_date'], 'field' => 'project_id']], ['uni_exp_request' => $id]);
            $claimant = ['id' => (int) $r['staff_id'], 'branch_id' => $branch, 'is_admin' => false, 'ip' => null];
            if ($r['status'] === 'returned') {
                $this->workflow->resubmit($claimant, (int) $r['workflow_instance_id'], ['amount' => $r['estimated_amount']]);
            } else {
                $this->workflow->submit($claimant, ['document_type' => 'uni_exp_request', 'document_id' => $id, 'org_unit_id' => (int) $r['org_unit_id'], 'amount' => $r['estimated_amount'],
                    'document_ref' => mb_substr($r['request_no'] . ' ' . $r['staff_name'], 0, 60)], true);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'pending'], 'Expense request sent for approval');

        return $this->request($actor, $id);
    }

    /** {reason} Draft / returned, or approved with no live claim and the advance not paid (its budget is given back). */
    public function cancelRequest(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->requireRequest($actor, $id, true);
        $this->model->transaction(function () use ($actor, $branch, $id, $reason) {
            $r = $this->model->request($branch, $id, true);
            $cancel = ['status' => 'cancelled', 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)(), 'cancel_reason' => $reason];
            if (in_array($r['status'], ['draft', 'returned'], true)) {
                $this->model->updateRequest($id, $cancel);

                return;
            }
            if ($r['status'] !== 'approved') {
                throw UniversityException::conflict('This request is ' . $r['status'] . '; ' . ($r['status'] === 'pending' ? 'withdraw it from the approvals screen.' : 'it cannot be cancelled.'), 'INVALID_STATUS');
            }
            if ($this->model->liveClaimOfRequest($id, 0) !== null) {
                throw UniversityException::conflict('A claim against this request is in progress; cancel the claim first.', 'CLAIM_EXISTS');
            }
            $a = $this->model->advances($branch, ['request_id' => $id, 'statuses' => ['approved', 'paid', 'settled']], 1)[0] ?? null;
            if ($a !== null && $a['status'] !== 'approved') {
                throw UniversityException::conflict('The advance ' . $a['advance_no'] . ' was paid; settle it by a claim or record its return first.', 'ADVANCE_PAID');
            }
            if ($a !== null) {
                $this->model->updateAdvance((int) $a['id'], ['status' => 'cancelled']);
            }
            $c = $this->model->commitmentBySource($branch, 'uni_exp_request', $id, '1');
            if ($c !== null && in_array($c['status'], UniversityBudgetControl::OPEN, true)) {
                $this->control->close($actor, ['source_module' => 'uni_exp_request', 'document_id' => $id, 'line_key' => '1', 'cancel' => true]);
            }
            $this->model->updateRequest($id, $cancel);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason], 'Expense request cancelled');

        return $this->request($actor, $id);
    }

    /** Listener body for uni_exp_request. */
    public function decideRequest(int $branchId, int $id, string $status, int $instanceId): void
    {
        $r = $this->model->request($branchId, $id, true);
        if ($r === null) {
            return;
        }
        if ($status !== 'approved') {
            $this->model->updateRequest($id, ['workflow_instance_id' => $instanceId, 'status' => ['cancelled' => 'draft'][$status] ?? $status]);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $today = ($this->today)();
        $this->control->reserve($actor, ['source_module' => 'uni_exp_request', 'document_id' => $id, 'line_key' => '1', 'document_ref' => $r['request_no'], 'date' => $today,
            'org_unit_id' => (int) $r['org_unit_id'], 'budget_head_id' => (int) $r['budget_head_id'], 'fund_id' => (int) $r['fund_id'], 'amount' => $r['estimated_amount']]);
        if (self::dbPaise($r['advance_amount']) > 0 && $this->model->advances($branchId, ['request_id' => $id], 1) === []) {
            $year = $this->finYear($branchId, $today);
            $settings = $this->expSettingsRow($branchId);
            $this->model->insertAdvance(['fk_branchID' => $branchId, 'advance_no' => $this->nextNumber($branchId, (int) $actor['id'], 'uni_exp_advance', $year), 'year_id' => (int) $year['id'],
                'advance_kind' => 'purpose', 'request_id' => $id, 'staff_id' => (int) $r['staff_id'], 'org_unit_id' => (int) $r['org_unit_id'], 'amount' => $r['advance_amount'],
                'due_date' => (new DateTimeImmutable($r['end_date']))->modify('+' . (int) $settings['settle_days'] . ' days')->format('Y-m-d'), 'status' => 'approved', 'created_by' => $actor['id']]);
        }
        $this->model->updateRequest($id, ['status' => 'approved', 'workflow_instance_id' => $instanceId, 'approved_at' => ($this->now)()]);
    }

    // ================================================================== claims

    /** Filters: staff_id, status, claim_kind, request_id, q, mine. */
    public function claims(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = $this->listFilters($actor, $filters);
        foreach (['claim_kind', 'request_id'] as $key) {
            if (is_string($filters[$key] ?? null) && $filters[$key] !== '') {
                $where[$key] = $filters[$key];
            }
        }

        return array_values(array_map(fn ($c) => $this->presentClaim($c, false), array_filter($this->model->claims($actor['branch_id'], $where), fn ($c) => $this->canSee($actor, $c))));
    }

    public function claim(array $actor, int $id): array
    {
        $this->assertReady($actor);

        return $this->presentClaim($this->requireClaim($actor, $id), true);
    }

    /** Same input as create: the lines, entitlement and flags that would be saved (nothing is saved). */
    public function entitlement(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $built = $this->build($actor, $input, null);

        return ['claimed_total' => $built['claim']['claimed_total'], 'approved_total' => $built['claim']['approved_total'], 'grade_id' => $built['claim']['grade_id'],
            'rule_id' => $built['claim']['rule_id'], 'flags' => self::flagList($built['claim']['flags']), 'journeys' => array_map(static fn ($j) => array_diff_key($j, ['claim_id' => 1]), $built['journeys']),
            'lines' => array_map(static fn ($l) => self::presentLine($l), $built['lines'])];
    }

    /**
     * {claim_kind: general|travel|imprest, staff_id?, org_unit_id (not for request / imprest claims), request_id?, imprest_id?, title, budget_head_id?, fund_id?, project_id?,
     *  lines: [{category_id, expense_date, description, amount, vendor_name?, vendor_gstin?, bill_no?, bill_date?, budget_head_id?, fund_id?, project_id?}],
     *  travel: category_id, free_board?, journeys: [{from_place, to_place, to_city_id?, depart_at, arrive_at, mode, travel_class, fare, entitled_fare?, ticket_no?}],
     *  stays: [{city_id?, check_in, nights, amount, vendor_name?, vendor_gstin?, bill_no?, bill_date?}], locals: [{city_id?, date, days, amount, description?}]}
     */
    public function createClaim(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $built = $this->build($actor, $input, null);
        $id = $this->model->transaction(function () use ($actor, $branch, $built) {
            $year = $this->finYear($branch, ($this->today)());
            $id = $this->model->insertClaim($built['claim'] + ['fk_branchID' => $branch, 'claim_no' => $this->nextNumber($branch, (int) $actor['id'], 'uni_exp_claim', $year),
                'year_id' => (int) $year['id'], 'raised_by' => $actor['id'], 'status' => 'draft']);
            $this->model->replaceClaimDetails($id, $built['journeys'], $built['lines']);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['claim_kind' => $built['claim']['claim_kind'], 'staff_id' => $built['claim']['staff_id'], 'claimed_total' => $built['claim']['claimed_total']],
            'Expense claim drafted');

        return $this->claim($actor, $id);
    }

    /** Same input as create (kind, claimant, request and imprest stay) while draft or returned. */
    public function updateClaim(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $current = $this->requireClaim($actor, $id, true);
        $built = $this->build($actor, $input, $current);
        $this->model->transaction(function () use ($branch, $id, $built) {
            $c = $this->model->claim($branch, $id, true);
            if (!in_array($c['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned claim can be changed; this one is ' . $c['status'] . '.', 'INVALID_STATUS');
            }
            $this->model->updateClaim($id, $built['claim']);
            $this->model->replaceClaimDetails($id, $built['journeys'], $built['lines']);
        });
        $this->log($actor, 'UPDATE', $id, [], ['claimed_total' => $built['claim']['claimed_total']], 'Expense claim changed');

        return $this->claim($actor, $id);
    }

    /** Sends a draft (or resubmits a returned) claim into uni_exp_claim in the claimant's name; the budget is reserved per head and fund. */
    public function submitClaim(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $this->requireClaim($actor, $id, true);
        $this->needWorkflow();
        $warnings = $this->model->transaction(function () use ($actor, $branch, $id) {
            $c = $this->model->claim($branch, $id, true);
            if (!in_array($c['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned claim can be sent; this one is ' . $c['status'] . '.', 'INVALID_STATUS');
            }
            $lines = $this->model->claimLines($id);
            if ($lines === [] || self::dbPaise($c['approved_total']) <= 0) {
                throw UniversityException::validation(['lines' => 'Add at least one line with an amount.']);
            }
            $this->checkSendable($branch, $c, $lines);
            $projectWarnings = $this->projectCheck($branch, array_map(static fn ($l) => ['project_id' => $l['project_id'], 'budget_head_id' => (int) $l['budget_head_id'],
                'amount' => self::dbPaise($l['approved_amount']), 'date' => $l['expense_date'], 'field' => 'lines.' . ((int) $l['line_no'] - 1) . '.project_id'], $lines),
                ['uni_exp_claim' => $id, 'uni_exp_request' => (int) ($c['request_id'] ?? 0)]);
            $round = (int) $c['submit_round'] + 1;
            $groups = self::budgetGroups(array_map(static fn ($l) => ['head' => (int) $l['budget_head_id'], 'fund' => (int) $l['fund_id'], 'amount' => self::dbPaise($l['approved_amount'])], $lines));
            $warnings = $this->raiseRequestCommitment($actor, $c, $groups, 'clm' . $id . 'r' . $round);
            unset($groups[$this->requestKey($c) ?? '']);
            array_push($warnings, ...$this->reserveRound($actor, 'uni_exp_claim', $id, $c['claim_no'], $round, (int) $c['org_unit_id'], $groups, ($this->today)()));
            array_push($warnings, ...$projectWarnings);
            $this->model->updateClaim($id, ['submit_round' => $round]);
            $claimant = ['id' => (int) $c['staff_id'], 'branch_id' => $branch, 'is_admin' => false, 'ip' => null];
            if ($c['status'] === 'returned') {
                $this->workflow->resubmit($claimant, (int) $c['workflow_instance_id'], ['amount' => $c['approved_total']]);
            } else {
                $this->workflow->submit($claimant, ['document_type' => 'uni_exp_claim', 'document_id' => $id, 'org_unit_id' => (int) $c['org_unit_id'], 'amount' => $c['approved_total'],
                    'document_ref' => mb_substr($c['claim_no'] . ' ' . $c['staff_name'], 0, 60)], true);
            }

            return $warnings;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'pending'], 'Expense claim sent for approval');

        return $this->claim($actor, $id) + ['warnings' => array_values(array_unique($warnings))];
    }

    /**
     * {lines: [{line_no, approved_amount, reason, allow_excess?}]} By the approver holding the open task: reduce a line (reason), or allow
     * more than the entitlement up to what was claimed (allow_excess + reason). The budget set aside follows.
     */
    public function reviewClaim(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $items = $input['lines'] ?? null;
        if (!is_array($items) || $items === []) {
            throw UniversityException::validation(['lines' => 'List the lines to change.']);
        }
        $warnings = $this->model->transaction(function () use ($actor, $branch, $id, $items) {
            $c = $this->model->claim($branch, $id, true);
            if ($c === null) {
                throw UniversityException::notFound('Claim not found.');
            }
            if ($c['status'] !== 'pending' || self::staffOf($actor) === null || !$this->model->openTaskFor((int) $c['workflow_instance_id'], (int) $actor['id'])) {
                throw new UniversityException(403, 'Only the approver holding the open step of this claim can change its amounts.', 'NOT_YOUR_TASK');
            }
            $lines = array_column($this->model->claimLines($id), null, 'line_no');
            $errors = [];
            $changes = [];
            foreach (array_values($items) as $n => $item) {
                $f = "lines.$n.";
                $l = is_array($item) ? ($lines[(int) ($item['line_no'] ?? 0)] ?? null) : null;
                if ($l === null) {
                    $errors[$f . 'line_no'] = 'Line of this claim.';
                    continue;
                }
                $new = self::paise($item['approved_amount'] ?? null);
                $reason = $this->text($item['reason'] ?? null, 500, $f . 'reason', $errors, true, 'Reason');
                $old = self::dbPaise($l['approved_amount']);
                $claimed = self::dbPaise($l['amount']);
                $entitled = $l['entitled_amount'] === null ? null : self::dbPaise($l['entitled_amount']);
                if ($new === null || $new > $claimed) {
                    $errors[$f . 'approved_amount'] = 'From 0 to the amount claimed (' . $l['amount'] . ').';
                    continue;
                }
                $row = ['approved_amount' => self::rupees($new)];
                if ($new > $old) {
                    if ($entitled === null || $new <= $entitled || !self::bool($item['allow_excess'] ?? false)) {
                        $errors[$f . 'approved_amount'] = 'An approver can only lower an amount, or allow more than the entitlement (' . ($l['entitled_amount'] ?? 'none') . ') with allow_excess and a reason.';
                        continue;
                    }
                    $row += ['excess_allowed_by' => $actor['id'], 'excess_reason' => $reason];
                } elseif ($new < $old) {
                    $row += ['reduced_by' => $actor['id'], 'reduction_reason' => $reason];
                    if ($entitled !== null && $new <= $entitled) {
                        $row += ['excess_allowed_by' => null, 'excess_reason' => null];
                    }
                }
                $changes[(int) $l['line_no']] = $row;
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            foreach ($changes as $no => $row) {
                $this->model->updateClaimLine($id, $no, $row);
                $lines[$no] = $row + $lines[$no];
            }
            $approved = array_sum(array_map(static fn ($l) => self::dbPaise($l['approved_amount']), $lines));
            $this->model->updateClaim($id, ['approved_total' => self::rupees($approved), 'payable_amount' => self::rupees($approved)]);
            $c = $this->model->claim($branch, $id);
            $round = (int) $c['submit_round'];
            $groups = self::budgetGroups(array_map(static fn ($l) => ['head' => (int) $l['budget_head_id'], 'fund' => (int) $l['fund_id'], 'amount' => self::dbPaise($l['approved_amount'])], $lines));
            $warnings = $this->raiseRequestCommitment($actor, $c, $groups, 'clm' . $id . 'v' . bin2hex(random_bytes(4)));
            unset($groups[$this->requestKey($c) ?? '']);
            array_push($warnings, ...$this->adjustRound($actor, 'uni_exp_claim', $id, $round, $groups));

            return [$warnings, $changes];
        });
        $this->log($actor, 'UPDATE', $id, [], ['lines' => $warnings[1]], 'Expense claim amounts changed by the approver');

        return $this->claim($actor, $id) + ['warnings' => $warnings[0]];
    }

    /** {reason} Finance office: lets a claim with spend older than the limit be sent (M9-Q10). */
    public function allowLate(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $c = $this->requireClaim($actor, $id);
        if (!in_array($c['status'], ['draft', 'returned'], true)) {
            throw UniversityException::conflict('Allow it before the claim is sent.', 'INVALID_STATUS');
        }
        $this->model->updateClaim($id, ['late_allowed_by' => $actor['id'], 'late_reason' => $reason]);
        $this->log($actor, 'UPDATE', $id, [], ['late_reason' => $reason], 'Late claim allowed');

        return $this->claim($actor, $id);
    }

    /** {reason, date?} Draft / returned: cancelled. Approved and not paid (finance office): the journal is reversed on date and the set-off undone. */
    public function cancelClaim(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        $date = $this->date($input['date'] ?? ($this->today)(), 'date', $errors, true, 'Reversal date');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->requireClaim($actor, $id, true);
        $this->model->transaction(function () use ($actor, $branch, $id, $reason, $date) {
            $c = $this->model->claim($branch, $id, true);
            $cancel = ['status' => 'cancelled', 'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)(), 'cancel_reason' => $reason];
            if (in_array($c['status'], ['draft', 'returned'], true)) {
                $this->model->updateClaim($id, $cancel);

                return;
            }
            if ($c['status'] !== 'approved') {
                throw UniversityException::conflict('This claim is ' . $c['status'] . '; ' . ($c['status'] === 'pending' ? 'withdraw it from the approvals screen.' : 'it cannot be cancelled.'), 'INVALID_STATUS');
            }
            $this->assertFinance($actor);
            if (self::dbPaise($c['paid_amount']) > 0) {
                throw UniversityException::conflict('This claim was paid; cancel the payment first.', 'CLAIM_PAID');
            }
            if ($date < substr((string) $c['approved_at'], 0, 10)) {
                throw UniversityException::validation(['date' => 'The reversal cannot be dated before the approval.']);
            }
            $reversal = $this->adapter()->reverse($actor, 'uni_exp_claim', $id, 'approved', 'cancelled', $date, 'Cancelled claim ' . $c['claim_no'] . ': ' . $reason);
            foreach ($this->model->settlementsOfClaim($id) as $e) {
                $a = $this->model->advance($branch, (int) $e['advance_id'], true);
                $this->model->updateAdvanceEvent((int) $e['id'], ['reversed_at' => ($this->now)()]);
                $this->model->updateAdvance((int) $a['id'], ['settled_amount' => self::rupees(self::dbPaise($a['settled_amount']) - self::dbPaise($e['amount'])), 'status' => 'paid']);
            }
            if ($c['request_id'] !== null) {
                $this->model->updateRequest((int) $c['request_id'], ['status' => 'approved', 'closed_at' => null]);
            }
            $this->model->updateClaim($id, $cancel + ['reversal_posting_id' => $reversal['posting_id']]);
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason], 'Expense claim cancelled');

        return $this->claim($actor, $id);
    }

    /** @return array{filename:string, pdf:string} */
    public function claimPdf(array $actor, int $id): array
    {
        $this->assertReady($actor);
        if ($this->pdf === null) {
            throw new RuntimeException('PDF rendering is not configured.');
        }
        $c = $this->requireClaim($actor, $id);

        return ['filename' => preg_replace('/[^A-Za-z0-9_-]+/', '-', $c['claim_no']) . '.pdf', 'pdf' => $this->pdf->render($this->html($actor['branch_id'], $c))];
    }

    /** Listener body for uni_exp_claim. */
    public function decideClaim(int $branchId, int $id, string $status, int $instanceId): void
    {
        $c = $this->model->claim($branchId, $id, true);
        if ($c === null) {
            return;
        }
        if ($status !== 'approved') {
            if (in_array($status, ['returned', 'rejected', 'cancelled'], true)) {
                $this->cancelRound($this->approverActor($branchId, $instanceId), 'uni_exp_claim', $id, (int) $c['submit_round']);
            }
            $this->model->updateClaim($id, ['workflow_instance_id' => $instanceId, 'status' => ['cancelled' => 'draft'][$status] ?? $status]);

            return;
        }
        $actor = $this->approverActor($branchId, $instanceId);
        $lines = $this->model->claimLines($id);
        $approved = array_sum(array_map(static fn ($l) => self::dbPaise($l['approved_amount']), $lines));
        if ($approved <= 0) {
            throw UniversityException::conflict('Nothing is left to approve on this claim; reject it instead.', 'NOTHING_APPROVED');
        }
        $round = (int) $c['submit_round'];
        $this->assertNoOverride($branchId, 'uni_exp_claim', $id, $round, 'Claim ' . $c['claim_no']);
        $date = ($this->today)();
        $setOff = 0;
        $advance = null;
        if ($c['request_id'] !== null) {
            $advance = $this->model->advances($branchId, ['request_id' => (int) $c['request_id'], 'statuses' => ['approved', 'paid']], 1)[0] ?? null;
            if ($advance !== null) {
                $advance = $this->model->advance($branchId, (int) $advance['id'], true);
                if ($advance['status'] === 'approved') {
                    $this->model->updateAdvance((int) $advance['id'], ['status' => 'cancelled']);
                    $advance = null;
                } else {
                    $outstanding = self::dbPaise($advance['amount']) - self::dbPaise($advance['settled_amount']) - self::dbPaise($advance['returned_amount']) - self::dbPaise($advance['recovered_amount']);
                    $setOff = max(0, min($approved, $outstanding));
                }
            }
        }
        $payable = $approved - $setOff;
        $debits = [];
        foreach ($lines as $l) {
            $amount = self::dbPaise($l['approved_amount']);
            if ($amount <= 0) {
                continue;
            }
            $role = $this->expenseRole($branchId, 'uni_exp_claim', (int) $l['budget_head_id'], $date);
            $k = $role . ':' . $l['budget_head_id'] . ':' . $l['fund_id'] . ':' . ($l['project_id'] ?? '');
            $debits[$k] ??= ['role' => $role, 'entry_type' => 'Dr', 'amount' => 0, 'tags' => ['org_unit_id' => (int) $c['org_unit_id'], 'budget_head_id' => (int) $l['budget_head_id'],
                'fund_id' => (int) $l['fund_id'], 'project_id' => $l['project_id'] === null ? null : (int) $l['project_id']]];
            $debits[$k]['amount'] += $amount;
        }
        $postLines = array_values($debits);
        if ($setOff > 0) {
            $postLines[] = ['role' => 'staff_advance', 'entry_type' => 'Cr', 'amount' => $setOff];
        }
        if ($payable > 0) {
            $postLines[] = ['role' => 'staff_payable', 'entry_type' => 'Cr', 'amount' => $payable];
        }
        $posting = $this->adapter()->post($actor, ['source_module' => 'uni_exp_claim', 'document_id' => $id, 'event' => 'approved', 'date' => $date, 'voucher_type' => 'Journal',
            'narration' => 'Claim ' . $c['claim_no'] . ' of ' . $c['staff_name'] . ': ' . $c['title'] . ($setOff > 0 ? ' (advance ' . $advance['advance_no'] . ' set off ' . self::rupees($setOff) . ')' : ''),
            'lines' => array_map(static fn ($l) => ['amount' => self::rupees($l['amount'])] + $l, $postLines)]);
        $groups = self::budgetGroups(array_map(static fn ($l) => ['head' => (int) $l['budget_head_id'], 'fund' => (int) $l['fund_id'], 'amount' => self::dbPaise($l['approved_amount'])], $lines));
        $requestKey = $this->requestKey($c);
        if ($requestKey !== null) {
            $source = ['source_module' => 'uni_exp_request', 'document_id' => (int) $c['request_id'], 'line_key' => '1'];
            if (isset($groups[$requestKey])) {
                $this->control->release($actor, $source + ['amount' => self::rupees($groups[$requestKey]['amount']), 'step_key' => 'clm' . $id]);
            }
            $this->control->close($actor, $source);
            unset($groups[$requestKey]);
        }
        $this->releaseRound($actor, 'uni_exp_claim', $id, $round, $groups);
        if ($c['request_id'] !== null) {
            $this->model->updateRequest((int) $c['request_id'], ['status' => 'closed', 'closed_at' => ($this->now)()]);
        }
        if ($setOff > 0) {
            $this->model->insertAdvanceEvent(['fk_branchID' => $branchId, 'advance_id' => (int) $advance['id'], 'event_type' => 'settled', 'claim_id' => $id, 'amount' => self::rupees($setOff),
                'event_date' => $date, 'created_by' => $actor['id']]);
            $settled = self::dbPaise($advance['settled_amount']) + $setOff;
            $done = $settled + self::dbPaise($advance['returned_amount']) + self::dbPaise($advance['recovered_amount']);
            $this->model->updateAdvance((int) $advance['id'], ['settled_amount' => self::rupees($settled), 'recovery_marked' => self::rupees(min(self::dbPaise($advance['recovery_marked']),
                self::dbPaise($advance['amount']) - $done)), 'status' => $done >= self::dbPaise($advance['amount']) ? 'settled' : 'paid']);
        }
        $this->model->updateClaim($id, ['status' => 'approved', 'workflow_instance_id' => $instanceId, 'posting_id' => $posting['posting_id'], 'approved_at' => ($this->now)(),
            'approved_total' => self::rupees($approved), 'advance_set_off' => self::rupees($setOff), 'payable_amount' => self::rupees($payable)]);
    }

    // ================================================================== files

    /** {kind, claim_line_no?} + multipart "file". $owner: request | claim. */
    public function addFile(array $actor, string $owner, int $id, array $input, ?array $file): array
    {
        $this->assertReady($actor);
        $doc = $owner === 'request' ? $this->requireRequest($actor, $id, true) : $this->requireClaim($actor, $id, true);
        if (in_array($doc['status'], ['cancelled', 'rejected'], true)) {
            throw UniversityException::conflict('This ' . $owner . ' is ' . $doc['status'] . '.', 'INVALID_STATUS');
        }
        if ($owner === 'claim' && isset($input['claim_line_no']) && $input['claim_line_no'] !== '') {
            $nos = array_map('intval', array_column($this->model->claimLines($id), 'line_no'));
            if (!in_array((int) $input['claim_line_no'], $nos, true)) {
                throw UniversityException::validation(['claim_line_no' => 'Line number of this claim.']);
            }
        }
        $fileId = $this->storeFile($actor, $owner . '_id', $id, $owner === 'request' ? 'exr/' . $id : 'clm/' . $id, $input, $file, self::FILE_KINDS);
        $this->log($actor, 'CREATE', $fileId, [], ['owner' => $owner, 'id' => $id, 'kind' => $input['kind'] ?? 'other'], 'Expense file added');

        return self::presentFile($this->model->expFile($actor['branch_id'], $fileId));
    }

    /** @return array{content:string, name:string, mime:string} */
    public function downloadFile(array $actor, int $fileId): array
    {
        $this->assertReady($actor);
        $f = $this->model->expFile($actor['branch_id'], $fileId);
        if ($f === null || $f['bill_id'] !== null) {
            throw UniversityException::notFound('File not found.');
        }
        $f['request_id'] !== null ? $this->requireRequest($actor, (int) $f['request_id']) : $this->requireClaim($actor, (int) $f['claim_id']);

        return ['content' => $this->readFile($f['file_path'], $f['sha256']), 'name' => $f['original_name'], 'mime' => $f['mime_type']];
    }

    // ================================================================ private

    private function needWorkflow(): void
    {
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
    }

    private function listFilters(array $actor, array $filters): array
    {
        $where = [];
        foreach (['status', 'q'] as $key) {
            if (is_string($filters[$key] ?? null) && trim($filters[$key]) !== '') {
                $where[$key] = mb_substr(trim($filters[$key]), 0, 60);
            }
        }
        if (($v = self::id($filters['staff_id'] ?? null)) !== null) {
            $where['staff_id'] = $v;
        }
        if (self::bool($filters['mine'] ?? false) && self::staffOf($actor) !== null) {
            $where['staff_id'] = self::staffOf($actor);
        }

        return $where;
    }

    private function requireRequest(array $actor, int $id, bool $edit = false): array
    {
        $r = $id > 0 ? $this->model->request($actor['branch_id'], $id) : null;
        if ($r === null || !$this->canSee($actor, $r)) {
            throw UniversityException::notFound('Request not found.');
        }
        if ($edit && !$this->canEdit($actor, $r)) {
            throw new UniversityException(403, 'Only the claimant, who raised it or the finance office can do this.', 'FORBIDDEN');
        }

        return $r;
    }

    private function requireClaim(array $actor, int $id, bool $edit = false): array
    {
        $c = $id > 0 ? $this->model->claim($actor['branch_id'], $id) : null;
        if ($c === null || !$this->canSee($actor, $c)) {
            throw UniversityException::notFound('Claim not found.');
        }
        if ($edit && !$this->canEdit($actor, $c)) {
            throw new UniversityException(403, 'Only the claimant, who raised it or the finance office can do this.', 'FORBIDDEN');
        }

        return $c;
    }

    private function requestFields(int $branchId, int $unitId, array $input, ?array $current): array
    {
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $errors = [];
        $row = ['purpose_kind' => $pick('purpose_kind'), 'purpose' => $this->text($pick('purpose'), 500, 'purpose', $errors, true, 'Purpose'),
            'place' => $this->text($pick('place'), 150, 'place', $errors, false, 'Place'), 'start_date' => $this->date($pick('start_date'), 'start_date', $errors, true, 'Start date'),
            'end_date' => $this->date($pick('end_date'), 'end_date', $errors, true, 'End date')];
        if (!in_array($row['purpose_kind'], self::PURPOSES, true)) {
            $errors['purpose_kind'] = 'Purpose: ' . implode(', ', self::PURPOSES) . '.';
        }
        if ($row['start_date'] !== null && $row['end_date'] !== null && $row['end_date'] < $row['start_date']) {
            $errors['end_date'] = 'The end date cannot be before the start date.';
        }
        $estimate = $this->amountIn($pick('estimated_amount'), 'estimated_amount', $errors, false, 'Estimated amount');
        $advance = self::moneyOrZero($pick('advance_amount'));
        if ($advance === null) {
            $errors['advance_amount'] = 'Advance: 0 or more, with up to 2 decimals.';
        }
        $pct = self::paise($this->expSettingsRow($branchId)['advance_max_pct']);
        if ($estimate !== null && $advance !== null && $advance > self::mulDiv($estimate, $pct, 10000)) {
            $errors['advance_amount'] = 'An advance can be at most ' . self::rupees($pct) . ' % of the estimate (' . self::rupees(self::mulDiv($estimate, $pct, 10000)) . ').';
        }
        $tags = $this->lineTags($branchId, $unitId, $pick('budget_head_id'), $pick('fund_id'), $pick('project_id'), $row['start_date'] ?? ($this->today)(), $errors, '');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row + $tags + ['estimated_amount' => self::rupees($estimate), 'advance_amount' => self::rupees($advance)];
    }

    /** ADVANCE_OVERDUE / ADVANCE_LIMIT (M9-Q7). */
    private function assertAdvanceAllowed(int $branchId, int $staffId): void
    {
        $settings = $this->expSettingsRow($branchId);
        $today = ($this->today)();
        $open = $this->model->advances($branchId, ['staff_id' => $staffId, 'advance_kind' => 'purpose', 'statuses' => ['approved', 'paid']]);
        foreach ($open as $a) {
            if ($a['status'] === 'paid' && $a['due_date'] < $today) {
                throw UniversityException::conflict('Advance ' . $a['advance_no'] . ' was due for settlement on ' . $a['due_date'] . '; settle it before asking for a new one.', 'ADVANCE_OVERDUE');
            }
        }
        if (count($open) >= (int) $settings['max_open_advances']) {
            throw UniversityException::conflict('At most ' . $settings['max_open_advances'] . ' open advances per person; settle one first.', 'ADVANCE_LIMIT');
        }
    }

    /** Budget key of the request a claim settles while its commitment is still open, else null. */
    private function requestKey(array $c): ?string
    {
        if ($c['request_id'] === null) {
            return null;
        }
        $r = $this->model->request((int) $c['fk_branchID'], (int) $c['request_id']);
        $commit = $r === null ? null : $this->model->commitmentBySource((int) $c['fk_branchID'], 'uni_exp_request', (int) $r['id'], '1');
        if ($commit === null || !in_array($commit['status'], UniversityBudgetControl::OPEN, true)) {
            return null;
        }

        return 'h' . $r['budget_head_id'] . '.f' . $r['fund_id'];
    }

    /** Raises the request's commitment to the claim's group on its head and fund when the claim asks for more than is still open. */
    private function raiseRequestCommitment(array $actor, array $c, array $groups, string $step): array
    {
        $key = $this->requestKey($c);
        if ($key === null || !isset($groups[$key])) {
            return [];
        }
        $commit = $this->model->commitmentBySource((int) $c['fk_branchID'], 'uni_exp_request', (int) $c['request_id'], '1');
        $open = self::dbPaise($commit['amount']) - self::dbPaise($commit['released']);
        if ($groups[$key]['amount'] <= $open) {
            return [];
        }
        $r = $this->control->adjust($actor, ['source_module' => 'uni_exp_request', 'document_id' => (int) $c['request_id'], 'line_key' => '1',
            'amount' => self::rupees(self::dbPaise($commit['amount']) + $groups[$key]['amount'] - $open), 'step_key' => $step]);

        return $r['warnings'];
    }

    /** Request still approved, imprest active, the spend not too old, bills attached (M9-Q3, Q10). */
    private function checkSendable(int $branchId, array $c, array $lines): void
    {
        if ($c['request_id'] !== null) {
            $r = $this->model->request($branchId, (int) $c['request_id']);
            if ($r['status'] !== 'approved') {
                throw UniversityException::conflict('Request ' . $r['request_no'] . ' is ' . $r['status'] . '.', 'REQUEST_NOT_OPEN');
            }
            if (($other = $this->model->liveClaimOfRequest((int) $r['id'], (int) $c['id'])) !== null) {
                throw UniversityException::conflict('Claim ' . $other['claim_no'] . ' already settles request ' . $r['request_no'] . '.', 'CLAIM_EXISTS');
            }
        }
        if ($c['imprest_id'] !== null && $this->model->imprest($branchId, (int) $c['imprest_id'])['status'] !== 'active') {
            throw UniversityException::conflict('The imprest is not active.', 'IMPREST_NOT_ACTIVE');
        }
        $settings = $this->expSettingsRow($branchId);
        $limit = (new DateTimeImmutable(($this->today)()))->modify('-' . (int) $settings['claim_limit_days'] . ' days')->format('Y-m-d');
        if ($c['late_allowed_by'] === null) {
            foreach ($lines as $l) {
                if ($l['expense_date'] < $limit) {
                    throw UniversityException::conflict('Line ' . $l['line_no'] . ' is for ' . $l['expense_date'] . ', more than ' . $settings['claim_limit_days'] . ' days ago; the finance office must allow a late claim.', 'TIME_BARRED');
                }
            }
        }
        $withFile = array_map('intval', array_filter(array_column($this->model->expFiles('claim_id', (int) $c['id']), 'claim_line_no')));
        $categories = array_column($this->model->categories($branchId), null, 'id');
        $missing = [];
        foreach ($lines as $l) {
            if ($l['line_type'] === 'da' || self::dbPaise($l['amount']) <= self::dbPaise($categories[(int) $l['category_id']]['bill_needed_above']) || in_array((int) $l['line_no'], $withFile, true)) {
                continue;
            }
            $missing[] = (int) $l['line_no'];
        }
        if ($missing !== []) {
            throw new UniversityException(422, 'Attach the bill or ticket of line(s) ' . implode(', ', $missing) . ' (files with claim_line_no).', 'BILL_MISSING',
                array_map(static fn ($n) => ['field' => 'lines.' . $n, 'message' => 'Bill needed.', 'code' => 'BILL_MISSING'], $missing));
        }
    }

    // ------------------------------------------------------------------ build

    /** @return array{claim: array, journeys: list<array>, lines: list<array>} */
    private function build(array $actor, array $input, ?array $current): array
    {
        $branch = $actor['branch_id'];
        $settings = $this->expSettingsRow($branch);
        $today = ($this->today)();
        $errors = [];
        $kind = $current['claim_kind'] ?? ($input['claim_kind'] ?? 'general');
        if (!in_array($kind, self::CLAIM_KINDS, true)) {
            throw UniversityException::validation(['claim_kind' => 'Kind: general, travel or imprest.']);
        }
        $request = null;
        $imprest = null;
        $requestId = $current === null ? self::id($input['request_id'] ?? null) : ($current['request_id'] === null ? null : (int) $current['request_id']);
        if ($kind === 'imprest') {
            $imprestId = $current === null ? self::id($input['imprest_id'] ?? null) : (int) $current['imprest_id'];
            $imprest = $imprestId === null ? null : $this->model->imprest($branch, $imprestId);
            if ($imprest === null || $imprest['status'] !== 'active') {
                throw UniversityException::validation(['imprest_id' => 'Choose an active imprest.']);
            }
            $unit = (int) $imprest['org_unit_id'];
            $staffId = (int) $imprest['custodian_staff_id'];
            if ($current === null && !$this->isFinance($actor) && self::staffOf($actor) !== $staffId) {
                throw new UniversityException(403, 'Only the custodian or the finance office raises a top-up claim of an imprest.', 'FORBIDDEN');
            }
            $requestId = null;
        } elseif ($requestId !== null) {
            $request = $this->model->request($branch, $requestId);
            if ($request === null || ($current === null && $request['status'] !== 'approved')) {
                throw UniversityException::validation(['request_id' => 'Choose an approved request.']);
            }
            $unit = (int) $request['org_unit_id'];
            $staffId = $current === null ? $this->claimantFor($actor, $input['staff_id'] ?? $request['staff_id'], $unit) : (int) $current['staff_id'];
            if ($staffId !== (int) $request['staff_id']) {
                throw UniversityException::validation(['request_id' => 'The request is of another staff member.']);
            }
        } else {
            $unit = $current === null ? $this->activeUnit($branch, $input['org_unit_id'] ?? null, $errors) : (int) $current['org_unit_id'];
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $staffId = $current === null ? $this->claimantFor($actor, $input['staff_id'] ?? null, $unit) : (int) $current['staff_id'];
        }
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? ($request[$key] ?? null));
        $title = $this->text($pick('title') ?? ($request['purpose'] ?? null), 255, 'title', $errors, true, 'Title');
        $header = $this->lineTags($branch, $unit, $pick('budget_head_id'), $pick('fund_id'), $pick('project_id'), $today, $errors, '');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $categories = array_column($this->model->categories($branch), null, 'id');
        $lines = [];
        $journeys = [];
        $flags = [];
        $claimRow = ['claim_kind' => $kind, 'staff_id' => $staffId, 'org_unit_id' => $unit, 'request_id' => $requestId, 'imprest_id' => $imprest === null ? null : (int) $imprest['id'],
            'title' => $title, 'category_id' => null, 'grade_id' => null, 'rule_id' => null, 'free_board' => 0] + $header;
        $exceptClaim = $current === null ? 0 : (int) $current['id'];
        $inClaim = [];
        $makeLine = function (array $l, string $f, bool $guard) use ($branch, $settings, $staffId, $exceptClaim, $categories, $today, &$errors, &$inClaim, &$flags): array {
            $lineFlags = [];
            $amount = $l['amount'];
            $cat = $categories[$l['category_id']] ?? null;
            if ($guard) {
                $cid = (int) $l['category_id'];
                $this->checkCategory($branch, $cat, $amount, $l['expense_date'], $settings, function (string $from, string $to) use ($staffId, $cid, $exceptClaim, &$inClaim): int {
                    return self::dbPaise($this->model->staffCategorySpend($staffId, $cid, $from, $to, $exceptClaim)) + ($inClaim[$cid] ?? 0);
                }, $errors, $f, $lineFlags);
                $inClaim[$cid] = ($inClaim[$cid] ?? 0) + $amount;
            } elseif ($cat === null || $cat['status'] !== 'active') {
                $errors[$f . 'category_id'] = 'Choose an active expense category.';
            }
            if ($l['expense_date'] > $today) {
                $errors[$f . 'expense_date'] = 'The spend cannot be in the future.';
            } elseif ($l['expense_date'] < (new DateTimeImmutable($today))->modify('-' . (int) $settings['claim_warn_days'] . ' days')->format('Y-m-d')) {
                $lineFlags[] = 'old_spend';
            }
            if ($l['entitled_amount'] !== null && $amount > $l['entitled_amount']) {
                $lineFlags[] = 'above_entitlement';
            }
            $flags = array_merge($flags, $lineFlags);
            $approved = $l['entitled_amount'] === null ? $amount : min($amount, $l['entitled_amount']);

            return ['amount' => self::rupees($amount), 'entitled_amount' => $l['entitled_amount'] === null ? null : self::rupees($l['entitled_amount']), 'approved_amount' => self::rupees($approved),
                'flags' => self::flagText($lineFlags)] + $l;
        };
        if ($kind === 'travel') {
            $travel = $this->travelLines($actor, $staffId, $input, $current, $settings, $categories, $errors);
            $claimRow = array_merge($claimRow, $travel['claim']);
            $journeys = $travel['journeys'];
            foreach ($travel['lines'] as $n => $l) {
                $lines[] = $makeLine($l + $header, 'travel.' . $n . '.', false);
            }
        }
        $given = $input['lines'] ?? ($current === null ? [] : null);
        if ($given === null) {
            $given = array_map(static fn ($l) => array_intersect_key($l, array_flip(['category_id', 'expense_date', 'description', 'amount', 'vendor_name', 'vendor_gstin', 'bill_no', 'bill_date',
                'budget_head_id', 'fund_id', 'project_id'])), array_values(array_filter($this->model->claimLines((int) $current['id']), static fn ($l) => $l['line_type'] === 'expense')));
        }
        if (!is_array($given) || count($given) + count($lines) > self::MAX_LINES) {
            throw UniversityException::validation(['lines' => 'Up to ' . self::MAX_LINES . ' lines.']);
        }
        $bills = [];
        foreach (array_values($given) as $n => $l) {
            $f = "lines.$n.";
            if (!is_array($l)) {
                $errors[$f . 'category_id'] = 'Line must be an object.';
                continue;
            }
            $row = $this->expenseLine($branch, $unit, $l, $header, $categories, $f, $errors, $today);
            if ($row === null) {
                continue;
            }
            if ($kind === 'imprest' && self::paise($row['amount']) > self::dbPaise($settings['imprest_bill_limit'])) {
                $errors[$f . 'amount'] = 'A bill above ' . $settings['imprest_bill_limit'] . ' cannot be paid through imprest; raise a claim or a vendor bill.';
            }
            $lines[] = $makeLine(['line_type' => 'expense', 'amount' => self::paise($row['amount']), 'entitled_amount' => null] + $row, $f, true);
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        foreach ($lines as $n => $l) {
            if ($l['vendor_gstin'] === null || $l['bill_no'] === null) {
                continue;
            }
            $k = $l['vendor_gstin'] . '|' . $l['bill_no'] . '|' . $l['bill_date'];
            $dup = isset($bills[$k]) ? 'this claim' : $this->model->duplicateBill($l['vendor_gstin'], $l['bill_no'], $l['bill_date'], $exceptClaim, 0);
            if ($dup !== null) {
                throw new UniversityException(409, 'Bill ' . $l['bill_no'] . ' of ' . $l['vendor_gstin'] . ' is already on ' . $dup . '.', 'DUPLICATE_BILL',
                    [['field' => 'lines.' . $n . '.bill_no', 'message' => 'Already claimed.', 'code' => 'DUPLICATE_BILL']]);
            }
            $bills[$k] = true;
        }
        $claimed = 0;
        $approved = 0;
        foreach ($lines as $n => &$l) {
            $l['line_no'] = $n + 1;
            $claimed += self::paise($l['amount']);
            $approved += self::paise($l['approved_amount']);
        }
        unset($l);
        if ($kind === 'imprest' && $approved > self::dbPaise($imprest['amount'])) {
            throw UniversityException::validation(['lines' => 'A top-up claim cannot be more than the imprest of ' . $imprest['amount'] . '.']);
        }

        return ['claim' => $claimRow + ['claimed_total' => self::rupees($claimed), 'approved_total' => self::rupees($approved), 'advance_set_off' => '0.00', 'payable_amount' => self::rupees($approved),
            'flags' => self::flagText($flags)], 'journeys' => $journeys, 'lines' => $lines];
    }

    /** A general expense line (category, date, amount, bill, tags) as row values (amount in rupees), or null with errors. */
    private function expenseLine(int $branchId, int $unitId, array $l, array $header, array $categories, string $f, array &$errors, string $today): ?array
    {
        $before = count($errors);
        $catId = self::id($l['category_id'] ?? null);
        $cat = $catId === null ? null : ($categories[$catId] ?? null);
        if ($cat === null) {
            $errors[$f . 'category_id'] = 'Choose an expense category.';
        }
        $row = ['category_id' => $catId, 'expense_date' => $this->date($l['expense_date'] ?? null, $f . 'expense_date', $errors, true, 'Date'),
            'description' => $this->text($l['description'] ?? null, 255, $f . 'description', $errors, true, 'Description'), 'city_id' => null, 'units' => null,
            'vendor_name' => $this->text($l['vendor_name'] ?? null, 150, $f . 'vendor_name', $errors, false, 'Vendor'),
            'vendor_gstin' => $this->text(is_string($l['vendor_gstin'] ?? null) ? strtoupper($l['vendor_gstin']) : null, 15, $f . 'vendor_gstin', $errors, false, 'GSTIN'),
            'bill_no' => $this->text($l['bill_no'] ?? null, 40, $f . 'bill_no', $errors, false, 'Bill number'), 'bill_date' => $this->date($l['bill_date'] ?? null, $f . 'bill_date', $errors, false, 'Bill date')];
        if ($row['vendor_gstin'] !== null && !preg_match('/^[0-9]{2}[A-Z0-9]{13}$/', $row['vendor_gstin'])) {
            $errors[$f . 'vendor_gstin'] = 'GSTIN: 15 characters, starting with the state code.';
        }
        $amount = $this->amountIn($l['amount'] ?? null, $f . 'amount', $errors, false, 'Amount');
        $given = array_key_exists('budget_head_id', $l) || array_key_exists('fund_id', $l) || array_key_exists('project_id', $l) || ($cat !== null && $cat['budget_head_id'] !== null);
        $tags = $header;
        if ($given) {
            $tags = $this->lineTags($branchId, $unitId, $l['budget_head_id'] ?? ($cat['budget_head_id'] ?? $header['budget_head_id']), $l['fund_id'] ?? $header['fund_id'],
                array_key_exists('project_id', $l) ? $l['project_id'] : $header['project_id'], $row['expense_date'] ?? $today, $errors, $f);
        }
        if (count($errors) > $before) {
            return null;
        }

        return $row + $tags + ['amount' => self::rupees($amount)];
    }

    /**
     * Fare, stay, local and DA lines of a travel claim from the claimant's grade and the rule in force on the first journey (M9-Q8).
     * @return array{claim: array, journeys: list<array>, lines: list<array>} line amounts in paise
     */
    private function travelLines(array $actor, int $staffId, array $input, ?array $current, array $settings, array $categories, array &$errors): array
    {
        $branch = $actor['branch_id'];
        $catId = self::id(array_key_exists('category_id', $input) ? $input['category_id'] : ($current['category_id'] ?? null));
        $cat = $catId === null ? null : ($categories[$catId] ?? null);
        if ($cat === null || $cat['kind'] !== 'travel' || $cat['status'] !== 'active') {
            throw UniversityException::validation(['category_id' => 'Choose an active travel category for the journeys, stays and daily allowance.']);
        }
        if ($current !== null && !array_key_exists('journeys', $input)) {
            $input += ['journeys' => array_map(static fn ($j) => ['from_place' => $j['from_place'], 'to_place' => $j['to_place'], 'to_city_id' => $j['to_city_id'], 'depart_at' => $j['depart_at'],
                'arrive_at' => $j['arrive_at'], 'mode' => $j['mode'], 'travel_class' => $j['travel_class'], 'fare' => $j['fare'], 'entitled_fare' => $j['entitled_fare'], 'ticket_no' => $j['ticket_no']],
                $this->model->claimJourneys((int) $current['id']))];
            $old = $this->model->claimLines((int) $current['id']);
            $input += ['stays' => array_map(static fn ($l) => ['city_id' => $l['city_id'], 'check_in' => $l['expense_date'], 'nights' => $l['units'], 'amount' => $l['amount'], 'vendor_name' => $l['vendor_name'],
                'vendor_gstin' => $l['vendor_gstin'], 'bill_no' => $l['bill_no'], 'bill_date' => $l['bill_date']], array_values(array_filter($old, static fn ($l) => $l['line_type'] === 'stay'))),
                'locals' => array_map(static fn ($l) => ['city_id' => $l['city_id'], 'date' => $l['expense_date'], 'days' => $l['units'], 'amount' => $l['amount'], 'description' => $l['description']],
                    array_values(array_filter($old, static fn ($l) => $l['line_type'] === 'local')))];
        }
        $freeBoard = self::bool(array_key_exists('free_board', $input) ? $input['free_board'] : ($current['free_board'] ?? 0));
        $staff = $this->model->staffRow($branch, $staffId);
        $gradeId = ctype_digit((string) ($staff['designation'] ?? '')) ? $this->model->gradeOfDesignation($branch, (int) $staff['designation']) : null;
        $gradeId ??= $settings['default_grade_id'] === null ? null : (int) $settings['default_grade_id'];
        if ($gradeId === null) {
            throw UniversityException::conflict('The claimant\'s designation has no travel grade and there is no default grade; the finance office sets it up first.', 'NO_TRAVEL_GRADE');
        }
        $given = $input['journeys'] ?? null;
        if (!is_array($given) || $given === [] || count($given) > 30) {
            throw UniversityException::validation(['journeys' => 'List 1 to 30 journeys.']);
        }
        $cities = array_column($this->model->cities($branch), null, 'id');
        $journeys = [];
        foreach (array_values($given) as $n => $j) {
            $f = "journeys.$n.";
            $j = is_array($j) ? $j : [];
            $row = ['from_place' => $this->text($j['from_place'] ?? null, 100, $f . 'from_place', $errors, true, 'From'), 'to_place' => $this->text($j['to_place'] ?? null, 100, $f . 'to_place', $errors, true, 'To'),
                'to_city_id' => null, 'depart_at' => self::dateTime($j['depart_at'] ?? null), 'arrive_at' => self::dateTime($j['arrive_at'] ?? null), 'mode' => $j['mode'] ?? null,
                'travel_class' => $j['travel_class'] ?? null, 'ticket_no' => $this->text($j['ticket_no'] ?? null, 60, $f . 'ticket_no', $errors, false, 'Ticket')];
            if (($cityId = $j['to_city_id'] ?? null) !== null && $cityId !== '') {
                $row['to_city_id'] = self::id($cityId);
                if ($row['to_city_id'] === null || !isset($cities[$row['to_city_id']])) {
                    $errors[$f . 'to_city_id'] = 'City from the list (or leave empty for a place not on it).';
                }
            }
            if ($row['depart_at'] === null || $row['arrive_at'] === null || $row['arrive_at'] <= $row['depart_at']) {
                $errors[$f . 'arrive_at'] = 'Departure and arrival as YYYY-MM-DD HH:MM, arrival after departure.';
            }
            if (!isset(self::CLASS_RANK[$row['mode']]) || !isset(self::CLASS_RANK[$row['mode']][$row['travel_class']])) {
                $errors[$f . 'travel_class'] = 'Mode air, rail or road with a class of that mode.';
            }
            $fare = self::moneyOrZero($j['fare'] ?? null, null);
            if ($fare === null) {
                $errors[$f . 'fare'] = 'Fare: 0 or more, with up to 2 decimals.';
            }
            $row['fare'] = $fare;
            $row['entitled_fare'] = ($j['entitled_fare'] ?? null) === null || $j['entitled_fare'] === '' ? null : self::paise($j['entitled_fare']);
            $journeys[] = $row;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        usort($journeys, static fn ($a, $b) => $a['depart_at'] <=> $b['depart_at']);
        for ($i = 1; $i < count($journeys); $i++) {
            if ($journeys[$i]['depart_at'] < $journeys[$i - 1]['arrive_at']) {
                throw UniversityException::validation(['journeys' => 'Journeys overlap: one starts before the previous one ends.']);
            }
        }
        $rule = $this->model->ruleInForce($gradeId, substr($journeys[0]['depart_at'], 0, 10));
        if ($rule === null) {
            throw UniversityException::conflict('No TA/DA rule of the claimant\'s grade is in force on ' . substr($journeys[0]['depart_at'], 0, 10) . '.', 'NO_TRAVEL_RULE');
        }
        $rates = $this->model->ruleRates((int) $rule['id']);
        $rate = static fn (?string $class, string $key): int => self::dbPaise(($rates[$class ?? 'other'] ?? $rates['other'] ?? [$key => '0'])[$key]);
        $cityClass = static fn ($cityId) => $cityId === null ? 'other' : $cities[(int) $cityId]['city_class'];
        $lines = [];
        $rows = [];
        foreach ($journeys as $n => $j) {
            $seq = $n + 1;
            $allowed = ['air' => $rule['air_class'] === 'none' ? null : $rule['air_class'], 'rail' => $rule['rail_class'], 'road' => $rule['road_class']][$j['mode']];
            $above = $allowed === null || self::CLASS_RANK[$j['mode']][$j['travel_class']] > self::CLASS_RANK[$j['mode']][$allowed];
            if ($above && ($j['entitled_fare'] === null || $j['entitled_fare'] > $j['fare'])) {
                $errors["journeys.$n.entitled_fare"] = ($allowed === null ? 'Air travel is not allowed for this grade' : 'The grade allows ' . $j['mode'] . ' ' . $allowed)
                    . '; give the fare of the entitled class (up to the fare paid).';
                continue;
            }
            $rows[] = ['seq' => $seq, 'from_place' => $j['from_place'], 'to_place' => $j['to_place'], 'to_city_id' => $j['to_city_id'], 'depart_at' => $j['depart_at'], 'arrive_at' => $j['arrive_at'],
                'mode' => $j['mode'], 'travel_class' => $j['travel_class'], 'entitled_class' => $allowed, 'above_class' => $above ? 1 : 0, 'fare' => self::rupees($j['fare']),
                'entitled_fare' => $above ? self::rupees($j['entitled_fare']) : null, 'ticket_no' => $j['ticket_no']];
            if ($j['fare'] > 0) {
                $lines[] = ['line_type' => 'fare', 'journey_seq' => $seq, 'category_id' => $catId, 'expense_date' => substr($j['depart_at'], 0, 10),
                    'description' => mb_substr($j['from_place'] . ' - ' . $j['to_place'] . ' (' . $j['mode'] . ' ' . $j['travel_class'] . ')', 0, 255), 'city_id' => null, 'units' => null,
                    'vendor_name' => null, 'vendor_gstin' => null, 'bill_no' => $j['ticket_no'], 'bill_date' => null, 'amount' => $j['fare'], 'entitled_amount' => $above ? $j['entitled_fare'] : $j['fare']];
            }
        }
        foreach (['stays' => ['check_in', 'nights', 'hotel_per_night', 'stay'], 'locals' => ['date', 'days', 'local_per_day', 'local']] as $key => [$dateKey, $unitKey, $rateKey, $type]) {
            foreach (is_array($input[$key] ?? null) ? array_values($input[$key]) : [] as $n => $s) {
                $f = "$key.$n.";
                $s = is_array($s) ? $s : [];
                $cityId = ($s['city_id'] ?? null) === null || $s['city_id'] === '' ? null : self::id($s['city_id']);
                if (($s['city_id'] ?? null) !== null && $s['city_id'] !== '' && ($cityId === null || !isset($cities[$cityId]))) {
                    $errors[$f . 'city_id'] = 'City from the list (or leave empty).';
                    continue;
                }
                $units = is_int($s[$unitKey] ?? null) ? $s[$unitKey] : (is_string($s[$unitKey] ?? null) && ctype_digit($s[$unitKey]) ? (int) $s[$unitKey] : 0);
                $date = $this->date($s[$dateKey] ?? null, $f . $dateKey, $errors, true, 'Date');
                $amount = $this->amountIn($s['amount'] ?? null, $f . 'amount', $errors, false, 'Amount');
                if ($units < 1 || $units > 366) {
                    $errors[$f . $unitKey] = ucfirst($unitKey) . ': 1 or more.';
                }
                if ($date === null || $amount === null || $units < 1 || $units > 366) {
                    continue;
                }
                $class = $cityClass($cityId);
                $lines[] = ['line_type' => $type, 'journey_seq' => null, 'category_id' => $catId, 'expense_date' => $date,
                    'description' => mb_substr($type === 'stay' ? 'Stay, ' . $units . ' night(s)' . ($cityId ? ', ' . $cities[$cityId]['name'] : '') : ($this->text($s['description'] ?? null, 200, $f . 'description', $errors, false, 'Description')
                        ?? 'Local travel, ' . $units . ' day(s)'), 0, 255), 'city_id' => $cityId, 'units' => $units,
                    'vendor_name' => $this->text($s['vendor_name'] ?? null, 150, $f . 'vendor_name', $errors, false, 'Vendor'),
                    'vendor_gstin' => $this->text(is_string($s['vendor_gstin'] ?? null) ? strtoupper($s['vendor_gstin']) : null, 15, $f . 'vendor_gstin', $errors, false, 'GSTIN'),
                    'bill_no' => $this->text($s['bill_no'] ?? null, 40, $f . 'bill_no', $errors, false, 'Bill number'), 'bill_date' => $this->date($s['bill_date'] ?? null, $f . 'bill_date', $errors, false, 'Bill date'),
                    'amount' => $amount, 'entitled_amount' => $units * $rate($class, $rateKey)];
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $start = new DateTimeImmutable($rows[0]['depart_at']);
        $end = new DateTimeImmutable($rows[count($rows) - 1]['arrive_at']);
        $minutes = intdiv($end->getTimestamp() - $start->getTimestamp(), 60);
        $days = intdiv($minutes, 1440);
        $rest = $minutes - $days * 1440;
        $stops = count($rows) > 1 ? array_slice($rows, 0, -1) : $rows;
        $daRate = max(array_map(static fn ($j) => $rate($cityClass($j['to_city_id']), 'da_per_day'), $stops));
        $partPct = $rest > 720 ? self::paise($settings['da_pct_over_12h']) : ($rest >= 360 ? self::paise($settings['da_pct_6_12h']) : 0);
        $da = $days * $daRate + self::mulDiv($daRate, $partPct, 10000);
        if ($freeBoard) {
            $da = self::mulDiv($da, 10000 - self::paise($settings['da_board_deduct_pct']), 10000);
        }
        if ($da > 0) {
            $lines[] = ['line_type' => 'da', 'journey_seq' => null, 'category_id' => $catId, 'expense_date' => $end->format('Y-m-d'),
                'description' => 'Daily allowance: ' . $days . ' day(s) ' . intdiv($rest, 60) . ' h at ' . self::rupees($daRate) . ($freeBoard ? ', free board' : ''), 'city_id' => null, 'units' => null,
                'vendor_name' => null, 'vendor_gstin' => null, 'bill_no' => null, 'bill_date' => null, 'amount' => $da, 'entitled_amount' => $da];
        }

        return ['claim' => ['category_id' => $catId, 'grade_id' => $gradeId, 'rule_id' => (int) $rule['id'], 'free_board' => $freeBoard ? 1 : 0], 'journeys' => $rows, 'lines' => $lines];
    }

    private static function dateTime($value): ?string
    {
        if (!is_string($value) || !preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}):(\d{2})(?::\d{2})?$/', trim($value), $m)) {
            return null;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $m[1] . ' ' . $m[2] . ':' . $m[3]);

        return $d && $d->format('Y-m-d H:i') === $m[1] . ' ' . $m[2] . ':' . $m[3] ? $d->format('Y-m-d H:i:00') : null;
    }

    // ---------------------------------------------------------------- present

    private static function flagList(?string $flags): array
    {
        return $flags === null || $flags === '' ? [] : explode(',', $flags);
    }

    private static function presentLine(array $l): array
    {
        return ['line_no' => (int) $l['line_no'], 'line_type' => $l['line_type'], 'category_id' => (int) $l['category_id'], 'category_name' => $l['category_name'] ?? null,
            'expense_date' => $l['expense_date'], 'description' => $l['description'], 'city_id' => $l['city_id'] === null ? null : (int) $l['city_id'], 'units' => $l['units'] === null ? null : (int) $l['units'],
            'vendor_name' => $l['vendor_name'], 'vendor_gstin' => $l['vendor_gstin'], 'bill_no' => $l['bill_no'], 'bill_date' => $l['bill_date'], 'amount' => $l['amount'],
            'entitled_amount' => $l['entitled_amount'], 'approved_amount' => $l['approved_amount'], 'excess_reason' => $l['excess_reason'] ?? null, 'reduction_reason' => $l['reduction_reason'] ?? null,
            'budget_head_id' => (int) $l['budget_head_id'], 'fund_id' => (int) $l['fund_id'], 'project_id' => $l['project_id'] === null ? null : (int) $l['project_id'], 'flags' => self::flagList($l['flags'])];
    }

    private function presentRequest(array $r, bool $detail): array
    {
        $out = ['id' => (int) $r['id'], 'request_no' => $r['request_no'], 'year_code' => $r['year_code'], 'staff_id' => (int) $r['staff_id'], 'staff_name' => $r['staff_name'],
            'raised_by' => (int) $r['raised_by'], 'org_unit_id' => (int) $r['org_unit_id'], 'org_unit_name' => $r['org_unit_name'], 'purpose_kind' => $r['purpose_kind'], 'purpose' => $r['purpose'],
            'place' => $r['place'], 'start_date' => $r['start_date'], 'end_date' => $r['end_date'], 'estimated_amount' => $r['estimated_amount'], 'advance_amount' => $r['advance_amount'],
            'budget_head_id' => (int) $r['budget_head_id'], 'head_code' => $r['head_code'], 'fund_id' => (int) $r['fund_id'], 'fund_code' => $r['fund_code'],
            'project_id' => $r['project_id'] === null ? null : (int) $r['project_id'], 'project_code' => $r['project_code'], 'status' => $r['status'], 'approval_status' => $r['approval_status'],
            'workflow_instance_id' => $r['workflow_instance_id'] === null ? null : (int) $r['workflow_instance_id'], 'approved_at' => $r['approved_at'], 'closed_at' => $r['closed_at'],
            'cancelled_at' => $r['cancelled_at'], 'cancel_reason' => $r['cancel_reason'], 'created_at' => $r['created_at']];
        if ($detail) {
            $a = $this->model->advances((int) $r['fk_branchID'], ['request_id' => (int) $r['id']], 1)[0] ?? null;
            $out['advance'] = $a === null ? null : ['id' => (int) $a['id'], 'advance_no' => $a['advance_no'], 'amount' => $a['amount'], 'status' => $a['status'], 'due_date' => $a['due_date']];
            $c = $this->model->commitmentBySource((int) $r['fk_branchID'], 'uni_exp_request', (int) $r['id'], '1');
            $out['commitment'] = $c === null ? null : ['status' => $c['status'], 'amount' => $c['amount'], 'released' => $c['released']];
            $out['claims'] = array_map(static fn ($c) => ['id' => (int) $c['id'], 'claim_no' => $c['claim_no'], 'status' => $c['status'], 'approved_total' => $c['approved_total']],
                $this->model->claims((int) $r['fk_branchID'], ['request_id' => (int) $r['id']]));
            $out['files'] = array_map(static fn ($f) => self::presentFile($f), $this->model->expFiles('request_id', (int) $r['id']));
        }

        return $out;
    }

    private function presentClaim(array $c, bool $detail): array
    {
        $out = ['id' => (int) $c['id'], 'claim_no' => $c['claim_no'], 'year_code' => $c['year_code'], 'claim_kind' => $c['claim_kind'], 'staff_id' => (int) $c['staff_id'], 'staff_name' => $c['staff_name'],
            'raised_by' => (int) $c['raised_by'], 'org_unit_id' => (int) $c['org_unit_id'], 'org_unit_name' => $c['org_unit_name'], 'request_id' => $c['request_id'] === null ? null : (int) $c['request_id'],
            'request_no' => $c['request_no'], 'imprest_id' => $c['imprest_id'] === null ? null : (int) $c['imprest_id'], 'title' => $c['title'], 'budget_head_id' => (int) $c['budget_head_id'],
            'head_code' => $c['head_code'], 'fund_id' => (int) $c['fund_id'], 'fund_code' => $c['fund_code'], 'project_id' => $c['project_id'] === null ? null : (int) $c['project_id'],
            'project_code' => $c['project_code'], 'category_id' => $c['category_id'] === null ? null : (int) $c['category_id'], 'grade_id' => $c['grade_id'] === null ? null : (int) $c['grade_id'],
            'rule_id' => $c['rule_id'] === null ? null : (int) $c['rule_id'], 'free_board' => (int) $c['free_board'] === 1, 'claimed_total' => $c['claimed_total'], 'approved_total' => $c['approved_total'],
            'advance_set_off' => $c['advance_set_off'], 'payable_amount' => $c['payable_amount'], 'paid_amount' => $c['paid_amount'], 'flags' => self::flagList($c['flags']),
            'late_allowed' => $c['late_allowed_by'] !== null, 'late_reason' => $c['late_reason'], 'status' => $c['status'], 'approval_status' => $c['approval_status'],
            'workflow_instance_id' => $c['workflow_instance_id'] === null ? null : (int) $c['workflow_instance_id'], 'posting_id' => $c['posting_id'] === null ? null : (int) $c['posting_id'],
            'reversal_posting_id' => $c['reversal_posting_id'] === null ? null : (int) $c['reversal_posting_id'], 'approved_at' => $c['approved_at'], 'cancelled_at' => $c['cancelled_at'],
            'cancel_reason' => $c['cancel_reason'], 'created_at' => $c['created_at']];
        if ($detail) {
            $out['journeys'] = array_map(static fn ($j) => ['seq' => (int) $j['seq'], 'from_place' => $j['from_place'], 'to_place' => $j['to_place'], 'to_city_id' => $j['to_city_id'] === null ? null : (int) $j['to_city_id'],
                'to_city_name' => $j['to_city_name'], 'depart_at' => $j['depart_at'], 'arrive_at' => $j['arrive_at'], 'mode' => $j['mode'], 'travel_class' => $j['travel_class'],
                'entitled_class' => $j['entitled_class'], 'above_class' => (int) $j['above_class'] === 1, 'fare' => $j['fare'], 'entitled_fare' => $j['entitled_fare'], 'ticket_no' => $j['ticket_no']],
                $this->model->claimJourneys((int) $c['id']));
            $out['lines'] = array_map(static fn ($l) => self::presentLine($l), $this->model->claimLines((int) $c['id']));
            $out['files'] = array_map(static fn ($f) => self::presentFile($f), $this->model->expFiles('claim_id', (int) $c['id']));
        }

        return $out;
    }

    private function html(int $branchId, array $c): string
    {
        $e = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
        $branch = $this->model->branchRow($branchId) ?? [];
        $rows = '';
        foreach ($this->model->claimLines((int) $c['id']) as $l) {
            $rows .= '<tr><td>' . (int) $l['line_no'] . '</td><td>' . $e($l['expense_date']) . '</td><td>' . $e($l['description']) . '<br><small>' . $e($l['category_name'])
                . ($l['bill_no'] ? ', bill ' . $e($l['bill_no']) : '') . '</small></td><td class="r">' . $e($l['amount']) . '</td><td class="r">' . $e($l['entitled_amount'] ?? '—')
                . '</td><td class="r">' . $e($l['approved_amount']) . ($l['reduction_reason'] || $l['excess_reason'] ? '<br><small>' . $e($l['reduction_reason'] ?? $l['excess_reason']) . '</small>' : '') . '</td></tr>';
        }
        $draft = $c['status'] !== 'approved' ? ' (' . strtoupper($c['status']) . ' — NOT FINAL)' : '';

        return '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#111}h1{font-size:16px;text-align:center;margin:6px 0}'
            . 'table{width:100%;border-collapse:collapse}td,th{border:1px solid #999;padding:4px;vertical-align:top}th{background:#eee}.r{text-align:right}.n td{border:none;padding:2px}</style></head><body>'
            . '<h1>' . $e($branch['branch_name'] ?? '') . '</h1><h1>' . strtoupper($e($c['claim_kind'])) . ' CLAIM' . $draft . '</h1>'
            . '<table class="n"><tr><td><b>No.</b> ' . $e($c['claim_no']) . '<br><b>Claimant</b> ' . $e($c['staff_name']) . '<br><b>Unit</b> ' . $e($c['org_unit_name']) . '</td><td><b>Purpose</b> '
            . $e($c['title']) . ($c['request_no'] ? '<br><b>Request</b> ' . $e($c['request_no']) : '') . '<br><b>Budget</b> ' . $e($c['head_code']) . ' / ' . $e($c['fund_code'])
            . ($c['project_code'] ? ' / ' . $e($c['project_code']) : '') . '</td></tr></table><br>'
            . '<table><tr><th>#</th><th>Date</th><th>Item</th><th>Claimed</th><th>Entitled</th><th>Approved</th></tr>' . $rows
            . '<tr><td colspan="3" class="r"><b>Total (₹)</b></td><td class="r">' . $e($c['claimed_total']) . '</td><td></td><td class="r"><b>' . $e($c['approved_total']) . '</b></td></tr>'
            . '<tr><td colspan="5" class="r">Advance set off</td><td class="r">' . $e($c['advance_set_off']) . '</td></tr><tr><td colspan="5" class="r"><b>Payable</b></td><td class="r"><b>'
            . $e($c['payable_amount']) . '</b></td></tr></table><br><br><table class="n"><tr><td>Claimant</td><td style="text-align:right">Finance office</td></tr></table></body></html>';
    }
}
