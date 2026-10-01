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
require_once APPPATH . 'services/PaymentService.php';
require_once APPPATH . 'services/PaymentGatewayConfigService.php';
class PaymentProcess extends My_Controller
{
    /**
     * Fields always encrypted at rest for a given gateway key, regardless of
     * what the caller passes in "sensitive_fields" - so credential fields
     * don't end up stored in plaintext just because a client forgot to list
     * them. Merged with any client-supplied sensitive_fields in
     * saveGatewayConfig().
     */
    private const DEFAULT_SENSITIVE_FIELDS = [
        'hdfc_smartgateway' => ['merchant_id', 'key_uuid', 'payment_page_client_id'],
    ];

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
        $this->load->helper('logs_helper');
        $this->load->model('PaymentGatewayConfigModel');
    }
    public function index()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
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
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function getPaymentGatewayList()
    {
        $this->validateRequest('GET');

        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->PaymentGatewayConfigModel->getPaymentGatewayList( $branchID)) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data);
            } else {
                http_response_code('200');
                $arr = array('Status' => "failed", 'message' => PLEASE_TRY_AGAIN);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }


    public function switchPaymentGateway()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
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
            if ((empty($service_provider) || empty($student_id) || empty($academy_session_id) || $postData['amount'] == 0)) {
                http_response_code('400');
                $arr = array(
                    'Status' => "Failed",
                    "msg" => REQUIRED_FIELD
                );
                echo json_encode($arr);
                die;
            } else {
                $receipt_no = receiptNumber($branchID);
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
                    'payment_mode' => 'online',
                    'recived_by' => $staffID,
                    'role_type' => $role_type,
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
                        } else {
                            http_response_code('400');
                            $arr = array(
                                'Status' => "Failed",
                                "msg" => "!ohh something went Wrong please try Again"
                            );
                        }
                        echo json_encode($arr);
                        break;
                    case 'HDFC':
                        $order_id = $postData['order_id'] ?? $postData['clientTxnId'] ?? '';
                        writeLogFile('hdfcPaymentProcess', [
                            'order_id' => $order_id,
                            'staff_id' => $staffID,
                            'role_type' => $role_type,
                        ], 'INFO=>' . $branchID);
                        if (empty($order_id)) {
                            writeLogFile('hdfcPaymentProcess', ['error' => REQUIRED_FIELD], 'ERROR=>' . $branchID);
                            http_response_code('400');
                            echo json_encode(array('Status' => "Failed", 'msg' => REQUIRED_FIELD));
                            break;
                        }
                        try {
                            $paymentService = new PaymentService();
                            $result = $paymentService->verifyAndFinalize(
                                (int) $branchID,
                                (int) $staffID,
                                (string) $role_type,
                                'hdfc_smartgateway',
                                (string) $order_id
                            );
                            writeLogFile('hdfcPaymentProcess', $result, 'RESULT=>' . $branchID);
                            if (($result['status'] ?? null) === 'SUCCESS') {
                                $arr = array(
                                    'Status' => "Success",
                                    "msg" => "Fees Recipt Generated Successfully",
                                    "fees_recipt_id" => $result['fees_recipt_id'] ?? null,
                                );
                            } else {
                                http_response_code('400');
                                $arr = array('Status' => "Failed", "msg" => "!ohh something went Wrong please try Again");
                            }
                        } catch (PaymentGatewayException $e) {
                            error_log('[PaymentProcess::switchPaymentGateway:HDFC] ' . $e->getMessage());
                            writeLogFile('hdfcPaymentProcess', [
                                'order_id' => $order_id,
                                'error' => $e->getMessage(),
                                'code' => $e->getErrorCode(),
                            ], 'ERROR=>' . $branchID);
                            http_response_code('400');
                            $arr = array('Status' => "Failed", "msg" => "Unable to process payment.");
                        }
                        echo json_encode($arr);
                        break;
                    case 'Razorpay':
                    case 'Pinelab':
                        http_response_code('400');
                        echo json_encode(array('Status' => "Failed", 'msg' => 'Unsupported payment gateway'));
                        break;
                    default:
                        http_response_code('400');
                        $arr = array('Status' => "failed", 'message' => '!ohh something went Wrong please try Again');
                        echo json_encode($arr);
                        break;
                }
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function storebeforepaymentGateway()
    {
        $postData = $this->validateRequest('POST');

        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $order_id = $postData['order_id'];
            $udf3 = $postData['udf3'];
            $udf5 = json_decode($postData['udf5'], true);
            $total_fine = $postData['udf6'];
            $fine_details = $postData['udf7'];
            $student_id = $udf3;
            writeLogFile('hdfcStage', $postData, 'INFO=>' . $branchID);

            if ((empty($order_id) || empty($student_id) || empty($postData['amount']) || empty($udf5) || $postData['amount'] == 0)) {
                writeLogFile('hdfcStage', ['order_id' => $order_id, 'error' => REQUIRED_FIELD], 'ERROR=>' . $branchID);
                http_response_code('400');
                $arr = array(
                    'Status' => "Failed",
                    "msg" => REQUIRED_FIELD
                );
                echo json_encode($arr);
                die;
            }
            $orderencpData = [];
            foreach ($udf5 as $order_data) {
                try {
                    $decpt_orderdata = $this->objOfJwt->DecodeToken($order_data);
                    array_push($orderencpData, $decpt_orderdata);
                } catch (Exception $e) {
                    writeLogFile('hdfcStage', ['order_id' => $order_id, 'error' => 'Order data token decode failed: ' . $e->getMessage()], 'ERROR=>' . $branchID);
                    http_response_code('403');
                    echo json_encode(array("status" => "Failed", "message" => $e->getMessage()));
                    return;
                }
            }
            $total_due = array_sum(array_column($orderencpData, 'due_amount'));
            $payableAmount = ($total_due + $total_fine) - $postData['discount'];

            $orderAmount = $postData['amount'];
            $finalAmount = ($orderAmount + $postData['dueamount'] + $total_fine) - $postData['discount'];
            writeLogFile('hdfcStage', [
                'order_id' => $order_id,
                'total_due' => $total_due,
                'total_fine' => $total_fine,
                'payable_amount' => $payableAmount,
                'final_amount' => $finalAmount,
            ], 'AMOUNT=>' . $branchID);
            if ($student_id == $postData['udf3'] &&  $payableAmount == $finalAmount) {
                $arr = array(
                    'order_id' => $postData['order_id'],
                    'order_amount' => $orderAmount,
                    'student_id' => $postData['udf3'],
                    'session_id' => $postData['udf4'],
                    'order_data' => json_encode($orderencpData),
                    'total_fine' => $total_fine,
                    'due_amount' => $postData['dueamount'],
                    'discount_amount' => $postData['discount'],
                    'fine_details' => $fine_details,
                    'branch_id' => $branchID,
                );
                if ($this->FeesCollectionModel->storeHdfcbeforepaymentGateway($arr)) {
                    $arr = array('Status' => "Success");
                } else {
                    $arr = array('Status' => "Failed", "msg" => "!ohh something went Wrong please try Again");
                }
            } else {
                $arr = array('Status' => "Failed", "msg" => "Student ID or Amount is not match");
            }
            writeLogFile('hdfcStage', ['order_id' => $order_id, 'result' => $arr], 'RESULT=>' . $branchID);
            echo json_encode($arr);
        } catch (Exception $e) {
            writeLogFile('hdfcStage', ['error' => $e->getMessage()], 'ERROR=>' . ($branchID ?? 0));
            $this->response(401, $e->getMessage());
        }
    }

    /**
     * Generic create/update for any payment gateway's credentials - not
     * HDFC-specific. Delegates to PaymentGatewayConfigService, which writes
     * any *_key_pem field to <payment_secure_path>/<gateway>/branch_<ID>/
     * and AES-256-GCM encrypts sensitive_fields before persisting the rest
     * into a payment_gateway row keyed by (branch, gateway).
     *
     * Body: {"gateway": "hdfc_smartgateway", "data": {...gateway-specific
     * fields..., "sensitive_fields": ["field1", ...]}, "status": "Active"}.
     * "gateway" is required and must be one of the ALLOWED_GATEWAYS keys
     * (lowercase alnum/underscore, e.g. "hdfc_smartgateway", "sabpaisa").
     * "status" is optional (defaults to "Active"; must be "Active" or
     * "Decative" - matches the payment_gateway.status ENUM as created).
     * Known gateways also get a hardcoded set of fields encrypted regardless
     * of what "sensitive_fields" is passed - see DEFAULT_SENSITIVE_FIELDS.
     */
    public function saveGatewayConfig()
    {
        $postData = $this->validateRequest('POST');

        try {
            $jwtData = $this->getJwtData();
            $branchID =  $jwtData['branchID'];

            $gateway = trim((string) ($postData['gateway'] ?? ''));
            if ($gateway === '' || !preg_match('/^[a-z0-9_]+$/', $gateway)) {
                $this->response(400, 'A valid "gateway" key is required, e.g. "hdfc_smartgateway".');
            }

            $data = (array) ($postData['data'] ?? []);

            $defaultSensitive = self::DEFAULT_SENSITIVE_FIELDS[$gateway] ?? [];
            $requestedSensitive = array_map('strval', (array) ($data['sensitive_fields'] ?? []));
            $data['sensitive_fields'] = array_values(array_unique(array_merge($defaultSensitive, $requestedSensitive)));

            $status = trim((string) ($postData['status'] ?? 'Active'));

            $service = new PaymentGatewayConfigService();
            $service->saveConfig((int) $branchID, $gateway, $data, $status);

            $this->response(200, 'Payment gateway configuration saved successfully.');
        } catch (InvalidArgumentException $e) {
            $this->response(400, $e->getMessage());
        } catch (RuntimeException $e) {
            error_log('[PaymentProcess::saveGatewayConfig] ' . $e->getMessage());
            $this->response(500, 'Unable to save payment gateway configuration.');
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
