<?php
if(!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require_once APPPATH . '/libraries/CreatorJwt.php';

class ReportGraph extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('ReportGraph_model');
        $this->load->helper('Main_helper');
    }
    public function frontOfficeEnquiryReport()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                if ($data = $this->ReportGraph_model->feesCollectionReport($branch_id)) {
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                if ($data = $this->ReportGraph_model->studentadmissionReport($branch_id, 'Completed')) {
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                if ($data = $this->ReportGraph_model->studentadmissionReport($branch_id, 'Pending')) {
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                if ($data = $this->ReportGraph_model->staffmonthlypayroleReport($branch_id)) {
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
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
                if ($mergedData) {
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                if ($data = $this->ReportGraph_model->issuebookmonthlyReport($branch_id)) {
                    $graphData = genratevsgraph($data, 'Issue', 'Return');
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                if ($data = $this->ReportGraph_model->issuebookweeklyReport($branch_id)) {
                    $graphData = genratevsgraphweelky($data, 'Issue', 'Return');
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                if ($data = $this->ReportGraph_model->studentpresentabsentMonthlyGraph($branch_id)) {
                    $arr = genratevsgraph($data, 'Present', 'Absent');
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                if ($data = $this->ReportGraph_model->studentpresentabsentWeeklyGraph($branch_id)) {
                    $arr = genratevsgraphweelky($data, 'Present', 'Absent');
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                if ($data = $this->ReportGraph_model->getnoticeMonthlyReport($branch_id)) {
                    $arr = genratevsgraph($data, 'Student', 'Staff');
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                if ($data = $this->ReportGraph_model->getnoticeWeeklyReport($branch_id)) {
                    $arr = genratevsgraphweelky($data, 'Student', 'Staff');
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                if ($data = $this->ReportGraph_model->transportmonthlyreport($branch_id)) {
                    $arr = genrateGraphDataforfeescollection($data, 'Transport');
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                if ($data = $this->ReportGraph_model->transportweeklyReport($branch_id)) {
                    $arr = genrateGraphData($data, 'Transport');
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                if ($data = $this->ReportGraph_model->studentadmissionReport($branch_id, 'Completed')) {
                    $arr = genrateGraphDataforfeescollection($data, 'Student');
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                if ($data = $this->ReportGraph_model->exammonthlyreport($branch_id)) {
                    $arr = genrateGraphDataforfeescollection($data, 'Transport');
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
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
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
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
