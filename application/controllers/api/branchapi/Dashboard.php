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
		$this->load->library('RedisLib');
	}

	public function index()
	{
		// $redis = new Redis();
		// $redis->connect('erp-redis', 6379);
		// $redis->auth('Radis@2026docker');
		// echo $redis->ping();
		//   $response = $this->redislib->getClient()->ping();
		// echo $response;

		 $method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			$header = $this->input->request_headers();
			$auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
			if ($auth === '') {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => "Authorization header missing"));
				exit;
			}
			try {
				$data = array();
				$jwtData = $this->objOfJwt->DecodeToken($auth);
				$role = isset($jwtData['role']) ? $jwtData['role'] : '';
				if ($role === 'school') {
					$staffID = 0;
					$branchID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
				} else {
					$staffID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
					$branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
				}
				$active_session_raw = isset($jwtData['active_session']) ? $jwtData['active_session'] : null;
				$active_session = is_numeric($active_session_raw) ? intval($active_session_raw) : 0;
				if ($branchID <= 0) {
					http_response_code('400');
					echo json_encode(array("status" => false, "message" => "invalid branch id"));
					exit;
				}
		  		     $dashboard_data = $this->redislib->get('dashboard_data_'.$branchID);
					if ($dashboard_data !== null) {
						
						http_response_code('200');
					  //  echo "WELCOME FROM REDIS";
						echo $dashboard_data;
					} else {
						//echo "NO DATA FROM REDIS";
						//$data['ping'] = $ping;
						$data['student'] = $this->Dashboard_model->gettotalstudent($branchID, $active_session);
						$data['staff'] = $this->Dashboard_model->gettotalstaff($branchID);
						$data['teacher'] = $this->Dashboard_model->gettotalteacher($branchID);
						$data['student_present'] = $this->Dashboard_model->todayattendenceCount($branchID,);
						$data['teacher_present'] = $this->Dashboard_model->teacherAttendanceCount($branchID, 3);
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
						$this->redislib->set('dashboard_data_'.$branchID, json_encode($data), 3600);
						http_response_code('200');
						echo json_encode($data);
						// Key not found OR Redis not available
					}
				//exit;
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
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
				if ($mergedData) {
					$cacheKey = 'branch:income_vs_expense_graph:' . $branch_id;
					$cachedGraph = $this->redislib->get($cacheKey);
					if ($cachedGraph !== null) {
						$graphData = json_decode($cachedGraph, true);
					} else {
						$graphData = genratevsgraph($mergedData, 'Income', 'Expense');
						if ($graphData) {
							$this->redislib->set($cacheKey, json_encode($graphData), 600);
						}
					}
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
			$auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
			if ($auth === '') {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => "Authorization header missing"));
				exit;
			}
			try {
				$jwtData = $this->objOfJwt->DecodeToken($auth);
				$role = isset($jwtData['role']) ? $jwtData['role'] : '';
				if ($role == 'school') {
					$branch_id = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
				} else {
					$branch_id = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
				}
				if ($branch_id <= 0) {
					http_response_code('400');
					echo json_encode(array("status" => false, "message" => "invalid branch id"));
					exit;
				}
				$active_session_raw = $this->input->get('session_id');
				$active_session = is_numeric($active_session_raw) ? intval($active_session_raw) : 0;
				if ($admission_report = $this->Dashboard_model->getpaymentreceivePiechartforAdmin($branch_id, $active_session)) {
					if (count($admission_report) > 0) {
						$labels = array_column($admission_report, 'payment_mode');
						$values = array_column($admission_report, 'total_amount');
						$data = array_combine($labels, $values);
						$colors = ['#8704E4', '#FF7F50', '#36C7BB', '#88FF00', '#7a5a2f', '#2bdeec'];

						$cacheKey = 'branch:payment_receive_pie:' . $branch_id . ':' . $active_session;
						$cachedDonut = $this->redislib->get($cacheKey);
						if ($cachedDonut !== null) {
							$donutChart = json_decode($cachedDonut, true);
						} else {
							$donutChart = genratePieChartforadmin($data, $colors);
							if ($donutChart) {
								$this->redislib->set($cacheKey, json_encode($donutChart), 600);
							}
						}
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
			$auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
			if ($auth === '') {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => "Authorization header missing"));
				exit;
			}
			try {
				$data = array();
				$jwtData = $this->objOfJwt->DecodeToken($auth);
				$role = isset($jwtData['role']) ? $jwtData['role'] : '';
				if ($role == 'school') {
					$staffID = 0;
					$branchID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
				} else {
					$staffID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
					$branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
				}
				if ($branchID <= 0) {
					http_response_code('400');
					echo json_encode(array("status" => false, "message" => "invalid branch id"));
					exit;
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
	public function redisstore()
	{
		$this->load->library('RedisLib');
		$client = $this->redislib->getClient();
		
		$key = 'user:profile:101';
		
		try {
			// 1. INSERT (JSON.SET)
			// Store a complex object at the root path '$'
			$userData = [
				'name' => 'Amit Kumar',
				'role' => 'Admin',
				'settings' => [
					'theme' => 'dark',
					'notifications' => true
				],
				'logins' => 0
			];
			
			// Note: JSON.SET key path value
			// We use executeRaw to send raw commands for RedisJSON
			$client->executeRaw(['JSON.SET', $key, '$', json_encode($userData)]);
			echo "Inserted initial data.<br>";

			// 2. UPDATE (JSON.SET or JSON.NUMINCRBY)
			// Update a specific field (e.g., change theme to light)
			$client->executeRaw(['JSON.SET', $key, '$.settings.theme', '"light"']);
			echo "Updated theme to light.<br>";
			
			// Increment login count
			$client->executeRaw(['JSON.NUMINCRBY', $key, '$.logins', 1]);
			echo "Incremented login count.<br>";

			// 3. GET (JSON.GET)
			// Retrieve the whole object
			$jsonResult = $client->executeRaw(['JSON.GET', $key]);
			
			// Retrieve specific field
			$theme = $client->executeRaw(['JSON.GET', $key, '$.settings.theme']);
			
			echo "<pre>";
			echo "Full Object: " . $jsonResult . "<br>";
			echo "Theme only: " . $theme;
			echo "</pre>";

		} catch (Exception $e) {
			// Handle cases where RedisJSON module might not be installed
			echo "Error: " . $e->getMessage();
			if (strpos($e->getMessage(), 'ERR unknown command') !== false) {
				echo "<br><strong>Note: It seems the RedisJSON module is not installed on your Redis server.</strong>";
			}
		}
	}
}
