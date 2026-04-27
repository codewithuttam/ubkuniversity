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
    class AdmissionReports extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('AdmissionReportModel');
            $this->load->model('CommonModel');
             $this->load->helper('main_helper');
             $this->load->helper('fees_helper');
        }
        public function  index()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try
                {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $branchID = $jwtData['ID'];
                    }else{
                        $branchID = $jwtData['branchID'];
                    }
                    $academy_session_id=  $this->input->get('session_id');
                    $class=  $this->input->get('class');
                    $section=   $this->input->get('section'); 
                    $duration=  $this->input->get('duration');
                    $student_id= $this->input->get("student_id");
                    $admission_report = $this->AdmissionReportModel->AdmissionReports($branchID,$duration,$academy_session_id,$class,$section,$student_id);
                    if($admission_report)
                    {    $grand_total = count($admission_report);
                        http_response_code('200');
                        $arr = array('Status' => "Success","data"=>$admission_report,'grand_total'=> $grand_total);
                    }else{
                        http_response_code('200');
                        $arr = array('Status' => "Failed","data"=>[]);
                    }
                    echo json_encode($arr);
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
               }
        }
        public function  medicalReport()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try
                {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $branchID = $jwtData['ID'];
                    }else{
                        $branchID = $jwtData['branchID'];
                    }
                    $academy_session_id=  $this->input->get('session_id');
                    $class=  $this->input->get('class');
                    $section=   $this->input->get('section'); 
                    $duration=  $this->input->get('duration');
                    $student_id= $this->input->get("student_id");
                    $admission_report = $this->AdmissionReportModel->medicalReport($branchID,$duration,$academy_session_id,$class,$section,$student_id);
                    if($admission_report)
                    {    $grand_total = count($admission_report);
                        http_response_code('200');
                        $arr = array('Status' => "Success","data"=>$admission_report,'grand_total'=> $grand_total);
                    }else{
                        http_response_code('200');
                        $arr = array('Status' => "Failed","data"=>[]);
                    }
                    echo json_encode($arr);
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
               }
        }
        public function  MonthlyAdmissionCount()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try
                {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $branchID = $jwtData['ID'];
                    }else{
                        $branchID = $jwtData['branchID'];
                    }
                    $admission_report = $this->AdmissionReportModel->MonthlyAdmissionCount($branchID);
                    
                    echo json_encode($admission_report);
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
               }
        }
    }

