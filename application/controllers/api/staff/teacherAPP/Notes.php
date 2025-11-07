<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
if (!defined('BASEPATH')) exit('No direct script access allowed');
require APPPATH . '/libraries/CreatorJwt.php';

class Notes extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->objOfJwt = new CreatorJwt();
		// header('Content-Type: application/json'); 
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


	public function addNotes()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$params   = json_decode(file_get_contents('php://input'), true);
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				if (empty($params['class_id']) || empty($params['file']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['title'])) {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "please entered all required field");
				} else {
					$data = array(
						'title' => $params['title'],
						'file' => $params['file'],
						'class_id' => $params['class_id'],
						'section_id' => $params['section_id'],
						'sub_id' => $params['sub_id'],
						'remark' => $params['remark'],
						'status' => $params['status'],
						'fk_staffID' => $staffID,
						'fk_branchID' => $branchID,
					);
					//print_r($data);exit;
					$student_notify = [];
					if ($result = $this->Common_model->data_insert('notes', $data)) {
						$title = 'New Note Arrived!';
						$message =  $params['title'];
						$student_token = $this->Notification_model->getpushNotificationStudent($branchID);
						$student_notify = pushnotificationCommunicationNew($title, $message, $student_token, 'Download', $branchID);
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => $result, "msg" => "Notes added Successfully", "student_notify" => $student_notify);
					} else {
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
					}
				}
				echo json_encode($arr);
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}

	public function updateNote()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$staffID = $jwtData['ID'];
				$branchID = $jwtData['branchID'];
				$params   = json_decode(file_get_contents('php://input'), true);
				if (empty($params['class_id']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['title'])) {
					$arr = array('Status' => "Success", 'data' => [], "msg" => "please entered all required field");
				} else {
					$data = array(
						'title' => $params['title'],
						'file' => $params['file'],
						'class_id' => $params['class_id'],
						'section_id' => $params['section_id'],
						'sub_id' => $params['sub_id'],
						'remark' => $params['remark'],
						'status' => $params['status'],
						// 'fk_staffID' => $staffID,
						// 'fk_branchID' =>$branchID,
					);
					if ($result = $this->Common_model->data_update('notes', $data, array('id' => $params['id']))) {
						http_response_code('200');
						$arr = array('Status' => "Success", 'data' => $result, "msg" => "Notes updated Successfully");
					} else {
						$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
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

	public function getNotedatabyID()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$staffID = $jwtData['ID'];
				$branchID = $jwtData['branchID'];
				$id = $this->input->get('id');
				if ($result = $this->Common_model->fetch_all_table_new('notes', array('id' => $id))) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $result, "msg" => "Homework added Successfully");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}

			echo json_encode($arr);
		}
	}
	public function deleteNotes($id)
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'DELETE') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$staffID = $jwtData['ID'];
				$branchID = $jwtData['branchID'];
				if ($result = $this->Common_model->data_remove('notes', array('id' => $id))) {
					http_response_code('200');
					$arr = array('Status' => "Success", 'data' => $result, "msg" => "Notes Deleted Successfully");
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "Sorry, please try again");
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}

			echo json_encode($arr);
		}
	}

	public function getnotelistByClassSection()
	{

		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {

			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {

			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				$staffID = $jwtData['ID'];
				$branchID = $jwtData['branchID'];
				$page = $this->input->get('page');
				$perPage = $this->input->get('per_page');
				$class_id = $this->input->get('class_id');
				$section_id = $this->input->get('section_id');
				$subject_id = $this->input->get('subject_id');
				$totalRows = $this->Homework_model->fetchnoteRows($staffID, $branchID, $class_id, $section_id, $subject_id);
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
						if ($data = $this->Homework_model->fetchnoteablecountforstaff($staffID, $branchID, $class_id, $section_id, $subject_id, $perPage, $offset)) {
							http_response_code('200');
							$arr = array(
								'Status' => "Success",
								'data' => $data,
								'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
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
				echo json_encode($arr);
				exit;
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}

	public function uploadnotes()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'POST') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			if ($_FILES['file']['name'] != '') {
				if (!is_dir('uploads/student/note/')) {
					umask(0);
					mkdir('uploads/student/note/', 0777);
				}
				$time = time();
				$config['upload_path'] = 'uploads/student/note/';
				$config['file_name'] = $time . $_FILES['file']['name'];
				$UploadFile = $config['file_name'];
				$config['allowed_types'] = 'gif|jpg|png|bmp|jpeg|pdf|DOC';
				$config['image_library'] = 'gd2';
				$config['overwrite'] = TRUE;
				$config['encrypt_name'] = FALSE;
				$config['remove_spaces'] = FALSE;
				$this->load->library('upload', $config);
				if (!is_dir($config['upload_path'])) die("THE UPLOAD DIRECTORY DOES NOT EXIST");
				if (!$this->upload->do_upload('file')) {
				} else {
					$this->upload->initialize($config);
					$source_image = realpath('uploads/student/note/' . $UploadFile);
					$config['image_library']   = 'gd2';
					$config['source_image']    = $source_image;
					$config['create_thumb']    = TRUE;
					$config['maintain_ratio']  = FALSE;
					$config['new_image']       =    'uploads/student/note/' . $time . $_FILES['file']['name'];
					$config['thumb_marker']    = '';
					//$product_small_image=thumb_'.$time."_".$_FILES['small_image']['name'];
				}
				$arr = array(
					'Status' => "Success",
					'data' => $UploadFile,
					"msg" => "photo added successfully"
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
}
