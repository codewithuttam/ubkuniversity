<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require_once APPPATH . '/libraries/CreatorJwt.php';

class Expense extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('IncomeExpenseModel');
        $this->load->model('CommonModel');
        $this->load->model('FeesCollectionModel');
        $this->load->helper('main_helper');
        $this->load->library('IncomeExpenseAccountingService');
    }

    /**
     * GET api/branchapi/expense/ledgerDropdown
     * Expense ledgers + cash/bank ledgers for the add/edit expense form.
     */
    public function ledgerDropdown()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $this->response(200, 'Ledger dropdown fetched successfully', $this->incomeexpenseaccountingservice->getLedgerOptions(IncomeExpenseAccountingService::TYPE_EXPENSE));
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function addexpensehead()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $params   = $this->getJsonBody();
            if (empty($params['expensehead'])) {
                $this->response(400, REQUIRED_FIELD);
            }
            $data = array(
                'exp_category' => $params['expensehead'],
                'description' => $params['description'],
                'fk_branchID' => $branchID
            );
            if ($data = $this->CommonModel->data_insert('expense_head', $data)) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => array(
                        'inserted_id' => $data,
                        'exp_category' => $params['expensehead'],
                        'description' => $params['description'],
                        'fk_branchID' => $branchID
                    ),
                    "msg" => "Expense head added Successfully"
                );
                echo json_encode($arr);
            } else {
                $this->response(400, PLEASE_TRY_AGAIN);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function editexpensehead()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if (empty($params['expensehead'])) {
                $this->response(400, REQUIRED_FIELD);
            }
            $data = array(
                'exp_category' => $params['expensehead'],
                'description' => $params['description'],
            );
            if ($data = $this->CommonModel->data_update('expense_head', $data, array('id' => $params['id']))) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => [array(
                        'exp_category' => $params['expensehead'],
                        'description' => $params['description'],
                        'fk_branchID' => $branchID
                    )],
                    "msg" => "Expense head updated Successfully"
                );
                echo json_encode($arr);
            } else {
                $this->response(400, PLEASE_TRY_AGAIN);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function expenseheadDropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->CommonModel->getdropdown('expense_head', $branchID, 'id', 'exp_category')) {
                $this->response(200, "Expense head dropdown loaded successfully", $data);
            } else {
                $this->response(404, NO_DATA_FOUND);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function expenseheadTableList()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $all = $this->input->get('all');
            if (isset($all) && $all == 'YES') {
                if ($data = $this->CommonModel->fetchfrontofficeAllDdata('expense_head', $branchID)) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                    );
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
                echo json_encode($arr);
                return;
            } else {
                $totalRows = $this->CommonModel->getTotalRows('expense_head', $branchID);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($data = $this->CommonModel->fetchfrontofficetable('expense_head', $branchID, $offset, $perPage)) {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            http_response_code('404');
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                        }
                    }
                }
            }
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }

    public function expenseheadShowdata()
    {
        $this->validateRequest('GET');
        $id = $this->input->get('id');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->CommonModel->showalldata('expense_head', $id, $branchID)) {
                $this->response(200, "Expense head data loaded successfully", $data);
            } else {
                $this->response(404, NO_DATA_FOUND);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function deleteexpensehead(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();
            if ($this->CommonModel->data_remove('expense_head', array("id" => $id))) {
                $this->response(200, DELETE_SUCCESSFULL);
            } else {
                $this->response(404, NO_DATA_FOUND);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function addexpense()
    {
        $params  = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if (empty($params['expense_head']) || empty($params['name']) || empty($params['date']) || empty($params['amount'])) {
                $this->response(400, REQUIRED_FIELD);
            }
            try {
                $this->incomeexpenseaccountingservice->validate(IncomeExpenseAccountingService::TYPE_EXPENSE, $params['ledger_id'] ?? 0, $params['payment_ledger_id'] ?? 0, $params['amount']);
            } catch (InvalidArgumentException $e) {
                $this->response(400, $e->getMessage());
            }
            $voucher = voucherNumber($branchID);
            if(empty($params['invoice_no']))
            {
                $invoice = voucherNumber($branchID);
            }
            else
            {
                $invoice = $params['invoice_no'];
            }
            $expense_data = array(
                'exp_head_id' => $params['expense_head'],
                'name' => $params['name'],
                'fk_vendor_id' => $params['vendor'],
                'invoice_no' => $invoice,
                'voucher_number' => $voucher,
                'payment_mode' => $params['payment_mode'],
                'date' => $params['date'],
                'note' => $params['note'],
                'amount' => $params['amount'],
                'documents' => $params['doc'],
                'fk_branchID' => $branchID,
                'is_active' => 'yes'
            );

            $receiptID = transactionreceiptNumber($branchID);
            $transactionData = array(
                'transaction_id' => $receiptID,
                'transaction_amount' => $params['amount'],
                'trans_type' => 'Debit',
                'type' => $jwtData['role'],
                'fk_branchID' => $branchID,
                'transaction_date' => date('Y-m-d')
            );
            if ($data = $this->IncomeExpenseModel->addexpense($expense_data, $transactionData)) {
                $expense_data['id'] = $data;
                try {
                    $expense_data['voucher_id'] = $this->incomeexpenseaccountingservice->post(
                        IncomeExpenseAccountingService::TYPE_EXPENSE,
                        $expense_data,
                        (int) $params['ledger_id'],
                        (int) $params['payment_ledger_id'],
                        (int) $branchID,
                        (int) $jwtData['ID'],
                        $params['payment_mode'] ?? null
                    );
                } catch (Throwable $e) {
                    // Keep expense and accounts in step: undo the expense if the voucher failed.
                    $this->IncomeExpenseModel->deleteExpense((int) $data);
                    log_message('error', 'Expense::addexpense voucher error: ' . $e->getMessage());
                    $this->response(500, 'Unable to post expense to accounts: ' . $e->getMessage());
                }
                $this->response(200, "Expense data added Successfully", [
                    'id' => $data,
                    'voucher_id' => $expense_data['voucher_id'],
                    'ledger_id' => (int) $params['ledger_id'],
                    'payment_ledger_id' => (int) $params['payment_ledger_id'],
                ]);
            } else {
                $this->response(404, NO_DATA_FOUND);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function editexpense()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if (empty($params['expense_head']) || empty($params['name']) || empty($params['date']) || empty($params['amount'])) {
                $this->response(400, REQUIRED_FIELD);
            }
            $existing = $this->db->where('id', (int) ($params['id'] ?? 0))->where('fk_branchID', $branchID)->get('expenses')->row_array();
            if (!$existing) {
                $this->response(404, NO_DATA_FOUND);
            }
            try {
                $this->incomeexpenseaccountingservice->validate(IncomeExpenseAccountingService::TYPE_EXPENSE, $params['ledger_id'] ?? 0, $params['payment_ledger_id'] ?? 0, $params['amount']);
            } catch (InvalidArgumentException $e) {
                $this->response(400, $e->getMessage());
            }
            $expensedata = array(
                'exp_head_id' => $params['expense_head'],
                'name' => $params['name'],
                'fk_vendor_id' => $params['vendor'],
                'invoice_no' =>$params['invoice_no'],
                'payment_mode' => $params['payment_mode'],
                'date' => $params['date'],
                'note' => $params['note'],
                'amount' => $params['amount'],
                'documents' => $params['doc']
            );

            if ($image = $this->CommonModel->getimagebyID('documents', 'expenses', array('id' => $params['id']))) {
                if (($image[0]['documents'] != " " || $image[0]['documents'] != null) && $params['doc'] != $image[0]['documents']) {
                    $fileToDelete = 'uploads/branch/frontoffice/' . $image[0]['documents'];
                    if (file_exists($fileToDelete)) {
                        unlink($fileToDelete);
                    }
                }
            }
            if ($this->IncomeExpenseModel->edit_expense($expensedata, $params['id'])) {
                try {
                    $params['voucher_id'] = $this->incomeexpenseaccountingservice->post(
                        IncomeExpenseAccountingService::TYPE_EXPENSE,
                        array_merge($existing, $expensedata),
                        (int) $params['ledger_id'],
                        (int) $params['payment_ledger_id'],
                        (int) $branchID,
                        (int) $jwtData['ID'],
                        $params['payment_mode'] ?? null
                    );
                } catch (Throwable $e) {
                    log_message('error', 'Expense::editexpense voucher error: ' . $e->getMessage());
                    $this->response(500, 'Expense updated, but posting to accounts failed: ' . $e->getMessage());
                }
                $this->response(200, "Expenses data updated Successfully", [$params]);
            } else {
                $this->response(404, NO_DATA_FOUND);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function expenseTableList()
    {
        $this->validateRequest('GET');
        $page = $this->input->get('page');
        $perPage = $this->input->get('per_page');
        $all = $this->input->get('all');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if (isset($all) && $all == 'YES') {
                if ($data = $this->CommonModel->fetchfrontofficeAllDdata('expenses', $branchID)) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                    );
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
                echo json_encode($arr);
                return;
            } else {
                $totalRows = $this->CommonModel->getTotalRows('expenses', $branchID);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($data = $this->IncomeExpenseModel->fetchExpensetable($branchID, $offset, $perPage)) {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            http_response_code('404');
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                        }
                    }
                }
            }
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
        echo json_encode($arr);
    }

    public function expenseShowdata()
    {
        $this->validateRequest('GET');
        $id =   $this->input->get('id');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->CommonModel->showalldata('expenses', $id, $branchID)) {
                $this->response(200, "Fees type data", $data);
            } else {
                $this->response(404, NO_DATA_FOUND);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function deleteExpense(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $jwtData = $this->getJwtData();
            $existing = $this->db->where('id', $id)->where('fk_branchID', $jwtData['branchID'])->get('expenses')->row_array();
            if (!$existing) {
                $this->response(400, NO_DATA_FOUND);
            }
            if ($this->IncomeExpenseModel->deleteExpense($id)) {
                $this->incomeexpenseaccountingservice->deleteVoucher(isset($existing['voucher_id']) ? (int) $existing['voucher_id'] : null, (int) $jwtData['ID']);
                $this->response(200, DELETE_SUCCESSFULL);
            } else {
                $this->response(400, NO_DATA_FOUND);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function searchexpensebydates()
    {
        $this->validateRequest('GET');
        $page = $this->input->get('page');
        $perPage = $this->input->get('per_page');
        $from_date = $this->input->get('from_date');
        $to_date = $this->input->get('to_date');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];

            $totalRows = $this->IncomeExpenseModel->getTotalRowsofexpense($branchID, $from_date, $to_date);
            if ($totalRows > $perPage) {
                $totalPages = ceil($totalRows / $perPage);
            } else {
                $totalPages = 1;
            }
            if ($totalRows == 0) {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            } else {
                if ($page <= 0 || $page > $totalPages) {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => INVALID_PAGE_NUMBER
                    );
                } else {
                    $offset = ($page - 1) * $perPage;
                    if ($data = $this->IncomeExpenseModel->searchexpensebydate($branchID, $offset, $perPage, $from_date, $to_date)) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                        );
                    } else {
                        http_response_code('404');
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    }
                }
            }
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
        echo json_encode($arr);
    }

    public function expenseVoucherbyID()
    {
        $this->validateRequest('GET');
        $id =   $this->input->get('id');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            if ($data = $this->IncomeExpenseModel->getExpenseVoucher($id)) {
                $receipt_info = $this->CommonModel->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                $receipt_settings = $this->FeesCollectionModel->receipt_settings($branchID);
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data, 'receipt_info' => $receipt_info, 'receipt_settings' => $receipt_settings);
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
        echo json_encode($arr);
    }
}
