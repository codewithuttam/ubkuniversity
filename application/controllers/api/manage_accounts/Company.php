<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';

class Company extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Accounts_model');
        $this->load->model('Common_model');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }
    public function addcompany()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $params   = $this->input->post();
            if (empty($params['name']) || empty($params['pan_no']) || empty($params['phone']) || empty($params['state_id']) || empty($params['pincode']) || empty($params['tax_no']) || empty($params['fy_start']) || empty($params['fy_end'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "please enter all required field");
                echo json_encode($arr);
                exit;
            } else {
                try {
                    $header = $this->input->request_headers();

                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'fk_branchID' => $branchID,
                        'initial_name' => $params['initial_name'],
                        'name' => $params['name'],
                        'address' => $params['address'],
                        'phone' => $params['phone'],
                        'email' => $params['email'],
                        'state_id' => $params['state_id'],
                        'pincode' => $params['pincode'],
                        'pan_no' => $params['pan_no'],
                        'tax_no' => $params['tax_no'],
                        'fy_start' => $params['fy_start'],
                        'fy_end' => $params['fy_end'],
                        'country_id' => $params['country'],
                        'is_gst' => $params['is_gst'],
                        'bank_name' => $params['bank_name'],
                        'ac_no' => $params['ac_no'],
                        'branch_name' => $params['branch_name'],
                        'ifsc_code' => $params['ifsc_code']
                    );
                    if ($data = $this->Common_model->data_insert('company_accounts', $insert_array)) {

                        $sales_array = array(
                            'fk_companyID' => $data,
                            'name' => 'Sales Account',
                        );
                        $this->Common_model->data_insert('company_ledgers', $sales_array);

                        $purchase_array = array(
                            'fk_companyID' => $data,
                            'name' => 'Purchase Account',
                        );
                        $this->Common_model->data_insert('company_ledgers', $purchase_array);

                        if ($params['is_gst'] == 'Yes') {
                            $cgst_array_purchase = array(
                                'fk_companyID' => $data,
                                'name' => 'CGST',
                                'sign' => 'plus',
                                'rate' => '6%',
                                'type' => 'purchase',
                                'terms_type' => 'tax'
                            );

                            $sgst_array_purchase = array(
                                'fk_companyID' => $data,
                                'name' => 'SGST',
                                'sign' => 'plus',
                                'rate' => '6%',
                                'type' => 'purchase',
                                'terms_type' => 'tax',
                            );

                            $igst_array_purchase = array(
                                'fk_companyID' => $data,
                                'name' => 'IGST',
                                'sign' => 'plus',
                                'rate' => '18%',
                                'type' => 'purchase',
                                'terms_type' => 'tax',
                            );

                            $this->Common_model->data_insert('transaction_terms', $cgst_array_purchase);
                            $this->Common_model->data_insert('transaction_terms', $sgst_array_purchase);
                            $this->Common_model->data_insert('transaction_terms', $igst_array_purchase);


                            $cgst_array_sell = array(
                                'fk_companyID' => $data,
                                'name' => 'CGST',
                                'sign' => 'plus',
                                'rate' => '6%',
                                'type' => 'sell',
                                'terms_type' => 'tax'
                            );

                            $sgst_array_sell = array(
                                'fk_companyID' => $data,
                                'name' => 'SGST',
                                'sign' => 'plus',
                                'rate' => '6%',
                                'type' => 'sell',
                                'terms_type' => 'tax',
                            );

                            $igst_array_sell = array(
                                'fk_companyID' => $data,
                                'name' => 'IGST',
                                'sign' => 'plus',
                                'rate' => '18%',
                                'type' => 'sell',
                                'terms_type' => 'tax',
                            );

                            $this->Common_model->data_insert('transaction_terms', $cgst_array_sell);
                            $this->Common_model->data_insert('transaction_terms', $sgst_array_sell);
                            $this->Common_model->data_insert('transaction_terms', $igst_array_sell);
                        }

                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "New Company Accounts & Ledger added Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
                    }
                    echo json_encode($arr);
                    exit;
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
        }
    }

    public function editcompany()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();

            if (empty($params['name']) || empty($params['pan_no']) || empty($params['phone']) || empty($params['state_id']) || empty($params['pincode']) || empty($params['tax_no']) || empty($params['fy_start']) || empty($params['fy_end'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "Please enter all required fields");
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);

                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'initial_name' => $params['initial_name'],
                        'name' => $params['name'],
                        'address' => $params['address'],
                        'phone' => $params['phone'],
                        'email' => $params['email'],
                        'state_id' => $params['state_id'],
                        'pincode' => $params['pincode'],
                        'pan_no' => $params['pan_no'],
                        'tax_no' => $params['tax_no'],
                        'fy_start' => $params['fy_start'],
                        'fy_end' => $params['fy_end'],
                        'is_gst' => $params['is_gst'],
                        'bank_name' => $params['bank_name'],
                        'ac_no' => $params['ac_no'],
                        'branch_name' => $params['branch_name'],
                        'ifsc_code' => $params['ifsc_code']
                    );
                    // print_r($insert_array);exit;
                    if ($data = $this->Common_model->data_update('company_accounts', $insert_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Your Company updated Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    public function getcompanydatabyid()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->getdatabyID('company_accounts', array('id' => $id))) {
                    // print_r($data);exit;
                    http_response_code('200');
                    //$arr = array('Status' => "Success",'data' => $,"msg" => "visitor book");
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function deletecompany($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('company_accounts', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function companyaccountsdropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->getdropdown('company_accounts', $branchID, 'id', 'name')) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array();
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function companytable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Common_model->getTotalRows("company_accounts", $branchID);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => "Invalid page number.");
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($data = $this->Common_model->fetchfrontofficetable('company_accounts', $branchID, $offset, $perPage)) {

                            foreach ($data as &$entry) {
                                $ledger_detail = $this->Accounts_model->getdataIDbyID($entry['state_id'], 'states', 'name');
                                $entry['state_name'] = $ledger_detail[0]['name'];
                            }

                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
                        }
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getcountry()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Accounts_model->getcountrydropdown('country_code', 'id', 'name')) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array();
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getstate()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $c_id = $this->input->get('c_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Accounts_model->getcountrydropdown('states', 'id', 'name', array('country_id' => $c_id))) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array();
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
}
