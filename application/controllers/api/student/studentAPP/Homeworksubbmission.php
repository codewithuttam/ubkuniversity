<?php
require APPPATH . '/libraries/CreatorJwt.php';
class Homeworksubbmission extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->objOfJwt = new CreatorJwt();
		//date_default_timezone_set("Asia/Kolkata");
		$this->load->model('Homework_model');
		$this->load->model('Common_model');
		$this->load->model('Student_model');
		$this->load->helper('notification_helper');
		//header('Access-Control-Allow-Origin: *');
		//header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
		//header('Access-Control-Max-Age: 1000');
		//header('Access-Control-Allow-Headers: Content-Type, authorization, X-Requested-With');
	}

	public function homeworklist()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				if ($jwtData['role'] == 'student') {
					$page = $this->input->get('page');
					$perPage = $this->input->get('per_page');
					$studentID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
					$totalRows = $this->Homework_model->getTotalRows('homework', $branchID, $studentID);
					$totalPages = ceil($totalRows / $perPage);
					if ($page <= 0 || $page > $totalPages) {
						$arr = array(
							'Status' => "Failed",
							'data' => [],
							'msg' => "Invalid page number."
						);
					} else {
						$offset = ($page - 1) * $perPage;
						if ($data = $this->Homework_model->fetchhomeworklist($studentID, $offset, $perPage)) {
							http_response_code('200');
							$arr = array(
								'Status' => "Success",
								'data' => $data,
								'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
							);
						} else {
							$arr = array(
								'Status' => "Failed",
								'data' => [],
								'msg' => "No data found."
							);
						}
					}
					echo json_encode($arr);
				} else {
					http_response_code('401');
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => 'Try To unauthorized Access');
					echo json_encode($arr);
					exit;
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}

	public function submithomework()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				if ($jwtData['role'] == 'student') {
					$studentID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
					$params   = json_decode(file_get_contents('php://input'), true);
					$studentData = $this->Student_model->getstudentDetails($studentID, $branchID);
					if (!empty($params)) {
						$date = date("Y-m-d");
						$homeworkID = $params['id'];
						$data = array(
							'homework_id' => $homeworkID,
							'student_id' => $studentID,
							'date' => $date,
							'status' => 'submitted'
						);

						if ($homework_evaluation_id = $this->Common_model->data_insert('homework_evaluation', $data)) {
							foreach ($params['files'] as $value) {
								$data1 = array(
									'homework_evaluation_id' => $homework_evaluation_id,
									'file	' => $value,
								);
								$data = $this->Common_model->data_insert('submitted_homework', $data1);
							}
							$homework = $this->Homework_model->gethomeworkdetails($homeworkID);
							$title = 'Homework Submission';
							if (count($homework) > 0) {
								$message = "Dear {$homework[0]['staff_name']},\n\n Your homework with title {$homework[0]['title']}, has been submitted successfully by " . $studentData[0]['firstname'] . ' ' . $studentData[0]['lastname'] . "from class: " . $studentData[0]['Class_name'] . "(" . $studentData[0]['section'] . ")";
								if (!empty($homework[0]['device_token'])) {
									pushnotificationCommunication($title, $message, $homework[0]['device_token'], 'NoticeBoard', $branchID);
								}
							}
							http_response_code('200');
							$arr = array('Status' => "success", 'data' => $data, 'msg' => "Homework submitted successfully");
						} else {
							$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
						}
					} else {
						http_response_code('401');
						$arr = array('Status' => "Failed", 'data' => [], 'msg' => 'Try To unauthorized Access');
						echo json_encode($arr);
						exit;
					}
				} else {
					$arr = array(
						'Status' => "Failed",
						'data' => [],
						'msg' => "please add a file"
					);
				}
				echo json_encode($arr);
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}
	public function downloadHomework()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));exit;
		} else {
			$header= $this->input->request_headers();
			try{
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				if($jwtData['role'] == 'school')
				{
					$staffID = '';
					$branchID = $jwtData['ID'];
				}else{
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$id = $this->input->get('homework_id');  
				if ($result = $this->Homework_model->gethomeworkFullDetails($id)) {
				
					http_response_code('200');
					$arr = array('Status' => "Success",'data' => $result,"msg" => "Homework Details");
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
}
