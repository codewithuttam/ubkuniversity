<?php 
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require APPPATH . '/libraries/CreatorJwt.php';
class StaffDetails extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        // header('Content-Type: application/json'); 
        //date_default_timezone_set("Asia/Kolkata");
        $this->load->model('Staff_model');
        $this->load->model('Common_model');
        $this->load->model('Academy_model');
        $this->load->model('Student_model');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }


    public function staffBranchdetails()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['branchID'];
                $id      = $jwtData['ID'];
                if ($section_details = $this->Staff_model->branchDetails($branchID)) {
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
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }
    public function updateprofileImage()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header = $this->input->request_headers();
            $params   = json_decode(file_get_contents('php://input'), true);
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['branchID'];
                $id      = $jwtData['ID'];
                $uploadfile = $params['image'];
                $data = array(
                    'image' => $uploadfile,
                );
                if($data = $this->Common_model->data_update('staff',$data,array('id'=>$id))){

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
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function batchdropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header= $this->input->request_headers();
            try{    
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['branchID'];
                if($data = $this->Common_model->fetchalldropdown('batch',$branchID))
                {
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                }
            }
            catch (Exception $e)
            {
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
            echo json_encode($arr);
        }
    }
    public function staffclassdropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header= $this->input->request_headers();
            try
            {    
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['branchID'];
                if($data = $this->Academy_model->fetchalldropdown('classes',$branchID)){
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                }
            }catch (Exception $e){
            http_response_code('401');
            echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
            echo json_encode($arr);
        }
    }
    public function sectionoftheClassforStaff()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $header= $this->input->request_headers();
            try{    
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['branchID'];
                if ($section_details = $this->Academy_model->searchsectionoftheClass($params['class_id'],$branchID)) {
                    $arr = array('Status' => "Success",'data' => $section_details,"msg" => "section found");
                } else {
                    $arr = array('Status' => "Failed",'data' => [],"msg" => "No section found");
                }
            }catch (Exception $e){
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
            echo json_encode($arr);
        }
    }
    
    public function studentdetailsforTeacher()
    {    
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $params   = json_decode(file_get_contents('php://input'), true);
            $section_id = $params['section_id'];
            $class_id = $params['class_id'];
            $header= $this->input->request_headers();
            try{    
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['branchID'];
                $student_details = $this->Student_model->studentdetailsTeacher($section_id, $class_id);
                if (!empty($student_details)){
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $student_details,"msg" => "here is the Students detail");
                } else {
                    $arr = array('Status' => "Failed",'data' => [],"msg" => "No student found");
                }
            }
            catch (Exception $e)
            {
            http_response_code('401');
            echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
            echo json_encode($arr);
        }
    }
}
?>
