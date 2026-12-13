<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/student/StudentPanelController.php';
require_once APPPATH . 'libraries/student/StudentPanelService.php';

/**
 * The student's hostel room, warden and hostel fees (from the Hostel
 * module). Leave requests go through StudentRequest/submit with type
 * "hostel_leave". Route: api/student/studentAPP/Hostel.
 * Docs: docs/api/student-panel-services.md section 8.
 */
class StudentHostel extends StudentPanelController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('StudentPanelModel');
    }

    /** GET Hostel */
    public function index()
    {
        $this->run('GET', fn (array $s): array => [(new StudentPanelService($this->StudentPanelModel, $this->db))->hostel($s), 'Hostel details.']);
    }
}
