<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Ledger extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AccountGroupModel');
        $this->load->library('form_validation');
    }

    // GET /api/accounts/ledger
    public function index()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branch_id = $jwtData['branchID'];
            $page = (int) $this->input->get('page') ?: 1;
            $per_page = (int) $this->input->get('per_page') ?: 10;
            $offset = ($page - 1) * $per_page;

            $filters = [];
            if ($this->input->get('group_id')){
                $filters['group_id'] = $this->input->get('group_id');
            }
            if ($this->input->get('nature')){
                $filters['nature'] = $this->input->get('nature');
            }
            if ($this->input->get('status')){
                $filters['status'] = $this->input->get('status');
            }

            $data = $this->AccountGroupModel->get_account_ledgers($branch_id, true, $per_page, $offset, $filters);
            $total = $this->AccountGroupModel->get_total_rows('account_ledgers');

            $this->response(200, 'Account ledgers fetched successfully', [
                'account_ledgers' => $data,
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $per_page,
                    'total_rows' => $total,
                    'total_pages' => ceil($total / $per_page)
                ]
            ]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/ledger/view/:id
    public function view(int $id)
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branch_id =  $jwtData['branchID'];
            $ledger = $this->AccountGroupModel->get_account_ledger_by_id($id, $branch_id);
            if (!$ledger) {
                $this->response(404, 'Account ledger not found');
            }
            $this->response(200, 'Account ledger fetched successfully', ['account_ledger' => $ledger]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/accounts/ledger/save
    public function save()
    {
        try {
            $jwtData = $this->requireJwtData();
            $branch_id =$jwtData['branchID'];
            $payload = $this->validateRequest('POST');

            $this->form_validation->set_data($payload);
            $this->form_validation->set_rules('group_id', 'Group', 'required');
            $this->form_validation->set_rules('name', 'Name', 'required|max_length[150]');
            $this->form_validation->set_rules('opening_balance_type', 'Opening Balance Type', 'in_list[Dr,Cr]');

            if (!$this->form_validation->run()) {
                $this->response(400, validation_errors());
            }

            $insert_data = [
                'group_id' => $payload['group_id'],
                'name' => $payload['name'],
                'code' => isset($payload['code']) ? $payload['code'] : null,
                'opening_balance' => isset($payload['opening_balance']) ? $payload['opening_balance'] : 0.00,
                'opening_balance_type' => isset($payload['opening_balance_type']) ? $payload['opening_balance_type'] : 'Dr',
                'is_system' => isset($payload['is_system']) ? $payload['is_system'] : 0,
                'branch_id' => $branch_id,
                'status' => isset($payload['status']) ? $payload['status'] : 'active'
            ];

            $id = $this->AccountGroupModel->insert_account_ledger($insert_data);
            $ledger = $this->AccountGroupModel->get_account_ledger_by_id($id, $branch_id);
            $this->response(200, 'Account ledger created successfully', ['account_ledger' => $ledger]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/accounts/ledger/update/:id
    public function update(int $id)
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $branch_id = $jwtData['role'] == 'school' ? $jwtData['ID'] : $jwtData['branchID'];
            $payload = $this->getJsonBody();
            $ledger = $this->AccountGroupModel->get_account_ledger_by_id($id, $branch_id);
            if (!$ledger) {
                $this->response(404, 'Account ledger not found');
            }
            // System ledgers are looked up by code by the posting services, so only
            // name, group and opening balance may change; code/status stay locked.
            if ($ledger['is_system']) {
                foreach (['code', 'status'] as $locked) {
                    if (isset($payload[$locked]) && (string) $payload[$locked] !== (string) $ledger[$locked]) {
                        $this->response(403, "Cannot change {$locked} of a system account ledger");
                    }
                }
            }

            $update_data = [];
            if (isset($payload['group_id'])){
                $update_data['group_id'] = $payload['group_id'];
            }
            if (isset($payload['name'])){
                $update_data['name'] = $payload['name'];
            }
            if (isset($payload['code'])){
                $update_data['code'] = $payload['code'];
            }
            if (isset($payload['opening_balance'])){
                $update_data['opening_balance'] = $payload['opening_balance'];
            }
            if (isset($payload['opening_balance_type'])){
                $update_data['opening_balance_type'] = $payload['opening_balance_type'];
            }
            if (isset($payload['status'])){
                $update_data['status'] = $payload['status'];
            }

            $this->AccountGroupModel->update_account_ledger($id, $update_data);
            $ledger = $this->AccountGroupModel->get_account_ledger_by_id($id, $branch_id);
            $this->response(200, 'Account ledger updated successfully', ['account_ledger' => $ledger]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // DELETE /api/accounts/ledger/delete/:id
    public function delete(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->requireJwtData();
            // Ledgers used by university finance (defaults, posting rules, budget heads, month-close snapshots) are kept.
            require_once APPPATH . 'helpers/university_usage_helper.php';
            if (university_uses_ledger($this->db, $id)) {
                $this->response(409, 'This ledger is used in university finance (default tags, posting rules, budget heads or a closed month). Make it inactive instead.');
            }
            $deleted = $this->AccountGroupModel->delete_account_ledger($id);
            if (!$deleted) {
                $this->response(403, 'Cannot delete system account ledger');
            }
            $this->response(200, 'Account ledger deleted successfully');
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/ledger/dropdown
    public function dropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branch_id = $jwtData['branchID'];
            $nature = $this->input->get('nature');

            $filters = ['status' => 'active'];
            if ($nature) {
                $filters['nature'] = $nature;
            }

            $ledgers = $this->AccountGroupModel->get_account_ledgers($branch_id, false, null, null, $filters);
            $dropdown = array_map(function ($l) {
                return ['id' => $l['id'], 'name' => $l['name'], 'group_name' => $l['group_name']];
            }, $ledgers);

            $this->response(200, 'Ledger dropdown fetched successfully', ['ledgers' => $dropdown]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
