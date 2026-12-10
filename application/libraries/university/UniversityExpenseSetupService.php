<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExpenseSupport.php';

/**
 * M9 masters (design docs/university/E5_M9_Expenses_Advances_Design.html,
 * M9-Q3, Q7, Q8): expense settings, expense categories with the procurement
 * guard, travel grades and the designations in each, TA/DA rules per grade
 * from a date (highest class per mode; DA, hotel and local travel limits per
 * city class X / Y / Z / other) and the city list.
 *
 * Access: the finance office writes; anyone of the institution reads (claim
 * screens need the lists).
 */
class UniversityExpenseSetupService
{
    use UniversityExpenseSupport;

    public const KINDS = ['general', 'travel', 'hospitality', 'honorarium', 'contingency', 'utility', 'other'];
    public const AIR = ['none', 'economy', 'premium_economy', 'business'];
    public const RAIL = ['sleeper', 'ac3', 'ac2', 'ac1'];
    public const ROAD = ['ordinary', 'deluxe', 'ac', 'taxi'];
    public const CITY_CLASSES = ['X', 'Y', 'Z', 'other'];

    private string $auditModule = 'UniversityExpense';
    private $model;
    private ?UniversityScopeService $scopes;
    private UniversityBudgetControl $control;
    /** @var callable|null */
    private $poster = null;
    private ?string $fileRoot = null;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->control = new UniversityBudgetControl($model, null, $audit, $this->today, $this->now, $scopes);
    }

    // ---------------------------------------------------------------- settings

    public function settings(array $actor): array
    {
        $this->assertReady($actor);

        return $this->expSettingsRow($actor['branch_id']);
    }

    /** Any of the settings (see uni_exp_settings); default_grade_id may be null. */
    public function saveSettings(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $row = [];
        foreach (['settle_days' => [1, 180], 'max_open_advances' => [1, 20], 'split_days' => [1, 180], 'claim_warn_days' => [1, 3650], 'claim_limit_days' => [1, 3650]] as $key => [$min, $max]) {
            if (array_key_exists($key, $input)) {
                $v = $input[$key];
                $n = is_int($v) ? $v : (is_string($v) && ctype_digit($v) ? (int) $v : -1);
                if ($n < $min || $n > $max) {
                    $errors[$key] = 'Whole number from ' . $min . ' to ' . $max . '.';
                    continue;
                }
                $row[$key] = $n;
            }
        }
        foreach (['advance_max_pct' => 10000, 'da_pct_over_12h' => 10000, 'da_pct_6_12h' => 10000, 'da_board_deduct_pct' => 10000, 'procurement_threshold' => 999999999999999,
            'imprest_bill_limit' => 999999999999999] as $key => $max) {
            if (array_key_exists($key, $input)) {
                $v = self::paise($input[$key]);
                if ($v === null || $v > $max) {
                    $errors[$key] = 'A number from 0 to ' . self::rupees($max) . ', with up to 2 decimals.';
                    continue;
                }
                $row[$key] = self::rupees($v);
            }
        }
        if (array_key_exists('default_grade_id', $input)) {
            $g = $input['default_grade_id'] === null || $input['default_grade_id'] === '' ? null : self::id($input['default_grade_id']);
            if ($input['default_grade_id'] !== null && $input['default_grade_id'] !== '' && ($g === null || $this->model->grade($branch, $g) === null)) {
                $errors['default_grade_id'] = 'Choose a travel grade.';
            }
            $row['default_grade_id'] = $g;
        }
        $old = $this->expSettingsRow($branch);
        $new = array_merge($old, $row);
        if ($errors === [] && (int) $new['claim_warn_days'] > (int) $new['claim_limit_days']) {
            $errors['claim_warn_days'] = 'The warning comes before the limit (' . $new['claim_limit_days'] . ' days).';
        }
        if ($errors !== [] || $row === []) {
            throw UniversityException::validation($errors ?: ['settings' => 'Send at least one setting.']);
        }
        $this->model->saveExpSettings($branch, $new + ['updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', 0, $old, $row, 'Expense settings saved');

        return $this->expSettingsRow($branch);
    }

    // -------------------------------------------------------------- categories

    /** Filters: status, kind. */
    public function categories(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        foreach (['status', 'kind'] as $key) {
            if (is_string($filters[$key] ?? null) && $filters[$key] !== '') {
                $where[$key] = $filters[$key];
            }
        }

        return array_map(static fn ($c) => self::presentCategory($c), $this->model->categories($actor['branch_id'], $where));
    }

    /** {code, name, kind?, budget_head_id?, bill_needed_above?, line_limit?, procurement_required?, procurement_threshold?, status?} */
    public function saveCategory(array $actor, ?int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $current = $id === null ? null : $this->model->category($branch, $id);
        if ($id !== null && $current === null) {
            throw UniversityException::notFound('Category not found.');
        }
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $errors = [];
        $code = strtoupper(trim((string) ($pick('code') ?? '')));
        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,19}$/', $code)) {
            $errors['code'] = 'Code: up to 20 letters, digits, _ or -.';
        } elseif ($this->model->categoryCodeTaken($branch, $code, $id ?? 0)) {
            $errors['code'] = 'Code ' . $code . ' is taken.';
        }
        $row = ['code' => $code, 'name' => $this->text($pick('name'), 150, 'name', $errors, true, 'Name'), 'kind' => $pick('kind') ?? 'general', 'status' => $pick('status') ?? 'active'];
        if (!in_array($row['kind'], self::KINDS, true)) {
            $errors['kind'] = 'Kind: ' . implode(', ', self::KINDS) . '.';
        }
        if (!in_array($row['status'], ['active', 'inactive'], true)) {
            $errors['status'] = 'Status: active or inactive.';
        }
        $head = $pick('budget_head_id');
        $row['budget_head_id'] = $head === null || $head === '' ? null : self::id($head);
        if ($head !== null && $head !== '' && ($row['budget_head_id'] === null || $this->model->listRow('budget_head', $branch, $row['budget_head_id']) === null)) {
            $errors['budget_head_id'] = 'Choose a budget head.';
        }
        $bill = self::moneyOrZero($pick('bill_needed_above'));
        if ($bill === null) {
            $errors['bill_needed_above'] = 'Amount 0 or more (0 = a bill is always needed).';
        }
        $row['bill_needed_above'] = self::rupees($bill ?? 0);
        $limit = self::moneyOrZero($pick('line_limit'), null);
        if (($pick('line_limit') !== null && $pick('line_limit') !== '') && ($limit === null || $limit <= 0)) {
            $errors['line_limit'] = 'More than 0, or empty for no limit.';
        }
        $row['line_limit'] = $limit === null || $limit <= 0 ? null : self::rupees($limit);
        $row['procurement_required'] = self::bool($pick('procurement_required')) ? 1 : 0;
        $threshold = self::moneyOrZero($pick('procurement_threshold'), null);
        if ($pick('procurement_threshold') !== null && $pick('procurement_threshold') !== '' && $threshold === null) {
            $errors['procurement_threshold'] = 'Amount 0 or more, or empty for the setting.';
        }
        $row['procurement_threshold'] = $row['procurement_required'] === 1 && $threshold !== null ? self::rupees($threshold) : null;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($id === null) {
            $id = $this->model->insertCategory($row + ['fk_branchID' => $branch, 'created_by' => $actor['id']]);
            $this->log($actor, 'CREATE', $id, [], $row, 'Expense category added');
        } else {
            $this->model->updateCategory($branch, $id, $row);
            $this->log($actor, 'UPDATE', $id, $current, $row, 'Expense category changed');
        }

        return self::presentCategory($this->model->category($branch, $id));
    }

    // ------------------------------------------------------------------ grades

    /** Grades with their designations. */
    public function grades(array $actor): array
    {
        $this->assertReady($actor);
        $branch = $actor['branch_id'];
        $map = [];
        foreach ($this->model->gradeDesignations($branch) as $d) {
            $map[(int) $d['grade_id']][] = ['designation_id' => (int) $d['designation_id'], 'designation' => $d['designation']];
        }

        return array_map(static fn ($g) => ['id' => (int) $g['id'], 'code' => $g['code'], 'name' => $g['name'], 'status' => $g['status'], 'designations' => $map[(int) $g['id']] ?? []],
            $this->model->grades($branch));
    }

    /** {code, name, status?, designation_ids?: [staff_designation id]} A designation moves to this grade from any other. */
    public function saveGrade(array $actor, ?int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $current = $id === null ? null : $this->model->grade($branch, $id);
        if ($id !== null && $current === null) {
            throw UniversityException::notFound('Travel grade not found.');
        }
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $errors = [];
        $code = strtoupper(trim((string) ($pick('code') ?? '')));
        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,9}$/', $code)) {
            $errors['code'] = 'Code: up to 10 letters or digits.';
        } elseif ($this->model->gradeCodeTaken($branch, $code, $id ?? 0)) {
            $errors['code'] = 'Code ' . $code . ' is taken.';
        }
        $row = ['code' => $code, 'name' => $this->text($pick('name'), 100, 'name', $errors, true, 'Name'), 'status' => $pick('status') ?? 'active'];
        if (!in_array($row['status'], ['active', 'inactive'], true)) {
            $errors['status'] = 'Status: active or inactive.';
        }
        $designations = null;
        if (array_key_exists('designation_ids', $input)) {
            $designations = [];
            foreach (is_array($input['designation_ids']) ? $input['designation_ids'] : [null] as $n => $d) {
                $did = self::id($d);
                if ($did === null || $this->model->designation($branch, $did) === null) {
                    $errors["designation_ids.$n"] = 'Choose a designation of this institution.';
                    continue;
                }
                $designations[$did] = $did;
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $branch, $id, $row, $designations) {
            if ($id === null) {
                $id = $this->model->insertGrade($row + ['fk_branchID' => $branch, 'created_by' => $actor['id']]);
            } else {
                $this->model->updateGrade($branch, $id, $row);
            }
            if ($designations !== null) {
                $this->model->setGradeDesignations($branch, $id, array_values($designations), (int) $actor['id']);
            }

            return $id;
        });
        $this->log($actor, $current === null ? 'CREATE' : 'UPDATE', $id, $current ?? [], $row + ['designation_ids' => $designations], 'Travel grade saved');

        return array_values(array_filter($this->grades($actor), static fn ($g) => $g['id'] === $id))[0];
    }

    // ------------------------------------------------------------------- rules

    /** {grade_id?} Rules with their rates, newest first per grade. */
    public function rules(array $actor, array $filters): array
    {
        $this->assertReady($actor);

        return array_map(fn ($r) => $this->presentRule($r), $this->model->travelRules($actor['branch_id'], self::id($filters['grade_id'] ?? null)));
    }

    /**
     * {grade_id, effective_from, air_class, rail_class, road_class, rates: [{city_class: X|Y|Z|other, da_per_day, hotel_per_night, local_per_day}]}
     * A rule is never changed once used by a claim; a new rule from a later date replaces it.
     */
    public function createRule(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $errors = [];
        $gradeId = self::id($input['grade_id'] ?? null);
        if ($gradeId === null || $this->model->grade($branch, $gradeId) === null) {
            $errors['grade_id'] = 'Choose a travel grade.';
        }
        $row = ['effective_from' => $this->date($input['effective_from'] ?? null, 'effective_from', $errors, true, 'Effective from'), 'air_class' => $input['air_class'] ?? 'none',
            'rail_class' => $input['rail_class'] ?? 'ac3', 'road_class' => $input['road_class'] ?? 'ordinary'];
        foreach (['air_class' => self::AIR, 'rail_class' => self::RAIL, 'road_class' => self::ROAD] as $key => $allowed) {
            if (!in_array($row[$key], $allowed, true)) {
                $errors[$key] = 'One of ' . implode(', ', $allowed) . '.';
            }
        }
        $rates = [];
        foreach (is_array($input['rates'] ?? null) ? array_values($input['rates']) : [] as $n => $r) {
            $class = is_array($r) ? ($r['city_class'] ?? null) : null;
            if (!in_array($class, self::CITY_CLASSES, true) || isset($rates[$class])) {
                $errors["rates.$n.city_class"] = 'City class X, Y, Z or other, each once.';
                continue;
            }
            $rate = ['city_class' => $class];
            foreach (['da_per_day', 'hotel_per_night', 'local_per_day'] as $key) {
                $v = self::moneyOrZero($r[$key] ?? null);
                if ($v === null) {
                    $errors["rates.$n.$key"] = 'Amount 0 or more, with up to 2 decimals.';
                }
                $rate[$key] = self::rupees($v ?? 0);
            }
            $rates[$class] = $rate;
        }
        if (!isset($rates['other'])) {
            $errors['rates'] = 'Give the rates of at least the class "other" (places not on the city list).';
        }
        if ($errors === [] && $this->model->travelRuleTaken($gradeId, $row['effective_from'])) {
            $errors['effective_from'] = 'This grade already has a rule from ' . $row['effective_from'] . '.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(fn () => $this->model->insertTravelRule($row + ['fk_branchID' => $branch, 'grade_id' => $gradeId, 'created_by' => $actor['id']], array_values($rates)));
        $this->log($actor, 'CREATE', $id, [], $row + ['grade_id' => $gradeId, 'rates' => array_values($rates)], 'Travel rule added');

        return $this->presentRule($this->model->travelRule($branch, $id));
    }

    // ------------------------------------------------------------------ cities

    /** Filters: q, status. */
    public function cities(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $where = [];
        foreach (['q', 'status'] as $key) {
            if (is_string($filters[$key] ?? null) && trim($filters[$key]) !== '') {
                $where[$key] = mb_substr(trim($filters[$key]), 0, 60);
            }
        }

        return array_map(static fn ($c) => self::presentCity($c), $this->model->cities($actor['branch_id'], $where));
    }

    /** {name, state?, city_class: X|Y|Z, status?} */
    public function saveCity(array $actor, ?int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertFinance($actor);
        $branch = $actor['branch_id'];
        $current = $id === null ? null : $this->model->city($branch, $id);
        if ($id !== null && $current === null) {
            throw UniversityException::notFound('City not found.');
        }
        $pick = static fn (string $key) => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        $errors = [];
        $row = ['name' => $this->text($pick('name'), 100, 'name', $errors, true, 'Name'), 'state' => $this->text($pick('state'), 100, 'state', $errors, false, 'State'),
            'city_class' => $pick('city_class'), 'status' => $pick('status') ?? 'active'];
        if (!in_array($row['city_class'], ['X', 'Y', 'Z'], true)) {
            $errors['city_class'] = 'City class X, Y or Z (places not listed are "other").';
        }
        if (!in_array($row['status'], ['active', 'inactive'], true)) {
            $errors['status'] = 'Status: active or inactive.';
        }
        if ($row['name'] !== null && $this->model->cityNameTaken($branch, $row['name'], $id ?? 0)) {
            $errors['name'] = $row['name'] . ' is already on the list.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($id === null) {
            $id = $this->model->insertCity($row + ['fk_branchID' => $branch, 'created_by' => $actor['id']]);
            $this->log($actor, 'CREATE', $id, [], $row, 'City added');
        } else {
            $this->model->updateCity($branch, $id, $row);
            $this->log($actor, 'UPDATE', $id, $current, $row, 'City changed');
        }

        return self::presentCity($this->model->city($branch, $id));
    }

    // ----------------------------------------------------------------- present

    private static function presentCategory(array $c): array
    {
        return ['id' => (int) $c['id'], 'code' => $c['code'], 'name' => $c['name'], 'kind' => $c['kind'], 'budget_head_id' => $c['budget_head_id'] === null ? null : (int) $c['budget_head_id'],
            'head_code' => $c['head_code'], 'bill_needed_above' => $c['bill_needed_above'], 'line_limit' => $c['line_limit'], 'procurement_required' => (int) $c['procurement_required'] === 1,
            'procurement_threshold' => $c['procurement_threshold'], 'status' => $c['status']];
    }

    private function presentRule(array $r): array
    {
        return ['id' => (int) $r['id'], 'grade_id' => (int) $r['grade_id'], 'grade_code' => $r['grade_code'], 'effective_from' => $r['effective_from'], 'air_class' => $r['air_class'],
            'rail_class' => $r['rail_class'], 'road_class' => $r['road_class'], 'used' => $this->model->ruleUsed((int) $r['id']),
            'rates' => array_values(array_map(static fn ($x) => ['city_class' => $x['city_class'], 'da_per_day' => $x['da_per_day'], 'hotel_per_night' => $x['hotel_per_night'],
                'local_per_day' => $x['local_per_day']], $this->model->ruleRates((int) $r['id'])))];
    }

    private static function presentCity(array $c): array
    {
        return ['id' => (int) $c['id'], 'name' => $c['name'], 'state' => $c['state'], 'city_class' => $c['city_class'], 'status' => $c['status']];
    }
}
