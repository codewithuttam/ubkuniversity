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
class AdminInvoice extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('Admin_invoice_model');
        $this->load->model('Common_model');
        //header('Access-Control-Allow-Origin: *');
        //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
        //header('Access-Control-Max-Age: 1000');
        //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }


    public function invoice()
    {
       
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            exit;
        } else {
            $header = $this->input->request_headers();
            $receipt_id = $this->input->get('receipt_id');
           

            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $adminID = $jwtData['ID'];
                 $branch_id = $this->input->get('branch_id');
                    if ($invoiceDataRecord = $this->Admin_invoice_model->fetchPayingMonthlyPayments($adminID, $receipt_id)) {
                        //print_r();
                        $invoiceData['order_details'] = $invoiceDataRecord;
                        if(isset($branch_id) && $branch_id!='')
                        {
                          
                            $buyer_details = $this->Admin_invoice_model->getbuyerDetails($branch_id);
                           // print_r($buyer_details);exit;

                           /*
                           fee_receipt_info
                           
                           
                           
                           
                           */
                        }else{
                            $buyer_details = $this->Admin_invoice_model->fetchAdminTable($invoiceDataRecord[0]['fk_admin_id']);
                        }
                      
                       
                        // echo "<pre>";
                        // print_r($invoiceDataRecord);exit;
                        $invoiceData['buyer_details'] = $buyer_details[0];
                        $monthly_payments = $this->Admin_invoice_model->fetchMonthlyPaymentsInvoiceTable($receipt_id);
                        $invoiceData['order_details'][0]['monthly_payments'] = $monthly_payments;

                        if ($buyer_details[0]['fk_state_id'] == 28) {
                            $invoiceData['order_details'][0]['cgst_perc'] = 9;
                            $invoiceData['order_details'][0]['sgst_perc'] = 9;
                            $invoiceData['order_details'][0]['inStateTax'] = true;
                            $tax_amount = $invoiceDataRecord[0]['cgst'] + $invoiceDataRecord[0]['sgst'];
                            $invoiceData['order_details'][0]['tax_amount'] = $tax_amount;
                        } else {
                            $invoiceData['order_details'][0]['igst_perc'] = 18;
                            $invoiceData['order_details'][0]['inStateTax'] = false;
                            $invoiceData['order_details'][0]['tax_amount'] = $invoiceDataRecord[0]['igst'];
                        }
                        $grand_total = $invoiceData['order_details'][0]['grand_total'] ?? 0;
                        $invoiceData['order_details'][0]['grand_total'] = round($grand_total);
                        $invoiceData['order_details'][0]['round_off'] = round($invoiceData['order_details'][0]['grand_total'] - $grand_total, 2);
                        $invoiceData['order_details'][0]['hsn_no'] = "997331";

                        http_response_code('200');
                        $arr = array('Status' => "Success", "data" => $invoiceData);
                    } else {
                        http_response_code('200');
                        $arr = array('Status' => "Failed", "data" => []);
                     }
                
                echo json_encode($arr);
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                exit;
            }
        }
    }
}
