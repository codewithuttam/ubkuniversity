<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/StudentPanelException.php';

/**
 * Student panel pages built from existing ERP data: Hall Ticket (exam
 * schedule + admit card settings), Transcript (exam marks across sessions),
 * Events, Scholarships, Hostel and Canteen / mess. $s is the student from
 * the token: {student_id, branch_id, session_id}.
 */
class StudentPanelService
{
    private StudentPanelModel $model;
    private CI_DB_query_builder $db;
    private string $today;

    public function __construct(StudentPanelModel $model, CI_DB_query_builder $db, ?string $today = null)
    {
        $this->model = $model;
        $this->db = $db;
        $this->today = $today ?? date('Y-m-d');
    }

    // ==================================================================
    // Hall ticket
    // ==================================================================

    /**
     * @return array<string,mixed>
     */
    public function admitCard(array $s, int $examId): array
    {
        $exam = $this->model->exam($s['branch_id'], $examId);
        $student = $this->model->student($s['branch_id'], $s['student_id'], $s['session_id']);
        if ($exam === null || $student === null || $student['class_id'] === null || (int) $exam['session_id'] !== $s['session_id']) {
            throw StudentPanelException::notFound();
        }
        $schedule = $this->model->admitSchedule($examId, $s['session_id'], (int) $student['class_id'], (int) $student['section_id'], $s['student_id']);
        if ($schedule === []) {
            throw StudentPanelException::notFound();
        }

        $saved = $this->model->admitSettings($s['branch_id']);
        $settings = [
            'subject_show'          => (int) ($saved['subject_show'] ?? 1),
            'room_no'               => (int) ($saved['room_no'] ?? 0),
            'roll_no_convert'       => (int) ($saved['roll_no_convert'] ?? 0),
            'student_photo'         => (int) ($saved['student_photo'] ?? 0),
            'student_address'       => (int) ($saved['student_address'] ?? 0),
            'ic_signature'          => (int) ($saved['ic_signature'] ?? 0),
            'invigilator_signature' => (int) ($saved['invigilator_signature'] ?? 0),
        ];
        if (($exam['in_admit_card_subject'] ?? 'Yes') === 'No') {
            $settings['subject_show'] = 0;
        }
        $school = $this->model->schoolInfo($s['branch_id']);
        $hold = $this->model->admitHoldReason($s['branch_id'], $examId, $s['student_id']);

        $out = [
            'available' => $hold === null,
            'reason'    => $hold,
            'exam'      => [
                'id'          => (int) $exam['id'],
                'name'        => $exam['name'],
                'start_date'  => $exam['start_date'],
                'end_date'    => $exam['end_date'],
                'instruction' => $exam['instruction'] !== '' ? $exam['instruction'] : null,
            ],
            'student'   => [
                'name'         => $student['name'],
                'admission_no' => $student['admission_no'],
                'roll_no'      => $student['roll_no'] !== '' ? $student['roll_no'] : null,
                'class'        => $student['class'],
                'section'      => $student['section'],
                'image'        => $student['image'] ?: null,
                'address'      => $student['address'] ?: null,
            ],
            'school'    => [
                'name'                  => $school['name'] ?? null,
                'address'               => $school['address'] ?? null,
                'affliated_description' => $school['affliated_description'] ?? null,
                'school_code'           => $school['school_Code'] ?? null,
                'fees_receipt_logo'     => ($school['fees_receipt_logo'] ?? '') !== '' ? $school['fees_receipt_logo'] : null,
            ],
            'settings'  => $settings,
        ];
        if ($hold === null) {
            $classRoom = $settings['room_no'] === 1 ? $this->model->examRoom($examId, (int) $student['class_id'], (int) $student['section_id'], $student['roll_no']) : null;
            $out['schedule'] = array_map(static fn (array $r): array => [
                'subject'      => $r['subject'],
                'paper_type'   => $r['paper_type'],
                'date_of_exam' => $r['date_of_exam'],
                'start_to'     => self::examTime($r['start_to']),
                'end_from'     => self::examTime($r['end_from']),
                'room_no'      => $settings['room_no'] === 1 ? (($r['room_no'] ?? '') !== '' ? $r['room_no'] : $classRoom) : null,
            ], $schedule);
        }

        return $out;
    }

    // ==================================================================
    // Transcript
    // ==================================================================

    /**
     * Results of every finished exam that holds the student's marks, all
     * sessions, oldest first. Totals follow the ERP mark sheet: theory +
     * practical + assessment marks, grade from the branch grade scale on
     * the rounded percentage.
     *
     * @return array<string,mixed>
     */
    public function transcript(array $s): array
    {
        $student = $this->model->student($s['branch_id'], $s['student_id'], $s['session_id']);
        if ($student === null) {
            throw StudentPanelException::notFound();
        }
        $grades = $this->model->grades($s['branch_id']);
        $sessions = [];
        foreach ($this->model->enrolments($s['student_id']) as $enrolment) {
            $exams = [];
            foreach ($this->model->finishedExamsWithMarks($s['branch_id'], $s['student_id'], (int) $enrolment['session_id'], $this->today) as $exam) {
                $result = $this->examResult((int) $exam['id'], (int) $enrolment['class_id'], $s['student_id'], $grades);
                if ($result['subjects'] === [] || $result['total'] === 0) {
                    continue;
                }
                $exams[] = ['id' => (int) $exam['id'], 'name' => $exam['name']] + $result;
            }
            if ($exams === []) {
                continue;
            }
            $sessions[] = [
                'session' => $enrolment['session'],
                'class'   => $enrolment['class'],
                'section' => $enrolment['section'],
                'result'  => ['Promoted' => 'Promoted', 'Leave' => 'Left'][$enrolment['current_status']] ?? null,
                'exams'   => $exams,
            ];
        }
        if ($sessions === []) {
            throw StudentPanelException::notFound();
        }

        return [
            'student'  => [
                'name'           => $student['name'],
                'admission_no'   => $student['admission_no'],
                'admission_date' => self::date($student['admission_date']),
                'dob'            => self::date($student['dob']),
                'father_name'    => $student['father_name'] ?: null,
                'mother_name'    => $student['mother_name'] ?: null,
            ],
            'sessions' => $sessions,
        ];
    }

    /**
     * @param list<array<string,mixed>> $grades
     * @return array{obtained:float,total:float,percentage:?float,grade:?string,subjects:list<array<string,mixed>>}
     */
    private function examResult(int $examId, int $classId, int $studentId, array $grades): array
    {
        // One subject can have a theory row and a practical row; marks are per subject.
        $bySubject = [];
        foreach ($this->model->examSubjectRows($examId, $classId, $studentId) as $row) {
            $key = (int) $row['subjects_id'];
            if (!isset($bySubject[$key])) {
                $bySubject[$key] = $row + ['practical_full' => 0.0];
            }
            $bySubject[$key]['practical_full'] = max($bySubject[$key]['practical_full'], (float) $row['practical_full_marks']);
        }
        $marksIds = array_values(array_filter(array_map(static fn (array $r): int => (int) $r['marks_id'], $bySubject)));
        $assessments = $this->model->assessmentTotals($marksIds);

        $subjects = [];
        $obtainedTotal = 0.0;
        $fullTotal = 0.0;
        foreach ($bySubject as $row) {
            if ($row['marks_id'] === null) {
                continue;
            }
            $assessment = $assessments[(int) $row['marks_id']] ?? ['obtained' => 0.0, 'max' => 0.0];
            $full = (float) $row['full_marks'] + $row['practical_full'] + $assessment['max'];
            $absent = $row['marks_status'] === 'Absent' && ((float) $row['practical_full'] === 0.0 || $row['practical_attendance'] === 'Absent');
            if ($absent) {
                $subjects[] = ['subject' => $row['subject'], 'obtained' => null, 'full_marks' => self::num($full), 'grade' => 'AB'];
                $fullTotal += $full;
                continue;
            }
            $obtained = (float) $row['exam_marks'] + (float) $row['practical_marks'] + $assessment['obtained'];
            $subjects[] = [
                'subject'    => $row['subject'],
                'obtained'   => self::num($obtained),
                'full_marks' => self::num($full),
                'grade'      => $full > 0 ? $this->grade($grades, $obtained / $full * 100) : null,
            ];
            $obtainedTotal += $obtained;
            $fullTotal += $full;
        }
        $percentage = $fullTotal > 0 ? round($obtainedTotal / $fullTotal * 100, 2) : null;

        return [
            'obtained'   => self::num($obtainedTotal),
            'total'      => self::num($fullTotal),
            'percentage' => $percentage,
            'grade'      => $percentage !== null ? $this->grade($grades, $percentage) : null,
            'subjects'   => $subjects,
        ];
    }

    /**
     * @param list<array<string,mixed>> $grades
     */
    private function grade(array $grades, float $percent): ?string
    {
        $rounded = round($percent);
        foreach ($grades as $grade) {
            if ((float) $grade['mark_from'] <= $rounded && (float) $grade['mark_to'] >= $rounded) {
                return (string) $grade['grade_title'];
            }
        }

        return null;
    }

    // ==================================================================
    // Events
    // ==================================================================

    /**
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function events(array $s, string $when, int $offset, int $limit): array
    {
        if (!in_array($when, ['upcoming', 'past'], true)) {
            throw StudentPanelException::invalid('when must be upcoming or past.');
        }
        $classId = $this->classId($s);
        $result = $this->model->studentEvents($s['branch_id'], $s['student_id'], $classId, $when === 'upcoming', $this->today, $offset, $limit);

        return ['rows' => array_map(fn (array $e): array => $this->presentEvent($e), $result['rows']), 'total' => $result['total']];
    }

    /**
     * Join or leave an event. The event row is locked so the last seat
     * cannot be taken twice, and joining again keeps the one seat.
     *
     * @return array<string,mixed> the event as listed
     */
    public function register(array $s, int $eventId, string $action): array
    {
        if (!in_array($action, ['join', 'leave'], true)) {
            throw StudentPanelException::invalid('action must be join or leave.');
        }
        $this->db->trans_begin();
        try {
            $event = $this->model->eventForUpdate($s['branch_id'], $eventId);
            if ($event === null || $event['status'] !== 'published' || !$this->classAllowed($event['class_ids'], $this->classId($s))) {
                throw StudentPanelException::notFound();
            }
            $registration = $this->model->registration($eventId, $s['student_id']);
            $joined = $registration !== null && $registration['status'] === 'joined';
            if ($action === 'join' && !$joined) {
                $this->assertCanRegister($event);
                if ($event['max_seats'] !== null && $this->model->joinedCount($eventId) >= (int) $event['max_seats']) {
                    throw StudentPanelException::invalid('No seats are left for this event.');
                }
                $this->model->saveRegistration($s['branch_id'], $eventId, $s['student_id'], 'joined');
            } elseif ($action === 'leave' && $joined) {
                if ($event['start_date'] <= $this->today) {
                    throw StudentPanelException::invalid('You cannot leave an event that has already started.');
                }
                $this->model->saveRegistration($s['branch_id'], $eventId, $s['student_id'], 'left');
            }
            $this->db->trans_commit();
        } catch (Throwable $throwable) {
            $this->db->trans_rollback();
            throw $throwable;
        }

        $rows = $this->model->studentEvents($s['branch_id'], $s['student_id'], $this->classId($s), $event['end_date'] >= $this->today, $this->today, 0, 1000)['rows'];
        foreach ($rows as $row) {
            if ((int) $row['id'] === $eventId) {
                return $this->presentEvent($row);
            }
        }

        throw StudentPanelException::notFound();
    }

    private function assertCanRegister(array $event): void
    {
        if ((int) $event['registration_open'] !== 1) {
            throw StudentPanelException::invalid('Registration is not open for this event.');
        }
        $lastDate = $event['last_date'] ?? null;
        if (($lastDate !== null && $lastDate < $this->today) || ($lastDate === null && $event['start_date'] <= $this->today)) {
            throw StudentPanelException::invalid('The last date to register has passed.');
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function presentEvent(array $e): array
    {
        $seatsLeft = $e['max_seats'] !== null ? max(0, (int) $e['max_seats'] - (int) $e['joined_count']) : null;
        $lastDate = $e['last_date'] ?? null;
        $open = (int) $e['registration_open'] === 1
            && ($lastDate !== null ? $lastDate >= $this->today : $e['start_date'] > $this->today);

        return [
            'id'           => (int) $e['id'],
            'title'        => $e['title'],
            'category'     => $e['category'],
            'description'  => $e['description'],
            'start_date'   => $e['start_date'],
            'end_date'     => $e['end_date'],
            'start_time'   => self::hhmm($e['start_time']),
            'end_time'     => self::hhmm($e['end_time']),
            'venue'        => $e['venue'],
            'image'        => $e['image'],
            'can_register' => $open && ($seatsLeft === null || $seatsLeft > 0 || (int) $e['registered'] === 1),
            'last_date'    => $lastDate,
            'seats_left'   => $seatsLeft,
            'registered'   => (int) $e['registered'] === 1,
        ];
    }

    // ==================================================================
    // Scholarships
    // ==================================================================

    /**
     * @return array{received:list<array<string,mixed>>,available:list<array<string,mixed>>}
     */
    public function scholarships(array $s): array
    {
        $received = [];
        foreach ($this->model->financeScholarships($s['branch_id'], $s['student_id']) as $row) {
            $disbursed = $row['status'] === 'disbursed';
            $received[] = [
                'id'          => (int) $row['id'],
                'name'        => $row['name'],
                'session'     => $row['session'],
                'amount'      => self::num((float) ($disbursed && (float) $row['amount_received'] > 0 ? $row['amount_received'] : $row['amount_sanctioned'])),
                'status'      => $disbursed ? 'credited' : 'approved',
                'credited_on' => $disbursed ? $row['disbursed_on'] : null,
                'source'      => 'finance',
            ];
        }
        foreach ($this->model->approvedApplications($s['branch_id'], $s['student_id']) as $row) {
            $amount = $row['amount'] ?? $row['opening_amount'];
            $received[] = [
                'id'          => (int) $row['id'],
                'name'        => $row['name'] ?? $row['category_name'],
                'session'     => $row['session'],
                'amount'      => $amount !== null ? self::num((float) $amount) : null,
                'status'      => $row['credited_on'] !== null ? 'credited' : 'approved',
                'credited_on' => $row['credited_on'],
                'source'      => 'application',
            ];
        }
        $available = array_map(static fn (array $o): array => [
            'id'          => (int) $o['id'],
            'name'        => $o['name'],
            'description' => $o['description'],
            'eligibility' => $o['eligibility'],
            'amount'      => $o['amount'] !== null ? self::num((float) $o['amount']) : null,
            'last_date'   => $o['last_date'],
            'applied'     => (int) $o['applied'] === 1,
        ], $this->model->openOpenings($s['branch_id'], $s['student_id'], $this->classId($s), $this->today));

        if ($received === [] && $available === []) {
            throw StudentPanelException::notFound();
        }

        return ['received' => $received, 'available' => $available];
    }

    // ==================================================================
    // Hostel and canteen
    // ==================================================================

    /**
     * @return array<string,mixed>
     */
    public function hostel(array $s): array
    {
        $allocation = $this->model->hostelAllocation($s['branch_id'], $s['student_id']);
        if ($allocation === null) {
            throw StudentPanelException::notFound();
        }
        $roomTypes = ['single' => 'Single', 'double' => '2 sharing', 'triple' => '3 sharing', 'four_bed' => '4 sharing', 'dormitory' => 'Dormitory'];

        return [
            'hostel'    => $allocation['hostel'],
            'room_no'   => $allocation['room_number'],
            'room_type' => $roomTypes[$allocation['room_type']] ?? $allocation['room_type'],
            'bed_no'    => $allocation['bed_number'],
            'joined_on' => $allocation['allocation_date'],
            'warden'    => $this->model->warden($s['branch_id'], (int) $allocation['hostel_id'], $allocation['warden_staff_id'] !== null ? (int) $allocation['warden_staff_id'] : null),
            'fees'      => array_map(fn (array $f): array => $this->presentFee($f), $this->model->hostelFees($s['branch_id'], (int) $allocation['id'])),
        ];
    }

    /**
     * The week's menu for the student's mess (or the general menu when the
     * student is not enrolled in a mess or it has no menu of its own).
     *
     * @return list<array<string,mixed>>
     */
    public function menu(array $s, ?string $weekStart): array
    {
        if ($weekStart === null || $weekStart === '') {
            $monday = new DateTimeImmutable($this->today);
            $monday = $monday->modify('-' . ((int) $monday->format('N') - 1) . ' days');
        } else {
            $monday = DateTimeImmutable::createFromFormat('!Y-m-d', $weekStart);
            if ($monday === false || $monday->format('Y-m-d') !== $weekStart || $monday->format('N') !== '1') {
                throw StudentPanelException::invalid('week_start must be a Monday (YYYY-MM-DD).');
            }
        }
        if (!$this->model->hasTable('hostel_mess_menus')) {
            throw StudentPanelException::notFound();
        }
        $messId = $this->model->studentMessId($s['branch_id'], $s['student_id']);
        $rows = $messId !== null ? $this->model->menu($s['branch_id'], $messId) : [];
        if ($rows === []) {
            $rows = $this->model->menu($s['branch_id'], 0);
        }
        if ($rows === []) {
            throw StudentPanelException::notFound();
        }
        $byDay = [];
        foreach ($rows as $row) {
            $byDay[(int) $row['weekday']][] = [
                'name'  => $row['meal_name'],
                'time'  => self::hhmm($row['meal_time']),
                'items' => array_values((array) json_decode((string) $row['items'], true)),
            ];
        }
        $out = [];
        for ($day = 1; $day <= 7; $day++) {
            $out[] = ['date' => $monday->modify('+' . ($day - 1) . ' days')->format('Y-m-d'), 'meals' => $byDay[$day] ?? []];
        }

        return $out;
    }

    /**
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function messBills(array $s, int $offset, int $limit): array
    {
        $result = $this->model->messBills($s['branch_id'], $s['student_id'], $offset, $limit);

        return ['rows' => array_map(function (array $f): array {
            $fee = $this->presentFee($f);
            $days = null;
            if (!empty($f['billing_period_end'])) {
                $days = (int) (new DateTimeImmutable($f['billing_period_start']))->diff(new DateTimeImmutable($f['billing_period_end']))->days + 1;
            }

            return ['id' => (int) $f['id'], 'month' => $fee['month'], 'days' => $days, 'amount' => $fee['amount'], 'paid' => $fee['paid'], 'due_date' => $fee['due_date'], 'status' => $fee['status']];
        }, $result['rows']), 'total' => $result['total']];
    }

    /**
     * @return array<string,mixed>
     */
    private function presentFee(array $f): array
    {
        $amount = max(0.0, (float) $f['amount'] - (float) $f['discount_amount']);
        $status = ['paid' => 'paid', 'waived' => 'paid', 'partial' => 'partial'][$f['status']] ?? 'unpaid';

        return [
            'month'    => (new DateTimeImmutable($f['billing_period_start']))->format('F Y'),
            'fee_type' => $f['fee_type'],
            'amount'   => self::num($amount),
            'paid'     => self::num((float) $f['paid_amount']),
            'due_date' => $f['due_date'],
            'status'   => $status,
        ];
    }

    // ==================================================================
    // Helpers
    // ==================================================================

    private function classId(array $s): ?int
    {
        $student = $this->model->student($s['branch_id'], $s['student_id'], $s['session_id']);

        return $student !== null && $student['class_id'] !== null ? (int) $student['class_id'] : null;
    }

    private function classAllowed(?string $classIdsJson, ?int $classId): bool
    {
        $ids = $classIdsJson !== null && $classIdsJson !== '' ? array_map('intval', (array) json_decode($classIdsJson, true)) : [];

        return $ids === [] || ($classId !== null && in_array($classId, $ids, true));
    }

    /** "09:00:00", "9:00 AM" or "09:00" -> "09:00"; anything else -> null. */
    public static function hhmm($value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        $time = strtotime('1970-01-01 ' . trim((string) $value));

        return $time === false ? null : date('H:i', $time);
    }

    /** Exam times are free text ("09:00", "1:21 pm"); "00:00" is what the ERP stores when no time was entered. */
    private static function examTime($value): ?string
    {
        $time = self::hhmm($value);

        return $time === '00:00' ? null : $time;
    }

    private static function date($value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) && substr($value, 0, 10) !== '0000-00-00' ? substr($value, 0, 10) : null;
    }

    /** Whole numbers as int, others with two decimals. */
    private static function num(float $value)
    {
        return floor($value) === $value ? (int) $value : round($value, 2);
    }
}
