<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityGovController.php';

/**
 * M15 action taken: actions on resolutions with owners and due dates.
 * Routes: api/university/gov-actions*, gov-resolutions/{id}/actions. Docs: docs/api/university-module/governance.md. Needs tenant migration 20261212_027.
 */
class GovActions extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityGovController;

    private const CONTEXT = 'university_gov_actions';

    public function __construct()
    {
        parent::__construct();
        $this->loadGov();
    }

    /** GET api/university/gov-actions (?body_id, status, overdue, mine) */
    public function index()
    {
        $this->handle('GET', fn (array $a) => $this->actionService()->actions($a, $this->query(['body_id', 'status', 'overdue', 'mine'])), 'Actions.', self::CONTEXT);
    }

    /** POST api/university/gov-resolutions/{id}/actions */
    public function add(string $resolutionId)
    {
        $this->handle('POST', fn (array $a) => $this->actionService()->add($a, (int) $resolutionId, $this->body()), 'Action added.', self::CONTEXT);
    }

    /** PUT api/university/gov-actions/{id} */
    public function show(string $id)
    {
        $this->handle('PUT', fn (array $a) => $this->actionService()->update($a, (int) $id, $this->body()), 'Action saved.', self::CONTEXT);
    }

    /** POST api/university/gov-actions/{id}/(complete|drop) */
    public function actionStatus(string $id, string $action)
    {
        $this->handle('POST', fn (array $a) => $action === 'complete' ? $this->actionService()->complete($a, (int) $id, $this->body())
            : $this->actionService()->drop($a, (int) $id, $this->body()), 'Done.', self::CONTEXT);
    }
}
