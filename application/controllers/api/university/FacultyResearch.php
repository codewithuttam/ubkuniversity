<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFacultyAppraisalService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U11a research outputs, appraisal proformas and annual appraisals (M4 uni_fac_appraisal).
 * Routes: api/university/research-outputs*, my-research-outputs, appraisal-forms*, appraisals*, my-appraisals.
 * Docs: docs/api/university-module/faculty-career.md. Needs tenant migration 20261210_022.
 */
class FacultyResearch extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_faculty_research';
    private ?UniversityFacultyAppraisalService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFacultyModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/research-outputs?staff_id=&status=&output_kind=&from=&to= | POST */
    public function outputs()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createOutput($actor, $this->body()), 'Research output added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->outputs($actor, $this->outputFilters()), 'Research outputs.', self::CONTEXT);
    }

    /** GET api/university/my-research-outputs */
    public function myOutputs()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->outputs($actor, $this->outputFilters(), true), 'My research outputs.', self::CONTEXT);
    }

    /** GET | PUT | DELETE api/university/research-outputs/{id} */
    public function output(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateOutput($actor, (int) $id, $this->body()), 'Research output saved.', self::CONTEXT);
        } elseif ($method === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteOutput($actor, (int) $id), 'Research output deleted.', self::CONTEXT);
        } else {
            $this->handle('GET', fn (array $actor) => $this->service()->output($actor, (int) $id), 'Research output.', self::CONTEXT);
        }
    }

    /** POST api/university/research-outputs/{id}/(submit|verify) */
    public function outputAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'submit' ? $this->service()->submitOutput($actor, (int) $id) : $this->service()->verifyOutput($actor, (int) $id, $this->body()),
            $action === 'submit' ? 'Research output sent for verification.' : 'Research output decided.', self::CONTEXT);
    }

    /** GET | POST api/university/appraisal-forms */
    public function forms()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createForm($actor, $this->body()), 'Proforma drafted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->forms($actor), 'Appraisal proformas.', self::CONTEXT);
    }

    /** POST api/university/appraisal-forms/sample */
    public function sampleForm()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->sampleForm($actor), 'UGC 2018 proforma drafted. The IQAC checks it before activating.', self::CONTEXT);
    }

    /** GET | PUT api/university/appraisal-forms/{id} */
    public function form(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateForm($actor, (int) $id, $this->body()), 'Proforma saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->form($actor, (int) $id), 'Appraisal proforma.', self::CONTEXT);
    }

    /** POST api/university/appraisal-forms/{id}/(activate|new-version) */
    public function formAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'activate' ? $this->service()->activateForm($actor, (int) $id) : $this->service()->newVersion($actor, (int) $id),
            $action === 'activate' ? 'Proforma activated.' : 'New draft version made.', self::CONTEXT);
    }

    /** GET api/university/appraisals?staff_id=&academic_year=&status= | POST (open a year) */
    public function appraisals()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->open($actor, $this->body()), 'Appraisal opened.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->appraisals($actor, $this->appraisalFilters()), 'Appraisals.', self::CONTEXT);
    }

    /** GET api/university/my-appraisals */
    public function myAppraisals()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->appraisals($actor, $this->appraisalFilters(), true), 'My appraisals.', self::CONTEXT);
    }

    /** GET api/university/appraisals/{id} */
    public function appraisal(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->appraisal($actor, (int) $id), 'Appraisal.', self::CONTEXT);
    }

    /** PUT api/university/appraisals/{id}/scores (self-appraisal) */
    public function scores(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveScores($actor, (int) $id, $this->body()), 'Self-appraisal saved.', self::CONTEXT);
    }

    /** POST api/university/appraisals/{id}/submit */
    public function submit(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->submit($actor, (int) $id), 'Appraisal sent for approval.', self::CONTEXT);
    }

    /** PUT api/university/appraisals/{id}/review */
    public function review(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->review($actor, (int) $id, $this->body()), 'Review saved.', self::CONTEXT);
    }

    private function outputFilters(): array
    {
        $filters = [];
        foreach (['staff_id', 'status', 'output_kind', 'from', 'to'] as $k) {
            $filters[$k] = $this->input->get($k, true);
        }

        return $filters;
    }

    private function appraisalFilters(): array
    {
        return ['staff_id' => $this->input->get('staff_id', true), 'academic_year' => $this->input->get('academic_year', true), 'status' => $this->input->get('status', true)];
    }

    private function service(): UniversityFacultyAppraisalService
    {
        return $this->service ??= new UniversityFacultyAppraisalService($this->UniversityFacultyModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(),
            $this->buildWorkflowService());
    }
}
