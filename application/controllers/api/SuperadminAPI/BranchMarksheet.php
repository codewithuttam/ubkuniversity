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

class BranchMarksheet extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('SuperAdmin_model');
        $this->load->model('Common_model');
        $this->load->model('Academy_model');
        $this->load->model('Exam_model');
        $this->load->model('Admin_invoice_model');
        $this->load->helper('main_helper');
        $this->load->helper('Generate_pdf_helper');
        $this->load->helper('Email_helper');
        $this->load->helper('Number_to_words_helper');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }
    public function index()
    {
        echo 'Welcome.. to Branch marksheet';





    }
    public function classdropdownlist()
    {
        //echo 2222; exit;
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $params = $this->input->post();
            $header = $this->input->request_headers();
            try {

                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $id = $jwtData['ID'];
                $branchID  =$this->input->get('branchID');
                // echo $branchID;exit;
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
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $id = $jwtData['ID'];
                $branchID=$this->input->get('branchID');
                    $exam_menu = $this->Exam_model->getExamdropdownsuperadmin($branchID);
            
                http_response_code('200');
                echo json_encode($exam_menu);
                exit;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            
        }
    }
}
