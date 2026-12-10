<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityTenderSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * University tenders: making, approval, publishing, corrigenda, committee,
 * cancel and retender (module M8c; tenant migration 20261209_017; design
 * docs/university/E5_M8c_Tender_Design.html, M8c-Q1..Q4, Q9, Q10).
 *
 * The purchase office makes a tender from approved, unordered requisition
 * lines of any unit (one tender line per requisition line), with a method
 * that needs a reference and whose band fits the estimate. A limited tender
 * invites at least the minimum number of approved vendors, a single tender
 * exactly one; an open tender is published with its CPPP reference, a GeM
 * tender with its GeM bid number. The tender goes through M4 uni_proc_tender
 * before it is published. While it is live its requisition lines cannot go on
 * a direct order or be closed (M8a).
 *
 * Before closing, changes to dates, EMD or terms are numbered corrigenda.
 * Cancel and retender return every EMD (money through the M5 adapter); a
 * retender is a new draft copied from the old tender and linked to it.
 *
 * Bids, evaluation and award: UniversityTenderEvaluationService. EMD and
 * performance security: UniversityTenderSecurityService.
 */
class UniversityTenderService
{
    use UniversityTenderSupport;

    public const KINDS = ['limited', 'open', 'single', 'gem'];
    private const MAX_LINES = 200;
    private const MAX_CRITERIA = 30;
    private const MAX_INVITEES = 50;
    private const FILE_KINDS = ['notice', 'terms', 'specification', 'corrigendum', 'bid', 'extension', 'gem_contract', 'other'];
    /** Fields a corrigendum may change. */
    private const CORRIGIBLE = ['closing_at', 'opening_at', 'prebid_at', 'emd_amount', 'bid_declaration_allowed', 'performance_security_pct', 'bid_validity_days', 'terms'];

    private string $auditModule = 'UniversityTender';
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

    /** @return array<string, callable> listener for uni_proc_tender */
    public static function workflowListeners($model, ?callable $now = null): array
    {
        return [
            'uni_proc_tender' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $now): void {
                (new self($model, null, null, null, null, null, $now))->decideTender($branchId, $id, $status, $instanceId);
            },
        ];
    }

    // --------------------------------------------------------------- settings

    public function settings(array $actor): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);

        return $this->tenderSettings($actor['branch_id']);
    }

    /** {tender_min_invitees?, tender_min_members?, tender_min_bids_open?, tender_min_bids_limited?, tender_ps_pct?} purchase office. */
    public function saveSettings(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $errors = [];
        $row = [];
        foreach (['tender_min_invitees' => [1, 20, 'Minimum invitees'], 'tender_min_members' => [1, 15, 'Minimum committee members'], 'tender_min_bids_open' => [1, 20, 'Minimum bids (open)'],
            'tender_min_bids_limited' => [1, 20, 'Minimum bids (limited)']] as $key => [$min, $max, $label]) {
            if (array_key_exists($key, $input)) {
                $v = $input[$key];
                if (!(is_int($v) || (is_string($v) && ctype_digit($v))) || (int) $v < $min || (int) $v > $max) {
                    $errors[$key] = $label . ': ' . $min . ' to ' . $max . '.';
                } else {
                    $row[$key] = (int) $v;
                }
            }
        }
        if (array_key_exists('tender_ps_pct', $input)) {
            $p = self::pct($input['tender_ps_pct'], 10);
            $p === null ? $errors['tender_ps_pct'] = 'Performance security: 0 to 10 %.' : $row['tender_ps_pct'] = self::rupees($p);
        }
        if ($errors !== [] || $row === []) {
            throw UniversityException::validation($errors ?: ['tender_min_members' => 'Send at least one setting.']);
        }
        $old = $this->tenderSettings($actor['branch_id']);
        $this->model->saveSettings($actor['branch_id'], $row + ['updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $actor['branch_id'], $old, $row, 'Tender settings saved');

        return $this->tenderSettings($actor['branch_id']);
    }

    // ------------------------------------------------------------------ reads

    /** Approved, open requisition lines that can go into a tender, with the quantity left. Filters: org_unit_id. */
    public function availableLines(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $where = ['orderable' => true];
        if (($unit = self::id($filters['org_unit_id'] ?? null)) !== null) {
            $where['org_unit_ids'] = [$unit];
        }
        $lines = $this->model->requisitionLines($actor['branch_id'], $where);
        $tendered = $this->model->linesInLiveTenders(array_map(static fn ($l) => (int) $l['id'], $lines));
        $out = [];
        foreach ($lines as $l) {
            if (isset($tendered[(int) $l['id']]) || !in_array($l['commitment_status'], UniversityBudgetControl::OPEN, true)) {
                continue;
            }
            $qty = self::dbMilli($l['quantity']);
            $left = $qty - self::dbMilli($l['ordered_quantity']);
            $out[] = ['requisition_line_id' => (int) $l['id'], 'req_no' => $l['req_no'], 'line_no' => (int) $l['line_no'], 'org_unit_id' => (int) $l['org_unit_id'],
                'org_unit_name' => $l['org_unit_name'], 'line_kind' => $l['line_kind'], 'product_id' => $l['product_id'] === null ? null : (int) $l['product_id'],
                'description' => $l['description'], 'unit_name' => $l['unit_name'], 'quantity_left' => self::qtyText($left),
                'estimate_left' => self::rupees(self::mulDiv(self::dbPaise($l['estimated_amount']), $left, $qty)), 'head_code' => $l['head_code'], 'fund_code' => $l['fund_code']];
        }

        return $out;
    }

    /** Filters: status, tender_kind, year_id, q. Committee members see their tenders. */
    public function tenders(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        foreach (['status', 'tender_kind', 'q'] as $key) {
            if (is_string($filters[$key] ?? null) && trim($filters[$key]) !== '') {
                $where[$key] = mb_substr(trim($filters[$key]), 0, 60);
            }
        }
        if (($y = self::id($filters['year_id'] ?? null)) !== null) {
            $where['year_id'] = $y;
        }
        if (!$this->isPurchase($actor) && !$this->isFinance($actor)) {
            $where['ids'] = $this->model->tendersOfMember((int) $actor['id']) ?: [0];
        }

        return array_map(fn ($t) => $this->present($t, false), $this->model->tenders($actor['branch_id'], $where));
    }

    public function tender(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $t = $this->requireTender($actor['branch_id'], $id);
        $this->assertTenderReader($actor, $t);

        return $this->present($t, true);
    }

    // ------------------------------------------------------------------ write

    /**
     * {title, tender_kind, method_id, bid_system?, evaluation_basis?, tender_date?, estimated_value?, estimate_reason?, emd_amount?, bid_declaration_allowed?,
     *  performance_security_pct?, bid_validity_days?, prebid_at?, closing_at, opening_at, single_reason?, terms?,
     *  lines: [{requisition_line_id, quantity?, gst_credit?, specification?}], invitees?: [vendor ids], criteria?: [{criterion, details?}]}
     */
    public function createTender(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $header = $this->headerFields($branch, $input, null);
        $year = $this->model->yearCovering($branch, $header['tender_date']);
        if ($year === null) {
            throw UniversityException::conflict('No financial year covers ' . $header['tender_date'] . '.', 'NO_FIN_YEAR');
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $header, $input, $year) {
            [$lines, $estimate] = $this->lineFields($branch, $input['lines'] ?? null, 0);
            $row = $this->withEstimate($header, $estimate, $input, null);
            $id = $this->model->insertTender($row + ['fk_branchID' => $branch, 'year_id' => (int) $year['id'], 'created_by' => $actor['id'],
                'tender_no' => $this->nextNumber($branch, (int) $actor['id'], 'proc_tender', $year)]);
            $this->model->replaceTenderLines($id, $lines);
            $this->model->replaceInvitees($id, $this->inviteeIds($branch, $header, $input['invitees'] ?? []), $header['tender_date']);
            $this->model->replaceCriteria($id, $this->criteriaRows($input['criteria'] ?? []));

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], $header, 'Tender created');

        return $this->tender($actor, $id);
    }

    /** Same fields as create while draft or returned; lines / invitees / criteria are replaced when sent. */
    public function updateTender(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $current = $this->requireTender($branch, $id);
        $header = $this->headerFields($branch, $input, $current);
        $year = $this->model->yearCovering($branch, $header['tender_date']);
        if ($year === null || (int) $year['id'] !== (int) $current['year_id']) {
            throw UniversityException::validation(['tender_date' => 'The tender date must stay in financial year ' . $current['year_code'] . '.']);
        }
        $this->model->transaction(function () use ($branch, $id, $header, $input) {
            $t = $this->model->tender($branch, $id, true);
            if (!in_array($t['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned tender can be changed; this one is ' . $t['status'] . '. Use a corrigendum after publishing.', 'INVALID_STATUS');
            }
            $estimate = self::dbPaise($t['lines_estimate']);
            if (array_key_exists('lines', $input)) {
                [$lines, $estimate] = $this->lineFields($branch, $input['lines'], $id);
                $this->model->replaceTenderLines($id, $lines);
            }
            $this->model->updateTender($id, $this->withEstimate($header, $estimate, $input, $t));
            if (array_key_exists('invitees', $input) || $header['tender_kind'] !== $t['tender_kind']) {
                $this->model->replaceInvitees($id, $this->inviteeIds($branch, $header, $input['invitees'] ?? []), $header['tender_date']);
            }
            if (array_key_exists('criteria', $input)) {
                $this->model->replaceCriteria($id, $this->criteriaRows($input['criteria']));
            }
        });
        $this->log($actor, 'UPDATE', $id, [], $header, 'Tender updated');

        return $this->tender($actor, $id);
    }

    /**
     * {stage: opening|technical|financial|all, members: [{staff_id, role: chair|member|convener}]} until the stage is signed (M8c-Q4).
     * At least the minimum members, exactly one convener, at most one chair; the maker of the tender is never the only member.
     */
    public function saveMembers(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $t = $this->requireTender($branch, $id);
        $stage = $input['stage'] ?? null;
        $stages = $stage === 'all' ? self::stagesOf($t) : (in_array($stage, self::stagesOf($t), true) ? [$stage] : null);
        if ($stages === null) {
            throw UniversityException::validation(['stage' => 'Stage: ' . implode(', ', self::stagesOf($t)) . ' or all.']);
        }
        $members = $this->memberRows($branch, $t, $input['members'] ?? null);
        $this->model->transaction(function () use ($actor, $branch, $id, $stages, $members, $stage) {
            $t = $this->model->tender($branch, $id, true);
            if (in_array($t['status'], array_merge(self::$CLOSED_TENDER, ['awarded', 'completed']), true)) {
                throw UniversityException::conflict('This tender is ' . $t['status'] . '.', 'INVALID_STATUS');
            }
            foreach ($stages as $s) {
                if ($t[$s . '_signed_at'] !== null) {
                    if ($stage === 'all') {
                        continue;
                    }
                    throw UniversityException::conflict('The ' . $s . ' stage is already signed; its committee cannot change.', 'STAGE_SIGNED');
                }
                $this->model->saveMembers($id, $s, $members, (int) $actor['id'], ($this->now)());
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['stage' => $stage, 'members' => $members], 'Tender committee saved');

        return $this->tender($actor, $id);
    }

    /** Checks the tender and sends it into uni_proc_tender (or resubmits a returned one). */
    public function submitTender(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $this->model->transaction(function () use ($actor, $branch, $id) {
            $t = $this->requireTender($branch, $id, true);
            if (!in_array($t['status'], ['draft', 'returned'], true)) {
                throw UniversityException::conflict('Only a draft or returned tender can be sent; this one is ' . $t['status'] . '.', 'INVALID_STATUS');
            }
            $this->checkReady($branch, $t);
            if ($t['status'] === 'returned') {
                $this->workflow->resubmit($actor, (int) $t['workflow_instance_id'], ['amount' => $t['estimated_value']]);
            } else {
                $this->workflow->submit($actor, ['document_type' => 'uni_proc_tender', 'document_id' => $id, 'org_unit_id' => $this->rootUnit($branch),
                    'amount' => $t['estimated_value'], 'document_ref' => $t['tender_no']], true);
            }
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'pending'], 'Tender sent for approval');

        return $this->tender($actor, $id);
    }

    /**
     * {publication_ref? (open), publication_date?, gem_bid_no? (GeM), closing_at?, opening_at?, prebid_at?} An approved tender goes out.
     * Dates may be set again at publishing (the approval may have taken time); later changes are corrigenda.
     */
    public function publish(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $row = $this->model->transaction(function () use ($actor, $branch, $id, $input) {
            $t = $this->requireTender($branch, $id, true);
            if ($t['status'] !== 'approved') {
                throw UniversityException::conflict('Only an approved tender can be published; this one is ' . $t['status'] . '.', 'INVALID_STATUS');
            }
            $errors = [];
            $row = ['status' => 'published', 'published_by' => $actor['id'], 'published_at' => ($this->now)()];
            foreach (['closing_at' => 'Closing', 'opening_at' => 'Opening', 'prebid_at' => 'Pre-bid meeting'] as $key => $label) {
                if (array_key_exists($key, $input)) {
                    $row[$key] = $this->dateTime($input[$key], $key, $errors, $key !== 'prebid_at', $label);
                }
            }
            $row['publication_ref'] = $this->text($input['publication_ref'] ?? null, 100, 'publication_ref', $errors, $t['tender_kind'] === 'open', 'CPPP / newspaper reference');
            $row['publication_date'] = $this->date($input['publication_date'] ?? null, 'publication_date', $errors, false, 'Publication date') ?? ($this->today)();
            if ($t['tender_kind'] === 'gem') {
                $row['gem_bid_no'] = $this->text($input['gem_bid_no'] ?? null, 60, 'gem_bid_no', $errors, true, 'GeM bid number');
            }
            $merged = $row + $t;
            if ($errors === []) {
                $this->checkDates($merged, $errors);
                if ($merged['closing_at'] <= ($this->now)()) {
                    $errors['closing_at'] = 'The closing time has passed; give new dates to publish.';
                }
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $this->model->updateTender($id, $row);

            return $row;
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'approved'], $row, 'Tender published');

        return $this->tender($actor, $id);
    }

    /** {reason, issued_on?, closing_at?, opening_at?, prebid_at?, emd_amount?, bid_declaration_allowed?, performance_security_pct?, bid_validity_days?, terms?} before closing (M8c-Q3). */
    public function addCorrigendum(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        $issued = $this->date($input['issued_on'] ?? null, 'issued_on', $errors, false, 'Issued on') ?? ($this->today)();
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $changes = $this->model->transaction(function () use ($actor, $branch, $id, $input, $reason, $issued) {
            $t = $this->requireTender($branch, $id, true);
            if ($t['status'] !== 'published') {
                throw UniversityException::conflict('Corrigenda are issued for a published tender; this one is ' . $t['status'] . '.', 'INVALID_STATUS');
            }
            if (($this->now)() >= $t['closing_at']) {
                throw UniversityException::conflict('The tender closed at ' . $t['closing_at'] . '; it can no longer be changed.', 'TENDER_CLOSED');
            }
            $errors = [];
            $new = [];
            foreach (['closing_at' => 'Closing', 'opening_at' => 'Opening', 'prebid_at' => 'Pre-bid meeting'] as $key => $label) {
                if (array_key_exists($key, $input)) {
                    $new[$key] = $this->dateTime($input[$key], $key, $errors, $key !== 'prebid_at', $label);
                }
            }
            if (array_key_exists('emd_amount', $input)) {
                $new['emd_amount'] = ($p = self::moneyOrZero($input['emd_amount'])) === null ? null : self::rupees($p);
                if ($p === null || ($t['tender_kind'] === 'gem' && $p > 0)) {
                    $errors['emd_amount'] = $t['tender_kind'] === 'gem' ? 'GeM holds the EMD; leave it 0.' : 'EMD: 0 or more, with up to 2 decimals.';
                }
            }
            if (array_key_exists('performance_security_pct', $input)) {
                $p = self::pct($input['performance_security_pct'], 10);
                $p === null ? $errors['performance_security_pct'] = 'Performance security: 0 to 10 %.' : $new['performance_security_pct'] = self::rupees($p);
            }
            if (array_key_exists('bid_validity_days', $input)) {
                $v = $input['bid_validity_days'];
                (is_int($v) || (is_string($v) && ctype_digit($v))) && (int) $v >= 1 && (int) $v <= 365 ? $new['bid_validity_days'] = (int) $v : $errors['bid_validity_days'] = 'Bid validity: 1 to 365 days.';
            }
            if (array_key_exists('bid_declaration_allowed', $input)) {
                $new['bid_declaration_allowed'] = self::bool($input['bid_declaration_allowed']);
            }
            if (array_key_exists('terms', $input)) {
                $new['terms'] = $this->text($input['terms'], 4000, 'terms', $errors, false, 'Terms');
            }
            $diff = [];
            foreach ($new as $key => $value) {
                if ((string) $value !== (string) $t[$key]) {
                    $diff[$key] = ['old' => $t[$key], 'new' => $value];
                }
            }
            if ($errors === [] && $diff === []) {
                $errors['reason'] = 'Change at least one of ' . implode(', ', self::CORRIGIBLE) . '.';
            }
            if ($errors === []) {
                $this->checkDates($new + $t, $errors);
                if (isset($new['closing_at']) && $new['closing_at'] <= ($this->now)()) {
                    $errors['closing_at'] = 'The new closing time must be in the future.';
                }
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $this->model->updateTender($id, array_intersect_key($new, $diff));
            $this->model->insertCorrigendum(['tender_id' => $id, 'issued_on' => $issued, 'reason' => $reason, 'changes' => json_encode($diff), 'created_by' => $actor['id'],
                'created_at' => ($this->now)()]);

            return $diff;
        });
        $this->log($actor, 'UPDATE', $id, [], ['corrigendum' => $changes, 'reason' => $reason], 'Tender corrigendum issued');

        return $this->tender($actor, $id);
    }

    /** {reason, bank_role? (when EMD money is held), date?} Any time before an order is made from the award (M8c-Q9). */
    public function cancelTender(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        [$reason, $date] = $this->closeInput($input);
        $returned = $this->model->transaction(function () use ($actor, $branch, $id, $input, $reason, $date) {
            $t = $this->lockClosable($branch, $id, 'cancelled');
            $role = $this->refundRole($branch, $t, $input['bank_role'] ?? null, $date);
            $returned = $this->returnAllSecurities($actor, $t, $role, $date, 'Tender cancelled: ' . $reason);
            $this->model->updateAwards($id, ['recommended', 'returned', 'approved'], ['status' => 'cancelled']);
            $this->model->updateTender($id, ['status' => 'cancelled', 'closed_by' => $actor['id'], 'closed_at' => ($this->now)(), 'close_reason' => $reason]);

            return $returned;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'cancelled', 'reason' => $reason, 'securities_returned' => $returned], 'Tender cancelled');

        return $this->tender($actor, $id);
    }

    /**
     * {reason, closing_at, opening_at, prebid_at?, tender_date?, bank_role?, date?} After publishing and before the award is approved:
     * the tender is closed as retendered (EMDs returned) and a new draft is copied from it, with lines, invitees, criteria and committee.
     */
    public function retender(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        [$reason, $date] = $this->closeInput($input);
        $newId = $this->model->transaction(function () use ($actor, $branch, $id, $input, $reason, $date) {
            $t = $this->lockClosable($branch, $id, 'retendered');
            if (!in_array($t['status'], ['published', 'opened', 'evaluated', 'recommended'], true)) {
                throw UniversityException::conflict('A tender is retendered after publishing and before its award is approved; this one is ' . $t['status'] . '. Cancel it instead.', 'INVALID_STATUS');
            }
            $errors = [];
            $tenderDate = $this->date($input['tender_date'] ?? null, 'tender_date', $errors, false, 'Tender date') ?? ($this->today)();
            $dates = ['closing_at' => $this->dateTime($input['closing_at'] ?? null, 'closing_at', $errors, true, 'Closing'),
                'opening_at' => $this->dateTime($input['opening_at'] ?? null, 'opening_at', $errors, true, 'Opening'),
                'prebid_at' => $this->dateTime($input['prebid_at'] ?? null, 'prebid_at', $errors, false, 'Pre-bid meeting'), 'tender_date' => $tenderDate];
            if ($errors === []) {
                $this->checkDates($dates, $errors);
            }
            $year = $this->model->yearCovering($branch, $tenderDate);
            if ($year === null) {
                $errors['tender_date'] = 'No financial year covers ' . $tenderDate . '.';
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $role = $this->refundRole($branch, $t, $input['bank_role'] ?? null, $date);
            $this->returnAllSecurities($actor, $t, $role, $date, 'Retendered: ' . $reason);
            $this->model->updateAwards($id, ['recommended', 'returned'], ['status' => 'cancelled']);
            $this->model->updateTender($id, ['status' => 'retendered', 'closed_by' => $actor['id'], 'closed_at' => ($this->now)(), 'close_reason' => $reason]);
            $method = $this->model->methodInForce($branch, $t['method_code'], $tenderDate);
            $copy = array_intersect_key($t, array_flip(['title', 'tender_kind', 'bid_system', 'evaluation_basis', 'lines_estimate', 'estimated_value', 'estimate_reason', 'emd_amount',
                'bid_declaration_allowed', 'performance_security_pct', 'bid_validity_days', 'single_reason', 'terms']));
            $newId = $this->model->insertTender($copy + $dates + ['fk_branchID' => $branch, 'year_id' => (int) $year['id'], 'method_id' => $method === null ? (int) $t['method_id'] : (int) $method['id'],
                'previous_tender_id' => $id, 'created_by' => $actor['id'], 'tender_no' => $this->nextNumber($branch, (int) $actor['id'], 'proc_tender', $year)]);
            $this->model->replaceTenderLines($newId, array_map(static fn ($l) => array_intersect_key($l, array_flip(['line_no', 'requisition_line_id', 'line_kind', 'product_id', 'description',
                'unit_name', 'hsn_sac', 'item_class', 'specification', 'quantity', 'estimated_amount', 'gst_credit'])), $this->model->tenderLines($id)));
            $this->model->replaceInvitees($newId, array_map(static fn ($i) => (int) $i['vendor_id'], $this->model->invitees($id)), $tenderDate);
            $this->model->replaceCriteria($newId, array_map(static fn ($c) => ['sort_order' => (int) $c['sort_order'], 'criterion' => $c['criterion'], 'details' => $c['details']], $this->model->criteria($id)));
            foreach (self::stagesOf($t) as $stage) {
                $members = array_map(static fn ($m) => ['staff_id' => (int) $m['staff_id'], 'member_role' => $m['member_role']], array_filter($this->model->members($id, $stage), static fn ($m) => (int) $m['has_interest'] !== 1));
                if ($members !== []) {
                    $this->model->saveMembers($newId, $stage, $members, (int) $actor['id'], ($this->now)());
                }
            }

            return $newId;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'retendered', 'reason' => $reason, 'new_tender_id' => $newId], 'Tender retendered');
        $this->log($actor, 'CREATE', $newId, [], ['previous_tender_id' => $id], 'Tender created as retender');

        return $this->tender($actor, $newId);
    }

    // ------------------------------------------------------------------ files

    /** Multipart file + kind (notice | terms | specification | corrigendum [corrigendum_id] | bid / extension [bid_id] | gem_contract | other). */
    public function uploadFile(array $actor, int $id, array $input, ?array $file): array
    {
        $this->assertReady($actor);
        $this->assertPurchase($actor);
        $branch = $actor['branch_id'];
        $t = $this->requireTender($branch, $id);
        $kind = in_array($input['kind'] ?? null, self::FILE_KINDS, true) ? $input['kind'] : null;
        if ($kind === null) {
            throw UniversityException::validation(['kind' => 'Kind: ' . implode(', ', self::FILE_KINDS) . '.']);
        }
        $bidId = self::id($input['bid_id'] ?? null);
        if (in_array($kind, ['bid', 'extension'], true) && ($bidId === null || $this->model->bid($id, $bidId) === null)) {
            throw UniversityException::validation(['bid_id' => 'Choose the bid of this tender the file belongs to.']);
        }
        $corrigendumId = self::id($input['corrigendum_id'] ?? null);
        if ($kind === 'corrigendum' && ($corrigendumId === null || $this->model->corrigendum($id, $corrigendumId) === null)) {
            throw UniversityException::validation(['corrigendum_id' => 'Choose the corrigendum of this tender the file belongs to.']);
        }
        if ($kind === 'gem_contract' && $t['tender_kind'] !== 'gem') {
            throw UniversityException::validation(['kind' => 'A GeM contract belongs to a GeM tender.']);
        }
        $upload = $this->readUpload($file);
        $path = $this->writeFile($branch, 'tnd/' . $id, $upload['content']);
        $fileId = $this->model->insertFile(['fk_branchID' => $branch, 'tender_id' => $id, 'bid_id' => $bidId !== null && $this->model->bid($id, $bidId) !== null ? $bidId : null,
            'corrigendum_id' => $kind === 'corrigendum' ? $corrigendumId : null, 'kind' => $kind, 'original_name' => $upload['name'], 'file_path' => $path, 'mime_type' => $upload['mime'],
            'size_bytes' => strlen($upload['content']), 'sha256' => hash('sha256', $upload['content']), 'uploaded_by' => $actor['id'], 'uploaded_at' => ($this->now)()]);
        if ($kind === 'gem_contract' && is_string($input['gem_contract_no'] ?? null) && trim($input['gem_contract_no']) !== '') {
            $this->model->updateTender($id, ['gem_contract_no' => mb_substr(trim($input['gem_contract_no']), 0, 60)]);
        }
        $this->log($actor, 'CREATE', $id, [], ['file_id' => $fileId, 'kind' => $kind, 'name' => $upload['name']], 'Tender file uploaded');

        return $this->presentFile($this->model->file($branch, $fileId));
    }

    /** @return array{content:string, name:string, mime:string} */
    public function downloadFile(array $actor, int $id, int $fileId): array
    {
        $this->assertReady($actor);
        $t = $this->requireTender($actor['branch_id'], $id);
        $this->assertTenderReader($actor, $t);
        $f = $this->model->file($actor['branch_id'], $fileId);
        if ($f === null || (int) $f['tender_id'] !== $id) {
            throw UniversityException::notFound('File not found.');
        }

        return ['content' => $this->readFile($f['file_path'], $f['sha256']), 'name' => $f['original_name'], 'mime' => $f['mime_type']];
    }

    /** @return array{filename:string, pdf:string} Notice inviting tender, with its corrigenda (DRAFT until published). */
    public function noticePdf(array $actor, int $id): array
    {
        $this->assertReady($actor);
        if ($this->pdf === null) {
            throw new RuntimeException('PDF rendering is not configured.');
        }
        $t = $this->requireTender($actor['branch_id'], $id);
        $this->assertTenderReader($actor, $t);
        $e = static fn ($v) => self::esc($v);
        $rows = '';
        foreach ($this->model->tenderLines($id) as $l) {
            $rows .= '<tr><td>' . (int) $l['line_no'] . '</td><td>' . $e($l['description']) . ($l['specification'] ? '<br><small>' . nl2br($e($l['specification'])) . '</small>' : '')
                . '</td><td class="r">' . $e($l['quantity']) . ' ' . $e($l['unit_name']) . '</td></tr>';
        }
        $criteria = '';
        foreach ($this->model->criteria($id) as $c) {
            $criteria .= '<tr><td>' . (int) $c['sort_order'] . '</td><td>' . $e($c['criterion']) . ($c['details'] ? '<br><small>' . $e($c['details']) . '</small>' : '') . '</td></tr>';
        }
        $corr = '';
        foreach ($this->model->corrigenda($id) as $c) {
            $list = [];
            foreach (json_decode((string) $c['changes'], true) ?: [] as $field => $ch) {
                $list[] = $e($field) . ': ' . $e($ch['old']) . ' → ' . $e($ch['new']);
            }
            $corr .= '<tr><td>' . (int) $c['corrigendum_no'] . '</td><td>' . $e($c['issued_on']) . '</td><td>' . implode('<br>', $list) . '<br><small>' . $e($c['reason']) . '</small></td></tr>';
        }
        $draft = in_array($t['status'], ['draft', 'pending', 'returned', 'approved', 'rejected'], true);
        $kind = ['limited' => 'Limited tender', 'open' => 'Open tender', 'single' => 'Single tender', 'gem' => 'GeM bid'][$t['tender_kind']];
        $body = '<table class="n"><tr><td><b>Tender No.</b> ' . $e($t['tender_no']) . '<br><b>Date</b> ' . $e($t['tender_date']) . '<br><b>Type</b> ' . $kind . ', '
            . ($t['bid_system'] === 'two' ? 'two cover (technical and financial)' : 'single cover') . ', ' . ($t['evaluation_basis'] === 'item' ? 'item-wise' : 'overall') . ' evaluation'
            . ($t['publication_ref'] ? '<br><b>CPPP / publication</b> ' . $e($t['publication_ref']) : '') . ($t['gem_bid_no'] ? '<br><b>GeM bid</b> ' . $e($t['gem_bid_no']) : '')
            . '</td><td>' . ($t['prebid_at'] ? '<b>Pre-bid meeting</b> ' . $e($t['prebid_at']) . '<br>' : '') . '<b>Last date for bids</b> ' . $e($t['closing_at']) . '<br><b>Bid opening</b> '
            . $e($t['opening_at']) . '<br><b>EMD</b> ₹' . $e($t['emd_amount']) . ((int) $t['bid_declaration_allowed'] ? ' (bid-securing declaration accepted)' : '') . '<br><b>Bid validity</b> '
            . (int) $t['bid_validity_days'] . ' days<br><b>Performance security</b> ' . $e($t['performance_security_pct']) . ' %</td></tr></table><h2>' . $e($t['title']) . '</h2>'
            . '<table><tr><th>#</th><th>Item and specification</th><th>Quantity</th></tr>' . $rows . '</table>'
            . ($criteria !== '' ? '<h2>Eligibility and technical criteria</h2><table><tr><th>#</th><th>Criterion</th></tr>' . $criteria . '</table>' : '')
            . ($t['terms'] ? '<h2>Terms and conditions</h2><div>' . nl2br($e($t['terms'])) . '</div>' : '')
            . ($corr !== '' ? '<h2>Corrigenda</h2><table><tr><th>#</th><th>Issued</th><th>Change</th></tr>' . $corr . '</table>' : '')
            . '<br><br><div style="text-align:right">Purchase Officer</div>';
        $html = $this->pdfPage($actor['branch_id'], 'NOTICE INVITING TENDER' . ($draft ? ' (DRAFT — NOT VALID)' : ''), $body);

        return ['filename' => preg_replace('/[^A-Za-z0-9_-]+/', '-', $t['tender_no']) . '-NIT.pdf', 'pdf' => $this->pdf->render($html)];
    }

    // ----------------------------------------------------------------- reports

    /** Tender register: every tender with bids, L1, award and orders. Filters: status, year_id. */
    public function register(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertPayablesReader($actor);
        $where = [];
        if (is_string($filters['status'] ?? null) && $filters['status'] !== '') {
            $where['status'] = $filters['status'];
        }
        if (($y = self::id($filters['year_id'] ?? null)) !== null) {
            $where['year_id'] = $y;
        }
        $out = [];
        foreach ($this->model->tenders($actor['branch_id'], $where) as $t) {
            $bids = $this->model->bids((int) $t['id']);
            $l1 = array_values(array_filter($bids, static fn ($b) => (int) $b['overall_rank'] === 1));
            $awards = $this->model->awards((int) $t['id'], ['pending', 'approved', 'recommended', 'returned']);
            $out[] = ['id' => (int) $t['id'], 'tender_no' => $t['tender_no'], 'title' => $t['title'], 'tender_kind' => $t['tender_kind'], 'method_code' => $t['method_code'],
                'tender_date' => $t['tender_date'], 'closing_at' => $t['closing_at'], 'estimated_value' => $t['estimated_value'], 'status' => $t['status'],
                'bids_received' => count($bids), 'bids_valid' => count(array_filter($bids, fn ($b) => self::bidInRace($t, $b))),
                'l1_vendor' => $l1[0]['vendor_name'] ?? null, 'l1_cost' => $l1[0]['cost_total'] ?? null,
                'award_value' => self::rupees(array_sum(array_map(static fn ($a) => self::dbPaise($a['award_value']), $awards))),
                'orders' => array_values(array_filter(array_map(static fn ($a) => $a['po_no'], $awards))), 'previous_tender_no' => $t['previous_tender_no'], 'retender_no' => $t['retender_no']];
        }

        return $out;
    }

    // ---------------------------------------------------------------- listener

    /** Listener body for uni_proc_tender (approval to publish). */
    public function decideTender(int $branchId, int $id, string $status, int $instanceId): void
    {
        $t = $this->model->tender($branchId, $id, true);
        if ($t === null) {
            return;
        }
        $row = ['workflow_instance_id' => $instanceId, 'status' => ['cancelled' => 'draft'][$status] ?? $status];
        if ($status === 'approved') {
            $row['approved_at'] = ($this->now)();
        }
        $this->model->updateTender($id, $row);
    }

    // ----------------------------------------------------------------- private

    private function headerFields(int $branchId, array $input, ?array $current): array
    {
        $errors = [];
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $settings = $this->tenderSettings($branchId);
        $kind = $pick('tender_kind');
        if (!in_array($kind, self::KINDS, true)) {
            $errors['tender_kind'] = 'Kind: ' . implode(', ', self::KINDS) . '.';
        }
        $row = ['title' => $this->text($pick('title'), 255, 'title', $errors, true, 'Title'), 'tender_kind' => $kind,
            'bid_system' => $pick('bid_system') ?? 'single', 'evaluation_basis' => $pick('evaluation_basis') ?? 'overall',
            'tender_date' => $this->date($pick('tender_date') ?? ($this->today)(), 'tender_date', $errors, true, 'Tender date'),
            'prebid_at' => $this->dateTime($pick('prebid_at'), 'prebid_at', $errors, false, 'Pre-bid meeting'),
            'closing_at' => $this->dateTime($pick('closing_at'), 'closing_at', $errors, true, 'Closing'),
            'opening_at' => $this->dateTime($pick('opening_at'), 'opening_at', $errors, true, 'Opening'),
            'single_reason' => $this->text($pick('single_reason'), 500, 'single_reason', $errors, $kind === 'single', 'Reason for a single tender'),
            'terms' => $this->text($pick('terms'), 4000, 'terms', $errors, false, 'Terms'), 'bid_declaration_allowed' => self::bool($pick('bid_declaration_allowed'))];
        if (!in_array($row['bid_system'], ['single', 'two'], true)) {
            $errors['bid_system'] = 'Bid system: single (one cover) or two (technical and financial).';
        }
        if (!in_array($row['evaluation_basis'], ['overall', 'item'], true)) {
            $errors['evaluation_basis'] = 'Evaluation basis: overall or item.';
        }
        $method = self::id($pick('method_id'));
        $m = $method === null ? null : $this->model->method($branchId, $method);
        if ($m === null || (int) $m['needs_reference'] !== 1 || $m['status'] !== 'active') {
            $errors['method_id'] = 'Choose an active method that needs a tender / GeM reference (e.g. LIMITED_TENDER, OPEN_TENDER, GEM).';
        }
        $row['method_id'] = $method;
        $emd = self::moneyOrZero($pick('emd_amount'));
        if ($emd === null || ($kind === 'gem' && $emd > 0)) {
            $errors['emd_amount'] = $kind === 'gem' ? 'GeM holds the EMD; leave it 0.' : 'EMD: 0 or more, with up to 2 decimals.';
        }
        $row['emd_amount'] = self::rupees((int) $emd);
        $ps = $pick('performance_security_pct');
        $psValue = $ps === null || $ps === '' ? self::paise($settings['tender_ps_pct']) : self::pct($ps, 10);
        if ($psValue === null) {
            $errors['performance_security_pct'] = 'Performance security: 0 to 10 %.';
        }
        $row['performance_security_pct'] = self::rupees((int) $psValue);
        $validity = $pick('bid_validity_days') ?? 90;
        if (!(is_int($validity) || (is_string($validity) && ctype_digit($validity))) || (int) $validity < 1 || (int) $validity > 365) {
            $errors['bid_validity_days'] = 'Bid validity: 1 to 365 days.';
        }
        $row['bid_validity_days'] = (int) $validity;
        if ($errors === []) {
            $this->checkDates($row, $errors);
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    /** Opening on or after closing, pre-bid before closing, tender date not after the closing day. */
    private function checkDates(array $r, array &$errors): void
    {
        if ($r['opening_at'] < $r['closing_at']) {
            $errors['opening_at'] = 'Bid opening must be at or after the closing time.';
        }
        if (($r['prebid_at'] ?? null) !== null && $r['prebid_at'] >= $r['closing_at']) {
            $errors['prebid_at'] = 'The pre-bid meeting must be before the closing time.';
        }
        if (isset($r['tender_date']) && $r['tender_date'] > substr($r['closing_at'], 0, 10)) {
            $errors['closing_at'] = 'The closing time must be on or after the tender date.';
        }
    }

    /** Estimate: from the lines unless another value is given with a reason. */
    private function withEstimate(array $header, int $linesEstimate, array $input, ?array $current): array
    {
        $errors = [];
        $value = array_key_exists('estimated_value', $input) ? $input['estimated_value'] : null;
        $estimate = $value === null || $value === '' ? ($current !== null && $current['estimate_reason'] !== null && !array_key_exists('lines', $input) ? self::dbPaise($current['estimated_value']) : $linesEstimate)
            : self::paise($value);
        $reason = array_key_exists('estimate_reason', $input) ? $this->text($input['estimate_reason'], 500, 'estimate_reason', $errors, false, 'Estimate reason') : ($current['estimate_reason'] ?? null);
        if ($estimate === null) {
            $errors['estimated_value'] = 'Estimate: 0 or more, with up to 2 decimals.';
        } elseif ($estimate !== $linesEstimate && $reason === null) {
            $errors['estimate_reason'] = 'The estimate differs from the requisition lines (' . self::rupees($linesEstimate) . '); give the reason.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $header + ['lines_estimate' => self::rupees($linesEstimate), 'estimated_value' => self::rupees((int) $estimate), 'estimate_reason' => $estimate === $linesEstimate ? null : $reason];
    }

    /**
     * Tender lines from locked requisition lines: approved, open, budget set aside, not in another live tender, quantity within what is not on live orders.
     * @return array{0: list<array>, 1: int} lines and the estimate (paise)
     */
    private function lineFields(int $branchId, $value, int $tenderId): array
    {
        if (!is_array($value) || $value === [] || count($value) > self::MAX_LINES) {
            throw UniversityException::validation(['lines' => 'Send 1 to ' . self::MAX_LINES . ' lines.']);
        }
        $value = array_values($value);
        $ids = array_values(array_filter(array_map(static fn ($l) => is_array($l) ? self::id($l['requisition_line_id'] ?? null) : null, $value)));
        $reqLines = $this->model->lockRequisitionLines($branchId, $ids);
        $live = $this->model->liveOrderedQuantities(array_keys($reqLines));
        $tendered = $this->model->linesInLiveTenders(array_keys($reqLines), $tenderId);
        $errors = [];
        $lines = [];
        $seen = [];
        $estimate = 0;
        foreach ($value as $i => $line) {
            $f = "lines.$i.";
            $rid = is_array($line) ? self::id($line['requisition_line_id'] ?? null) : null;
            $rl = $rid === null ? null : ($reqLines[$rid] ?? null);
            if ($rl === null) {
                $errors[$f . 'requisition_line_id'] = 'Requisition line not found.';
                continue;
            }
            $name = $rl['req_no'] . ' line ' . $rl['line_no'];
            if (isset($seen[$rid])) {
                $errors[$f . 'requisition_line_id'] = $name . ' is already line ' . ($seen[$rid] + 1) . ' of the tender.';
                continue;
            }
            $seen[$rid] = $i;
            if (!in_array($rl['requisition_status'], ['approved', 'partly_ordered'], true) || $rl['status'] !== 'open') {
                $errors[$f . 'requisition_line_id'] = $name . ' is not an open line of an approved requisition.';
                continue;
            }
            if (!in_array($rl['commitment_status'], UniversityBudgetControl::OPEN, true)) {
                $errors[$f . 'requisition_line_id'] = $name . ' has no budget set aside yet (' . ($rl['commitment_status'] ?? 'none') . ').';
                continue;
            }
            if (isset($tendered[$rid])) {
                $errors[$f . 'requisition_line_id'] = $name . ' is already in tender ' . $tendered[$rid] . '.';
                continue;
            }
            $total = self::dbMilli($rl['quantity']);
            $left = $total - self::dbMilli($live[$rid] ?? '0');
            $q = ($line['quantity'] ?? null) === null || $line['quantity'] === '' ? $left : self::milli($line['quantity']);
            if ($q === null || $q <= 0 || $q > $left) {
                $errors[$f . 'quantity'] = 'Quantity: more than 0 and at most ' . self::qtyText(max(0, $left)) . ' (not yet ordered).';
                continue;
            }
            $amount = self::mulDiv(self::dbPaise($rl['estimated_amount']), $q, $total);
            $estimate += $amount;
            $lines[] = ['line_no' => count($lines) + 1, 'requisition_line_id' => $rid, 'line_kind' => $rl['line_kind'], 'product_id' => $rl['product_id'] === null ? null : (int) $rl['product_id'],
                'description' => $rl['description'], 'unit_name' => $rl['unit_name'], 'hsn_sac' => $rl['hsn_sac'], 'item_class' => $rl['item_class'],
                'specification' => $this->text($line['specification'] ?? $rl['specification'], 2000, $f . 'specification', $errors, false, 'Specification'),
                'quantity' => self::qtyText($q), 'estimated_amount' => self::rupees($amount), 'gst_credit' => self::bool($line['gst_credit'] ?? false)];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$lines, $estimate];
    }

    /** Invitees of a limited / single tender: approved M7 vendors, not blacklisted on the tender date. */
    private function inviteeIds(int $branchId, array $header, $value): array
    {
        $ids = is_array($value) ? array_values(array_unique(array_filter(array_map(static fn ($v) => self::id($v), $value)))) : [];
        if (!in_array($header['tender_kind'], ['limited', 'single'], true)) {
            if ($ids !== []) {
                throw UniversityException::validation(['invitees' => 'Only limited and single tenders invite vendors; an open or GeM tender is published.']);
            }

            return [];
        }
        if (count($ids) > self::MAX_INVITEES || (is_array($value) && count($ids) !== count($value))) {
            throw UniversityException::validation(['invitees' => 'Send up to ' . self::MAX_INVITEES . ' different vendor ids.']);
        }
        $errors = [];
        foreach ($ids as $i => $vendorId) {
            if (($problem = $this->vendorProblem($branchId, $vendorId, $header['tender_date'])) !== null) {
                $errors["invitees.$i"] = $problem;
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $ids;
    }

    private function criteriaRows($value): array
    {
        if (!is_array($value) || count($value) > self::MAX_CRITERIA) {
            throw UniversityException::validation(['criteria' => 'Send a list of up to ' . self::MAX_CRITERIA . ' criteria.']);
        }
        $errors = [];
        $rows = [];
        foreach (array_values($value) as $i => $c) {
            $c = is_array($c) ? $c : ['criterion' => $c];
            $rows[] = ['sort_order' => $i + 1, 'criterion' => $this->text($c['criterion'] ?? null, 255, "criteria.$i.criterion", $errors, true, 'Criterion'),
                'details' => $this->text($c['details'] ?? null, 1000, "criteria.$i.details", $errors, false, 'Details')];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $rows;
    }

    private function memberRows(int $branchId, array $t, $value): array
    {
        $min = (int) $this->tenderSettings($branchId)['tender_min_members'];
        if (!is_array($value) || count($value) < $min || count($value) > 15) {
            throw UniversityException::validation(['members' => 'Name ' . $min . ' to 15 committee members.']);
        }
        $errors = [];
        $rows = [];
        foreach (array_values($value) as $i => $m) {
            $staff = is_array($m) ? self::id($m['staff_id'] ?? null) : null;
            $role = is_array($m) ? ($m['role'] ?? 'member') : null;
            if ($staff === null || !$this->model->staffExists($staff)) {
                $errors["members.$i.staff_id"] = 'Staff not found.';
            } elseif (isset($rows[$staff])) {
                $errors["members.$i.staff_id"] = 'Each member once.';
            }
            if (!in_array($role, ['chair', 'member', 'convener'], true)) {
                $errors["members.$i.role"] = 'Role: chair, member or convener.';
            }
            if ($staff !== null) {
                $rows[$staff] = ['staff_id' => $staff, 'member_role' => $role];
            }
        }
        $roles = array_count_values(array_column($rows, 'member_role'));
        if (($roles['convener'] ?? 0) !== 1) {
            $errors['members'] = 'Name exactly one convener (who records the stage).';
        } elseif (($roles['chair'] ?? 0) > 1) {
            $errors['members'] = 'Name at most one chair.';
        }
        if (array_keys($rows) === [(int) $t['created_by']]) {
            $errors['members'] = 'The person who made the tender cannot be the only member.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return array_values($rows);
    }

    /** Before sending: method in force and fits the estimate, invitees, requisition lines still free, closing in the future. */
    private function checkReady(int $branchId, array $t): void
    {
        $lines = $this->model->tenderLines((int) $t['id']);
        if ($lines === []) {
            throw UniversityException::validation(['lines' => 'Add at least one line.']);
        }
        $m = $this->model->method($branchId, (int) $t['method_id']);
        $inForce = $this->model->methodInForce($branchId, $m['code'], $t['tender_date']);
        if ($inForce === null || (int) $inForce['id'] !== (int) $m['id']) {
            throw UniversityException::conflict('Method ' . $m['code'] . ' of ' . $m['effective_from'] . ' is not the version in force on ' . $t['tender_date'] . '; choose it again.', 'METHOD_OUTDATED');
        }
        $estimate = self::dbPaise($t['estimated_value']);
        $min = self::dbPaise($m['min_amount']);
        $max = $m['max_amount'] === null ? null : self::dbPaise($m['max_amount']);
        if (($min > 0 && $estimate <= $min) || ($max !== null && $estimate > $max)) {
            throw UniversityException::conflict('An estimate of ' . $t['estimated_value'] . ' does not fit method ' . $m['code'] . ' (' . $m['min_amount'] . ' to ' . ($m['max_amount'] ?? 'no limit') . ').', 'METHOD_MISMATCH');
        }
        $invitees = $this->model->invitees((int) $t['id']);
        $minInvitees = (int) $this->tenderSettings($branchId)['tender_min_invitees'];
        if ($t['tender_kind'] === 'limited' && count($invitees) < $minInvitees) {
            throw UniversityException::conflict('A limited tender invites at least ' . $minInvitees . ' vendors; ' . count($invitees) . ' named.', 'TOO_FEW_INVITEES');
        }
        if ($t['tender_kind'] === 'single' && count($invitees) !== 1) {
            throw UniversityException::conflict('A single tender invites exactly one vendor.', 'TOO_FEW_INVITEES');
        }
        foreach ($invitees as $i) {
            if (($problem = $this->vendorProblem($branchId, (int) $i['vendor_id'], $t['tender_date'])) !== null) {
                throw UniversityException::conflict($problem, 'VENDOR_NOT_USABLE');
            }
        }
        $ids = array_map(static fn ($l) => (int) $l['requisition_line_id'], $lines);
        $reqLines = $this->model->lockRequisitionLines($branchId, $ids);
        $live = $this->model->liveOrderedQuantities($ids);
        $tendered = $this->model->linesInLiveTenders($ids, (int) $t['id']);
        foreach ($lines as $l) {
            $rl = $reqLines[(int) $l['requisition_line_id']];
            $left = self::dbMilli($rl['quantity']) - self::dbMilli($live[(int) $rl['id']] ?? '0');
            if ($rl['status'] !== 'open' || isset($tendered[(int) $rl['id']]) || self::dbMilli($l['quantity']) > $left) {
                throw UniversityException::conflict('Line ' . $l['line_no'] . ' (' . $rl['req_no'] . ' line ' . $rl['line_no'] . ') is no longer free for this quantity; change the lines.', 'LINE_NOT_AVAILABLE');
            }
        }
        if ($t['closing_at'] <= ($this->now)()) {
            throw UniversityException::validation(['closing_at' => 'The closing time has passed; change the dates.']);
        }
    }

    /** @return array{0:string, 1:string} reason and date for cancel / retender */
    private function closeInput(array $input): array
    {
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        $date = $this->date($input['date'] ?? null, 'date', $errors, false, 'Date') ?? ($this->today)();
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$reason, $date];
    }

    /** Locks a tender that can still be cancelled / retendered: not closed, not in an approval, no live order from its award. */
    private function lockClosable(int $branchId, int $id, string $to): array
    {
        $t = $this->requireTender($branchId, $id, true);
        if (in_array($t['status'], array_merge(self::$CLOSED_TENDER, ['completed']), true)) {
            throw UniversityException::conflict('This tender is ' . $t['status'] . '.', 'INVALID_STATUS');
        }
        if (in_array($t['status'], ['pending', 'award_pending'], true)) {
            throw UniversityException::conflict('This tender is in approval; withdraw it from the approvals screen first.', 'IN_APPROVAL');
        }
        if (($orders = $this->model->liveAwardOrders($id)) !== []) {
            throw UniversityException::conflict('Order ' . implode(', ', array_column($orders, 'po_no')) . ' was made from this tender; it cannot be ' . $to . '.', 'ORDER_MADE');
        }

        return $t;
    }

    private function present(array $t, bool $detail): array
    {
        $out = ['id' => (int) $t['id'], 'tender_no' => $t['tender_no'], 'title' => $t['title'], 'tender_kind' => $t['tender_kind'], 'method_id' => (int) $t['method_id'],
            'method_code' => $t['method_code'], 'bid_system' => $t['bid_system'], 'evaluation_basis' => $t['evaluation_basis'], 'year_code' => $t['year_code'], 'tender_date' => $t['tender_date'],
            'lines_estimate' => $t['lines_estimate'], 'estimated_value' => $t['estimated_value'], 'estimate_reason' => $t['estimate_reason'], 'emd_amount' => $t['emd_amount'],
            'bid_declaration_allowed' => (bool) (int) $t['bid_declaration_allowed'], 'performance_security_pct' => $t['performance_security_pct'], 'bid_validity_days' => (int) $t['bid_validity_days'],
            'prebid_at' => $t['prebid_at'], 'closing_at' => $t['closing_at'], 'opening_at' => $t['opening_at'], 'publication_ref' => $t['publication_ref'], 'publication_date' => $t['publication_date'],
            'single_reason' => $t['single_reason'], 'gem_bid_no' => $t['gem_bid_no'], 'gem_contract_no' => $t['gem_contract_no'], 'terms' => $t['terms'], 'status' => $t['status'],
            'workflow_instance_id' => $t['workflow_instance_id'] === null ? null : (int) $t['workflow_instance_id'], 'approval_status' => $t['approval_status'],
            'award_workflow_instance_id' => $t['award_workflow_instance_id'] === null ? null : (int) $t['award_workflow_instance_id'], 'award_approval_status' => $t['award_approval_status'],
            'few_bids_reason' => $t['few_bids_reason'], 'previous_tender_id' => $t['previous_tender_id'] === null ? null : (int) $t['previous_tender_id'], 'previous_tender_no' => $t['previous_tender_no'],
            'retender_no' => $t['retender_no'], 'close_reason' => $t['close_reason'], 'closed_at' => $t['closed_at'], 'created_by' => (int) $t['created_by'], 'created_at' => $t['created_at']];
        if (!$detail) {
            return $out;
        }
        $id = (int) $t['id'];
        $out['lines'] = array_map(static fn ($l) => ['id' => (int) $l['id'], 'line_no' => (int) $l['line_no'], 'requisition_line_id' => (int) $l['requisition_line_id'], 'req_no' => $l['req_no'],
            'requisition_line_no' => (int) $l['requisition_line_no'], 'org_unit_name' => $l['org_unit_name'], 'line_kind' => $l['line_kind'],
            'product_id' => $l['product_id'] === null ? null : (int) $l['product_id'], 'description' => $l['description'], 'unit_name' => $l['unit_name'], 'specification' => $l['specification'],
            'quantity' => $l['quantity'], 'estimated_amount' => $l['estimated_amount'], 'gst_credit' => (bool) (int) $l['gst_credit']], $this->model->tenderLines($id));
        $out['invitees'] = array_map(static fn ($i) => ['vendor_id' => (int) $i['vendor_id'], 'vendor_name' => $i['vendor_name'], 'vendor_code' => $i['vendor_code'], 'invited_on' => $i['invited_on']],
            $this->model->invitees($id));
        $out['criteria'] = array_map(static fn ($c) => ['id' => (int) $c['id'], 'sort_order' => (int) $c['sort_order'], 'criterion' => $c['criterion'], 'details' => $c['details']], $this->model->criteria($id));
        $out['committee'] = $this->stageSummary($t);
        $out['corrigenda'] = array_map(static fn ($c) => ['id' => (int) $c['id'], 'corrigendum_no' => (int) $c['corrigendum_no'], 'issued_on' => $c['issued_on'], 'reason' => $c['reason'],
            'changes' => json_decode((string) $c['changes'], true)], $this->model->corrigenda($id));
        $out['bids'] = array_map(static fn ($b) => ['id' => (int) $b['id'], 'bid_seq' => (int) $b['bid_seq'], 'vendor_id' => (int) $b['vendor_id'], 'vendor_name' => $b['vendor_name'],
            'received_at' => $b['received_at'], 'receipt_status' => $b['receipt_status'], 'technical_result' => $b['technical_result'], 'overall_rank' => $b['overall_rank'] === null ? null : (int) $b['overall_rank']],
            $this->model->bids($id));
        $out['awards'] = array_map(static fn ($a) => ['id' => (int) $a['id'], 'award_seq' => (int) $a['award_seq'], 'vendor_name' => $a['vendor_name'], 'status' => $a['status'],
            'award_value' => $a['award_value'], 'order_id' => $a['order_id'] === null ? null : (int) $a['order_id'], 'po_no' => $a['po_no'], 'order_status' => $a['order_status']], $this->model->awards($id));
        $out['files'] = array_map(fn ($f) => $this->presentFile($f), $this->model->files($id));

        return $out;
    }
}
