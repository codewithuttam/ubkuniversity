<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityAwardController.php';

/**
 * U6 setup: settings and the live switch, setup check, options, logo / seal / signature images, no-dues sections, document number series.
 * Routes: api/university/award-settings*, award-options, clearance-sections*, document-series. Docs: docs/api/university-module/awards.md.
 * Needs tenant migration 20261211_026.
 */
class AwardSetup extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityAwardController;

    private const CONTEXT = 'university_award_setup';

    public function __construct()
    {
        parent::__construct();
        $this->loadAwards();
    }

    /** GET | PUT api/university/award-settings */
    public function settings()
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $a) => $this->setupService()->saveSettings($a, $this->body()), 'Settings saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->setupService()->settings($a), 'Settings.', self::CONTEXT);
    }

    /** GET api/university/award-settings/check */
    public function check()
    {
        $this->handle('GET', fn (array $a) => $this->setupService()->setupCheck($a), 'Setup check.', self::CONTEXT);
    }

    /** GET api/university/award-options */
    public function options()
    {
        $this->handle('GET', fn (array $a) => $this->setupService()->options($a), 'Options.', self::CONTEXT);
    }

    /** POST api/university/award-settings/images (multipart: target, kind?, index?, file) */
    public function images()
    {
        $this->handle('POST', fn (array $a) => $this->setupService()->uploadImage($a, $this->formOrBody(), $this->uploadedFile()), 'Image saved.', self::CONTEXT);
    }

    /** GET | POST api/university/clearance-sections */
    public function sections()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->setupService()->saveSection($a, $this->body()), 'Section saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->setupService()->sections($a), 'Clearance sections.', self::CONTEXT);
    }

    /** PUT api/university/clearance-sections/{id} */
    public function section(string $id)
    {
        $this->handle('PUT', fn (array $a) => $this->setupService()->saveSection($a, ['id' => (int) $id] + $this->body()), 'Section saved.', self::CONTEXT);
    }

    /** GET | PUT api/university/document-series */
    public function series()
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $a) => $this->setupService()->saveSeries($a, $this->body()), 'Number pattern saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->setupService()->series($a), 'Document number patterns.', self::CONTEXT);
    }
}
