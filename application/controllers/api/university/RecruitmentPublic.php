<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/admission/AdmissionPortalService.php';
require_once APPPATH . 'libraries/university/UniversityRecruitmentPortalService.php';
require_once APPPATH . 'libraries/university/UniversityRecruitmentPaymentService.php';
require_once APPPATH . 'services/PaymentService.php';

/**
 * PUBLIC recruitment portal (U11b-Q5): no ERP login.
 *
 * - School: only from {school_code} in the URL (the online admission code; master DB -> tenant DB). Any failure is the same 404.
 * - Candidate: X-Candidate-Token header from otp/verify; every call is limited to that candidate.
 *
 * Routes: api/university/public/{school_code}/recruitment/... (config/routes.php). Allowed without a token in config/api_access.php.
 * Docs: docs/api/university-module/recruitment.md. Needs tenant migration 20261210_023.
 */
class RecruitmentPublic extends MY_Controller
{
    private array $portal = [];
    private ?UniversityRecruitmentPortalService $service = null;

    // GET .../recruitment/adverts
    public function adverts(string $code = '')
    {
        $this->run('GET', $code, false, fn () => ['Open advertisements', $this->service()->openAdverts($this->branch())]);
    }

    // GET .../recruitment/categories
    public function categories(string $code = '')
    {
        $this->run('GET', $code, false, fn () => ['Categories', $this->service()->categories($this->branch())]);
    }

    // POST .../recruitment/otp/send {mobile}
    public function otpSend(string $code = '')
    {
        $this->run('POST', $code, false, function (array $p) {
            $sender = $this->smsSender();
            $expose = ENVIRONMENT !== 'production' && $sender->driver() === 'log';

            return ['OTP sent to your mobile number', $this->service()->sendOtp($this->branch(), $p['mobile'] ?? '', $this->ip(), (string) ($this->portal['school']['school_name'] ?? ''), $expose)];
        });
    }

    // POST .../recruitment/otp/verify {mobile, otp}
    public function otpVerify(string $code = '')
    {
        $this->run('POST', $code, false, fn (array $p) => ['Mobile number verified', $this->service()->verifyOtp($this->branch(), $p['mobile'] ?? '', $p['otp'] ?? '', $this->ip(),
            substr((string) $this->input->server('HTTP_USER_AGENT'), 0, 255))]);
    }

    // POST .../recruitment/logout
    public function logout(string $code = '')
    {
        $this->run('POST', $code, true, function (array $p, array $who) {
            $this->service()->logout($who['token_id']);

            return ['Logged out', []];
        });
    }

    // GET | POST .../recruitment/profile
    public function profile(string $code = '')
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->run('POST', $code, true, fn (array $p, array $who) => ['Profile saved', $this->service()->saveProfile($this->branch(), $who['candidate'], $p)]);

            return;
        }
        $this->run('GET', $code, true, fn (array $p, array $who) => ['My profile', $this->service()->profile($this->branch(), $who['candidate'])]);
    }

    // POST .../recruitment/documents (multipart: doc_kind, title?, file)
    public function upload(string $code = '')
    {
        $this->run('POST', $code, true, function (array $p, array $who) {
            $file = $_FILES['file'] ?? null;
            $upload = is_array($file) && !empty($file['tmp_name']) && (int) ($file['error'] ?? 1) === UPLOAD_ERR_OK && is_uploaded_file((string) $file['tmp_name'])
                ? ['path' => (string) $file['tmp_name'], 'name' => (string) ($file['name'] ?? 'file')] : null;

            return ['Document uploaded', $this->service()->uploadDocument($this->branch(), $who['candidate'], ['doc_kind' => $this->input->post('doc_kind'), 'title' => $this->input->post('title')], $upload)];
        }, false);
    }

    // GET .../recruitment/documents/{id}
    public function download(string $code = '', $id = 0)
    {
        $this->run('GET', $code, true, function (array $p, array $who) use ($id) {
            $f = $this->service()->downloadDocument($this->branch(), $who['candidate'], (int) $id);
            $this->send($f['content'], $f['name'], $f['mime']);
        });
    }

    // POST .../recruitment/documents/{id}/delete
    public function deleteDocument(string $code = '', $id = 0)
    {
        $this->run('POST', $code, true, fn (array $p, array $who) => ['Document removed', $this->service()->deleteDocument($this->branch(), $who['candidate'], (int) $id)]);
    }

    // GET | POST .../recruitment/applications ({line_id})
    public function applications(string $code = '')
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->run('POST', $code, true, fn (array $p, array $who) => ['Application started', $this->service()->createApplication($this->branch(), $who['candidate'], $p)]);

            return;
        }
        $this->run('GET', $code, true, fn (array $p, array $who) => ['My applications', $this->service()->applications($this->branch(), $who['candidate'])]);
    }

    // GET .../recruitment/applications/{id}
    public function application(string $code = '', $id = 0)
    {
        $this->run('GET', $code, true, fn (array $p, array $who) => ['Application', $this->service()->application($this->branch(), $who['candidate'], (int) $id)]);
    }

    // POST .../recruitment/applications/{id}/(submit|withdraw|objection|offer)
    public function action(string $code = '', $id = 0, string $action = '')
    {
        $messages = ['submit' => 'Application submitted', 'withdraw' => 'Application withdrawn', 'objection' => 'Objection received', 'offer' => 'Response recorded'];
        $this->run('POST', $code, true, function (array $p, array $who) use ($id, $action, $messages) {
            $s = $this->service();
            $b = $this->branch();
            switch ($action) {
                case 'submit':
                    $data = $s->submit($b, $who['candidate'], (int) $id, $p, (string) ($this->portal['school']['school_name'] ?? ''));
                    break;
                case 'withdraw':
                    $data = $s->withdraw($b, $who['candidate'], (int) $id);
                    break;
                case 'objection':
                    $data = $s->objection($b, $who['candidate'], (int) $id, $p);
                    break;
                default:
                    $data = $s->respondOffer($b, $who['candidate'], (int) $id, $p);
            }

            return [$messages[$action] ?? 'Done', $data];
        });
    }

    // GET .../recruitment/applications/{id}/(acknowledgement|call-letter|offer-letter) -> PDF
    public function pdf(string $code = '', $id = 0, string $kind = '')
    {
        $this->run('GET', $code, true, function (array $p, array $who) use ($id, $kind) {
            $s = $this->service();
            $school = (string) ($this->portal['school']['school_name'] ?? '');
            $f = $kind === 'acknowledgement' ? $s->acknowledgementPdf($this->branch(), $who['candidate'], (int) $id, $school)
                : ($kind === 'call-letter' ? $s->callLetterPdf($this->branch(), $who['candidate'], (int) $id, $school) : $s->offerLetterPdf($this->branch(), $who['candidate'], (int) $id, $school));
            $this->send($f['pdf'], $f['filename'], 'application/pdf');
        });
    }

    // POST .../recruitment/applications/{id}/pay {gateway, return_url, client?}
    public function pay(string $code = '', $id = 0)
    {
        $this->run('POST', $code, true, function (array $p, array $who) use ($id) {
            $branch = $this->branch();
            $payments = new PaymentService();

            return ['Payment started', $this->payments()->startOnline($branch, $who['candidate'], (int) $id, $p,
                static function (string $orderId, string $amount, int $candidateId, string $gateway, string $returnUrl, string $client) use ($payments, $branch) {
                    if ($gateway === 'sabpaisa') {
                        $fields = $payments->getGateway($branch, 'sabpaisa')->checkoutFields($orderId, (int) round(((float) $amount) * 100));

                        return ['checkout_url' => null, 'sabpaisa' => $fields + ['callbackUrl' => $returnUrl]];
                    }

                    return $payments->createPayment($branch, $gateway, ['order_id' => $orderId, 'amount' => $amount, 'customer_id' => 'urc' . $branch . 'x' . $candidateId,
                        'return_url' => $returnUrl, 'app_client' => $client === 'app', 'udf3' => (string) $candidateId]);
                })];
        });
    }

    // GET .../recruitment/applications/{id}/orders/{order_id}; POST .../orders/{order_id}/verify asks the gateway and finalizes
    public function order(string $code = '', $id = 0, string $orderId = '', string $verify = '')
    {
        $this->run($verify === 'verify' ? 'POST' : 'GET', $code, true, function (array $p, array $who) use ($id, $orderId, $verify) {
            $order = $this->payments()->orderOf($this->branch(), $who['candidate'], (int) $id, $orderId);
            if ($verify === 'verify' && $order['status'] !== 'paid') {
                try {
                    (new PaymentService())->verifyAndFinalize($this->branch(), (int) $who['candidate']['id'], 'Candidate', (string) $order['gateway'], $orderId);
                } catch (PaymentGatewayException $e) {
                    throw new UniversityException(409, $e->getMessage(), 'PAYMENT_NOT_VERIFIED');
                }
                $order = $this->payments()->orderOf($this->branch(), $who['candidate'], (int) $id, $orderId);
            }

            return ['Payment order', $order];
        });
    }

    // ----------------------------------------------------------------

    private function run(string $method, string $code, bool $needsCandidate, callable $action, bool $json = true): void
    {
        if ($this->input->server('REQUEST_METHOD') !== $method) {
            $this->response(405, 'Method not allowed', null, []);
        }
        header('Cache-Control: private, no-store');
        try {
            $this->portal = (new AdmissionPortalService())->resolveAndActivate($code);
            $this->load->model('UniversityRecruitmentModel');
            $this->load->model('UniversityFinanceModel');
            $this->load->library('ActivityLog');
            $this->service()->assertInstalled($this->branch());
            $params = $method === 'POST' && $json ? $this->body() : [];
            $who = $needsCandidate ? $this->service()->authenticate($this->branch(), (string) $this->input->get_request_header('X-Candidate-Token', false)) : [];
            [$message, $data] = $action($params, $who);
            $this->response(200, $message, $data, []);
        } catch (AdmissionException $e) {
            $this->response(404, AdmissionPortalService::NOT_FOUND, null, []);
        } catch (UniversityException $e) {
            // "Not installed" is shown to the public as the generic 404.
            $e->getErrorCode() === 'MODULE_NOT_INSTALLED' || $e->getErrorCode() === 'NOT_A_UNIVERSITY'
                ? $this->response(404, AdmissionPortalService::NOT_FOUND, null, [])
                : $this->response($e->getHttpCode(), $e->getMessage(), null, $e->getErrors());
        } catch (Throwable $t) {
            $errorId = bin2hex(random_bytes(6));
            log_message('error', 'RecruitmentPublic ' . $errorId . ': ' . $t->getMessage() . ' @ ' . $t->getFile() . ':' . $t->getLine());
            $this->response(500, 'Something went wrong. Please try again or contact the university with error id ' . $errorId . '.', null, []);
        }
    }

    private function body(): array
    {
        $raw = $this->getRawRequestBody();
        if ($raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new UniversityException(400, 'The request body must be a JSON object.', 'INVALID_JSON');
        }

        return $data;
    }

    private function branch(): int
    {
        return (int) $this->portal['school_id'];
    }

    private function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }

    private function smsSender(): AdmissionSmsSender
    {
        require_once APPPATH . 'libraries/admission/AdmissionSmsSender.php';

        return new AdmissionSmsSender();
    }

    private function service(): UniversityRecruitmentPortalService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $pdf = new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/unirec')));
            $ci = $this;
            $this->service = new UniversityRecruitmentPortalService($this->UniversityRecruitmentModel, function (array $entry) use ($ci): void {
                $ci->activitylog->save($entry);
            }, function (string $mobile, string $template, array $vars, int $branchId): bool {
                return (bool) ($this->smsSender()->send($mobile, $template, $vars, $branchId)['sent'] ?? false);
            }, FCPATH . 'secure/unirec/', $pdf);
        }

        return $this->service;
    }

    private function payments(): UniversityRecruitmentPaymentService
    {
        $ci = $this;

        return new UniversityRecruitmentPaymentService($this->UniversityRecruitmentModel, $this->UniversityFinanceModel, null, function (array $entry) use ($ci): void {
            $ci->activitylog->save($entry);
        }, function (array $voucher): int {
            $this->load->library('AccountingService');

            return (int) $this->accountingservice->createVoucher($voucher);
        });
    }

    private function send(string $content, string $name, string $mime): void
    {
        http_response_code(200);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . strlen($content));
        header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $name) . '"');
        header('X-Content-Type-Options: nosniff');
        exit($content);
    }
}
