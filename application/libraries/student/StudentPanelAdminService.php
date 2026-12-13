<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/StudentPanelException.php';
require_once __DIR__ . '/StudentPanelService.php';

/**
 * Staff writes behind the student panel: events, scholarship openings, mess
 * menus and admit card holds. $user = {id, type: admin|staff, branch_id, session_id}.
 */
class StudentPanelAdminService
{
    private StudentPanelModel $model;
    private CI_DB_query_builder $db;

    public function __construct(StudentPanelModel $model, CI_DB_query_builder $db)
    {
        $this->model = $model;
        $this->db = $db;
    }

    // ==================================================================
    // Events
    // ==================================================================

    /**
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function events(array $user, array $filters, int $offset, int $limit): array
    {
        if (!empty($filters['status']) && !in_array($filters['status'], ['draft', 'published', 'cancelled'], true)) {
            throw StudentPanelException::invalid('status must be draft, published or cancelled.');
        }
        if (!empty($filters['when']) && !in_array($filters['when'], ['upcoming', 'past'], true)) {
            throw StudentPanelException::invalid('when must be upcoming or past.');
        }
        $result = $this->model->staffEvents($user['branch_id'], $filters, $offset, $limit);

        return ['rows' => array_map(fn (array $e): array => $this->presentEvent($e), $result['rows']), 'total' => $result['total']];
    }

    /**
     * @return array<string,mixed>
     */
    public function event(array $user, int $id): array
    {
        $event = $this->model->event($user['branch_id'], $id);
        if ($event === null) {
            throw StudentPanelException::notFound();
        }
        $out = $this->presentEvent($event);
        $out['registrations'] = $this->model->eventRegistrations($user['branch_id'], $id);

        return $out;
    }

    /**
     * Creates (no id) or updates an event.
     *
     * @param array<string,mixed> $in
     * @return array<string,mixed>
     */
    public function saveEvent(array $user, array $in): array
    {
        $id = isset($in['id']) ? $this->id($in['id'], 'id') : null;
        $existing = $id !== null ? $this->model->event($user['branch_id'], $id) : null;
        if ($id !== null && $existing === null) {
            throw StudentPanelException::notFound();
        }

        $start = $this->date($in['start_date'] ?? null, 'start_date', true);
        $end = $this->date($in['end_date'] ?? null, 'end_date', false) ?? $start;
        if ($end < $start) {
            throw StudentPanelException::invalid('end_date cannot be before start_date.');
        }
        $startTime = $this->time($in['start_time'] ?? null, 'start_time');
        $endTime = $this->time($in['end_time'] ?? null, 'end_time');
        if ($startTime !== null && $endTime !== null && $start === $end && $endTime < $startTime) {
            throw StudentPanelException::invalid('end_time cannot be before start_time on a one-day event.');
        }
        $lastDate = $this->date($in['last_date'] ?? null, 'last_date', false);
        if ($lastDate !== null && $lastDate > $end) {
            throw StudentPanelException::invalid('last_date cannot be after the event ends.');
        }
        $maxSeats = null;
        if (($in['max_seats'] ?? null) !== null) {
            $maxSeats = $this->id($in['max_seats'], 'max_seats');
            if ($existing !== null && $maxSeats < (int) $existing['joined_count']) {
                throw StudentPanelException::invalid(sprintf('max_seats cannot be lower than the %d students already registered.', (int) $existing['joined_count']));
            }
        }
        $status = $in['status'] ?? 'published';
        if (!in_array($status, ['draft', 'published', 'cancelled'], true)) {
            throw StudentPanelException::invalid('status must be draft, published or cancelled.');
        }
        if (isset($in['registration_open']) && !is_bool($in['registration_open'])) {
            throw StudentPanelException::invalid('registration_open must be true or false.');
        }

        $row = [
            'title'             => $this->text($in['title'] ?? null, 'title', true, 200),
            'category'          => $this->text($in['category'] ?? null, 'category', false, 60),
            'description'       => $this->text($in['description'] ?? null, 'description', false, 5000),
            'start_date'        => $start,
            'end_date'          => $end,
            'start_time'        => $startTime,
            'end_time'          => $endTime,
            'venue'             => $this->text($in['venue'] ?? null, 'venue', false, 200),
            'image'             => $this->text($in['image'] ?? null, 'image', false, 255),
            'class_ids'         => $this->classIds($user['branch_id'], $in['class_ids'] ?? null),
            'registration_open' => ($in['registration_open'] ?? false) === true ? 1 : 0,
            'last_date'         => $lastDate,
            'max_seats'         => $maxSeats,
            'status'            => $status,
        ];
        if ($id === null) {
            $id = $this->model->insertEvent($row + ['fk_branchID' => $user['branch_id'], 'created_by' => $user['id'], 'created_by_type' => $user['type']]);
        } else {
            $this->model->updateEvent($user['branch_id'], $id, $row);
        }

        return $this->event($user, $id);
    }

    public function cancelEvent(array $user, int $id): array
    {
        if ($this->model->event($user['branch_id'], $id) === null) {
            throw StudentPanelException::notFound();
        }
        $this->model->updateEvent($user['branch_id'], $id, ['status' => 'cancelled']);

        return $this->event($user, $id);
    }

    /**
     * @return array<string,mixed>
     */
    private function presentEvent(array $e): array
    {
        return [
            'id'                => (int) $e['id'],
            'title'             => $e['title'],
            'category'          => $e['category'],
            'description'       => $e['description'],
            'start_date'        => $e['start_date'],
            'end_date'          => $e['end_date'],
            'start_time'        => StudentPanelService::hhmm($e['start_time']),
            'end_time'          => StudentPanelService::hhmm($e['end_time']),
            'venue'             => $e['venue'],
            'image'             => $e['image'],
            'class_ids'         => $e['class_ids'] !== null ? array_map('intval', (array) json_decode((string) $e['class_ids'], true)) : null,
            'registration_open' => (int) $e['registration_open'] === 1,
            'last_date'         => $e['last_date'],
            'max_seats'         => $e['max_seats'] !== null ? (int) $e['max_seats'] : null,
            'registered_count'  => (int) $e['joined_count'],
            'status'            => $e['status'],
            'created_at'        => $e['created_at'],
            'updated_at'        => $e['updated_at'],
        ];
    }

    // ==================================================================
    // Scholarship openings
    // ==================================================================

    /**
     * @return list<array<string,mixed>>
     */
    public function openings(array $user, ?string $status): array
    {
        if ($status !== null && !in_array($status, ['open', 'closed'], true)) {
            throw StudentPanelException::invalid('status must be open or closed.');
        }

        return array_map(fn (array $o): array => $this->presentOpening($o), $this->model->staffOpenings($user['branch_id'], $status));
    }

    /**
     * @param array<string,mixed> $in
     * @return array<string,mixed>
     */
    public function saveOpening(array $user, array $in): array
    {
        $id = isset($in['id']) ? $this->id($in['id'], 'id') : null;
        if ($id !== null && $this->model->openingRow($user['branch_id'], $id) === null) {
            throw StudentPanelException::notFound();
        }
        $amount = $in['amount'] ?? null;
        if ($amount !== null && (!is_numeric($amount) || (float) $amount < 0 || (float) $amount > 9999999999)) {
            throw StudentPanelException::invalid('amount must be a positive number in rupees.');
        }
        $status = $in['status'] ?? 'open';
        if (!in_array($status, ['open', 'closed'], true)) {
            throw StudentPanelException::invalid('status must be open or closed.');
        }
        $scheme = ($in['uni_scheme_id'] ?? null) !== null ? $this->id($in['uni_scheme_id'], 'uni_scheme_id') : null;
        if ($scheme !== null && !$this->model->uniSchemeExists($user['branch_id'], $scheme)) {
            throw StudentPanelException::invalid('uni_scheme_id is not a scholarship scheme of this branch.');
        }
        $row = [
            'name'          => $this->text($in['name'] ?? null, 'name', true, 150),
            'description'   => $this->text($in['description'] ?? null, 'description', false, 1000),
            'eligibility'   => $this->text($in['eligibility'] ?? null, 'eligibility', false, 500),
            'amount'        => $amount !== null ? round((float) $amount, 2) : null,
            'last_date'     => $this->date($in['last_date'] ?? null, 'last_date', false),
            'class_ids'     => $this->classIds($user['branch_id'], $in['class_ids'] ?? null),
            'uni_scheme_id' => $scheme,
            'status'        => $status,
        ];
        if ($id === null) {
            $id = $this->model->insertOpening($row + ['fk_branchID' => $user['branch_id'], 'created_by' => $user['id'], 'created_by_type' => $user['type']]);
        } else {
            $this->model->updateOpening($user['branch_id'], $id, $row);
        }

        foreach ($this->model->staffOpenings($user['branch_id'], null) as $opening) {
            if ((int) $opening['id'] === $id) {
                return $this->presentOpening($opening);
            }
        }

        throw StudentPanelException::notFound();
    }

    /**
     * @return array<string,mixed>
     */
    private function presentOpening(array $o): array
    {
        return [
            'id'            => (int) $o['id'],
            'name'          => $o['name'],
            'description'   => $o['description'],
            'eligibility'   => $o['eligibility'],
            'amount'        => $o['amount'] !== null ? (float) $o['amount'] : null,
            'last_date'     => $o['last_date'],
            'class_ids'     => $o['class_ids'] !== null ? array_map('intval', (array) json_decode((string) $o['class_ids'], true)) : null,
            'uni_scheme_id' => $o['uni_scheme_id'] !== null ? (int) $o['uni_scheme_id'] : null,
            'status'        => $o['status'],
            'applications'  => (int) $o['applications'],
            'created_at'    => $o['created_at'],
        ];
    }

    // ==================================================================
    // Mess menu
    // ==================================================================

    /**
     * @return array{mess_id:?int,days:list<array<string,mixed>>}
     */
    public function menu(array $user, ?int $messId): array
    {
        if ($messId !== null && !$this->model->messExists($user['branch_id'], $messId)) {
            throw StudentPanelException::notFound();
        }
        $byDay = [];
        foreach ($this->model->menu($user['branch_id'], (int) $messId) as $row) {
            $byDay[(int) $row['weekday']][] = ['name' => $row['meal_name'], 'time' => StudentPanelService::hhmm($row['meal_time']), 'items' => array_values((array) json_decode((string) $row['items'], true))];
        }
        $days = [];
        for ($day = 1; $day <= 7; $day++) {
            $days[] = ['weekday' => $day, 'meals' => $byDay[$day] ?? []];
        }

        return ['mess_id' => $messId, 'days' => $days];
    }

    /**
     * Replaces the weekly menu of one mess (mess_id null = the general menu).
     *
     * @param array<string,mixed> $in {mess_id, days: [{weekday, meals: [{name, time?, items: []}]}]}
     */
    public function saveMenu(array $user, array $in): array
    {
        $messId = ($in['mess_id'] ?? null) !== null ? $this->id($in['mess_id'], 'mess_id') : null;
        if ($messId !== null && !$this->model->messExists($user['branch_id'], $messId)) {
            throw StudentPanelException::invalid('mess_id is not a mess of this branch.');
        }
        $days = $in['days'] ?? null;
        if (!is_array($days) || !array_is_list($days) || count($days) > 7) {
            throw StudentPanelException::invalid('days must be a list of up to 7 days.');
        }
        $rows = [];
        $seen = [];
        foreach ($days as $i => $day) {
            $weekday = is_array($day) ? ($day['weekday'] ?? null) : null;
            if (!is_int($weekday) || $weekday < 1 || $weekday > 7 || isset($seen[$weekday])) {
                throw StudentPanelException::invalid(sprintf('days[%d].weekday must be 1 (Monday) to 7 (Sunday), each day once.', $i));
            }
            $seen[$weekday] = true;
            $meals = $day['meals'] ?? [];
            if (!is_array($meals) || !array_is_list($meals) || count($meals) > 10) {
                throw StudentPanelException::invalid(sprintf('days[%d].meals must be a list of up to 10 meals.', $i));
            }
            $names = [];
            foreach ($meals as $j => $meal) {
                $field = sprintf('days[%d].meals[%d]', $i, $j);
                $name = $this->text(is_array($meal) ? ($meal['name'] ?? null) : null, $field . '.name', true, 60);
                if (isset($names[mb_strtolower($name)])) {
                    throw StudentPanelException::invalid($field . '.name repeats a meal of the same day.');
                }
                $names[mb_strtolower($name)] = true;
                $items = $meal['items'] ?? null;
                if (!is_array($items) || !array_is_list($items) || $items === [] || count($items) > 30) {
                    throw StudentPanelException::invalid($field . '.items must be a list of 1 to 30 item names.');
                }
                $clean = [];
                foreach ($items as $k => $item) {
                    $clean[] = $this->text($item, sprintf('%s.items[%d]', $field, $k), true, 100);
                }
                $rows[] = ['weekday' => $weekday, 'meal_name' => $name, 'meal_time' => $this->time($meal['time'] ?? null, $field . '.time'), 'items' => json_encode($clean, JSON_UNESCAPED_UNICODE), 'sort_order' => $j + 1, 'updated_by' => $user['id']];
            }
        }

        $this->db->trans_start();
        $this->model->replaceMenu($user['branch_id'], $messId, $rows);
        $this->db->trans_complete();
        if ($this->db->trans_status() === false) {
            throw new RuntimeException('Saving the mess menu failed.');
        }

        return $this->menu($user, $messId);
    }

    // ==================================================================
    // Admit card holds
    // ==================================================================

    /**
     * @return list<array<string,mixed>>
     */
    public function holds(array $user, int $examId): array
    {
        $this->exam($user, $examId);

        return $this->model->holds($user['branch_id'], $examId);
    }

    /**
     * @param array<string,mixed> $in {exam_id, student_ids, reason}
     */
    public function hold(array $user, array $in): array
    {
        $examId = $this->id($in['exam_id'] ?? null, 'exam_id');
        $this->exam($user, $examId);
        $students = $this->studentIds($user, $in['student_ids'] ?? null);
        $reason = $this->text($in['reason'] ?? null, 'reason', true, 255);
        $this->model->hold($user['branch_id'], $examId, $students, $reason, $user['id'], $user['type']);

        return $this->model->holds($user['branch_id'], $examId);
    }

    /**
     * @param array<string,mixed> $in {exam_id, student_ids}
     */
    public function release(array $user, array $in): array
    {
        $examId = $this->id($in['exam_id'] ?? null, 'exam_id');
        $this->exam($user, $examId);
        $this->model->release($user['branch_id'], $examId, $this->studentIds($user, $in['student_ids'] ?? null));

        return $this->model->holds($user['branch_id'], $examId);
    }

    private function exam(array $user, int $examId): void
    {
        if ($this->model->exam($user['branch_id'], $examId) === null) {
            throw StudentPanelException::notFound();
        }
    }

    /**
     * @return list<int>
     */
    private function studentIds(array $user, $ids): array
    {
        if (!is_array($ids) || !array_is_list($ids) || $ids === [] || count($ids) > 500 || array_filter($ids, static fn ($id) => !is_int($id) || $id <= 0) !== []) {
            throw StudentPanelException::invalid('student_ids must be a list of 1 to 500 student ids.');
        }
        $ids = array_values(array_unique($ids));
        $found = $this->model->branchStudents($user['branch_id'], $ids);
        if (count($found) !== count($ids)) {
            throw StudentPanelException::invalid('Some student_ids are not students of this branch: ' . implode(', ', array_diff($ids, $found)) . '.');
        }

        return $ids;
    }

    // ==================================================================
    // Validation helpers
    // ==================================================================

    private function classIds(int $branchId, $ids): ?string
    {
        if ($ids === null || $ids === []) {
            return null;
        }
        if (!is_array($ids) || !array_is_list($ids) || array_filter($ids, static fn ($id) => !is_int($id) || $id <= 0) !== []) {
            throw StudentPanelException::invalid('class_ids must be a list of class ids, or null for every class.');
        }
        $ids = array_values(array_unique($ids));
        if ($this->model->countClasses($branchId, $ids) !== count($ids)) {
            throw StudentPanelException::invalid('Some class_ids are not classes of this branch.');
        }

        return json_encode($ids);
    }

    private function id($value, string $field): int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }
        throw StudentPanelException::invalid($field . ' must be a positive whole number.');
    }

    private function text($value, string $field, bool $required, int $max): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            if ($required) {
                throw StudentPanelException::invalid($field . ' is required.');
            }

            return null;
        }
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw StudentPanelException::invalid($field . ' must be text.');
        }
        $value = trim(str_replace("\0", '', $value));
        if (mb_strlen($value) > $max) {
            throw StudentPanelException::invalid(sprintf('%s can be at most %d characters.', $field, $max));
        }

        return $value;
    }

    private function date($value, string $field, bool $required): ?string
    {
        if ($value === null || $value === '') {
            if ($required) {
                throw StudentPanelException::invalid($field . ' is required (YYYY-MM-DD).');
            }

            return null;
        }
        $date = is_string($value) ? DateTime::createFromFormat('!Y-m-d', $value) : false;
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw StudentPanelException::invalid($field . ' must be a date (YYYY-MM-DD).');
        }

        return $value;
    }

    private function time($value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
            throw StudentPanelException::invalid($field . ' must be a time (HH:MM, 24-hour).');
        }

        return $value . ':00';
    }
}
