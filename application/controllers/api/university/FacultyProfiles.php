<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFacultyProfileService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U11a profiles, qualifications, nominees, documents and the service book (with PDF); a staff member's own profile and service book.
 * Routes: api/university/fac-profiles*, service-book/*, my-fac-profile, my-service-book.
 * Docs: docs/api/university-module/faculty-career.md. Needs tenant migration 20261210_022.
 */
class FacultyProfiles extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_faculty_profiles';
    private ?UniversityFacultyProfileService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFacultyModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/fac-profiles?cadre=&employment_type=&status=&org_unit_id=&level_id=&q= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->create($actor, $this->body()), 'Faculty profile created.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['cadre', 'employment_type', 'status', 'org_unit_id', 'level_id', 'q'] as $k) {
            $filters[$k] = $this->input->get($k, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->profiles($actor, $filters), 'Faculty profiles.', self::CONTEXT);
    }

    /** GET api/university/fac-profiles/missing?all=1 */
    public function missing()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->missing($actor, ['all' => $this->input->get('all', true)]), 'Staff without a profile.', self::CONTEXT);
    }

    /** GET | PUT api/university/fac-profiles/{staff id} */
    public function profile(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->update($actor, (int) $id, $this->body()), 'Faculty profile saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->profile($actor, (int) $id), 'Faculty profile.', self::CONTEXT);
    }

    /** POST api/university/fac-profiles/{staff id}/qualifications */
    public function qualifications(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->addQualification($actor, (int) $id, $this->body()), 'Qualification added.', self::CONTEXT);
    }

    /** DELETE api/university/fac-profiles/{staff id}/qualifications/{id} */
    public function qualification(string $id, string $qid)
    {
        $this->handle('DELETE', fn (array $actor) => $this->service()->deleteQualification($actor, (int) $id, (int) $qid), 'Qualification removed.', self::CONTEXT);
    }

    /** POST api/university/fac-profiles/{staff id}/qualifications/{id}/verify */
    public function verifyQualification(string $id, string $qid)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->verifyQualification($actor, (int) $id, (int) $qid), 'Qualification verified.', self::CONTEXT);
    }

    /** PUT api/university/fac-profiles/{staff id}/nominees */
    public function nominees(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveNominees($actor, (int) $id, $this->body()), 'Nominees saved.', self::CONTEXT);
    }

    /** POST api/university/fac-profiles/{staff id}/documents (multipart: file, kind, title) */
    public function documents(string $id)
    {
        $input = ['kind' => $this->input->post('kind', true), 'title' => $this->input->post('title', true)];
        $this->handle('POST', fn (array $actor) => $this->service()->uploadDocument($actor, (int) $id, $input, $this->uploadedFile()), 'Document uploaded.', self::CONTEXT);
    }

    /** GET api/university/fac-profiles/{staff id}/documents/{id} -> the file */
    public function document(string $id, string $docId)
    {
        $this->handle('GET', function (array $actor) use ($id, $docId) {
            $file = $this->service()->downloadDocument($actor, (int) $id, (int) $docId);
            $this->sendFile($file['content'], $file['name'], $file['mime']);
        }, '', self::CONTEXT);
    }

    /** GET | POST api/university/service-book/{staff id} */
    public function book(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->addEntry($actor, (int) $id, $this->body()), 'Service book entry added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->serviceBook($actor, (int) $id), 'Service book.', self::CONTEXT);
    }

    /** GET api/university/service-book/{staff id}/pdf -> application/pdf */
    public function pdf(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $file = $this->service()->serviceBookPdf($actor, (int) $id);
            $this->sendFile($file['pdf'], $file['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** GET | PUT api/university/my-fac-profile (PUT: research IDs only) */
    public function mine()
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateMyIds($actor, $this->body()), 'Research IDs saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->myProfile($actor), 'My faculty profile.', self::CONTEXT);
    }

    /** GET api/university/my-service-book */
    public function myBook()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->myServiceBook($actor), 'My service book.', self::CONTEXT);
    }

    private function service(): UniversityFacultyProfileService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $pdf = new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/unifac')));
            $this->service = new UniversityFacultyProfileService($this->UniversityFacultyModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(),
                null, null, FCPATH . 'secure/unifac/', $pdf);
        }

        return $this->service;
    }
}
