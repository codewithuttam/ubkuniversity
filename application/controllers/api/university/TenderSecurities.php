<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityTenderSecurityService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * EMD and performance security of university tenders (module M8c): record, receive (money posted through the
 * M5 adapter), return, forfeit, invoke, and the reports of guarantees expiring and securities held.
 * Routes: api/university/tender-securities*, tender-bank-accounts, proc-reports/(securities-expiring|emd-held).
 * Docs: docs/api/university-module/tenders.md. Purchase and finance offices. Needs tenant migrations 20261209_013 to 017.
 */
class TenderSecurities extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_tender_securities';
    private ?UniversityTenderSecurityService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityTenderModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/tender-securities?tender_id=&bid_id=&security_kind=&status= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createSecurity($actor, $this->body()), 'Security recorded.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['tender_id', 'bid_id', 'security_kind', 'status'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->securities($actor, $filters), 'Securities.', self::CONTEXT);
    }

    /** GET api/university/tender-securities/{id} */
    public function security(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->security($actor, (int) $id), 'Security.', self::CONTEXT);
    }

    /** POST api/university/tender-securities/{id}/(receive|return|forfeit|invoke) */
    public function action(string $id, string $action)
    {
        $messages = ['receive' => 'Security received.', 'return' => 'Security returned.', 'forfeit' => 'Security forfeited.', 'invoke' => 'Guarantee invoked.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'receive':
                    return $this->service()->receive($actor, (int) $id, $this->body());
                case 'return':
                    return $this->service()->returnSecurity($actor, (int) $id, $this->body());
                case 'forfeit':
                    return $this->service()->forfeit($actor, (int) $id, $this->body());
                default:
                    return $this->service()->invoke($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** GET api/university/tender-bank-accounts?date= */
    public function bankAccounts()
    {
        $filters = ['date' => $this->input->get('date', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->bankAccounts($actor, $filters), 'Receiving and refund accounts.', self::CONTEXT);
    }

    /** GET api/university/proc-reports/(securities-expiring|emd-held) — securities-expiring: ?days= */
    public function report(string $name)
    {
        $filters = ['days' => $this->input->get('days', true)];
        $this->handle('GET', fn (array $actor) => $name === 'securities-expiring' ? $this->service()->expiring($actor, $filters) : $this->service()->held($actor), 'Report.', self::CONTEXT);
    }

    private function service(): UniversityTenderSecurityService
    {
        if ($this->service === null) {
            $this->service = new UniversityTenderSecurityService($this->UniversityTenderModel, new UniversityScopeService($this->UniversityScopeModel), $this->voucherPoster(), $this->auditCallback());
        }

        return $this->service;
    }
}
