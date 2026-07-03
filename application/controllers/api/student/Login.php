<?php
    require_once APPPATH . '/libraries/CreatorJwt.php';
 
    class Login extends MY_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('StudentAppModel');
            $this->load->model('CommonModel');
        }
        public function StudentLogin()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $params = $this->getJsonBody();
                if (empty($params)) {
                    $params = $params = $this->getJsonBody();
                }
                $user_id = isset($params['user_id']) ? trim($params['user_id']) : '';
                $password = isset($params['password']) ? $params['password'] : '';
                $sub_domain = isset($params['school_code']) ? trim($params['school_code']) : '';

                if (empty($user_id)) {
                    $arr = array('status' => 400, 'message' => 'please enter user id');
                }elseif(empty($password)){
                    $arr = array('status' => 400, 'message' => 'please enter password');
                }elseif(empty($sub_domain)){
                    $arr = array('status' => 400, 'message' => 'please enter School code');
                }else{
                 if($schema_name = $this->StudentAppModel->getSchema($sub_domain)){
                    if (!$this->StudentAppModel->connectTenantDatabase($schema_name)) {
                        $arr = array('Status' => "Failed",'data' => [],"msg" => "Unable to connect school database");
                    } elseif ($data = $this->StudentAppModel->studentLogin($user_id,$password,$sub_domain)) {
                        if($data == 'nouser'){
                            $arr = array('Status' => "Failed",'data' => [],"msg" => "User not found");
                        }else{
                            $active_Session_data= $this->CommonModel->fetch_all_table_new('academy_years',array('status'=>'Active'));
                            $active_Session = $active_Session_data[0]['id'];
                            $studentID = $data[0]['student_id'];
                            $branchID = $data[0]['fk_createdby'];
                            $tokenData['uniqueId'] = $user_id;
                            $tokenData['ID'] = $studentID;
                            $tokenData['branchID'] = $branchID;
                            $tokenData['active_session'] = $active_Session;
                            $tokenData['schema_name'] = $schema_name;
                            $tokenData['role'] = 'student';
                            $tokenData['timeStamp'] = Date('Y-m-d h:i:s');
                            $jwtToken = $this->objOfJwt->GenerateToken($tokenData,true);
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'authToken' => $jwtToken,
                                "msg" => "Login Successful"
                            );
                        }
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],"msg" => "Password is incorrect");
                    }
                } else {
                    $arr = array('Status' => "Failed",'data' => [],"msg" => "School not found");
                }
            }
                echo json_encode($arr);
                return;
            }
        }
        public function studentexistence()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $params = $this->getJsonBody();
                if (empty($params)) {
                    $params = $params = $this->getJsonBody();
                }
                $userNAME = $params['user_name'] ?? '';
                if (empty($userNAME))
                {
                    $arr= array(
                        'Status'=>"Success",
                        'data'=>[],
                        "msg"=>"Please enter your username"
                    );
                } else {
                    if($studentDetails = $this->StudentAppModel->usernumbercheck($userNAME)){
                        $arr= array(
                            'Status'=>"Success",
                            'data'=>$studentDetails,
                            "msg"=>"All Data Here"
                        );
                    }else{
                        $arr= array(
                            'Status'=>"fail",
                            'data'=>[],
                            "msg"=>"No user present"
                        );
                    }
                }
                echo json_encode($arr);
                return;
            }
        }

        public function forgotpassword()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $params = $this->getJsonBody();
                if (empty($params)) {
                    $params = $params = $this->getJsonBody();
                }
                $userID = isset($params['id']) ? $params['id'] : '';
                $new_password = isset($params['newpassword']) ? $params['newpassword'] : '';
                $new_password2 = isset($params['confirmpassword']) ? $params['confirmpassword'] : '';
                
                if (empty($new_password) || empty($new_password2))
                {
                    $arr= array(
                        'Status'=>"Success",
                        'data'=>[],
                        "msg"=>"Please enter all required field"
                    );
                } else {
                    if ($new_password == $new_password2)
                    {
                        $newPasswordArray = array('password' => $new_password2);
                        if($data = $this->StudentAppModel->changepassword($userID, $newPasswordArray)){
                            $arr= array(
                                'Status'=>"Success",
                                'data'=>$data,
                                "msg"=>"Password Reset Successfuly"
                            );
                        }else{
                            $arr= array(
                                'Status'=>"Success",
                                'data'=>[],
                                "msg"=>"sorry please try again"
                            );
                        }
                    }else{
                        $arr= array(
                            'Status'=>"Success",
                            'data'=>[],
                            "msg"=>"Password not match"
                        );
                    }
                }
                echo json_encode($arr);
                return;
            }
        }

        public function resetpassword()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode (array('status' => 400, 'message' => BAD_REQUEST));
                return;
            } else {
                $params = $this->getJsonBody();
                if (empty($params)) {
                    $params = $params = $this->getJsonBody();
                }
                $oldpassword = isset($params['oldpassword']) ? $params['oldpassword'] : '';
                $new_password = isset($params['newpassword']) ? $params['newpassword'] : '';
                $new_password2 = isset($params['confirmpassword']) ? $params['confirmpassword'] : '';
                $header= $this->input->request_headers();
                if (empty($oldpassword) || empty($new_password) || empty($new_password2))
                {
                    $arr= array('Status'=>"failed",'data'=>[],"msg"=>"Please enter all required field");
                } elseif ($new_password != $new_password2) {
                    $arr= array('Status'=>"failed",'data'=>[],"msg"=>"New password and confrim password should be same");
                }else{
                    try
                    {
                        $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                        $studentID = $jwtData['ID'];
                        $newPasswordArray = array('password' => $new_password2);
                        if($data = $this->StudentAppModel->studentresetPassword($studentID,$newPasswordArray,$oldpassword))
                        {    http_response_code('200');
                            $arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Password Reset Successfuly");
                        } else {
                            $arr= array('Status'=>"failed",'data'=>[],"msg"=>"you have entered a wrong password");
                        }
                    }
                    catch (Exception $e)
                    {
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

