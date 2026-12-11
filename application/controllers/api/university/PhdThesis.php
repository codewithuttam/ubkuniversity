<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityPhdThesisService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityPhdController.php';

/**
 * U8 plagiarism checks, thesis, examiner panel (M4 uni_phd_panel), reports, viva, award (M4 uni_phd_award), provisional certificate, Shodhganga.
 * Routes: api/university/phd-scholars/{id}/(plagiarism|theses), phd-theses*, phd-panel/{id}/report, phd-vivas/{id}, phd-awards*.
 * Docs: docs/api/university-module/phd.md. Needs tenant migration 20261211_025.
 */
class PhdThesis extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityPhdController;

    private const CONTEXT = 'university_phd_thesis';
    private ?UniversityPhdThesisService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->loadPhd();
    }

    /** GET | POST api/university/phd-scholars/{id}/plagiarism */
    public function plagiarism(string $scholarId)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->recordCheck($actor, (int) $scholarId, $this->body()), 'Plagiarism check recorded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->plagiarismChecks($actor, (int) $scholarId), 'Plagiarism checks.', self::CONTEXT);
    }

    /** POST api/university/phd-scholars/{id}/theses */
    public function submit(string $scholarId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->submitThesis($actor, (int) $scholarId, $this->body()), 'Thesis submitted.', self::CONTEXT);
    }

    /** GET api/university/phd-theses?scholar_id=&status=&panel_status= */
    public function theses()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->theses($actor, $this->query(['scholar_id', 'status', 'panel_status'])), 'Theses.', self::CONTEXT);
    }

    /** GET api/university/phd-theses/{id} */
    public function thesis(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->thesis($actor, (int) $id), 'Thesis.', self::CONTEXT);
    }

    /** POST api/university/phd-theses/{id}/(no-dues|accept|return|reject|viva|award|examiner-pays is elsewhere) */
    public function thesisAction(string $id, string $action)
    {
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'no-dues':
                    return $this->service()->recordNoDues($actor, (int) $id, $this->body());
                case 'accept':
                    return $this->service()->acceptThesis($actor, (int) $id);
                case 'return':
                    return $this->service()->returnThesis($actor, (int) $id, $this->body());
                case 'reject':
                    return $this->service()->rejectThesis($actor, (int) $id, $this->body());
                case 'viva':
                    return $this->service()->scheduleViva($actor, (int) $id, $this->body());
                case 'award':
                    return $this->service()->proposeAward($actor, (int) $id);
            }
            throw UniversityException::notFound('Unknown action.');
        }, 'Done.', self::CONTEXT);
    }

    /** GET | POST api/university/phd-theses/{id}/panel (GET: PhD cell; POST: suggest) */
    public function panel(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->suggestPanel($actor, (int) $id, $this->body()), 'Panel suggested.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->panel($actor, (int) $id), 'Panel.', self::CONTEXT);
    }

    /** POST api/university/phd-theses/{id}/panel/(submit|send|reserve) */
    public function panelAction(string $id, string $action)
    {
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->service()->submitPanel($actor, (int) $id, $this->body());
                case 'send':
                    return $this->service()->sendToExaminers($actor, (int) $id, $this->body());
                case 'reserve':
                    return $this->service()->addReserve($actor, (int) $id, $this->body());
            }
            throw UniversityException::notFound('Unknown action.');
        }, 'Done.', self::CONTEXT);
    }

    /** POST api/university/phd-panel/{id}/report (multipart received_on?, recommendation, file?) */
    public function report(string $panelId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->recordReport($actor, (int) $panelId, $this->formOrBody(), $this->uploadedFile()), 'Report recorded.', self::CONTEXT);
    }

    /** PUT api/university/phd-vivas/{id} */
    public function viva(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->updateViva($actor, (int) $id, $this->body()), 'Viva saved.', self::CONTEXT);
    }

    /** GET api/university/phd-awards?status=&from=&to=&shodhganga_pending= */
    public function awards()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->awards($actor, $this->query(['status', 'from', 'to', 'shodhganga_pending'])), 'Awards.', self::CONTEXT);
    }

    /** GET api/university/phd-awards/{id} */
    public function award(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->award($actor, (int) $id), 'Award.', self::CONTEXT);
    }

    /** GET api/university/phd-awards/{id}/certificate -> application/pdf */
    public function certificate(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $f = $this->service()->certificate($actor, (int) $id, $this->UniversityPhdModel->branchName($actor['branch_id']));
            $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** POST api/university/phd-awards/{id}/shodhganga {sent_on, handle?} */
    public function shodhganga(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->recordShodhganga($actor, (int) $id, $this->body()), 'Shodhganga deposit recorded.', self::CONTEXT);
    }

    private function service(): UniversityPhdThesisService
    {
        return $this->service ??= new UniversityPhdThesisService($this->UniversityPhdModel, $this->phdScopes(), $this->auditCallback(), $this->buildWorkflowService(), null, null,
            $this->phdRoot(), $this->phdPdf());
    }
}
