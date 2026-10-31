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

class Income extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('IncomeExpenseModel');
        $this->load->model('CommonModel');
        $this->load->helper('main_helper');
        $this->load->library('IncomeExpenseAccountingService');
    }

    /**
     * GET api/branchapi/income/ledgerDropdown
     * Income ledgers + cash/bank ledgers for the add/edit income form.
     */
    public function ledgerDropdown()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $this->response(200, 'Ledger dropdown fetched successfully', $this->incomeexpenseaccountingservice->getLedgerOptions(IncomeExpenseAccountingService::TYPE_INCOME));
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function addincome()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $params = $params = $this->getJsonBody();
            if (empty($params['income_head']) || empty($params['name']) || empty($params['date']) || empty($params['amount'])) {
                $arr = array(
                    'Status' => "Success",
                    'data' => [],
                    "msg" => REQUIRED_FIELD
                );
            } else {
                try {
                    $this->incomeexpenseaccountingservice->validate(IncomeExpenseAccountingService::TYPE_INCOME, $params['ledger_id'] ?? 0, $params['payment_ledger_id'] ?? 0, $params['amount']);
                } catch (InvalidArgumentException $e) {
                    $this->response(400, $e->getMessage());
                }

                $incomeData = array(
                    'inc_head_id' => $params['income_head'],
                    'name' => $params['name'],
                    'invoice_no' => $params['invoice_no'],
                    'date' => $params['date'],
                    'note' => $params['description'],
                    'amount' => $params['amount'],
                    'documents' => $params['doc'],
                    'payment_mode'=>$params['payment_mode'],
                    'fk_branchID' => $branchID,
                    'is_active' => 'yes'
                );

                $receiptID = transactionreceiptNumber($branchID);
                $transactionData = array(
                    'transaction_id' => $receiptID,
                    'transaction_amount' => $params['amount'],
                    'trans_type' => 'Credit',
                    'type' => $jwtData['role'],
                    'transaction_date' => date('Y-m-d'),
                    'fk_branchID' => $branchID,
                );
                if ($data = $this->IncomeExpenseModel->addincome($incomeData, $transactionData)) {
                    $incomeData['id'] = $data;
                    try {
                        $incomeData['voucher_id'] = $this->incomeexpenseaccountingservice->post(
                            IncomeExpenseAccountingService::TYPE_INCOME,
                            $incomeData,
                            (int) $params['ledger_id'],
                            (int) $params['payment_ledger_id'],
                            (int) $branchID,
                            (int) $jwtData['ID']
                        );
                    } catch (Throwable $e) {
                        // Keep income and accounts in step: undo the income if the voucher failed.
                        $this->IncomeExpenseModel->deleteIncome((int) $data);
                        log_message('error', 'Income::addincome voucher error: ' . $e->getMessage());
                        $this->response(500, 'Unable to post income to accounts: ' . $e->getMessage());
                    }
                    $incomeData['ledger_id'] = (int) $params['ledger_id'];
                    $incomeData['payment_ledger_id'] = (int) $params['payment_ledger_id'];
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $incomeData,
                        "msg" => "Income data added Successfully"
                    );
                } else {
                    http_response_code('404');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => NO_DATA_FOUND);
                }
                echo json_encode($arr);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function editincome()
    {
        $this->validateRequest('POST');
        $params = $params = $this->getJsonBody();
        if (empty($params['income_head']) || empty($params['name']) || empty($params['date']) || empty($params['amount'])) {
            $arr = array(
                'Status' => "Success",
                'data' => [],
                "msg" => REQUIRED_FIELD
            );
        } else {
            try {
                $jwtData = $this->getJwtData();
                $branchID = $jwtData['branchID'];
                $existing = $this->db->where('id', (int) ($params['id'] ?? 0))->where('fk_branchID', $branchID)->get('income')->row_array();
                if (!$existing) {
                    $this->response(404, NO_DATA_FOUND);
                }
                try {
                    $this->incomeexpenseaccountingservice->validate(IncomeExpenseAccountingService::TYPE_INCOME, $params['ledger_id'] ?? 0, $params['payment_ledger_id'] ?? 0, $params['amount']);
                } catch (InvalidArgumentException $e) {
                    $this->response(400, $e->getMessage());
                }

                $insertedData = array(
                    'inc_head_id' => $params['income_head'],
                    'name' => $params['name'],
                    'invoice_no' => $params['invoice_no'],
                    'date' => $params['date'],
                    'note' => $params['description'],
                    'amount' => $params['amount'],
                    'documents' => $params['doc'],
                );
                if ($image = $this->CommonModel->getimagebyID('documents', 'income', array('id' => $params['id']))) {
                    if ($image[0]['documents'] != " " || $image[0]['documents'] != null) {
                        if ($params['doc'] != $image[0]['documents']) {
                            $fileToDelete = 'uploads/branch/frontoffice/' . $image[0]['documents'];
                            if (file_exists($fileToDelete)) {
                                unlink($fileToDelete);
                            }
                        }
                    }
                }
                // Row existence is checked above; 0 affected rows (e.g. only the ledger changed) is still a success.
                if ($this->db->update('income', $insertedData, array('id' => $params['id'], 'fk_branchID' => $branchID))) {
                    $insertedData['id'] = $params['id'];
                    try {
                        $insertedData['voucher_id'] = $this->incomeexpenseaccountingservice->post(
                            IncomeExpenseAccountingService::TYPE_INCOME,
                            array_merge($existing, $insertedData),
                            (int) $params['ledger_id'],
                            (int) $params['payment_ledger_id'],
                            (int) $branchID,
                            (int) $jwtData['ID']
                        );
                    } catch (Throwable $e) {
                        log_message('error', 'Income::editincome voucher error: ' . $e->getMessage());
                        $this->response(500, 'Income updated, but posting to accounts failed: ' . $e->getMessage());
                    }
                    $insertedData['ledger_id'] = (int) $params['ledger_id'];
                    $insertedData['payment_ledger_id'] = (int) $params['payment_ledger_id'];
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => [$insertedData],
                        "msg" => "Income data updated Successfully"
                    );
                } else {
                    http_response_code('404');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                $this->response(401, $e->getMessage());
            }
        }

        echo json_encode($arr);
    }

    public function incomeTableList()
    {
        $this->validateRequest('GET');
        $page = $this->input->get('page');
        $perPage = $this->input->get('per_page');
        $all = $this->input->get('all');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if (isset($all) && $all == 'YES') {
                if ($data = $this->CommonModel->fetchfrontofficeAllDdata('income', $branchID)) {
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
            }

            $totalRows = $this->CommonModel->getTotalRows('income', $branchID);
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
                    if ($data = $this->IncomeExpenseModel->fetchIncometable($branchID, $offset, $perPage)) {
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
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function incomeShowdata()
    {
        $this->validateRequest('GET');
        $id = $this->input->get('id');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->CommonModel->showalldata('income', $id, $branchID)) {
                $this->response(200, "Fees type data", $data);
            } else {
                $this->response(400, NO_DATA_FOUND, []);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function deleteincome(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $jwtData = $this->getJwtData();
            $existing = $this->db->where('id', $id)->where('fk_branchID', $jwtData['branchID'])->get('income')->row_array();
            if (!$existing) {
                $this->response(400, PLEASE_TRY_AGAIN, []);
            }
            if ($data = $this->IncomeExpenseModel->deleteIncome($id)) {
                $this->incomeexpenseaccountingservice->deleteVoucher(isset($existing['voucher_id']) ? (int) $existing['voucher_id'] : null, (int) $jwtData['ID']);
                $this->response(200, DELETE_SUCCESSFULL, $data);
            } else {
                $this->response(400, PLEASE_TRY_AGAIN, []);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    //------------------------------------------INCOME HEAD--------------------------------------------//

    public function addincomehead()
    {
        $this->validateRequest('POST');
        $params = $params = $this->getJsonBody();
        if (empty($params['incomehead'])) {
            $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
        } else {
            try {
                $jwtData = $this->getJwtData();
                $branchID = $jwtData['branchID'];
                $data = array(
                    'income_category' => $params['incomehead'],
                    'description' => $params['description'],
                    'fk_branchID' => $branchID
                );
                if ($data = $this->CommonModel->data_insert('income_head', $data)) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => array(
                            'inserted_id' => $data,
                            'income_category' => $params['incomehead'],
                            'description' => $params['description'],
                            'fk_branchID' => $branchID
                        ),
                        "msg" => "Income head added Successfully"
                    );
                } else {
                    http_response_code('404');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                $this->response(401, $e->getMessage());
            }
        }
    }

    public function editincomehead()
    {
        $this->validateRequest('POST');
        $params = $params = $this->getJsonBody();
        if (empty($params['incomehead'])) {
            $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
        } else {
            try {
                $jwtData = $this->getJwtData();
                $branchID = $jwtData['branchID'];
                $data = array(
                    'income_category' => $params['incomehead'],
                    'description' => $params['description'],
                );
                if ($data = $this->CommonModel->data_update('income_head', $data, array('id' => $params['id']))) {
                    $arr = array(
                        'Status' => "Success",
                        'data' => array(
                            'id' => $params['id'],
                            'income_category' => $params['incomehead'],
                            'description' => $params['description'],
                            'fk_branchID' => $branchID
                        ),
                        "msg" => "Leave type updated Successfully"
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => PLEASE_TRY_AGAIN
                    );
                }
            } catch (Exception $e) {
                $this->response(401, $e->getMessage());
            }
        }

        echo json_encode($arr);
    }

    public function incomeheadDropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->CommonModel->getdropdown('income_head', $branchID, 'id', 'income_category')) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data,);
            } else {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }

        echo json_encode($arr);
    }

    public function incomeheadTableList()
    {
        $this->validateRequest('GET');
        $page = $this->input->get('page');
        $perPage = $this->input->get('per_page');
        $all = $this->input->get('all');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if (isset($all) && $all == 'YES') {
                if ($data = $this->CommonModel->fetchfrontofficeAllDdata('income_head', $branchID)) {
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
            }

            $totalRows = $this->CommonModel->getTotalRows('income_head', $branchID);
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
                    if ($data = $this->CommonModel->fetchfrontofficetable('income_head', $branchID, $offset, $perPage)) {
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
            $this->response(401, $e->getMessage());
        }

        echo json_encode($arr);
    }

    public function incomeheadShowdata()
    {
        $this->validateRequest('GET');
        $id = $this->input->get('id');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->CommonModel->showalldata('income_head', $id, $branchID)) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees type data");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }

        echo json_encode($arr);
    }

    public function deleteincomehead(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();
            if ($this->CommonModel->data_remove('income_head', array("id" => $id))) {
                http_response_code('200');
                $arr = new stdClass;
            } else {
                http_response_code('500');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }

        echo json_encode($arr);
    }

    public function searchincomebydates()
    {
        $this->validateRequest('GET');
        $page = $this->input->get('page');
        $perPage = $this->input->get('per_page');
        $fromDate = $this->input->get('from_date');
        $toDate = $this->input->get('to_date');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $totalRows = $this->IncomeExpenseModel->getTotalRowsofincome($branchID, $fromDate, $toDate);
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
                    if ($data = $this->IncomeExpenseModel->fetchRowsofincome($branchID, $offset, $perPage, $fromDate, $toDate)) {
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
            $this->response(401, $e->getMessage());
        }

        echo json_encode($arr);
    }
}
