<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityGovController.php';

/**
 * M15 circulation resolutions and emergency action awaiting ratification.
 * Routes: api/university/gov-circulations*, gov-emergency-actions*. Docs: docs/api/university-module/governance.md. Needs tenant migration 20261212_027.
 */
class GovCirculations extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityGovController;

    private const CONTEXT = 'university_gov_circulations';

    public function __construct()
    {
        parent::__construct();
        $this->loadGov();
    }

    /** GET (?body_id, status) | POST {item_id, closes_on, pass_rule?} api/university/gov-circulations */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->circulationService()->start($a, $this->body()), 'Circulated.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->circulationService()->circulations($a, $this->query(['body_id', 'status'])), 'Circulations.', self::CONTEXT);
    }

    /** GET api/university/gov-circulations/{id} */
    public function show(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->circulationService()->circulation($a, (int) $id), 'Circulation.', self::CONTEXT);
    }

    /** POST {vote, remark?, member_id?} api/university/gov-circulations/{id}/vote */
    public function vote(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->circulationService()->vote($a, (int) $id, $this->body()), 'Vote recorded.', self::CONTEXT);
    }

    /** POST api/university/gov-circulations/{id}/(close|withdraw) */
    public function circulationAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $a) => $action === 'close' ? $this->circulationService(true)->close($a, (int) $id)
            : $this->circulationService()->withdraw($a, (int) $id, $this->body()), 'Done.', self::CONTEXT);
    }

    /** GET (?body_id, status) | POST api/university/gov-emergency-actions */
    public function emergencies()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->circulationService()->recordEmergency($a, $this->body()), 'Emergency action recorded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->circulationService()->emergencies($a, $this->query(['body_id', 'status'])), 'Emergency actions.', self::CONTEXT);
    }

    /** POST {undo_note} api/university/gov-emergency-actions/{id}/undo */
    public function undo(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->circulationService()->recordUndo($a, (int) $id, $this->body()), 'Saved.', self::CONTEXT);
    }
}
