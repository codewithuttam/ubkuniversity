<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');
require APPPATH . '/libraries/CreatorJwt.php';

class Voucher extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        // header('Content-Type: application/json'); 
        //date_default_timezone_set("Asia/Kolkata");
        $this->load->model('Accounts_model');
        $this->load->model('Common_model');
        $this->load->model('Voucher_model');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }


    public function index()
    {

         $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $params   = $this->input->post();
            // $params = json_decode(file_get_contents('php://input'), true);
          // print_r($params);exit;

            if (empty($params['name']) || empty($params['fk_voucherType_id'])) {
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
                        'fk_companyID' =>  $this->input->post('fk_companyID'),
                        'name' => $this->input->post('name'),
                        'fk_voucherType_id' => $this->input->post('fk_voucherType_id'),
                        'abreviation' => $this->input->post('abreviation'),
                        'active_voucher' =>  $this->input->post('active_voucher'),
                        'voucher_numberic' => $this->input->post('voucher_numberic'),
                        'alter_additional' => $this->input->post('alter_additional'),
                        'starting_no' => $this->input->post('starting_no'),
                        'prefix' => $this->input->post('prefix'),
                        'suffix' => $this->input->post('suffix'),
                        'optional_voucher'=> $this->input->post('optional_voucher'),
                    );
                 //  print_r($insert_array);
                    if ($data = $this->Accounts_model->data_insert('vouchers', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Voucher Type added Successfully");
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
    public function updateVoucher()
    {

         $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $params   = $this->input->post();
            // $params = json_decode(file_get_contents('php://input'), true);
          // print_r($params);exit;

            if (empty($params['name']) || empty($params['fk_voucherType_id'])) {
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
                      $id= $this->input->post('id');
                      $insert_array = array(
                        'fk_companyID' =>  $this->input->post('fk_companyID'),
                        'name' => $this->input->post('name'),
                        'fk_voucherType_id' => $this->input->post('fk_voucherType_id'),
                        'abreviation' => $this->input->post('abreviation'),
                        'active_voucher' =>  $this->input->post('active_voucher'),
                        'voucher_numberic' => $this->input->post('voucher_numberic'),
                        'alter_additional' => $this->input->post('alter_additional'),
                        'starting_no' => $this->input->post('starting_no'),
                        'prefix' => $this->input->post('prefix'),
                        'suffix' => $this->input->post('suffix'),
                        'optional_voucher'=> $this->input->post('optional_voucher'),
                    );
                 //  print_r($insert_array);
                    if ($data = $this->Common_model->data_update('vouchers', $insert_array,array('id'=>$id))) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Voucher Type Updated Successfully");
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
    public function voucherType()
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
                if ($data = $this->Common_model->getdropdownaAll('voucher_type','id','name')) {
                    // print_r($data);exit;
                    http_response_code('200');
                   // $arr = array('Status' => "Success",'data' => $,"msg" => "visitor book");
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

    public function addVoucher()
    {

         $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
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
                
                if ($data = $this->Common_model->getdropdownaAll('voucher_type','id','name')) {
                    // print_r($data);exit;
                    http_response_code('200');
                   // $arr = array('Status' => "Success",'data' => $,"msg" => "visitor book");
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
 public function vouchertable()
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

                $totalRows = $this->Accounts_model->getTotalRows("vouchers", $company_id);
                 //echo   $totalRows; exit;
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

                        if ($data = $this->Voucher_model->vouchers($company_id, $offset, $perPage)) {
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
    public function getvoucherById()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('id');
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
                 $data= $this->Common_model->fetch_all_table_new('vouchers',array('id'=>$id,'fk_companyID'=>$company_id));
                 $arr= array('status'=>'Success','data'=>$data);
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




}