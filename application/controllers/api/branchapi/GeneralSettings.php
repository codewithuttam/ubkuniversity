<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';

class GeneralSettings extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->objOfJwt = new CreatorJwt();;
		$this->load->model('GeneralSetting_model');
		$this->load->model('Branch_model');
		$this->load->model('Common_model');
		//header('Access-Control-Allow-Origin: *');
		//header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
		//header('Access-Control-Max-Age: 1000');
		//header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
	}

	public function addfeesreceipt()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$header = $this->input->request_headers();
			if (empty($params['businessName']) || empty($params['businessAddress'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$branchID = $jwtData['ID'];
					$insert_array = array(
						'name' => $params['businessName'],
						'fk_branchID' => $branchID,
						'cin' => $params['cin'],
						'address' => $params['businessAddress'],
						'email_id' => $params['email'],
						'note' => $params['note'],
					);
					if ($data = $this->GeneralSetting_model->addgeneralsettingsdata('fee_receipt_info', $insert_array, $branchID)) {
						if ($this->Common_model->data_update('branch', array('genrall_settings' => 'Complete'), array('branch_id' => $branchID))) {
							http_response_code('200');
							$arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees added Successfully");
						}
					} else {
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
			}
			echo json_encode($arr);
		}
	}

	public function feereceiptdata()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$branchID = $jwtData['ID'];
				if ($data = $this->GeneralSetting_model->generalsettingsData('fee_receipt_info', $branchID)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees list");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	//-----------------------------------ORGANIZATION-----------------------------------------------------//
	public function addorganizationSetting()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params = $this->input->post();
			$header = $this->input->request_headers();
			if (empty($params['name']) || empty($params['currency']) || empty($params['code']) || empty($params['time_zone'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$branchID = $jwtData['ID'];
					if ($this->input->post('late_absent_day') == NULL) {
						$late_absent_day = 3;
					} else {
						$late_absent_day = $this->input->post('late_absent_day');
					}
					$insert_array = array(
						'name' => $this->input->post('name'),
						'fk_branchId' => $branchID,
						'currency' => $this->input->post('currency'),
						'logo' 		=> $this->input->post('logo'),
						'address' 		=> $this->input->post('address'),
						'country_code' => $this->input->post('code'),
						'time_zone' => $this->input->post('time_zone'),
						'about_us' => $this->input->post('about_us'),
						'admission_prefix' => $this->input->post('admission_prefix'),
						'admission_no_prefix' => $this->input->post('admission_start_number'),
						'late_absent_day' => $late_absent_day,
						'attendance_salary_calculation' => $this->input->post('attendance_salary_calculation'),
						'terms_condition' => $this->input->post('terms_condition'),
						'privacy_policy' => $this->input->post('privacy_policy'),
						'weekly_off' => json_encode($this->input->post('weekly_off_day')),
						'affliated_board_id' => $this->input->post('affliated_board_id'),
						'salary_period' => $this->input->post('salary_period'),
						'multiple_shift' => $this->input->post('multiple_shift'),
						'readmission_charges' => $this->input->post('readmission_charges'),
						'json_file' => $this->input->post('json_file'),
					);
					//print_r($insert_array);exit;
					$inOutSetting = array(
						'in_from' => $this->input->post('in_time_start'),
						'in_to' => $this->input->post('in_time_end'),
						'out_from' => $this->input->post('out_time_start'),
						'out_to' => $this->input->post('out_time_end'),
						'fk_adminid' => $branchID
					);

					$json_file = $this->input->post('json_file');
					if ($json = $this->Common_model->getimagebyID('json_file', 'settings', array('fk_branchId' => $branchID))) {
						if ($json[0]['json_file'] != " " || $json[0]['json_file'] != NULL || !empty($json[0]['json_file'])) {
							if ($json_file != $json[0]['json_file']) {
								$fileToDelete = 'uploads/firebase-token/' . $json[0]['json_file'];
								if (file_exists($fileToDelete)) {
									unlink($fileToDelete);
								}
							}
						}
					}

					$logo = $this->input->post('logo');
					if ($image = $this->Common_model->getimagebyID('logo', 'settings', array('fk_branchId' => $branchID))) {
						if ($image[0]['logo'] != " " || $image[0]['logo'] != NULL || !empty($image[0]['logo'])) {
							if ($logo != $image[0]['logo']) {
								$fileToDelete = 'uploads/branch/logo/' . $image[0]['logo'];
								if (file_exists($fileToDelete)) {
									unlink($fileToDelete);
								}
							}
						}
					}
					if ($data = $this->GeneralSetting_model->addgeneralsettingsdata('settings', $insert_array, $branchID)) {
						$inoutres = $this->GeneralSetting_model->inoutSetting($inOutSetting, $branchID);
						if ($inoutres) {
							http_response_code('200');
							$arr = array('Status' => "Success", 'data' => $data, 'inout_setting' => $inoutres, "msg" => "Organization settings added Successfully");
						} else {
							$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
						}
					} else {
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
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

	 public function firebaseJsonUpload()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			if($_FILES['file']['name']!=''){
				if(!is_dir('uploads/firebase-token/')) {
					umask(0);
					mkdir('uploads/firebase-token/',0777);
				}
				$time=time();
				$config['upload_path'] = 'uploads/firebase-token/';
				$config['file_name'] = $time.$_FILES['file']['name'];
				$UploadFile=$config['file_name'];
				$config['allowed_types'] = 'json|JSON';
				$config['image_library'] = 'gd2';
				$config['overwrite'] = TRUE;
				$config['encrypt_name'] = FALSE;
				$config['remove_spaces'] = FALSE;
				$this->load->library('upload',$config);
				if ( ! is_dir($config['upload_path']) ) die("THE UPLOAD DIRECTORY DOES NOT EXIST"); 
				if ( ! $this->upload->do_upload('file'))
				{
						echo 'Not Uploaded'; exit;
				} else {
					$this->upload->initialize($config);
					$source_image=realpath('uploads/firebase-token/'.$UploadFile);
					$config['image_library']   = 'gd2';
					$config['source_image']    = $source_image;
					$config['create_thumb']    = TRUE;
					$config['maintain_ratio']  = FALSE;
					$config['new_image']       =    'uploads/firebase-token/'.$time.$_FILES['file']['name'];
					$config['thumb_marker']    = '';
					//$product_small_image=thumb_'.$time."_".$_FILES['small_image']['name'];
					}
					$arr = array(
						'Status' => "Success",
						'data' => $UploadFile,
						"msg" => "photo added successfully"
					);
			}else{
				$arr = array(
					'Status' => "Success",
					'data' => [],
					"msg" => "something is wrong"
				);
			}
			echo json_encode($arr);
		}
	}
	public function addFeesInfo()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$postData   = json_decode(file_get_contents('php://input'), true);

			$params = $postData['arg'];
			//	print_r($params);exit;
			$header = $this->input->request_headers();
			if (empty($params['Bussiness_name']) || empty($params['receipt_prefix']) || empty($params['Bussiness_address']) || empty($params['recipt_start_number']) || empty($params['offical_number'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$branchID = $jwtData['ID'];
					$insert_array = array(
						'name' => $params['Bussiness_name'],
						'fk_branchId' => $branchID,
						'cin' => $params['cin'],
						'offical_number' 		=> $params['offical_number'],
						'receipt_prefix' 		=> $params['receipt_prefix'],
						'fees_receipt_logo' => $params['fees_receipt_logo'],
						'recipt_start_number' => $params['recipt_start_number'],
						'address' => $params['Bussiness_address'],
						'school_Code' => $params['school_Code'],
						'school_no' => $params['school_no'],
						'affliated_number' => $params['affiliation_no'],
						'affliated_description' => $params['affiliation_desc'],
						'udise_code' => $params['udise_code'],
						'stamp' => $params['stamp'],
						'principal_signature' => $params['principal_signature'],
						'manager_signature' => $params['manager_signature'],
						'email_id' => $params['email_id'],
						'color_code' => $params['color_code'],
						'fontcolor_code' => $params['fontcolor_code'],
						'note' => $params['note'],
						'fk_state_id' => isset($params['state_id']) ? $params['state_id'] : '',
						//'website' => $params['website'],
					);
					//echo "<pre>";
					//print_r($insert_array); exit;
					$fees_recipt_settings = array(
						'fk_branchId' => $branchID,
					);
					// $manage_fine = array(
					// 	'fine_amount' => $params['fine_amount'],
					// 	'fine_type' => $params['fine_type'],
					// 	'fk_branchID' => $branchID
					// );
					if ($image = $this->Common_model->getimagebyID('fees_receipt_logo,principal_signature,manager_signature,stamp', 'fee_receipt_info', array('fk_branchId' => $branchID))) {
						if ($image[0]['fees_receipt_logo'] != " " || $image[0]['fees_receipt_logo'] != NULL) {
							if ($params['fees_receipt_logo'] != $image[0]['fees_receipt_logo']) {
								$fileToDelete = 'uploads/branch/logo/' . $image[0]['fees_receipt_logo'];
								if (file_exists($fileToDelete)) {
									unlink($fileToDelete);
								}
							}
						}
						if ($image[0]['principal_signature'] != " " || $image[0]['principal_signature'] != NULL) {
							if ($params['principal_signature'] != $image[0]['principal_signature']) {
								$fileToDelete = 'uploads/branch/logo/' . $image[0]['principal_signature'];
								if (file_exists($fileToDelete)) {
									unlink($fileToDelete);
								}
							}
						}
						if ($image[0]['manager_signature'] != " " || $image[0]['manager_signature'] != NULL) {
							if ($params['manager_signature'] != $image[0]['manager_signature']) {
								$fileToDelete = 'uploads/branch/logo/' . $image[0]['manager_signature'];
								if (file_exists($fileToDelete)) {
									unlink($fileToDelete);
								}
							}
						}
						if ($image[0]['stamp'] != " " || $image[0]['stamp'] != NULL) {
							if ($params['stamp'] != $image[0]['stamp']) {
								$fileToDelete = 'uploads/branch/logo/' . $image[0]['stamp'];
								if (file_exists($fileToDelete)) {
									unlink($fileToDelete);
								}
							}
						}
					}
					if ($data = $this->GeneralSetting_model->addFeesInfo($insert_array, $fees_recipt_settings, $branchID)) {

						if ($data = $this->GeneralSetting_model->fees_recipt_settings($fees_recipt_settings, $branchID)) {

							//$manage_fine = $this->GeneralSetting_model->manage_fine($manage_fine, $branchID);
							$updatedata = $this->Common_model->data_update('branch', array('genrall_settings' => 'Complete'), array("branch_id" => $branchID));
							$get_branch_data = $this->Branch_model->getbranchDataFirstTime($branchID);
							$genrall_settings = $this->Branch_model->genral_settings($branchID);
							http_response_code('200');
							$arr = array('Status' => "Success", 'data' => $get_branch_data, 'genrall_settings' => $genrall_settings, "msg" => "Organization settings added Successfully");
						}
					} else {
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
			}
			echo json_encode($arr);
		}
	}
	public function getFeesInfo()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$branchID = $jwtData['ID'];
				if ($data = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID))) {
					$manage_fine = $this->Common_model->fetch_all_table_new('manage_fine', array('fk_branchID' => $branchID));
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, 'manage_fine' => $manage_fine);
				} else {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => [], 'manage_fine' => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}

			echo json_encode($arr);
		}
	}
	public function organizationsettingsData()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$branchID = $jwtData['ID'];
				if ($data = $this->GeneralSetting_model->generalsettingsData('settings', $branchID)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, "msg" => "Settings list");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function getorganizationsettingsData()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				if ($data = $this->GeneralSetting_model->organizationsettingsDatas($branchID)) {
					$board_name = $this->Common_model->fetch_all_table_new('affliated_boards', array('id' => $data[0]['affliated_board_id']));
					if (count($board_name) > 0) {
						$data[0]['board_name'] = $board_name[0]['name'];
					} else {
						$data[0]['board_name'] = '';
					}

					$inoutsettingsdata = $this->Common_model->fetch_all_table_new('inoutsettings', array('fk_adminid' => $branchID));
					$notification_settingsdata = $this->Common_model->fetch_all_table_new('notification_settings', array('fk_branchID' => $branchID));
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, 'inout_setting' => $inoutsettingsdata, 'notification_settings' => $notification_settingsdata, "msg" => "Settings list");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function currencyDropdown()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$header = $this->input->request_headers();
			//$params = $_POST;
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$branchID = $jwtData['ID'];
				if ($data = $this->GeneralSetting_model->currencyDropdown()) {
					http_response_code('200');
					echo json_encode($data);
					exit;
				} else {
					$arr = array();
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function contrycodeDropdown()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$header = $this->input->request_headers();
			//$params = $_POST;
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$branchID = $jwtData['ID'];
				if ($data = $this->GeneralSetting_model->contrycodeDropdown()) {
					http_response_code('200');
					echo json_encode($data);
					exit;
				} else {
					$arr = array();
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function timezoneDropdown()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$header = $this->input->request_headers();
			//$params = $_POST;
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$branchID = $jwtData['ID'];
				if ($data = $this->GeneralSetting_model->timezoneDropdown()) {
					http_response_code('200');
					echo json_encode($data);
					exit;
				} else {
					$arr = array();
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function getAffliatedBoardsDropDown()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$header = $this->input->request_headers();
			//$params = $this->input->post();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$branchID = $jwtData['ID'];
				if ($data = $this->GeneralSetting_model->boardsDropdown()) {
					http_response_code('200');
					echo json_encode($data);
					exit;
				} else {
					$arr = array();
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	//-----------------------------------------SESSION-------------------------------------------------//
	public function addsession()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = $this->input->post();
			$header = $this->input->request_headers();
			if (empty($params['name']) || empty($params['start_date']) || empty($params['end_date'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if ($jwtData['role'] == 'school') {
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['ID'];
					} else {
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$insert_array = array('name' => $params['name'], 'fk_branchID' => $branchID, 'status' => 'Active', 'start_date' => $params['start_date'], 'end_date' => $params['end_date']);
					if ($data = $this->Common_model->data_insert('academy_years', $insert_array)) {
						$insert_array['id'] = $data;
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Session added Successfully");
					} else {
						http_response_code('500');
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
			}
			echo json_encode($arr);
		}
	}
	public function firsttime_settings_addsession()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = $this->input->post();;
			$header = $this->input->request_headers();
			if (empty($params['name']) || empty($params['start_date']) || empty($params['end_date'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if ($jwtData['role'] == 'school') {
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['ID'];
					} else {
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$insert_array = array(
						'name' => $params['name'],
						'fk_branchID' => $branchID,
						'status' => 'Active',
						'start_date' => $params['start_date'],
						'end_date' => $params['end_date']
					);
					if ($params['session_id'] == '') {

						if ($data = $this->Common_model->data_insert('academy_years', $insert_array)) {
							$this->Common_model->data_update('settings', array('session_id' => $data), array('fk_branchId' => $branchID));
							$insert_array['id'] = $data;
							http_response_code('200');
							$arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Session added Successfully");
						} else {
							http_response_code('500');
							$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
						}
					} else {
						//echo 111; exit;
						if ($data = $this->Common_model->data_update('academy_years', $insert_array, array('id' => $params['session_id']))) {
							$arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Session added Successfully");
						} else {
							$arr = array('Status' => "Success", 'data' => [], "msg" => "Already updated ");
						}
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
			}
			echo json_encode($arr);
		}
	}
	public function editsession()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = $this->input->post();;
			$header = $this->input->request_headers();
			if (empty($params['name']) || empty($params['start_date']) || empty($params['end_date'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$insert_array = array(
						'name' => $params['name'],
						'start_date' => $params['start_date'],
						'end_date' => $params['end_date'],
					);
					if ($data = $this->Common_model->data_update('academy_years', $insert_array, array('id' => $params['id']))) {
						$insert_array['id'] = $params['id'];
						http_response_code('200');
						$arr = array(
							'Status' => "Success", 'data' => [$insert_array], "msg" => "Session updated Successfully"
						);
					} else {
						http_response_code('500');
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
			}
			echo json_encode($arr);
		}
	}
	public function deletesession($id)
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'DELETE') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($data = $this->Common_model->data_remove('academy_years', array("id" => $id))) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function sessiondropdown()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['ID'];
					} else {
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
				if ($data = $this->Common_model->getdropdown('academy_years', $branchID, 'id', 'name')) {
					http_response_code('200');
					echo json_encode($data);
					exit;
				} else {
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function setsession()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params = $this->input->post();;
			$header = $this->input->request_headers();
			if (empty($params['session'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if ($jwtData['role'] == 'school') {
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['ID'];
					} else {
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$insert_array = array(
						'session_id' => $params['session'],
						'fk_branchID' => $branchID,
					);
					if ($data = $this->GeneralSetting_model->addgeneralsettingsdata('settings', $insert_array, $branchID)) {
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Session set Successfully");
					} else {
						http_response_code('500');
						$arr = array('failed' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
			}
			echo json_encode($arr);
		}
	}

	public function sessiontable()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$page = $this->input->get('page');
			$perPage = $this->input->get('per_page');
			$table = 'academy_years';
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$totalRows = $this->Common_model->getTotalRows('academy_years', $branchID);
				if ($totalRows > $perPage) {
					$totalPages = ceil($totalRows / $perPage);
				} else {
					$totalPages = 1;
				}
				if ($totalRows == 0) {
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				} else {
					if ($page <= 0 || $page > $totalPages) {
						$arr = array(
							'Status' => "Failed",
							'data' => [],
							'msg' => "Invalid page number."
						);
					} else {
						$offset = ($page - 1) * $perPage;
						$header = $this->input->request_headers();
						if ($data = $this->Common_model->fetchfrontofficetable($table, $branchID, $offset, $perPage)) {
							http_response_code('200');
							$arr = array(
								'Status' => "Success",
								'data' => $data,
								'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
							);
						} else {
							$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
						}
					}
				}
			} catch (Exception $e) {
				http_response_code(401);
				echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function currentsession()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			//	$params = $this->input->post();
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				if ($data = $this->GeneralSetting_model->currentsessionModel($branchID)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, "msg" => "Session set Successfully");
				} else {
					$arr = array('failed' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	//----------------------------------------SMS ALERT SETTING----------------------------------------//
	public function addWhatsappAlertSetting()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			//$params = $_POST;
			$header = $this->input->request_headers();
			if (empty($params['title'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$branchID = $jwtData['ID'];
					$insert_array = array(
						'title' => $params['title'],
						'fk_branchID' => $branchID,
						'api_key' => $params['api_key'],
						'url' => $params['url'],
						'sender_name' => $params['sender_name'],
						'token' => $params['token'],
						'automatic' => $params['automatic'],
					);
					if ($data = $this->GeneralSetting_model->addgeneralsettingsdata('sms_setting', $insert_array, $branchID)) {
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => $data, "msg" => "Session added Successfully");
					} else {
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
			}
			echo json_encode($arr);
		}
	}



	public function addsmsdetails()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			//$params = $_POST;
			$header = $this->input->request_headers();
			if (empty($params['title'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$branchID = $jwtData['ID'];
					if ($params['type'] == 'whatsapp') {
						$insert_array = array(
							'title' => '',
							'fk_branchID' => $branchID,
							// 'phone' => $params['phone'],
							// 'message' => $params['message'],
							'instance_id' => $params['instance_id'],
							'api_key' => '',
							'url' => '',
							'sender_name' => '',
							'token' => $params['token'],
							'automatic' => $params['automatic'],
							'settiing_type' => $params['type'],
						);
					} else {
						$insert_array = array(
							'title' => $params['title'],
							'fk_branchID' => $branchID,
							'api_key' => $params['api_key'],
							'url' => $params['url'],
							'sender_name' => $params['sender_name'],
							'token' => $params['token'],
							'automatic' => $params['automatic'],
						);
					}
					if ($data = $this->GeneralSetting_model->addgeneralsettingsdata('sms_setting', $insert_array, $branchID)) {
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => $data, "msg" => "Session added Successfully");
					} else {
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
			}
			echo json_encode($arr);
		}
	}

	public function alertdropdown()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$branchID = $jwtData['ID'];
				if ($data = $this->Common_model->fetchalldropdown('alert_period', $branchID)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data,);
				} else {
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function addsmsalertsetting()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			//$params = $_POST;
			$header = $this->input->request_headers();
			if (empty($params['fees']) || empty($params['notice']) || empty($params['promotion'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if ($jwtData['role'] == 'school') {
						$staffID = '';
						$branchID = $jwtData['ID'];
					} else {
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$insert_array = array(
						'fk_fees_alert' => $params['fees'],
						'fk_branchID' => $branchID,
						'fk_notice_alert' => $params['notice'],
						'fk_promotion_alert' => $params['promotion'],
					);
					if ($data = $this->GeneralSetting_model->addgeneralsettingsdata('sms_alert_setting', $insert_array, $branchID)) {
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => $data, "msg" => "Session added Successfully");
					} else {
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
			}
			echo json_encode($arr);
		}
	}
	public function smsalertsettingData()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				if ($data = $this->GeneralSetting_model->generalsettingsData('sms_alert_setting', $branchID)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, "msg" => "Settings list");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function smsdetailsData()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				if ($data = $this->GeneralSetting_model->generalsettingsData('sms_setting', $branchID)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, "msg" => "Settings list");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	// public function getsmsalertsettingData()
	// {
	// 	$method = $this->input->server('REQUEST_METHOD');
	// 	if ($method != 'POST') {
	// 		echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
	// 	} else {
	// 		$header= $this->input->request_headers();
	// 		try{	
	// 			$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
	// 			if($jwtData['role'] == 'school')
	// 			{
	// 				$staffID = '';
	// 				$branchID = $jwtData['ID'];
	// 			}else{
	// 				$staffID = $jwtData['ID'];
	// 				$branchID = $jwtData['branchID'];
	// 			}
	// 			if ($data = $this->GeneralSetting_model->getsmsAlertsettingsData($branchID))
	// 			{	
	// 				http_response_code('200');
	// 				$arr = array('Status' => "Success",'data' => $data,"msg" => "Settings list");
	// 			} else {
	// 				$arr = array('Status' => "Failed",'data' => [],"msg" => "No data found");
	// 			}
	// 		}
	// 		catch (Exception $e){
	// 			http_response_code('401');
	// 			echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
	// 		}
	// 		echo json_encode($arr);
	// 	}
	// }
	public function feesReceiptSetting()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			$params   = $this->input->post();
			//print_r($params);exit;
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$branchID = $jwtData['ID'];
				$insert_array = array(
					'fk_branchID' => $branchID,
					// 'number_of_receipt' =>  $params['number_of_receipt_copies'],
					'roll_number' =>  $params['rollnumber'],
					'address' =>  $params['address'],
					'custom_feesreceipt' =>  $params['customfeesreceipt'],
					'fees_receipt_id' =>  $params['feesreceiptid'],
					'ack_number' =>  $params['acknumber'],
					'payment_summary' =>  $params['paymentsummary'],
					'gardian_name' =>  $params['gardianname'],
					'academic_year' =>  $params['academicyear'],
					'installment_date' =>  $params['installmentdate'],
					'addmission_date' =>  $params['addmissiondate'],
					'expiry_date' =>  $params['expirydate'],
					'payment_category' =>  $params['paymentcategory'],
					'courses' =>  $params['courses'],
					'authorized_signatory' =>  $params['authorizedsignatory'],
					'parent_signatory' =>  $params['parentsignatory'],
					'number_of_receipt' =>  $params['number_of_receipt'],
					'upfront_payment_months' =>  $params['upfront_payment_months']

				);
				if ($data = $this->GeneralSetting_model->addgeneralsettingsdata('fee_receipt_setting', $insert_array, $branchID)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, "msg" => "Setting updated successfully.");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "please try again.");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function feesReceiptSettingData()
	{

		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				$branchID = $jwtData['ID'];
				if ($data = $this->GeneralSetting_model->generalsettingsData('fee_receipt_setting', $branchID)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, "msg" => "Settings list");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	//-------------------------------------SHIFTING-----------------------------------------------//
	public function addshift()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			$params   = $this->input->post();
			if (empty($params['name']) || empty($params['start_time']) || empty($params['end_time'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if ($jwtData['role'] == 'school') {
						$staffID = '';
						$branchID = $jwtData['ID'];
					} else {
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$insert_array = array(
						'shift_name' => $params['name'],
						'start_time' => $params['start_time'],
						'end_time' => $params['end_time'],
						'shift_start_from' => $params['shift_start_from'],
						'shift_start_to' => $params['shift_start_to'],
						'shift_end_from' => $params['shift_end_from'],
						'shift_end_to' => $params['shift_end_to'],
						'fk_branchID' => $branchID,
					);
					// print_r($office_shifts);
					// exit;
					if ($data = $this->Common_model->data_insert('office_shifts', $insert_array)) {
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => $data, "msg" => "Shift added Successfully");
					} else {
						http_response_code('500');
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
			}
			echo json_encode($arr);
		}
	}

	public function editshift()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			$params   = $this->input->post();
			$id 	 = $params['id'];
			if (empty($params['name']) || empty($params['start_time']) || empty($params['end_time'])) {
				$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
			} else {
				try {
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					if ($jwtData['role'] == 'school') {
						$staffID = '';
						$branchID = $jwtData['ID'];
					} else {
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$insert_array = array(
						'shift_name' => $params['name'],
						'start_time' => $params['start_time'],
						'end_time' => $params['end_time'],
						'shift_start_from' => $params['shift_start_from'],
						'shift_start_to' => $params['shift_start_to'],
						'shift_end_from' => $params['shift_end_from'],
						'shift_end_to' => $params['shift_end_to'],
					);
					if ($data = $this->Common_model->data_update('office_shifts', $insert_array, array('office_shift_id' => $id))) {
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Shift updated Successfully");
					} else {
						http_response_code('500');
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				} catch (Exception $e) {
					http_response_code('401');
					echo json_encode(array("status" => false, "message" => $e->getMessage()));
					exit;
				}
			}
			echo json_encode($arr);
		}
	}

	public function shiftShowdata()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			$id = $this->input->get('id');
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				if ($data = $this->GeneralSetting_model->getshiftData($id, $branchID)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees type data");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function deleteshift($id)
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'DELETE') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($data = $this->Common_model->data_remove('office_shifts', array("office_shift_id" => $id))) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function shiftDropdown()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				if ($data = $this->GeneralSetting_model->fetchshiftdropdown($branchID)) {
					http_response_code('200');
					echo json_encode($data);
					exit;
				} else {
					$arr = array();
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function shiftTable()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$page = $this->input->get('page');
			$perPage = $this->input->get('per_page');
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$totalRows = $this->Common_model->getTotalRows("office_shifts", $branchID);
				if ($totalRows == 0) {
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				} else {
					$totalPages = ceil($totalRows / $perPage);
					if ($page <= 0 || $page > $totalPages) {
						$arr = array('Status' => "Failed", 'data' => [], 'msg' => "Invalid page number.");
					} else {
						$offset = ($page - 1) * $perPage;
						if ($data = $this->GeneralSetting_model->fetchShifttable($branchID, $offset, $perPage)) {
							http_response_code('200');
							$arr = array(
								'Status' => "Success",
								'data' => $data,
								'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
							);
						} else {
							$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
						}
					}
				}
			} catch (Exception $e) {
				http_response_code(401);
				echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function getlatefine()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}

				if ($data = $this->GeneralSetting_model->getlatefine($branchID)) {
					http_response_code('200');
					$arr = array(
						'Status' => "Success",
						'data' => $data,
					);
				} else {
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				}
			} catch (Exception $e) {
				http_response_code(401);
				echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function updatelatefine()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params = $this->input->post();
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if (empty($params['late_fine'])) {
					$arr = array('Status' => "failed", 'data' => [], "msg" => "please entered all required field");
				} else {
					if ($jwtData['role'] == 'school') {
						$staffID = '';
						$branchID = $jwtData['ID'];
					} else {
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$insert_array = array(
						'fk_branchID' => $branchID,
						'fine_amount' => $this->input->post('late_fine'),
						'fine_start_after_nodays' => $this->input->post('fine_start_after_nodays'),
						'fine_type' => 'per_day'
					);
					if ($data = $this->GeneralSetting_model->addgeneralsettingsdata('manage_fine', $insert_array, $branchID)) {
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Late fine updated Successfully");
					} else {
						http_response_code('500');
						$arr = array('failed' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function  updateinoutsettings()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params = $this->input->post();
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$insert_array = array(
					'in_from' => $this->input->post('in_from'),
					'in_to' => $this->input->post('late_fine'),
					'lunch_from' => $this->input->post('lunch_from'),
					'lunch_to' => $this->input->post('lunch_to'),
					'tea_break_from' => $this->input->post('tea_break_from'),
					'tea_break_to' => $this->input->post('tea_break_to'),
					'out_from' => $this->input->post('out_from'),
					'out_to' => $this->input->post('out_to'),
					'fk_adminid' => $branchID,
				);
				if ($this->GeneralSetting_model->inpoutSettings($insert_array, $branchID)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "In Out Settings Updated");
				} else {
					http_response_code('500');
					$arr = array('failed' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function about_us()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$data = array(
					'about_data' => $params['about_data'],
					'fk_branchID' => $branchID
				);
				if ($this->GeneralSetting_model->legal_page('about_us', $branchID, $data)) {
					http_response_code('200');
					$arr = array('Status' => "Success");
				} else {
					$arr = array('Status' => "Failed");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function terms()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$data = array(
					'terms_data' => $params['terms_data'],
					'fk_branchID' => $branchID
				);
				if ($this->GeneralSetting_model->legal_page('terms', $branchID, $data)) {
					http_response_code('200');
					$arr = array('Status' => "Success");
				} else {
					$arr = array('Status' => "Failed");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function privacy()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$data = array(
					'privacy_data' => $params['privacy_data'],
					'fk_branchID' => $branchID
				);
				if ($this->GeneralSetting_model->legal_page('privacy', $branchID, $data)) {
					http_response_code('200');
					$arr = array('Status' => "Success");
				} else {
					$arr = array('Status' => "Failed");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function getlegalpage()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$page_name = $this->input->get('page_name');
				if ($data = $this->Common_model->fetch_all_table_new($page_name, array('fk_branchID' => $branchID))) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data);
				} else {
					$arr = array('Status' => "Failed");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function addsetting_allowances_dedection()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				//$params   = json_decode(file_get_contents('php://input'), true);
				//print_r($_POST);exit;
				$arr = array(
					'fk_branchID' => $branchID,
					'title' => $this->input->post('title'),
					'amount_type' => $this->input->post('amount_type'),
					'type' => $this->input->post('type'),
					'Amount' => $this->input->post('Amount')
				);
				if ($data = $this->Common_model->data_insert('setting_payroll_allowances_dedection', $arr)) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => [$arr]);
				} else {
					$arr = array('Status' => "Failed", 'data' => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function updatesetting_allowances_dedection()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				//$params   = $
				$id = $this->input->post('id');
				$arr = array(
					'fk_branchID' => $branchID,
					'title' => $this->input->post('title'),
					'amount_type' => $this->input->post('amount_type'),
					'type' => $this->input->post('type'),
					'Amount' => $this->input->post('Amount')
				);
				if ($data = $this->Common_model->data_update('setting_payroll_allowances_dedection', $arr, array('id' => $id))) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => [$arr]);
				} else {
					$arr = array('Status' => "Failed", 'data' => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function getsetting_allowances_dedection()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$page = $this->input->get('page');
				$perPage = $this->input->get('per_page');
				$totalRows = $this->Common_model->getTotalRows("setting_payroll_allowances_dedection", $branchID);
				if ($totalRows == 0) {
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				} else {
					$totalPages = ceil($totalRows / $perPage);
					if ($page <= 0 || $page > $totalPages) {
						$arr = array('Status' => "Failed", 'data' => [], 'msg' => "Invalid page number.");
					} else {
						$offset = ($page - 1) * $perPage;
						if ($data = $this->Common_model->fetch_all_table_new('setting_payroll_allowances_dedection', array('fk_branchID' => $branchID))) {
							http_response_code('200');
							$arr = array(
								'Status' => "Success",
								'data' => $data,
								'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
							);
						} else {
							$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
						}
					}
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function getsetting_allowances_dedectionById()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$id = $this->input->get('id');
				if ($data = $this->Common_model->fetch_all_table_new('setting_payroll_allowances_dedection', array('id' => $id, 'fk_branchID' => $branchID,))) {
					http_response_code('200');
					$arr = array(
						'Status' => "Success",
						'data' => $data,
					);
				} else {
					$arr = array(
						'Status' => "Success",
						'data' => [],
					);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function getsetting_allowances_dedectionBranch()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$Allowances = $this->Common_model->fetch_all_table_new('setting_payroll_allowances_dedection', array('fk_branchID' => $branchID, 'type' => 'Allowances'));
				$Dedection = $this->Common_model->fetch_all_table_new('setting_payroll_allowances_dedection', array('fk_branchID' => $branchID, 'type' => 'Dedection'));
				http_response_code('200');
				$arr = array(
					'Status' => "Success",
					'Allowances' => $Allowances,
					'Dedection' => $Dedection,
				);
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
	public function upload_signature()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			if ($_FILES['file']['name'] != '') {
				if (!is_dir('uploads/branch/signature/')) {
					umask(0);
					mkdir('uploads/branch/signature/', 0777);
				}
				$time = time();
				$config['upload_path'] = 'uploads/branch/signature/';
				$config['file_name'] = $time . $_FILES['file']['name'];
				$UploadFile = $config['file_name'];
				$config['allowed_types'] = 'gif|jpg|png|bmp|jpeg';
				$config['image_library'] = 'gd2';
				$config['overwrite'] = TRUE;
				$config['encrypt_name'] = FALSE;
				$config['remove_spaces'] = FALSE;

				$this->load->library('upload', $config);

				if (!is_dir($config['upload_path'])) die("THE UPLOAD DIRECTORY DOES NOT EXIST");
				if (!$this->upload->do_upload('file')) {
					echo 'error';
				} else {

					$this->upload->initialize($config);

					$source_image = realpath('uploads/branch/signature/' . $UploadFile);
					$config['image_library']   = 'gd2';
					$config['source_image']    = $source_image;
					$config['create_thumb']    = TRUE;
					$config['maintain_ratio']  = FALSE;
					$config['new_image']       =    'uploads/branch/signature/' . $time . $_FILES['file']['name'];
					$config['thumb_marker']    = '';
				}
				$arr = array(
					'Status' => "Success",
					'data' => $UploadFile,
					"msg" => "signature added successfully"
				);
			} else {
				$arr = array(
					'Status' => "Success",
					'data' => [],
					"msg" => "something is wrong"
				);
			}
			echo json_encode($arr);
		}
	}

	public function getIDcardHeaderFooter()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				if ($data = $this->GeneralSetting_model->getSchoolAlldetailsForIDcard($branchID)) {
					$arr = array(
						'Status' => "Success",
						'data' => $data,
					);
				} else {
					$arr = array(
						'Status' => "failed",
						'data' => [],
					);
				}
				http_response_code('200');
				echo json_encode($arr);
				exit;
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}
	public function getmarkssheetTemplate()
	{

		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				if ($data = $this->GeneralSetting_model->getmarkssheetTemplate()) {
					$arr = $data;
				} else {
					$arr = array();
				}
				http_response_code('200');
				echo json_encode($arr);
				exit;
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}

	}
	public function assign_templete()
	{

		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$class_ids = $this->input->post('class_id');
				$temp_id = $this->input->post('temp_id');
				$ui_id = $this->input->post('ui_id');
				if($this->GeneralSetting_model->assign_templete($class_ids,$temp_id,$ui_id))
				{
					$arr = array('Status' => "Success");

				}else{
					$arr = array('Status' => "failed");
				}
				http_response_code('200');
				echo json_encode($arr);
				exit;
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}

	}
	public function getassign_templete()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				if($data = $this->GeneralSetting_model->getassign_templete($branchID))
				{
					$arr = array('Status' => "Success",'data'=>$data);

				}else{
					$arr = array('Status' => "failed",'data'=>[]);
				}
				http_response_code('200');
				echo json_encode($arr);
				exit;
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}
	public function gettemplateDetailsByClassId()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$class_id = $this->input->get('class_id');
				if($data = $this->GeneralSetting_model->gettemplateDetailsByClassId($branchID,$class_id))
				{
					$arr = array('Status' => "Success",'data'=>$data);

				}else{
					$arr = array('Status' => "failed",'data'=>[],'message'=>'Please Assign the Marksheet template the  Selected Class First');
				}
				http_response_code('200');
				echo json_encode($arr);
				exit;
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}

	}
	public function deleteTemplate($id){
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'DELETE') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($data = $this->Common_model->data_remove('assign_templete', array("id" => $id))) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}

	}
	public function deletePayrollAllowncesDedection($id)
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'DELETE') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$params   = json_decode(file_get_contents('php://input'), true);
			$header = $this->input->request_headers();
			try {
				if($this->Common_model->data_remove('setting_payroll_allowances_dedection',array('id'=>$id)))
				{
					$arr = array('Status' => "Success",  "msg" => "Data deleted Successfully");
				}else{
					$arr = array('Status' => "Failed",  "msg" => "sorry please try again");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
	       echo json_encode($arr);


	    }
    }
}
