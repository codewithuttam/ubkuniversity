<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';

/**
 * University user scope (module M3): which staff member holds which
 * position (VC, Registrar, Dean, HOD ...) in which org unit.
 *
 * - Positions (uni_positions): system ones are seeded by the migration; the
 *   university adds its own. A position in use cannot be removed (FK).
 * - Scopes (uni_user_scopes): staff + org unit + position, optionally
 *   covering every unit below (include_descendants). A charge is handed over
 *   by ending the old scope (valid_to / inactive) and adding a new one, so the
 *   history stays; scopes are never deleted through the API.
 * - unitIdsFor() tells other modules which units a staff member may act on;
 *   holdersFor() tells the workflow engine who holds a position at a unit.
 *
 * Reads: admin and staff. Writes: admin (JWT role "school") only.
 */
final class UniversityScopeService
{
    private const CODE_PATTERN = '/^[a-z][a-z0-9_]{1,29}$/';
    private const LEVELS = ['university', 'campus', 'faculty', 'department', 'office', 'any'];

    private $model;
    /** @var callable fn(): string  today as Y-m-d */
    private $today;
    /** @var callable|null */
    private $audit;

    public function __construct($model, ?callable $today = null, ?callable $audit = null)
    {
        $this->model = $model;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->audit = $audit;
    }

    // ------------------------------------------------------------ positions

    public function positions(array $actor): array
    {
        $this->assertReady($actor);

        return array_map([$this, 'presentPosition'], $this->model->positions());
    }

    public function savePosition(array $actor, ?string $code, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $code === null ? null : $this->model->findPosition($code);
        if ($code !== null && $current === null) {
            throw UniversityException::notFound('Position not found.');
        }

        $errors = [];
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($current[$k] ?? null);
        $newCode = $current === null ? strtolower(trim((string) ($input['code'] ?? ''))) : $current['code'];
        if ($current === null) {
            if (!preg_match(self::CODE_PATTERN, $newCode)) {
                $errors['code'] = 'Code: 2-30 lower-case letters, digits or underscore, starting with a letter.';
            } elseif ($this->model->findPosition($newCode) !== null) {
                $errors['code'] = 'This position code already exists.';
            }
        } elseif (array_key_exists('code', $input) && $input['code'] !== $current['code']) {
            $errors['code'] = 'A position code cannot be changed.';
        }
        $name = trim((string) $pick('name'));
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Name is required (up to 100 characters).';
        }
        $nameHi = $pick('name_hi') === null ? null : trim((string) $pick('name_hi'));
        if ($nameHi !== null && mb_strlen($nameHi) > 100) {
            $errors['name_hi'] = 'Up to 100 characters.';
        }
        $level = (string) ($pick('level') ?? 'any');
        if (!in_array($level, self::LEVELS, true)) {
            $errors['level'] = 'Choose one of: ' . implode(', ', self::LEVELS) . '.';
        }
        $status = (string) ($pick('status') ?? 'active');
        if (!in_array($status, ['active', 'inactive'], true)) {
            $errors['status'] = 'Status must be active or inactive.';
        }
        $sort = $pick('sort_order');
        $sort = ($sort === null || $sort === '') ? 100 : (is_numeric($sort) ? (int) $sort : -1);
        if ($sort < 0 || $sort > 65535) {
            $errors['sort_order'] = 'Sort order must be 0 to 65535.';
        }
        if ($current !== null && $status === 'inactive' && $current['status'] === 'active' && $this->model->positionInUse($newCode)) {
            $errors['status'] = 'This position is assigned to staff. End those scopes first.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        $row = ['name' => $name, 'name_hi' => $nameHi === '' ? null : $nameHi, 'level' => $level, 'status' => $status, 'sort_order' => $sort];
        if ($current === null) {
            $this->model->insertPosition($row + ['code' => $newCode, 'is_system' => 0]);
        } else {
            $this->model->updatePosition($newCode, $row);
        }
        $this->log($actor, $current === null ? 'CREATE' : 'UPDATE', 0, $current ?? [], $row + ['code' => $newCode], 'Position ' . $newCode . ' saved');

        return $this->presentPosition($this->model->findPosition($newCode));
    }

    // --------------------------------------------------------------- scopes

    /** Filters: org_unit_id, staff_id, position_code, status (active | inactive | all; default active). */
    public function scopes(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = ['status' => in_array($filters['status'] ?? 'active', ['active', 'inactive', 'all'], true) ? ($filters['status'] ?? 'active') : 'active'];
        foreach (['org_unit_id', 'staff_id'] as $key) {
            if (isset($filters[$key]) && ctype_digit((string) $filters[$key])) {
                $clean[$key] = (int) $filters[$key];
            }
        }
        if (!empty($filters['position_code']) && is_string($filters['position_code'])) {
            $clean['position_code'] = $filters['position_code'];
        }

        return array_map([$this, 'presentScope'], $this->model->scopes($actor['branch_id'], $clean));
    }

    public function assign(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $branch = $actor['branch_id'];
        $errors = [];

        $staffId = $this->positiveInt($input['staff_id'] ?? null);
        if ($staffId === null || !$this->model->staffActive($branch, $staffId)) {
            $errors['staff_id'] = 'Choose an active staff member.';
        }
        $unitId = $this->positiveInt($input['org_unit_id'] ?? null);
        if ($unitId === null || $this->model->findUnit($branch, $unitId) === null) {
            $errors['org_unit_id'] = 'Choose an org unit.';
        }
        $code = (string) ($input['position_code'] ?? 'member');
        $position = $this->model->findPosition($code);
        if ($position === null || $position['status'] !== 'active') {
            $errors['position_code'] = 'Choose an active position.';
        }
        [$from, $to] = $this->dates($input, $errors);
        if ($errors === [] && $this->model->scopeExists($staffId, $unitId, $code)) {
            $errors['position_code'] = 'This staff member already has this position in this unit. Edit that scope instead.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        $row = [
            'fk_branchID' => $branch, 'staff_id' => $staffId, 'org_unit_id' => $unitId, 'position_code' => $code,
            'include_descendants' => $this->flag($input['include_descendants'] ?? true),
            'is_primary' => $this->flag($input['is_primary'] ?? false),
            'valid_from' => $from, 'valid_to' => $to, 'status' => 'active',
            'created_by' => $actor['id'], 'updated_by' => $actor['id'],
        ];
        $id = (int) $this->model->transaction(function () use ($row, $branch, $staffId) {
            if ($row['is_primary'] === 1) {
                $this->model->clearPrimary($branch, $staffId);
            }

            return $this->model->insertScope($row);
        });
        $this->log($actor, 'CREATE', $id, [], $row, 'Scope assigned');

        return $this->presentScope($this->model->findScope($branch, $id));
    }

    /** Change dates / descendants / primary, or end the scope ({"status": "inactive"}). */
    public function updateScope(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $branch = $actor['branch_id'];
        $current = $this->model->findScope($branch, $id);
        if ($current === null) {
            throw UniversityException::notFound('Scope not found.');
        }
        foreach (['staff_id', 'org_unit_id', 'position_code'] as $fixed) {
            if (array_key_exists($fixed, $input) && (string) $input[$fixed] !== (string) $current[$fixed]) {
                throw UniversityException::validation([$fixed => 'Staff, unit and position cannot change. End this scope and assign a new one.']);
            }
        }
        $errors = [];
        [$from, $to] = $this->dates($input + ['valid_from' => $current['valid_from'], 'valid_to' => $current['valid_to']], $errors);
        $status = (string) ($input['status'] ?? $current['status']);
        if (!in_array($status, ['active', 'inactive'], true)) {
            $errors['status'] = 'Status must be active or inactive.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($status === 'inactive' && $current['status'] === 'active' && $to === null) {
            $to = ($this->today)();
        }

        $row = [
            'include_descendants' => array_key_exists('include_descendants', $input) ? $this->flag($input['include_descendants']) : (int) $current['include_descendants'],
            'is_primary' => array_key_exists('is_primary', $input) ? $this->flag($input['is_primary']) : (int) $current['is_primary'],
            'valid_from' => $from, 'valid_to' => $to, 'status' => $status, 'updated_by' => $actor['id'],
        ];
        $this->model->transaction(function () use ($row, $branch, $current, $id) {
            if ($row['is_primary'] === 1) {
                $this->model->clearPrimary($branch, (int) $current['staff_id']);
            }
            $this->model->updateScope($id, $row);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, $current, $row, $status === 'inactive' ? 'Scope ended' : 'Scope updated');

        return $this->presentScope($this->model->findScope($branch, $id));
    }

    // ------------------------------------------------- used by other modules

    /**
     * Ids of the org units a staff member may act on today: each active
     * scope's unit, plus everything below it when include_descendants = 1.
     *
     * @return list<int>
     */
    public function unitIdsFor(int $branchId, int $staffId): array
    {
        $today = ($this->today)();
        $direct = [];
        $paths = [];
        foreach ($this->model->activeScopesOfStaff($branchId, $staffId, $today) as $scope) {
            $direct[] = (int) $scope['org_unit_id'];
            if ((int) $scope['include_descendants'] === 1) {
                $paths[] = (string) $scope['path'];
            }
        }
        $ids = array_merge($direct, $paths === [] ? [] : $this->model->unitIdsUnderPaths($branchId, array_values(array_unique($paths))));
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return $ids;
    }

    /**
     * Staff ids holding $positionCode for the unit $unitId today. With
     * $searchAncestors the unit itself is tried first, then each parent up to
     * the root; the first level with a holder wins (HOD of the department,
     * else of its school, ...). A holder whose scope does not include
     * descendants only counts at their own unit.
     *
     * @return list<int>
     */
    public function holdersFor(int $branchId, int $unitId, string $positionCode, bool $searchAncestors): array
    {
        $unit = $this->model->findUnit($branchId, $unitId);
        if ($unit === null) {
            return [];
        }
        $chain = array_reverse(array_map('intval', array_values(array_filter(explode('/', (string) $unit['path']), 'strlen'))));
        if (!$searchAncestors) {
            $chain = [$chain[count($chain) - 1]];  // the root
        }
        $today = ($this->today)();
        foreach ($chain as $index => $candidateUnit) {
            $holders = $this->model->holders($candidateUnit, $positionCode, $today, $searchAncestors && $index > 0);
            if ($holders !== []) {
                $holders = array_values(array_unique(array_map('intval', $holders)));
                sort($holders);

                return $holders;
            }
        }

        return [];
    }

    // -------------------------------------------------------------- helpers

    private function assertReady(array $actor): void
    {
        if (!$this->model->isAvailable()) {
            throw new UniversityException(503, 'User scopes are not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('User scopes are only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
    }

    private function assertAdmin(array $actor): void
    {
        if (empty($actor['is_admin'])) {
            throw new UniversityException(403, 'Only the university administrator can change positions and scopes.', 'FORBIDDEN');
        }
    }

    /** @return array{0:?string,1:?string} */
    private function dates(array $input, array &$errors): array
    {
        $out = [];
        foreach (['valid_from', 'valid_to'] as $field) {
            $value = $input[$field] ?? null;
            if ($value === null || $value === '') {
                $out[] = null;
                continue;
            }
            $date = is_string($value) ? DateTime::createFromFormat('!Y-m-d', $value) : false;
            if ($date === false || $date->format('Y-m-d') !== $value) {
                $errors[$field] = 'Use the date format YYYY-MM-DD.';
                $out[] = null;
                continue;
            }
            $out[] = $value;
        }
        if ($out[0] !== null && $out[1] !== null && $out[1] < $out[0]) {
            $errors['valid_to'] = 'Valid to cannot be before valid from.';
        }

        return $out;
    }

    private function flag($value): int
    {
        return in_array($value, [true, 1, '1', 'true', 'yes'], true) ? 1 : 0;
    }

    private function positiveInt($value): ?int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }

        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    private function presentPosition(array $row): array
    {
        return [
            'code' => (string) $row['code'], 'name' => (string) $row['name'], 'name_hi' => $row['name_hi'] ?? null,
            'level' => (string) $row['level'], 'is_system' => (int) $row['is_system'] === 1,
            'sort_order' => (int) $row['sort_order'], 'status' => (string) $row['status'],
        ];
    }

    private function presentScope(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'staff_id' => (int) $row['staff_id'], 'staff_name' => isset($row['staff_name']) ? trim((string) $row['staff_name']) : null,
            'org_unit_id' => (int) $row['org_unit_id'], 'org_unit_code' => $row['org_unit_code'] ?? null, 'org_unit_name' => $row['org_unit_name'] ?? null,
            'position_code' => (string) $row['position_code'], 'position_name' => $row['position_name'] ?? null,
            'include_descendants' => (int) $row['include_descendants'] === 1, 'is_primary' => (int) $row['is_primary'] === 1,
            'valid_from' => $row['valid_from'] ?? null, 'valid_to' => $row['valid_to'] ?? null, 'status' => (string) $row['status'],
        ];
    }

    private function log(array $actor, string $action, int $id, array $old, array $new, string $remarks): void
    {
        if ($this->audit === null) {
            return;
        }
        try {
            ($this->audit)(['user_id' => $actor['id'], 'user_type' => !empty($actor['is_admin']) ? 'admin' : 'staff', 'module' => 'UniversityScope', 'action_type' => $action, 'record_id' => $id, 'old_data' => $old, 'new_data' => $new, 'remarks' => $remarks]);
        } catch (Throwable $e) {
            log_message('error', 'UniversityScopeService audit: ' . $e->getMessage());
        }
    }
}
