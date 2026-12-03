<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionPortalService.php';
require_once APPPATH . 'libraries/admission/AdmissionOtpService.php';
require_once APPPATH . 'libraries/admission/AdmissionApplicationService.php';

/**
 * PUBLIC applicant APIs (no ERP login): OTP login, drafts, documents,
 * submit, acknowledgement, tracking.
 *
 * - School: only from {school_code} in the URL (master DB -> tenant DB).
 * - Applicant: X-Applicant-Token header from otp/verify. Every
 *   application call is limited to that token's mobile number.
 *
 * Routes: config/routes.php (api/admission/public/{school_code}/...)
 * Docs: docs/Online Admssion/07-Public-API-3-Apply-OTP-Draft-Documents-Submit.md
 */
class AdmissionApply extends MY_Controller
{
    private array $portal = [];

    // POST /api/admission/public/{code}/otp/send  {mobile, purpose?: apply|track}
    public function otpSend(string $code = '')
    {
        $this->handle('POST', $code, false, function (array $params) {
            $result = (new AdmissionOtpService())->send(
                $this->portal['school_id'],
                $params['mobile'] ?? '',
                (string) ($params['purpose'] ?? 'apply'),
                $this->ip(),
                (string) ($this->portal['school']['school_name'] ?? '')
            );
            return ['OTP sent to your mobile number', $result];
        });
    }

    // POST /api/admission/public/{code}/otp/verify  {mobile, otp}
    public function otpVerify(string $code = '')
    {
        $this->handle('POST', $code, false, fn (array $params) => ['Mobile number verified', (new AdmissionOtpService())->verify(
            $this->portal['school_id'],
            $params['mobile'] ?? '',
            $params['otp'] ?? '',
            $this->ip(),
            (string) $this->input->server('HTTP_USER_AGENT')
        )]);
    }

    // POST /api/admission/public/{code}/logout
    public function logout(string $code = '')
    {
        $this->handle('POST', $code, true, function (array $params, array $applicant) {
            (new AdmissionOtpService())->revoke($applicant['token_id']);
            return ['Logged out', []];
        });
    }

    // GET /api/admission/public/{code}/applications
    public function mine(string $code = '')
    {
        $this->handle('GET', $code, true, fn (array $p, array $a) => ['My applications', $this->apps()->mine($this->portal['school_id'], $a['mobile'])]);
    }

    // GET /api/admission/public/{code}/invite?enq=  (D9 enquiry link preview; no token)
    public function invite(string $code = '')
    {
        $this->handle('GET', $code, false, fn () => ['Invitation', $this->apps()->invite($this->portal['school_id'], (string) $this->input->get('enq'))]);
    }

    // POST /api/admission/public/{code}/applications  {session_id, class_id, section_id?, source?, invite_token?}
    public function create(string $code = '')
    {
        $this->handle('POST', $code, true, fn (array $p, array $a) => ['Application started', $this->apps()->create(
            $this->portal['school_id'],
            $a['mobile'],
            (int) ($p['session_id'] ?? 0),
            (int) ($p['class_id'] ?? 0),
            (int) ($p['section_id'] ?? 0),
            isset($p['source']) ? (string) $p['source'] : null,
            $this->ip(),
            isset($p['invite_token']) && is_scalar($p['invite_token']) ? (string) $p['invite_token'] : null
        )]);
    }

    // GET /api/admission/public/{code}/applications/{id}
    public function show(string $code = '', $id = 0)
    {
        $this->handle('GET', $code, true, fn (array $p, array $a) => ['Application', $this->apps()->detail($this->portal['school_id'], $a['mobile'], (int) $id)]);
    }

    // POST /api/admission/public/{code}/applications/{id}/save  {values: {field_key: value}}
    public function save(string $code = '', $id = 0)
    {
        $this->handle('POST', $code, true, function (array $p, array $a) use ($id) {
            $result = $this->apps()->save($this->portal['school_id'], $a['mobile'], (int) $id, $p['values'] ?? null);
            return [$result['field_errors'] ? 'Saved. Some fields need correction.' : 'Saved', $result];
        });
    }

    // POST /api/admission/public/{code}/applications/{id}/documents  (multipart: field_key, file)
    public function upload(string $code = '', $id = 0)
    {
        $this->handle('POST', $code, true, fn (array $p, array $a) => ['Document uploaded', $this->apps()->uploadDocument(
            $this->portal['school_id'],
            $a['mobile'],
            (int) $id,
            (string) ($this->input->post('field_key') ?? ($p['field_key'] ?? '')),
            $_FILES['file'] ?? null
        )]);
    }

    // POST /api/admission/public/{code}/applications/{id}/documents/{docId}/delete
    public function deleteDocument(string $code = '', $id = 0, $docId = 0)
    {
        $this->handle('POST', $code, true, fn (array $p, array $a) => ['Document removed', $this->apps()->deleteDocument($this->portal['school_id'], $a['mobile'], (int) $id, (int) $docId)]);
    }

    // GET /api/admission/public/{code}/applications/{id}/documents/{docId}
    public function download(string $code = '', $id = 0, $docId = 0)
    {
        $this->handle('GET', $code, true, function (array $p, array $a) use ($id, $docId) {
            $file = $this->apps()->documentFile($this->portal['school_id'], $a['mobile'], (int) $id, (int) $docId);
            $this->stream($file['path'], $file['mime'], $file['name']);
        });
    }

    // POST /api/admission/public/{code}/applications/{id}/submit  {accept_terms: true, reply?}
    // Also answers an open correction / info request (D2) -> under_review.
    public function submit(string $code = '', $id = 0)
    {
        $this->handle('POST', $code, true, fn (array $p, array $a) => ['Application submitted successfully', $this->apps()->submit(
            $this->portal['school_id'],
            $a['mobile'],
            (int) $id,
            in_array($p['accept_terms'] ?? false, [true, 1, '1', 'true', 'yes'], true),
            (string) ($this->portal['school']['school_name'] ?? ''),
            isset($p['reply']) && is_scalar($p['reply']) ? (string) $p['reply'] : null
        )]);
    }

    // GET /api/admission/public/{code}/applications/{id}/acknowledgement  (PDF)
    public function acknowledgement(string $code = '', $id = 0)
    {
        $this->handle('GET', $code, true, function (array $p, array $a) use ($id) {
            $pdf = $this->apps()->acknowledgementPdf($this->portal['school_id'], $a['mobile'], (int) $id);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $pdf['filename'] . '"');
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: ' . strlen($pdf['pdf']));
            echo $pdf['pdf'];
            exit;
        });
    }

    // GET /api/admission/public/{code}/track?application_no=
    public function track(string $code = '')
    {
        $this->handle('GET', $code, true, fn (array $p, array $a) => ['Application status', $this->apps()->track(
            $this->portal['school_id'],
            $a['mobile'],
            (string) $this->input->get('application_no')
        )]);
    }

    // ---- Phase 8: payments / Phase 9: selection letter ----------------

    // GET /api/admission/public/{code}/applications/{id}/payments
    public function payments(string $code = '', $id = 0)
    {
        $this->handle('GET', $code, true, function (array $p, array $a) use ($id) {
            $this->apps()->detail($this->portal['school_id'], $a['mobile'], (int) $id); // own application only
            return ['Payments', $this->paymentService()->summary($this->portal['school_id'], (int) $id, false)];
        });
    }

    // POST /api/admission/public/{code}/applications/{id}/pay  {fee_type, gateway?}
    public function pay(string $code = '', $id = 0)
    {
        $this->handle('POST', $code, true, fn (array $p, array $a) => [
            'Payment started.',
            $this->paymentService()->startOnline(
                $this->portal['school_id'],
                $a['mobile'],
                (int) $id,
                (string) ($p['fee_type'] ?? 'application'),
                (string) $this->portal['school_code'],
                (string) ($p['gateway'] ?? '')
            ),
        ]);
    }

    // GET /api/admission/public/{code}/applications/{id}/payments/status?order_id=
    public function paymentStatus(string $code = '', $id = 0)
    {
        $this->handle('GET', $code, true, fn (array $p, array $a) => ['Payment status', $this->paymentService()->onlineStatus(
            $this->portal['school_id'],
            $a['mobile'],
            (int) $id,
            (string) $this->input->get('order_id')
        )]);
    }

    // GET /api/admission/public/{code}/applications/{id}/payments/{paymentId}/receipt  (PDF)
    public function paymentReceipt(string $code = '', $id = 0, $paymentId = 0)
    {
        $this->handle('GET', $code, true, function (array $p, array $a) use ($id, $paymentId) {
            $this->sendPdf($this->paymentService()->receiptPdf($this->portal['school_id'], (int) $paymentId, $a['mobile'], (int) $id));
        });
    }

    // GET /api/admission/public/{code}/applications/{id}/letter  (selection letter PDF)
    public function letter(string $code = '', $id = 0)
    {
        $this->handle('GET', $code, true, function (array $p, array $a) use ($id) {
            require_once APPPATH . 'libraries/admission/AdmissionConversionService.php';
            $this->sendPdf((new AdmissionConversionService())->letterPdf($this->portal['school_id'], (int) $id, $a['mobile']));
        });
    }

    // GET /api/admission/public/{code}/payment-return?order_id=&status=
    // The gateway return (PaymentWebhook::hdfcReturn, which already verified
    // and finalized the order) forwards the browser here; we only redirect to
    // the public admission page. Nothing is trusted or changed here.
    public function paymentReturn(string $code = '')
    {
        try {
            $portal = (new AdmissionPortalService())->resolveAndActivate($code);
            $target = $this->paymentService()->returnTarget((string) $portal['school_code'], (string) $this->input->get('order_id'), (string) $this->input->get('status'));
            header('Location: ' . $target, true, 302);
            exit;
        } catch (Throwable $throwable) {
            header('Content-Type: text/html; charset=utf-8');
            echo '<html><body>Payment finished. Please go back to the admission page and check your application.</body></html>';
            exit;
        }
    }

    // GET /api/admission/public/{code}/payment-return/sabpaisa?merchant_txn_id=&status=&signature=...
    // SabPaisa's browser return (the callbackUrl given by `pay`). The signed
    // result is verified and finalized in AdmissionPaymentService, then the
    // browser goes back to the public admission page.
    public function paymentReturnSabPaisa(string $code = '')
    {
        try {
            $portal = (new AdmissionPortalService())->resolveAndActivate($code);
            $params = (array) $this->input->get();
            $target = $this->paymentService()->sabPaisaReturn(
                (int) $portal['school_id'],
                (string) $portal['school_code'],
                $params
            );
            header('Location: ' . $target, true, 302);
            exit;
        } catch (Throwable $throwable) {
            log_message('error', 'Admission SabPaisa return: ' . $throwable->getMessage());
            header('Content-Type: text/html; charset=utf-8');
            echo '<html><body>Payment finished. Please go back to the admission page '
                . 'and check your application.</body></html>';
            exit;
        }
    }

    // ----------------------------------------------------------------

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

    private function paymentService(): AdmissionPaymentService
    {
        static $service = null;
        require_once APPPATH . 'libraries/admission/AdmissionPaymentService.php';
        return $service ??= new AdmissionPaymentService();
    }

    private function handle(string $method, string $code, bool $needsApplicant, callable $action): void
    {
        if ($this->input->server('REQUEST_METHOD') !== $method) {
            $this->response(405, 'Method not allowed', []);
        }
        header('Cache-Control: private, no-store');
        try {
            $this->portal = (new AdmissionPortalService())->resolveAndActivate($code);
            $params = $method === 'POST' ? $this->getJsonBody() : [];
            $applicant = [];
            if ($needsApplicant) {
                $this->apps()->assertInstalled();
                $applicant = (new AdmissionOtpService())->authenticate(
                    $this->portal['school_id'],
                    (string) $this->input->get_request_header('X-Applicant-Token', false)
                );
            }
            [$message, $data] = $action($params, $applicant);
            $this->response(200, $message, $data);
        } catch (AdmissionValidationException $exception) {
            $this->response(400, $exception->getMessage(), ['errors' => $exception->getErrors()]);
        } catch (AdmissionException $exception) {
            // "Not installed" is shown to the public as the generic 404.
            if ($exception->getHttpCode() === 503 && strpos($exception->getMessage(), 'not installed') !== false) {
                $this->response(404, AdmissionPortalService::NOT_FOUND, []);
            }
            $this->response($exception->getHttpCode(), $exception->getMessage(), $exception->getData());
        } catch (Throwable $throwable) {
            log_message('error', 'AdmissionApply Error: ' . $throwable->getMessage() . ' @ ' . $throwable->getFile() . ':' . $throwable->getLine());
            $this->response(500, PLEASE_TRY_AGAIN, []);
        }
    }

    private function stream(string $path, string $mime, string $name): void
    {
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $name) . '"');
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    private function apps(): AdmissionApplicationService
    {
        static $service = null;
        return $service ??= new AdmissionApplicationService();
    }

    private function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }
}
