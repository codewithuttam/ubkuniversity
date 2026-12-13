<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/student/StudentPanelController.php';
require_once APPPATH . 'libraries/student/StudentPanelService.php';

/**
 * Scholarships received (university finance U7 + approved panel
 * applications) and scholarships open to apply for. Applying goes through
 * StudentRequest/submit with type "scholarship". Route: api/student/studentAPP/Scholarship.
 * Docs: docs/api/student-panel-services.md section 7. Needs tenant migration 20261212_031.
 */
class StudentScholarship extends StudentPanelController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('StudentPanelModel');
    }

    /** GET Scholarship */
    public function index()
    {
        $this->run('GET', fn (array $s): array => [(new StudentPanelService($this->StudentPanelModel, $this->db))->scholarships($s), 'Scholarships.']);
    }
}
