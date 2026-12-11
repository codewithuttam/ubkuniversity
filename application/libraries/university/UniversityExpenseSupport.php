<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityPayablesSupport.php';
require_once __DIR__ . '/UniversityPostingAdapter.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * Shared pieces of the M9 expense services (requests, claims, advances,
 * imprest, staff payments, vendor bills; design
 * docs/university/E5_M9_Expenses_Advances_Design.html). Expects
 * $this->model (UniversityExpenseModel), $this->control
 * (UniversityBudgetControl), $this->scopes, $this->audit, $this->today,
 * $this->now, $this->poster and $this->fileRoot.
 *
 * Who: anyone raises requests and claims for themselves, for a unit their M3
 * scope covers (staff are tied to their department by an M3 "member" scope);
 * the unit's section_officer may raise a claim on behalf of a staff member;
 * the finance office (administrator or finance_officer) sees and pays
 * everything.
 *
 * Budget (M9-Q5): a document is checked against M6 when it is sent. Each send
 * is a "round": the lines are grouped by budget head and fund and each group
 * is reserved as a commitment line "r<round>.h<head>.f<fund>" (source = the
 * document type). Approval releases each group by its final amount (moving it
 * to actual in the same transaction as the posting) and closes the rest;
 * return, rejection and withdrawal cancel the round. A claim that settles a
 * prior-sanction request uses the request's commitment for the request's
 * head and fund instead (raised to the claim amount when more).
 */
trait UniversityExpenseSupport
{
    use UniversityPayablesSupport;

    private static array $EXP_DEFAULTS = ['settle_days' => '15', 'max_open_advances' => '2', 'advance_max_pct' => '90.00', 'procurement_threshold' => '25000.00', 'split_days' => '30',
        'imprest_bill_limit' => '5000.00', 'da_pct_over_12h' => '70.00', 'da_pct_6_12h' => '30.00', 'da_board_deduct_pct' => '50.00', 'claim_warn_days' => '90',
        'claim_limit_days' => '365', 'default_grade_id' => null];

    private function expSettingsRow(int $branchId): array
    {
        $row = $this->model->expSettings($branchId);

        return array_intersect_key(($row ?? []) + self::$EXP_DEFAULTS, self::$EXP_DEFAULTS);
    }

    private function adapter(): UniversityPostingAdapter
    {
        if ($this->poster === null) {
            throw new RuntimeException('Posting to the books is not configured.');
        }

        return new UniversityPostingAdapter($this->model, $this->poster, $this->audit, $this->today, $this->now);
    }

    // ------------------------------------------------------------------ access

    /** Staff id of the actor (an administrator login is not a staff member). */
    private static function staffOf(array $actor): ?int
    {
        return empty($actor['is_admin']) ? (int) $actor['id'] : null;
    }

    private function inScope(array $actor, int $unitId): bool
    {
        return in_array($unitId, $this->scopeUnits($actor), true);
    }

    /** Section officer of the unit (or of a unit above it). */
    private function isSectionOfficer(array $actor, int $unitId): bool
    {
        return $this->scopes !== null && empty($actor['is_admin']) && in_array((int) $actor['id'], $this->scopes->holdersFor($actor['branch_id'], $unitId, 'section_officer', true), true);
    }

    /**
     * Who the document is for: the actor, or {staff_id} when the finance office or the unit's section officer raises it on behalf
     * of someone (M9-Q2). The unit must be in the actor's scope (finance office: any).
     */
    private function claimantFor(array $actor, $staffInput, int $unitId): int
    {
        $staffId = $staffInput === null || $staffInput === '' ? self::staffOf($actor) : self::id($staffInput);
        if ($staffId === null) {
            throw UniversityException::validation(['staff_id' => 'Choose the staff member the document is for.']);
        }
        $s = $this->model->staffRow($actor['branch_id'], $staffId);
        if ($s === null || $s['status'] !== 'Active') {
            throw UniversityException::validation(['staff_id' => 'Choose an active staff member of this institution.']);
        }
        if ($this->isFinance($actor)) {
            return $staffId;
        }
        if ($staffId !== self::staffOf($actor) && !$this->isSectionOfficer($actor, $unitId)) {
            throw new UniversityException(403, 'Only the finance office or the unit\'s section officer can raise this for someone else.', 'FORBIDDEN');
        }
        if (!$this->inScope($actor, $unitId) && !$this->isSectionOfficer($actor, $unitId)) {
            throw new UniversityException(403, 'You can only raise this for a unit in your scope.', 'FORBIDDEN');
        }

        return $staffId;
    }

    /** Finance office, the claimant, who raised it, or staff whose scope covers the unit. */
    private function canSee(array $actor, array $doc): bool
    {
        $me = self::staffOf($actor);

        return $this->isFinance($actor) || ($me !== null && ((int) ($doc['staff_id'] ?? 0) === $me || (int) ($doc['raised_by'] ?? $doc['created_by'] ?? 0) === $me))
            || $this->inScope($actor, (int) $doc['org_unit_id']);
    }

    /** Claimant, who raised it, or the finance office may change / send / cancel. */
    private function canEdit(array $actor, array $doc): bool
    {
        $me = self::staffOf($actor);

        return $this->isFinance($actor) || ($me !== null && ((int) ($doc['staff_id'] ?? 0) === $me || (int) ($doc['raised_by'] ?? $doc['created_by'] ?? 0) === $me));
    }

    /** Units the actor may list (null = all). */
    private function listUnits(array $actor): ?array
    {
        return $this->isFinance($actor) ? null : $this->scopeUnits($actor);
    }

    // -------------------------------------------------------------------- tags

    /**
     * Budget tags of a line or document: lowest-level head, fund, optional project (its fund must match; restricted funds need one, M5-Q8).
     * @return array{budget_head_id:int, fund_id:int, project_id:?int}
     */
    private function lineTags(int $branchId, int $unitId, $head, $fund, $project, string $date, array &$errors, string $prefix): array
    {
        $local = [];
        [, $headId, $fundId] = $this->budgetKey($branchId, ['org_unit_id' => $unitId, 'budget_head_id' => $head, 'fund_id' => $fund], $local, $prefix, false);
        $projectId = $project === null || $project === '' ? null : self::id($project);
        if ($project !== null && $project !== '' && $projectId === null) {
            $local[$prefix . 'project_id'] = 'Project is not valid.';
        }
        unset($local[$prefix . 'org_unit_id']);
        if ($local === [] && $headId !== null && $fundId !== null) {
            [, $problems] = $this->resolveTags($branchId, ['org_unit_id' => $unitId, 'budget_head_id' => $headId, 'fund_id' => $fundId, 'project_id' => $projectId], null, $date);
            foreach ($problems as $p) {
                $local[$prefix . ($p['code'] === 'FUND_RESTRICTED' ? 'project_id' : 'budget_head_id')] = $p['message'];
            }
        }
        $errors += $local;

        return ['budget_head_id' => (int) $headId, 'fund_id' => (int) $fundId, 'project_id' => $projectId];
    }

    private function activeUnit(int $branchId, $value, array &$errors): ?int
    {
        $id = self::id($value);
        $unit = $id === null ? null : $this->model->orgUnit($branchId, $id);
        if ($unit === null || $unit['status'] !== 'active') {
            $errors['org_unit_id'] = 'Choose an active unit.';

            return null;
        }

        return $id;
    }

    /** Ledger role of an expense line: expense_h<head> when a rule exists for the source, else capital / expense by the head type. */
    private function expenseRole(int $branchId, string $source, int $headId, string $date): string
    {
        $head = $this->model->listRow('budget_head', $branchId, $headId);
        $base = ($head['head_type'] ?? 'revenue') === 'capital' ? 'capital' : 'expense';
        $key = $base . '_h' . $headId;

        return $this->model->ruleFor($branchId, $source, 'approved', $key, $date) !== null ? $key : $base;
    }

    // ------------------------------------------------------------ categories

    /**
     * Checks a line against its category (M9-Q3): active, line limit, procurement guard (PROCUREMENT_REQUIRED). Adds a "possible_split" flag
     * when the spend of the window with this line passes the threshold.
     * @param callable(string $from, string $to): int $earlier other live spend (paise) of the same claimant / vendor in the category
     */
    private function checkCategory(int $branchId, ?array $category, int $amount, string $date, array $settings, callable $earlier, array &$errors, string $field, array &$flags): void
    {
        if ($category === null || $category['status'] !== 'active') {
            $errors[$field . 'category_id'] = 'Choose an active expense category.';

            return;
        }
        if ($category['line_limit'] !== null && $amount > self::dbPaise($category['line_limit'])) {
            $errors[$field . 'amount'] = $category['name'] . ': at most ' . $category['line_limit'] . ' per line.';
        }
        if ((int) $category['procurement_required'] !== 1) {
            return;
        }
        $threshold = self::dbPaise($category['procurement_threshold'] ?? $settings['procurement_threshold']);
        if ($amount > $threshold) {
            throw new UniversityException(409, $category['name'] . ' above ' . self::rupees($threshold) . ' must be bought through a purchase requisition (M8), not claimed as an expense.',
                'PROCUREMENT_REQUIRED', [['field' => $field . 'amount', 'message' => 'Above the procurement limit of ' . self::rupees($threshold) . '.', 'code' => 'PROCUREMENT_REQUIRED']]);
        }
        $days = (int) $settings['split_days'];
        $from = (new DateTimeImmutable($date))->modify('-' . $days . ' days')->format('Y-m-d');
        $to = (new DateTimeImmutable($date))->modify('+' . $days . ' days')->format('Y-m-d');
        if ($earlier($from, $to) + $amount > $threshold) {
            $flags[] = 'possible_split';
        }
    }

    // ------------------------------------------------------------------ budget

    /** @param list<array{head:int, fund:int, amount:int}> $lines @return array<string, array{head:int, fund:int, amount:int}> keyed "h<head>.f<fund>" */
    private static function budgetGroups(array $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            $k = 'h' . $l['head'] . '.f' . $l['fund'];
            $out[$k] ??= ['head' => $l['head'], 'fund' => $l['fund'], 'amount' => 0];
            $out[$k]['amount'] += $l['amount'];
        }

        return array_filter($out, static fn ($g) => $g['amount'] > 0);
    }

    /** Reserves each group of the round (see the trait comment). @return list<string> warnings */
    private function reserveRound(array $actor, string $module, int $docId, string $ref, int $round, int $unitId, array $groups, string $date): array
    {
        $warnings = [];
        foreach ($groups as $k => $g) {
            $r = $this->control->reserve($actor, ['source_module' => $module, 'document_id' => $docId, 'line_key' => 'r' . $round . '.' . $k, 'document_ref' => $ref, 'date' => $date,
                'org_unit_id' => $unitId, 'budget_head_id' => $g['head'], 'fund_id' => $g['fund'], 'amount' => self::rupees($g['amount'])]);
            array_push($warnings, ...$r['warnings']);
        }

        return $warnings;
    }

    /** Commitments of a round: line key => row. */
    private function roundCommitments(int $branchId, string $module, int $docId, int $round): array
    {
        $out = [];
        foreach ($this->model->commitments($branchId, ['source_module' => $module, 'document_id' => $docId], 1000) as $c) {
            if (str_starts_with((string) $c['line_key'], 'r' . $round . '.')) {
                $out[$c['line_key']] = $c;
            }
        }

        return $out;
    }

    /** Refuses the approval while a group of the round still waits for over-budget approval (M6 approval mode). */
    private function assertNoOverride(int $branchId, string $module, int $docId, int $round, string $what): void
    {
        foreach ($this->roundCommitments($branchId, $module, $docId, $round) as $c) {
            if ($c['status'] === 'pending_approval') {
                throw UniversityException::conflict($what . ' is over budget for ' . $c['head_code'] . ' / ' . $c['fund_code'] . '; the over-budget approval must be decided first.', 'BUDGET_OVERRIDE_PENDING');
            }
        }
    }

    /** At approval: releases each group of the round by its final amount and closes it. Groups now empty are cancelled. */
    private function releaseRound(array $actor, string $module, int $docId, int $round, array $groups): void
    {
        foreach ($this->roundCommitments($actor['branch_id'], $module, $docId, $round) as $key => $c) {
            if (!in_array($c['status'], UniversityBudgetControl::OPEN, true)) {
                continue;
            }
            $source = ['source_module' => $module, 'document_id' => $docId, 'line_key' => $key];
            $g = $groups[substr($key, strlen('r' . $round . '.'))] ?? null;
            if ($g === null) {
                $this->control->close($actor, $source + ['cancel' => true]);
                continue;
            }
            $this->control->release($actor, $source + ['amount' => self::rupees($g['amount']), 'step_key' => 'approved']);
            $this->control->close($actor, $source);
        }
    }

    /** Return, rejection, withdrawal or cancel: the round's commitments are cancelled. */
    private function cancelRound(array $actor, string $module, int $docId, int $round): void
    {
        foreach ($this->roundCommitments($actor['branch_id'], $module, $docId, $round) as $key => $c) {
            if (in_array($c['status'], UniversityBudgetControl::OPEN, true)) {
                $this->control->close($actor, ['source_module' => $module, 'document_id' => $docId, 'line_key' => $key, 'cancel' => true]);
            }
        }
    }

    /** Groups of a round brought to new amounts (approver review): adjusted, or cancelled when empty. */
    private function adjustRound(array $actor, string $module, int $docId, int $round, array $groups): array
    {
        $warnings = [];
        foreach ($this->roundCommitments($actor['branch_id'], $module, $docId, $round) as $key => $c) {
            if (!in_array($c['status'], UniversityBudgetControl::OPEN, true)) {
                continue;
            }
            $source = ['source_module' => $module, 'document_id' => $docId, 'line_key' => $key];
            $g = $groups[substr($key, strlen('r' . $round . '.'))] ?? null;
            if ($g === null) {
                $this->control->close($actor, $source + ['cancel' => true]);
            } elseif ($g['amount'] !== self::dbPaise($c['amount'])) {
                $r = $this->control->adjust($actor, $source + ['amount' => self::rupees($g['amount']), 'step_key' => 'rv' . bin2hex(random_bytes(5))]);
                array_push($warnings, ...$r['warnings']);
            }
        }

        return $warnings;
    }

    // ------------------------------------------------------------------- M13 project heads

    /**
     * M13 head check of the lines naming a project (M13-Q4): block mode refuses (409 PROJECT_HEAD_EXCEEDED, OVERHEAD_HEAD, CLEARANCE_MISSING ...),
     * warn mode returns warnings. Nothing happens where M13 is not installed or not live.
     * @param list<array{project_id:?int|string, budget_head_id:int|string, amount:int, date:string, field:string}> $items
     */
    private function projectCheck(int $branchId, array $items, array $exclude): array
    {
        require_once __DIR__ . '/UniversityResearchControl.php';

        return (new UniversityResearchControl(null, $this->today))->check($branchId, array_map(static fn ($i) => ['project_id' => (int) ($i['project_id'] ?? 0)] + $i, $items), $exclude);
    }

    // ------------------------------------------------------------------- files

    /** {kind, claim_line_no?} + upload -> file row id, stored under secure/uniexp/{branch}/{folder}/. */
    private function storeFile(array $actor, string $owner, int $ownerId, string $folder, array $input, ?array $file, array $kinds): int
    {
        $kind = $input['kind'] ?? 'other';
        if (!in_array($kind, $kinds, true)) {
            throw UniversityException::validation(['kind' => 'Kind: ' . implode(', ', $kinds) . '.']);
        }
        $upload = $this->readUpload($file);
        $path = $this->writeFile($actor['branch_id'], $folder, $upload['content']);
        $row = ['fk_branchID' => $actor['branch_id'], $owner => $ownerId, 'kind' => $kind, 'original_name' => $upload['name'], 'file_path' => $path, 'mime_type' => $upload['mime'],
            'size_bytes' => strlen($upload['content']), 'sha256' => hash('sha256', $upload['content']), 'uploaded_by' => $actor['id'], 'uploaded_at' => ($this->now)()];
        if (isset($input['claim_line_no']) && $input['claim_line_no'] !== '' && $input['claim_line_no'] !== null) {
            $no = self::id($input['claim_line_no']);
            if ($owner !== 'claim_id' || $no === null) {
                throw UniversityException::validation(['claim_line_no' => 'Line number of this claim.']);
            }
            $row['claim_line_no'] = $no;
        }

        return $this->model->insertExpFile($row);
    }

    private static function presentFile(array $f): array
    {
        return ['id' => (int) $f['id'], 'kind' => $f['kind'], 'claim_line_no' => isset($f['claim_line_no']) && $f['claim_line_no'] !== null ? (int) $f['claim_line_no'] : null,
            'original_name' => $f['original_name'], 'mime_type' => $f['mime_type'], 'size_bytes' => (int) $f['size_bytes'], 'uploaded_by' => (int) $f['uploaded_by'], 'uploaded_at' => $f['uploaded_at']];
    }

    // ------------------------------------------------------------------- misc

    private function finYear(int $branchId, string $date): array
    {
        $year = $this->model->yearCovering($branchId, $date);
        if ($year === null) {
            throw UniversityException::conflict('No university financial year covers ' . $date . '. The finance office creates it first.', 'NO_FIN_YEAR');
        }

        return $year;
    }

    private static function flagText(array $flags): ?string
    {
        $flags = array_values(array_unique(array_filter($flags)));

        return $flags === [] ? null : mb_substr(implode(',', $flags), 0, 255);
    }

    private static function bool($v): bool
    {
        return in_array($v, [true, 1, '1', 'true'], true);
    }
}
