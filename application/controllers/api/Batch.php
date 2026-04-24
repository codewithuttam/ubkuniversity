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
 
    class Batch extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            //date_default_timezone_set("Asia/Kolkata");
            $this->load->model('Branch_model');
            $this->load->model('Batch_model');
            $this->load->model('SuperAdmin_model');
            $this->load->model('Academy_model');
            $this->load->model('Common_model');
            $this->load->model('Batch_model');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        }

        public function assignBatchTime()
        { 
            //echo 11111; exit;
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $params   = json_decode(file_get_contents('php://input'), true);
                    $batchTimeTable = array(
                       'fk_batch_id'=>$branchID,
                       'start_time'=> $params['start_time'],
                       'end_time'=>$params['end_time'],
                    );
                 //   print_r($batchTimeTable);exit;
                  if($this->Common_model->data_insert('batch_time',$batchTimeTable))
                  {
                      $arr = array('Status' => "Success","msg" => "Assigned the Batch Time");
                  }else{
                        $arr = array('Status' => "failed","msg" => "!Ohh someting went Wrong");
                  }
                    http_response_code('200');
                      echo json_encode($arr);
                }
                catch (Exception $e){
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                
            }
        }
        public function batchSubjectTeacherTimeAssign()
        { 
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $params   = $this->input->post();
                $header= $this->input->request_headers();
                // print_r($params);exit;
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                     $all_assigned = false;
                     foreach($params as $key=>$val){
                         $batchTimeTable = array(
                         'fk_staff_id'=> $val['fk_staff_id'],
                         'start_time'=> $val['start_time'],
                         'end_time'=>$val['end_time'],
                        );
                        //print_r($batchTimeTable);exit;
                        if($this->Common_model->data_update('batch_subjects',$batchTimeTable,array('id'=>$val['id'])))
                        {
                            $all_assigned=true;
                        }else{
                            $all_assigned=false;
                        }
                     }
                     if($all_assigned)
                     {
                        $arr = array('Status' => "Success","msg" => "Assigned the subject Time and Teacher");
                     }else{
                        $arr = array('Status' => "Success","msg" => "Assigned the subject Time and Teacher");
                     }
                     http_response_code('200');
                       echo json_encode($arr);
                }
                catch (Exception $e){
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                
            }
        }

        public function findbatchByClass()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
                exit;
            } else {
                $classID   = $this->input->get('class_id');
                $header= $this->input->request_headers();
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    if($data = $this->Batch_model->fetchbatchbyClass($classID,$branchID)){
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $data,);
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                    }
                    echo json_encode($arr);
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
