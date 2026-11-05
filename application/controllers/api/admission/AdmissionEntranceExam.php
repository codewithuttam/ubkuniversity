<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionBaseController.php';
require_once APPPATH . 'libraries/admission/AdmissionExamService.php';

/**
 * Online Admission -> Entrance examinations (Phase 7).
 * GET list / candidates / export = admin + staff. save / delete / assign / unassign / marks = admin only.
 * Docs: docs/Online Admssion/14-School-Admin-API-9-Entrance-Exams.md
 */
class AdmissionEntranceExam extends AdmissionBaseController
{
    private AdmissionExamService $exams;

    public function __construct()
    {
        parent::__construct();
        $this->exams = new AdmissionExamService();
    }

    // GET /api/admission/AdmissionEntranceExam/list?session_id=
    public function list()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Entrance exams', $this->exams->exams($actor['branch_id'], (int) $this->input->get('session_id'))]);
    }

    // POST /api/admission/AdmissionEntranceExam/save  {session_id, id?, name, exam_date, start_time?, subjects: [{name, max_marks}], passing_marks, ...}
    public function save()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Entrance exam saved', $this->exams->save($actor['branch_id'], $actor['user_id'], $params)]);
    }

    // POST /api/admission/AdmissionEntranceExam/delete  {id}
    public function delete()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Entrance exam deleted', $this->exams->delete($actor['branch_id'], (int) ($params['id'] ?? 0))]);
    }

    // POST /api/admission/AdmissionEntranceExam/assign  {exam_id, application_ids: []}
    public function assign()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(function () use ($actor, $params) {
            $result = $this->exams->assign($actor['branch_id'], $actor['user_id'], (int) ($params['exam_id'] ?? 0), $params['application_ids'] ?? (isset($params['application_id']) ? [$params['application_id']] : null));
            return [$result['assigned'] . ' assigned, ' . $result['failed'] . ' not changed', $result];
        });
    }

    // POST /api/admission/AdmissionEntranceExam/unassign  {exam_id, application_id}
    public function unassign()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Removed from the exam', $this->exams->unassign($actor['branch_id'], $actor['user_id'], (int) ($params['exam_id'] ?? 0), (int) ($params['application_id'] ?? 0))]);
    }

    // GET /api/admission/AdmissionEntranceExam/candidates?exam_id=&result=&class_id=&search=&sort=rank
    public function candidates()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Exam candidates', $this->exams->candidates($actor['branch_id'], (int) $this->input->get('exam_id'), (array) $this->input->get())]);
    }

    // POST /api/admission/AdmissionEntranceExam/marks  {exam_id, rows: [{application_id, subject_marks, absent?, clear?, remark?}]}
    public function marks()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Marks saved', $this->exams->marks($actor['branch_id'], $actor['user_id'], (int) ($params['exam_id'] ?? 0), $params['rows'] ?? null)]);
    }

    // GET /api/admission/AdmissionEntranceExam/export?exam_id=&format=xlsx|pdf
    public function export()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(function () use ($actor) {
            $this->exams->export($actor['branch_id'], (int) $this->input->get('exam_id'), strtolower((string) $this->input->get('format')));
        });
    }
}
