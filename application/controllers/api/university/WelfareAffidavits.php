<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityWelfareController.php';

/**
 * U12a anti-ragging affidavits (welfare office): list, enter for a student, upload a copy, verify / reject, compliance per academic year.
 * Routes: api/university/affidavits*, affidavit-compliance. Docs: docs/api/university-module/discipline.md. Needs tenant migration 20261212_029.
 */
class WelfareAffidavits extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityWelfareController;

    private const CONTEXT = 'university_welfare_affidavits';

    public function __construct()
    {
        parent::__construct();
        $this->loadWelfare();
    }

    /** GET (?academy_year_id, status, student_id) | POST api/university/affidavits */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->affidavitService()->save($a, $this->body()), 'Affidavit saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->affidavitService()->list($a, $this->query(['academy_year_id', 'status', 'student_id'])), 'Affidavits.', self::CONTEXT);
    }

    /** GET (file) | POST (multipart: file) api/university/affidavits/{id}/file */
    public function file(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->affidavitService()->upload($a, (int) $id, $this->uploadedFile()), 'Copy uploaded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', function (array $a) use ($id) {
            $f = $this->affidavitService()->file($a, (int) $id);
            $this->sendFile($f['content'], $f['name'], $f['mime']);
        }, '', self::CONTEXT);
    }

    /** POST api/university/affidavits/{id}/(verify|reject) */
    public function decide(string $id, string $action)
    {
        $this->handle('POST', fn (array $a) => $this->affidavitService()->decide($a, (int) $id, $action, $this->body()), 'Done.', self::CONTEXT);
    }

    /** GET api/university/affidavit-compliance (academy_year_id, ?programme_id, missing) */
    public function compliance()
    {
        $this->handle('GET', fn (array $a) => $this->affidavitService()->compliance($a, $this->query(['academy_year_id', 'programme_id', 'missing'])), 'Compliance.', self::CONTEXT);
    }
}
