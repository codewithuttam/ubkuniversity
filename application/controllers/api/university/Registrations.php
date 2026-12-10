<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityRegistrationService.php';
require_once APPPATH . 'libraries/university/UniversityFeeDemandService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * Semester and course registration API (module U3).
 * Routes: application/config/routes.php (api/university/...).
 * Docs: docs/api/university-module/students.md.
 * Administrator: everything. Staff: students of programmes in their scope;
 * overrides, dropping a fixed course and cancelling are administrator only
 * (service). Needs tenant migration 20261206_007.
 */
class Registrations extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_registrations';
    private ?UniversityRegistrationService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityStudentModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/semester-registrations?academy_year_id=&term=&class_id=&section_id=&programme_id=&status=&fee_status=&semester_no=&student_academic_id=&limit=&offset= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->register($actor, $this->body()), 'Student registered.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['academy_year_id', 'term', 'class_id', 'section_id', 'programme_id', 'status', 'fee_status', 'semester_no', 'student_academic_id', 'limit', 'offset'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->registrations($actor, $filters), 'Semester registrations.', self::CONTEXT);
    }

    /** POST api/university/semester-registrations/bulk */
    public function bulk()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->registerBulk($actor, $this->body()), 'Bulk registration finished.', self::CONTEXT);
    }

    /** POST api/university/semester-registrations/fees */
    public function fees()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->setFees($actor, $this->body()), 'Fee status saved.', self::CONTEXT);
    }

    /** GET | PUT api/university/semester-registrations/{id} (PUT changes the section) */
    public function registration(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->changeSection($actor, (int) $id, $this->body()), 'Section changed.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->registrationDetail($actor, (int) $id), 'Semester registration.', self::CONTEXT);
    }

    /** POST api/university/semester-registrations/{id}/cancel */
    public function cancel(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->cancel($actor, (int) $id, $this->body()), 'Registration cancelled.', self::CONTEXT);
    }

    /** POST api/university/semester-registrations/{id}/courses */
    public function courses(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->addCourses($actor, (int) $id, $this->body()), 'Courses added.', self::CONTEXT);
    }

    /** POST api/university/semester-registrations/{id}/courses/{courseRegistrationId}/drop */
    public function dropCourse(string $id, string $courseRegistrationId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->dropCourse($actor, (int) $id, (int) $courseRegistrationId, $this->body()), 'Course dropped.', self::CONTEXT);
    }

    private function service(): UniversityRegistrationService
    {
        if ($this->service === null) {
            // U7: demands are raised and fee status follows them once student finance is live.
            $this->load->model('UniversityFeeModel');
            $this->service = (new UniversityRegistrationService($this->UniversityStudentModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback()))
                ->withFees(new UniversityFeeDemandService($this->UniversityFeeModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(), $this->voucherPoster()));
        }

        return $this->service;
    }
}
