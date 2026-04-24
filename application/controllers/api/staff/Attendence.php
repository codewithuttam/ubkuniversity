<?php 
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
    require APPPATH . '/libraries/CreatorJwt.php';
 
    class Attendence extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
           // header('Content-Type: application/json'); 
            //date_default_timezone_set("Asia/Kolkata");
            $this->load->model('Common_model');
            $this->load->model('Attendace_model');
            $this->load->model('Staff_model');
            $this->load->helper('Main_helper');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

        }

        public function getStaffDropDownByRoleId(){

            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $role_id = $this->input->get('role_id');
                $header = $this->input->request_headers();
                try {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $branchID = $jwtData['branchID'];
                    if ($section_details = $this->Staff_model->getDropdownByRole(array('fk_branchID' => $branchID, 'fk_roleid' => $role_id,'status'=>'Active'))) {
                        $arr =$section_details;
                    } else {
                        $arr = array();
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }

        public function stafflistforAttendenceForMultipleShift()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $role = $this->input->get('role');
            $date = $this->input->get('date');
            $shift_id = $this->input->get('shift_id');
            $session = $this->input->get('session_id');
            $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                     $branchID = $jwtData['ID'];
                    $totalRows = $this->Attendace_model->getTotalRowsofstaff($branchID,$role);
                        
                    $header = $this->input->request_headers();
                    if ($data['staff'] = $this->Attendace_model->searchStaffAttendencebyRoleForMultiShift($branchID,$date,$role, $shift_id)){    
                        $data['sunday'] = weekdaysoff($date,$branchID);
                        $data['holiday'] = $this->Attendace_model->holidayForErp($date,$session,$branchID);
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                        );
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => NO_DATA_FOUND
                        );
                    }
                    
                    
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                    exit;
                }
                echo json_encode($arr);
            }
        }

        public function stafflistforAttendence()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $role = $this->input->get('role');
            $date = $this->input->get('date');
            $session = $this->input->get('session_id');
            $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                     $branchID = $jwtData['ID'];
                    $totalRows = $this->Attendace_model->getTotalRowsofstaff($branchID,$role);
                            $header = $this->input->request_headers();
                            if($data['staff'] = $this->Attendace_model->searchStaffAttendencebyRole($branchID,$date,$role)){    
                                $data['sunday'] = weekdaysoff($date,$branchID);
                                $data['holiday'] = $this->Attendace_model->holidayForErp($date,$session,$branchID);
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Success",
                                    'data' => $data,
                                );
                            } else {
                                $arr = array(
                                    'Status' => "Failed",
                                    'data' => [],
                                    'msg' => NO_DATA_FOUND
                                );
                            }
                    
                    
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                    exit;
                }
                echo json_encode($arr);
            }
        }

        public function addattendencetoStaffbyBranch()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                //$params   = $_POST;
                $params   = json_decode(file_get_contents('php://input'), true);
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                        $remark = 'by branch';
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                        $remark = 'by staff';
                    }
                    $all_assigned = false;
                    foreach($params as $val){
                        $data = array(
                            'staff_id' => $val['staff_id'],
                            'date' => $val['date'],
                            'staff_attendance_type_id' => $val['attendence_type_id'],
                            'intime' =>  $val['in_time'],
                            'outtime' =>  $val['out_time'],
                            'is_active'=> 'yes',
                            'status'=> 'active',
                            'remark'=> $remark,
                            'fk_branchID' => $branchID,
                        );
                        if($this->Attendace_model->staffAttendenceStatusupdate($data,$branchID))
                        {
                            $all_assigned=true;
                        }else{
                            $all_assigned=false;
                        }
                    }
                    if($all_assigned)
                    {
                        $arr = array('Status' => "Success","msg" => "Staff attendence added");
                    }else{
                        $arr = array('Status' => "Failed","msg" => "!ohh someting went wrong Please Try Again..");
                    }
                    http_response_code('200');
                    echo json_encode($arr);
                }
                catch (Exception $e){
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            }
        }

        public function addattendencetoStaffbyBranchForMultiShift(){

            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                exit;
            } else {
                //$params   = $_POST;
                $params = json_decode(file_get_contents('php://input'), true);
                $header = $this->input->request_headers();
                try {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                        $remark = 'by branch';
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                        $remark = 'by staff';
                    }
                    $all_assigned = false;
                    foreach ($params as $val) {
                        $data = array(
                            'shift_id' => $val['shift_id'],
                            'staff_id' => $val['staff_id'],
                            'date' => $val['date'],
                            'staff_attendance_type_id' => $val['attendence_type_id'],
                            'intime' =>  $val['in_time'],
                            'outtime' =>  $val['out_time'],
                            'is_active' => 'yes',
                            'status' => 'active',
                            'remark' => $remark,
                            'fk_branchID' => $branchID,
                        );
                        if ($this->Attendace_model->staffAttendenceStatusupdateForMultiShift($data,$branchID)) {
                            $all_assigned = true;
                        } else {
                            $all_assigned = false;
                        }
                    }
                    if($all_assigned) {
                        $arr = array('Status' => "Success","msg" => "Staff attendence added");
                    } else {
                        $arr = array('Status' => "Failed","msg" => "!ohh someting went wrong Please Try Again..");
                    }
                    http_response_code('200');
                    echo json_encode($arr);
                    exit;
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
        }

        public function addstaffAttendenceforTopic()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $params   = $params = $this->input->post();
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    if(!empty($params['topic_timetable_id']) || !empty($params['staff_id']) || !empty($params['date']) || !empty($params['attendence_type_id']))
                    {
                        $data = array(
                            'topic_timetable_id' => $params['topic_timetable_id'],
                            'staff_id' => $params['staff_id'],
                            'date' => $params['date'],
                            'attendence_type_id' => $params['attendence_type_id'],
                            'in_time' => $params['in_time'],
                            'out_time' => $params['out_time']
                        );
                        if($this->Attendace_model->addAttendenceforTopic($data,$branchID,$params['status']))
                        {
                            $arr = array('Status' => "Success",'data' => [$params], "msg" => "Student attendence added");
                        }else{
                            $arr = array('Status' => "Failed","msg" => "!ohh someting went wrong Please Try Again..");

                        }
                    }else{
                        $arr = array('Status' => "Failed","msg" => "Please enter all required field");
                    }
                    
                    http_response_code('200');
                    echo json_encode($arr);
                }
                catch (Exception $e){
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            }
        }

        public function getAlloverAttendenceReportofStaff()
        {
            // echo 1;exit;
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try{
                        $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);    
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

                        $sessionID = $this->input->get('session_id');
                        // echo $month;exit;
                        if(empty($year) || empty($month) || empty($staffID) || empty($sessionID))
                        {
                            
                            $arr = array('Status' => "Failed","msg" => "Please enter all required field");
                            echo json_encode($arr);exit;
                        }else{
                            if($staffData = $this->Staff_model->getstaffData_byid($staffID))
                            {
                                $date_info = strtotime("$year-$month-01");
                                $day = date('d', $date_info);
                                
                                $date = date("F, Y", strtotime("$year-$month-01"));
                                $daysInMonth=cal_days_in_month(CAL_GREGORIAN,$month,$year);
                                $day = date('d', $date_info);
                                $month = date('m', $date_info);
                                $month_name = date('F', mktime(0, 0, 0, $month, 1));
                                $year = date('Y', $date_info);
                                $data['month'] = $month_name;
                                $data['year'] = $year;
                                $data['staffData'] = $staffData;
                                $month_year = date('Y-m');
                                $generalsetting = $this->Staff_model->getInoutsetting($branchID);
                                if(empty($generalsetting))
                                {
                                    http_response_code('500');
                                    $arr = array('Status' => "Failed","msg" => "Please set the In Out Time");
                                    echo json_encode($arr);exit;
                                }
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
                                $total_monthlyTimewaste=0;
                                $total_monthlyWork=0;
                                $total_late=0;
                                $total_absentbybranch = 0;
                                $total_absent = 0;
                                $total_half_days=0;
                                $total_absents=0;
                                $total_overTime=0;
                                $perdayTotalwork = 0;
                                $reportData = array();
                                foreach($period as $key=>$val){
                                    $attendance_date=$val->format('Y-m-d');
                                    $get_day = strtotime($attendance_date);
                                    $day = date('l', $get_day);
                                    $event_name = '';
                                    if($office_shift = $this->Staff_model->getstaffOfficeShift($staffData[0]['shift_id'])){
                                        if($day == 'Monday') {
                                            if($office_shift[0]['monday_in_time']==''){
                                                $in_time = '00:00:00';
                                                $out_time = '00:00:00';
                                            } else {
                                                $in_time = $office_shift[0]['monday_in_time'];
                                                $out_time = $office_shift[0]['monday_out_time'];
                                            }
                                        } else if($day == 'Tuesday') {
                                            if($office_shift[0]['tuesday_in_time']==''){
                                                $in_time = '00:00:00';
                                                $out_time = '00:00:00';
                                            } else {
                                                $in_time = $office_shift[0]['tuesday_in_time'];
                                                $out_time = $office_shift[0]['tuesday_out_time'];
                                            }
                                        } else if($day == 'Wednesday') {
                                            if($office_shift[0]['wednesday_in_time']==''){
                                                $in_time = '00:00:00';
                                                $out_time = '00:00:00';
                                            } else {
                                                $in_time = $office_shift[0]['wednesday_in_time'];
                                                $out_time = $office_shift[0]['wednesday_out_time'];
                                            }
                                        } else if($day == 'Thursday') {
                                            if($office_shift[0]['thursday_in_time']==''){
                                                $in_time = '00:00:00';
                                                $out_time = '00:00:00';
                                            } else {
                                                $in_time = $office_shift[0]['thursday_in_time'];
                                                $out_time = $office_shift[0]['thursday_out_time'];
                                            }
                                        } else if($day == 'Friday') {
                                            if($office_shift[0]['friday_in_time']==''){
                                                $in_time = '00:00:00';
                                                $out_time = '00:00:00';
                                            } else {
                                                $in_time = $office_shift[0]['friday_in_time'];
                                                $out_time = $office_shift[0]['friday_out_time'];
                                            }
                                        } else if($day == 'Saturday') {
                                            if($office_shift[0]['saturday_in_time']==''){
                                                $in_time = '00:00:00';
                                                $out_time = '00:00:00';
                                            } else {
                                                $in_time = $office_shift[0]['saturday_in_time'];
                                                $out_time = $office_shift[0]['saturday_out_time'];
                                            }
                                        } else if($day == 'Sunday') {
                                            if($office_shift[0]['sunday_in_time']==''){
                                                $in_time = '00:00:00';
                                                $out_time = '00:00:00';
                                                // $holiday_name = 'Sunday';
                                            } else {
                                                $in_time = $office_shift[0]['sunday_in_time'];
                                                $out_time = $office_shift[0]['sunday_out_time'];
                                            }
                                        }
                                        $check_attendance = staff_attendance_monthly_value($attendance_date,$staffID,$branchID);
                                        $check_in='00:00';
                                        $check_out='00:00';
                                        $luch_in='00:00';
                                        $luch_out='00:00';
                                        $tea_out='00:00';
                                        $tea_in='00:00';
                                        $perdayTotalwork='00:00';
                                        $in_time_late='00:00';
                                        $luch_break_late='00:00';
                                        $tea_break_late='00:00';
                                        $check_inbox_style='';
                                        $check_out_box_style='';
                                        $lunch_instyle='';
                                        $lunch_out_style='';
                                        $tea_in_style='';
                                        $tea_outstyle='';
                                        $perdayTime_waste='--';
                                        $over_timeData='---';
                                        $holiday_name = '---';
                                        $leave_name = '---';
                                        if($check_attendance > 0) { 
                                            
                                            $attendance_data = staff_attendance_monthly_in_outData($attendance_date,$staffID,$branchID); 
                                            /*------------------------TIME CALCULATION---------------------------------*/
                                            $checkintime = $attendance_data[0]['intime'];
                                            // echo $checkintime;
                                            $checkouttime = $attendance_data[0]['outtime'];
                                            if($checkintime == ''){
                                                $checkintime = "00:00:00";
                                            }
                                            if($checkintime == ''){
                                                $checkouttime = "00:00:00";
                                            }
                                            $checkinDateTime = new DateTime($checkintime);
                                            $checkoutDateTime = new DateTime($checkouttime);
                                            $timeDifference = $checkinDateTime->diff($checkoutDateTime);
                                            $totalHours = $timeDifference->h + ($timeDifference->i / 60);
                                            $totalMinute = $totalHours * 60;

                                            $check_in= get_timeHour($checkintime);
                                            $check_out= get_timeHour($checkouttime);
                                            $luch_out=get_timeHour($attendance_data[0]['lunch_from']);
                                            $luch_in= get_timeHour($attendance_data[0]['lunch_to']);
                                            $tea_out= get_timeHour($attendance_data[0]['teabreak_from']);
                                            $tea_in= get_timeHour($attendance_data[0]['teabreak_to']);
                                            //$total_work= get_timeHour($attendance_data[0]['total_work']);
                                            $check_inbox_style='check_in';
                                            $check_out_box_style='check_out';
                                            $lunch_instyle='lunch_in';
                                            $lunch_out_style='lunch_out';
                                            $tea_in_style='tea_in';
                                            $tea_outstyle='tea_out';
                                            $generalSettinginTime = change_time_format($generalsetting[0]['in_from']);
                                            $generalSettingoutTime = change_time_format($generalsetting[0]['out_from']);
                                            $check_in_data=get_timeDiffrence($attendance_date.$generalSettinginTime,$check_in,0);
                                            //print_r($check_in_data);exit;
                                            if($attendance_data[0]['outtime']!='') {
                                                $overtime_calculate=overtime_calculate("$attendance_date.$generalSettingoutTime",$attendance_data[0]['outtime'],59);
                                                //print_r($overtime_calculate);
                                                $over_timeData=$overtime_calculate['badge'];
                                                $total_overTime+= $overtime_calculate['Total_overtime'];
                                            }
                                            //lunch break interval//
                                            $lunch_startTime = change_time_format($generalsetting[0]['lunch_from']);
                                            $lunch_endTime = change_time_format($generalsetting[0]['lunch_to']);
                                            $lunch_interval = time_difference($lunch_startTime,$lunch_endTime);
                                            //tea break interval//
                                            $tea_startTime = change_time_format($generalsetting[0]['tea_break_from']);
                                            $tea_endTime = change_time_format($generalsetting[0]['tea_break_to']);
                                            $tea_interval = time_difference($tea_startTime,$tea_endTime);
                                            //intime interval//
                                            $in_startTime = change_time_format($generalsetting[0]['in_from']);
                                            $in_endTime = change_time_format($generalsetting[0]['in_to']);
                                            $intimeineterval = time_difference($in_startTime,$in_endTime);
                                            //outtime interval//
                                            $tea_startTime = change_time_format($generalsetting[0]['out_from']);
                                            $tea_endTime = change_time_format($generalsetting[0]['out_to']);
                                            $outtimeineterval = time_difference($tea_startTime,$tea_endTime);
    
    
                                            $lunchBreak_data=get_lunchtimeDiffrence($attendance_data[0]['lunch_from'],$attendance_data[0]['lunch_to'],$lunch_interval);
                                            $teaBreak_data=get_lunchtimeDiffrence($attendance_data[0]['teabreak_from'],$attendance_data[0]['teabreak_to'],$tea_interval);
                                            // echo "<pre>";
                                            // print_r($teaBreak_data);
                                            $in_time_late=$check_in_data['badge'];
    
                                            $luch_break_late=$lunchBreak_data['badge'];
                                            $tea_break_late=$teaBreak_data['badge'];
                                            // print_r($check_in_data);
    
                                            $perdayTime_waste_total =$check_in_data['Totallate']+$lunchBreak_data['Totallate']+$teaBreak_data['Totallate'];
                                            $perdayTime_waste=secondtohours($perdayTime_waste_total);
                                            
    
                                            $perdayTotalwork = ($totalMinute - $perdayTime_waste_total);
                                            // echo $perdayTotalwork;
                                            // print_r();
                                            $perdayTotalwork=totalworksecondtohours($perdayTotalwork);
                                            // echo $perdayTotalwork;
                                            $total_monthlyTimewaste+=$perdayTime_waste_total;
    
                                            $status = no_late_halfdays($check_in_data['Totallate'],$intimeineterval);
                                            // print_r($status);
                                            $statusattendance = late_halfdayAttendance($check_in_data['Totallate'],$intimeineterval);
                                            if($statusattendance=='LATE')
                                            {
                                                $total_late+=1;
                                            }else if($statusattendance=='HALF'){
                                                $total_half_days+=1;
                                            }
                                        }else{
                                            //echo $attendance_date;exit;
                                            $leave_date_chck = $this->Staff_model->leave_date_check($branchID,$staffID,$attendance_date);
                                            // print_r($leave_date_chck);
                                            $holiday_date_check = $this->Staff_model->holiday_date_check($branchID,$attendance_date,$sessionID);
                                            $absent_date_check = $this->Staff_model->getstaffAbsentDate($branchID,$staffID,$attendance_date);
                                            //print_r($absent_date_check);
                                            // if($office_shift[0]['monday_in_time'] == '' && $day == 'Monday') {
                                            //     $status = '';
                                            //     $event_name = '';
                                            // } else if($office_shift[0]['tuesday_in_time'] == '' && $day == 'Tuesday') {
                                            //     $status = '';
                                            //     $event_name = '';
                                            // } else if($office_shift[0]['wednesday_in_time'] == '' && $day == 'Wednesday') {
                                            //     $status = '';
                                            //     $event_name = '';
                                            // } else if($office_shift[0]['thursday_in_time'] == '' && $day == 'Thursday') {
                                            //     $status = '';
                                            //     $event_name = '';
                                            // } else if($office_shift[0]['friday_in_time'] == '' && $day == 'Friday') {
                                            //     $status = '';
                                            //     $event_name = '';
                                            // } else if($office_shift[0]['saturday_in_time'] == '' && $day == 'Saturday') {
                                            //     $status = '';
                                            //     $event_name = '';
                                            // } else if($office_shift[0]['sunday_in_time'] == '' && $day == 'Sunday') {
                                            //     $status = '';
                                            //     $event_name = '';
                                            // } else 
                                            if($holiday_date_check){ // holiday
                                                
                                                //$holiday_result = $holiday_date_check['holiday_result'];
                                                $event_name = $holiday_date_check[0]['holiday_title'];
                                                $status = 'Holiday';
                                                $holiday_name = $event_name;
                                            } else if($leave_date_chck){ // on leave
                                                $ltype = $this->Staff_model->leave_typedata($leave_date_chck[0]['leave_type_id']);
                                                $event_name = $ltype[0]['type'];
                                                $status = 'Leave';
                                                $leave_name = $event_name;
                                            }else if($absent_date_check){
                                                $event_name = '';
                                                $status = 'Absent';
                                                $total_absentbybranch+=1;
                                                $iattendance_date = strtotime($attendance_date);
                                                $icurrent_date = strtotime(date('Y-m-d'));
                                                $status = $status;
                                                if($iattendance_date <= $icurrent_date){
                                                    $status = $status;
                                                } else {
                                                    $status = '';
                                                }
                                                $idate_of_joining = strtotime($staffData[0]['date_of_joining']);
                                                if($idate_of_joining < $iattendance_date){
                                                    $status = $status;
                                                } else {
                                                    $status = '';
                                                }
                                            } else {
                                                $event_name = '';
                                                $status = 'Absent';
                                                $total_absent+=1;
                                                $iattendance_date = strtotime($attendance_date);
                                                $icurrent_date = strtotime(date('Y-m-d'));
                                                $status = $status;
                                                if($iattendance_date <= $icurrent_date){
                                                    $status = $status;
                                                } else {
                                                    $status = '';
                                                }
                                                $idate_of_joining = strtotime($staffData[0]['date_of_joining']);
                                                if($idate_of_joining < $iattendance_date){
                                                    $status = $status;
                                                } else {
                                                    $status = '';
                                                }
                                            }
                                            $total_absents = $total_absentbybranch + $total_absent;

                                        }
                                        $reportData[] = array(
                                            "day"=>$day,
                                            "date"=>$attendance_date,
                                            "status"=>$status,
                                            "In_Time"=>$check_in,
                                            "Out_Time"=>$check_out,
                                            "Late"=>$in_time_late,
                                            "Total_Work"=>$perdayTotalwork,
                                            "Lunch_out"=>$luch_out,
                                            "lunch_in"=>$luch_in,
                                            "Lunch_break_late"=>$luch_break_late,
                                            "Tea_Out"=>$tea_out,
                                            "Tea_In"=>$tea_in,
                                            "Tea_Late"=>$tea_break_late,
                                            "Time_waste"=>$perdayTime_waste,
                                            "OverTime"=>$over_timeData,
                                            'holiday_name' => $holiday_name,
                                            'leave_name' => $leave_name
                                        ) ;
                                    }else{
                                    
                                        $arr = array('Status' => "Failed","msg" => "Please try again later");
                                        echo json_encode($arr);exit;
                                    }
                                    
                                }
                                $data['report'] = $reportData;
                                $data['setting_lateabsent_day'] = $generalsetting[0]['late_absent_day'];

                                $data['total_timewaste'] = secondtohours($total_monthlyTimewaste);
                                $data['total_overtime'] = secondtohours($total_overTime);
                                $data['no_of_absent'] = $total_absents;
                                $data['total_half_day'] = $total_half_days;
                                $data['total_late_day'] = $total_late;
                                //salary calculation//
                                    $user_details=  $this->Staff_model->getstaffdetails3($staffID,$branchID);
                                    $basic_salary=@$user_details[0]['net_amount'];
                                    $per_day_price=@$user_details[0]['net_amount']/30;
                                    $half_day_price=(@$user_details[0]['net_amount']/30)/2;
                                    $hourly_rate= @$user_details[0]['net_amount']/30/8;
                                $data['basic_salary'] = $basic_salary;
                                $data['per_day_salary'] = round($per_day_price);
                                $data['halfday_salary'] = round($half_day_price);
                                $data['hourly_salary'] = round($hourly_rate);
                                $data['Total_Late_Absent'] = $total_late_absent = intdiv($total_late, $generalsetting[0]['late_absent_day']);    
                                //$data['Total_Late_Absent'] = $total_late_absent = intdiv($total_late, );    
                                $data['Total_Fullday_Working'] = $total_fulldays = 30-($total_absents  +  $total_half_days+$total_late_absent);
                                $data['Total_Fullday_Salary'] = $total_full_salary = round($total_fulldays*$per_day_price);
                                $data['Total_halfday_Salary'] = $total_half_salary = round($total_half_days*$half_day_price);

                                $overtime_hours=round($total_overTime/60);
                                $data['Total_overtime_Salary'] = $total_overtime_salary= round($hourly_rate*$overtime_hours);
                                $data['Total_Payable_Amount'] = round($total_full_salary+$total_half_salary+$total_overtime_salary);
                                $arr = array('Status' => "Success",'data' => $data);
                            }else{
                                $arr = array('Status' => "Failed","msg" => "no data found");
                                echo json_encode($arr);exit;
                            }
                        }
                        
                        //$data['assttendenceData'] = $this->Attendace_model->getstaffDetailsbyID($staffID);

                        
                    }
                    catch (Exception $e)
                    {
                        http_response_code('401');
                        echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
            }
            echo json_encode($arr);
        }
        public function getAlloverAttendenceReportofStaffNew()
        {
            // echo 1;exit;
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try{
                        $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);    
                        if($jwtData['role'] == 'school')
                        {
                            $staffID = '';
                            $branchID = $jwtData['ID'];
                        }else{
                            $staffID = $jwtData['ID'];
                            $branchID = $jwtData['branchID'];
                        }
                        //$branchID=4;
                        $month = $this->input->get('month');
                        $year = $this->input->get('year');
                        $staffID = $this->input->get('id');
                        $sessionID = $this->input->get('session_id');
                        // echo $month;exit;
                        $generalsetting = $this->Staff_model->getInoutsetting($branchID);
                        if(empty($year) || empty($month) || empty($staffID) || empty($sessionID))
                        {
                            
                            $arr = array('Status' => "Failed","msg" => "Please enter all required field");
                            echo json_encode($arr);exit;
                        }else{
                            if($staffData = $this->Staff_model->getstaffData_byid($staffID))
                            {

                                $staff_shift= $this->Staff_model->staff_shift($staffData[0]['shift_id']);
                                $date_info = strtotime("$year-$month-01");
                                $day = date('d', $date_info);
                                
                                $date = date("F, Y", strtotime("$year-$month-01"));
                                $daysInMonth=cal_days_in_month(CAL_GREGORIAN,$month,$year);
                                $day = date('d', $date_info);
                                $month = date('m', $date_info);
                                $month_name = date('F', mktime(0, 0, 0, $month, 1));
                                $year = date('Y', $date_info);
                                $data['month'] = $month_name;
                                $data['year'] = $year;
                                $data['staffData'] = $staffData;
                                $month_year = date('Y-m');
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
                                $total_monthlyTimewaste=0;
                                $total_monthlyWork=0;
                                $total_late=0;
                                $total_absentbybranch = 0;
                                $total_absent = 0;
                                $total_half_days=0;
                                $total_absents=0;
                                $total_overTime=0;
                                $perdayTotalwork = 0;
                                $reportData = array();
                                foreach($period as $key=>$val){
                                     $attendance_date=$val->format('Y-m-d');
                                    if ($stff_attendance = $this->Attendace_model->staffAttendanceMultipleShift($branchID,$attendance_date,$staffID)) { 
                                        $reportData[$key]['attndance_data']=array('attendance_date'=>$attendance_date,'data'=>$stff_attendance);    
                                    }
                                    else if($employee_leaveCheck = checkEmployeeLeave($branchID,$attendance_date,$staffID)) {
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

        public function dailyAttendanceMultipleShift() {

            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                exit;
            } else {
                   $header= $this->input->request_headers();
                try {
                        $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                        if($jwtData['role'] == 'school') {
                            $staffID = '';
                            $branchID = $jwtData['ID'];
                        } else {
                            $staffID = $jwtData['ID'];
                            $branchID = $jwtData['branchID'];
                        }
                    
                        $generalsetting = $this->Staff_model->getInoutsetting($branchID);
                        $attendance_date = $this->input->get('attendance_date');
                        $employees = [];
                        $office_shifts = [];
                        if($holiday = checkHolidays($branchID,$attendance_date)) {
                            $data['holidays'] = $holiday;
                            $data['isholidays'] = true;
                        } else {
                            $data['isholidays'] = false;
                            $data['weekdaysoff'] = weekdaysoff($attendance_date,$branchID);
                            if ($employees = $this->Staff_model->stafflistattendance($branchID)) {    
                                foreach($employees as $key => $employee) {
                                    $attendance_data = [];
                                    if ($stff_attendance = $this->Attendace_model->staffAttendanceMultipleShift($branchID,$attendance_date,$employee['id'])) { 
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
                                                    // $generalSettinginTime = change_time_format($generalsetting[0]['in_to']);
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
                                $office_shifts = $this->Common_model->fetch_all_table_new('office_shifts', array('fk_branchID' => $branchID));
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

        public function dailyAttendance()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
               $header= $this->input->request_headers();
            try{
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                
                    $generalsetting = $this->Staff_model->getInoutsetting($branchID);
                    $attendance_date=$this->input->get('attendance_date');
                    if($holiday=checkHolidays($branchID,$attendance_date))
                    {
                        $data['holidays']=$holiday;
                        $data['isholidays']="true";
                    }else{
                        $data['isholidays']="false";
                        $data['weekdaysoff']=weekdaysoff($attendance_date,$branchID);
                                if($employees = $this->Staff_model->stafflistattendance($branchID)){    
                                    foreach($employees as $key=> $employee)
                                    {
                                          $attendance='';
                                          if($stff_attendance=$this->Attendace_model->staffAttendence($branchID,$attendance_date,$employee['id']))
                                          { 
                                            if($stff_attendance[0]['staff_attendance_type_id']==1)
                                            {   
                                                $checkintime = $stff_attendance[0]['intime'];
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
      public function staffMenualAttendance()
      {

        $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
               $header= $this->input->request_headers();
            try{
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                $params   = json_decode(file_get_contents('php://input'), true);
                $staffID= $this->input->post('staffID');
                $shift_id= $this->input->post('shift_id');
                $attendance_date=   $this->input->post('attendance_date');
                $intime=  $this->input->post('intime');
                $outime=  $this->input->post('outime');
                $attendance_data=array(
                    'date'=>$attendance_date,
                    'fk_branchID'=>$branchID,
                    'staff_id'=>$staffID,
                    'shift_id'=>$shift_id,
                    'staff_attendance_type_id'=>1,
                    'intime'=>$intime,
                    'outtime'=>$outime
                   );
                    if($this->Attendace_model->staffMenualAttendance($attendance_data))
                    {
                        $arr = array('Status' => "Success");
                    }else{
                        $arr = array('Status' => "Failed","msg" => "!ohh something went wrong");
                    }
                    echo json_encode($arr);

            }
            catch (Exception $e)
            {
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
        



      }
    }




        
    }
?>
