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
class AttendenceReport extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Attendace_model');
        $this->load->model('Student_model');
        $this->load->model('Common_model');
        $this->load->model('Staff_model');
        $this->load->helper('Main_helper');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }
    public function studentmonthlyAttendencebyclass()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = json_decode(file_get_contents('php://input'), true);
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
                $arr = array(
                    'Status' => "No data found",
                    'data' => [],
                );
                // echo json_encode($arr);
                // exit;
                $class_id = $this->input->get('class_id');
                $section_id = $this->input->get('section_id');
                $session = $this->input->get('session');
                $school = $this->input->get('school');
                $student_data = $this->Attendace_model->getStudentByClassSection($class_id, $section_id, $branchID, $session);
                if (!empty($student_data)) {
                    $startDate = $this->input->get('startDate');
                    $endDate = $this->input->get('endDate');

                    if ($school == 'Nepal') {
                        $data['dateSun'] =  weekDayOff($branchID, $startDate, $endDate);
                        $data['totalPresent'] = $this->Attendace_model->getTotalPresentAbsent($startDate, $endDate, $branchID, null, 1);
                        $data['totalAbsent'] = $this->Attendace_model->getTotalPresentAbsent($startDate, $endDate, $branchID, null, 4);
                        $data['totalLate'] = $this->Attendace_model->getTotalPresentAbsent($startDate, $endDate, $branchID, null, 3);
                        $data['monthly_holiday'] = $this->Attendace_model->getmonthlyHoliday($branchID, $session, $startDate, $endDate);
                        $start = new DateTime($startDate);
                        $end = new DateTime($endDate);
                        $end->modify('+1 day');

                        $interval = new DateInterval('P1D');
                        $dateRange = new DatePeriod($start, $interval, $end);

                        $dates = array();
                        foreach ($dateRange as $date) {
                            $dates[] = $date->format('Y-m-d');
                        }
                        $totalDays = count($dates);
                        $all_attendance = array();
                        foreach ($student_data as $key => $student) {
                            $student_id = $student['student_id'];
                            $totalDataArray = array('student_name' => $student['full_name'], 'student_id' => $student_id, 'roll_no' => $student['roll_no']);
                            foreach ($dates as $datekey => $val) {
                                if ($result = $this->Attendace_model->searchAttendanceByMonth($batchID = null, $section_id, $class_id, $val, $branchID, $student['student_session_id'])) {
                                    $totalDataArray[$student_id . '_' . $key][] = $result[0];
                                } else {
                                    $totalDataArray[$student_id . '_' . $key][] = array('attendence_type_id' => '', 'attendance_date' => $val, 'Student_id' => $student['student_id'], 'intime' => '', 'outtime' => '');
                                }
                            }
                            array_push($all_attendance, $totalDataArray);
                        }
                        $data['totalDaysMonth'] = $totalDays;
                        $data['class_id'] = $class_id;
                        $data['section_id'] = $section_id;
                        $data['resultlist'] = $all_attendance;
                        $attendencetypes = $this->Attendace_model->get();
                        $data['attendencetypeslist'] = $attendencetypes;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                        );
                        echo json_encode($arr);
                        exit;
                    } else {

                        $year = $this->input->get('year');
                        $month = $this->input->get('month');

                        $startDate = date("Y-m-d", strtotime("$year-$month-01"));
                        $endDate = date("Y-m-t", strtotime("$year-$month-01"));

                        $monthName = date("M", mktime(0, 0, 0, $month, 10));
                        $data['monthName'] = $monthName;
                        $data['yearValue'] = $year;
                        $totalDaysMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
                        $data['dateSun'] = weekDayOff($branchID, $year . -$month . '-01', $year . -$month . -$totalDaysMonth);
                        $data['totalPresent'] = $this->Attendace_model->getTotalPresentAbsentforMonthlyreport($year . -$month . '-01', $year . -$month . -$totalDaysMonth, $branchID, null, 1);
                        $data['totalAbsent'] = $this->Attendace_model->getTotalPresentAbsentforMonthlyreport($year . -$month . '-01', $year . -$month . -$totalDaysMonth, $branchID, null, 4);
                        $data['totalLate'] = $this->Attendace_model->getTotalPresentAbsentforMonthlyreport($year . -$month . '-01', $year . -$month . -$totalDaysMonth, $branchID, null, 3);
                        $base = date("$year-$month");
                        $data['monthly_holiday'] = $this->Attendace_model->getmonthlyHoliday($branchID, $session, $year . -$month . '-01', $year . -$month . -$totalDaysMonth);
                        // print_r($data['monthly_holiday']);exit;



                        $days = range(1, date('t', strtotime($base)));
                        $list = array_map(function ($day) use ($base) {
                            return $base . '-' . str_pad((string) $day, 2, "0", STR_PAD_LEFT);
                        }, $days);
                        // print_r($list);exit;
                        $all_attendance = array();

                        // getting all the attendances of the given class section for the given month
                        $attendanceRecords = $this->Attendace_model->searchAttendanceByMonthOptimized($section_id, $class_id, $startDate, $endDate, $branchID);
                        // print_r($attendanceRecords);exit;

                        //normalizing the records, by date and student id
                        $attendanceData = [];
                        foreach ($attendanceRecords as $record) {
                            $studentId = $record['student_id'];
                            $date = $record['attendance_date'];
                            $attendanceData[$studentId][$date] = $record;
                        }

                        //matching the datasets by student id, and structuring the array for front end 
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
                        // print_r($all_attendance);
                        // exit;


                        $data['totalDaysMonth'] = $totalDaysMonth;
                        $data['class_id'] = $class_id;
                        $data['section_id'] = $section_id;
                        $data['resultlist'] = $all_attendance;
                        $data['monthValue'] = $month;
                        $attendencetypes = $this->Attendace_model->get();
                        $data['attendencetypeslist'] = $attendencetypes;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                        );
                        echo json_encode($arr);
                        exit;
                    }
                } else {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "No data found",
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
            $params = json_decode(file_get_contents('php://input'), true);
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
                $days = range(1, date('t', strtotime($base)));
                $list = array_map(function ($day) use ($base) {
                    return $base . '-' . str_pad((string) $day, 2, "0", STR_PAD_LEFT);
                }, $days);
                $totalDaysMonth = cal_days_in_month(CAL_GREGORIAN, 10, 2023);
                //$data['dateSun'] = $this->Attendace_model->getSunday($year . -$month . '-01', $year . -$month . -$totalDaysMonth, 0);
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
    public function studentmonthlyAttendencebybatch()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = json_decode(file_get_contents('php://input'), true);
            //$params = $_POST;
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
                $batchID = $params['batch_id'];
                $year = $params['year'];
                $month = $params['month'];

                $monthName = date("M", mktime(0, 0, 0, $month, 10));
                $data['monthName'] = $monthName;
                $data['yearValue'] = $year;

                $data['totalPresent'] = $this->Attendace_model->getTotalPresent($batchID, $section_id = null, $class_id = null, $month, $year, $branchID);
                $data['totalAbsent'] = $this->Attendace_model->getTotalAbsent($batchID, $section_id = null, $class_id = null, $month, $year, $branchID);
                $data['totallate'] = $this->Attendace_model->getTotalAbsent($batchID, $section_id = null, $class_id = null, $month, $year, $branchID);
                $base = date("$year-$month");
                $curDateMonth = date("Y-m");

                if ($base == $curDateMonth) {
                    $days = range(1, date('d'));
                } else {
                    $days = range(1, date('t', strtotime($base)));
                }
                $list = array_map(function ($day) use ($base) {
                    return $base . '-' . str_pad((string) $day, 2, "0", STR_PAD_LEFT);
                }, $days);

                $totalDaysMonth = sizeof($list);
                //$data['dateSun'] = $this->Attendace_model->getSunday($year . -$month . '-01', $year . -$month . -$totalDaysMonth, 0);

                $totalDataArray = array();

                foreach ($list as $key => $val) {
                    $array = array();
                    $array['attDate'] = $val;

                    $result = $this->Attendace_model->searchAttendanceByMonth($batchID, $section_id = null, $class_id = null, $array['attDate'], $branchID);
                    $array['attendanceData'] = $result;
                    // echo json_encode($result);exit;
                    $totalCountData = count($array['attendanceData']);
                    $array['totalCountData'] = $totalCountData;

                    $new_array[] = $array;
                    $totalData = count($new_array[$key]['attendanceData']);
                    $array['totalData'] = $totalData;

                    array_push($totalDataArray, $totalData);
                }
                $data['totalValueData'] = array_sum($totalDataArray);
                $data['resultlist'] = $new_array;
                $data['batch_id'] = $batchID;
                $data['monthValue'] = $month;

                $attendencetypes = $this->Attendace_model->get();
                $data['attendencetypeslist'] = $attendencetypes;
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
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
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }

                $data[] = array();
                // print_r($data);exit;
                $class = $this->input->get('class_id');

                $section = $this->input->get('section_id');
                // echo $section;exit;
                $session_id = $this->input->get('session_id');
                $data['class_id'] = $class;
                $data['section_id'] = $section;
                $data['classValue'] = $this->Attendace_model->fetch_by_id($class, 'id', 'classes', $branchID);
                $data['sectionValue'] = $this->Attendace_model->fetch_by_id($section, 'id', 'sections', $branchID);

                if ($session = $this->Common_model->showalldata('academy_years', $session_id, $branchID)) {
                    $end_date = $session[0]['end_date'];
                    $start_date = $session[0]['start_date'];
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                    echo json_encode($arr);
                    exit;
                }

                $holidays = $this->Attendace_model->fetch_all_table($branchID, $session_id);
                $totalHoliday = array();
                foreach ($holidays as $key => $holidayVal) {
                    $holidayId = $holidayVal['id'];
                    $holidayCount = $this->Attendace_model->fetchHoliday($session_id, $holidayId, 'id', 'holidays', $branchID);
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
                $allStudentAttendance = $this->Attendace_model->allStudentData($class, $section, $branchID, $session_id);
                if (empty($allStudentAttendance)) {
                    $arr = array('Status' => "failed", 'data' => [], "msg" => "No student found");
                } else {
                    foreach ($allStudentAttendance as $key => $student) {
                        $studentId = $student['studentId'];
                        $array = array();
                        $array['studentId'] = $student['studentId'];
                        $array['roll_no'] = $student['roll_no'];
                        $array['full_name'] = $student['full_name'];

                        $singleStudentPresentData = $this->Attendace_model->totalPresentData($studentId, $branchID);
                        $singleStudentAbsentData = $this->Attendace_model->totalAbsentData($studentId, $branchID);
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

                $sessionDates = $this->Common_model->showalldata('academy_years', $session_id, $branchID);
                if (!empty($sessionDates)) {
                    $start_date = $sessionDates[0]['start_date'];
                    $end_date = $sessionDates[0]['end_date'];
                    $data = $this->Attendace_model->totalAttendenceByMonth($student_id, $branchID, $start_date, $end_date, $session_id);
                    $holiday = $this->Attendace_model->totalholidayofMonths($branchID, $session_id, $start_date, $end_date);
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
                    $mergedData['total'] = $this->Attendace_model->totalPresentDataofstudent($student_id, $branchID, $start_date, $end_date, $session_id);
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
    public function staffmonthlyAttendenceReport()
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
                $sessionID = $jwtData['active_session'];
                $role = $this->input->get('role');
                $session = $this->input->get('session');
                $school = $this->input->get('school');
                $staffData = $this->Staff_model->staffListBYRoleId($role, $branchID);
                if ($staffData) {
                    $startDate = $this->input->get('startDate');
                    $endDate = $this->input->get('endDate');

                    if ($school == 'Nepal') {
                        $data['dateSun'] =  weekDayOff($branchID, $startDate, $endDate);
                        $data['monthly_holiday'] = $this->Attendace_model->getmonthlyHoliday($branchID, $session, $startDate, $endDate);
                        $start = new DateTime($startDate);
                        $end = new DateTime($endDate);
                        $end->modify('+1 day');

                        $interval = new DateInterval('P1D');
                        $dateRange = new DatePeriod($start, $interval, $end);

                        $dates = array();
                        foreach ($dateRange as $date) {
                            $dates[] = $date->format('Y-m-d');
                        }
                        $totalDays = count($dates);
                        $all_attendance = array();
                        foreach ($staffData as $key => $totalDataArray) {
                            $staff_id = $totalDataArray['staff_id'];
                            foreach ($dates as $datekey => $attendance_date) {
                                if ($result = $this->Attendace_model->searchStaffByMonth($staff_id, $branchID, $attendance_date)) {
                                    
                                    
                                    
                                    $totalDataArray[$staff_id . '_' . $key][] = $result[0];
                                } else {
                                    $totalDataArray[$staff_id . '_' . $key][] = array('attendence_type_id' => '', 'attendance_date' => $attendance_date, 'staff_id' => $staff_id, 'intime' => '', 'outtime' => '');
                                }
                            }
                            array_push($all_attendance, $totalDataArray);
                        }
                        $data['totalDaysMonth'] = $totalDays;
                        $data['resultlist'] = $all_attendance;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                        );
                        echo json_encode($arr);
                        exit;
                    } else {
                        $year = $this->input->get('year');
                        $month = $this->input->get('month');
                        $monthName = date("M", mktime(0, 0, 0, $month, 10));
                        $base = date("$year-$month");
                        $days = range(1, date('t', strtotime($base)));
                        $list = array_map(function ($day) use ($base) {
                            return $base . '-' . str_pad((string) $day, 2, "0", STR_PAD_LEFT);
                        }, $days);
                        $totalDaysMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
                        $data['monthly_holiday'] = $this->Attendace_model->getmonthlyHoliday($branchID, $session, $year . -$month . '-01', $year . -$month . -$totalDaysMonth);
                        $data['dateSun'] = weekDayOff($branchID, $year . -$month . '-01', $year . -$month . -$totalDaysMonth);
                        //$data['dateSun'] = $this->Attendace_model->getSunday($year . -$month . '-01', $year . -$month . -$totalDaysMonth, 0);
                        $all_attendance = array();
                        foreach ($staffData as $key => $totalDataArray) {
                            $staff_id = $totalDataArray['staff_id'];
                            //$staffData[$key]['total_shift']=$total_shift;
                            //$totalDataArray = array('staff_name' => $staff['full_name'], 'staff_id' => $staff_id, 'employee_id' => $staff['employee_id']);
                            foreach ($list as $datekey => $attendance_date) {
                                if ($result = $this->Attendace_model->searchStaffByMonth($staff_id, $branchID, $attendance_date)) {
                                    $totalDataArray[$staff_id . '_' . $key][] = $result;
                                } else {
                                    $leave_date_chck = $this->Staff_model->leave_date_check($branchID, $staffID, $attendance_date);
                                    $holiday_date_check = $this->Staff_model->holiday_date_check($branchID, $attendance_date, $sessionID);
                                    $absent_date_check =$this->Staff_model->getstaffAbsentDate($branchID, $staffID, $attendance_date);
                                    if ($holiday_date_check) { // holiday
                                        $event_name = $holiday_date_check[0]['holiday_title'];
                                        $status = '';
                                        $holiday_name = $event_name;
                                    } else if ($leave_date_chck) { // on leave
                                        $ltype = $this->Staff_model->leave_typedata($leave_date_chck[0]['leave_type_id']);
                                        $event_name = $ltype[0]['type'];
                                        $status = '';
                                        $leave_name = $event_name;
                                    } else if ($absent_date_check) {
                                        $event_name = '';
                                        $status = '4';
                                        $total_absentbybranch += 1;
                                        $iattendance_date = strtotime($attendance_date);
                                        $icurrent_date = strtotime(date('Y-m-d'));
                                        $status = $status;
                                        if ($iattendance_date <= $icurrent_date) {
                                            $status = $status;
                                        } else {
                                            $status = '';
                                        }
                                        $idate_of_joining = strtotime($staffData[0]['date_of_joining']);
                                        if ($idate_of_joining < $iattendance_date) {
                                            $status = $status;
                                        } else {
                                            $status = '';
                                        }
                            } 
                            else if(weekdaysoff($attendance_date, $branchID))
                            {
                                $status = '';
                                $iattendance_date = strtotime($attendance_date);
                                $icurrent_date = strtotime(date('Y-m-d'));
                            }
                            else {
                                $event_name = '';
                                $status = '4';
                            }
                            $totalDataArray[$staff_id . '_' . $key][] = [array('attendence_type_id' => $status, 'attendance_date' => $attendance_date, 'staff_id' => $staff_id, 'intime' => '', 'outtime' => '')];
                            
                                }
                            }
                            array_push($all_attendance, $totalDataArray);
                        }
                        $data['monthName'] = $monthName;
                        $data['yearValue'] = $year;
                        $data['totalDaysMonth'] = $totalDaysMonth;
                        $data['resultlist'] = $all_attendance;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                        );
                        echo json_encode($arr);
                        exit;
                    }
                } else {
                    $arr = array(
                        'Status' => "No data Found",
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
    // public function studentAttndencebyID()
    // {
    //     $method = $this->input->server('REQUEST_METHOD');
    //     if ($method != 'GET') {
    //         echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
    //     } else {
    //         $header = $this->input->request_headers();
    //         try {
    //             $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
    //             if ($jwtData['role'] == 'school') {
    //                 $staffID = '';
    //                 $branchID = $jwtData['ID'];
    //             } else {
    //                 $staffID = $jwtData['ID'];
    //                 $branchID = $jwtData['branchID'];
    //             }
    //             $data[] = array();
    //             // print_r($data);exit;
    //             $studentID = $this->input->get('student_id');
    //             $session_id = $this->input->get('session_id');
    //             $data['classValue'] = $this->Attendace_model->fetch_by_id($class, 'id', 'classes', $branchID);
    //             $data['sectionValue'] = $this->Attendace_model->fetch_by_id($section, 'id', 'sections', $branchID);

    //             if ($session = $this->Common_model->showalldata('academy_years', $session_id, $branchID)) {
    //                 $end_date = $session[0]['end_date'];
    //                 $start_date = $session[0]['start_date'];
    //             } else {
    //                 $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
    //                 echo json_encode($arr);
    //                 exit;
    //             }

    //             $holidays = $this->Attendace_model->fetch_all_table($branchID, $session_id);
    //             $totalHoliday = array();
    //             foreach ($holidays as $key => $holidayVal) {
    //                 $holidayId = $holidayVal['id'];
    //                 $holidayCount = $this->Attendace_model->fetchHoliday($session_id, $holidayId, 'id', 'holidays', $branchID);
    //                 foreach ($holidayCount as $key => $totHoliday) {
    //                     $totalHolidayDays = $totHoliday['totaldays'];
    //                     if ($totalHolidayDays == 0) {
    //                         $totalHolidayDays = 1;
    //                         array_push($totalHoliday, $totalHolidayDays);
    //                     } else {
    //                         array_push($totalHoliday, $totalHolidayDays);
    //                     }
    //                 }
    //             }
    //             $data['totalSchoolHoliday'] = array_sum($totalHoliday);
    //             $allStudentAttendance = $this->Attendace_model->allStudentData($class, $section, $branchID, $session_id);

    //             foreach ($allStudentAttendance as $key => $student) {
    //                 $studentId = $student['studentId'];
    //                 $array = array();
    //                 $array['studentId'] = $student['studentId'];
    //                 $array['roll_no'] = $student['roll_no'];
    //                 $array['firstname'] = $student['firstname'];
    //                 $array['lastname'] = $student['lastname'];

    //                 $singleStudentPresentData = $this->Attendace_model->totalPresentData($studentId, $branchID);
    //                 $singleStudentAbsentData = $this->Attendace_model->totalAbsentData($studentId, $branchID);
    //                 $array['singleStudentPresentData'] = $singleStudentPresentData;
    //                 $array['singleStudentAbsentData'] = $singleStudentAbsentData;
    //                 $new_array[] = $array;
    //             }
    //             $resultlist = $new_array;

    //             $data['resultlist'] = $resultlist;
    //             http_response_code('200');
    //             $arr = array(
    //                 'Status' => "Success",
    //                 'data' => $data,
    //                 'pagination' => array(
    //                     "current_page" => "1",
    //                     "total_pages" => "1",
    //                     "total_rows" => "1"
    //                 )
    //             );
    //             echo json_encode($arr);
    //             exit;
    //         } catch (Exception $e) {
    //             http_response_code('401');
    //             echo json_encode(array("status" => false, "message" => $e->getMessage()));
    //             exit;
    //         }
    //     }
    // }
    public function getStaffMonthlyById()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params = json_decode(file_get_contents('php://input'), true);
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
                //  $branchID=36;
                $session = $this->input->get('session');
                $year = $this->input->get('year');
                $month = $this->input->get('month');
                $staff_id = $this->input->get('id');
                $monthName = date("M", mktime(0, 0, 0, $month, 10));
                $data['monthName'] = $monthName;
                $data['yearValue'] = $year;
                $base = date("$year-$month");
                $curDateMonth = date("Y-m");
                $data['monthly_holiday'] = $this->Attendace_model->getmonthlyHoliday($branchID, $session, $year, $month);
                $days = range(1, date('t', strtotime($base)));
                $list = array_map(function ($day) use ($base) {
                    return $base . '-' . str_pad((string) $day, 2, "0", STR_PAD_LEFT);
                }, $days);
                $totalDaysMonth = cal_days_in_month(CAL_GREGORIAN, 10, 2023);
                $data['dateSun'] = $this->Attendace_model->getSunday($year . -$month . '-01', $year . -$month . -$totalDaysMonth, 0);
                if ($staff_data = $this->Staff_model->getStaffDataById($staff_id, $branchID)) {
                    $data['info'] = $staff_data[0];
                    $totalDataArray[] = array('staff_name' => $staff_data[0]['full_name'], 'staff_id' => $staff_id, 'employee_id' => $staff_data[0]['employee_id']);
                    foreach ($list as $datekey => $attendance_date) {
                        if ($result = $this->Attendace_model->searchStaffByMonth($staff_id, $branchID, $attendance_date)) {
                            $totalDataArray[] = $result[0];
                        } else {
                            $totalDataArray[] = array('attendence_type_id' => '', 'attendance_date' => $attendance_date, 'staff_id' => $staff_id, 'intime' => '', 'outtime' => '');
                        }
                    }
                    $data['info']['totalPresent'] = $this->Attendace_model->getTotalStaffPresentAbsent($month, $year, $branchID, $staff_id, 1);
                    $data['info']['totalAbsent'] = $this->Attendace_model->getTotalStaffPresentAbsent($month, $year, $branchID, $staff_id, 4);
                    $data['info']['totalLate'] = $this->Attendace_model->getTotalStaffPresentAbsent($month, $year, $branchID, $staff_id, 3);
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
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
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
                    if ($studentData = $this->Student_model->getstudentDetails($student_id, $branchID)) {
                        $student_session_ID = $studentData[0]['student_session_id'];
                        $date_info = strtotime("$year-$month-01");
                        $day = date('d', $date_info);

                        $date = date("F, Y", strtotime("$year-$month-01"));
                        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
                        $day = date('d', $date_info);
                        $month = date('m', $date_info);
                        $month_name = date('F', mktime(0, 0, 0, $month, 1));
                        //print_r($day);
                        $year = date('Y', $date_info);
                        $data['month'] = $month_name;
                        $data['year'] = $year;
                        $data['studentData'] = $studentData;

                        $month_year = date('Y-m');
                        $generalsetting = $this->Student_model->getInoutsetting($branchID);
                        if (empty($generalsetting)) {
                            $arr = array('Status' => "Failed", "msg" => "Please try again later");
                            echo json_encode($arr);
                            exit;
                        }
                        $timestamp = strtotime($studentData[0]['admission_date']);
                        $joining_day = date('d', $timestamp);

                        $salartTo = date('Y-m-d', strtotime('+1 month', strtotime("$year-$month-01")));
                        $period = new DatePeriod(
                            new DateTime("$year-$month-01"),
                            new DateInterval('P1D'),
                            new DateTime($salartTo)
                        );
                        //print_r($period);exit;
                        $total_late = 0;
                        $total_half_days = 0;
                        $total_absents = 0;
                        $total_absent = 0;
                        $total_present = 0;
                        $total_absentbybranch = 0;
                        $total_monthlyTimewaste = 0;
                        $reportData = array();
                        foreach ($period as $key => $val) {
                            $attendance_date = $val->format('Y-m-d');
                            $get_day = strtotime($attendance_date);
                            $day = date('l', $get_day);
                            $event_name = '';
                            $check_attendance = student_attendance_monthly_value($attendance_date, $student_session_ID, $branchID);
                            //print_r($check_attendance);
                            $check_in = '00:00';
                            $check_out = '00:00';
                            $in_time_late = '00:00';
                            $check_inbox_style = '';
                            $check_out_box_style = '';
                            $holiday_name = '---';
                            if ($check_attendance > 0) {

                                $attendance_data = student_attendance_monthly_in_outData($attendance_date, $student_session_ID, $branchID);
                                // echo "<pre>" ;
                                // print_r($attendance_data);
                                //     /*------------------------TIME CALCULATION---------------------------------*/
                                $checkintime = $attendance_data[0]['intime'];
                                //echo $checkintime;
                                $checkouttime = $attendance_data[0]['outtime'];
                                $checkintime = $attendance_data[0]['intime'];
                                if ($checkintime == '') {
                                    $checkintime = "00:00:00";
                                }
                                $checkouttime = $attendance_data[0]['outtime'];
                                if ($checkouttime == '') {
                                    $checkouttime = "00:00:00";
                                }
                                $checkinDateTime = new DateTime($checkintime);
                                $checkoutDateTime = new DateTime($checkouttime);
                                $timeDifference = $checkinDateTime->diff($checkoutDateTime);
                                $totalHours = $timeDifference->h + ($timeDifference->i / 60);
                                $totalMinute = $totalHours * 60;
                                //echo $totalMinute;
                                //print_r();
                                $check_in = get_timeHour($checkintime);
                                $check_out = get_timeHour($checkouttime);
                                $check_inbox_style = 'check_in';
                                $check_out_box_style = 'check_out';
                                $generalSettinginTime = change_time_format($generalsetting[0]['in_from']);
                                $generalSettingoutTime = change_time_format($generalsetting[0]['out_from']);
                                $check_in_data = get_timeDiffrence($attendance_date . $generalSettinginTime, $check_in, 0);
                                //print_r($check_in_data);


                                //intime interval//
                                $in_startTime = change_time_format($generalsetting[0]['in_from']);
                                $in_endTime = change_time_format($generalsetting[0]['in_to']);
                                $intimeineterval = time_difference($in_startTime, $in_endTime);
                                //outtime interval//
                                // $out_startTime = change_time_format($generalsetting[0]['out_from']);
                                // $out_endTime = change_time_format($generalsetting[0]['out_to']);
                                // $outtimeineterval = time_difference($out_startTime,$out_endTime);


                                $in_time_late = $check_in_data['badge'];
                                $status = no_late_halfdays($check_in_data['Totallate'], $intimeineterval);
                                //print_r($status);
                                $statusattendance = late_halfdayAttendance($check_in_data['Totallate'], $intimeineterval);
                                if ($statusattendance == 'LATE') {
                                    $total_late += 1;
                                } else if ($statusattendance == 'HALF') {
                                    $total_half_days += 1;
                                }
                                $total_present += 1;
                            } else {

                                $holiday_date_check = $this->Staff_model->holiday_date_check($branchID, $attendance_date, $sessionID);
                                // echo "<pre>";
                                // print_r($holiday_date_check);
                                // echo "</pre>";
                                $absent_date_check = $this->Attendace_model->getstudentAbsentDate($branchID, $student_session_ID, $attendance_date);

                                if ($holiday_date_check) {
                                    $event_name = $holiday_date_check[0]['holiday_title'];
                                    $status = 'Holiday';
                                    $holiday_name = $event_name;
                                } else if ($absent_date_check) {
                                    $event_name = '';
                                    $status = 'ABSENT';
                                    $total_absentbybranch += 1;
                                    $iattendance_date = strtotime($attendance_date);
                                    $icurrent_date = strtotime(date('Y-m-d'));
                                    $status = $status;
                                    if ($iattendance_date <= $icurrent_date) {
                                        $status = $status;
                                    } else {
                                        $status = '';
                                    }
                                    $idate_of_joining = strtotime($studentData[0]['admission_date']);
                                    if ($idate_of_joining < $iattendance_date) {
                                        $status = $status;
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
                                    $status = $status;
                                    if ($iattendance_date <= $icurrent_date) {
                                        $status = $status;
                                    } else {
                                        $status = '';
                                    }
                                    $idate_of_joining = strtotime($studentData[0]['admission_date']);
                                    if ($idate_of_joining < $iattendance_date) {
                                        $status = $status;
                                    } else {
                                        $status = '';
                                    }
                                }
                                $total_absents = $total_absentbybranch + $total_absent;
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
                        // $data['setting_lateabsent_day'] = $generalsetting[0]['late_absent_day'];
                        $data['total_present'] = $total_present;
                        $data['no_of_absent'] = $total_absents;
                        $data['total_half_day'] = $total_half_days;
                        $data['total_late_day'] = $total_late;


                        // $data['Total_Late_Absent'] = $total_late_absent = intdiv($total_late, $generalsetting[0]['late_absent_day']);    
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
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $sessionID = $jwtData['active_session'];
                $role = $this->input->get('role');
                $session = $this->input->get('session');
                $school = $this->input->get('school');
                $staffData = $this->Staff_model->staffListBYRoleId($role, $branchID);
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
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $sessionID = $jwtData['active_session'];
                $role = $this->input->get('role');
                $session = $this->input->get('session');
                $school = $this->input->get('school');
                $year = $this->input->get('year');
                $month = $this->input->get('month');
                $year = $this->input->get('year');
                $month = $this->input->get('month');
                $monthName = date("M", mktime(0, 0, 0, $month, 10));
                $base = date("$year-$month");
                $days = range(1, date('t', strtotime($base)));
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                $totalRows = $this->Common_model->getTotalRowsWithconduction('staff', array('fk_branchID'=>$branchID,'status'=>'Active'));
                $totalPages = ceil($totalRows / $perPage);
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    $offset = ($page - 1) * $perPage;
                }
                $staffData = $this->Staff_model->staffListBYRoleIdwithpagignation($role, $branchID,$offset,$perPage);

                $list = array_map(function ($day) use ($base) {
                    return $base . '-' . str_pad((string) $day, 2, "0", STR_PAD_LEFT);
                }, $days);
                $totalDaysMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
                $monthly_holiday = $this->Attendace_model->getmonthlyHolidaySttaf_attendance($branchID, $session, $year . -$month . '-01', $year . -$month . -$totalDaysMonth);
                $weekDayOff = weekDayOff($branchID, $year . -$month . '-01', $year . -$month . -$totalDaysMonth);
                $salartTo = date('Y-m-d', strtotime('+1 month', strtotime("$year-$month-01")));
                $period = new DatePeriod(
                    new DateTime("$year-$month-01"),
                    new DateInterval('P1D'),
                    new DateTime($salartTo)
                );
                $reportData=array();
                foreach($staffData as $staff_key=>$value)
                {
                    $staff_id =$value['staff_id'];
                    foreach($period as $key=>$val){
                        $attendance_date=$val->format('Y-m-d');
                       if ($stff_attendance = $this->Attendace_model->staffAttendanceMultipleShift($branchID,$attendance_date,$staff_id)) { 
                           $staffData[$staff_key]['monthly_data'][$key][]=array('attendance_date'=>$attendance_date,'data'=>$stff_attendance);
                        }
                        else if($employee_leaveCheck = $this->Attendace_model->checkEmployeeLeave($branchID,$attendance_date,$staff_id)) {
                            $staffData[$staff_key]['monthly_data'][$key][]=array(
                                'data_type'=>'array','attendance_date'=>$attendance_date,
                                'data'=>[array(
                                'attendance_type'=>'L',
                                'leavestatus'=>true,
                            )]);
                        }
                        else if(weekdaysoff($attendance_date, $branchID))
                        {
                            $staffData[$staff_key]['monthly_data'][$key][]=array(
                                'data_type'=>'array','attendance_date'=>$attendance_date,
                                'data'=>[array(
                                'attendance_type'=>'W',
                                'leavestatus'=>true,
                            )]);
                        }
                        else{
                            $staffData[$staff_key]['monthly_data'][$key][]=array(
                                'attendance_date'=>$attendance_date,
                                'data'=>[array(
                                    'attendance_type'=>'A'
                                )]);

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
