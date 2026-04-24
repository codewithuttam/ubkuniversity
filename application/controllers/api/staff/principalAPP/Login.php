<?php 
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';
class Login extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        // header('Content-Type: application/json'); 
        //date_default_timezone_set("Asia/Kolkata");
        $this->load->model('Staff_model');
        $this->load->model('Principal_model');

        //$this->load->model('Api_lab_model');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, authorization, X-Requested-With');

    }
    public function index()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            //$params = $_POST;
            //print_r($params);exit;
            $phone = $params['phone'];
            $password = $params['password'];
            if (empty($phone)) {
                $arr = array('status' => 400, 'message' => 'please enter phone');
            }elseif(empty($password)){
                $arr = array('status' => 400, 'message' => 'please enter password');
            }else{ 
                if ($data = $this->Principal_model->principalLoginApi($phone)) {
                    $storedHashedPassword = $data[0]['password'];
                    if (password_verify($password, $storedHashedPassword)) {
                        $tokenData['uniqueId'] = $data[0]['id'];
                        $tokenData['ID'] = $data[0]['id'];
                        $tokenData['branchID'] = $data[0]['fk_branchID'];
                        $tokenData['active_session'] = $data[0]['session_id'];
                        $tokenData['multiple_shift'] = $data[0]['multiple_shift'];
                        $tokenData['role'] = 'principal';
                        $tokenData['role_id'] = $data[0]['fk_roleid'];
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

    public function checkstaffwithemail()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            $arr=array('status' => 400, 'message' => BAD_REQUEST);
            echo json_encode($arr);exit;
        } else {
            $params = json_decode(file_get_contents('php://input'), true);
            $email = $params['email']; 
            if($notification = $this->Staff_model->usernumbercheck('staff',$email)){
                $arr= array('Status'=>"Success",'data'=>$notification,"msg"=>"All Data Here");
            }else{
                $arr= array('Status'=>"fail",'data'=>[],"msg"=>"No user present");
            }
            echo json_encode($arr);
        }
    }

    public function forgotPassword()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            $arr=array('status' => 400, 'message' => BAD_REQUEST);
            echo json_encode($arr);exit;
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            //$params = $_POST;
            $email = isset($params['email']) ? $params['email'] : '';
            $new_password = isset($params['newpassword']) ? $params['newpassword'] : '';
            $new_password2 = isset($params['confirmpassword']) ? $params['confirmpassword'] : '';
            if (empty($email) || empty($new_password) || empty($new_password2))
            {
                $arr= array('Status'=>"Success",'data'=>[],"msg"=>"Please enter all required field");
            } else {
                if ($new_password == $new_password2)
                {
                    $new_password2 = password_hash($new_password, PASSWORD_DEFAULT);
                    $newPasswordArray = array('password' => $new_password2);
                        if($data = $this->Staff_model->changepassword($email, $newPasswordArray)){
                            $arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Password Reset Successfuly");
                        }else{
                            $arr= array('Status'=>"Success",'data'=>[],"msg"=>"sorry please try again");
                        }
                }else{
                    $arr= array('Status'=>"Success",'data'=>[],"msg"=>"Password not matched");
                }
            }
            echo json_encode($arr);
        }
    }
    public function resetPassword(){
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            $arr=array('status' => 400, 'message' => BAD_REQUEST);
            echo json_encode($arr);exit;
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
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
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    $staffID = $jwtData['ID'];
                    $new_password2 = password_hash($new_password2, PASSWORD_DEFAULT);
                    $newPasswordArray = array('password' => $new_password2);
                    if($data = $this->Staff_model->changepasswordwithid($staffID,$newPasswordArray,$oldpassword))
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
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            }
            echo json_encode($arr);
        }
    }
}
?>
