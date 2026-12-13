<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityLegalController.php';

/**
 * U13a setup (staff and administrator logins): options, legal settings, courts, advocate panel.
 * Routes: api/university/legal-options, legal-settings, legal-courts[/{id}], legal-advocates[/{id}]. Docs: docs/api/university-module/legal-cases.md.
 * Needs tenant migration 20261213_032.
 */
class LegalSetup extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityLegalController;

    private const CONTEXT = 'university_legal_setup';

    public function __construct()
    {
        parent::__construct();
        $this->loadLegal();
    }

    /** GET api/university/legal-options */
    public function options()
    {
        $this->handle('GET', fn (array $a) => $this->legalSetupService()->options($a), 'Legal options.', self::CONTEXT);
    }

    /** GET | POST api/university/legal-settings */
    public function settings()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->legalSetupService()->saveSettings($a, $this->body()), 'Legal settings saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->legalSetupService()->settings($a), 'Legal settings.', self::CONTEXT);
    }

    /** GET (?active, level) | POST api/university/legal-courts */
    public function courts()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->legalSetupService()->saveCourt($a, $this->body()), 'Court added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->legalSetupService()->courts($a, $this->query(['active', 'level'])), 'Courts.', self::CONTEXT);
    }

    /** POST api/university/legal-courts/{id} */
    public function court(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->legalSetupService()->saveCourt($a, $this->body(), (int) $id), 'Court saved.', self::CONTEXT);
    }

    /** GET (?active, q) | POST api/university/legal-advocates */
    public function advocates()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->legalSetupService()->saveAdvocate($a, $this->body()), 'Advocate added to the panel.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->legalSetupService()->advocates($a, $this->query(['active', 'q'])), 'Advocate panel.', self::CONTEXT);
    }

    /** POST api/university/legal-advocates/{id} */
    public function advocate(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->legalSetupService()->saveAdvocate($a, $this->body(), (int) $id), 'Advocate saved.', self::CONTEXT);
    }
}
