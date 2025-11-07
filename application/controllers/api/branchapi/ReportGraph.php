<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';

class ReportGraph extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->objOfJwt = new CreatorJwt();
		//date_default_timezone_set("Asia/Kolkata");
		$this->load->model('ReportGraph_model');
		$this->load->helper('Main_helper');
		//header('Access-Control-Allow-Origin: *');
		//header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
		//header('Access-Control-Max-Age: 1000');
		//header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
	}
	public function frontOfficeEnquiryReport()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			try {
				$header = $this->input->request_headers();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				//$params   = $_POST;
				$params   = json_decode(file_get_contents('php://input'), true);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branch_id = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branch_id = $jwtData['branchID'];
				}
				if ($data = $this->ReportGraph_model->frontOfficeEnquiryReport($branch_id)) {
					$graphData = genrateGraphData($data, 'Enquiry');
					$arr = $graphData;
				} else {
					$arr = array("labels" => [], "datasets" => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
		echo json_encode($arr);
	}
	public function frontOfficeVisitorReport()
	{
		$method = $this->input->server('REQUEST_METHOD');
		if ($method != 'GET') {
			echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			exit;
		} else {
			try {
				$header = $this->input->request_headers();
				$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
				//$params   = $_POST;
				$params   = json_decode(file_get_contents('php://input'), true);
				if ($jwtData['role'] == 'school') {
					$staffID = '';
					$branch_id = $jwtData['ID'];
				} else {
					$staffID = $jwtData['ID'];
					$branch_id = $jwtData['branchID'];
				}
				if ($data = $this->ReportGraph_model->frontOfficeVisitorReport($branch_id)) {
					$graphData = genrateGraphData($data, 'Vistors');
					$arr = $graphData;
				} else {
					$arr = $arr = array("labels" => [], "datasets" => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
		echo json_encode($arr);
	}

	public function feesCollectionReport()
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
				if ($data = $this->ReportGraph_model->feesCollectionReport($branch_id)) {
					//echo json_encode($data);exit;
					$graphData = genrateGraphDataforfeescollection($data, 'Feescollection');
					$arr = $graphData;
				} else {
					$arr = array("labels" => [], "datasets" => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
		echo json_encode($arr);
	}
	/*----------------Weekly Fees Collection START HERE---------------------------------*/
	public function feesCollectionReportWeeklyReport()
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
				if ($data = $this->ReportGraph_model->feesCollectionReportWeeklyReport($branch_id)) {
					$graphData = genrateGraphData($data, 'Weekly Fees collection');
					$arr = $graphData;
				} else {
					$arr = array("labels" => [], "datasets" => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
		echo json_encode($arr);
	}
	/*----------------Weekly Fees Collection START HERE---------------------------------*/
	public function IncomeReportgraph()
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
				if ($data = $this->ReportGraph_model->incomeexpensemonthlyReport($branch_id, 'Credit')) {
					$graphData = genrateGraphDataforfeescollection($data, 'Income');
					$arr = $graphData;
				} else {
					$arr = array("labels" => [], "datasets" => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
		echo json_encode($arr);
	}

	public function IncomeweeklyReportgraph()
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
				if ($data = $this->ReportGraph_model->incomeexpenseweeklyReport($branch_id, 'Credit')) {
					$graphData = genrateGraphData($data, 'Income');
					$arr = $graphData;
				} else {
					$arr = array("labels" => [], "datasets" => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
		echo json_encode($arr);
	}

	public function ExpenseReportgraph()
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
				if ($data = $this->ReportGraph_model->incomeexpensemonthlyReport($branch_id, 'Debit')) {
					$graphData = genrateGraphDataforfeescollection($data, 'Expense');
					$arr = $graphData;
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

	public function expenseweeklyReportgraph()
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
				if ($data = $this->ReportGraph_model->incomeexpenseweeklyReport($branch_id, 'Debit')) {
					$graphData = genrateGraphData($data, 'Income');
					$arr = $graphData;
				} else {
					$arr = array("labels" => [], "datasets" => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
		echo json_encode($arr);
	}

	public function studentcompletedReportgraph()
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
				if ($data = $this->ReportGraph_model->studentadmissionReport($branch_id, 'Completed')) {
					// print_r($data);exit;
					$graphData = genrateGraphDataforfeescollection($data, 'Student');
					$arr = $graphData;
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

	public function studentpendingReportgraph()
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
				if ($data = $this->ReportGraph_model->studentadmissionReport($branch_id, 'Pending')) {
					// print_r($data);exit;
					$graphData = genrateGraphDataforfeescollection($data, 'Student');
					$arr = $graphData;
				} else {
					$arr = $arr = array("labels" => [], "datasets" => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function monthlyPayroleReportgraph()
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
				if ($data = $this->ReportGraph_model->staffmonthlypayroleReport($branch_id)) {
					// print_r($data);exit;
					$graphData = genrateGraphDataforfeescollection($data, 'Payrole');
					$arr = $graphData;
				} else {
					$arr = $arr = array("labels" => [], "datasets" => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("Status" => false, "message" => $e->getMessage()));
				exit;
			}
			echo json_encode($arr);
		}
	}

	public function staffPresentvsAbsentmonthlyReportgraph()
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

				$permanentStaff = $this->ReportGraph_model->getpermanentstaffPresentAbsentData($branch_id);

				$nonpermanentStaff = $this->ReportGraph_model->getnonpermanentstaffPresentAbsentData($branch_id);

				$mergedData = array();

				foreach ($permanentStaff as $permanent) {
					$month = $permanent['month'];
					$issue_books_permanent = $permanent['issue_books'];
					$return_books_permanent = $permanent['return_books'];

					$correspondingNonpermanent = array_filter($nonpermanentStaff, function ($item) use ($month) {
						return $item['month'] == $month;
					});

					if (!empty($correspondingNonpermanent)) {
						$nonpermanent = array_values($correspondingNonpermanent)[0];
						$issue_books_nonpermanent = $nonpermanent['issue_books'];
						$return_books_nonpermanent = $nonpermanent['return_books'];
					} else {
						$issue_books_nonpermanent = 0;
						$return_books_nonpermanent = 0;
					}

					$mergedData[] = array(
						'month' => $month,
						'issue_books' => $issue_books_permanent + $issue_books_nonpermanent,
						'return_books' => $return_books_permanent + $return_books_nonpermanent,
					);
				}
				//print_r($mergedData);exit;
				if ($mergedData) {
					//print_r($data);exit;
					$graphData = genratevsgraph($mergedData, 'Present', 'Absent');
					$arr = $graphData;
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

	public function libraryIssuevsReturnmonthlyReportgraph()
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
				if ($data = $this->ReportGraph_model->issuebookmonthlyReport($branch_id)) {
					//print_r($data);exit;
					$graphData = genratevsgraph($data, 'Issue', 'Return');
					// echo json_encode($graphData);exit;
					$arr = $graphData;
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

	public function libraryIssuevsReturnWeeklyReportgraph()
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
				if ($data = $this->ReportGraph_model->issuebookweeklyReport($branch_id)) {
					//print_r($data);exit;
					$graphData = genratevsgraphweelky($data, 'Issue', 'Return');
					// echo json_encode($graphData);exit;
					$arr = $graphData;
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

	public function homeworkGivenvsSubmittedmonthlyReportgraph()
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
				$given = $this->ReportGraph_model->homeworkgivenMonthlyReportGraph($branch_id);
				if ($given) {
					$submitted = $this->ReportGraph_model->homeworksubmittedMonthlyReportGraph($branch_id);

					$mergedData = [];
					foreach ($given as $item) {
						$month = $item['month'];
						$mergedData[$month] = ['month' => $month, 'issue_books' => $item['issue_books'], 'return_books' => 0];
					}

					foreach ($submitted as $item) {
						$month = $item['month'];
						if (isset($mergedData[$month])) {
							$mergedData[$month]['return_books'] = $item['return_books'];
						} else {
							$mergedData[$month] = ['month' => $month, 'return_books' => $item['return_books']];
						}
					}
					$mergedData = array_values($mergedData);
					//print_r($mergedData);exit;
					if ($mergedData) {
						$graphData = genratevsgraph($mergedData, 'Homework Given', 'Homework Submitted');
						$arr = $graphData; //array('Status' => "Success",'data' => $graphData);
					} else {
						$arr = array("labels" => [], "datasets" => []);
					}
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

	public function homeworkGivenvsSubmittedWeeklyReportgraph()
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
				$given = $this->ReportGraph_model->homeworkgivenWeeklyReportGraph($branch_id);
				if ($given) {
					$submitted = $this->ReportGraph_model->homeworksubmittedWeeklyReportGraph($branch_id);
					$mergedData = [];
					foreach ($given as $item) {
						$month = $item['date'];
						$mergedData[$month] = ['date' => $month, 'issue_books' => $item['issue_books'], 'return_books' => 0];
					}
					if ($submitted) {
						foreach ($submitted as $item) {
							$month = $item['date'];
							if (isset($mergedData[$month])) {
								$mergedData[$month]['return_books'] = $item['return_books'];
							} else {
								$mergedData[$month] = ['date' => $month, 'issue_books' => 0, 'return_books' => $item['return_books']];
							}
						}
					}

					$mergedData = array_values($mergedData);
					//print_r($mergedData);exit;
					if ($mergedData) {
						$graphData = genratevsgraphweelky($mergedData, 'Homework Given', 'Homework Submitted');
						$arr = $graphData;
					} else {
						$arr = array("labels" => [], "datasets" => []);
					}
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

	public function studentPresentvsAbsentmonthlyReportgraph()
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
				if ($data = $this->ReportGraph_model->studentpresentabsentMonthlyGraph($branch_id)) {
					//print_r($data);exit;
					$graphData = genratevsgraph($data, 'Present', 'Absent');
					// echo json_encode($graphData);exit;
					$arr = $graphData;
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

	public function studentPresentvsAbsentweeklyReportgraph()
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
				if ($data = $this->ReportGraph_model->studentpresentabsentWeeklyGraph($branch_id)) {
					//print_r($data);exit;
					$graphData = genratevsgraphweelky($data, 'Present', 'Absent');
					// echo json_encode($graphData);exit;
					$arr = $graphData;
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

	public function noticeStaffvsStudentmonthlyReportgraph()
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
				if ($data = $this->ReportGraph_model->getnoticeMonthlyReport($branch_id)) {
					//print_r($data);exit;
					$graphData = genratevsgraph($data, 'Student', 'Staff');
					// echo json_encode($graphData);exit;
					$arr = $graphData;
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

	public function noticeStaffvsStudentweeklyReportgraph()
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
				if ($data = $this->ReportGraph_model->getnoticeWeeklyReport($branch_id)) {
					//print_r($data);exit;
					$graphData = genratevsgraphweelky($data, 'Student', 'Staff');
					// echo json_encode($graphData);exit;
					$arr = $graphData;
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

	public function transportMonthlyReportgraph()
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
				if ($data = $this->ReportGraph_model->transportmonthlyreport($branch_id)) {
					$graphData = genrateGraphDataforfeescollection($data, 'Transport');
					$arr = $graphData;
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

	public function transportweeklyReportgraph()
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
				if ($data = $this->ReportGraph_model->transportweeklyReport($branch_id)) {
					$graphData = genrateGraphData($data, 'Transport');
					$arr = $graphData;
				} else {
					$arr = array("labels" => [], "datasets" => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
		echo json_encode($arr);
	}

	public function storesellvsbuymonthlyReportgraph()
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
				if ($data = $this->ReportGraph_model->studentadmissionReport($branch_id, 'Completed')) {
					// print_r($data);exit;
					$graphData = genrateGraphDataforfeescollection($data, 'Student');
					$arr = $graphData;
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

	public function examMonthlyReportgraph()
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
				if ($data = $this->ReportGraph_model->exammonthlyreport($branch_id)) {

					$graphData = genrateGraphDataforfeescollection($data, 'Transport');
					$arr = $graphData;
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

	public function examweeklyReportgraph()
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
				if ($data = $this->ReportGraph_model->examweeklyReport($branch_id)) {
					$graphData = genrateGraphData($data, 'Transport');
					$arr = $graphData;
				} else {
					$arr = array("labels" => [], "datasets" => []);
				}
			} catch (Exception $e) {
				http_response_code('401');
				echo json_encode(array("status" => false, "message" => $e->getMessage()));
				exit;
			}
		}
		echo json_encode($arr);
	}

	public function productsellVSbuyBarChartforBranch()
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
				$totalIncome = $this->ReportGraph_model->getproductsellMonthlyreport($branch_id);
				$totalExpense = $this->ReportGraph_model->getproductbuyMonthlyreport($branch_id);

				if ($totalIncome == null) {
					$totalIncome = [];
				}

				if ($totalExpense == null) {
					$totalExpense = [];
				}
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
					$graphData = genratevsgraph($mergedData, 'Sell', 'Buy');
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

	public function productsellVSbuyBarChartforweek()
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
				$totalIncome = $this->ReportGraph_model->getproductsellWeeklyreport($branch_id);
				$totalExpense = $this->ReportGraph_model->getproductbuyWeeklyreport($branch_id);
				if ($totalIncome == null) {
					$totalIncome = [];
				}

				if ($totalExpense == null) {
					$totalExpense = [];
				}
				$mergedData = [];
				foreach ($totalIncome as $item) {
					$month = $item['date'];
					$mergedData[$month] = ['date' => $month, 'issue_books' => $item['issue_books'], 'return_books' => "0"];
				}

				foreach ($totalExpense as $item) {
					$month = $item['date'];
					if (isset($mergedData[$month])) {
						$mergedData[$month]['return_books'] = $item['return_books'];
					} else {
						$mergedData[$month] = ['date' => $month, 'issue_books' => "0", 'return_books' => $item['return_books']];
					}
				}
				$mergedData = array_values($mergedData);
				// print_r($mergedData);exit;
				if ($mergedData) {
					$graphData = genratevsgraphweelky($mergedData, 'Sell', 'Buy');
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
}
