<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityTenderService.php';
require_once APPPATH . 'libraries/university/UniversityTenderEvaluationService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University tenders (module M8c): making, approval (M4 uni_proc_tender), publishing, corrigenda, committee,
 * bids, declarations and signatures, evaluation, prices, comparative statement, recommendation, award
 * (M4 uni_proc_award), award letter, order from award, cancel and retender.
 * Routes: api/university/tender-settings, tender-lines/available, tenders*, proc-reports/tender-register.
 * Docs: docs/api/university-module/tenders.md. Purchase office makes and runs tenders; committee members record
 * (convener) and sign; the finance office reads. Needs tenant migrations 20261209_013 to 017.
 */
class Tenders extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_tenders';
    private ?UniversityTenderService $tenders = null;
    private ?UniversityTenderEvaluationService $evaluation = null;
    private ?UniversityWorkflowService $workflow = null;
    private $renderer = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityTenderModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET | PUT api/university/tender-settings */
    public function settings()
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->tenders()->saveSettings($actor, $this->body()), 'Tender settings saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->tenders()->settings($actor), 'Tender settings.', self::CONTEXT);
    }

    /** GET api/university/tender-lines/available?org_unit_id= */
    public function availableLines()
    {
        $filters = ['org_unit_id' => $this->input->get('org_unit_id', true)];
        $this->handle('GET', fn (array $actor) => $this->tenders()->availableLines($actor, $filters), 'Requisition lines that can be tendered.', self::CONTEXT);
    }

    /** GET api/university/tenders?status=&tender_kind=&year_id=&q= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->tenders()->createTender($actor, $this->body()), 'Tender created.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['status', 'tender_kind', 'year_id', 'q'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->tenders()->tenders($actor, $filters), 'Tenders.', self::CONTEXT);
    }

    /** GET | PUT api/university/tenders/{id} */
    public function tender(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->tenders()->updateTender($actor, (int) $id, $this->body()), 'Tender saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->tenders()->tender($actor, (int) $id), 'Tender.', self::CONTEXT);
    }

    /** POST api/university/tenders/{id}/(submit|publish|corrigenda|cancel|retender) */
    public function action(string $id, string $action)
    {
        $messages = ['submit' => 'Tender sent for approval.', 'publish' => 'Tender published.', 'corrigenda' => 'Corrigendum issued.', 'cancel' => 'Tender cancelled.', 'retender' => 'Tender retendered.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->tenders()->submitTender($actor, (int) $id);
                case 'publish':
                    return $this->tenders()->publish($actor, (int) $id, $this->body());
                case 'corrigenda':
                    return $this->tenders()->addCorrigendum($actor, (int) $id, $this->body());
                case 'cancel':
                    return $this->tenders()->cancelTender($actor, (int) $id, $this->body());
                default:
                    return $this->tenders()->retender($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** PUT api/university/tenders/{id}/members {stage, members: [{staff_id, role}]} */
    public function members(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->tenders()->saveMembers($actor, (int) $id, $this->body()), 'Committee saved.', self::CONTEXT);
    }

    /** GET api/university/tenders/{id}/committee */
    public function committee(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->evaluation()->stage($actor, (int) $id), 'Committee.', self::CONTEXT);
    }

    /** POST api/university/tenders/{id}/stages/{stage}/(declare|sign) */
    public function stage(string $id, string $stage, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'declare' ? $this->evaluation()->declare($actor, (int) $id, $stage, $this->body())
            : $this->evaluation()->sign($actor, (int) $id, $stage), $action === 'declare' ? 'Declaration recorded.' : 'Signed.', self::CONTEXT);
    }

    /** GET api/university/tenders/{id}/pdf -> application/pdf (notice inviting tender) */
    public function pdf(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $file = $this->tenders()->noticePdf($actor, (int) $id);
            $this->sendFile($file['pdf'], $file['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** POST api/university/tenders/{id}/files (multipart: file, kind, bid_id?, corrigendum_id?, gem_contract_no?) */
    public function files(string $id)
    {
        $input = [];
        foreach (['kind', 'bid_id', 'corrigendum_id', 'gem_contract_no'] as $key) {
            $input[$key] = $this->input->post($key, true);
        }
        $this->handle('POST', fn (array $actor) => $this->tenders()->uploadFile($actor, (int) $id, $input, $this->uploadedFile()), 'File uploaded.', self::CONTEXT);
    }

    /** GET api/university/tenders/{id}/files/{fileId}/download */
    public function download(string $id, string $fileId)
    {
        $this->handle('GET', function (array $actor) use ($id, $fileId) {
            $file = $this->tenders()->downloadFile($actor, (int) $id, (int) $fileId);
            $this->sendFile($file['content'], $file['name'], $file['mime']);
        }, '', self::CONTEXT);
    }

    /** GET | POST api/university/tenders/{id}/bids */
    public function bids(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->evaluation()->createBid($actor, (int) $id, $this->body()), 'Bid entered.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->evaluation()->bids($actor, (int) $id), 'Bids.', self::CONTEXT);
    }

    /** PUT | DELETE api/university/tenders/{id}/bids/{bidId} */
    public function bid(string $id, string $bidId)
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->evaluation()->deleteBid($actor, (int) $id, (int) $bidId), 'Bid removed.', self::CONTEXT);

            return;
        }
        $this->handle('PUT', fn (array $actor) => $this->evaluation()->updateBid($actor, (int) $id, (int) $bidId, $this->body()), 'Bid saved.', self::CONTEXT);
    }

    /** POST api/university/tenders/{id}/bids/{bidId}/(withdraw|extend|evaluation|financial|negotiate) */
    public function bidAction(string $id, string $bidId, string $action)
    {
        $messages = ['withdraw' => 'Withdrawal recorded.', 'extend' => 'Bid validity extended.', 'evaluation' => 'Evaluation recorded.', 'financial' => 'Prices recorded.', 'negotiate' => 'Negotiated rate recorded.'];
        $this->handle('POST', function (array $actor) use ($id, $bidId, $action) {
            switch ($action) {
                case 'withdraw':
                    return $this->evaluation()->withdrawBid($actor, (int) $id, (int) $bidId, $this->body());
                case 'extend':
                    return $this->evaluation()->extendValidity($actor, (int) $id, (int) $bidId, $this->body());
                case 'evaluation':
                    return $this->evaluation()->saveEvaluation($actor, (int) $id, (int) $bidId, $this->body());
                case 'financial':
                    return $this->evaluation()->saveFinancial($actor, (int) $id, (int) $bidId, $this->body());
                default:
                    return $this->evaluation()->negotiate($actor, (int) $id, (int) $bidId, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** GET api/university/tenders/{id}/comparative-statement */
    public function comparative(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->evaluation()->comparative($actor, (int) $id), 'Comparative statement.', self::CONTEXT);
    }

    /** GET api/university/tenders/{id}/comparative-statement/pdf -> application/pdf */
    public function comparativePdf(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $file = $this->evaluation()->comparativePdf($actor, (int) $id);
            $this->sendFile($file['pdf'], $file['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** POST api/university/tenders/{id}/award (recommendation by the financial convener) */
    public function recommend(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->evaluation()->recommend($actor, (int) $id, $this->body()), 'Recommendation recorded.', self::CONTEXT);
    }

    /** POST api/university/tenders/{id}/award/submit */
    public function submitAward(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->evaluation()->submitAward($actor, (int) $id), 'Award sent for approval.', self::CONTEXT);
    }

    /** GET api/university/tenders/{id}/awards/{awardId}/letter -> application/pdf */
    public function letter(string $id, string $awardId)
    {
        $this->handle('GET', function (array $actor) use ($id, $awardId) {
            $file = $this->evaluation()->awardLetter($actor, (int) $id, (int) $awardId);
            $this->sendFile($file['pdf'], $file['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** POST api/university/tenders/{id}/awards/{awardId}/make-order {order_date?, delivery_date?, delivery_place?, payment_terms?, terms?} */
    public function makeOrder(string $id, string $awardId)
    {
        $this->handle('POST', fn (array $actor) => $this->evaluation()->makeOrder($actor, (int) $id, (int) $awardId, $this->body()), 'Purchase order drafted from the award.', self::CONTEXT);
    }

    /** GET api/university/proc-reports/tender-register?status=&year_id= */
    public function register()
    {
        $filters = ['status' => $this->input->get('status', true), 'year_id' => $this->input->get('year_id', true)];
        $this->handle('GET', fn (array $actor) => $this->tenders()->register($actor, $filters), 'Tender register.', self::CONTEXT);
    }

    private function tenders(): UniversityTenderService
    {
        if ($this->tenders === null) {
            $this->tenders = new UniversityTenderService($this->UniversityTenderModel, new UniversityScopeService($this->UniversityScopeModel), $this->workflow(), $this->voucherPoster(),
                $this->auditCallback(), null, null, FCPATH . 'secure/uniproc/', $this->renderer());
        }

        return $this->tenders;
    }

    private function evaluation(): UniversityTenderEvaluationService
    {
        if ($this->evaluation === null) {
            $scopes = new UniversityScopeService($this->UniversityScopeModel);
            $orders = new UniversityPurchaseOrderService($this->UniversityTenderModel, $scopes, $this->workflow(), $this->auditCallback(), null, null, FCPATH . 'secure/uniproc/', $this->renderer());
            $this->evaluation = new UniversityTenderEvaluationService($this->UniversityTenderModel, $scopes, $this->workflow(), $orders, $this->auditCallback(), null, null, $this->renderer());
        }

        return $this->evaluation;
    }

    private function workflow(): UniversityWorkflowService
    {
        return $this->workflow ??= $this->buildWorkflowService();
    }

    private function renderer()
    {
        if ($this->renderer === null) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $this->renderer = new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/uniproc')));
        }

        return $this->renderer;
    }
}
