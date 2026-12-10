<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityExamPaperService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * Examiners, appointments and question-paper sets API (module U5b, E5b-Q1..Q3).
 * Routes: application/config/routes.php (api/university/examiners, exam-sessions/{id}/appointments,
 * exam-sessions/{id}/papers/{paperId}/question-sets ...).
 * Docs: docs/api/university-module/exam-marks.md.
 * Exam office: everything. Paper setters / moderators: their own sets. Chief
 * superintendent: download of a released set. Needs tenant migration 20261208_010.
 */
class ExamPapers extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_exam_papers';
    private ?UniversityExamPaperService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityExamMarksModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/examiners?status=&external=&q= | POST */
    public function examiners()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveExaminer($actor, null, $this->body()), 'Examiner saved.', self::CONTEXT);

            return;
        }
        $filters = $this->query(['status', 'external', 'q']);
        $this->handle('GET', fn (array $actor) => $this->service()->examiners($actor, $filters), 'Examiners.', self::CONTEXT);
    }

    /** PUT api/university/examiners/{id} */
    public function examiner(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveExaminer($actor, (int) $id, $this->body()), 'Examiner saved.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/appointments?paper_id=&role= | POST */
    public function appointments(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->appoint($actor, (int) $id, $this->body()), 'Examiner appointed.', self::CONTEXT);

            return;
        }
        $filters = $this->query(['paper_id', 'role']);
        $this->handle('GET', fn (array $actor) => $this->service()->appointments($actor, (int) $id, $filters), 'Appointments.', self::CONTEXT);
    }

    /** PUT | DELETE api/university/exam-sessions/{id}/appointments/{appointmentId} */
    public function appointment(string $id, string $appointmentId)
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteAppointment($actor, (int) $id, (int) $appointmentId), 'Appointment removed.', self::CONTEXT);

            return;
        }
        $this->handle('PUT', fn (array $actor) => $this->service()->updateAppointment($actor, (int) $id, (int) $appointmentId, $this->body()), 'Appointment updated.', self::CONTEXT);
    }

    /** GET api/university/my-exam-appointments */
    public function myAppointments()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->myAppointments($actor), 'My examiner appointments.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/examiner-remuneration?format=csv */
    public function remuneration(string $id)
    {
        $filters = $this->query(['format']);
        $this->handle('GET', fn (array $actor) => $this->service()->remuneration($actor, (int) $id, $filters), 'Examiner remuneration.', self::CONTEXT);
    }

    /**
     * GET api/university/exam-sessions/{id}/papers/{paperId}/question-sets
     * POST (multipart: file, set_code, appointment_id?) uploads a set (PDF).
     */
    public function sets(string $id, string $paperId)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', function (array $actor) use ($id, $paperId) {
                $input = ['set_code' => $this->input->post('set_code', true), 'appointment_id' => $this->input->post('appointment_id', true)];

                return $this->service()->uploadSet($actor, (int) $id, (int) $paperId, $input, $this->uploadedFile());
            }, 'Question-paper set uploaded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->questionSets($actor, (int) $id, (int) $paperId), 'Question-paper sets.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/papers/{paperId}/question-sets/choose {random|set_id} */
    public function choose(string $id, string $paperId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->chooseSet($actor, (int) $id, (int) $paperId, $this->body()), 'Question-paper set chosen.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/papers/{paperId}/question-sets/release */
    public function release(string $id, string $paperId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->releaseSet($actor, (int) $id, (int) $paperId), 'Question paper released.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/question-sets/{setId}/moderate {action, notes, appointment_id?} */
    public function moderate(string $id, string $setId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->moderateSet($actor, (int) $id, (int) $setId, $this->body()), 'Question-paper set moderated.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/question-sets/{setId}/download -> application/pdf */
    public function download(string $id, string $setId)
    {
        $this->handle('GET', function (array $actor) use ($id, $setId) {
            $file = $this->service()->downloadSet($actor, (int) $id, (int) $setId);
            $this->sendFile($file['content'], $file['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/question-sets/{setId}/log */
    public function log(string $id, string $setId)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->setLog($actor, (int) $id, (int) $setId), 'Question-paper access log.', self::CONTEXT);
    }

    private function query(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->input->get($key, true);
        }

        return $out;
    }

    private function service(): UniversityExamPaperService
    {
        if ($this->service === null) {
            $this->service = new UniversityExamPaperService(
                $this->UniversityExamMarksModel,
                new UniversityScopeService($this->UniversityScopeModel),
                $this->examVault(),
                $this->auditCallback()
            );
        }

        return $this->service;
    }
}
