<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';
class StudentDetails extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->objOfJwt = new CreatorJwt();
		//date_default_timezone_set("Asia/Kolkata");
		$this->load->model('Staff_model');
		$this->load->model('Common_model');
		$this->load->model('Academy_model');
		$this->load->model('Attendace_model');
		$this->load->model('Student_model');
		$this->load->helper('main_helper');
		$this->load->helper('notification_helper');
	}
	public function studentsearchbyClassSection()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$classID = $this->input->get('class_id');
			$sectionID = $this->input->get('section_id');
			$header = $this->input->request_headers();
			try {
				$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				//echo $branchID;exit;
				$data = $this->Student_model->studentsearchbyClassSection($classID, $sectionID, $branchID);
				if ($data) {
					$arr = array('Status' => "Success", 'data' => $data,);
				} else {
					$arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found.");
				}
			} catch (Exception $e) {
				http_response_code(401);
				echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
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
				 try {
					$header = $this->input->request_headers();
					$jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
					if ($jwtData['role'] == 'school') {
						$branchID = $jwtData['ID'];
					} else {
						$branchID = $jwtData['branchID'];
					}
					$data = $this->Common_model->fetch_all_table_new('academy_years', array('fk_branchID' => $branchID));
					echo json_encode($data);
				} catch (Exception $e) {
					http_response_code(401);
					echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
					exit;
				}
		    }
	}
}
