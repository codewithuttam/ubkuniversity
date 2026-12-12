<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityWelfareController.php';

/**
 * U12b equal opportunity and welfare schemes: schemes (welfare office), beneficiaries (office or the scheme's cell), report.
 * Routes: api/university/welfare-schemes*, scheme-beneficiaries/{id}/delete, scheme-report. Docs: docs/api/university-module/welfare-support.md.
 * Needs tenant migration 20261212_030.
 */
class WelfareSchemes extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityWelfareController;

    private const CONTEXT = 'university_welfare_schemes';

    public function __construct()
    {
        parent::__construct();
        $this->loadWelfare();
    }

    /** GET | POST api/university/welfare-schemes */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->schemeService()->save($a, $this->body()), 'Scheme saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->schemeService()->list($a), 'Schemes.', self::CONTEXT);
    }

    /** POST api/university/welfare-schemes/{id} */
    public function update(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->schemeService()->save($a, $this->body(), (int) $id), 'Scheme saved.', self::CONTEXT);
    }

    /** GET (?from, to) | POST api/university/welfare-schemes/{id}/beneficiaries */
    public function beneficiaries(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->schemeService()->addBeneficiary($a, (int) $id, $this->body()), 'Beneficiary recorded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->schemeService()->beneficiaries($a, (int) $id, $this->query(['from', 'to'])), 'Beneficiaries.', self::CONTEXT);
    }

    /** POST api/university/scheme-beneficiaries/{id}/delete */
    public function deleteBeneficiary(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->schemeService()->deleteBeneficiary($a, (int) $id), 'Beneficiary removed.', self::CONTEXT);
    }

    /** GET api/university/scheme-report (?academy_year_id | from, to) */
    public function report()
    {
        $this->handle('GET', fn (array $a) => $this->schemeService()->report($a, $this->query(['academy_year_id', 'from', 'to'])), 'Scheme report.', self::CONTEXT);
    }
}
