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
    class IncomeExpenseReports extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('FeesCollection_model');
            $this->load->model('Common_model');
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
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $branchID = $jwtData['ID'];
                    }else{
                        $branchID = $jwtData['branchID'];
                    }
                    $duration= $this->input->get("duration");
                    $academy_session_id = $this->input->get("session_id");
                    $getTransaction = $this->Report_model->getTransactionReports($branchID,$academy_session_id,$duration);
                    $creditData = $this->Report_model->getTransactionCredit($branchID,$academy_session_id,$duration);
                    $debitData =  $this->Report_model->getTransactionDebit($branchID,$academy_session_id,$duration);
                    if(count($getTransaction)>0)
                    {
                        $totalCredit=$creditData[0]['total_credit'];
                        $total_debit=    $debitData[0]['total_debit'];
                        http_response_code('200');
                        $arr = array(
                            'Status' => 'Success',
                            'data' => $getTransaction,
                            'total_credit' => number_format($totalCredit, 2),
                            'total_debit' => number_format($total_debit,2),
                        
                        );
                    }else{
                        http_response_code('200');
                        $arr = array('Status' => "Failed","data"=>[]);
                    }
                    echo json_encode($arr);
                }
                catch (Exception $e){
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
            }
           
        }
    }

