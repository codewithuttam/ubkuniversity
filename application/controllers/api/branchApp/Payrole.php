<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';
class Payrole extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();;
        $this->load->model('Payroll_model');
        $this->load->model('Staff_model');
        $this->load->model('Common_model');
        $this->load->helper('main_helper');
        $this->load->model('HumanResource_model');
        $this->load->helper('payrole_helper');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }

    public function getpayrolebyRole()
    {
        $payrole_helper = new Payrole_helper();
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $role = $this->input->get('role');
                    $year = $this->input->get('year');
                    $month = $this->input->get('month');
                    $year_month = $year . '-' . $month;
                    $session = $this->input->get('session');
                    $curDateMonth = date("Y-m");
                    $branchID = $jwtData['ID'];
                    $ID = $this->HumanResource_model->gettotalstaffforPayrole($role, $branchID, $year_month);
                    if (empty($ID)) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
                    } else {
                        $payroleDetails = array();
                        foreach ($ID as $val) {
                            $staffPayroleDetails = $payrole_helper->getStaffPayrole($month, $year, $val, $session, $branchID);
                            $payroleDetails[] = $staffPayroleDetails;
                        }
                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $payroleDetails, 'message' => "here is all staff payrole details");
                        echo json_encode($arr);
                        exit;
                    }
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
            echo json_encode($arr);
        }
    }

    public function getpayrollbyID()
    {
        $payrole_helper = new Payrole_helper();

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $id   = $this->input->get('staff_id');
                    $year   = $this->input->get('year');
                    $month   = $this->input->get('month');
                    $sessionID  = $this->input->get('session_id');
                    $branchID = $jwtData['ID'];
                    if ($data = $this->HumanResource_model->getstaffpayrolldetails($id, $branchID, $year, $month)) {
                        $data[0]['allallowence'] = $this->HumanResource_model->getstaffAllowenece($id, $branchID);
                        $data[0]['deduction'] = $this->HumanResource_model->getstaffdeduction($id, $branchID);
                        $leave = $this->HumanResource_model->stafftotalLeave($id, $branchID, $year, $month);
                        $staffPayroleDetails = $payrole_helper->getStaffPayrole($month, $year, $id, $sessionID, $branchID);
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
            echo json_encode($arr);
        }
    }

    public function getStaffPayroleByStaffID()
    {
        $payrole_helper = new Payrole_helper();

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                    $id   = $this->input->get('staff_id');
                    $academy_session_id  = $this->input->get('session_id');
                    $session_details = $this->Common_model->fetch_all_table_new('academy_years', array('id' => $academy_session_id));
                    $session_start = $session_details[0]['start_date'];
                    $staffDetails = $this->Common_model->fetch_all_table_new('staff', array('id' => $id));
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
                        $payrole = $payrole_helper->getStaffPayrole($month, $year, $id, $academy_session_id, $branchID);
                        if ($payrole['status'] == 'due') {
                            $staffpayRole['due_salary'][] = $payrole;
                        } elseif ($payrole['status'] == 'paid') {
                            $staffpayRole['paid_salary'][] = $payrole;
                        }
                    }
                    http_response_code('200');
                    echo json_encode($staffpayRole);
                    exit;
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
