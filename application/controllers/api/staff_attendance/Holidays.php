<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * CRUD over the existing (untouched) holidays table plus role-scoping via
 * the new holiday_roles table. Read endpoints are open to any
 * authenticated staff/admin token; writes are admin-only.
 */
class Holidays extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('HolidayService');
    }

    /**
     * GET/POST dispatched on REQUEST_METHOD - both act on the base
     * collection URI (/holidays).
     */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->create();

            return;
        }

        $this->list();
    }

    public function list()
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $sessionId = $this->input->get('session_id') ? (int) $this->input->get('session_id') : null;

        $items = $this->holidayservice->listHolidays($branchID, $sessionId);

        $this->response(200, 'Holidays fetched successfully.', ['items' => $items], []);
    }

    public function create()
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        if ($staffID !== '') {
            $this->response(403, 'Only a branch administrator can create holidays.', null, [['field' => null, 'message' => 'Forbidden.']]);

            return;
        }

        $errors = [];
        foreach (['session', 'holiday_title', 'start_date', 'end_date'] as $field) {
            if (empty($params[$field])) {
                $errors[] = ['field' => $field, 'message' => $field . ' is required.'];
            }
        }
        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);

        }

        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $id = $this->holidayservice->createHoliday($branchID, $params);

        if (!empty($params['role_ids']) && is_array($params['role_ids'])) {
            foreach ($params['role_ids'] as $roleId) {
                $this->holidayservice->addRole($id, (int) $roleId);
            }
        }

        $this->response(200, 'Holiday created successfully.', ['id' => $id], []);
    }

    public function holiday(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        if ($method === 'GET') {
            $holiday = $this->holidayservice->getHoliday((int) $id, $branchID);
            if ($holiday === null) {
                $this->response(404, 'Holiday not found.', null, [['field' => 'id', 'message' => 'Not found.']]);

            }
            $holiday['roles'] = $this->holidayservice->getRoles((int) $id);
            $this->response(200, 'Holiday fetched successfully.', $holiday, []);

 
        }

        if ($staffID !== '') {
            $this->response(403, 'Only a branch administrator can modify holidays.', null, [['field' => null, 'message' => 'Forbidden.']]);

        }

        if ($method === 'PUT') {
            $params = $this->validateRequest('PUT');
            $updated = $this->holidayservice->updateHoliday((int) $id, $branchID, $params);

            if (!$updated) {
                $this->response(404, 'Holiday not found.', null, [['field' => 'id', 'message' => 'Not found.']]);

     
            }
            $this->response(200, 'Holiday updated successfully.', ['id' => (int) $id], []);


        }

        if ($method === 'DELETE') {
            $deleted = $this->holidayservice->deleteHoliday((int) $id, $branchID);
            if (!$deleted) {
                $this->response(404, 'Holiday not found.', null, [['field' => 'id', 'message' => 'Not found.']]);

             
            }
            $this->response(200, 'Holiday deleted successfully.', null, []);

            
        }

        $this->response(400, BAD_REQUEST, null, [['field' => null, 'message' => 'Unsupported method.']]);
    }

    public function roles(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];
        $holiday = $this->holidayservice->getHoliday((int) $id, $branchID);
        if ($holiday === null) {
            $this->response(404, 'Holiday not found.', null, [['field' => 'id', 'message' => 'Not found for this branch.']]);

            return;
        }

        if ($method === 'GET') {
            $this->response(200, 'Holiday roles fetched successfully.', ['items' => $this->holidayservice->getRoles((int) $id)], []);

            return;
        }

        if ($method === 'POST') {
            if ($staffID !== '') {
                $this->response(403, 'Only a branch administrator can modify holiday roles.', null, [['field' => null, 'message' => 'Forbidden.']]);

                return;
            }

            $params = $this->validateRequest('POST');
            if (empty($params['role_id'])) {
                $this->response(422, 'Validation failed.', null, [['field' => 'role_id', 'message' => 'role_id is required.']]);

                return;
            }

            $this->holidayservice->addRole((int) $id, (int) $params['role_id']);
            $this->response(200, 'Holiday role added successfully.', null, []);

            return;
        }

        $this->response(400, BAD_REQUEST, null, [['field' => null, 'message' => 'Unsupported method.']]);
    }

    public function removeRole(string $id, string $roleId)
    {
        $this->validateRequest('DELETE');
        $jwtData = $this->requireJwtData();
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        if ($staffID !== '') {
            $this->response(403, 'Only a branch administrator can modify holiday roles.', null, [['field' => null, 'message' => 'Forbidden.']]);

            return;
        }

        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $holiday = $this->holidayservice->getHoliday((int) $id, $branchID);
        if ($holiday === null) {
            $this->response(404, 'Holiday not found.', null, [['field' => 'id', 'message' => 'Not found for this branch.']]);

            return;
        }

        $this->holidayservice->removeRole((int) $id, (int) $roleId);

        $this->response(200, 'Holiday role removed successfully.', null, []);
    }
}
