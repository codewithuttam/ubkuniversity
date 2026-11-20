<?php

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/SubjectAttendanceBase.php';

/**
 * Subject-wise attendance reports (admin / teacher) and the student app
 * views. Every range accepts term_id (a semester from academic_terms) or
 * from / to; without them the whole session up to today is used.
 *
 * Percentages: SubjectAttendanceCalculator (held / attended per the status
 * definitions in config/subject_attendance.php).
 */
class SubjectAttendanceReportService extends SubjectAttendanceBase
{
    /**
     * Timetable lectures that were not marked, per date (teacher defaulters).
     * Lectures given to a substitute count against the substitute.
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query from, to (max 31 days), class_id, section_id, teacher_id
     * @return array<string,mixed>
     */
    public function pending(array $actor, array $query): array
    {
        $this->assertStaff($actor);
        $from = $this->dateParam($query, 'from', $this->today);
        $to = min($this->dateParam($query, 'to', $from), $this->today);
        if ($to < $from) {
            throw SubjectAttendanceException::validation([
                'to' => 'to must be on or after from (and not in the future).',
            ]);
        }
        if ($this->daysBetween($from, $to) > 31) {
            throw SubjectAttendanceException::validation(['to' => 'The pending report covers at most 31 days.']);
        }
        $filters = [];
        foreach (['class_id', 'section_id'] as $key) {
            if (($value = $this->optionalId($query, $key)) !== null) {
                $filters[$key] = $value;
            }
        }
        $teacherId = $actor['type'] === self::ACTOR_TEACHER ? $actor['id'] : $this->optionalId($query, 'teacher_id');

        $pending = [];
        $byTeacher = [];
        for ($date = $from; $date <= $to; $date = date('Y-m-d', strtotime($date . ' +1 day'))) {
            if ($this->model->holidayOn($actor['branch_id'], $actor['session_id'], $date) !== null) {
                continue;
            }
            $marked = $this->markedOn($actor, $filters, $date);
            foreach ($this->slotsForDate($actor, $date, $filters, $teacherId) as $slot) {
                if (isset($marked[$this->slotKey($slot)])) {
                    continue;
                }
                $pending[] = $this->slotInfo($slot, $date);
                $key = (int) ($slot['effective_teacher_id'] ?? 0);
                $name = $slot['substitute'] !== null ? $slot['substitute']['teacher_name'] : $slot['teacher_name'];
                $byTeacher[$key] ??= [
                    'teacher_id'   => $key ?: null,
                    'teacher_name' => $this->nameOrNull($name),
                    'pending'      => 0,
                ];
                $byTeacher[$key]['pending']++;
            }
        }
        usort($byTeacher, static fn(array $a, array $b): int => $b['pending'] <=> $a['pending']);

        return [
            'from'          => $from,
            'to'            => $to,
            'total_pending' => count($pending),
            'by_teacher'    => array_values($byTeacher),
            'lectures'      => $pending,
        ];
    }

    /**
     * Subject-wise percentage per student of a class/section.
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query class_id, section_id, subject_id?, term_id? | from? to?, min_percent?
     * @return array<string,mixed>
     */
    public function classSummary(array $actor, array $query): array
    {
        $this->assertStaff($actor);
        $classId = $this->requiredId($query, 'class_id');
        $sectionId = $this->requiredId($query, 'section_id');
        $subjectId = $this->optionalId($query, 'subject_id');
        $this->assertCanView($actor, $classId, $sectionId, null);
        [$from, $to, $term] = $this->range($actor, $query, false);
        $minPercent = $this->minPercent($query);

        $counts = $this->classCounts($actor, $classId, $sectionId, $subjectId, $from, $to);
        $subjects = $this->mergeSubjects($this->model->timetableSubjects($classId, $sectionId), $counts, $subjectId);
        $byStudent = $this->countsByStudent($counts);

        $rows = [];
        foreach ($this->classStudents($actor, $classId, $sectionId) as $student) {
            $ssId = (int) $student['student_session_id'];
            if (!isset($byStudent[$ssId]) && $student['is_active'] !== 'yes') {
                continue;
            }
            $rows[] = $this->studentRow($student, $byStudent[$ssId] ?? [], $subjects, $minPercent);
        }

        return [
            'class_id'    => $classId,
            'section_id'  => $sectionId,
            'from'        => $from,
            'to'          => $to,
            'term'        => $term,
            'min_percent' => $minPercent,
            'subjects'    => $subjects,
            'students'    => $rows,
        ];
    }

    /**
     * Students below the minimum % in any subject (exam eligibility).
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query same as classSummary()
     * @return array<string,mixed>
     */
    public function shortage(array $actor, array $query): array
    {
        $summary = $this->classSummary($actor, $query);
        $list = [];
        foreach ($summary['students'] as $student) {
            foreach ($student['subjects'] as $subject) {
                if ($subject['held'] > 0 && $subject['percent'] < $summary['min_percent']) {
                    $list[] = [
                        'student_session_id' => $student['student_session_id'],
                        'student_id'         => $student['student_id'],
                        'full_name'          => $student['full_name'],
                        'roll_no'            => $student['roll_no'],
                        'admission_no'       => $student['admission_no'],
                        'subject_id'         => $subject['subject_id'],
                        'subject_name'       => $subject['subject_name'],
                        'held'               => $subject['held'],
                        'attended'           => $subject['attended'],
                        'percent'            => $subject['percent'],
                        'lectures_needed'    => $subject['lectures_needed'],
                    ];
                }
            }
        }
        usort($list, static function (array $a, array $b): int {
            return [$a['percent'], (string) $a['full_name']] <=> [$b['percent'], (string) $b['full_name']];
        });

        return [
            'class_id'       => $summary['class_id'],
            'section_id'     => $summary['section_id'],
            'from'           => $summary['from'],
            'to'             => $summary['to'],
            'term'           => $summary['term'],
            'min_percent'    => $summary['min_percent'],
            'total_students' => count(array_unique(array_column($list, 'student_session_id'))),
            'rows'           => $list,
        ];
    }

    /**
     * Attendance register: students x lectures of one subject.
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query class_id, section_id, subject_id, term_id | from + to
     * @return array<string,mixed>
     */
    public function register(array $actor, array $query): array
    {
        $this->assertStaff($actor);
        $classId = $this->requiredId($query, 'class_id');
        $sectionId = $this->requiredId($query, 'section_id');
        $subjectId = $this->requiredId($query, 'subject_id');
        $this->assertCanView($actor, $classId, $sectionId, null);
        [$from, $to, $term] = $this->range($actor, $query, true);

        $lectures = $this->model->lectures($actor['branch_id'], $actor['session_id'], [
            'class_id'   => $classId,
            'section_id' => $sectionId,
            'subject_id' => $subjectId,
            'from'       => $from,
            'to'         => $to,
        ]);
        usort($lectures, static function (array $a, array $b): int {
            return [$a['attendance_date'], $a['time_from']] <=> [$b['attendance_date'], $b['time_from']];
        });
        $lectureIds = array_map(static fn(array $lecture): int => (int) $lecture['id'], $lectures);
        $students = [];
        foreach ($this->studentCells($actor, $classId, $sectionId, $lectureIds) as $row) {
            $total = $this->calculator->totalsOfList(array_values(array_filter($row['statuses'], 'is_string')));
            $students[] = $row + [
                'held'     => $total['held'],
                'attended' => $total['attended'],
                'percent'  => $this->calculator->percent($total['attended'], $total['held']),
            ];
        }

        return [
            'class_id'   => $classId,
            'section_id' => $sectionId,
            'subject_id' => $subjectId,
            'from'       => $from,
            'to'         => $to,
            'term'       => $term,
            'statuses'   => $this->calculator->statusList(),
            'lectures'   => array_map(function (array $lecture): array {
                return [
                    'lecture_id'      => (int) $lecture['id'],
                    'lecture_type'    => (string) $lecture['lecture_type'],
                    'attendance_date' => $lecture['attendance_date'],
                    'order_no'        => (int) $lecture['order_no'],
                    'time_from'       => $lecture['time_from'],
                    'time_to'         => $lecture['time_to'],
                    'teacher_name'    => $this->nameOrNull($lecture['teacher_name']),
                    'topic'           => $lecture['topic'],
                ];
            }, $lectures),
            'students'   => $students,
        ];
    }

    /**
     * One class/section on one date: every lecture of the day with each
     * student's status (derived "daily" view).
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query class_id, section_id, date
     * @return array<string,mixed>
     */
    public function dayView(array $actor, array $query): array
    {
        $this->assertStaff($actor);
        $classId = $this->requiredId($query, 'class_id');
        $sectionId = $this->requiredId($query, 'section_id');
        $this->assertCanView($actor, $classId, $sectionId, null);
        $date = $this->dateParam($query, 'date', $this->today);
        $filters = ['class_id' => $classId, 'section_id' => $sectionId];

        $marked = $this->markedOn($actor, $filters, $date);
        $columns = [];
        foreach ($this->slotsForDate($actor, $date, $filters, null) as $slot) {
            $lecture = $marked[$this->slotKey($slot)] ?? null;
            unset($marked[$this->slotKey($slot)]);
            $columns[] = $this->slotInfo($slot, $date) + [
                'lecture_id' => $lecture !== null ? (int) $lecture['id'] : null,
                'is_marked'  => $lecture !== null,
            ];
        }
        foreach ($marked as $lecture) {
            $columns[] = $this->lectureOut($lecture) + ['is_marked' => true];
        }
        usort($columns, [$this, 'compareByTime']);

        $lectureIds = array_map(static fn(array $column): ?int => $column['lecture_id'], $columns);
        $students = [];
        foreach ($this->studentCells($actor, $classId, $sectionId, $lectureIds) as $row) {
            $total = $this->calculator->totalsOfList(array_values(array_filter($row['statuses'], 'is_string')));
            $students[] = $row + ['held' => $total['held'], 'attended' => $total['attended']];
        }

        return [
            'date'     => $date,
            'day_name' => $this->dayName($date),
            'holiday'  => $this->model->holidayOn($actor['branch_id'], $actor['session_id'], $date),
            'statuses' => $this->calculator->statusList(),
            'lectures' => $columns,
            'students' => $students,
        ];
    }

    /**
     * Percentages of a class/section for every semester of the session.
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query class_id, section_id, subject_id?, min_percent?
     * @return array<string,mixed>
     */
    public function semesterReport(array $actor, array $query): array
    {
        $this->assertStaff($actor);
        $classId = $this->requiredId($query, 'class_id');
        $sectionId = $this->requiredId($query, 'section_id');
        $subjectId = $this->optionalId($query, 'subject_id');
        $this->assertCanView($actor, $classId, $sectionId, null);
        $minPercent = $this->minPercent($query);
        $terms = $this->sessionTerms($actor);

        $countsByTerm = [];
        $allCounts = [];
        foreach ($terms as $term) {
            $counts = $this->classCounts(
                $actor,
                $classId,
                $sectionId,
                $subjectId,
                $term['start_date'],
                $term['end_date']
            );
            $countsByTerm[$term['id']] = $this->countsByStudent($counts);
            $allCounts = array_merge($allCounts, $counts);
        }
        $subjects = $this->mergeSubjects($this->model->timetableSubjects($classId, $sectionId), $allCounts, $subjectId);

        $rows = [];
        foreach ($this->classStudents($actor, $classId, $sectionId) as $student) {
            $ssId = (int) $student['student_session_id'];
            $hasData = false;
            $termRows = [];
            foreach ($terms as $term) {
                $counts = $countsByTerm[$term['id']][$ssId] ?? [];
                $hasData = $hasData || $counts !== [];
                $row = $this->studentRow($student, $counts, $subjects, $minPercent);
                $termRows[] = [
                    'term_id'        => $term['id'],
                    'overall'        => $row['overall'],
                    'short_subjects' => $row['short_subjects'],
                    'subjects'       => $row['subjects'],
                ];
            }
            if (!$hasData && $student['is_active'] !== 'yes') {
                continue;
            }
            $rows[] = [
                'student_session_id' => $ssId,
                'student_id'         => (int) $student['student_id'],
                'full_name'          => $student['full_name'],
                'roll_no'            => $student['roll_no'],
                'admission_no'       => $student['admission_no'],
                'terms'              => $termRows,
            ];
        }

        return [
            'class_id'    => $classId,
            'section_id'  => $sectionId,
            'min_percent' => $minPercent,
            'terms'       => $terms,
            'subjects'    => $subjects,
            'students'    => $rows,
        ];
    }

    /**
     * One student's subject-wise attendance (admin / teacher view).
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query term_id? | from? to?, min_percent?, with_lectures?
     * @return array<string,mixed>
     */
    public function studentReport(array $actor, int $studentSessionId, array $query): array
    {
        $this->assertStaff($actor);
        $student = $this->studentBySessionId($actor, $studentSessionId);
        $this->assertCanView($actor, (int) $student['class_id'], (int) $student['section_id'], null);

        return $this->studentAttendance($actor, $student, $query);
    }

    // ------------------------------------------------------------------
    // Student app
    // ------------------------------------------------------------------

    /**
     * @param array<string,mixed> $actor student actor (id = students.id)
     * @param array<string,mixed> $query term_id? | from? to?
     * @return array<string,mixed>
     */
    public function studentSummary(array $actor, array $query): array
    {
        $student = $this->currentStudent($actor);

        return $this->studentAttendance($actor, $student, ['with_lectures' => '0'] + $query);
    }

    /**
     * Every semester of the session with the student's percentages.
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query min_percent?
     * @return array<string,mixed>
     */
    public function studentSemesters(array $actor, array $query): array
    {
        $student = $this->currentStudent($actor);
        $terms = [];
        foreach ($this->sessionTerms($actor) as $term) {
            $data = $this->studentAttendance($actor, $student, ['term_id' => $term['id']] + $query);
            $terms[] = [
                'term'     => $term,
                'is_current' => $term['start_date'] <= $this->today && $term['end_date'] >= $this->today,
                'overall'  => $data['overall'],
                'subjects' => $data['subjects'],
            ];
        }

        return [
            'min_percent' => $this->minPercent($query),
            'statuses'    => $this->calculator->statusList(),
            'terms'       => $terms,
        ];
    }

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query term_id? | from? to?
     * @return array<string,mixed>
     */
    public function studentSubjectLectures(array $actor, int $subjectId, array $query): array
    {
        $student = $this->currentStudent($actor);
        [$from, $to, $term] = $this->range($actor, $query, false);
        $ssId = (int) $student['student_session_id'];
        $lectures = $this->model->studentLectures($actor['branch_id'], $ssId, $from, $to, $subjectId);
        $total = $this->calculator->totalsOfList(array_column($lectures, 'status'));
        $minPercent = $this->minPercent($query);

        return [
            'subject_id'  => $subjectId,
            'from'        => $from,
            'to'          => $to,
            'term'        => $term,
            'min_percent' => $minPercent,
            'statuses'    => $this->calculator->statusList(),
            'summary'     => $this->calculator->percentBlock($total, $minPercent),
            'lectures'    => array_map(fn(array $lecture): array => $this->studentLectureOut($lecture), $lectures),
        ];
    }

    /**
     * The student's lectures of a date (timetable + extra) with statuses.
     *
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $query date?
     * @return array<string,mixed>
     */
    public function studentDay(array $actor, array $query): array
    {
        $student = $this->currentStudent($actor);
        $date = $this->dateParam($query, 'date', $this->today);
        $notTaken = array_flip($this->model->subjectsNotAssigned((int) $student['student_id'], $actor['session_id']));

        $marked = [];
        $ssId = (int) $student['student_session_id'];
        foreach ($this->model->studentLectures($actor['branch_id'], $ssId, $date, $date) as $row) {
            $marked[(int) $row['order_no']] = $row;
        }

        $items = [];
        $filters = ['class_id' => (int) $student['class_id'], 'section_id' => (int) $student['section_id']];
        foreach ($this->slotsForDate($actor, $date, $filters, null) as $slot) {
            if (isset($notTaken[(int) $slot['subject_id']])) {
                continue;
            }
            $row = $marked[(int) $slot['order_no']] ?? null;
            unset($marked[(int) $slot['order_no']]);
            $teacher = $slot['substitute'] !== null ? $slot['substitute']['teacher_name'] : $slot['teacher_name'];
            $items[] = [
                'lecture_type' => self::TYPE_REGULAR,
                'order_no'     => (int) $slot['order_no'],
                'time_from'    => $slot['time_from'],
                'time_to'      => $slot['time_to'],
                'subject_id'   => (int) $slot['subject_id'],
                'subject_name' => $row['subject_name'] ?? $slot['subject_name'],
                'teacher_name' => $this->nameOrNull($row['teacher_name'] ?? $teacher),
                'room_no'      => $slot['room_no'],
                'topic'        => $row['topic'] ?? null,
                'status'       => $row['status'] ?? null,
                'status_label' => isset($row['status']) ? $this->calculator->label((string) $row['status']) : null,
                'is_marked'    => $row !== null,
            ];
        }
        foreach ($marked as $row) {
            $items[] = $this->studentLectureOut($row) + ['room_no' => null, 'is_marked' => true];
        }
        usort($items, [$this, 'compareByTime']);

        return [
            'date'     => $date,
            'day_name' => $this->dayName($date),
            'holiday'  => $this->model->holidayOn($actor['branch_id'], $actor['session_id'], $date),
            'statuses' => $this->calculator->statusList(),
            'lectures' => $items,
        ];
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $student student_session_id, student_id, class_id, section_id, ...
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    private function studentAttendance(array $actor, array $student, array $query): array
    {
        [$from, $to, $term] = $this->range($actor, $query, false);
        $minPercent = $this->minPercent($query);
        $ssId = (int) $student['student_session_id'];

        $notTaken = array_flip($this->model->subjectsNotAssigned((int) $student['student_id'], $actor['session_id']));
        $subjects = array_values(array_filter(
            $this->model->timetableSubjects((int) $student['class_id'], (int) $student['section_id']),
            static fn(array $subject): bool => !isset($notTaken[$subject['subject_id']])
        ));
        $counts = $this->model->statusCounts(
            $actor['branch_id'],
            $actor['session_id'],
            $from,
            $to,
            ['student_session_id' => $ssId]
        );
        $subjects = $this->mergeSubjects($subjects, $counts, null);
        $row = $this->studentRow($student, $this->countsByStudent($counts)[$ssId] ?? [], $subjects, $minPercent);

        $result = [
            'student'     => [
                'student_session_id' => $ssId,
                'student_id'         => (int) $student['student_id'],
                'full_name'          => $student['full_name'] ?? null,
                'roll_no'            => $student['roll_no'] ?? null,
                'admission_no'       => $student['admission_no'] ?? null,
                'class_id'           => (int) $student['class_id'],
                'section_id'         => (int) $student['section_id'],
                'class_name'         => $student['class_name'] ?? null,
                'section_name'       => $student['section_name'] ?? null,
            ],
            'from'        => $from,
            'to'          => $to,
            'term'        => $term,
            'min_percent' => $minPercent,
            'statuses'    => $this->calculator->statusList(),
            'overall'     => $row['overall'],
            'subjects'    => $row['subjects'],
        ];
        if (!empty($query['with_lectures']) && (string) $query['with_lectures'] !== '0') {
            $result['lectures'] = array_map(
                fn(array $lecture): array => $this->studentLectureOut($lecture),
                $this->model->studentLectures($actor['branch_id'], $ssId, $from, $to)
            );
        }

        return $result;
    }

    /**
     * @param array<string,mixed> $student
     * @param array<int,array<string,int>> $countsBySubject subject_id => status => count
     * @param list<array<string,mixed>> $subjects
     * @return array<string,mixed>
     */
    private function studentRow(array $student, array $countsBySubject, array $subjects, float $minPercent): array
    {
        $subjectRows = [];
        $overallCounts = [];
        foreach ($subjects as $subject) {
            $subjectId = (int) $subject['subject_id'];
            $statusCounts = $countsBySubject[$subjectId] ?? [];
            foreach ($statusCounts as $status => $number) {
                $overallCounts[$status] = ($overallCounts[$status] ?? 0) + $number;
            }
            $subjectRows[] = [
                'subject_id'   => $subjectId,
                'subject_name' => $subject['subject_name'],
                'subject_code' => $subject['subject_code'] ?? null,
                'counts'       => (object) $statusCounts,
            ] + $this->calculator->percentBlock($this->calculator->totals($statusCounts), $minPercent);
        }
        $overall = $this->calculator->percentBlock($this->calculator->totals($overallCounts), $minPercent);
        $overall['counts'] = (object) $overallCounts;

        return [
            'student_session_id' => (int) $student['student_session_id'],
            'student_id'         => (int) $student['student_id'],
            'full_name'          => $student['full_name'] ?? null,
            'roll_no'            => $student['roll_no'] ?? null,
            'admission_no'       => $student['admission_no'] ?? null,
            'overall'            => $overall,
            'short_subjects'     => count(array_filter($subjectRows, static fn(array $row): bool => $row['is_short'])),
            'subjects'           => $subjectRows,
        ];
    }

    /**
     * Students of the class with one status per lecture (null = not in it /
     * lecture not marked).
     *
     * @param array<string,mixed> $actor
     * @param list<?int> $lectureIds
     * @return list<array<string,mixed>>
     */
    private function studentCells(array $actor, int $classId, int $sectionId, array $lectureIds): array
    {
        $cells = [];
        foreach ($this->model->statusesForLectures(array_values(array_filter($lectureIds))) as $row) {
            $cells[(int) $row['student_session_id']][(int) $row['master_id']] = $row['status'];
        }
        $rows = [];
        foreach ($this->classStudents($actor, $classId, $sectionId) as $student) {
            $ssId = (int) $student['student_session_id'];
            if (!isset($cells[$ssId]) && $student['is_active'] !== 'yes') {
                continue;
            }
            $statuses = [];
            foreach ($lectureIds as $lectureId) {
                $statuses[] = $lectureId !== null ? ($cells[$ssId][$lectureId] ?? null) : null;
            }
            $rows[] = [
                'student_session_id' => $ssId,
                'student_id'         => (int) $student['student_id'],
                'full_name'          => $student['full_name'],
                'roll_no'            => $student['roll_no'],
                'admission_no'       => $student['admission_no'],
                'statuses'           => $statuses,
            ];
        }

        return $rows;
    }

    /**
     * @param array<string,mixed> $actor
     * @return list<array<string,mixed>>
     */
    private function classCounts(
        array $actor,
        int $classId,
        int $sectionId,
        ?int $subjectId,
        string $from,
        string $to
    ): array
    {
        return $this->model->statusCounts($actor['branch_id'], $actor['session_id'], $from, $to, array_filter([
            'class_id'   => $classId,
            'section_id' => $sectionId,
            'subject_id' => $subjectId,
        ]));
    }

    /**
     * @param list<array{student_session_id:int,subject_id:int,status:string,total:int}> $counts
     * @return array<int,array<int,array<string,int>>> student_session_id => subject_id => status => count
     */
    private function countsByStudent(array $counts): array
    {
        $result = [];
        foreach ($counts as $row) {
            $result[$row['student_session_id']][$row['subject_id']][$row['status']] = $row['total'];
        }

        return $result;
    }

    /**
     * Timetable subjects plus any subject that has attendance in the range
     * but is no longer in the timetable (e.g. only extra lectures).
     *
     * @param list<array<string,mixed>> $subjects
     * @param list<array<string,mixed>> $counts
     * @return list<array<string,mixed>>
     */
    private function mergeSubjects(array $subjects, array $counts, ?int $onlySubjectId): array
    {
        $known = [];
        foreach ($subjects as $subject) {
            $known[(int) $subject['subject_id']] = $subject;
        }
        $missing = [];
        foreach ($counts as $row) {
            if (!isset($known[$row['subject_id']])) {
                $missing[] = $row['subject_id'];
            }
        }
        $names = $this->model->subjectNames(array_values(array_unique($missing)));
        foreach (array_unique($missing) as $subjectId) {
            $known[$subjectId] = [
                'subject_id'   => $subjectId,
                'subject_name' => $names[$subjectId] ?? null,
                'subject_code' => null,
            ];
        }
        if ($onlySubjectId !== null) {
            $known = array_intersect_key($known, [$onlySubjectId => true]);
        }

        return array_values($known);
    }

    /**
     * @param array<string,mixed> $actor
     * @return list<array<string,mixed>>
     */
    private function sessionTerms(array $actor): array
    {
        if ($this->terms === null) {
            throw new SubjectAttendanceException(503, 'Semesters are not available.', 'MODULE_NOT_INSTALLED');
        }
        $terms = $this->terms->list($actor['branch_id'], $actor['session_id'])['terms'];
        if ($terms === []) {
            throw SubjectAttendanceException::conflict(
                'No semesters are defined for the active session. Add them under Semesters first.',
                'NO_SEMESTERS'
            );
        }

        return $terms;
    }
}
