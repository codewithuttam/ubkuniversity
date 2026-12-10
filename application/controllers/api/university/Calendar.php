<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityCalendarService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * Academic calendar, timetable check, workload norms and faculty load API
 * (module U4, E4-Q1..Q5).
 * Routes: application/config/routes.php (api/university/...).
 * Docs: docs/api/university-module/calendar-attendance.md.
 * Administrator: everything. Staff: published calendars, events, the merged
 * calendar, norms, and the timetable check / faculty load of programmes in
 * their scope; changes are administrator only (service).
 * Needs tenant migration 20261206_008.
 */
class Calendar extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_calendar';
    private ?UniversityCalendarService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityCalendarModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/term-calendars?academy_year_id=&term=&programme_id=&status= | POST */
    public function calendars()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createCalendar($actor, $this->body()), 'Term calendar created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->calendars($actor, $this->query(['academy_year_id', 'term', 'programme_id', 'status'])), 'Term calendars.', self::CONTEXT);
    }

    /** GET | PUT | DELETE api/university/term-calendars/{id} */
    public function calendar(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateCalendar($actor, (int) $id, $this->body()), 'Term calendar updated.', self::CONTEXT);

            return;
        }
        if ($method === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteCalendar($actor, (int) $id), 'Term calendar deleted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->calendarDetail($actor, (int) $id), 'Term calendar.', self::CONTEXT);
    }

    /** POST api/university/term-calendars/{id}/publish */
    public function publish(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->publishCalendar($actor, (int) $id), 'Term calendar published.', self::CONTEXT);
    }

    /** GET api/university/calendar-events?academy_year_id=&term=&programme_id=&event_type= | POST */
    public function events()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createEvent($actor, $this->body()), 'Calendar event created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->events($actor, $this->query(['academy_year_id', 'term', 'programme_id', 'event_type'])), 'Calendar events.', self::CONTEXT);
    }

    /** PUT | DELETE api/university/calendar-events/{id} */
    public function event(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteEvent($actor, (int) $id), 'Calendar event deleted.', self::CONTEXT);

            return;
        }
        $this->handle('PUT', fn (array $actor) => $this->service()->updateEvent($actor, (int) $id, $this->body()), 'Calendar event updated.', self::CONTEXT);
    }

    /** GET api/university/calendar?academy_year_id=&term=&programme_id= */
    public function merged()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->calendar($actor, $this->query(['academy_year_id', 'term', 'programme_id'])), 'Academic calendar.', self::CONTEXT);
    }

    /** GET api/university/timetable-check?academy_year_id=&term=&programme_id= */
    public function timetableCheck()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->timetableCheck($actor, $this->query(['academy_year_id', 'term', 'programme_id'])), 'Timetable check.', self::CONTEXT);
    }

    /** GET api/university/workload-norms | POST */
    public function norms()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createNorm($actor, $this->body()), 'Workload norm created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->norms($actor), 'Workload norms.', self::CONTEXT);
    }

    /** PUT | DELETE api/university/workload-norms/{id} */
    public function norm(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteNorm($actor, (int) $id), 'Workload norm deleted.', self::CONTEXT);

            return;
        }
        $this->handle('PUT', fn (array $actor) => $this->service()->updateNorm($actor, (int) $id, $this->body()), 'Workload norm updated.', self::CONTEXT);
    }

    /** GET api/university/faculty-load?programme_id= */
    public function facultyLoad()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->facultyLoad($actor, $this->query(['programme_id'])), 'Faculty load.', self::CONTEXT);
    }

    private function query(array $keys): array
    {
        $filters = [];
        foreach ($keys as $key) {
            $filters[$key] = $this->input->get($key, true);
        }

        return $filters;
    }

    private function service(): UniversityCalendarService
    {
        if ($this->service === null) {
            $this->service = new UniversityCalendarService($this->UniversityCalendarModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback());
        }

        return $this->service;
    }
}
