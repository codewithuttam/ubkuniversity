<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * CRUD over the existing leave_types table plus the new leave_type_rules
 * configuration (yearly limit, monthly credit, carry forward, approval,
 * paid/unpaid). leave_types itself is never altered.
 */
class LeaveTypes extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('LeaveTypeRuleModel');
    }

    /**
     * GET/POST dispatched on REQUEST_METHOD - both act on the base
     * collection URI (/leave-types).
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

        $types = $this->db
            ->where('fk_branchID', $branchID)
            ->get('leave_types')
            ->result_array();

        $items = array_map(function (array $type) use ($branchID) {
            $type['rule'] = $this->LeaveTypeRuleModel->getByLeaveType($branchID, (int) $type['id']);

            return $type;
        }, $types);

        $this->response(200, 'Leave types fetched successfully.', ['items' => $items], []);
    }

    public function create()
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        if ($staffID !== '') {
            $this->response(403, 'Only a branch administrator can configure leave types.', null, [['field' => null, 'message' => 'Forbidden.']]);

            return;
        }

        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);

        if (empty($params['type'])) {
            $this->response(422, 'Validation failed.', null, [['field' => 'type', 'message' => 'type is required.']]);

            return;
        }

        $this->db->insert('leave_types', [
            'fk_branchID' => $branchID,
            'type'        => (string) $params['type'],
            'is_active'   => $params['is_active'] ?? 'yes'
        ]);
        $leaveTypeId = (int) $this->db->insert_id();

        if (isset($params['rule']) && is_array($params['rule'])) {
            $this->LeaveTypeRuleModel->upsert($branchID, $leaveTypeId, $this->allowedRuleFields($params['rule']));
        }

        $this->response(200, 'Leave type created successfully.', ['id' => $leaveTypeId], []);
    }

    /**
     * PUT/DELETE dispatched on REQUEST_METHOD - both act on the same URI
     * (/leave-types/{id}), and CI3 routes by URI pattern only, so one
     * method must handle both verbs. DELETE is a soft delete only:
     * leave_types.id is FK-referenced by staff_leave_request, so a hard
     * DELETE would violate that constraint for any type ever used.
     */
    public function type(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];
        $leaveTypeId = (int) $id;

        if ($method === 'GET') {
            $type = $this->db
                ->where('id', $leaveTypeId)
                ->where('fk_branchID', $branchID)
                ->get('leave_types')
                ->row_array();

            if (!$type) {
                $this->response(404, 'Leave type not found.', null, [['field' => 'id', 'message' => 'Not found for this branch.']]);

                return;
            }

            $type['rule'] = $this->LeaveTypeRuleModel->getByLeaveType($branchID, $leaveTypeId);
            $this->response(200, 'Leave type fetched successfully.', $type, []);

            return;
        }

        if ($staffID !== '') {
            $this->response(403, 'Only a branch administrator can configure leave types.', null, [['field' => null, 'message' => 'Forbidden.']]);

            return;
        }

        if ($method === 'PUT') {
            $params = $this->validateRequest('PUT');

            $existing = $this->db
                ->where('id', $leaveTypeId)
                ->where('fk_branchID', $branchID)
                ->get('leave_types')
                ->row_array();

            if (!$existing) {
                $this->response(404, 'Leave type not found.', null, [['field' => 'id', 'message' => 'Not found for this branch.']]);

                return;
            }

            $allowed = array_intersect_key($params, array_flip(['type', 'is_active']));
            if ($allowed !== []) {
                $this->db->where('id', $leaveTypeId);
                $this->db->update('leave_types', $allowed);
            }

            if (isset($params['rule']) && is_array($params['rule'])) {
                $this->LeaveTypeRuleModel->upsert($branchID, $leaveTypeId, $this->allowedRuleFields($params['rule']));
            }

            $this->response(200, 'Leave type updated successfully.', ['id' => $leaveTypeId], []);

            return;
        }

        if ($method === 'DELETE') {
            $this->db->where('id', $leaveTypeId);
            $this->db->where('fk_branchID', $branchID);
            $this->db->update('leave_types', ['is_active' => 'no']);

            if ($this->db->affected_rows() < 1) {
                $this->response(404, 'Leave type not found.', null, [['field' => 'id', 'message' => 'Not found for this branch.']]);

                return;
            }

            $this->response(200, 'Leave type deactivated successfully.', null, []);

            return;
        }

        $this->response(400, BAD_REQUEST, null, [['field' => null, 'message' => 'Unsupported method.']]);
    }

    /**
     * @param array<string,mixed> $rule
     * @return array<string,mixed>
     */
    private function allowedRuleFields(array $rule): array
    {
        return array_intersect_key($rule, array_flip([
            'yearly_limit', 'monthly_credit', 'carry_forward', 'max_carry_forward',
            'approval_required', 'is_paid', 'is_active'
        ]));
    }
}
