<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once APPPATH . '/libraries/CreatorJwt.php';

class Expense extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('Expense_model');
        $this->load->library('AccountingService');
        $this->load->library('form_validation');
    }

    /**
     * Get Expense List
     * GET /api/accounts/expense
     */
    public function index()
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = $jwtData['role'] == 'school' ? $jwtData['ID'] : $jwtData['branchID'];
        $page = $this->input->get('page') ?: 1;
        $perPage = $this->input->get('per_page') ?: 10;
        $offset = ($page - 1) * $perPage;

        $expenses = $this->Expense_model->get_expenses($branchID, $perPage, $offset);
        $totalRows = $this->Expense_model->get_total_rows($branchID);

        $this->response(200, 'Expense list fetched successfully', [
            'expenses' => $expenses,
            'pagination' => [
                'current_page' => (int)$page,
                'per_page' => (int)$perPage,
                'total_rows' => (int)$totalRows,
                'total_pages' => ceil($totalRows / $perPage)
            ]
        ]);
    }

    /**
     * Get Ledger Dropdowns for Add/Edit
     * GET /api/accounts/expense/ledgers
     */
    public function ledgers()
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $branchID = $jwtData['role'] == 'school' ? $jwtData['ID'] : $jwtData['branchID'];

        $expense_ledgers = $this->Expense_model->get_expense_ledgers($branchID);
        $payment_ledgers = $this->Expense_model->get_payment_ledgers($branchID);

        $this->response(200, 'Ledgers fetched successfully', [
            'expense_ledgers' => $expense_ledgers,
            'payment_ledgers' => $payment_ledgers
        ]);
    }

    /**
     * Add New Expense
     * POST /api/accounts/expense/save
     */
    public function save()
    {
        $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $branchID =  $jwtData['branchID'];
        $userID = $jwtData['ID'];

        $this->form_validation->set_rules('expense_date', 'Expense Date', 'required');
        $this->form_validation->set_rules('ledger_id', 'Expense Ledger', 'required');
        $this->form_validation->set_rules('payment_ledger_id', 'Payment Ledger', 'required');
        $this->form_validation->set_rules('amount', 'Amount', 'required|numeric');
        $this->form_validation->set_rules('narration', 'Narration', 'required|xss_clean|max_length[255]');

        if (!$this->form_validation->run()) {
            $this->response(400, validation_errors());
        }
        $attachment = null;
        if (!empty($_FILES['attachment']['name'])) {
            $upload_path = './uploads/expenses/';
            if (!is_dir($upload_path)) {
                mkdir($upload_path, 0777, true);
            }

            $config['upload_path'] = $upload_path;
            $config['allowed_types'] = 'gif|jpg|png|pdf|doc|docx';
            $config['encrypt_name'] = true;
            $this->load->library('upload', $config);
            if ($this->upload->do_upload('attachment')) {
                $upload_data = $this->upload->data();
                $attachment = $upload_data['file_name'];
            }
        }

        $expense_data = [
            'expense_date' => $this->input->post('expense_date'),
            'ledger_id' => $this->input->post('ledger_id'),
            'payment_ledger_id' => $this->input->post('payment_ledger_id'),
            'amount' => $this->input->post('amount'),
            'narration' => $this->input->post('narration'),
            'attachment' => $attachment,
            'branch_id' => $branchID,
            'created_by' => $userID
        ];

        $this->db->trans_start();
        try {
            // 1. Save Expense
            $expense_id = $this->Expense_model->insert_expense($expense_data);

            // 2. Create Accounting Voucher
            $voucher_data = [
                'voucher_type' => 'payment',
                'date' => $expense_data['expense_date'],
                'branch_id' => $branchID,
                'created_by' => $userID,
                'reference_module' => 'expense',
                'reference_id' => $expense_id,
                'narration' => $expense_data['narration'],
                'payment_mode_id' => $this->input->post('payment_mode_id') ?: 1,
                'entries' => [
                    [
                        'ledger_id' => $expense_data['ledger_id'],
                        'debit' => $expense_data['amount'],
                        'credit' => 0
                    ],
                    [
                        'ledger_id' => $expense_data['payment_ledger_id'],
                        'debit' => 0,
                        'credit' => $expense_data['amount']
                    ]
                ]
            ];

            $voucher_id = $this->accountingservice->createVoucher($voucher_data);

            // 3. Link Voucher to Expense
            $this->Expense_model->update_expense($expense_id, ['voucher_id' => $voucher_id]);

            $this->db->trans_complete();

            if ($this->db->trans_status() === false) {
                throw new Exception("Transaction failed");
            }

            $this->response(200, 'Expense recorded successfully', [
                'expense_id' => $expense_id,
                'voucher_id' => $voucher_id
            ]);
        } catch (Exception $e) {
            $this->db->trans_rollback();
            $this->response(500, $e->getMessage());
        }
    }

    /**
     * Get Single Expense View
     * GET /api/accounts/expense/view/:id
     */
    public function view(int $id)
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = $jwtData['role'] == 'school' ? $jwtData['ID'] : $jwtData['branchID'];

            $expense = $this->Expense_model->get_expense_by_id($id, $branchID);
            if (!$expense) {
                $this->response(404, 'Expense not found');
            }
            $this->response(200, 'Expense details fetched successfully', ['expense' => $expense]);
        } catch (Exception $e) {
            $this->db->trans_rollback();
            $this->response(500, $e->getMessage());
        }
    }

    /**
     * Delete Expense
     * DELETE /api/accounts/expense/delete/:id
     */
    public function delete(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = $jwtData['role'] == 'school' ? $jwtData['ID'] : $jwtData['branchID'];

            $expense = $this->Expense_model->get_expense_by_id($id, $branchID);
            if ($expense) {
                $this->Expense_model->delete_expense($id);
                $this->response(200, 'Expense deleted successfully');
            } else {
                $this->response(404, 'Expense not found');
            }
        } catch (Exception $e) {
            $this->db->trans_rollback();
            $this->response(500, $e->getMessage());
        }
    }
}
