<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require_once APPPATH . '/libraries/CreatorJwt.php';
class AttendenceReport extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('AttendaceModel');
        $this->load->model('StudentModel');
        $this->load->model('CommonModel');
        $this->load->model('StaffModel');
        $this->load->helper('Main_helper');
    }
    public function studentmonthlyAttendencebyclass()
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
                $arr = array(
                    'Status' => NO_DATA_FOUND,
                    'data' => [],
                );
                $class_id = $this->input->get('class_id');
                $section_id = $this->input->get('section_id');
                $session = $this->input->get('session');
                $student_data = $this->AttendaceModel->getStudentByClassSection($class_id, $section_id, $branchID, $session);
                if (!empty($student_data)) {
                    $startDate = $this->input->get('startDate');
                    $endDate = $this->input->get('endDate');
                    $year = $this->input->get('year');
                    $month = $this->input->get('month');
                    $startDate = date("Y-m-d", strtotime("$year-$month-01"));
                    $endDate = date("Y-m-t", strtotime("$year-$month-01"));
                    $monthName = date("M", mktime(0, 0, 0, $month, 10));
                    $data['monthName'] = $monthName;
                    $data['yearValue'] = $year;
                    $totalDaysMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
                    $data['dateSun'] = weekDayOff($branchID, $year . -$month . '-01', $year . -$month . -$totalDaysMonth);
                    $data['totalPresent'] = $this->AttendaceModel->getTotalPresentAbsentforMonthlyreport($year . -$month . '-01', $year . -$month . -$totalDaysMonth, $branchID, null, 1);
                    $data['totalAbsent'] = $this->AttendaceModel->getTotalPresentAbsentforMonthlyreport($year . -$month . '-01', $year . -$month . -$totalDaysMonth, $branchID, null, 4);
                    $data['totalLate'] = $this->AttendaceModel->getTotalPresentAbsentforMonthlyreport($year . -$month . '-01', $year . -$month . -$totalDaysMonth, $branchID, null, 3);
                    $base = date("$year-$month");
                    $data['monthly_holiday'] = $this->AttendaceModel->getmonthlyHoliday($branchID, $session, $year . -$month . '-01', $year . -$month . -$totalDaysMonth);
                    $days = range(1, date('t', strtotime($base)));
                    $list = array_map(function ($day) use ($base) {
                        return $base . '-' . str_pad((string) $day, 2, "0", STR_PAD_LEFT);
                    }, $days);
                    $all_attendance = array();
                    $attendanceRecords = $this->AttendaceModel->searchAttendanceByMonthOptimized($section_id, $class_id, $startDate, $endDate, $branchID);
                    //normalizing the records, by date and student id
                    $attendanceData = [];
                    foreach ($attendanceRecords as $record) {
                        $studentId = $record['student_id'];
                        $date = $record['attendance_date'];
                        $attendanceData[$studentId][$date] = $record;
                    }
                        $all_attendance = [];
                        foreach ($student_data as $key => $student) {
                            $student_id = $student['student_id'];
                            $totalDataArray = [
                                'student_name' => $student['full_name'],
                                'student_id' => $student_id,
                                'roll_no' => $student['roll_no'],
                            ];

                            foreach ($list as $date) {
                                if (isset($attendanceData[$student_id][$date])) {
                                    $totalDataArray[$student_id . "_" . $key][] = $attendanceData[$student_id][$date];
                                } else {
                                    $totalDataArray[$student_id . "_" . $key][] = [
                                        'attendence_type_id' => '',
                                        'attendance_date' => $date,
                                        'Student_id' => $student_id,
                                        'intime' => '',
                                        'outtime' => ''
                                    ];
                                }
                            }

                            $all_attendance[] = $totalDataArray;
                        }
                        $data['totalDaysMonth'] = $totalDaysMonth;
                        $data['class_id'] = $class_id;
                        $data['section_id'] = $section_id;
                        $data['resultlist'] = $all_attendance;
                        $data['monthValue'] = $month;
                        $attendencetypes = $this->AttendaceModel->get();
                        $data['attendencetypeslist'] = $attendencetypes;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                        );
                        echo json_encode($arr);
                        exit;
                } else {
                    http_response_code('200');
                    $arr = array(
                        'Status' => NO_DATA_FOUND,
                        'data' => [],
                    );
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

    public function getStududentMonthlyById()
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
                $monthName = date("M", mktime(0, 0, 0, $month, 10));
                $data['monthName'] = $monthName;
                $data['yearValue'] = $year;
                $base = date("$year-$month");
                $data['monthly_holiday'] = $this->AttendaceModel->getmonthlyHoliday($branchID, $session, $year, $month);
                $days = range(1, date('t', strtotime($base)));
                $list = array_map(function ($day) use ($base) {
                    return $base . '-' . str_pad((string) $day, 2, "0", STR_PAD_LEFT);
                }, $days);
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
                exit;
            }
        }
    }

    public function studentyearlyAttendenceReport()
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
                $data[] = array();
                $class = $this->input->get('class_id');
                $section = $this->input->get('section_id');
                $session_id = $this->input->get('session_id');
                $data['class_id'] = $class;
                $data['section_id'] = $section;
                $data['classValue'] = $this->AttendaceModel->fetch_by_id($class, 'id', 'classes', $branchID);
                $data['sectionValue'] = $this->AttendaceModel->fetch_by_id($section, 'id', 'sections', $branchID);
                if (!$this->CommonModel->showalldata('academy_years', $session_id, $branchID)) {
                     $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                    echo json_encode($arr);
                    exit;
                }
                $holidays = $this->AttendaceModel->fetch_all_table($branchID, $session_id);
                $totalHoliday = array();
                foreach ($holidays as $holidayVal) {
                    $holidayId = $holidayVal['id'];
                    $holidayCount = $this->AttendaceModel->fetchHoliday($session_id, $holidayId, 'id', 'holidays', $branchID);
                    foreach ($holidayCount as $key => $totHoliday) {
                        $totalHolidayDays = $totHoliday['totaldays'];
                        if ($totalHolidayDays == 0) {
                            $totalHolidayDays = 1;
                            array_push($totalHoliday, $totalHolidayDays);
                        } else {
                            array_push($totalHoliday, $totalHolidayDays);
                        }
                    }
                }
                $data['totalSchoolHoliday'] = array_sum($totalHoliday);
                $allStudentAttendance = $this->AttendaceModel->allStudentData($class, $section, $branchID, $session_id);
                if (empty($allStudentAttendance)) {
                    $arr = array('Status' => "failed", 'data' => [], "msg" => "No student found");
                } else {
                    foreach ($allStudentAttendance as  $student) {
                        $studentId = $student['studentId'];
                        $array = array();
                        $array['studentId'] = $student['studentId'];
                        $array['roll_no'] = $student['roll_no'];
                        $array['full_name'] = $student['full_name'];

                        $singleStudentPresentData = $this->AttendaceModel->totalPresentData($studentId, $branchID);
                        $singleStudentAbsentData = $this->AttendaceModel->totalAbsentData($studentId, $branchID);
                        $array['singleStudentPresentData'] = $singleStudentPresentData;
                        $array['singleStudentAbsentData'] = $singleStudentAbsentData;

                        $new_array[] = $array;
                    }
                    $resultlist = $new_array;

                    $data['resultlist'] = $resultlist;
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                    );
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
    public function yearlyAttendenceReportbyStuID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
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

                $data = array();
                $session_id = $this->input->get('session_id');
                $student_id = $this->input->get('student_id');

                $sessionDates = $this->CommonModel->showalldata('academy_years', $session_id, $branchID);
                if (!empty($sessionDates)) {
                    $start_date = $sessionDates[0]['start_date'];
                    $end_date = $sessionDates[0]['end_date'];
                    $data = $this->AttendaceModel->totalAttendenceByMonth($student_id, $branchID, $start_date, $end_date, $session_id);
                    $holiday = $this->AttendaceModel->totalholidayofMonths($branchID, $session_id, $start_date, $end_date);
                    $mergeDataCallback = function ($dataItem) use ($holiday) {
                        $matchingHoliday = array_filter($holiday, function ($holidayItem) use ($dataItem) {
                            return $holidayItem['month'] === $dataItem['month'];
                        });

                        if (!empty($matchingHoliday)) {
                            $mergedDataItem = array_merge($dataItem, reset($matchingHoliday));
                        } else {
                            $mergedDataItem = $dataItem;
                        }
                        return $mergedDataItem;
                    };
                    $mergedData['details'] = array_map($mergeDataCallback, $data);
                    $mergedData['total'] = $this->AttendaceModel->totalPresentDataofstudent($student_id, $branchID, $start_date, $end_date, $session_id);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                    echo json_encode($arr);
                    exit;
                }

                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $mergedData,
                );
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }

    public function getStaffMonthlyById()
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
                $staff_id = $this->input->get('id');
                $monthName = date("M", mktime(0, 0, 0, $month, 10));
                $data['monthName'] = $monthName;
                $data['yearValue'] = $year;
                $base = date("$year-$month");
                $data['monthly_holiday'] = $this->AttendaceModel->getmonthlyHoliday($branchID, $session, $year, $month);
                $days = range(1, date('t', strtotime($base)));
                $list = array_map(function ($day) use ($base) {
                    return $base . '-' . str_pad((string) $day, 2, "0", STR_PAD_LEFT);
                }, $days);
                $totalDaysMonth = cal_days_in_month(CAL_GREGORIAN, 10, 2023);
                $data['dateSun'] = $this->AttendaceModel->getSunday($year . -$month . '-01', $year . -$month . -$totalDaysMonth, 0);
                if ($staff_data = $this->StaffModel->getStaffDataById($staff_id, $branchID)) {
                    $data['info'] = $staff_data[0];
                    $totalDataArray[] = array('staff_name' => $staff_data[0]['full_name'], 'staff_id' => $staff_id, 'employee_id' => $staff_data[0]['employee_id']);
                    foreach ($list as $attendance_date) {
                        if ($result = $this->AttendaceModel->searchStaffByMonth($staff_id, $branchID, $attendance_date)) {
                            $totalDataArray[] = $result[0];
                        } else {
                            $totalDataArray[] = array('attendence_type_id' => '', 'attendance_date' => $attendance_date, 'staff_id' => $staff_id, 'intime' => '', 'outtime' => '');
                        }
                    }
                    $data['info']['totalPresent'] = $this->AttendaceModel->getTotalStaffPresentAbsent($month, $year, $branchID, $staff_id, 1);
                    $data['info']['totalAbsent'] = $this->AttendaceModel->getTotalStaffPresentAbsent($month, $year, $branchID, $staff_id, 4);
                    $data['info']['totalLate'] = $this->AttendaceModel->getTotalStaffPresentAbsent($month, $year, $branchID, $staff_id, 3);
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

    public function getStudentfullmonthReport()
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

                $month = $this->input->get('month');
                $year = $this->input->get('year');
                $student_id = $this->input->get('student_id');

                $sessionID = $this->input->get('session_id');
                if (empty($year) || empty($month) || empty($student_id) || empty($sessionID)) {
                    $arr = array('Status' => "Failed", "msg" => "Please enter all required field");
                    echo json_encode($arr);
                    exit;
                } else {
                    if ($studentData = $this->StudentModel->getstudentDetails($student_id, $branchID)) {
                        $student_session_ID = $studentData[0]['student_session_id'];
                        $date_info = strtotime("$year-$month-01");
                        $day = date('d', $date_info);
                        $day = date('d', $date_info);
                        $month = date('m', $date_info);
                        $month_name = date('F', mktime(0, 0, 0, $month, 1));
                        $year = date('Y', $date_info);
                        $data['month'] = $month_name;
                        $data['year'] = $year;
                        $data['studentData'] = $studentData;
                        $generalsetting = $this->StudentModel->getInoutsetting($branchID);
                        if (empty($generalsetting)) {
                            $arr = array('Status' => "Failed", "msg" => "Please try again later");
                            echo json_encode($arr);
                            exit;
                        }
                        $salartTo = date('Y-m-d', strtotime('+1 month', strtotime("$year-$month-01")));
                        $period = new DatePeriod(
                            new DateTime("$year-$month-01"),
                            new DateInterval('P1D'),
                            new DateTime($salartTo)
                        );
                        $total_late = 0;
                        $total_half_days = 0;
                        $total_absent = 0;
                        $total_present = 0;
                        $reportData = array();
                        foreach ($period as $key => $val) {
                            $attendance_date = $val->format('Y-m-d');
                            $get_day = strtotime($attendance_date);
                            $day = date('l', $get_day);
                            $event_name = '';
                            $check_attendance = student_attendance_monthly_value($attendance_date, $student_session_ID, $branchID);
                            $check_in = '';
                            $check_out = '';
                            $in_time_late = '00:00';
                            $holiday_name = '---';
                            if ($check_attendance > 0) {
                                $attendance_data = student_attendance_monthly_in_outData($attendance_date, $student_session_ID, $branchID);
                                //     /*------------------------TIME CALCULATION---------------------------------*/
                                $check_in = $attendance_data[0]['intime'];
                                $check_out = $attendance_data[0]['outtime'];

                                $generalSettinginTime = change_time_format($generalsetting[0]['in_from']);
                                $check_in_data = get_timeDiffrence($attendance_date . $generalSettinginTime, $check_in, 0);
                                $in_startTime = change_time_format($generalsetting[0]['in_from']);
                                $in_endTime = change_time_format($generalsetting[0]['in_to']);
                                $intimeineterval = time_difference($in_startTime, $in_endTime);
                                $in_time_late = $check_in_data['badge'];
                                $status = no_late_halfdays($check_in_data['Totallate'], $intimeineterval);
                                $statusattendance = late_halfdayAttendance($check_in_data['Totallate'], $intimeineterval);
                                if ($statusattendance == 'LATE') {
                                    $total_late += 1;
                                } elseif ($statusattendance == 'HALF') {
                                    $total_half_days += 1;
                                }
                                $total_present += 1;
                            } else {
                                $holiday_date_check = $this->StaffModel->holiday_date_check($branchID, $attendance_date, $sessionID);
                                $absent_date_check = $this->AttendaceModel->getstudentAbsentDate($branchID, $student_session_ID, $attendance_date);
                                if ($holiday_date_check) {
                                    $event_name = $holiday_date_check[0]['holiday_title'];
                                    $status = 'Holiday';
                                    $holiday_name = $event_name;
                                } else if ($absent_date_check) {
                                    $event_name = '';
                                    $status = 'ABSENT';
                                    $iattendance_date = strtotime($attendance_date);
                                    $icurrent_date = strtotime(date('Y-m-d'));
                                    if ($iattendance_date <= $icurrent_date) {
                                        continue;
                                    } else {
                                        $status = '';
                                    }
                                    $idate_of_joining = strtotime($studentData[0]['admission_date']);
                                    if ($idate_of_joining < $iattendance_date) {
                                        continue;
                                    } else {
                                        $status = '';
                                    }
                                } else if ($day == 'Sunday') {
                                    $status = '';
                                } else {
                                    $event_name = '';
                                    $status = 'ABSENT';
                                    $total_absent += 1;
                                    $iattendance_date = strtotime($attendance_date);
                                    $icurrent_date = strtotime(date('Y-m-d'));
                                    if ($iattendance_date <= $icurrent_date) {
                                       continue;
                                    } else {
                                        $status = '';
                                    }
                                    $idate_of_joining = strtotime($studentData[0]['admission_date']);
                                    if ($idate_of_joining < $iattendance_date) {
                                        continue;
                                    } else {
                                        $status = '';
                                    }
                                }
                            }
                            $reportData[] = array(
                                "day" => $day,
                                "date" => $attendance_date,
                                "status" => $status,
                                "In_Time" => $check_in,
                                "Out_Time" => $check_out,
                                "Late" => $in_time_late,
                                'holiday_name' => $holiday_name,
                            );
                        }
                        $data['report'] = $reportData;
                        $data['total_present'] = $total_present;
                        $data['no_of_absent'] = $total_absent;
                        $data['total_half_day'] = $total_half_days;
                        $data['total_late_day'] = $total_late;

                        $arr = array('Status' => "Success", 'data' => $data);
                    } else {
                        $arr = array('Status' => "Failed", "msg" => "no data found");
                        echo json_encode($arr);
                        exit;
                    }
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
        echo json_encode($arr);
    }
    public function staffAttendanceList()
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
    public function staffmonthlyAttendenceReport_new()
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
                $role = $this->input->get('role');
                $year = $this->input->get('year');
                $month = $this->input->get('month');
                $year = $this->input->get('year');
                $month = $this->input->get('month');
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                $sessionID = $this->input->get('session_id');
                $totalRows = $this->CommonModel->getTotalRowsWithconduction('staff', array('fk_branchID' => $branchID, 'status' => 'Active'));
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    echo json_encode($arr);
                    exit;
                } else {
                    $offset = ($page - 1) * $perPage;
                }
                $staffData = $this->StaffModel->staffListBYRoleIdwithpagignation($role, $branchID, $offset, $perPage);
                $salartTo = date('Y-m-d', strtotime('+1 month', strtotime("$year-$month-01")));
                $period = new DatePeriod(
                    new DateTime("$year-$month-01"),
                    new DateInterval('P1D'),
                    new DateTime($salartTo)
                );
                foreach ($staffData as $staff_key => $value) {
                    $staff_id = $value['staff_id'];
                    foreach ($period as $key => $val) {
                        $attendance_date = $val->format('Y-m-d');
                        if ($stff_attendance = $this->AttendaceModel->staffAttendanceMultipleShift($branchID, $attendance_date, $staff_id)) {
                            $staffData[$staff_key]['monthly_data'][$key][] = array('attendance_date' => $attendance_date, 'data' => $stff_attendance);
                        } else if ($this->AttendaceModel->checkEmployeeLeave($branchID, $attendance_date, $staff_id)) {
                            $staffData[$staff_key]['monthly_data'][$key][] = array(
                                'data_type' => 'array',
                                'attendance_date' => $attendance_date,
                                'data' => [array(
                                    'attendance_type' => 'L',
                                    'leavestatus' => true,
                                )]
                            );
                        } else if (weekdaysoff($attendance_date, $branchID)) {
                            $staffData[$staff_key]['monthly_data'][$key][] = array(
                                'data_type' => 'array',
                                'attendance_date' => $attendance_date,
                                'data' => [array(
                                    'attendance_type' => 'W',
                                    'leavestatus' => true,
                                )]
                            );
                        } 
                        else if($this->StaffModel->holiday_date_check($branchID, $attendance_date, $sessionID)){
                            $staffData[$staff_key]['monthly_data'][$key][] = array(
                                'attendance_date' => $attendance_date,
                                'data' => [array(
                                    'attendance_type' => 'H'
                                )]
                            );
                        }
                        else {
                            $staffData[$staff_key]['monthly_data'][$key][] = array(
                                'attendance_date' => $attendance_date,
                                'data' => [array(
                                    'attendance_type' => 'A'
                                )]
                            );
                        }
                    }
                }
                echo json_encode($staffData);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
}
