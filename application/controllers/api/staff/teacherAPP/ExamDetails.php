<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require APPPATH . '/libraries/CreatorJwt.php';

class ExamDetails extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        // header('Content-Type: application/json'); 
        //date_default_timezone_set("Asia/Kolkata");
        $this->load->model('Exam_model');
        $this->load->model('Common_model');
        $this->load->model('Attendace_model');
        $this->load->model('Academy_model');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, authorization, X-Requested-With');
    }

    // public function examdropdown()
    // {
    //     $method = $this->input->server('REQUEST_METHOD');
    //     if ($method != 'GET') {
    //         echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
    //     } else {
    //         $header= $this->input->request_headers();
    //          $class= $this->input->get('class_id');
    //         try
    //         {    
    //             $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
    //             if($jwtData['role'] == 'school')
    //             {
    //                 $staffID = '';
    //                 $branchID = $jwtData['ID'];
    //             }else{
    //                 $staffID = $jwtData['ID'];
    //                 $branchID = $jwtData['branchID'];
    //             }
    //             $exam_type = $data = $this->Exam_model->getExamType();
    //             $exam_menu =array();
    //             foreach($exam_type as $key=>$val)
    //             {
    //                 $exam_menu[$key]['label']=$val['type_name'];
    //                 $exam_menu[$key]['options']= $this->Exam_model->getExamdropdown($branchID,$class,$val['exam_type_id']);
    //             }
    //                 http_response_code('200');
    //                 echo json_encode($exam_menu);exit;
    //         }
    //         catch (Exception $e)
    //         {
    //         http_response_code('401');
    //         echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
    //         }
    //         echo json_encode($arr);
    //     }
    // }

    public function examdropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $class = $this->input->get('class_id');
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $sessionID = $jwtData['active_session'];
                $exam_type = $this->Exam_model->getExamType();
                $exam_menu = array();
                $index = 0;
                // foreach ($exam_type as $key => $val) {
                //     $exam_menu[$index]['label'] = $val['type_name'];
                //     $exam_menu[$index]['value'] = $val['exam_type_id'] . 'exam';
                //     $exam_menu[$index]['disabled'] = true;
                //     $exam_menu[$index]['labelStyle'] = array('color' => 'gray');
                //     $index++;

                    $options = $this->Exam_model->getExamdropdown($branchID, $class, null, $sessionID);
                    // foreach ($options as $option) {
                    //     $exam_menu[$index]['label'] = $option['label'];
                    //     $exam_menu[$index]['value'] = $option['value'];
                    //     $exam_menu[$index]['parent'] = $val['exam_type_id'] . 'exam';
                    //     $index++;
                    // }
                //}
                http_response_code('200');
                echo json_encode($options);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    /* -------- Teacher App  bp  ------------*/
public function getstudentlistforExamAssesment()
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
            $session_id = $this->input->get('session_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $exam_grade= $this->Common_model->fetch_all_table_new('exam_grade',array("fk_branchID" => $branchID));
                $exam_schedules = $this->Exam_model->exam_schedulesNew($branchID, $section_id, $class_id, $subjectID, $examID, $staffID);
                if ($data = $this->Exam_model->getexambyIDsubject($subjectID, $examID, $class_id)) {
                    if ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type']=='Exam_wise') {
                        if ($Assesment = $this->Exam_model->getExamAssesment($examID)) {
                            $Assesment_type = $this->Exam_model->getExamAssesmenttype($Assesment[0]['assesment_id']);
                            if ($Assesment_type) {
                                $data[0]["assesment_type"] = $Assesment_type;
                            }
                            $data[0]["assesment"] = $Assesment;
                        }
                    } else if($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type']=='subject_wise') {
                        if ($Assesment = $this->Exam_model->getExamAssesment($examID)) {
                            $Assesment_type = $this->Exam_model->getsubjectAssesmenttype($Assesment[0]['assesment_id'],$subjectID);
                            if ($Assesment_type) {
                                $data[0]["assesment_type"] = $Assesment_type;
                            }
                            $data[0]["assesment"] = $Assesment;
                        }
                        
                    }
                    else if($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type']=='only_assessment') {
                        if ($Assesment = $this->Exam_model->getExamAssesment($examID)) {
                            $Assesment_type = $this->Exam_model->getsubjectAssesmenttype($Assesment[0]['assesment_id'],$subjectID);
                            if ($Assesment_type) {
                                $data[0]["assesment_type"] = $Assesment_type;
                            }
                            $data[0]["assesment"] = $Assesment;
                        }            
                    }
                    
                    
                    
                    else{
                            $data[0]["assesment"] = NULL;
                    }



                     $template_details=$this->Exam_model->templeteDetails_branch($class_id);
                    //  echo "<pre>";
                    //  print_r( $data);exit;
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
                        //print_r($studentdata);
                          foreach ($studentdata as $key => $val) {
                            // if ($attendance_data = $this->Attendace_model->student_attendances_check($exam_schedules[0]['date_of_exam'], $val['student_session_id'], $branchID)) {
                            //     $studentdata[$key]['attendance'] = $attendance_data[0]['type'];
                            // } else {
                            //     $studentdata[$key]['attendance'] = 'NO Attendance';
                            // }
                        //     $student_marks = $this->Exam_model->getexamStudentMarks($branchID, $examID, $class_id, $subjectID, $section_id, $val['id']);

                        //     if (count($student_marks) > 0) {


                                if ($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type']=='Exam_wise') {
                                    $practical_marks = $this->Exam_model->getpractical_marks($val['exam_type_marks_id']);
                                    $studentdata[$key]['assement_marks'] = $practical_marks;
                                    
                                }
                                else if($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type']=='subject_wise') {
                                    $subject_assessment_marks = $this->Exam_model->getsubject_assessment_marks($val['exam_type_marks_id']);
                                    $studentdata[$key]['assement_marks'] = $subject_assessment_marks;

                                }
                                else if($data[0]['Isassessment'] == 'Yes' && $data[0]['assessment_type']=='only_assessment') {
                                    $subject_assessment_marks = $this->Exam_model->getsubject_assessment_marks($val['exam_type_marks_id']);
                                    $studentdata[$key]['assement_marks'] = $subject_assessment_marks;
                                    

                                }
                                
                                
                                else{

                                }
                        //         $studentdata[$key]['main_subject_marks'] = $student_marks[0]['exam_marks'];
                        //         $studentdata[$key]['practical_subject_marks'] = $student_marks[0]['practical_marks'];
                        //         $studentdata[$key]['assement_type_id'] = $student_marks[0]['fk_assement_type_id'];
                        //     }
                         }
                
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'exam_details' => $data,
                            'data' => $studentdata,
                            'exam_grade'=>$exam_grade
                        );
                    } else {
                        $arr = array(
                            'Status' => "Success",
                            'exam_details' => $data,
                            'exam_grade'=>$exam_grade,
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

}



/* -------- Teacher App  bp ------------*/


    /* --------- BAPPA:: studentListforExamV2 separate controller for teacher web app --*/
        public function getstudentlistforExamV2()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            // $page = $this->input->get('page');
            // $perPage = $this->input->get('per_page');
            $class_id = $this->input->get('class_id');
            $examID = $this->input->get('exam_id');
            $subjectID = $this->input->get('subject_id');
            $session_id = $this->input->get('session_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }

                $exam_schedules = $this->Exam_model->exam_schedulesNewV2($branchID, $class_id, $subjectID, $examID, $staffID);

                if ($data = $this->Exam_model->getexambyIDsubject($subjectID, $examID, $class_id)) {
                    //print_r($data);exit;

                    if ($data[0]['Isassessment'] == 'Yes') {
                        if ($Assesment = $this->Exam_model->getExamAssesment($examID)) {
                            $Assesment_type = $this->Exam_model->getExamAssesmenttype($data[0]['assessment_type']);
                            if ($Assesment_type) {
                                $data[0]["assesment_type"] = $Assesment_type;
                            }
                            $data[0]["assesment"] = $Assesment;
                        }
                    } else {
                        $data[0]["assesment"] = NULL;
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

                    if ($studentdata = $this->Exam_model->getstudentlistV2($branchID, $class_id, $subjectID, $examID, $staffID,$session_id)) {
                        foreach ($studentdata as $key => $val) {
                            if ($attendance_data = $this->Attendace_model->student_attendances_check($exam_schedules[0]['date_of_exam'], $val['student_session_id'], $branchID)) {
                                $studentdata[$key]['attendance'] = $attendance_data[0]['type'];
                            } else {
                                $studentdata[$key]['attendance'] = 'NO Attendance';
                            }
                            $student_marks = $this->Exam_model->getexamStudentMarks($branchID, $examID, $class_id, $subjectID, $val['id']);
                            if (count($student_marks) > 0) {

                                if ($practical_marks = $this->Exam_model->getpractical_marks($student_marks[0]['id'])) {
                                    //print_r($practical_marks);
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
                echo json_encode(array('status' => false, 'message' => 'Invalid or expired token. '.$e.''));
                exit;
            }
        }
    }

    /* -------------------------- END ---------------- */

    public function addexamMarks()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            // $params = $this->input->post();
            $params = json_decode(file_get_contents('php://input'), true);
            $exam_type =  $this->input->get('isFinalExam');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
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
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                    }
                } else {
                    if ($this->Exam_model->addexamMarks($params, $branchID)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [], "msg" => "Data Inserted Successfully");
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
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
    public function addexamMarksV2()
    {
        //echo 888888; exit;
        
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            // $params = $this->input->post();
            $params = json_decode(file_get_contents('php://input'), true);
            //echo json_encode($params); exit;
            // echo "<pre>";
            // print_r($params);exit;
            //echo json_encode($params); exit;
            $exam_type =  @$params['isFinalExam']; 
            $assessment_type =  @$params['assessment_type'];
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }

               $exam_id = $params['exam_id'];
               $subject_id = $params['subject_id'];
               $section_id = $params['section_id'];
               $exam_schedule_id = $params['exam_schedule_id'];
               $Isassessment = @$params['Isassessment'];
    
               if( empty( $exam_id) || empty( $subject_id) || empty( $section_id) || empty( $exam_schedule_id))
               {
                   $arr = array('Status' => "Failed", 'data' => [], "msg" => "Please fill all the fields");
                   echo json_encode($arr);
                   exit;
               }
                    if($assessment_type=='Exam_wise' && $Isassessment=='Yes')
                    {
                        //echo 1111111; 
                            if($this->Exam_model->addexamMarksV2($params, $branchID))
                            {
                                http_response_code('200');
                                 $arr = array('Status' => "Success", 'data' => [], "msg" => "Data Inserted Successfully");
                            }else{
                                $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                            }
                        
                    }else if($assessment_type=='subject_wise' && $Isassessment=='Yes'){
                       // echo 2222222; 
                            if($this->Exam_model->addexamMarkssubjectwiseAssementV2($params, $branchID))
                            {
                                    http_response_code('200');
                                    $arr = array('Status' => "Success", 'data' => [], "msg" => "Data Inserted Successfully");
                            }else{
                                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                            }
                    
                    }else if($assessment_type=='only_assessment' && $Isassessment=='Yes'){
                        //echo 666666666; ;
                            if($this->Exam_model->addexamMarkssubjectwiseAssementV2($params, $branchID))
                            {
                                    http_response_code('200');
                                    $arr = array('Status' => "Success", 'data' => [], "msg" => "Data Inserted Successfully");
                            }else{
                                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
                            }
                    }
                    else 
                    {
                    //echo 5555555555; 
                        if($this->Exam_model->addexamMarksMainSubject($params, $branchID))
                            {
                                    http_response_code('200');
                                    $arr = array('Status' => "Success", 'data' => [], "msg" => "Data Inserted Successfully");
                            }else{
                                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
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

    // public function addexamMarks()
    // {
    //     $method = $this->input->server('REQUEST_METHOD');
    //     if ($method != 'POST') {
    //         echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
    //     } else {
    //          $isFinalExam = $this->input->get('isFinalExam');
    //          $params= json_decode(file_get_contents('php://input'), true);

    //     // echo json_encode($params);exit;


    //         $header= $this->input->request_headers();
    //         try
    //         {    
    //             $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
    //             if($jwtData['role'] == 'school')
    //             {
    //                 $staffID = '';
    //                 $branchID = $jwtData['ID'];
    //             }else{
    //                 $staffID = $jwtData['ID'];
    //                 $branchID = $jwtData['branchID'];
    //                }

    //                   if($this->Exam_model->addexamMarks($params,$branchID))
    //                   {
    //                     http_response_code('200');
    //                     $arr= array('Status'=>"Success",'data'=>[],"msg"=>"Data Added Successfully!");
    //                   }else{
    //                     $arr= array('Status'=>"Failed",'data'=>[],"msg"=>"sorry please try again");
    //                   }


    //         }
    //         catch (Exception $e)
    //         {
    //         http_response_code('401');
    //         echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
    //         }
    //         echo json_encode($arr);
    //     }    
    // }

    public function getSubjectsaccordingtoExam()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $examID = $this->input->get('exam_id');
                $classID = $this->input->get('class_id');
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                if ($subject_data = $this->Exam_model->getSubjectsAccordingtoExamid($branchID, $examID, $classID)) {
                    $mergedData = [];
                    $mergedData[] = array(
                        'label' => $subject_data['key'],
                        'options' => $subject_data['data'],
                    );
                    // if($assesment = $this->Exam_model->getAssesmentAccordingtoExamid($examID)){
                    //     $mergedData[] = [
                    //         'label' => $assesment['key'],
                    //         'options' => $assesment['data'],
                    //     ];
                    // }
                    // if($obsevation = $this->Exam_model->getObservationAccordingtoExamid($examID))
                    // {
                    //     $mergedData[] = [
                    //         'label' => $obsevation['key'],
                    //         'options' => $obsevation['data'],
                    //     ];
                    // }
                    $jsonOutput = json_encode($mergedData, JSON_PRETTY_PRINT);
                    http_response_code('200');
                    echo $jsonOutput;
                    exit;
                } else {
                    // http_response_code('500');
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

    public function getSubjectofTeacherAccordingtoExam()
    {
        
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $examID = $this->input->get('exam_id');
                $classID = $this->input->get('class_id');
                $section_id = $this->input->get('section_id');
                //print_r($this->input->get());exit;
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                if ($subject_data = $this->Exam_model->getTeacherSubjectsAccordingtoExamid($examID, $classID, $staffID,$section_id)) {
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
                    // http_response_code('500');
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
    public function getscholasticCategoryByClassId()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $examID = $this->input->get('exam_id');
                $class_id = $this->input->get('class_id');
                $arr = $this->Academy_model->getscholasticCategoryByClassId($branchID,$class_id);
                echo json_encode($arr);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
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
            $session_id = $this->input->get('session_id');
            $examID = $this->input->get('exam_id');
            $CoScholastic_category_id = $this->input->get('CoScholastic_category_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $studentdata = $this->Exam_model->getstudentlistCoscholastic($branchID, $section_id, $class_id,$session_id);
                foreach($studentdata as $key=>$student)
                {
                    $marks = $this->Exam_model->getCoscholasticMarks($branchID, $section_id, $class_id,$student['id'],$examID);
                    $studentdata[$key]['marks_data']=$marks;
                }
                $exam_details = $this->Exam_model->getcoscholasticListByCategoryId($CoScholastic_category_id,$class_id,$branchID);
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
    }
    public function gradeDropdownCoScholastic()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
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
    public function assignCoscholasticMarks()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                        $params = json_decode(file_get_contents('php://input'), true);
                        //print_r($params);exit;
                        $exam_data=$params['examdetails'];
                        $data=$params['formData'];
                    if (empty($exam_data['class_id'])|| empty($exam_data['exam_id'])) {
                        $arr = array('Status' => "failed", 'data' => [], "msg" => "please enter all required field");
                        echo json_encode($arr);
                        exit;
                    } else {
                        $status=$this->Exam_model->assignCoscholasticMarks($data,$exam_data,$branchID);
                        
                        $arr = array('Status' => "Success", 'data' => [], "msg" => "Data Inserted Successfully");
                        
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
    }

public function getClassTeacherClassList()
{
      $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                // //$branchID=40;
                // //$staffID=10;
                    $class_list=$this->Exam_model->getClassTeacherClassList($staffID,$branchID);
                    if($class_list)
                    {
                        $arr = array('Status' => "Success", 'data' => $class_list, "msg" => "Data Inserted Successfully");
                    }
                    else
                    {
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
}
    public function getstudentListRemarks()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
        
            $class_id = $this->input->get('class_id');
            $section_id = $this->input->get('section_id');
            $exam = $this->input->get('exam_id');
            $header = $this->input->request_headers();
            try {
                $data = array();
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
            
                if ($data = $this->Exam_model->getstudentListRemarks($section_id, $class_id, $exam,$branchID)) {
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
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    if ($jwtData['role'] == 'school') {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    } else {
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $params = json_decode(file_get_contents('php://input'), true);
                    $studentId=$params['studentId'];
                    $examId= $params['examId'];
                    $remarks= $params['exam_remarks'];
                    $remarksData=array(
                        'fk_student_id'=>$studentId,
                        'fk_exam_id'=>$examId,
                        'exam_remarks'=>$remarks,
                        'metting_date_1'=>$params['metting_date_1'],
                        'attended_1'=>$params['attended_1'],
                        'metting_date_2'=>$params['metting_date_2'],
                        'attended_2'=>$params['attended_2'],
                        'metting_date_3'=>$params['metting_date_3'],    
                        'attended_3'=>$params['attended_3'],
                        'days_present'=>$params['days_present'],
                        'working_days'=>$params['working_days']
                    );
                    //print_r($remarksData); exit;
                    if($data=$this->Exam_model->studentExamRemarks($remarksData))
                    {
                        $arr = array(
                                'Status' => "Success",
                                'data' => $remarksData,
                            );
                    }else{
                        $arr = array(
                                'Status' => "Failed",
                                'data' =>[],
                                'message'=>'!ohh someting Went Wrong'
                            );
                    }
                    echo json_encode($arr);
               }
               catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
        }
    }
    

    
}
