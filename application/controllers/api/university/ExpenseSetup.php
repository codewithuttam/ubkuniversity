<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityExpenseSetupService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M9 masters: expense settings, categories (procurement guard), travel grades with their designations, TA/DA rules and cities.
 * Routes: api/university/expense-settings, expense-categories*, travel-grades*, travel-rules, travel-cities*.
 * Docs: docs/api/university-module/expenses.md. Finance office writes; everyone reads. Needs tenant migrations 20261209_013 to 018.
 */
class ExpenseSetup extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_expense_setup';
    private ?UniversityExpenseSetupService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityExpenseModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET | PUT api/university/expense-settings */
    public function settings()
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveSettings($actor, $this->body()), 'Settings saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->settings($actor), 'Settings.', self::CONTEXT);
    }

    /** GET api/university/expense-categories?status=&kind= | POST */
    public function categories()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveCategory($actor, null, $this->body()), 'Category added.', self::CONTEXT);

            return;
        }
        $filters = ['status' => $this->input->get('status', true), 'kind' => $this->input->get('kind', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->categories($actor, $filters), 'Categories.', self::CONTEXT);
    }

    /** PUT api/university/expense-categories/{id} */
    public function category(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveCategory($actor, (int) $id, $this->body()), 'Category saved.', self::CONTEXT);
    }

    /** GET | POST api/university/travel-grades */
    public function grades()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveGrade($actor, null, $this->body()), 'Travel grade added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->grades($actor), 'Travel grades.', self::CONTEXT);
    }

    /** PUT api/university/travel-grades/{id} */
    public function grade(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveGrade($actor, (int) $id, $this->body()), 'Travel grade saved.', self::CONTEXT);
    }

    /** GET api/university/travel-rules?grade_id= | POST */
    public function rules()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createRule($actor, $this->body()), 'Travel rule added.', self::CONTEXT);

            return;
        }
        $filters = ['grade_id' => $this->input->get('grade_id', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->rules($actor, $filters), 'Travel rules.', self::CONTEXT);
    }

    /** GET api/university/travel-cities?q=&status= | POST */
    public function cities()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveCity($actor, null, $this->body()), 'City added.', self::CONTEXT);

            return;
        }
        $filters = ['q' => $this->input->get('q', true), 'status' => $this->input->get('status', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->cities($actor, $filters), 'Cities.', self::CONTEXT);
    }

    /** PUT api/university/travel-cities/{id} */
    public function city(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveCity($actor, (int) $id, $this->body()), 'City saved.', self::CONTEXT);
    }

    private function service(): UniversityExpenseSetupService
    {
        if ($this->service === null) {
            $this->service = new UniversityExpenseSetupService($this->UniversityExpenseModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback());
        }

        return $this->service;
    }
}
