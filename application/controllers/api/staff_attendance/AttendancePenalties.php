<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * CRUD for attendance_rule_penalties (the configured "N occurrences =>
 * deduct Y days" thresholds). Admin/branch-token only.
 */
class AttendancePenalties extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('AttendancePenaltyService');
    }

    /**
     * GET/POST dispatched on REQUEST_METHOD - both act on the base
     * collection URI (/attendance-penalties/rules).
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
        $ruleType = $this->input->get('rule_type') ?: null;

        $items = $this->attendancepenaltyservice->listRules($branchID, $ruleType);

        $this->response(200, 'Attendance penalty rules fetched successfully.', ['items' => $items], []);
    }

    public function create()
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        if ($staffID !== '') {
            $this->response(403, 'Only a branch administrator can configure penalty rules.', null, [['field' => null, 'message' => 'Forbidden.']]);

            return;
        }

        try {
            $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
            $id = $this->attendancepenaltyservice->createRule($branchID, $params);
            $this->response(200, 'Attendance penalty rule created successfully.', ['id' => $id], []);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, 'Validation failed.', null, [['field' => null, 'message' => $exception->getMessage()]]);
        }
    }

    public function rule(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        if ($method === 'GET') {
            $rule = $this->attendancepenaltyservice->getRule((int) $id, $branchID);
            if ($rule === null) {
                $this->response(404, 'Attendance penalty rule not found.', null, [['field' => 'id', 'message' => 'Not found.']]);

                return;
            }
            $this->response(200, 'Attendance penalty rule fetched successfully.', [$rule]);

            return;
        }

        if ($staffID !== '') {
            $this->response(403, 'Only a branch administrator can modify penalty rules.', null, [['field' => null, 'message' => 'Forbidden.']]);

            return;
        }

        if ($method === 'PUT') {
            $params = $this->validateRequest('PUT');
            $updated = $this->attendancepenaltyservice->updateRule((int) $id, $branchID, $params);

            if (!$updated) {
                $this->response(404, 'Attendance penalty rule not found.', null, [['field' => 'id', 'message' => 'Not found.']]);

                return;
            }
            $this->response(200, 'Attendance penalty rule updated successfully.', [$params]);

            return;
        }

        if ($method === 'DELETE') {
            $deleted = $this->attendancepenaltyservice->deleteRule((int) $id, $branchID);
            if (!$deleted) {
                $this->response(404, 'Attendance penalty rule not found.', null, [['field' => 'id', 'message' => 'Not found.']]);

                return;
            }
            $this->response(200, 'Attendance penalty rule deleted successfully.', null, []);

            return;

        }

        $this->response(400, BAD_REQUEST, null, [['field' => null, 'message' => 'Unsupported method.']]);
    }
}
