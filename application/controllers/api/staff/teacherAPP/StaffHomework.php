<?php 
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
if (!defined('BASEPATH')) exit('No direct script access allowed');
    require APPPATH . '/libraries/CreatorJwt.php';
    class StaffHomework extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            //date_default_timezone_set("Asia/Kolkata");
            $this->load->model('Homework_model');
            $this->load->model('Common_model');
			$this->load->model('Notification_model');

			$this->load->helper('notification_helper');

            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, authorization, X-Requested-With');
        }
		public function addHomework()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
			} else {
				$header= $this->input->request_headers();
				try{
					$params   = json_decode(file_get_contents('php://input'), true);
					$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
					if (empty($params['class_id']) || empty($params['file']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['description'])) {
						$arr = array('Status' => "Failed",'data' => [],"msg" => "please entered all required field");
					}else{
						$data = array(
							'title' => $params['title'],
							'class_id' => $params['class_id'],
							'section_id' => $params['section_id'],
							'subject_id' => $params['sub_id'],
							'submit_date' => $params['submission_date'],
							'homework_date' => $params['homew_date'],
							'staff_id' => $staffID,
							'description' => $params['description'],
							'created_by' =>$branchID,
							'create_date' =>date('Y-m-d'),
							'document' =>$params['file'],
							'status' =>$params['status'],
						);
						if ($result = $this->Common_model->data_insert('homework', $data)) {
							$class_id=$params['class_id'];
							$section_ids= $params['section_id'];
							$title=$params['title'];
							$message=$params['description'];
							$student_token= $this->Notification_model->getpushNotificationBydeviceTokenByClassSection($branchID,$class_id,[$section_ids]);
							$push_notification_data = [];
							if(count($student_token)>0)
							{
								//commenting below code 'cause, unable to find bulk notification solution

								// if (count($student_token) > 500) {
								// 	$token_chunk1 = array_slice($student_token, 0, 500);
								// 	$token_chunk2 = array_slice($student_token, 500);
								
								// 	pushnotificationCommunication($title, $message, $token_chunk1, 'NoticeBoard', $branchID);
								// 	pushnotificationCommunication($title, $message, $token_chunk2, 'NoticeBoard', $branchID);
								// } else {
								// 	pushnotificationCommunication($title, $message, $student_token, 'NoticeBoard', $branchID);
								// }

								$push_notification_data = pushnotificationCommunicationNew($title, $message, $student_token, 'HomeWork', $branchID);
							}
							http_response_code('200');
							$arr = array('Status' => "Success",'data' => $result,"msg" => "Homework added Successfully", 'notification_data' => $push_notification_data);
						} else {
							$arr = array('Status' => "Failed",'data' => [],"msg" => "Sorry, please try again");
						}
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

	public function updateHomework()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$header= $this->input->request_headers();
			if (empty($params['class_id']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['description'])) {
				$arr = array('Status' => "Success",'data' => [],"msg" => "please entered all required field");
			}else{
				try{
					$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
					$data = array(
						'title' => $params['title'],
						'class_id' => $params['class_id'],
						'section_id' => $params['section_id'],
						'subject_id' => $params['sub_id'],
						'submit_date' => $params['submission_date'],
						'homework_date' => $params['homew_date'],
						'staff_id' => $staffID,
						'description' => $params['description'],
						'created_by' =>$branchID,
						'document' =>$params['file'],
						'status' =>$params['status'],
					);
					if ($result = $this->Common_model->data_update('homework',$data,array('id'=>$params['id']))) {
						http_response_code('200');
						$arr = array('Status' => "Success",'data' => $result,"msg" => "Homework added Successfully");
					} else {
						$arr = array('Status' => "Failed",'data' => [],"msg" => "Sorry, please try again");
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

	public function showHomeWork()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
		} else {
			$header= $this->input->request_headers();
			try{
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$staffID = $jwtData['ID'];
				$branchID = $jwtData['branchID'];
				$id= $this->input->get('id');  
				if ($result = $this->Common_model->fetch_all_table_new('homework',array('id'=>$id))) {
					http_response_code('200');
					$arr = array('Status' => "Success",'data' => $result,"msg" => "Homework added Successfully");
				} else {
					$arr = array('Status' => "Failed",'data' => [],"msg" => "Sorry, please try again");
				}
			}
			catch (Exception $e)
			{
			http_response_code('401');
			echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
			}
		
		echo json_encode($arr);
		}
	}
	public function deleteHomework($id)
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'DELETE') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
				$header= $this->input->request_headers();
			try{
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$staffID = $jwtData['ID'];
				$branchID = $jwtData['branchID'];
				if ($result = $this->Common_model->data_remove('homework',array('id'=>$id))) {
					http_response_code('200');
					$arr = array('Status' => "Success",'data' => $result,"msg" => "Homework Deleted Successfully");
				} else {
					$arr = array('Status' => "Failed",'data' => [],"msg" => "Sorry, please try again");
				}
			}
			catch (Exception $e)
			{
			http_response_code('401');
			echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
			}
		
		echo json_encode($arr);
		}
	}

	public function gethomeworklistByClassSection()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header= $this->input->request_headers();
			try{
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$staffID = $jwtData['ID'];
				$branchID = $jwtData['branchID'];
				$page = $this->input->get('page');
				$perPage = $this->input->get('per_page');
				$class_id=$this->input->get('class_id');
				$section_id=$this->input->get('section_id');
				$subject_id=$this->input->get('subject_id');
				$totalRows = $this->Homework_model->fetchhomeworktablecountforstaff($staffID,$branchID,$class_id,$section_id,$subject_id); 
				if($totalRows > $perPage ){
					$totalPages = ceil($totalRows / $perPage);
				}else{
					$totalPages =1;
				}
				if ($totalRows == 0) {
					$arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
				} else {
				if ($page <= 0 || $page > $totalPages) {
					$arr = array(
						'Status' => "Failed",
						'data' => [],
						'msg' => "Invalid page number."
					);
				} else{ 
					$offset = ($page - 1) * $perPage; 
					if($data = $this->Homework_model->fetchhomeworktablecountforstaff($staffID,$branchID,$class_id,$section_id,$subject_id,$perPage,$offset))
					{	
						http_response_code('200');
						$arr = array(
							'Status' => "Success",
							'data' => $data,
							'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
						);
						} else {
							http_response_code('400');
							$arr = array(
								'Status' => "Failed",
								'data' => [],
								'msg' => "No data found."
							);
						} 
					}
				}
				echo json_encode($arr);exit;
			}
			catch (Exception $e)
			{
			http_response_code('401');
			echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
			}
		}
	}

	public function studentsubmissionList()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
		} else {
			$header= $this->input->request_headers();
			try{
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$staffID = $jwtData['ID'];
				$branchID = $jwtData['branchID'];
				$id = $this->input->get('homework_id');  
				if ($result = $this->Homework_model->getStudentlistWhosubmittedwithhomeworkTitle($id)) {
					if(is_array($result) || isset($result))
					{
						foreach($result as $key => $value)
						{
							
							if ($submittedhomework = $this->Homework_model->getStudenthomeworklistWhosubmitted($value['id'])) {
								$result [$key]["submitted_homework"]= $submittedhomework;
							}else{
								$result [$key]["submitted_homework"]= [];
							}
						}
					}
					http_response_code('200');
					$arr = array('Status' => "Success",'data' => $result,"msg" => "Student List");
				} else {
					$arr = array('Status' => "Failed",'data' => [],"msg" => "Sorry, please try again");
				}
			}
			catch (Exception $e)
			{
			http_response_code('401');
			echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
			}
		
		echo json_encode($arr);
		}
	}

	public function givemarkstoHomework()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$params = json_decode(file_get_contents('php://input'), true);
				
				if (empty($params) || !is_array($params)) {
					$arr = array('Status' => "Failed", 'data' => array(), "msg" => "Sorry, no updates were made. Please try again.");
				}

				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$staffID = $jwtData['ID'];
				$branchID = $jwtData['branchID'];

				$successCount = 0;
				$failedCount = 0; 

				foreach ($params as $key => $val) {
					$id = $val['id'];
					$data = array(
						'number' => $val['number'],
						'remark' => $val['remark']
					);

					if ($this->Common_model->data_update('homework_evaluation', $data, array("id" => $id))) {
						$successCount++;
					} else {
						$failedCount++;
					}
				}

				if ($successCount > 0) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => array(), "msg" => "Homework marks updated successfully for $successCount items.");
				} else {
					$arr = array('Status' => "Failed", 'data' => array(), "msg" => "Sorry, no updates were made. Please try again.");
				}

				echo json_encode($arr);exit;
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}



}
?>
