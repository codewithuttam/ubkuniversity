<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require_once APPPATH . '/libraries/CreatorJwt.php';

class StudentAttendace extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('StudentAppModel');
        $this->load->model('AttendaceModel');
        $this->load->model('CommonModel');
        $this->load->model('BranchModel');
        $this->load->helper('notification_helper');
        $this->load->helper('Main_helper');
    }
    public function index()
    {
        $this->validateRequest('POST');
        try {
            $this->getJwtData();
            $params = $this->getJsonBody();
            if (empty($params['student_Session_id']) || empty($params['month_year'])) {
                echo json_encode(array('Status' => 'Failed', 'msg' => REQUIRED_FIELD, 'data' => []));
            }
            $student_Session_id = $params['student_Session_id'];
            $month_year = $params['month_year'];
            $time = strtotime($month_year);
            if ($time === false) {
                echo json_encode(array('Status' => 'Failed', 'msg' => 'Invalid month', 'data' => []));
            }
            $month = date("m", $time);
            $year = date("Y", $time);
            $attendace_data = $this->AttendaceModel->get_studenetAttendace($student_Session_id, $year . '-' . $month);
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
        }
    }

    public function studentlistforBranchbyClass()
    {
        $this->validateRequest('GET');

        $header = $this->input->request_headers();
        try {
            $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
            $branchID = $jwtData['branchID'];
            $active_session = $jwtData['active_session'];
            $section_id = $this->input->get('sID');
            $class_id = $this->input->get('cID');
            $date = $this->input->get('date');
            $session = $jwtData['active_session'];
            if (empty($section_id) || empty($class_id) || empty($date) || empty($session)) {
                echo json_encode(array('Status' => 'Failed', 'msg' => REQUIRED_FIELD, 'data' => []));
                die;
            }

            $data = array();
            if ($data['student'] = $this->AttendaceModel->searchAttendenceClassSection($branchID, $date, $section_id, $class_id, $active_session)) {
                $data['sunday'] = weekdaysoff($date, $branchID);
                $data['holiday'] = $this->AttendaceModel->holidayForErp($date, $session, $branchID);
                http_response_code('200');
                $arr = $data;
            } else {
                $arr = array();
            }
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
        echo json_encode($arr);
    }

    public function studentlistforBranchbyEcNo()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $active_session = $jwtData['active_session'];
            $ec_no = trim((string) $this->input->get('ec_no'));
            $date = $this->input->get('date');
            if ($ec_no === '' || empty($date) || empty($active_session)) {
                echo json_encode(array('Status' => 'Failed', 'msg' => REQUIRED_FIELD, 'data' => []));
                return;
            }

            $data = array();
            if ($data['student'] = $this->AttendaceModel->searchAttendenceByEcNo($branchID, $date, $ec_no, $active_session)) {
                $data['sunday'] = weekdaysoff($date, $branchID);
                $data['holiday'] = $this->AttendaceModel->holidayForErp($date, $active_session, $branchID);
                http_response_code('200');
                $arr = $data;
            } else {
                $arr = array();
            }
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
        echo json_encode($arr);
    }
      public function addattendencebyBranch()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $staffID = '';
                $branchID = $jwtData['ID'];
                $remark = 'by branch';
            } else {
                $staffID = $jwtData['ID'];
                $remark = 'by teacher';
            }
            if (empty($params['attendenceData'])) {
                $this->response(400,  REQUIRED_FIELD, []);
            }
            $attendance_date = $params['date'];
            $attendanceTimestamp = strtotime($attendance_date);
            $branchName = $this->BranchModel->getBranchDetails($branchID);
            $branchName = $branchName[0]['branch_name'];

            if (date('Y-m-d', $attendanceTimestamp) > date('Y-m-d')) {
                $this->response(400,  'Future date attendance is not allowed', []);
            }
            $activeSession = $jwtData['active_session'] ?? ($params['session_id'] ?? null);
            if (weekdaysoff($attendance_date, $branchID) || $this->AttendaceModel->holidayForErp($attendance_date, $activeSession, $branchID)) {
                echo json_encode(array('Status' => 'Failed', 'msg' => 'Holiday attendance is not allowed', 'data' => []));
            }
            $title = "Attendance Notification";
            $path = "attendance";
            $all_assigned = false;
            $return_arr = array();
            foreach ($params['attendenceData'] as $val) {
                if (empty($val['student_session_id'])) {
                    echo json_encode(array('Status' => 'Failed', 'msg' => REQUIRED_FIELD, 'data' => []));
                }
                $student_session = $this->AttendaceModel->studentsessiondetails($val['student_session_id'], $branchID);
                if (empty($student_session)) {
                    echo json_encode(array('Status' => 'Failed', 'msg' => REQUIRED_FIELD, 'data' => []));
                }
                $first_name = $student_session[0]['firstname'];
                $last_name = $student_session[0]['lastname'];
                $student_name =  $first_name . ' ' . $last_name;
                $current_data_time = date("d-m-Y h:i:sa");
                if ($val['attendence_type_id'] == "") {
                    $attendance_id = 1;
                } else {
                    $attendance_id = $val['attendence_type_id'];
                }
                if (!in_array((string) $attendance_id, ['1', '2', '3', '4', 'EL'], true)) {
                    echo json_encode(array('Status' => 'Failed', 'msg' => 'Invalid attendance status', 'data' => []));
                    return;
                }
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
                if ($this->AttendaceModel->studentAttendenceStatusupdate($data, $branchID)) {

                    if ($attendance_id == '1') {
                        $message_body = "Dear Parents, Your child  $student_name has attended today on $current_data_time Regards, $branchName";
                    } elseif ($attendance_id == '4') {
                        $message_body = "This is to inform you that your child, $student_name, was marked absent from school today, $attendance_date
                                       If your child was absent due to illness or any other valid reason, kindly inform the school and submit the necessary leave application, if applicable.
                                       Regards, $branchName";
                    }
                    $token = $student_session[0]['device_token'];
                    if ($token != '') {
                        pushnotification($title, $message_body, $token, $path, $branchID);
                    }
                    $notification_data = array(
                        "student_id" => $student_session[0]['student_id'],
                        "fk_branchID" => $branchID,
                        "type" => 'student',
                        "message" => $message_body,
                        "title" => $title
                    );
                    $this->CommonModel->data_insert('notification_table', $notification_data);
                    $all_assigned = true;
                } else {
                    $all_assigned = false;
                }
            }
            if ($all_assigned) {
                $arr = array('Status' => "Success", 'data' => [$return_arr], "msg" => "Student attendence added");
            } else {
                $arr = array('Status' => "Failed", "msg" => PLEASE_TRY_AGAIN);
            }
            http_response_code('200');
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }

    // public function addattendencebyBranch()
    // {
    //     $params = $this->validateRequest('POST');
    //     try {
    //         $jwtData = $this->getJwtData();
    //         if ($jwtData['role'] == 'school') {
    //             $staffID = '';
    //             $branchID = $jwtData['ID'];
    //             $remark = 'by branch';
    //         } else {
    //             $staffID = $jwtData['ID'];
    //             $branchID = $jwtData['branchID'];
    //             $remark = 'by teacher';
    //         }
    //         if (empty($params['attendenceData'])) {
    //             $this->response(400,  REQUIRED_FIELD, []);
    //         }
    //         $attendance_date = $params['date'];
    //         $attendanceTimestamp = strtotime($attendance_date);
    //         $branchName = $this->BranchModel->getBranchDetails($branchID);
    //         $branchName = $branchName[0]['branch_name'];
    //         // "school" for schools (text unchanged), "college" for colleges.
    //         $this->load->helper('institution');
    //         $institutionWord = strtolower(institution_term((int) $branchID, 'institution'));

    //         if (date('Y-m-d', $attendanceTimestamp) > date('Y-m-d')) {
    //             $this->response(400,  'Future date attendance is not allowed', []);
    //         }
    //         $activeSession = $jwtData['active_session'] ?? ($params['session_id'] ?? null);
    //         if (weekdaysoff($attendance_date, $branchID) || $this->AttendaceModel->holidayForErp($attendance_date, $activeSession, $branchID)) {
    //             echo json_encode(array('Status' => 'Failed', 'msg' => 'Holiday attendance is not allowed', 'data' => []));
    //         }
    //         $title = "Attendance Notification";
    //         $path = "attendance";
    //         $all_assigned = false;
    //         $return_arr = array();
    //         $pushNotifications = array();
    //         $whatsAppMessages = array();
    //         foreach ($params['attendenceData'] as $val) {
    //             if (empty($val['student_session_id'])) {
    //                 echo json_encode(array('Status' => 'Failed', 'msg' => REQUIRED_FIELD, 'data' => []));
    //             }
    //             $student_session = $this->AttendaceModel->studentsessiondetails($val['student_session_id'], $branchID);
    //             if (empty($student_session)) {
    //                 echo json_encode(array('Status' => 'Failed', 'msg' => REQUIRED_FIELD, 'data' => []));
    //             }
    //             $first_name = $student_session[0]['firstname'];
    //             $last_name = $student_session[0]['lastname'];
    //             $student_name =  $first_name . ' ' . $last_name;
    //             $current_data_time = date("d-m-Y h:i:sa");
    //             if ($val['attendence_type_id'] == "") {
    //                 $attendance_id = 1;
    //             } else {
    //                 $attendance_id = $val['attendence_type_id'];
    //             }
    //             if (!in_array((string) $attendance_id, ['1', '2', '3', '4', 'EL'], true)) {
    //                 $this->queueAttendancePushes((int) $branchID, $pushNotifications, (string) $staffID);
    //                 $this->queueAttendanceWhatsApp((int) $branchID, $whatsAppMessages, (string) $staffID);
    //                 echo json_encode(array('Status' => 'Failed', 'msg' => 'Invalid attendance status', 'data' => []));
    //                 return;
    //             }
    //             $section_id = $student_session[0]['section_id'];
    //             $class_id = $student_session[0]['class_id'];
    //             $data = array(
    //                 'student_session_id' => $val['student_session_id'],
    //                 'staf_id' => $staffID,
    //                 'sectons' => $section_id,
    //                 'classs' => $class_id,
    //                 'date' => $attendance_date,
    //                 'intime' => date('H:i:s'),
    //                 'attendence_type_id' => $attendance_id,
    //                 'is_active' => 'yes',
    //                 'remark' => $remark,
    //                 'fk_branchID' => $branchID,
    //             );
    //             array_push($return_arr, $data);
    //             if ($this->AttendaceModel->studentAttendenceStatusupdate($data, $branchID)) {

    //                 if ($attendance_id == '1') {
    //                     $message_body = "Dear Parents, Your child  $student_name has attended today on $current_data_time Regards, $branchName";
    //                 } elseif ($attendance_id == '4') {
    //                     $message_body = "This is to inform you that your child, $student_name, was marked absent from {$institutionWord} today, $attendance_date
    //                                    If your child was absent due to illness or any other valid reason, kindly inform the {$institutionWord} and submit the necessary leave application, if applicable.
    //                                    Regards, $branchName";
    //                 }
    //                 if ($attendance_id == '1' || $attendance_id == '4') {
    //                     $whatsAppMessages[$attendance_id == '1' ? 'attendance_present' : 'attendance_absent'][] = array(
    //                         'title' => $title,
    //                         'message' => (string) $message_body,
    //                         'audience' => array('type' => 'student_ids', 'ids' => array((int) $student_session[0]['student_id'])),
    //                     );
    //                 }
    //                 $token = $student_session[0]['device_token'];
    //                 if ($token != '') {
    //                     $pushNotifications[] = array(
    //                         'title' => $title,
    //                         'message' => (string) $message_body,
    //                         'path' => $path,
    //                         'audience' => array('type' => 'tokens', 'tokens' => array((string) $token)),
    //                     );
    //                 }
    //                 $notification_data = array(
    //                     "student_id" => $student_session[0]['student_id'],
    //                     "fk_branchID" => $branchID,
    //                     "type" => 'student',
    //                     "message" => $message_body,
    //                     "title" => $title
    //                 );
    //                 $this->CommonModel->data_insert('notification_table', $notification_data);
    //                 $all_assigned = true;
    //             } else {
    //                 $all_assigned = false;
    //             }
    //         }
    //         $this->queueAttendancePushes((int) $branchID, $pushNotifications, (string) $staffID);
    //         $this->queueAttendanceWhatsApp((int) $branchID, $whatsAppMessages, (string) $staffID);
    //         if ($all_assigned) {
    //             $arr = array('Status' => "Success", 'data' => [$return_arr], "msg" => "Student attendence added");
    //         } else {
    //             $arr = array('Status' => "Failed", "msg" => PLEASE_TRY_AGAIN);
    //         }
    //         http_response_code('200');
    //         echo json_encode($arr);
    //     } catch (Exception $e) {
    //         http_response_code('401');
    //         echo json_encode(array("status" => false, "message" => $e->getMessage()));
    //     }
    // }

    public function studentattendenceDetails()
    {
        $this->validateRequest('POST');
        try {
            $this->getJwtData();
            $params = $this->getJsonBody();
            if (empty($params['student_id'])) {
                echo json_encode(array('Status' => 'Failed', 'data' => [], 'msg' => REQUIRED_FIELD));
                return;
            }
            $student_ID    = $params['student_id'];
            if ($data = $this->AttendaceModel->studentAttendenceDetails($student_ID)) {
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
            return;
        }
        echo json_encode($arr);
    }
    public function subjectwiseAttendence()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $params = $this->getJsonBody();
            if ($jwtData['role'] == 'school') {
                $staffID = '';
                $branchID = $jwtData['ID'];
            } else {
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
            }
            if (!empty($params)) {
                if (empty($params['subject_id']) || empty($params['date']) || empty($params['attendence']) || !is_array($params['attendence'])) {
                    echo json_encode(array('Status' => 'Failed', 'msg' => REQUIRED_FIELD, 'data' => []));
                    die();
                }
                $subject_id = $params['subject_id'];
                $all_assigned = false;
                foreach ($params['attendence'] as  $val) {
                    if (empty($val['student_id']) || empty($val['attendance_type_id'])) {
                        echo json_encode(array('Status' => 'Failed', 'msg' => 'Invalid student id', 'data' => []));
                        return;
                    }
                    $data = array(
                        'fk_class_subject' => $subject_id,
                        'attendance_type_id' => $val['attendance_type_id'],
                        'date' => $params['date'],
                        'student_id' => $val['student_id'],
                        'staff_id' => $staffID,
                    );
                    if ($this->AttendaceModel->studentSubjectAttendenceStatusupdate($data, $branchID)) {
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
        }
    }

    public function getStududentMonthlyByIdforApp()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $session = $this->input->get('session');
                $year = $this->input->get('year');
                $month = $this->input->get('month');
                $student_id = $this->input->get('id');
                if (empty($session) || empty($year) || empty($month) || empty($student_id)) {
                    echo json_encode(array('Status' => 'failed', 'data' => [], 'message' => REQUIRED_FIELD));
                    return;
                }
                if (!is_numeric($month) || (int) $month < 1 || (int) $month > 12) {
                    echo json_encode(array('Status' => 'failed', 'data' => [], 'message' => 'Invalid month'));
                    return;
                }
                if (!is_numeric($year) || strlen((string) $year) !== 4) {
                    echo json_encode(array('Status' => 'failed', 'data' => [], 'message' => 'Invalid year'));
                    return;
                }
                $monthName = date("M", mktime(0, 0, 0, $month, 10));
                $data['monthName'] = $monthName;
                $data['yearValue'] = $year;
                $base = date("$year-$month");
                $curDateMonth = date("Y-m");
                $data['monthly_holiday'] = $this->AttendaceModel->getmonthlyHoliday($branchID, $session, $year, $month);
                $days = range(1,  date('t', strtotime($base)));
                $list = array_map(function ($day) use ($base) {
                    return $base . '-' . str_pad((string) $day, 2, "0", STR_PAD_LEFT);
                }, $days);
                $totalDaysMonth = cal_days_in_month(CAL_GREGORIAN, 10, 2023);
                $data['dateSun'] = $this->AttendaceModel->getSunday($year . -$month . '-01', $year . -$month . -$totalDaysMonth, 0);
                if ($student_data = $this->AttendaceModel->studentData($student_id)) {
                    $data['info'] = $student_data[0];
                    $totalDataArray = array();
                    foreach ($list as  $val) {
                        if ($result = $this->AttendaceModel->searchAttendanceByMonth(null, null, $val, $branchID, $student_data[0]['student_session_id'])) {
                            $totalDataArray[] = $result[0];
                        } else {
                            $totalDataArray[] = array('attendence_type_id' => '', 'attendance_date' => $val, 'Student_id' => $student_data[0]['studentId'], 'intime' => '', 'outtime' => '');
                        }
                    }
                    $data['info']['totalPresent'] = $this->AttendaceModel->getTotalPresentAbsent($month, $year, $branchID, $student_data[0]['student_session_id'], 1);
                    $data['info']['totalAbsent'] = $this->AttendaceModel->getTotalPresentAbsent($month, $year, $branchID, $student_data[0]['student_session_id'], 4);
                    $data['info']['totalLate'] = $this->AttendaceModel->getTotalPresentAbsent($month, $year, $branchID, $student_data[0]['student_session_id'], 3);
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
            }
        }
    }
    public function emergency_leave()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = $this->getJsonBody();
            if (empty($params['id']) || empty($params['message']) || empty($params['outtime'])) {
                echo json_encode(array('Status' => 'failed', 'msg' => REQUIRED_FIELD));
                return;
            }
            $attedance_id = $params['id'];
            $message = $params['message'];
            $outtime = $params['outtime'];
            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['Authorization']);
                $data = array(
                    'remark' => $message,
                    'outtime' => $outtime,
                    'status' => 'EL'
                );
                if ($this->CommonModel->data_update('student_attendences', $data, array('id' => $attedance_id))) {
                    $arr = array('Status' => "Success");
                } else {
                    $arr = array('Status' => "failed");
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
            }
        }
    }

    /**
     * Queues the per-student attendance pushes collected by the attendance
     * save loop as one notification.push job (one queue message per student).
     */
    private function queueAttendancePushes(int $branchID, array $notifications, string $createdBy): void
    {
        if (empty($notifications)) {
            return;
        }
        $this->load->library('PushNotificationQueue');
        $this->pushnotificationqueue->dispatchMany($branchID, $notifications, array('module' => 'student_attendance'), $createdBy);
    }

    /**
     * Queues the per-student attendance WhatsApp messages, grouped by event
     * (attendance_present / attendance_absent) so each can be switched off
     * separately in config whatsapp_disabled_events.
     *
     * @param array<string,array<int,array<string,mixed>>> $messagesByEvent
     */
    private function queueAttendanceWhatsApp(int $branchID, array $messagesByEvent, string $createdBy): void
    {
        if (empty($messagesByEvent)) {
            return;
        }
        $this->load->library('WhatsAppNotificationQueue');
        foreach ($messagesByEvent as $event => $messages) {
            $this->whatsappnotificationqueue->dispatchMany($branchID, (string) $event, $messages, array('module' => 'student_attendance'), $createdBy);
        }
    }
}
