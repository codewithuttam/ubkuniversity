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
class AdminLogin extends CI_Controller
{
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Admin_model');
            $this->load->model('Branch_model');
            $this->load->model('Common_model');
            $this->load->model('Menu_model');
        }
        public function index()
        { 
            
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' =>BAD_REQUEST));
            } else {
                $params = json_decode(file_get_contents('php://input'), true);
                $email = $params['email'];
                $password = $params['password'];
                if (empty($email)) {
                    $arr = array('Status' => 400, 'data' => [],
                    'authToken' => '','message' => 'Please enter email');
                }elseif(empty($password)){
                    $arr = array('Status' => 400, 'data' => [],
                    'authToken' => '','message' => 'Please enter password');
                }else{ 
                    if ($data = $this->Admin_model->adminLogin($email)) {
                        $storedHashedPassword = $data[0]['Password'];
                        $id = $data[0]['id'];
                        if (password_verify($password, $storedHashedPassword)) {
                            $tokenData['uniqueId'] = $email;
                            $tokenData['ID'] = $id;
                            $tokenData['role'] = 'admin';
                            $tokenData['timeStamp'] = Date('Y-m-d h:i:s');
                            $jwtToken = $this->objOfJwt->GenerateToken($tokenData);
                            $arr = array(
                                'Status' => "Success",
                                'data' => [$data],
                                'authToken' => $jwtToken,
                                "message" => "LoginSuccessful"
                            );
                        } else {
                            $arr = array('Status' => "Failed",'data' => [],'authToken' => '',"message" => INCORRECT_PASSWORD);
                        }
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'authToken' => '',
                            "message" => USER_NOT_FOUND
                        );
                    }
                }
                echo json_encode($arr);
            }
        }
        public function adminpasslogin()
        { 
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $params = json_decode(file_get_contents('php://input'), true);
                $email = $params['email'];
                $password = $params['password'];
                if (empty($email)) {
                    $arr = array('Status' => 400, 'data' => [],
                    'authToken' => '','message' => 'Please enter email');
                }elseif(empty($password)){
                    $arr = array('Status' => 400, 'data' => [],
                    'authToken' => '','message' => 'Please enter password');
                }else{ 
                    if ($data = $this->Admin_model->adminLogin($email)) {
                        $storedHashedPassword = $data[0]['Password'];
                        
                        if($password==$storedHashedPassword) {
                            $id = $data[0]['id'];
                            $tokenData['uniqueId'] = $email;
                            $tokenData['ID'] = $id;
                            $tokenData['role'] = 'admin';
                            $tokenData['timeStamp'] = Date('Y-m-d h:i:s');
                            $jwtToken = $this->objOfJwt->GenerateToken($tokenData);
                            $arr = array(
                                'Status' => "Success",
                                'data' => [$data],
                                'authToken' => $jwtToken,
                                "message" => "LoginSuccessful"
                            );
                        } else {
                            $arr = array('Status' => "Failed",'data' => [],'authToken' => '',"message" => "Incorrect password");
                        }
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'authToken' => '',
                            "message" => "User not found"
                        );
                    }
                }
                echo json_encode($arr);
            }
        }
    public function BranchPassLogin()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $email = $params['email'];
            $password = $params['password'];
            if (empty($email)) {
                $arr = array('status' => 400, 'message' => 'please enter email');
            } elseif (empty($password)) {
                $arr = array('status' => 400, 'message' => 'please enter password');
            } else {
                if ($data = $this->Branch_model->BranchLogin($email)) {
                    $storedHashedPassword = $data[0]['password'];
                    $branchID = $data[0]['branch_id'];
                    $receipt_info = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                    $getadminData = $this->Branch_model->getAdminId($branchID);
                    $data[0]['admin_type'] = $getadminData[0]['admin_type'];
                    $data[0]['admin_id'] = $getadminData[0]['fk_admin_id'];
                    if ($password==$storedHashedPassword) {
                        $genral_settings = $this->Branch_model->genral_settings($branchID);
                        $board_name = $this->Common_model->fetch_all_table_new('affliated_boards', array('id' => $genral_settings[0]['affliated_board_id']));
                        $genral_settings[0]['board_name'] = @$board_name[0]['name'];
                        $active_sessionData = $this->Branch_model->active_session($branchID);
                        $academy_session = $this->Branch_model->active_academy_session($branchID);
                        if ($data[0]['type_branch'] == 'single_branch') {
                            $ID = $branchID;
                            $roll = 'school';
                        } else {
                            $ID = $data[0]['ID'];
                            $roll = 'staff';
                        }
                        $tokenData['ID'] = $ID;
                        $tokenData['branchID'] = $branchID;
                        $tokenData['session'] = $branchID;
                        $tokenData['uniqueId'] = $email;
                        $tokenData['role'] = $roll;
                        $tokenData['active_session'] = @$active_sessionData[0]['session_id'];
                        $tokenData['timeStamp'] = Date('Y-m-d h:i:s');

                        $jwtToken = $this->objOfJwt->GenerateToken($tokenData);
                        if ($data[0]['type_branch'] == 'single_branch') {
                            $menu_data =  $this->Menu_model->getMenuList($branchID);
                            foreach ($menu_data as $menu_key => $menu) {
                                if ($sub_menu_data = $this->Menu_model->getSubmenulist($menu['menu_id'])) {
                                    $menu_data[$menu_key]['sub_menu'] = $sub_menu_data;
                                }
                            }
                        } else {
                            if ($menu_data = $this->Menu_model->getAdminPermissionMenu($getadminData[0]['fk_admin_id'], $data[0]['type_branch'])) {
                                foreach ($menu_data as $menu_key => $menu) {
                                    $submenu_data = $this->Admin_model->getSubmenubyMenuidExistingBranch($getadminData[0]['fk_admin_id'], $menu['menu_id'], $data[0]['type_branch']);
                                    $menu_data[$menu_key]["sub_menu"] = $submenu_data;
                                }
                            }
                        }
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            'authToken' => $jwtToken,
                            'menu_permission' => $menu_data,
                            'genrall_settings' => $genral_settings,
                            'receipt_info' => $receipt_info,
                            'academy_session' => $academy_session,
                            "msg" => "Login Successful"
                        );
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "Incorrect password"
                        );
                    }
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => "User not found"
                    );
                }
            }
            echo json_encode($arr);
        }
    }
}
