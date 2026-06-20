<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require_once APPPATH . '/libraries/CreatorJwt.php';

class DashBoard extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('StudentAppModel');
        $this->load->model('CommonModel');
    }
    public function update_token()
    {
          $this->validateRequest('POST');
            try {
                $jwtData = $this->getJwtData();
                $params   = json_decode(file_get_contents('php://input'), true);
                $studentId = $jwtData['ID'];
                if ($this->StudentAppModel->student_common_update('students', array('device_token' => $params['device_token']), array('id' => $studentId))) {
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

