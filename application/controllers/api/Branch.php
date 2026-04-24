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
class Branch extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Branch_model');
        $this->load->model('SuperAdmin_model');
        $this->load->model('Admin_model');
        $this->load->model('Academy_model');
        $this->load->model('Frontoffice_model');
        $this->load->model('Menu_model');
        $this->load->model('Common_model');
    }


    
    public function BranchLogin()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            if (empty($params)) {
                $params = $this->input->post();
            }
            $email = isset($params['email']) ? trim($params['email']) : '';
            $password = isset($params['password']) ? $params['password'] : '';
            
            if ($email === '' || !is_string($email)) {
                $arr = array('status' => 400, 'message' => 'please enter email');
            } 
            else if ($password === '' || !is_string($password)) {
                $arr = array('status' => 400, 'message' => 'please enter password');
            } 
        
            else {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
                    $arr = array('status' => 400, 'message' => 'invalid email format');
                } 
                 elseif (strlen($password) > 128) {
                    $arr = array('status' => 400, 'message' => 'invalid password format');
                }
                
                
                else {
                    
                    // Try to switch database based on master_table schema
                    $tenantContext = $this->Branch_model->BranchLoginSwichDb($email,$password);
                    if ($tenantContext) {
                        $arr = $this->loginnow($email, $tenantContext['schema_name']);
                        echo json_encode($arr);exit;
                    }
                    if (!$tenantContext) {
                        echo json_encode(array('status' => 400, 'message' => 'Branch not found.'));
                        return; exit;
                    }

                }
            }
            //echo json_encode($arr);
        }
    }
  private  function loginnow($email, $schemaName = null)
  {
    if ($data = $this->Branch_model->BranchLogin($email)) {
                    //print_r($data); exit;
                    //$storedHashedPassword = $data[0]['password'];
                    $branchID = $data[0]['branch_id'];
                    $receipt_info = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                    // $getadminData = $this->Branch_model->getAdminId($branchID);
                    // $data[0]['admin_type'] = $getadminData[0]['admin_type'];
                    // $data[0]['admin_id'] = $getadminData[0]['fk_admin_id'];
                //    if (password_verify($password, $storedHashedPassword)) {
                        unset($data[0]['password']);
                        $genral_settings = $this->Branch_model->genral_settings($branchID);
                        @$board_name = $this->Common_model->fetch_all_table_new('affliated_boards', array('id' => $genral_settings[0]['affliated_board_id']));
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
                        $tokenData['schema_name'] = $schemaName;
                        $data[0]['active_session_title'] = @$academy_session[0]['name'];


                        $jwtToken = $this->objOfJwt->GenerateToken($tokenData);
                        if ($data[0]['type_branch'] == 'single_branch') {
                            $menu_data =  $this->Menu_model->getMenuList($branchID);
                            foreach ($menu_data as $menu_key => $menu) {
                                if ($sub_menu_data = $this->Menu_model->getSubmenulist($menu['menu_id'])) {
                                    $menu_data[$menu_key]['sub_menu'] = $sub_menu_data;
                                }
                            }
                        } else {
                            if ($menu_data = $this->Menu_model->getAdminPermissionMenu($branchID, $data[0]['type_branch'])) {
                                foreach ($menu_data as $menu_key => $menu) {
                                    if ($submenu_data = $this->Admin_model->getSubmenubyMenuidExistingBranch($menu['menu_id'], $data[0]['type_branch'])) {
                                        $menu_data[$menu_key]["sub_menu"] = $submenu_data;
                                    }
                                };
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
                        // } else {

                        //     $arr = array(
                        //         'Status' => "Failed",
                        //         'data' => [],
                        //         "msg" => "Incorrect password"
                        //     );
                        // }
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "User not found"
                        );
                    }
                    return $arr;
  }
    public function BranchLogin_old()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            if (empty($params)) {
                $params = $this->input->post();
            }
            $email = isset($params['email']) ? trim($params['email']) : '';
            $password = isset($params['password']) ? $params['password'] : '';
            if ($email === '' || !is_string($email)) {
                $arr = array('status' => 400, 'message' => 'please enter email');
            } elseif ($password === '' || !is_string($password)) {
                $arr = array('status' => 400, 'message' => 'please enter password');
            } else {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
                    $arr = array('status' => 400, 'message' => 'invalid email format');
                } elseif (strlen($password) > 128) {
                    $arr = array('status' => 400, 'message' => 'invalid password format');
                } else {

                if ($data = $this->Branch_model->BranchLogin($email)) {
                    //print_r($data); exit;
                    $storedHashedPassword = $data[0]['password'];
                    $branchID = $data[0]['branch_id'];
                    $receipt_info = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                    $getadminData = $this->Branch_model->getAdminId($branchID);
                    $data[0]['admin_type'] = $getadminData[0]['admin_type'];
                    $data[0]['admin_id'] = $getadminData[0]['fk_admin_id'];
                    if (password_verify($password, $storedHashedPassword)) {
                        unset($data[0]['password']);
                        $genral_settings = $this->Branch_model->genral_settings($branchID);
                        @$board_name = $this->Common_model->fetch_all_table_new('affliated_boards', array('id' => $genral_settings[0]['affliated_board_id']));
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
                        $data[0]['active_session_title'] = @$academy_session[0]['name'];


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
                                    if ($submenu_data = $this->Admin_model->getSubmenubyMenuidExistingBranch($getadminData[0]['fk_admin_id'], $menu['menu_id'], $data[0]['type_branch'])) {
                                        $menu_data[$menu_key]["sub_menu"] = $submenu_data;
                                    }
                                };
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
            }
            echo json_encode($arr);
        }
    }
    public function add_branch()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            //echo json_encode($params);exit;
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $id = $jwtData['ID'];
                if (!empty($params)) {
                    $email = isset($params['email']) ? trim($params['email']) : '';
                    $password = isset($params['password']) ? $params['password'] : '';
                    $school_name = isset($params['school_name']) ? trim($params['school_name']) : '';
                    $contactPersonName = isset($params['contactPersonName']) ? trim($params['contactPersonName']) : '';
                    $contact = isset($params['contact']) ? preg_replace('/\s+/', '', $params['contact']) : '';
                    $location = isset($params['location']) ? trim($params['location']) : '';
                    $file = isset($params['file']) ? trim($params['file']) : '';
                    if ($email === '') {
                        $arr = array('status' => 400, 'message' => 'please enter email');
                    } elseif ($password === '') {
                        $arr = array('status' => 400, 'message' => 'please enter password');
                    } elseif ($school_name === '' || $contactPersonName === '' || $contact === '' || $location === '') {
                        $arr = array('status' => 400, 'message' => 'please all required field');
                    } else {
                        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
                            $arr = array('status' => 400, 'message' => 'invalid email format');
                            echo json_encode($arr); return;
                        }
                        if (strlen($password) > 128) {
                            $arr = array('status' => 400, 'message' => 'invalid password format');
                            echo json_encode($arr); return;
                        }
                        if (!preg_match('/^\+?[0-9]{7,15}$/', $contact)) {
                            $arr = array('status' => 400, 'message' => 'invalid contact number');
                            echo json_encode($arr); return;
                        }
                        $new_password2 = password_hash($password, PASSWORD_DEFAULT);
                        $services = array();
                        if (!empty($params['services']) && is_array($params['services'])) {
                            foreach ($params['services'] as $service) {
                                $svc = intval($service);
                                if ($svc > 0) { $services[] = $svc; }
                            }
                        }
                        $permissions = array();
                        if (!empty($params['permission']) && is_array($params['permission'])) {
                            foreach ($params['permission'] as $menu) {
                                $mn = intval($menu);
                                if ($mn > 0) { $permissions[] = $mn; }
                            }
                        }
                        $branchDetails = array(
                            'branch_name' => $school_name,
                            'email' => $email,
                            'password' => $new_password2,
                            'location_name' => $location,
                            'conatct_person' => $contactPersonName,
                            'conatct_number' => $contact,
                            'branch_logo' => $file,
                            'status' => 'Active',
                            'type_branch' => 'single_branch',
                            //'main_branch'=> '0',
                            'fk_admin_id' => $id,
                        );
                        //print_r($branchDetails);exit;
                        $status = false;
                        if ($branch_id = $this->Branch_model->addbranch($branchDetails)) {
                            $general_settings = array(
                                'fk_branchId' => $branch_id,
                                'currency' => 'INR',
                                'currency_symbol' => '₹'
                            );
                            $this->Common_model->data_insert('settings', $general_settings);
                            if (!empty($services)) {
                                foreach ($services as $service) {
                                    $data = array(
                                        'service_id' => $service,
                                        'branch_id' => $branch_id,
                                    );
                                    if ($this->Common_model->data_insert('branch_service', $data)) {

                                        $status = true;
                                    }
                                }
                            } else {
                                http_response_code('400');
                                $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                            }
                            if (!empty($permissions)) {
                                foreach ($permissions as $menu) {
                                    $data = array(
                                        'menu_id' => $menu,
                                        'fk_role_id' => 2,
                                        'fk_admin_id' => $id,
                                        'fk_branchID' => $branch_id,
                                    );
                                    if ($this->Common_model->data_insert('menu_permission', $data)) {
                                        $status = true;
                                    }
                                }
                            } else {
                                http_response_code('400');
                                $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                            }
                            if ($status) {
                                http_response_code('200');
                                $arr = array('Status' => "Success", 'data' => array(array('school_name' => $school_name,'email' => $email,'contactPersonName' => $contactPersonName,'contact' => $contact,'location' => $location,'branch_id' => $branch_id)), "msg" => "Branch Added Successfully");
                            } else {
                                http_response_code('400');
                                $arr = array('Status' => "Failed", 'data' => [], "msg" => "Something went wrong");
                            }
                        } else {
                            $arr = array('Status' => "Error", 'data' => [], "msg" => "Email Already Exist");
                        }
                    }
                } else {
                    $arr = array('Status' => "Error", 'data' => [], "msg" => "Something is wrong");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    // public function BranchLogin_old()
    // {
    //     $method = $this->input->server('REQUEST_METHOD');
    //     if ($method != 'POST') {
    //         echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
    //     } else {
    //         $params   = json_decode(file_get_contents('php://input'), true);
    //         $email = $params['email'];
    //         $password = $params['password'];
    //         if (empty($email)) {
    //             $arr = array('status' => 400, 'message' => 'please enter email');
    //         } elseif (empty($password)) {
    //             $arr = array('status' => 400, 'message' => 'please enter password');
    //         } else {

    //             if ($data = $this->Branch_model->BranchLogin($email)) {
    //                 $storedHashedPassword = $data[0]['password'];
    //                 $branchID = $data[0]['branch_id'];

    //                 if (password_verify($password, $storedHashedPassword)) {
    //                     $genral_settings = $this->Branch_model->genral_settings($branchID);
    //                     $academy_session = $this->Branch_model->academy_session($branchID);
    //                     $tokenData['ID'] = $branchID;
    //                     $tokenData['branchID'] = $branchID;
    //                     $tokenData['session'] = $branchID;
    //                     $tokenData['uniqueId'] = $email;
    //                     $tokenData['role'] = 'school';
    //                     $tokenData['timeStamp'] = Date('Y-m-d h:i:s');
    //                     $jwtToken = $this->objOfJwt->GenerateToken($tokenData);
    //                     $menu_data =  $this->Menu_model->getMenuList();

    //                     foreach ($menu_data as $menu_key => $menu) {
    //                         if ($sub_menu_data = $this->Menu_model->getSubmenulist($menu['menu_id'])) {
    //                             $menu_data[$menu_key]['sub_menu'] = $sub_menu_data;
    //                         }
    //                     }
    //                     $arr = array(
    //                         'Status' => "Success",
    //                         'data' => $data,
    //                         'authToken' => $jwtToken,
    //                         'menu_permission' => $menu_data,
    //                         'genrall_settings' => $genral_settings,
    //                         'academy_session' => $academy_session,
    //                         "msg" => "Login Successful"
    //                     );
    //                 } else {

    //                     $arr = array(
    //                         'Status' => "Failed",
    //                         'data' => [],
    //                         "msg" => "Incorrect password"
    //                     );
    //                 }
    //             } else {

    //                 $arr = array(
    //                     'Status' => "Failed",
    //                     'data' => [],
    //                     "msg" => "User not found"
    //                 );
    //             }
    //         }
    //         echo json_encode($arr);
    //     }
    // }

    public function branchdetailsForstudent()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
            if ($auth === '') {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => "Authorization header missing"));
                exit;
            }
            try {
                $jwtData = $this->objOfJwt->DecodeToken($auth);
                $studentID = isset($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                $branchIDRaw = isset($jwtData['branchID']) ? $jwtData['branchID'] : null;
                $branchID = is_numeric($branchIDRaw) ? intval($branchIDRaw) : 0;
                if ($branchID <= 0) {
                    http_response_code('400');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "invalid branch id");
                } elseif ($data = $this->Branch_model->branchdetailsStudents($branchID)) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        "msg" => "Branch Details"
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => "sorry please try again"
                    );
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function brachdetailsForstaff()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                if ($section_details = $this->Branch_model->branchdetailsStudents($branchID)) {
                    $arr = array(
                        'Status' => "Success",
                        'data' => $section_details,
                        "msg" => "school found"
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => "No school found"
                    );
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }


    public function getRoledropdownforBranch()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                //$branchID = $jwtData['ID'];
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                //if ($jwtData['role'] == 'school') {
                if ($data = $this->Branch_model->getroletabelforBranch($branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data);
                    echo json_encode($arr);
                    exit;
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
                // } else {
                //     http_response_code(401);
                //     $arr = array('Status' => "failed", 'msg' => 'Try To unauthorized Access');
                // }
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }

    public function getbranchProfile()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    if ($data = $this->Branch_model->getBranchDetails($branchID)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $data);
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    }
                    echo json_encode($arr);
                    exit;
                } else {
                    http_response_code(401);
                    $arr = array('Status' => "failed", 'msg' => 'Try To unauthorized Access');
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }


    public function resetPassword()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            // $params   = json_decode(file_get_contents('php://input'), true);
            $params   = $this->input->post();
            $header = $this->input->request_headers();
            $oldpassword = isset($params['oldpassword']) ? $params['oldpassword'] : '';
            $new_password = isset($params['newpassword']) ? $params['newpassword'] : '';

            // echo $oldpassword . "----" . $new_password;exit;

            if (empty($oldpassword) || empty($new_password)) {
                $arr = array(
                    'Status' => "failed",
                    'data' => [],
                    "msg" => "Please enter all required field"
                );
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
                    $new_password2 = password_hash($new_password, PASSWORD_DEFAULT);
                    $newPasswordArray = array('password' => $new_password2);
                    if ($data = $this->Branch_model->changepasswordwithid($branchID, $newPasswordArray, $oldpassword)) {
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            "msg" => "Password Reset Successfuly"
                        );
                    } else {
                        $arr = array(
                            'Status' => "failed",
                            'data' => [],
                            "msg" => "you have entered a wrong password"
                        );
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
}
