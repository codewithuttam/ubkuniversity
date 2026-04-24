<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require APPPATH . '/libraries/CreatorJwt.php';

class StudentAttendace extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        // header('Content-Type: application/json'); 
        //date_default_timezone_set("Asia/Kolkata");
        $this->load->model('StudentApp_model');
        $this->load->model('Attendace_model');
        $this->load->model('Common_model');
        $this->load->helper('notification_helper');
        $this->load->helper('Main_helper');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }
    public function index()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $params   = json_decode(file_get_contents('php://input'), true);
                $student_Session_id = $params['student_Session_id'];
                $academy_session_id = $params['academy_session_id'];
                $month_year = $params['month_year'];
                $time = strtotime($month_year);
                $month = date("m", $time);
                $year = date("Y", $time);
                $attendace_data = $this->Attendace_model->get_studenetAttendace($student_Session_id, $year . '-' . $month);
                //print_r($attendace_data);exit;
                $attendace_report = array(
                    'presents' => $attendace_data,
                    'absents' => [],
                    'holidays' => []
                );
                http_response_code('200');
                echo json_encode($attendace_report);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function studentlistforBranchbyClass()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $section_id = $this->input->get('sID');
            $class_id = $this->input->get('cID');
            $date = $this->input->get('date');
            $session = $this->input->get('session_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $active_session =$jwtData['active_session'];


                $data = array();
                if ($data['student'] = $this->Attendace_model->searchAttendenceClassSection($branchID, $date, $section_id, $class_id,$active_session)) {
                    $data['sunday'] = weekdaysoff($date, $branchID);
                    $data['holiday'] = $this->Attendace_model->holidayForErp($date, $session, $branchID);
                    http_response_code('200');
                    $arr = $data;
                } else {
                    $arr = array();
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function addattendencebyBranch()
    {
        //echo 1111; exit;
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $attendance_date = $params['date'];
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                    $remark = 'by branch';
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $remark = 'by teacher';
                }
                $title = "Attendence Notification";
                $path = "attendance";
                $server_key = '';
                $all_assigned = false;
                $return_arr = array();
                foreach ($params['attendenceData'] as $val) {
                    $student_session = $this->Attendace_model->studentsessiondetails($val['student_session_id'], $branchID);
                    $first_name = $student_session[0]['firstname'];
                    $last_name = $student_session[0]['lastname'];
                    $guardian_phone = $student_session[0]['guardian_phone'];
                    $student_name =  $first_name . ' ' . $last_name;
                    $current_data_time = date("d-m-Y h:i:sa");
                    if ($val['attendence_type_id'] == "") {
                        $attendance_id = 1;
                    } else {
                        $attendance_id = $val['attendence_type_id'];
                    }
                    //foreach($student_session as $student_sessions){
                    $section_id = $student_session[0]['section_id'];
                    $class_id = $student_session[0]['class_id'];
                    $data = array(
                        'student_session_id' => $val['student_session_id'],
                        'staf_id' => $staffID,
                        'sectons' => $section_id,
                        'classs' => $class_id,
                        'date' => $attendance_date,
                        'intime' => date('H:i:s'),
                        'attendence_type_id' => $attendance_id,
                        'is_active' => 'yes',
                        'remark' => $remark,
                        'fk_branchID' => $branchID,
                    );
                    array_push($return_arr, $data);
                    //print_r($data);exit;
                    if ($this->Attendace_model->studentAttendenceStatusupdate($data, $branchID)) {

                        if ($attendance_id == '1') {
                            $message_body = "Dear Parent your child  $student_name has reached at $current_data_time Regards Principal )";
                        } elseif ($attendance_id == '4') {
                            $message_body = "Dear parents your child $student_name has left at $current_data_time Regards Principal ";
                        }
                        $token = $student_session[0]['device_token'];
                        //echo $token;
                        if ($token != '') {
                            $notification = pushnotification($title, $message_body, $token, $path, $branchID);
                        }
                        $notification_data = array(
                            "student_id" => $student_session[0]['student_id'],
                            "fk_branchID" => $branchID,
                            "type" => 'student',
                            "message" => $message_body,
                            "title" => $title
                        );
                        $notificationID = $this->Common_model->data_insert('notification_table', $notification_data);
                        $all_assigned = true;
                    } else {
                        $all_assigned = false;
                    }
                    //}
                }
                if ($all_assigned) {
                    $arr = array('Status' => "Success", 'data' => [$return_arr], "msg" => "Student attendence added");
                } else {
                    $arr = array('Status' => "Failed", "msg" => "!ohh someting went wrong Please Try Again..");
                }
                http_response_code('200');
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function studentattendenceDetails()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params = json_decode(file_get_contents('php://input'), true);
            $student_ID    = $params['student_id'];
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }

                if ($data = $this->Attendace_model->studentAttendenceDetails($student_ID)) {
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
    public function subjectwiseAttendence()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            //$params = $this->input->post();
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $params   = json_decode(file_get_contents('php://input'), true);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if (!empty($params)) {
                    $subject_id = $params['subject_id'];
                    $all_assigned = false;
                    foreach ($params['attendence'] as $key => $val) {
                        $data = array(
                            'fk_class_subject' => $subject_id,
                            'attendance_type_id' => $val['attendance_type_id'],
                            'date' => $params['date'],
                            'student_id' => $val['student_id'],
                            'staff_id' => $staffID,
                        );
                        if ($this->Attendace_model->studentSubjectAttendenceStatusupdate($data, $branchID)) {
                            $all_assigned = true;
                        } else {
                            $all_assigned = false;
                        }
                    }
                    if ($all_assigned) {
                        $arr = array('Status' => "Success", 'data' => [$params], "msg" => "Student attendence added");
                    } else {
                        $arr = array('Status' => "Failed", "msg" => "!ohh someting went wrong Please Try Again..");
                    }
                } else {
                    $arr = array('Status' => "Failed", "msg" => "!ohh someting went wrong Please Try Again..");
                }

                http_response_code('200');
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function getStududentMonthlyByIdforApp()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $session = $this->input->get('session');
                $year = $this->input->get('year');
                $month = $this->input->get('month');
                $student_id = $this->input->get('id');
                $monthName = date("M", mktime(0, 0, 0, $month, 10));
                $data['monthName'] = $monthName;
                $data['yearValue'] = $year;
                $base = date("$year-$month");
                $curDateMonth = date("Y-m");
                $data['monthly_holiday'] = $this->Attendace_model->getmonthlyHoliday($branchID, $session, $year, $month);
                $days = range(1,  date('t', strtotime($base)));
                $list = array_map(function ($day) use ($base) {
                    return $base . '-' . str_pad((string) $day, 2, "0", STR_PAD_LEFT);
                }, $days);
                $totalDaysMonth = cal_days_in_month(CAL_GREGORIAN, 10, 2023);
                $data['dateSun'] = $this->Attendace_model->getSunday($year . -$month . '-01', $year . -$month . -$totalDaysMonth, 0);
                if ($student_data = $this->Attendace_model->studentData($student_id)) {
                    $data['info'] = $student_data[0];
                    $totalDataArray = array();
                    foreach ($list as $datekey => $val) {
                        if ($result = $this->Attendace_model->searchAttendanceByMonth($batchID = null, null, null, $val, $branchID, $student_data[0]['student_session_id'])) {
                            $totalDataArray[] = $result[0];
                        } else {
                            $totalDataArray[] = array('attendence_type_id' => '', 'attendance_date' => $val, 'Student_id' => $student_data[0]['studentId'], 'intime' => '', 'outtime' => '');
                        }
                    }
                    $data['info']['totalPresent'] = $this->Attendace_model->getTotalPresentAbsent($month, $year, $branchID, $student_data[0]['student_session_id'], 1);
                    $data['info']['totalAbsent'] = $this->Attendace_model->getTotalPresentAbsent($month, $year, $branchID, $student_data[0]['student_session_id'], 4);
                    $data['info']['totalLate'] = $this->Attendace_model->getTotalPresentAbsent($month, $year, $branchID, $student_data[0]['student_session_id'], 3);
                    $data['resultlist'] = $totalDataArray;
                    $arr = array('Status' => "Success", "data" => $data);
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", "data" => [], "message" => "No Data Found");
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function emergency_leave()
    {
         $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $attedance_id= $params['id'];
            $message= $params['message'];
            $outtime= $params['outtime'];
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $data= array(
                    'remark'=>$message,
                    'outtime'=>$outtime,
                    'status'=>'EL'
                );
                if($this->Common_model->data_update('student_attendences',$data,array('id'=>$attedance_id)))
                {
                    $arr = array('Status' => "Success");

                }else{
                   $arr = array('Status' => "failed");

                }
                 echo json_encode($arr);

              }catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }

    }
}
