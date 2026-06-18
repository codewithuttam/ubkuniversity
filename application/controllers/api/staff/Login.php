<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require_once APPPATH . '/libraries/CreatorJwt.php';
class Login extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('StaffModel');
        $this->load->model('CommonModel');

    }
    public function staffLogin()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $params = $this->getJsonBody();
            if (empty($params)) {
                $params = $this->input->post();
            }
            $phone = isset($params['phone']) ? trim($params['phone']) : '';
            $password = isset($params['password']) ? $params['password'] : '';
            $sub_domain = isset($params['schoolCode']) ? trim($params['schoolCode']) : '';
            if (empty($phone)) {
                $arr = array('status' => 400, 'message' => 'please enter phone');
            }elseif(empty($password)){
                $arr = array('status' => 400, 'message' => 'please enter password');
            }elseif(empty($sub_domain)){
                $arr = array('status' => 400, 'message' => 'please enter School code');
            }else{
                try {
                    if($schema_name = $this->CommonModel->getSchema($sub_domain)){
                        if (!$this->CommonModel->connectTenantDatabase($schema_name)) {
                            $arr = array('Status' => "Failed",'data' => [],"msg" => "Unable to connect school database");
                        } elseif ($data = $this->StaffModel->staffLoginApi($phone)) {
                            $storedHashedPassword = $data[0]['password'];

                            if (password_verify($password, $storedHashedPassword)) {
                                $tokenData['uniqueId'] = $data[0]['id'];
                                $tokenData['ID'] = $data[0]['id'];
                                $tokenData['branchID'] = $data[0]['fk_branchID'];
                                $tokenData['schema_name'] = $schema_name;
                                $tokenData['role'] = $data[0]['fk_roleid'];
                                $tokenData['active_session'] = $data[0]['session_id'];
                                $tokenData['timeStamp'] = Date('Y-m-d h:i:s');
                                $jwtToken = $this->objOfJwt->GenerateToken($tokenData);
                                unset($data[0]['password']);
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
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],"msg" => "School not found");
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    return;
                }
            }
            echo json_encode($arr);
            return;
        }
    }

    public function checkstaffwithemail()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            http_response_code(400);
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $params = $this->getJsonBody();
            if (empty($params)) {
                $params = $this->input->post();
            }
            $email = $params['email'] ?? '';
            try {
                if($notification = $this->StaffModel->usernumbercheck('staff',$email)){
                    $arr= array('Status'=>"Success",'data'=>$notification,"msg"=>"All Data Here");
                }else{
                    $arr= array('Status'=>"fail",'data'=>[],"msg"=>"No user present");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
            return;
        }
    }

    public function forgotPassword()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            http_response_code(400);
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $params = $this->getJsonBody();
            if (empty($params)) {
                $params = $this->input->post();
            }
            $email = isset($params['email']) ? $params['email'] : '';
            $new_password = isset($params['newpassword']) ? $params['newpassword'] : '';
            $new_password2 = isset($params['confirmpassword']) ? $params['confirmpassword'] : '';
            if (empty($email) || empty($new_password) || empty($new_password2))
            {
                $arr= array('Status'=>"Success",'data'=>[],"msg"=>"Please enter all required field");
            } else {
                if ($new_password == $new_password2)
                {
                    try {
                        $new_password2 = password_hash($new_password, PASSWORD_DEFAULT);
                        $newPasswordArray = array('password' => $new_password2);
                        if($data = $this->StaffModel->changepassword($email, $newPasswordArray)){
                            $arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Password Reset Successfuly");
                        }else{
                            $arr= array('Status'=>"Success",'data'=>[],"msg"=>"sorry please try again");
                        }
                    } catch (Exception $e) {
                        http_response_code('401');
                        echo json_encode(array("status" => false, "message" => $e->getMessage()));
                        return;
                    }
                }else{
                    $arr= array('Status'=>"Success",'data'=>[],"msg"=>"Password not matched");
                }
            }
            echo json_encode($arr);
            return;
        }
    }
    public function resetPassword(){
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $params = $this->getJsonBody();
            if (empty($params)) {
                $params = $this->input->post();
            }
            $header= $this->input->request_headers();
            $oldpassword = isset($params['oldpassword']) ? $params['oldpassword'] : '';
            $new_password = isset($params['newpassword']) ? $params['newpassword'] : '';
            $new_password2 = isset($params['confirmpassword']) ? $params['confirmpassword'] : '';
            if (empty($oldpassword) || empty($new_password) || empty($new_password2))
            {
                $arr= array(
                    'Status'=>"failed",
                    'data'=>[],
                    "msg"=>"Please enter all required field"
                );
            } elseif ($new_password != $new_password2) {
                $arr= array(
                    'Status'=>"failed",
                    'data'=>[],
                    "msg"=>"New password and confrim password should be same"
                );
            }else{
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $staffID = $jwtData['ID'];
                    $new_password2 = password_hash($new_password2, PASSWORD_DEFAULT);
                    $newPasswordArray = array('password' => $new_password2);
                    if($data = $this->StaffModel->changepasswordwithid($staffID,$newPasswordArray,$oldpassword))
                    {
                        $arr= array(
                            'Status'=>"Success",
                            'data'=>$data,
                            "msg"=>"Password Reset Successfuly"
                        );
                    } else {
                        $arr= array(
                            'Status'=>"failed",
                            'data'=>[],
                            "msg"=>"you have entered a wrong password"
                        );
                    }
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));
                    return;
                }
            }
            echo json_encode($arr);
            return;
        }
    }
}
