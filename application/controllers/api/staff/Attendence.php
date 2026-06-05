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

    public function getStaffDropDownByRoleId()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $role_id = $this->input->get('role_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['branchID'];
                if ($section_details = $this->StaffModel->getDropdownByRole(array('fk_branchID' => $branchID, 'fk_roleid' => $role_id, 'status' => 'Active'))) {
                    $arr = $section_details;
                } else {
                    $arr = array();
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function stafflistforAttendenceForMultipleShift()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $role = $this->input->get('role');
            $date = $this->input->get('date');
            $shift_id = $this->input->get('shift_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['ID'];
                $session = $jwtData['active_session'];
                $this->AttendaceModel->getTotalRowsofstaff($branchID, $role);
                $header = $this->input->request_headers();
                if ($data['staff'] = $this->AttendaceModel->searchStaffAttendencebyRoleForMultiShift($branchID, $date, $role, $shift_id)) {
                    $data['sunday'] = weekdaysoff($date, $branchID);
                    $data['holiday'] = $this->AttendaceModel->holidayForErp($date, $session, $branchID);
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
      //  echo 1111; exit;
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $role = $this->input->get('role');
            $date = $this->input->get('date');
          
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['ID'];
                $session = $jwtData['active_session'];
                $header = $this->input->request_headers();
                if ($data['staff'] = $this->AttendaceModel->searchStaffAttendencebyRole($branchID, $date, $role)) {
                    $data['sunday'] = weekdaysoff($date, $branchID);
                    $data['holiday'] = $this->AttendaceModel->holidayForErp($date, $session, $branchID);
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
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                    $remark = 'by branch';
                } else {
                    $branchID = $jwtData['branchID'];
                    $remark = 'by staff';
                }
                $all_assigned = false;
                foreach ($params as $val) {
                    $data = array(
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
                    if ($this->AttendaceModel->staffAttendenceStatusupdate($data, $branchID)) {
                        $all_assigned = true;
                    } else {
                        $all_assigned = false;
                    }
                }
                if ($all_assigned) {
                    $arr = array('Status' => "Success", "msg" => "Staff attendence added");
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

    public function addattendencetoStaffbyBranchForMultiShift()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                    $remark = 'by branch';
                } else {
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
                    if ($this->AttendaceModel->staffAttendenceStatusupdateForMultiShift($data, $branchID)) {
                        $all_assigned = true;
                    } else {
                        $all_assigned = false;
                    }
                }
                if ($all_assigned) {
                    $arr = array('Status' => "Success", "msg" => "Staff attendence added");
                } else {
                    $arr = array('Status' => "Failed", "msg" => "!ohh someting went wrong Please Try Again..");
                }
                http_response_code('200');
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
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
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $params   = $params = $this->input->post();
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if (!empty($params['topic_timetable_id']) || !empty($params['staff_id']) || !empty($params['date']) || !empty($params['attendence_type_id'])) {
                    $data = array(
                        'topic_timetable_id' => $params['topic_timetable_id'],
                        'staff_id' => $params['staff_id'],
                        'date' => $params['date'],
                        'attendence_type_id' => $params['attendence_type_id'],
                        'in_time' => $params['in_time'],
                        'out_time' => $params['out_time']
                    );
                    if ($this->AttendaceModel->addAttendenceforTopic($data, $branchID, $params['status'])) {
                        $arr = array('Status' => "Success", 'data' => [$params], "msg" => "Student attendence added");
                    } else {
                        $arr = array('Status' => "Failed", "msg" => "!ohh someting went wrong Please Try Again..");
                    }
                } else {
                    $arr = array('Status' => "Failed", "msg" => "Please enter all required field");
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
    public function dailyAttendanceMultipleShift()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $attendance_date = $this->input->get('attendance_date');
                $employees = [];
                $office_shifts = [];
                if ($holiday = checkHolidays($branchID, $attendance_date)) {
                    $data['holidays'] = $holiday;
                    $data['isholidays'] = true;
                } else {
                    $data['isholidays'] = false;
                    $data['weekdaysoff'] = weekdaysoff($attendance_date, $branchID);
                    if ($employees = $this->StaffModel->stafflistattendance($branchID)) {
                        foreach ($employees as $key => $employee) {
                            if ($stff_attendance = $this->AttendaceModel->staffAttendanceMultipleShift($branchID, $attendance_date, $employee['id'])) {
                                foreach ($stff_attendance as $k => $staff_attend) {
                                    $late_time = '';
                                    if ($stff_attendance[$k]['staff_attendance_type_id'] == 1) {
                                        $checkintime = $stff_attendance[$k]['intime'];
                                        $checkouttime = $stff_attendance[$k]['outtime'];
                                        $attendance = 'Present';
                                        if ($checkintime != '') {
                                            $check_in = get_timeHour($checkintime);

                                            $shift_start_to = !empty($stff_attendance[$k]['shift_start_to']) ? $stff_attendance[$k]['shift_start_to'] : $stff_attendance[$k]['start_time'];

                                            $generalSettinginTime = change_time_format($shift_start_to);
                                            $check_in_data = get_timeDiffrence($attendance_date . ' ' . $check_in, $attendance_date . ' ' . $generalSettinginTime, 0);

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
                                if ($employee_leaveCheck = checkEmployeeLeave($branchID, $attendance_date, $employee['id'])) {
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
                $arr = array('Status' => "Success", 'data' => $employees, "holiday" => $data, 'shifts' => $office_shifts);
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function dailyAttendance()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }

                $generalsetting = $this->StaffModel->getInoutsetting($branchID);
                $attendance_date = $this->input->get('attendance_date');
                if ($holiday = checkHolidays($branchID, $attendance_date)) {
                    $data['holidays'] = $holiday;
                    $data['isholidays'] = "true";
                } else {
                    $data['isholidays'] = "false";
                    $data['weekdaysoff'] = weekdaysoff($attendance_date, $branchID);
                    if ($employees = $this->StaffModel->stafflistattendance($branchID)) {
                        foreach ($employees as $key => $employee) {
                            if ($stff_attendance = $this->AttendaceModel->staffAttendence($branchID, $attendance_date, $employee['id'])) {
                                if ($stff_attendance[0]['staff_attendance_type_id'] == 1) {
                                    $checkintime = $stff_attendance[0]['intime'];
                                    $employees[$key]['attendance'] = 'Present';
                                    if ($checkintime != '') {
                                        $check_in = get_timeHour($checkintime);
                                        $generalSettinginTime = change_time_format($generalsetting[0]['in_to']);
                                        $check_in_data = get_timeDiffrence($attendance_date . ' ' . $check_in, $attendance_date . ' ' . $generalSettinginTime, 0);

                                        if ($check_in_data['badge'] == 'Good') {
                                            $employees[$key]['attendance_status'] = 'Good';
                                        } else {
                                            $employees[$key]['attendance_status'] = 'late';
                                            $employees[$key]['late_time'] = $check_in_data['badge'];
                                        }
                                    } else {
                                        $employees[$key]['attendance_status'] = 'Good';
                                    }
                                } else {
                                    $employees[$key]['attendance'] = 'Absent';
                                }

                                $employees[$key]['attendance_data'] = $stff_attendance;
                            } else {
                                if ($employee_leaveCheck = checkEmployeeLeave($branchID, $attendance_date, $employee['id'])) {
                                    $employees[$key]['leavestatus'] = "true";
                                    $employees[$key]['leave'] = $employee_leaveCheck;
                                } else {
                                    $employees[$key]['attendance'] = 'Absent';
                                }
                            }
                        }
                    }
                }
                $arr = array('Status' => "Success", 'data' => $employees, "holiday" => $data);
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function staffMenualAttendance()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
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
                $params   = json_decode(file_get_contents('php://input'), true);
                $staffID = $this->input->post('staffID');
                $shift_id = $this->input->post('shift_id');
                $attendance_date =   $this->input->post('attendance_date');
                $intime =  $this->input->post('intime');
                $outime =  $this->input->post('outime');
                $attendance_data = array(
                    'date' => $attendance_date,
                    'fk_branchID' => $branchID,
                    'staff_id' => $staffID,
                    'shift_id' => $shift_id,
                    'staff_attendance_type_id' => 1,
                    'intime' => $intime,
                    'outtime' => $outime
                );
                if ($this->AttendaceModel->staffMenualAttendance($attendance_data)) {
                    $arr = array('Status' => "Success");
                } else {
                    $arr = array('Status' => "Failed", "msg" => "!ohh something went wrong");
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
}
