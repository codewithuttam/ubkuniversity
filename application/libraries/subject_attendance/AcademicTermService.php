<?php

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/SubjectAttendanceException.php';

/**
 * Academic terms (semesters) of the active session: list, create, update,
 * delete. A term must lie inside the session dates and must not overlap
 * another term of the same session.
 *
 * Used by api/academic_terms and by the subject-wise attendance reports
 * (term_id filter, semester-wise percentages).
 */
class AcademicTermService
{
    private AcademicTermModel $model;

    public function __construct(AcademicTermModel $model)
    {
        $this->model = $model;
    }

    public function assertAvailable(): void
    {
        if (!$this->model->isAvailable()) {
            throw new SubjectAttendanceException(
                503,
                'Semesters are not set up for this institute yet. Run database/academic_terms_migration.sql.',
                'MODULE_NOT_INSTALLED'
            );
        }
    }

    /**
     * @return array{session:?array{start_date:string,end_date:string},terms:list<array<string,mixed>>}
     */
    public function list(int $branchId, int $sessionId): array
    {
        $this->assertAvailable();

        return [
            'session' => $this->model->sessionDates($branchId, $sessionId),
            'terms'   => $this->model->forSession($branchId, $sessionId),
        ];
    }

    /**
     * A term of the session, or 404.
     *
     * @return array<string,mixed>
     */
    public function get(int $branchId, int $sessionId, int $termId): array
    {
        $this->assertAvailable();
        $term = $termId > 0 ? $this->model->find($branchId, $termId) : null;
        if ($term === null || $term['session_id'] !== $sessionId) {
            throw SubjectAttendanceException::notFound('Semester not found in the active session.');
        }

        return $term;
    }

    /**
     * @param array<string,mixed> $body {name, start_date, end_date, sort_order?}
     * @return array<string,mixed>
     */
    public function create(int $branchId, int $sessionId, int $userId, array $body): array
    {
        $this->assertAvailable();
        $data = $this->validate($branchId, $sessionId, $body, null);
        $id = $this->model->insert($data + [
            'fk_branchID' => $branchId,
            'session_id'  => $sessionId,
            'created_by'  => $userId,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);

        return $this->get($branchId, $sessionId, $id);
    }

    /**
     * @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public function update(int $branchId, int $sessionId, int $termId, array $body): array
    {
        $term = $this->get($branchId, $sessionId, $termId);
        $data = $this->validate($branchId, $sessionId, $body + [
            'name'       => $term['name'],
            'start_date' => $term['start_date'],
            'end_date'   => $term['end_date'],
            'sort_order' => $term['sort_order'],
        ], $termId);
        $this->model->update($termId, $data + ['updated_at' => date('Y-m-d H:i:s')]);

        return $this->get($branchId, $sessionId, $termId);
    }

    /**
     * Deleting a term never deletes attendance; it only removes the range.
     *
     * @return array{id:int}
     */
    public function delete(int $branchId, int $sessionId, int $termId): array
    {
        $this->get($branchId, $sessionId, $termId);
        if ($this->model->usedByUniversityCalendar($termId)) {
            throw new SubjectAttendanceException(409, 'This semester follows the university term calendar. Change its dates there instead.', 'IN_USE');
        }
        $this->model->delete($termId);

        return ['id' => $termId];
    }

    /**
     * @param array<string,mixed> $body
     * @return array{name:string,start_date:string,end_date:string,sort_order:int}
     */
    private function validate(int $branchId, int $sessionId, array $body, ?int $exceptId): array
    {
        $errors = [];
        $name = isset($body['name']) && is_scalar($body['name']) ? trim((string) $body['name']) : '';
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'name is required (at most 100 characters).';
        }
        $start = $this->date($body['start_date'] ?? null);
        $end = $this->date($body['end_date'] ?? null);
        if ($start === null) {
            $errors['start_date'] = 'start_date is required (YYYY-MM-DD).';
        }
        if ($end === null) {
            $errors['end_date'] = 'end_date is required (YYYY-MM-DD).';
        }
        if ($start !== null && $end !== null && $end < $start) {
            $errors['end_date'] = 'end_date must be on or after start_date.';
        }
        $sortOrder = isset($body['sort_order']) && is_numeric($body['sort_order']) ? (int) $body['sort_order'] : 1;
        if ($sortOrder < 1 || $sortOrder > 99) {
            $errors['sort_order'] = 'sort_order must be between 1 and 99.';
        }
        if ($errors !== []) {
            throw SubjectAttendanceException::validation($errors);
        }

        $session = $this->model->sessionDates($branchId, $sessionId);
        if ($session !== null && ($start < $session['start_date'] || $end > $session['end_date'])) {
            throw SubjectAttendanceException::validation([
                'start_date' => 'The semester must lie inside the session (' . $session['start_date']
                    . ' to ' . $session['end_date'] . ').',
            ]);
        }
        foreach ($this->model->forSession($branchId, $sessionId) as $other) {
            if ($other['id'] === $exceptId) {
                continue;
            }
            if (strcasecmp($other['name'], $name) === 0) {
                throw SubjectAttendanceException::validation(['name' => 'Another semester already has this name.']);
            }
            if ($start <= $other['end_date'] && $end >= $other['start_date']) {
                throw SubjectAttendanceException::validation([
                    'start_date' => 'The dates overlap ' . $other['name'] . ' (' . $other['start_date']
                        . ' to ' . $other['end_date'] . ').',
                ]);
            }
        }

        return [
            'name'       => $name,
            'start_date' => (string) $start,
            'end_date'   => (string) $end,
            'sort_order' => $sortOrder,
        ];
    }

    /**
     * @param mixed $value
     */
    private function date($value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) ? $value : null;
    }
}
