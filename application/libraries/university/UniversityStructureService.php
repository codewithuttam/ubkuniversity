<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';

/**
 * University organisation structure (module M2 / U1): one tree per
 * university tenant in uni_org_units.
 *
 *   university (the single root)
 *     campus
 *       faculty / school
 *         department   <- may link an existing ERP department row
 *     centre, office, library, hostel at the levels listed in PARENTS
 *
 * path holds the ancestor ids including the unit itself (/1/4/9/), so a
 * whole subtree is one indexed LIKE query. Moving a unit rewrites the path
 * and depth of every unit below it in the same transaction.
 *
 * Reads are open to admin and staff logins; every write is admin only
 * (JWT role "school"). Nothing here deletes or edits legacy tables:
 * department and staff are only linked (foreign keys RESTRICT / SET NULL).
 */
final class UniversityStructureService
{
    public const UNIT_TYPES = ['university', 'campus', 'faculty', 'school', 'department', 'centre', 'office', 'library', 'hostel'];

    /** unit_type => unit types it may sit directly under. */
    public const PARENTS = [
        'university' => [],
        'campus'     => ['university'],
        'faculty'    => ['university', 'campus'],
        'school'     => ['university', 'campus', 'faculty'],
        'department' => ['university', 'campus', 'faculty', 'school'],
        'centre'     => ['university', 'campus', 'faculty', 'school', 'department'],
        'office'     => ['university', 'campus', 'faculty', 'school'],
        'library'    => ['university', 'campus', 'faculty', 'school', 'department'],
        'hostel'     => ['university', 'campus'],
    ];

    public const STATUSES = ['active', 'inactive'];
    public const MAX_DEPTH = 10;

    private const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9._-]{0,29}$/';
    private const DATE_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';

    private $model;
    /** @var callable|null fn(array $entry): void */
    private $audit;

    public function __construct($model, ?callable $audit = null)
    {
        $this->model = $model;
        $this->audit = $audit;
    }

    // ---------------------------------------------------------------- reads

    /** Whole tree: nested units plus a flat count. */
    public function tree(array $actor): array
    {
        $this->assertUniversity($actor);
        $rows = array_map([$this, 'present'], $this->model->units($actor['branch_id']));

        return ['units' => $this->nest($rows), 'count' => count($rows)];
    }

    /** One unit with its breadcrumb, children and campus details. */
    public function detail(array $actor, int $id): array
    {
        $this->assertUniversity($actor);
        $unit = $this->present($this->requireUnit($actor, $id));

        $byId = [];
        foreach ($this->model->units($actor['branch_id']) as $row) {
            $byId[(int) $row['id']] = $row;
        }
        $breadcrumb = [];
        foreach ($this->pathIds($unit['path']) as $ancestorId) {
            if ($ancestorId !== $id && isset($byId[$ancestorId])) {
                $breadcrumb[] = ['id' => $ancestorId, 'unit_type' => $byId[$ancestorId]['unit_type'], 'code' => $byId[$ancestorId]['code'], 'name' => $byId[$ancestorId]['name']];
            }
        }
        $children = [];
        foreach ($byId as $row) {
            if ((int) ($row['parent_id'] ?? 0) === $id) {
                $children[] = ['id' => (int) $row['id'], 'unit_type' => $row['unit_type'], 'code' => $row['code'], 'name' => $row['name'], 'status' => $row['status']];
            }
        }

        $unit['breadcrumb'] = $breadcrumb;
        $unit['children'] = $children;
        $unit['allowed_child_types'] = $this->allowedChildTypes($unit['unit_type']);
        $unit['campus'] = $unit['unit_type'] === 'campus' ? $this->presentCampus($this->model->campus($id)) : null;

        return $unit;
    }

    /** ERP departments with the org unit each is linked to (for the link picker). */
    public function departments(array $actor): array
    {
        $this->assertUniversity($actor);
        $out = [];
        foreach ($this->model->departments($actor['branch_id']) as $row) {
            $out[] = [
                'id'                 => (int) $row['id'],
                'department_name'    => (string) $row['department_name'],
                'is_active'          => (string) $row['is_active'],
                'linked_org_unit_id' => isset($row['org_unit_id']) ? (int) $row['org_unit_id'] : null,
                'linked_org_unit'    => $row['org_unit_name'] ?? null,
            ];
        }

        return $out;
    }

    // --------------------------------------------------------------- writes

    public function create(array $actor, array $input): array
    {
        $this->assertUniversity($actor);
        $this->assertAdmin($actor);
        $branch = $actor['branch_id'];

        $data = $this->validateFields($input, null);
        $type = $data['unit_type'];
        $parent = $this->resolveParent($actor, $type, $data['parent_id']);
        if ($type === 'university' && $this->model->rootCount($branch) > 0) {
            throw UniversityException::conflict('This university already has its root unit. Add campuses, faculties and departments under it.', 'ROOT_EXISTS');
        }
        $this->assertLinks($actor, $data, 0);

        $row = $data + [
            'fk_branchID' => $branch,
            'depth'       => $parent === null ? 0 : (int) $parent['depth'] + 1,
            'created_by'  => $actor['id'],
            'updated_by'  => $actor['id'],
        ];
        $id = (int) $this->model->transaction(function () use ($row, $parent) {
            return $this->model->insertUnit($row, $parent === null ? '/' : (string) $parent['path']);
        });

        $created = $this->requireUnit($actor, $id);
        $this->log($actor, 'CREATE', $id, [], $created, 'Org unit created');

        return $this->detail($actor, $id);
    }

    public function update(array $actor, int $id, array $input): array
    {
        $this->assertUniversity($actor);
        $this->assertAdmin($actor);
        $branch = $actor['branch_id'];
        $current = $this->requireUnit($actor, $id);

        $data = $this->validateFields($input, $current);
        $type = $data['unit_type'];
        if ($current['unit_type'] === 'university' && $type !== 'university') {
            throw UniversityException::validation(['unit_type' => 'The university root cannot change its type.']);
        }
        if ($current['unit_type'] !== 'university' && $type === 'university') {
            throw UniversityException::validation(['unit_type' => 'There can only be one university root.']);
        }

        $parentChanged = (int) ($current['parent_id'] ?? 0) !== (int) ($data['parent_id'] ?? 0);
        $parent = $this->resolveParent($actor, $type, $data['parent_id']);
        if ($parentChanged && $parent !== null && in_array($id, $this->pathIds((string) $parent['path']), true)) {
            throw UniversityException::validation(['parent_id' => 'A unit cannot be moved under itself or one of its own sub-units.']);
        }
        if ($type !== $current['unit_type']) {
            foreach ($this->model->childTypes($id) as $childType) {
                if (!in_array($type, self::PARENTS[$childType] ?? [], true)) {
                    throw UniversityException::validation(['unit_type' => 'A ' . $type . ' cannot hold the ' . $childType . ' units already under it.']);
                }
            }
        }
        if ($data['status'] === 'inactive' && $current['status'] === 'active' && $this->model->activeChildCount($id) > 0) {
            throw UniversityException::conflict('Deactivate the units under this one first.', 'HAS_ACTIVE_CHILDREN');
        }
        $this->assertLinks($actor, $data, $id);

        $oldPath = (string) $current['path'];
        $newPath = ($parent === null ? '/' : (string) $parent['path']) . $id . '/';
        $newDepth = $parent === null ? 0 : (int) $parent['depth'] + 1;
        if ($parentChanged && $newDepth + $this->model->subtreeHeight($branch, $oldPath, (int) $current['depth']) > self::MAX_DEPTH) {
            throw UniversityException::validation(['parent_id' => 'The tree may not be deeper than ' . self::MAX_DEPTH . ' levels.']);
        }

        $row = $data + ['updated_by' => $actor['id']];
        $this->model->transaction(function () use ($id, $row, $branch, $parentChanged, $oldPath, $newPath, $newDepth, $current) {
            $this->model->updateUnit($id, $row);
            if ($parentChanged) {
                $this->model->moveSubtree($branch, $oldPath, $newPath, $newDepth - (int) $current['depth']);
            }

            return true;
        });

        $this->log($actor, 'UPDATE', $id, $current, $this->requireUnit($actor, $id), $parentChanged ? 'Org unit moved' : 'Org unit updated');

        return $this->detail($actor, $id);
    }

    public function delete(array $actor, int $id): array
    {
        $this->assertUniversity($actor);
        $this->assertAdmin($actor);
        $current = $this->requireUnit($actor, $id);

        if ($this->model->childCount($id) > 0) {
            throw UniversityException::conflict('Move or delete the units under this one first.', 'HAS_CHILDREN');
        }
        $usage = array_filter($this->model->usage($id));
        if ($usage !== []) {
            $parts = [];
            foreach ($usage as $what => $count) {
                $parts[] = $count . ' ' . rtrim(str_replace('_', ' ', (string) $what), 's') . '(s)';
            }
            throw UniversityException::conflict('This unit is in use (' . implode(', ', $parts) . '). Deactivate it instead.', 'IN_USE');
        }

        $this->model->transaction(function () use ($id) {
            $this->model->deleteUnit($id);

            return true;
        });
        $this->log($actor, 'DELETE', $id, $current, [], 'Org unit deleted');

        return ['id' => $id, 'deleted' => true];
    }

    public function saveCampus(array $actor, int $id, array $input): array
    {
        $this->assertUniversity($actor);
        $this->assertAdmin($actor);
        $unit = $this->requireUnit($actor, $id);
        if ($unit['unit_type'] !== 'campus') {
            throw UniversityException::validation(['unit_type' => 'Address details can only be saved for a campus.']);
        }

        $old = $this->model->campus($id) ?? [];
        $row = $this->validateCampus($input, $old);
        $branch = $actor['branch_id'];
        $this->model->transaction(function () use ($id, $row, $branch) {
            if ((int) $row['is_main_campus'] === 1) {
                $this->model->clearMainCampus($branch, $id);
            }
            $this->model->saveCampus($id, $row);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, $old, $row, 'Campus details saved');

        return $this->detail($actor, $id);
    }

    // ----------------------------------------------------------- validation

    /**
     * Fields of uni_org_units from the request. On update ($current set) a
     * field that is not sent keeps its current value.
     */
    private function validateFields(array $input, ?array $current): array
    {
        $errors = [];
        $pick = static function (string $key) use ($input, $current) {
            return array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? null);
        };

        $type = is_string($pick('unit_type')) ? strtolower(trim($pick('unit_type'))) : '';
        if (!in_array($type, self::UNIT_TYPES, true)) {
            $errors['unit_type'] = 'Choose one of: ' . implode(', ', self::UNIT_TYPES) . '.';
        }

        $code = is_scalar($pick('code')) ? strtoupper(trim((string) $pick('code'))) : '';
        if (!preg_match(self::CODE_PATTERN, $code)) {
            $errors['code'] = 'Code is required: up to 30 letters, digits, dot, dash or underscore.';
        }

        $name = is_scalar($pick('name')) ? trim((string) $pick('name')) : '';
        if ($name === '' || mb_strlen($name) > 200) {
            $errors['name'] = 'Name is required (up to 200 characters).';
        }

        $shortName = $this->nullableString($pick('short_name'));
        if ($shortName !== null && mb_strlen($shortName) > 60) {
            $errors['short_name'] = 'Short name can be up to 60 characters.';
        }

        $parentId = $this->nullableId($pick('parent_id'), 'parent_id', $errors);
        $departmentId = $this->nullableId($pick('department_id'), 'department_id', $errors);
        $headStaffId = $this->nullableId($pick('head_staff_id'), 'head_staff_id', $errors);
        if ($departmentId !== null && $type !== '' && $type !== 'department') {
            $errors['department_id'] = 'Only a department unit can be linked to an ERP department.';
        }

        $sort = $pick('sort_order');
        $sortOrder = ($sort === null || $sort === '') ? 100 : (is_numeric($sort) ? (int) $sort : -1);
        if ($sortOrder < 0 || $sortOrder > 65535) {
            $errors['sort_order'] = 'Sort order must be a whole number from 0 to 65535.';
        }

        $status = is_string($pick('status')) ? strtolower(trim($pick('status'))) : 'active';
        if (!in_array($status, self::STATUSES, true)) {
            $errors['status'] = 'Status must be active or inactive.';
        }

        $validFrom = $this->nullableDate($pick('valid_from'), 'valid_from', $errors);
        $validTo = $this->nullableDate($pick('valid_to'), 'valid_to', $errors);
        if ($validFrom !== null && $validTo !== null && $validTo < $validFrom) {
            $errors['valid_to'] = 'Valid to cannot be before valid from.';
        }

        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [
            'unit_type'     => $type,
            'parent_id'     => $parentId,
            'code'          => $code,
            'name'          => $name,
            'short_name'    => $shortName,
            'department_id' => $departmentId,
            'head_staff_id' => $headStaffId,
            'sort_order'    => $sortOrder,
            'status'        => $status,
            'valid_from'    => $validFrom,
            'valid_to'      => $validTo,
        ];
    }

    /** The parent row for a unit of $type, or null for the university root. */
    private function resolveParent(array $actor, string $type, ?int $parentId): ?array
    {
        if ($type === 'university') {
            if ($parentId !== null) {
                throw UniversityException::validation(['parent_id' => 'The university root has no parent.']);
            }

            return null;
        }
        if ($parentId === null) {
            throw UniversityException::validation(['parent_id' => 'Choose the unit this ' . $type . ' belongs to.']);
        }
        $parent = $this->model->findUnit($actor['branch_id'], $parentId);
        if ($parent === null) {
            throw UniversityException::validation(['parent_id' => 'The parent unit does not exist.']);
        }
        if (!in_array($parent['unit_type'], self::PARENTS[$type], true)) {
            throw UniversityException::validation(['parent_id' => 'A ' . $type . ' cannot be placed under a ' . $parent['unit_type'] . '. Allowed: ' . implode(', ', self::PARENTS[$type]) . '.']);
        }
        if ((int) $parent['depth'] + 1 > self::MAX_DEPTH) {
            throw UniversityException::validation(['parent_id' => 'The tree may not be deeper than ' . self::MAX_DEPTH . ' levels.']);
        }

        return $parent;
    }

    /** Code unique per branch; department and head exist in this branch; one unit per department. */
    private function assertLinks(array $actor, array $data, int $excludeId): void
    {
        $branch = $actor['branch_id'];
        $errors = [];
        if ($this->model->codeTaken($branch, $data['code'], $excludeId)) {
            $errors['code'] = 'Another unit already uses this code.';
        }
        if ($data['department_id'] !== null) {
            if (!$this->model->departmentInBranch($branch, $data['department_id'])) {
                $errors['department_id'] = 'This ERP department does not exist.';
            } elseif (($linked = $this->model->departmentLinkedUnit($data['department_id'], $excludeId)) !== null) {
                $errors['department_id'] = 'This ERP department is already linked to unit #' . $linked . '.';
            }
        }
        if ($data['head_staff_id'] !== null && !$this->model->staffInBranch($branch, $data['head_staff_id'])) {
            $errors['head_staff_id'] = 'This staff member does not exist.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
    }

    private function validateCampus(array $input, array $old): array
    {
        $errors = [];
        $pick = static function (string $key) use ($input, $old) {
            return array_key_exists($key, $input) ? $input[$key] : ($old[$key] ?? null);
        };
        $row = [];
        foreach (['address_line1' => 255, 'address_line2' => 255, 'city' => 100, 'district' => 100, 'phone' => 30, 'email' => 191] as $field => $max) {
            $value = $this->nullableString($pick($field));
            if ($value !== null && mb_strlen($value) > $max) {
                $errors[$field] = 'Up to ' . $max . ' characters.';
            }
            $row[$field] = $value;
        }
        if ($row['email'] !== null && filter_var($row['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Enter a valid email address.';
        }

        $pincode = $this->nullableString($pick('pincode'));
        if ($pincode !== null && !preg_match('/^\d{6}$/', $pincode)) {
            $errors['pincode'] = 'PIN code must be 6 digits.';
        }
        $row['pincode'] = $pincode;
        $row['fk_state_id'] = $this->nullableId($pick('fk_state_id'), 'fk_state_id', $errors);

        foreach (['latitude' => 90, 'longitude' => 180] as $field => $limit) {
            $value = $pick($field);
            if ($value === null || $value === '') {
                $row[$field] = null;
            } elseif (!is_numeric($value) || abs((float) $value) > $limit) {
                $errors[$field] = ucfirst($field) . ' must be a number between -' . $limit . ' and ' . $limit . '.';
            } else {
                $row[$field] = number_format((float) $value, 6, '.', '');
            }
        }

        $area = $pick('land_area_acres');
        if ($area === null || $area === '') {
            $row['land_area_acres'] = null;
        } elseif (!is_numeric($area) || (float) $area < 0 || (float) $area >= 100000000) {
            $errors['land_area_acres'] = 'Land area must be a positive number of acres.';
        } else {
            $row['land_area_acres'] = number_format((float) $area, 2, '.', '');
        }

        $main = $pick('is_main_campus');
        $row['is_main_campus'] = in_array($main, [true, 1, '1', 'true', 'yes'], true) ? 1 : 0;

        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $row;
    }

    // -------------------------------------------------------------- helpers

    private function assertUniversity(array $actor): void
    {
        if (!$this->model->isAvailable()) {
            throw new UniversityException(503, 'The university module is not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('The organisation structure is only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
    }

    private function assertAdmin(array $actor): void
    {
        if (empty($actor['is_admin'])) {
            throw new UniversityException(403, 'Only the university administrator can change the organisation structure.', 'FORBIDDEN');
        }
    }

    private function requireUnit(array $actor, int $id): array
    {
        $unit = $id > 0 ? $this->model->findUnit($actor['branch_id'], $id) : null;
        if ($unit === null) {
            throw UniversityException::notFound('Org unit not found.');
        }

        return $unit;
    }

    /** @return list<string> */
    public function allowedChildTypes(string $type): array
    {
        $out = [];
        foreach (self::PARENTS as $child => $parents) {
            if (in_array($type, $parents, true)) {
                $out[] = $child;
            }
        }

        return $out;
    }

    /** @return list<int> */
    private function pathIds(string $path): array
    {
        return array_map('intval', array_values(array_filter(explode('/', $path), 'strlen')));
    }

    /** @param list<array> $rows sorted by depth, sort_order, name */
    private function nest(array $rows): array
    {
        $byId = [];
        foreach ($rows as $row) {
            $row['children'] = [];
            $byId[$row['id']] = $row;
        }
        $roots = [];
        // Deepest first, so each unit is complete before it is attached to its parent.
        foreach (array_reverse(array_keys($byId)) as $id) {
            $parentId = $byId[$id]['parent_id'];
            if ($parentId !== null && isset($byId[$parentId])) {
                array_unshift($byId[$parentId]['children'], $byId[$id]);
            }
        }
        foreach ($byId as $row) {
            if ($row['parent_id'] === null || !isset($byId[$row['parent_id']])) {
                $roots[] = $row;
            }
        }

        return $roots;
    }

    private function present(array $row): array
    {
        return [
            'id'              => (int) $row['id'],
            'parent_id'       => isset($row['parent_id']) ? (int) $row['parent_id'] : null,
            'unit_type'       => (string) $row['unit_type'],
            'code'            => (string) $row['code'],
            'name'            => (string) $row['name'],
            'short_name'      => $row['short_name'] ?? null,
            'department_id'   => isset($row['department_id']) ? (int) $row['department_id'] : null,
            'department_name' => $row['department_name'] ?? null,
            'head_staff_id'   => isset($row['head_staff_id']) ? (int) $row['head_staff_id'] : null,
            'head_name'       => isset($row['head_name']) ? trim((string) $row['head_name']) : null,
            'path'            => (string) $row['path'],
            'depth'           => (int) $row['depth'],
            'sort_order'      => (int) $row['sort_order'],
            'status'          => (string) $row['status'],
            'valid_from'      => $row['valid_from'] ?? null,
            'valid_to'        => $row['valid_to'] ?? null,
        ];
    }

    private function presentCampus(?array $row): ?array
    {
        if ($row === null) {
            return null;
        }

        return [
            'is_main_campus'  => (int) $row['is_main_campus'] === 1,
            'address_line1'   => $row['address_line1'] ?? null,
            'address_line2'   => $row['address_line2'] ?? null,
            'city'            => $row['city'] ?? null,
            'district'        => $row['district'] ?? null,
            'fk_state_id'     => isset($row['fk_state_id']) ? (int) $row['fk_state_id'] : null,
            'pincode'         => $row['pincode'] ?? null,
            'latitude'        => $row['latitude'] ?? null,
            'longitude'       => $row['longitude'] ?? null,
            'phone'           => $row['phone'] ?? null,
            'email'           => $row['email'] ?? null,
            'land_area_acres' => $row['land_area_acres'] ?? null,
        ];
    }

    private function nullableString($value): ?string
    {
        if ($value === null || !is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function nullableId($value, string $field, array &$errors): ?int
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return null;
        }
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }
        $errors[$field] = 'Must be a valid id.';

        return null;
    }

    private function nullableDate($value, string $field, array &$errors): ?string
    {
        $value = $this->nullableString($value);
        if ($value === null) {
            return null;
        }
        $date = preg_match(self::DATE_PATTERN, $value) ? DateTime::createFromFormat('!Y-m-d', $value) : false;
        if ($date === false || $date->format('Y-m-d') !== $value) {
            $errors[$field] = 'Use the date format YYYY-MM-DD.';

            return null;
        }

        return $value;
    }

    private function log(array $actor, string $action, int $id, array $old, array $new, string $remarks): void
    {
        if ($this->audit === null) {
            return;
        }
        try {
            ($this->audit)([
                'user_id'     => $actor['id'],
                'user_type'   => !empty($actor['is_admin']) ? 'admin' : 'staff',
                'module'      => 'UniversityStructure',
                'action_type' => $action,
                'record_id'   => $id,
                'old_data'    => $old,
                'new_data'    => $new,
                'remarks'     => $remarks,
            ]);
        } catch (Throwable $e) {
            // The change is already committed; a failed audit write must not turn it into an error.
            log_message('error', 'UniversityStructureService audit: ' . $e->getMessage());
        }
    }
}
