<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityAttendanceService.php';
require_once APPPATH . 'libraries/university/UniversityRegistrationService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * Attendance per course registration, shortage list, condonation, freeze and
 * the elective lecture-list rebuild API (module U4, E4-Q4, Q6..Q8).
 * Routes: application/config/routes.php (api/university/...).
 * Docs: docs/api/university-module/calendar-attendance.md.
 * Administrator: everything. Staff: students of programmes in their scope;
 * freezing, reopening and the rebuild are administrator only (service).
 * Needs tenant migration 20261206_008.
 */
class CourseAttendance extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_attendance';
    private ?UniversityAttendanceService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityAttendanceModel');
        $this->load->model('UniversityStudentModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
        $this->load->helper('institution');
    }

    /** GET api/university/attendance?semester_registration_id= | ?student_academic_id=&academy_year_id=&term= */
    public function index()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->attendance($actor, $this->query(['semester_registration_id', 'student_academic_id', 'academy_year_id', 'term'])), 'Attendance.', self::CONTEXT);
    }

    /** GET api/university/attendance/shortage?academy_year_id=&term=&programme_id=&semester_no=&class_id=&section_id=&course_id=&result=&format=csv */
    public function shortage()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->shortage($actor, $this->query(['academy_year_id', 'term', 'programme_id', 'semester_no', 'class_id', 'section_id', 'course_id', 'result', 'format'])), 'Attendance shortage.', self::CONTEXT);
    }

    /** GET api/university/attendance-condonations?status=&semester_registration_id=&student_academic_id=&academy_year_id=&term=&programme_id= | POST */
    public function condonations()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createCondonation($actor, $this->body()), 'Condonation request created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->condonations($actor, $this->query(['status', 'semester_registration_id', 'student_academic_id', 'academy_year_id', 'term', 'programme_id'])), 'Condonation requests.', self::CONTEXT);
    }

    /** GET | PUT | DELETE api/university/attendance-condonations/{id} */
    public function condonation(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateCondonation($actor, (int) $id, $this->body()), 'Condonation request updated.', self::CONTEXT);

            return;
        }
        if ($method === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteCondonation($actor, (int) $id), 'Condonation request deleted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->condonationDetail($actor, (int) $id), 'Condonation request.', self::CONTEXT);
    }

    /** POST api/university/attendance-condonations/{id}/submit */
    public function submitCondonation(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->submitCondonation($actor, (int) $id), 'Condonation request submitted for approval.', self::CONTEXT);
    }

    /** GET api/university/attendance-freezes?academy_year_id=&term=&programme_id=&semester_no=&status= | POST */
    public function freezes()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->freeze($actor, $this->body()), 'Attendance frozen.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->freezes($actor, $this->query(['academy_year_id', 'term', 'programme_id', 'semester_no', 'status'])), 'Attendance freezes.', self::CONTEXT);
    }

    /** GET api/university/attendance-freezes/{id} */
    public function freeze(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->freezeDetail($actor, (int) $id), 'Attendance freeze.', self::CONTEXT);
    }

    /** POST api/university/attendance-freezes/{id}/reopen */
    public function reopen(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->reopenFreeze($actor, (int) $id, $this->body()), 'Attendance freeze reopened.', self::CONTEXT);
    }

    /** POST api/university/elective-lists/rebuild */
    public function rebuildElectives()
    {
        $this->handle('POST', function (array $actor) {
            $registrations = new UniversityRegistrationService($this->UniversityStudentModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback());

            return $registrations->rebuildElectiveLists($actor, $this->body());
        }, 'Elective lecture lists rebuilt.', self::CONTEXT);
    }

    private function query(array $keys): array
    {
        $filters = [];
        foreach ($keys as $key) {
            $filters[$key] = $this->input->get($key, true);
        }

        return $filters;
    }

    private function service(): UniversityAttendanceService
    {
        if ($this->service === null) {
            $this->config->load('subject_attendance', true);
            $statuses = (array) ($this->config->item('subject_attendance')['statuses'] ?? []);
            $this->service = new UniversityAttendanceService(
                $this->UniversityAttendanceModel,
                new UniversityScopeService($this->UniversityScopeModel),
                $this->buildWorkflowService(),
                $statuses,
                static fn (int $branchId, string $key): ?string => institution_feature($branchId, $key),
                $this->auditCallback()
            );
        }

        return $this->service;
    }
}
