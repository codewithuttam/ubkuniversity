<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityTermSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';

/**
 * Academic calendar, timetable check and faculty load (module U4, design
 * docs/university/E4_U4_Calendar_Timetable_Attendance_Design.html).
 *
 * - One term calendar per academic year + term for the whole university,
 *   plus optional rows for one programme that override its dates (E4-Q1).
 *   Publishing the university-wide row creates or updates its academic_terms
 *   row, so the existing lecture-attendance term filter works unchanged.
 * - Events (exams, results, vacations, deadlines) are separate rows; holidays
 *   are read from the existing holiday screen.
 * - The timetable stays the existing class-section timetable (E4-Q3); the
 *   check here is read-only and reports warnings.
 * - Faculty load counts weekly hours from the timetable against the norms
 *   per designation or staff member (E4-Q5). Report only.
 */
class UniversityCalendarService
{
    use UniversityTermSupport;

    public const TERMS = ['odd', 'even'];
    public const EVENT_TYPES = ['exam', 'result', 'vacation', 'deadline', 'event', 'other'];
    public const DATE_FIELDS = ['teaching_start', 'teaching_end', 'registration_open', 'registration_close', 'add_drop_close', 'attendance_cutoff', 'exam_start', 'exam_end'];
    private const MAX_SAMPLE = 10;

    private $model;
    private UniversityScopeService $scopes;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    // ------------------------------------------------------- term calendars

    /** Filters: academy_year_id, term, programme_id (0 = university-wide only), status. Staff see published rows. */
    public function calendars(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        if (($id = $this->positiveInt($filters['academy_year_id'] ?? null)) !== null) {
            $clean['academy_year_id'] = $id;
        }
        if (in_array($filters['term'] ?? null, self::TERMS, true)) {
            $clean['term'] = $filters['term'];
        }
        if (($filters['programme_id'] ?? null) === '0' || ($filters['programme_id'] ?? null) === 0) {
            $clean['programme_id'] = 0;
        } elseif (($id = $this->positiveInt($filters['programme_id'] ?? null)) !== null) {
            $clean['programme_id'] = $id;
        }
        if (in_array($filters['status'] ?? null, ['draft', 'published'], true)) {
            $clean['status'] = $filters['status'];
        }
        if (empty($actor['is_admin'])) {
            $clean['status'] = 'published';
        }

        return array_map(fn ($r) => $this->presentCalendar($r), $this->model->calendars($actor['branch_id'], $clean));
    }

    public function calendarDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);

        return $this->presentCalendar($this->requireCalendar($actor, $id));
    }

    private function requireCalendar(array $actor, int $id): array
    {
        $row = $id > 0 ? $this->model->findCalendar($actor['branch_id'], $id) : null;
        if ($row === null || (empty($actor['is_admin']) && $row['status'] !== 'published')) {
            throw UniversityException::notFound('Term calendar not found.');
        }

        return $row;
    }

    private function presentCalendar(array $r): array
    {
        $out = [
            'id' => (int) $r['id'], 'academy_year_id' => (int) $r['academy_year_id'], 'academy_year_name' => $r['academy_year_name'], 'term' => $r['term'],
            'programme_id' => $r['programme_id'] === null ? null : (int) $r['programme_id'], 'programme_code' => $r['programme_code'],
            'scope' => $r['programme_id'] === null ? 'university' : 'programme',
        ];
        foreach (self::DATE_FIELDS as $field) {
            $out[$field] = $r[$field];
        }

        return $out + [
            'status' => $r['status'], 'notes' => $r['notes'],
            'academic_term_id' => $r['academic_term_id'] === null ? null : (int) $r['academic_term_id'], 'academic_term_name' => $r['academic_term_name'],
            'published_at' => $r['published_at'], 'updated_at' => $r['updated_at'],
        ];
    }

    /**
     * {academy_year_id, term, programme_id?, teaching_start, teaching_end, registration_open?, registration_close?,
     *  add_drop_close?, attendance_cutoff?, exam_start?, exam_end?, notes?} — administrator only; saved as draft.
     */
    public function createCalendar(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $errors = [];
        $year = $this->academyYearOf($actor, $input['academy_year_id'] ?? null, 'academy_year_id', $errors, false);
        $term = $this->choice($input['term'] ?? null, self::TERMS, 'term', $errors);
        $programmeId = null;
        if (($input['programme_id'] ?? null) !== null && ($input['programme_id'] ?? null) !== '') {
            $programmeId = $this->positiveInt($input['programme_id']);
            if ($programmeId === null || $this->model->programme($actor['branch_id'], $programmeId) === null) {
                $errors['programme_id'] = 'Choose a programme, or leave it empty for the whole university.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        foreach ($this->model->calendarsOfYear($actor['branch_id'], (int) $year['id'], $programmeId) as $other) {
            if ($other['term'] === $term) {
                throw UniversityException::conflict('A calendar for this academic year, term and ' . ($programmeId === null ? 'the whole university' : 'programme') . ' already exists.', 'DUPLICATE');
            }
        }
        $data = $this->calendarDates($actor, $year, $term, $programmeId, $input, null);
        $id = $this->model->insertCalendar($data + [
            'fk_branchID' => $actor['branch_id'], 'academy_year_id' => (int) $year['id'], 'term' => $term, 'programme_id' => $programmeId,
            'status' => 'draft', 'created_by' => $actor['id'], 'updated_by' => $actor['id'],
        ]);
        $this->log($actor, 'CREATE', $id, [], $data + ['academy_year_id' => (int) $year['id'], 'term' => $term, 'programme_id' => $programmeId], 'Term calendar created');

        return $this->calendarDetail($actor, $id);
    }

    /** Dates and notes only; academic year, term and programme stay. A published calendar can be changed too. */
    public function updateCalendar(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireCalendar($actor, $id);
        $year = $this->model->academyYear($actor['branch_id'], (int) $current['academy_year_id']);
        $merged = [];
        foreach (array_merge(self::DATE_FIELDS, ['notes']) as $field) {
            $merged[$field] = array_key_exists($field, $input) ? $input[$field] : $current[$field];
        }
        $programmeId = $current['programme_id'] === null ? null : (int) $current['programme_id'];
        $data = $this->calendarDates($actor, $year, (string) $current['term'], $programmeId, $merged, $id);
        $this->model->transaction(function () use ($actor, $id, $data, $current) {
            $this->model->updateCalendar($id, $data + ['updated_by' => $actor['id']]);
            if ($current['status'] === 'published') {
                $this->syncAcademicTerm($actor, $this->model->findCalendar($actor['branch_id'], $id));
            }

            return true;
        });
        $this->log($actor, 'UPDATE', $id, array_intersect_key($current, $data), $data, 'Term calendar updated');

        return $this->calendarDetail($actor, $id);
    }

    public function deleteCalendar(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireCalendar($actor, $id);
        if ($current['status'] !== 'draft') {
            throw UniversityException::conflict('A published calendar cannot be deleted. Change its dates instead.', 'PUBLISHED');
        }
        $this->model->deleteCalendar($id);
        $this->log($actor, 'DELETE', $id, $this->presentCalendar($current), [], 'Term calendar deleted');

        return ['id' => $id, 'deleted' => true];
    }

    /** Publishes a draft; the university-wide row creates / updates its academic_terms row. */
    public function publishCalendar(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireCalendar($actor, $id);
        if ($current['status'] === 'published') {
            throw UniversityException::conflict('This calendar is already published.', 'INVALID_STATUS');
        }
        $this->model->transaction(function () use ($actor, $id) {
            $this->model->updateCalendar($id, ['status' => 'published', 'published_by' => $actor['id'], 'published_at' => ($this->now)(), 'updated_by' => $actor['id']]);
            $this->syncAcademicTerm($actor, $this->model->findCalendar($actor['branch_id'], $id));

            return true;
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'published'], 'Term calendar published');

        return $this->calendarDetail($actor, $id);
    }

    /**
     * The academic_terms row ("Odd term" / "Even term" of the academic year)
     * follows the university-wide teaching dates. An existing row with that
     * name is taken over rather than duplicated.
     */
    private function syncAcademicTerm(array $actor, array $calendar): void
    {
        if ($calendar['programme_id'] !== null) {
            return;
        }
        $name = $calendar['term'] === 'odd' ? 'Odd term' : 'Even term';
        $data = ['start_date' => $calendar['teaching_start'], 'end_date' => $calendar['teaching_end'], 'sort_order' => $calendar['term'] === 'odd' ? 1 : 2, 'updated_at' => ($this->now)()];
        $termId = $calendar['academic_term_id'] === null ? null : (int) $calendar['academic_term_id'];
        if ($termId !== null && $this->model->academicTerm($termId) !== null) {
            $this->model->updateAcademicTerm($termId, $data);

            return;
        }
        $existing = $this->model->academicTermByName($actor['branch_id'], (int) $calendar['academy_year_id'], $name);
        if ($existing !== null) {
            $termId = (int) $existing['id'];
            $this->model->updateAcademicTerm($termId, $data);
        } else {
            $termId = $this->model->insertAcademicTerm($data + [
                'fk_branchID' => $actor['branch_id'], 'session_id' => (int) $calendar['academy_year_id'], 'name' => $name,
                'created_by' => $actor['id'], 'created_at' => ($this->now)(),
            ]);
        }
        $this->model->updateCalendar((int) $calendar['id'], ['academic_term_id' => $termId]);
    }

    /** Validates the dates (same rules as the table's CHECK, with readable messages). */
    private function calendarDates(array $actor, array $year, string $term, ?int $programmeId, array $input, ?int $id): array
    {
        $errors = [];
        $labels = [
            'teaching_start' => 'Teaching start', 'teaching_end' => 'Teaching end', 'registration_open' => 'Registration opens', 'registration_close' => 'Registration closes',
            'add_drop_close' => 'Add/drop closes', 'attendance_cutoff' => 'Attendance cut-off', 'exam_start' => 'Exams start', 'exam_end' => 'Exams end',
        ];
        $d = [];
        foreach ($labels as $field => $label) {
            $d[$field] = $this->date($input[$field] ?? null, $field, $errors, in_array($field, ['teaching_start', 'teaching_end'], true), $label);
        }
        $notes = $this->text($input['notes'] ?? null, 500, 'notes', $errors, false, 'Notes');
        if ($errors === []) {
            if ($d['teaching_start'] < $year['start_date'] || $d['teaching_start'] > $year['end_date']) {
                $errors['teaching_start'] = 'Teaching must start inside academic year ' . $year['name'] . ' (' . $year['start_date'] . ' to ' . $year['end_date'] . ').';
            }
            if ($d['teaching_end'] > $year['end_date']) {
                $errors['teaching_end'] = 'Teaching must end by ' . $year['end_date'] . ', the end of academic year ' . $year['name'] . '.';
            }
            if ($d['teaching_end'] < $d['teaching_start']) {
                $errors['teaching_end'] = 'Teaching end must be on or after teaching start.';
            }
            if ($d['registration_open'] !== null && $d['registration_close'] !== null && $d['registration_close'] < $d['registration_open']) {
                $errors['registration_close'] = 'Registration must close on or after it opens.';
            }
            if ($d['registration_close'] !== null && $d['registration_close'] > $d['teaching_end']) {
                $errors['registration_close'] = 'Registration must close by the end of teaching.';
            }
            foreach (['add_drop_close', 'attendance_cutoff'] as $field) {
                if ($d[$field] !== null && ($d[$field] < $d['teaching_start'] || $d[$field] > $d['teaching_end'])) {
                    $errors[$field] = $labels[$field] . ' must be between teaching start and teaching end.';
                }
            }
            if ($d['exam_start'] !== null && $d['exam_end'] !== null && $d['exam_end'] < $d['exam_start']) {
                $errors['exam_end'] = 'Exams must end on or after they start.';
            }
        }
        if ($errors === []) {
            foreach ($this->model->calendarsOfYear($actor['branch_id'], (int) $year['id'], $programmeId) as $other) {
                if ($other['term'] !== $term && (int) $other['id'] !== $id && $other['teaching_start'] <= $d['teaching_end'] && $d['teaching_start'] <= $other['teaching_end']) {
                    $errors['teaching_start'] = 'Teaching dates overlap the ' . $other['term'] . ' term (' . $other['teaching_start'] . ' to ' . $other['teaching_end'] . ').';
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return $d + ['notes' => $notes];
    }

    // --------------------------------------------------------------- events

    /** Filters: academy_year_id, term, programme_id, event_type. */
    public function events(array $actor, array $filters): array
    {
        $this->assertReady($actor);

        return array_map(fn ($r) => $this->presentEvent($r), $this->model->events($actor['branch_id'], $this->eventFilters($filters)));
    }

    private function eventFilters(array $filters): array
    {
        $clean = [];
        foreach (['academy_year_id', 'programme_id'] as $key) {
            if (($id = $this->positiveInt($filters[$key] ?? null)) !== null) {
                $clean[$key] = $id;
            }
        }
        if (in_array($filters['term'] ?? null, self::TERMS, true)) {
            $clean['term'] = $filters['term'];
        }
        if (in_array($filters['event_type'] ?? null, self::EVENT_TYPES, true)) {
            $clean['event_type'] = $filters['event_type'];
        }

        return $clean;
    }

    private function presentEvent(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'academy_year_id' => (int) $r['academy_year_id'], 'academy_year_name' => $r['academy_year_name'], 'term' => $r['term'],
            'programme_id' => $r['programme_id'] === null ? null : (int) $r['programme_id'], 'programme_code' => $r['programme_code'],
            'event_type' => $r['event_type'], 'title' => $r['title'], 'description' => $r['description'], 'start_date' => $r['start_date'], 'end_date' => $r['end_date'],
        ];
    }

    private function requireEvent(array $actor, int $id): array
    {
        $rows = $id > 0 ? $this->model->events($actor['branch_id'], ['id' => $id]) : [];
        if ($rows === []) {
            throw UniversityException::notFound('Calendar event not found.');
        }

        return $rows[0];
    }

    /** {academy_year_id, event_type, title, start_date, end_date?, term?, programme_id?, description?} — administrator only. */
    public function createEvent(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $data = $this->eventFields($actor, $input);
        $id = $this->model->insertEvent($data + ['fk_branchID' => $actor['branch_id'], 'created_by' => $actor['id'], 'updated_by' => $actor['id']]);
        $this->log($actor, 'CREATE', $id, [], $data, 'Calendar event created');

        return $this->presentEvent($this->requireEvent($actor, $id));
    }

    public function updateEvent(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireEvent($actor, $id);
        $merged = [];
        foreach (['academy_year_id', 'term', 'programme_id', 'event_type', 'title', 'description', 'start_date', 'end_date'] as $field) {
            $merged[$field] = array_key_exists($field, $input) ? $input[$field] : $current[$field];
        }
        $data = $this->eventFields($actor, $merged);
        $this->model->updateEvent($id, $data + ['updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $id, $this->presentEvent($current), $data, 'Calendar event updated');

        return $this->presentEvent($this->requireEvent($actor, $id));
    }

    public function deleteEvent(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireEvent($actor, $id);
        $this->model->deleteEvent($id);
        $this->log($actor, 'DELETE', $id, $this->presentEvent($current), [], 'Calendar event deleted');

        return ['id' => $id, 'deleted' => true];
    }

    private function eventFields(array $actor, array $input): array
    {
        $errors = [];
        $year = $this->academyYearOf($actor, is_int($input['academy_year_id'] ?? null) ? (string) $input['academy_year_id'] : ($input['academy_year_id'] ?? null), 'academy_year_id', $errors, false);
        $term = ($input['term'] ?? null) === null || ($input['term'] ?? null) === '' ? null : $this->choice($input['term'], self::TERMS, 'term', $errors);
        $programmeId = null;
        if (($input['programme_id'] ?? null) !== null && ($input['programme_id'] ?? null) !== '') {
            $programmeId = $this->positiveInt(is_int($input['programme_id']) ? (string) $input['programme_id'] : $input['programme_id']);
            if ($programmeId === null || $this->model->programme($actor['branch_id'], $programmeId) === null) {
                $errors['programme_id'] = 'Choose a programme, or leave it empty for every programme.';
            }
        }
        $type = $this->choice($input['event_type'] ?? null, self::EVENT_TYPES, 'event_type', $errors);
        $title = $this->text($input['title'] ?? null, 200, 'title', $errors, true, 'Title');
        $description = $this->text($input['description'] ?? null, 500, 'description', $errors, false, 'Description');
        $start = $this->date($input['start_date'] ?? null, 'start_date', $errors, true, 'Start date');
        $end = $this->date($input['end_date'] ?? null, 'end_date', $errors, false, 'End date') ?? $start;
        if ($start !== null && $end !== null && $end < $start) {
            $errors['end_date'] = 'End date must be on or after the start date.';
        }
        if ($year !== null && $start !== null && ($start < $year['start_date'] || $start > $year['end_date'])) {
            $errors['start_date'] = 'The event must start inside academic year ' . $year['name'] . '.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return ['academy_year_id' => (int) $year['id'], 'term' => $term, 'programme_id' => $programmeId, 'event_type' => $type, 'title' => $title, 'description' => $description, 'start_date' => $start, 'end_date' => $end];
    }

    // ------------------------------------------------------- merged calendar

    /**
     * One academic year as a single list: term dates (the programme's own
     * dates where it has them), events and holidays.
     * {academy_year_id, term?, programme_id?}
     */
    public function calendar(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $errors = [];
        $year = $this->academyYearOf($actor, $filters['academy_year_id'] ?? null, 'academy_year_id', $errors, false);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $term = in_array($filters['term'] ?? null, self::TERMS, true) ? $filters['term'] : null;
        $programmeId = $this->positiveInt($filters['programme_id'] ?? null);
        $rows = $this->model->calendars($actor['branch_id'], ['academy_year_id' => (int) $year['id']] + ($term === null ? [] : ['term' => $term]));
        if (empty($actor['is_admin'])) {
            $rows = array_values(array_filter($rows, static fn ($r) => $r['status'] === 'published'));
        }
        $effective = [];
        foreach ($rows as $row) {
            $own = $row['programme_id'] !== null && (int) $row['programme_id'] === $programmeId;
            if ($row['programme_id'] === null && !isset($effective[$row['term']])) {
                $effective[$row['term']] = $row;
            } elseif ($own) {
                $effective[$row['term']] = $row;
            }
        }
        $items = [];
        $milestones = [
            ['teaching_start', 'teaching_end', 'teaching', 'Teaching'], ['registration_open', 'registration_close', 'registration', 'Registration window'],
            ['add_drop_close', null, 'add_drop_close', 'Add/drop closes'], ['attendance_cutoff', null, 'attendance_cutoff', 'Attendance cut-off'],
            ['exam_start', 'exam_end', 'exams', 'Exams'],
        ];
        foreach ($effective as $cal) {
            foreach ($milestones as [$from, $to, $kind, $label]) {
                $start = $cal[$from] ?? null;
                if ($start === null) {
                    continue;
                }
                $items[] = ['source' => 'term_calendar', 'type' => $kind, 'title' => $label . ' (' . $cal['term'] . ' term)', 'start_date' => $start, 'end_date' => $to === null ? $start : ($cal[$to] ?? $start), 'term' => $cal['term'], 'calendar_id' => (int) $cal['id']];
            }
        }
        foreach ($this->model->events($actor['branch_id'], ['academy_year_id' => (int) $year['id']] + ($term === null ? [] : ['term' => $term]) + ($programmeId === null ? [] : ['programme_id' => $programmeId])) as $e) {
            if ($programmeId === null && $e['programme_id'] !== null && empty($actor['is_admin'])) {
                continue;
            }
            $items[] = ['source' => 'event', 'type' => $e['event_type'], 'title' => $e['title'], 'start_date' => $e['start_date'], 'end_date' => $e['end_date'], 'term' => $e['term'], 'event_id' => (int) $e['id'], 'programme_code' => $e['programme_code']];
        }
        foreach ($this->model->holidays($actor['branch_id'], (int) $year['id']) as $h) {
            $items[] = ['source' => 'holiday', 'type' => 'holiday', 'title' => $h['holiday_title'], 'start_date' => $h['start_date'], 'end_date' => $h['end_date'], 'holiday_id' => (int) $h['id']];
        }
        usort($items, static fn ($a, $b) => [$a['start_date'], $a['end_date']] <=> [$b['start_date'], $b['end_date']]);

        return [
            'academy_year' => ['id' => (int) $year['id'], 'name' => $year['name'], 'start_date' => $year['start_date'], 'end_date' => $year['end_date']],
            'terms' => array_map(fn ($r) => $this->presentCalendar($r), array_values($effective)),
            'items' => $items,
        ];
    }

    // ------------------------------------------------------ timetable check

    /**
     * Read-only check of the class-section timetables (E4-Q3), all warnings:
     * TEACHER_CLASH, COMBINED_LECTURE (info), ROOM_CLASH, STUDENT_CLASH,
     * COURSE_WITHOUT_PERIOD, COURSE_WITHOUT_SUBJECT, NOT_IN_SCHEME.
     * {academy_year_id, term, programme_id?}
     */
    public function timetableCheck(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $errors = [];
        $year = $this->academyYearOf($actor, $filters['academy_year_id'] ?? null, 'academy_year_id', $errors, false);
        $term = $this->choice($filters['term'] ?? null, self::TERMS, 'term', $errors);
        $programmeId = $this->positiveInt($filters['programme_id'] ?? null);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $units = $this->unitScope($actor);
        $map = [];
        foreach ($this->model->classMap($actor['branch_id']) as $m) {
            $map[(int) $m['class_id']] = $m;
        }
        $inScope = static function (int $classId) use ($map, $units, $programmeId): bool {
            $m = $map[$classId] ?? null;
            if ($m === null) {
                return $units === null && $programmeId === null;
            }

            return ($units === null || in_array((int) $m['org_unit_id'], $units, true)) && ($programmeId === null || (int) $m['programme_id'] === $programmeId);
        };
        $periods = $this->model->timetablePeriods($actor['branch_id']);
        $issues = [];

        // Teacher and room clashes: overlapping periods of one teacher / one room on the same day.
        foreach (['teacher' => 'teacher_id', 'room' => 'room_no'] as $kind => $column) {
            $groups = [];
            foreach ($periods as $p) {
                $key = $kind === 'room' ? strtolower(trim((string) $p['room_no'])) : (string) ($p['teacher_id'] ?? '');
                if ($key !== '' && $key !== '0') {
                    $groups[$key . '|' . $p['day_name']][] = $p;
                }
            }
            foreach ($groups as $group) {
                $n = count($group);
                for ($i = 0; $i < $n; $i++) {
                    for ($j = $i + 1; $j < $n; $j++) {
                        [$a, $b] = [$group[$i], $group[$j]];
                        if (!($a['time_from'] < $b['time_to'] && $b['time_from'] < $a['time_to'])) {
                            continue;
                        }
                        if (!$inScope((int) $a['class_id']) && !$inScope((int) $b['class_id'])) {
                            continue;
                        }
                        $sameLecture = $a['subject_id'] !== null && $a['subject_id'] === $b['subject_id'] && $a['teacher_id'] === $b['teacher_id'];
                        if ($kind === 'room' && $sameLecture) {
                            continue;
                        }
                        $where = static fn ($p) => $p['class_name'] . ($p['section_name'] !== null ? ' ' . $p['section_name'] : '') . ' (' . ($p['subject_code'] ?: $p['subject_name'] ?: 'no subject') . ')';
                        $code = $kind === 'room' ? 'ROOM_CLASH' : ($sameLecture ? 'COMBINED_LECTURE' : 'TEACHER_CLASH');
                        $who = $kind === 'room' ? 'Room ' . trim((string) $a['room_no']) : trim((string) $a['teacher_name']);
                        $issues[] = [
                            'level' => $code === 'COMBINED_LECTURE' ? 'info' : 'warning', 'code' => $code,
                            'message' => $who . ' has ' . $where($a) . ' and ' . $where($b) . ' at the same time on ' . ucfirst((string) $a['day_name']) . ($code === 'COMBINED_LECTURE' ? ' (a combined lecture?)' : '') . '.',
                            'day' => $a['day_name'], 'time_from' => max($a['time_from'], $b['time_from']), 'time_to' => min($a['time_to'], $b['time_to']),
                            'teacher_id' => $kind === 'teacher' ? (int) $a['teacher_id'] : null, 'room_no' => $kind === 'room' ? trim((string) $a['room_no']) : null,
                            'period_ids' => [(int) $a['id'], (int) $b['id']],
                        ];
                    }
                }
            }
        }

        // Periods per class-section, and overlapping pairs of different subjects (parallel electives).
        $byClassSection = [];
        foreach ($periods as $p) {
            $byClassSection[(int) $p['class_id'] . ':' . (int) $p['section_id']][] = $p;
        }
        $subjectsTaught = [];
        $parallel = [];
        foreach ($byClassSection as $key => $list) {
            foreach ($list as $p) {
                if ($p['subject_id'] !== null) {
                    $subjectsTaught[$key][(int) $p['subject_id']] = true;
                }
            }
            $n = count($list);
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    [$a, $b] = [$list[$i], $list[$j]];
                    if ($a['day_name'] === $b['day_name'] && $a['subject_id'] !== null && $b['subject_id'] !== null && $a['subject_id'] !== $b['subject_id']
                        && $a['time_from'] < $b['time_to'] && $b['time_from'] < $a['time_to']) {
                        $parallel[$key][] = [$a, $b];
                    }
                }
            }
        }

        // Students and their courses this term.
        $regs = [];
        foreach ($this->model->registeredCourses($actor['branch_id'], (int) $year['id'], $term) as $c) {
            if (($units !== null && !in_array((int) $c['org_unit_id'], $units, true)) || ($programmeId !== null && (int) $c['programme_id'] !== $programmeId)) {
                continue;
            }
            $rid = (int) $c['registration_id'];
            $regs[$rid] ??= ['class_id' => (int) $c['class_id'], 'section_id' => (int) $c['section_id'], 'enrolment_no' => $c['enrolment_no'], 'subjects' => [], 'courses' => []];
            $regs[$rid]['courses'][] = $c;
            if ($c['subject_id'] !== null) {
                $regs[$rid]['subjects'][(int) $c['subject_id']] = true;
            }
        }
        $studentClash = [];
        $uncovered = [];
        $noSubject = [];
        foreach ($regs as $reg) {
            $key = $reg['class_id'] . ':' . $reg['section_id'];
            foreach ($parallel[$key] ?? [] as [$a, $b]) {
                if (isset($reg['subjects'][(int) $a['subject_id']], $reg['subjects'][(int) $b['subject_id']])) {
                    $k = $a['id'] . '-' . $b['id'];
                    $studentClash[$k] ??= ['a' => $a, 'b' => $b, 'students' => []];
                    $studentClash[$k]['students'][] = $reg['enrolment_no'];
                }
            }
            foreach ($reg['courses'] as $c) {
                if ($c['kind'] === 'backlog') {
                    continue;
                }
                if ($c['subject_id'] === null) {
                    $noSubject[(int) $c['course_id']] ??= ['course' => $c, 'count' => 0];
                    $noSubject[(int) $c['course_id']]['count']++;
                } elseif (!isset($subjectsTaught[$key][(int) $c['subject_id']])) {
                    $k = $key . ':' . $c['course_id'];
                    $uncovered[$k] ??= ['course' => $c, 'class_id' => $reg['class_id'], 'section_id' => $reg['section_id'], 'count' => 0];
                    $uncovered[$k]['count']++;
                }
            }
        }
        foreach ($studentClash as $clash) {
            [$a, $b] = [$clash['a'], $clash['b']];
            $issues[] = [
                'level' => 'warning', 'code' => 'STUDENT_CLASH',
                'message' => count($clash['students']) . ' student(s) of ' . $a['class_name'] . ($a['section_name'] !== null ? ' ' . $a['section_name'] : '') . ' registered both ' . ($a['subject_code'] ?: $a['subject_name']) . ' and ' . ($b['subject_code'] ?: $b['subject_name']) . ', which run at the same time on ' . ucfirst((string) $a['day_name']) . '.',
                'day' => $a['day_name'], 'time_from' => max($a['time_from'], $b['time_from']), 'time_to' => min($a['time_to'], $b['time_to']),
                'student_count' => count($clash['students']), 'students' => array_slice($clash['students'], 0, self::MAX_SAMPLE), 'period_ids' => [(int) $a['id'], (int) $b['id']],
            ];
        }
        $names = [];
        foreach ($periods as $p) {
            $names[(int) $p['class_id'] . ':' . (int) $p['section_id']] = $p['class_name'] . ($p['section_name'] !== null ? ' ' . $p['section_name'] : '');
        }
        foreach ($uncovered as $u) {
            $where = $names[$u['class_id'] . ':' . $u['section_id']] ?? ('class ' . $u['class_id']);
            $issues[] = [
                'level' => 'warning', 'code' => 'COURSE_WITHOUT_PERIOD',
                'message' => $u['course']['course_code'] . ' (' . $u['course']['course_title'] . ') is registered by ' . $u['count'] . ' student(s) of ' . $where . ' but has no period in its timetable.',
                'class_id' => $u['class_id'], 'section_id' => $u['section_id'], 'course_id' => (int) $u['course']['course_id'], 'student_count' => $u['count'],
            ];
        }
        foreach ($noSubject as $u) {
            $issues[] = [
                'level' => 'warning', 'code' => 'COURSE_WITHOUT_SUBJECT',
                'message' => $u['course']['course_code'] . ' (' . $u['course']['course_title'] . ') has no linked subject, so it cannot be timetabled or have lecture attendance (' . $u['count'] . ' student(s)).',
                'course_id' => (int) $u['course']['course_id'], 'student_count' => $u['count'],
            ];
        }

        // Periods whose subject is not in an approved scheme of the class's programme semester.
        $schemeSubjects = [];
        foreach ($this->model->schemeSubjects($actor['branch_id']) as $s) {
            $schemeSubjects[(int) $s['programme_id'] . ':' . (int) $s['semester_no']][(int) $s['subject_id']] = true;
        }
        $reported = [];
        foreach ($periods as $p) {
            $m = $map[(int) $p['class_id']] ?? null;
            if ($m === null || $p['subject_id'] === null || !$inScope((int) $p['class_id'])) {
                continue;
            }
            $allowed = $schemeSubjects[(int) $m['programme_id'] . ':' . (int) $m['semester_no']] ?? null;
            $k = $p['class_id'] . ':' . $p['section_id'] . ':' . $p['subject_id'];
            if ($allowed === null || isset($allowed[(int) $p['subject_id']]) || isset($reported[$k])) {
                continue;
            }
            $reported[$k] = true;
            $issues[] = [
                'level' => 'warning', 'code' => 'NOT_IN_SCHEME',
                'message' => ($p['subject_code'] ?: $p['subject_name']) . ' is timetabled for ' . $p['class_name'] . ($p['section_name'] !== null ? ' ' . $p['section_name'] : '') . ' but is not in semester ' . $m['semester_no'] . ' of any approved ' . $m['programme_code'] . ' scheme.',
                'class_id' => (int) $p['class_id'], 'section_id' => (int) $p['section_id'], 'subject_id' => (int) $p['subject_id'],
            ];
        }

        $counts = [];
        foreach ($issues as $issue) {
            $counts[$issue['code']] = ($counts[$issue['code']] ?? 0) + 1;
        }
        $scopedPeriods = count(array_filter($periods, static fn ($p) => $inScope((int) $p['class_id'])));

        return [
            'academy_year_id' => (int) $year['id'], 'term' => $term, 'programme_id' => $programmeId,
            'summary' => ['periods' => $scopedPeriods, 'registrations' => count($regs), 'issues' => $counts],
            'issues' => $issues,
        ];
    }

    // ------------------------------------------------------- workload norms

    public function norms(array $actor): array
    {
        $this->assertReady($actor);

        return array_map(fn ($r) => $this->presentNorm($r), $this->model->norms($actor['branch_id']));
    }

    private function presentNorm(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'applies_to' => $r['staff_id'] === null ? 'designation' : 'staff',
            'designation_id' => $r['designation_id'] === null ? null : (int) $r['designation_id'], 'designation_name' => $r['designation_name'],
            'staff_id' => $r['staff_id'] === null ? null : (int) $r['staff_id'], 'staff_name' => $r['staff_id'] === null ? null : trim((string) $r['staff_name']), 'employee_id' => $r['employee_id'],
            'min_hours' => $r['min_hours'], 'max_hours' => $r['max_hours'], 'notes' => $r['notes'],
        ];
    }

    private function requireNorm(array $actor, int $id): array
    {
        $rows = $id > 0 ? $this->model->norms($actor['branch_id'], $id) : [];
        if ($rows === []) {
            throw UniversityException::notFound('Workload norm not found.');
        }

        return $rows[0];
    }

    /** {designation_id | staff_id, max_hours, min_hours?, notes?} — administrator only. */
    public function createNorm(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $errors = [];
        $designationId = $this->positiveInt($input['designation_id'] ?? null);
        $staffId = $this->positiveInt($input['staff_id'] ?? null);
        if (($designationId === null) === ($staffId === null)) {
            $errors['designation_id'] = 'Send either designation_id or staff_id.';
        } elseif ($designationId !== null && $this->model->designation($actor['branch_id'], $designationId) === null) {
            $errors['designation_id'] = 'Choose a designation.';
        } elseif ($staffId !== null && $this->model->staffMember($actor['branch_id'], $staffId) === null) {
            $errors['staff_id'] = 'Choose a staff member.';
        }
        $hours = $this->hours($input, $errors);
        $notes = $this->text($input['notes'] ?? null, 255, 'notes', $errors, false, 'Notes');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        [$column, $value] = $designationId !== null ? ['designation_id', $designationId] : ['staff_id', $staffId];
        if ($this->model->normTaken($actor['branch_id'], $column, $value, null)) {
            throw UniversityException::conflict('A norm for this ' . ($column === 'staff_id' ? 'staff member' : 'designation') . ' already exists. Change it instead.', 'DUPLICATE');
        }
        $data = $hours + ['notes' => $notes, $column => $value];
        $id = $this->model->insertNorm($data + ['fk_branchID' => $actor['branch_id'], 'updated_by' => $actor['id']]);
        $this->log($actor, 'CREATE', $id, [], $data, 'Workload norm created');

        return $this->presentNorm($this->requireNorm($actor, $id));
    }

    /** {max_hours?, min_hours?, notes?} */
    public function updateNorm(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireNorm($actor, $id);
        $errors = [];
        $merged = [];
        foreach (['min_hours', 'max_hours', 'notes'] as $field) {
            $merged[$field] = array_key_exists($field, $input) ? $input[$field] : $current[$field];
        }
        $hours = $this->hours($merged, $errors);
        $notes = $this->text($merged['notes'], 255, 'notes', $errors, false, 'Notes');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $data = $hours + ['notes' => $notes];
        $this->model->updateNorm($id, $data + ['updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $id, $this->presentNorm($current), $data, 'Workload norm updated');

        return $this->presentNorm($this->requireNorm($actor, $id));
    }

    public function deleteNorm(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertAdmin($actor);
        $current = $this->requireNorm($actor, $id);
        $this->model->deleteNorm($id);
        $this->log($actor, 'DELETE', $id, $this->presentNorm($current), [], 'Workload norm deleted');

        return ['id' => $id, 'deleted' => true];
    }

    private function hours(array $input, array &$errors): array
    {
        $max = $this->decimal($input['max_hours'] ?? null, 1, 99, 'max_hours', $errors, false, 'Maximum hours');
        $min = $this->decimal($input['min_hours'] ?? null, 1, 99, 'min_hours', $errors, true, 'Minimum hours');
        if ($max !== null && self::scaled($max, 1) === 0) {
            $errors['max_hours'] = 'Maximum hours must be more than 0.';
        }
        if ($max !== null && $min !== null && self::scaled($min, 1) > self::scaled($max, 1)) {
            $errors['min_hours'] = 'Minimum hours cannot be more than maximum hours.';
        }

        return ['min_hours' => $min, 'max_hours' => $max];
    }

    // --------------------------------------------------------- faculty load

    /**
     * Weekly teaching hours per teacher from the timetable (a combined period
     * — the same day and time in several classes — counts once), against the
     * staff member's own norm or else their designation's (E4-Q5).
     * {programme_id?} Staff see the teachers of their programmes' classes.
     */
    public function facultyLoad(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $units = $this->unitScope($actor);
        $programmeId = $this->positiveInt($filters['programme_id'] ?? null);
        $map = [];
        foreach ($this->model->classMap($actor['branch_id']) as $m) {
            $map[(int) $m['class_id']] = $m;
        }
        $scoped = $units !== null || $programmeId !== null;
        $teachers = [];
        $all = $this->model->timetablePeriods($actor['branch_id']);
        foreach ($all as $p) {
            $m = $map[(int) $p['class_id']] ?? null;
            if ($scoped && ($m === null || ($units !== null && !in_array((int) $m['org_unit_id'], $units, true)) || ($programmeId !== null && (int) $m['programme_id'] !== $programmeId))) {
                continue;
            }
            if ((int) ($p['teacher_id'] ?? 0) > 0) {
                $teachers[(int) $p['teacher_id']] = true;
            }
        }
        $norms = ['staff' => [], 'designation' => []];
        foreach ($this->model->norms($actor['branch_id']) as $n) {
            if ($n['staff_id'] !== null) {
                $norms['staff'][(int) $n['staff_id']] = $n;
                if (!$scoped) {
                    $teachers[(int) $n['staff_id']] = true;
                }
            } else {
                $norms['designation'][(int) $n['designation_id']] = $n;
            }
        }
        $load = [];
        foreach ($all as $p) {
            $tid = (int) ($p['teacher_id'] ?? 0);
            if (!isset($teachers[$tid])) {
                continue;
            }
            $load[$tid] ??= ['slots' => [], 'classes' => []];
            $load[$tid]['slots'][$p['day_name'] . '|' . $p['time_from'] . '|' . $p['time_to']] = [(string) $p['time_from'], (string) $p['time_to']];
            $load[$tid]['classes'][$p['class_name'] . ($p['section_name'] !== null ? ' ' . $p['section_name'] : '')] = true;
        }
        $rows = [];
        foreach ($this->model->staffWithDesignation($actor['branch_id'], array_keys($teachers)) as $s) {
            $sid = (int) $s['id'];
            $minutes = 0;
            foreach ($load[$sid]['slots'] ?? [] as [$from, $to]) {
                $minutes += max(0, intdiv(strtotime('1970-01-01 ' . $to . ' UTC') - strtotime('1970-01-01 ' . $from . ' UTC'), 60));
            }
            $tenths = intdiv($minutes + 3, 6);
            $norm = $norms['staff'][$sid] ?? ($s['designation_id'] !== null ? ($norms['designation'][(int) $s['designation_id']] ?? null) : null);
            $status = 'no_norm';
            if ($norm !== null) {
                $status = 'ok';
                if ($tenths > self::scaled((string) $norm['max_hours'], 1)) {
                    $status = 'over';
                } elseif ($norm['min_hours'] !== null && $tenths < self::scaled((string) $norm['min_hours'], 1)) {
                    $status = 'under';
                }
            }
            $rows[] = [
                'staff_id' => $sid, 'name' => trim($s['name'] . ' ' . $s['surname']), 'employee_id' => $s['employee_id'],
                'designation_id' => $s['designation_id'] === null ? null : (int) $s['designation_id'], 'designation_name' => $s['designation_name'],
                'periods' => count($load[$sid]['slots'] ?? []), 'weekly_hours' => self::unscale($tenths, 1),
                'classes' => array_keys($load[$sid]['classes'] ?? []),
                'norm' => $norm === null ? null : ['applies_to' => $norm['staff_id'] === null ? 'designation' : 'staff', 'min_hours' => $norm['min_hours'], 'max_hours' => $norm['max_hours']],
                'status' => $status,
            ];
        }
        usort($rows, static fn ($a, $b) => [$a['status'] === 'ok', $a['name']] <=> [$b['status'] === 'ok', $b['name']]);
        $summary = ['teachers' => count($rows)];
        foreach (['over', 'under', 'ok', 'no_norm'] as $s) {
            $summary[$s] = count(array_filter($rows, static fn ($r) => $r['status'] === $s));
        }

        return ['summary' => $summary, 'rows' => $rows];
    }
}
