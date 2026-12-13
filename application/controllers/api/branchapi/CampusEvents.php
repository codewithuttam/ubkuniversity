<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/student/StudentPanelAdminController.php';
require_once APPPATH . 'libraries/student/StudentPanelAdminService.php';

/**
 * Events & activities shown in the student panel: add, edit, cancel, and see
 * who registered. Routes: api/branchapi/CampusEvents/(index|detail|save|cancel).
 * Docs: docs/api/student-panel-services.md section 11. Needs tenant migration 20261212_031.
 */
class CampusEvents extends StudentPanelAdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('StudentPanelModel');
    }

    /** GET ?status=&when=upcoming|past&search=&page=&limit= */
    public function index()
    {
        $this->run('GET', function (array $user): array {
            [$page, $limit, $offset] = $this->paging();

            return $this->page($this->admin()->events($user, $this->queryFilters(['status', 'when', 'search']), $offset, $limit), $page, $limit);
        }, 'Events.');
    }

    /** GET ?id= : the event with its registrations */
    public function detail()
    {
        $this->run('GET', fn (array $user): array => $this->admin()->event($user, $this->requiredId($this->input->get('id'))), 'Event.');
    }

    /** POST {id?, title, category?, description?, start_date, end_date?, start_time?, end_time?, venue?, image?, class_ids?, registration_open?, last_date?, max_seats?, status?} */
    public function save()
    {
        $this->run('POST', fn (array $user): array => $this->admin()->saveEvent($user, $this->body()), 'Event saved.');
    }

    /** POST {id} */
    public function cancel()
    {
        $this->run('POST', fn (array $user): array => $this->admin()->cancelEvent($user, $this->requiredId($this->body()['id'] ?? null)), 'Event cancelled.');
    }

    private function admin(): StudentPanelAdminService
    {
        return new StudentPanelAdminService($this->StudentPanelModel, $this->db);
    }
}
