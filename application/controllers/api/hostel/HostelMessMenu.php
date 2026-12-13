<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/student/StudentPanelAdminController.php';
require_once APPPATH . 'libraries/student/StudentPanelAdminService.php';

/**
 * Weekly mess / canteen menu shown in the student panel (one menu per mess,
 * plus a general menu with mess_id null). Routes: api/hostel/HostelMessMenu/(index|save).
 * Docs: docs/api/student-panel-services.md section 11. Needs tenant migration 20261212_031.
 */
class HostelMessMenu extends StudentPanelAdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('StudentPanelModel');
    }

    /** GET ?mess_id= (omit for the general menu) */
    public function index()
    {
        $this->run('GET', function (array $user): array {
            $messId = $this->input->get('mess_id');

            return $this->admin()->menu($user, $messId === null || $messId === '' ? null : $this->requiredId($messId, 'mess_id'));
        }, 'Mess menu.');
    }

    /** POST {mess_id: int|null, days: [{weekday: 1-7, meals: [{name, time?, items: [..]}]}]} replaces that menu */
    public function save()
    {
        $this->run('POST', fn (array $user): array => $this->admin()->saveMenu($user, $this->body()), 'Mess menu saved.');
    }

    private function admin(): StudentPanelAdminService
    {
        return new StudentPanelAdminService($this->StudentPanelModel, $this->db);
    }
}
