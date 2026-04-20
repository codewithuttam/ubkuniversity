<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';
class TransactionReports extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->objOfJwt = new CreatorJwt();
		$this->load->model('Report_model');
		$this->load->model('FeesCollection_model');
		$this->load->model('Common_model');
		$this->load->helper('main_helper');
		$this->load->helper('fees_helper');
		//header('Access-Control-Allow-Origin: *');
		//header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
		//header('Access-Control-Max-Age: 1000');
		//header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
	}

	public function index()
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
				$academy_session_id = $this->input->get("session_id");
				$class = $this->input->get("class");
				$section = $this->input->get("section");
				$student_id = $this->input->get("student_id");
				$payment_mode = $this->input->get("paymentType");
				$grand_total = 0;
				$fees_type = $this->input->get("fees_typeid");

				$duration = $this->input->get("duration");
				$i = 1;
				$getPaidReciptReport = $this->FeesCollection_model->getFeesMasterPaidGroupTransportReports($branchID, $student_id, $academy_session_id, $duration, $fees_type, $class, $section, $payment_mode);
				//print_r($getPaidReciptReport);exit;

				foreach ($getPaidReciptReport as $key => $receipt) {
					$getPaidReciptReport[$key]['index'] = $i;
					//$get_paid = $this->FeesCollection_model->getFeesMasterPaid($branchID, $class,$student_id,$academy_session_id,$receipt['fees_receipt_id']);
					$geTransportPaid = $this->FeesCollection_model->geTransportPaid($receipt['fees_receipt_id'], $payment_mode);
					//$mergeFeesTransport=array_merge($get_paid,$geTransportPaid);	
					if (count($geTransportPaid) > 0) {
						$getPaidReciptReport[$key]["details"] = $geTransportPaid;
					}
					$i++;
				}
				if (count($getPaidReciptReport) > 0) {
					http_response_code('200');
					$arr = array('Status' => "Success", "data" => $getPaidReciptReport, 'grand_total' => $grand_total);
				} else {
					http_response_code('200');
					$arr = array('Status' => "Failed", "data" => []);
				}
				echo json_encode($arr);
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}
	public function getTransRepoort()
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
					$branchID = $jwtData['ID'];
				} else {
					$branchID = $jwtData['branchID'];
				}
				$academy_session_id = $this->input->get("session_id");
				$duration = $this->input->get("duration");
				$type = $this->input->get("type");
				$data = $this->FeesCollection_model->getTransRepoort($branchID,$duration,$type,$academy_session_id);
				echo json_encode($data);
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}
}
