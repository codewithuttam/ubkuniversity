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
    class Attendence extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('CommonModel');
            $this->load->model('AttendaceModel');
            $this->load->model('StaffModel');
            $this->load->helper('Main_helper');
        }
        public function getDailyAttendanceForMultipleShift(){

            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                exit;
            } else {
                   $header= $this->input->request_headers();
                try {
                        $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                        if($jwtData['role'] == 'school') {
                            $branchID = $jwtData['ID'];
                        } else {
                            $branchID = $jwtData['branchID'];
                        }
                        $attendance_date = $this->input->get('attendance_date');
                        $employees = [];
                        $office_shifts = [];
                        if($holiday = checkHolidays($branchID,$attendance_date)) {
                            $data['holidays'] = $holiday;
                            $data['isholidays'] = true;
                        } else {
                            $data['isholidays'] = false;
                            $data['weekdaysoff'] = weekdaysoff($attendance_date,$branchID);
                            if ($employees = $this->StaffModel->stafflistattendance($branchID)) {
                                foreach($employees as $key => $employee) {
                                    if ($stff_attendance = $this->AttendaceModel->staffAttendanceMultipleShift($branchID,$attendance_date,$employee['id'])) { 
                                        foreach($stff_attendance as $k => $staff_attend) {
                                            $late_time = '';
                                            if ($stff_attendance[$k]['staff_attendance_type_id'] == 1) {
                                                $checkintime = $stff_attendance[$k]['intime'];
                                                $checkouttime = $stff_attendance[$k]['outtime'];
                                                $attendance = 'Present';
                                                if ($checkintime != '') {
                                                    $check_in = get_timeHour($checkintime);
                                                    $shift_start_to = !empty($stff_attendance[$k]['shift_start_to']) ? $stff_attendance[$k]['shift_start_to'] : $stff_attendance[$k]['start_time'];
                                                    $generalSettinginTime = change_time_format($shift_start_to);
                                                    $check_in_data = get_timeDiffrence($attendance_date.' '.$check_in,$attendance_date.' '.$generalSettinginTime, 0);    
                                                    if ($check_in_data['badge'] == 'Good') {
                                                        $attendance_status = 'Good';
                                                    } else {
                                                        $attendance_status = 'late';
                                                        $late_time = $check_in_data['badge'];
                                                    }
                                                } else {
                                                    $attendance_status = 'Good';
                                                }
    
                                            } else {
                                                $attendance = 'Absent';
                                            }
                                            $employees[$key]['attendance_data'][$stff_attendance[$k]['office_shift_id']] = array(
                                                'attendance' => $attendance,
                                                'checkintime' => get_timeHour($checkintime),
                                                'attendance_status' => $attendance_status,
                                                'late_time' => $late_time,
                                                'checkouttime' => get_timeHour($checkouttime),
                                                'shift_id' => $stff_attendance[$k]['office_shift_id'],
                                                'shift_name' => $stff_attendance[$k]['shift_name'],
                                            );
                                        }
                                    } else {
                                        if($employee_leaveCheck = checkEmployeeLeave($branchID,$attendance_date,$employee['id'])) {
                                            $employees[$key]['leavestatus'] = "true";
                                            $employees[$key]['leave'] = $employee_leaveCheck;
                                        } else {
                                            $employees[$key]['attendance'] = 'Absent';
                                        }
                                    }
                                }
                                $office_shifts = $this->CommonModel->fetch_all_table_new('office_shifts', array('fk_branchID' => $branchID));
                            } 
                        }
                    $arr= array('Status' => "Success", 'data' => $employees,"holiday" => $data, 'shifts' => $office_shifts);
                    echo json_encode($arr);
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            }
        }
        public function getAlloverAttendenceReportofStaffNew()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try{
                        $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                        if($jwtData['role'] == 'school')
                        {
                            $staffID = '';
                            $branchID = $jwtData['ID'];
                        }else{
                            $staffID = $jwtData['ID'];
                            $branchID = $jwtData['branchID'];
                        }
                        $month = $this->input->get('month');
                        $year = $this->input->get('year');
                         $staffID = $this->input->get('id');
                        $generalsetting = $this->StaffModel->getInoutsetting($branchID);
                        if(empty($year) || empty($month) || empty($staffID))
                        {
                            
                            $arr = array('Status' => "Failed","msg" => "Please enter all required field");
                            echo json_encode($arr);exit;
                        }else{
                            if($staffData = $this->StaffModel->getstaffData_byid($staffID))
                            {
                                $date_info = strtotime("$year-$month-01");
                                $month = date('m', $date_info);
                                $month_name = date('F', mktime(0, 0, 0, $month, 1));
                                $year = date('Y', $date_info);
                                $data['month'] = $month_name;
                                $data['year'] = $year;
                                $data['staffData'] = $staffData;
                                $timestamp = strtotime($staffData[0]['date_of_joining']);
                                $joining_day = date('d', $timestamp);

                                if($generalsetting[0]['salary_period'] == 'yes')
                                {
                                    $salartTo = date('Y-m-d', strtotime('+1 month', strtotime("$year-$month-$joining_day")));
                                    $period = new DatePeriod(
                                        new DateTime("$year-$month-$joining_day"),
                                        new DateInterval('P1D'),
                                        new DateTime($salartTo)
                                    );
                                }else{
                                    $salartTo = date('Y-m-d', strtotime('+1 month', strtotime("$year-$month-01")));
                                    $period = new DatePeriod(
                                        new DateTime("$year-$month-01"),
                                        new DateInterval('P1D'),
                                        new DateTime($salartTo)
                                    );
                                }
                                $reportData = array();
                                foreach($period as $key=>$val){
                                     $attendance_date=$val->format('Y-m-d');
                                    if ($stff_attendance = $this->AttendaceModel->staffAttendanceMultipleShift($branchID,$attendance_date,$staffID)) { 
                                        $reportData[$key]['attndance_data']=array('attendance_date'=>$attendance_date,'data'=>$stff_attendance);    
                                    }
                                    elseif($employee_leaveCheck = checkEmployeeLeave($branchID,$attendance_date,$staffID)) {
                                            $reportData[$key]['attndance_data']=array(
                                                'data_type'=>'array','attendance_date'=>$attendance_date,
                                                'data'=>[array(
                                                'attendance_type'=>'leave',
                                                'leavestatus'=>true,
                                                'leave'=>$employee_leaveCheck
                                            )]);
                                        }else{
                                            $reportData[$key]['attndance_data']=array(
                                                'attendance_date'=>$attendance_date,
                                                'data'=>[array(
                                                    'attendance_type'=>'Absent'
                                                )]);

                                        } 
                                }
                                echo json_encode(array(
                                    'staffData'=>$data,
                                    'data'=>$reportData
                                ));
                           }
                        }
                    }
                    catch (Exception $e)
                    {
                        http_response_code('401');
                        echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
            }
            
        }
        public function dailyAttendance()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
               $header= $this->input->request_headers();
            try{
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $branchID = $jwtData['ID'];
                    }else{
                        $branchID = $jwtData['branchID'];
                    }
                    $generalsetting = $this->StaffModel->getInoutsetting($branchID);
                    $attendance_date=$this->input->get('attendance_date');
                    if($holiday=checkHolidays($branchID,$attendance_date))
                    {
                        $data['holidays']=$holiday;
                        $data['isholidays']="true";
                    }else{
                        $data['isholidays']="false";
                        $data['weekdaysoff']=weekdaysoff($attendance_date,$branchID);
                                if($employees = $this->StaffModel->stafflistattendance($branchID)){    
                                    foreach($employees as $key=> $employee)
                                    {
                                          if($stff_attendance=$this->AttendaceModel->staffAttendence($branchID,$attendance_date,$employee['id']))
                                          { 
                                            if($stff_attendance[0]['staff_attendance_type_id']==1)
                                            {   $checkintime = $stff_attendance[0]['intime'];
                                                $employees[$key]['attendance']='Present';
                                                if($checkintime!='')
                                                {
                                                    $check_in= get_timeHour($checkintime);
                                                    $generalSettinginTime = change_time_format($generalsetting[0]['in_to']);
                                                    $check_in_data=get_timeDiffrence($attendance_date.' '.$check_in,$attendance_date.' '.$generalSettinginTime,0);
                                                    
                                                    if($check_in_data['badge']=='Good')
                                                    {
                                                        $employees[$key]['attendance_status']='Good';
                                                    }
                                                    else{
                                                        $employees[$key]['attendance_status']='late';
                                                        $employees[$key]['late_time']=$check_in_data['badge'];
                                                    }
                                                }else{
                                                    $employees[$key]['attendance_status']='Good';
                                                }
                                                
                                            }else 
                                            {
                                                $employees[$key]['attendance']='Absent';
                                            }
                                            
                                             $employees[$key]['attendance_data']=$stff_attendance;

                                          }else{
                                            if($employee_leaveCheck=checkEmployeeLeave($branchID,$attendance_date,$employee['id']))
                                            {
                                                    $employees[$key]['leavestatus']="true";
                                                    $employees[$key]['leave']=$employee_leaveCheck;
                                            }
                                            else{
                                               $employees[$key]['attendance']='Absent';
                                            }
                                          }
                                    }
                                }
                    }
                $arr= array('Status'=>"Success",'data'=>$employees,"holiday"=>$data);
                echo json_encode($arr);
            }
            catch (Exception $e)
            {
            http_response_code('401');
            echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
        }
      }
     
    public function staffAttendanceList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $role = $this->input->get('role');
                $staffData = $this->StaffModel->staffListBYRoleId($role, $branchID);
                echo json_encode($staffData);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    
}


