<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityPhdScholarService.php';
require_once APPPATH . 'libraries/university/UniversityPhdSetupService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityPhdController.php';

/**
 * U8 scholars: registration, record and history, supervisors (M4 uni_phd_supervision), RAC, coursework, flags, DRC / RAC meetings, documents, my-scholars.
 * Routes: api/university/phd-scholars*, phd-supervisions*, phd-meetings*, phd-documents/{id}, my-scholars.
 * Docs: docs/api/university-module/phd.md. Needs tenant migration 20261211_025.
 */
class PhdScholars extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityPhdController;

    private const CONTEXT = 'university_phd_scholars';
    private ?UniversityPhdScholarService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->loadPhd();
    }

    /** GET api/university/phd-scholars/not-registered */
    public function notRegistered()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->notRegistered($actor), 'PhD students without a scholar record.', self::CONTEXT);
    }

    /** GET | POST api/university/phd-scholars?stage=&org_unit_id=&mode=&route=&flagged=&q=&supervisor_id= */
    public function scholars()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->register($actor, $this->body()), 'Scholar registered.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->scholars($actor, $this->query(['stage', 'org_unit_id', 'mode', 'route', 'flagged', 'q', 'supervisor_id'])), 'Scholars.', self::CONTEXT);
    }

    /** GET | PUT api/university/phd-scholars/{id} */
    public function scholar(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateScholar($actor, (int) $id, $this->body()), 'Scholar saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->scholar($actor, (int) $id), 'Scholar.', self::CONTEXT);
    }

    /** GET api/university/phd-scholars/{id}/events */
    public function events(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->events($actor, (int) $id), 'Scholar history.', self::CONTEXT);
    }

    /** POST api/university/phd-scholars/{id}/supervisions */
    public function proposeSupervision(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->proposeSupervision($actor, (int) $id, $this->body()), 'Supervision drafted.', self::CONTEXT);
    }

    /** GET api/university/phd-supervisions?scholar_id=&supervisor_id=&status=&role= */
    public function supervisions()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->supervisions($actor, $this->query(['scholar_id', 'supervisor_id', 'status', 'role'])), 'Supervisions.', self::CONTEXT);
    }

    /** POST api/university/phd-supervisions/{id}/(submit|end) */
    public function supervisionAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'submit' ? $this->service()->submitSupervision($actor, (int) $id)
            : $this->service()->endSupervision($actor, (int) $id, $this->body()), $action === 'submit' ? 'Supervision sent for approval.' : 'Supervision ended.', self::CONTEXT);
    }

    /** PUT api/university/phd-scholars/{id}/rac */
    public function rac(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->setRac($actor, (int) $id, $this->body()), 'RAC saved.', self::CONTEXT);
    }

    /** POST api/university/phd-scholars/{id}/coursework {basis, note?, cleared_on?} */
    public function coursework(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->clearCoursework($actor, (int) $id, $this->body()), 'Coursework cleared.', self::CONTEXT);
    }

    /** POST api/university/phd-scholars/{id}/flag {flagged, reason?} */
    public function flag(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->flagScholar($actor, (int) $id, $this->body()), 'Flag saved.', self::CONTEXT);
    }

    /** POST api/university/phd-scholars/{id}/documents (multipart doc_kind, title?, file) */
    public function upload(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->uploadScholarDocument($actor, (int) $id, (array) $this->input->post(null, true), $this->uploadedFile()),
            'Document uploaded.', self::CONTEXT);
    }

    /** GET api/university/phd-documents/{id} -> the file */
    public function document(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $f = $this->service()->document($actor, (int) $id);
            $this->sendFile($f['content'], $f['name'], $f['mime']);
        }, '', self::CONTEXT);
    }

    /** GET | POST api/university/phd-meetings?body=&drc_id=&scholar_id= */
    public function meetings()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createMeeting($actor, $this->body()), 'Meeting recorded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->meetings($actor, $this->query(['body', 'drc_id', 'scholar_id'])), 'Meetings.', self::CONTEXT);
    }

    /** GET api/university/phd-meetings/{id} */
    public function meeting(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->meeting($actor, (int) $id), 'Meeting.', self::CONTEXT);
    }

    /** POST api/university/phd-meetings/{id}/documents (multipart) */
    public function meetingUpload(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->uploadMeetingDocument($actor, (int) $id, (array) $this->input->post(null, true), $this->uploadedFile()),
            'Document uploaded.', self::CONTEXT);
    }

    /** GET api/university/my-scholars */
    public function mine()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->myScholars($actor), 'My scholars.', self::CONTEXT);
    }

    private function service(): UniversityPhdScholarService
    {
        return $this->service ??= new UniversityPhdScholarService($this->UniversityPhdModel, $this->phdScopes(), $this->auditCallback(), $this->buildWorkflowService(), null, null, $this->phdRoot());
    }
}
