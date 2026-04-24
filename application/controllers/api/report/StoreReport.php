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

class StoreReport extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Common_model');
        $this->load->model('Store_model');
        $this->load->helper('main_helper');
    }
        public function stock_report()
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
                    $product_id=$this->input->get('product_id');
                    $duration=$this->input->get('duration');
                        $stock_report=$this->Store_model->getStockLedgerReport($branchID,$product_id,$duration);
                        if($stock_report){
                            http_response_code('200');
                            $arr = array('Status' => "Success","data"=>$stock_report);
                            echo json_encode($arr);
                        }else{
                            http_response_code('200');
                            echo json_encode(array( "Status" => false, "message" => "No stock report found."));exit;
                        }
                }
                catch (Exception $e){
                    http_response_code('401');
                        echo json_encode(array( "Status" => false, "message" => $e->getMessage()));exit;
                }
            }
        }
}

