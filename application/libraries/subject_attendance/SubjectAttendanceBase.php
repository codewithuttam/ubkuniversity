<?php

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/SubjectAttendanceException.php';
require_once __DIR__ . '/SubjectAttendanceCalculator.php';

/**
 * Shared rules of the subject-wise (lecture-wise) attendance services:
 * the feature gate, who may see / mark what, date and semester ranges, and
 * how lectures are described in responses.
 *
 * Terms used everywhere:
 *   slot / target  a lecture that can be marked: a timetable slot on a date
 *                  (lecture_type regular, maybe with a substitute teacher),
 *                  an extra lecture outside the timetable, or an already
 *                  marked lecture loaded by id
 *   lecture        a marked lecture (subject_attendance_master row)
 *
 * Actors (built by the controllers from the JWT):
 *   admin   - role "school", "staff" (web panel) or "principal": every lecture
 *   teacher - teacher app login (numeric role, ID = staff.id): own lectures
 *   student - student app: own attendance only
 */
abstract class SubjectAttendanceBase
{
    public const ACTOR_ADMIN = 'admin';
    public const ACTOR_TEACHER = 'teacher';
    public const ACTOR_STUDENT = 'student';

    public const TYPE_REGULAR = 'regular';
    public const TYPE_EXTRA = 'extra';

    protected const ENABLED_MODES = ['period', 'both'];
    protected const SESSION_START = '2000-01-01';

    protected SubjectAttendanceModel $model;
    /** @var array<string,mixed> */
    protected array $config;
    /** @var callable(int,string):?string */
    protected $feature;
    protected string $today;
    protected SubjectAttendanceCalculator $calculator;
    protected ?AcademicTermService $terms;

    /**
     * @param array<string,mixed> $config config/subject_attendance.php
     * @param callable(int,string):?string $feature (branchId, featureKey) => value
     */
    public function __construct(
        SubjectAttendanceModel $model,
        array $config,
        callable $feature,
        string $today,
        ?AcademicTermService $terms = null
    ) {
        $this->model = $model;
        $this->config = $config + [
            'statuses'            => [
                'P' => ['label' => 'Present', 'counts_as' => 'present'],
                'A' => ['label' => 'Absent', 'counts_as' => 'absent'],
            ],
            'absent_status'       => 'A',
            'teacher_edit_days'   => 0,
            'allow_substitute'    => false,
            'default_min_percent' => 75,
            'max_report_days'     => 400,
        ];
        $this->feature = $feature;
        $this->today = $today;
        $this->terms = $terms;
        $this->calculator = new SubjectAttendanceCalculator($this->config['statuses']);
    }

    /**
     * Throws unless the institute uses subject-wise attendance and the
     * tables exist.
     */
    public function assertEnabled(int $branchId): void
    {
        $mode = $this->mode($branchId);
        if (!in_array($mode, self::ENABLED_MODES, true)) {
            throw SubjectAttendanceException::forbidden(
                'Subject-wise attendance is not enabled for this institute (attendance mode: ' . $mode
                    . '). Enable it in Institution Profile settings.',
                'FEATURE_DISABLED'
            );
        }
        if (!$this->model->isAvailable()) {
            throw new SubjectAttendanceException(
                503,
                'Subject-wise attendance is not set up for this institute yet.'
                    . ' Run database/subject_wise_attendance_migration.sql.',
                'MODULE_NOT_INSTALLED'
            );
        }
    }

    protected function mode(int $branchId): string
    {
        $mode = ($this->feature)($branchId, 'student_attendance_mode');

        return is_string($mode) && $mode !== '' ? $mode : 'daily';
    }

    // ------------------------------------------------------------------
    // Slots of a day (timetable + substitutes)
    // ------------------------------------------------------------------

    /**
     * Timetable slots of the date with their substitute applied. With a
     * teacher id, only the slots that teacher takes on that date: their own
     * (unless given to a substitute) and the ones they substitute.
     *
     * @param array<string,mixed> $actor
     * @param array{class_id?:int,section_id?:int} $filters
     * @return list<array<string,mixed>>
     */
    protected function slotsForDate(array $actor, string $date, array $filters, ?int $teacherId): array
    {
        $dayName = $this->dayName($date);
        $base = array_intersect_key($filters, ['class_id' => 1, 'section_id' => 1]);
        $substitutes = [];
        $rows = $this->model->substitutes($actor['branch_id'], $actor['session_id'], $base + ['date' => $date]);
        foreach ($rows as $row) {
            $substitutes[$this->slotKey($row)] = $row;
        }

        if ($teacherId === null) {
            $slots = $this->model->timetableSlots($dayName, $base);
        } else {
            $slots = $this->model->timetableSlots($dayName, $base + ['teacher_id' => $teacherId]);
            foreach ($substitutes as $row) {
                if ((int) $row['substitute_teacher_id'] !== $teacherId) {
                    continue;
                }
                $classSlots = $this->model->timetableSlots($dayName, [
                    'class_id'   => (int) $row['class_id'],
                    'section_id' => (int) $row['section_id'],
                ]);
                foreach ($classSlots as $slot) {
                    if ((int) $slot['order_no'] === (int) $row['order_no']) {
                        $slots[] = $slot;
                    }
                }
            }
        }

        $result = [];
        foreach ($slots as $slot) {
            $slot = $this->withSubstitute($slot, $substitutes[$this->slotKey($slot)] ?? null);
            if ($teacherId !== null && $slot['effective_teacher_id'] !== $teacherId) {
                continue;
            }
            $result[$this->slotKey($slot)] = $slot;
        }

        return array_values($result);
    }

    /**
     * Adds lecture_type, the substitute block and effective_teacher_id
     * (who takes the lecture) to a timetable slot.
     *
     * @param array<string,mixed> $slot
     * @param array<string,mixed>|null $substitute subject_attendance_substitutes row (+ names)
     * @return array<string,mixed>
     */
    protected function withSubstitute(array $slot, ?array $substitute): array
    {
        $slot['lecture_type'] = self::TYPE_REGULAR;
        $slot['substitute'] = $substitute === null ? null : [
            'substitute_id'         => (int) $substitute['id'],
            'teacher_id'            => (int) $substitute['substitute_teacher_id'],
            'teacher_name'          => $this->nameOrNull($substitute['substitute_teacher_name'] ?? null),
            'original_teacher_id'   => $this->intOrNull($substitute['original_teacher_id']),
            'original_teacher_name' => $this->nameOrNull($substitute['original_teacher_name'] ?? null),
            'reason'                => $substitute['reason'],
        ];
        $slot['effective_teacher_id'] = $substitute !== null
            ? (int) $substitute['substitute_teacher_id']
            : $this->intOrNull($slot['teacher_id']);

        return $slot;
    }

    /**
     * A timetable slot by id, checked against the date's weekday, with its
     * substitute for that date.
     *
     * @param array<string,mixed> $actor
     * @return array<string,mixed>
     */
    protected function slotForDate(array $actor, int $detailId, string $date): array
    {
        $slot = $this->model->timetableSlotById($detailId);
        if ($slot === null || (int) $slot['is_break'] === 1 || (int) ($slot['subject_id'] ?? 0) <= 0) {
            throw SubjectAttendanceException::notFound(
                'Lecture not found in the timetable (it may have been changed - reload the lectures).'
            );
        }
        $dayName = $this->dayName($date);
        if (strtolower((string) $slot['day_name']) !== $dayName) {
            throw SubjectAttendanceException::validation([
                'date' => 'This lecture is on ' . ucfirst((string) $slot['day_name']) . ', but ' . $date
                    . ' is a ' . ucfirst($dayName) . '.',
            ]);
        }
        $substitute = $this->model->findSubstitute(
            $actor['branch_id'],
            $actor['session_id'],
            (int) $slot['class_id'],
            (int) $slot['section_id'],
            $date,
            (int) $slot['order_no']
        );

        return $this->withSubstitute($slot, $substitute);
    }

    /**
     * A marked lecture as a target (to view / correct it by lecture_id).
     *
     * @param array<string,mixed> $lecture subject_attendance_master row (+ names)
     * @return array<string,mixed>
     */
    protected function targetFromLecture(array $lecture): array
    {
        return [
            'timetable_detail_id'  => $this->intOrNull($lecture['timetable_detail_id']),
            'lecture_type'         => (string) $lecture['lecture_type'],
            'day_name'             => $lecture['day_name'],
            'order_no'             => (int) $lecture['order_no'],
            'time_from'            => $lecture['time_from'],
            'time_to'              => $lecture['time_to'],
            'room_no'              => $lecture['room_no'],
            'class_id'             => (int) $lecture['class_id'],
            'class_name'           => $lecture['class_name'] ?? null,
            'section_id'           => (int) $lecture['section_id'],
            'section_name'         => $lecture['section_name'] ?? null,
            'subject_id'           => (int) $lecture['subject_id'],
            'subject_name'         => $lecture['subject_name'] ?? null,
            'subject_code'         => $lecture['subject_code'] ?? null,
            'teacher_id'           => $this->intOrNull($lecture['teacher_id']),
            'teacher_name'         => $lecture['teacher_name'] ?? null,
            'substitute'           => null,
            'effective_teacher_id' => $this->intOrNull($lecture['teacher_id']),
        ];
    }

    // ------------------------------------------------------------------
    // Permissions
    // ------------------------------------------------------------------

    /**
     * Why this actor may not mark the target on the date (null = allowed).
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $target
     */
    protected function editBlockReason(array $actor, string $date, array $target): ?string
    {
        if ($date > $this->today) {
            return 'Attendance cannot be marked for a future date.';
        }
        if ($actor['type'] === self::ACTOR_ADMIN) {
            return null;
        }
        $ownerBlock = $this->ownerBlockReason($actor, $target);
        if ($ownerBlock !== null) {
            return $ownerBlock;
        }
        $days = max(0, (int) $this->config['teacher_edit_days']);
        if ($this->daysBetween($date, $this->today) > $days) {
            return $days === 0
                ? 'Teachers can mark attendance only on the lecture day. Ask an administrator to correct it.'
                : 'Teachers can mark attendance only within ' . $days . ' day(s). Ask an administrator to correct it.';
        }

        return null;
    }

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $target
     */
    private function ownerBlockReason(array $actor, array $target): ?string
    {
        if ($this->config['allow_substitute'] || ($target['effective_teacher_id'] ?? null) === $actor['id']) {
            return null;
        }
        $substitute = $target['substitute'] ?? null;
        if ($substitute !== null && $this->intOrNull($target['teacher_id']) === $actor['id']) {
            return 'A substitute (' . ($substitute['teacher_name'] ?? 'another teacher') . ') is taking this lecture.';
        }

        return 'This lecture is assigned to another teacher.';
    }

    /**
     * Teacher may see a class's data if they teach it (or substitutes are
     * allowed). Admins see everything.
     *
     * @param array<string,mixed> $actor
     */
    protected function assertCanView(array $actor, int $classId, int $sectionId, ?int $slotTeacherId): void
    {
        if ($actor['type'] === self::ACTOR_ADMIN || $this->config['allow_substitute']) {
            return;
        }
        if ($slotTeacherId !== null && $slotTeacherId === $actor['id']) {
            return;
        }
        if (!$this->model->teacherTeaches($actor['id'], $classId, $sectionId)) {
            throw SubjectAttendanceException::forbidden('You do not teach this class.');
        }
    }

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $lecture
     */
    protected function teacherOwnsLecture(array $actor, array $lecture): bool
    {
        return (int) ($lecture['teacher_id'] ?? 0) === $actor['id']
            || (int) ($lecture['substitute_for_teacher_id'] ?? 0) === $actor['id']
            || ($lecture['marked_by_type'] === self::ACTOR_TEACHER && (int) $lecture['marked_by_id'] === $actor['id']);
    }

    /**
     * @param array<string,mixed> $actor
     */
    protected function assertStaff(array $actor): void
    {
        if (!in_array($actor['type'], [self::ACTOR_ADMIN, self::ACTOR_TEACHER], true)) {
            throw SubjectAttendanceException::forbidden('Staff login required.');
        }
    }

    /**
     * @param array<string,mixed> $actor
     */
    protected function assertAdmin(array $actor, string $message): void
    {
        if ($actor['type'] !== self::ACTOR_ADMIN) {
            throw SubjectAttendanceException::forbidden($message);
        }
    }

    // ------------------------------------------------------------------
    // Lookups
    // ------------------------------------------------------------------

    /**
     * @param array<string,mixed> $actor
     * @return array<string,mixed>
     */
    protected function lectureOrFail(array $actor, int $lectureId): array
    {
        $lecture = $lectureId > 0 ? $this->model->lectureById($actor['branch_id'], $lectureId) : null;
        if ($lecture === null || (int) $lecture['session_id'] !== $actor['session_id']) {
            throw SubjectAttendanceException::notFound('Lecture attendance not found.');
        }

        return $lecture;
    }

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $target
     * @return array<string,mixed>|null
     */
    protected function lectureForTarget(array $actor, array $target, string $date): ?array
    {
        return $this->model->findLecture(
            $actor['branch_id'],
            $actor['session_id'],
            (int) $target['class_id'],
            (int) $target['section_id'],
            $date,
            (int) $target['order_no']
        );
    }

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $target
     * @return list<array<string,mixed>>
     */
    protected function rosterFor(array $actor, array $target, string $date): array
    {
        return $this->model->roster(
            $actor['branch_id'],
            $actor['session_id'],
            (int) $target['class_id'],
            (int) $target['section_id'],
            (int) $target['subject_id'],
            $date
        );
    }

    /**
     * @param array<string,mixed> $actor
     * @return list<array<string,mixed>>
     */
    protected function classStudents(array $actor, int $classId, int $sectionId): array
    {
        return $this->model->classStudents($actor['branch_id'], $actor['session_id'], $classId, $sectionId);
    }

    /**
     * Lectures marked on a date, keyed by slotKey().
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $filters only class_id / section_id are used
     * @return array<string,array<string,mixed>>
     */
    protected function markedOn(array $actor, array $filters, string $date): array
    {
        $filters = array_intersect_key($filters, ['class_id' => 1, 'section_id' => 1]) + ['date' => $date];
        $marked = [];
        foreach ($this->model->lectures($actor['branch_id'], $actor['session_id'], $filters) as $lecture) {
            $marked[$this->slotKey($lecture)] = $lecture;
        }

        return $marked;
    }

    /**
     * @param array<string,mixed> $actor
     * @return array<string,mixed>
     */
    protected function currentStudent(array $actor): array
    {
        if ($actor['type'] !== self::ACTOR_STUDENT) {
            throw SubjectAttendanceException::forbidden('Student login required.');
        }
        $student = $this->model->studentSession($actor['branch_id'], $actor['session_id'], $actor['id']);
        if ($student === null) {
            throw SubjectAttendanceException::notFound('Student is not enrolled in the active session.');
        }

        return $student;
    }

    /**
     * @param array<string,mixed> $actor
     * @return array<string,mixed>
     */
    protected function studentBySessionId(array $actor, int $studentSessionId): array
    {
        $row = $studentSessionId > 0
            ? $this->model->studentSessionById($actor['branch_id'], $actor['session_id'], $studentSessionId)
            : null;
        if ($row === null) {
            throw SubjectAttendanceException::notFound('Student not found in the active session.');
        }

        return $row;
    }

    // ------------------------------------------------------------------
    // Output shapes
    // ------------------------------------------------------------------

    /**
     * @param array<string,mixed> $slot target (see slotForDate / targetFromLecture)
     * @return array<string,mixed>
     */
    protected function slotInfo(array $slot, string $date): array
    {
        return [
            'timetable_detail_id' => $this->intOrNull($slot['timetable_detail_id']),
            'lecture_type'        => $slot['lecture_type'] ?? self::TYPE_REGULAR,
            'attendance_date'     => $date,
            'day_name'            => $slot['day_name'],
            'order_no'            => (int) $slot['order_no'],
            'time_from'           => $slot['time_from'],
            'time_to'             => $slot['time_to'],
            'room_no'             => $slot['room_no'],
            'class_id'            => (int) $slot['class_id'],
            'class_name'          => $slot['class_name'],
            'section_id'          => (int) $slot['section_id'],
            'section_name'        => $slot['section_name'],
            'subject_id'          => (int) $slot['subject_id'],
            'subject_name'        => $slot['subject_name'],
            'subject_code'        => $slot['subject_code'],
            'teacher_id'          => $this->intOrNull($slot['teacher_id']),
            'teacher_name'        => $this->nameOrNull($slot['teacher_name'] ?? null),
            'substitute'          => $slot['substitute'] ?? null,
        ];
    }

    /**
     * @param array<string,mixed> $lecture subject_attendance_master row (+ names)
     * @return array<string,mixed>
     */
    protected function lectureOut(array $lecture): array
    {
        if ($lecture === []) {
            return [];
        }

        return [
            'lecture_id'                => (int) $lecture['id'],
            'timetable_detail_id'       => $this->intOrNull($lecture['timetable_detail_id']),
            'lecture_type'              => (string) $lecture['lecture_type'],
            'attendance_date'           => $lecture['attendance_date'],
            'day_name'                  => $lecture['day_name'],
            'order_no'                  => (int) $lecture['order_no'],
            'time_from'                 => $lecture['time_from'],
            'time_to'                   => $lecture['time_to'],
            'room_no'                   => $lecture['room_no'],
            'class_id'                  => (int) $lecture['class_id'],
            'class_name'                => $lecture['class_name'] ?? null,
            'section_id'                => (int) $lecture['section_id'],
            'section_name'              => $lecture['section_name'] ?? null,
            'subject_id'                => (int) $lecture['subject_id'],
            'subject_name'              => $lecture['subject_name'] ?? null,
            'subject_code'              => $lecture['subject_code'] ?? null,
            'teacher_id'                => $this->intOrNull($lecture['teacher_id']),
            'teacher_name'              => $this->nameOrNull($lecture['teacher_name'] ?? null),
            'substitute_for_teacher_id' => $this->intOrNull($lecture['substitute_for_teacher_id']),
            'topic'                     => $lecture['topic'],
            'total_students'            => (int) $lecture['total_students'],
            'present_count'             => (int) $lecture['present_count'],
            'absent_count'              => (int) $lecture['absent_count'],
            'marked_by_type'            => $lecture['marked_by_type'],
            'marked_by_id'              => (int) $lecture['marked_by_id'],
            'updated_by_type'           => $lecture['updated_by_type'],
            'updated_by_id'             => $this->intOrNull($lecture['updated_by_id']),
            'created_at'                => $lecture['created_at'],
            'updated_at'                => $lecture['updated_at'],
        ];
    }

    /**
     * @param array<string,mixed> $row SubjectAttendanceModel::studentLectures() row
     * @return array<string,mixed>
     */
    protected function studentLectureOut(array $row): array
    {
        return [
            'lecture_id'      => (int) $row['lecture_id'],
            'lecture_type'    => $row['lecture_type'] ?? self::TYPE_REGULAR,
            'attendance_date' => $row['attendance_date'],
            'day_name'        => $row['day_name'],
            'order_no'        => (int) $row['order_no'],
            'time_from'       => $row['time_from'],
            'time_to'         => $row['time_to'],
            'subject_id'      => (int) $row['subject_id'],
            'subject_name'    => $row['subject_name'],
            'teacher_name'    => $this->nameOrNull($row['teacher_name'] ?? null),
            'topic'           => $row['topic'],
            'status'          => $row['status'],
            'status_label'    => $this->calculator->label((string) $row['status']),
            'remark'          => $row['remark'],
        ];
    }

    // ------------------------------------------------------------------
    // Keys and small helpers
    // ------------------------------------------------------------------

    /**
     * Identity of a timetable slot or a marked lecture on its date.
     *
     * @param array<string,mixed> $row needs class_id, section_id, order_no
     */
    protected function slotKey(array $row): string
    {
        return (int) $row['class_id'] . '|' . (int) $row['section_id'] . '|' . (int) $row['order_no'];
    }

    /**
     * usort() callback: by start time, then period number.
     *
     * @param array<string,mixed> $a
     * @param array<string,mixed> $b
     */
    protected function compareByTime(array $a, array $b): int
    {
        return [$a['time_from'], $a['order_no']] <=> [$b['time_from'], $b['order_no']];
    }

    protected function dayName(string $date): string
    {
        return strtolower(date('l', strtotime($date)));
    }

    /**
     * @param mixed $value
     */
    protected function intOrNull($value): ?int
    {
        return $value !== null && $value !== '' ? (int) $value : null;
    }

    /**
     * @param mixed $value
     */
    protected function nameOrNull($value): ?string
    {
        $name = trim((string) preg_replace('/\s+/', ' ', (string) $value));

        return $name !== '' ? $name : null;
    }

    protected function daysBetween(string $from, string $to): int
    {
        return (int) round((strtotime($to) - strtotime($from)) / 86400);
    }

    // ------------------------------------------------------------------
    // Request values
    // ------------------------------------------------------------------

    /**
     * Report range: term_id (semester dates) or from / to. Without either,
     * the whole session up to today.
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query
     * @return array{0:string,1:string,2:?array<string,mixed>} from, to, term
     */
    protected function range(array $actor, array $query, bool $required): array
    {
        $termId = $this->optionalId($query, 'term_id');
        if ($termId !== null) {
            if ($this->terms === null) {
                throw new SubjectAttendanceException(503, 'Semesters are not available.', 'MODULE_NOT_INSTALLED');
            }
            $term = $this->terms->get($actor['branch_id'], $actor['session_id'], $termId);

            return [$term['start_date'], $term['end_date'], $term];
        }
        if ($required && (empty($query['from']) || empty($query['to']))) {
            throw SubjectAttendanceException::validation([
                'from' => 'from and to (YYYY-MM-DD) or term_id are required.',
            ]);
        }
        $from = $this->dateParam($query, 'from', self::SESSION_START);
        $to = $this->dateParam($query, 'to', $this->today);
        if ($to < $from) {
            throw SubjectAttendanceException::validation(['to' => 'to must be on or after from.']);
        }
        if ($required && $this->daysBetween($from, $to) > (int) $this->config['max_report_days']) {
            throw SubjectAttendanceException::validation([
                'to' => 'The date range can be at most ' . (int) $this->config['max_report_days'] . ' days.',
            ]);
        }

        return [$from, $to, null];
    }

    /**
     * @param array<string,mixed> $query
     */
    protected function minPercent(array $query): float
    {
        if (!isset($query['min_percent']) || $query['min_percent'] === '') {
            return (float) $this->config['default_min_percent'];
        }
        $value = $query['min_percent'];
        if (!is_numeric($value) || (float) $value < 0 || (float) $value > 100) {
            throw SubjectAttendanceException::validation(['min_percent' => 'min_percent must be between 0 and 100.']);
        }

        return (float) $value;
    }

    /**
     * @param array<string,mixed> $query
     */
    protected function dateParam(array $query, string $key, string $default): string
    {
        if (!isset($query[$key]) || $query[$key] === '') {
            return $default;
        }
        $date = $this->parseDate($query[$key]);
        if ($date === null) {
            throw SubjectAttendanceException::validation([$key => $key . ' must be a date (YYYY-MM-DD).']);
        }

        return $date;
    }

    /**
     * @param mixed $value
     */
    protected function parseDate($value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) ? $value : null;
    }

    /**
     * @param mixed $value
     */
    protected function parseTime($value): ?string
    {
        if (!is_string($value) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value)) {
            return null;
        }

        return strlen($value) === 5 ? $value . ':00' : $value;
    }

    /**
     * @param array<string,mixed> $query
     */
    protected function requiredId(array $query, string $key): int
    {
        $value = $this->optionalId($query, $key);
        if ($value === null) {
            throw SubjectAttendanceException::validation([$key => $key . ' is required.']);
        }

        return $value;
    }

    /**
     * @param array<string,mixed> $query
     */
    protected function optionalId(array $query, string $key): ?int
    {
        if (!isset($query[$key]) || $query[$key] === '') {
            return null;
        }
        if (!is_numeric($query[$key]) || (int) $query[$key] <= 0) {
            throw SubjectAttendanceException::validation([$key => $key . ' must be a positive number.']);
        }

        return (int) $query[$key];
    }
}
