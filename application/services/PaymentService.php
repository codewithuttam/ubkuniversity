<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'services/PaymentGatewayConfigService.php';
require_once APPPATH . 'libraries/payment/PaymentGateway.php';
require_once APPPATH . 'libraries/payment/PaymentGatewayException.php';
require_once APPPATH . 'libraries/payment/HdfcSmartGateway.php';
require_once APPPATH . 'libraries/payment/SabPaisaGateway.php';
require_once APPPATH . 'libraries/payment/RazorpayGateway.php';

/**
 * Resolves a gateway key ('hdfc_smartgateway' today) to a configured
 * PaymentGatewayInterface instance, and orchestrates the ERP side of a
 * payment: verify with the gateway, then reuse the *existing* fee/receipt/
 * accounting pipeline (FeesCollectionModel::collectFessmasterPaymentOnlineDetails
 * + FeesAccountingService::createFeesMasterReceiptVoucher) - the exact two
 * calls api/payment_gateway/PaymentProcess.php's 'SabPaisa' case already
 * makes. This class contains zero HDFC/Juspay-specific logic and zero fee
 * calculation logic - only tenant/gateway resolution and the
 * verify -> amount-check -> finalize orchestration.
 *
 * Lives in application/services/ per the requested architecture; loaded via
 * explicit require_once (see PaymentGatewayConfigService's docblock for why).
 */
class PaymentService
{
    /** @var MY_Controller */
    private $ci;
    private PaymentGatewayConfigService $configService;

    /** @var array<string,class-string<PaymentGatewayInterface>> */
    private array $gateways = [
        'hdfc_smartgateway' => HdfcSmartGateway::class,
        // SabPaisaGateway only supports the processWebhook() path (see its
        // class docblock) - order creation for SabPaisa still lives in
        // api/payment_gateway/PaymentProcess.php's separate flow.
        'sabpaisa' => SabPaisaGateway::class,
        // Razorpay, and Axis Bank's gateway (Razorpay underneath, rzp_ keys).
        'razorpay' => RazorpayGateway::class,
        // Future gateways register here only - e.g.
        // 'juspay' => JuspayGateway::class, 'paytm' => PaytmGateway::class.
    ];

    public function __construct()
    {
        $this->ci = get_instance();
        $this->configService = new PaymentGatewayConfigService();
        $this->ci->load->model('FeesCollectionModel');
        $this->ci->load->library('FeesAccountingService');
        $this->ci->load->helper('main_helper');
        $this->ci->load->helper('logs_helper');
    }

    public function getGateway(int $branchID, string $gatewayKey): PaymentGatewayInterface
    {
        // payment_gateway.gateway is an ENUM ('Razorpay', ...) and the
        // frontend sends whatever case the DB row shows.
        $gatewayKey = strtolower(trim($gatewayKey));
        if (!isset($this->gateways[$gatewayKey])) {
            throw new InvalidArgumentException("Unknown payment gateway '{$gatewayKey}'.");
        }

        $config = $this->configService->getConfig($branchID, $gatewayKey);
        $class = $this->gateways[$gatewayKey];

        return new $class($config);
    }

    /**
     * @param array<string,mixed> $paymentData
     * @return array<string,mixed>
     */
    public function createPayment(int $branchID, string $gatewayKey, array $paymentData): array
    {
        $paymentData['branch_id'] = $branchID;

        return $this->getGateway($branchID, $gatewayKey)->createPayment($paymentData);
    }

    /**
     * @return array<string,mixed>
     */
    public function getStatus(int $branchID, string $gatewayKey, string $orderId): array
    {
        return $this->getGateway($branchID, $gatewayKey)->getPaymentStatus($orderId);
    }

    /**
     * Called by the JWT-authenticated Payment::verify() endpoint after the
     * browser returns from the gateway's hosted checkout page.
     *
     * $reconcile = true (admin "missed transaction" enquiry) books the receipt
     * on the order's original date (before_paymentgateway.created_at) so it
     * matches the gateway portal date-wise, and for SabPaisa stores the
     * SabPaisa txnId in fee_receipt.TxnId.
     *
     * @return array<string,mixed>
     */
    public function verifyAndFinalize(
        int $branchID,
        int $staffID,
        string $roleType,
        string $gatewayKey,
        string $orderId,
        bool $reconcile = false
    ): array {
        writeLogFile('paymentService', [
            'step' => 'verifyAndFinalize',
            'gateway' => $gatewayKey,
            'order_id' => $orderId,
            'staff_id' => $staffID,
            'role_type' => $roleType,
        ], 'INFO=>' . $branchID);

        $gateway = $this->getGateway($branchID, $gatewayKey);
        $status = $gateway->getPaymentStatus($orderId);
        writeLogFile('paymentService', ['step' => 'gatewayStatus', 'status' => $status], 'INFO=>' . $branchID);

        $verified = $gateway->verifyPayment($status);
        writeLogFile('paymentService', ['step' => 'verifyPayment', 'verified' => $verified], 'INFO=>' . $branchID);

        $options = [];
        if ($reconcile) {
            $options['use_order_date'] = true;
            if ($gatewayKey === 'sabpaisa') {
                $options['gateway_txn_id'] = (string) ($verified['txn_id'] ?? '');
            }
        }

        return $this->finalize($branchID, $staffID, $roleType, $orderId, $verified, $options);
    }

    /**
     * Called by the unauthenticated PaymentWebhook::hdfc() endpoint, after it
     * has already resolved and activated the correct tenant database.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function handleWebhook(int $branchID, string $gatewayKey, array $payload): array
    {
        writeLogFile('paymentService', [
            'step' => 'handleWebhook',
            'gateway' => $gatewayKey,
            'order_id' => $payload['order_id'] ?? $payload['orderId'] ?? $payload['merchant_txn_id'] ?? null,
        ], 'INFO=>' . $branchID);

        $gateway = $this->getGateway($branchID, $gatewayKey);
        $verified = $gateway->processWebhook($payload);
        $orderId = (string) ($verified['order_id'] ?? '');
        writeLogFile('paymentService', ['step' => 'processWebhook', 'verified' => $verified], 'INFO=>' . $branchID);

        // No JWT on a server-to-server webhook, so there's no staff/role to
        // attribute the receipt to - recorded as system-originated.
        return $this->finalize($branchID, 0, 'System', $orderId, $verified);
    }

    /**
     * Cross-checks the gateway-confirmed status/amount against ERP's own
     * staged before_paymentgateway row (Step 18: never trust the gateway
     * response's amount alone) and, only once, runs the existing receipt +
     * accounting pipeline. A replay (verify called twice, or webhook + verify
     * both firing for the same order) is detected via
     * before_paymentgateway.recipt_genrated and returns the already-created
     * receipt instead of erroring or double-booking (Step 17).
     *
     * $options: use_order_date (bool) - date the receipt/transaction on
     * before_paymentgateway.created_at instead of today; gateway_txn_id
     * (string) - store this in fee_receipt.TxnId instead of the order_id.
     *
     * @param array<string,mixed> $verified
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    private function finalize(
        int $branchID,
        int $staffID,
        string $roleType,
        string $orderId,
        array $verified,
        array $options = []
    ): array {
        writeLogFile('paymentService', [
            'step' => 'finalize',
            'order_id' => $orderId,
            'status' => $verified['status'] ?? null,
            'amount' => $verified['amount'] ?? null,
        ], 'INFO=>' . $branchID);

        if ($orderId === '') {
            writeLogFile('paymentService', ['step' => 'finalize', 'error' => 'MISSING_ORDER_ID'], 'ERROR=>' . $branchID);
            throw new PaymentGatewayException('Missing order_id for payment finalization.', 'MISSING_ORDER_ID');
        }

        // Online admission orders ("ADM...") are staged in admission_payments,
        // not before_paymentgateway, and settle an admission fee, not a
        // student fee receipt. Same verification rules, own finalizer.
        // Every other order continues below unchanged.
        if (strncmp($orderId, 'ADM', 3) === 0) {
            require_once APPPATH . 'libraries/admission/AdmissionPaymentService.php';
            return (new AdmissionPaymentService())->finalizeGateway($branchID, $orderId, $verified);
        }

        // University fee orders ("UFE...", U7) are staged in
        // uni_fee_online_orders and settle university fee demands. Same
        // verification rules (tenant, order, student, amount, once only),
        // own finalizer. Every other order continues below unchanged.
        // University recruitment fee orders ("URC...", U11b) are staged in
        // uni_rec_payments and settle a candidate's application fee. Same
        // verification rules (tenant, order, candidate, amount, once only),
        // own finalizer. Every other order continues below unchanged.
        if (strncmp($orderId, 'URC', 3) === 0) {
            require_once APPPATH . 'libraries/university/UniversityRecruitmentPaymentService.php';
            $this->ci->load->model('UniversityRecruitmentModel');
            $this->ci->load->model('UniversityFinanceModel');
            $this->ci->load->library('ActivityLog');
            $this->ci->load->library('AccountingService');
            $ci = $this->ci;
            $service = new UniversityRecruitmentPaymentService(
                $ci->UniversityRecruitmentModel,
                $ci->UniversityFinanceModel,
                null,
                static function (array $entry) use ($ci): void {
                    $ci->activitylog->save($entry);
                },
                static fn (array $voucher): int => (int) $ci->accountingservice->createVoucher($voucher)
            );
            return $service->finalizeOnline($branchID, $orderId, $verified);
        }

        if (strncmp($orderId, 'UFE', 3) === 0) {
            require_once APPPATH . 'libraries/university/UniversityFeeCollectionService.php';
            $this->ci->load->model('UniversityFeeModel');
            $this->ci->load->library('ActivityLog');
            $this->ci->load->library('AccountingService');
            $ci = $this->ci;
            $service = new UniversityFeeCollectionService(
                $ci->UniversityFeeModel,
                null,
                static function (array $entry) use ($ci): void {
                    $ci->activitylog->save($entry);
                },
                static fn (array $voucher): int => (int) $ci->accountingservice->createVoucher($voucher)
            );
            return $service->finalizeOnline($branchID, $orderId, $verified);
        }

        if (($verified['status'] ?? null) !== 'SUCCESS') {
            writeLogFile('paymentService', [
                'step' => 'finalize',
                'order_id' => $orderId,
                'skipped' => 'status not SUCCESS',
                'raw_status' => $verified['raw_status'] ?? null,
            ], 'INFO=>' . $branchID);
            return [
                'finalized' => false,
                'status' => $verified['status'] ?? 'FAILED',
                'raw_status' => $verified['raw_status'] ?? null,
                'order_id' => $orderId,
            ];
        }

        
        $before = $this->ci->db->select('*')
            ->from('before_paymentgateway')
            ->where('order_id', $orderId)
            ->limit(1)
            ->get()
            ->row_array();

        if (!$before) {
            writeLogFile('paymentService', ['step' => 'finalize', 'order_id' => $orderId, 'error' => 'ORDER_NOT_STAGED'], 'ERROR=>' . $branchID);
            throw new PaymentGatewayException('No pending order found for this transaction.', 'ORDER_NOT_STAGED');
        }

        if ((int) $before['branch_id'] !== $branchID) {
            // A different tenant's order_id must never finalize against this
            // tenant's ledger, even if the gateway/webhook says CHARGED.
            writeLogFile('paymentService', [
                'step' => 'finalize',
                'order_id' => $orderId,
                'error' => 'ORDER_BRANCH_MISMATCH',
                'staged_branch_id' => $before['branch_id'],
            ], 'ERROR=>' . $branchID);
            throw new PaymentGatewayException('Order does not belong to this tenant.', 'ORDER_BRANCH_MISMATCH');
        }

        // The gateway's own order_id must be the order being finalized - a
        // SUCCESS for one order can never be booked against another.
        if ((string) ($verified['order_id'] ?? '') !== $orderId) {
            writeLogFile('paymentService', [
                'step' => 'finalize',
                'order_id' => $orderId,
                'error' => 'ORDER_ID_MISMATCH',
                'gateway_order_id' => $verified['order_id'] ?? null,
            ], 'ERROR=>' . $branchID);
            throw new PaymentGatewayException('Payment response does not belong to this order.', 'ORDER_ID_MISMATCH');
        }

        // udf3 carries the student id the order was created for (HDFC).
        $gatewayStudent = $verified['student_ref'] ?? null;
        if ($gatewayStudent !== null && $gatewayStudent !== '' && (string) $gatewayStudent !== (string) $before['student_id']) {
            writeLogFile('paymentService', [
                'step' => 'finalize',
                'order_id' => $orderId,
                'error' => 'ORDER_STUDENT_MISMATCH',
                'gateway_student' => $gatewayStudent,
                'staged_student' => $before['student_id'],
            ], 'ERROR=>' . $branchID);
            throw new PaymentGatewayException('Payment response does not belong to this student.', 'ORDER_STUDENT_MISMATCH');
        }

        // A missing amount is a failure, not a pass - a SUCCESS with no
        // amount can't prove the full order value was paid.
        $gatewayAmount = $verified['amount'] ?? null;
        if ($gatewayAmount === null || round((float) $gatewayAmount, 2) !== round((float) $before['order_amount'], 2)) {
            writeLogFile('paymentService', [
                'step' => 'finalize',
                'order_id' => $orderId,
                'error' => 'AMOUNT_MISMATCH',
                'gateway_amount' => $gatewayAmount,
                'order_amount' => $before['order_amount'],
            ], 'ERROR=>' . $branchID);
            throw new PaymentGatewayException('Payment amount does not match the expected order amount.', 'AMOUNT_MISMATCH');
        }

        $gatewayTxnId = trim((string) ($options['gateway_txn_id'] ?? ''));
        $receiptTxnId = $gatewayTxnId !== '' ? $gatewayTxnId : $orderId;

        $paidAt = null;
        if (!empty($options['use_order_date']) && !empty($before['created_at'])) {
            $createdTimestamp = strtotime((string) $before['created_at']);
            if ($createdTimestamp !== false) {
                $paidAt = date('Y-m-d H:i:s', $createdTimestamp);
            }
        }

        if (($before['recipt_genrated'] ?? 'NO') === 'YES') {
            $existing = $this->existingReceiptResult($branchID, $orderId, true, $receiptTxnId);
            writeLogFile('paymentService', ['step' => 'finalize', 'already_processed' => $existing], 'INFO=>' . $branchID);
            return $existing;
        }

        $receiptNo = receiptNumber($branchID);
        $paymentReceipt = [
            'receipt_no' => $receiptNo,
            'Fees_info' => 'fess master payment',
            'fees_discount' => 0,
            'receipt_amount' => $before['order_amount'],
            'total_payable_amount' => $before['order_amount'],
            'receipt_date' => $paidAt !== null ? substr($paidAt, 0, 10) : date('Y-m-d'),
            'fk_student_id' => $before['student_id'],
            'fk_branchID' => $branchID,
            'receipt_type' => 'Fees_master',
            'payment_mode' => 'online',
            'recived_by' => $staffID,
            'role_type' => $roleType,
            'academy_session_id' => $before['session_id'],
            'notes' => $before['notes'],
            'fk_emi_id' => 0,
            'TxnId' => $receiptTxnId,
        ];

        $paymentResult = $this->ci->FeesCollectionModel->collectFessmasterPaymentOnlineDetails(
            $before['student_id'],
            $paymentReceipt,
            $orderId,
            $paidAt
        );

        if (!$paymentResult) {
            // collectFessmasterPaymentOnlineDetails only matches rows with
            // recipt_genrated = 'NO'; a concurrent finalize (e.g. webhook and
            // browser-verify racing) could have already flipped it between
            // the check above and here. Treat that as success, not failure.
            $result = $this->existingReceiptResult($branchID, $orderId, true, $receiptTxnId);
            if ($result['fees_recipt_id'] !== null) {
                writeLogFile('paymentService', ['step' => 'collectPayment', 'concurrent_finalize' => $result], 'INFO=>' . $branchID);
                return $result;
            }

            writeLogFile('paymentService', ['step' => 'collectPayment', 'order_id' => $orderId, 'error' => 'RECEIPT_FINALIZE_FAILED'], 'ERROR=>' . $branchID);
            throw new PaymentGatewayException('Unable to finalize payment receipt.', 'RECEIPT_FINALIZE_FAILED');
        }

        $feesReceiptId = (int) ($paymentResult['receipt_id'] ?? 0);
        writeLogFile('paymentService', [
            'step' => 'collectPayment',
            'order_id' => $orderId,
            'receipt_no' => $receiptNo,
            'fees_recipt_id' => $feesReceiptId,
        ], 'INFO=>' . $branchID);
        $finalReceipt = (array) ($paymentResult['payment_receipt'] ?? $paymentReceipt);
        $feesData = (array) ($paymentResult['fees_data'] ?? []);

        $this->ci->feesaccountingservice->createFeesMasterReceiptVoucher(
            $branchID,
            $staffID,
            (string) $finalReceipt['receipt_date'],
            [
                'payment_type' => 'online',
                'amount' => $before['order_amount'],
                'emi_discount' => 0,
                'total_fine' => (float) ($finalReceipt['total_fine'] ?? 0),
                'notes' => '',
            ],
            $finalReceipt,
            $feesData,
            $feesReceiptId
        );
        writeLogFile('paymentService', [
            'step' => 'accountingVoucher',
            'order_id' => $orderId,
            'fees_recipt_id' => $feesReceiptId,
        ], 'RESULT=>' . $branchID);

        return [
            'finalized' => true,
            'status' => 'SUCCESS',
            'already_processed' => false,
            'order_id' => $orderId,
            'fees_recipt_id' => $feesReceiptId,
            'receipt_no' => $receiptNo,
            'order_amount' => $before['order_amount'],
            'receipt_date' => $finalReceipt['receipt_date'],
            'txn_id' => $receiptTxnId,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function existingReceiptResult(int $branchID, string $orderId, bool $alreadyProcessed, ?string $txnId = null): array
    {
        // A reconciled SabPaisa receipt carries the gateway txnId, not the order_id.
        $existing = $this->ci->db->select('id,receipt_no,receipt_amount')
            ->from('fee_receipt')
            ->where_in('TxnId', array_values(array_unique(array_filter([$orderId, (string) $txnId]))))
            ->where('fk_branchID', $branchID)
            ->limit(1)
            ->get()
            ->row_array();

        return [
            'finalized' => $existing !== null,
            'status' => 'SUCCESS',
            'already_processed' => $alreadyProcessed,
            'order_id' => $orderId,
            'fees_recipt_id' => $existing['id'] ?? null,
            'receipt_no' => $existing['receipt_no'] ?? null,
            'order_amount' => $existing['receipt_amount'],
        ];
    }
}
