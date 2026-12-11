<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityAwardController.php';

/**
 * U6 NAD-DigiLocker upload batches (manual provider: CSV + ZIP, uploaded, confirmed / failed per item) and reports.
 * Routes: api/university/nad-batches*, award-reports/{name}. Docs: docs/api/university-module/awards.md.
 */
class AwardReports extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityAwardController;

    private const CONTEXT = 'university_award_reports';

    public function __construct()
    {
        parent::__construct();
        $this->loadAwards();
    }

    /** GET | POST api/university/nad-batches */
    public function batches()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->reportService()->createBatch($a, $this->body()), 'NAD batch created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->reportService()->batches($a), 'NAD batches.', self::CONTEXT);
    }

    /** GET api/university/nad-batches/{id} */
    public function batch(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->reportService()->batch($a, (int) $id), 'NAD batch.', self::CONTEXT);
    }

    /** GET api/university/nad-batches/{id}/(csv|zip) */
    public function export(string $id, string $what)
    {
        @set_time_limit(300);
        $this->handle('GET', function (array $a) use ($id, $what) {
            if ($what === 'csv') {
                $f = $this->reportService()->csv($a, (int) $id);
                $this->sendFile($f['csv'], $f['filename'], 'text/csv');
            }
            $f = $this->reportService()->zip($a, (int) $id);
            $this->sendFile($f['zip'], $f['filename'], 'application/zip');
        }, '', self::CONTEXT);
    }

    /** POST api/university/nad-batches/{id}/(uploaded|outcome) */
    public function action(string $id, string $action)
    {
        $this->handle('POST', fn (array $a) => $action === 'uploaded' ? $this->reportService()->markUploaded($a, (int) $id, $this->body())
            : $this->reportService()->itemOutcome($a, (int) $id, $this->body()), 'Done.', self::CONTEXT);
    }

    /** GET api/university/award-reports/{name}?from&to&convocation_id&programme_id */
    public function report(string $name)
    {
        $this->handle('GET', fn (array $a) => $this->reportService()->report($a, $name, $this->query(['from', 'to', 'convocation_id', 'programme_id'])), 'Report.', self::CONTEXT);
    }
}
