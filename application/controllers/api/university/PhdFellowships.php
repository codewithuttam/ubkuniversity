<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityPhdFellowshipService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityPhdController.php';

/**
 * U8 fellowships (university-paid ones as M13 engagements), continuation certificates, contingency claims (M4 uni_phd_contingency) and examiner payments
 * (M4 uni_phd_examiner_pay), both posted on approval.
 * Routes: api/university/phd-fellowships*, phd-scholars/{id}/(fellowships|contingency), phd-continuations/{id}/certificate, phd-contingency*,
 * phd-theses/{id}/examiner-pays, phd-examiner-pays*.
 * Docs: docs/api/university-module/phd.md. Needs tenant migration 20261211_025.
 */
class PhdFellowships extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityPhdController;

    private const CONTEXT = 'university_phd_fellowships';
    private ?UniversityPhdFellowshipService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->loadPhd();
    }

    /** GET api/university/phd-fellowships?scholar_id=&status=&scheme_id=&level= */
    public function fellowships()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->fellowships($actor, $this->query(['scholar_id', 'status', 'scheme_id', 'level'])), 'Fellowships.', self::CONTEXT);
    }

    /** POST api/university/phd-scholars/{id}/fellowships */
    public function award(string $scholarId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->award($actor, (int) $scholarId, $this->body()), 'Fellowship awarded.', self::CONTEXT);
    }

    /** GET api/university/phd-fellowships/{id} */
    public function fellowship(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->fellowship($actor, (int) $id), 'Fellowship.', self::CONTEXT);
    }

    /** POST api/university/phd-fellowships/{id}/(upgrade|suspend|resume|end|engagement|continuations) */
    public function fellowshipAction(string $id, string $action)
    {
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'upgrade':
                    return $this->service()->upgrade($actor, (int) $id, $this->body());
                case 'suspend':
                    return $this->service()->suspend($actor, (int) $id, $this->body());
                case 'resume':
                    return $this->service()->resume($actor, (int) $id, $this->body());
                case 'end':
                    return $this->service()->endFellowship($actor, (int) $id, $this->body());
                case 'engagement':
                    return $this->service()->makeEngagement($actor, (int) $id);
                case 'continuations':
                    return $this->service()->confirmContinuation($actor, (int) $id, $this->body());
            }
            throw UniversityException::notFound('Unknown action.');
        }, 'Done.', self::CONTEXT);
    }

    /** GET api/university/phd-continuations/{id}/certificate -> application/pdf */
    public function continuationCertificate(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $f = $this->service()->continuationCertificate($actor, (int) $id, $this->UniversityPhdModel->branchName($actor['branch_id']));
            $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** GET api/university/phd-contingency?scholar_id=&status=&fellowship_id=&fin_year= */
    public function claims()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->claims($actor, $this->query(['scholar_id', 'status', 'fellowship_id', 'fin_year'])), 'Contingency claims.', self::CONTEXT);
    }

    /** POST api/university/phd-scholars/{id}/contingency */
    public function createClaim(string $scholarId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->createClaim($actor, (int) $scholarId, $this->body()), 'Claim drafted.', self::CONTEXT);
    }

    /** GET | PUT api/university/phd-contingency/{id} */
    public function claim(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateClaim($actor, (int) $id, $this->body()), 'Claim saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->claim($actor, (int) $id), 'Claim.', self::CONTEXT);
    }

    /** POST api/university/phd-contingency/{id}/(submit|forward|cancel|payment) */
    public function claimAction(string $id, string $action)
    {
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submitClaim($actor, (int) $id);
                case 'forward':
                    return $this->service()->forwardClaim($actor, (int) $id);
                case 'cancel':
                    return $this->service()->cancelClaim($actor, (int) $id);
                case 'payment':
                    return $this->service()->recordClaimPayment($actor, (int) $id, $this->body());
            }
            throw UniversityException::notFound('Unknown action.');
        }, 'Done.', self::CONTEXT);
    }

    /** GET api/university/phd-examiner-pays?thesis_id=&examiner_id=&status= */
    public function pays()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->pays($actor, $this->query(['thesis_id', 'examiner_id', 'status'])), 'Examiner payments.', self::CONTEXT);
    }

    /** POST api/university/phd-theses/{id}/examiner-pays */
    public function createPay(string $thesisId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->createPay($actor, (int) $thesisId, $this->body()), 'Examiner payment drafted.', self::CONTEXT);
    }

    /** GET api/university/phd-examiner-pays/{id} */
    public function pay(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->pay($actor, (int) $id), 'Examiner payment.', self::CONTEXT);
    }

    /** POST api/university/phd-examiner-pays/{id}/(submit|cancel|payment) */
    public function payAction(string $id, string $action)
    {
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submitPay($actor, (int) $id);
                case 'cancel':
                    return $this->service()->cancelPay($actor, (int) $id);
                case 'payment':
                    return $this->service()->recordPayPayment($actor, (int) $id, $this->body());
            }
            throw UniversityException::notFound('Unknown action.');
        }, 'Done.', self::CONTEXT);
    }

    private function service(): UniversityPhdFellowshipService
    {
        return $this->service ??= new UniversityPhdFellowshipService($this->UniversityPhdModel, $this->phdScopes(), $this->UniversityFinanceModel, $this->voucherPoster(),
            $this->auditCallback(), $this->buildWorkflowService(), null, null, $this->phdPdf());
    }
}
