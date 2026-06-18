<?php
if(!defined('BASEPATH')) {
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
    }

    public function addincome()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $params   = $this->input->post();
                if (empty($params['income_head']) || empty($params['name']) || empty($params['date']) || empty($params['amount'])) {
                    $arr = array(
                        'Status' => "Success",
                        'data' => [],
                        "msg" => REQUIRED_FIELD
                    );
                } else {

                    $income_data = array(
                        'inc_head_id' => $params['income_head'],
                        'name' => $params['name'],
                        'invoice_no' => $params['invoice_no'],
                        'date' => $params['date'],
                        'note' => $params['description'],
                        'amount' => $params['amount'],
                        'documents' => $params['doc'],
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
                    if ($data = $this->IncomeExpenseModel->addincome($income_data, $transactionData)) {
                        $income_data['id'] = $data;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $income_data,
                            "msg" => "Income data added Successfully"
                        );
                    } else {
                        http_response_code('404');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }
    public function editincome()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['income_head']) || empty($params['name']) || empty($params['date']) || empty($params['amount'])) {
                $arr = array(
                    'Status' => "Success",
                    'data' => [],
                    "msg" => REQUIRED_FIELD
                );
            } else {
                try {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $inserted_data = array(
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
                    if ($this->CommonModel->data_update('income', $inserted_data, array('id' => $params['id']))) {
                        $inserted_data['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => [$inserted_data],
                            "msg" => "Income data updated Successfully"
                        );
                    } else {
                        http_response_code('404');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    return;
                }
            }
        }
        echo json_encode($arr);
    }

    public function incomeTableList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $all = $this->input->get('all');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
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
                } else {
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
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function incomeShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->CommonModel->showalldata('income', $id, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees type data");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function deleteincome($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->IncomeExpenseModel->deleteIncome($id)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    //------------------------------------------INCOME HEAD--------------------------------------------//

    public function addincomehead()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['incomehead'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $branchID = $jwtData['ID'];
                    } else {
                        $branchID = $jwtData['branchID'];
                    }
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
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    return;
                }
            }
            echo json_encode($arr);
        }
    }
    public function editincomehead()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['incomehead'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $branchID = $jwtData['ID'];
                    } else {
                        $branchID = $jwtData['branchID'];
                    }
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
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    return;
                }
            }
            echo json_encode($arr);
        }
    }

    public function incomeheadDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->CommonModel->getdropdown('income_head', $branchID, 'id', 'income_category')) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function incomeheadTableList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $all = $this->input->get('all');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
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
                } else {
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
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function incomeheadShowdata()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->CommonModel->showalldata('income_head', $id, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees type data");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function deleteincomehead($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($this->CommonModel->data_remove('income_head', array("id" => $id))) {
                    http_response_code('200');
                    $arr = new stdClass;
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function searchincomebydates()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $from_date = $this->input->get('from_date');
            $to_date = $this->input->get('to_date');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->IncomeExpenseModel->getTotalRowsofincome($branchID, $from_date, $to_date);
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
                        if ($data = $this->IncomeExpenseModel->fetchRowsofincome($branchID, $offset, $perPage, $from_date, $to_date)) {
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
    }
}
