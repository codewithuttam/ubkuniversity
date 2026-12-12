<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityCaseController.php';

/**
 * M18 cases (staff and administrator logins): register, filing by the office, detail (every opening logged), move, acknowledge, parties, deadline
 * extension, withdrawal decision, close, access log. What each person sees is decided in the service (M18-Q7).
 * Routes: api/university/cases*. Docs: docs/api/university-module/cases.md. Needs tenant migration 20261212_028.
 */
class Cases extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityCaseController;

    private const CONTEXT = 'university_cases';

    public function __construct()
    {
        parent::__construct();
        $this->loadCases();
    }

    /** GET (?type_id, body_id, status, open, overdue, from, to, q) | POST api/university/cases */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->caseService()->file($a, $this->body(), false), 'Case filed.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->caseService()->register($a, $this->query(['type_id', 'body_id', 'status', 'open', 'overdue', 'from', 'to', 'q'])),
            'Cases.', self::CONTEXT);
    }

    /** GET api/university/cases/{id} */
    public function show(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->caseService()->detail($a, (int) $id), 'Case.', self::CONTEXT);
    }

    /** POST api/university/cases/{id}/(move|acknowledge|parties|extend|withdrawal|close) */
    public function caseAction(string $id, string $action)
    {
        $this->handle('POST', function (array $a) use ($id, $action) {
            $s = $this->caseService();
            switch ($action) {
                case 'move':
                    return $s->move($a, (int) $id, $this->body());
                case 'acknowledge':
                    return $s->acknowledge($a, (int) $id, $this->body());
                case 'parties':
                    return $s->addParty($a, (int) $id, $this->body());
                case 'extend':
                    return $s->extend($a, (int) $id, $this->body());
                case 'withdrawal':
                    return $s->decideWithdrawal($a, (int) $id, $this->body());
                default:
                    return $s->close($a, (int) $id, $this->body());
            }
        }, 'Done.', self::CONTEXT);
    }

    /** GET api/university/cases/{id}/access-log */
    public function accessLog(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->caseService()->accessLog($a, (int) $id), 'Access log.', self::CONTEXT);
    }

    /** GET api/university/cases/panel — cases where I sit on the inquiry panel */
    public function panel()
    {
        $this->handle('GET', fn (array $a) => $this->caseService()->panelCases($a), 'My panel cases.', self::CONTEXT);
    }
}
