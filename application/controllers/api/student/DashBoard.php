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
            $params = $this->getJsonBody();
            $studentId = $jwtData['ID'];
            $deviceToken = $params['device_token'] ?? null;

            if ($deviceToken === null || $deviceToken === '') {
                http_response_code('200');
                echo json_encode(array('Status' => "Failed "));
                return;
            }

            http_response_code('200');
            if ($this->StudentAppModel->student_common_update('students', array('device_token' => $deviceToken), array('id' => $studentId))) {
                echo json_encode(array('Status' => "Success"));
            } else {
                echo json_encode(array('Status' => "Failed "));
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }
}

