<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';
require_once __DIR__ . '/UniversityCurriculumSupport.php';

/**
 * Shared checks of the U5a exam services. Expects $this->model
 * (UniversityExamModel), $this->scopes (UniversityScopeService),
 * $this->audit (?callable), $this->today (callable Y-m-d) and $this->now
 * (callable Y-m-d H:i:s).
 *
 * Access (E5-Q1): the exam office is the administrator plus any staff member
 * holding the coe (Controller of Examinations) position; it sees and does
 * everything. Other staff work on the forms of programmes owned by an org
 * unit in their scope (U1c): verify forms, record fees, read the timetable,
 * seating and their own duties.
 */
trait UniversityExamSupport
{
    use UniversityCurriculumSupport;

    /** @var array<int,bool> */
    private array $examOfficeCache = [];

    private function assertReady(array $actor): void
    {
        if (!$this->model->isAvailable()) {
            throw new UniversityException(503, 'University examinations are not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('University examinations are only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
    }

    private function isExamOffice(array $actor): bool
    {
        if (!empty($actor['is_admin'])) {
            return true;
        }

        return $this->examOfficeCache[$actor['id']] ??= $this->model->holdsPosition($actor['branch_id'], $actor['id'], 'coe', ($this->today)());
    }

    private function assertExamOffice(array $actor): void
    {
        if (!$this->isExamOffice($actor)) {
            throw new UniversityException(403, 'Only the exam office (administrator or Controller of Examinations) can do this.', 'FORBIDDEN');
        }
    }

    /** @return list<int>|null null = every unit (exam office) */
    private function unitScope(array $actor): ?array
    {
        return $this->isExamOffice($actor) ? null : $this->scopes->unitIdsFor($actor['branch_id'], $actor['id']);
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

    /** HH:MM or HH:MM:SS, returned as HH:MM:SS. */
    private function time($value, string $field, array &$errors, string $label): ?string
    {
        $text = is_string($value) ? trim($value) : '';
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:([0-5]\d))?$/', $text, $m)) {
            $errors[$field] = $label . ' must be a time (HH:MM).';

            return null;
        }

        return $m[1] . ':' . $m[2] . ':' . ($m[4] ?? '00');
    }

    private function money($value, string $field, array &$errors, bool $nullable, string $label): ?string
    {
        return $this->decimal($value, 2, 999999, $field, $errors, $nullable, $label);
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
            ($this->audit)(['user_id' => $actor['id'], 'user_type' => !empty($actor['is_admin']) ? 'admin' : 'staff', 'module' => 'UniversityExams', 'action_type' => $action, 'record_id' => $id, 'old_data' => $old, 'new_data' => $new, 'remarks' => $remarks]);
        } catch (Throwable $e) {
            log_message('error', 'University exams audit: ' . $e->getMessage());
        }
    }

    /** Session of the branch; 404 otherwise. */
    private function requireSession(array $actor, int $id): array
    {
        $row = $id > 0 ? $this->model->findSession($actor['branch_id'], $id) : null;
        if ($row === null) {
            throw UniversityException::notFound('Exam session not found.');
        }

        return $row;
    }

    /** Form the actor may see (scope checked); 404 otherwise. */
    private function requireForm(array $actor, int $id): array
    {
        $row = $id > 0 ? $this->model->findForm($actor['branch_id'], $id) : null;
        if ($row === null) {
            throw UniversityException::notFound('Exam form not found.');
        }
        $this->assertInScope($actor, (int) $row['org_unit_id']);

        return $row;
    }
}
