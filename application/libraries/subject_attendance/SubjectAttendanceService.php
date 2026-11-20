<?php

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/SubjectAttendanceBase.php';

/**
 * Subject-wise (lecture-wise) attendance: listing the lectures of a day,
 * the roster of one lecture, marking / correcting it and deleting it.
 * Reports live in SubjectAttendanceReportService, substitutes in
 * SubjectAttendanceSubstituteService.
 *
 * A lecture is marked through one of:
 *   timetable_detail_id + date  a timetable slot (substitute applied)
 *   lecture_id                  an already marked lecture (correction)
 *   extra {...} + date          a lecture outside the timetable
 *
 * The module is enabled per institute by the institution feature
 * student_attendance_mode = period | both. The existing daily attendance
 * (student_attendences) is never read or written here.
 */
class SubjectAttendanceService extends SubjectAttendanceBase
{
    /** @var callable(int,list<array<string,mixed>>):void|null */
    private $absentNotifier;
    /** @var callable(array<string,mixed>):void|null */
    private $activityLogger;

    /**
     * @param array<string,mixed> $config config/subject_attendance.php
     * @param callable(int,string):?string $feature (branchId, featureKey) => value
     * @param callable(int,list<array<string,mixed>>):void|null $absentNotifier (branchId, absent students)
     * @param callable(array<string,mixed>):void|null $activityLogger ActivityLog::save() payload
     */
    public function __construct(
        SubjectAttendanceModel $model,
        array $config,
        callable $feature,
        string $today,
        ?callable $absentNotifier = null,
        ?callable $activityLogger = null,
        ?AcademicTermService $terms = null
    ) {
        parent::__construct($model, $config, $feature, $today, $terms);
        $this->absentNotifier = $absentNotifier;
        $this->activityLogger = $activityLogger;
    }

    /**
     * @param array{type:string,id:int,branch_id:int,session_id:int} $actor
     * @return array<string,mixed>
     */
    public function settings(array $actor): array
    {
        $mode = $this->mode($actor['branch_id']);
        $installed = $this->model->isAvailable();

        return [
            'enabled'             => in_array($mode, self::ENABLED_MODES, true),
            'installed'           => $installed,
            'attendance_mode'     => $mode,
            'actor_type'          => $actor['type'],
            'statuses'            => $this->calculator->statusList(),
            'default_status'      => 'P',
            'teacher_edit_days'   => (int) $this->config['teacher_edit_days'],
            'allow_substitute'    => (bool) $this->config['allow_substitute'],
            'default_min_percent' => (float) $this->config['default_min_percent'],
            'absent_alert'        => ($this->feature)($actor['branch_id'], 'subject_attendance_absent_alert') === 'yes',
            'substitutes'         => $installed && $this->model->substitutesAvailable(),
            'semesters'           => $this->terms !== null && $this->termsInstalled(),
            'today'               => $this->today,
        ];
    }

    // ------------------------------------------------------------------
    // Lectures of a day (admin: all / filtered, teacher: the ones they take)
    // ------------------------------------------------------------------

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query date, class_id, section_id
     * @return array<string,mixed>
     */
    public function lecturesForDay(array $actor, array $query): array
    {
        $this->assertStaff($actor);
        $date = $this->dateParam($query, 'date', $this->today);
        $filters = [];
        foreach (['class_id', 'section_id'] as $key) {
            $value = $this->optionalId($query, $key);
            if ($value !== null) {
                $filters[$key] = $value;
            }
        }
        $teacherId = null;
        $browsingClass = $this->config['allow_substitute'] && isset($filters['class_id']);
        if ($actor['type'] === self::ACTOR_TEACHER && !$browsingClass) {
            $teacherId = $actor['id'];
        }

        $markedByKey = $this->markedOn($actor, $filters, $date);
        $holiday = $this->model->holidayOn($actor['branch_id'], $actor['session_id'], $date);
        $items = [];
        foreach ($this->slotsForDate($actor, $date, $filters, $teacherId) as $slot) {
            $key = $this->slotKey($slot);
            $lecture = $markedByKey[$key] ?? null;
            unset($markedByKey[$key]);
            $items[] = $this->lectureListItem($actor, $date, $slot, $lecture, $holiday !== null);
        }
        // Extra lectures, and marked lectures whose slot left the timetable.
        foreach ($markedByKey as $lecture) {
            if ($teacherId !== null && !$this->teacherOwnsLecture($actor, $lecture)) {
                continue;
            }
            $target = $this->targetFromLecture($lecture);
            $items[] = $this->lectureListItem($actor, $date, $target, $lecture, $holiday !== null);
        }
        usort($items, static function (array $a, array $b): int {
            return [$a['time_from'], $a['class_id'], $a['section_id']]
                <=> [$b['time_from'], $b['class_id'], $b['section_id']];
        });
        $markedCount = count(array_filter($items, static fn(array $item): bool => $item['is_marked']));

        return [
            'date'     => $date,
            'day_name' => $this->dayName($date),
            'holiday'  => $holiday,
            'summary'  => [
                'total'   => count($items),
                'marked'  => $markedCount,
                'pending' => count($items) - $markedCount,
            ],
            'lectures' => $items,
        ];
    }

    // ------------------------------------------------------------------
    // Roster + marking
    // ------------------------------------------------------------------

    /**
     * Students of a lecture, pre-filled with saved statuses.
     *
     * Query: lecture_id | timetable_detail_id + date | class_id + section_id
     * + subject_id + date (a new extra lecture).
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function roster(array $actor, array $query): array
    {
        $this->assertStaff($actor);
        $input = $query;
        if (empty($query['lecture_id']) && empty($query['timetable_detail_id']) && !empty($query['class_id'])) {
            $input['extra'] = array_intersect_key($query, ['class_id' => 1, 'section_id' => 1, 'subject_id' => 1]);
        }
        $date = $this->dateParam($query, 'date', $this->today);
        [$target, $lecture, $date] = $this->resolveTarget($actor, $input, $date, false);

        $saved = $lecture !== null ? $this->model->lectureStatuses((int) $lecture['id']) : [];
        $students = $this->rosterRows($this->rosterFor($actor, $target, $date), $saved);
        $editBlock = $this->editBlockReason($actor, $date, $target);
        $holiday = $this->model->holidayOn($actor['branch_id'], $actor['session_id'], $date);

        return [
            'lecture'         => $this->slotInfo($target, $date) + [
                'lecture_id' => $lecture !== null ? (int) $lecture['id'] : null,
                'is_marked'  => $lecture !== null,
                'topic'      => $lecture['topic'] ?? null,
                'marked_at'  => $lecture['updated_at'] ?? ($lecture['created_at'] ?? null),
            ],
            'holiday'         => $holiday,
            'can_mark'        => $editBlock === null && $holiday === null,
            'can_mark_reason' => $holiday !== null ? 'Holiday: ' . $holiday['title'] : $editBlock,
            'statuses'        => $this->calculator->statusList(),
            'students'        => $students,
        ];
    }

    /**
     * Create or correct the attendance of one lecture (all students in one
     * transaction).
     *
     * Body: {timetable_detail_id + date | lecture_id | extra:{...} + date,
     *        topic?, mark_rest_as?, attendance: [{student_session_id, status, remark?}]}
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $body
     * @param callable(callable):mixed $transaction runs the callback in a DB transaction
     * @return array<string,mixed>
     */
    public function mark(array $actor, array $body, callable $transaction): array
    {
        $this->assertStaff($actor);
        $input = $this->validateMarkBody($body);
        [$target, $existing, $date] = $this->resolveTarget($actor, $body, $input['date'], true);

        $holiday = $this->model->holidayOn($actor['branch_id'], $actor['session_id'], $date);
        if ($holiday !== null) {
            throw SubjectAttendanceException::conflict(
                'Attendance cannot be marked on a holiday (' . $holiday['title'] . ').',
                'HOLIDAY'
            );
        }
        $blocked = $this->editBlockReason($actor, $date, $target);
        if ($blocked !== null) {
            throw SubjectAttendanceException::forbidden($blocked, 'NOT_ALLOWED');
        }

        $rosterById = [];
        foreach ($this->rosterFor($actor, $target, $date) as $student) {
            $rosterById[(int) $student['student_session_id']] = $student;
        }
        if ($rosterById === [] && $existing === null) {
            throw SubjectAttendanceException::conflict('No active students found for this lecture.', 'EMPTY_ROSTER');
        }
        if ($existing !== null && (int) $existing['subject_id'] !== (int) $target['subject_id']) {
            throw SubjectAttendanceException::conflict(
                'This period was already marked for another subject (subject id ' . (int) $existing['subject_id']
                    . ') before the timetable changed. Ask an admin to delete that lecture first.',
                'SUBJECT_CHANGED'
            );
        }
        $saved = $existing !== null ? $this->model->lectureStatuses((int) $existing['id']) : [];
        $marks = $this->completeMarks($input['marks'], $input['rest_as'], $rosterById, $saved);

        $lecture = [
            'target'   => $target,
            'date'     => $date,
            'topic'    => $input['topic'],
            'existing' => $existing,
            'saved'    => $saved,
            'roster'   => $rosterById,
        ];
        $result = $transaction(function () use ($actor, $lecture, $marks): array {
            return $this->persistLecture($actor, $lecture, $marks);
        });
        $lectureId = $result['lecture_id'];

        if ($existing !== null && $result['changes']['new'] !== []) {
            $this->logActivity(
                $actor,
                'UPDATE',
                $lectureId,
                $result['changes']['old'],
                $result['changes']['new'],
                'Lecture attendance corrected (student_session_id => status)'
            );
        }
        $saved = $this->model->lectureById($actor['branch_id'], $lectureId);
        $this->notifyAbsent($actor['branch_id'], $result['newly_absent'], $saved ?? []);

        return [
            'lecture' => $this->lectureOut($saved ?? []),
            'created' => $existing === null,
            'changed' => $existing === null ? count($marks) : count($result['changes']['new']),
        ];
    }

    /**
     * @param array<string,mixed> $actor
     * @return array<string,mixed>
     */
    public function lecture(array $actor, int $lectureId): array
    {
        $this->assertStaff($actor);
        $lecture = $this->lectureOrFail($actor, $lectureId);
        if ($actor['type'] === self::ACTOR_TEACHER && !$this->teacherOwnsLecture($actor, $lecture)) {
            $this->assertCanView($actor, (int) $lecture['class_id'], (int) $lecture['section_id'], null);
        }

        return [
            'lecture'  => $this->lectureOut($lecture),
            'statuses' => $this->calculator->statusList(),
            'students' => array_map(static function (array $row): array {
                $row['student_session_id'] = (int) $row['student_session_id'];
                $row['student_id'] = (int) $row['student_id'];

                return $row;
            }, $this->model->lectureStudents($lectureId)),
        ];
    }

    /**
     * Admin only: removes a marked lecture and its student rows.
     *
     * @param array<string,mixed> $actor
     * @param callable(callable):mixed $transaction
     * @return array<string,mixed>
     */
    public function deleteLecture(array $actor, int $lectureId, callable $transaction): array
    {
        $this->assertAdmin($actor, 'Only an administrator can delete lecture attendance.');
        $lecture = $this->lectureOrFail($actor, $lectureId);
        $students = $this->model->lectureStatuses($lectureId);
        $transaction(function () use ($lectureId): void {
            $this->model->deleteLecture($lectureId);
        });

        $this->logActivity(
            $actor,
            'DELETE',
            $lectureId,
            array_map(static fn(array $row): string => (string) $row['status'], $students),
            // ActivityLog only records keys present in new_data
            array_fill_keys(array_keys($students), 'deleted'),
            'Lecture attendance deleted: ' . $lecture['attendance_date']
                . ', class ' . $lecture['class_id'] . '/' . $lecture['section_id']
                . ', period ' . $lecture['order_no'] . ', subject ' . $lecture['subject_id']
                . ' (' . $lecture['lecture_type'] . ')'
        );

        return ['lecture_id' => $lectureId, 'deleted_students' => count($students)];
    }

    /**
     * Marked lectures, newest first (admin: all, teacher: own).
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query from, to, term_id, class_id, section_id, subject_id, teacher_id, lecture_type
     * @return array{rows:list<array<string,mixed>>,total:int,term:?array<string,mixed>}
     */
    public function history(array $actor, array $query, int $offset, int $limit): array
    {
        $this->assertStaff($actor);
        [$from, $to, $term] = $this->range($actor, $query, false);
        $filters = ['from' => $from, 'to' => $to];
        foreach (['class_id', 'section_id', 'subject_id'] as $key) {
            $value = $this->optionalId($query, $key);
            if ($value !== null) {
                $filters[$key] = $value;
            }
        }
        if (in_array($query['lecture_type'] ?? null, [self::TYPE_REGULAR, self::TYPE_EXTRA], true)) {
            $filters['lecture_type'] = $query['lecture_type'];
        }
        if ($actor['type'] === self::ACTOR_TEACHER) {
            $filters['for_teacher'] = $actor['id'];
        } elseif (($teacherId = $this->optionalId($query, 'teacher_id')) !== null) {
            $filters['teacher_id'] = $teacherId;
        }

        $rows = $this->model->lectures($actor['branch_id'], $actor['session_id'], $filters, $offset, $limit);

        return [
            'rows'  => array_map(fn(array $row): array => $this->lectureOut($row), $rows),
            'total' => $this->model->countLectures($actor['branch_id'], $actor['session_id'], $filters),
            'term'  => $term,
        ];
    }

    // ------------------------------------------------------------------
    // Target resolution
    // ------------------------------------------------------------------

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $input lecture_id | timetable_detail_id | extra
     * @return array{0:array<string,mixed>,1:?array<string,mixed>,2:string} target, marked lecture, date
     */
    private function resolveTarget(array $actor, array $input, string $date, bool $forMarking): array
    {
        $lectureId = $this->optionalId($input, 'lecture_id');
        if ($lectureId !== null) {
            $lecture = $this->lectureOrFail($actor, $lectureId);
            if ($actor['type'] === self::ACTOR_TEACHER && !$this->teacherOwnsLecture($actor, $lecture)) {
                $this->assertCanView($actor, (int) $lecture['class_id'], (int) $lecture['section_id'], null);
            }

            return [$this->targetFromLecture($lecture), $lecture, (string) $lecture['attendance_date']];
        }

        $detailId = $this->optionalId($input, 'timetable_detail_id');
        if ($detailId !== null) {
            $slot = $this->slotForDate($actor, $detailId, $date);
            $this->assertCanView(
                $actor,
                (int) $slot['class_id'],
                (int) $slot['section_id'],
                $slot['effective_teacher_id']
            );

            return [$slot, $this->lectureForTarget($actor, $slot, $date), $date];
        }

        if (isset($input['extra']) && is_array($input['extra'])) {
            return [$this->extraTarget($actor, $input['extra'], $date, $forMarking), null, $date];
        }

        throw SubjectAttendanceException::validation([
            'timetable_detail_id' => 'Send timetable_detail_id, lecture_id or extra.',
        ]);
    }

    /**
     * A new lecture outside the timetable. Teachers may add one only for a
     * class they teach, and always as its teacher.
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $extra class_id, section_id, subject_id, time_from, time_to, room_no?, teacher_id?
     * @return array<string,mixed>
     */
    private function extraTarget(array $actor, array $extra, string $date, bool $requireTimes): array
    {
        $errors = [];
        $ids = [];
        foreach (['class_id', 'section_id', 'subject_id'] as $key) {
            $value = isset($extra[$key]) && is_numeric($extra[$key]) ? (int) $extra[$key] : 0;
            if ($value <= 0) {
                $errors['extra.' . $key] = $key . ' is required.';
            }
            $ids[$key] = $value;
        }
        $timeFrom = $this->parseTime($extra['time_from'] ?? null);
        $timeTo = $this->parseTime($extra['time_to'] ?? null);
        if ($requireTimes && ($timeFrom === null || $timeTo === null || $timeFrom >= $timeTo)) {
            $errors['extra.time_from'] = 'time_from and time_to (HH:MM) are required and time_from must be earlier.';
        }
        $roomNo = isset($extra['room_no']) && is_scalar($extra['room_no']) ? trim((string) $extra['room_no']) : '';
        if (mb_strlen($roomNo) > 50) {
            $errors['extra.room_no'] = 'room_no can be at most 50 characters.';
        }
        if ($errors !== []) {
            throw SubjectAttendanceException::validation($errors);
        }

        $names = $this->model->lectureNames(
            $actor['branch_id'],
            $ids['class_id'],
            $ids['section_id'],
            $ids['subject_id']
        );
        if ($names === null) {
            throw SubjectAttendanceException::validation(['extra.subject_id' => 'Subject not found.']);
        }
        [$teacherId, $teacherName] = $this->extraTeacher($actor, $extra, $ids['class_id'], $ids['section_id']);

        return [
            'timetable_detail_id'  => null,
            'lecture_type'         => self::TYPE_EXTRA,
            'day_name'             => $this->dayName($date),
            'order_no'             => 0,
            'time_from'            => $timeFrom,
            'time_to'              => $timeTo,
            'room_no'              => $roomNo !== '' ? $roomNo : null,
            'class_id'             => $ids['class_id'],
            'section_id'           => $ids['section_id'],
            'subject_id'           => $ids['subject_id'],
            'teacher_id'           => $teacherId,
            'teacher_name'         => $teacherName,
            'substitute'           => null,
            'effective_teacher_id' => $teacherId,
        ] + $names;
    }

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $extra
     * @return array{0:?int,1:?string}
     */
    private function extraTeacher(array $actor, array $extra, int $classId, int $sectionId): array
    {
        if ($actor['type'] === self::ACTOR_TEACHER) {
            $this->assertCanView($actor, $classId, $sectionId, null);
            $staff = $this->model->staffMember($actor['branch_id'], $actor['id']);

            return [$actor['id'], $staff['name'] ?? null];
        }
        $teacherId = isset($extra['teacher_id']) && is_numeric($extra['teacher_id']) ? (int) $extra['teacher_id'] : 0;
        if ($teacherId <= 0) {
            return [null, null];
        }
        $staff = $this->model->staffMember($actor['branch_id'], $teacherId);
        if ($staff === null) {
            throw SubjectAttendanceException::validation(['extra.teacher_id' => 'Teacher not found.']);
        }

        return [$teacherId, $staff['name']];
    }

    // ------------------------------------------------------------------
    // Marking internals
    // ------------------------------------------------------------------

    /**
     * @param array<string,mixed> $body
     * @return array{
     *     date:string,
     *     topic:string,
     *     rest_as:?string,
     *     marks:array<int,array{status:string,remark:?string}>
     * }
     */
    private function validateMarkBody(array $body): array
    {
        $errors = [];
        $date = $this->parseDate($body['date'] ?? null);
        if (empty($body['lecture_id'])) {
            if ($date === null) {
                $errors['date'] = 'date is required (YYYY-MM-DD).';
            } elseif ($date > $this->today) {
                $errors['date'] = 'Attendance cannot be marked for a future date.';
            }
        }
        $topic = isset($body['topic']) && is_scalar($body['topic']) ? trim((string) $body['topic']) : '';
        if (mb_strlen($topic) > 255) {
            $errors['topic'] = 'topic can be at most 255 characters.';
        }
        $restAs = isset($body['mark_rest_as']) && is_scalar($body['mark_rest_as']) && $body['mark_rest_as'] !== ''
            ? strtoupper(trim((string) $body['mark_rest_as']))
            : null;
        if ($restAs !== null && !$this->calculator->isKnown($restAs)) {
            $errors['mark_rest_as'] = 'mark_rest_as must be one of: ' . $this->calculator->codesText() . '.';
        }
        $entries = $body['attendance'] ?? [];
        if (!is_array($entries)) {
            $errors['attendance'] = 'attendance must be a list.';
            $entries = [];
        }
        $marks = $this->parseMarkEntries($entries, $errors);
        if ($entries === [] && $restAs === null && !isset($errors['attendance'])) {
            $errors['attendance'] = 'attendance is required (or send mark_rest_as to mark everyone).';
        }
        if ($errors !== []) {
            throw SubjectAttendanceException::validation($errors);
        }

        return ['date' => (string) ($date ?? $this->today), 'topic' => $topic, 'rest_as' => $restAs, 'marks' => $marks];
    }

    /**
     * @param array<int|string,mixed> $entries
     * @param array<string,string> $errors collects field errors
     * @return array<int,array{status:string,remark:?string}> student_session_id => mark
     */
    private function parseMarkEntries(array $entries, array &$errors): array
    {
        $marks = [];
        foreach (array_values($entries) as $i => $entry) {
            $entry = is_array($entry) ? $entry : [];
            $ssId = (int) ($entry['student_session_id'] ?? 0);
            $status = isset($entry['status']) && is_scalar($entry['status'])
                ? strtoupper(trim((string) $entry['status']))
                : '';
            $field = 'attendance.' . $i;
            if ($ssId <= 0) {
                $errors[$field . '.student_session_id'] = 'student_session_id is required.';
            } elseif (!$this->calculator->isKnown($status)) {
                $errors[$field . '.status'] = 'status must be one of: ' . $this->calculator->codesText() . '.';
            } elseif (isset($marks[$ssId])) {
                $errors[$field . '.student_session_id'] = 'Student listed twice.';
            } else {
                $remark = isset($entry['remark']) && is_scalar($entry['remark']) ? trim((string) $entry['remark']) : '';
                $marks[$ssId] = ['status' => $status, 'remark' => $remark !== '' ? mb_substr($remark, 0, 255) : null];
            }
        }

        return $marks;
    }

    /**
     * Checks the sent students against the roster and fills in the rest
     * (mark_rest_as). Students already saved for the lecture may be left out
     * (they keep their status).
     *
     * @param array<int,array{status:string,remark:?string}> $marks
     * @param array<int,array<string,mixed>> $rosterById
     * @param array<int,array<string,mixed>> $saved
     * @return array<int,array{status:string,remark:?string}>
     */
    private function completeMarks(array $marks, ?string $restAs, array $rosterById, array $saved): array
    {
        $unknown = array_diff(array_keys($marks), array_keys($rosterById), array_keys($saved));
        if ($unknown !== []) {
            throw SubjectAttendanceException::validation([
                'attendance' => 'These students are not in this lecture: ' . implode(', ', $unknown) . '.',
            ]);
        }
        $missing = array_diff(array_keys($rosterById), array_keys($marks), array_keys($saved));
        if ($missing === []) {
            return $marks;
        }
        if ($restAs === null) {
            throw SubjectAttendanceException::validation([
                'attendance' => count($missing) . ' student(s) are not marked: ' . implode(', ', $missing)
                    . '. Mark them or send mark_rest_as.',
            ]);
        }
        foreach ($missing as $ssId) {
            $marks[$ssId] = ['status' => $restAs, 'remark' => null];
        }

        return $marks;
    }

    /**
     * Runs inside the transaction.
     *
     * @param array<string,mixed> $actor
     * @param array{
     *     target:array<string,mixed>,
     *     date:string,
     *     topic:string,
     *     existing:?array<string,mixed>,
     *     saved:array<int,array<string,mixed>>,
     *     roster:array<int,array<string,mixed>>
     * } $lecture
     * @param array<int,array{status:string,remark:?string}> $marks
     * @return array{
     *     lecture_id:int,
     *     changes:array{old:array<int,string>,new:array<int,string>},
     *     newly_absent:list<array<string,mixed>>
     * }
     */
    private function persistLecture(array $actor, array $lecture, array $marks): array
    {
        ['target' => $target, 'date' => $date, 'topic' => $topic] = $lecture;
        ['existing' => $existing, 'saved' => $saved, 'roster' => $rosterById] = $lecture;
        $now = date('Y-m-d H:i:s');
        $lectureId = $existing !== null
            ? (int) $existing['id']
            : $this->createLecture($actor, $target, $date, $topic, $now);
        $absentStatus = (string) $this->config['absent_status'];
        $changes = ['old' => [], 'new' => []];
        $newlyAbsent = [];
        $inserts = [];

        foreach ($marks as $ssId => $mark) {
            $old = $saved[$ssId] ?? null;
            if ($old === null) {
                $inserts[] = [
                    'master_id'          => $lectureId,
                    'fk_branchID'        => $actor['branch_id'],
                    'session_id'         => $actor['session_id'],
                    'class_id'           => (int) $target['class_id'],
                    'section_id'         => (int) $target['section_id'],
                    'subject_id'         => (int) $target['subject_id'],
                    'attendance_date'    => $date,
                    'student_session_id' => $ssId,
                    'student_id'         => (int) $rosterById[$ssId]['student_id'],
                    'status'             => $mark['status'],
                    'remark'             => $mark['remark'],
                    'created_at'         => $now,
                ];
            } elseif ($old['status'] !== $mark['status'] || (string) $old['remark'] !== (string) $mark['remark']) {
                $this->model->updateStudentRow((int) $old['id'], [
                    'status'     => $mark['status'],
                    'remark'     => $mark['remark'],
                    'updated_at' => $now,
                ]);
                $changes['old'][$ssId] = $old['status'];
                $changes['new'][$ssId] = $mark['status'];
            } else {
                continue;
            }
            $wasAbsent = $old !== null && $old['status'] === $absentStatus;
            if ($mark['status'] === $absentStatus && !$wasAbsent && isset($rosterById[$ssId])) {
                $newlyAbsent[] = $rosterById[$ssId];
            }
        }
        $this->model->insertStudentRows($inserts);

        $statuses = $this->model->lectureStatuses($lectureId);
        $counts = $this->calculator->totalsOfList(array_column($statuses, 'status'));
        $update = [
            'total_students' => count($statuses),
            'present_count'  => $counts['attended'],
            'absent_count'   => $counts['held'] - $counts['attended'],
        ];
        if ($existing !== null) {
            $update += ['updated_by_type' => $actor['type'], 'updated_by_id' => $actor['id'], 'updated_at' => $now];
            if ($topic !== '') {
                $update['topic'] = $topic;
            }
        }
        $this->model->updateLecture($lectureId, $update);

        return ['lecture_id' => $lectureId, 'changes' => $changes, 'newly_absent' => $newlyAbsent];
    }

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $target
     */
    private function createLecture(array $actor, array $target, string $date, string $topic, string $now): int
    {
        $isExtra = $target['lecture_type'] === self::TYPE_EXTRA;
        $orderNo = $isExtra
            ? $this->model->nextExtraOrderNo(
                $actor['branch_id'],
                $actor['session_id'],
                (int) $target['class_id'],
                (int) $target['section_id'],
                $date
            )
            : (int) $target['order_no'];
        $substitute = $target['substitute'] ?? null;

        try {
            return $this->model->insertLecture([
                'fk_branchID'               => $actor['branch_id'],
                'session_id'                => $actor['session_id'],
                'class_id'                  => (int) $target['class_id'],
                'section_id'                => (int) $target['section_id'],
                'subject_id'                => (int) $target['subject_id'],
                'lecture_type'              => $target['lecture_type'],
                'teacher_id'                => $target['effective_teacher_id'],
                'substitute_for_teacher_id' => $substitute !== null ? $this->intOrNull($target['teacher_id']) : null,
                'attendance_date'           => $date,
                'day_name'                  => $this->dayName($date),
                'order_no'                  => $orderNo,
                'time_from'                 => (string) $target['time_from'],
                'time_to'                   => (string) $target['time_to'],
                'room_no'                   => $target['room_no'],
                'timetable_detail_id'       => $this->intOrNull($target['timetable_detail_id']),
                'topic'                     => $topic !== '' ? $topic : null,
                'marked_by_type'            => $actor['type'],
                'marked_by_id'              => $actor['id'],
                'created_at'                => $now,
            ]);
        } catch (RuntimeException $exception) {
            if (stripos($exception->getMessage(), 'Duplicate') !== false) {
                throw SubjectAttendanceException::conflict(
                    'This lecture was just marked by someone else. Reload it and try again.',
                    'ALREADY_MARKED'
                );
            }
            throw $exception;
        }
    }

    /**
     * @param list<array<string,mixed>> $roster
     * @param array<int,array<string,mixed>> $saved student_session_id => saved row
     * @return list<array<string,mixed>>
     */
    private function rosterRows(array $roster, array $saved): array
    {
        $list = [];
        $onRoster = [];
        foreach ($roster as $student) {
            $ssId = (int) $student['student_session_id'];
            $onRoster[$ssId] = true;
            $list[] = [
                'student_session_id' => $ssId,
                'student_id'         => (int) $student['student_id'],
                'full_name'          => $student['full_name'],
                'roll_no'            => $student['roll_no'],
                'admission_no'       => $student['admission_no'],
                'image'              => $student['image'],
                'status'             => $saved[$ssId]['status'] ?? null,
                'remark'             => $saved[$ssId]['remark'] ?? null,
                'on_roster'          => true,
            ];
        }
        // Marked earlier but no longer on the roster (left / elective changed).
        foreach ($saved as $ssId => $row) {
            if (!isset($onRoster[$ssId])) {
                $list[] = [
                    'student_session_id' => (int) $ssId,
                    'student_id'         => (int) $row['student_id'],
                    'full_name'          => null,
                    'roll_no'            => null,
                    'admission_no'       => null,
                    'image'              => null,
                    'status'             => $row['status'],
                    'remark'             => $row['remark'],
                    'on_roster'          => false,
                ];
            }
        }

        return $list;
    }

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $target
     * @param array<string,mixed>|null $lecture
     * @return array<string,mixed>
     */
    private function lectureListItem(array $actor, string $date, array $target, ?array $lecture, bool $isHoliday): array
    {
        $editBlock = $this->editBlockReason($actor, $date, $target);

        return $this->slotInfo($target, $date) + [
            'lecture_id'      => $lecture !== null ? (int) $lecture['id'] : null,
            'is_marked'       => $lecture !== null,
            'total_students'  => $lecture !== null ? (int) $lecture['total_students'] : null,
            'present_count'   => $lecture !== null ? (int) $lecture['present_count'] : null,
            'absent_count'    => $lecture !== null ? (int) $lecture['absent_count'] : null,
            'topic'           => $lecture['topic'] ?? null,
            'can_mark'        => !$isHoliday && $editBlock === null,
            'can_mark_reason' => $isHoliday ? 'Holiday' : $editBlock,
        ];
    }

    /**
     * Push alerts for students newly marked absent, when the institute has
     * subject_attendance_absent_alert = yes. Never fails the save.
     *
     * @param list<array<string,mixed>> $students roster rows
     * @param array<string,mixed> $lecture
     */
    private function notifyAbsent(int $branchId, array $students, array $lecture): void
    {
        if (
            $students === [] || $this->absentNotifier === null
            || ($this->feature)($branchId, 'subject_attendance_absent_alert') !== 'yes'
        ) {
            return;
        }
        try {
            ($this->absentNotifier)($branchId, array_map(static function (array $student) use ($lecture): array {
                return $student + [
                    'subject_name'    => $lecture['subject_name'] ?? '',
                    'attendance_date' => $lecture['attendance_date'] ?? '',
                    'time_from'       => $lecture['time_from'] ?? '',
                    'time_to'         => $lecture['time_to'] ?? '',
                    'lecture_id'      => (int) ($lecture['id'] ?? 0),
                ];
            }, $students));
        } catch (Throwable $throwable) {
            log_message('error', 'subject_attendance absent alert failed: ' . $throwable->getMessage());
        }
    }

    /**
     * Audit trail in activity_logs (module subject_attendance). Never fails
     * the request.
     *
     * @param array<string,mixed> $actor
     * @param array<int|string,string> $old
     * @param array<int|string,string> $new
     */
    private function logActivity(
        array $actor,
        string $action,
        int $lectureId,
        array $old,
        array $new,
        string $remarks
    ): void {
        if ($this->activityLogger === null) {
            return;
        }
        try {
            ($this->activityLogger)([
                'user_id'     => $actor['id'],
                'user_type'   => $actor['type'],
                'module'      => 'subject_attendance',
                'action_type' => $action,
                'record_id'   => $lectureId,
                'old_data'    => $old,
                'new_data'    => $new,
                'remarks'     => $remarks,
            ]);
        } catch (Throwable $throwable) {
            log_message('error', 'subject_attendance activity log failed: ' . $throwable->getMessage());
        }
    }

    private function termsInstalled(): bool
    {
        try {
            $this->terms->assertAvailable();

            return true;
        } catch (SubjectAttendanceException $exception) {
            return false;
        }
    }
}
