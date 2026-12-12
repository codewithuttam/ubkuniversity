<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityGovController.php';

/**
 * M15 reports (governance office) and the resolution trail (everyone, without steps they may not see).
 * Routes: api/university/gov-reports/{name}, gov-trail. Docs: docs/api/university-module/governance.md. Needs tenant migration 20261212_027.
 */
class GovReports extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityGovController;

    private const CONTEXT = 'university_gov_reports';

    public function __construct()
    {
        parent::__construct();
        $this->loadGov();
    }

    /** GET api/university/gov-reports/(bodies|terms-ending|meetings|attendance|actions|compliance|pool|vacancies) (?body_id, from, to, year, days) */
    public function report(string $name)
    {
        $this->handle('GET', fn (array $a) => $this->govReportService()->report($a, $name, $this->query(['body_id', 'from', 'to', 'year', 'days'])), 'Report.', self::CONTEXT);
    }

    /** GET api/university/gov-trail (?item_id | document_type + document_id) */
    public function trail()
    {
        $this->handle('GET', fn (array $a) => $this->govReportService()->trail($a, $this->query(['item_id', 'document_type', 'document_id'])), 'Resolution trail.', self::CONTEXT);
    }
}
