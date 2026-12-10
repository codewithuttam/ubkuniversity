<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';

/**
 * Shared checks of the M5 finance services and the posting adapter.
 * Expects $this->model (UniversityFinanceModel), $this->audit (?callable),
 * $this->today (callable) and, for scope, $this->scopes (?UniversityScopeService).
 *
 * Money is handled as integer paise; DECIMAL strings go in and out.
 */
trait UniversityFinanceSupport
{
    /** @var array<string, array<int, ?array>> */
    private array $tagCache = [];

    private function assertReady(array $actor): void
    {
        if (!$this->model->isAvailable()) {
            throw new UniversityException(503, 'University finance is not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('University finance is only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
    }

    /** Administrator, or staff holding the M3 position finance_officer (M5-Q1). */
    private function isFinance(array $actor): bool
    {
        return !empty($actor['is_admin']) || $this->model->holdsPosition($actor['branch_id'], $actor['id'], 'finance_officer', ($this->today)());
    }

    private function assertFinance(array $actor): void
    {
        if (!$this->isFinance($actor)) {
            throw new UniversityException(403, 'Only the finance office (administrator or Finance Officer) can do this.', 'FORBIDDEN');
        }
    }

    private function log(array $actor, string $action, int $id, array $old, array $new, string $remarks): void
    {
        if ($this->audit === null) {
            return;
        }
        try {
            ($this->audit)(['user_id' => $actor['id'], 'user_type' => !empty($actor['is_admin']) ? 'admin' : 'staff', 'module' => property_exists($this, 'auditModule') ? $this->auditModule : 'UniversityFinance', 'action_type' => $action, 'record_id' => $id, 'old_data' => $old, 'new_data' => $new, 'remarks' => $remarks]);
        } catch (Throwable $e) {
            log_message('error', 'University finance audit: ' . $e->getMessage());
        }
    }

    // ------------------------------------------------------------------ money

    /** "1234.5" -> 123450; null when not a non-negative amount with up to 2 decimals. */
    private static function paise($value): ?int
    {
        $text = is_string($value) ? trim($value) : (is_int($value) ? (string) $value : (is_float($value) ? sprintf('%.2f', $value) : ''));
        if (!preg_match('/^(\d{1,15})(?:\.(\d{1,2}))?$/', $text, $m)) {
            return null;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    /** Paise from a DECIMAL column / SUM (may be null or negative). */
    private static function dbPaise($value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        $text = (string) $value;
        $negative = str_starts_with($text, '-');
        $amount = self::paise(ltrim($text, '-')) ?? 0;

        return $negative ? -$amount : $amount;
    }

    private static function rupees(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $paise = abs($paise);

        return $sign . intdiv($paise, 100) . '.' . str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
    }

    // ------------------------------------------------------------------ dates

    private function date($value, string $field, array &$errors, bool $required = true, string $label = 'Date'): ?string
    {
        if ($value === null || $value === '') {
            if ($required) {
                $errors[$field] = $label . ' is required.';
            }

            return null;
        }
        $text = is_string($value) ? trim($value) : '';
        $parsed = DateTime::createFromFormat('!Y-m-d', $text);
        if (!$parsed || $parsed->format('Y-m-d') !== $text) {
            $errors[$field] = $label . ' must be a date (YYYY-MM-DD).';

            return null;
        }

        return $text;
    }

    // ------------------------------------------------------------------- tags

    private function tagRow(string $kind, int $branchId, int $id): ?array
    {
        if (!array_key_exists($id, $this->tagCache[$kind] ?? [])) {
            $this->tagCache[$kind][$id] = $kind === 'org_unit' ? $this->model->orgUnit($branchId, $id) : $this->model->listRow($kind, $branchId, $id);
        }

        return $this->tagCache[$kind][$id];
    }

    private function clearTagCache(): void
    {
        $this->tagCache = [];
    }

    /**
     * Validates tags for one line and fills what follows from them:
     * cost centre -> org unit, org unit -> campus, project -> fund. Checks the
     * restricted fund rules (M5-Q8) and the budget head's ledgers. With no
     * date (ledger defaults, posting rules) the date checks are left to the line.
     *
     * @return array{0: ?array, 1: list<array{code:string, message:string}>}
     *         [tags (campus_id, org_unit_id, cost_centre_id, fund_id, budget_head_id, project_id) or null, problems]
     */
    private function resolveTags(int $branchId, array $input, ?int $ledgerId, ?string $date): array
    {
        $problems = [];
        $bad = static function (string $message, string $code = 'INVALID_TAG') use (&$problems): void {
            $problems[] = ['code' => $code, 'message' => $message];
        };
        $ids = [];
        foreach (['campus_id', 'org_unit_id', 'cost_centre_id', 'fund_id', 'budget_head_id', 'project_id'] as $key) {
            $value = $input[$key] ?? null;
            if ($value === null || $value === '' || $value === 0 || $value === '0') {
                $ids[$key] = null;
            } elseif ((is_int($value) && $value > 0) || (is_string($value) && ctype_digit($value))) {
                $ids[$key] = (int) $value;
            } else {
                $ids[$key] = null;
                $bad(str_replace('_', ' ', ucfirst(substr($key, 0, -3))) . ' is not valid.');
            }
        }

        if ($ids['project_id'] !== null) {
            $project = $this->tagRow('project', $branchId, $ids['project_id']);
            if ($project === null || $project['status'] !== 'active') {
                $bad('The project / grant does not exist or is not active.');
            } else {
                if ($date !== null && (($project['start_date'] !== null && $date < $project['start_date']) || ($project['end_date'] !== null && $date > $project['end_date']))) {
                    $bad('Project ' . $project['code'] . ' runs from ' . ($project['start_date'] ?? '…') . ' to ' . ($project['end_date'] ?? '…') . '; the date ' . $date . ' is outside it.');
                }
                if ($ids['fund_id'] === null) {
                    $ids['fund_id'] = (int) $project['fund_id'];
                } elseif ($ids['fund_id'] !== (int) $project['fund_id']) {
                    $bad('Project ' . $project['code'] . ' belongs to another fund.');
                }
            }
        }
        if ($ids['cost_centre_id'] !== null) {
            $centre = $this->tagRow('cost_centre', $branchId, $ids['cost_centre_id']);
            if ($centre === null || $centre['status'] !== 'active') {
                $bad('The cost centre does not exist or is not active.');
            } elseif ($ids['org_unit_id'] === null) {
                $ids['org_unit_id'] = (int) $centre['org_unit_id'];
            } elseif ($ids['org_unit_id'] !== (int) $centre['org_unit_id']) {
                $bad('Cost centre ' . $centre['code'] . ' belongs to another unit.');
            }
        }
        $campusFromUnit = null;
        if ($ids['org_unit_id'] !== null) {
            $unit = $this->tagRow('org_unit', $branchId, $ids['org_unit_id']);
            if ($unit === null || $unit['status'] !== 'active') {
                $bad('The unit does not exist or is not active.');
            } else {
                foreach (array_reverse(array_filter(array_map('intval', explode('/', (string) $unit['path'])))) as $ancestorId) {
                    $ancestor = $this->tagRow('org_unit', $branchId, $ancestorId);
                    if ($ancestor !== null && $ancestor['unit_type'] === 'campus') {
                        $campusFromUnit = $ancestorId;
                        break;
                    }
                }
            }
        }
        if ($ids['campus_id'] !== null) {
            $campus = $this->tagRow('org_unit', $branchId, $ids['campus_id']);
            if ($campus === null || $campus['unit_type'] !== 'campus') {
                $bad('Choose a campus for the campus tag.');
            } elseif ($campusFromUnit !== null && $campusFromUnit !== $ids['campus_id']) {
                $bad('The unit belongs to another campus.');
            }
        } else {
            $ids['campus_id'] = $campusFromUnit;
        }
        if ($ids['budget_head_id'] !== null) {
            $head = $this->tagRow('budget_head', $branchId, $ids['budget_head_id']);
            if ($head === null || $head['status'] !== 'active') {
                $bad('The budget head does not exist or is not active.');
            } elseif ($ledgerId !== null) {
                $allowed = $this->model->budgetHeadLedgers([$ids['budget_head_id']])[$ids['budget_head_id']];
                if ($allowed !== [] && !in_array($ledgerId, $allowed, true)) {
                    $bad('Budget head ' . $head['code'] . ' does not cover this ledger.');
                }
            }
        }
        if ($ids['fund_id'] !== null) {
            $fund = $this->tagRow('fund', $branchId, $ids['fund_id']);
            if ($fund === null || $fund['status'] !== 'active') {
                $bad('The fund does not exist or is not active.');
            } else {
                if ($date !== null && (($fund['valid_from'] !== null && $date < $fund['valid_from']) || ($fund['valid_to'] !== null && $date > $fund['valid_to']))) {
                    $bad('Fund ' . $fund['code'] . ' can only be used from ' . ($fund['valid_from'] ?? '…') . ' to ' . ($fund['valid_to'] ?? '…') . '.', 'FUND_RESTRICTED');
                }
                if ((int) $fund['is_restricted'] === 1) {
                    if ((int) $fund['requires_project'] === 1 && $ids['project_id'] === null) {
                        $bad('Fund ' . $fund['code'] . ' is restricted: every line must name a project or grant.', 'FUND_RESTRICTED');
                    }
                    $heads = $this->model->fundBudgetHeads([$ids['fund_id']])[$ids['fund_id']];
                    if ($heads !== [] && !in_array($ids['budget_head_id'], $heads, true)) {
                        $bad('Fund ' . $fund['code'] . ' is restricted to its listed budget heads.', 'FUND_RESTRICTED');
                    }
                }
            }
        }

        return [$problems === [] ? $ids : null, $problems];
    }

    /** Throws the problems of resolveTags: FUND_RESTRICTED (409) when any is a fund rule, otherwise a validation error. */
    private function throwTagProblems(array $problems, string $field = 'tags'): void
    {
        if ($problems === []) {
            return;
        }
        $messages = array_column($problems, 'message');
        if (in_array('FUND_RESTRICTED', array_column($problems, 'code'), true)) {
            throw UniversityException::conflict(implode(' ', $messages), 'FUND_RESTRICTED');
        }
        throw UniversityException::validation([$field => implode(' ', $messages)]);
    }

    private static function hasTags(?array $tags): bool
    {
        return $tags !== null && array_filter($tags, static fn ($v) => $v !== null) !== [];
    }
}
