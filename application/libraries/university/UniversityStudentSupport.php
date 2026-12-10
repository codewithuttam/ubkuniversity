<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';
require_once __DIR__ . '/UniversityCurriculumSupport.php';

/**
 * Shared checks of the U3 services (UniversityStudentService,
 * UniversityRegistrationService, UniversityCreditService). Expects
 * $this->model (UniversityStudentModel), $this->scopes
 * (UniversityScopeService), $this->audit (?callable) and $this->today
 * (callable returning Y-m-d).
 *
 * Access (E3-Q7): the administrator sees and changes everything; a staff
 * member sees and works on students of programmes owned by an org unit in
 * their scope (U1c). Some actions are administrator only (E3-Q5).
 */
trait UniversityStudentSupport
{
    use UniversityCurriculumSupport;

    private function assertReady(array $actor): void
    {
        if (!$this->model->isAvailable()) {
            throw new UniversityException(503, 'Student lifecycle is not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('Student lifecycle is only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
    }

    private function assertAdmin(array $actor): void
    {
        if (empty($actor['is_admin'])) {
            throw new UniversityException(403, 'Only the university administrator can do this.', 'FORBIDDEN');
        }
    }

    /** @return list<int>|null null = every unit (administrator) */
    private function unitScope(array $actor): ?array
    {
        return !empty($actor['is_admin']) ? null : $this->scopes->unitIdsFor($actor['branch_id'], $actor['id']);
    }

    private function assertInScope(array $actor, int $orgUnitId): void
    {
        $units = $this->unitScope($actor);
        if ($units !== null && !in_array($orgUnitId, $units, true)) {
            throw new UniversityException(403, 'This student belongs to a programme outside your scope.', 'FORBIDDEN');
        }
    }

    /** University record the actor may see; 404 otherwise (scope is checked). */
    private function requireAcademic(array $actor, int $id): array
    {
        $row = $id > 0 ? $this->model->findAcademic($actor['branch_id'], $id) : null;
        if ($row === null) {
            throw UniversityException::notFound('Student record not found.');
        }
        $this->assertInScope($actor, (int) $row['org_unit_id']);

        return $row;
    }

    private function dateValue($value, string $field, array &$errors, bool $notFuture, string $label = 'Date'): ?string
    {
        if ($value === null || $value === '') {
            return ($this->today)();
        }
        $text = is_string($value) ? trim($value) : '';
        $date = DateTime::createFromFormat('!Y-m-d', $text);
        if ($date === false || $date->format('Y-m-d') !== $text) {
            $errors[$field] = $label . ' must be a date (YYYY-MM-DD).';

            return null;
        }
        if ($notFuture && $text > ($this->today)()) {
            $errors[$field] = $label . ' cannot be in the future.';

            return null;
        }

        return $text;
    }

    /** @return list<int> distinct positive ids, or null when the value is not a list */
    private function idList($value, int $max): ?array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > $max) {
            return null;
        }
        $ids = [];
        foreach ($value as $item) {
            $id = $this->positiveInt($item);
            if ($id === null) {
                return null;
            }
            $ids[$id] = $id;
        }

        return array_values($ids);
    }

    private function name(array $row): string
    {
        return trim(($row['firstname'] ?? '') . ' ' . ($row['lastname'] ?? ''));
    }

    private function actorType(array $actor): string
    {
        return !empty($actor['is_admin']) ? 'admin' : 'staff';
    }

    private function log(array $actor, string $action, int $id, array $old, array $new, string $remarks): void
    {
        if ($this->audit === null) {
            return;
        }
        try {
            ($this->audit)(['user_id' => $actor['id'], 'user_type' => $this->actorType($actor), 'module' => 'UniversityStudents', 'action_type' => $action, 'record_id' => $id, 'old_data' => $old, 'new_data' => $new, 'remarks' => $remarks]);
        } catch (Throwable $e) {
            log_message('error', 'University students audit: ' . $e->getMessage());
        }
    }

    /**
     * Places a student who leaves (dropped, migrated out, passed out ...)
     * exactly as the legacy "Leave" does: the current student_session row
     * becomes Leave and the student inactive with a leave date.
     */
    private function legacyLeave(array $actor, int $studentId, string $date): void
    {
        $row = $this->model->currentSessionRow($studentId);
        if ($row !== null && $row['current_status'] === 'Active') {
            $this->model->updateSessionRow((int) $row['id'], ['is_active' => 'no', 'current_status' => 'Leave']);
        }
        $this->model->updateStudent($actor['branch_id'], $studentId, ['is_active' => 'no', 'leave_date' => $date]);
    }
}
