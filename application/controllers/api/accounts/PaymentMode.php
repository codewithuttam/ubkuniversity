<?php
defined('BASEPATH') or exit('No direct script access allowed');

class PaymentMode extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('AccountGroupModel');
        $this->load->library('form_validation');
    }

    // GET /api/accounts/payment_mode
    public function index()
    {
        $this->validateRequest('GET');
        try {
            $this->requireJwtData();
            $active_only = $this->input->get('active_only') == 'true';
            $data = $this->AccountGroupModel->get_payment_modes($active_only);
            $this->response(200, 'Payment modes fetched successfully', ['payment_modes' => $data]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // GET /api/accounts/payment_mode/view/:id
    public function view(int $id)
    {
        $this->validateRequest('GET');
        try {
            $this->requireJwtData();
            $mode = $this->AccountGroupModel->get_payment_mode_by_id($id);
            if (!$mode) {
                $this->response(404, 'Payment mode not found');
            }
            $this->response(200, 'Payment mode fetched successfully', ['payment_mode' => $mode]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/accounts/payment_mode/save
    public function save()
    {
        $this->validateRequest('POST');
        try {
            $this->requireJwtData();
            $payload = $this->getJsonBody();
            $this->form_validation->set_data($payload);
            $this->form_validation->set_rules('name', 'Name', 'required|max_length[50]');

            if (!$this->form_validation->run()) {
                $this->response(400, validation_errors());
            }

            $insert_data = [
                'name' => $payload['name'],
                'status' => isset($payload['status']) ? $payload['status'] : 'active'
            ];

            $id = $this->AccountGroupModel->insert_payment_mode($insert_data);
            $mode = $this->AccountGroupModel->get_payment_mode_by_id($id);
            $this->response(200, 'Payment mode created successfully', ['payment_mode' => $mode]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // POST /api/accounts/payment_mode/update/:id
    public function update(int $id)
    {
        $this->validateRequest('POST');
        try {
            $this->requireJwtData();
            $payload = $this->getJsonBody();
            $mode = $this->AccountGroupModel->get_payment_mode_by_id($id);
            if (!$mode) {
                $this->response(404, 'Payment mode not found');
            }

            $update_data = [];
            if (isset($payload['name'])){
                $update_data['name'] = $payload['name'];
            }
            if (isset($payload['status'])){
                $update_data['status'] = $payload['status'];
            }

            $this->AccountGroupModel->update_payment_mode($id, $update_data);
            $mode = $this->AccountGroupModel->get_payment_mode_by_id($id);
            $this->response(200, 'Payment mode updated successfully', ['payment_mode' => $mode]);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    // DELETE /api/accounts/payment_mode/delete/:id
    public function delete(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->requireJwtData();
            // Payment modes on university vendor payments are kept.
            require_once APPPATH . 'helpers/university_usage_helper.php';
            if (university_uses_payment_mode($this->db, $id)) {
                $this->response(409, 'This payment mode is used on university vendor payments. Make it inactive instead.');
            }
            $this->AccountGroupModel->delete_payment_mode($id);
            $this->response(200, 'Payment mode deleted successfully');
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
