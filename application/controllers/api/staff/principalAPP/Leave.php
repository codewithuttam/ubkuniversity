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
 
    class Leave extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Dashboard_model');
            $this->load->model('Notification_model');
            $this->load->model('HumanResource_model');
            $this->load->helper('Main_helper');
            $this->load->helper('notification_helper');
            $this->load->model('Common_model');
        }

        
    public function leaverequestTable()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $header= $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                $branchID = $jwtData['branchID'];
                if ($jwtData['role'] == 'principal') {
                    $totalRows = $this->Common_model->getTotalRows("staff_leave_request",$branchID);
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
                        if($data = $this->HumanResource_model->fetchleaverequesttables($branchID,$offset,$perPage))
                        {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                            );
                        } else {
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                'msg' => NO_DATA_FOUND
                            );
                        }
                    }
                }
            }else {
                http_response_code(401);
                $arr = array('Status' => "failed", 'msg' => 'Try To unauthorized Access');
            }
         } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                exit;
            }
            echo json_encode($arr);
        }
    }
        public function approveleaveRequest()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
        } else {
            $header= $this->input->request_headers();
             $params   = json_decode(file_get_contents('php://input'), true);
            try{
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['branchID'];
                if ($jwtData['role'] == 'principal') {
                    $insert_array = array(
                        'status' => $params['status']
                    );
                    $staff_id=$params['staff_id'];
                    $staff_token = $this->Notification_model->pushNotificationByStaffIds($branchID, $staff_id);
                
                    if($params['status']=='approved')
                    {
                            $title='Leave Approved';
                            $message='Your leave request has been approved';
                    }else{
                        $title='Leave Request Rejected';
                        $message='Your leave request has been rejected';
                        
                    }
                    if(!empty($staff_token))
                    {
                       pushnotificationCommunication($title, $message, $staff_token[0], 'NoticeBoard', $branchID);
                    }
                    if ($this->Common_model->data_update('staff_leave_request', $insert_array, array("id" => $params['id']))) {
                        http_response_code('200');
                        $arr = array('Status' => "Success", 'data' => [$insert_array], "msg" => "leave  added Successfully");
                    } else {
                        http_response_code('500');
                        $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                    }
                }
            }
            catch (Exception $e){
            http_response_code('401');
            echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
            }
            echo json_encode($arr);
        }
      }
}
