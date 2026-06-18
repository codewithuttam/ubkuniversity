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
class PaymentProcess extends My_Controller
{
   

    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('FeesCollectionModel');
        $this->load->model('CommonModel');
        $this->load->library('FeesAccountingService');
        $this->load->helper('main_helper');
        $this->load->helper('alert_helper');
        $this->load->helper('notification_helper');
    }
    public function index()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                $params   = json_decode($this->getRawRequestBody(), true);
                
                $arr = array(
                    'fk_branchID' => $branchID,
                    'data' => json_encode($params['data']),
                );
                if ($this->CommonModel->dataupdateInsert('payment_gateway', $arr, array('fk_branchID' => $branchID))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'message' => 'Payment Gateway Details Updated Successfully');
                } else {
                    http_response_code('400');
                    $arr = array('Status' => "failed", 'message' => PLEASE_TRY_AGAIN);
                }
                echo json_encode($arr);
                return;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                die;
            }
        }
    }
    public function getPaymentGatewayList()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                } else {
                    $branchID = $jwtData['branchID'];
                }
                if ($data=$this->CommonModel->fetch_all_table_new('payment_gateway',array('fk_branchID' => $branchID))) {
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data'=>$data);
                } else {
                    http_response_code('200');
                    $arr = array('Status' => "failed", 'message' => PLEASE_TRY_AGAIN);
                }
                echo json_encode($arr);
                return;
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }
    

    public function switchPaymentGateway()
    {

        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                if ($jwtData['role'] == 'school') {
                    $branchID = $jwtData['ID'];
                    $role_type = 'Admin';
                    $staffID = $jwtData['ID'];
                } else {
                    $staffID = $jwtData['ID'];
                    $branchID = $jwtData['branchID'];
                    $role_type = 'Staff';
                }
                $postData   = json_decode($this->getRawRequestBody(), true);
                $student_id = $postData['student_id'];
                $academy_session_id = $postData['academy_session_id'];
                $service_provider = $postData['service_provider'];
                if ((empty($service_provider) || empty($student_id) || empty($academy_session_id) || $postData['amount']==0)) {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                    echo json_encode($arr);
                    return;
                } else {
                    $receipt_no= receiptNumber($branchID);
                        $payment_reciept = array(
                        'receipt_no' => $receipt_no,
                        'Fees_info' => 'fess master payment',
                        'fees_discount' => 0,
                        'receipt_amount' => $postData['amount'],
                        'total_payable_amount' => $postData['amount'],
                        'receipt_date' => date('Y-m-d'),
                        'fk_student_id' => $student_id,
                        'fk_branchID' => $branchID,
                        'receipt_type' => 'Fees_master',
                        'payment_mode' =>'online',
                        'recived_by' => $staffID,
                        'role_type' => $role_type,
                        'payment_status' => 'paid',
                        'academy_session_id' => $academy_session_id,
                        'fk_emi_id' => 0
                    );
                switch ($service_provider) {
                    case 'SabPaisa':
                         $txn_id = $postData['sabpaisaTxnId'];
                         $clientTxnId = $postData['clientTxnId'];
                         $payment_reciept['TxnId'] = $txn_id;
                         if ($paymentResult = $this->FeesCollectionModel->collectFessmasterPaymentOnlineDetails($student_id, $payment_reciept, $clientTxnId)) {
                             $fees_recipt_id = (int) ($paymentResult['receipt_id'] ?? 0);
                             $payment_reciept = (array) ($paymentResult['payment_receipt'] ?? $payment_reciept);
                             $fees_data = (array) ($paymentResult['fees_data'] ?? []);

                             $this->feesaccountingservice->createFeesMasterReceiptVoucher(
                                 (int) $branchID,
                                 (int) $staffID,
                                 (string) $payment_reciept['receipt_date'],
                                 [
                                     'payment_type' => 'online',
                                     'amount' => $postData['amount'],
                                     'emi_discount' => 0,
                                     'total_fine' => (float) ($payment_reciept['total_fine'] ?? 0),
                                     'notes' => '',
                                 ],
                                 (array) $payment_reciept,
                                 (array) $fees_data,
                                 (int) $fees_recipt_id
                             );
                          
                             $arr = array(
                                'Status' => "Success",
                                "msg" => "Fees Recipt Generated Successfully",
                                "fees_recipt_id" => $fees_recipt_id
                            );
                            
                          }else{
                             http_response_code('400');
                             $arr = array(
                                'Status' => "Failed",
                                "msg" => "!ohh something went Wrong please try Again"
                            );
                            
                          }
                           echo json_encode($arr);
                           return;
                    case 'Razorpay':
                    case 'HDFC':
                    case 'Pinelab':
                        http_response_code('400');
                        echo json_encode(array('Status' => "Failed", 'msg' => 'Unsupported payment gateway'));
                        return;
                    default:
                        http_response_code('400');
                        $arr = array('Status' => "failed", 'message' => '!ohh something went Wrong please try Again');
                        echo json_encode($arr);
                        return;
                }
            }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }
    public function storebeforepaymentGateway()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            return;
        } else {
            $header = $this->input->request_headers();
            try {
                $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                $branchID = $jwtData['branchID'];
                
                $postData   = json_decode($this->getRawRequestBody(), true);
                $order_id = $postData['order_id'];
                $udf3 = $postData['udf3'];
                $udf5 = json_decode($postData['udf5'], true);
                $total_fine = $postData['udf6'];
                $fine_details = $postData['udf7'];
                $student_id = $udf3;

                if ((empty($order_id) || empty($student_id) || empty($postData['amount']) || empty($udf5) || $postData['amount'] == 0)) {
                    http_response_code('400');
                    $arr = array(
                        'Status' => "Failed",
                        "msg" => REQUIRED_FIELD
                    );
                    echo json_encode($arr);
                    return;
                } else {
                    $orderencpData = [];
                    foreach ($udf5 as $order_data) {
                        try {
                            $decpt_orderdata = $this->objOfJwt->DecodeToken($order_data);
                            array_push($orderencpData, $decpt_orderdata);
                        } catch (Exception $e) {
                            http_response_code('403');
                            echo json_encode(array("status" => "Failed", "message" => $e->getMessage()));
                            return;
                        }
                    }
                    $total_due = array_sum(array_column($orderencpData, 'due_amount'));
                    $payableAmount = $total_due + $total_fine;
                    if ($student_id == $postData['udf3'] &&  $payableAmount == $postData['amount']) {
                        $arr = array(
                            'order_id' => $postData['order_id'],
                            'order_amount' => $payableAmount,
                            'student_id' => $postData['udf3'],
                            'session_id' => $postData['udf4'],
                            'order_data' => json_encode($orderencpData),
                            'total_fine' => $total_fine,
                            'fine_details' => $fine_details,
                            'branch_id' => $branchID,
                        );
                        if ($this->FeesCollectionModel->storeHdfcbeforepaymentGateway($arr)) {
                            $arr = array('Status' => "Success");
                        } else {
                            $arr = array('Status' => "Failed1");
                        }
                    } else {
                        $arr = array('Status' => "Failed2");
                    }
                    echo json_encode($arr);
                    return;
                }
            } catch (Exception $e) {
                http_response_code('401');
                echo json_encode(array("status" => false, "message" => $e->getMessage()));
                return;
            }
        }
    }
}

