<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionServiceTools.php';
require_once __DIR__ . '/AdmissionAccountingService.php';
require_once __DIR__ . '/AdmissionPortalService.php';

/**
 * Phase 8: admission payments.
 *
 * Dues (admission_fee_dues): the application fee (from the class row, made
 * on first use) and the registration / admission fee the admin requests
 * after selection. Each due is paid in full, by:
 *  - ONLINE: any gateway the school has Active (Settings -> Payment
 *    Gateway; several may be Active, the parent picks one), through
 *    PaymentService. Supported here: HDFC SmartGateway, SabPaisa and
 *    Razorpay (also Axis Bank's gateway, which is Razorpay underneath).
 *    Orders are "ADM..." and are finalized ONLY by PaymentService::finalize()
 *    -> finalizeGateway() here: HDFC and Razorpay after a server-side status query,
 *    SabPaisa after its signed browser return / webhook or the enquiry API
 *    (same order id, same amount as staged). An unsigned browser / frontend
 *    "success" is never trusted.
 *  - OFFLINE (pay at school): the admin records cash / cheque / DD / UPI /
 *    bank transfer / card with a receipt.
 * The admin switches each option on / off per session (Admission Settings:
 * payment_online_enabled / payment_offline_enabled).
 *
 * When every requested registration / admission due is paid or waived, an
 * application in admission_fee_pending becomes confirmed.
 */
final class AdmissionPaymentService
{
    use AdmissionServiceTools;

    public const FEE_TYPES = ['application' => 'Application fee', 'registration' => 'Registration fee', 'admission' => 'Admission fee'];
    public const OFFLINE_METHODS = ['cash', 'cheque', 'dd', 'upi', 'bank_transfer', 'card'];
    /** Gateways admission can use (payment_gateway.gateway keys => label), in display order. */
    public const GATEWAYS = [
        'hdfc_smartgateway' => 'HDFC SmartGateway',
        'sabpaisa' => 'SabPaisa',
        'razorpay' => 'Razorpay / Axis Bank',
    ];
    /**
     * Gateway statuses that are final failures (NEW / PENDING are not). HDFC + SabPaisa,
     * plus Razorpay's "order/payment" raw status for a declined attempt.
     */
    private const FAILED_RAW = [
        'AUTHENTICATION_FAILED', 'AUTHORIZATION_FAILED', 'JUSPAY_DECLINED', 'AUTO_REFUNDED', 'CAPTURE_FAILED',
        'VOID_FAILED', 'FAILED', 'ABORTED', 'CANCELLED', 'EXPIRED', 'TIMEOUT', 'REJECTED',
        'ATTEMPTED/FAILED',
    ];
    /** Credentials a gateway must have before admission offers it. */
    private const REQUIRED_CONFIG = [
        'hdfc_smartgateway' => ['merchant_id'],
        'sabpaisa' => ['merchantId', 'secretKey'],
        'razorpay' => ['key_id', 'key_secret'],
    ];
    private const REQUEST_FROM = ['selected', 'admission_fee_pending'];

    private CI_Controller $ci;
    private AdmissionApplicationService $apps;

    public function __construct()
    {
        $this->ci = get_instance();
        $this->apps = new AdmissionApplicationService();
    }

    public function assertInstalled(): void
    {
        $count = (int) $this->db()->query("SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('admission_fee_dues','admission_payments','admission_conversion_logs')")->row()->c;
        if ($count !== 3) {
            throw new AdmissionException(503, 'Online admission Phase 8/9 tables are not installed. Run docs/Online Admssion/school-online-admission.sql on this school database.');
        }
    }

    // ----------------------------------------------------------------
    // Dues + options
    // ----------------------------------------------------------------

    /** Payment block of one application (admin or applicant view). */
    public function summary(int $branchID, int $applicationID, bool $internal): array
    {
        $this->assertInstalled();
        $app = $this->application($branchID, $applicationID);
        $this->syncApplicationDue($app);
        $setting = $this->settingByID((int) $app['setting_id']);
        $dues = $this->dues($applicationID);
        $pending = array_values(array_filter($dues, static fn (array $d) => $d['status'] === 'pending'));
        $payments = array_map(fn (array $p) => $this->paymentView($p, $internal), $this->db()->select('*')->from('admission_payments')
            ->where('application_id', $applicationID)->where($internal ? '1=1' : "status <> 'created'", null, false)->order_by('id', 'DESC')->get()->result_array());
        return [
            'application_id' => $applicationID,
            'application_no' => $app['application_no'],
            'status' => $app['status'],
            'status_label' => $this->statusLabel($app['status']),
            'dues' => $dues,
            'pending_amount' => round(array_sum(array_column($pending, 'amount')), 2),
            'options' => $this->options($branchID, $setting),
            'payments' => $payments,
        ];
    }

    /** What the parent may use: online (switched on + gateway configured) / pay at school. */
    public function options(int $branchID, array $setting): array
    {
        $online = (bool) ($setting['payment_online_enabled'] ?? true);
        $gateways = $online ? $this->onlineGateways($branchID) : [];
        return [
            'online' => $gateways !== [],
            'online_switched_on' => $online,
            'online_gateway_ready' => $gateways !== [],
            // Default (first) gateway; the parent may pick any of online_gateways.
            'online_gateway' => $gateways[0]['gateway'] ?? null,
            'online_gateways' => $gateways,
            'offline' => (bool) ($setting['payment_offline_enabled'] ?? true),
            'offline_instructions' => $setting['offline_payment_instructions'] ?? null,
        ];
    }

    /**
     * Every gateway the school has Active (same payment_gateway rows and
     * credentials as fee collection) that admission supports and whose
     * credentials can be read, as [{gateway, label}]. Several may be Active.
     */
    public function onlineGateways(int $branchID): array
    {
        $rows = $this->db()->select('gateway')->from('payment_gateway')->where('fk_branchID', $branchID)
            ->where('status', 'Active')->get()->result_array();
        $active = array_map(static fn (array $r): string => strtolower((string) $r['gateway']), $rows);
        require_once APPPATH . 'services/PaymentGatewayConfigService.php';
        $usable = [];
        foreach (self::GATEWAYS as $key => $label) {
            if (!in_array($key, $active, true)) {
                continue;
            }
            try {
                $config = (new PaymentGatewayConfigService())->getConfig($branchID, $key);
            } catch (Throwable $throwable) {
                log_message('error', "Admission: {$key} config unreadable for branch {$branchID}: " . $throwable->getMessage());
                continue;
            }
            $required = self::REQUIRED_CONFIG[$key];
            if (count(array_filter($required, static fn (string $f): bool => empty($config[$f]))) === 0) {
                $usable[] = ['gateway' => $key, 'label' => $label];
            }
        }

        return $usable;
    }

    /** Creates the application-fee due the first time it is needed. */
    public function syncApplicationDue(array $app): void
    {
        if ((float) $app['application_fee'] <= 0) {
            return;
        }
        $status = match ($app['payment_status']) {
            'paid' => 'paid',
            'waived' => 'waived',
            'refunded' => 'refunded',
            default => 'pending',
        };
        $this->db()->query(
            'INSERT IGNORE INTO admission_fee_dues (fk_branchID, application_id, fee_type, amount, status) VALUES (?, ?, ?, ?, ?)',
            [(int) $app['fk_branchID'], (int) $app['id'], 'application', (float) $app['application_fee'], $status]
        );
    }

    private function dues(int $applicationID): array
    {
        return array_map(static fn (array $d) => [
            'id' => (int) $d['id'],
            'fee_type' => $d['fee_type'],
            'label' => self::FEE_TYPES[$d['fee_type']] ?? $d['fee_type'],
            'amount' => (float) $d['amount'],
            'status' => $d['status'],
            'due_date' => $d['due_date'],
            'paid_at' => $d['paid_at'],
            'waive_reason' => $d['waive_reason'],
        ], $this->db()->select('*')->from('admission_fee_dues')->where('application_id', $applicationID)
            ->order_by("FIELD(fee_type, 'application', 'registration', 'admission')", '', false)->get()->result_array());
    }

    // ----------------------------------------------------------------
    // Admin: request fee, record offline payment, waive, refund
    // ----------------------------------------------------------------

    /** $p: application_ids[], fee_types? (default registration + admission), amounts? {fee_type: amount}, due_date?, public_message? */
    public function requestFee(int $branchID, int $actorID, array $p): array
    {
        $this->assertInstalled();
        $ids = $this->ids($p['application_ids'] ?? (isset($p['application_id']) ? [$p['application_id']] : null));
        $types = is_array($p['fee_types'] ?? null) ? array_values(array_unique(array_map('strval', $p['fee_types']))) : ['registration', 'admission'];
        foreach ($types as $t) {
            if (!in_array($t, ['registration', 'admission'], true)) {
                throw new AdmissionException(400, 'fee_types can contain registration and / or admission');
            }
        }
        $amounts = is_array($p['amounts'] ?? null) ? $p['amounts'] : [];
        foreach ($amounts as $t => $a) {
            if (!in_array($t, $types, true) || !is_numeric($a) || (float) $a < 0 || (float) $a > 10000000) {
                throw new AdmissionException(400, 'amounts must be {fee_type: amount >= 0} for the requested fee types');
            }
        }
        $dueDate = (string) ($p['due_date'] ?? '');
        if ($dueDate !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate) || !strtotime($dueDate))) {
            throw new AdmissionException(400, 'due_date must be YYYY-MM-DD');
        }
        $message = $this->text($p['public_message'] ?? '', 500, 'Message to the parent');

        $result = $this->eachApplication($ids, function (int $id) use ($branchID, $actorID, $types, $amounts, $dueDate, $message) {
            $app = $this->lockApplication($branchID, $id);
            if (!in_array($app['status'], self::REQUEST_FROM, true)) {
                throw new AdmissionException(400, 'Select the application first (status: ' . $this->statusLabel($app['status']) . ')');
            }
            $class = $this->db()->select('registration_fee, admission_fee')->from('admission_setting_classes')
                ->where('setting_id', (int) $app['setting_id'])->where('class_id', (int) $app['class_id'])
                ->group_start()->where('section_id', (int) $app['section_id'])->or_where('section_id', 0)->group_end()
                ->order_by('section_id', 'DESC')->limit(1)->get()->row_array() ?: [];
            $requested = [];
            foreach ($types as $type) {
                $amount = round((float) ($amounts[$type] ?? ($class[$type . '_fee'] ?? 0)), 2);
                $due = $this->db()->query('SELECT * FROM admission_fee_dues WHERE application_id = ? AND fee_type = ? FOR UPDATE', [$id, $type])->row_array();
                if ($due && $due['status'] === 'paid') {
                    continue;
                }
                if ($amount <= 0) {
                    continue;
                }
                $row = ['amount' => $amount, 'status' => 'pending', 'due_date' => $dueDate !== '' ? $dueDate : null, 'requested_by' => $actorID, 'waived_by' => null, 'waive_reason' => null];
                if ($due) {
                    $this->db()->update('admission_fee_dues', $row, ['id' => (int) $due['id']]);
                } else {
                    $this->db()->insert('admission_fee_dues', $row + ['fk_branchID' => $branchID, 'application_id' => $id, 'fee_type' => $type]);
                }
                $requested[$type] = $amount;
            }
            if ($requested === []) {
                throw new AdmissionException(400, 'No fee to request: the class has no registration / admission fee in Admission Settings. Give amounts, or convert the student directly.');
            }
            $total = array_sum($requested);
            $text = $message !== '' ? $message : 'Please pay the ' . implode(' and ', array_map(static fn ($t) => strtolower(self::FEE_TYPES[$t]), array_keys($requested)))
                . ' of Rs. ' . number_format($total, 2) . ($dueDate !== '' ? ' by ' . date('d M Y', strtotime($dueDate)) : '') . ' to confirm the admission';
            if ($app['status'] !== 'admission_fee_pending') {
                $this->db()->update('admission_applications', ['status' => 'admission_fee_pending'], ['id' => $id]);
            }
            $this->apps->history($branchID, $id, $app['status'], 'admission_fee_pending', 'fee_requested', $text, 'admin', $actorID, ['fees' => $requested, 'due_date' => $dueDate ?: null]);
            return ['application_no' => $app['application_no'], 'requested' => $requested, 'sms' => $this->sms($branchID, $app, 'Admission Fee Request', [
                'amount' => number_format($total, 2), 'fee_types' => implode(' + ', array_map(static fn ($t) => self::FEE_TYPES[$t], array_keys($requested))),
            ])];
        });
        return ['requested' => $result['done'], 'failed' => $result['failed'], 'results' => $result['results']];
    }

    /** Pay at school: $p application_id, fee_type, payment_method, amount, reference_no?, paid_on?, remark? */
    public function recordOffline(int $branchID, int $actorID, array $p): array
    {
        $this->assertInstalled();
        $feeType = (string) ($p['fee_type'] ?? '');
        if (!isset(self::FEE_TYPES[$feeType])) {
            throw new AdmissionException(400, 'fee_type must be application, registration or admission');
        }
        $method = strtolower(trim((string) ($p['payment_method'] ?? '')));
        if (!in_array($method, self::OFFLINE_METHODS, true)) {
            throw new AdmissionException(400, 'payment_method must be one of: ' . implode(', ', self::OFFLINE_METHODS));
        }
        $reference = $this->text($p['reference_no'] ?? '', 100, 'Reference number');
        if (in_array($method, ['cheque', 'dd', 'bank_transfer', 'upi'], true) && $reference === '') {
            throw new AdmissionException(400, 'Enter the ' . ($method === 'cheque' ? 'cheque' : ($method === 'dd' ? 'DD' : 'transaction / UTR')) . ' number in reference_no');
        }
        $paidOn = (string) ($p['paid_on'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidOn) || !strtotime($paidOn) || $paidOn > date('Y-m-d')) {
            throw new AdmissionException(400, 'paid_on must be a date (YYYY-MM-DD) not in the future');
        }
        $remark = $this->text($p['remark'] ?? '', 500, 'Remark');
        $appID = (int) ($p['application_id'] ?? 0);

        $done = $this->transaction(function () use ($branchID, $actorID, $appID, $feeType, $method, $reference, $paidOn, $remark, $p) {
            $app = $this->lockApplication($branchID, $appID);
            $this->syncApplicationDue($app);
            $due = $this->db()->query('SELECT * FROM admission_fee_dues WHERE application_id = ? AND fee_type = ? FOR UPDATE', [$appID, $feeType])->row_array();
            if (!$due || $due['status'] !== 'pending') {
                throw new AdmissionException(400, 'There is no pending ' . strtolower(self::FEE_TYPES[$feeType]) . ' for this application' . ($due ? ' (it is ' . $due['status'] . ')' : ''));
            }
            if (!isset($p['amount']) || !is_numeric($p['amount']) || round((float) $p['amount'], 2) !== round((float) $due['amount'], 2)) {
                throw new AdmissionException(400, 'amount must be the full due amount (' . number_format((float) $due['amount'], 2) . ')');
            }
            $this->db()->insert('admission_payments', [
                'fk_branchID' => $branchID, 'application_id' => $appID, 'due_id' => (int) $due['id'], 'fee_type' => $feeType,
                'mode' => 'offline', 'payment_method' => $method, 'amount' => (float) $due['amount'], 'status' => 'success',
                'reference_no' => $reference !== '' ? $reference : null, 'paid_at' => $paidOn . ' ' . date('H:i:s'),
                'received_by' => $actorID, 'remark' => $remark !== '' ? $remark : null,
            ]);
            $paymentID = (int) $this->db()->insert_id();
            $receipt = $this->receiptNo($paymentID);
            $this->db()->update('admission_payments', ['receipt_no' => $receipt], ['id' => $paymentID]);
            $confirmed = $this->settle($branchID, $app, $due, $actorID, 'Payment of Rs. ' . number_format((float) $due['amount'], 2) . ' received at school (' . self::FEE_TYPES[$feeType] . '). Receipt ' . $receipt);
            return ['payment_id' => $paymentID, 'app' => $app, 'confirmed' => $confirmed];
        });
        $this->afterSuccess($branchID, $done['payment_id'], $done['app'], $actorID);
        return $this->summary($branchID, $appID, true) + ['payment_id' => $done['payment_id'], 'admission_confirmed' => $done['confirmed']];
    }

    public function waive(int $branchID, int $actorID, int $appID, string $feeType, string $reason): array
    {
        $this->assertInstalled();
        $reason = $this->text($reason, 300, 'Reason');
        if (mb_strlen($reason) < 3) {
            throw new AdmissionException(400, 'Please give the reason for waiving the fee');
        }
        $this->transaction(function () use ($branchID, $actorID, $appID, $feeType, $reason) {
            $app = $this->lockApplication($branchID, $appID);
            $this->syncApplicationDue($app);
            $due = $this->db()->query('SELECT * FROM admission_fee_dues WHERE application_id = ? AND fee_type = ? FOR UPDATE', [$appID, $feeType])->row_array();
            if (!$due || $due['status'] !== 'pending') {
                throw new AdmissionException(400, 'There is no pending fee of this type to waive');
            }
            $this->db()->update('admission_fee_dues', ['status' => 'waived', 'waived_by' => $actorID, 'waive_reason' => $reason], ['id' => (int) $due['id']]);
            if ($feeType === 'application') {
                $this->db()->update('admission_applications', ['payment_status' => 'waived'], ['id' => $appID]);
            }
            $this->apps->history($branchID, $appID, $app['status'], $app['status'], 'fee_waived', null, 'admin', $actorID, ['fee_type' => $feeType, 'amount' => (float) $due['amount'], 'reason' => $reason]);
            $this->confirmIfPaid($branchID, $app, $actorID);
            return [];
        });
        return $this->summary($branchID, $appID, true);
    }

    /** $p: payment_id, amount, reason, refund_ref?, via_gateway? (online only) */
    public function refund(int $branchID, int $actorID, array $p): array
    {
        $this->assertInstalled();
        $paymentID = (int) ($p['payment_id'] ?? 0);
        $reason = $this->text($p['reason'] ?? '', 300, 'Reason');
        if (mb_strlen($reason) < 3) {
            throw new AdmissionException(400, 'Please give the reason for the refund');
        }
        $ref = $this->text($p['refund_ref'] ?? '', 100, 'Refund reference');
        $viaGateway = in_array($p['via_gateway'] ?? false, [true, 1, '1', 'true'], true);

        $payment = $this->db()->select('*')->from('admission_payments')->where('id', $paymentID)->where('fk_branchID', $branchID)->limit(1)->get()->row_array();
        if (!$payment || $payment['status'] !== 'success') {
            throw new AdmissionException(400, 'Only a successful payment can be refunded');
        }
        $amount = $p['amount'] ?? null;
        if (!is_numeric($amount) || (float) $amount <= 0 || (float) $amount > (float) $payment['amount']) {
            throw new AdmissionException(400, 'amount must be more than 0 and at most ' . number_format((float) $payment['amount'], 2));
        }
        $amount = round((float) $amount, 2);
        if ($viaGateway) {
            if ($payment['mode'] !== 'online') {
                throw new AdmissionException(400, 'via_gateway is only for online payments');
            }
            require_once APPPATH . 'services/PaymentService.php';
            try {
                $gw = (new PaymentService())->getGateway($branchID, (string) $payment['gateway'])->refund(['order_id' => $payment['order_id'], 'amount' => $amount, 'unique_request_id' => 'ADMRF' . $paymentID . '-' . time()]);
                $ref = $ref !== '' ? $ref : (string) ($gw['status'] ?? 'gateway');
            } catch (Throwable $throwable) {
                throw new AdmissionException(400, 'The gateway refused the refund: ' . $throwable->getMessage());
            }
        }
        $app = $this->transaction(function () use ($branchID, $actorID, $paymentID, $amount, $reason, $ref) {
            $pay = $this->db()->query('SELECT * FROM admission_payments WHERE id = ? FOR UPDATE', [$paymentID])->row_array();
            if ($pay['status'] !== 'success') {
                throw new AdmissionException(400, 'Only a successful payment can be refunded');
            }
            $app = $this->lockApplication($branchID, (int) $pay['application_id']);
            $this->db()->update('admission_payments', ['status' => 'refunded', 'refund_amount' => $amount, 'refund_ref' => $ref !== '' ? $ref : null, 'refund_reason' => $reason, 'refunded_at' => date('Y-m-d H:i:s'), 'refunded_by' => $actorID], ['id' => $paymentID]);
            $other = $this->db()->query("SELECT id FROM admission_payments WHERE due_id = ? AND status = 'success' AND id <> ? LIMIT 1", [(int) $pay['due_id'], $paymentID])->row_array();
            if (!$other) {
                $this->db()->update('admission_fee_dues', ['status' => 'refunded'], ['id' => (int) $pay['due_id']]);
                if ($pay['fee_type'] === 'application') {
                    $this->db()->update('admission_applications', ['payment_status' => 'refunded'], ['id' => (int) $app['id']]);
                }
            }
            $this->apps->history($branchID, (int) $app['id'], $app['status'], $app['status'], 'payment_refunded',
                'Rs. ' . number_format($amount, 2) . ' refunded (' . self::FEE_TYPES[$pay['fee_type']] . ')', 'admin', $actorID,
                ['payment_id' => $paymentID, 'amount' => $amount, 'reason' => $reason, 'ref' => $ref]);
            return $app;
        });
        (new AdmissionAccountingService())->refund($branchID, $actorID, $payment, (string) $app['application_no'], $amount);
        return $this->summary($branchID, (int) $payment['application_id'], true);
    }

    /** Admin re-check of an online order with the gateway (e.g. parent closed the browser). */
    public function recheck(int $branchID, int $paymentID): array
    {
        $this->assertInstalled();
        $payment = $this->db()->select('*')->from('admission_payments')->where('id', $paymentID)->where('fk_branchID', $branchID)->limit(1)->get()->row_array();
        if (!$payment || $payment['mode'] !== 'online') {
            throw new AdmissionException(404, 'Online payment not found');
        }
        $this->verifyWithGateway($branchID, $payment);
        return $this->summary($branchID, (int) $payment['application_id'], true);
    }

    /** Payments report: filters session_id, class_id, fee_type, mode, status, payment_method, from_date, to_date, search, page */
    public function listPayments(int $branchID, array $f): array
    {
        $this->assertInstalled();
        $page = max(1, (int) ($f['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($f['per_page'] ?? 20)));
        $build = function () use ($branchID, $f) {
            $db = $this->db();
            $db->from('admission_payments p')->join('admission_applications a', 'a.id = p.application_id', 'inner')
                ->join('classes c', 'c.id = a.class_id', 'left')->where('p.fk_branchID', $branchID);
            foreach (['session_id' => 'a.session_id', 'class_id' => 'a.class_id', 'application_id' => 'p.application_id'] as $k => $col) {
                if ((int) ($f[$k] ?? 0) > 0) {
                    $db->where($col, (int) $f[$k]);
                }
            }
            foreach (['fee_type', 'mode', 'payment_method'] as $k) {
                if (!empty($f[$k]) && preg_match('/^[a-z_]{2,20}$/', (string) $f[$k])) {
                    $db->where('p.' . $k, (string) $f[$k]);
                }
            }
            $status = (string) ($f['status'] ?? '');
            if ($status !== '' && preg_match('/^[a-z_]{2,20}$/', $status)) {
                $db->where('p.status', $status);
            } elseif (!in_array((string) ($f['include_unpaid'] ?? ''), ['1', 'true'], true)) {
                $db->where_in('p.status', ['success', 'refunded']);
            }
            foreach (['from_date' => ['>=', ' 00:00:00'], 'to_date' => ['<=', ' 23:59:59']] as $k => [$op, $t]) {
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($f[$k] ?? ''))) {
                    $db->where('p.paid_at ' . $op, $f[$k] . $t);
                }
            }
            $search = trim((string) ($f['search'] ?? ''));
            if ($search !== '') {
                $s = mb_substr($search, 0, 60);
                $db->group_start()->like('a.application_no', $s)->or_like('a.student_name', $s)->or_like('p.receipt_no', $s)->or_like('p.order_id', $s)->or_like('p.reference_no', $s)->group_end();
            }
            return $db;
        };
        $total = (int) $build()->count_all_results();
        $sum = $build()->select("SUM(CASE WHEN p.status = 'success' THEN p.amount ELSE 0 END) AS collected, SUM(COALESCE(p.refund_amount, 0)) AS refunded", false)->get()->row_array();
        $rows = $build()->select('p.*, a.application_no, a.student_name, a.class_id, c.class AS class_name', false)
            ->order_by('p.id', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->result_array();
        return [
            'payments' => array_map(fn (array $r) => $this->paymentView($r, true) + ['application_no' => $r['application_no'], 'student_name' => $r['student_name'], 'class_name' => $r['class_name']], $rows),
            'totals' => ['collected' => round((float) ($sum['collected'] ?? 0), 2), 'refunded' => round((float) ($sum['refunded'] ?? 0), 2)],
            'pagination' => ['current_page' => $page, 'per_page' => $perPage, 'total_rows' => $total, 'total_pages' => (int) ceil($total / $perPage)],
        ];
    }

    // ----------------------------------------------------------------
    // Applicant: start online payment, check status, return
    // ----------------------------------------------------------------

    /** $gateway: one of options.online_gateways; '' = the first (default) one. */
    public function startOnline(
        int $branchID,
        string $mobile,
        int $appID,
        string $feeType,
        string $schoolCode,
        string $gateway = ''
    ): array
    {
        $this->assertInstalled();
        $app = $this->apps->detail($branchID, $mobile, $appID); // ownership check (404 for others)
        $row = $this->application($branchID, $appID);
        if (!isset(self::FEE_TYPES[$feeType])) {
            throw new AdmissionException(400, 'fee_type must be application, registration or admission');
        }
        if ($row['status'] === 'draft' && $feeType !== 'application') {
            throw new AdmissionException(400, 'Submit the application first');
        }
        if (in_array($row['status'], ['rejected', 'withdrawn'], true) || $row['converted_student_id'] !== null) {
            throw new AdmissionException(400, 'Payment is not possible for this application');
        }
        $options = $this->options($branchID, $this->settingByID((int) $row['setting_id']));
        if (!$options['online']) {
            throw new AdmissionException(400, $options['offline'] ? 'Online payment is not available. Please pay at the school.' : 'Online payment is not available for this school');
        }
        $this->syncApplicationDue($row);
        $due = $this->db()->select('*')->from('admission_fee_dues')->where('application_id', $appID)->where('fee_type', $feeType)->limit(1)->get()->row_array();
        if (!$due || $due['status'] !== 'pending') {
            throw new AdmissionException(400, $due && $due['status'] === 'paid' ? 'This fee is already paid' : 'There is nothing to pay for this fee');
        }
        $recent = (int) $this->db()->query("SELECT COUNT(*) AS c FROM admission_payments WHERE application_id = ? AND mode = 'online' AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)", [$appID])->row()->c;
        if ($recent >= 10) {
            throw new AdmissionException(429, 'Too many payment attempts. Please try again later.');
        }

        $gateway = strtolower(trim($gateway)) ?: (string) $options['online_gateway'];
        if (!in_array($gateway, array_column($options['online_gateways'], 'gateway'), true)) {
            throw new AdmissionException(400, 'This payment option is not available. Choose one of: '
                . implode(', ', array_column($options['online_gateways'], 'label')));
        }
        $orderID = 'ADM' . $branchID . '-' . $appID . '-' . strtoupper(bin2hex(random_bytes(5)));
        $this->db()->insert('admission_payments', [
            'fk_branchID' => $branchID, 'application_id' => $appID, 'due_id' => (int) $due['id'], 'fee_type' => $feeType,
            'mode' => 'online', 'gateway' => $gateway, 'payment_method' => 'online', 'order_id' => $orderID,
            'amount' => (float) $due['amount'], 'status' => 'created',
        ]);
        $paymentID = (int) $this->db()->insert_id();
        $returnUrl = rtrim(base_url(), '/') . '/api/admission/public/' . rawurlencode($schoolCode) . '/payment-return';
        require_once APPPATH . 'services/PaymentService.php';
        if ($gateway === 'sabpaisa') {
            return $this->startSabPaisa($branchID, $row, $app, $due, $paymentID, $orderID, $returnUrl . '/sabpaisa');
        }
        if ($gateway === 'razorpay') {
            return $this->startRazorpay($branchID, $row, $app, $due, $paymentID, $orderID, $returnUrl);
        }
        // HDFC returns the browser to PaymentWebhook::hdfcReturn (finalizes),
        // which forwards it (same host) to our paymentReturn, which redirects
        // to the public admission page.
        try {
            $session = (new PaymentService())->createPayment($branchID, $gateway, [
                'order_id' => $orderID,
                'amount' => (float) $due['amount'],
                'customer_id' => 'adm' . $branchID . 'x' . $appID,
                'return_url' => $returnUrl,
                'udf3' => 'ADM' . $appID,
            ]);
        } catch (Throwable $throwable) {
            $this->db()->update('admission_payments', ['status' => 'failed', 'gateway_status' => 'SESSION_FAILED', 'remark' => mb_substr($throwable->getMessage(), 0, 500)], ['id' => $paymentID]);
            log_message('error', 'Admission payment session failed: ' . $throwable->getMessage());
            throw new AdmissionException(502, 'The payment gateway is not responding. Please try again in a few minutes.');
        }
        if (empty($session['checkout_url'])) {
            $this->db()->update('admission_payments', ['status' => 'failed', 'gateway_status' => 'NO_CHECKOUT_URL'], ['id' => $paymentID]);
            throw new AdmissionException(502, 'The payment gateway did not return a payment page. Please try again.');
        }
        return [
            'order_id' => $orderID,
            'fee_type' => $feeType,
            'amount' => (float) $due['amount'],
            'gateway' => $gateway,
            'checkout_url' => $session['checkout_url'],
            'sabpaisa' => null,
            'razorpay' => null,
            'application_no' => $app['application_no'],
        ];
    }

    /**
     * SabPaisa has no server-created payment page: the admission page opens
     * SabPaisa's checkout itself with these signed fields (checksum made here,
     * secretKey never leaves the server). SabPaisa sends the browser back to
     * callback_url (sabPaisaReturn below), and its webhook still reaches
     * api/payment/sabwebhook/{branch}.
     */
    private function startSabPaisa(int $branchID, array $row, array $app, array $due, int $paymentID, string $orderID, string $callbackUrl): array
    {
        $amount = (float) $due['amount'];
        try {
            $gateway = (new PaymentService())->getGateway($branchID, 'sabpaisa');
            $fields = $gateway->checkoutFields($orderID, (int) round($amount * 100));
        } catch (Throwable $throwable) {
            $this->db()->update('admission_payments', [
                'status' => 'failed', 'gateway_status' => 'SESSION_FAILED', 'remark' => mb_substr($throwable->getMessage(), 0, 500),
            ], ['id' => $paymentID]);
            log_message('error', 'Admission SabPaisa checkout failed: ' . $throwable->getMessage());
            throw new AdmissionException(502, 'The payment gateway is not responding. Please try again in a few minutes.');
        }

        return [
            'order_id' => $orderID,
            'fee_type' => $due['fee_type'],
            'amount' => $amount,
            'gateway' => 'sabpaisa',
            'checkout_url' => null,
            'sabpaisa' => $fields + [
                'callbackUrl' => $callbackUrl,
                'payerName' => (string) $row['student_name'],
                'payerMobile' => (string) $row['mobile'],
                'payerEmail' => (string) ($row['email'] ?? ''),
            ],
            'razorpay' => null,
            'application_no' => $app['application_no'],
        ];
    }

    /**
     * Razorpay (and Axis Bank) opens Checkout.js on the admission page with
     * these options (key_secret never leaves the server). With
     * redirect: true, Checkout posts the result to callback_url
     * (PaymentWebhook::razorpayReturn), which finalizes the order and then
     * forwards the browser to $returnUrl -> paymentReturn -> admission page.
     * The webhook api/payment/razorpaywebhook/{branch} also settles it.
     */
    private function startRazorpay(
        int $branchID,
        array $row,
        array $app,
        array $due,
        int $paymentID,
        string $orderID,
        string $returnUrl
    ): array {
        $amount = (float) $due['amount'];
        try {
            $session = (new PaymentService())->createPayment($branchID, 'razorpay', [
                'order_id' => $orderID,
                'amount' => $amount,
                'customer_id' => 'adm' . $branchID . 'x' . (int) $row['id'],
                'return_url' => $returnUrl,
                'udf3' => 'ADM' . (int) $row['id'],
            ]);
        } catch (Throwable $throwable) {
            $this->db()->update('admission_payments', [
                'status' => 'failed', 'gateway_status' => 'SESSION_FAILED', 'remark' => mb_substr($throwable->getMessage(), 0, 500),
            ], ['id' => $paymentID]);
            log_message('error', 'Admission Razorpay order failed: ' . $throwable->getMessage());
            throw new AdmissionException(502, 'The payment gateway is not responding. Please try again in a few minutes.');
        }

        $checkout = (array) ($session['checkout'] ?? []);
        if (empty($checkout['order_id'])) {
            $this->db()->update('admission_payments', ['status' => 'failed', 'gateway_status' => 'NO_GATEWAY_ORDER'], ['id' => $paymentID]);
            throw new AdmissionException(502, 'The payment gateway did not return a payment order. Please try again.');
        }
        $checkout['description'] = self::FEE_TYPES[$due['fee_type']] . ' - ' . $app['application_no'];
        $checkout['prefill'] = [
            'name' => (string) $row['student_name'],
            'contact' => (string) $row['mobile'],
            'email' => (string) ($row['email'] ?? ''),
        ];

        return [
            'order_id' => $orderID,
            'fee_type' => $due['fee_type'],
            'amount' => $amount,
            'gateway' => 'razorpay',
            'checkout_url' => null,
            'sabpaisa' => null,
            'razorpay' => $checkout,
            'application_no' => $app['application_no'],
        ];
    }

    /**
     * SabPaisa browser return for an admission order. Only a correctly signed
     * return is passed on to PaymentService (which finalizes "ADM" orders
     * through finalizeGateway()); anything else is ignored and the page asks
     * the gateway itself via payments/status. Returns the URL to redirect to.
     */
    public function sabPaisaReturn(int $branchID, string $schoolCode, array $params): string
    {
        $orderID = (string) ($params['merchant_txn_id'] ?? '');
        $status = 'PENDING';
        if (preg_match('/^ADM' . $branchID . '-\d+-[A-F0-9]{10}$/', $orderID) === 1) {
            require_once APPPATH . 'services/PaymentService.php';
            try {
                $service = new PaymentService();
                if ($service->getGateway($branchID, 'sabpaisa')->isValidReturnSignature($params)) {
                    $result = $service->handleWebhook($branchID, 'sabpaisa', $params);
                    $status = (string) ($result['status'] ?? 'PENDING');
                } else {
                    log_message('error', 'Admission SabPaisa return with an invalid signature: ' . $orderID);
                }
            } catch (Throwable $throwable) {
                log_message('error', 'Admission SabPaisa return ' . $orderID . ': ' . $throwable->getMessage());
            }
        }

        return $this->returnTarget($schoolCode, $orderID, $status);
    }

    /** Status of the applicant's own order; asks the gateway while it is still open. */
    public function onlineStatus(int $branchID, string $mobile, int $appID, string $orderID): array
    {
        $this->assertInstalled();
        $this->apps->detail($branchID, $mobile, $appID);
        $payment = $this->db()->select('*')->from('admission_payments')->where('order_id', $orderID)->where('application_id', $appID)->where('fk_branchID', $branchID)->limit(1)->get()->row_array();
        if (!$payment) {
            throw new AdmissionException(404, 'Payment not found');
        }
        if ($payment['status'] === 'created') {
            $payment = $this->verifyWithGateway($branchID, $payment);
        }
        return $this->paymentView($payment, false) + ['summary' => $this->summary($branchID, $appID, false)];
    }

    /** Where the browser lands after the gateway (via hdfcReturn): back to the admission page. */
    public function returnTarget(string $schoolCode, string $orderID, string $status): string
    {
        $url = (new AdmissionPortalService())->publicUrl($schoolCode);
        $appID = preg_match('/^ADM\d+-(\d+)-[A-F0-9]{10}$/', $orderID, $m) ? (int) $m[1] : 0;
        return $url . '?' . http_build_query(array_filter([
            'payment' => in_array(strtoupper($status), ['SUCCESS', 'CHARGED'], true) ? 'success' : (strtoupper($status) === 'PENDING' ? 'pending' : 'failed'),
            'order_id' => preg_match('/^ADM[0-9A-F-]{5,45}$/', $orderID) ? $orderID : null,
            'application_id' => $appID ?: null,
        ]));
    }

    // ----------------------------------------------------------------
    // Gateway finalization (called from PaymentService::finalize for ADM orders)
    // ----------------------------------------------------------------

    /**
     * Same rules as PaymentService::finalize(): verified SUCCESS only, staged
     * order of this branch, same order id / udf3 / amount, exactly once
     * (row lock + status). Returns PaymentService's result shape.
     */
    public function finalizeGateway(int $branchID, string $orderID, array $verified): array
    {
        $this->assertInstalled();
        $result = $this->transaction(function () use ($branchID, $orderID, $verified) {
            $pay = $this->db()->query('SELECT * FROM admission_payments WHERE order_id = ? FOR UPDATE', [$orderID])->row_array();
            if (!$pay) {
                throw new PaymentGatewayException('No pending admission order found for this transaction.', 'ORDER_NOT_STAGED');
            }
            if ((int) $pay['fk_branchID'] !== $branchID) {
                throw new PaymentGatewayException('Order does not belong to this tenant.', 'ORDER_BRANCH_MISMATCH');
            }
            if ($pay['status'] === 'success' || $pay['status'] === 'refunded') {
                return ['finalized' => true, 'status' => 'SUCCESS', 'already_processed' => true, 'order_id' => $orderID, 'receipt_no' => $pay['receipt_no'], 'order_amount' => $pay['amount'], 'payment' => null];
            }
            if (($verified['status'] ?? null) !== 'SUCCESS') {
                $raw = (string) ($verified['raw_status'] ?? '');
                if (in_array(strtoupper($raw), self::FAILED_RAW, true)) {
                    $this->db()->update('admission_payments', ['status' => 'failed', 'gateway_status' => $raw], ['id' => (int) $pay['id']]);
                } elseif ($raw !== '') {
                    $this->db()->update('admission_payments', ['gateway_status' => $raw], ['id' => (int) $pay['id']]);
                }
                return ['finalized' => false, 'status' => $verified['status'] ?? 'FAILED', 'raw_status' => $raw ?: null, 'order_id' => $orderID, 'payment' => null];
            }
            if ((string) ($verified['order_id'] ?? '') !== $orderID) {
                throw new PaymentGatewayException('Payment response does not belong to this order.', 'ORDER_ID_MISMATCH');
            }
            $ref = $verified['student_ref'] ?? null;
            if ($ref !== null && $ref !== '' && (string) $ref !== 'ADM' . $pay['application_id']) {
                throw new PaymentGatewayException('Payment response does not belong to this application.', 'ORDER_STUDENT_MISMATCH');
            }
            $amount = $verified['amount'] ?? null;
            if ($amount === null || round((float) $amount, 2) !== round((float) $pay['amount'], 2)) {
                throw new PaymentGatewayException('Payment amount does not match the expected order amount.', 'AMOUNT_MISMATCH');
            }

            $receipt = $this->receiptNo((int) $pay['id']);
            $txn = isset($verified['txn_id']) ? mb_substr((string) $verified['txn_id'], 0, 100) : null;
            $app = $this->lockApplication($branchID, (int) $pay['application_id']);
            $due = $this->db()->query('SELECT * FROM admission_fee_dues WHERE id = ? FOR UPDATE', [(int) $pay['due_id']])->row_array();
            $duplicate = !$due || $due['status'] !== 'pending';
            $this->db()->update('admission_payments', [
                'status' => 'success', 'gateway_status' => (string) ($verified['raw_status'] ?? 'CHARGED'), 'gateway_txn_id' => $txn,
                'receipt_no' => $receipt, 'paid_at' => date('Y-m-d H:i:s'),
                'remark' => $duplicate ? 'Paid twice (the fee was already ' . ($due['status'] ?? 'settled') . '): refund this payment' : null,
            ], ['id' => (int) $pay['id']]);
            $confirmed = false;
            if (!$duplicate) {
                $confirmed = $this->settle($branchID, $app, $due, 0, 'Online payment of Rs. ' . number_format((float) $pay['amount'], 2) . ' received (' . self::FEE_TYPES[$pay['fee_type']] . '). Receipt ' . $receipt);
            } else {
                $this->apps->history($branchID, (int) $app['id'], $app['status'], $app['status'], 'payment_duplicate', null, 'system', null, ['payment_id' => (int) $pay['id'], 'order_id' => $orderID]);
            }
            return ['finalized' => true, 'status' => 'SUCCESS', 'already_processed' => false, 'order_id' => $orderID, 'receipt_no' => $receipt, 'order_amount' => $pay['amount'],
                'payment' => ['id' => (int) $pay['id'], 'app' => $app, 'duplicate' => $duplicate, 'confirmed' => $confirmed]];
        });
        if (!empty($result['payment']) && !$result['payment']['duplicate']) {
            $this->afterSuccess($branchID, $result['payment']['id'], $result['payment']['app'], 0);
        }
        unset($result['payment']);
        return $result;
    }

    // ----------------------------------------------------------------
    // Receipt PDF
    // ----------------------------------------------------------------

    /** $mobile null = admin. */
    public function receiptPdf(int $branchID, int $paymentID, ?string $mobile, ?int $appID): array
    {
        $this->assertInstalled();
        $pay = $this->db()->select('*')->from('admission_payments')->where('id', $paymentID)->where('fk_branchID', $branchID)->limit(1)->get()->row_array();
        if (!$pay || !in_array($pay['status'], ['success', 'refunded'], true) || ($appID !== null && (int) $pay['application_id'] !== $appID)) {
            throw new AdmissionException(404, 'Receipt not found');
        }
        $app = $mobile !== null ? $this->apps->detail($branchID, $mobile, (int) $pay['application_id']) : $this->apps->detail($branchID, (string) $this->application($branchID, (int) $pay['application_id'])['mobile'], (int) $pay['application_id']);
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $rows = [
            'Receipt number' => $pay['receipt_no'],
            'Date' => date('d M Y, h:i A', strtotime((string) $pay['paid_at'])),
            'Application number' => $app['application_no'],
            'Student name' => $app['student_name'],
            'Class / session' => trim(($app['class_name'] ?? '') . ' (' . ($app['session_name'] ?? '') . ')'),
            'Fee' => self::FEE_TYPES[$pay['fee_type']] ?? $pay['fee_type'],
            'Amount' => 'Rs. ' . number_format((float) $pay['amount'], 2) . ' (' . $this->amountInWords((float) $pay['amount']) . ')',
            'Paid by' => $pay['mode'] === 'online' ? 'Online payment' . ($pay['gateway_txn_id'] ? ' - transaction ' . $pay['gateway_txn_id'] : '') . ' - order ' . $pay['order_id'] : ucwords(str_replace('_', ' ', $pay['payment_method'])) . ' at school' . ($pay['reference_no'] ? ' - ref. ' . $pay['reference_no'] : ''),
        ];
        if ($pay['status'] === 'refunded') {
            $rows['Refunded'] = 'Rs. ' . number_format((float) $pay['refund_amount'], 2) . ' on ' . date('d M Y', strtotime((string) $pay['refunded_at']));
        }
        $table = '';
        foreach ($rows as $k => $v) {
            $table .= '<tr><th>' . $e($k) . '</th><td>' . $e($v) . '</td></tr>';
        }
        $html = $this->letterHead($branchID, $e) . '<h2>' . ($pay['status'] === 'refunded' ? 'Payment receipt (REFUNDED)' : 'Payment receipt') . '</h2><table>' . $table . '</table>'
            . '<p class="note">This is a computer-generated receipt for the online admission of ' . $e($app['student_name']) . '.</p></body></html>';
        return ['filename' => 'admission-receipt-' . preg_replace('/[^A-Za-z0-9]+/', '-', (string) $pay['receipt_no']) . '.pdf', 'pdf' => $this->apps->renderPdf($html)];
    }

    /** Shared PDF header (school name, address, contact) - also used by the selection letter. */
    public function letterHead(int $branchID, callable $e): string
    {
        $school = $this->db()->select('name, address, logo')->from('settings')->where('fk_branchId', $branchID)->limit(1)->get()->row_array() ?: [];
        $branch = $this->db()->select('branch_name, email, conatct_number')->from('branch')->where('branch_id', $branchID)->limit(1)->get()->row_array() ?: [];
        $logo = '';
        if (!empty($school['logo'])) {
            $file = FCPATH . 'uploads/branch/logo/' . basename((string) $school['logo']);
            $mime = is_file($file) ? (string) (new finfo(FILEINFO_MIME_TYPE))->file($file) : '';
            if (in_array($mime, ['image/png', 'image/jpeg'], true) && filesize($file) < 1048576) {
                $logo = '<img src="data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($file)) . '" style="height:60px">';
            }
        }
        return '<html><head><meta charset="UTF-8"><style>
            body{font-family:"DejaVu Sans",sans-serif;font-size:12px;color:#222}
            .head{text-align:center;border-bottom:2px solid #1565c0;padding-bottom:8px;margin-bottom:14px}
            h1{font-size:18px;margin:4px 0} h2{font-size:14px;color:#1565c0;margin:12px 0 6px}
            table{width:100%;border-collapse:collapse} th,td{border:1px solid #ccc;padding:6px 8px;text-align:left}
            th{width:35%;background:#f3f6fb} .note{margin-top:16px;font-size:11px;color:#555} .sign{margin-top:50px;text-align:right}
            </style></head><body><div class="head">' . $logo . '<h1>' . $e($school['name'] ?? ($branch['branch_name'] ?? '')) . '</h1>
            <div>' . $e($school['address'] ?? '') . '</div><div>' . $e(trim(($branch['conatct_number'] ?? '') . '  ' . ($branch['email'] ?? ''))) . '</div></div>';
    }

    // ----------------------------------------------------------------
    // Internals
    // ----------------------------------------------------------------

    /** Marks the due paid (inside the caller's transaction). @return bool admission confirmed now */
    private function settle(int $branchID, array $app, array $due, int $actorID, string $message): bool
    {
        $this->db()->update('admission_fee_dues', ['status' => 'paid', 'paid_at' => date('Y-m-d H:i:s')], ['id' => (int) $due['id']]);
        if ($due['fee_type'] === 'application') {
            $this->db()->update('admission_applications', ['payment_status' => 'paid'], ['id' => (int) $app['id']]);
        }
        $this->apps->history($branchID, (int) $app['id'], $app['status'], $app['status'], 'payment_received', $message, $actorID > 0 ? 'admin' : 'system', $actorID ?: null,
            ['fee_type' => $due['fee_type'], 'amount' => (float) $due['amount']]);
        return $this->confirmIfPaid($branchID, $app, $actorID);
    }

    private function confirmIfPaid(int $branchID, array $app, int $actorID): bool
    {
        if ($app['status'] !== 'admission_fee_pending') {
            return false;
        }
        $open = (int) $this->db()->query("SELECT COUNT(*) AS c FROM admission_fee_dues WHERE application_id = ? AND fee_type IN ('registration','admission') AND status = 'pending'", [(int) $app['id']])->row()->c;
        if ($open > 0) {
            return false;
        }
        $this->db()->update('admission_applications', ['status' => 'confirmed'], ['id' => (int) $app['id']]);
        $this->apps->history($branchID, (int) $app['id'], 'admission_fee_pending', 'confirmed', 'admission_confirmed', 'Admission fee received. Your admission is confirmed.', $actorID > 0 ? 'admin' : 'system', $actorID ?: null);
        return true;
    }

    /** After commit: voucher (application / registration fee) + receipt SMS. */
    private function afterSuccess(int $branchID, int $paymentID, array $app, int $actorID): void
    {
        $pay = $this->db()->select('*')->from('admission_payments')->where('id', $paymentID)->limit(1)->get()->row_array();
        if (!$pay) {
            return;
        }
        $voucher = (new AdmissionAccountingService())->receipt($branchID, $actorID, $pay, (string) $app['application_no']);
        if ($voucher) {
            $this->db()->update('admission_payments', ['voucher_id' => $voucher], ['id' => $paymentID]);
        }
        $this->sms($branchID, $app, 'Admission Payment Received', [
            'amount' => number_format((float) $pay['amount'], 2),
            'fee_type' => self::FEE_TYPES[$pay['fee_type']] ?? $pay['fee_type'],
            'receipt_no' => $pay['receipt_no'],
        ]);
    }

    private function verifyWithGateway(int $branchID, array $payment): array
    {
        require_once APPPATH . 'services/PaymentService.php';
        try {
            // Goes through PaymentService::finalize() -> finalizeGateway().
            (new PaymentService())->verifyAndFinalize($branchID, 0, 'System', (string) $payment['gateway'], (string) $payment['order_id']);
        } catch (Throwable $throwable) {
            log_message('error', 'Admission payment re-check ' . $payment['order_id'] . ': ' . $throwable->getMessage());
        }
        return $this->db()->select('*')->from('admission_payments')->where('id', (int) $payment['id'])->limit(1)->get()->row_array();
    }

    private function paymentView(array $p, bool $internal): array
    {
        $out = [
            'id' => (int) $p['id'],
            'fee_type' => $p['fee_type'],
            'label' => self::FEE_TYPES[$p['fee_type']] ?? $p['fee_type'],
            'mode' => $p['mode'],
            'payment_method' => $p['payment_method'],
            'amount' => (float) $p['amount'],
            'status' => $p['status'],
            'order_id' => $p['order_id'],
            'receipt_no' => $p['receipt_no'],
            'paid_at' => $p['paid_at'],
            'refund_amount' => $p['refund_amount'] !== null ? (float) $p['refund_amount'] : null,
            'refunded_at' => $p['refunded_at'],
        ];
        if ($internal) {
            $out += [
                'application_id' => (int) $p['application_id'],
                'gateway' => $p['gateway'],
                'gateway_status' => $p['gateway_status'],
                'gateway_txn_id' => $p['gateway_txn_id'],
                'reference_no' => $p['reference_no'],
                'received_by' => $p['received_by'] !== null ? (int) $p['received_by'] : null,
                'remark' => $p['remark'],
                'voucher_id' => $p['voucher_id'] !== null ? (int) $p['voucher_id'] : null,
                'refund_ref' => $p['refund_ref'],
                'refund_reason' => $p['refund_reason'],
                'created_at' => $p['created_at'],
            ];
        }
        return $out;
    }

    private function application(int $branchID, int $id): array
    {
        $row = $id > 0 ? $this->db()->select('*')->from('admission_applications')->where('id', $id)->where('fk_branchID', $branchID)->limit(1)->get()->row_array() : null;
        if (!$row) {
            throw new AdmissionException(404, 'Application not found');
        }
        return $row;
    }

    private function receiptNo(int $paymentID): string
    {
        return 'ADR/' . date('Y') . '/' . str_pad((string) $paymentID, 6, '0', STR_PAD_LEFT);
    }

    private function amountInWords(float $amount): string
    {
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        $two = static fn (int $n) => $n < 20 ? $ones[$n] : trim($tens[intdiv($n, 10)] . ' ' . $ones[$n % 10]);
        $three = static fn (int $n) => trim(($n >= 100 ? $ones[intdiv($n, 100)] . ' Hundred ' : '') . $two($n % 100));
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);
        $parts = [];
        foreach ([['Crore', 10000000], ['Lakh', 100000], ['Thousand', 1000]] as [$name, $div]) {
            if ($rupees >= $div) {
                $parts[] = $three(intdiv($rupees, $div)) . ' ' . $name;
                $rupees %= $div;
            }
        }
        if ($rupees > 0 || $parts === []) {
            $parts[] = $rupees > 0 ? $three($rupees) : 'Zero';
        }
        return trim(implode(' ', $parts)) . ' Rupees' . ($paise > 0 ? ' and ' . $two($paise) . ' Paise' : '') . ' only';
    }
}
