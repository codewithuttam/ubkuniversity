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
 
    class TeacherbasicDetails extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
           // header('Content-Type: application/json'); 
            //date_default_timezone_set("Asia/Kolkata");
            $this->load->model('Common_model');
            $this->load->model('Staff_model');
            $this->load->model('HumanResource_model');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, authorization, X-Requested-With');
        }

        public function teachersubjectlist()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $params = json_decode(file_get_contents('php://input'), true);
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    $staff_id =$jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $sessionID = $this->input->get('session_id');
                    if($data = $this->Staff_model->getteachersubjectlist($staff_id,$sessionID))
                    {
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $data,);
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                    }
                    echo json_encode($arr);exit;
                }
                catch (Exception $e)
                {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            }
        }

        public function getteacherSubjectsaccordingtoClass()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    $staff_id =$jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $sessionID = $this->input->get('session_id');
                    $classID = $this->input->get('class_id');
                    if($data = $this->Staff_model->getteacherSubjectsaccordingtoClass($staff_id,$sessionID,$classID))
                    {
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $data,);
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                    }
                    echo json_encode($arr);exit;
                }
                catch (Exception $e)
                {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            }
        }

        public function getteacherLeavedeatils()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try
                {
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    $branchID = $jwtData['branchID'];
                    $staffID = $jwtData['ID'];
                    $leavedata = $this->HumanResource_model->getLeaveDetails($staffID, $branchID);
                    $attendanceData = $this->HumanResource_model->getTodaysattendenceDetails($staffID, $branchID);
                    
                    if($leavedata['total_leave'] == NULL){
                        $leavedata['total_leave'] = "0";
                    }
                    if($leavedata['total_leave_request'] == NULL){
                        $leavedata['total_leave_request'] = "0";
                    }
                    
                    $formattedAttendanceData = [];
                    if (!empty($attendanceData[0])) {
                        if($attendanceData[0]['intime'] == NULL){
                            $in_time = "--:--";
                        }else{
                            $in_time = date('h:i A', strtotime($attendanceData[0]['intime']));
                        }
                        if($attendanceData[0]['outtime'] == NULL)
                        {
                            $out_time = "--:--";
                        }else{
                            $out_time = date('h:i A', strtotime($attendanceData[0]['outtime']));
                        }
                        $formattedAttendanceData = array(
                            'staff_attendance_type_id' => $attendanceData[0]['staff_attendance_type_id'],
                            'intime' => $in_time,
                            'outtime' => $out_time,
                            'date' => date('d M, Y', strtotime($attendanceData[0]['date'])),
                        );
                    }else{
                        $formattedAttendanceData = array(
                            'staff_attendance_type_id' => 'null',
                            'intime' => '--:--',
                            'outtime' => '--:--',
                            'date' => date('d M, Y'),
                        );
                    }
                    $mergedData = array_merge($leavedata, $formattedAttendanceData);
                    if (is_array($mergedData)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => $mergedData);
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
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

        public function update_token()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                try
                {
                    $header= $this->input->request_headers();
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);    
                    $params   = json_decode(file_get_contents('php://input'), true);
                    $staffID = $jwtData['ID'];
                    if($this->Common_model->data_update('staff',array('device_token'=>$params['device_token']),array('id'=>$staffID)))
                    {
                        http_response_code('200');
                        echo json_encode(array('Status' => "Success"));exit;
                    }else{
                         http_response_code('200');
                        echo json_encode(array('Status' => "Failed "));exit;
                    }
                }
                catch (Exception $e)
                {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            
            }
        }

        public function getTeacherProfile()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    $staff_id = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    if($data = $this->Staff_model->getstaffdetails1($staff_id,$branchID))
                    {
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $data,);
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                    }
                    echo json_encode($arr);exit;
                }
                catch (Exception $e)
                {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            }
        }
    }
?>
