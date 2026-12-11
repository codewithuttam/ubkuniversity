<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityRecruitmentSupport.php';
require_once __DIR__ . '/UniversityPostingAdapter.php';

/**
 * U11b application fees (U11b-Q6).
 *
 * - Online: an order "URC{branch}-{application}-{random}" through the school's
 *   active gateway; PaymentService::finalize hands URC orders to
 *   finalizeOnline() (verified success only, once per order: tenant, order,
 *   candidate and amount checked).
 * - Offline (DD, challan, cash, bank transfer): recorded by HR.
 * - Each payment is a Receipt voucher through the M5 posting adapter
 *   (uni_rec / fee_received: account role Dr, rec_fee_income Cr). A refund
 *   (only when the line or advertisement is cancelled) is the adapter's
 *   reversal (fee_refunded) of that voucher; the money itself goes back
 *   through the gateway console or the bank, and its reference is recorded.
 */
class UniversityRecruitmentPaymentService
{
    use UniversityFacultySupport;
    use UniversityRecruitmentSupport;

    public const ONLINE_GATEWAYS = ['hdfc_smartgateway', 'razorpay', 'sabpaisa'];

    private $model;
    private $finance;
    private ?UniversityScopeService $scopes;
    private $audit;
    private $poster;
    private $today;
    private $now;

    /** @param UniversityFinanceModel|null $finance the M5 model for the posting adapter; @param callable|null $poster AccountingService::createVoucher */
    public function __construct($model, $finance, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $poster = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->finance = $finance;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->poster = $poster;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityRecruitment';
    }

    // ------------------------------------------------------------------ online

    /**
     * Candidate: {gateway, return_url, client?} opens the gateway for the fee of a draft application through
     * $startGateway(orderId, amount, candidateId, gateway, returnUrl, client). At most 10 attempts an hour.
     */
    public function startOnline(int $branchId, array $candidate, int $applicationId, array $input, callable $startGateway): array
    {
        $this->assertRecReady(['branch_id' => $branchId]);
        $errors = [];
        $gateway = $this->choice(is_string($input['gateway'] ?? null) ? strtolower(trim($input['gateway'])) : null, self::ONLINE_GATEWAYS, 'gateway', $errors, null, 'Gateway');
        $returnUrl = is_string($input['return_url'] ?? null) ? trim($input['return_url']) : '';
        if (!preg_match('#^https?://#i', $returnUrl) || strlen($returnUrl) > 500) {
            $errors['return_url'] = 'Send the page the gateway returns to (http or https URL).';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $a = $this->candidateApplication($branchId, $candidate, $applicationId);
        if ($this->model->recentOrders($applicationId) >= 10) {
            throw new UniversityException(429, 'Too many payment attempts. Please try again later.', 'TOO_MANY_ATTEMPTS');
        }
        $order = $this->model->transaction(function () use ($branchId, $candidate, $applicationId, $gateway) {
            $this->model->lockRecSettings($branchId);
            $a = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => $applicationId], true);
            $line = $this->model->row(UniversityRecruitmentModel::LINES, ['id' => (int) $a['line_id']]);
            $advert = $this->model->row(UniversityRecruitmentModel::ADVERTS, ['id' => (int) $line['advert_id']]);
            if ($a['status'] !== 'draft' || $line['stage'] !== 'open' || $advert['status'] !== 'published' || $advert['closes_at'] <= ($this->now)()) {
                throw UniversityException::conflict('Fees are paid for a draft application while the post is open.', 'NOT_OPEN');
            }
            if ($this->model->count(UniversityRecruitmentModel::PAYMENTS, ['application_id' => $applicationId, 'status' => 'paid']) > 0) {
                throw UniversityException::conflict('The fee is paid already.', 'ALREADY_PAID');
            }
            $c = $this->model->row(UniversityRecruitmentModel::CANDIDATES, ['id' => (int) $candidate['id']]);
            $fee = $this->feeFor((int) $line['advert_id'], (int) $c['category_id'], (int) $c['is_pwd'] === 1, $branchId);
            $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => $applicationId], ['category_id' => (int) $c['category_id'], 'is_pwd' => (int) $c['is_pwd'],
                'fee_amount' => self::rupees($fee), 'fee_status' => $fee === 0 ? 'exempt' : 'due']);
            if ($fee === 0) {
                throw UniversityException::conflict('No fee is payable for your category.', 'NOTHING_DUE');
            }
            $orderId = 'URC' . $branchId . '-' . $applicationId . '-' . strtoupper(bin2hex(random_bytes(5)));
            $this->model->insert(UniversityRecruitmentModel::PAYMENTS, ['fk_branchID' => $branchId, 'application_id' => $applicationId, 'order_id' => $orderId, 'mode' => 'online',
                'gateway' => $gateway, 'amount' => self::rupees($fee), 'status' => 'pending']);

            return ['order_id' => $orderId, 'amount' => $fee];
        });
        try {
            $session = $startGateway($order['order_id'], self::rupees($order['amount']), (int) $candidate['id'], $gateway, $returnUrl, (string) ($input['client'] ?? ''));
        } catch (Throwable $e) {
            $this->model->update(UniversityRecruitmentModel::PAYMENTS, ['order_id' => $order['order_id']], ['status' => 'failed', 'gateway_status' => 'SESSION_FAILED']);
            log_message('error', 'U11b online order ' . $order['order_id'] . ': ' . $e->getMessage());
            throw new UniversityException(502, 'The payment gateway is not responding. Please try again in a few minutes.', 'GATEWAY_ERROR');
        }

        return ['order_id' => $order['order_id'], 'amount' => self::rupees($order['amount']), 'gateway' => $gateway, 'session' => $session, 'application_no' => $a['application_no']];
    }

    /**
     * PaymentService::finalize hands URC orders here. Same rules as the other finalizers: verified SUCCESS only, the order of this tenant,
     * the candidate (udf3 / notes) and the amount must match, and an order is settled once.
     *
     * @return array{finalized:bool, status:string, already_processed?:bool, order_id:string, receipt_no?:?string, order_amount?:string}
     */
    public function finalizeOnline(int $branchId, string $orderId, array $verified): array
    {
        if (!$this->model->isRecAvailable()) {
            throw new PaymentGatewayException('Recruitment fee orders are not available here.', 'ORDER_NOT_STAGED');
        }
        $actor = ['id' => 0, 'branch_id' => $branchId, 'is_admin' => true, 'role' => 'candidate', 'ip' => null];
        // The paying candidate is the actor once the order is known (as U7 does for students: vouchers need a creator).
        $result = $this->model->transaction(function () use (&$actor, $branchId, $orderId, $verified) {
            $this->model->lockRecSettings($branchId);
            $p = $this->model->payment($orderId, true);
            if ($p === null) {
                throw new PaymentGatewayException('No pending recruitment fee order found for this transaction.', 'ORDER_NOT_STAGED');
            }
            if ((int) $p['fk_branchID'] !== $branchId) {
                throw new PaymentGatewayException('Order does not belong to this tenant.', 'ORDER_BRANCH_MISMATCH');
            }
            if ($p['status'] === 'paid' || $p['status'] === 'refunded') {
                return ['finalized' => true, 'status' => 'SUCCESS', 'already_processed' => true, 'order_id' => $orderId, 'receipt_no' => $p['receipt_no'], 'order_amount' => $p['amount']];
            }
            if (($verified['status'] ?? null) !== 'SUCCESS') {
                $raw = (string) ($verified['raw_status'] ?? '');
                $this->model->update(UniversityRecruitmentModel::PAYMENTS, ['id' => (int) $p['id']], ['gateway_status' => $raw !== '' ? mb_substr($raw, 0, 60) : null]
                    + (in_array(strtoupper($raw), ['FAILED', 'AUTHENTICATION_FAILED', 'AUTHORIZATION_FAILED', 'JUSPAY_DECLINED', 'CANCELLED', 'FAILURE'], true) ? ['status' => 'failed'] : []));

                return ['finalized' => false, 'status' => $verified['status'] ?? 'FAILED', 'raw_status' => $raw ?: null, 'order_id' => $orderId];
            }
            if ((string) ($verified['order_id'] ?? '') !== $orderId) {
                throw new PaymentGatewayException('Payment response does not belong to this order.', 'ORDER_ID_MISMATCH');
            }
            $a = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => (int) $p['application_id']], true);
            $actor['id'] = (int) $a['candidate_id'];
            $ref = $verified['student_ref'] ?? null;
            if ($ref !== null && $ref !== '' && (string) $ref !== (string) $a['candidate_id']) {
                throw new PaymentGatewayException('Payment response does not belong to this candidate.', 'ORDER_STUDENT_MISMATCH');
            }
            $amount = $verified['amount'] ?? null;
            if ($amount === null || self::paise(sprintf('%.2f', (float) $amount)) !== self::dbPaise($p['amount'])) {
                throw new PaymentGatewayException('Payment amount does not match the expected order amount.', 'AMOUNT_MISMATCH');
            }
            $txn = isset($verified['txn_id']) ? mb_substr((string) $verified['txn_id'], 0, 100) : $orderId;
            $s = $this->recSettingsRow($branchId);
            $receipt = $this->settle($actor, $p, $a, 'online', $s['online_account_role'], ['gateway_status' => mb_substr((string) ($verified['raw_status'] ?? 'CHARGED'), 0, 60), 'gateway_txn_id' => $txn]);

            return ['finalized' => true, 'status' => 'SUCCESS', 'already_processed' => false, 'order_id' => $orderId, 'receipt_no' => $receipt, 'order_amount' => $p['amount']];
        });
        if (empty($result['already_processed']) && ($result['status'] ?? '') === 'SUCCESS') {
            $this->log($actor, 'CREATE', 0, [], ['order_id' => $orderId, 'receipt_no' => $result['receipt_no']], 'Recruitment fee paid online');
        }

        return $result;
    }

    /** Candidate: an order of their application. */
    public function orderOf(int $branchId, array $candidate, int $applicationId, string $orderId): array
    {
        $this->candidateApplication($branchId, $candidate, $applicationId);
        $p = $this->model->payment($orderId);
        if ($p === null || (int) $p['application_id'] !== $applicationId) {
            throw UniversityException::notFound('Order not found.');
        }

        return self::presentPayment($p);
    }

    // ----------------------------------------------------------------- offline

    /** HR: {application_id, mode: dd|challan|cash|bank_transfer, reference_no, account_role? (cash for cash), paid_on?} for a draft application's fee. */
    public function recordOffline(array $actor, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $appId = self::id($input['application_id'] ?? null);
        $mode = $this->choice($input['mode'] ?? null, ['dd', 'challan', 'cash', 'bank_transfer'], 'mode', $errors, null, 'Mode');
        $ref = $this->text($input['reference_no'] ?? null, 100, 'reference_no', $errors, $mode !== 'cash', 'Reference (DD / challan / transfer number)');
        $role = is_string($input['account_role'] ?? null) && trim($input['account_role']) !== '' ? strtolower(trim($input['account_role'])) : ($mode === 'cash' ? 'cash' : null);
        if ($mode !== null && ($role === null || !preg_match($mode === 'cash' ? '/^cash$/' : '/^bank_[a-z0-9_]{1,30}$/', $role))) {
            $errors['account_role'] = $mode === 'cash' ? 'Cash is received into the cash account.' : 'Receiving account: a bank role such as bank_sbi (as named in the posting rules).';
        }
        $date = $this->date($input['paid_on'] ?? ($this->today)(), 'paid_on', $errors, true, 'Paid on');
        if ($date !== null && $date > ($this->today)()) {
            $errors['paid_on'] = 'The payment date cannot be in the future.';
        }
        if ($appId === null) {
            $errors['application_id'] = 'Choose the application.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $appId, $mode, $ref, $role, $date) {
            $this->model->lockRecSettings($b);
            $a = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => $appId, 'fk_branchID' => $b], true);
            if ($a === null) {
                throw UniversityException::notFound('Application not found.');
            }
            if ($a['status'] !== 'draft' || $a['fee_status'] !== 'due') {
                throw UniversityException::conflict('Only the due fee of a draft application can be recorded.', 'INVALID_STATUS');
            }
            if ($this->model->count(UniversityRecruitmentModel::PAYMENTS, ['application_id' => $appId, 'status' => 'paid']) > 0) {
                throw UniversityException::conflict('The fee is paid already.', 'ALREADY_PAID');
            }
            $id = $this->model->insert(UniversityRecruitmentModel::PAYMENTS, ['fk_branchID' => $b, 'application_id' => $appId, 'mode' => $mode, 'amount' => $a['fee_amount'], 'status' => 'pending',
                'reference_no' => $ref, 'received_by' => (int) $actor['id']]);
            $this->settle($actor, $this->model->row(UniversityRecruitmentModel::PAYMENTS, ['id' => $id], true), $a, $mode, $role, ['paid_at' => $date . ' ' . substr(($this->now)(), 11)]);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['application_id' => $appId, 'mode' => $mode, 'reference_no' => $ref], 'Recruitment fee recorded');

        return self::presentPayment($this->model->row(UniversityRecruitmentModel::PAYMENTS, ['id' => $id]));
    }

    /** HR: {refund_ref, reason?} Refund of a paid fee whose line or advertisement was cancelled; reverses the receipt voucher. */
    public function refund(array $actor, int $paymentId, array $input): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $ref = $this->text($input['refund_ref'] ?? null, 100, 'refund_ref', $errors, true, 'Refund reference (gateway refund id, cheque or transfer number)');
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, false, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $b, $paymentId, $ref, $reason) {
            $this->model->lockRecSettings($b);
            $p = $this->model->row(UniversityRecruitmentModel::PAYMENTS, ['id' => $paymentId, 'fk_branchID' => $b], true);
            if ($p === null) {
                throw UniversityException::notFound('Payment not found.');
            }
            if ($p['status'] !== 'paid') {
                throw UniversityException::conflict('Only a paid fee can be refunded.', 'INVALID_STATUS');
            }
            $a = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => (int) $p['application_id']], true);
            if ($a['status'] !== 'cancelled') {
                throw UniversityException::conflict('Fees are refunded only when the post or the advertisement is cancelled (U11b-Q6).', 'NOT_REFUNDABLE');
            }
            $rev = $p['posting_id'] === null ? null : $this->adapter()->reverse($actor, 'uni_rec', $paymentId, 'fee_received', 'fee_refunded', ($this->today)(),
                'Refund of recruitment fee ' . $p['receipt_no'] . ($reason !== null ? ': ' . $reason : ''));
            $this->model->update(UniversityRecruitmentModel::PAYMENTS, ['id' => $paymentId], ['status' => 'refunded', 'refund_amount' => $p['amount'], 'refund_ref' => $ref,
                'refunded_at' => ($this->now)(), 'refunded_by' => (int) $actor['id'], 'refund_posting_id' => $rev === null ? null : (int) $rev['posting_id']]);
            $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => (int) $a['id']], ['fee_status' => 'refunded']);
        });
        $this->log($actor, 'UPDATE', $paymentId, ['status' => 'paid'], ['status' => 'refunded', 'refund_ref' => $ref], 'Recruitment fee refunded');

        return self::presentPayment($this->model->row(UniversityRecruitmentModel::PAYMENTS, ['id' => $paymentId]));
    }

    /** HR: filters application_id, status, mode, from, to (paid dates). Includes refundable fees (paid on cancelled applications). */
    public function payments(array $actor, array $filters = []): array
    {
        $this->assertRecReady($actor);
        $this->assertHr($actor);
        $f = [];
        if (($id = self::id($filters['application_id'] ?? null)) !== null) {
            $f['application_id'] = $id;
        }
        if (in_array($filters['status'] ?? null, ['pending', 'paid', 'failed', 'refunded'], true)) {
            $f['status'] = $filters['status'];
        }
        if (in_array($filters['mode'] ?? null, ['online', 'dd', 'challan', 'cash', 'bank_transfer'], true)) {
            $f['mode'] = $filters['mode'];
        }
        $errors = [];
        foreach (['from', 'to'] as $k) {
            if (($d = $this->date($filters[$k] ?? null, $k, $errors, false)) !== null) {
                $f[$k] = $d;
            }
        }
        $cancelled = [];
        foreach ($this->model->rows(UniversityRecruitmentModel::APPLICATIONS, ['fk_branchID' => $actor['branch_id'], 'status' => 'cancelled']) as $a) {
            $cancelled[(int) $a['id']] = true;
        }

        return array_map(static fn ($p) => self::presentPayment($p) + ['application_no' => $p['application_no'], 'candidate_name' => $p['candidate_name'], 'mobile' => $p['mobile'],
            'refundable' => $p['status'] === 'paid' && isset($cancelled[(int) $p['application_id']])], $this->model->payments($actor['branch_id'], $f));
    }

    // ----------------------------------------------------------------- helpers

    /** Marks a payment paid, gives the receipt number, posts the voucher and marks the application's fee paid (caller holds the lock). */
    private function settle(array $actor, array $p, array $a, string $mode, string $role, array $extra): string
    {
        $s = $this->recSettingsRow($actor['branch_id']);
        $receipt = $s['application_prefix'] . 'F' . str_pad((string) $p['id'], 6, '0', STR_PAD_LEFT);
        $posting = $this->adapter()->post($actor, ['source_module' => 'uni_rec', 'document_id' => (int) $p['id'], 'event' => 'fee_received', 'date' => ($this->today)(),
            'voucher_type' => 'Receipt', 'narration' => 'Recruitment application fee ' . $receipt . ' (' . $mode . ')',
            'lines' => [['role' => $role, 'entry_type' => 'Dr', 'amount' => $p['amount']], ['role' => 'rec_fee_income', 'entry_type' => 'Cr', 'amount' => $p['amount']]]]);
        $this->model->update(UniversityRecruitmentModel::PAYMENTS, ['id' => (int) $p['id']], ['status' => 'paid', 'receipt_no' => $receipt, 'account_role' => $role,
            'paid_at' => $extra['paid_at'] ?? ($this->now)(), 'posting_id' => (int) $posting['posting_id']] + array_diff_key($extra, ['paid_at' => true]));
        $this->model->update(UniversityRecruitmentModel::APPLICATIONS, ['id' => (int) $a['id']], ['fee_status' => 'paid']);

        return $receipt;
    }

    private function adapter(): UniversityPostingAdapter
    {
        if ($this->poster === null || $this->finance === null) {
            throw new RuntimeException('Voucher poster not configured.');
        }

        return new UniversityPostingAdapter($this->finance, $this->poster, $this->audit, $this->today, $this->now);
    }

    private function candidateApplication(int $branchId, array $candidate, int $id): array
    {
        $a = $this->model->row(UniversityRecruitmentModel::APPLICATIONS, ['id' => $id, 'fk_branchID' => $branchId, 'candidate_id' => (int) $candidate['id']]);
        if ($a === null) {
            throw UniversityException::notFound('Application not found.');
        }

        return $a;
    }

    public static function presentPayment(array $p): array
    {
        return ['id' => (int) $p['id'], 'application_id' => (int) $p['application_id'], 'order_id' => $p['order_id'], 'mode' => $p['mode'], 'gateway' => $p['gateway'], 'amount' => $p['amount'],
            'status' => $p['status'], 'gateway_status' => $p['gateway_status'], 'reference_no' => $p['reference_no'], 'receipt_no' => $p['receipt_no'], 'account_role' => $p['account_role'],
            'paid_at' => $p['paid_at'], 'refund_amount' => $p['refund_amount'], 'refund_ref' => $p['refund_ref'], 'refunded_at' => $p['refunded_at'], 'created_at' => $p['created_at']];
    }
}
