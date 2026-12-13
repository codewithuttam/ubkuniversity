<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityLegalController.php';

/**
 * U13a reports (legal office) and "My legal work" (staff).
 * Routes: api/university/legal-reports/(pending|contingent-liability|fees), my-legal-work. Docs: docs/api/university-module/legal-cases.md.
 * Needs tenant migration 20261213_032.
 */
class LegalReports extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityLegalController;

    private const CONTEXT = 'university_legal_reports';

    public function __construct()
    {
        parent::__construct();
        $this->loadLegal();
    }

    /** GET api/university/legal-reports/{name} (?from, to for fees) */
    public function report(string $name)
    {
        $this->handle('GET', fn (array $a) => $this->legalReportService()->report($a, $name, $this->query(['from', 'to'])), 'Legal report.', self::CONTEXT);
    }

    /** GET api/university/my-legal-work */
    public function mine()
    {
        $this->handle('GET', fn (array $a) => $this->legalReportService()->myWork($a), 'My legal work.', self::CONTEXT);
    }
}
