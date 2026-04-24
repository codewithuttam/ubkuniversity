<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require_once APPPATH . '/libraries/CreatorJwt.php';

class DashBoard extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('StudentApp_model');
        $this->load->model('Common_model');
    }
    public function update_token()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            try {
                $header = $this->input->request_headers();
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $params   = json_decode(file_get_contents('php://input'), true);
                $studentId = $jwtData['ID'];
                if ($this->StudentApp_model->student_common_update('students', array('device_token' => $params['device_token']), array('id' => $studentId))) {
                    http_response_code('200');
                    echo json_encode(array('Status' => "Success"));
                    exit;
                } else {
                    http_response_code('200');
                    echo json_encode(array('Status' => "Failed "));
                    exit;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
}

