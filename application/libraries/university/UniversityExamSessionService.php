<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExamSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';

/**
 * Exam sessions, exam timetable, centres and rooms (module U5a, design
 * docs/university/E5_U5a_Exam_Forms_Hall_Tickets_Design.html, E5-Q2, Q3, Q7).
 *
 * - One session per academic year + term and type; it lists the programme
 *   semesters it covers, its form window and fee rule. Status draft →
 *   forms_open → forms_closed (→ forms_open again) → tickets_issued (set
 *   when hall tickets are first issued).
 * - The timetable is slots (date + shift) and papers (one per course and
 *   paper type). Publishing it is refused while a student has two papers in
 *   one slot, an eligible course has no paper, or a slot is outside the exam
 *   window. Any later change un-publishes it.
 * - Centres and rooms (capacity and layout) are kept here until M16.
 */
class UniversityExamSessionService
{
    use UniversityExamSupport;

    public const TERMS = ['odd', 'even'];
    public const TYPES = ['regular', 'supplementary', 'backlog', 'improvement'];
    public const STATUSES = ['draft', 'forms_open', 'forms_closed', 'tickets_issued'];
    public const PAPER_TYPES = ['theory', 'practical'];
    private const TRANSITIONS = ['draft' => ['forms_open'], 'forms_open' => ['forms_closed'], 'forms_closed' => ['forms_open']];

    private $model;
    private UniversityScopeService $scopes;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;
    /** @var callable|null fn(): array{ledgers: list, payment_ledgers: list} — null when accounting is not installed */
    private $ledgerOptions;

    public function __construct($model, UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?callable $ledgerOptions = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->ledgerOptions = $ledgerOptions;
    }

    public function options(array $actor): array
    {
        $this->assertReady($actor);

        return [
            'exam_types' => self::TYPES, 'statuses' => self::STATUSES, 'paper_types' => self::PAPER_TYPES,
            'form_statuses' => ['draft', 'submitted', 'verified', 'approved', 'rejected'], 'fee_statuses' => ['pending', 'paid', 'waived'],
            'payment_modes' => ['cash', 'bank', 'online', 'dd', 'other'], 'duty_roles' => ['chief', 'invigilator', 'reliever', 'squad'],
            'is_exam_office' => $this->isExamOffice($actor),
            'accounting' => $this->ledgerOptions === null ? null : ($this->ledgerOptions)(),
        ];
    }

    // -------------------------------------------------------------- sessions

    /** Filters: academy_year_id, term, exam_type, status */
    public function sessions(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        if (($id = $this->positiveInt($filters['academy_year_id'] ?? null)) !== null) {
            $clean['academy_year_id'] = $id;
        }
        foreach (['term' => self::TERMS, 'exam_type' => self::TYPES, 'status' => self::STATUSES] as $key => $allowed) {
            if (in_array($filters[$key] ?? null, $allowed, true)) {
                $clean[$key] = $filters[$key];
            }
        }

        return array_map(fn ($r) => $this->presentSession($r), $this->model->sessions($actor['branch_id'], $clean));
    }

    public function sessionDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $row = $this->requireSession($actor, $id);

        return $this->presentSession($row) + [
            'programmes' => array_map(static fn ($p) => [
                'programme_id' => (int) $p['programme_id'], 'programme_code' => $p['programme_code'], 'programme_name' => $p['programme_name'], 'semester_no' => (int) $p['semester_no'],
                'form_fee' => $p['form_fee'], 'course_fee' => $p['course_fee'],
            ], $this->model->sessionProgrammes($id)),
            'form_counts' => $this->model->formCounts($id),
        ];
    }

    private function presentSession(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'code' => $r['code'], 'name' => $r['name'], 'academy_year_id' => (int) $r['academy_year_id'], 'academy_year_name' => $r['academy_year_name'],
            'term' => $r['term'], 'exam_type' => $r['exam_type'], 'status' => $r['status'], 'term_calendar_id' => $r['term_calendar_id'] === null ? null : (int) $r['term_calendar_id'],
            'forms_open_date' => $r['forms_open_date'], 'forms_close_date' => $r['forms_close_date'], 'late_close_date' => $r['late_close_date'],
            'exam_start' => $r['exam_start'], 'exam_end' => $r['exam_end'], 'timetable_published_at' => $r['timetable_published_at'],
            'form_fee' => $r['form_fee'], 'course_fee' => $r['course_fee'], 'late_fee' => $r['late_fee'],
            'income_ledger_id' => $r['income_ledger_id'] === null ? null : (int) $r['income_ledger_id'],
            'rates' => ['chief' => $r['rate_chief'], 'invigilator' => $r['rate_invigilator'], 'reliever' => $r['rate_reliever'], 'squad' => $r['rate_squad']],
            'students_per_invigilator' => (int) $r['students_per_invigilator'], 'notes' => $r['notes'],
        ];
    }

    /**
     * {academy_year_id, term, exam_type, code, name, forms_open_date?, forms_close_date?, late_close_date?,
     *  exam_start?, exam_end?, form_fee?, course_fee?, late_fee?, income_ledger_id?, rate_chief?, rate_invigilator?,
     *  rate_reliever?, rate_squad?, students_per_invigilator?, notes?} — exam office. Exam dates default to the
     *  published term calendar's exam window.
     */
    public function createSession(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $errors = [];
        $year = $this->academyYearOf($actor, $input['academy_year_id'] ?? null, 'academy_year_id', $errors, false);
        $term = $this->choice($input['term'] ?? null, self::TERMS, 'term', $errors);
        $type = $this->choice($input['exam_type'] ?? null, self::TYPES, 'exam_type', $errors, 'regular');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $calendar = $this->model->termCalendar($actor['branch_id'], (int) $year['id'], $term);
        $input += ['exam_start' => $calendar['exam_start'] ?? null, 'exam_end' => $calendar['exam_end'] ?? null];
        $data = $this->sessionFields($actor, $input, null);
        $id = $this->model->insertSession($data + [
            'fk_branchID' => $actor['branch_id'], 'academy_year_id' => (int) $year['id'], 'term' => $term, 'exam_type' => $type,
            'term_calendar_id' => $calendar === null ? null : (int) $calendar['id'], 'status' => 'draft', 'created_by' => $actor['id'], 'updated_by' => $actor['id'],
        ]);
        $this->log($actor, 'CREATE', $id, [], $data + ['academy_year_id' => (int) $year['id'], 'term' => $term, 'exam_type' => $type], 'Exam session created');

        return $this->sessionDetail($actor, $id);
    }

    /** Same fields except year, term and type. Not once hall tickets are issued. */
    public function updateSession(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $current = $this->requireSession($actor, $id);
        if ($current['status'] === 'tickets_issued') {
            throw UniversityException::conflict('Hall tickets are issued; the session can no longer be changed.', 'INVALID_STATUS');
        }
        $merged = [];
        foreach (['code', 'name', 'forms_open_date', 'forms_close_date', 'late_close_date', 'exam_start', 'exam_end', 'form_fee', 'course_fee', 'late_fee', 'income_ledger_id',
            'rate_chief', 'rate_invigilator', 'rate_reliever', 'rate_squad', 'students_per_invigilator', 'notes'] as $field) {
            $merged[$field] = array_key_exists($field, $input) ? $input[$field] : $current[$field];
        }
        $data = $this->sessionFields($actor, $merged, $id);
        if ($data['exam_start'] !== $current['exam_start'] || $data['exam_end'] !== $current['exam_end']) {
            $data['timetable_published_at'] = null;
        }
        $this->model->updateSession($id, $data + ['updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $id, array_intersect_key($current, $data), $data, 'Exam session updated');

        return $this->sessionDetail($actor, $id);
    }

    private function sessionFields(array $actor, array $input, ?int $id): array
    {
        $errors = [];
        $data = [
            'code' => $this->code($input['code'] ?? null, 30, 'code', $errors),
            'name' => $this->text($input['name'] ?? null, 150, 'name', $errors, true, 'Name'),
            'forms_open_date' => $this->date($input['forms_open_date'] ?? null, 'forms_open_date', $errors, false, 'Forms open'),
            'forms_close_date' => $this->date($input['forms_close_date'] ?? null, 'forms_close_date', $errors, false, 'Forms close'),
            'late_close_date' => $this->date($input['late_close_date'] ?? null, 'late_close_date', $errors, false, 'Late forms close'),
            'exam_start' => $this->date($input['exam_start'] ?? null, 'exam_start', $errors, false, 'Exams start'),
            'exam_end' => $this->date($input['exam_end'] ?? null, 'exam_end', $errors, false, 'Exams end'),
            'notes' => $this->text($input['notes'] ?? null, 500, 'notes', $errors, false, 'Notes'),
            'students_per_invigilator' => $this->intIn($input['students_per_invigilator'] ?? 30, 1, 500, 'students_per_invigilator', $errors, false, 'Students per invigilator'),
        ];
        foreach (['form_fee' => 'Form fee', 'course_fee' => 'Fee per course', 'late_fee' => 'Late fee', 'rate_chief' => 'Chief superintendent rate', 'rate_invigilator' => 'Invigilator rate', 'rate_reliever' => 'Reliever rate', 'rate_squad' => 'Squad rate'] as $field => $label) {
            $data[$field] = $this->money($input[$field] ?? null, $field, $errors, true, $label) ?? '0.00';
        }
        $data['income_ledger_id'] = null;
        if (($input['income_ledger_id'] ?? null) !== null && ($input['income_ledger_id'] ?? null) !== '') {
            $ledgerId = $this->positiveInt(is_int($input['income_ledger_id']) ? $input['income_ledger_id'] : (string) $input['income_ledger_id']);
            $ledgers = $this->ledgerOptions === null ? null : array_map(static fn ($l) => (int) $l['id'], ($this->ledgerOptions)()['ledgers'] ?? []);
            if ($ledgerId === null || ($ledgers !== null && !in_array($ledgerId, $ledgers, true))) {
                $errors['income_ledger_id'] = 'Choose an active income ledger.';
            }
            $data['income_ledger_id'] = $ledgerId;
        }
        if ($errors === []) {
            if ($data['forms_open_date'] !== null && $data['forms_close_date'] !== null && $data['forms_close_date'] < $data['forms_open_date']) {
                $errors['forms_close_date'] = 'Forms must close on or after they open.';
            }
            if ($data['late_close_date'] !== null && ($data['forms_close_date'] === null || $data['late_close_date'] < $data['forms_close_date'])) {
                $errors['late_close_date'] = 'The late date needs a forms close date and must be on or after it.';
            }
            if ($data['exam_start'] !== null && $data['exam_end'] !== null && $data['exam_end'] < $data['exam_start']) {
                $errors['exam_end'] = 'Exams must end on or after they start.';
            }
            if ($this->model->codeTaken($actor['branch_id'], (string) $data['code'], $id)) {
                $errors['code'] = 'Another exam session already uses this code.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $data;
    }

    /** Draft sessions without forms only. */
    public function deleteSession(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $current = $this->requireSession($actor, $id);
        if ($current['status'] !== 'draft' || $this->model->formCounts($id) !== []) {
            throw UniversityException::conflict('Only a draft session without exam forms can be deleted.', 'IN_USE');
        }
        $this->model->transaction(function () use ($id) {
            $this->model->deleteSession($id);

            return true;
        });
        $this->log($actor, 'DELETE', $id, $this->presentSession($current), [], 'Exam session deleted');

        return ['id' => $id, 'deleted' => true];
    }

    /** {status: forms_open | forms_closed} */
    public function setStatus(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $current = $this->requireSession($actor, $id);
        $to = is_string($input['status'] ?? null) ? $input['status'] : '';
        if (!in_array($to, self::TRANSITIONS[$current['status']] ?? [], true)) {
            throw UniversityException::conflict('A session that is ' . str_replace('_', ' ', $current['status']) . ' cannot move to ' . str_replace('_', ' ', $to ?: '?') . '.', 'INVALID_STATUS');
        }
        if ($to === 'forms_open' && $this->model->sessionProgrammes($id) === []) {
            throw UniversityException::conflict('Add the programmes and semesters the session covers first.', 'NO_PROGRAMMES');
        }
        $this->model->updateSession($id, ['status' => $to, 'updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $id, ['status' => $current['status']], ['status' => $to], 'Exam session status changed');

        return $this->sessionDetail($actor, $id);
    }

    /** {programmes: [{programme_id, semester_no, form_fee?, course_fee?}]} — replaces the list; a semester with forms cannot be removed. */
    public function saveProgrammes(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $current = $this->requireSession($actor, $id);
        if ($current['status'] === 'tickets_issued') {
            throw UniversityException::conflict('Hall tickets are issued; the session can no longer be changed.', 'INVALID_STATUS');
        }
        $list = $input['programmes'] ?? null;
        if (!is_array($list) || !array_is_list($list) || count($list) > 200) {
            throw UniversityException::validation(['programmes' => 'Send a list of up to 200 {programme_id, semester_no}.']);
        }
        $errors = [];
        $rows = [];
        foreach ($list as $i => $item) {
            $f = 'programmes.' . $i;
            $programme = ($pid = $this->positiveInt($item['programme_id'] ?? null)) === null ? null : $this->model->programme($actor['branch_id'], $pid);
            if ($programme === null) {
                $errors[$f . '.programme_id'] = 'Choose a programme.';
                continue;
            }
            $sem = $this->intIn($item['semester_no'] ?? null, 1, max(1, (int) $programme['duration_semesters']), $f . '.semester_no', $errors, false, 'Semester');
            $key = $pid . ':' . $sem;
            if ($sem !== null && isset($rows[$key])) {
                $errors[$f . '.semester_no'] = $programme['code'] . ' semester ' . $sem . ' is listed twice.';
            }
            $formFee = $this->money($item['form_fee'] ?? null, $f . '.form_fee', $errors, true, 'Form fee');
            $courseFee = $this->money($item['course_fee'] ?? null, $f . '.course_fee', $errors, true, 'Fee per course');
            if ($sem !== null) {
                $rows[$key] = ['programme_id' => $pid, 'semester_no' => $sem, 'form_fee' => $formFee, 'course_fee' => $courseFee];
            }
        }
        foreach ($this->model->cohortsWithForms($id) as $key) {
            if (!isset($rows[$key])) {
                $errors['programmes'] = 'Programme semester ' . $key . ' already has exam forms and cannot be removed.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($id, $rows) {
            $this->model->replaceSessionProgrammes($id, array_values($rows));

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['programmes' => array_keys($rows)], 'Exam session programmes saved');

        return $this->sessionDetail($actor, $id);
    }

    // ------------------------------------------------------------- timetable

    public function timetable(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $id);

        return [
            'session_id' => $id, 'published_at' => $session['timetable_published_at'],
            'slots' => array_map(fn ($s) => $this->presentSlot($s), $this->model->slots($id)),
            'papers' => array_map(fn ($p) => $this->presentPaper($p), $this->model->papers($id)),
        ];
    }

    private function presentSlot(array $s): array
    {
        return ['id' => (int) $s['id'], 'exam_date' => $s['exam_date'], 'shift' => $s['shift'], 'start_time' => substr((string) $s['start_time'], 0, 5), 'end_time' => substr((string) $s['end_time'], 0, 5)];
    }

    private function presentPaper(array $p): array
    {
        return [
            'id' => (int) $p['id'], 'course_id' => (int) $p['course_id'], 'course_code' => $p['course_code'], 'course_title' => $p['course_title'], 'paper_type' => $p['paper_type'],
            'slot_id' => $p['slot_id'] === null ? null : (int) $p['slot_id'], 'exam_date' => $p['exam_date'], 'shift' => $p['shift'],
            'start_time' => $p['start_time'] === null ? null : substr((string) $p['start_time'], 0, 5), 'end_time' => $p['end_time'] === null ? null : substr((string) $p['end_time'], 0, 5),
            'practical_from' => $p['practical_from'], 'practical_to' => $p['practical_to'], 'max_marks' => $p['max_marks'],
        ];
    }

    /** {exam_date, shift, start_time, end_time} */
    public function createSlot(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $data = $this->slotFields($session, $input, null);
        $slotId = $this->model->transaction(function () use ($sessionId, $data) {
            $slotId = $this->model->insertSlot($data + ['session_id' => $sessionId]);
            $this->model->updateSession($sessionId, ['timetable_published_at' => null]);

            return $slotId;
        });
        $this->log($actor, 'CREATE', (int) $slotId, [], $data + ['session_id' => $sessionId], 'Exam slot created');

        return $this->presentSlot($this->model->findSlot($sessionId, (int) $slotId));
    }

    public function updateSlot(array $actor, int $sessionId, int $slotId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $current = $this->model->findSlot($sessionId, $slotId);
        if ($current === null) {
            throw UniversityException::notFound('Exam slot not found.');
        }
        $merged = [];
        foreach (['exam_date', 'shift', 'start_time', 'end_time'] as $field) {
            $merged[$field] = array_key_exists($field, $input) ? $input[$field] : $current[$field];
        }
        $data = $this->slotFields($session, $merged, $slotId);
        $this->model->transaction(function () use ($sessionId, $slotId, $data) {
            $this->model->updateSlot($slotId, $data);
            $this->model->updateSession($sessionId, ['timetable_published_at' => null]);

            return true;
        });
        $this->log($actor, 'UPDATE', $slotId, $this->presentSlot($current), $data, 'Exam slot updated');

        return $this->presentSlot($this->model->findSlot($sessionId, $slotId));
    }

    public function deleteSlot(array $actor, int $sessionId, int $slotId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);
        $current = $this->model->findSlot($sessionId, $slotId);
        if ($current === null) {
            throw UniversityException::notFound('Exam slot not found.');
        }
        if ($this->model->slotUsage($slotId) > 0) {
            throw UniversityException::conflict('This slot has papers, seating or invigilation duties. Move or remove them first.', 'IN_USE');
        }
        $this->model->deleteSlot($slotId);
        $this->log($actor, 'DELETE', $slotId, $this->presentSlot($current), [], 'Exam slot deleted');

        return ['id' => $slotId, 'deleted' => true];
    }

    private function slotFields(array $session, array $input, ?int $id): array
    {
        $errors = [];
        $data = [
            'exam_date' => $this->date($input['exam_date'] ?? null, 'exam_date', $errors, true, 'Exam date'),
            'shift' => $this->text($input['shift'] ?? null, 30, 'shift', $errors, true, 'Shift'),
            'start_time' => $this->time($input['start_time'] ?? null, 'start_time', $errors, 'Start time'),
            'end_time' => $this->time($input['end_time'] ?? null, 'end_time', $errors, 'End time'),
        ];
        if ($errors === [] && $data['end_time'] <= $data['start_time']) {
            $errors['end_time'] = 'The slot must end after it starts.';
        }
        $year = $this->model->academyYear((int) $session['fk_branchID'], (int) $session['academy_year_id']);
        if ($errors === [] && $year !== null && ($data['exam_date'] < $year['start_date'] || $data['exam_date'] > $year['end_date'])) {
            $errors['exam_date'] = 'The exam date must be inside academic year ' . $year['name'] . '.';
        }
        if ($errors === [] && $this->model->slotTaken((int) $session['id'], $data['exam_date'], $data['start_time'], $id)) {
            $errors['start_time'] = 'Another slot starts at the same date and time.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $data;
    }

    /** {course_id, paper_type?, slot_id? | practical_from + practical_to, max_marks?} */
    public function createPaper(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $data = $this->paperFields($actor, $session, $input, null);
        $paperId = (int) $this->model->transaction(function () use ($sessionId, $data) {
            $paperId = $this->model->insertPaper($data + ['session_id' => $sessionId]);
            $this->model->updateSession($sessionId, ['timetable_published_at' => null]);

            return $paperId;
        });
        $this->log($actor, 'CREATE', $paperId, [], $data + ['session_id' => $sessionId], 'Exam paper created');

        return $this->presentPaper($this->model->papers($sessionId, $paperId)[0]);
    }

    /** Slot / dates / max marks; the course and paper type stay. A paper with seating keeps its slot. */
    public function updatePaper(array $actor, int $sessionId, int $paperId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $rows = $this->model->papers($sessionId, $paperId);
        if ($rows === []) {
            throw UniversityException::notFound('Exam paper not found.');
        }
        $current = $rows[0];
        $merged = ['course_id' => (int) $current['course_id'], 'paper_type' => $current['paper_type']];
        foreach (['slot_id', 'practical_from', 'practical_to', 'max_marks'] as $field) {
            $merged[$field] = array_key_exists($field, $input) ? $input[$field] : $current[$field];
        }
        $data = $this->paperFields($actor, $session, $merged, $paperId);
        $changed = (string) $data['slot_id'] !== (string) $current['slot_id'] || $data['practical_from'] !== $current['practical_from'] || $data['practical_to'] !== $current['practical_to']
            || $data['max_marks'] !== $current['max_marks'];
        if ($changed && $this->model->paperExamWork($paperId) > 0) {
            throw UniversityException::conflict('Examiners, question papers or attendance already exist for this paper; its timing and marks can no longer change.', 'PAPER_IN_USE');
        }
        if ((string) $data['slot_id'] !== (string) $current['slot_id'] && $this->model->paperSeats($paperId) > 0) {
            throw UniversityException::conflict('Students are already seated for this paper. Clear the seating of its slot before moving it.', 'HAS_SEATING');
        }
        $this->model->transaction(function () use ($sessionId, $paperId, $data) {
            $this->model->updatePaper($paperId, $data);
            $this->model->updateSession($sessionId, ['timetable_published_at' => null]);

            return true;
        });
        $this->log($actor, 'UPDATE', $paperId, $this->presentPaper($current), $data, 'Exam paper updated');

        return $this->presentPaper($this->model->papers($sessionId, $paperId)[0]);
    }

    public function deletePaper(array $actor, int $sessionId, int $paperId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);
        $rows = $this->model->papers($sessionId, $paperId);
        if ($rows === []) {
            throw UniversityException::notFound('Exam paper not found.');
        }
        if ($this->model->paperSeats($paperId) > 0) {
            throw UniversityException::conflict('Students are already seated for this paper. Clear the seating of its slot first.', 'HAS_SEATING');
        }
        if ($this->model->paperExamWork($paperId) > 0) {
            throw UniversityException::conflict('Examiners, question papers or attendance already exist for this paper.', 'IN_USE');
        }
        $this->model->transaction(function () use ($sessionId, $paperId) {
            $this->model->deletePaper($paperId);
            $this->model->updateSession($sessionId, ['timetable_published_at' => null]);

            return true;
        });
        $this->log($actor, 'DELETE', $paperId, $this->presentPaper($rows[0]), [], 'Exam paper deleted');

        return ['id' => $paperId, 'deleted' => true];
    }

    private function paperFields(array $actor, array $session, array $input, ?int $id): array
    {
        $errors = [];
        $course = ($cid = $this->positiveInt(is_int($input['course_id'] ?? null) ? $input['course_id'] : (string) ($input['course_id'] ?? ''))) === null ? null : $this->model->course($actor['branch_id'], $cid);
        if ($course === null) {
            $errors['course_id'] = 'Choose a course.';
        }
        $type = $this->choice($input['paper_type'] ?? null, self::PAPER_TYPES, 'paper_type', $errors, 'theory');
        $slotId = null;
        if (($input['slot_id'] ?? null) !== null && ($input['slot_id'] ?? null) !== '') {
            $slotId = $this->positiveInt(is_int($input['slot_id']) ? $input['slot_id'] : (string) $input['slot_id']);
            if ($slotId === null || $this->model->findSlot((int) $session['id'], $slotId) === null) {
                $errors['slot_id'] = 'Choose a slot of this session.';
            }
        }
        $from = $this->date($input['practical_from'] ?? null, 'practical_from', $errors, false, 'Practical from');
        $to = $this->date($input['practical_to'] ?? null, 'practical_to', $errors, false, 'Practical to');
        if ($slotId === null && ($type !== 'practical' || $from === null || $to === null)) {
            $errors['slot_id'] = 'Choose a slot, or for a practical give practical_from and practical_to.';
        }
        if ($from !== null && $to !== null && $to < $from) {
            $errors['practical_to'] = 'The practical must end on or after it starts.';
        }
        $max = $input['max_marks'] ?? null;
        if (($max === null || $max === '') && $course !== null && (int) $course['max_external'] > 0) {
            $max = (string) $course['max_external'];
        }
        $marks = $this->decimal($max, 2, 9999, 'max_marks', $errors, false, 'Maximum marks');
        if ($marks !== null && self::scaled($marks, 2) === 0) {
            $errors['max_marks'] = 'Maximum marks must be more than 0.';
        }
        if ($errors === [] && $this->model->paperTaken((int) $session['id'], (int) $course['id'], $type, $id)) {
            $errors['course_id'] = $course['code'] . ' already has a ' . $type . ' paper in this session.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return ['course_id' => (int) $course['id'], 'paper_type' => $type, 'slot_id' => $slotId, 'practical_from' => $slotId === null ? $from : null, 'practical_to' => $slotId === null ? $to : null, 'max_marks' => $marks];
    }

    /**
     * Problems that block publishing the timetable (E5-Q3): STUDENT_CLASH,
     * COURSE_WITHOUT_PAPER, OUTSIDE_EXAM_WINDOW, NO_PAPERS.
     */
    public function timetableCheck(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $id);
        $issues = [];
        $slots = [];
        foreach ($this->model->slots($id) as $s) {
            $slots[(int) $s['id']] = $s;
        }
        foreach ($this->model->studentSlotClashes($id) as $c) {
            $s = $slots[(int) $c['slot_id']] ?? null;
            $issues[] = ['code' => 'STUDENT_CLASH', 'message' => $c['enrolment_no'] . ' has ' . $c['courses'] . ' in the same slot' . ($s ? ' (' . $s['exam_date'] . ' ' . substr((string) $s['start_time'], 0, 5) . ')' : '') . '.', 'form_id' => (int) $c['form_id'], 'slot_id' => (int) $c['slot_id']];
        }
        foreach ($this->model->coursesWithoutPaper($id) as $c) {
            $issues[] = ['code' => 'COURSE_WITHOUT_PAPER', 'message' => $c['course_code'] . ' is on ' . $c['students'] . ' exam form(s) but has no paper.', 'course_id' => (int) $c['course_id'], 'student_count' => (int) $c['students']];
        }
        $from = $session['exam_start'];
        $to = $session['exam_end'];
        foreach ($slots as $s) {
            if (($from !== null && $s['exam_date'] < $from) || ($to !== null && $s['exam_date'] > $to)) {
                $issues[] = ['code' => 'OUTSIDE_EXAM_WINDOW', 'message' => 'Slot ' . $s['exam_date'] . ' ' . $s['shift'] . ' is outside the exam dates ' . ($from ?? '…') . ' to ' . ($to ?? '…') . '.', 'slot_id' => (int) $s['id']];
            }
        }
        if ($this->model->papers($id) === []) {
            $issues[] = ['code' => 'NO_PAPERS', 'message' => 'The timetable has no papers yet.'];
        }

        return ['session_id' => $id, 'published_at' => $session['timetable_published_at'], 'ok' => $issues === [], 'issues' => $issues];
    }

    public function publishTimetable(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $check = $this->timetableCheck($actor, $id);
        if (!$check['ok']) {
            throw new UniversityException(409, 'Fix the timetable problems before publishing it.', 'TIMETABLE_ISSUES',
                array_map(static fn ($i) => ['field' => null, 'message' => $i['message'], 'code' => $i['code']], $check['issues']));
        }
        $this->model->updateSession($id, ['timetable_published_at' => ($this->now)(), 'updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $id, [], ['timetable' => 'published'], 'Exam timetable published');

        return $this->timetable($actor, $id);
    }

    // ----------------------------------------------------- centres and rooms

    public function centres(array $actor): array
    {
        $this->assertReady($actor);

        return array_map(fn ($c) => $this->presentCentre($c), $this->model->centres($actor['branch_id']));
    }

    private function presentCentre(array $c): array
    {
        return [
            'id' => (int) $c['id'], 'code' => $c['code'], 'name' => $c['name'], 'org_unit_id' => $c['org_unit_id'] === null ? null : (int) $c['org_unit_id'],
            'org_unit_name' => $c['org_unit_name'], 'address' => $c['address'], 'status' => $c['status'],
        ];
    }

    private function requireCentre(array $actor, int $id): array
    {
        $rows = $id > 0 ? $this->model->centres($actor['branch_id'], $id) : [];
        if ($rows === []) {
            throw UniversityException::notFound('Exam centre not found.');
        }

        return $rows[0];
    }

    /** {code, name, org_unit_id?, address?, status?} */
    public function saveCentre(array $actor, ?int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $current = $id === null ? null : $this->requireCentre($actor, $id);
        $merged = [];
        foreach (['code', 'name', 'org_unit_id', 'address', 'status'] as $field) {
            $merged[$field] = array_key_exists($field, $input) ? $input[$field] : ($current[$field] ?? null);
        }
        $errors = [];
        $data = [
            'code' => $this->code($merged['code'], 20, 'code', $errors),
            'name' => $this->text($merged['name'], 150, 'name', $errors, true, 'Name'),
            'address' => $this->text($merged['address'], 300, 'address', $errors, false, 'Address'),
            'status' => $this->choice($merged['status'], ['active', 'inactive'], 'status', $errors, 'active'),
            'org_unit_id' => null,
        ];
        if ($merged['org_unit_id'] !== null && $merged['org_unit_id'] !== '') {
            $unitId = $this->positiveInt(is_int($merged['org_unit_id']) ? $merged['org_unit_id'] : (string) $merged['org_unit_id']);
            if ($unitId === null || $this->model->orgUnit($actor['branch_id'], $unitId) === null) {
                $errors['org_unit_id'] = 'Choose a campus or other org unit, or leave it empty for an outside venue.';
            }
            $data['org_unit_id'] = $unitId;
        }
        if ($data['code'] !== null && $this->model->centreCodeTaken($actor['branch_id'], $data['code'], $id)) {
            $errors['code'] = 'Another centre already uses this code.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($id === null) {
            $id = $this->model->insertCentre($data + ['fk_branchID' => $actor['branch_id']]);
            $this->log($actor, 'CREATE', $id, [], $data, 'Exam centre created');
        } else {
            $this->model->updateCentre($id, $data);
            $this->log($actor, 'UPDATE', $id, $this->presentCentre($current), $data, 'Exam centre updated');
        }

        return $this->presentCentre($this->requireCentre($actor, $id));
    }

    public function deleteCentre(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $current = $this->requireCentre($actor, $id);
        if ($this->model->centreUsage($id) > 0) {
            throw UniversityException::conflict('This centre has rooms or duties. Mark it inactive instead.', 'IN_USE');
        }
        $this->model->deleteCentre($id);
        $this->log($actor, 'DELETE', $id, $this->presentCentre($current), [], 'Exam centre deleted');

        return ['id' => $id, 'deleted' => true];
    }

    /** Filters: centre_id, status */
    public function rooms(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        if (($id = $this->positiveInt($filters['centre_id'] ?? null)) !== null) {
            $clean['centre_id'] = $id;
        }
        if (in_array($filters['status'] ?? null, ['active', 'inactive'], true)) {
            $clean['status'] = $filters['status'];
        }

        return array_map(fn ($r) => $this->presentRoom($r), $this->model->rooms($actor['branch_id'], $clean));
    }

    private function presentRoom(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'centre_id' => (int) $r['centre_id'], 'centre_code' => $r['centre_code'], 'name' => $r['name'],
            'seat_rows' => (int) $r['seat_rows'], 'seat_cols' => (int) $r['seat_cols'], 'capacity' => (int) $r['capacity'], 'sort_order' => (int) $r['sort_order'], 'status' => $r['status'],
        ];
    }

    private function requireRoom(array $actor, int $id): array
    {
        $rows = $id > 0 ? $this->model->rooms($actor['branch_id'], ['id' => $id]) : [];
        if ($rows === []) {
            throw UniversityException::notFound('Exam room not found.');
        }

        return $rows[0];
    }

    /** {centre_id, name, seat_rows, seat_cols, capacity?, sort_order?, status?} — capacity defaults to rows x columns. */
    public function saveRoom(array $actor, ?int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $current = $id === null ? null : $this->requireRoom($actor, $id);
        $merged = [];
        foreach (['centre_id', 'name', 'seat_rows', 'seat_cols', 'capacity', 'sort_order', 'status'] as $field) {
            $merged[$field] = array_key_exists($field, $input) ? $input[$field] : ($current[$field] ?? null);
        }
        if (!array_key_exists('capacity', $input) && (array_key_exists('seat_rows', $input) || array_key_exists('seat_cols', $input))) {
            $merged['capacity'] = null; // a new layout without a capacity uses every seat
        }
        $errors = [];
        $centreId = $this->positiveInt(is_int($merged['centre_id']) ? $merged['centre_id'] : (string) ($merged['centre_id'] ?? ''));
        if ($centreId === null || $this->model->centres($actor['branch_id'], $centreId) === []) {
            $errors['centre_id'] = 'Choose an exam centre.';
        }
        $rows = $this->intIn($merged['seat_rows'], 1, 100, 'seat_rows', $errors, false, 'Rows');
        $cols = $this->intIn($merged['seat_cols'], 1, 50, 'seat_cols', $errors, false, 'Columns');
        $capacity = ($merged['capacity'] === null || $merged['capacity'] === '') && $rows !== null && $cols !== null ? $rows * $cols
            : $this->intIn($merged['capacity'], 1, 5000, 'capacity', $errors, false, 'Capacity');
        if ($rows !== null && $cols !== null && $capacity !== null && $capacity > $rows * $cols) {
            $errors['capacity'] = 'Capacity cannot be more than rows x columns (' . ($rows * $cols) . ').';
        }
        $data = [
            'centre_id' => $centreId, 'name' => $this->text($merged['name'], 60, 'name', $errors, true, 'Name'), 'seat_rows' => $rows, 'seat_cols' => $cols, 'capacity' => $capacity,
            'sort_order' => $this->intIn($merged['sort_order'] ?? 0, 0, 9999, 'sort_order', $errors, false, 'Order') ?? 0,
            'status' => $this->choice($merged['status'], ['active', 'inactive'], 'status', $errors, 'active'),
        ];
        if ($errors === [] && $this->model->roomNameTaken($centreId, (string) $data['name'], $id)) {
            $errors['name'] = 'This centre already has a room with that name.';
        }
        if ($errors === [] && $id !== null) {
            $used = $this->model->roomUsedExtent($id);
            if ($used['rows'] > $rows || $used['cols'] > $cols) {
                $errors['seat_rows'] = 'Students are seated up to row ' . $used['rows'] . ', column ' . $used['cols'] . '; the layout cannot be smaller.';
            }
            if ($centreId !== (int) $current['centre_id'] && $this->model->roomUsage($id) > 0) {
                $errors['centre_id'] = 'A room in use cannot move to another centre.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($id === null) {
            $id = $this->model->insertRoom($data);
            $this->log($actor, 'CREATE', $id, [], $data, 'Exam room created');
        } else {
            $this->model->updateRoom($id, $data);
            $this->log($actor, 'UPDATE', $id, $this->presentRoom($current), $data, 'Exam room updated');
        }

        return $this->presentRoom($this->requireRoom($actor, $id));
    }

    public function deleteRoom(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $current = $this->requireRoom($actor, $id);
        if ($this->model->roomUsage($id) > 0) {
            throw UniversityException::conflict('This room has seating or duties. Mark it inactive instead.', 'IN_USE');
        }
        $this->model->deleteRoom($id);
        $this->log($actor, 'DELETE', $id, $this->presentRoom($current), [], 'Exam room deleted');

        return ['id' => $id, 'deleted' => true];
    }
}
