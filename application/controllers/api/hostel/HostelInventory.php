<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelInventory extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('HostelInventoryModel');
        $this->load->library('HostelInventoryService');
        $this->load->helper('hostel_helper');
    }

    // POST /api/hostel/HostelInventory/addItem
    public function addItem()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelinventoryservice->addItem($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelInventory/editItem
    public function editItem()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelinventoryservice->updateItem($branchID, (int) ($params['id'] ?? 0), $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // DELETE /api/hostel/HostelInventory/deleteItem/:id
    public function deleteItem(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);

            $result = $this->hostelinventoryservice->deleteItem($branchID, $id);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelInventory/issue
    public function issue()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $user = resolveHostelUserContext($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelinventoryservice->issueItem($branchID, $user['id'], $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelInventory/editIssue
    public function editIssue()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelinventoryservice->updateIssue($branchID, (int) ($params['id'] ?? 0), $params);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // DELETE /api/hostel/HostelInventory/deleteIssue/:id
    public function deleteIssue(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);

            $result = $this->hostelinventoryservice->deleteIssue($branchID, $id);
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelInventory/return
    public function returnItem()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelinventoryservice->returnItem(
                $branchID,
                (int) ($params['id'] ?? 0),
                (string) ($params['condition_at_return'] ?? ''),
                (string) ($params['return_date'] ?? ''),
                (string) ($params['damage_notes'] ?? '')
            );
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/hostel/HostelInventory/markLost
    public function markLost()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $params = $this->getJsonBody();

            $result = $this->hostelinventoryservice->markLost($branchID, (int) ($params['id'] ?? 0), (string) ($params['remarks'] ?? ''));
            $this->response($result['code'], $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelInventory/items?hostel_id=
    // Item master (what addItem saves). list() returns issued assignments, not items.
    public function items()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $hostelID = (int) $this->input->get('hostel_id');

            $data = $this->HostelInventoryModel->itemList($branchID, $hostelID);
            $this->response(200, 'Inventory item list', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelInventory/pendingForAllocation?allocation_id=
    public function pendingForAllocation()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $allocationID = (int) $this->input->get('allocation_id');

            $data = $this->HostelInventoryModel->pendingForAllocation($branchID, $allocationID);
            $this->response(200, 'Pending inventory for allocation', $data ?: []);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/hostel/HostelInventory/list?page=1&per_page=10&session_id=&hostel_id=&building_id=&room_id=&student_id=&item_id=&status=
    // session_id only picks which class/section to show for the student; it does not filter issues.
    public function list()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $page = (int) ($this->input->get('page') ?: 1);
            $perPage = (int) ($this->input->get('per_page') ?: 10);
            $filters = [
                'session_id' => (int) ($this->input->get('session_id') ?: ($jwtData['active_session'] ?? 0)),
                'hostel_id' => $this->input->get('hostel_id'),
                'building_id' => $this->input->get('building_id'),
                'room_id' => $this->input->get('room_id'),
                'student_id' => $this->input->get('student_id'),
                'item_id' => $this->input->get('item_id'),
                'status' => $this->input->get('status'),
            ];

            $totalRows = $this->HostelInventoryModel->countSearch($branchID, $filters);
            $totalPages = $totalRows > $perPage ? (int) ceil($totalRows / $perPage) : 1;
            if ($totalRows === 0) {
                $this->response(200, NO_DATA_FOUND, []);
            }
            if ($page <= 0 || $page > $totalPages) {
                $this->response(400, INVALID_PAGE_NUMBER, []);
            }
            $offset = ($page - 1) * $perPage;
            $data = $this->HostelInventoryModel->search($branchID, $filters, $offset, $perPage);
            $this->response(200, 'Inventory assignment list', [
                'data' => $data,
                'pagination' => ['current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows],
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
