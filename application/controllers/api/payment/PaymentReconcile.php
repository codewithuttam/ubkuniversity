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
 * Admin "update missed transaction" screen.
 *
 * A paid order can be left with recipt_genrated = 'NO' when the browser
 * never came back to the return URL and the webhook never arrived.
 * pendingOrders() lists those staged orders; enquiry() asks the school's
 * gateway for one order_id (SabPaisa Transaction Enquiry API, or HDFC
 * SmartGateway order status) and, only if the gateway says paid for the
 * same order and amount, runs the normal PaymentService::finalize()
 * pipeline (receipt + accounting voucher). Orders already at 'YES' are never
 * re-processed; finalize() also claims the row atomically, so a late
 * webhook racing this button cannot double-book.
 *
 * The gateway differs school to school, so gateways() returns the branch's
 * active gateways that support this check.
 */
class PaymentReconcile extends My_Controller
{
    private const MAX_ROWS = 500;

    /**
     * Gateways with a server-side status lookup (getPaymentStatus()),
     * PaymentService key => display label.
     */
    private const SUPPORTED_GATEWAYS = [
        'sabpaisa' => 'SabPaisa',
        'hdfc_smartgateway' => 'HDFC SmartGateway',
        'razorpay' => 'Razorpay / Axis Bank',
    ];

    private PaymentService $paymentService;

    public function __construct()
    {
        parent::__construct();
        $this->paymentService = new PaymentService();
        $this->load->helper('logs_helper');
    }

    /**
     * GET api/payment/reconcile/pending?from_date=Y-m-d&to_date=Y-m-d&search=
     * Staged online orders with no receipt yet (recipt_genrated = 'NO').
     */
    public function pendingOrders()
    {
        $this->validateRequest('GET');

        try {
            [$branchID] = $this->resolveActor();

            $fromDate = (string) $this->input->get('from_date');
            $toDate = (string) $this->input->get('to_date');
            $search = trim((string) $this->input->get('search'));

            $this->db->select('bp.id, bp.order_id, bp.order_amount, bp.student_id, bp.session_id, bp.created_at,'
                . ' s.admission_no, s.firstname, s.lastname, s.mobileno, s.father_name')
                ->from('before_paymentgateway bp')
                ->join('students s', 's.id = bp.student_id', 'left')
                ->where('bp.branch_id', $branchID)
                ->where('bp.recipt_genrated', 'NO');

            if ($this->isValidDate($fromDate)) {
                $this->db->where('bp.created_at >=', $fromDate . ' 00:00:00');
            }
            if ($this->isValidDate($toDate)) {
                $this->db->where('bp.created_at <=', $toDate . ' 23:59:59');
            }
            if ($search !== '') {
                $this->db->group_start()
                    ->like('bp.order_id', $search)
                    ->or_like('s.admission_no', $search)
                    ->or_like('s.firstname', $search)
                    ->or_like('s.mobileno', $search)
                    ->group_end();
            }

            $rows = $this->db->order_by('bp.id', 'DESC')
                ->limit(self::MAX_ROWS)
                ->get()
                ->result_array();

            $this->response(200, 'Pending online orders fetched successfully.', $rows);
        } catch (UnexpectedValueException $e) {
            $this->response(401, 'Unauthorized');
        } catch (Throwable $e) {
            error_log('[PaymentReconcile::pendingOrders] ' . $e->getMessage());
            $this->response(500, 'Unable to fetch pending orders.');
        }
    }

    /**
     * GET api/payment/reconcile/gateways
     * The branch's Active gateways, flagged with whether this screen can
     * check them (e.g. Paytm is listed but reconcile_supported = false).
     */
    public function gateways()
    {
        $this->validateRequest('GET');

        try {
            [$branchID] = $this->resolveActor();

            $rows = $this->db->select('id, gateway, status')
                ->from('payment_gateway')
                ->where('fk_branchID', $branchID)
                ->where('status', 'Active')
                ->get()
                ->result_array();

            $data = [];
            foreach ($rows as $row) {
                $key = strtolower((string) $row['gateway']);
                $data[] = [
                    'id' => (int) $row['id'],
                    'gateway' => $key,
                    'label' => self::SUPPORTED_GATEWAYS[$key] ?? (string) $row['gateway'],
                    'status' => $row['status'],
                    'reconcile_supported' => isset(self::SUPPORTED_GATEWAYS[$key]),
                ];
            }

            $this->response(200, 'Active payment gateways fetched successfully.', $data);
        } catch (UnexpectedValueException $e) {
            $this->response(401, 'Unauthorized');
        } catch (Throwable $e) {
            error_log('[PaymentReconcile::gateways] ' . $e->getMessage());
            $this->response(500, 'Unable to fetch payment gateways.');
        }
    }

    /**
     * POST api/payment/reconcile/check  {"order_id": "...", "gateway": "sabpaisa"|"hdfc_smartgateway"}
     * Asks the gateway for this order's status and generates the receipt
     * only when the gateway reports it paid. "gateway" may be omitted when
     * the branch has exactly one active supported gateway (SabPaisa or
     * HDFC, whichever that school uses).
     */
    public function enquiry()
    {
        $postData = $this->validateRequest('POST');
        $branchID = 0;
        $orderId = trim((string) ($postData['order_id'] ?? ''));
        $gatewayKey = strtolower(trim((string) ($postData['gateway'] ?? '')));

        try {
            [$branchID, $staffID, $roleType] = $this->resolveActor();
            writeLogFile('reconcileEnquiry', [
                'order_id' => $orderId,
                'gateway' => $gatewayKey,
                'staff_id' => $staffID,
                'role_type' => $roleType,
            ], 'INFO=>' . $branchID);

            if ($orderId === '') {
                $this->response(400, 'order_id is required.', [], [['code' => 'INVALID_REQUEST']]);
            }

            $gatewayKey = $this->resolveGateway($branchID, $gatewayKey);

            $before = $this->db->select('order_id, recipt_genrated')
                ->from('before_paymentgateway')
                ->where('order_id', $orderId)
                ->where('branch_id', $branchID)
                ->limit(1)
                ->get()
                ->row_array();

            if (!$before) {
                $this->response(404, 'No staged order found for this order_id.', [], [['code' => 'ORDER_NOT_FOUND']]);
            }

            if ($before['recipt_genrated'] === 'YES') {
                $this->response(409, 'Receipt is already generated for this order.', ['order_id' => $orderId], [['code' => 'ORDER_ALREADY_PAID']]);
            }

            $label = self::SUPPORTED_GATEWAYS[$gatewayKey];
            $result = $this->paymentService->verifyAndFinalize($branchID, $staffID, $roleType, $gatewayKey, $orderId, true);
            $result['gateway'] = $gatewayKey;
            writeLogFile('reconcileEnquiry', $result, 'RESULT=>' . $branchID);

            if (($result['status'] ?? null) !== 'SUCCESS') {
                // PENDING / FAILED / EXPIRED / ... - nothing is updated.
                $this->response(200, 'Payment is not successful at ' . $label . ' (' . ($result['raw_status'] ?? 'UNKNOWN') . '). Nothing was updated.', $result);
            }

            $this->response(200, 'Payment found at ' . $label . ' and receipt generated successfully.', $result);
        } catch (UnexpectedValueException $e) {
            $this->response(401, 'Unauthorized');
        } catch (PaymentGatewayException $e) {
            // Admin-facing: the gateway's reason (e.g. transaction not found,
            // invalid API key) or a finalize check (AMOUNT_MISMATCH, ...).
            writeLogFile('reconcileEnquiry', ['order_id' => $orderId, 'gateway' => $gatewayKey, 'error' => $e->getMessage(), 'code' => $e->getErrorCode()], 'ERROR=>' . $branchID);
            $this->response(400, $e->getMessage(), ['order_id' => $orderId, 'gateway' => $gatewayKey], [['code' => $e->getErrorCode()]]);
        } catch (Throwable $e) {
            writeLogFile('reconcileEnquiry', ['order_id' => $orderId, 'gateway' => $gatewayKey, 'error' => $e->getMessage(), 'type' => get_class($e)], 'ERROR=>' . $branchID);
            error_log('[PaymentReconcile::enquiry] ' . $e->getMessage());
            $this->response(500, 'Unable to check this transaction with the payment gateway.', ['order_id' => $orderId, 'gateway' => $gatewayKey], [['code' => 'PAYMENT_GATEWAY_ERROR']]);
        }
    }

    /**
     * Validates the requested gateway against this branch's Active
     * payment_gateway rows, or picks the only supported one when none is
     * given.
     */
    private function resolveGateway(int $branchID, string $gatewayKey): string
    {
        $active = [];
        $rows = $this->db->select('gateway')
            ->from('payment_gateway')
            ->where('fk_branchID', $branchID)
            ->where('status', 'Active')
            ->get()
            ->result_array();
        foreach ($rows as $row) {
            $key = strtolower((string) $row['gateway']);
            if (isset(self::SUPPORTED_GATEWAYS[$key])) {
                $active[] = $key;
            }
        }

        if ($gatewayKey === '') {
            if (count($active) === 1) {
                return $active[0];
            }
            throw new PaymentGatewayException(
                $active === []
                    ? 'No active payment gateway on this branch supports transaction enquiry.'
                    : 'gateway is required (' . implode(', ', $active) . ').',
                $active === [] ? 'GATEWAY_NOT_CONFIGURED' : 'GATEWAY_REQUIRED'
            );
        }

        if (!isset(self::SUPPORTED_GATEWAYS[$gatewayKey])) {
            throw new PaymentGatewayException('Transaction enquiry is not supported for this gateway.', 'GATEWAY_NOT_SUPPORTED');
        }
        if (!in_array($gatewayKey, $active, true)) {
            throw new PaymentGatewayException(self::SUPPORTED_GATEWAYS[$gatewayKey] . ' is not active for this branch.', 'GATEWAY_NOT_ACTIVE');
        }

        return $gatewayKey;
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

        return [(int) $jwtData['branchID'], (int) $jwtData['ID'], 'Staff'];
    }

    private function isValidDate(string $date): bool
    {
        $parsed = DateTime::createFromFormat('Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
