<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
require APPPATH . '/libraries/CreatorJwt.php';
class Mark extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Exam_model');
        $this->load->model('Common_model');
        $this->load->model('Attendace_model');
        $this->load->model('Academy_model');
        $this->load->helper('exam_helper');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }

    public function getstudentMarklist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $exam = $this->input->get('exam_id');
            $header = $this->input->request_headers();
            try {
                $data = array();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $session_id = $this->input->get('session_id');
                $totalRows = $this->Attendace_model->getTotalRowsofstudent($branchID, $section_id, $class_id,$session_id);
                if ($ID = $this->Exam_model->getstudent($section_id, $class_id, $branchID,$session_id)) {
                    $studentID = array();
                    foreach ($ID as $key => $val) {
                        array_push($studentID, $val['id']);
                    }
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No student present");
                }
                $totalmarks = $this->Exam_model->gettotalmarkNew($exam, $section_id, $branchID);
                $class = $this->Exam_model->getclass($class_id);
                $section = $this->Exam_model->getsection($section_id);
                // echo $totalmarks;exit;
                // print_r($studentID);exit;
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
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
                        if ($data = $this->Exam_model->searchstudentmarks($branchID, $offset, $perPage, $exam, $studentID, $totalmarks)) {
                            $data = array_map(function ($student) use ($totalmarks, $class, $section) {
                                if (is_numeric($student['total_marks']) && is_numeric($totalmarks) && $totalmarks != 0) {
                                    $percentage = ($student['total_marks'] / $totalmarks) * 100;
                                    $student['percentage'] = number_format($percentage, 2);
                                } else {
                                    $student['percentage'] = "N/A";
                                }
                                $student['fullmarks'] = $totalmarks;
                                $student['class'] = $class;
                                $student['section'] = $section;
                                return $student;
                            }, $data);
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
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

    public function getstudentMarklistNew()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $session_id = $this->input->get('session_id');
            $exam = $this->input->get('exam_id');
            $header = $this->input->request_headers();
            try {
                $data = array();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $active_session = $jwtData['active_session'];
                //$totalRows = $this->Attendace_model->getTotalRowsofstudent($branchID, $section_id, $class_id);
                $totalRows = $this->Attendace_model->getTotalRowsofstudent($branchID, $section_id, $class_id,$session_id);
                //echo $totalRows; exit;
                if ($studentID = $this->Exam_model->getstudent($section_id, $class_id, $branchID,$session_id)) {
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No student present");
                }
                $totalmarks = $this->Exam_model->gettotalmarkFinal($exam, $section_id, $branchID);
                $class = $this->Exam_model->getclass($class_id);
                $section = $this->Exam_model->getsection($section_id);
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else {
                        $offset = ($page - 1) * $perPage;
                        //$header = $this->input->request_headers();
                        if ($data = $this->Exam_model->searchstudentmarksNepal($branchID, $offset, $perPage, $exam, $studentID, $totalmarks)) {

                            $data = array_map(function ($student) use ($totalmarks, $class, $section, $exam, $studentID) {

                                if (is_numeric($student['total_marks']) && is_numeric($totalmarks) && $totalmarks != 0) {
                                    $percentage = ($student['total_marks'] / $totalmarks) * 100;
                                    $student['percentage'] = number_format($percentage, 2);
                                    $student['report'] = 'Report Generated';
                                } else {
                                    $student['percentage'] = "---";
                                    $student['report'] = 'Report Not Generated';
                                }
                                //    print_r($student['id']);
                                if ($remarksData =  $this->Common_model->getdatabyID('student_exam_remarks', array("fk_student_id" => $student['id'], "fk_exam_id" => $exam))) {
                                    $student['remarks'] = $remarksData[0]['exam_remarks'];
                                    $student['others'] = $remarksData;
                                } else {
                                    $student['remarks'] = "";
                                    $student['others'] = [];
                                }

                                //print_r($remarksData);exit;
                                $student['fullmarks'] = $totalmarks;
                                $student['class'] = $class;
                                $student['section'] = $section;

                                $student['marksStatus'] = $this->Exam_model->getMarksStatusByExamStudent($exam, $student['id']);
                                return $student;
                            }, $data);
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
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
    public function getstudentMarklistBulk()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {

            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $session_id = $this->input->get('session_id');
            $exam = $this->input->get('exam_id');
            $header = $this->input->request_headers();
            try {
                $data = array();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($studentID = $this->Exam_model->getstudent($section_id, $class_id, $branchID,$session_id)) {
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No student present");
                }
                $totalmarks = $this->Exam_model->gettotalmarkFinal($exam, $section_id, $branchID);
                $class = $this->Exam_model->getclass($class_id);
                $section = $this->Exam_model->getsection($section_id);
                if ($data = $this->Exam_model->getstudentMarklistBulk($branchID, $exam, $studentID, $totalmarks)) {

                    $data = array_map(function ($student) use ($totalmarks, $class, $section, $exam, $studentID) {

                        if (is_numeric($student['total_marks']) && is_numeric($totalmarks) && $totalmarks != 0) {
                            $percentage = ($student['total_marks'] / $totalmarks) * 100;
                            $student['percentage'] = number_format($percentage, 2);
                            $student['report'] = 'Report Generated';
                        } else {
                            $student['percentage'] = "---";
                            $student['report'] = 'Report Not Generated';
                        }

                        if ($remarksData =  $this->Common_model->getdatabyID('student_exam_remarks', array("fk_student_id" => $student['id'], "fk_exam_id" => $exam))) {
                            $student['remarks'] = $remarksData[0]['exam_remarks'];
                            $student['others'] = $remarksData;
                        } else {
                            $student['remarks'] = "";
                            $student['others'] = [];
                        }

                        //print_r($remarksData);exit;
                        $student['fullmarks'] = $totalmarks;
                        $student['class'] = $class;
                        $student['section'] = $section;

                        $student['marksStatus'] = $this->Exam_model->getMarksStatusByExamStudent($exam, $student['id']);
                        return $student;
                    }, $data);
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
    public function getmarksDetailsbyID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $studentID = $this->input->get('student_id');
            $exam = $this->input->get('exam_id');
            $header = $this->input->request_headers();
            try {
                $data = array();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                //echo $studentID;exit;
                if ($data['marks_details'] = $this->Exam_model->getStudentMarksdetails($branchID, $exam, $studentID)) {
                    // print_r($data['marks_details']);
                    // exit;
                    $attendanceData = [];

                    foreach ($data['marks_details'] as $key => $value) {
                        $date = $value['date_of_exam'];
                        $student_session_id = $value['student_session_id'];

                        $attendance = "No";
                        $attendanceResult = $this->Exam_model->checkpresent($student_session_id, $date);
                        if ($attendanceResult !== false) {
                            foreach ($attendanceResult as $result) {
                                if ($result['attendence_type_id'] == 1) {
                                    $attendance = "Yes";
                                    break;
                                }
                            }
                        }
                        $attendanceData[] = [
                            'date' => $date,
                            'attendance' => $attendance
                        ];
                    }

                    if ($grade = $this->Exam_model->getgrade($branchID)) {
                        $grade = $grade;
                    } else {
                        $grade = NULL;
                    }


                    $data['student_info'] = $this->Attendace_model->studentData($studentID);
                    $data['Brand_info'] = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                    //print_r($data);exit;
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data
                    );
                } else {
                    http_response_code('400');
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


    public function getSubjectsaccordingtoExam()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $examID = $this->input->get('exam_id');
                $classID = $this->input->get('class_id');
                $session_id = $this->input->get('session_id');
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($subject_data = $this->Exam_model->getSubjectsAccordingtoExamidNEW($branchID, $examID, $classID)) {
                    $mergedData = [];
                    $mergedData[] = array(
                        'label' => $subject_data['key'],
                        'options' => $subject_data['data'],
                    );
                    $jsonOutput = json_encode($mergedData, JSON_PRETTY_PRINT);
                    http_response_code('200');
                    echo $jsonOutput;
                    exit;
                } else {
                    $arr = [];
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function getExamSubject()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $examID = $this->input->get('exam_id');
                $classID = $this->input->get('class_id');
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($arr = $this->Exam_model->getExamSubject($branchID, $examID, $classID)) {
                    http_response_code('200');
                } else {
                    $arr = [];
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getmarkssheetDetails()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $studentID = $this->input->get('student_id');
            $exam = $this->input->get('exam_id');
            $session_id = $this->input->get('session_id');
            $header = $this->input->request_headers();
            try {
                $data = array();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                // print_r($jwtData);exit;
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $overall_grade = [];
                $total_marks = 0;
                $out_of = 0;
                $total_marks_percent = 0;

                if ($student_data = $this->Exam_model->getstudentdatabyIDs($branchID, $studentID)) {

                    if ($examDetails = $this->Exam_model->getExamDetails($branchID, $exam)) {
                        $assessment_type = $examDetails[0]['assessment_type'];
                        $assessment_id = $examDetails[0]['assessment_id'];

                        //echo $assessment_type; exit;
                        if ($schedule = $this->Exam_model->getexamSceduleDetailsdetails($branchID, $exam, $studentID, $student_data[0]['class_id'], $student_data[0]['section_id'])) {
                            if ($grade = $this->Exam_model->getgrade($branchID)) {
                                $grade = $grade;
                            } else {
                                $grade = NULL;
                            }
                            // print_r($schedule);exit;
                            foreach ($schedule as $key => $examSchedule) {
                                if ($attendance_data = $this->Attendace_model->student_attendances_check($examSchedule['date_of_exam'], $student_data[0]['student_session_id'], $branchID)) {
                                    $schedule[$key]['attendance'] = $attendance_data[0]['type'];
                                } else {
                                    $schedule[$key]['attendance'] = 'Absent';
                                }
                                // if (!isset($schedule[$key]['total_marks'])) {
                                //     $schedule[$key]['total_marks'] = 0;
                                // }
                                $schedule[$key]['main_subject_marks'] = 0;
                                $schedule[$key]['grade'] = '';
                                //$filtered_assessment_marks = [];
                                $filtered_assessment_marks = $this->Exam_model->assement_heading($assessment_id);
                                $student_marks = $this->Exam_model->getexamStudentMarks($branchID, $exam, $examSchedule['classes_id'], $examSchedule['subjects_id'], $examSchedule['fk_section_id'], $studentID);
                                if (count($student_marks) > 0) {

                                    if ($assessment_type == 'Exam_wise') {
                                        if ($practical_marks = $this->Exam_model->getExamAssesmentmarks($student_marks[0]['id'])) {

                                            // foreach ($practical_marks as $assessment) {
                                            //     $filtered_assessment_marks[] = [
                                            //         'id' => $assessment['id'],
                                            //         'title' => $assessment['title'],
                                            //         'max_marks' => $assessment['max_marks']
                                            //     ];
                                            // }
                                            $schedule[$key]['assement_marks'] = $practical_marks;
                                            $total_assessment_marks = 0;
                                            $total_assessment_fullmarks = 0;
                                            foreach ($practical_marks as $assessment) {
                                                $total_assessment_marks += $assessment['marks'];
                                                $total_assessment_fullmarks += $assessment['max_marks'];
                                            }
                                            $total_assessment_mark = number_format($total_assessment_marks, 2);
                                            $schedule[$key]['total_assessment_marks'] = $total_assessment_mark;
                                            $schedule[$key]['total_assessment_fullmarks'] = $total_assessment_fullmarks;
                                        }
                                    } else if ($assessment_type == 'subject_wise' || $assessment_type == 'only_assessment') {
                                        $subjectwise_aseesment = $this->Exam_model->getExamSubjectskillsmarks($student_marks[0]['id']);
                                        //print_r($subjectwise_aseesment);exit;

                                    } else {
                                    }

                                    // echo $student_marks[0]['exam_marks'];
                                    $schedule[$key]['main_subject_marks'] = $student_marks[0]['exam_marks'];
                                    $marks_percent = ($student_marks[0]['exam_marks'] / $schedule[$key]['full_marks']) * 100;
                                    if (!empty($grade)) {
                                        foreach ($grade as $keys => $values) {
                                            if ($values['mark_from'] <= round($marks_percent) && $values['mark_to'] >= round($marks_percent)) {
                                                $schedule[$key]['grade'] = $values['grade_title'];
                                            }
                                        }
                                    }
                                } else {
                                }
                                $total_marks += $schedule[$key]['main_subject_marks'];
                                $out_of +=  $schedule[$key]['full_marks'];
                            }
                            $total_marks_percent = ($total_marks / $out_of) * 100;
                            if (!empty($grade)) {
                                foreach ($grade as $keys => $values) {
                                    if ($values['mark_from'] <= $total_marks_percent && $values['mark_to'] >= $total_marks_percent) {
                                        $overall_grade = $values['grade_title'];
                                    }
                                }
                            }

                            $exam_settings = $this->Common_model->fetch_all_table_new('exam_settings', array('fk_branchID' => $branchID, 'exam_name_id' => $exam));
                            $exam_data = $this->Common_model->fetch_all_table_new('exam_name', array('fk_branchID' => $branchID, 'id' => $exam));
                            $exam_type_data = $this->Common_model->fetch_all_table_new('exam_type', array('fk_branchID' => $branchID, 'id' => $exam_data[0]['exam_type_id']));
                            $academic_year = $this->Common_model->fetch_all_table_new('academy_years', array('fk_branchID' => $branchID, 'status' => 'Active'));
                            $start_date = $academic_year[0]['start_date'];
                            $end_date = $academic_year[0]['end_date'];
                            $settings = $this->Common_model->fetch_all_table_new('settings', array('fk_branchId' => $branchID));
                            $weeklyOff = json_decode($settings[0]['weekly_off']);
                            $holidays = $this->Attendace_model->getHolidays($branchID, $start_date, $end_date);
                            $total_working = $this->Attendace_model->getTotalWorkingDays($start_date, $end_date, $weeklyOff, $holidays);
                            $total_attendance = $this->Attendace_model->getTotalStudentAttendanceInAY($start_date, $end_date, $studentID, $branchID);
                        } else {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                'msg' => "Something went wrong please try again"
                            );
                        }

                        $Brand_info = $this->Exam_model->getbranchData($branchID, $session_id);
                        $arr = array(
                            'Status' => "Success",
                            'data' => $schedule,
                            'examDetails' => $examDetails,
                            'assesment_heading' => $filtered_assessment_marks,
                            'marks_details' => array("total_marks" => $total_marks, "out_of" => $out_of, 'overall_grade' => $overall_grade),
                            'grade' => $grade,
                            'student_Date' => $student_data,
                            'branch_data' => $Brand_info,
                            'total_working' => $total_working,
                            'student_attendance' => $total_attendance,
                            'exam_settings' => $exam_settings,
                            'exam_type_data' => $exam_type_data,
                            'msg' => "Here are all data"
                        );
                        // print_r($arr);exit;
                    } else {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => "No exam found or Exam not finished yet"
                        );
                    }
                } else {
                    http_response_code('400');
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

    public function getmarkssheetDetailsNew()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $studentID = $this->input->get('student_id');
            $exam_id = $this->input->get('exam_id');
            //$session_id = $this->input->get('session_id');
            $class_id = 690;//$this->input->get('class_id');
            $section_id = 180;//$this->input->get('section_id');
            $header = $this->input->request_headers();
            try {
                $data = array();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                // print_r($jwtData);exit;
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $session_id = $jwtData['active_session'];
                // echo $exam_id; exit;
                $data = $this->getstudentExammarks($branchID, $studentID, $exam_id, $session_id,$class_id,$section_id);
                //print_r($data);exit;

                $exam_type_id = @$data['exam_details'][0]['exam_type_id'];

                /*-------------------NOTE--------------------------------
                $exam_type_id=1 i.e Half Yearly Exam
                $exam_type_id=2 i.e Annual Exam
                -------------------NOTE------------------------- */

                $previousExam = array();
                if ($exam_type_id == 2) {
                    //    echo 22222; exit;
                    if ($getpreviousExam = $this->Exam_model->getpreviousExamid($exam_id, $session_id, $branchID, $studentID)) {
                        $previousExam = $this->getstudentExammarks($branchID, $studentID, $getpreviousExam[0]['exam_id'], $session_id,$class_id,$section_id);
                        //print_r($previousExam['marks_details']);exit;
                        //   $previousExam_exam_grade_percent= $previousExam['marks_details']['overall_grade_data']['grade_percent'];
                        //   $main_exam_grade_percent = $data['marks_details']['overall_grade_data']['grade_percent'];
                        //   $overall_grade_percent = ($previousExam_exam_grade_percent + $main_exam_grade_percent) / 2;
                        //   $grade = calculateGrade($branchID, round($overall_grade_percent));
                        //    $overall_grade = array('grade'=>$grade,'main_exam_grade_percent'=>$main_exam_grade_percent);
                    }
                }
                /*----------------GET Previous Exam Detials --------------------*/
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            // print_r($arr);exit;
            //echo json_encode($data);
            echo json_encode(array('Status' => "Success", 'data' => $data, 'previousExam' => $previousExam, 'exam_type' => $exam_type_id));
            exit;
        }
    }
    public function getmarkssheetDetailsV2()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $studentID = $this->input->get('student_id');
            $exam_id = $this->input->get('exam_id');
            $session_id = $this->input->get('session_id');
            $header = $this->input->request_headers();
            try {
                $data = array();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                // print_r($jwtData);exit;
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                // echo $exam_id; exit;


                $examGroup = $this->Exam_model->getExamGroup($exam_id);
                //print_r($examGroup);exit;


                foreach ($examGroup as $key => $exam) {
                    $exam_id = $exam['child_exam_id'];
                    //$dataexam = $this->getstudentExammarks($branchID, $studentID, $exam_id, $session_id);
                    // $data[$key]['data'] =  $dataexam;
                    // $data[$key]['exam_type'] = $dataexam['exam_details'][0]['exam_type_id'];
                }



                // $exam_type_id = $data['exam_details'][0]['exam_type_id'];

                // /*-------------------NOTE--------------------------------
                // $exam_type_id=1 i.e Half Yearly Exam
                // $exam_type_id=2 i.e Annual Exam
                // -------------------NOTE------------------------- */

                // $previousExam = array();
                // if ($exam_type_id == 2) {
                //     //    echo 22222; exit;
                //     if ($getpreviousExam = $this->Exam_model->getpreviousExamid($exam_id, $session_id, $branchID, $studentID)) {
                //         $previousExam = $this->getstudentExammarks($branchID, $studentID, $getpreviousExam[0]['exam_id'], $session_id);
                //     }
                // } else {
                // }
                //echo "<pre>";
                ///print_r($data);exit;
                /*----------------GET Previous Exam Detials --------------------*/
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            // print_r($arr);exit;

            echo json_encode(array('Status' => "Success", 'data' => $data));
            exit;
        }
    }
    // ************ For Testing***************



    // private function getstudentExammarks($branchID, $studentID, $examID, $session_id,$class_id,$section_id)
    // {
    //     $total_marks = 0;
    //     $out_of = 0;
    //     $all_total_assesment_marks = 0;
    //     $all_total_assesment_obtained_marks = 0;
    //     $overall_grade = 0;
    //     $filtered_assessment_marks = [];
    //     $subjectAssessmentdata = [];
    //     $total_main_exam_marks = 0;
    //     $total_minior_exam_marks = 0;
    //     $total_marks_percent = 0;
    //     $grade = NULL;
    //     $total_working = 0;
    //     $total_attendance = 0;
    //     $exam_settings = [];
    //     $exam_type_data = [];
    //     $exam_data = [];
    //     $remarks = '';
    //     $others = [];
    //     $overall_grade_data=[];
    //     $studentDetails = $this->Exam_model->getstudentlistbyclasssectionExamResult($branchID,$studentID,$class_id, $section_id,$examID,$session_id);
    //     echo json_encode($studentDetails);exit;

    // }
    





    private function getstudentExammarks($branchID, $studentID, $exam, $session_id)
    {
        $total_marks = 0;
        $out_of = 0;
        $all_total_assesment_marks = 0;
        $all_total_assesment_obtained_marks = 0;
        $overall_grade = 0;
        $filtered_assessment_marks = [];
        $subjectAssessmentdata = [];
        $total_main_exam_marks = 0;
        $total_minior_exam_marks = 0;
        $total_marks_percent = 0;
        $grade = NULL;
        $total_working = 0;
        $total_attendance = 0;
        $exam_settings = [];
        $exam_type_data = [];
        $exam_data = [];
        $remarks = '';
        $others = [];
        $overall_grade_data=[];
        $coscholasticgrade = $this->Common_model->fetch_all_table_new('gradecoscholastic', array('fk_branchID' => $branchID));
        $mainTotals = calculateTotalsForSubjectType($branchID, $exam, $studentID, 'Main');
        $total_main_exam_marks = $mainTotals['total'];
        $additionalTotals = calculateTotalsForSubjectType($branchID, $exam, $studentID, 'Additional');
        $total_minior_exam_marks = $additionalTotals['total'];
        $notAssignedSubjectids = $this->Academy_model->removeAssignStudentSubject($branchID, $studentID, $session_id);
        if ($student_data = $this->Exam_model->getstudentdatabyExams($branchID, $studentID)) {
            $coscholastic_category = coscholastic_category($branchID, $student_data[0]['class_id'], $studentID, $exam);
            if ($examDetails = $this->Exam_model->getExamDetails($branchID, $exam)) {
                $assessment_type = $examDetails[0]['assessment_type'];
                $assessment_id = $examDetails[0]['assessment_id'];
                
                
                
                if ($schedule = $this->Exam_model->getexamSceduleDetailsdetailsNew($branchID, $exam, $studentID, $student_data[0]['class_id'], $student_data[0]['section_id'], $notAssignedSubjectids)) {
    



                    if ($grade = $this->Exam_model->getgrade($branchID)) {
                        $grade = $grade;
                    } else {
                        $grade = [];
                    }
                    //print_r($schedule);exit;
                    foreach ($schedule as $key => $examSchedule) {
                        //print_r($examSchedule);
                        // ***********Check the Student Attendance*********
                        if($exam_practical= $this->Exam_model->getPractical_full_marks($examSchedule))
                        {
                            $schedule[$key]['practical_full_marks']=$exam_practical['practical_full_marks'];
                        }
                        $schedule[$key]['theory_subject_marks'] = 0;
                        $schedule[$key]['practical_subject_marks'] = 0;
                        $schedule[$key]['grade'] = '';
                        $student_marks = $this->Exam_model->getexamStudentMarks($branchID, $exam, $examSchedule['classes_id'], $examSchedule['subjects_id'], $examSchedule['fk_section_id'], $studentID);
                        $schedule[$key]['theroy_attendance'] = @$student_marks[0]['status'];
                        $schedule[$key]['practical_attendance'] = @$student_marks[0]['practical_attendance'];
                        if (count($student_marks) > 0) {
                            if ($practical_marks = $this->Exam_model->getExamAssesmentmarks($student_marks[0]['id'], $student_marks[0]['fk_assement_type_id'])) {
                                $schedule[$key]['assement_marks'] = $practical_marks;
                                $total_assessment_marks = 0;
                                $total_assessment_fullmarks = 0;
                                foreach ($practical_marks as $assessment) {
                                    $total_assessment_marks += $assessment['marks'];
                                    $total_assessment_fullmarks += $assessment['max_marks'];
                                }
                                $total_assessment_mark = number_format($total_assessment_marks, 2);
                                $schedule[$key]['total_assessment_marks'] = $total_assessment_mark;
                                $schedule[$key]['total_assessment_fullmarks'] = $total_assessment_fullmarks;
                                if ($examSchedule['subject_type'] == 'Main' && $examSchedule['is_main_additional'] == 'False') {
                                    $all_total_assesment_marks += $total_assessment_fullmarks;
                                    $all_total_assesment_obtained_marks += $total_assessment_mark;
                                }
                            }
                            if (($student_marks[0]['exam_marks'] != 0 || !empty($student_marks[0]['exam_marks']))) {
                                $schedule[$key]['theory_subject_marks'] = $student_marks[0]['exam_marks'];
                                $schedule[$key]['highest_theory_marks'] = $student_marks[0]['highest_exam_marks'];
                                
                                if ($examSchedule['subject_type'] === 'Additional') {
                                    if ($examSchedule['is_theory'] == "yes" &&  $schedule[$key]['full_marks'] != 0 &&  $schedule[$key]['full_marks'] != '') {
                                        $marks_percent = ($student_marks[0]['exam_marks'] / $schedule[$key]['full_marks']) * 100;
                                    }
                                    if ($examSchedule['is_practical'] == "yes" &&  $schedule[$key]['practical_full_marks'] !== 0 &&  $schedule[$key]['practical_full_marks'] !== '') {
                                        $marks_percent = ($student_marks[0]['exam_marks'] / $schedule[$key]['practical_full_marks']) * 100;
                                    }
                                    $schedule[$key]['grade'] =  calculateGrade($branchID, round($marks_percent));
                                } else {
                                    if (!isset($total_assessment_mark) || !isset($total_assessment_fullmarks)) {
                                        //echo 2;
                                        if ($student_marks[0]['exam_marks'] != 0 && $schedule[$key]['full_marks'] != 0 && $student_marks[0]['exam_marks'] != '' && $schedule[$key]['full_marks'] != '') {
                                            $marks_percent = ($student_marks[0]['exam_marks'] / $schedule[$key]['full_marks']) * 100;
                                        } else {
                                            $marks_percent = 0;
                                        }
                                    } else {
                                        $totalfull_marks_total_assessment_fullmarks = $schedule[$key]['full_marks'] + $total_assessment_fullmarks;
                                        if ($totalfull_marks_total_assessment_fullmarks != 0 && $total_assessment_fullmarks != '') {
                                            $marks_percent = (($student_marks[0]['exam_marks'] + $total_assessment_mark) / ($totalfull_marks_total_assessment_fullmarks)) * 100;
                                        } else {
                                            $marks_percent = 0;
                                        }
                                    }        
                                }
                            }else{
                                if(@$totalfull_marks_total_assessment_fullmarks != 0 && @$total_assessment_fullmarks != ''){
                                    $marks_percent = (($student_marks[0]['exam_marks'] + @$total_assessment_mark) / (@$totalfull_marks_total_assessment_fullmarks)) * 100;
                                }else{
                                    $marks_percent = 0;
                                }

                            }
                            $schedule[$key]['grade'] =  calculateGrade($branchID, round($marks_percent));
                            if (($student_marks[0]['practical_marks'] != 0 || !empty($student_marks[0]['practical_marks'])) && (empty($student_marks[0]['exam_marks']) || $student_marks[0]['exam_marks'] == 0)) {
                                $schedule[$key]['practical_subject_marks'] = $student_marks[0]['practical_marks'];
                                $schedule[$key]['highest_practical_marks'] = $student_marks[0]['highest_practical_marks'];
                                if (!isset($total_assessment_mark) || !isset($total_assessment_fullmarks)) {
                                    if ($assessment_type != 'only_assessment') {
                                        if (@$schedule[$key]['is_practical'] == 'yes' && @$schedule[$key]['practical_full_marks'] != 0 && @$schedule[$key]['practical_full_marks'] != '') {
                                            $marks_percent = (@$student_marks[0]['practical_marks'] / @$schedule[$key]['practical_full_marks']) * 100;
                                        } else {
                                            $marks_percent = 0;
                                        }
                                    }
                                } else {
                                    if((@$schedule[$key]['practical_full_marks'] + @$total_assessment_fullmarks) != 0){
                                        @$marks_percent = ((@$student_marks[0]['practical_marks'] + @$total_assessment_mark) / (@$schedule[$key]['practical_full_marks'] + @$total_assessment_fullmarks)) * 100;
                                    }else{
                                        @$marks_percent = 0;
                                    }
                                }
                                $schedule[$key]['grade'] =  calculateGrade($branchID, round($marks_percent));
                            } else if (($student_marks[0]['practical_marks'] != 0 || !empty($student_marks[0]['practical_marks'])) && (!empty($student_marks[0]['exam_marks']) || $student_marks[0]['exam_marks'] != 0)) {
                                $schedule[$key]['theory_subject_marks'] = $student_marks[0]['exam_marks'];
                                $schedule[$key]['practical_subject_marks'] = $student_marks[0]['practical_marks'];
                                $schedule[$key]['highest_theory_marks'] = $student_marks[0]['highest_exam_marks'];
                                $schedule[$key]['highest_practical_marks'] = $student_marks[0]['highest_practical_marks'];
                                $total_obtained_marks = $student_marks[0]['exam_marks'] + $student_marks[0]['practical_marks'];
                                if (!isset($total_assessment_mark) || !isset($total_assessment_fullmarks)) {
                                    $marks_percent_theory = ($total_obtained_marks / ($schedule[$key]['full_marks'] + $schedule[$key]['practical_full_marks'])) * 100;
                                } else {
                                    $total_full_marks = ($schedule[$key]['full_marks'] + $schedule[$key]['practical_full_marks']) + $total_assessment_fullmarks;
                                    $marks_percent_theory = (($total_obtained_marks + $total_assessment_mark) / ($total_full_marks)) * 100;
                                }
                                if ($examSchedule['subject_type'] === 'Main') {
                                    $schedule[$key]['grade'] =  calculateGrade($branchID, round($marks_percent_theory));
                                }
                            }
                            if ($assessment_type == 'subject_wise' || $assessment_type == 'only_assessment') {
                                //    echo 11111; exit;
                                $subjects_id = $examSchedule['subjects_id'];
                                if ($subjectAssessmentMarks = $this->Exam_model->getSubjectAssessment($studentID, $subjects_id, $exam)) {
                                    $total_assessment_marks = 0;
                                    foreach ($subjectAssessmentMarks as $keyAssessment => $assessment) {
                                        if ($assessment['skill_type'] == 'Regular') {
                                            $total_assessment_marks += $assessment['marks'];
                                        }
                                    }
                                    foreach ($subjectAssessmentMarks as $assessment_key => $total_assessment_marks_val) {
                                        if ($total_assessment_marks_val['fk_subject_id'] == $subjects_id) {
                                            $subjectAssessmentMarks[$assessment_key]['total_assessment_marks'] = $total_assessment_marks;
                                        }
                                    }
                                    $schedule[$key]['total_assessment_marks'] = $total_assessment_marks;
                                    $schedule[$key]['assessment_full_marks'] = $subjectAssessmentMarks[0]['assessment_full_marks'];
                                    array_push($subjectAssessmentdata, $subjectAssessmentMarks);
                                }
                            }
                        } else {
                            $assement_marks = $this->Exam_model->getassement_hedings($exam, $examSchedule['classes_id'], $examSchedule['subjects_id']);
                            $filtered_assessment_marks = $assement_marks;
                            $total_assessment_marks = 0;
                            $total_assessment_fullmarks = 0;
                            foreach ($assement_marks as $keyassment => $assessment) {
                                $assement_marks[$keyassment]['marks'] = 0;
                                $total_assessment_marks += 0;
                                $total_assessment_fullmarks += $assessment['max_marks'];
                            }
                            $schedule[$key]['assement_marks'] = $assement_marks;
                            $total_assessment_mark = number_format($total_assessment_marks, 2);
                            $schedule[$key]['total_assessment_marks'] = $total_assessment_mark;
                            $schedule[$key]['total_assessment_fullmarks'] = $total_assessment_fullmarks;
                            $all_total_assesment_marks += $total_assessment_fullmarks;
                            $all_total_assesment_obtained_marks += $total_assessment_mark;
                            if ($assessment_type == 'subject_wise' || $assessment_type == 'only_assessment') {
                                $subjects_id = $examSchedule['subjects_id'];
                                if ($subjectAssessmentMarks = $this->Exam_model->getSubjectAssessment($studentID, $subjects_id, $exam)) {
                                    array_push($subjectAssessmentdata, $subjectAssessmentMarks);
                                }
                            }
                        }
                        if ($examSchedule['subject_type'] == 'Main' && $examSchedule['is_main_additional'] == 'False') {
                            
                            $total_marks += $schedule[$key]['theory_subject_marks'];
                            $out_of +=  $schedule[$key]['full_marks'];
                        }
                    }
                    //exit;
                    $total_marks . "/" . $out_of;
                    if (isset($total_assessment_mark) && !empty($total_assessment_mark) && isset($total_assessment_fullmarks) && !empty($total_assessment_fullmarks)) {
                        //echo 333333333333333333; exit;    
                        $total_marks += $all_total_assesment_obtained_marks;
                        $out_of += $all_total_assesment_marks;
                    }
                    if($out_of != 0){
                        $total_marks_percent = ($total_marks / $out_of) * 100;
                    }else{
                        $total_marks_percent = 0;
                    }
                    $overall_grade =  calculateGrade($branchID, round($total_marks_percent));

                    $overall_grade_data =array(
                        'overall_grade'=>$overall_grade,
                        'grade_percent'=>$total_marks_percent,
                        'total_marks'=>$total_marks,
                        'out_of'=>$out_of
                    ); 


                    //$exam_settings = $this->Common_model->fetch_all_table_new('exam_settings', array('fk_branchID' => $branchID, 'exam_name_id' => $exam, 'class_id' => $student_data[0]['class_id'], 'section_id' => $student_data[0]['section_id']));
                    // Noo Need to call for Every Student
                    $exam_settings = $this->Exam_model->exam_settings( $branchID, $exam, $student_data[0]['class_id'], $student_data[0]['section_id']);
                    if ($remarksData =  $this->Common_model->getdatabyID('student_exam_remarks', array("fk_student_id" => $studentID, "fk_exam_id" => $exam))) {
                        $remarks = $remarksData[0]['exam_remarks'];
                        $others = $remarksData;
                    } else {
                        $remarks = "";
                    }
                    $exam_data = $this->Common_model->fetch_all_table_new('exam_name', array('fk_branchID' => $branchID, 'id' => $exam));
                    $exam_type_data = $this->Common_model->fetch_all_table_new('exam_type', array('fk_branchID' => $branchID, 'id' => $exam_data[0]['exam_type_id']));
                } else {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => "Something went wrong please try again"
                    );
                }
                $Brand_info = $this->Exam_model->getbranchData($branchID, $session_id);
                $filtered_assessment_heading = $this->Exam_model->assement_heading($assessment_id);
                $arr = array(
                    'Status' => "Success",
                    'data' => array_values($schedule),
                    'subjectAssessmentMarks' => $subjectAssessmentdata,
                    'assesment_heading' => $filtered_assessment_heading,
                    'marks_details' => array("total_marks" => $total_marks, "total_main_exam_marks" => $total_main_exam_marks, "total_minior_exam_marks" => $total_minior_exam_marks, "out_of" => $out_of, 'overall_grade' => $overall_grade,'overall_grade_data'=>$overall_grade_data, 'total_marks_percent' => number_format($total_marks_percent, 2), 'verdict' => 'Pass'),
                    'grade' => $grade,
                    'coscholastic_grade' => $coscholasticgrade,
                    'student_Date' => $student_data,
                    'coscholastic' => $coscholastic_category,
                    'branch_data' => $Brand_info,
                    'exam_settings' => $exam_settings,
                    'exam_type_data' => $exam_type_data,
                    'exam_details' => $exam_data,
                    'remarks' => $remarks,
                    'parents_meetings' => $others,
                    'msg' => "Here are all data"
                );
            } else {
                http_response_code('200');
                $arr = array(
                    'Status' => "Failed",
                    'data' => [],
                    'msg' => "No exam found or Exam not finished yet"
                );
            }
            return $arr;
        }
    }




}
