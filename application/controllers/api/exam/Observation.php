<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require_once APPPATH . '/libraries/CreatorJwt.php';

class Observation extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('ExamModel');
        $this->load->model('CommonModel');
        $this->load->model('BranchModel');
        $this->load->model('AttendaceModel');
    }
    public function addObservationType()
    {
        $this->validateRequest('POST');
        $params = $this->getJwtData();
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if (empty($params['title'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            }
            $insert_array = array(
                'fk_branchID' => $branchID,
                'title' => $params['title'],
                'remarks' => $params['remarks'],
            );
            if ($data = $this->CommonModel->data_insert('observation_type', $insert_array)) {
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

        echo json_encode($arr);
    }

    
  
}
