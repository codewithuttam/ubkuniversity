<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Timetable business logic service.
 */
class TimetableService
{
    private const DAYS = array(
        'monday',
        'tuesday',
        'wednesday',
        'thursday',
        'friday',
        'saturday',
        'sunday',
    );

    /** @var CI_Controller */
    private $ci;

    /** @var Timetable_model */
    private $timetableModel;

    public function __construct()
    {
        $this->ci =& get_instance();
        $this->ci->load->database();
        $this->ci->load->model('Timetable_model');
        $this->timetableModel = $this->ci->Timetable_model;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function save(array $payload): array
    {
        return $this->persistTimetable($payload, true);
    }

    /**
     * Same as save() but skips class/teacher time-conflict checks, so colleges
     * can record combined classes (one teacher, several classes, same slot).
     * Payload shape/format validation still applies.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function saveManual(array $payload): array
    {
        return $this->persistTimetable($payload, false);
    }

    /**
     * @param array<string, mixed> $payload
     * @param bool $checkConflicts
     * @return array<string, mixed>
     */
    private function persistTimetable(array $payload, bool $checkConflicts): array
    {
        $data = $this->validateSavePayload($payload);

        $classId = $data['class_id'];
        $sectionId = $data['section_id'];
        $academicYear = $data['session_id'];
        $days = $data['days'];

        $masterId = $this->timetableModel->getOrCreateMaster($classId, $sectionId, $academicYear);

        if ($checkConflicts) {
            $this->validatePayloadConflicts($days);
            $this->validateTeacherConflictsAgainstDatabase($days, $masterId);
        }

        $rows = $this->prepareDetailRows($masterId, $days);

        $this->ci->db->trans_begin();
        try {
            $this->timetableModel->deleteTimetableRows($masterId);
            $this->timetableModel->bulkInsertRows($rows);
            $this->commitOrRollback();
        } catch (Exception $exception) {
            $this->ci->db->trans_rollback();
            throw new TimetableException('Failed to save timetable', 500, $exception);
        }

        return array(
            'status' => true,
            'message' => 'Timetable saved successfully',
            'data' => array(),
        );
    }

    /**
     * @param int $classId
     * @param int $sectionId
     * @return array<string, mixed>
     */
    public function getClassTimetable(int $classId, int $sectionId): array
    {
        $master = $this->timetableModel->getMaster($classId, $sectionId);
        if ($master === null) {
            return array(
                'status' => true,
                'message' => 'No timetable found',
                'data' => array(),
            );
        }

        $rows = $this->timetableModel->getClassTimetable((int) $master['id']);
        $grouped = $this->groupByDay($rows);

        return array(
            'status' => true,
            'message' => 'Timetable fetched successfully',
            'data' => array(
                'master' => $master,
                'days' => $grouped,
            ),
        );
    }

    /**
     * @param int $teacherId
     * @return array<string, mixed>
     */
    public function getTeacherTimetable(int $teacherId): array
    {
        if ($teacherId <= 0) {
            throw new ValidationException('Invalid teacher_id', 400);
        }

        $rows = $this->timetableModel->getTeacherTimetable($teacherId);

        return array(
            'status' => true,
            'message' => 'Timetable fetched successfully',
            'data' => $rows,
        );
    }

    /**
     * @param int $classId
     * @param int $sectionId
     * @return array<string, mixed>
     */
    public function deleteTimetable(int $classId, int $sectionId): array
    {
        if ($classId <= 0 || $sectionId <= 0) {
            throw new ValidationException('Invalid class_id or section_id', 400);
        }

        $master = $this->timetableModel->getMaster($classId, $sectionId);
        if ($master === null) {
            return array(
                'status' => true,
                'message' => 'No timetable found',
                'data' => array(),
            );
        }

        $this->ci->db->trans_begin();
        try {
            $this->timetableModel->deleteMaster((int) $master['id']);
            $this->commitOrRollback();
        } catch (Exception $exception) {
            $this->ci->db->trans_rollback();
            throw new TimetableException('Failed to delete timetable', 500, $exception);
        }

        return array(
            'status' => true,
            'message' => 'Timetable deleted successfully',
            'data' => array(),
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function validateSavePayload(array $payload): array
    {
        $classId = $this->requirePositiveInt($payload, 'class_id');
        $sectionId = $this->requirePositiveInt($payload, 'section_id');
        $academicYear = $this->requireNonEmptyString($payload, 'session_id');

        $days = $payload['days'] ?? null;
        if (!is_array($days) || $days === array()) {
            throw new ValidationException('days is required', 400);
        }

        $normalizedDays = $this->normalizeDays($days);

        return array(
            'class_id' => $classId,
            'section_id' => $sectionId,
            'session_id' => $academicYear,
            'days' => $normalizedDays,
        );
    }

    /**
     * @param array<int, mixed> $days
     * @return array<int, array<string, mixed>>
     */
    private function normalizeDays(array $days): array
    {
        $result = array();

        foreach ($days as $dayItem) {
            if (!is_array($dayItem)) {
                throw new ValidationException('Invalid days format', 400);
            }

            $dayName = isset($dayItem['day']) ? strtolower(trim((string) $dayItem['day'])) : '';
            if ($dayName === '' || !in_array($dayName, self::DAYS, true)) {
                throw new ValidationException('Invalid day value', 400);
            }

            $args = $dayItem['args'] ?? null;
            if (!is_array($args)) {
                throw new ValidationException('args is required for each day', 400);
            }

            $normalizedArgs = $this->normalizeDayArgs($dayName, $args);
            $result[] = array(
                'day' => $dayName,
                'args' => $normalizedArgs,
            );
        }

        return $result;
    }

    /**
     * @param string $dayName
     * @param array<int, mixed> $args
     * @return array<int, array<string, mixed>>
     */
    private function normalizeDayArgs(string $dayName, array $args): array
    {
        $result = array();
        $orderNoSeen = array();

        foreach ($args as $row) {
            if (!is_array($row)) {
                throw new ValidationException('Invalid args format for ' . $dayName, 400);
            }

            $orderNo = $this->requirePositiveInt($row, 'order_no');
            if (isset($orderNoSeen[$orderNo])) {
                throw new ValidationException('Duplicate order_no for ' . $dayName, 400);
            }
            $orderNoSeen[$orderNo] = true;

            $isBreak = $this->optionalBoolInt($row, 'is_break');
            $timeFrom = $this->requireTime($row, 'time_from');
            $timeTo = $this->requireTime($row, 'time_to');
            $this->assertTimeRange($timeFrom, $timeTo);

            $subjectId = $this->optionalPositiveIntOrNull($row, 'subject_id');
            $teacherId = $this->optionalPositiveIntOrNull($row, 'teacher_id');
            $roomNo = $this->optionalString($row, 'room_no');

            $result[] = array(
                'order_no' => $orderNo,
                'subject_id' => $subjectId,
                'teacher_id' => $teacherId,
                'room_no' => $roomNo,
                'time_from' => $timeFrom,
                'time_to' => $timeTo,
                'is_break' => $isBreak ? 1 : 0,
            );
        }

        usort($result, static function (array $a, array $b): int {
            return $a['order_no'] <=> $b['order_no'];
        });

        return $result;
    }

    /**
     * @param array<int, array<string, mixed>> $days
     * @return void
     */
    private function validatePayloadConflicts(array $days): void
    {
        foreach ($days as $dayItem) {
            $dayName = (string) $dayItem['day'];
            $rows = (array) $dayItem['args'];

            $this->assertNoOverlapsForClass($dayName, $rows);
            $this->assertNoOverlapsForTeachers($dayName, $rows);
        }
    }

    /**
     * @param string $dayName
     * @param array<int, array<string, mixed>> $rows
     * @return void
     */
    private function assertNoOverlapsForClass(string $dayName, array $rows): void
    {
        $periods = $this->nonBreakRows($rows);

        usort($periods, static function (array $a, array $b): int {
            return strcmp((string) $a['time_from'], (string) $b['time_from']);
        });

        $previous = null;
        foreach ($periods as $period) {
            if ($previous !== null && $this->isOverlapping($previous['time_from'], $previous['time_to'], $period['time_from'], $period['time_to'])) {
                throw new ConflictException('Class has overlapping periods on ' . $dayName, 409);
            }
            $previous = $period;
        }
    }

    /**
     * @param string $dayName
     * @param array<int, array<string, mixed>> $rows
     * @return void
     */
    private function assertNoOverlapsForTeachers(string $dayName, array $rows): void
    {
        $periods = $this->nonBreakRows($rows);
        $byTeacher = array();

        foreach ($periods as $period) {
            $teacherId = $period['teacher_id'] ?? null;
            if (!is_int($teacherId) || $teacherId <= 0) {
                continue;
            }

            if (!isset($byTeacher[$teacherId])) {
                $byTeacher[$teacherId] = array();
            }
            $byTeacher[$teacherId][] = $period;
        }

        foreach ($byTeacher as $teacherId => $teacherPeriods) {
            usort($teacherPeriods, static function (array $a, array $b): int {
                return strcmp((string) $a['time_from'], (string) $b['time_from']);
            });

            $previous = null;
            foreach ($teacherPeriods as $period) {
                if ($previous !== null && $this->isOverlapping($previous['time_from'], $previous['time_to'], $period['time_from'], $period['time_to'])) {
                    throw new ConflictException('Teacher conflict on ' . $dayName, 409);
                }
                $previous = $period;
            }
        }
    }

    /**
     * @param array<int, array<string, mixed>> $days
     * @param int $excludeMasterId
     * @return void
     */
    private function validateTeacherConflictsAgainstDatabase(array $days, int $excludeMasterId): void
    {
        foreach ($days as $dayItem) {
            $dayName = (string) $dayItem['day'];
            $rows = (array) $dayItem['args'];

            foreach ($rows as $row) {
                $isBreak = isset($row['is_break']) && (int) $row['is_break'] === 1;
                if ($isBreak) {
                    continue;
                }

                $teacherId = $row['teacher_id'] ?? null;
                if (!is_int($teacherId) || $teacherId <= 0) {
                    continue;
                }

                $hasConflict = $this->timetableModel->checkTeacherConflict(
                    $teacherId,
                    $dayName,
                    (string) $row['time_from'],
                    (string) $row['time_to'],
                    $excludeMasterId
                );

                if ($hasConflict) {
                    throw new ConflictException('Teacher already assigned at this time', 409);
                }
            }
        }
    }

    /**
     * @param int $masterId
     * @param array<int, array<string, mixed>> $days
     * @return array<int, array<string, mixed>>
     */
    private function prepareDetailRows(int $masterId, array $days): array
    {
        $now = date('Y-m-d H:i:s');
        $rows = array();

        foreach ($days as $dayItem) {
            $dayName = (string) $dayItem['day'];
            $args = (array) $dayItem['args'];

            foreach ($args as $row) {
                $rows[] = array(
                    'timetable_master_id' => $masterId,
                    'day_name' => $dayName,
                    'order_no' => (int) $row['order_no'],
                    'subject_id' => $row['subject_id'],
                    'teacher_id' => $row['teacher_id'],
                    'room_no' => $row['room_no'],
                    'time_from' => (string) $row['time_from'],
                    'time_to' => (string) $row['time_to'],
                    'is_break' => (int) $row['is_break'],
                    'created_at' => $now,
                    'updated_at' => $now,
                );
            }
        }

        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function groupByDay(array $rows): array
    {
        $result = array();
        foreach ($rows as $row) {
            $day = isset($row['day_name']) ? strtolower((string) $row['day_name']) : '';
            if ($day === '') {
                continue;
            }

            if (!isset($result[$day])) {
                $result[$day] = array();
            }

            $result[$day][] = $row;
        }

        return $result;
    }

    /**
     * @return void
     */
    private function commitOrRollback(): void
    {
        if ($this->ci->db->trans_status() === false) {
            $this->ci->db->trans_rollback();
            throw new TimetableException('Database transaction failed', 500);
        }

        $this->ci->db->trans_commit();
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function nonBreakRows(array $rows): array
    {
        $result = array();
        foreach ($rows as $row) {
            $isBreak = isset($row['is_break']) && (int) $row['is_break'] === 1;
            if ($isBreak) {
                continue;
            }
            $result[] = $row;
        }

        return $result;
    }

    /**
     * @param string $fromA
     * @param string $toA
     * @param string $fromB
     * @param string $toB
     * @return bool
     */
    private function isOverlapping(string $fromA, string $toA, string $fromB, string $toB): bool
    {
        return $fromA < $toB && $toA > $fromB;
    }

    /**
     * @param array<string, mixed> $data
     * @param string $key
     * @return int
     */
    private function requirePositiveInt(array $data, string $key): int
    {
        $value = $data[$key] ?? null;
        if (!is_numeric($value)) {
            throw new ValidationException($key . ' is required', 400);
        }

        $intValue = (int) $value;
        if ($intValue <= 0) {
            throw new ValidationException('Invalid ' . $key, 400);
        }

        return $intValue;
    }

    /**
     * @param array<string, mixed> $data
     * @param string $key
     * @return string
     */
    private function requireNonEmptyString(array $data, string $key): string
    {
        $value = isset($data[$key]) ? trim((string) $data[$key]) : '';
        if ($value === '') {
            throw new ValidationException($key . ' is required', 400);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $data
     * @param string $key
     * @return string
     */
    private function requireTime(array $data, string $key): string
    {
        $value = isset($data[$key]) ? trim((string) $data[$key]) : '';
        if ($value === '') {
            throw new ValidationException($key . ' is required', 400);
        }

        if (!preg_match('/^([01]\\d|2[0-3]):[0-5]\\d(:[0-5]\\d)?$/', $value)) {
            throw new ValidationException('Invalid ' . $key, 400);
        }

        return strlen($value) === 5 ? $value . ':00' : $value;
    }

    /**
     * @param string $from
     * @param string $to
     * @return void
     */
    private function assertTimeRange(string $from, string $to): void
    {
        if ($from >= $to) {
            throw new ValidationException('time_from must be less than time_to', 400);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param string $key
     * @return int|null
     */
    private function optionalPositiveIntOrNull(array $data, string $key): ?int
    {
        if (!array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') {
            return null;
        }

        if (!is_numeric($data[$key])) {
            throw new ValidationException('Invalid ' . $key, 400);
        }

        $value = (int) $data[$key];
        if ($value <= 0) {
            return null;
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $data
     * @param string $key
     * @return bool
     */
    private function optionalBoolInt(array $data, string $key): bool
    {
        if (!array_key_exists($key, $data)) {
            return false;
        }

        $value = $data[$key];
        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value === 1;
        }

        return false;
    }

    /**
     * @param array<string, mixed> $data
     * @param string $key
     * @return string|null
     */
    private function optionalString(array $data, string $key): ?string
    {
        if (!array_key_exists($key, $data) || $data[$key] === null) {
            return null;
        }

        $value = trim((string) $data[$key]);
        return $value === '' ? null : $value;
    }
}

class TimetableException extends RuntimeException
{
}

class ValidationException extends TimetableException
{
}

class ConflictException extends TimetableException
{
}
