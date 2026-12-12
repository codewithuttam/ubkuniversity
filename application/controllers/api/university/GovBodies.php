<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityGovController.php';

/**
 * M15 bodies: options, matter types, bodies and the standard-bodies template, dissolution, reconstitution and orders, seats with terms,
 * members on a date, powers. Routes: api/university/gov-options, gov-matter-types*, gov-bodies*, gov-seats*, gov-constitutions*.
 * Docs: docs/api/university-module/governance.md. Needs tenant migration 20261212_027.
 */
class GovBodies extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityGovController;

    private const CONTEXT = 'university_gov_bodies';

    public function __construct()
    {
        parent::__construct();
        $this->loadGov();
    }

    /** GET api/university/gov-options */
    public function options()
    {
        $this->handle('GET', fn (array $a) => $this->bodyService()->options($a), 'Options.', self::CONTEXT);
    }

    /** GET | POST api/university/gov-matter-types */
    public function matterTypes()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->bodyService()->saveMatterType($a, $this->body()), 'Matter type saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->bodyService()->matterTypes($a), 'Matter types.', self::CONTEXT);
    }

    /** PUT api/university/gov-matter-types/{id} */
    public function matterType(string $id)
    {
        $this->handle('PUT', fn (array $a) => $this->bodyService()->saveMatterType($a, ['id' => (int) $id] + $this->body()), 'Matter type saved.', self::CONTEXT);
    }

    /** GET | POST api/university/gov-bodies (?kind, status, unit_id, template_key, q) */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->bodyService()->saveBody($a, $this->body()), 'Body created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->bodyService()->bodies($a, $this->query(['kind', 'status', 'unit_id', 'template_key', 'q'])), 'Bodies.', self::CONTEXT);
    }

    /** GET | PUT api/university/gov-bodies/{id} */
    public function show(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $a) => $this->bodyService()->saveBody($a, ['id' => (int) $id] + $this->body()), 'Body saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->bodyService()->body($a, (int) $id), 'Body.', self::CONTEXT);
    }

    /** GET (what would be created) | POST {keys} api/university/gov-bodies/template */
    public function template()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->bodyService()->createFromTemplate($a, $this->body()), 'Bodies created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->bodyService()->template($a), 'Standard bodies.', self::CONTEXT);
    }

    /** POST api/university/gov-bodies/{id}/(dissolve|reconstitute) */
    public function bodyAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $a) => $action === 'dissolve' ? $this->bodyService()->dissolve($a, (int) $id, $this->body())
            : $this->bodyService()->reconstitute($a, (int) $id, $this->body()), 'Done.', self::CONTEXT);
    }

    /** GET (?date, all) | POST api/university/gov-bodies/{id}/seats */
    public function seats(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->bodyService()->addSeat($a, (int) $id, $this->body()), 'Seat added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->bodyService()->seats($a, (int) $id, $this->query(['date', 'all'])), 'Seats.', self::CONTEXT);
    }

    /** GET api/university/gov-bodies/{id}/members-on?date=YYYY-MM-DD */
    public function membersOn(string $id)
    {
        $this->handle('GET', function (array $a) use ($id) {
            $date = (string) ($this->input->get('date', true) ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                throw UniversityException::validation(['date' => 'Give the date (YYYY-MM-DD).']);
            }

            return $this->bodyService()->membersOn($a, (int) $id, $date);
        }, 'Members on the date.', self::CONTEXT);
    }

    /** GET | PUT {powers} api/university/gov-bodies/{id}/powers */
    public function powers(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $a) => $this->bodyService()->savePowers($a, (int) $id, $this->body()), 'Powers saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->bodyService()->powers($a, (int) $id), 'Powers.', self::CONTEXT);
    }

    /** PUT api/university/gov-seats/{id} */
    public function seat(string $id)
    {
        $this->handle('PUT', fn (array $a) => $this->bodyService()->updateSeat($a, (int) $id, $this->body()), 'Seat saved.', self::CONTEXT);
    }

    /** POST api/university/gov-seats/{id}/end {ended_on, end_reason, note?} */
    public function endSeat(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->bodyService()->endSeat($a, (int) $id, $this->body()), 'Seat ended.', self::CONTEXT);
    }

    /** GET (file) | POST (multipart: file) api/university/gov-constitutions/{id}/order */
    public function order(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->bodyService()->uploadOrder($a, (int) $id, $this->uploadedFile()), 'Order uploaded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', function (array $a) use ($id) {
            $f = $this->bodyService()->orderFile($a, (int) $id);
            $this->sendFile($f['content'], $f['name'], str_ends_with(strtolower($f['name']), '.pdf') ? 'application/pdf' : 'application/octet-stream');
        }, '', self::CONTEXT);
    }
}
