<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityCaseController.php';

/**
 * M18 case types (grievance office): options, types from the template, settings, routing to campus / faculty cells, categories, awareness programmes.
 * Routes: api/university/case-options, case-types*, case-awareness. Docs: docs/api/university-module/cases.md. Needs tenant migration 20261212_028.
 */
class CaseTypes extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityCaseController;

    private const CONTEXT = 'university_case_types';

    public function __construct()
    {
        parent::__construct();
        $this->loadCases();
    }

    /** GET api/university/case-options */
    public function options()
    {
        $this->handle('GET', fn (array $a) => $this->caseTypeService()->options($a), 'Options.', self::CONTEXT);
    }

    /** GET | POST api/university/case-types */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->caseTypeService()->saveType($a, $this->body()), 'Case type saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->caseTypeService()->types($a), 'Case types.', self::CONTEXT);
    }

    /** POST api/university/case-types/from-template {template_key, body_id?, appellate_body_id?, code?, name?} */
    public function fromTemplate()
    {
        $this->handle('POST', fn (array $a) => $this->caseTypeService()->fromTemplate($a, $this->body()), 'Case type created.', self::CONTEXT);
    }

    /** GET | PUT api/university/case-types/{id} */
    public function show(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $a) => $this->caseTypeService()->saveType($a, $this->body(), (int) $id), 'Case type saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->caseTypeService()->type($a, (int) $id), 'Case type.', self::CONTEXT);
    }

    /** POST api/university/case-types/{id}/routes {routes: [{org_unit_id, body_id}]} */
    public function routes(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->caseTypeService()->saveRoutes($a, (int) $id, $this->body()), 'Routing saved.', self::CONTEXT);
    }

    /** POST api/university/case-types/{id}/categories {id?, code, name, sort_order?, is_active?} */
    public function categories(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->caseTypeService()->saveCategory($a, (int) $id, $this->body()), 'Category saved.', self::CONTEXT);
    }

    /** GET (?body_id, from, to) | POST api/university/case-awareness */
    public function awareness()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->caseTypeService()->addAwareness($a, $this->body()), 'Programme recorded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->caseTypeService()->awareness($a, $this->query(['body_id', 'from', 'to'])), 'Awareness programmes.', self::CONTEXT);
    }
}
