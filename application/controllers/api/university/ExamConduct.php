<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityExamConductService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * Exam-day attendance and unfair-means cases API (module U5b, E5b-Q4..Q5).
 * Routes: application/config/routes.php (api/university/exam-sessions/{id}/attendance, ufm-cases ...).
 * Docs: docs/api/university-module/exam-marks.md.
 * Invigilators: the room sheet of their duty. Exam office: everything.
 * Needs tenant migration 20261208_010.
 */
class ExamConduct extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_exam_conduct';
    private ?UniversityExamConductService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityExamMarksModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/exam-sessions/{id}/attendance?slot_id=&room_id= | POST {slot_id, room_id, rows, reason?} */
    public function attendance(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->markAttendance($actor, (int) $id, $this->body()), 'Attendance saved.', self::CONTEXT);

            return;
        }
        $filters = $this->query(['slot_id', 'room_id']);
        $this->handle('GET', fn (array $actor) => $this->service()->roomSheet($actor, (int) $id, $filters), 'Room attendance sheet.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/attendance/lock {slot_id} */
    public function lock(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->lockAttendance($actor, (int) $id, $this->body()), 'Attendance locked.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/attendance-summary?slot_id= */
    public function summary(string $id)
    {
        $filters = $this->query(['slot_id']);
        $this->handle('GET', fn (array $actor) => $this->service()->attendanceSummary($actor, (int) $id, $filters), 'Attendance summary.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/ufm-cases?status=&paper_id= | POST */
    public function cases(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->reportCase($actor, (int) $id, $this->body()), 'Unfair-means case reported.', self::CONTEXT);

            return;
        }
        $filters = $this->query(['status', 'paper_id']);
        $this->handle('GET', fn (array $actor) => $this->service()->cases($actor, (int) $id, $filters), 'Unfair-means cases.', self::CONTEXT);
    }

    /** GET | PUT api/university/ufm-cases/{id} */
    public function caseItem(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateCase($actor, (int) $id, $this->body()), 'Unfair-means case updated.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->caseDetail($actor, (int) $id), 'Unfair-means case.', self::CONTEXT);
    }

    /** POST api/university/ufm-cases/{id}/submit */
    public function submit(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->submitCase($actor, (int) $id), 'Unfair-means case submitted for approval.', self::CONTEXT);
    }

    /** POST api/university/ufm-cases/{id}/evidence (multipart: file — PDF, JPEG or PNG) */
    public function evidence(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->uploadEvidence($actor, (int) $id, $this->uploadedFile()), 'Evidence uploaded.', self::CONTEXT);
    }

    /** GET api/university/ufm-cases/{id}/evidence/{evidenceId} -> the file */
    public function evidenceFile(string $id, string $evidenceId)
    {
        $this->handle('GET', function (array $actor) use ($id, $evidenceId) {
            $file = $this->service()->downloadEvidence($actor, (int) $id, (int) $evidenceId);
            $this->sendFile($file['content'], $file['filename'], $file['mime']);
        }, '', self::CONTEXT);
    }

    private function query(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->input->get($key, true);
        }

        return $out;
    }

    private function service(): UniversityExamConductService
    {
        if ($this->service === null) {
            $this->service = new UniversityExamConductService(
                $this->UniversityExamMarksModel,
                new UniversityScopeService($this->UniversityScopeModel),
                $this->buildWorkflowService(),
                $this->examVault(),
                $this->auditCallback()
            );
        }

        return $this->service;
    }
}
