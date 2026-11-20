<?php

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/SubjectAttendanceBase.php';

/**
 * Substitute teachers: an admin hands one timetable lecture on one date to
 * another teacher. The substitute then sees the lecture in "My lectures"
 * and marks it; the timetable teacher cannot mark it that day. The marked
 * lecture stores teacher_id = substitute and substitute_for_teacher_id =
 * timetable teacher.
 *
 * Stored per (class, section, date, order_no) because timetable_details ids
 * change whenever the timetable is saved.
 */
class SubjectAttendanceSubstituteService extends SubjectAttendanceBase
{
    private const MAX_LIST_DAYS = 92;

    /**
     * Assign (or replace) the substitute of one lecture.
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $body timetable_detail_id, date, substitute_teacher_id, reason?
     * @return array<string,mixed>
     */
    public function assign(array $actor, array $body): array
    {
        $this->assertAdmin($actor, 'Only an administrator can assign substitute teachers.');
        $this->assertInstalled();
        $errors = [];
        $detailId = isset($body['timetable_detail_id']) && is_numeric($body['timetable_detail_id'])
            ? (int) $body['timetable_detail_id']
            : 0;
        if ($detailId <= 0) {
            $errors['timetable_detail_id'] = 'timetable_detail_id is required.';
        }
        $date = $this->parseDate($body['date'] ?? null);
        if ($date === null) {
            $errors['date'] = 'date is required (YYYY-MM-DD).';
        }
        $teacherId = isset($body['substitute_teacher_id']) && is_numeric($body['substitute_teacher_id'])
            ? (int) $body['substitute_teacher_id']
            : 0;
        if ($teacherId <= 0) {
            $errors['substitute_teacher_id'] = 'substitute_teacher_id is required.';
        }
        $reason = isset($body['reason']) && is_scalar($body['reason']) ? trim((string) $body['reason']) : '';
        if (mb_strlen($reason) > 255) {
            $errors['reason'] = 'reason can be at most 255 characters.';
        }
        if ($errors !== []) {
            throw SubjectAttendanceException::validation($errors);
        }

        $slot = $this->slotForDate($actor, $detailId, (string) $date);
        $this->assertAssignable($actor, $slot, (string) $date, $teacherId);

        $now = date('Y-m-d H:i:s');
        $data = [
            'subject_id'            => (int) $slot['subject_id'],
            'time_from'             => $slot['time_from'],
            'time_to'               => $slot['time_to'],
            'timetable_detail_id'   => $detailId,
            'original_teacher_id'   => $this->intOrNull($slot['teacher_id']),
            'substitute_teacher_id' => $teacherId,
            'reason'                => $reason !== '' ? $reason : null,
        ];
        $existing = $slot['substitute'];
        if ($existing !== null) {
            $this->model->updateSubstitute($existing['substitute_id'], $data + ['updated_at' => $now]);
            $id = $existing['substitute_id'];
        } else {
            $id = $this->model->insertSubstitute($data + [
                'fk_branchID'     => $actor['branch_id'],
                'session_id'      => $actor['session_id'],
                'class_id'        => (int) $slot['class_id'],
                'section_id'      => (int) $slot['section_id'],
                'attendance_date' => $date,
                'order_no'        => (int) $slot['order_no'],
                'created_by_type' => $actor['type'],
                'created_by_id'   => $actor['id'],
                'created_at'      => $now,
            ]);
        }

        return $this->substituteOut($this->find($actor, $id)) + ['replaced' => $existing !== null];
    }

    /**
     * Admin: every assignment (filters: date | from..to, teacher_id).
     * Teacher: assignments where they are the substitute or the timetable
     * teacher.
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query date?, from?, to?, teacher_id?, class_id?, section_id?
     * @return list<array<string,mixed>>
     */
    public function list(array $actor, array $query): array
    {
        $this->assertStaff($actor);
        $this->assertInstalled();
        $filters = [];
        if (!empty($query['date'])) {
            $filters['date'] = $this->dateParam($query, 'date', $this->today);
        } else {
            $filters['from'] = $this->dateParam($query, 'from', $this->today);
            $filters['to'] = $this->dateParam($query, 'to', date('Y-m-d', strtotime($filters['from'] . ' +30 days')));
            $tooLong = $this->daysBetween($filters['from'], $filters['to']) > self::MAX_LIST_DAYS;
            if ($filters['to'] < $filters['from'] || $tooLong) {
                throw SubjectAttendanceException::validation([
                    'to' => 'to must be on or after from, at most ' . self::MAX_LIST_DAYS . ' days later.',
                ]);
            }
        }
        foreach (['class_id', 'section_id'] as $key) {
            if (($value = $this->optionalId($query, $key)) !== null) {
                $filters[$key] = $value;
            }
        }
        $teacherId = $actor['type'] === self::ACTOR_TEACHER ? $actor['id'] : $this->optionalId($query, 'teacher_id');
        if ($teacherId !== null) {
            $filters['either_teacher'] = $teacherId;
        }

        return array_map(
            fn(array $row): array => $this->substituteOut($row),
            $this->model->substitutes($actor['branch_id'], $actor['session_id'], $filters)
        );
    }

    /**
     * @param array<string,mixed> $actor
     * @return array{substitute_id:int}
     */
    public function remove(array $actor, int $substituteId): array
    {
        $this->assertAdmin($actor, 'Only an administrator can remove substitute teachers.');
        $this->assertInstalled();
        $row = $this->find($actor, $substituteId);
        $lecture = $this->model->findLecture(
            $actor['branch_id'],
            $actor['session_id'],
            (int) $row['class_id'],
            (int) $row['section_id'],
            (string) $row['attendance_date'],
            (int) $row['order_no']
        );
        if ($lecture !== null) {
            throw SubjectAttendanceException::conflict(
                'The substitute already marked this lecture. Delete the lecture attendance first if it was wrong.',
                'ALREADY_MARKED'
            );
        }
        $this->model->deleteSubstitute($substituteId);

        return ['substitute_id' => $substituteId];
    }

    // ------------------------------------------------------------------

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $slot
     */
    private function assertAssignable(array $actor, array $slot, string $date, int $teacherId): void
    {
        $holiday = $this->model->holidayOn($actor['branch_id'], $actor['session_id'], $date);
        if ($holiday !== null) {
            throw SubjectAttendanceException::conflict('The date is a holiday (' . $holiday['title'] . ').', 'HOLIDAY');
        }
        if ($this->lectureForTarget($actor, $slot, $date) !== null) {
            throw SubjectAttendanceException::conflict(
                'This lecture is already marked. Correct it as an admin instead.',
                'ALREADY_MARKED'
            );
        }
        if ($teacherId === $this->intOrNull($slot['teacher_id'])) {
            throw SubjectAttendanceException::validation([
                'substitute_teacher_id' => 'The substitute must be a different teacher from the timetable teacher.',
            ]);
        }
        $staff = $this->model->staffMember($actor['branch_id'], $teacherId);
        if ($staff === null || !$staff['is_active']) {
            throw SubjectAttendanceException::validation([
                'substitute_teacher_id' => 'Teacher not found or not active.',
            ]);
        }
    }

    /**
     * @param array<string,mixed> $actor
     * @return array<string,mixed>
     */
    private function find(array $actor, int $substituteId): array
    {
        $rows = $substituteId > 0
            ? $this->model->substitutes($actor['branch_id'], $actor['session_id'], ['id' => $substituteId])
            : [];
        if ($rows === []) {
            throw SubjectAttendanceException::notFound('Substitute assignment not found.');
        }

        return $rows[0];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function substituteOut(array $row): array
    {
        return [
            'substitute_id'           => (int) $row['id'],
            'attendance_date'         => $row['attendance_date'],
            'day_name'                => $this->dayName((string) $row['attendance_date']),
            'order_no'                => (int) $row['order_no'],
            'time_from'               => $row['time_from'],
            'time_to'                 => $row['time_to'],
            'class_id'                => (int) $row['class_id'],
            'class_name'              => $row['class_name'],
            'section_id'              => (int) $row['section_id'],
            'section_name'            => $row['section_name'],
            'subject_id'              => (int) $row['subject_id'],
            'subject_name'            => $row['subject_name'],
            'timetable_detail_id'     => $this->intOrNull($row['timetable_detail_id']),
            'original_teacher_id'     => $this->intOrNull($row['original_teacher_id']),
            'original_teacher_name'   => $this->nameOrNull($row['original_teacher_name']),
            'substitute_teacher_id'   => (int) $row['substitute_teacher_id'],
            'substitute_teacher_name' => $this->nameOrNull($row['substitute_teacher_name']),
            'reason'                  => $row['reason'],
            'created_at'              => $row['created_at'],
            'updated_at'              => $row['updated_at'],
        ];
    }

    private function assertInstalled(): void
    {
        if (!$this->model->isAvailable() || !$this->model->substitutesAvailable()) {
            throw new SubjectAttendanceException(
                503,
                'Substitute teachers are not set up yet. Run database/subject_wise_attendance_migration.sql.',
                'MODULE_NOT_INSTALLED'
            );
        }
    }
}
