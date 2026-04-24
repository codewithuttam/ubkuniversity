<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require APPPATH . '/libraries/CreatorJwt.php';
class Exam extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Exam_model');
        $this->load->model('Common_model');
        $this->load->model('Branch_model');
        $this->load->model('Attendace_model');
        $this->load->model('Student_model');
        $this->load->model('Academy_model');
        $this->load->helper('data_fetch_helper');
    }
    public function addExamSchedule()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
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
                $active_session = $jwtData['active_session'];
                $params = $this->input->post();
                $schedule = $params['schedule'];
                $sections = $params['section_id'];
                if ($params['exam_name'] !== null && $params['class_id'] != null && $params['schedule'] != null && $sections != null) {
                    $validationPassed = true;
                    $validationPassedPractical = true;
                    foreach ($schedule as $key => $val) {
                        if (isset($val['practical'])) {
                            if ((empty($val['practical']['subject_id']) || $val['practical']['subject_id'] == 0) || (empty($val['practical']['date']) || $val['practical']['date'] == 0) || (empty($val['practical']['start_time']) || $val['practical']['start_time'] == 0) || (empty($val['practical']['end_time']) || $val['practical']['end_time'] == 0) || (empty($val['practical']['full_marks']) || $val['practical']['full_marks'] == 0) || (empty($val['practical']['passing_marks']) || $val['practical']['passing_marks'] == 0)) {
                                $validationPassed = false;
                                break;
                            }
                        }

                        if (isset($val['theory'])) {
                            if ((empty($val['theory']['subject_id']) || $val['theory']['subject_id'] == 0) || (empty($val['theory']['date']) || $val['theory']['date'] == 0) || (empty($val['theory']['start_time']) || $val['theory']['start_time'] == 0) || (empty($val['theory']['end_time']) || $val['theory']['end_time'] == 0) || (empty($val['theory']['full_marks']) || $val['theory']['full_marks'] == 0) || (empty($val['theory']['passing_marks']) || $val['theory']['passing_marks'] == 0)) {
                                $validationPassedPractical = false;
                                break;
                            }
                        }
                    }
                    if ($validationPassed && $validationPassedPractical) {
                        $exam_data = array(
                            'exam_type_id' => $params['exam_type'],
                            'name' => $params['exam_name'],
                            'start_date' => $params['start_date'],
                            'end_date' => $params['end_date'],
                            'fk_branchID' => $branchID,
                            //'promoted_to'=>$params['promoted_to'],
                            'Isassessment' => 'No',
                            'session_id' => $active_session,
                            'observation' => "No",
                        );
                        if ($section_details = $this->Exam_model->scheduleExam($params['class_id'], $exam_data, $schedule, $branchID, $params['session_id'], $sections)) {
                            http_response_code('200');
                            $arr = array('Status' => "Success", 'data' => $section_details, "msg" => "Exam added successfully");
                        } else {
                            http_response_code('200');
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => "Something went wrong");
                        }
                    } else {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "Validation failed for schedule data"
                        );
                    }
                } else {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => "Something is wrong"
                    );
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function editExamSchedule()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($this->Exam_model->editExamSchedule($params)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => []);
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "Something went wrong");
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function examlist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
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
                $totalRows = $this->Common_model->getTotalRowsWithconduction('exam_name', array('fk_branchID' => $branchID, 'session_id' => $sessionID));
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($data = $this->Exam_model->examtableList($branchID, $perPage, $offset, $sessionID)) {
                            $i = 1;
                            foreach ($data as $key => $exams) {
                                $data[$key]['index'] = $i;
                                $data[$key]['section'] = $this->Exam_model->getSectionByExamIdNew($exams['id'], $branchID);
                                if ($Schedule = $this->Exam_model->getExamScheduleNew($exams['id'])) {
                                    $data[$key]["children"] = array_values($Schedule);
                                }
                                $i++;
                            }
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array(
                                    'current_page' => $page,
                                    'total_pages' => $totalPages,
                                    'total_rows' => $totalRows
                                )
                            );
                            echo json_encode($arr);
                            exit;
                        } else {
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'message' => 'No data Found'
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
    public function getExamData()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $id = $this->input->get('id');
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Exam_model->getExamlist($id, $branchID)) {
                    $arr = array('Status' => "Success", 'data' => $data);
                    echo json_encode($arr);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function deleteexam($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Exam_model->deleteexamdata($id)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => DELETE_SUCCESSFULL);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function classdropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $params = $this->input->post();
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

                if ($data = $this->Academy_model->classdropdownlist($branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => NO_DATA_FOUND
                    );
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function examdropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $class = $this->input->get('class_id');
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
                $exam_type = $data = $this->Exam_model->getExamType();
                $exam_menu = array();
                foreach ($exam_type as $key => $val) {
                    $exam_menu[$key]['label'] = $val['type_name'];
                    $exam_menu[$key]['options'] = $this->Exam_model->getExamdropdown($branchID, $class, $val['exam_type_id'], $sessionID);
                }
                http_response_code('200');
                echo json_encode($exam_menu);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function examGroupdropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $exam_id = $this->input->get('exam_id');
            $class_id = $this->input->get('class_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $exam_type  = $this->Exam_model->getExamTypeExamgroup($exam_id, $branchID);
                $exam_menu = array();
                foreach ($exam_type as $key => $val) {
                    $exam_menu[$key]['title'] = $val['type_name'];
                    $exam_menu[$key]['value'] = $val['exam_type_id'];
                    $exam_menu[$key]['key'] = $val['exam_type_id'];
                    $exam_menu[$key]['disabled'] = true;
                    $exam_menu[$key]['children'] = $this->Exam_model->examGroupdropdown($branchID, $exam_id, $val['exam_type_id'], $class_id);
                }
                http_response_code('200');
                echo json_encode($exam_menu);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function examdropdownInstraction()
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
                $exam_type = $data = $this->Exam_model->getExamType();
                $exam_menu = array();
                foreach ($exam_type as $key => $val) {
                    $exam_menu[$key]['label'] = $val['type_name'];
                    $exam_menu[$key]['options'] = $this->Exam_model->examdropdownInstraction($branchID, $val['exam_type_id']);
                }
                http_response_code('200');
                echo json_encode($exam_menu);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function addexamMarks()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $params = $this->input->post();
            $assessment_type = $this->input->post('assessment_type');
            $exam_type =  $this->input->get('isFinalExam');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($exam_type == 'true') {
                    if ($this->Exam_model->addfinalexamMarks($params, $branchID)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [], "msg" => "Data Inserted Successfully");
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } else {
                    if ($assessment_type == 'Exam_wise') {
                        $status = $this->Exam_model->addexamMarks($params, $branchID);
                    } else {

                        $status = $this->Exam_model->addexamMarkssubjectwiseAssement($params, $branchID);
                    }
                    if ($status) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [], "msg" => "Data Inserted Successfully");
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
    }
    public function assignCoscholasticMarks()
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
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $data = $this->input->post('fk_co_scholasticarea_id');
                $examdetails = $this->input->post('examdetails');
                $exam_data = json_decode($examdetails, true);
                if (empty($exam_data['class_id']) || empty($exam_data['exam_id'])) {
                    $arr = array('Status' => "failed", 'data' => [], "msg" => "please enter all required field");
                    echo json_encode($arr);
                    exit;
                } else {
                    $status = $this->Exam_model->assignCoscholasticMarks($data, $exam_data, $branchID);
                    if ($status) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [], "msg" => "Data Inserted Successfully");
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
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

    public function getExamTypeBYExamId()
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
                $exam_id = $this->input->get('exam_id');
                $exam_type = $this->Exam_model->getExamTypeBYExamId($exam_id);
                echo json_encode($exam_type);
                exit;
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    public function getstudentlistforExam()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $session_id = $this->input->get('session_id');
            $examID = $this->input->get('exam_id');
            $subjectID = $this->input->get('subject_id');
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
                if ($data = $this->Exam_model->getexambyIDsubject($subjectID, $examID, $class_id)) {
                    if ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'Exam_wise') {

                        if ($Assesment = $this->Exam_model->getExamAssesment($examID)) {
                            $Assesment_type = $this->Exam_model->getExamAssesmenttype($Assesment[0]['assesment_id']);
                            if ($Assesment_type) {
                                $data[0]["assesment_type"] = $Assesment_type;
                            }
                            $data[0]["assesment"] = $Assesment;
                        }
                    } else if ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'subject_wise') {
                        if ($Assesment = $this->Exam_model->getExamAssesment($examID)) {
                            $Assesment_type = $this->Exam_model->getsubjectAssesmenttype($Assesment[0]['assesment_id'], $subjectID);
                            if ($Assesment_type) {
                                $data[0]["assesment_type"] = $Assesment_type;
                            }
                            $data[0]["assesment"] = $Assesment;
                        }
                    } else if ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'only_assessment') {
                        if ($Assesment = $this->Exam_model->getExamAssesment($examID)) {
                            $Assesment_type = $this->Exam_model->getsubjectAssesmenttype($Assesment[0]['assesment_id'], $subjectID);
                            if ($Assesment_type) {
                                $data[0]["assesment_type"] = $Assesment_type;
                            }
                            $data[0]["assesment"] = $Assesment;
                        }
                    } else {
                        $data[0]["assesment"] = null;
                    }



                    $template_details = $this->Exam_model->templeteDetails_branch($class_id);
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
                    if ($studentdata = $this->Exam_model->getstudentlist($branchID, $section_id, $class_id, $subjectID, $examID, $staffID,$session_id)) {

                        foreach ($studentdata as $key => $val) {
                            if ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'Exam_wise') {
                                $practical_marks = $this->Exam_model->getpractical_marks($val['exam_type_marks_id']);
                                $studentdata[$key]['assement_marks'] = $practical_marks;
                            } elseif ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'subject_wise') {
                                $subject_assessment_marks = $this->Exam_model->getsubject_assessment_marks($val['exam_type_marks_id']);
                                $studentdata[$key]['assement_marks'] = $subject_assessment_marks;
                            } elseif ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'only_assessment') {
                                $subject_assessment_marks = $this->Exam_model->getsubject_assessment_marks($val['exam_type_marks_id']);
                                $studentdata[$key]['assement_marks'] = $subject_assessment_marks;
                            } else {
                                $studentdata[$key]['assement_marks'] = null;
                            }
                        }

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
                        'msg' => EXAM_NOT_FOUND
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
    public function getstudentlistforExam_backup()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $examID = $this->input->get('exam_id');
            $subjectID = $this->input->get('subject_id');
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
                $exam_schedules = $this->Exam_model->exam_schedulesNew($branchID, $section_id, $class_id, $subjectID, $examID, $staffID);
                if ($data = $this->Exam_model->getexambyIDsubject($subjectID, $examID, $class_id)) {
                    if ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'Exam_wise') {
                        if ($Assesment = $this->Exam_model->getExamAssesment($examID)) {
                            $Assesment_type = $this->Exam_model->getExamAssesmenttype($Assesment[0]['assesment_id']);
                            if ($Assesment_type) {
                                $data[0]["assesment_type"] = $Assesment_type;
                            }
                            $data[0]["assesment"] = $Assesment;
                        }
                    } elseif ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'subject_wise') {
                        if ($Assesment = $this->Exam_model->getExamAssesment($examID)) {
                            $Assesment_type = $this->Exam_model->getsubjectAssesmenttype($Assesment[0]['assesment_id'], $subjectID);
                            if ($Assesment_type) {
                                $data[0]["assesment_type"] = $Assesment_type;
                            }
                            $data[0]["assesment"] = $Assesment;
                        }
                    } else {
                        $data[0]["assesment"] = null;
                    }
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
                    if ($studentdata = $this->Exam_model->getstudentlist($branchID, $section_id, $class_id, $subjectID, $examID, $staffID)) {
                        foreach ($studentdata as $key => $val) {
                            if ($attendance_data = $this->Attendace_model->student_attendances_check($exam_schedules[0]['date_of_exam'], $val['student_session_id'], $branchID)) {
                                $studentdata[$key]['attendance'] = $attendance_data[0]['type'];
                            } else {
                                $studentdata[$key]['attendance'] = 'NO Attendance';
                            }
                            $student_marks = $this->Exam_model->getexamStudentMarks($branchID, $examID, $class_id, $subjectID, $section_id, $val['id']);

                            if (!empty($student_marks)) {
                                if ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'Exam_wise') {
                                    $practical_marks = $this->Exam_model->getpractical_marks($student_marks[0]['id']);
                                    $studentdata[$key]['assement_marks'] = $practical_marks;
                                } elseif ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type'] == 'subject_wise') {
                                    $subject_assessment_marks = $this->Exam_model->getsubject_assessment_marks($student_marks[0]['id']);
                                    $studentdata[$key]['assement_marks'] = $subject_assessment_marks;
                                }
                                $studentdata[$key]['main_subject_marks'] = $student_marks[0]['exam_marks'];
                                $studentdata[$key]['practical_subject_marks'] = $student_marks[0]['practical_marks'];
                                $studentdata[$key]['assement_type_id'] = $student_marks[0]['fk_assement_type_id'];
                            }
                        }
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
                echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                exit;
            }
        }
    }
    public function getstudentlistforCoscholastic()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $examID = $this->input->get('exam_id');
            $session_id = $this->input->get('session_id');
            $coScholastic_category_id = $this->input->get('CoScholastic_category_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $studentdata = $this->Exam_model->getstudentlistCoscholastic($branchID, $section_id, $class_id,$session_id);
                foreach ($studentdata as $key => $student) {
                    $marks = $this->Exam_model->getCoscholasticMarks($branchID, $section_id, $class_id, $student['id'], $examID);
                    $studentdata[$key]['marks_data'] = $marks;
                }
                $exam_details = $this->Exam_model->getcoscholasticListByCategoryId($coScholastic_category_id, $class_id, $branchID);
                $arr = array(
                    'Status' => "Success",
                    'exam_details' => $exam_details,
                    'data' => $studentdata,
                );
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                exit;
            }
        }
    }
    public function getAdmitCard()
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
                $active_session = $jwtData['active_session'];
                $class_id = $this->input->get('class_id');
                $section_id = $this->input->get('section_id');
                $examID = $this->input->get('exam_id');
                if ($data = $this->Exam_model->getexamDetail($examID)) {
                    $receipt_info = $this->Common_model->fetch_all_table_new('fee_receipt_info', array('fk_branchID' => $branchID));
                    $admitcard_settings = $this->Common_model->fetch_all_table_new('admitcard_settings', array('fk_branchID' => $branchID));
                    if (!empty($admitcard_settings)) {
                        $room_no_show = $admitcard_settings[0]['room_no'];
                        $subject_show = $admitcard_settings[0]['subject_show'];
                    } else {
                        $subject_show = 1;
                        $room_no_show = 0;
                    }
                    $studentDetails = $this->Exam_model->getstudentlistbyclasssection($class_id, $section_id, $examID, $room_no_show, $active_session, $subject_show);
                    $general_setting = $this->Branch_model->genral_settings($branchID);
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'exam_details' => $data,
                        'student_details' => $studentDetails,
                        'general_setting' => $general_setting,
                        'receipt_info' => $receipt_info,
                        'admitcard_settings' => $admitcard_settings
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'msg' => "No Exam found."
                    );
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    //-----------------------------------------GRADE---------------------------------------------------//
    public function addGrade()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['grade']) || empty($params['marktoo'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $branchID = $jwtData['ID'];
                    } else {
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'fk_branchID' => $branchID,
                        'grade_title' => $params['grade'],
                        'mark_from' => $params['markfrom'],
                        'mark_to' => $params['marktoo'],
                        'remark' => $params['remark']
                    );
                    if ($data = $this->Common_model->data_insert('exam_grade', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "staff designation added Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }
    public function addGradeCoScholastic()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['grade'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $branchID = $jwtData['ID'];
                    } else {
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'fk_branchID' => $branchID,
                        'grade_title' => $params['grade'],
                        'remark' => $params['remark']
                    );
                    if ($data = $this->Common_model->data_insert('gradecoscholastic', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "staff designation added Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    public function editGrade()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['grade']) || empty($params['markfrom']) || empty($params['marktoo'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'grade_title' => $params['grade'],
                        'mark_from' => $params['markfrom'],
                        'mark_to' => $params['marktoo'],
                        'remark' => $params['remark']
                    );
                    if ($data = $this->Common_model->data_update('exam_grade', $insert_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Designation updated Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }
    public function editGradeCoScholastic()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = $this->input->post();
            if (empty($params['grade'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'fk_branchID' => $branchID,
                        'grade_title' => $params['grade'],
                        'remark' => $params['remark']
                    );
                    if ($data = $this->Common_model->data_update('gradecoscholastic', $insert_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Designation updated Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    public function getGradeDatabyID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->showalldata('exam_grade', $id, $branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => NO_DATA_FOUND);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function getCoScholasticGradeDatabyID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->showalldata('gradecoscholastic', $id, $branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function deleteGrade($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('exam_grade', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => DELETE_SUCCESSFULL);
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function deleteGradeCoScholastic($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('gradecoscholastic', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function gradeDropdown()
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
                if ($data = $this->Common_model->getdropdown('exam_grade', $branchID, 'id', 'grade_title')) {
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
    }
    public function gradeDropdownCoScholastic()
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
                if ($data = $this->Common_model->getdropdown('gradecoscholastic', $branchID, 'id', 'grade_title')) {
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
    }

    public function getgradeTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $arr = withpagination('exam_grade', array("fk_branchID" => $branchID), $page, $perPage);
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function getgradeTableCoScholastic()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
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
                $arr = withpagination('gradecoscholastic', array("fk_branchID" => $branchID), $page, $perPage);
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    //--------------------------------EXAM TYPE START---------------------------------------------//
    //--------------------------------------------------------------------------------------------//

    public function addExamType()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $this->input->post();
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $insert_array = array(
                        'fk_branchID' => $branchID,
                        'type_name' => $params['title'],
                        'remark' => $params['remark'],
                    );
                    if ($data = $this->Common_model->data_insert('exam_type', $insert_array)) {
                        $insert_array['id'] = $data;
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $insert_array, "msg" => "Exam Type added Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    public function getExamtypeTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $arr = withpagination('exam_type', array("fk_branchID" => $branchID), $page, $perPage);
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function editExamtype()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = $this->input->post();
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $insert_array = array(
                        'type_name' => $params['title'],
                        'remark' => $params['remark']
                    );
                    if ($data = $this->Common_model->data_update('exam_type', $insert_array, array('id' => $params['id']))) {
                        $insert_array['id'] = $params['id'];
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Exam Type updated Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                } catch (Exception $e) {
                    http_response_code('401');
                    echo json_encode(array("status" => false, "message" => $e->getMessage()));
                    exit;
                }
            }
            echo json_encode($arr);
        }
    }

    public function deleteExamType($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($data = $this->Common_model->data_remove('exam_type', array("id" => $id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Data deleted Successfully");
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getExamTypeDropdown()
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
                if ($data = $this->Exam_model->examdropdownexam_type($branchID)) {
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
    }

    public function getExamtypebyID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $id   = $this->input->get('id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($data = $this->Common_model->getdatabyID('exam_type', array("id" => $id, "fk_branchID" => $branchID), $branchID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    exit;
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function genratemarksheet()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $exam_id   = $this->input->get('exam_id');
            $class_id   = $this->input->get('class_id');
            $section_id   = $this->input->get('section_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }

                $student_data = $this->Exam_model->getexamAllStudentList($branchID, $exam_id, $class_id, $section_id);
                $all_student_markssheetArr = array();
                foreach ($student_data as $key => $student) {

                    $Student_details = $this->Student_model->studentDetailsMarksheet($student['student_id']);
                    $markMainExam = $this->Exam_model->genratemarkExam($branchID, $exam_id, $class_id, $section_id, $student['student_id'], 'Main');
                    $AdditionalExam = $this->Exam_model->genratemarkExam($branchID, $exam_id, $class_id, $section_id, $student['student_id'], 'Additional');
                    $single_student_array = array(
                        'Student_details' => $Student_details,
                        'main_marks' => $markMainExam,
                        'AdditionalExam' => $AdditionalExam,
                    );
                    array_push($all_student_markssheetArr, $single_student_array);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            //echo "<pre>";

        }
    }
    public function getClassforAssignMarksSheetType()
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
                $class_ids =    $this->Academy_model->getClassforAssignMarksSheetType($branchID);
                $data =    $this->Academy_model->getClassExceptAssign($branchID, $class_ids);
                echo json_encode($data);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function assign_marksheetClass()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $class_id   = $this->input->post('class_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $all_insert = false;
                foreach ($class_id as $key => $class) {
                    $assign_data = array(
                        'marksheet_name' => $this->input->post('marksheet_name'),
                        'fk_branch_id' => $branchID,
                        'fk_class_id' => $class,
                    );
                    if ($this->Common_model->data_insert('assign_marksheet_class', $assign_data)) {
                        $all_insert = true;
                    } else {
                        $all_insert = false;
                    }
                }
                if ($all_insert) {
                    $arr = array('Status' => "Success",);
                } else {
                    $arr = array('Status' => "Failed",);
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
    public function ClassforAssignMarksSheetType()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $class_id   = $this->input->post('class_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $data =    $this->Exam_model->ClassforAssignMarksSheetType($branchID);
                echo json_encode($data);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function updateExamInstraction()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            //$exam_id   = $this->input->post('exam_id');
            $postData   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }

                $exam_instraction = array(
                    'instruction' => $postData['instruction']
                );

                if ($this->Common_model->data_update('exam_name', $exam_instraction, array('id' => $postData['exam_id']))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success",);
                } else {
                    $arr = array('Status' => "Failed",);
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
    public function getExamInstraction()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            $exam_id   = $this->input->get('exam_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }


                if ($data = $this->Common_model->fetch_all_table_new('exam_name', array('id' => $exam_id))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data);
                } else {
                    $arr = array('Status' => "Failed",);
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

    ///////--------------- EXAM SETTING Starts-----------------//////////

    public function upload_signature()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            if ($_FILES['file']['name'] != '') {
                if (!is_dir('uploads/branch/exam_setting/')) {
                    mkdir('uploads/branch/exam_setting/', 0777);
                }
                $time = time();
                $config['upload_path'] = 'uploads/branch/exam_setting/';
                $config['file_name'] = $time . trim($_FILES['file']['name']);
                $uploadfile = $config['file_name'];
                $config['allowed_types'] = 'gif|jpg|png|bmp|jpeg';
                $config['image_library'] = 'gd2';
                $config['overwrite'] = TRUE;
                $config['encrypt_name'] = FALSE;
                $config['remove_spaces'] = FALSE;

                $this->load->library('upload', $config);

                if (!is_dir($config['upload_path'])) die("THE UPLOAD DIRECTORY DOES NOT EXIST");
                if (!$this->upload->do_upload('file')) {
                    echo 'error';
                } else {

                    $this->upload->initialize($config);

                    $source_image = realpath('uploads/branch/exam_setting/' . $uploadfile);
                    $config['image_library']   = 'gd2';
                    $config['source_image']    = $source_image;
                    $config['create_thumb']    = TRUE;
                    $config['maintain_ratio']  = FALSE;
                    $config['new_image']       =    'uploads/branch/exam_setting/' . $time . trim($_FILES['file']['name']);
                    $config['thumb_marker']    = '';
                    //$product_small_image=thumb_'.$time."_".$_FILES['small_image']['name'];

                }
                $arr = array(
                    'Status' => "Success",
                    'data' => $uploadfile,
                    "msg" => "signature added successfully"
                );
            } else {
                $arr = array(
                    'Status' => "Success",
                    'data' => [],
                    "msg" => "something is wrong"
                );
            }
            echo json_encode($arr);
        }
    }

    public function addExamSetting()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            //$params   = $this->input->post();
            $params = json_decode(file_get_contents('php://input'), true);
            // print_r($params);exit;

            if (empty($params['arg']['class_id']) || empty($params['arg']['exam_name_id'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => "please enter all required field");
                echo json_encode($arr);
                exit;
            } else {
                try {
                    $header = $this->input->request_headers();

                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }



                    $sections = $this->Academy_model->searchsectionoftheClass($params['arg']['class_id'], $branchID);
                    foreach ($sections as $section) {
                        $insert_array = array(
                            'reportCardTitle' => $params['arg']['reportCardTitle'],
                            'class_id' => $params['arg']['class_id'],
                            'section_id' => $section['value'],
                            'class_teacher_sign' => $params['arg']['classteachersign_' . $section['value']],
                            'exam_name_id' => $params['arg']['exam_name_id'],
                            'exam_ic_sign' => $params['arg']['exam_ic_sign'],
                            'marksheet_issue' => $params['arg']['marksheet_issue'],
                            'promoted_to' => $params['arg']['promoted_to'],
                            'fk_branchID' => $branchID,
                            'codes' => $params['arg']['codes']
                        );
                        //print_r($insert_array); 
                        if ($this->Exam_model->updateExamSetting($insert_array)) {

                            $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "Exam Settings added Successfully");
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
        }
    }

    public function getExamSettingTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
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
                $totalRows = $this->Common_model->getTotalRowsWithconduction('exam_name', array('fk_branchID' => $branchID, 'session_id' => $sessionID));
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($data = $this->Exam_model->examtableList($branchID, $perPage, $offset, $sessionID)) {
                            $i = 1;
                            foreach ($data as $key => $exams) {
                                //print_r($exams);
                                $data[$key]['index'] = $i;
                                $data[$key]['sections'] = $this->Academy_model->searchsectionoftheClass($exams['class_id'], $branchID);
                                $data[$key]['children'] = $this->Exam_model->getExamSettingTableData(array('exam_name_id' => $exams['id'], 'fk_branchID' => $branchID, 'class_id' => $exams['class_id']));
                                $i++;
                            }
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array(
                                    'current_page' => $page,
                                    'total_pages' => $totalPages,
                                    'total_rows' => $totalRows
                                )
                            );
                            echo json_encode($arr);
                            exit;
                        } else {
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'message' => 'No data Found'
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
    public function templeteDetails()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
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
                $studentId = $this->input->get('studentId');
                if ($data = $this->Exam_model->templeteDetails($studentId)) {
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        'message' => 'No Templated is Assigned'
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

    public function studentExamRemarks()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            //   $params = json_decode(file_get_contents('php://input'), true);
            // print_r($params);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }

                $studentId = $this->input->post('studentId');
                $examId = $this->input->post('examId');
                $remarks = $this->input->post('remarks');

                $remarksData = array(
                    'fk_student_id' => $studentId,
                    'fk_exam_id' => $examId,
                    'exam_remarks' => $remarks,
                    'metting_date_1' => $this->input->post('date_1'),
                    'attended_1' => $this->input->post('attended_1'),
                    'metting_date_2' => $this->input->post('date_2'),
                    'attended_2' => $this->input->post('attended_2'),
                    'metting_date_3' => $this->input->post('date_3'),
                    'attended_3' => $this->input->post('attended_3'),
                    'days_present' => $this->input->post('days_present'),
                    'working_days' => $this->input->post('working_days'),
                    'final_result' => $this->input->post('result'),
                );
                if ($data = $this->Exam_model->studentExamRemarks($remarksData)) {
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
    public function addExamgroup()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $isSchool = ($jwtData['role'] == 'school');
                $parent_exam_id = $params['exam_id'];
                $child_exam_id = $params['child_exam_id'];
                $class_id = $params['class_id'];
                if ($this->Exam_model->addExamgroup($parent_exam_id, $child_exam_id, $class_id)) {
                    $arr = array(
                        'Status' => "Success",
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
    public function getExamGrouplist()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            // $params = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $data = $this->Exam_model->getExamGrouplist($branchID);
                if ($data) {
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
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
    public function examSlUpdate()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $isSchool = ($jwtData['role'] == 'school');
                $id = $this->input->get('id');
                $slno = $this->input->get('slno');
                if ($this->Common_model->data_update('exam_schedules', array('sl_no' => $slno), array('id' => $id))) {
                    $arr = array(
                        'Status' => "Success",
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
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
    public function examSubjectGroup()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $isSchool = ($jwtData['role'] == 'school');
                $id = $this->input->get('id');
                $slno = $this->input->get('group_id');
                if ($this->Common_model->data_update('exam_schedules', array('group_id' => $slno), array('id' => $id))) {
                    $arr = array(
                        'Status' => "Success",
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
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
    public function examisMainadditional()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $isSchool = ($jwtData['role'] == 'school');
                $id = $this->input->get('id');
                $main_additional = $this->input->get('main_additional');
                if ($this->Common_model->data_update('exam_schedules', array('is_main_additional' => $main_additional), array('id' => $id))) {
                    $arr = array(
                        'Status' => "Success",
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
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
    public function addClassRoom()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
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
                $class_room = $this->input->post('class_room');
                $arr = ['class_room' => $class_room, 'fk_branchID' => $branchID];

                if ($this->Common_model->data_insert('class_room', $arr)) {
                    $arr = array(
                        'Status' => "Success",
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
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
    public function editClassRoom()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $class_room = $this->input->post('class_room');
                $id = $this->input->post('id');
                $arr = ['class_room' => $class_room];

                if ($this->Common_model->data_update('class_room', $arr, array('id' => $id))) {
                    $arr = array(
                        'Status' => "Success",
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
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
    public function listClassRoom()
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
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page');
                $arr = withpagination('class_room', array("fk_branchID" => $branchID), $page, $perPage);
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    public function listClassRoomById()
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
                $id = $this->input->get('id');
                if ($data = $this->Common_model->fetch_all_table_new('class_room', array('id' => $id))) {
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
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
    public function removeClassRoom($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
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
                if ($data = $this->Common_model->data_remove('class_room', array('id' => $id, 'fk_branchID' => $branchID))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Product removed Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    function assignClassRoom()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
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
                $class_id = $this->input->post('class_id');
                $exam_id = $this->input->post('exam_id');
                $data = $this->input->post('data');
                $room_data = json_decode($data, true);
                if (isset($class_id) && $class_id != '' && isset($exam_id) && $exam_id != ''  && isset($data) && isset($room_data) && count($room_data) > 0) {
                    if ($this->Exam_model->assignClassRoom($room_data, $class_id, $exam_id, $branchID)) {
                        $arr = array(
                            'Status' => "Success",
                            'data' => []
                        );
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'message' => '!ohh someting Went Wrong'
                        );
                    }
                } else {

                    $arr = array(
                        'Status' => "Failed",
                        'message' => '!ohh Required Fields'
                    );
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    function getClassRoomdata()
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

                $class_id = $this->input->get('class_id');
                $exam_id = $this->input->get('exam_id');
                $data = $this->Exam_model->getClassRoomdata($branchID, $class_id, $exam_id);
                echo json_encode(array('Status' => 'Success', 'data' => $data));
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function roomDropdown()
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
                if ($data = $this->Common_model->commonDropdown('class_room', array('fk_branchID' => $branchID), 'id as value, class_room as label')) {
                    $arr = $data;
                } else {
                    $arr = [];
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    public function examDropdown_new()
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
                $sessionID = $jwtData['active_session'];
                $class_id = $this->input->get('class_id');
                if ($data = $this->Exam_model->getExamdropdown($branchID, $class_id, null, $sessionID)) { //$this->Common_model->commonDropdown('exam_name', array('fk_branchID' => $branchID),'id as value, name as label')) {    
                    $arr = $data;
                } else {
                    $arr = [];
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    public function remove_exam_class_room($id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'DELETE') {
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
                if ($data = $this->Common_model->data_remove('exam_class_room', array('section_id' => $id, 'fk_branchID' => $branchID))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data, "msg" => "Product removed Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function reportCardSetting()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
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
                    'fk_template_id' => $this->input->post('fk_template_id'),
                    'fk_branchID' => $branchID,
                    'assessment_type' => $this->input->post('assessment_type'),
                    'student_pic' => $this->input->post('student_pic'),
                    'class_teacher_sign' => $this->input->post('class_teacher_sign'),
                    'Exam_ic' => $this->input->post('Exam_ic'),
                    'principal' => $this->input->post('principal'),
                    'principal_stamp' => $this->input->post('principal_stamp'),
                    'attendance' => $this->input->post('attendance'),
                    'parent_meeting' => $this->input->post('parent_meeting'),
                    'remakrs' => $this->input->post('remakrs'),
                    'exam_instruction' => $this->input->post('exam_instruction'),
                    'unit_test' => $this->input->post('unit_test'),
                    'pass_fail' => $this->input->post('pass_fail'),
                    'co_scholastic_area' => $this->input->post('co_scholastic_area'),
                    'minor_sub_marks_type' => $this->input->post('minor_sub_marks_type'),
                    'water_marks' => $this->input->post('water_marks'),
                );
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function updateAdmitCardSettings()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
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
                    'fk_branchID' => $branchID,
                    'subject_show' => $this->input->post('subject_show'),
                    'room_no' => $this->input->post('room_no'),
                    'roll_no_convert' => $this->input->post('roll_no_convert'),
                    'ic_signature' => $this->input->post('ic_signature'),
                    'invigilator_signature' => $this->input->post('invigilator_signature'),
                    'student_photo' => $this->input->post('student_photo'),
                    'student_address' => $this->input->post('student_address')
                );
                if ($this->Common_model->dataupdateInsert('admitcard_settings', $arr, array('fk_BranchId' => $branchID))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $arr, "msg" => "Product updated Successfully");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function getAdmitCardSettings()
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
                $admitcard_settings = $this->Common_model->fetch_all_table_new('admitcard_settings', array('fk_branchID' => $branchID));
                if ($admitcard_settings) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $admitcard_settings,);
                } else {
                    $arr = array('Status' => "Success", 'data' => []);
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
