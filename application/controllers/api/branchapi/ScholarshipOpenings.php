<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/student/StudentPanelAdminController.php';
require_once APPPATH . 'libraries/student/StudentPanelAdminService.php';

/**
 * Scholarships students can apply for in the student panel. Applications
 * arrive as student requests of type "scholarship" (api/branchapi/StudentRequests).
 * Routes: api/branchapi/ScholarshipOpenings/(index|save).
 * Docs: docs/api/student-panel-services.md section 11. Needs tenant migration 20261212_031.
 */
class ScholarshipOpenings extends StudentPanelAdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('StudentPanelModel');
    }

    /** GET ?status=open|closed */
    public function index()
    {
        $this->run('GET', function (array $user): array {
            $status = $this->input->get('status', true);

            return $this->admin()->openings($user, $status === null || $status === '' ? null : (string) $status);
        }, 'Scholarship openings.');
    }

    /** POST {id?, name, description?, eligibility?, amount?, last_date?, class_ids?, uni_scheme_id?, status?} */
    public function save()
    {
        $this->run('POST', fn (array $user): array => $this->admin()->saveOpening($user, $this->body()), 'Scholarship opening saved.');
    }

    private function admin(): StudentPanelAdminService
    {
        return new StudentPanelAdminService($this->StudentPanelModel, $this->db);
    }
}
