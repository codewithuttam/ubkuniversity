<?php 
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';
class Staffpayrole extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('HumanResource_model');
        $this->load->model('Attendace_model');
        $this->load->model('Staff_model');
        $this->load->model('Common_model');
        $this->load->model('Branch_model');
        $this->load->helper('main_helper');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, authorization, X-Requested-With');
    }
    public function index()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
        } else {
            $header= $this->input->request_headers();
            try
            {    
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                $role = $this->input->get('role');
                $year = $this->input->get('year');
                $month = $this->input->get('month');
                $sessionID = $this->input->get('session');
                $base = date("$year-$month");
                $curDateMonth = date("Y-m");
                //echo base_url();exit;
                if($activeDA = $this->HumanResource_model->getactiveDAdetails($branchID))
                {
                    $activeDApercentage = $activeDA[0]['da_percentage'];
                }else{
                    $activeDApercentage = '0';
                }
                if($announcedDA = $this->HumanResource_model->getannounceDAdetails($branchID)){
                    $announcedDApercentage = $announcedDA[0]['da_percentage'];
                    $announced_date = $announcedDA[0]['announced_date'];

                    $announcedDateTime = new DateTime($announced_date);
                    $currentDateTime = new DateTime($base);
    
                    $dateInterval = $announcedDateTime->diff($currentDateTime);
                    $differenceInMonths = $dateInterval->format('%m');
                    $increment_percentage = $announcedDApercentage - $activeDApercentage;
                    $increment_percentage = max(0, $increment_percentage);
                }else{
                    $increment_percentage = '0';
                    $differenceInMonths ='0';
                }
                if($data = $this->HumanResource_model->gettotalstaffData($role,$branchID,$base))
                {
                    $children = array();
                    foreach($data as $key=> $staff){
                        $staffID = $staff['staff_id'];
                        $apiUrl = base_url()."staff/attendence/getAlloverAttendenceReportofStaff?id=$staffID&year=$year&session_id=$sessionID&month=$month";
                        $headers = [
                            'http' => [
                                'header' => "authorization: {$header['authorization']}",
                            ],
                        ];
                        $context = stream_context_create($headers);
                        $result = file_get_contents($apiUrl, false, $context);

                        $jsonData = json_decode($result, true);

                        if ($jsonData && isset($jsonData['data'])) {
                            $attendanceData = $jsonData['data'];
                            
                            $children['late_absent'] = $attendanceData['Total_Late_Absent'];
                            $children['absent'] = $attendanceData['no_of_absent'];
                            $children['half_day'] = $attendanceData['total_half_day'];
                            $children['late'] = $attendanceData['total_late_day'];
                            $children['Total_Fullday_Working'] = $attendanceData['Total_Fullday_Working'];
                            $children['Total_Fullday_Salary'] = $attendanceData['Total_Fullday_Salary'];
                            $children['Total_halfday_Salary'] = $attendanceData['Total_halfday_Salary'];
                            $children['Total_overtime_Salary'] = $attendanceData['Total_overtime_Salary'];
                            $children['Total_Payable_Amount'] = $attendanceData['Total_Payable_Amount'];
                            
                            
                            $basicsalary = $attendanceData['basic_salary'];
                            if($staff['type'] == 'Permanent')
                            {
                                $children['DA_amount'] = ($basicsalary*$activeDApercentage)/100;
                                $bonusAmount = ($basicsalary*$increment_percentage)/100;
                                $children['bonus'] = $differenceInMonths*$bonusAmount;
                            }else{
                                $children['DA_amount'] = '0';
                                $children['bonus'] = '0';
                            }
                        }
                        $data [$key]["children"]= $children;
                    }
                    $arr = array('Status' => "Success",'data' => $data,'msg' => NO_DATA_FOUND);
                }else{
                    $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                }
                echo json_encode($arr);exit;
            }
            catch (Exception $e){
            http_response_code('401');
            echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
        }
    }
    public function getRoledropdownforBranch()
        {
            //echo 111; exit;
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    $staff_id = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    ///print_r($jwtData);
                    // if($jwtData['role'] == 'staff')
                    // {
                        if ($data = $this->Branch_model->getroletabelforBranch($branchID)) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => $data);
                            echo json_encode($arr); exit;
                        } else {
                            http_response_code('400');
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                        }
                    // }else{
                    //     http_response_code(401);
                    //     $arr = array('Status' => "failed", 'msg'=>'Try To unauthorized Access');
                    // }
                    echo json_encode($arr);exit;
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                    exit;
                }
            }
        }
        public function staffsearchbyRole()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $RoleID = $this->input->get('role_id');
            $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    $branchID = $jwtData['branchID'];
                    $totalRows = $this->Staff_model->getTotalRowsofstaff($branchID,$RoleID); 
                    $totalPages = ceil($totalRows / $perPage);
                    if ($totalRows == 0) {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                    } else {
                        if ($page <= 0 || $page > $totalPages) {
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                'msg' => INVALID_PAGE_NUMBER
                            );
                        } else {
                            $offset = ($page - 1) * $perPage;
                            $header = $this->input->request_headers();
                            if($data = $this->Staff_model->fetchstafftable($branchID,$offset,$perPage,$RoleID)){    
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Success",
                                    'data' => $data,
                                    'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                                );
                            } else {
                                $arr = array(
                                    'Status' => "Failed",
                                    'data' => [],
                                    'msg' => NO_DATA_FOUND
                                );
                            }
                        }
                    }
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                    exit;
                }
                echo json_encode($arr);
            }
        }
}
?>
