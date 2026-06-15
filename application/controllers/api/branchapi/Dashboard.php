<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require_once APPPATH . '/libraries/CreatorJwt.php';

class Dashboard extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('DashboardModel');
        $this->load->helper('Main_helper');
        $this->load->model('CommonModel');
        $this->load->library('RedisLib');
    }

    public function index()
    {

         $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
            if ($auth === '') {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => "Authorization header missing"));
                return;
            }
            try {
                $data = array();
                $jwtData = $this->objOfJwt->DecodeToken($auth);
                $role = isset($jwtData['role']) ? $jwtData['role'] : '';
                if ($role === 'school') {
                    $branchID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                } else {
                    $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
                }
                $active_session_raw = isset($jwtData['active_session']) ? $jwtData['active_session'] : null;
                $active_session = is_numeric($active_session_raw) ? intval($active_session_raw) : 0;
            //     $dashboard_data = $this->redislib->get('dashboard_data_'.$branchID);
            //    if ($dashboard_data !== null) {
            //         http_response_code('200');
            //         echo $dashboard_data;
            //         } else {
                        $data['student'] = $this->DashboardModel->gettotalstudent($branchID, $active_session);
                        $data['staff'] = $this->DashboardModel->gettotalstaff($branchID);
                        $data['teacher'] = $this->DashboardModel->gettotalteacher($branchID);
                        $data['student_present'] = $this->DashboardModel->todayattendenceCount($branchID,);
                        $data['teacher_present'] = $this->DashboardModel->teacherAttendanceCount($branchID, 3);
                        $data['student_absent'] = $this->DashboardModel->todayabsentCount($branchID);
                        $teacher_absent = $data['teacher'] - $data['teacher_present'];
                        $data['teacher_absent'] = $teacher_absent;
                        $data['perday_income'] = $this->DashboardModel->gettodayincome($branchID);
                        $data['perday_expense'] = $this->DashboardModel->gettodayexpense();
                        $data['monthly_income'] = $this->DashboardModel->getmonthlyincome($branchID);
                        $data['monthly_expense'] = $this->DashboardModel->getmonthlyexpense();
                        $data['staff_present'] = $this->DashboardModel->teacherAttendanceCount($branchID);
                        $data['branch_notification'] = $this->DashboardModel->branchNotificationCount($branchID);
                        $staff_absent = $data['staff'] - $data['staff_present'];
                        $data['staff_absent'] = $staff_absent;
                       // $this->redislib->set('dashboard_data_'.$branchID, json_encode($data), 3600);
                        http_response_code('200');
                        echo json_encode($data);
                    //}
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }
    public function branchStatus()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $data = array();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $data = $this->DashboardModel->branchStatus($branchID);
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                );
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("Status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function incomeVSexpenseBarChartforBranch()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branch_id = $jwtData['ID'];
                } else {
                    $branch_id = $jwtData['branchID'];
                }
                $totalIncome = $this->DashboardModel->getIncomeAndFeeCollectionForBranch($branch_id);
                $totalExpense = $this->DashboardModel->getExpenseForBranch();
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
                    return;
                } else {
                    $arr = array("labels" => [], "datasets" => []);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }
    public function  paymentreceivePiechart()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
            if ($auth === '') {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => "Authorization header missing"));
                return;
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
                    return;
                }
                $active_session_raw = $this->input->get('session_id');
                $active_session = is_numeric($active_session_raw) ? intval($active_session_raw) : 0;
                if ($admission_report = $this->DashboardModel->getpaymentreceivePiechartforAdmin($branch_id, $active_session)) {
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
                        return;
                    } else {
                        http_response_code('200');
                        $arr = array("labels" => [], "datasets" => []);
                    }
                } else {
                    http_response_code('200');
                    $arr = array("labels" => [], "datasets" => []);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }

    public function getBranchNotifications()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $auth = isset($header['Authorization']) ? trim($header['Authorization']) : '';
            if ($auth === '') {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => "Authorization header missing"));
                return;
            }
            try {
                $data = array();
                $jwtData = $this->objOfJwt->DecodeToken($auth);
                $role = isset($jwtData['role']) ? $jwtData['role'] : '';
                if ($role == 'school') {
                    $branchID = isset($jwtData['ID']) && is_numeric($jwtData['ID']) ? intval($jwtData['ID']) : 0;
                } else {
                    $branchID = isset($jwtData['branchID']) && is_numeric($jwtData['branchID']) ? intval($jwtData['branchID']) : 0;
                }
                $data['notifications'] = $this->DashboardModel->getDetailsBranchNotification($branchID);
                $data['noti_count'] = $this->DashboardModel->branchNotificationCount($branchID);

                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                );
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
            echo json_encode($arr);
        }
    }

    public function getStudentBirthday()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $arr = $this->DashboardModel->getStudentBirthday();
            $this->response(200, 'SUCCESS', $arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }

    }
 }
