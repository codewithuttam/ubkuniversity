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
class Payrole extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('HumanResource_model');
        $this->load->model('Staff_model');
        $this->load->helper('main_helper');
        $this->load->helper('payrole_helper');
    }

    public function index()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $staff_id = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                $academy_session_id = $this->input->get("session_id");
                $role_id = '';
                $session_details = $this->Common_model->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
                $session_end = $session_details[0]['end_date'];
                $session_start = $session_details[0]['start_date'];
                if ($staff_data = $this->Staff_model->getAllstaffData($staff_id, $role_id, $branchID)) {
                    $i = 1;
                    foreach ($staff_data as $key => $staffdata) {
                        $session_start_date = $session_start;
                        $joiningdate = $staffdata['date_of_joining'];
                        if ($joiningdate > $session_start_date) {
                            $session_start_date = $joiningdate;
                        }
                        $staff_data[$key]['index'] = $i;
                        $get_paid = $this->Payroll_model->staffpayrolepaid_report($session_start_date, $session_end, $staff_id);
                        $get_due = $this->Payroll_model->staffpayroledue_report($session_start_date, $session_end, $staff_id);

                        if ($get_paid) {
                            $staff_data[$key]["paid"] = $get_paid;
                        } else {
                            $staff_data[$key]["paid"] = [];
                        }

                        if ($get_due) {
                            $staff_data[$key]["due"] = $get_due;
                        } else {
                            $staff_data[$key]["due"] = [];
                        }

                        $i++;
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $staff_data);
                    }
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", "data" => []);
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

    public function getpayrollbyID()
    {
        $payrole_helper = new Payrole_helper();

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                $year   = $this->input->get('year');
                $month   = $this->input->get('month');
                $sessionID  = $this->input->get('session_id');
                if ($data = $this->HumanResource_model->getstaffpayrolldetails($staffID, $branchID, $year, $month)) {
                    $data[0]['allallowence'] = $this->HumanResource_model->getstaffAllowenece($staffID, $branchID);
                    $data[0]['deduction'] = $this->HumanResource_model->getstaffdeduction($staffID, $branchID);
                    $leave = $this->HumanResource_model->stafftotalLeave($staffID, $branchID, $year, $month);
                    $staffPayroleDetails = $payrole_helper->getStaffPayrole($month, $year, $staffID, $sessionID, $branchID);
                    $children = array();
                    if ($staffPayroleDetails) {

                        $children['Net_amount'] = $staffPayroleDetails['basic_salary'];
                        $children['late_absent'] = $staffPayroleDetails['Total_Late_Absent'];
                        $children['absent'] = $staffPayroleDetails['no_of_absent'];
                        $children['half_day'] = $staffPayroleDetails['total_half_day'];
                        $children['late'] = $staffPayroleDetails['total_late_day'];
                        $children['Total_Fullday_Working'] = $staffPayroleDetails['Total_Fullday_Working'];
                        $children['Total_Fullday_Salary'] = $staffPayroleDetails['Total_Fullday_Salary'];
                        $children['Total_halfday_Salary'] = $staffPayroleDetails['Total_halfday_Salary'];
                        $children['Total_overtime_Salary'] = $staffPayroleDetails['Total_overtime_Salary'];
                        $children['Total_Payable_Amount'] = $staffPayroleDetails['Total_Payable_Amount'];
                    }
                    $data[0]['leave'] = $leave;

                    $data[0]['childern'] = $children;
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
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

    public function getpayroleDetails()
    {
        $payrole_helper = new Payrole_helper();
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $year = $this->input->get('year');
                $month = $this->input->get('month');
                $year_month = $year . '-' . $month;
                $session = $this->input->get('session');
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                $staffData = $this->HumanResource_model->checkjoiningdate($staffID, $branchID, $year_month);
                if (empty($staffData)) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    $staffPayroleDetails = $payrole_helper->getStaffPayrole($month, $year, $staffID, $session, $branchID);
                    if (!empty($staffPayroleDetails)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $staffPayroleDetails, 'message' => "here is all staff payrole details");
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", "data" => [], 'message' => "Please try again later");
                    }
                    echo json_encode($arr);
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getStaffPayroleByStaffID()
    {
        $payrole_helper = new Payrole_helper();

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                $academy_session_id  = $this->input->get('session_id');
                $session_details = $this->Common_model->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
                $session_start = $session_details[0]['start_date'];
                $staffDetails = $this->Common_model->fetch_all_table_new('staff', array('id' => $staffID));
                if (empty($staffDetails)) {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No Staff Present");
                    http_response_code('200');
                    echo json_encode($arr);
                    exit;
                }
                $joiningYearMonth = date('Y-m', strtotime($staffDetails[0]['date_of_joining']));
                $sessionYearMonth = date('Y-m', strtotime($session_start));

                if ($joiningYearMonth >= $sessionYearMonth) {
                    $session_start = $staffDetails[0]['date_of_joining'];
                }
                $today_date = new DateTime();
                $end_date = new DateTime($session_start);

                $interval = new DateInterval('P1M');
                $period = new DatePeriod($end_date, $interval, $today_date);
                $staffpayRole = ['due_salary' => [], 'paid_salary' => []];
                foreach ($period as $date) {
                    $year = $date->format('Y');
                    $month = $date->format('m');
                    $payrole = $payrole_helper->getStaffPayrole($month, $year, $staffID, $academy_session_id, $branchID);
                    if ($payrole['status'] == 'due') {
                        $staffpayRole['due_salary'][] = $payrole;
                    } elseif ($payrole['status'] == 'paid') {
                        $staffpayRole['paid_salary'][] = $payrole;
                    }
                }
                http_response_code('200');
                echo json_encode($staffpayRole);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
}

