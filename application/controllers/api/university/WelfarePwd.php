<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityWelfareController.php';

/**
 * U12b PwD register (welfare office): records, certificate, verify / reject, accommodations; the accommodations list for an exam session (office or
 * coe); the PwD report. Routes: api/university/pwd-*. Docs: docs/api/university-module/welfare-support.md. Needs tenant migration 20261212_030.
 */
class WelfarePwd extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityWelfareController;

    private const CONTEXT = 'university_welfare_pwd';

    public function __construct()
    {
        parent::__construct();
        $this->loadWelfare();
    }

    /** GET (?status, disability_type) | POST api/university/pwd-profiles */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->pwdService()->save($a, $this->body()), 'PwD record saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->pwdService()->list($a, $this->query(['status', 'disability_type'])), 'PwD register.', self::CONTEXT);
    }

    /** GET api/university/pwd-profiles/{id} */
    public function show(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->pwdService()->get($a, (int) $id), 'PwD record.', self::CONTEXT);
    }

    /** GET (file) | POST (multipart: file) api/university/pwd-profiles/{id}/file */
    public function file(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->pwdService()->upload($a, (int) $id, $this->uploadedFile()), 'Certificate uploaded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', function (array $a) use ($id) {
            $f = $this->pwdService()->file($a, (int) $id);
            $this->sendFile($f['content'], $f['name'], $f['mime']);
        }, '', self::CONTEXT);
    }

    /** POST api/university/pwd-profiles/{id}/(verify|reject) */
    public function decide(string $id, string $action)
    {
        $this->handle('POST', fn (array $a) => $this->pwdService()->decide($a, (int) $id, $action, $this->body()), 'Done.', self::CONTEXT);
    }

    /** POST api/university/pwd-profiles/{id}/accommodations */
    public function accommodation(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->pwdService()->addAccommodation($a, (int) $id, $this->body()), 'Accommodation approved.', self::CONTEXT);
    }

    /** POST api/university/pwd-accommodations/{id}/withdraw {reason} */
    public function withdraw(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->pwdService()->withdrawAccommodation($a, (int) $id, $this->body()), 'Accommodation withdrawn.', self::CONTEXT);
    }

    /** GET api/university/pwd-accommodations (session_id) */
    public function forSession()
    {
        $this->handle('GET', fn (array $a) => $this->pwdService()->forSession($a, $this->query(['session_id'])), 'Accommodations for the exam session.', self::CONTEXT);
    }

    /** GET api/university/pwd-report */
    public function report()
    {
        $this->handle('GET', fn (array $a) => $this->pwdService()->report($a), 'PwD report.', self::CONTEXT);
    }
}
