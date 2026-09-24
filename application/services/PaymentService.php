<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'services/PaymentGatewayConfigService.php';
require_once APPPATH . 'libraries/payment/PaymentGateway.php';
require_once APPPATH . 'libraries/payment/PaymentGatewayException.php';
require_once APPPATH . 'libraries/payment/HdfcSmartGateway.php';
require_once APPPATH . 'libraries/payment/SabPaisaGateway.php';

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
     * @return array<string,mixed>
     */
    public function verifyAndFinalize(
        int $branchID,
        int $staffID,
        string $roleType,
        string $gatewayKey,
        string $orderId
    ): array {
        $gateway = $this->getGateway($branchID, $gatewayKey);
        $status = $gateway->getPaymentStatus($orderId);
        $verified = $gateway->verifyPayment($status);

        return $this->finalize($branchID, $staffID, $roleType, $orderId, $verified);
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
        $gateway = $this->getGateway($branchID, $gatewayKey);
        $verified = $gateway->processWebhook($payload);
        $orderId = (string) ($verified['order_id'] ?? '');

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
     * @param array<string,mixed> $verified
     * @return array<string,mixed>
     */
    private function finalize(int $branchID, int $staffID, string $roleType, string $orderId, array $verified): array
    {
    
        if ($orderId === '') {
            throw new PaymentGatewayException('Missing order_id for payment finalization.', 'MISSING_ORDER_ID');
        }

        if (($verified['status'] ?? null) !== 'SUCCESS') {
            return [
                'finalized' => false,
                'status' => $verified['status'] ?? 'FAILED',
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
            throw new PaymentGatewayException('No pending order found for this transaction.', 'ORDER_NOT_STAGED');
        }

        if ((int) $before['branch_id'] !== $branchID) {
            // A different tenant's order_id must never finalize against this
            // tenant's ledger, even if the gateway/webhook says CHARGED.
            throw new PaymentGatewayException('Order does not belong to this tenant.', 'ORDER_BRANCH_MISMATCH');
        }

        $gatewayAmount = $verified['amount'] ?? null;
        if ($gatewayAmount !== null && round((float) $gatewayAmount, 2) !== round((float) $before['order_amount'], 2)) {
            throw new PaymentGatewayException('Payment amount does not match the expected order amount.', 'AMOUNT_MISMATCH');
        }

        if (($before['recipt_genrated'] ?? 'NO') === 'YES') {
            return $this->existingReceiptResult($branchID, $orderId, true);
        }

        $receiptNo = receiptNumber($branchID);
        $paymentReceipt = [
            'receipt_no' => $receiptNo,
            'Fees_info' => 'fess master payment',
            'fees_discount' => 0,
            'receipt_amount' => $before['order_amount'],
            'total_payable_amount' => $before['order_amount'],
            'receipt_date' => date('Y-m-d'),
            'fk_student_id' => $before['student_id'],
            'fk_branchID' => $branchID,
            'receipt_type' => 'Fees_master',
            'payment_mode' => 'online',
            'recived_by' => $staffID,
            'role_type' => $roleType,
            'academy_session_id' => $before['session_id'],
            'fk_emi_id' => 0,
            'TxnId' => $orderId,
        ];

        $paymentResult = $this->ci->FeesCollectionModel->collectFessmasterPaymentOnlineDetails(
            $before['student_id'],
            $paymentReceipt,
            $orderId
        );

        if (!$paymentResult) {
            // collectFessmasterPaymentOnlineDetails only matches rows with
            // recipt_genrated = 'NO'; a concurrent finalize (e.g. webhook and
            // browser-verify racing) could have already flipped it between
            // the check above and here. Treat that as success, not failure.
            $result = $this->existingReceiptResult($branchID, $orderId, true);
            if ($result['fees_recipt_id'] !== null) {
                return $result;
            }

            throw new PaymentGatewayException('Unable to finalize payment receipt.', 'RECEIPT_FINALIZE_FAILED');
        }

        $feesReceiptId = (int) ($paymentResult['receipt_id'] ?? 0);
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

        return [
            'finalized' => true,
            'status' => 'SUCCESS',
            'already_processed' => false,
            'order_id' => $orderId,
            'fees_recipt_id' => $feesReceiptId,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function existingReceiptResult(int $branchID, string $orderId, bool $alreadyProcessed): array
    {
        $existing = $this->ci->db->select('id')
            ->from('fee_receipt')
            ->where('TxnId', $orderId)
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
        ];
    }
}
