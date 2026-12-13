<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/student/StudentPanelAdminController.php';
require_once APPPATH . 'libraries/student/StudentPanelAdminService.php';

/**
 * Hold back (or release) a student's hall ticket in the student panel, with
 * a reason the student sees. Routes: api/exam/AdmitCardHolds/(index|hold|release).
 * Docs: docs/api/student-panel-services.md section 11. Needs tenant migration 20261212_031.
 */
class AdmitCardHolds extends StudentPanelAdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('StudentPanelModel');
    }

    /** GET ?exam_id= */
    public function index()
    {
        $this->run('GET', fn (array $user): array => $this->admin()->holds($user, $this->requiredId($this->input->get('exam_id'), 'exam_id')), 'Held admit cards.');
    }

    /** POST {exam_id, student_ids: [..], reason} */
    public function hold()
    {
        $this->run('POST', fn (array $user): array => $this->admin()->hold($user, $this->body()), 'Admit cards held.');
    }

    /** POST {exam_id, student_ids: [..]} */
    public function release()
    {
        $this->run('POST', fn (array $user): array => $this->admin()->release($user, $this->body()), 'Admit cards released.');
    }

    private function admin(): StudentPanelAdminService
    {
        return new StudentPanelAdminService($this->StudentPanelModel, $this->db);
    }
}
