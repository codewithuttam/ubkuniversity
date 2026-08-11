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
class Branch extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->library('BranchAuthService');
        $this->load->model('BranchModel');
        $this->load->model('SuperAdminModel');
        $this->load->model('AdminModel');
        $this->load->model('AcademyModel');
        $this->load->model('FrontofficeModel');
        $this->load->model('MenuModel');
        $this->load->model('CommonModel');
    }



    public function BranchLogin()
    {
        $params = $this->validateRequest('POST');
        $email = isset($params['email']) ? trim($params['email']) : '';
        $password = isset($params['password']) ? $params['password'] : '';

        if ($email === '' || !is_string($email)) {
            echo json_encode(array('status' => 400, 'message' => 'Please enter email'));
        } elseif ($password === '' || !is_string($password)) {
            echo json_encode(array('status' => 400, 'message' => 'Please enter password'));
        } else {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
                echo json_encode(array('status' => 400, 'message' => 'Invalid email format'));
            } elseif (strlen($password) > 128) {
                echo json_encode(array('status' => 400, 'message' => 'Invalid password format'));
            } else {
                $tenantContext = $this->BranchModel->BranchLoginSwichDb($email, $password);
                if ($tenantContext) {
                    $arr = $this->branchauthservice->loginNow($email, $tenantContext['schema_name']);
                    $userID = $arr['data'][0]['branch_id'];
                    $this->activitylog->save([
                        'user_id'     => $userID,
                        'user_type'   => 'admin',
                        'module'      => 'Branch',
                        'action_type' => 'LOGIN',
                        'record_id'   => null,
                        'old_data'    => [],
                        'new_data'    => [],
                        'remarks'     => 'Admin Login'
                    ]);
                    echo json_encode($arr);
                } else {

                    echo json_encode(array('status' => 400, 'message' => 'Branch not found.'));
                }
            }
        }
    }
    public function staffLogin()
    {
        $params = $this->validateRequest('POST');
        if (empty($params)) {
            $params = $params = $this->getJsonBody();
        }
        $email = isset($params['email']) ? trim($params['email']) : '';
        $password = isset($params['password']) ? $params['password'] : '';
        $sub_domain = isset($params['schoolCode']) ? trim($params['schoolCode']) : '';
        if (empty($email)) {
            $arr = array('status' => 400, 'message' => 'please enter phone');
        } elseif (empty($password)) {
            $arr = array('status' => 400, 'message' => 'please enter password');
        } elseif (empty($sub_domain)) {
            $arr = array('status' => 400, 'message' => 'please enter School code');
        } else {
            if ($schema_name = $this->CommonModel->getSchema($sub_domain)) {
                if (!$this->CommonModel->connectTenantDatabase($schema_name)) {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "Unable to connect school database");
                } else {
                    $arr = $this->branchauthservice->loginNow($email, $schema_name);
                    $userID = $arr['data'][0]['branch_id'];
                    $this->activitylog->save([
                        'user_id'     => $userID,
                        'user_type'   => 'admin',
                        'module'      => 'Branch',
                        'action_type' => 'LOGIN',
                        'record_id'   => null,
                        'old_data'    => [],
                        'new_data'    => [],
                        'remarks'     => 'Admin Login'
                    ]);
                    echo json_encode($arr);
                    return;
                }
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "School not found");
            }
        }
        echo json_encode($arr);
    }
    public function branchdetailsForstudent()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->BranchModel->branchdetailsStudents($branchID)) {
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
            return;
        }
        echo json_encode($arr);
    }

    public function brachdetailsForstaff()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($section_details = $this->BranchModel->branchdetailsStudents($branchID)) {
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
            return;
        }
        echo json_encode($arr);
    }


    public function getRoledropdownforBranch()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            if ($data = $this->BranchModel->getroletabelforBranch($branchID)) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data);
                echo json_encode($arr);
                return;
            } else {
                http_response_code('400');
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
            echo json_encode($arr);
            return;
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
    }

    public function getbranchProfile()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
                if ($data = $this->BranchModel->getBranchDetails($branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
                echo json_encode($arr);
            } else {
                http_response_code(401);
                $arr = array('Status' => "failed", 'msg' => 'Try To unauthorized Access');
                echo json_encode($arr);
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            die;
        }
    }


    public function resetPassword()
    {
        $params =  $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];

            $oldpassword = isset($params['oldpassword']) ? $params['oldpassword'] : '';
            $new_password = isset($params['newpassword']) ? $params['newpassword'] : '';
            if (empty($oldpassword) || empty($new_password)) {
                echo json_encode(array(
                    'Status' => "failed",
                    'data' => [],
                    "msg" => "Please enter all required field"
                ));
                die;
            }
            if (strlen($new_password) > 128) {
                echo json_encode(array(
                    'Status' => "failed",
                    'data' => [],
                    "msg" => "Invalid password format"
                ));
                die;
            }
            $new_password2 = password_hash($new_password, PASSWORD_DEFAULT);
            $newPasswordArray = array('password' => $new_password2);

            if ($this->BranchModel->changeBranchPassword($branchID, $newPasswordArray, $oldpassword)) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => [],
                    "msg" => "Password Reset Successfully"
                );
            } else {
                http_response_code('400');
                $arr = array(
                    'Status' => "failed",
                    'data' => [],
                    "msg" => "You have entered a wrong password"
                );
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }
}
