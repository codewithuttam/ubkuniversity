<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require_once APPPATH . '/libraries/CreatorJwt.php';
class StaffDetails extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('StaffModel');
        $this->load->model('CommonModel');
        $this->load->model('AcademyModel');
        $this->load->model('StudentModel');
    }


    public function staffBranchdetails()
    {
        $this->validateRequest('POST');

        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($section_details = $this->StaffModel->branchDetails($branchID)) {
                $arr = array(
                    'Status' => "Success",
                    'data' => $section_details,
                    "msg" => "school found"
                );
            } else {
                $arr = array(
                    'Status' => "Failed",
                    'data' => [],
                    "msg" => "No school found"
                );
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function updateprofileImage()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $id      = $jwtData['ID'];
            $uploadfile = $params['image'];
            $data = array(
                'image' => $uploadfile,
            );
            if ($data = $this->CommonModel->data_update('staff', $data, array('id' => $id))) {

                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                    "msg" => "Profile photo update successfully"
                );
            } else {
                $arr = array(
                    'Status' => "Failed",
                    'data' => [],
                    "msg" => PLEASE_TRY_AGAIN
                );
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function batchdropdown()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->CommonModel->fetchalldropdown('batch', $branchID)) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data,);
            } else {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function staffclassdropdown()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->AcademyModel->fetchalldropdown('classes', $branchID)) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data,);
            } else {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function sectionoftheClassforStaff()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($section_details = $this->AcademyModel->searchsectionoftheClass($params['class_id'], $branchID)) {
                $arr = array('Status' => "Success", 'data' => $section_details, "msg" => "section found");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "No section found");
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function studentdetailsforTeacher()
    {
        $params = $this->validateRequest('POST');
        $section_id = $params['section_id'];
        $class_id = $params['class_id'];
        try {
            $this->getJwtData();
            $student_details = $this->StudentModel->studentdetailsTeacher($section_id, $class_id);
            if (!empty($student_details)) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $student_details, "msg" => "here is the Students detail");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "No student found");
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
