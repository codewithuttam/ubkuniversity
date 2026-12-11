<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityPhdProgressService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityPhdController.php';

/**
 * U8 research proposal (M4 uni_phd_proposal), progress reports, requests (M4 uni_phd_request) and the pre-submission seminar (staff logins).
 * Routes: api/university/phd-proposals*, phd-progress*, phd-requests*, phd-scholars/{id}/(proposals|progress|requests|seminars).
 * Docs: docs/api/university-module/phd.md. Needs tenant migration 20261211_025.
 */
class PhdProgress extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityPhdController;

    private const CONTEXT = 'university_phd_progress';
    private const KINDS = ['proposals' => ['proposals', 'proposal', 'createProposal', 'updateProposal', ['status']],
        'progress' => ['progressReports', 'progressReport', 'createProgress', 'updateProgress', ['status', 'rating']],
        'requests' => ['requests', 'request', 'createRequest', 'updateRequest', ['status', 'kind']]];
    private const ACTIONS = ['proposals' => ['submit' => 'submitProposal', 'forward' => 'forwardProposal', 'withdraw' => 'withdrawProposal'],
        'progress' => ['submit' => 'submitProgress', 'review' => 'reviewProgress', 'rate' => 'rateProgress'],
        'requests' => ['submit' => 'submitRequest', 'forward' => 'forwardRequest', 'cancel' => 'cancelRequest']];
    private ?UniversityPhdProgressService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->loadPhd();
    }

    /** GET api/university/phd-(proposals|progress|requests)?scholar_id=&status=... */
    public function index(string $kind)
    {
        [$list, , , , $filters] = self::KINDS[$kind];
        $this->handle('GET', fn (array $actor) => $this->service()->$list($actor, $this->query(array_merge(['scholar_id'], $filters))), 'List.', self::CONTEXT);
    }

    /** POST api/university/phd-scholars/{id}/(proposals|progress|requests) */
    public function create(string $scholarId, string $kind)
    {
        $method = self::KINDS[$kind][2];
        $this->handle('POST', fn (array $actor) => $this->service()->$method($actor, (int) $scholarId, $this->body()), 'Drafted.', self::CONTEXT);
    }

    /** GET | PUT api/university/phd-(proposals|progress|requests)/{id} */
    public function item(string $kind, string $id)
    {
        [, $get, , $put] = self::KINDS[$kind];
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->$put($actor, (int) $id, $this->body()), 'Saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->$get($actor, (int) $id), 'Record.', self::CONTEXT);
    }

    /** POST api/university/phd-(proposals|progress|requests)/{id}/{action} */
    public function action(string $kind, string $id, string $action)
    {
        $method = self::ACTIONS[$kind][$action] ?? null;
        $this->handle('POST', function (array $actor) use ($method, $id) {
            if ($method === null) {
                throw UniversityException::notFound('Unknown action.');
            }
            $takesBody = in_array($method, ['forwardProposal', 'reviewProgress', 'rateProgress'], true);

            return $takesBody ? $this->service()->$method($actor, (int) $id, $this->body()) : $this->service()->$method($actor, (int) $id);
        }, 'Done.', self::CONTEXT);
    }

    /** GET | POST api/university/phd-scholars/{id}/seminars */
    public function seminars(string $scholarId)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->recordSeminar($actor, (int) $scholarId, $this->body()), 'Seminar recorded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->seminars($actor, (int) $scholarId), 'Seminars.', self::CONTEXT);
    }

    private function service(): UniversityPhdProgressService
    {
        return $this->service ??= new UniversityPhdProgressService($this->UniversityPhdModel, $this->phdScopes(), $this->auditCallback(), $this->buildWorkflowService());
    }
}
