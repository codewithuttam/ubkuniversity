<?php
defined('BASEPATH') or exit('No direct script access allowed');

class AccountGroup extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AccountGroupModel');
        $this->load->library('form_validation');
    }

    // GET /api/accounts/AccountGroup
    // GET /api/accounts/AccountGroup
    public function index()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branch_id = $jwtData['role'] == 'school' ? $jwtData['ID'] : $jwtData['branchID'];
            $page = (int) $this->input->get('page') ?: 1;
            $per_page = (int) $this->input->get('per_page') ?: 10;
            $offset = ($page - 1) * $per_page;

            $data = $this->AccountGroupModel->get_account_groups($branch_id, true, $per_page, $offset);
            $total = $this->AccountGroupModel->get_total_rows('account_groups');

            $this->response(200, 'Account groups fetched successfully', [
                'account_groups' => $data,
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

    // GET /api/accounts/account_group/view/:id
    public function view($id)
    {
        $this->validateRequest('GET');
        try {
            $this->requireJwtData();
            $group = $$this->AccountGroupModel->get_account_group_by_id($id);
            if (!$group) {
                $this->response(404, 'Account group not found');
            }
            $this->response(200, 'Account group fetched successfully', ['account_group' => $group]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/accounts/account_group/save
    public function save()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->requireJwtData();
            $payload = $this->getJsonBody();
            if (empty($payload)) $payload = (array)$this->input->post();

            $this->form_validation->set_data($payload);
            $this->form_validation->set_rules('name', 'Name', 'required|max_length[100]');
            $this->form_validation->set_rules('nature', 'Nature', 'required|in_list[asset,liability,income,expense,equity]');

            if (!$this->form_validation->run()) {
                $this->response(400, validation_errors());
            }

            $insert_data = [
                'name' => $payload['name'],
                'parent_id' => isset($payload['parent_id']) ? $payload['parent_id'] : null,
                'nature' => $payload['nature'],
                'is_system' => isset($payload['is_system']) ? $payload['is_system'] : 0
            ];

            $id = $$this->AccountGroupModel->insert_account_group($insert_data);
            $group = $$this->AccountGroupModel->get_account_group_by_id($id);
            $this->response(200, 'Account group created successfully', ['account_group' => $group]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/accounts/account_group/update/:id
    public function update(int $id)
    {
        $this->validateRequest('POST');
        try {
            $this->requireJwtData();
            $payload = $this->getJsonBody();
            if (empty($payload)) $payload = (array)$this->input->post();

            $group = $$this->AccountGroupModel->get_account_group_by_id($id);
            if (!$group) {
                $this->response(404, 'Account group not found');
            }
            if ($group['is_system']) {
                $this->response(403, 'Cannot update system account group');
            }

            $update_data = [];
            if (isset($payload['name'])) $update_data['name'] = $payload['name'];
            if (isset($payload['parent_id'])) $update_data['parent_id'] = $payload['parent_id'];
            if (isset($payload['nature'])) $update_data['nature'] = $payload['nature'];

            $$this->AccountGroupModel->update_account_group($id, $update_data);
            $group = $$this->AccountGroupModel->get_account_group_by_id($id);
            $this->response(200, 'Account group updated successfully', ['account_group' => $group]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // DELETE /api/accounts/account_group/delete/:id
    public function delete(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->requireJwtData();
            $deleted = $$this->AccountGroupModel->delete_account_group($id);
            if (!$deleted) {
                $this->response(403, 'Cannot delete system account group');
            }
            $this->response(200, 'Account group deleted successfully');
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
