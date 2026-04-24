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
    class PayRoleReport extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
             $this->load->model('Payroll_model');
             $this->load->model('Staff_model');
             $this->load->helper('main_helper');
             $this->load->helper('fees_helper');
        }
        public function index()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try
                {
                    $this->objOfJwt->DecodeToken($header['Authorization']);
                    $staff_id= $this->input->get("staff_id");
                    $duration= $this->input->get("duration");
                    $search_date_start =$duration[0];
                    $search_date_end =$duration[1];
                    $start_date = date('Y-m', strtotime($search_date_start));
                    $end_date = date('Y-m', strtotime($search_date_end));
                    if($get_paid = $this->Payroll_model->staffpayrollReportEmployee($start_date, $end_date, $staff_id))
                    {
                        http_response_code('200');
                        $arr = array('Status' => "Success","data"=>$get_paid);

                    }else{
                        http_response_code('200');
                        $arr = array('Status' => "Failed","data"=>[]);
                    }
                  echo json_encode($arr);exit;
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            }
        }
    }


