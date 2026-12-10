<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';
require_once __DIR__ . '/UniversityCurriculumSupport.php';

/**
 * Shared checks of the U4 services (UniversityCalendarService,
 * UniversityAttendanceService). Expects $this->model (UniversityCalendarModel
 * or UniversityAttendanceModel), $this->scopes (UniversityScopeService),
 * $this->audit (?callable) and $this->today (callable returning Y-m-d).
 *
 * Access: the administrator sees and changes everything; a staff member works
 * within the programmes owned by an org unit in their scope (U1c). Calendar
 * changes, norms, freezes and reopening are administrator only.
 */
trait UniversityTermSupport
{
    use UniversityCurriculumSupport;

    private function assertReady(array $actor): void
    {
        if (!$this->model->isAvailable()) {
            throw new UniversityException(503, 'Academic calendar and attendance are not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('Academic calendar and attendance are only available when the institution type is University.', 'NOT_A_UNIVERSITY');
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
            throw new UniversityException(403, 'This belongs to a programme outside your scope.', 'FORBIDDEN');
        }
    }

    /** Strict YYYY-MM-DD; null when empty and allowed. */
    private function date($value, string $field, array &$errors, bool $required, string $label): ?string
    {
        if ($value === null || $value === '') {
            if ($required) {
                $errors[$field] = $label . ' is required (YYYY-MM-DD).';
            }

            return null;
        }
        $text = is_string($value) ? trim($value) : '';
        $date = DateTime::createFromFormat('!Y-m-d', $text);
        if ($date === false || $date->format('Y-m-d') !== $text) {
            $errors[$field] = $label . ' must be a date (YYYY-MM-DD).';

            return null;
        }

        return $text;
    }

    private function name(array $row): string
    {
        return trim(($row['firstname'] ?? '') . ' ' . ($row['lastname'] ?? ''));
    }

    private function log(array $actor, string $action, int $id, array $old, array $new, string $remarks): void
    {
        if ($this->audit === null) {
            return;
        }
        try {
            ($this->audit)(['user_id' => $actor['id'], 'user_type' => !empty($actor['is_admin']) ? 'admin' : 'staff', 'module' => 'UniversityCalendar', 'action_type' => $action, 'record_id' => $id, 'old_data' => $old, 'new_data' => $new, 'remarks' => $remarks]);
        } catch (Throwable $e) {
            log_message('error', 'University calendar audit: ' . $e->getMessage());
        }
    }
}
