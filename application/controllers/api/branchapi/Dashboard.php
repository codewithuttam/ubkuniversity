<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
if (!defined('BASEPATH')) exit('No direct script access allowed');
require APPPATH . '/libraries/CreatorJwt.php';

class Dashboard extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->objOfJwt = new CreatorJwt();
		$this->load->model('Dashboard_model');
		$this->load->helper('Main_helper');
		$this->load->model('Common_model');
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
				$data = array();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				
				$active_session = $jwtData['active_session'];
				//echo $active_session; exit;
				$data['student'] = $this->Dashboard_model->gettotalstudent($branchID, $active_session);
				$data['staff'] = $this->Dashboard_model->gettotalstaff($branchID);
				$data['teacher'] = $this->Dashboard_model->gettotalteacher($branchID);
				$data['student_present'] = $this->Dashboard_model->todayattendenceCount($branchID,);
				$data['teacher_present'] = $this->Dashboard_model->teacherAttendanceCount($branchID, $teacher = 3);
				$data['student_absent'] = $this->Dashboard_model->todayabsentCount($branchID);
				$teacher_absent = $data['teacher'] - $data['teacher_present'];
				$data['teacher_absent'] = $teacher_absent;
				$data['perday_income'] = $this->Dashboard_model->gettodayincome($branchID);
				$data['perday_expense'] = $this->Dashboard_model->gettodayexpense($branchID);
				$data['monthly_income'] = $this->Dashboard_model->getmonthlyincome($branchID);
				$data['monthly_expense'] = $this->Dashboard_model->getmonthlyexpense($branchID);
				$data['staff_present'] = $this->Dashboard_model->teacherAttendanceCount($branchID);
				$data['branch_notification'] = $this->Dashboard_model->branchNotificationCount($branchID);
				$staff_absent = $data['staff'] - $data['staff_present'];
				$data['staff_absent'] = $staff_absent;
				http_response_code('200');
				echo json_encode($data);
				exit;
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			// echo json_encode($arr);
		}
	}
	public function branchStatus()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$data = array();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$data = $this->Dashboard_model->branchStatus($branchID);
				http_response_code('200');
				$arr = array(
					'Status' => "Success",
					'data' => $data,
				);
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("Status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function incomeVSexpenseBarChartforBranch()
	{

		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			try {
				$header = $this->input->request_headers();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branch_id = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branch_id = $jwtData['branchID'];
				}
				//$income = $this->Dashboard_model->getIncomeForBranch($branch_id);

				$totalIncome = $this->Dashboard_model->getIncomeAndFeeCollectionForBranch($branch_id);
				$totalExpense = $this->Dashboard_model->getExpenseForBranch($branch_id);
				//print_r($totalExpense);exit;
				$mergedData = [];
				foreach ($totalIncome as $item) {
					$month = $item['month'];
					$mergedData[$month] = ['month' => $month, 'issue_books' => $item['issue_books'], 'return_books' => "0"];
				}

				foreach ($totalExpense as $item) {
					$month = $item['month'];
					if (isset($mergedData[$month])) {
						$mergedData[$month]['return_books'] = $item['return_books'];
					} else {
						$mergedData[$month] = ['month' => $month, 'issue_books' => "0", 'return_books' => $item['return_books']];
					}
				}
				$mergedData = array_values($mergedData);
				// print_r($mergedData);exit;
				if ($mergedData) {
					$graphData = genratevsgraph($mergedData, 'Income', 'Expense');
					echo json_encode($graphData);
					exit;
				} else {
					$arr = array("labels" => [], "datasets" => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function  paymentreceivePiechart()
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
					$branch_id = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branch_id = $jwtData['branchID'];
				}
				//$active_session=$jwtData['active_session'];
				$active_session = $this->input->get('session_id');
				if ($admission_report = $this->Dashboard_model->getpaymentreceivePiechartforAdmin($branch_id, $active_session)) {
					if (count($admission_report) > 0) {
						$labels = array_column($admission_report, 'payment_mode');
						$values = array_column($admission_report, 'total_amount');
						$data = array_combine($labels, $values);
						// print_r($data);exit;
						$colors = ['#8704E4', '#FF7F50', '#36C7BB', '#88FF00', '#7a5a2f', '#2bdeec'];

						$donutChart = genratePieChartforadmin($data, $colors);
						//$arr = array( "Status" => "Success","data" => $donutChart);
						echo json_encode($donutChart);
						exit;
					} else {
						http_response_code('200');
						$arr = array("labels" => [], "datasets" => []);
					}
				} else {
					http_response_code('200');
					$arr = array("labels" => [], "datasets" => []);
				}
				// print_r($admission_report);exit;
				echo json_encode($arr);
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
	}

	public function getBranchNotifications()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
		} else {
			$header = $this->input->request_headers();
			try {
				$data = array();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branchID = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
				}
				$data['notifications'] = $this->Dashboard_model->getDetailsBranchNotification($branchID);
				$data['noti_count'] = $this->Dashboard_model->branchNotificationCount($branchID);

				http_response_code('200');
				$arr = array(
					'Status' => "Success",
					'data' => $data,
				);
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}
}
