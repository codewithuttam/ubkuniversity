<?php 
if(!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
    require_once APPPATH . '/libraries/CreatorJwt.php';
 
    class IncomeExpenseReport extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();;
            $this->load->model('IncomeExpense_model');
            $this->load->model('Report_model');
        }

        public function index()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                $params = $this->input->post();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $adminID = $jwtData['ID'];
                    if($jwtData['role'] = 'Admin'){
                        $academy_session_id = $params['session'];
                        $session_details = $this->Report_model->getsessiondetails($academy_session_id);
                        $start_date = $session_details[0]['start_date'];
                        $end_date = $session_details[0]['end_date'];
                        if($report = $this->IncomeExpense_model->incomeexpenseReportforAdmin($academy_session_id,$start_date,$end_date,$adminID))
                        {    
                            http_response_code('200');
                            $arr = array('Status' => "Success","data"=>$report);
                        }else{
                            http_response_code('200');
                            $arr = array('Status' => "Failed","data"=>[]);
                        }
                    }else{
                        http_response_code('401');
                        $arr = array('Status' => "Unauthorized","data"=>[]);
                    }
                    echo json_encode($arr);
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            }
            
        }

        // public function incomeexpensebybranchID()
        // {
        //     $method = $this->input->server('REQUEST_METHOD');
        //     if ($method != 'GET') {
        //         echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
        //     } else {
        //         $header= $this->input->request_headers();
        //         $branchID = $this->input->get('branch_id');
        //         $academy_session_id = $this->input->get('session_id');
        //         try
        //         {    
        //             $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
        //             $adminID = $jwtData['ID'];
        //             if($jwtData['role'] = 'Admin'){
        //                 $session_details = $this->Report_model->getsessiondetails($academy_session_id);
        //                 $start_date = $session_details[0]['start_date'];
        //                 $end_date = $session_details[0]['end_date'];
        //                 if($report = $this->IncomeExpense_model->incomeexpenseReportforAdmin($academy_session_id,$start_date,$end_date,$adminID))
        //                 {    
        //                     http_response_code('200');
        //                     $arr = array('Status' => "Success","data"=>$report);
        //                 }else{
        //                     http_response_code('200');
        //                     $arr = array('Status' => "Failed","data"=>[]);
        //                 }
        //             }else{
        //                 http_response_code('401');
        //                 $arr = array('Status' => "Unauthorized","data"=>[]);
        //             }
        //             echo json_encode($arr);
        //         }
        //         catch (Exception $e){
        //             http_response_code('401');
        //             echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
        //         }
        //     }
        // }
    }
?>
