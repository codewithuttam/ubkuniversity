<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityLegalController.php';

/**
 * U13a advocates on cases and fees (legal office): engage / release advocates, fee entries, link a fee to the M9 bill that pays it.
 * Routes: api/university/legal-cases/{id}/(engagements|fees), legal-engagements/{id}/end, legal-fees/{id}/(bill|delete).
 * Docs: docs/api/university-module/legal-cases.md. Needs tenant migration 20261213_032.
 */
class LegalFees extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityLegalController;

    private const CONTEXT = 'university_legal_fees';

    public function __construct()
    {
        parent::__construct();
        $this->loadLegal();
    }

    /** POST api/university/legal-cases/{id}/(engagements|fees) */
    public function add(string $id, string $what)
    {
        $this->handle('POST', function (array $a) use ($id, $what) {
            $s = $this->legalFeeService();

            return $what === 'engagements' ? $s->engage($a, (int) $id, $this->body()) : $s->addFee($a, (int) $id, $this->body());
        }, 'Saved.', self::CONTEXT);
    }

    /** POST api/university/legal-engagements/{id}/end */
    public function end(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->legalFeeService()->endEngagement($a, (int) $id, $this->body()), 'Engagement ended.', self::CONTEXT);
    }

    /** POST api/university/legal-fees/{id}/(bill|delete) */
    public function fee(string $id, string $action)
    {
        $this->handle('POST', function (array $a) use ($id, $action) {
            $s = $this->legalFeeService();

            return $action === 'bill' ? $s->linkBill($a, (int) $id, $this->body()) : $s->deleteFee($a, (int) $id);
        }, 'Saved.', self::CONTEXT);
    }
}
