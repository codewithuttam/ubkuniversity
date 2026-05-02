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

class ExamDetails extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('ExamModel');
        $this->load->model('CommonModel');
        $this->load->model('AttendaceModel');
        $this->load->model('AcademyModel');
    }
    public function examdropdown()
    {
        $this->validateRequest('GET');
        $class = $this->input->get('class_id');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            $sessionID = $jwtData['active_session'];
            $options = $this->ExamModel->getExamdropdown($branchID, $class, null, $sessionID);
            http_response_code('200');
            echo json_encode($options);
            exit;
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }
    /* -------- Teacher App  bp  ------------*/
    public function getstudentlistforExamAssesment()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $examID = $this->input->get('exam_id');
            $subjectID = $this->input->get('subject_id');
            $session_id = $this->input->get('session_id');
            if ($jwtData['role'] == 'school') {
                $staffID = '';
                $branchID = $jwtData['ID'];
            } else {
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
            }
            $exam_grade = $this->CommonModel->fetch_all_table_new('exam_grade', array("fk_branchID" => $branchID));
            $exam_schedules = $this->ExamModel->exam_schedulesNew($branchID, $section_id, $class_id, $subjectID, $examID, $staffID);
            if ($data = $this->ExamModel->getexambyIDsubject($subjectID, $examID, $class_id)) {
                if ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'Exam_wise') {
                    if ($assesment = $this->ExamModel->getExamAssesment($examID)) {
                        $assesment_type = $this->ExamModel->getExamAssesmenttype($assesment[0]['assesment_id']);
                        if ($assesment_type) {
                            $data[0]["assesment_type"] = $assesment_type;
                        }
                        $data[0]["assesment"] = $assesment;
                    }
                } else if ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'subject_wise') {
                    if ($assesment = $this->ExamModel->getExamAssesment($examID)) {
                        $assesment_type = $this->ExamModel->getsubjectAssesmenttype($assesment[0]['assesment_id'], $subjectID);
                        if ($assesment_type) {
                            $data[0]["assesment_type"] = $assesment_type;
                        }
                        $data[0]["assesment"] = $assesment;
                    }
                } else if ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'only_assessment') {
                    if ($assesment = $this->ExamModel->getExamAssesment($examID)) {
                        $assesment_type = $this->ExamModel->getsubjectAssesmenttype($assesment[0]['assesment_id'], $subjectID);
                        if ($assesment_type) {
                            $data[0]["assesment_type"] = $assesment_type;
                        }
                        $data[0]["assesment"] = $assesment;
                    }
                } else {
                    $data[0]["assesment"] = null;
                }
                $template_details = $this->ExamModel->templeteDetails_branch($class_id);
                $data[0]["template_details"] = $template_details;

                if (count($data) > 1) {
                    foreach ($data as $key => $dt) {
                        if (!empty($dt['practical_full_marks'])) {
                            $data[0]['practical_full_marks'] = $dt['practical_full_marks'];
                        }
                        if (!empty($dt['practical_pass_marks'])) {
                            $data[0]['practical_pass_marks'] = $dt['practical_pass_marks'];
                        }
                    }
                }
                if ($studentdata = $this->ExamModel->getstudentlist($branchID, $section_id, $class_id, $subjectID, $examID, $staffID, $session_id)) {
                    foreach ($studentdata as $key => $val) {


                        if ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'Exam_wise') {
                            $practical_marks = $this->ExamModel->getpractical_marks($val['exam_type_marks_id']);
                            $studentdata[$key]['assement_marks'] = $practical_marks;
                        } else if ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'subject_wise') {
                            $subject_assessment_marks = $this->ExamModel->getsubject_assessment_marks($val['exam_type_marks_id']);
                            $studentdata[$key]['assement_marks'] = $subject_assessment_marks;
                        } else if ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'only_assessment') {
                            $subject_assessment_marks = $this->ExamModel->getsubject_assessment_marks($val['exam_type_marks_id']);
                            $studentdata[$key]['assement_marks'] = $subject_assessment_marks;
                        }
                    }

                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'exam_details' => $data,
                        'data' => $studentdata,
                        'exam_grade' => $exam_grade
                    );
                } else {
                    $arr = array(
                        'Status' => "Success",
                        'exam_details' => $data,
                        'exam_grade' => $exam_grade,
                        'data' => [],
                        'msg' => "Subject Not Assigned In This Exam."
                    );
                }
            } else {
                $arr = array(
                    'Status' => "Failed",
                    'data' => [],
                    'msg' => "No Exam found."
                );
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            exit;
        }
    }
    /* --------- BAPPA:: studentListforExamV2 separate controller for teacher web app --*/
    public function getstudentlistforExamV2()
    {

        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $staffID = '';
                $branchID = $jwtData['ID'];
            } else {
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
            }
            $class_id = $this->input->get('class_id');
            $examID = $this->input->get('exam_id');
            $subjectID = $this->input->get('subject_id');
            $session_id = $this->input->get('session_id');
            $exam_schedules = $this->ExamModel->exam_schedulesNewV2($branchID, $class_id, $subjectID, $examID, $staffID);

            if ($data = $this->ExamModel->getexambyIDsubject($subjectID, $examID, $class_id)) {
                if ($data[0]['Isassessment'] == 'Yes') {
                    if ($assesment = $this->ExamModel->getExamAssesment($examID)) {
                        $assesment_type = $this->ExamModel->getExamAssesmenttype($data[0]['assessment_type']);
                        if ($assesment_type) {
                            $data[0]["assesment_type"] = $assesment_type;
                        }
                        $data[0]["assesment"] = $assesment;
                    }
                } else {
                    $data[0]["assesment"] = null;
                }
                foreach ($data as $key => &$dt) {
                    if (isset($data[$key + 1])) {
                        if ($data[$key]['subjects_id'] == $data[$key + 1]['subjects_id']) {
                            if (empty($data[$key]['practical_full_marks']) && empty($data[$key]['practical_pass_marks'])) {
                                $data[$key]['practical_full_marks'] = $data[$key + 1]['practical_full_marks'];
                                $data[$key]['practical_pass_marks'] = $data[$key + 1]['practical_pass_marks'];
                                unset($data[$key + 1]);
                            }
                        }
                    }
                    if (empty($data[$key]['full_marks']) && empty($data[$key]['passing_marks'])) {
                        $data[$key]['full_marks'] = $data[$key]['practical_full_marks'];
                        $data[$key]['passing_marks'] = $data[$key]['practical_pass_marks'];
                    }
                }

                if ($studentdata = $this->ExamModel->getstudentlistV2($branchID, $class_id, $subjectID, $examID, $staffID, $session_id)) {
                    foreach ($studentdata as $key => $val) {
                        if ($attendance_data = $this->AttendaceModel->student_attendances_check($exam_schedules[0]['date_of_exam'], $val['student_session_id'], $branchID)) {
                            $studentdata[$key]['attendance'] = $attendance_data[0]['type'];
                        } else {
                            $studentdata[$key]['attendance'] = 'NO Attendance';
                        }
                        $student_marks = $this->ExamModel->getexamStudentMarks($branchID, $examID, $class_id, $subjectID, $val['id']);
                        if (count($student_marks) > 0) {
                            if ($practical_marks = $this->ExamModel->getpractical_marks($student_marks[0]['id'])) {
                                $studentdata[$key]['assement_marks'] = $practical_marks;
                            }
                            $studentdata[$key]['main_subject_marks'] = $student_marks[0]['exam_marks'];
                            $studentdata[$key]['practical_subject_marks'] = $student_marks[0]['practical_marks'];
                            $studentdata[$key]['assement_type_id'] = $student_marks[0]['fk_assement_type_id'];
                        }
                    }
                    //exit;
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'exam_details' => $data,
                        'data' => $studentdata,
                    );
                } else {
                    $arr = array(
                        'Status' => "Success",
                        'exam_details' => $data,
                        'data' => [],
                        'msg' => "Subject Not Assigned In This Exam."
                    );
                }
            } else {
                $arr = array(
                    'Status' => "Failed",
                    'data' => [],
                    'msg' => "No Exam found."
                );
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => 'Invalid or expired token. ' . $e . ''));
            exit;
        }
    }
    /* -------------------------- END ---------------- */
    public function addexamMarks()
    {
        $this->validateRequest('POST');
        $params = json_decode(file_get_contents('php://input'), true);
        try {

            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            $exam_type =  $this->input->get('isFinalExam');
            if ($exam_type == 'true') {
                if ($this->ExamModel->addfinalexamMarks($params, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => []);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } else {
                if ($this->ExamModel->addexamMarks($params, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => []);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            }
            echo json_encode($arr);
            exit;
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }
    public function addexamMarksV2()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            $params = json_decode(file_get_contents('php://input'), true);
            $assessment_type =  @$params['assessment_type'];
            $exam_id = $params['exam_id'];
            $subject_id = $params['subject_id'];
            $section_id = $params['section_id'];
            $exam_schedule_id = $params['exam_schedule_id'];
            $isassessment = @$params['Isassessment'];

            if (empty($exam_id) || empty($subject_id) || empty($section_id) || empty($exam_schedule_id)) {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "Please fill all the fields");
                echo json_encode($arr);
                exit;
            }
            if ($assessment_type == 'Exam_wise' && $isassessment == 'Yes') {
                if ($this->ExamModel->addexamMarksV2($params, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => []);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } elseif ($assessment_type == 'subject_wise' && $isassessment == 'Yes') {
                if ($this->ExamModel->addexamMarkssubjectwiseAssementV2($params, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [],);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } elseif ($assessment_type == 'only_assessment' && $isassessment == 'Yes') {
                if ($this->ExamModel->addexamMarkssubjectwiseAssementV2($params, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => []);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } else {
                if ($this->ExamModel->addexamMarksMainSubject($params, $branchID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => []);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            }
            echo json_encode($arr);
            exit;
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }
    public function getSubjectsaccordingtoExam()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $examID = $this->input->get('exam_id');
            $classID = $this->input->get('class_id');
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            if ($subject_data = $this->ExamModel->getSubjectsAccordingtoExamid($branchID, $examID, $classID)) {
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

    public function getSubjectofTeacherAccordingtoExam()
    {

        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $examID = $this->input->get('exam_id');
            $classID = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $staffID = $jwtData['ID'];
            if ($subject_data = $this->ExamModel->getTeacherSubjectsAccordingtoExamid($examID, $classID, $staffID, $section_id)) {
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
    public function getscholasticCategoryByClassId()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            $class_id = $this->input->get('class_id');
            $arr = $this->AcademyModel->getscholasticCategoryByClassId($branchID, $class_id);
            echo json_encode($arr);
            exit;
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }
    public function getstudentlistforCoscholastic()
    {
        $this->validateRequest('GET');
        $class_id = $this->input->get('class_id');
        $section_id = $this->input->get('section_id');
        $session_id = $this->input->get('session_id');
        $examID = $this->input->get('exam_id');
        $coScholastic_category_id = $this->input->get('CoScholastic_category_id');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            $studentdata = $this->ExamModel->getstudentlistCoscholastic($branchID, $section_id, $class_id, $session_id);
            foreach ($studentdata as $key => $student) {
                $marks = $this->ExamModel->getCoscholasticMarks($branchID, $section_id, $class_id, $student['id'], $examID);
                $studentdata[$key]['marks_data'] = $marks;
            }
            $exam_details = $this->ExamModel->getcoscholasticListByCategoryId($coScholastic_category_id, $class_id, $branchID);
            $arr = array(
                'Status' => "Success",
                'exam_details' => $exam_details,
                'data' => $studentdata,
            );
            echo json_encode($arr);
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            exit;
        }
    }
    public function gradeDropdownCoScholastic()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            if ($data = $this->CommonModel->getdropdown('gradecoscholastic', $branchID, 'id', 'grade_title')) {
                http_response_code('200');
                echo json_encode($data);
                exit;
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
    public function assignCoscholasticMarks()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            $params = json_decode(file_get_contents('php://input'), true);
            $exam_data = $params['examdetails'];
            $data = $params['formData'];
            if (empty($exam_data['class_id']) || empty($exam_data['exam_id'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "please enter all required field");
                echo json_encode($arr);
                exit;
            } else {
                $this->ExamModel->assignCoscholasticMarks($data, $exam_data, $branchID);
                $arr = array('Status' => "Success", 'data' => []);

                http_response_code('200');
                echo json_encode($arr);
                exit;
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }

    public function getClassTeacherClassList()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $staffID = '';
                $branchID = $jwtData['ID'];
            } else {
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
            }
            $class_list = $this->ExamModel->getClassTeacherClassList($staffID, $branchID);
            if ($class_list) {
                $arr = array('Status' => "Success", 'data' => $class_list, "msg" => "Data Inserted Successfully");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found.");
            }
            echo json_encode($arr);
            exit;
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            exit;
        }
    }
    public function getstudentListRemarks()
    {
        $this->validateRequest('GET');
        try {
            $data = array();
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $exam = $this->input->get('exam_id');
            if ($data = $this->ExamModel->getstudentListRemarks($section_id, $class_id, $exam, $branchID)) {
                $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data Inserted Successfully");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "No student present");
            }
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            exit;
        }
        echo json_encode($arr);
    }
    public function studentExamRemarks()
    {
        $this->validateRequest('POST');
            try {
                 $this->getJwtData();
                $params = json_decode(file_get_contents('php://input'), true);
                $studentId = $params['studentId'];
                $examId = $params['examId'];
                $remarks = $params['exam_remarks'];
                $remarksData = array(
                    'fk_student_id' => $studentId,
                    'fk_exam_id' => $examId,
                    'exam_remarks' => $remarks,
                    'metting_date_1' => $params['metting_date_1'],
                    'attended_1' => $params['attended_1'],
                    'metting_date_2' => $params['metting_date_2'],
                    'attended_2' => $params['attended_2'],
                    'metting_date_3' => $params['metting_date_3'],
                    'attended_3' => $params['attended_3'],
                    'days_present' => $params['days_present'],
                    'working_days' => $params['working_days']
                );
                if ($this->ExamModel->studentExamRemarks($remarksData)) {
                    $arr = array(
                        'Status' => "Success",
                        'data' => $remarksData,
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'message' => '!ohh someting Went Wrong'
                    );
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        
    }
}
