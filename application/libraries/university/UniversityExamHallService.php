<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExamSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';

/**
 * Seating plan, invigilation and hall tickets (module U5a, E5-Q7..Q9).
 *
 * - Seating is made per slot for the eligible courses of approved forms, in
 *   seat-number order, filling the chosen rooms row by row up to their
 *   capacity (hard limit). With "mix", papers take turns so neighbours sit
 *   different papers. Seats can be moved or swapped by hand.
 * - Invigilation duties: one per staff member per slot, with a role and the
 *   session's rate for it; rooms with fewer invigilators than the session
 *   norm are flagged. The remuneration statement covers duties marked done.
 * - Hall tickets: for approved forms with the fee paid or waived, once the
 *   timetable is published. The QR token is "<branch>-<43 chars>"; the
 *   random part is an HMAC of the ticket (so it can be printed again) and
 *   only its SHA-256 is stored. A reissue cancels the old token.
 */
class UniversityExamHallService
{
    use UniversityExamSupport;

    public const ROLES = ['chief', 'invigilator', 'reliever', 'squad'];
    public const DUTY_STATUSES = ['assigned', 'done', 'absent'];

    private $model;
    private UniversityScopeService $scopes;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;
    /** @var object|null with render(string $html): string and qrDataUri(string $text): string */
    private $pdf;
    /** @var callable|null fn(string $photoFile): ?string data URI */
    private $photo;
    private string $secret;
    private string $verifyBase;

    public function __construct($model, UniversityScopeService $scopes, string $secret, string $verifyBase, $pdf = null, ?callable $photo = null, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->secret = $secret;
        $this->verifyBase = rtrim($verifyBase, '/') . '/';
        $this->pdf = $pdf;
        $this->photo = $photo;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    private function requireSlot(array $session, $value, string $field = 'slot_id'): array
    {
        $slot = ($id = $this->positiveInt(is_int($value) ? $value : (string) ($value ?? ''))) === null ? null : $this->model->findSlot((int) $session['id'], $id);
        if ($slot === null) {
            throw UniversityException::validation([$field => 'Choose a slot of this session.']);
        }

        return $slot;
    }

    // --------------------------------------------------------------- seating

    /** {slot_id, room_ids: [...] in filling order, mix?: bool} — exam office. Replaces the slot's seating. */
    public function generateSeating(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $slot = $this->requireSlot($session, $input['slot_id'] ?? null);
        if ($this->model->slotHasAttendance((int) $slot['id'])) {
            throw UniversityException::conflict('Exam-day attendance is already marked for this slot; its seating can no longer change.', 'ATTENDANCE_MARKED');
        }
        $roomIds = is_array($input['room_ids'] ?? null) && array_is_list($input['room_ids']) ? array_values(array_unique(array_filter(array_map(fn ($v) => $this->positiveInt(is_int($v) ? $v : (string) $v), $input['room_ids'])))) : [];
        if ($roomIds === [] || count($roomIds) > 300) {
            throw UniversityException::validation(['room_ids' => 'Send the rooms to fill, in order (up to 300).']);
        }
        $byId = [];
        foreach ($this->model->rooms($actor['branch_id'], ['ids' => $roomIds, 'status' => 'active']) as $r) {
            $byId[(int) $r['id']] = $r;
        }
        $rooms = [];
        foreach ($roomIds as $i => $id) {
            if (!isset($byId[$id])) {
                throw UniversityException::validation(['room_ids.' . $i => 'Room id ' . $id . ' is not an active exam room.']);
            }
            $rooms[] = $byId[$id];
        }
        $students = $this->model->slotCandidates($sessionId, (int) $slot['id']);
        if ($students === []) {
            throw UniversityException::conflict('Nobody writes a paper in this slot (approved forms only).', 'NO_CANDIDATES');
        }
        $capacity = array_sum(array_map(static fn ($r) => (int) $r['capacity'], $rooms));
        if ($capacity < count($students)) {
            throw UniversityException::conflict(count($students) . ' students write in this slot but the chosen rooms seat ' . $capacity . '. Add rooms.', 'NOT_ENOUGH_SEATS');
        }
        if (!empty($input['mix'])) {
            $queues = [];
            foreach ($students as $s) {
                $queues[(int) $s['paper_id']][] = $s;
            }
            $students = [];
            while ($queues !== []) {
                foreach (array_keys($queues) as $paperId) {
                    $students[] = array_shift($queues[$paperId]);
                    if ($queues[$paperId] === []) {
                        unset($queues[$paperId]);
                    }
                }
            }
        }
        $rows = [];
        $perRoom = [];
        $next = 0;
        foreach ($rooms as $room) {
            $placed = 0;
            for ($r = 1; $r <= (int) $room['seat_rows'] && $next < count($students); $r++) {
                for ($c = 1; $c <= (int) $room['seat_cols'] && $next < count($students) && $placed < (int) $room['capacity']; $c++) {
                    $s = $students[$next++];
                    $rows[] = ['session_id' => $sessionId, 'slot_id' => (int) $slot['id'], 'room_id' => (int) $room['id'], 'seat_row' => $r, 'seat_col' => $c, 'form_course_id' => (int) $s['form_course_id'], 'paper_id' => (int) $s['paper_id']];
                    $placed++;
                }
            }
            if ($placed > 0) {
                $perRoom[] = ['room_id' => (int) $room['id'], 'room_name' => $room['name'], 'centre_code' => $room['centre_code'], 'students' => $placed, 'capacity' => (int) $room['capacity']];
            }
        }
        $this->model->transaction(function () use ($slot, $rows) {
            $this->model->clearSeating((int) $slot['id']);
            $this->model->insertSeats($rows);

            return true;
        });
        $reissue = count($this->model->activeTickets(array_values(array_unique(array_map(static fn ($s) => (int) $s['form_id'], $students)))));
        $this->log($actor, 'CREATE', (int) $slot['id'], [], ['students' => count($rows), 'rooms' => count($perRoom), 'mix' => !empty($input['mix'])], 'Exam seating generated');

        return ['slot_id' => (int) $slot['id'], 'students' => count($rows), 'rooms' => $perRoom, 'hall_tickets_to_reissue' => $reissue];
    }

    /** {slot_id} — exam office. */
    public function clearSeating(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $slot = $this->requireSlot($session, $input['slot_id'] ?? null);
        if ($this->model->slotHasAttendance((int) $slot['id'])) {
            throw UniversityException::conflict('Exam-day attendance is already marked for this slot; its seating can no longer change.', 'ATTENDANCE_MARKED');
        }
        $this->model->clearSeating((int) $slot['id']);
        $this->log($actor, 'DELETE', (int) $slot['id'], [], [], 'Exam seating cleared');

        return ['slot_id' => (int) $slot['id'], 'cleared' => true];
    }

    /** Filters: slot_id, room_id. Everyone with exam access can read the seating. */
    public function seating(array $actor, int $sessionId, array $filters): array
    {
        $this->assertReady($actor);
        $this->requireSession($actor, $sessionId);
        $clean = [];
        foreach (['slot_id', 'room_id'] as $key) {
            if (($id = $this->positiveInt($filters[$key] ?? null)) !== null) {
                $clean[$key] = $id;
            }
        }

        return array_map(fn ($s) => $this->presentSeat($s), $this->model->seating($sessionId, $clean));
    }

    private function presentSeat(array $s): array
    {
        return [
            'id' => (int) $s['id'], 'slot_id' => (int) $s['slot_id'], 'exam_date' => $s['exam_date'], 'start_time' => substr((string) $s['start_time'], 0, 5),
            'centre_code' => $s['centre_code'], 'room_id' => (int) $s['room_id'], 'room_name' => $s['room_name'], 'seat_row' => (int) $s['seat_row'], 'seat_col' => (int) $s['seat_col'],
            'seat_label' => self::seatLabel((int) $s['seat_row'], (int) $s['seat_col']), 'form_id' => (int) $s['form_id'], 'seat_no' => $s['seat_no'],
            'enrolment_no' => $s['enrolment_no'], 'name' => $this->name($s), 'course_code' => $s['course_code'],
        ];
    }

    /** Row letter + column number: A1, A2 ... (AA after Z). */
    private static function seatLabel(int $row, int $col): string
    {
        $letters = '';
        for ($n = $row; $n > 0; $n = intdiv($n - 1, 26)) {
            $letters = chr(65 + ($n - 1) % 26) . $letters;
        }

        return $letters . $col;
    }

    /** Grid of one room in one slot. {slot_id, room_id} */
    public function roomChart(array $actor, int $sessionId, array $filters): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $sessionId);
        $slot = $this->requireSlot($session, $filters['slot_id'] ?? null);
        $roomId = $this->positiveInt($filters['room_id'] ?? null);
        $room = $roomId === null ? null : ($this->model->rooms($actor['branch_id'], ['id' => $roomId])[0] ?? null);
        if ($room === null) {
            throw UniversityException::validation(['room_id' => 'Choose an exam room.']);
        }
        $grid = [];
        for ($r = 1; $r <= (int) $room['seat_rows']; $r++) {
            $grid[$r - 1] = array_fill(0, (int) $room['seat_cols'], null);
        }
        $seats = $this->model->seating($sessionId, ['slot_id' => (int) $slot['id'], 'room_id' => $roomId]);
        foreach ($seats as $s) {
            $grid[(int) $s['seat_row'] - 1][(int) $s['seat_col'] - 1] = ['label' => self::seatLabel((int) $s['seat_row'], (int) $s['seat_col']), 'seat_no' => $s['seat_no'], 'course_code' => $s['course_code']];
        }

        return ['slot_id' => (int) $slot['id'], 'exam_date' => $slot['exam_date'], 'shift' => $slot['shift'], 'room' => ['id' => $roomId, 'name' => $room['name'], 'centre_code' => $room['centre_code'], 'capacity' => (int) $room['capacity']], 'students' => count($seats), 'grid' => $grid];
    }

    /** Seat-number order list for the door of each centre. {slot_id} */
    public function doorList(array $actor, int $sessionId, array $filters): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $sessionId);
        $slot = $this->requireSlot($session, $filters['slot_id'] ?? null);
        $rows = array_map(fn ($s) => $this->presentSeat($s), $this->model->seating($sessionId, ['slot_id' => (int) $slot['id']]));
        usort($rows, static fn ($a, $b) => [$a['centre_code'], (string) $a['seat_no']] <=> [$b['centre_code'], (string) $b['seat_no']]);

        return ['slot_id' => (int) $slot['id'], 'exam_date' => $slot['exam_date'], 'shift' => $slot['shift'], 'rows' => array_map(static fn ($r) => [
            'seat_no' => $r['seat_no'], 'enrolment_no' => $r['enrolment_no'], 'name' => $r['name'], 'course_code' => $r['course_code'], 'centre_code' => $r['centre_code'], 'room_name' => $r['room_name'], 'seat_label' => $r['seat_label'],
        ], $rows)];
    }

    /** {room_id, seat_row, seat_col} — exam office. An occupied target seat is swapped. */
    public function moveSeat(array $actor, int $sessionId, int $seatId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);
        $seat = $this->model->findSeat($sessionId, $seatId);
        if ($seat === null) {
            throw UniversityException::notFound('Seat not found.');
        }
        if ($this->model->slotHasAttendance((int) $seat['slot_id'])) {
            throw UniversityException::conflict('Exam-day attendance is already marked for this slot; seats can no longer be moved.', 'ATTENDANCE_MARKED');
        }
        $errors = [];
        $roomId = $this->positiveInt(is_int($input['room_id'] ?? null) ? $input['room_id'] : (string) ($input['room_id'] ?? $seat['room_id']));
        $room = $roomId === null ? null : ($this->model->rooms($actor['branch_id'], ['id' => $roomId, 'status' => 'active'])[0] ?? null);
        if ($room === null) {
            throw UniversityException::validation(['room_id' => 'Choose an active exam room.']);
        }
        $row = $this->intIn($input['seat_row'] ?? null, 1, (int) $room['seat_rows'], 'seat_row', $errors, false, 'Row');
        $col = $this->intIn($input['seat_col'] ?? null, 1, (int) $room['seat_cols'], 'seat_col', $errors, false, 'Column');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $target = $this->model->seatAt((int) $seat['slot_id'], $roomId, $row, $col);
        if ($target !== null && (int) $target['id'] === $seatId) {
            return $this->presentSeat($this->model->seating($sessionId, ['id' => $seatId])[0]);
        }
        if ($target === null && $roomId !== (int) $seat['room_id'] && $this->model->roomSeatCount((int) $seat['slot_id'], $roomId) >= (int) $room['capacity']) {
            throw UniversityException::conflict('Room ' . $room['name'] . ' is full (' . $room['capacity'] . ').', 'ROOM_FULL');
        }
        $this->model->transaction(function () use ($seat, $target, $roomId, $row, $col) {
            if ($target === null) {
                $this->model->updateSeat((int) $seat['id'], ['room_id' => $roomId, 'seat_row' => $row, 'seat_col' => $col]);

                return true;
            }
            // Swap keeping both ids: park the target on a position no layout uses (row 255) first.
            $this->model->updateSeat((int) $target['id'], ['seat_row' => 255, 'seat_col' => 255]);
            $this->model->updateSeat((int) $seat['id'], ['room_id' => $roomId, 'seat_row' => $row, 'seat_col' => $col]);
            $this->model->updateSeat((int) $target['id'], ['room_id' => (int) $seat['room_id'], 'seat_row' => (int) $seat['seat_row'], 'seat_col' => (int) $seat['seat_col']]);

            return true;
        });
        $this->log($actor, 'UPDATE', $seatId, ['room_id' => (int) $seat['room_id'], 'row' => (int) $seat['seat_row'], 'col' => (int) $seat['seat_col']], ['room_id' => $roomId, 'row' => $row, 'col' => $col, 'swapped' => $target !== null], 'Exam seat moved');
        $moved = $this->model->seating($sessionId, ['slot_id' => (int) $seat['slot_id'], 'room_id' => $roomId]);
        foreach ($moved as $s) {
            if ((int) $s['seat_row'] === $row && (int) $s['seat_col'] === $col) {
                return $this->presentSeat($s);
            }
        }

        return ['moved' => true];
    }

    // ----------------------------------------------------------- invigilation

    /** Filters: slot_id, staff_id. With warnings for rooms below the invigilator norm. */
    public function duties(array $actor, int $sessionId, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $clean = [];
        foreach (['slot_id', 'staff_id'] as $key) {
            if (($id = $this->positiveInt($filters[$key] ?? null)) !== null) {
                $clean[$key] = $id;
            }
        }
        $duties = $this->model->duties($sessionId, $clean);
        $staffed = [];
        foreach ($duties as $d) {
            if ($d['room_id'] !== null && in_array($d['role'], ['invigilator', 'reliever'], true)) {
                $staffed[$d['slot_id'] . ':' . $d['room_id']] = ($staffed[$d['slot_id'] . ':' . $d['room_id']] ?? 0) + 1;
            }
        }
        $warnings = [];
        $per = max(1, (int) $session['students_per_invigilator']);
        foreach ($this->model->slotRoomCounts($sessionId, $clean['slot_id'] ?? null) as $c) {
            $need = (int) ceil((int) $c['n'] / $per);
            $have = $staffed[$c['slot_id'] . ':' . $c['room_id']] ?? 0;
            if ($have < $need) {
                $warnings[] = ['code' => 'UNDERSTAFFED', 'slot_id' => (int) $c['slot_id'], 'room_id' => (int) $c['room_id'], 'students' => (int) $c['n'], 'invigilators' => $have, 'needed' => $need,
                    'message' => 'Room id ' . $c['room_id'] . ' has ' . $c['n'] . ' students and ' . $have . ' invigilator(s); the norm needs ' . $need . '.'];
            }
        }

        return ['session_id' => $sessionId, 'duties' => array_map(fn ($d) => $this->presentDuty($d), $duties), 'warnings' => $warnings];
    }

    private function presentDuty(array $d): array
    {
        return [
            'id' => (int) $d['id'], 'slot_id' => (int) $d['slot_id'], 'exam_date' => $d['exam_date'], 'shift' => $d['shift'], 'start_time' => substr((string) $d['start_time'], 0, 5),
            'centre_id' => (int) $d['centre_id'], 'centre_code' => $d['centre_code'], 'room_id' => $d['room_id'] === null ? null : (int) $d['room_id'], 'room_name' => $d['room_name'],
            'staff_id' => (int) $d['staff_id'], 'staff_name' => trim((string) $d['staff_name']), 'employee_id' => $d['employee_id'], 'role' => $d['role'], 'rate' => $d['rate'],
            'status' => $d['status'], 'remarks' => $d['remarks'],
        ];
    }

    /** {slot_id, centre_id, room_id?, staff_id, role, rate?} — exam office. */
    public function assignDuty(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $slot = $this->requireSlot($session, $input['slot_id'] ?? null);
        $errors = [];
        $role = $this->choice($input['role'] ?? null, self::ROLES, 'role', $errors, 'invigilator');
        $centreId = $this->positiveInt(is_int($input['centre_id'] ?? null) ? $input['centre_id'] : (string) ($input['centre_id'] ?? ''));
        if ($centreId === null || $this->model->centres($actor['branch_id'], $centreId) === []) {
            $errors['centre_id'] = 'Choose an exam centre.';
        }
        $roomId = null;
        if (($input['room_id'] ?? null) !== null && ($input['room_id'] ?? null) !== '') {
            $roomId = $this->positiveInt(is_int($input['room_id']) ? $input['room_id'] : (string) $input['room_id']);
            $room = $roomId === null ? null : ($this->model->rooms($actor['branch_id'], ['id' => $roomId])[0] ?? null);
            if ($room === null || (int) $room['centre_id'] !== $centreId) {
                $errors['room_id'] = 'Choose a room of that centre, or leave it empty for the whole centre.';
            }
        } elseif (in_array($role, ['invigilator', 'reliever'], true)) {
            $errors['room_id'] = 'An invigilator or reliever needs a room.';
        }
        $staffId = $this->positiveInt(is_int($input['staff_id'] ?? null) ? $input['staff_id'] : (string) ($input['staff_id'] ?? ''));
        if ($staffId === null || $this->model->staffMember($actor['branch_id'], $staffId) === null) {
            $errors['staff_id'] = 'Choose a staff member.';
        }
        $rate = $this->money($input['rate'] ?? null, 'rate', $errors, true, 'Rate') ?? ($role === null ? '0.00' : (string) $session['rate_' . $role]);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $clash = $this->model->dutyOfStaffInSlot((int) $slot['id'], $staffId);
        if ($clash !== null) {
            throw UniversityException::conflict('This staff member already has a duty in this slot.', 'DUTY_CLASH');
        }
        $data = ['session_id' => $sessionId, 'slot_id' => (int) $slot['id'], 'centre_id' => $centreId, 'room_id' => $roomId, 'staff_id' => $staffId, 'role' => $role, 'rate' => $rate, 'status' => 'assigned', 'created_by' => $actor['id']];
        $id = $this->model->insertDuty($data);
        $this->log($actor, 'CREATE', $id, [], $data, 'Invigilation duty assigned');

        return $this->presentDuty($this->model->duties($sessionId, ['id' => $id])[0]);
    }

    /** {status?, remarks?, rate?} — exam office (marks done / absent). */
    public function updateDuty(array $actor, int $sessionId, int $dutyId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);
        $current = $this->model->duties($sessionId, ['id' => $dutyId])[0] ?? null;
        if ($current === null) {
            throw UniversityException::notFound('Invigilation duty not found.');
        }
        $errors = [];
        $data = [
            'status' => $this->choice($input['status'] ?? $current['status'], self::DUTY_STATUSES, 'status', $errors),
            'remarks' => $this->text(array_key_exists('remarks', $input) ? $input['remarks'] : $current['remarks'], 255, 'remarks', $errors, false, 'Remarks'),
            'rate' => $this->money($input['rate'] ?? $current['rate'], 'rate', $errors, false, 'Rate'),
        ];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->updateDuty($dutyId, $data);
        $this->log($actor, 'UPDATE', $dutyId, ['status' => $current['status'], 'rate' => $current['rate']], $data, 'Invigilation duty updated');

        return $this->presentDuty($this->model->duties($sessionId, ['id' => $dutyId])[0]);
    }

    public function deleteDuty(array $actor, int $sessionId, int $dutyId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);
        $current = $this->model->duties($sessionId, ['id' => $dutyId])[0] ?? null;
        if ($current === null) {
            throw UniversityException::notFound('Invigilation duty not found.');
        }
        if ($current['status'] !== 'assigned') {
            throw UniversityException::conflict('A duty already marked ' . $current['status'] . ' cannot be removed.', 'INVALID_STATUS');
        }
        $this->model->deleteDuty($dutyId);
        $this->log($actor, 'DELETE', $dutyId, $this->presentDuty($current), [], 'Invigilation duty removed');

        return ['id' => $dutyId, 'deleted' => true];
    }

    /** The logged-in staff member's own duties (all sessions). */
    public function myDuties(array $actor): array
    {
        $this->assertReady($actor);
        if (!empty($actor['is_admin'])) {
            return [];
        }

        return array_map(static fn ($d) => [
            'id' => (int) $d['id'], 'session_id' => (int) $d['session_id'], 'session_name' => $d['session_name'], 'role' => $d['role'], 'status' => $d['status'],
            'exam_date' => $d['exam_date'], 'shift' => $d['shift'], 'start_time' => substr((string) $d['start_time'], 0, 5), 'end_time' => substr((string) $d['end_time'], 0, 5),
            'centre_code' => $d['centre_code'], 'centre_name' => $d['centre_name'], 'room_name' => $d['room_name'],
        ], $this->model->dutiesOfStaff($actor['branch_id'], $actor['id']));
    }

    /** Duties marked done, per staff member. {format?: csv} — exam office. Nothing is posted to payroll. */
    public function remuneration(array $actor, int $sessionId, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $by = [];
        foreach ($this->model->duties($sessionId, ['status' => 'done']) as $d) {
            $sid = (int) $d['staff_id'];
            $by[$sid] ??= ['staff_id' => $sid, 'staff_name' => trim((string) $d['staff_name']), 'employee_id' => $d['employee_id'], 'duties' => 0, 'paise' => 0];
            $by[$sid]['duties']++;
            $by[$sid]['paise'] += self::scaled((string) $d['rate'], 2);
        }
        $rows = array_map(static fn ($r) => ['staff_id' => $r['staff_id'], 'staff_name' => $r['staff_name'], 'employee_id' => $r['employee_id'], 'duties' => $r['duties'], 'amount' => self::unscale($r['paise'], 2)], array_values($by));
        usort($rows, static fn ($a, $b) => strcmp($a['staff_name'], $b['staff_name']));
        $total = self::unscale(array_sum(array_map(static fn ($r) => $r['paise'], $by)), 2);
        $out = ['session_id' => $sessionId, 'session_code' => $session['code'], 'total' => $total, 'rows' => $rows];
        if (($filters['format'] ?? null) === 'csv') {
            $lines = [['Staff', 'Employee id', 'Duties', 'Amount']];
            foreach ($rows as $r) {
                $lines[] = [$r['staff_name'], $r['employee_id'], $r['duties'], $r['amount']];
            }
            $out['filename'] = 'invigilation-' . $session['code'] . '.csv';
            $out['csv'] = implode("\r\n", array_map(static fn ($l) => implode(',', array_map(static fn ($c) => '"' . str_replace('"', '""', (string) $c) . '"', $l)), $lines));
            unset($out['rows']);
        }

        return $out;
    }

    // ----------------------------------------------------------- hall tickets

    private function token(int $branchId, int $formId, int $version): string
    {
        if (strlen($this->secret) < 16) {
            throw UniversityException::conflict('Hall tickets need the exam key (UNIVEXAM_SECRET_KEY) or the application encryption key to be set on the server. Please contact support.', 'NOT_CONFIGURED');
        }
        $random = substr(rtrim(strtr(base64_encode(hash_hmac('sha256', 'univexam-ticket|' . $branchId . '|' . $formId . '|' . $version, $this->secret, true)), '+/', '-_'), '='), 0, 43);

        return $branchId . '-' . $random;
    }

    private static function tokenHash(string $token): string
    {
        return hash('sha256', substr($token, (int) strpos($token, '-') + 1));
    }

    /** {form_ids?} — exam office; approved forms with the fee paid or waived and no valid ticket yet. */
    public function issueTickets(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        if ($session['timetable_published_at'] === null) {
            throw UniversityException::conflict('Publish the exam timetable first.', 'TIMETABLE_NOT_PUBLISHED');
        }
        if (!in_array($session['status'], ['forms_closed', 'tickets_issued'], true)) {
            throw UniversityException::conflict('Close the exam forms before issuing hall tickets.', 'INVALID_STATUS');
        }
        $filters = ['session_id' => $sessionId, 'status' => 'approved'];
        if (isset($input['form_ids'])) {
            $ids = is_array($input['form_ids']) && array_is_list($input['form_ids']) && count($input['form_ids']) <= 5000 ? array_values(array_filter(array_map(fn ($v) => $this->positiveInt(is_int($v) ? $v : (string) $v), $input['form_ids']))) : null;
            if ($ids === null || $ids === []) {
                throw UniversityException::validation(['form_ids' => 'Send a list of form ids.']);
            }
            $filters['ids'] = $ids;
        }
        $forms = $this->model->forms($actor['branch_id'], $filters, null, 5000, 0)['rows'];
        $active = $this->model->activeTickets(array_map(static fn ($f) => (int) $f['id'], $forms));
        $issued = 0;
        $skipped = [];
        foreach ($forms as $f) {
            if (isset($active[(int) $f['id']])) {
                continue;
            }
            if (!in_array($f['fee_status'], ['paid', 'waived'], true) || $f['seat_no'] === null) {
                $skipped[] = ['form_id' => (int) $f['id'], 'enrolment_no' => $f['enrolment_no'], 'code' => 'FEE_PENDING'];
                continue;
            }
            $this->newTicket($actor, (int) $f['id']);
            $issued++;
        }
        if ($session['status'] !== 'tickets_issued' && $issued > 0) {
            $this->model->updateSession($sessionId, ['status' => 'tickets_issued', 'updated_by' => $actor['id']]);
        }
        $this->log($actor, 'CREATE', $sessionId, [], ['issued' => $issued, 'skipped' => count($skipped)], 'Hall tickets issued');

        return ['session_id' => $sessionId, 'issued' => $issued, 'skipped' => $skipped];
    }

    private function newTicket(array $actor, int $formId): int
    {
        return (int) $this->model->transaction(function () use ($actor, $formId) {
            $this->model->lockForm($actor['branch_id'], $formId);
            $version = $this->model->lastTicketVersion($formId) + 1;

            return $this->model->insertTicket(['form_id' => $formId, 'version' => $version, 'token_hash' => self::tokenHash($this->token($actor['branch_id'], $formId, $version)), 'issued_by' => $actor['id'], 'issued_at' => ($this->now)()]);
        });
    }

    /** {reason} — exam office; cancels the valid ticket (old QR stops working) and issues the next version. */
    public function reissueTicket(array $actor, int $formId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $form = $this->requireForm($actor, $formId);
        $reason = $this->reason($input);
        $ticket = $this->model->activeTickets([$formId])[$formId] ?? null;
        if ($ticket === null || $form['status'] !== 'approved') {
            throw UniversityException::conflict('This form has no valid hall ticket to reissue.', 'NO_HALL_TICKET');
        }
        $this->model->transaction(function () use ($actor, $ticket, $reason, $formId) {
            $this->model->cancelTicket((int) $ticket['id'], ['cancelled_at' => ($this->now)(), 'cancel_reason' => $reason]);
            $this->newTicket($actor, $formId);

            return true;
        });
        $this->log($actor, 'UPDATE', $formId, ['version' => (int) $ticket['version']], ['version' => (int) $ticket['version'] + 1, 'reason' => $reason], 'Hall ticket reissued');

        return $this->ticket($actor, $formId);
    }

    /** {reason} — exam office; the student then has no valid hall ticket. */
    public function cancelTicket(array $actor, int $formId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireForm($actor, $formId);
        $reason = $this->reason($input);
        $ticket = $this->model->activeTickets([$formId])[$formId] ?? null;
        if ($ticket === null) {
            throw UniversityException::conflict('This form has no valid hall ticket.', 'NO_HALL_TICKET');
        }
        $this->model->cancelTicket((int) $ticket['id'], ['cancelled_at' => ($this->now)(), 'cancel_reason' => $reason]);
        $this->log($actor, 'UPDATE', $formId, ['version' => (int) $ticket['version']], ['cancelled' => true, 'reason' => $reason], 'Hall ticket cancelled');

        return ['form_id' => $formId, 'cancelled' => true];
    }

    private function reason(array $input): string
    {
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 255, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return (string) $reason;
    }

    /** What a hall ticket shows (JSON). Staff of the programme's department and the exam office. */
    public function ticket(array $actor, int $formId): array
    {
        $this->assertReady($actor);
        $form = $this->requireForm($actor, $formId);
        $ticket = $this->model->activeTickets([$formId])[$formId] ?? null;
        if ($ticket === null) {
            throw UniversityException::conflict('This form has no valid hall ticket.', 'NO_HALL_TICKET');
        }

        return $this->ticketData($actor, $form, $ticket);
    }

    private function ticketData(array $actor, array $form, array $ticket): array
    {
        $papers = [];
        foreach ($this->model->papers((int) $form['session_id']) as $p) {
            $papers[(int) $p['course_id']][] = $p;
        }
        $seats = [];
        foreach ($this->model->seating((int) $form['session_id'], ['form_ids' => [(int) $form['id']]]) as $s) {
            $seats[(int) $s['form_course_id'] . ':' . (int) $s['slot_id']] = $s;
        }
        $rows = [];
        foreach ($this->model->formCourses([(int) $form['id']]) as $c) {
            if ((int) $c['eligible'] !== 1) {
                $rows[] = ['course_code' => $c['course_code'], 'course_title' => $c['course_title'], 'permitted' => false, 'reasons' => $c['reasons'] === null ? [] : explode(',', $c['reasons'])];
                continue;
            }
            foreach ($papers[(int) $c['course_id']] ?? [null] as $p) {
                $seat = $p !== null && $p['slot_id'] !== null ? ($seats[(int) $c['id'] . ':' . (int) $p['slot_id']] ?? null) : null;
                $rows[] = [
                    'course_code' => $c['course_code'], 'course_title' => $c['course_title'], 'permitted' => true, 'paper_type' => $p['paper_type'] ?? null,
                    'exam_date' => $p['exam_date'] ?? null, 'start_time' => $p !== null && $p['start_time'] !== null ? substr((string) $p['start_time'], 0, 5) : null,
                    'end_time' => $p !== null && $p['end_time'] !== null ? substr((string) $p['end_time'], 0, 5) : null,
                    'practical_from' => $p['practical_from'] ?? null, 'practical_to' => $p['practical_to'] ?? null,
                    'centre' => $seat === null ? null : $seat['centre_name'], 'room' => $seat === null ? null : $seat['room_name'],
                    'seat' => $seat === null ? null : self::seatLabel((int) $seat['seat_row'], (int) $seat['seat_col']),
                ];
            }
        }
        usort($rows, static fn ($a, $b) => [!$a['permitted'], $a['exam_date'] ?? $a['practical_from'] ?? '9', $a['start_time'] ?? ''] <=> [!$b['permitted'], $b['exam_date'] ?? $b['practical_from'] ?? '9', $b['start_time'] ?? '']);

        return [
            'form_id' => (int) $form['id'], 'version' => (int) $ticket['version'], 'issued_at' => $ticket['issued_at'],
            'institution' => $this->model->branchHeader($actor['branch_id']), 'session' => ['code' => $form['session_code'], 'name' => $form['session_name']],
            'student' => ['enrolment_no' => $form['enrolment_no'], 'name' => $this->name($form), 'programme_code' => $form['programme_code'], 'programme_name' => $form['programme_name'], 'semester_no' => (int) $form['semester_no'], 'seat_no' => $form['seat_no'], 'photo' => $form['photo']],
            'courses' => $rows,
            'verification_url' => $this->verifyBase . rawurlencode($this->token($actor['branch_id'], (int) $form['id'], (int) $ticket['version'])),
        ];
    }

    /**
     * One PDF with a page per hall ticket. {form_ids: [...]} (up to 300).
     *
     * @return array{filename: string, pdf: string, count: int}
     */
    public function ticketsPdf(array $actor, array $input): array
    {
        $this->assertReady($actor);
        if ($this->pdf === null) {
            throw new RuntimeException('PDF rendering is not configured.');
        }
        $ids = is_array($input['form_ids'] ?? null) && array_is_list($input['form_ids']) && count($input['form_ids']) <= 300 ? array_values(array_unique(array_filter(array_map(fn ($v) => $this->positiveInt(is_int($v) ? $v : (string) $v), $input['form_ids'])))) : [];
        if ($ids === []) {
            throw UniversityException::validation(['form_ids' => 'Send a list of up to 300 form ids.']);
        }
        $pages = [];
        foreach ($ids as $id) {
            $pages[] = $this->ticketHtml($this->ticket($actor, $id));
        }
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>' . self::CSS . '</style></head><body>' . implode('<div class="break"></div>', $pages) . '</body></html>';

        return ['filename' => 'hall-tickets-' . ($this->today)() . '.pdf', 'pdf' => $this->pdf->render($html), 'count' => count($pages)];
    }

    private const CSS = 'body{font-family:"DejaVu Sans",sans-serif;font-size:11px;color:#111}h1{font-size:16px;margin:0}h2{font-size:13px;margin:2px 0 10px}'
        . '.head{display:table;width:100%}.head>div{display:table-cell;vertical-align:top}.photo{width:90px;height:110px;border:1px solid #999}.qr{width:90px;height:90px}'
        . 'table{border-collapse:collapse;width:100%;margin-top:10px}th,td{border:1px solid #777;padding:4px 5px;text-align:left}th{background:#eee}.no{color:#a00}.break{page-break-after:always}'
        . '.sign{margin-top:40px;display:table;width:100%}.sign>div{display:table-cell;text-align:center}';

    private function ticketHtml(array $t): string
    {
        $e = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
        $photo = $this->photo !== null && $t['student']['photo'] ? ($this->photo)((string) $t['student']['photo']) : null;
        $qr = $this->pdf->qrDataUri($t['verification_url']);
        $rows = '';
        foreach ($t['courses'] as $c) {
            if (!$c['permitted']) {
                $rows .= '<tr><td>' . $e($c['course_code']) . '</td><td>' . $e($c['course_title']) . '</td><td colspan="4" class="no">Not permitted</td></tr>';
                continue;
            }
            $when = $c['exam_date'] !== null ? $e($c['exam_date']) . ' ' . $e($c['start_time']) . '–' . $e($c['end_time']) : ($c['practical_from'] !== null ? $e($c['practical_from']) . ' to ' . $e($c['practical_to']) . ' (practical)' : 'To be announced');
            $rows .= '<tr><td>' . $e($c['course_code']) . '</td><td>' . $e($c['course_title']) . '</td><td>' . $when . '</td><td>' . $e($c['centre']) . '</td><td>' . $e($c['room']) . '</td><td>' . $e($c['seat']) . '</td></tr>';
        }

        return '<div class="head"><div><h1>' . $e($t['institution']['name']) . '</h1><div>' . $e($t['institution']['address']) . '</div><h2>Hall ticket: ' . $e($t['session']['name']) . '</h2>'
            . '<div>Name: <b>' . $e($t['student']['name']) . '</b></div><div>Enrolment no: ' . $e($t['student']['enrolment_no']) . '</div>'
            . '<div>Seat no: <b>' . $e($t['student']['seat_no']) . '</b></div><div>Programme: ' . $e($t['student']['programme_name']) . ' (' . $e($t['student']['programme_code']) . '), semester ' . $e($t['student']['semester_no']) . '</div>'
            . '<div>Version ' . $e($t['version']) . ', issued ' . $e(substr((string) $t['issued_at'], 0, 10)) . '</div></div>'
            . '<div style="width:100px">' . ($photo !== null ? '<img class="photo" src="' . $photo . '">' : '<div class="photo"></div>') . '</div>'
            . '<div style="width:100px"><img class="qr" src="' . $qr . '"></div></div>'
            . '<table><tr><th>Course</th><th>Title</th><th>Date and time</th><th>Centre</th><th>Room</th><th>Seat</th></tr>' . $rows . '</table>'
            . '<div class="sign"><div>Student\'s signature</div><div>Controller of Examinations</div></div>';
    }

    /**
     * Public check behind the QR code (no login). The caller has switched to
     * the tenant of the token's branch. Unknown or foreign tokens give the
     * same 404.
     */
    public function verify(int $branchId, string $token): array
    {
        $notFound = new UniversityException(404, 'This hall ticket could not be verified.', 'VERIFICATION_FAILED');
        if (!$this->model->isAvailable()) {
            throw $notFound;
        }
        $row = $this->model->ticketByHash(self::tokenHash($token));
        if ($row === null || (int) $row['fk_branchID'] !== $branchId || !hash_equals($this->token($branchId, (int) $row['form_id'], (int) $row['version']), $token)) {
            throw $notFound;
        }
        $valid = $row['cancelled_at'] === null && $row['form_status'] === 'approved';

        return [
            'valid' => $valid, 'status' => $valid ? 'valid' : ($row['cancelled_at'] !== null ? 'cancelled' : 'withdrawn'),
            'session' => $row['session_name'], 'seat_no' => $row['seat_no'], 'enrolment_no' => $row['enrolment_no'], 'name' => $this->name($row),
            'programme' => $row['programme_name'] . ' (' . $row['programme_code'] . ')', 'semester_no' => (int) $row['semester_no'], 'version' => (int) $row['version'],
        ];
    }
}
