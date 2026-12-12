<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityGovController.php';

/**
 * M15 "My committees" for staff logins: seats (ex officio resolved today), upcoming meetings, minutes open for comment, circulations to vote
 * on, items proposed and open actions. Route: api/university/my-committees. Docs: docs/api/university-module/governance.md.
 * Needs tenant migration 20261212_027.
 */
class GovSelf extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityGovController;

    private const CONTEXT = 'university_gov_self';

    public function __construct()
    {
        parent::__construct();
        $this->loadGov();
    }

    /** GET api/university/my-committees */
    public function index()
    {
        $this->handle('GET', fn (array $a) => $this->govReportService()->mine($a), 'My committees.', self::CONTEXT);
    }
}
