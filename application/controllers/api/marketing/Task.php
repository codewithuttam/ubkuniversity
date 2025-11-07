<?php 
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
    require APPPATH . '/libraries/CreatorJwt.php';
 
    class Task extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Common_model');
			$this->load->model('Marketing_model');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

        }

		public function tasklistForStaff()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header= $this->input->request_headers();
				try{	
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$branchID = $jwtData['branchID'];
					$staffID = $jwtData['ID'];
					if($staffID == '11' || $jwtData['role_type'] == 'marketing_person'){
						if($data = $this->Marketing_model->fetchtasklist($branchID,$staffID)){
							http_response_code('200');
							$arr = array('Status' => "Success",'data' => $data,);
						} else {
							$arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
						}
						echo json_encode($arr);exit;
					}else{
						http_response_code('401');
						$arr = array('Status' => "Failed", 'data' => [],'msg'=>'Try To unauthorized Access');
						echo json_encode($arr);exit;
					}
				}
				catch (Exception $e)
				{
				http_response_code('401');
				echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
			}
		}

		public function taskstatusupdate()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header= $this->input->request_headers();
				
				try{	
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$staffID = $jwtData['ID'];
					if($staffID == '11' || $jwtData['role_type'] == 'marketing_person'){
						$params   = json_decode(file_get_contents('php://input'), true);
						$taskID = $params['id'];
						if (empty($params['status'])) {
							$arr = array('Status' => "Success",'data' => [],"msg" => "please entered all required field");
						}else{
							$task = array(
								'fk_taskID' => $taskID,
								'status' => $params['status'],
								'note' => $params['note'],
								'fk_staffID' => $staffID
							);
							if($status = $this->Common_model->data_insert('task_status',$task)){
								$taskstatus = array(
									'status' => $params['status']
								);
								if($status = $this->Common_model->data_update('task',$taskstatus,array('id'=>$taskID)))
								{
									http_response_code('200');
									$arr = array('Status' => "Success",'data' => $status);
								} else { 
									$arr = array('Status' => "Failed",'data' => [],'msg' => "already updated");
								}
							} else {
								$arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
							}
							echo json_encode($arr);exit;
						}
					}else{
						http_response_code('401');
						$arr = array('Status' => "Failed", 'data' => [],'msg'=>'Try To unauthorized Access');
						echo json_encode($arr);exit;
					}
				}
				catch (Exception $e)
				{
				http_response_code('401');
				echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
			}
		}

		public function taskstatusForStaff()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header= $this->input->request_headers();
				try{	
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$branchID = $jwtData['branchID'];
					$staffID = $jwtData['ID'];
					if($staffID == '11' || $jwtData['role_type'] == 'marketing_person'){
						if($data = $this->Marketing_model->fetchtaskstatuslist($branchID,$staffID)){
							http_response_code('200');
							$arr = array('Status' => "Success",'data' => $data,'msg' => "result");
						} else {
							$arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
						}
						echo json_encode($arr);exit;
					}else{
						http_response_code('401');
						$arr = array('Status' => "Failed", 'data' => [],'msg'=>'Try To unauthorized Access');
						echo json_encode($arr);exit;
					}
				}
				catch (Exception $e)
				{
				http_response_code('401');
				echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
			}
		}

		public function taskallstatusForstaff()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header= $this->input->request_headers();
				try{	
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$branchID = $jwtData['branchID'];
					$staffID = $jwtData['ID'];
					if($staff_id == '11' || $jwtData['role_type'] == 'marketing_person'){
						$params   = json_decode(file_get_contents('php://input'), true);
						$taskID = $params['id'];
						if($data = $this->Marketing_model->taskallstatusForstaff($taskID)){
							http_response_code('200');
							$arr = array('Status' => "Success",'data' => $data,'msg' => "result");
						} else {
							$arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
						}
						echo json_encode($arr);exit;
					}else{
						http_response_code('401');
						$arr = array('Status' => "Failed", 'data' => [],'msg'=>'Try To unauthorized Access');
						echo json_encode($arr);exit;
					}
				}
				catch (Exception $e)
				{
				http_response_code('401');
				echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
			}
		}

		public function taskcountforOneweek()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$header= $this->input->request_headers();
				try{	
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$branchID = $jwtData['branchID'];
					$staffID = $jwtData['ID'];
					if($data = $this->Marketing_model->fetchtaskcountforOneweek($branchID,$staffID)){
						http_response_code('200');
						$arr = array('Status' => "Success",'data' => $data,'msg' => "result");
					} else {
						$arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
					}
					echo json_encode($arr);
				}
				catch (Exception $e)
				{
				http_response_code('401');
				echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
			}
		}
	}
?>
