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
class StudentDetails extends CI_Controller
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
    public function studentsearchbyClassSection()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $classID = $this->input->get('class_id');
            $sectionID = $this->input->get('section_id');
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $data = $this->Student_model->studentsearchbyClassSection($classID, $sectionID, $branchID);
                if ($data) {
                    $arr = array('Status' => "Success", 'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found.");
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function sessiondropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
                 try {
                    $header = $this->input->request_headers();
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    if ($jwtData['role'] == 'school') {
                        $branchID = $jwtData['ID'];
                    } else {
                        $branchID = $jwtData['branchID'];
                    }
                    $data = $this->Student_model->sessiondropdown( $branchID);
                    echo json_encode($data);
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                    exit;
                }
            }
    }
    public function promotestudent()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
                 try {
                    $header = $this->input->request_headers();
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    if ($jwtData['role'] == 'school') {
                        $branchID = $jwtData['ID'];
                    } else {
                        $branchID = $jwtData['branchID'];
                    }
                        $params = json_decode(file_get_contents('php://input'), true);
                        $session_id = $params['session_id'];
                        $class_id = $params['class_id'];
                        $students = $params['students'];
                        if(empty($session_id) || empty($class_id) || empty($students)){
                            http_response_code('200');
                            $arr = array('Status' => "failed", 'data' => [], "msg" => "Please fill all the fields.");
                            echo json_encode($arr);
                            exit;
                        }else{
                                if($this->Student_model->promotestudent($session_id, $class_id, $students,$branchID)){
                                    http_response_code('200');
                                    $arr = array('Status' => "success",'success'=>true, 'data' => [], "msg" => "Student Promoted Successfully.");
                                    echo json_encode($arr);
                                    exit;
                                }else{
                                    http_response_code('200');
                                    $arr = array('Status' => "failed", 'success'=>false, 'data' => [], "msg" => "Ohh! someting Went Wrong Please Try Again");
                                    echo json_encode($arr);
                                    exit;
                                }

                        }



                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                    exit;
                }
            }
    }
}
