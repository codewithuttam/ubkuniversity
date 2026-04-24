<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require_once APPPATH . '/libraries/CreatorJwt.php';
class AdminDashboard extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Report_model');
        $this->load->model('Common_model');
        $this->load->model('AdminDashboard_model');
        $this->load->helper('main_helper');
        $this->load->helper('fees_helper');
    }
    public function  incomeExpenseDonutchartforAdmin()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $adminID = $jwtData['ID'];
                if ($jwtData['role'] == 'admin') {
                    $expenseAmount = $this->Report_model->getincomeexpenseDonutChart($adminID);
                    $incomeAmount = $this->Report_model->getincomeDonutChart($adminID);
                    $admission_report = [
                        [
                            "Income" => $incomeAmount['Income'],
                            "Expense" => $expenseAmount['Expense'],
                        ],
                    ];
                    if (count($admission_report) > 0) {
                        $donutChart = genratedonatforadmin($admission_report, array('rgba(255, 99, 132, 1)', 'rgba(54, 162, 235, 1)'));
                        http_response_code('200');
                        echo json_encode($donutChart);
                        exit;
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", "data" => []);
                    }
                    echo json_encode($arr);
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => TRY_TO_UNAUTHORIZED_ACCESS);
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

    public function  attendenceDountChartforAdmin()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $adminID = $jwtData['ID'];
                if ($jwtData['role'] == 'admin') {
                    $admission_report = $this->Report_model->getstudentAttendenceforDonutChart($adminID);
                    if (count($admission_report) > 0) {
                        $piechartdata = genratedonatforadmin($admission_report, array('rgba(255, 99, 132, 1)', 'rgba(54, 162, 235, 1)'));
                        echo json_encode($piechartdata);
                        exit;
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", "data" => []);
                    }
                    echo json_encode($arr);
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => TRY_TO_UNAUTHORIZED_ACCESS);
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

    public function  incomePiechartforAdmin()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $adminID = $jwtData['ID'];
                if ($jwtData['role'] == 'admin') {
                    $admission_report = $this->AdminDashboard_model->getincomePiechart($adminID);
                    if (!empty($admission_report)) {
                        $labels = array_column($admission_report, 'income_category');
                        $values = array_column($admission_report, 'total_amount');
                        $data = array_combine($labels, $values);
                        $colors = ['#8704E4', '#FF7F50', '#36C7BB', '#88FF00'];
                        $donutChart = genratePieChartforadmin($data, $colors);
                        echo json_encode($donutChart);
                        exit;
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", "data" => []);
                    }
                    echo json_encode($arr);
                } else {
                    http_response_code('401');
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => TRY_TO_UNAUTHORIZED_ACCESS);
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

    public function  expensePiechartforAdmin()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $adminID = $jwtData['ID'];
                if ($jwtData['role'] == 'admin') {
                    $admission_report = $this->AdminDashboard_model->getexpensePiechart($adminID);
                    if (!empty($admission_report)) {
                        $labels = array_column($admission_report, 'exp_category');
                        $values = array_column($admission_report, 'total_amount');
                        $data = array_combine($labels, $values);
                        $colors = ['#8704E4', '#FF7F50', '#36C7BB', '#88FF00'];

                        $donutChart = genratePieChartforadmin($data, $colors);
                        echo json_encode($donutChart);
                        exit;
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", "data" => []);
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

    public function getSalarybarchartforAdmin()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $adminID = $jwtData['ID'];
                if ($jwtData['role'] == 'admin') {
                    $admission_report = $this->AdminDashboard_model->getsalarybarchart($adminID);
                    if (!empty($admission_report)) {
                        $graphData = genrateBarChart($admission_report, "Salary");
                        $arr = array('Status' => "Success", 'data' => $graphData);
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", "data" => []);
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
}
