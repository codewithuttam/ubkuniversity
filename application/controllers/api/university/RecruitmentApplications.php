<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityRecruitmentScreeningService.php';
require_once APPPATH . 'libraries/university/UniversityRecruitmentPaymentService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U11b staff side of applications: list and detail, documents, scrutiny (checks, decisions, provisional list, objections, final list),
 * screening points, shortlist, call letters; application fees (offline, refunds, list).
 * Routes: api/university/rec-applications*, rec-lines/{id}/(checks|decide|provisional|final|auto-score|shortlist|call-letters|summary),
 * rec-objections/{id}/decide, rec-payments*. Docs: docs/api/university-module/recruitment.md. Needs tenant migration 20261210_023.
 */
class RecruitmentApplications extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_recruitment_applications';
    private ?UniversityRecruitmentScreeningService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityRecruitmentModel');
        $this->load->model('UniversityFinanceModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/rec-applications?line_id=&advert_id=&status=&category_id= */
    public function index()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->applications($actor, $this->query(['line_id', 'advert_id', 'status', 'category_id'])), 'Applications.', self::CONTEXT);
    }

    /** GET api/university/rec-applications/{id} */
    public function application(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->application($actor, (int) $id), 'Application.', self::CONTEXT);
    }

    /** GET api/university/rec-applications/{id}/documents/{document} -> file */
    public function document(string $id, string $document)
    {
        $this->handle('GET', function (array $actor) use ($id, $document) {
            $f = $this->service()->documentOf($actor, (int) $id, (int) $document, FCPATH . 'secure/unirec/');
            $this->sendFile($f['content'], $f['name'], $f['mime']);
        }, 'Document.', self::CONTEXT);
    }

    /** POST api/university/rec-applications/{id}/scores {scores: {item_code: points}} */
    public function scores(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->enterScores($actor, (int) $id, $this->body()), 'Screening points saved.', self::CONTEXT);
    }

    /** GET api/university/rec-lines/{id}/summary; POST rec-lines/{id}/(checks|decide|provisional|final|auto-score|shortlist|call-letters) */
    public function line(string $id, string $action)
    {
        if ($action === 'summary') {
            $this->handle('GET', fn (array $actor) => $this->service()->lineSummary($actor, (int) $id), 'Line summary.', self::CONTEXT);

            return;
        }
        $messages = ['checks' => 'Eligibility checks run.', 'decide' => 'Eligibility decided.', 'provisional' => 'Provisional list published.', 'final' => 'Final list fixed.',
            'auto-score' => 'Screening scores computed.', 'shortlist' => 'Line shortlisted.', 'call-letters' => 'Call letters issued.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            $s = $this->service();
            switch ($action) {
                case 'checks':
                    return $s->runChecks($actor, (int) $id);
                case 'decide':
                    return $s->decide($actor, (int) $id, $this->body());
                case 'provisional':
                    return $s->publishProvisional($actor, (int) $id);
                case 'final':
                    return $s->finalizeList($actor, (int) $id);
                case 'auto-score':
                    return $s->autoScore($actor, (int) $id);
                case 'shortlist':
                    return $s->shortlist($actor, (int) $id);
                default:
                    return $s->callLetters($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** POST api/university/rec-objections/{id}/decide {accept, remarks} */
    public function objection(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->decideObjection($actor, (int) $id, $this->body()), 'Objection decided.', self::CONTEXT);
    }

    /** GET api/university/rec-payments?application_id=&status=&mode=&from=&to= | POST (offline fee) */
    public function payments()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->payments_()->recordOffline($actor, $this->body()), 'Fee recorded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->payments_()->payments($actor, $this->query(['application_id', 'status', 'mode', 'from', 'to'])), 'Recruitment fees.', self::CONTEXT);
    }

    /** POST api/university/rec-payments/{id}/refund {refund_ref, reason?} */
    public function refund(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->payments_()->refund($actor, (int) $id, $this->body()), 'Fee refunded.', self::CONTEXT);
    }

    private function query(array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = $this->input->get($k, true);
        }

        return $out;
    }

    private function sms(): callable
    {
        return function (string $mobile, string $template, array $vars, int $branchId): bool {
            require_once APPPATH . 'libraries/admission/AdmissionSmsSender.php';

            return (bool) ((new AdmissionSmsSender())->send($mobile, $template, $vars, $branchId)['sent'] ?? false);
        };
    }

    private function service(): UniversityRecruitmentScreeningService
    {
        return $this->service ??= new UniversityRecruitmentScreeningService($this->UniversityRecruitmentModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(), $this->sms());
    }

    private function payments_(): UniversityRecruitmentPaymentService
    {
        return new UniversityRecruitmentPaymentService($this->UniversityRecruitmentModel, $this->UniversityFinanceModel, new UniversityScopeService($this->UniversityScopeModel),
            $this->auditCallback(), $this->voucherPoster());
    }
}
