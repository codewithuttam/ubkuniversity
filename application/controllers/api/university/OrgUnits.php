<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityStructureService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University organisation structure API (module M2 / U1): university ->
 * campus -> faculty / school -> department, plus centres, offices,
 * libraries and hostels.
 * Routes: application/config/routes.php (api/university/...).
 * Docs: docs/api/university-module/org-structure.md.
 *
 * - Tenant: selected by the Db_switcher hook from the validated JWT;
 *   nothing here reads a schema or branch from the request.
 * - Access: admin and staff logins may read; only the branch administrator
 *   (JWT role "school") may change anything (checked by the service).
 * - Responses: {Status, message, data, errors} envelope.
 * - Needs tenant migration 20261205_002_uni_org_units (503 until it has run)
 *   and branch.erp_type = 'university' (409 otherwise).
 */
class OrgUnits extends MY_Controller
{
    use UniversityApiTrait;

    private ?UniversityStructureService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityStructureModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/org-units (tree) | POST api/university/org-units (create) */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', function (array $actor) {
                return $this->service()->create($actor, $this->body());
            }, 'Org unit created.', 'university_org_units');

            return;
        }
        $this->handle('GET', function (array $actor) {
            return $this->service()->tree($actor);
        }, 'Organisation structure.', 'university_org_units');
    }

    /** GET | PUT | DELETE api/university/org-units/{id} */
    public function unit(string $id)
    {
        $method = (string) $this->input->server('REQUEST_METHOD');
        if ($method === 'PUT') {
            $this->handle('PUT', function (array $actor) use ($id) {
                return $this->service()->update($actor, (int) $id, $this->body());
            }, 'Org unit updated.', 'university_org_units');

            return;
        }
        if ($method === 'DELETE') {
            $this->handle('DELETE', function (array $actor) use ($id) {
                return $this->service()->delete($actor, (int) $id);
            }, 'Org unit deleted.', 'university_org_units');

            return;
        }
        $this->handle('GET', function (array $actor) use ($id) {
            return $this->service()->detail($actor, (int) $id);
        }, 'Org unit details.', 'university_org_units');
    }

    /** PUT api/university/org-units/{id}/campus */
    public function campus(string $id)
    {
        $this->handle('PUT', function (array $actor) use ($id) {
            return $this->service()->saveCampus($actor, (int) $id, $this->body());
        }, 'Campus details saved.', 'university_org_units');
    }

    /** GET api/university/departments - ERP departments with their linked unit */
    public function departments()
    {
        $this->handle('GET', function (array $actor) {
            return $this->service()->departments($actor);
        }, 'Departments.', 'university_org_units');
    }

    /** GET api/university/unit-types - the allowed parent for each unit type */
    public function unitTypes()
    {
        $this->handle('GET', function (array $actor) {
            $out = [];
            foreach (UniversityStructureService::PARENTS as $type => $parents) {
                $out[] = ['unit_type' => $type, 'allowed_parents' => $parents, 'allowed_children' => $this->service()->allowedChildTypes($type)];
            }

            return $out;
        }, 'Unit types.', 'university_org_units');
    }

    // ------------------------------------------------------------------

    private function service(): UniversityStructureService
    {
        if ($this->service === null) {
            $this->service = new UniversityStructureService($this->UniversityStructureModel, $this->auditCallback());
        }

        return $this->service;
    }
}
