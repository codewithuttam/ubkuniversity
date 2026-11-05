<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionBaseController.php';
require_once APPPATH . 'libraries/admission/AdmissionPaymentService.php';

/**
 * Online Admission -> Payments (Phase 8, school side).
 * GET summary / list / receipt = admin + staff.
 * requestFee / recordOffline / waive / refund / recheck = admin only.
 * Payment on / off switches: AdmissionSettings/save (payment_online_enabled,
 * payment_offline_enabled, offline_payment_instructions).
 * Docs: docs/Online Admssion/16-School-Admin-API-11-Payments.md
 */
class AdmissionPayment extends AdmissionBaseController
{
    private AdmissionPaymentService $payments;

    public function __construct()
    {
        parent::__construct();
        $this->payments = new AdmissionPaymentService();
    }

    // GET /api/admission/AdmissionPayment/summary?application_id=
    public function summary()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Application payments', $this->payments->summary($actor['branch_id'], (int) $this->input->get('application_id'), true)]);
    }

    // GET /api/admission/AdmissionPayment/list?session_id=&class_id=&fee_type=&mode=&status=&from_date=&to_date=&search=&page=
    public function list()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(fn () => ['Admission payments', $this->payments->listPayments($actor['branch_id'], (array) $this->input->get())]);
    }

    // GET /api/admission/AdmissionPayment/receipt?payment_id=  (PDF)
    public function receipt()
    {
        $this->validateRequest('GET');
        $actor = $this->actor();
        $this->run(function () use ($actor) {
            $pdf = $this->payments->receiptPdf($actor['branch_id'], (int) $this->input->get('payment_id'), null, null);
            $this->sendPdf($pdf);
        });
    }

    // POST /api/admission/AdmissionPayment/requestFee  {application_ids, fee_types?, amounts?, due_date?, public_message?}
    public function requestFee()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(function () use ($actor, $params) {
            $result = $this->payments->requestFee($actor['branch_id'], $actor['user_id'], $params);
            return [$result['requested'] . ' fee request(s) sent, ' . $result['failed'] . ' not changed', $result];
        });
    }

    // POST /api/admission/AdmissionPayment/recordOffline  {application_id, fee_type, payment_method, amount, reference_no?, paid_on?, remark?}
    public function recordOffline()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Payment recorded', $this->payments->recordOffline($actor['branch_id'], $actor['user_id'], $params)]);
    }

    // POST /api/admission/AdmissionPayment/waive  {application_id, fee_type, reason}
    public function waive()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Fee waived', $this->payments->waive($actor['branch_id'], $actor['user_id'], (int) ($params['application_id'] ?? 0), (string) ($params['fee_type'] ?? ''), (string) ($params['reason'] ?? ''))]);
    }

    // POST /api/admission/AdmissionPayment/refund  {payment_id, amount, reason, refund_ref?, via_gateway?}
    public function refund()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Refund recorded', $this->payments->refund($actor['branch_id'], $actor['user_id'], $params)]);
    }

    // POST /api/admission/AdmissionPayment/recheck  {payment_id}  (ask the gateway again)
    public function recheck()
    {
        $params = $this->validateRequest('POST');
        $actor = $this->adminActor();
        $this->run(fn () => ['Payment checked with the gateway', $this->payments->recheck($actor['branch_id'], (int) ($params['payment_id'] ?? 0))]);
    }

    private function sendPdf(array $pdf): void
    {
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $pdf['filename'] . '"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen($pdf['pdf']));
        echo $pdf['pdf'];
        exit;
    }
}
