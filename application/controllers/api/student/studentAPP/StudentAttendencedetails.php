<?php
require_once APPPATH . '/libraries/CreatorJwt.php';
class StudentAttendencedetails extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Student_model');
        $this->load->model('Staff_model');
        $this->load->model('Attendace_model');
        $this->load->helper('main_helper');
    }
    public function index()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' =>BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'student') {
                    $student_id = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    
                    $month = $this->input->get('month');
                    $year = $this->input->get('year');
                    $sessionID = $this->input->get('session_id');
                    if (empty($year) || empty($month) || empty($student_id) || empty($sessionID)) {
                        $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                        echo json_encode($arr);
                        exit;
                    } else {
                        if ($studentData = $this->Student_model->getstudentDetails($student_id, $branchID)) {
                            $student_session_ID = $studentData[0]['student_session_id'];
                            $get_data = $this->Attendace_model->getstudentAttendanceApp($student_id, $month, $year,$branchID,$student_session_ID,$sessionID);
                            $arr = array('Status' => "success", "data"=>$get_data);
                        } else {
                            $arr = array('Status' => "Failed", "msg" =>NO_DATA_FOUND);
                            exit;
                        }
                    }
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
        echo json_encode($arr);
        exit;
    }
        public function getStudentAttendanceStatus()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'student') {
                    $student_id = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $attendanceDate = $this->input->get('attendanceDate');
                    if (empty($attendanceDate) || empty($student_id)){
                        $arr = array('Status' => "Failed", "msg" => REQUIRED_FIELD);
                        echo json_encode($arr);
                        exit;
                    } else {
                        $studentData = $this->Student_model->getstudentDetails($student_id, $branchID);
                        $student_session_ID = $studentData[0]['student_session_id'];
                        if ($studentData = $this->Attendace_model->getStudentAttendanceStatus($student_session_ID, $branchID,$attendanceDate)) {
                            
                            $arr = array('Status' => "success", "data"=>$studentData);
                        } else {
                            $arr = array('Status' => "Failed", "msg" => "no data found");
                            exit;
                        }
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
        }
        echo json_encode($arr);
        exit;

    }
    public function student_mothly_attendance()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);

                    $student_id = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $month = $this->input->get('month');
                    $year = $this->input->get('year');
                    $sessionID = $this->input->get('session_id');
                    if (empty($year) || empty($month) || empty($student_id) || empty($sessionID)) {
                        $arr = array('Status' => "Failed", "msg" => "Please enter all required field");
                        echo json_encode($arr);
                        exit;
                    } else {
                            $salartTo = date('Y-m-d', strtotime('+1 month', strtotime("$year-$month-01")));
                            $period = new DatePeriod(
                                new DateTime("$year-$month-01"),
                                new DateInterval('P1D'),
                                new DateTime($salartTo)
                            );
                                $reportData=array();
                                $total_present=0;
                                $no_of_absent=0;
                                $total_holiday=0;
                                foreach ($period as $val) {
                                     $attendance_date = $val->format('Y-m-d');
                                     $get_day = strtotime($attendance_date);
                                     $day = date('l', $get_day);
                                     if($attendanceData=$this->Attendace_model->studentAttendence($branchID, $attendance_date, $student_id))
                                     {
                                        if($attendanceData[0]['attendence_type_id']==1)
                                        {
                                            $reportData[]=array(
                                                'date'=>$attendance_date,
                                                'In_Time'=>$attendanceData[0]['intime'],
                                                'Out_Time'=>$attendanceData[0]['outtime'],
                                                'status'=>'PRESENT',
                                            );
                                            $total_present+=1;
                                        }
                                        else{
                                            $reportData[]=array(
                                                'date'=>$attendance_date,
                                                'status'=>'ABSENT',
                                            );
                                            $no_of_absent+=1;
                                        }
                                     }else{
                                        
                                           $date_now = new DateTime();
                                           $date2    = new DateTime("$attendance_date");

                                        if ($date_now >= $date2) {
                                             $weeklyOff = $this->Attendace_model->checkWeeklyOff($branchID, $day);
                                            if($holiday=checkHolidays($branchID,$attendance_date) )
                                            {
                                                $reportData[]=array(
                                                'date'=>$attendance_date,
                                                'holidays'=>$holiday,
                                                'isholidays'=>true,
                                                'status'=>'Holiday',
                                                );
                                                $total_holiday+=1;
                                            }
                                            else{
                                                $reportData[]=array(
                                                'date'=>$attendance_date,
                                                'status'=>'ABSENT',
                                                'weeklyOff'=> $weeklyOff
                                                );
                                                if(!$weeklyOff)
                                                {
                                                    $no_of_absent+=1;
                                                }
                                                
                                            }
                                        }else{
                                            $reportData[]=array(
                                                'date'=>$attendance_date,
                                                'status'=>'');
                                        }
                                     }
                                }
                                $data['report'] = $reportData;
                                $data['total_present'] = $total_present;
                                $data['no_of_absent'] = $no_of_absent;
                                $data['total_holiday'] = $total_holiday;
                    }
                
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
        $arr = array('Status' => "Success", 'data' => $data);
        echo json_encode($arr);
    }

    public function nepalStudentList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'student') {
                    $student_id = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $month = $this->input->get('startDate');
                    $year = $this->input->get('endDate');
                    $sessionID = $this->input->get('session_id');
                    $start = new DateTime($month);
                    $end = new DateTime($year);
                    $end->modify('+1 day');

                    if (empty($year) || empty($month) || empty($student_id) || empty($sessionID)) {
                        $arr = array('Status' => "Failed", "msg" => "Please enter all required field");
                        echo json_encode($arr);
                        exit;
                    } else {
                        if ($studentData = $this->Student_model->getstudentDetails($student_id, $branchID)) {
                            $date_info = strtotime("$year-$month-01");
                            $day = date('d', $date_info);
                            $day = date('d', $date_info);
                            $data['startDate'] = $month;
                            $data['endDate'] = $year;
                            $data['studentData'] = $studentData;
                            $generalsetting = $this->Student_model->getInoutsetting($branchID);
                            if (empty($generalsetting)) {
                                $arr = array('Status' => "Failed", "msg" => "Genrall Setting is not completed");
                                echo json_encode($arr);
                                exit;
                            }
                            $interval = new DateInterval('P1D');
                            $period = new DatePeriod($start, $interval, $end);
                            $total_present=0;
                            $no_of_absent=0;
                            $total_holiday=0;
                            $reportData = array();
                            foreach ($period as $val) {
                                $attendance_date = $val->format('Y-m-d');
                                     $get_day = strtotime($attendance_date);
                                     $day = date('l', $get_day);
                                     if($attendanceData=$this->Attendace_model->studentAttendence($branchID, $attendance_date, $student_id))
                                     {
                                        if($attendanceData[0]['attendence_type_id']==1)
                                        {
                                            $reportData[]=array(
                                                'date'=>$attendance_date,
                                                'In_Time'=>$attendanceData[0]['intime'],
                                                'Out_Time'=>$attendanceData[0]['outtime'],
                                                'status'=>'PRESENT',
                                            );
                                            $total_present+=1;
                                        }
                                        else{
                                            $reportData[]=array(
                                                'date'=>$attendance_date,
                                                'status'=>'ABSENT',
                                            );
                                            $no_of_absent+=1;
                                        }
                                     }else{
                                        
                                           $date_now = new DateTime();
                                           $date2    = new DateTime("$attendance_date");

                                        if ($date_now >= $date2) {
                                             $weeklyOff = $this->Attendace_model->checkWeeklyOff($branchID, $day);
                                            if($holiday=checkHolidays($branchID,$attendance_date) )
                                            {
                                                $reportData[]=array(
                                                'date'=>$attendance_date,
                                                'holidays'=>$holiday,
                                                'isholidays'=>true,
                                                'status'=>'Holiday',
                                                );
                                                $total_holiday+=1;
                                            }
                                            else{
                                                $reportData[]=array(
                                                'date'=>$attendance_date,
                                                'status'=>'ABSENT',
                                                'weeklyOff'=> $weeklyOff
                                                );
                                                if(!$weeklyOff)
                                                {
                                                    $no_of_absent+=1;
                                                }
                                                
                                            }
                                        }else{
                                            $reportData[]=array(
                                                'date'=>$attendance_date,
                                                'status'=>'');
                                        }
                                     }

                            }
                            $data['report'] = $reportData;
                            $data['total_present'] = $total_present;
                            $data['no_of_absent'] = $no_of_absent;
                            $data['total_holiday'] = $total_holiday;
                            $arr = array('Status' => "Success", 'data' => $data);
                        } else {
                            $arr = array('Status' => "Failed", "msg" => "no data found");
                            echo json_encode($arr);
                            exit;
                        }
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
        }
        echo json_encode($arr);
        exit;
    }
}
