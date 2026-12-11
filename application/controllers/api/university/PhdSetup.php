<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityPhdSetupService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityPhdController.php';

/**
 * U8 setup: settings, setup check, options, supervisors and vacancies, DRCs, fellowship schemes, examiner register.
 * Routes: api/university/phd-settings, phd-setup-check, phd-options, phd-supervisors*, phd-vacancies, phd-drcs*, phd-fellowship-schemes*, phd-examiners*.
 * Docs: docs/api/university-module/phd.md. Needs tenant migration 20261211_025.
 */
class PhdSetup extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityPhdController;

    private const CONTEXT = 'university_phd_setup';
    private ?UniversityPhdSetupService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->loadPhd();
    }

    /** GET | PUT api/university/phd-settings */
    public function settings()
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveSettings($actor, $this->body()), 'PhD settings saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->settings($actor), 'PhD settings.', self::CONTEXT);
    }

    /** GET api/university/phd-setup-check */
    public function setupCheck()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->setupCheck($actor), 'PhD setup check.', self::CONTEXT);
    }

    /** GET api/university/phd-options */
    public function options()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->options($actor), 'PhD options.', self::CONTEXT);
    }

    /** GET | POST api/university/phd-supervisors?status=&kind=&org_unit_id=&q= */
    public function supervisors()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createSupervisor($actor, $this->body()), 'Supervisor recognised.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->supervisors($actor, $this->query(['status', 'kind', 'org_unit_id', 'q'])), 'Supervisors.', self::CONTEXT);
    }

    /** GET | PUT api/university/phd-supervisors/{id} */
    public function supervisor(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateSupervisor($actor, (int) $id, $this->body()), 'Supervisor saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->supervisor($actor, (int) $id), 'Supervisor.', self::CONTEXT);
    }

    /** POST api/university/phd-supervisors/{id}/status {active, reason?} */
    public function supervisorStatus(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->setSupervisorStatus($actor, (int) $id, $this->body()), 'Supervisor status saved.', self::CONTEXT);
    }

    /** GET api/university/phd-vacancies?org_unit_id=&format=pdf */
    public function vacancies()
    {
        if ($this->input->get('format', true) === 'pdf') {
            $this->handle('GET', function (array $actor) {
                $f = $this->service()->vacanciesPdf($actor, $this->query(['org_unit_id']), $this->UniversityPhdModel->branchName($actor['branch_id']));
                $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
            }, '', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->vacancies($actor, $this->query(['org_unit_id'])), 'Supervisor-wise vacancies.', self::CONTEXT);
    }

    /** GET | POST api/university/phd-drcs?status=&org_unit_id= */
    public function drcs()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createDrc($actor, $this->body()), 'DRC constituted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->drcs($actor, $this->query(['status', 'org_unit_id'])), 'DRCs.', self::CONTEXT);
    }

    /** GET | PUT api/university/phd-drcs/{id} */
    public function drc(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateDrc($actor, (int) $id, $this->body()), 'DRC saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->drc($actor, (int) $id), 'DRC.', self::CONTEXT);
    }

    /** POST api/university/phd-drcs/{id}/dissolve {dissolved_on?} */
    public function dissolve(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->dissolveDrc($actor, (int) $id, $this->body()), 'DRC dissolved.', self::CONTEXT);
    }

    /** GET | POST api/university/phd-fellowship-schemes?payer=&status= */
    public function schemes()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveScheme($actor, $this->body()), 'Fellowship scheme saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->schemes($actor, $this->query(['payer', 'status'])), 'Fellowship schemes.', self::CONTEXT);
    }

    /** PUT api/university/phd-fellowship-schemes/{id} */
    public function scheme(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveScheme($actor, $this->body(), (int) $id), 'Fellowship scheme saved.', self::CONTEXT);
    }

    /** POST api/university/phd-fellowship-schemes/{id}/rates */
    public function rate(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->addSchemeRate($actor, (int) $id, $this->body()), 'Rate added.', self::CONTEXT);
    }

    /** GET | POST api/university/phd-examiners?status=&q= (PhD cell) */
    public function examiners()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveExaminer($actor, $this->body()), 'Examiner saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->examiners($actor, $this->query(['status', 'q'])), 'Examiners.', self::CONTEXT);
    }

    /** GET | PUT api/university/phd-examiners/{id} */
    public function examiner(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveExaminer($actor, $this->body(), (int) $id), 'Examiner saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->examiner($actor, (int) $id), 'Examiner.', self::CONTEXT);
    }

    private function service(): UniversityPhdSetupService
    {
        return $this->service ??= new UniversityPhdSetupService($this->UniversityPhdModel, $this->phdScopes(), $this->auditCallback(), null, null, $this->phdPdf());
    }
}
