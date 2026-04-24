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
class AttendenceSection extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Staff_model');
        $this->load->model('Common_model');
        $this->load->model('Academy_model');
        $this->load->model('Attendace_model');
        $this->load->model('Student_model');
        $this->load->helper('main_helper');
        $this->load->helper('notification_helper');
    }

    public function getclassDropdownforTeacher()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                if ($data = $this->Academy_model->classDropdownaccordingTeacher($branchID, $staffID)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data,);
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

    public function getsectionDropdownforTeacher()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $branchID = $jwtData['branchID'];
                $teacherID = $jwtData['ID'];
                $classID = $this->input->get('class_id');
                if ($section_details = $this->Academy_model->searchsectionoftheClassTeacher($teacherID, $classID, $branchID)) {
                    $arr = array('Status' => "Success", 'data' => $section_details, "msg" => "section found");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No section found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function getsectionDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $branchID = $jwtData['branchID'];
                $classID = $this->input->get('class_id');
                if ($section_details = $this->Academy_model->searchsectionoftheClass($classID, $branchID)) {
                    $arr = array('Status' => "Success", 'data' => $section_details, "msg" => "section found");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No section found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }


    public function studentdetailsforTeacher()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {

            $header = $this->input->request_headers();
            try {
                $this->objOfJwt->DecodeToken($header['authorization']);
                $params   = json_decode(file_get_contents('php://input'), true);
                $section_id = $params['section_id'];
                $class_id = $params['class_id'];
                $student_details = $this->Student_model->studentdetailsTeacher($section_id, $class_id);
                if (!empty($student_details)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $student_details, "msg" => "here is the Students detail");
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No student found");
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function getAttendenceReportofstaffApp()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                $month = $this->input->get('month');
                $year = $this->input->get('year');
                $sessionID = $this->input->get('session_id');
                if (empty($year) || empty($month) || empty($staffID) || empty($sessionID)) {
                    $arr = array('Status' => "Failed", "msg" => "Please enter all required field");
                    echo json_encode($arr);
                    exit;
                } else {
                    $arr = $this->Attendace_model->getAttendenceReportofstaffApp($staffID, $branchID, $month, $year, $sessionID);
                    if (!empty($arr)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $arr, "msg" => "here is the Attendence Report");
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                    }
                    echo json_encode($arr);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
        
    }
    public function studentlistforAttendence()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                $active_session = $jwtData['active_session'];
                $section_id = $this->input->get('section_id');
                $class_id = $this->input->get('class_id');
                $date = $this->input->get('date');
                // /echo $date;exit;
                if ($date == NULL && $date == "") {
                    $date = date('Y-m-d');
                }
                $session = $this->input->get('session_id');
                $data = array();
                if ($data['student'] = $this->Attendace_model->searchAttendenceClassSection($branchID, $date, $section_id, $class_id,$active_session)) {
                    $data['sunday'] = $this->Attendace_model->sunday($date);
                    $data['week_off'] = isweekDayOff($branchID, $date);
                    $data['holiday'] = $this->Attendace_model->holiday($date, $session, $branchID);
                    $data['total'] = $this->Attendace_model->studentpresentabsentdata($date, $branchID, $section_id, $class_id);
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
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN . $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function studentsearchbyClassSection()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $classID = $this->input->get('cID');
            $sectionID = $this->input->get('sID');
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
                $active_session = $jwtData['active_session'];
                $totalRows = $this->Student_model->getstudentTotalRows($branchID, $classID, $sectionID, null, $active_session);
                $totalPages = ceil($totalRows / $perPage);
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
                        if ($data = $this->Student_model->fetchstudenttableforList($branchID, $offset, $perPage, $classID, $sectionID, $key = NULL, $active_session)) {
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
    public function studentstatusupdate()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {

                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $staffID = $jwtData['ID'];
                $branchID = $jwtData['branchID'];
                $params   = json_decode(file_get_contents('php://input'), true);
                $attendanceData=$params['attendanceData'];
                $attendancedate=$params['attendanceDate'];
                $class_id=$params['class_id'];
                $section_id=$params['section_id'];
                
                if($this->Attendace_model->studentAttendanceByTeacher($attendancedate,$attendanceData,$staffID,$branchID,$class_id,$section_id)){
                    $arr = array('Status' => "Success","msg" => "Student attendence added");
                }else{
                    $arr = array('Status' => "Failed", "msg" => "!ohh someting went wrong Please Try Again..");
                }
                http_response_code('200');
                echo json_encode($arr);
                //$this->sendpushnotification($attendanceData,$attendancedate,$branchID);
                
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function studentAttendanceNotification()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $branchID = $jwtData['branchID'];
                $params   = json_decode(file_get_contents('php://input'), true);
                $attendanceData=$params['attendanceData'];
                $date=$params['attendanceDate'];
                $title = "Attendence Notification";
                $path = "notifiction";
                $attendance_date=$date.' '. date('H:i:s');
                foreach ($attendanceData as $val) {
                    $student_session = $this->Attendace_model->studentsessiondetails($val['student_session_id'], $branchID);
                    $student_name = $val['full_name'];
                    $guardian_phone =$student_session[0]['guardian_phone'];
                        if ($val['attendence_type_id'] == '1') {
                            $message_body = "Dear Parent Your child $student_name is Present at '" .$attendance_date . "'";
                        } elseif ($val['attendence_type_id'] == '4') {
                            $message_body = "Dear Parent today, Your child $student_name is Absent  at '" . $attendance_date  . "'";
                        }
                        $token = $student_session[0]['device_token'];
                        if ($token != NULL || !empty($token)) {
                             pushnotificationCommunication($title, $message_body, $token, $path, $branchID);
                        }
                        // sendWhatsapp($branchID,$message_body,$guardian_phone);
                }
                $arr = array('Status' => "Success","msg" => "Notification sent successfully");
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
    public function removeAssignStudentSubject()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                  $active_session= $jwtData['active_session'];
                  $student_id = $this->input->get('id');
                  $subject_ids = $this->Academy_model->removeAssignStudentSubject($branchID, $student_id,$active_session);
                  if($arr= $this->Academy_model->getstudentClasssubjectByStudentIdGetAssignedSubject($branchID, $student_id,$subject_ids,$active_session))
                  {
                    http_response_code('200');
                  }    else{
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
    public function getstudentClasssubjectByStudentId()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                  $active_session= $jwtData['active_session'];
                  $student_id = $this->input->get('id');
                  $studentBasicDetails=$this->Student_model->studentBasicDetails($student_id,$branchID);
                if ($subject_data = $this->Academy_model->getstudentClasssubjectByStudentId($branchID, $student_id,$active_session)) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $subject_data,"studentBasicDetails" => $studentBasicDetails);
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [],"studentBasicDetails" => $studentBasicDetails);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function unAssigneStudentSubject()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            exit;
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $staffID = '';
                    $branchID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                }
                $active_session= $jwtData['active_session'];
                $params   = json_decode(file_get_contents('php://input'), true);
                $student_id = $params['student_id'];
                $subject_arr = $params['subject'];
                $subject_ids = array_column($subject_arr, 'value');
                if($arr= $this->Academy_model->getstudentClasssubjectByStudentIdGetAssignedSubject($branchID, $student_id,$subject_ids,$active_session))
                  {
                        if($this->Academy_model->updateUnassignedSubject($arr,$student_id,$active_session))
                        {
                            $arr = array('Status' => "Success");
                        }
                  }else{
                        if($this->Academy_model->removeUnassignedSubject($student_id,$active_session))
                        {
                                $arr = array('Status' => "Success");
                        }
                  }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    
    
}
