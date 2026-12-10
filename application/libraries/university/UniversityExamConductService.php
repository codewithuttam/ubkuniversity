<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExamMarksSupport.php';
require_once __DIR__ . '/UniversityExamVault.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * Exam day (module U5b, E5b-Q5, Q6).
 *
 * - Attendance of theory papers is marked per room and slot from the U5a
 *   seating, by the invigilators on duty there (or the chief superintendent /
 *   squad of the centre, or the exam office), from the exam date on. Present
 *   students need the answer-book number (unique in the session). Attendance
 *   locks at the end of the exam day or when the exam office locks the slot;
 *   after that only the exam office changes it, with a reason that goes to
 *   the change log. Once a paper's answer books are coded it cannot change.
 *   (Practical attendance is part of the practical marks sheet.)
 * - Unfair-means cases are reported by anyone on duty in the slot (or the
 *   paper's practical examiners) or the exam office, with encrypted evidence
 *   files. The exam office sets the hearing and proposes the penalty, then
 *   the M4 chain uni_ufm_case decides it. Marks stay withheld until then.
 */
final class UniversityExamConductService
{
    use UniversityExamMarksSupport;

    public const PENALTIES = ['none', 'warning', 'cancel_paper', 'cancel_session', 'debar'];
    private const MAX_EVIDENCE_BYTES = 10 * 1048576;

    private $model;
    private UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    private ?UniversityExamVault $vault;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?UniversityExamVault $vault, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->vault = $vault;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    /**
     * Listener for UniversityWorkflowService: the case follows its approval
     * run; a decision releases the withheld marks.
     *
     * @return array<string, callable>
     */
    public static function workflowListeners($model, ?callable $now = null): array
    {
        $now = $now ?? static fn (): string => date('Y-m-d H:i:s');

        return [
            'uni_ufm_case' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $now): void {
                $case = $model->caseRow($branchId, $id);
                if ($case === null) {
                    return;
                }
                $change = ['workflow_instance_id' => $instanceId];
                if ($status === 'pending') {
                    $change['status'] = 'in_approval';
                } elseif ($status === 'approved') {
                    $change += ['status' => $case['penalty'] === 'none' ? 'dropped' : 'decided', 'decided_at' => $now()];
                } else {
                    $change['status'] = 'hearing';
                }
                $model->setCaseStatus($branchId, $id, $change);
                UniversityExamMarksBuilder::rebuild($model, [(int) $case['form_course_id']]);
            },
        ];
    }

    // ----------------------------------------------------------- attendance

    /** Exam office, or staff on duty in the slot at the room (invigilator / reliever) or its centre (chief / squad). */
    private function assertRoomAccess(array $actor, int $slotId, array $room): void
    {
        if ($this->isExamOffice($actor)) {
            return;
        }
        $duty = $this->model->dutyOfStaffInSlot($slotId, $actor['id']);
        $ok = $duty !== null && ((int) ($duty['room_id'] ?? 0) === (int) $room['id'] || (in_array($duty['role'], ['chief', 'squad'], true) && (int) $duty['centre_id'] === (int) $room['centre_id']));
        if (!$ok) {
            throw new UniversityException(403, 'Only the staff on duty in this room (or the exam office) can mark its attendance.', 'FORBIDDEN');
        }
    }

    private function requireRoom(array $actor, $value): array
    {
        $room = ($id = $this->idOf($value)) === null ? null : ($this->model->rooms($actor['branch_id'], ['id' => $id])[0] ?? null);
        if ($room === null) {
            throw UniversityException::validation(['room_id' => 'Choose an exam room.']);
        }

        return $room;
    }

    private function requireSlotOf(array $session, $value): array
    {
        $slot = ($id = $this->idOf($value)) === null ? null : $this->model->findSlot((int) $session['id'], $id);
        if ($slot === null) {
            throw UniversityException::validation(['slot_id' => 'Choose a slot of this session.']);
        }

        return $slot;
    }

    private function attendanceLocked(array $seat, string $examDate): bool
    {
        return $seat['attendance_locked_at'] !== null || ($this->today)() > $examDate;
    }

    /** Filters: slot_id, room_id. */
    public function roomSheet(array $actor, int $sessionId, array $filters): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $sessionId);
        $slot = $this->requireSlotOf($session, $filters['slot_id'] ?? null);
        $room = $this->requireRoom($actor, $filters['room_id'] ?? null);
        $this->assertRoomAccess($actor, (int) $slot['id'], $room);
        $rows = [];
        foreach ($this->model->roomSheet($sessionId, (int) $slot['id'], (int) $room['id']) as $s) {
            $rows[] = ['seat_id' => (int) $s['seat_id'], 'seat' => chr(64 + (int) $s['seat_row']) . $s['seat_col'], 'seat_no' => $s['seat_no'], 'enrolment_no' => $s['enrolment_no'],
                'name' => $this->name($s), 'course_code' => $s['course_code'], 'paper_id' => (int) $s['paper_id'], 'status' => $s['status'], 'answer_book_no' => $s['answer_book_no'],
                'supplements' => $s['supplements'] === null ? null : (int) $s['supplements'], 'locked' => $this->attendanceLocked($s, $slot['exam_date']), 'coded' => $s['coded_at'] !== null];
        }

        return ['slot_id' => (int) $slot['id'], 'exam_date' => $slot['exam_date'], 'room_id' => (int) $room['id'], 'room_name' => $room['name'],
            'present' => count(array_filter($rows, static fn ($r) => $r['status'] === 'present')), 'absent' => count(array_filter($rows, static fn ($r) => $r['status'] === 'absent')),
            'unmarked' => count(array_filter($rows, static fn ($r) => $r['status'] === null)), 'rows' => $rows];
    }

    /** {slot_id, room_id, rows: [{seat_id, status: present|absent, answer_book_no?, supplements?}], reason? (exam office, after the lock)} */
    public function markAttendance(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $sessionId);
        $slot = $this->requireSlotOf($session, $input['slot_id'] ?? null);
        $room = $this->requireRoom($actor, $input['room_id'] ?? null);
        $this->assertRoomAccess($actor, (int) $slot['id'], $room);
        if (($this->today)() < $slot['exam_date']) {
            throw UniversityException::conflict('Attendance can be marked from the exam date (' . $slot['exam_date'] . ').', 'NOT_YET');
        }
        $rows = $input['rows'] ?? null;
        if (!is_array($rows) || !array_is_list($rows) || $rows === [] || count($rows) > 500) {
            throw UniversityException::validation(['rows' => 'Send the seats to mark (up to 500).']);
        }
        $office = $this->isExamOffice($actor);
        $seats = [];
        foreach ($this->model->roomSheet($sessionId, (int) $slot['id'], (int) $room['id']) as $s) {
            $seats[(int) $s['seat_id']] = $s;
        }
        $errors = [];
        $clean = [];
        $books = [];
        $needsReason = false;
        foreach ($rows as $i => $row) {
            $seat = is_array($row) ? ($seats[$this->idOf($row['seat_id'] ?? null) ?? 0] ?? null) : null;
            if ($seat === null) {
                $errors["rows.$i.seat_id"] = 'Choose a seat of this room and slot.';
                continue;
            }
            if ($seat['coded_at'] !== null) {
                throw UniversityException::conflict('The answer books of ' . $seat['course_code'] . ' are already coded; its attendance can no longer change.', 'BOOKS_CODED');
            }
            if ($this->attendanceLocked($seat, $slot['exam_date'])) {
                if (!$office) {
                    throw UniversityException::conflict('Attendance for this slot is locked. Ask the exam office to change it.', 'ATTENDANCE_LOCKED');
                }
                $needsReason = $needsReason || $seat['status'] !== null;
            }
            $status = $this->choice($row['status'] ?? null, ['present', 'absent'], "rows.$i.status", $errors);
            $book = null;
            $supplements = 0;
            if ($status === 'present') {
                $book = is_scalar($row['answer_book_no'] ?? null) ? strtoupper(trim((string) $row['answer_book_no'])) : '';
                if (!preg_match('/^[A-Z0-9\/-]{1,30}$/', $book)) {
                    $errors["rows.$i.answer_book_no"] = 'Answer-book number is required for a present student (letters, digits, / -).';
                } elseif (isset($books[$book]) || $this->model->bookNumberTaken($sessionId, $book, $seat['attendance_id'] === null ? null : (int) $seat['attendance_id'])) {
                    $errors["rows.$i.answer_book_no"] = 'Answer book ' . $book . ' is already used in this session.';
                }
                $books[$book] = true;
                $supplements = $this->intIn($row['supplements'] ?? 0, 0, 50, "rows.$i.supplements", $errors, false, 'Supplementary sheets') ?? 0;
            } elseif ($status === 'absent' && $this->model->openCase((int) $seat['form_course_id'], (int) $seat['paper_id']) !== null) {
                $errors["rows.$i.status"] = 'This student has an unfair-means case for the paper and cannot be marked absent.';
            }
            $clean[] = [$seat, $status, $book, $supplements];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $reason = $needsReason ? $this->reason($input) : null;
        $now = ($this->now)();
        $this->model->transaction(function () use ($clean, $sessionId, $actor, $now, $reason) {
            foreach ($clean as [$seat, $status, $book, $supplements]) {
                $data = ['status' => $status, 'answer_book_no' => $book, 'supplements' => $supplements, 'marked_by' => $actor['id'], 'marked_at' => $now];
                if ($seat['attendance_id'] === null) {
                    $this->model->insert('univexam_attendance', $data + ['session_id' => $sessionId, 'paper_id' => (int) $seat['paper_id'], 'form_course_id' => (int) $seat['form_course_id'], 'seating_id' => (int) $seat['seat_id']]);
                    continue;
                }
                $this->model->update('univexam_attendance', (int) $seat['attendance_id'], $data);
                if ($reason !== null) {
                    $this->logChange($actor, $sessionId, 'attendance', (int) $seat['attendance_id'], (int) $seat['form_course_id'], 'status', $seat['status'], $status, $reason);
                    $this->logChange($actor, $sessionId, 'attendance', (int) $seat['attendance_id'], (int) $seat['form_course_id'], 'answer_book_no', $seat['answer_book_no'], $book, $reason);
                }
            }

            return true;
        });
        $this->log($actor, 'UPDATE', (int) $slot['id'], [], ['room_id' => (int) $room['id'], 'marked' => count($clean), 'reason' => $reason], 'Exam attendance marked');

        return $this->roomSheet($actor, $sessionId, ['slot_id' => (string) $slot['id'], 'room_id' => (string) $room['id']]);
    }

    /** {slot_id} — exam office; every seat of the slot must be marked. */
    public function lockAttendance(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $slot = $this->requireSlotOf($session, $input['slot_id'] ?? null);
        $unmarked = $this->model->unmarkedSeats((int) $slot['id']);
        if ($unmarked > 0) {
            throw UniversityException::conflict($unmarked . ' seated student(s) in this slot have no attendance yet.', 'ATTENDANCE_INCOMPLETE');
        }
        $this->model->lockSlotAttendance($sessionId, (int) $slot['id'], ($this->now)());
        $this->log($actor, 'UPDATE', (int) $slot['id'], [], ['attendance_locked' => true], 'Exam attendance locked');

        return $this->attendanceSummary($actor, $sessionId, ['slot_id' => (string) $slot['id']]);
    }

    /** Present / absent / seated per theory paper. Filters: slot_id. Exam office. */
    public function attendanceSummary(array $actor, int $sessionId, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);

        return array_map(static fn ($r) => ['paper_id' => (int) $r['paper_id'], 'slot_id' => (int) $r['slot_id'], 'course_code' => $r['course_code'], 'seated' => (int) $r['seated'],
            'present' => (int) $r['present'], 'absent' => (int) $r['absent'], 'unmarked' => max(0, (int) $r['seated'] - (int) $r['present'] - (int) $r['absent']), 'locked' => $r['attendance_locked_at'] !== null],
            $this->model->slotAttendanceCounts($sessionId, $this->idOf($filters['slot_id'] ?? null)));
    }

    // ------------------------------------------------------------------ UFM

    private function presentCase(array $c, bool $full): array
    {
        $out = ['id' => (int) $c['id'], 'session_id' => (int) $c['session_id'], 'paper_id' => (int) $c['paper_id'], 'form_course_id' => (int) $c['form_course_id'],
            'seat_no' => $c['seat_no'], 'enrolment_no' => $c['enrolment_no'], 'name' => $this->name($c), 'course_code' => $c['course_code'], 'exam_date' => $c['exam_date'],
            'status' => $c['status'], 'description' => $c['description'], 'material_seized' => $c['material_seized'], 'reported_by' => trim((string) $c['reported_by_name']) ?: null,
            'reported_at' => $c['created_at'], 'evidence_count' => (int) $c['evidence_count']];
        if ($full) {
            $out += ['hearing_date' => $c['hearing_date'], 'penalty' => $c['penalty'], 'debar_sessions' => $c['debar_sessions'] === null ? null : (int) $c['debar_sessions'],
                'decision_notes' => $c['decision_notes'], 'workflow_instance_id' => $c['workflow_instance_id'] === null ? null : (int) $c['workflow_instance_id'], 'decided_at' => $c['decided_at'],
                'evidence' => array_map(static fn ($e) => ['id' => (int) $e['id'], 'file_name' => $e['file_name'], 'mime_type' => $e['mime_type'], 'size_bytes' => (int) $e['size_bytes'], 'uploaded_at' => $e['created_at']],
                    $this->model->evidence((int) $c['id']))];
        }

        return $out;
    }

    /** {seat_id} (theory) or {paper_id, form_course_id} (practical), description, material_seized? */
    public function reportCase(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $sessionId);
        if (($seatId = $this->idOf($input['seat_id'] ?? null)) !== null) {
            $seat = $this->model->findSeat($sessionId, $seatId);
            if ($seat === null) {
                throw UniversityException::validation(['seat_id' => 'Choose a seat of this session.']);
            }
            $paperId = (int) $seat['paper_id'];
            $formCourseId = (int) $seat['form_course_id'];
        } else {
            $paperId = (int) ($this->idOf($input['paper_id'] ?? null) ?? 0);
            $formCourseId = (int) ($this->idOf($input['form_course_id'] ?? null) ?? 0);
        }
        $paper = $this->requirePaper($session, $paperId);
        $fc = $this->model->formCourse($sessionId, $formCourseId);
        if ($fc === null || (int) $fc['course_id'] !== (int) $paper['course_id'] || $fc['form_status'] !== 'approved' || (int) $fc['eligible'] !== 1) {
            throw UniversityException::validation(['form_course_id' => 'Choose a student writing this paper.']);
        }
        if (!$this->isExamOffice($actor)) {
            $onDuty = $paper['slot_id'] !== null ? $this->model->dutyOfStaffInSlot((int) $paper['slot_id'], $actor['id']) !== null
                : $this->model->staffAppointments($actor['branch_id'], $actor['id'], $paperId, 'practical_internal') !== [] || $this->model->staffAppointments($actor['branch_id'], $actor['id'], $paperId, 'practical_external') !== [];
            if (!$onDuty) {
                throw new UniversityException(403, 'Only staff on duty for this paper (or the exam office) can report an unfair-means case.', 'FORBIDDEN');
            }
        }
        $errors = [];
        $description = $this->text($input['description'] ?? null, 5000, 'description', $errors, true, 'Description');
        $material = $this->text($input['material_seized'] ?? null, 500, 'material_seized', $errors, false, 'Material seized');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($this->model->openCase($formCourseId, $paperId) !== null) {
            throw UniversityException::conflict('This student already has an open unfair-means case for the paper.', 'DUPLICATE');
        }
        $id = (int) $this->model->transaction(function () use ($actor, $sessionId, $paperId, $formCourseId, $description, $material) {
            $id = $this->model->insert('univexam_ufm_cases', [
                'fk_branchID' => $actor['branch_id'], 'session_id' => $sessionId, 'paper_id' => $paperId, 'form_course_id' => $formCourseId,
                'reported_by_staff_id' => !empty($actor['is_admin']) ? null : $actor['id'], 'reported_by' => $actor['id'], 'description' => $description, 'material_seized' => $material,
            ]);
            UniversityExamMarksBuilder::rebuild($this->model, $this->model->marksRows([$formCourseId]) === [] ? [] : [$formCourseId]);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['paper_id' => $paperId, 'form_course_id' => $formCourseId], 'Unfair-means case reported');

        return $this->presentCase($this->model->findCase($actor['branch_id'], $id), $this->isExamOffice($actor));
    }

    /** Exam office: every case (filters: status, paper_id). Staff: the cases they reported. */
    public function cases(array $actor, int $sessionId, array $filters): array
    {
        $this->assertReady($actor);
        $this->requireSession($actor, $sessionId);
        $clean = [];
        if (in_array($filters['status'] ?? null, ['reported', 'hearing', 'in_approval', 'decided', 'dropped'], true)) {
            $clean['status'] = $filters['status'];
        }
        if (($paperId = $this->idOf($filters['paper_id'] ?? null)) !== null) {
            $clean['paper_id'] = $paperId;
        }
        $office = $this->isExamOffice($actor);
        if (!$office) {
            $clean['reported_by'] = $actor['id'];
        }

        return array_map(fn ($c) => $this->presentCase($c, $office), $this->model->cases($actor['branch_id'], $sessionId, $clean));
    }

    private function requireCase(array $actor, int $id, bool $reporterAllowed): array
    {
        $case = $id > 0 ? $this->model->findCase($actor['branch_id'], $id) : null;
        if ($case === null) {
            throw UniversityException::notFound('Unfair-means case not found.');
        }
        if (!$this->isExamOffice($actor) && !($reporterAllowed && empty($actor['is_admin']) && (int) $case['reported_by'] === $actor['id'])) {
            throw new UniversityException(403, 'Only the exam office can see this case.', 'FORBIDDEN');
        }

        return $case;
    }

    public function caseDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);

        return $this->presentCase($this->requireCase($actor, $id, true), $this->isExamOffice($actor));
    }

    /** file: PDF, JPEG or PNG up to 10 MB — the reporter (while reported) or the exam office. */
    public function uploadEvidence(array $actor, int $id, ?array $file): array
    {
        $this->assertReady($actor);
        $case = $this->requireCase($actor, $id, true);
        if (!$this->isExamOffice($actor) && $case['status'] !== 'reported') {
            throw UniversityException::conflict('Evidence can be added by the reporter only before the hearing.', 'INVALID_STATUS');
        }
        if (in_array($case['status'], ['decided', 'dropped'], true)) {
            throw UniversityException::conflict('This case is ' . $case['status'] . '.', 'INVALID_STATUS');
        }
        $upload = $this->uploadedFile($file, ['pdf', 'jpeg', 'png'], self::MAX_EVIDENCE_BYTES);
        $path = $this->vault()->put('ufm/' . $id, $upload['content']);
        $evidenceId = $this->model->insert('univexam_ufm_evidence', ['case_id' => $id, 'file_path' => $path, 'file_name' => $upload['name'], 'mime_type' => $upload['mime'],
            'sha256' => hash('sha256', $upload['content']), 'size_bytes' => strlen($upload['content']), 'uploaded_by' => $actor['id'], 'created_at' => ($this->now)()]);
        $this->log($actor, 'CREATE', $id, [], ['evidence_id' => $evidenceId, 'file_name' => $upload['name']], 'Unfair-means evidence added');

        return ['id' => $evidenceId, 'case_id' => $id, 'file_name' => $upload['name'], 'mime_type' => $upload['mime']];
    }

    /** @return array{content:string, filename:string, mime:string} — exam office. */
    public function downloadEvidence(array $actor, int $id, int $evidenceId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireCase($actor, $id, false);
        $row = $this->model->evidence($id, $evidenceId)[0] ?? null;
        if ($row === null) {
            throw UniversityException::notFound('Evidence not found.');
        }
        $content = $this->vault()->get($row['file_path'], $row['sha256']);
        $this->log($actor, 'UPDATE', $id, [], ['evidence_opened' => $evidenceId], 'Unfair-means evidence opened');

        return ['content' => $content, 'filename' => $row['file_name'], 'mime' => $row['mime_type']];
    }

    /** {hearing_date?, penalty?, debar_sessions?, decision_notes?} — exam office, before approval. */
    public function updateCase(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $case = $this->requireCase($actor, $id, false);
        if (!in_array($case['status'], ['reported', 'hearing'], true)) {
            throw UniversityException::conflict('This case is ' . $case['status'] . '.', 'INVALID_STATUS');
        }
        $errors = [];
        $pick = fn (string $field) => array_key_exists($field, $input) ? $input[$field] : $case[$field];
        $penalty = $pick('penalty') === null || $pick('penalty') === '' ? null : $this->choice($pick('penalty'), self::PENALTIES, 'penalty', $errors);
        $data = [
            'hearing_date' => $this->date($pick('hearing_date'), 'hearing_date', $errors, false, 'Hearing date'),
            'penalty' => $penalty,
            'debar_sessions' => $penalty === 'debar' ? $this->intIn($pick('debar_sessions'), 1, 20, 'debar_sessions', $errors, false, 'Sessions debarred') : null,
            'decision_notes' => $this->text($pick('decision_notes'), 1000, 'decision_notes', $errors, false, 'Decision notes'),
        ];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $data['status'] = $data['hearing_date'] !== null ? 'hearing' : $case['status'];
        $this->model->update('univexam_ufm_cases', $id, $data);
        $this->log($actor, 'UPDATE', $id, array_intersect_key($case, $data), $data, 'Unfair-means case updated');

        return $this->caseDetail($actor, $id);
    }

    /** Sends the proposed penalty to the approval chain uni_ufm_case — exam office. */
    public function submitCase(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $case = $this->requireCase($actor, $id, false);
        if (!in_array($case['status'], ['reported', 'hearing'], true)) {
            throw UniversityException::conflict('This case is ' . $case['status'] . '.', 'INVALID_STATUS');
        }
        if ($case['penalty'] === null) {
            throw UniversityException::validation(['penalty' => 'Propose the penalty (or none) before sending the case for decision.']);
        }
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $this->workflow->submit($actor, ['document_type' => 'uni_ufm_case', 'document_id' => $id, 'org_unit_id' => (int) $case['org_unit_id'],
            'document_ref' => $case['enrolment_no'] . ' ' . $case['course_code'] . ' ' . $case['penalty']], true);
        $this->log($actor, 'UPDATE', $id, ['status' => $case['status']], ['status' => 'in_approval', 'penalty' => $case['penalty']], 'Unfair-means case sent for decision');

        return $this->caseDetail($actor, $id);
    }
}
