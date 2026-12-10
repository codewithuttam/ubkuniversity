<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityStudentService.php';
require_once APPPATH . 'libraries/university/UniversityRegistrationService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University student records API (module U3): enrolment, number series,
 * ABC / APAAR IDs, status changes and the next-registration preview.
 * Routes: application/config/routes.php (api/university/...).
 * Docs: docs/api/university-module/students.md.
 * Administrator: everything. Staff: students of programmes in their scope;
 * status changes, number series and removing an enrolment are
 * administrator only (service). Needs tenant migration 20261206_007.
 */
class Students extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_students';
    private ?UniversityStudentService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityStudentModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/student-options */
    public function options()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->options($actor), 'Student options.', self::CONTEXT);
    }

    /** GET | PUT api/university/student-number-series */
    public function numberSeries()
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveNumberSeries($actor, $this->body()), 'Enrolment number pattern saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->numberSeries($actor), 'Enrolment number pattern.', self::CONTEXT);
    }

    /** GET api/university/students?programme_id=&scheme_id=&batch_academy_year_id=&status=&current_semester_no=&entry_type=&q=&limit=&offset= | POST (enrol) */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->enrol($actor, $this->body()), 'Student enrolled.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->students($actor, $this->query(['programme_id', 'scheme_id', 'batch_academy_year_id', 'status', 'current_semester_no', 'entry_type', 'q', 'limit', 'offset'])), 'Students.', self::CONTEXT);
    }

    /** GET api/university/students/not-enrolled?academy_year_id=&class_id= */
    public function notEnrolled()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->notEnrolled($actor, $this->query(['academy_year_id', 'class_id'])), 'Students not yet enrolled.', self::CONTEXT);
    }

    /** POST api/university/students/enrol-bulk */
    public function enrolBulk()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->enrolBulk($actor, $this->body()), 'Bulk enrolment finished.', self::CONTEXT);
    }

    /** GET | PUT | DELETE api/university/students/{id} */
    public function student(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateStudent($actor, (int) $id, $this->body()), 'Student record updated.', self::CONTEXT);

            return;
        }
        if ($method === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->unenrol($actor, (int) $id), 'Enrolment removed.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->studentDetail($actor, (int) $id), 'Student.', self::CONTEXT);
    }

    /** POST api/university/students/{id}/status */
    public function status(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->changeStatus($actor, (int) $id, $this->body()), 'Student status changed.', self::CONTEXT);
    }

    /** GET api/university/students/{id}/eligibility?academy_year_id=&term=&repeat= */
    public function eligibility(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $registration = new UniversityRegistrationService($this->UniversityStudentModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback());

            return $registration->eligibility($actor, (int) $id, $this->query(['academy_year_id', 'term', 'repeat']));
        }, 'Next registration.', self::CONTEXT);
    }

    private function query(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->input->get($key, true);
        }

        return $out;
    }

    private function service(): UniversityStudentService
    {
        if ($this->service === null) {
            $this->service = new UniversityStudentService($this->UniversityStudentModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback());
        }

        return $this->service;
    }
}
