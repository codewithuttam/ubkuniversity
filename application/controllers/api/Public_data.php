<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . 'libraries/CreatorJwt.php';

class Public_data extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->objOfJwt = new CreatorJwt();
		$this->load->model('Academy_model');
		$this->load->model('Common_model');
		$this->load->model('Frontoffice_model');
		$this->load->model('GeneralSetting_model');
		$this->load->model('Student_model');
		$this->load->model('FeesCollection_model');
		$this->load->model('Library_model');
		$this->load->model('Branch_model');
		$this->load->model('Attendace_model');
		$this->load->helper('main_helper');
		$this->load->helper('fees_helper');
		$this->load->helper('notification_helper');
		$this->load->model('Notification_model');
		$this->load->model('Exam_model');
	}
	public function addenquiry()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true); //$this->input->post();
			if (empty($params['name']) || empty($params['phone']) || empty($params['source'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					if (empty($params['token'])) {
						http_response_code('401');
						//echo json_encode(array("status" => false, "message" => $e->getMessage()));
						$arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
						echo json_encode($arr);
						exit;
					}
					$jwtData = $this->objOfJwt->DecodeToken($params['token']);

					if ($jwtData['role'] == 'school') {
						$branchID = $jwtData['branchID'];
						$userDetails = array(
							'name' 			=> $params['name'],
							'contact' 		=> $params['phone'],
							'address' 		=> $params['address'],
							'reference' 	=> $params['reference'],
							'date' 			=> $params['date'],
							'description' 	=> $params['description'],
							'note' 			=> $params['note'],
							'source' 		=> $params['source'],
							'email' 		=> $params['email'],
							'class' 		=> $params['class'],
							'no_of_child' 	=> $params['num_child'],
							'status' 		=> 'active',
							'fk_branchID' => $branchID
						);
						if ($data = $this->Common_model->data_insert('enquiry', $userDetails)) {
							http_response_code('200');
							$arr = array('Status' => "Success", 'data' => $data, "msg" => "Addmission enquiry data added Successfully");
						} else {
							$arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
						}
					} else {
						http_response_code('401');
						$arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
			}
			echo json_encode($arr);
			exit;
		}
	}

	public function getsourceDropdown()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->get('token');
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header);
				if ($jwtData['role'] == 'school') {
					$branchID = $jwtData['ID'];
					if ($data = $this->Frontoffice_model->getSourceFrontOffice($branchID)) {
						http_response_code('200');
						echo json_encode($data);
						exit;
					} else {
						http_response_code('200');
						$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
					}
				} else {
					http_response_code('401');
					$arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function referencedropdown()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->get('token');
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header);
				if ($jwtData['role'] == 'school') {
					$branchID = $jwtData['ID'];
					if ($data = $this->Frontoffice_model->referencedropdown($branchID)) {
						http_response_code('200');
						echo json_encode($data);
						exit;
					} else {
						http_response_code('200');
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
					}
				} else {
					http_response_code('401');
					$arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function classdropdown()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->get('token');
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header);
				if ($jwtData['role'] == 'school') {
					$branchID = $jwtData['ID'];
					if ($data = $this->Academy_model->classdropdownlist($branchID)) {
						http_response_code('200');
						echo json_encode($data);
						exit;
					} else {
						http_response_code('400');
						$arr = array(
							'Status' => "Failed",
							'data' => [],
							'msg' => "No data found."
						);
					}
				} else {
					http_response_code('401');
					$arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function sectiondropdown()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->get('token');
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header);
				$class_id = $this->input->get('class_id');
				if ($jwtData['role'] == 'school') {
					$branchID = $jwtData['ID'];
					if ($section_details = $this->Academy_model->searchsectionoftheClass($class_id, $branchID)) {
						echo json_encode($section_details);
						exit;
					} else {
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "No section found");
					}
				} else {
					http_response_code('401');
					$arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function categoryDropdown()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->get('token');
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header);
				if ($jwtData['role'] == 'school') {
					$branchID = $jwtData['ID'];
					if ($data = $this->Common_model->commonDropdown('categories', array("is_active" => "yes", "fk_branchID" => $branchID), 'id as value,category as label')) {
						http_response_code('200');
						echo json_encode($data);
						exit;
					} else {
						http_response_code('200');
						$arr = array(
							'Status' => "Failed",
							'data' => [],
							'msg' => "No data found."
						);
					}
				} else {
					http_response_code('401');
					$arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
		echo json_encode($arr);
	}

	public function getAdmissionNumber()
	{
		//$main_helper = new Main_helper();
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->get('token');
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header);
				if ($jwtData['role'] == 'school') {
					$branchID = $jwtData['ID'];
					if ($admission_number = getnew_Admission_Number($branchID)) {
						$arr = array('Status' => "Success", 'data' => $admission_number, "msg" => "Here is the new admission number");
						echo json_encode($arr, JSON_UNESCAPED_SLASHES);
						exit;
					} else {
						http_response_code('200');
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "You have to set school admission number prefix first!!");
					}
				} else {
					http_response_code('401');
					$arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
				}
				echo json_encode($arr);
				exit;
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}
	public function addstudentstep1()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->post('token');
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header);
				if ($jwtData['role'] == 'school') {
					$branchId = $jwtData['ID'];
					$params = $this->input->post();
					//echo $params['ec_no'];exit;
					//$check_uniqueEc = array('ec_no' => $params['ec_no'], 'created_by' => $branchId);
					$check_uniqueadmission_no = array('admission_no' => $params['admission_no'], 'created_by' => $branchId);
					$check_aadhaar_no = array('aadhaar_number' => $params['aadhaar_number'], 'created_by' => $branchId);
					if ($this->Common_model->checkIsExist('students', $check_uniqueadmission_no)) {
						echo json_encode(array('status' => 'failed', 'msg' => 'Admission Number should be Unique'));
						exit;
					} else if ($this->Common_model->checkIsExist('students', $check_aadhaar_no)) {
						echo json_encode(array('status' => 'failed', 'msg' => 'Aadhaar Number should be Unique'));
						exit;
					} else {

						$student_data = array(
							'admission_no' => $this->input->post('admission_no'),
							'admission_date' => $this->input->post('admission_date'),
							'firstname' => $this->input->post('firstname'),
							'lastname' => $this->input->post('lastname'),
							'mobileno' => $this->input->post('mobileno'),
							'roll_no' => 0,
							'dob' => $this->input->post('dob'),
							'religion' => $this->input->post('religion'),
							'category_id' => $this->input->post('category_id'),
							'gender' => $this->input->post('gender'),
							'blood_group' => $this->input->post('blood_group'),
							'height' => $this->input->post('height'),
							'weight' => $this->input->post('weight'),
							'ec_no' => $this->input->post('ec_no'),
							'image' => $this->input->post('image'),
							'email' => $this->input->post('email'),
							'signature' => $this->input->post('signature'),
							'otherDoc' => $this->input->post('otherDoc'),
							'aadhaar_number' => $this->input->post('aadhaar_number'),
							'steps' => 1,
							'is_active' => 'yes',
							'created_by' => $branchId
						);
						//print_r($student_data);exit;
						if ($inserted_id = $this->Common_model->data_insert('students', $student_data)) {
							$student_login = array(
								'created_byadmin' => $branchId,
								'user_id' => $inserted_id,
								'username' => 'std' . $inserted_id,
								'password' => get_random_password(10, 10, true),
								'role' => 'student',
								'is_active' => 'yes'
							);
							$student_session = array(
								'fk_createdby' => $branchId,
								'fk_batch_id' => $this->input->post('batch_id'),
								'session_id' => $this->input->post('session_id'),
								'ec_no' => $this->input->post('ec_no'),
								'mc_no' => 1,
								'is_active' => 'yes',
								'student_id' => $inserted_id,
								'class_id' => $this->input->post('class_id'),
								'section_id' => '',
							);
							$student_history = array(
								'student_id' => $inserted_id,
								'session_id' => $this->input->post('session_id'),
								'class_id' => $this->input->post('class_id'),
								'section_id' => '',
								'admission_date' => $this->input->post('admission_date'),
							);
							if ($this->Common_model->data_insert('student_session', $student_session)) {
								if ($this->Common_model->data_insert('student_history', $student_history)) {
									if ($this->Common_model->data_insert('users', $student_login)) {
										http_response_code('200');
										$arr = array('Status' => "Success", 'data' => array('student_id' => $inserted_id), "msg" => "Student Admission Step 1 Basic Information Is Completed");
									}
								}
							} else {
								http_response_code('200');
								$arr = array('Status' => "failed", 'data' => [], "msg" => "Ohh! someting Went Wrong Please Try Again");
							}
						}
						echo json_encode($arr);
						exit;
					}
				} else {
					http_response_code('401');
					$arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}
	public function addstudentSetp2()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->post('token');
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header);
				if ($jwtData['role'] == 'school') {
					$branchId = $jwtData['ID'];
					$params   = $this->input->post();
					$student_data = array(
						'father_name' => $params['father_name'],
						'father_phone' => $params['father_phone'],
						'father_occupation' => $params['father_occupation'],
						'mother_name' => $params['mother_name'],
						'mother_phone' => $params['mother_phone'],
						'guardian_phone' => $params['guardian_phone'],
						'guardian_name' => $params['guardian_name'],
						'mother_occupation' => $params['mother_occupation'],
						'address' => $params['address'],
						'Profile_status' => 'Pending',
						'steps' => 2,
					);
					if ($this->Common_model->data_update('students', $student_data, array('id' => $params['student_id']))) {
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => array('student_id' => $params['student_id']), "msg" => "Student Admission Step 1 Basic Information Is Completed");
					} else {
						http_response_code('200');
						$arr = array('Status' => "failed", 'data' => [], "msg" => "Ohh! someting Went Wrong Please Try Again");
					}

					echo json_encode($arr);
					exit;
				} else {
					http_response_code('401');
					$arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}

	public function getfeescollection()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = $this->input->post();
			//json_decode(file_get_contents('php://input'), true); //
			if (empty($params['admission_number']) || empty($params['dob']) || empty($params['user_name'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					if (empty($params['token'])) {
						http_response_code('401');
						//echo json_encode(array("status" => false, "message" => $e->getMessage()));
						$arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
						exit;
					}
					$jwtData = $this->objOfJwt->DecodeToken($params['token']);
					if ($jwtData['role'] == 'school') {
						$branchID = $jwtData['branchID'];
						if ($student = $this->Student_model->checkStudentwithUser_name($params['user_name'], $branchID)) {
							$studentID = $student[0]['user_id'];
							if ($data = $this->Student_model->checkStudentwithadd_dob($params['admission_number'], $params['dob'], $studentID, $branchID)) {
								//print_r($data) ;exit;
								$feesDetails = $this->getStudentFeesDetails($branchID, $studentID, $data[0]['class_id'], $data[0]['session_id']);
								echo json_encode($feesDetails);
								exit;
							} else {
								$arr = array('Status' => "Failed", 'data' => [], "msg" => "Please Enter correct admission number or date of birth");
							}
						} else {
							http_response_code('401');
							$arr = array('Status' => "Failed", 'data' => [], "msg" => "No student present with this username");
						}
					} else {
						http_response_code('401');
						$arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
			}
			echo json_encode($arr);
			exit;
		}
	}

	// public function getStudentFeesDetails($branchID,)
	// {
	// 	$fees_helper = new Fees_helper();

	// 	$todayDate =  Date("Y-m-d");
	// 	$method = $this->input->server('REQUEST_METHOD');
	// 	if ($method != 'POST') {
	// 		echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
	// 		exit;
	// 	} else {
	// 		$params   = json_decode(file_get_contents('php://input'), true);
	// 		$header = $this->input->request_headers();
	// 		try {
	// 			$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);

	// 			if ($jwtData['role'] == 'school') {
	// 				$staffID = '';
	// 				$branchID = $jwtData['ID'];
	// 			} else {
	// 				$staffID = $jwtData['ID'];
	// 				$branchID = $jwtData['branchID'];
	// 			}
	// 			$latedata = $this->Common_model->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
	// 			$student_id = $params['student_id'];
	// 			$searchDate = $params['search_date'];
	// 			$class = $params['class_id'];
	// 			$academy_session_id = $params['session_id'];
	// 			if (empty($academy_session_id) || empty($student_id) || empty($searchDate) || empty($class) || $class == 0) {
	// 				$arr = array('Status' => "Success", "msg" => "please entered all required field");
	// 			} else {
	// 				$session_details = $this->Common_model->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
	// 				$session_end = $session_details[0]['end_date'];
	// 				$upcoming_fees = $fees_helper->getStudentStudentPaidUpcomingFees($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id);

	// 				$getStudentFeesDetailsData = $this->FeesCollection_model->getStudentFeesDetails($branchID, $student_id);
	// 				$getStudentFeesDetails = array();
	// 				foreach ($getStudentFeesDetailsData as $emi_key => $emidata) {
	// 					//print_r($emidata);
	// 					if ($emidata['status'] == 'due') {
	// 						if ($todayDate > $emidata['emi_date']) {
	// 							$datetime1 = new DateTime($todayDate);
	// 							$datetime2 = new DateTime($emidata['emi_date']);

	// 							$difference = $datetime1->diff($datetime2);
	// 							$nodays = $difference->days;
	// 							if ($latedata > 0) {
	// 								$late_fine = $latedata[0]['fine_type'];
	// 								$fine_amount = $latedata[0]['fine_amount'];
	// 								$emidata['late_fine'] = $nodays * $fine_amount;
	// 								// $fees_master['fess_amount']=$fees_master['due_amount'];

	// 							}
	// 						} else {

	// 							$emidata['late_fine'] = 0;
	// 						}
	// 					} else {
	// 						$emidata['late_fine'] = 0;
	// 					}
	// 					array_push($getStudentFeesDetails, $emidata);
	// 				}
	// 				//print_r($getStudentFeesDetails); 

	// 				//	exit;

	// 				$getStudentinformation = $this->FeesCollection_model->getStudentinformation($branchID, $student_id);
	// 				$getPaidRecipt = $this->FeesCollection_model->getFeesMasterPaidGroup($branchID, $student_id, $academy_session_id);
	// 				// echo json_encode($getPaidRecipt);exit;
	// 				foreach ($getPaidRecipt as $key => $receipt) {
	// 					$get_paid = $this->FeesCollection_model->getFeesMasterPaid($branchID, $class, $student_id, $academy_session_id, $receipt['fees_receipt_id']);

	// 					$getPaidRecipt[$key]["children"] = $get_paid;
	// 				}
	// 				usort($upcoming_fees, function ($a, $b) {
	// 					return new DateTime($a['next_due_date']) <=> new DateTime($b['next_due_date']);
	// 				});
	// 				if (count($getStudentinformation) > 0 || count($getStudentFeesDetails) || count($upcoming_fees) || count($getPaidRecipt)) {
	// 					http_response_code('200');
	// 					$arr = array('Status' => "Success", "data" => $getStudentinformation, "emi_data" => $getStudentFeesDetails, "upcoming_payments" => $upcoming_fees, "Paid_fees" => $getPaidRecipt);
	// 				} else {
	// 					http_response_code('400');
	// 					$arr = array('Status' => "failed", 'message' => "No Data Found");
	// 				}
	// 			}
	// 			echo json_encode($arr);
	// 		} catch (Exception $e) {
	// 			http_response_code('401');
	// 			echo json_encode(array("status" => false, "message" => $e->getMessage()));
	// 			exit;
	// 		}
	// 	}
	// }
	public function getStudentFeesDetails($branchID, $student_id, $class, $academy_session_id)
	{
		$fees_helper = new Fees_helper();
		$todayDate = Date("Y-m-d");

		$latedata = $this->Common_model->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
		$searchDate = date('Y-m-d');

		if (empty($academy_session_id) || empty($student_id) || empty($searchDate) || empty($class) || $class == 0) {
			return array('Status' => "Success", "msg" => "Please enter all required fields");
		}

		$session_details = $this->Common_model->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
		$session_end = $session_details[0]['end_date'];
		$upcoming_fees = $fees_helper->getStudentStudentPaidUpcomingFees($student_id, $class, $branchID, $searchDate, $session_end, $academy_session_id);
		$getStudentFeesDetailsData = $this->FeesCollection_model->getStudentFeesDetails($branchID, $student_id);
		$getStudentFeesDetails = array();

		foreach ($getStudentFeesDetailsData as $emi_key => $emidata) {
			if ($emidata['status'] == 'due') {
				if ($todayDate > $emidata['emi_date']) {
					$datetime1 = new DateTime($todayDate);
					$datetime2 = new DateTime($emidata['emi_date']);
					$difference = $datetime1->diff($datetime2);
					$nodays = $difference->days;
					if ($latedata > 0) {
						$late_fine = $latedata[0]['fine_type'];
						$fine_amount = $latedata[0]['fine_amount'];
						$emidata['late_fine'] = $nodays * $fine_amount;
					}
				} else {
					$emidata['late_fine'] = 0;
				}
			} else {
				$emidata['late_fine'] = 0;
			}
			array_push($getStudentFeesDetails, $emidata);
		}

		$getStudentinformation = $this->FeesCollection_model->getStudentinformation($branchID, $student_id);
		$getPaidRecipt = $this->FeesCollection_model->getFeesMasterPaidGroup($branchID, $student_id, $academy_session_id);

		foreach ($getPaidRecipt as $key => $receipt) {
			$get_paid = $this->FeesCollection_model->getFeesMasterPaid($branchID, $class, $student_id, $academy_session_id, $receipt['fees_receipt_id']);
			$getPaidRecipt[$key]["children"] = $get_paid;
		}

		usort($upcoming_fees, function ($a, $b) {
			return new DateTime($a['next_due_date']) <=> new DateTime($b['next_due_date']);
		});

		if (count($getStudentinformation) > 0 || count($getStudentFeesDetails) || count($upcoming_fees) || count($getPaidRecipt)) {
			return array('Status' => "Success", "data" => $getStudentinformation, "emi_data" => $getStudentFeesDetails, "upcoming_payments" => $upcoming_fees, "Paid_fees" => $getPaidRecipt);
		} else {
			return array('Status' => "failed", 'message' => "No Data Found");
		}
	}

	public function getactiveSession()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->get('token');
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header);
				if ($jwtData['role'] == 'school') {
					$branchID = $jwtData['ID'];
					if ($data = $this->Common_model->commonDropdown('settings', array("fk_branchId" => $branchID), 'session_id')) {
						http_response_code('200');
						echo json_encode($data);
						exit;
					} else {
						http_response_code('200');
						$arr = array(
							'Status' => "Failed",
							'data' => [],
							'msg' => "No data found."
						);
					}
				} else {
					http_response_code('401');
					$arr = array('Status' => "Unauthorized", 'data' => [], "msg" => "You are unauthorized");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
		echo json_encode($arr);
	}
	public function sendStudentPushNotifcation()
	{
		$method = $this->input->server('REQUEST_METHOD'); {
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$title = $this->input->get('title');
				$message = $this->input->get('message');
				$student_id = $this->input->get('student_id');
				$branchID = $this->input->get('branchID');
				if ($student_token = $this->Notification_model->getpushNotificationStudentById($branchID, $student_id)) {
					if (count($student_token) > 0) {
						pushnotificationCommunication($title, $message, $student_token, 'NoticeBoard', $branchID);
					}
				}
			}
		}
	}

	public function sendNotifications()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->get('token');
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header);
				if ($jwtData['role'] == 'school') {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$currentDate = date('Y-m-d');

				$notifications = $this->Notification_model->getNotificationsByPublishDate($currentDate, $branchID);
				foreach ($notifications as $notification) {
					$title = $notification['title'];
					$message = $notification['message'];
					if ($notification['visible_parent'] == "yes") {
						$student_token = $this->Notification_model->getpushNotificationStudent($branchID);
						if (count($student_token) > 0) {
							pushnotificationCommunication($title, $message, $student_token, 'NoticeBoard', $branchID);
						}
					}

					if ($notification['visible_staff'] == "yes") {
						$roleID = $this->Notification_model->getstaffRole($notification['id']);
						//print_r($roleID);
						if (count($roleID) > 0) {
							$staff_token = $this->Notification_model->pushNotificationStaff($branchID, $roleID);
							if (count($staff_token) > 0) {
								pushnotificationCommunication($title, $message, $staff_token, 'NoticeBoard', $branchID);
							}
						}
					}
				}
				echo json_encode(array("Status" => "Success", "Message" => "Notification send succesfully"));
				exit;
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}
	public function getstudentAttendance()
	{
	    	$method = $this->input->server('REQUEST_METHOD');
	    	if($method=='POST')
	    	{
	    	    $data = array(
					'student_session_id' => $this->input->post('student_session_id'),
					'staf_id' =>0,
					'sectons' => 0,
					'classs' => 0,
					'date' => $this->input->post('attendance_date'),
					'intime' => $this->input->post('intime'),
					'attendence_type_id' => 1,
					'is_active'=> 'yes',
					'remark'=> 'Impinj',
					'fk_branchID' => $this->input->post('fk_branchid'),
					);
	    	    
	    	    if($this->Common_model->insert_attendance($data))
	    	    {
	    	        echo json_encode(array('log_id'=>$this->input->post('log_id')));
	    	    }
	    	}
	    }
	public function updatestudentAttendance()
	{
	    	$method = $this->input->server('REQUEST_METHOD');
	    	if($method=='POST')
	    	{
	    	    $data = array(
					'student_session_id' => $this->input->post('student_session_id'),
					'date' => $this->input->post('attendance_date'),
					'outtime' => $this->input->post('outime'),
					);
	    	    
	    	    if($this->Common_model->update_attendance($data))
	    	    {
	    	        echo json_encode(array('log_id'=>$this->input->post('log_id')));
	    	        
	    	    }
	    	}
	    }  

    public function sendwhatsappalertstudent()
	{
			$method = $this->input->server('REQUEST_METHOD');
			if($method=='POST')
			{
					$params  = json_decode(file_get_contents('php://input'), true);
					if(isset($params['sendwhatsappalert']) && $params['sendwhatsappalert']==1)
					{
						$enroll_id = $params['enroll_id'];
						$dtNov = $params['dtNov'];
						$branchid = $params['branchid'];
							$whatsappString= md5(42);
						$dateObj = new DateTime($dtNov);
						$attendance_date= $dateObj->format('Y-m-d');
						$attentdanceDateTime = date('d-m-Y H:i:s', strtotime($dtNov));
						if (empty($enroll_id) || empty($dtNov) || empty($branchid)) {
						$arr = array('Status' => "Failed", "msg" => "Please enter all required field");
						echo json_encode($arr);
						exit;
						}else{
							if($data=$this->Attendace_model->getstudentByEcNo($enroll_id,$branchid))
							{
								$student_session_id = $data[0]['student_session_id'];
								$student_id = $data[0]['student_id'];
								$guardian_phone = $data[0]['guardian_phone'];
								$student_name = $data[0]['firstname'].' '.$data[0]['lastname'];
								$standard = $data[0]['class'].' '.$data[0]['section'];
								$getstdentData = $this->Common_model->fetch_all_table_new('student_attendences',array('student_session_id'=>$student_session_id,'date'=>$attendance_date,'fk_branchID'=> $branchid,'status'=>'IN'));
								//print_r($data);exit;
								if(count($getstdentData)==1)
								{
									$inout = "Left the Class";
									$attendance_id =$getstdentData[0]['id'];
									$updateData= array(
										'outtime'=>$attentdanceDateTime,
										'status'=>'OUT'
									);
									$this->Common_model->data_update('student_attendences',$updateData,array('id'=>$attendance_id));
								}else{
									//$message = "Dear Parents your ward $student_name has reached at $attentdanceDateTime Regards Wings Institute ";
									$inout = "Reached the Class";
									
									$insertData= array(
										'intime'=>$attentdanceDateTime,
										'status'=>'IN',
										'student_session_id'=>$student_session_id,
										'fk_branchID'=>$branchid,
										'date'=>$attendance_date,
										'attendence_type_id'=>1,
										'remark'=>'biometeric'
									);
									$this->Common_model->data_insert('student_attendences',$insertData);

									}	
									$branchId= md5(42);
									//$phone_no = '6200938310';
									$whatsphonestring ="91$guardian_phone@c.us";
									
									$headers = array(
										"Content-Type: application/json"
									);
									$message = " Student: $student_name \n Standard: *$standard*\n\n Punched on: *$attentdanceDateTime* \n $inout \n\n Class/School :*Wings institute*";
									$data= array(
										'chatId'=>$whatsphonestring,
										'contentType'=>'string',
										'content'=>$message
									);
									$url = "https://automessage.in:3000/client/sendMessage/$whatsappString";
									//echo $url; exit;
									$ch = curl_init();
									curl_setopt($ch, CURLOPT_URL, $url);
									curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
									curl_setopt($ch, CURLOPT_POST, true);
									curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
									curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, FALSE);
									curl_setopt($ch, CURLOPT_SSL_VERIFYHOST,  2);
									curl_setopt($ch, CURLOPT_HTTPHEADER, array(
										'Content-Type: application/x-www-form-urlencoded'
									));
									header("Access-Control-Allow-Origin: *");
									$response = curl_exec($ch); 
									//echo json_encode($data);
									echo $response;
							}

						}

					}
			}
	    }
		public function sendwhatsappapi()
	    {
	        $method = $this->input->server('REQUEST_METHOD');
	    	if($method=='GET')
	    	{
	    	      $guardian_phone=$_GET['mobile_no'];
                   $message=$_GET['mobile_no'];
                   $message=urlencode($_GET['message']);
                   $InstanceID=$_GET['InstanceID'];
                   $AccessToken=$_GET['AccessToken'];
                   //&InstanceID=66D02DDD963D6&AccessToken=66d02aa22b9d7  66D02DDD963D6
                   $url="https://app.smartwhatsappapi.co.in/api/send?number=$guardian_phone&type=text&message=$message&instance_id=$InstanceID&access_token=$AccessToken";
                  // file_put_contents('razorpay_event.log', print_r($url, true) . PHP_EOL, FILE_APPEND);
                   // $url = "https://wapp.smartwhatsappapi.co.in/api/send?number=$guardian_phone&type=text&message=$message&instance_id=$InstanceID&access_token=$AccessToken";
                   $curl = curl_init($url);
                   curl_setopt($curl, CURLOPT_URL, $url);
                   curl_setopt($curl, CURLOPT_HEADER, false);
                   curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);    
                   $response = curl_exec($curl);
                   curl_close($curl); 


				    	//pushnotificationCommunication($title, $message, $token, 'NoticeBoard', $branchID);
	    	}
	    	
	        
	        
	    }
		public function getSabPaisaCallBack(){
			$method = $this->input->server('REQUEST_METHOD');
	    	if($method=='POST')
	    	{
				$logFile = __DIR__ . '/post-data.log';
				// Prepare the log entry
				$timestamp = date("Y-m-d H:i:s");
				$postData = json_encode($_POST, JSON_PRETTY_PRINT);

				// Combine into one log string
				$logMessage = "[$timestamp] POST Data:\n$postData\n\n";

				// Append the log entry to the file
				file_put_contents($logFile, $logMessage, FILE_APPEND);

				// Optional: confirmation
				echo "POST data logged.";
			}
			

		}
		public function studentPushnotification()
		{
			$method = $this->input->server('REQUEST_METHOD');
	    	if($method=='GET')
	    	{
	    	    //print_r($_GET);
					$student_session_id= $this->input->get('student_session_id');
					$branchID =$this->input->get('branchID');
					$attandance_date =$this->input->get('attandance_date');
					$dtNow =$this->input->get('dtNow');
					$type =$this->input->get('type');
					$student_session = $this->Attendace_model->studentsessiondetails($student_session_id, $branchID);
					$student_name = $student_session[0]['firstname'] . ' ' . $student_session[0]['lastname'];
					$section_id = $student_session[0]['section_id'];
					$class_id = $student_session[0]['class_id'];
                     if($type=='IN')
					 {
						$status='reached';
					 }else{
						$status='left';
					 }
				  	$message = "Dear Parent Your child $student_name is  at $status  $dtNow ";
					$token = $student_session[0]['device_token'];
					if ($token != NULL || !empty($token)) {
					    $title='Attendance Alert';
						pushnotificationCommunication($title, $message, $token, 'NoticeBoard', $branchID);
				 	}
		       
		    }
		}

	// public function collectFessmasterPayment_urgent()
	// {
	// 	$method = $this->input->server('REQUEST_METHOD');
	// 	if ($method != 'POST') {
	// 		echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
	// 		exit;
	// 	} else {
	// 		$postData   = $this->input->post();
	// 		//print_r($postData);	exit;
	// 		//$postData = $params['arg'];
	// 		$TxnId = $postData['sabpaisaTxnId'];
	// 		$clientTxnId = $postData['clientTxnId'];
	// 		// $header = $this->input->request_headers();
	// 		// try {
	// 			//$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
	// 			$branchID = $postData['branchID'];
	// 			$student_id = $postData['student_id'];
	// 			$payment_type = 'online';
	// 		    $academy_session_id = $postData['session_id'];;
	// 			if ((empty($payment_type) || empty($student_id) || empty($academy_session_id) || $postData['amount']==0)) {
	// 				http_response_code('400');
	// 				$arr = array(
	// 					'Status' => "Failed",
	// 					"msg" => "please entered all required field"
	// 				);
	// 				echo json_encode($arr);
	// 				exit;
	// 			} else {
	// 				$payment_reciept = array(
	// 					'receipt_no' => receiptNumber($branchID),
	// 					'Fees_info' => 'fess master payment',
	// 					'fees_discount' => 0,
	// 					'receipt_amount' => $postData['amount'],
	// 					'total_payable_amount' => $postData['amount'],
	// 					'receipt_date' => $postData['receipt_date'],
	// 					'fk_student_id' => $student_id,
	// 					'fk_branchID' => $branchID,
	// 					'receipt_type' => 'Fees_master',
	// 					'payment_mode' => $payment_type,
	// 					'recived_by' => $branchID,
	// 					'role_type' => 'Parent',
	// 					'payment_status' => 'paid',
	// 					'academy_session_id' => $academy_session_id,
	// 					'TxnId' => $TxnId,
	// 					'fk_emi_id' => 0
	// 				);

	// 				if ($fees_recipt_id = $this->FeesCollection_model->collectFessmasterPaymentOnline($student_id, $payment_reciept, $clientTxnId)) {
	// 					$branchName = $this->Branch_model->getBranchDetails($branchID);
	// 					$student_token = $this->Notification_model->getpushNotificationStudentAndNameById($branchID, $student_id);
	// 					// print_r($student_token);exit;
	// 					// if (count($student_token) > 0) {
	// 					// 	$payment_date = date('Y-m-d');
	// 					// 	$title = "Payment Successful";
	// 					// 	$message = "Dear Parent,\n\nThis is to inform you that a payment of {$postData['amount']} has been successfully received for {$student_token[0]['full_name']}. The payment was made using {$payment_type} on {$payment_date}. The receipt number for the transaction is {$payment_reciept['receipt_no']}.\n\nThank you.\n\nSincerely,\n";
	// 					// 	$message .= $branchName[0]['branch_name'] ? $branchName[0]['branch_name'] : "Principal";
	// 					// 	pushnotificationCommunication($title, $message, $student_token[0]['device_token'], 'Fees', $branchID);
	// 					// 	$notification_data = array(
	// 					// 		"student_id" => $student_id,
	// 					// 		"fk_branchID" => $branchID,
	// 					// 		"type" => 'student',
	// 					// 		"message" => $message,
	// 					// 		"title" => $title
	// 					// 	);
	// 					// 	$notificationID = $this->Common_model->data_insert('notification_table', $notification_data);
	// 					// }
	// 					http_response_code('200');
	// 					$arr = array('Status' => "Success", "data" => $fees_recipt_id);
	// 				} else {
	// 					http_response_code('400');
	// 					$arr = array('Status' => "failed", 'message' => '!ohh someting went Wrong please try Again');
	// 				}

	// 				echo json_encode($arr);
	// 				exit;
	// 			}
	// 		// } catch (Exception $e) {
	// 		// 	http_response_code('401');
	// 		// 	echo json_encode(array("status" => false, "message" => $e->getMessage()));
	// 		// 	exit;
	// 		// }
	// 	}
	// }

	public function updateStudentExamAttendance()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {

        $branchID=40;
		$examData =[
			[ "exam_id" => "198", "subject_id" => "284", "exam_date" => "2025-09-02", "subject" => "ENGLISH I" ],
			[ "exam_id" => "198", "subject_id" => "282", "exam_date" => "2025-09-04", "subject" => "NUMBER I" ],
			[ "exam_id" => "198", "subject_id" => "285", "exam_date" => "2025-09-09", "subject" => "ENGLISH II" ],
			[ "exam_id" => "198", "subject_id" => "283", "exam_date" => "2025-09-13", "subject" => "NUMBER II" ]
		];
			foreach($examData as $key => $exam_value){
				$getStudentData = $this->Exam_model->getStudentListExamMarks($exam_value['exam_id'], $exam_value['subject_id'], $exam_value['exam_date']);
			//echo 
			foreach($getStudentData as $key => $value){		
				$exam_type_marks_id = $value['exam_type_marks_id'];	
				$student_id = $value['student_id'];	
				$student_session_ID = $value['student_session_id'];	

				if($attendance_status = $this->Attendace_model->student_attendances_check($exam_value['exam_date'], $student_session_ID, $branchID))
				{
					echo $attendance_status[0]['type'].'=========>'.$student_id."<br>";
				  if($attendance_status[0]['type']=='Absent')
					 {
						echo "exam_type_marks_id---->".$exam_type_marks_id."<br>";
						 //$this->Common_model->data_update('exam_type_marks',array('status'=>'AB'),array('id'=>$exam_type_marks_id));

						 $this->Exam_model->UpdateStudentExamParesent($exam_type_marks_id);
					 }
				}
			}
			}

			
	}
  } 
  
    public function getAbsentIStudentList()
	{
		$branchID=40;
		$exam_date = '2025-09-02';
		$getAbsentIStudentList = $this->Attendace_model->getAbsentIStudentList($exam_date, $branchID);
		//print_r($getAbsentIStudentList);
	}
		
 	public function studentPushnotification_demo()
		{
			$method = $this->input->server('REQUEST_METHOD');
	    	if($method=='GET')
	    	{
					$student_session_id= $this->input->get('student_session_id');
					$branchID =$this->input->get('branchID');
					$attandance_date =$this->input->get('attandance_date');
					$dtNow =$this->input->get('dtNow');
					$type =$this->input->get('type');
					$student_session = $this->Attendace_model->studentsessiondetails($student_session_id, $branchID);
					$student_name = $student_session[0]['firstname'] . ' ' . $student_session[0]['lastname'];
					$section_id = $student_session[0]['section_id'];
					$class_id = $student_session[0]['class_id'];
					$guardian_phone = $student_session[0]['guardian_phone'];
					$message =$this->input->get('message');	
					switch ($type) {
                    case "all":
                        //echo "all";
                        sendSms($message,$guardian_phone,$student_name,$dtNow);
                        sendWhatsapp($branchID,$message,$guardian_phone,$student_name,$dtNow);
                        $token = $student_session[0]['device_token'];
				    	if ($token != NULL || !empty($token)) {
					     $title='Attendance Alert';
					   // echo "noti";
					   	pushnotificationCommunication($title, $message, $token, 'NoticeBoard', $branchID);
				    	}
                        break;
                
                    case "sms":
                       // echo "sms!";
                        sendSms($message,$guardian_phone,$student_name,$dtNow);
                        $token = $student_session[0]['device_token'];
				    	if ($token != NULL || !empty($token)) {
					     $title='Attendance Alert';
					   // echo "noti";
					   
					   	pushnotificationCommunication($title, $message, $token, 'NoticeBoard', $branchID);
				    	}
                        break;
                
                    case "wp":
                       sendWhatsapp($branchID,$message,$guardian_phone,$student_name,$dtNow);
                       $token = $student_session[0]['device_token'];
				    	if ($token != NULL || !empty($token)) {
					     $title='Attendance Alert';
					   // echo "noti";
					   
					   	pushnotificationCommunication($title, $message, $token, 'NoticeBoard', $branchID);
				    	}
                        break;
                
                    case "notification":
                        
                        $token = $student_session[0]['device_token'];
				    	if ($token != NULL || !empty($token)) {
					     $title='Attendance Alert';
					   // echo "noti";
					   
					   	pushnotificationCommunication($title, $message, $token, 'NoticeBoard', $branchID);
				    	}
                       
                        break;
					}
		       
		    }
		}

			

}
   

