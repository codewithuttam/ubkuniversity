<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Read access to staff_leave_balance + admin-only initialize/adjust.
 */
class LeaveBalances extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('LeaveService');
    }

    public function list()
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        // $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];
        $year = (int) ($this->input->get('year') ?: date('Y'));

        //  $staffId = $staffID !== '' ? (int) $staffID : (int) $this->input->get('staff_id');

        // if ($staffId > 0) {
        //     $items = $this->leaveservice->getLeaveBalance($branchID, $staffId, $year);
        //     $this->response(200, 'Leave balances fetched successfully.', ['items' => $items], []);

        //     return;
        // }

        $page = max(1, (int) $this->input->get('page'));
        $limit = max(1, (int) ($this->input->get('limit') ?: 25));

        $result = $this->leaveservice->getBranchLeaveBalances($branchID, $year, $page, $limit);

        $this->response(200, 'Leave balances fetched successfully.', [
            'items'      => $result['items'],
            'pagination' => $this->paginationMeta($result['total'], $page, $limit)
        ], []);
    }
    

    public function byStaff(string $staffId)
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']);
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];
        $staffId = (int) $staffId;
        $year = (int) ($this->input->get('year') ?: date('Y'));

        if ($staffID !== '' && (int) $staffID !== $staffId) {
            $this->response(403, 'You may only view your own leave balance.', null, [['field' => 'staff_id', 'message' => 'Ownership mismatch.']]);

            return;
        }

        $items = $this->leaveservice->getLeaveBalance($branchID, $staffId, $year);

        $this->response(200, 'Leave balances fetched successfully.', ['items' => $items], []);
    }

    public function initialize()
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        if ($staffID !== '') {
            $this->response(403, 'Only a branch administrator can initialize leave balances.', null, [['field' => null, 'message' => 'Forbidden.']]);

            return;
        }

        $errors = $this->validateBalanceParams($params, ['staff_id', 'leave_type_id', 'year']);
        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);

            return;
        }

        $id = $this->leaveservice->initializeYearlyLeaveBalance(
            (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']),
            (int) $params['staff_id'],
            (int) $params['leave_type_id'],
            (int) $params['year'],
            (float) ($params['opening_balance'] ?? 0)
        );

        $this->response(200, 'Leave balance initialized successfully.', $params);
    }

    public function adjust()
    {
        $params = $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $staffID = $jwtData['role'] === 'school' ? '' : $jwtData['ID'];

        if ($staffID !== '') {
            $this->response(403, 'Only a branch administrator can adjust leave balances.', null, [['field' => null, 'message' => 'Forbidden.']]);

            return;
        }

        $errors = $this->validateBalanceParams($params, ['staff_id', 'leave_type_id', 'year', 'delta']);
        if ($errors !== []) {
            $this->response(422, 'Validation failed.', null, $errors);

            return;
        }

        $this->leaveservice->updateLeaveBalance(
            (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']),
            (int) $params['staff_id'],
            (int) $params['leave_type_id'],
            (int) $params['year'],
            (float) $params['delta']
        );

        $this->response(200, 'Leave balance adjusted successfully.', $params);
    }

    /**
     * @param array<string,mixed> $params
     * @param array<int,string> $required
     * @return array<int,array<string,string>>
     */
    private function validateBalanceParams(array $params, array $required): array
    {
        $errors = [];

        foreach ($required as $field) {
            if (!isset($params[$field]) || $params[$field] === '') {
                $errors[] = ['field' => $field, 'message' => $field . ' is required.'];
            }
        }

        return $errors;
    }
}
