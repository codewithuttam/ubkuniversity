<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';

class Ledgers extends CI_Controller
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
    public function addLedgerNew()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $params   = $this->input->post();;exit;
            if (empty($params['name']) || empty($params['ledger_under'])) {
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
                    $maintain_bilbybill =  isset($params['maintain_bilbybill']) && !empty($params['maintain_bilbybill']) ? $params['maintain_bilbybill'] : 'not_required';
                    $bank_details =  isset($params['bank_details']) && !empty($params['bank_details']) ? json_encode($params['bank_details']) : '';
                    $tax_information =  isset($params['tax_information']) && !empty($params['tax_information']) ? json_encode($params['tax_information']) : '';
                    $tax_registration_details = json_encode($this->input->post('tax_registration_details'));
                    $insert_array = array(
                        'fk_companyID' =>  $this->input->post('fk_companyID'),
                        'name' => $this->input->post('name'),
                        'ledger_under' => $this->input->post('ledger_under'),
                        'maintain_bilbybill' => $maintain_bilbybill,
                        'default_credit_period' => isset($params['default_credit_period']) && !empty($params['default_credit_period']) ? $params['default_credit_period'] : 0,
                        'address' => $this->input->post('address'),
                        'mailing_name' => $this->input->post('mailing_name'),
                        'pincode' => $this->input->post('pincode'),
                        'country_id' => $this->input->post('country_id'),
                        'state_id' => $this->input->post('state_id'),
                        'hsn_code' => $this->input->post('hsn_code'),
                        'gst_applicable' => $this->input->post('gst_applicable'),
                        'gst_rate' => $this->input->post('gst_rate'),
                        'bank_details_provided' => $this->input->post('bank_details_provided'),
                        'bank_details' => $bank_details,
                        'tax_information' => $tax_information,
                        'tax_registration_details' => $tax_registration_details,
                        'ledger_type' => $this->input->post('ledger_type')
                    );
                    //  print_r($insert_array);
                    if ($data = $this->Accounts_model->data_insert('ledger', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Ledger added Successfully");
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

    public function editLedgerNew()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $params   = $this->input->post();
            // $params = json_decode(file_get_contents('php://input'), true);
            // print_r($params);exit;

            if (empty($params['name']) || empty($params['ledger_under'])) {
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
                    $maintain_bilbybill =  isset($params['maintain_bilbybill']) && !empty($params['maintain_bilbybill']) ? $params['maintain_bilbybill'] : 'not_required';
                    $bank_details =  isset($params['bank_details']) && !empty($params['bank_details']) ? json_encode($params['bank_details']) : '';
                    $tax_information =  isset($params['tax_information']) && !empty($params['tax_information']) ? json_encode($params['tax_information']) : '';
                    $tax_registration_details = json_encode($this->input->post('tax_registration_details'));
                    $insert_array = array(
                        'fk_companyID' =>  $this->input->post('fk_companyID'),
                        'name' => $this->input->post('name'),
                        'ledger_under' => $this->input->post('ledger_under'),
                        'maintain_bilbybill' => $maintain_bilbybill,
                        'default_credit_period' => isset($params['default_credit_period']) && !empty($params['default_credit_period']) ? $params['default_credit_period'] : 0,
                        'address' => $this->input->post('address'),
                        'mailing_name' => $this->input->post('mailing_name'),
                        'pincode' => $this->input->post('pincode'),
                        'country_id' => $this->input->post('country_id'),
                        'state_id' => $this->input->post('state_id'),
                        'hsn_code' => $this->input->post('hsn_code'),
                        'gst_applicable' => $this->input->post('gst_applicable'),
                        'gst_rate' => $this->input->post('gst_rate'),
                        'bank_details_provided' => $this->input->post('bank_details_provided'),
                        'bank_details' => $bank_details,
                        'tax_information' => $tax_information,
                        'tax_registration_details' => $tax_registration_details,
                        'ledger_type' => $this->input->post('ledger_type')
                    );
                    if ($data = $this->Accounts_model->data_update('ledger', $insert_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Ledger updated Successfully");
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

    public function  ledgerdropdownNew()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                //prob
                if ($data = $this->Accounts_model->ledgerdropdownNew($company_id)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }


    //                     
    public function getledgerdatabyidNew()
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
                if ($data = $this->Accounts_model->getledgerdatabyidNew($id)) {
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

    public function getPartyLedgerAccountNameDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($account_type_id = $this->Accounts_model->getTransactionAccountData($company_id, array('sundry_creditors', 'sundry_debtors'))) {
                    $data = $this->Accounts_model->transactionAccountsDropdown('ledger', array_column($account_type_id, 'id'), 'id as value, name as label, ledger.*', $company_id);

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


    public function getTransactionLedgerDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            $ac_category = $this->input->get('ac_category');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($account_type_id = $this->Accounts_model->getTransactionAccountData($company_id, array($ac_category))) {
                    $data = $this->Accounts_model->transactionAccountsDropdown('ledger', array_column($account_type_id, 'id'), 'id as value, name as label, ledger.*', $company_id);

                    http_response_code('200');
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

    public function getTaxesLedgerDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($account_type_id = $this->Accounts_model->getTransactionAccountData($company_id, array('taxes'))) {
                    $data = $this->Accounts_model->transactionAccountsDropdown('ledger', array_column($account_type_id, 'id'), 'id as value, name as label, ledger.*', $company_id);

                    http_response_code('200');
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

    public function getLedgerDataByLedgerType()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            $ledger_type = $this->input->get('ledger_type');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Accounts_model->getDropdownBycondition($company_id, array('ledger_type' => $ledger_type), 'ledger', 'id as value, name as label,ledger.*')) {
                    http_response_code('200');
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

    /*---------old Leger Delete Once Complete the new---------------------*/
    public function addledger()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $params   = $this->input->post();
            // $params = json_decode(file_get_contents('php://input'), true);
            // print_r($params);exit;

            if (empty($params['ac_name']) || empty($params['ac_category']) || empty($params['group_id']) || empty($params['pan_no']) || empty($params['tax_number']) || empty($params['phone']) || empty($params['address'])) {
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
                        'fk_companyID' => $params['fk_companyID'],
                        'ac_name' => $params['ac_name'],
                        'ac_category' => $params['ac_category'],
                        'group_id' => $params['group_id'],
                        'pan_no' => $params['pan_no'],
                        'tax_number' => $params['tax_number'],
                        'phone' => $params['phone'],
                        'email' => $params['email'],
                        'address' => $params['address'],
                        'state_id' => $params['state_id'],
                        'country_id' => $params['country_id'],
                    );
                    $check_pan = $this->Accounts_model->commonChecks('ledger_accounts', array('pan_no' => $params['pan_no']));
                    $check_tax_no = $this->Accounts_model->commonChecks('ledger_accounts', array('tax_number' => $params['tax_number']));
                    $check_phone = $this->Accounts_model->commonChecks('ledger_accounts', array('phone' => $params['phone']));

                    if ($check_pan === true) {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "An Account using this PAN Number Already exists!");
                        echo json_encode($arr);
                        exit;
                    } else if ($check_tax_no === true) {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "An Account using this Tax Number Already exists!");
                        echo json_encode($arr);
                        exit;
                    } else if ($check_phone === true) {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "An Account using this Phone Number Already exists!");
                        echo json_encode($arr);
                        exit;
                    } else {
                        if ($data = $this->Common_model->data_insert('ledger_accounts', $insert_array)) {
                            $insert_array['id'] = $data;
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Ledger added Successfully");
                        } else {
                            http_response_code('500');
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
                        }
                        echo json_encode($arr);
                        exit;
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
        }
    }

    public function editledger()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();

            if (empty($params['ac_name']) || empty($params['ac_category']) || empty($params['group_id']) || empty($params['pan_no']) || empty($params['tax_number']) || empty($params['phone']) || empty($params['address'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "Please enter all required field");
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
                        'fk_companyID' => $params['fk_companyID'],
                        'ac_name' => $params['ac_name'],
                        'ac_category' => $params['ac_category'],
                        'group_id' => $params['group_id'],
                        'pan_no' => $params['pan_no'],
                        'tax_number' => $params['tax_number'],
                        'phone' => $params['phone'],
                        'email' => $params['email'],
                        'address' => $params['address'],
                        'state_id' => $params['state_id'],
                        'country_id' => $params['country_id'],
                    );
                    $check_pan = $this->Accounts_model->commonChecks('ledger_accounts', array('pan_no' => $params['pan_no']));
                    $check_tax_no = $this->Accounts_model->commonChecks('ledger_accounts', array('tax_number' => $params['tax_number']));
                    $check_phone = $this->Accounts_model->commonChecks('ledger_accounts', array('phone' => $params['phone']));

                    if ($check_pan === true) {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "An Account using this PAN Number Already exists!");
                        echo json_encode($arr);
                        exit;
                    } else if ($check_tax_no === true) {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "An Account using this Tax Number Already exists!");
                        echo json_encode($arr);
                        exit;
                    } else if ($check_phone === true) {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "An Account using this Phone Number Already exists!");
                        echo json_encode($arr);
                        exit;
                    } else {
                        if ($data = $this->Common_model->data_update('ledger_accounts', $insert_array, array('id' => $params['id']))) {
                            $insert_array['id'] = $params['id'];
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Ledger updated Successfully");
                        } else {
                            http_response_code('500');
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
                        }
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

    public function getledgerdatabyid()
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
                if ($data = $this->Common_model->getdatabyID('ledger_accounts', array('id' => $id))) {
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

    public function deleteledger($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('ledger_accounts', array("id" => $id))) {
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

    public function ledgerdropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            $ledger_type = $this->input->get('type');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                //prob
                if ($data = $this->Accounts_model->getdropdownbyclause('ledger_accounts', $company_id, 'id', 'ac_name', 'ac_category', array($ledger_type, 'both'))) {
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

    public function allLedgerdropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                //prob
                if ($data = $this->Accounts_model->getdropdownbyclause('ledger_accounts', $company_id, 'id', 'ac_name', 'ac_category', array('vendor', 'both', 'customer'))) {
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

    public function gettaxdetailsbyledger()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $ledger_id   = $this->input->get('ledger_id');
            $company_id = $this->input->get('company_id');
            $type = $this->input->get('type');

            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $company_tax = $this->Accounts_model->getdataIDbyID($company_id, 'company_accounts', 'is_gst');
                $company_gst = $company_tax[0]['is_gst'];

                if ($company_gst == 'yes') {
                    $check_data = $this->Accounts_model->checkTaxType($company_id, $ledger_id);
                    $check_pan = $check_data[0]['pan_no'];
                    $check_type = $check_data[0]['type'];
                    $check_amount = $check_data[0]['amount'];

                    if ($check_data[0]['company_state'] == $check_data[0]['ledger_state']) {
                        $data['transaction_terms'] = $this->Accounts_model->gettaxdata($company_id, $type, 'yes');
                        $tax_type = 'GST';
                    } else {
                        $data['transaction_terms'] = $this->Accounts_model->gettaxdata($company_id, $type, 'no');
                        $tax_type = 'IGST';
                    }
                    $data['ledger_details'] = [
                        'ledger_pan' => $check_pan,
                        'opening_ledger_type' => $check_type,
                        'opening_ledger_amount' => $check_amount,
                        'tax_type' => $tax_type
                    ];
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [$data], "msg" => "Terms & Ledger Data Fetched Successfully!");
                } else if ($company_gst == 'no') {

                    $check_data = $this->Accounts_model->checkTaxType($company_id, $ledger_id);
                    $data['ledger_details'] = [
                        'ledger_pan' => $check_data[0]['pan_no'],
                        'opening_ledger_type' => $check_data[0]['type'],
                        'opening_ledger_amount' => $check_data[0]['amount'],
                        'is_gst' => 'no',
                        'tax_type' => 'other'
                    ];
                    $data['transaction_terms'] = $this->Common_model->getdatabyID('transaction_terms', array('fk_companyID' => $company_id, 'type' => $type));
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [$data], "msg" => "Ledger Data Fetched Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
                }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function ledgertable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                //prob

                $totalRows = $this->Accounts_model->getTotalRows("ledger_accounts", $company_id);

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

                        if ($data = $this->Accounts_model->ledgertable($company_id, $offset, $perPage)) {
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

    // sub-ledger functionalities

    public function addsubledger()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $params   = $this->input->post();
            // $params = json_decode(file_get_contents('php://input'), true);
            // print_r($params);exit;

            if (empty($params['fk_ledgerID']) || empty($params['sub_name']) || empty($params['tax_number']) || empty($params['pan_no'])) {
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
                        'fk_ledgerID' => $params['fk_ledgerID'],
                        'fk_companyID' => $params['fk_companyID'],
                        'sub_name' => $params['sub_name'],
                        'pan_no' => $params['pan_no'],
                        'address' => $params['address'],
                        'phone' => $params['phone'],
                        'city' => $params['city'],
                        'tax_number' => $params['tax_number'],
                    );
                    if ($data = $this->Common_model->data_insert('sub_ledger_accounts', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Sub-Ledger added Successfully");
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

    public function editsubledger()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();

            if (empty($params['fk_ledgerID']) || empty($params['sub_name']) || empty($params['tax_number']) || empty($params['pan_no'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "Please enter all required field");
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
                        'fk_ledgerID' => $params['fk_ledgerID'],
                        'fk_companyID' => $params['fk_companyID'],
                        'sub_name' => $params['sub_name'],
                        'pan_no' => $params['pan_no'],
                        'address' => $params['address'],
                        'phone' => $params['phone'],
                        'city' => $params['city'],
                        'tax_number' => $params['tax_number'],
                    );
                    if ($data = $this->Common_model->data_update('sub_ledger_accounts', $insert_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Sub-Ledger updated Successfully");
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

    public function getsubledgerdatabyid()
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
                if ($data = $this->Common_model->getdatabyID('sub_ledger_accounts', array('id' => $id))) {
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

    public function deletesubledger($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('sub_ledger_accounts', array("id" => $id))) {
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

    public function subledgerdropdown()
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
                $ledger_id = $this->input->get('ledger_id');
                $company_id   = $this->input->get('company_id');
                if (!empty($ledger_id)) {
                    //prob
                    if ($data = $this->Accounts_model->getdropdownbyledger($ledger_id, $company_id)) {
                        http_response_code('200');
                        echo json_encode($data);
                        exit;
                    } else {
                        $arr = array();
                    }
                } else {
                    //prob
                    if ($data = $this->Accounts_model->getdropdown('sub_ledger_accounts', $company_id, 'id', 'sub_name')) {
                        http_response_code('200');
                        echo json_encode($data);
                        exit;
                    } else {
                        $arr = array();
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function subledgertable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $company_id = $this->input->get('company_id');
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
                //prob
                $totalRows = $this->Accounts_model->getTotalRows("sub_ledger_accounts", $company_id);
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
                        //prob
                        if ($data = $this->Accounts_model->fetchsubledgertable($company_id, $offset, $perPage)) {

                            foreach ($data as &$entry) {
                                $ledger_detail = $this->Accounts_model->getdataIDbyID($entry['fk_ledgerID'], 'ledger_accounts', 'ac_name,pan_no,tax_number');
                                $entry['ledger_ac_name'] = $ledger_detail[0]['ac_name'];
                                $entry['ledger_pan'] = $ledger_detail[0]['pan_no'];
                                $entry['ledger_tax'] = $ledger_detail[0]['tax_number'];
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

    //opening ledger account functionalities

    public function openledgeraccount()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $params   = $this->input->post();
            // $params = json_decode(file_get_contents('php://input'), true);
            // print_r($params);exit;

            if (empty($params['fk_ledgerID']) || empty($params['type']) || empty($params['amount'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "Please enter all required field");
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
                        'fk_ledgerID' => $params['fk_ledgerID'],
                        'fk_companyID' => $params['fk_companyID'],
                        'type' => $params['type'],
                        'amount' => $params['amount'],
                    );
                    if ($data = $this->Common_model->data_insert('opening_ledgers', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Ledger Opened added Successfully");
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

    public function editopenledgeraccount()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();

            if (empty($params['fk_ledgerID']) || empty($params['type']) || empty($params['amount'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "Please enter all required field");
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
                        'fk_ledgerID' => $params['fk_ledgerID'],
                        'fk_companyID' => $params['fk_companyID'],
                        'type' => $params['type'],
                        'amount' => $params['amount'],
                    );
                    if ($data = $this->Common_model->data_update('opening_ledgers', $insert_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Ledger updated Successfully");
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

    public function getopeningledgerdatabyid()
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
                if ($data = $this->Common_model->getdatabyID('opening_ledgers', array('id' => $id))) {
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

    public function openingledgertable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
        } else {
            $header = $this->input->request_headers();
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $company_id = $this->input->get('company_id');

            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                // print_r($jwtData);exit;
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $totalRows = $this->Accounts_model->getTotalRows("opening_ledgers", $company_id);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data1111 found.");
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => "Invalid page number.");
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($data = $this->Accounts_model->fetchopeningledgertable($company_id, $offset, $perPage)) {

                            foreach ($data as &$entry) {
                                $ledger_detail = $this->Accounts_model->getdataIDbyID($entry['fk_ledgerID'], 'ledger_accounts', 'ac_name,pan_no,tax_number');
                                $entry['ledger_ac_name'] = $ledger_detail[0]['ac_name'];
                                $entry['ledger_pan'] = $ledger_detail[0]['pan_no'];
                                $entry['ledger_tax'] = $ledger_detail[0]['tax_number'];
                            }

                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data2222 found.");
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

    public function deleteopeningledger($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('opening_ledgers', array("id" => $id))) {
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


    //vendor ledger reports

    public function vendorledgerreports()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            $ledger_id = $this->input->get('ledger_id');
            $start_date = $this->input->get('start_date');
            $end_date = $this->input->get('end_date');
            $search = $this->input->get('search');

            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                //prob
                if ($data = $this->Accounts_model->getTransactionReports('purchase_entries pe', $company_id, $ledger_id, $start_date, $end_date, $search)) {

                    foreach ($data as &$entry) {
                        if ($entry['opening_ledger_type'] == 'credit') {
                            $entry['opening_debit_amt'] = 0;
                        } else if ($entry['opening_ledger_type'] == 'debit') {
                            $entry['opening_credit_amt'] = 0;
                        }
                        // if (empty($ledger_id)) {
                        //     $entry['product_data'] =  $this->Accounts_model->getTotalRows('purchase_invoice', $company_id);
                        // }else{
                        //     $entry['product_data'] =  $this->Accounts_model->getTotalRows('purchase_invoice', $company_id, array('')
                        // }
                    }

                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function vendorledgerreportsDetail()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            $ledger_id = $this->input->get('ledger_id');
            $start_date = $this->input->get('start_date');
            $end_date = $this->input->get('end_date');
            $search = $this->input->get('search');

            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $data = [];
                $total = 0;
                //prob
                if ($response = $this->Accounts_model->getTransactionEntryDetails('purchase_entries', array('fk_ledgerID' => $ledger_id, 'fk_companyID' => $company_id), $search, $start_date, $end_date)) {

                    foreach ($response as $key => $res) {
                        $total += $response[$key]['total_amount'];

                        $data[$key] = array(
                            'purchase_id' => $res['id'],
                            'fk_companyID' => $res['fk_companyID'],
                            'fk_ledgerID' => $res['fk_ledgerID'],
                            'bill_no' => $res['bill_no'],
                            'invoice_no' => $res['invoice_no'],
                            'bill_amount' => $res['total_amount'],
                            'payment_mode' => $res['payment_mode'],
                            'date' => $res['date'],
                            'balance' => number_format($total, 2)
                        );
                    }

                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    //customer ledger reports

    public function customerledgerreports()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            $ledger_id = $this->input->get('ledger_id');
            $start_date = $this->input->get('start_date');
            $end_date = $this->input->get('end_date');
            $search = $this->input->get('search');

            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                //prob
                if ($data = $this->Accounts_model->getTransactionReports('sell_entries pe', $company_id, $ledger_id, $start_date, $end_date, $search)) {

                    foreach ($data as &$entry) {
                        if ($entry['opening_ledger_type'] == 'credit') {
                            $entry['opening_debit_amt'] = 0;
                        } else if ($entry['opening_ledger_type'] == 'debit') {
                            $entry['opening_credit_amt'] = 0;
                        }
                    }
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function customerledgerreportsDetail()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            $ledger_id = $this->input->get('ledger_id');
            $start_date = $this->input->get('start_date');
            $end_date = $this->input->get('end_date');
            $search = $this->input->get('search');

            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $data = [];
                $total = 0;
                //prob
                if ($response = $this->Accounts_model->getTransactionEntryDetails('sell_entries', array('fk_ledgerID' => $ledger_id, 'fk_companyID' => $company_id), $search, $start_date, $end_date)) {

                    foreach ($response as $key => $res) {
                        $total += $response[$key]['total_amount'];

                        $data[$key] = array(
                            'sell_id' => $res['id'],
                            'fk_companyID' => $res['fk_companyID'],
                            'fk_ledgerID' => $res['fk_ledgerID'],
                            'bill_no' => $res['bill_no'],
                            'invoice_no' => $res['invoice_no'],
                            'bill_amount' => $res['total_amount'],
                            'payment_mode' => $res['payment_mode'],
                            'date' => $res['date'],
                            'balance' => number_format($total, 2)
                        );
                    }

                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    //other ledger reports(company sales & purchase)

    public function othersledgerreports()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $company_id = $this->input->get('company_id');
            $ledger_id = $this->input->get('ledger_id');

            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                //prob
                if ($data = $this->Accounts_model->getTransactionReports('sell_entries pe', $company_id, $ledger_id, array('is_default' => '1'))) {

                    foreach ($data as &$entry) {
                        if ($entry['opening_ledger_type'] == 'credit') {
                            $entry['opening_debit_amt'] = 0;
                        } else if ($entry['opening_ledger_type'] == 'debit') {
                            $entry['opening_credit_amt'] = 0;
                        }
                    }

                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }


    /*---------EMD HERE old Leger Delete Once Complete the new END HERE---------------------*/
}
