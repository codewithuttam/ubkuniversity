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
class MarketingstaffLogin extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('StaffModel');
        $this->load->model('MarketingModel');
    }
    public function index()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $params = $this->getJsonBody();
            $email = $params['email'];
            $password = $params['password'];
            if (empty($email)) {
                $arr = array('status' => 400, 'message' => 'please enter email');
            }elseif(empty($password)){
                $arr = array('status' => 400, 'message' => 'please enter password');
            }else{ 
                if ($data = $this->StaffModel->staffLoginApi($email)) {
                    $storedHashedPassword = $data[0]['password'];
                    if (password_verify($password, $storedHashedPassword)) {
                        $tokenData['uniqueId'] = $data[0]['id'];
                        $tokenData['ID'] = $data[0]['id'];
                        $tokenData['branchID'] = $data[0]['fk_branchID'];
                        $tokenData['role'] = $data[0]['fk_roleid'];
                        $tokenData['role_type'] = 'marketing_person';
                        $tokenData['timeStamp'] = Date('Y-m-d h:i:s');
                        $jwtToken = $this->objOfJwt->GenerateToken($tokenData);
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            'authToken' => $jwtToken,
                            "msg" => "Login Successful"
                        );
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],"msg" => "Incorrect password");
                    }
                } else {
                    $arr = array('Status' => "Failed",'data' => [],"msg" => "User not found");
                }
            }
            echo json_encode($arr);
        }
    }
}

