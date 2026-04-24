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
 
    class Message extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
           // header('Content-Type: application/json'); 
            //date_default_timezone_set("Asia/Kolkata");
            $this->load->model('Notification_model');
            $this->load->model('Common_model');
            $this->load->helper('notification_helper');

            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, authorization, X-Requested-With');
        }

        public function index()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $params   = json_decode(file_get_contents('php://input'), true);
                    //print_r($params);exit;
                    if ($params !== null) {
                        if(empty($params['message']) || empty($params['title'])){
                            $arr= array('Status'=>"Failed",'data'=>[],"msg"=>"please enter all data field");
                            echo json_encode($arr);exit;
                        }else{
                            $status = false;
                            $title = $params['title'];
                            $message_body = $params['message'];

                            $notficationData = array(
                                "title" => $title,
                                "message" => $message_body,
                                "is_class" => $params['is_class'],
                                "is_individual" => $params['is_individual'],
                                "fk_staffID" => $staffID,
                                "fk_branchID" => $branchID
                            );
                            

                            if ($notificationID = $this->Common_model->data_insert('messages',$notficationData)){
                                    if(is_array($params['student_ids']) && isset($params['student_ids']) && !empty($params['student_ids'])){
                                        foreach ($params['student_ids'] as $val) {
                                            $roledata = array(
                                                'message_id' => $notificationID,
                                                'student_id' => $val
                                            );
                                            if($this->Common_model->data_insert('individual_message', $roledata))
                                            {
                                                $studentToken = $this->Notification_model->getstudenttokenbystudentID($val,$branchID);
                                                $status = true;
                                                $allStudentTokens = $studentToken;
                                            }
                                        }
                                    }else{
                                        $arr= array('Status'=>"Failed",'data'=>[],"msg"=>"please enter all data field");
                                    }
                                
                                if($status)
                                {
                                    $path = 'Message';
                                    if(isset($allStudentTokens) && !empty($allStudentTokens) && is_array($allStudentTokens))
                                    {
                                        foreach($allStudentTokens as $value)
                                        {
                                            // if($value['device_token']!='')
                                            // {
                                                 pushnotification($title,$message_body,$value['device_token'],$path,$branchID);
                                                $notification_data = array(
                                                    "student_id" => $value['id'],
                                                    "fk_branchID" => $branchID,
                                                    "type" => 'student',
                                                    "message" => $message_body,
                                                    "title" => $title
                                                );
                                            // }
                                            
                                            $notificationID = $this->Common_model->data_insert('notification_table',$notification_data);
                                        }
                                        http_response_code('200');
                                         $arr = array('Status' => "Success",'data' => [$params],"msg" => "Notification send successfully");
                                         echo json_encode($arr);exit;
                                    }
                                    
                            
                                    
                                }else{
                                    http_response_code('400');
                                    $arr= array('Status'=>"Failed",'data'=>[],"msg"=>"Sorry please try again");
                                }    
                                
                            }else{
                                http_response_code('400');
                                $arr= array('Status'=>"Failed",'data'=>[],"msg"=>"Sorry please try again");
                            }
                        }
                    }else{
                        $arr= array('Status'=>"Failed",'data'=>[],"msg"=>"please enter all data field");
                    }
                }
                catch (Exception $e){
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }

        public function getmessagelist()
        {

            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $page = $this->input->get('page');
                    $perPage = $this->input->get('per_page');
                    $class_id=$this->input->get('class_id');
                    $section_id=$this->input->get('section_id');
                    $totalRows = $this->Notification_model->messagetecherApp($staffID,$branchID,$class_id,$section_id); 
                    if($totalRows > $perPage ){
                        $totalPages = ceil($totalRows / $perPage);
                    }else{
                        $totalPages =1;
                    }
                    if ($totalRows == 0) {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                    } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else{ 
                        $offset = ($page - 1) * $perPage; 
                        if($data = $this->Notification_model->messagetecherApp($staffID,$branchID,$class_id,$section_id,$perPage,$offset))
                        {    
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                            );
                            } else {
                                http_response_code('400');
                                $arr = array(
                                    'Status' => "Failed",
                                    'data' => [],
                                    'msg' => NO_DATA_FOUND
                                );
                            } 
                        }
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

        public function getStudentlistwithMessageId()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try{
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $id = $this->input->get('id');  
                    if ($result = $this->Notification_model->getstudentsfromMessageId($id,$staffID)) {
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $result,"msg" => "Here is the student list");
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],"msg" => PLEASE_TRY_AGAIN);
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

        public function studentlistformessage()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $section_id = $this->input->get('section_id');
                    $class_id = $this->input->get('class_id');

                    $data = array();
                    if($data['student'] = $this->Notification_model->studentlistwithCount($branchID,$section_id,$class_id)){    
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                        );
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => NO_DATA_FOUND
                        );
                    }
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                    exit;
                }
                echo json_encode($arr);
            }
        }

        public function getnotificationlist()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try{
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);    
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $page = $this->input->get('page');
                    $perPage = $this->input->get('per_page'); 
                    $totalRows = $this->Notification_model->getstaffNotification($branchID,$staffID);
                    if($totalRows > $perPage ){
                        $totalPages = ceil($totalRows / $perPage);
                    }else{
                        $totalPages =1;
                    }
                    if ($totalRows == 0) {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                    } else {
                        if ($page <= 0 || $page > $totalPages) {
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                'msg' => INVALID_PAGE_NUMBER
                            );
                        } else {
                            $offset = ($page - 1) * $perPage;
                            $header = $this->input->request_headers();
                            if($data = $this->Notification_model->getstaffNotification($branchID,$staffID,$offset,$perPage)){    
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Success",
                                    'data' => $data,
                                    'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                                );
                            } else {
                                $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                            }
                        }
                    }
                }
                catch (Exception $e)
                {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            }
            echo json_encode($arr);exit;
        }
    }
?>
