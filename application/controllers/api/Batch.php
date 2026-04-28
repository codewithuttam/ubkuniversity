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
 
    class Batch extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('BranchModel');
            $this->load->model('BatchModel');
            $this->load->model('SuperAdminModel');
            $this->load->model('AcademyModel');
            $this->load->model('CommonModel');
            $this->load->model('BatchModel');
        }

        public function assignBatchTime()
        { 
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
                        $branchID = $jwtData['ID'];
                    }else{
                        $branchID = $jwtData['branchID'];
                    }
                    $params   = json_decode(file_get_contents('php://input'), true);
                    $batchTimeTable = array(
                       'fk_batch_id'=>$branchID,
                       'start_time'=> $params['start_time'],
                       'end_time'=>$params['end_time'],
                    );
                  if($this->CommonModel->data_insert('batch_time',$batchTimeTable))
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
                        $branchID = $jwtData['ID'];
                    }else{
                        $branchID = $jwtData['branchID'];
                    }
                    if($data = $this->BatchModel->fetchbatchbyClass($classID,$branchID)){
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

