<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityRecruitmentSetupService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * U11b setup: settings, setup check, reservation categories, sanctioned posts, roster registers, eligibility criteria and screening schemes.
 * Routes: api/university/rec-settings, rec-setup-check, rec-options, rec-categories*, sanctioned-posts*, rec-rosters*, rec-criteria-sets*, rec-screening-schemes*.
 * Docs: docs/api/university-module/recruitment.md. Needs tenant migration 20261210_023.
 */
class RecruitmentSetup extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_recruitment_setup';
    private ?UniversityRecruitmentSetupService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityRecruitmentModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET | PUT api/university/rec-settings */
    public function settings()
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveSettings($actor, $this->body()), 'Recruitment settings saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->settings($actor), 'Recruitment settings.', self::CONTEXT);
    }

    /** GET api/university/rec-setup-check */
    public function check()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->setupCheck($actor), 'Recruitment setup check.', self::CONTEXT);
    }

    /** GET api/university/rec-options */
    public function options()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->options($actor), 'Recruitment options.', self::CONTEXT);
    }

    /** GET | POST api/university/rec-categories (POST with id updates) */
    public function categories()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveCategory($actor, $this->body()), 'Category saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->categories($actor), 'Reservation categories.', self::CONTEXT);
    }

    /** POST api/university/rec-categories/sample */
    public function sampleCategories()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->sampleCategories($actor), 'Sample categories added.', self::CONTEXT);
    }

    /** GET api/university/sanctioned-posts?org_unit_id=&designation_id=&status= | POST */
    public function posts()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createPost($actor, $this->body()), 'Sanctioned post entered.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->posts($actor, $this->query(['org_unit_id', 'designation_id', 'status'])), 'Sanctioned posts.', self::CONTEXT);
    }

    /** GET | PUT api/university/sanctioned-posts/{id} */
    public function post(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updatePost($actor, (int) $id, $this->body()), 'Sanctioned post changed.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->post($actor, (int) $id), 'Sanctioned post.', self::CONTEXT);
    }

    /** GET | POST api/university/rec-rosters */
    public function rosters()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createRoster($actor, $this->body()), 'Roster register made.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->rosters($actor), 'Roster registers.', self::CONTEXT);
    }

    /** GET api/university/rec-rosters/{id} */
    public function roster(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->roster($actor, (int) $id), 'Roster register.', self::CONTEXT);
    }

    /** PUT api/university/rec-rosters/{id}/points/{no} {category_id} */
    public function point(string $id, string $no)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->updatePoint($actor, (int) $id, (int) $no, $this->body()), 'Roster point changed.', self::CONTEXT);
    }

    /** POST api/university/rec-rosters/{id}/(start-opening|complete-opening|opening) */
    public function rosterAction(string $id, string $action)
    {
        $messages = ['start-opening' => 'Roster points fixed.', 'complete-opening' => 'Roster opening completed.', 'opening' => 'Opening entry saved.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'start-opening':
                    return $this->service()->startOpening($actor, (int) $id);
                case 'complete-opening':
                    return $this->service()->completeOpening($actor, (int) $id);
                default:
                    return $this->service()->openingEntry($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** POST api/university/rec-rosters/{id}/opening/{no}/delete */
    public function clearOpening(string $id, string $no)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->clearOpeningEntry($actor, (int) $id, (int) $no), 'Opening entry removed.', self::CONTEXT);
    }

    /** GET | POST api/university/rec-criteria-sets (POST with id updates) */
    public function criteria()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveCriteriaSet($actor, $this->body()), 'Criteria set saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->criteriaSets($actor), 'Eligibility criteria sets.', self::CONTEXT);
    }

    /** POST api/university/rec-criteria-sets/sample */
    public function sampleCriteria()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->sampleCriteria($actor), 'UGC 2018 sample criteria added.', self::CONTEXT);
    }

    /** GET | POST api/university/rec-screening-schemes (POST with id updates) */
    public function schemes()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveScheme($actor, $this->body()), 'Screening scheme saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->schemes($actor), 'Screening schemes.', self::CONTEXT);
    }

    /** POST api/university/rec-screening-schemes/sample */
    public function sampleScheme()
    {
        $this->handle('POST', fn (array $actor) => $this->service()->sampleScheme($actor), 'UGC 2018 sample scheme added.', self::CONTEXT);
    }

    private function verb(): string
    {
        return (string) $this->input->server('REQUEST_METHOD');
    }

    private function query(array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = $this->input->get($k, true);
        }

        return $out;
    }

    private function service(): UniversityRecruitmentSetupService
    {
        return $this->service ??= new UniversityRecruitmentSetupService($this->UniversityRecruitmentModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback());
    }
}
