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
class Idcard extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('CommonModel');
        $this->load->model('BranchModel');
    }
    public function index()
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
                $section_id = $this->input->get('section_id');
                if ($data = $this->CommonModel->fetch_all_table_new('id_card', array('class' => $class_id, 'section' => $section_id, 'school_id' => $branchID, 'status' => 'active'))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => $data);
                } else {
                    $arr = array('Status' => "Failed", 'data' => []);
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function Login()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = $this->input->post();
            $email = $params['email'];
            $password = $params['password'];
            if (empty($email)) {
                $arr = array('status' => 400, 'message' => 'please enter email');
            } elseif (empty($password)) {
                $arr = array('status' => 400, 'message' => 'please enter password');
            } else {

                if ($data = $this->BranchModel->BranchLogin($email)) {
                    $storedHashedPassword = $data[0]['password'];
                    $branchID = $data[0]['branch_id'];
                    if (password_verify($password, $storedHashedPassword)) {

                        $tokenData['ID'] = $branchID;
                        $tokenData['branchID'] = $branchID;
                        $tokenData['session'] = $branchID;
                        $tokenData['uniqueId'] = $email;
                        $tokenData['role'] = 'school';
                        $tokenData['timeStamp'] = Date('Y-m-d h:i:s');
                        $jwtToken = $this->objOfJwt->GenerateToken($tokenData);
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            'authToken' => $jwtToken,
                            "msg" => "Login Successful"
                        );
                    } else {

                        $arr = array(
                            'Status' => "Failed",

                        );
                    }
                } else {
                    $arr = array(
                        'Status' => "Failed",

                    );
                }
            }
            echo json_encode($arr);
        }
    }
    public function getIdcardDetails()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['branchID'];
                $id = $this->input->get('id');

                if ($data = $this->CommonModel->fetch_all_table_new('id_card', array('id' => $id, 'school_id' => $branchID))) {
                    $arr = array('Status' => "Success", 'data' => $data);
                } else {
                    $arr = array('Status' => "failed");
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
