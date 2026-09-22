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
 * Server-to-server webhook receiver - intentionally NOT JWT-authenticated
 * (Db_switcher's post_controller_constructor hook no-ops when there's no
 * Authorization header at all, so this reaches here with the default DB
 * connection still active). Tenant resolution has to happen inside the
 * action itself, the same way the CLI BackgroundJobWorker does it
 * (application/workers/BackgroundJobWorker.php::activateTenantDatabase()),
 * since there's no JWT to read a schema_name out of.
 *
 * The webhook body's own fields are never trusted for payment status -
 * PaymentService::handleWebhook() -> HdfcSmartGateway::processWebhook()
 * re-fetches authoritative status from HDFC itself before anything is
 * written. udf1 (branch id, embedded at order-creation time - see
 * HdfcSmartGateway::createPayment()) is used only to pick which tenant's
 * credentials to query with; if it's wrong/forged, that tenant's merchant
 * keys simply won't match the real order at HDFC, and
 * PaymentService::finalize()'s branch_id/amount checks against the staged
 * before_paymentgateway row reject anything that still slips through.
 */
class PaymentWebhook extends My_Controller
{

    public function __construct()
    {
        parent::__construct();
        $this->load->helper('logs_helper');
    }
    public function hdfc()
    {
        $payload = json_decode($this->getRawRequestBody(), true);
        if (!is_array($payload)) {
            $payload = [];
        }

        $branchID = (int) ($payload['udf1'] ?? 0);

        if ($branchID <= 0) {
            error_log('[PaymentWebhook::hdfc] Missing/invalid udf1 (branch id) in webhook payload.');
            $this->ackWebhook();
            return;
        }

        try {
            $schemaName = $this->resolveSchemaName($branchID);
            if ($schemaName === null) {
                error_log(sprintf('[PaymentWebhook::hdfc] Unable to resolve tenant schema for branch %d.', $branchID));
                $this->ackWebhook();
                return;
            }

            $this->load->library('TenantDbSwitcher');
            $this->tenantdbswitcher->activate($this, $schemaName);

            $paymentService = new PaymentService();
            $paymentService->handleWebhook($branchID, 'hdfc_smartgateway', $payload);

            $this->ackWebhook();
        } catch (PaymentGatewayException | InvalidArgumentException | UnexpectedValueException $exception) {
            // Structurally/business invalid - retrying won't help, so still
            // acknowledge (200) to stop the gateway from resending.
            error_log('[PaymentWebhook::hdfc] ' . get_class($exception) . ': ' . $exception->getMessage());
            $this->ackWebhook();
        } catch (Throwable $throwable) {
            // Likely transient infrastructure failure (DB down, etc.) - a
            // non-200 lets the gateway's own retry mechanism try again later.
            error_log('[PaymentWebhook::hdfc] ' . $throwable->getMessage());
            http_response_code(500);
            echo json_encode(['status' => 'error']);
        }
    }

    /**
     * Browser-return landing target for HDFC's hosted checkout page -
     * intentionally NOT JWT-authenticated for the same reason hdfc() above
     * isn't: the browser lands here straight from HDFC with no
     * Authorization header. Reached via
     * HdfcSmartGateway::buildGatewayReturnUrl(), which rewrites whatever
     * return_url the frontend passed to Payment::create() into this
     * endpoint - embedding branch_id/order_id/redirect - so the payment
     * gets verified and finalized here before the browser continues on to
     * the frontend's own confirmation page. The RN app's HyperSdkReact flow
     * calls Payment::verify() itself and won't normally reach this at all;
     * this exists for webview/ACS/3DS-style redirect fallbacks.
     *
     * branch_id/order_id are read from the URI path segments
     * HdfcSmartGateway::buildGatewayReturnUrl() now embeds them as - HDFC's
     * bank/ACS redirect back here drops the query string entirely (confirmed
     * via the webserver access log). The $_GET fallback only covers an order
     * created before this change, whose return_url still points at the old
     * query-string-only route.
     */
    public function hdfcReturn($branchIDParam = null, $orderIdParam = null)
    {
        if ($branchIDParam !== null) {
            $branchID = (int) $branchIDParam;
        } else {
            $branchID = (int) ($this->input->get('branch_id') ?: 0);
        }

        if ($orderIdParam !== null) {
            $orderId = (string) $orderIdParam;
        } else {
            $orderId = (string) ($this->input->get('order_id') ?: '');
        }

        $redirect = (string) ($this->input->get('redirect') ?: '');

        if ($branchID <= 0 || $orderId === '') {
            http_response_code(400);
            echo 'Missing branch_id or order_id.';
            return;
        }

        $status = 'FAILED';

        try {
            $schemaName = $this->resolveSchemaName($branchID);
            if ($schemaName === null) {
                error_log(sprintf('[PaymentWebhook::hdfcReturn] Unable to resolve tenant schema for branch %d.', $branchID));
            } else {
                $this->load->library('TenantDbSwitcher');
                $this->tenantdbswitcher->activate($this, $schemaName);

                $paymentService = new PaymentService();
                // No staff/role available on an anonymous browser return -
                // same "System" attribution the webhook uses. Idempotent:
                // if the webhook already finalized this order, finalize()
                // just returns the existing receipt instead of double-booking.
                $result = $paymentService->verifyAndFinalize($branchID, 0, 'System', 'hdfc_smartgateway', $orderId);
                $status = (string) ($result['status'] ?? 'FAILED');
            }
        } catch (Throwable $throwable) {
            error_log('[PaymentWebhook::hdfcReturn] ' . $throwable->getMessage());
        }

        $this->redirectToFrontend($redirect, $orderId, $status);
    }

    /**
     * Only follows $redirect if it's same-origin with our own base_url or
     * uses a non-http(s) custom scheme (a mobile deep link, e.g.
     * myapp://payment-result) - anything else falls back to a plain status
     * page instead of acting as an open redirect for arbitrary
     * attacker-supplied URLs.
     */
    private function redirectToFrontend(string $redirect, string $orderId, string $status): void
    {
        if ($redirect !== '' && $this->isSafeRedirectTarget($redirect)) {
            $separator = str_contains($redirect, '?') ? '&' : '?';
            header('Location: ' . $redirect . $separator . http_build_query([
                'order_id' => $orderId,
                'status' => $status,
            ]));
            return;
        }

        header('Content-Type: text/html; charset=utf-8');
        echo '<html><body>Payment ' . htmlspecialchars($status, ENT_QUOTES)
            . '. Order: ' . htmlspecialchars($orderId, ENT_QUOTES)
            . '. You may close this window.</body></html>';
    }

    private function isSafeRedirectTarget(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme'])) {
            return false;
        }

        if (!in_array($parts['scheme'], ['http', 'https'], true)) {
            return true;
        }

        $allowedHost = parse_url(base_url(), PHP_URL_HOST);

        return isset($parts['host']) && strcasecmp($parts['host'], (string) $allowedHost) === 0;
    }

    /**
     * Same master.schools lookup CreatorJwt::resolveSchemaName() uses for a
     * JWT's branchID - there's no fk_admin_id available from a webhook
     * payload to additionally scope it by (unlike
     * TenantDbSwitcher::resolveSchemaName(), which the CLI worker uses and
     * which requires one), so the same trust boundary CreatorJwt already
     * relies on for token issuance is reused here.
     */
    private function resolveSchemaName(int $branchID): ?string
    {
        $masterDb = $this->load->database('master', true);

        $row = $masterDb->select('schema_name')
            ->from('schools')
            ->where('id', $branchID)
            ->limit(1)
            ->get()
            ->row_array();

        if (!$row || empty($row['schema_name'])) {
            return null;
        }

        $schemaName = trim((string) $row['schema_name']);

        return preg_match('/^[a-zA-Z0-9_\-]+$/', $schemaName) === 1 ? $schemaName : null;
    }

    private function ackWebhook(): void
    {
        http_response_code(200);
        echo json_encode(['status' => 'ok']);
    }
    public function sabReturn(int $branchID)
    {
        $params =  $this->validateRequest('GET');
        try {
            writeLogFile('sabReturn', $params, 'INFO=>' . $branchID);

            $receivedSignature = $params['signature'];
            unset($params['signature']);

            // Sort keys alphabetically
            ksort($params);

            // Build data string
            $dataString = implode('|', array_map(
                fn($k, $v) => "$k=$v",
                array_keys($params),
                array_values($params)
            ));

            // Compute HMAC-SHA256
            $expectedSignature = hash_hmac('sha256', $dataString, $secretKey);

            if ($expectedSignature !== $receivedSignature) {
                http_response_code(400);
                die('Invalid signature');
            }

            // Signature valid — verify status via API and show result
            echo "Payment " . strtolower($params['status']);
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
        }
    }
}
