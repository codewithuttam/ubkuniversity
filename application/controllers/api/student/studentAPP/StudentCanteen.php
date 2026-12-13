<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/student/StudentPanelController.php';
require_once APPPATH . 'libraries/student/StudentPanelService.php';

/**
 * Canteen / mess: the weekly menu and the student's mess bills (hostel fee
 * lines whose fee type category is "mess"). Routes: api/student/studentAPP/Canteen/(menu|bills).
 * Docs: docs/api/student-panel-services.md section 9. The menu needs tenant migration 20261212_031.
 */
class StudentCanteen extends StudentPanelController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('StudentPanelModel');
    }

    /** GET Canteen/menu?week_start=2026-12-14 (a Monday; default this week) */
    public function menu()
    {
        $this->run('GET', fn (array $s): array => [$this->service()->menu($s, $this->input->get('week_start')), 'Menu for the week.']);
    }

    /** GET Canteen/bills?page=1&per_page=12 */
    public function bills()
    {
        $this->run('GET', function (array $s): array {
            [$page, $perPage, $offset] = $this->paging(12);
            $result = $this->service()->messBills($s, $offset, $perPage);
            if ($result['total'] === 0) {
                throw StudentPanelException::notFound();
            }

            return [$result['rows'], 'Mess bills.', $this->pagination($page, $perPage, $result['total'])];
        });
    }

    private function service(): StudentPanelService
    {
        return new StudentPanelService($this->StudentPanelModel, $this->db);
    }
}
