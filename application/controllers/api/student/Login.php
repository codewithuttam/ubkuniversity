<?php 
//application/controllers/JwtToken.php
    require APPPATH . '/libraries/CreatorJwt.php';
 
    class Login extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
           // header('Content-Type: application/json'); 
            //date_default_timezone_set("Asia/Kolkata");
            $this->load->model('StudentApp_model');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

        }
		public function StudentLogin()
		{ 
			//echo 11111;exit;
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$params   = json_decode(file_get_contents('php://input'), true);
				if (empty($params)) {
					$params = $this->input->post();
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
                 if($schema_name = $this->StudentApp_model->getSchema($sub_domain)){
					//echo $schema_name;exit;
					if (!$this->StudentApp_model->connectTenantDatabase($schema_name)) {
						$arr = array('Status' => "Failed",'data' => [],"msg" => "Unable to connect school database");
					} elseif ($data = $this->StudentApp_model->studentLogin($user_id,$password,$sub_domain)) {
						if($data == 'nouser'){
							$arr = array('Status' => "Failed",'data' => [],"msg" => "User not found");
						}else{
							$studentID = $data[0]['student_id'];
							$branchID = $data[0]['fk_createdby'];
							$tokenData['uniqueId'] = $user_id;
							$tokenData['ID'] = $studentID;
							$tokenData['branchID'] = $branchID;
							$tokenData['schema_name'] = $schema_name;
							$tokenData['role'] = 'student';
							$tokenData['timeStamp'] = Date('Y-m-d h:i:s');
							$jwtToken = $this->objOfJwt->GenerateToken($tokenData);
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
			}
	    }
		

		public function studentexistence()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$params = json_decode(file_get_contents('php://input'), true);
				$userNAME = $params['user_name'];
				if (empty($userNAME))
				{
					$arr= array(
						'Status'=>"Success",
						'data'=>[],
						"msg"=>"Please enter your username"
					);
				} else {
					if($studentDetails = $this->StudentApp_model->usernumbercheck($userNAME)){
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
			}
		}

		public function forgotpassword()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$params   = json_decode(file_get_contents('php://input'), true);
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
						if($data = $this->StudentApp_model->changepassword($userID, $newPasswordArray)){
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
			}
		}

		public function resetpassword()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode (array('status' => 400, 'message' => 'Bad request.'));
				exit;
			} else {
				$params   = json_decode(file_get_contents('php://input'), true);
				//$params = $_POST;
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
						if($data = $this->StudentApp_model->studentresetPassword($studentID,$newPasswordArray,$oldpassword))
						{	http_response_code('200');
							$arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Password Reset Successfuly");
						} else {
							$arr= array('Status'=>"failed",'data'=>[],"msg"=>"you have entered a wrong password");
						}
					}
					catch (Exception $e)
					{
					http_response_code('401');
					echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
					}
				}
				echo json_encode($arr);
			}
		}
	}
?>
