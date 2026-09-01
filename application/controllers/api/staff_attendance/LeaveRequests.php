<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Leave request workflow: list/show/create/update (self-service, staff
 * token) + approve/reject/cancel (admin, plus cancel is also allowed for
 * the owning staff). All business logic delegates to LeaveService; this
 * controller only authenticates, validates shape, and maps results to
 * responses.
 */
class LeaveRequests extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('LeaveService');
    }

    /**
     * GET/POST dispatched on REQUEST_METHOD - both act on the base
     * collection URI (/leave-requests).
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
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        $page = max(1, (int) $this->input->get('page'));
        $limit = max(1, (int) ($this->input->get('limit') ?: 25));

        $staffId = $staffID !== '' ? (int) $staffID : (int) $this->input->get('staff_id');

        if ($staffId > 0) {
            $result = $this->leaveservice->getLeaveHistory($branchID, $staffId, $page, $limit);
        } else {
            $result = $this->getBranchLeaveHistory($branchID, $page, $limit);
        }

        $this->response(200, 'Leave requests fetched successfully.', [
            'items'      => $result['items'],
            'pagination' => $this->paginationMeta($result['total'], $page, $limit)
        ], []);
    }

    public function create()
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        $staffId = $staffID !== '' ? (int) $staffID : (int) ($params['staff_id'] ?? 0);

        if ($staffId < 1) {
            $this->response(422, 'Validation failed.', null, [['field' => 'staff_id', 'message' => 'staff_id is required.']]);

            return;
        }

        try {
            $result = $this->leaveservice->createLeaveRequest($staffId, $branchID, $params);
            $this->response(200, 'Leave request submitted successfully.', $result, []);
        } catch (InvalidArgumentException $exception) {
            $this->response(422, 'Validation failed.', null, [['field' => null, 'message' => $exception->getMessage()]]);
        } catch (RuntimeException $exception) {
            $this->response(409, 'Unable to submit leave request.', null, [['field' => null, 'message' => $exception->getMessage()]]);
        }
    }

    /**
     * GET/PUT dispatched on REQUEST_METHOD - both act on the same URI
     * (/leave-requests/{id}), and CI3 routes by URI pattern only, so one
     * method must handle both verbs.
     */
    public function request(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        $leaveRequest = $this->db
            ->where('id', (int) $id)
            ->where('fk_branchID', (string) $branchID)
            ->get('staff_leave_request')
            ->row_array();

        if (!$leaveRequest) {
            $this->response(404, 'Leave request not found.', null, [['field' => 'id', 'message' => 'Not found for this branch.']]);

            return;
        }

        if ($staffID !== '' && (int) $staffID !== (int) $leaveRequest['staff_id']) {
            $this->response(403, 'You may only access your own leave requests.', null, [['field' => 'id', 'message' => 'Ownership mismatch.']]);

            return;
        }

        if ($method === 'GET') {
            $this->response(200, 'Leave request fetched successfully.', $leaveRequest, []);

            return;
        }

        if ($method === 'PUT') {
            $params = $this->validateRequest('PUT');

            if ($leaveRequest['status'] !== 'pending') {
                $this->response(409, 'Only a pending leave request can be edited.', null, [['field' => 'status', 'message' => 'Not pending.']]);

                return;
            }

            $allowed = array_intersect_key($params, array_flip(['leave_from', 'leave_to', 'employee_remark', 'document_file']));

            if ($allowed !== []) {
                if (isset($allowed['leave_from'], $allowed['leave_to'])) {
                    $allowed['leave_days'] = $this->leaveservice->calculateLeaveDays($allowed['leave_from'], $allowed['leave_to']);
                }
                $this->db->where('id', (int) $id);
                $this->db->update('staff_leave_request', $allowed);
            }

            $this->response(200, 'Leave request updated successfully.', ['id' => (int) $id], []);

            return;
        }

        $this->response(400, BAD_REQUEST, null, [['field' => null, 'message' => 'Unsupported method.']]);
    }

    public function approve(string $id)
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        if ($staffID !== '') {
            $this->response(403, 'Only a branch administrator can approve leave requests.', null, [['field' => null, 'message' => 'Forbidden.']]);

            return;
        }

        try {
            $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
            $this->leaveservice->approveLeaveRequest((int) $id, $branchID, $params['admin_remark'] ?? null);
            $this->response(200, 'Leave request approved successfully.', $params);
        } catch (InvalidArgumentException $exception) {
            $this->response(404, 'Leave request not found.', null, [['field' => 'id', 'message' => $exception->getMessage()]]);
        } catch (RuntimeException $exception) {
            $this->response(409, 'Unable to approve leave request.', null, [['field' => null, 'message' => $exception->getMessage()]]);
        }
    }

    public function reject(string $id)
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        if ($staffID !== '') {
            $this->response(403, 'Only a branch administrator can reject leave requests.', null, [['field' => null, 'message' => 'Forbidden.']]);

            return;
        }

        try {
            $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
            $this->leaveservice->rejectLeaveRequest((int) $id, $branchID, $params['admin_remark'] ?? null);
            $this->response(200, 'Leave request rejected successfully.',$params);
        } catch (InvalidArgumentException $exception) {
            $this->response(404, 'Leave request not found.', null, [['field' => 'id', 'message' => $exception->getMessage()]]);
        } catch (RuntimeException $exception) {
            $this->response(409, 'Unable to reject leave request.', null, [['field' => null, 'message' => $exception->getMessage()]]);
        }
    }

    public function cancel(string $id)
    {
        $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        if ($staffID !== '') {
            $request = $this->db
                ->where('id', (int) $id)
                ->where('fk_branchID', (string) $branchID)
                ->get('staff_leave_request')
                ->row_array();

            if ($request && (int) $request['staff_id'] !== (int) $staffID) {
                $this->response(403, 'You may only cancel your own leave requests.', null, [['field' => 'id', 'message' => 'Ownership mismatch.']]);

                return;
            }
        }

        try {
            $result = $this->leaveservice->cancelLeaveRequest((int) $id, $branchID);
            $this->response(200, 'Leave request cancelled successfully.', $result);
        } catch (InvalidArgumentException $exception) {
            $this->response(404, 'Leave request not found.', null, [['field' => 'id', 'message' => $exception->getMessage()]]);
        } catch (RuntimeException $exception) {
            $this->response(409, 'Unable to cancel leave request.', null, [['field' => null, 'message' => $exception->getMessage()]]);
        }
    }

    /**
     * @return array{items: array<int,array<string,mixed>>, total: int}
     */
    private function getBranchLeaveHistory(int $branchID, int $page, int $limit): array
    {
        $total = $this->db
            ->where('fk_branchID', (string) $branchID)
            ->from('staff_leave_request')
            ->count_all_results();
        $offset = ($page - 1) * $limit;
        $this->db->select('staff_leave_request.*,leave_types.id as leavetype_id,leave_types.type as leavetype,staff.employee_id, CONCAT(staff.name, " ", staff.surname) as full_name');
        $this->db->from('staff_leave_request');
        $this->db->where('staff_leave_request.fk_branchID', $branchID);
        $this->db->join('leave_types', 'leave_types.id = staff_leave_request.leave_type_id');
        $this->db->join('staff', 'staff.id = staff_leave_request.staff_id');
        $this->db->limit($limit, $offset);
        $query = $this->db->get();
        $items = $query->result_array();
        return ['items' => $items, 'total' => $total];
    }
}
