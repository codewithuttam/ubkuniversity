<?php
require_once APPPATH . '/libraries/CreatorJwt.php';
require_once APPPATH . 'libraries/student/StudentPanelController.php';
require_once APPPATH . 'libraries/student/StudentPanelService.php';

// getAdmitCard and getTranscript: docs/api/student-panel-services.md sections 4 and 5.
class StudentExam extends StudentPanelController
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('StudentModel');
        $this->load->model('ExamModel');
        $this->load->model('CommonModel');
        $this->load->model('AttendaceModel');
    }

    public function index()
    {
      $this->validateRequest('GET');
            try {
              $jwtData = $this->getJwtData();
                if ($jwtData['role'] == 'student') {
                    $student_id = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $sessionID = $jwtData['active_session'];

                    if ($exam = $this->ExamModel->getStudentExam($student_id, $sessionID, $branchID)) {
                        if (isset($exam) || is_array($exam)) {
                            foreach ($exam as $key => $exams) {
                                $schedule = $this->ExamModel->getStudentExamschedule($exams['id'], $student_id);

                                $exam[$key]["schedule"] = $schedule;
                            }
                        }
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $exam);
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    }


                    echo json_encode($arr);
                    exit;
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

    public function getStudentPastExams()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
              $jwtData = $this->getJwtData();
                if ($jwtData['role'] == 'student') {
                    $student_id = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $sessionID = $jwtData['active_session'];
                    if ($exam = $this->ExamModel->getPastStudentExam($student_id, $sessionID, $branchID)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $exam);
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    }
                    echo json_encode($arr);
                    exit;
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
    }

    public function getMarkSheetDetailsNew()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $exam = $this->input->get('exam_id');
           
            $header = $this->input->request_headers();
            try {
              $jwtData = $this->getJwtData();
                if ($jwtData['role'] == 'student') {
                    $studentID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                 $session_id = $jwtData['active_session'];
                $total_marks = 0;
                $out_of = 0;
                $all_total_assesment_marks = 0;
                $all_total_assesment_obtained_marks = 0;
                if ($student_data = $this->ExamModel->getstudentdatabyIDs($branchID, $studentID)) {
                    if ($this->ExamModel->getExamDetails($branchID, $exam)) {
                        if ($schedule = $this->ExamModel->getexamSceduleDetailsdetailsNew($branchID, $exam, $studentID, $student_data[0]['class_id'], $student_data[0]['section_id'])) {
                            $grade = $this->ExamModel->getgrade($branchID);
                            foreach ($schedule as $key => &$item) {
                                if (!empty($schedule[$key + 1])) {
                                    if ($schedule[$key]['subjects_id'] == $schedule[$key + 1]['subjects_id']) {
                                        if ((empty($schedule[$key]['practical_full_marks']) || $schedule[$key]['practical_full_marks'] == 0) && (empty($schedule[$key]['practical_pass_marks']) || $schedule[$key]['practical_pass_marks'] == 0)) {
                                            $schedule[$key]['practical_full_marks'] = $schedule[$key + 1]['practical_full_marks'];
                                            $schedule[$key]['practical_pass_marks'] = $schedule[$key + 1]['practical_pass_marks'];
                                            $schedule[$key]['practical_start_to'] = $schedule[$key + 1]['start_to'];
                                            $schedule[$key]['practical_end_from'] = $schedule[$key + 1]['end_from'];
                                            $schedule[$key]['practical_date_of_exam'] = $schedule[$key + 1]['date_of_exam'];
                                            $schedule[$key]['practical_room_no'] = $schedule[$key + 1]['room_no'];
                                            unset($schedule[$key + 1]);
                                        }
                                    }
                                }
                            }
                            $filtered_assessment_marks = [];
                            foreach ($schedule as $key => $examSchedule) {
                                if ($attendance_data = $this->AttendaceModel->student_attendances_check($examSchedule['date_of_exam'], $student_data[0]['student_session_id'], $branchID)) {
                                    $schedule[$key]['attendance'] = $attendance_data[0]['type'];
                                } else {
                                    $schedule[$key]['attendance'] = 'Absent';
                                }
                                $schedule[$key]['theory_subject_marks'] = 0;
                                $schedule[$key]['practical_subject_marks'] = 0;
                                $schedule[$key]['grade'] = '';
                                $student_marks = $this->ExamModel->getexamStudentMarks($branchID, $exam, $examSchedule['classes_id'], $examSchedule['subjects_id'], $examSchedule['fk_section_id'], $studentID);
                                if (!empty($student_marks)) {
                                    if ($practical_marks = $this->ExamModel->getExamAssesmentmarks($student_marks[0]['id'])) {
                                        foreach ($practical_marks as $k => $asses) {
                                            $filtered_assessment_marks[$k] = array(
                                                'id' => $asses['id'],
                                                'title' => $asses['title'],
                                                'max_marks' => $asses['max_marks']
                                            );
                                        }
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
                                        $all_total_assesment_marks += $total_assessment_fullmarks;
                                        $all_total_assesment_obtained_marks += $total_assessment_mark;
                                    }

                                    if (($student_marks[0]['exam_marks'] != 0 || !empty($student_marks[0]['exam_marks'])) && (empty($student_marks[0]['practical_marks']) || $student_marks[0]['practical_marks'] == 0)) {
                                        $schedule[$key]['theory_subject_marks'] = $student_marks[0]['exam_marks'];
                                        $schedule[$key]['only_theory'] = true;
                                        $schedule[$key]['only_practical'] = false;

                                        if (!isset($total_assessment_mark) || !isset($total_assessment_fullmarks)) {
                                            $marks_percent = ($student_marks[0]['exam_marks'] / $schedule[$key]['full_marks']) * 100;
                                        } else {
                                            $marks_percent = (($student_marks[0]['exam_marks'] + $total_assessment_mark) / ($schedule[$key]['full_marks'] + $total_assessment_fullmarks)) * 100;
                                        }

                                        if (!empty($grade)) {
                                            foreach ($grade as  $values) {
                                                if ($values['mark_from'] <= round($marks_percent) && $values['mark_to'] >= round($marks_percent)) {
                                                    $schedule[$key]['grade'] = $values['grade_title'];
                                                }
                                            }
                                        }
                                    } elseif (($student_marks[0]['practical_marks'] != 0 || !empty($student_marks[0]['practical_marks'])) && (empty($student_marks[0]['exam_marks']) || $student_marks[0]['exam_marks'] == 0)) {
                                        $schedule[$key]['practical_subject_marks'] = $student_marks[0]['practical_marks'];
                                        $schedule[$key]['only_theory'] = false;
                                        $schedule[$key]['only_practical'] = true;

                                        if (!isset($total_assessment_mark) || !isset($total_assessment_fullmarks)) {
                                            $marks_percent = ($student_marks[0]['practical_marks'] / $schedule[$key]['practical_full_marks']) * 100;
                                        } else {
                                            $marks_percent = (($student_marks[0]['practical_marks'] + $total_assessment_mark) / ($schedule[$key]['practical_full_marks'] + $total_assessment_fullmarks)) * 100;
                                        }

                                        if (!empty($grade)) {
                                            foreach ($grade as $keys => $values) {
                                                if ($values['mark_from'] <= round($marks_percent) && $values['mark_to'] >= round($marks_percent)) {
                                                    $schedule[$key]['grade'] = $values['grade_title'];
                                                }
                                            }
                                        }
                                    } elseif (($student_marks[0]['practical_marks'] != 0 || !empty($student_marks[0]['practical_marks'])) && (!empty($student_marks[0]['exam_marks']) || $student_marks[0]['exam_marks'] != 0)) {

                                        $schedule[$key]['theory_subject_marks'] = $student_marks[0]['exam_marks'];
                                        $schedule[$key]['practical_subject_marks'] = $student_marks[0]['practical_marks'];
                                        $schedule[$key]['only_theory'] = true;
                                        $schedule[$key]['only_practical'] = true;
                                        $total_obtained_marks = $student_marks[0]['exam_marks'] + $student_marks[0]['practical_marks'];
                                        if (!isset($total_assessment_mark) || !isset($total_assessment_fullmarks)) {
                                            $marks_percent_theory = ($total_obtained_marks / ($schedule[$key]['full_marks'] + $schedule[$key]['practical_full_marks'])) * 100;
                                        } else {
                                            $marks_percent_theory = (($total_obtained_marks + $total_assessment_mark) / ($schedule[$key]['full_marks'] + $schedule[$key]['practical_full_marks'] + $total_assessment_fullmarks)) * 100;
                                        }

                                        if (!empty($grade)) {
                                            foreach ($grade as $keys => $values) {
                                                if ($values['mark_from'] <= round($marks_percent_theory) && $values['mark_to'] >= round($marks_percent_theory)) {
                                                    $schedule[$key]['grade'] = $values['grade_title'];
                                                }
                                            }
                                        }
                                    }
                                }
                                $total_marks += $schedule[$key]['theory_subject_marks'] + $schedule[$key]['practical_subject_marks'];
                                $out_of +=  $schedule[$key]['full_marks'] + $schedule[$key]['practical_full_marks'];
                            }
                            if (isset($total_assessment_mark) && !empty($total_assessment_mark) && isset($total_assessment_fullmarks) && !empty($total_assessment_fullmarks)) {
                                $total_marks += $all_total_assesment_obtained_marks;
                                $out_of += $all_total_assesment_marks;
                            }

                            $total_marks_percent = ($total_marks / $out_of) * 100;
                            $overall_grade = 0;
                            if (!empty($grade)) {
                                foreach ($grade as $keys => $values) {
                                    if ($values['mark_from'] <= round($total_marks_percent) && $values['mark_to'] >= round($total_marks_percent)) {
                                        $overall_grade = $values['grade_title'];
                                        $verdict = ($values['mark_from'] == 0) ? 'Fail' : 'Pass';
                                    }
                                }
                            }

                            $exam_settings = $this->CommonModel->fetch_all_table_new('exam_settings', array('fk_branchID' => $branchID, 'exam_name_id' => $exam));

                            $exam_data = $this->CommonModel->fetch_all_table_new('exam_name', array('fk_branchID' => $branchID, 'id' => $exam));

                            $exam_type_data = $this->CommonModel->fetch_all_table_new('exam_type', array('fk_branchID' => $branchID, 'id' => $exam_data[0]['exam_type_id']));

                            $academic_year = $this->CommonModel->fetch_all_table_new('academy_years', array('fk_branchID' => $branchID, 'status' => 'Active'));

                            $start_date = $academic_year[0]['start_date'];
                            $end_date = $academic_year[0]['end_date'];
                            $settings = $this->CommonModel->fetch_all_table_new('settings', array('fk_branchId' => $branchID));
                            $weeklyOff = json_decode($settings[0]['weekly_off']);
                            $holidays = $this->AttendaceModel->getHolidays($branchID, $start_date, $end_date);
                            $total_working = $this->AttendaceModel->getTotalWorkingDays($start_date, $end_date, $weeklyOff, $holidays);
                            $total_attendance = $this->AttendaceModel->getTotalStudentAttendanceInAY($start_date, $end_date, $studentID, $branchID);
                        } else {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                'msg' => "Something went wrong please try again"
                            );
                        }
                        $brand_info = $this->ExamModel->getbranchData($branchID, $session_id);
                        $arr = array(
                            'Status' => "Success",
                            'data' => array_values($schedule),
                            'assesment_heading' => $filtered_assessment_marks,
                            'marks_details' => array("total_marks" => $total_marks, "out_of" => $out_of, 'overall_grade' => $overall_grade, 'total_marks_percent' => number_format($total_marks_percent, 2), 'verdict' => $verdict),
                            'grade' => $grade,
                            'student_Date' => $student_data,
                            'branch_data' => $brand_info,
                            'total_working' => $total_working,
                            'student_attendance' => $total_attendance,
                            'exam_settings' => $exam_settings,
                            'exam_type_data' => $exam_type_data,
                            'exam_details' => $exam_data,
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
            exit;
        }
    }

    /** GET StudentExam/getAdmitCard?exam_id=12 : the student's own hall ticket */
    public function getAdmitCard()
    {
        $this->run('GET', function (array $s): array {
            $examId = (string) $this->input->get('exam_id');
            if (!ctype_digit($examId) || (int) $examId <= 0) {
                throw StudentPanelException::invalid('exam_id is required.');
            }

            return [$this->panelService()->admitCard($s, (int) $examId), 'Hall ticket.'];
        });
    }

    /** GET StudentExam/getTranscript : results of every finished exam, all sessions */
    public function getTranscript()
    {
        $this->run('GET', fn (array $s): array => [$this->panelService()->transcript($s), 'Transcript.']);
    }

    private function panelService(): StudentPanelService
    {
        $this->load->model('StudentPanelModel');

        return new StudentPanelService($this->StudentPanelModel, $this->db);
    }
}
