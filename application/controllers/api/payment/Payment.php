<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
    Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
    © CODE COPY RIGHT: UBK INFOTCH PVT LTD
    ® ALL RIGHT RESERVED
*/
require_once APPPATH . 'services/PaymentService.php';

/**
 * JWT-authenticated payment endpoints (create checkout session, verify after
 * browser return, poll status). Gateway-agnostic at this layer - all
 * HDFC/Juspay specifics live behind PaymentService/HdfcSmartGateway.
 *
 * Order staging (validating the fee/discount/fine math against the signed
 * order-data tokens and inserting the before_paymentgateway row) is NOT
 * duplicated here - it's already implemented and working in
 * PaymentProcess::storebeforepaymentGateway() /
 * PayOnline::storeHdfcbeforepaymentGateway(). The frontend stages the order
 * there first, then calls create() here with the resulting order_id to turn
 * it into an actual HDFC checkout session.
 */
class Payment extends My_Controller
{
    private PaymentService $paymentService;

    public function __construct()
    {
        parent::__construct();
        $this->paymentService = new PaymentService();
        $this->load->helper('logs_helper');
    }

    public function create()
    {
        $postData = $this->validateRequest('POST');

        try {
            [$branchID] = $this->resolveActor();

            $orderId = (string) ($postData['order_id'] ?? '');
            $customerId = (string) ($postData['customer_id'] ?? '');
            $returnUrl = (string) ($postData['return_url'] ?? '');
            $gatewayKey = (string) ($postData['gateway'] ?? 'hdfc_smartgateway');
            // 'app' = RN HyperSdkReact flow: the SDK closes the checkout only
            // when the webview hits the exact session return_url, so it must
            // not carry a query string HDFC would drop on the way back.
            $isAppClient = (string) ($postData['client'] ?? '') === 'app';
            writeLogFile('hdfcCreate', [
                'order_id' => $orderId,
                'customer_id' => $customerId,
                'return_url' => $returnUrl,
                'gateway' => $gatewayKey,
                'app_client' => $isAppClient,
            ], 'INFO=>' . $branchID);

            if ($orderId === '' || $customerId === '' || $returnUrl === '') {
                writeLogFile('hdfcCreate', ['error' => 'order_id, customer_id and return_url are required'], 'ERROR=>' . $branchID);
                $this->respondFailure(400, 'order_id, customer_id and return_url are required.', 'INVALID_REQUEST');
                return;
            }

            $before = $this->db->select('*')
                ->from('before_paymentgateway')
                ->where('order_id', $orderId)
                ->where('branch_id', $branchID)
                ->limit(1)
                ->get()
                ->row_array();

            if (!$before || !$this->isOwnOrderForStudent($branchID, $orderId)) {
                writeLogFile('hdfcCreate', ['error' => 'ORDER_NOT_STAGED', 'order_id' => $orderId], 'ERROR=>' . $branchID);
                $this->respondFailure(404, 'No staged order found for this order_id.', 'ORDER_NOT_STAGED');
                return;
            }

            if (($before['recipt_genrated'] ?? 'NO') === 'YES') {
                writeLogFile('hdfcCreate', ['error' => 'ORDER_ALREADY_PAID', 'order_id' => $orderId], 'ERROR=>' . $branchID);
                $this->respondFailure(409, 'This order has already been paid.', 'ORDER_ALREADY_PAID');
                return;
            }

            writeLogFile('hdfcCreate', [
                'order_id' => $orderId,
                'amount' => $before['order_amount'],
                'student_id' => $before['student_id'],
            ], 'STAGED=>' . $branchID);

            $result = $this->paymentService->createPayment($branchID, $gatewayKey, [
                'order_id' => $orderId,
                'amount' => $before['order_amount'],
                'customer_id' => $customerId,
                'return_url' => $returnUrl,
                'app_client' => $isAppClient,
                'udf3' => $before['student_id'],
            ]);
            writeLogFile('hdfcCreate', [
                'order_id' => $result['order_id'] ?? null,
                'status' => $result['status'] ?? null,
                'session_id' => $result['session_id'] ?? null,
                'checkout_url' => $result['checkout_url'] ?? null,
            ], 'RESULT=>' . $branchID);

            $this->response(200, 'Payment session created successfully.', $result);
        } catch (Throwable $throwable) {
            writeLogFile('hdfcCreate', [
                'order_id' => $postData['order_id'] ?? null,
                'error' => $throwable->getMessage(),
                'type' => get_class($throwable),
            ], 'ERROR=>' . ($branchID ?? 0));
            $this->handleFailure($throwable, 'PaymentProcess::create');
        }
    }

    public function verify()
    {
        $postData = $this->validateRequest('POST');

        try {
            [$branchID, $staffID, $roleType] = $this->resolveActor();

            $orderId = (string) ($postData['order_id'] ?? '');
            $gatewayKey = (string) ($postData['gateway'] ?? 'hdfc_smartgateway');
            writeLogFile('hdfcVerify', [
                'order_id' => $orderId,
                'gateway' => $gatewayKey,
                'staff_id' => $staffID,
                'role_type' => $roleType,
            ], 'INFO=>' . $branchID);

            if ($orderId === '') {
                writeLogFile('hdfcVerify', ['error' => 'order_id is required'], 'ERROR=>' . $branchID);
                $this->respondFailure(400, 'order_id is required.', 'INVALID_REQUEST');
                return;
            }

            if (!$this->isOwnOrderForStudent($branchID, $orderId)) {
                writeLogFile('hdfcVerify', ['error' => 'ORDER_NOT_FOUND', 'order_id' => $orderId], 'ERROR=>' . $branchID);
                $this->respondFailure(404, 'No order found for this order_id.', 'ORDER_NOT_FOUND');
                return;
            }

            $result = $this->paymentService->verifyAndFinalize($branchID, $staffID, $roleType, $gatewayKey, $orderId);
            writeLogFile('hdfcVerify', $result, 'RESULT=>' . $branchID);

            if (($result['status'] ?? null) !== 'SUCCESS') {
                $this->respondFailure(400, 'Payment could not be verified as successful.', 'PAYMENT_NOT_SUCCESSFUL', $result);
                return;
            }

            $this->response(200, 'Payment verified successfully.', $result);
        } catch (Throwable $throwable) {
            writeLogFile('hdfcVerify', [
                'order_id' => $postData['order_id'] ?? null,
                'error' => $throwable->getMessage(),
                'type' => get_class($throwable),
            ], 'ERROR=>' . ($branchID ?? 0));
            $this->handleFailure($throwable, 'PaymentProcess::verify');
        }
    }

    public function status($orderId = null)
    {
        $this->validateRequest('GET');

        try {
            [$branchID] = $this->resolveActor();

            $orderId = (string) $orderId;
            if ($orderId === '') {
                $this->respondFailure(400, 'order_id is required.', 'INVALID_REQUEST');
                return;
            }

            if (!$this->isOwnOrderForStudent($branchID, $orderId)) {
                $this->respondFailure(404, 'No order found for this order_id.', 'ORDER_NOT_FOUND');
                return;
            }

            $gatewayKey = (string) ($this->input->get('gateway') ?: 'hdfc_smartgateway');

            writeLogFile('hdfcStatus', ['order_id' => $orderId, 'gateway' => $gatewayKey], 'INFO=>' . $branchID);

            $result = $this->paymentService->getStatus($branchID, $gatewayKey, $orderId);
            writeLogFile('hdfcStatus', $result, 'RESULT=>' . $branchID);

            $this->response(200, 'Payment status fetched successfully.', $result);
        } catch (Throwable $throwable) {
            writeLogFile('hdfcStatus', [
                'order_id' => $orderId,
                'error' => $throwable->getMessage(),
                'type' => get_class($throwable),
            ], 'ERROR=>' . ($branchID ?? 0));
            $this->handleFailure($throwable, 'PaymentProcess::status');
        }
    }

    /**
     * @return array{0:int,1:int,2:string} [branchID, staffID, roleType]
     */
    private function resolveActor(): array
    {
        $jwtData = $this->getJwtData();

        if (($jwtData['role'] ?? null) === 'school') {
            return [(int) $jwtData['ID'], (int) $jwtData['ID'], 'Admin'];
        }

        if (($jwtData['role'] ?? null) === 'student') {
            // Same attribution the old app flow used (PayOnline).
            return [(int) $jwtData['branchID'], (int) $jwtData['ID'], 'Parent'];
        }

        return [(int) $jwtData['branchID'], (int) $jwtData['ID'], 'Staff'];
    }

    /**
     * A student-app token may only act on its own staged order; admin/staff
     * may act on any order in their branch.
     */
    private function isOwnOrderForStudent(int $branchID, string $orderId): bool
    {
        $jwtData = $this->getJwtData();
        if (($jwtData['role'] ?? null) !== 'student') {
            return true;
        }

        $row = $this->db->select('order_id')
            ->from('before_paymentgateway')
            ->where('order_id', $orderId)
            ->where('branch_id', $branchID)
            ->where('student_id', (int) $jwtData['ID'])
            ->limit(1)
            ->get()
            ->row_array();

        return (bool) $row;
    }

    private function respondFailure(int $code, string $message, string $errorCode, array $data = []): void
    {
        $this->response($code, $message, $data, [['code' => $errorCode]]);
    }

    /**
     * Every action-facing error funnels through here so nothing but a
     * generic message + error code ever reaches the response body (Step 20:
     * no SDK exception detail, file paths or credentials to the frontend).
     * The real message is always logged server-side.
     */
    private function handleFailure(Throwable $throwable, string $context): void
    {
        error_log('[' . $context . '] ' . $throwable->getMessage());

        if ($throwable instanceof UnexpectedValueException) {
            // Thrown by CreatorJwt::DecodeToken()/ensureKeyConfigured() for a
            // missing/invalid/expired token.
            $this->respondFailure(401, 'Unauthorized', 'UNAUTHORIZED');
            return;
        }

        if ($throwable instanceof PaymentGatewayException) {
            $this->respondFailure(400, 'Unable to process payment.', $throwable->getErrorCode());
            return;
        }

        if ($throwable instanceof InvalidArgumentException) {
            $this->respondFailure(400, 'Unable to process payment.', 'INVALID_REQUEST');
            return;
        }

        $this->respondFailure(500, 'Unable to process payment.', 'PAYMENT_GATEWAY_ERROR');
    }
}
