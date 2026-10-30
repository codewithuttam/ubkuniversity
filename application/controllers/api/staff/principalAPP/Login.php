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
class Login extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('StaffModel');
        $this->load->model('PrincipalModel');
        $this->load->model('CommonModel');
    }
    public function index()
    {
        $params = $this->validateRequest('POST');
        $phone = isset($params['phone']) ? trim($params['phone']) : '';
        $password = isset($params['password']) ? $params['password'] : '';
        $sub_domain = isset($params['schoolCode']) ? trim($params['schoolCode']) : '';
        if (empty($phone)) {
            $arr = array('status' => 400, 'message' => 'please enter phone');
        } elseif (empty($password)) {
            $arr = array('status' => 400, 'message' => 'please enter password');
        } elseif (empty($sub_domain)) {
            $arr = array('status' => 400, 'message' => 'please enter School code');
        } else {
            if ($schema_name = $this->CommonModel->getSchema($sub_domain)) {
                if (!$this->CommonModel->connectTenantDatabase($schema_name)) {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "Unable to connect school database");
                } elseif ($data = $this->PrincipalModel->principalLoginApi($phone)) {
                    $storedHashedPassword = $data[0]['password'];
                    if (password_verify($password, $storedHashedPassword)) {
                        $tokenData['uniqueId'] = $data[0]['id'];
                        $tokenData['ID'] = $data[0]['id'];
                        $tokenData['branchID'] = $data[0]['fk_branchID'];
                        $tokenData['schema_name'] = $schema_name;
                        $tokenData['role'] = 'principal';
                        $tokenData['active_session'] = $data[0]['session_id'];
                        $tokenData['timeStamp'] = Date('Y-m-d h:i:s');
                        $jwtToken = $this->objOfJwt->GenerateToken($tokenData);
                        $this->load->library('InstitutionProfileService');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            'authToken' => $jwtToken,
                            'institution' => $this->institutionprofileservice->profileFor((int) $data[0]['fk_branchID']),
                            "msg" => "Login Successful"
                        );
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "Incorrect password");
                    }
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "User not found");
                }
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "School not found");
            }
        }
        echo json_encode($arr);
    }
}
