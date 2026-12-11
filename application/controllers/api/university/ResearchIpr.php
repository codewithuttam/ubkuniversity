<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityResearchIprService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M13 intellectual property: IPR register, inventors, status history and renewals (append-only), licences, royalty receipts.
 * Routes: api/university/rsh-iprs*, rsh-royalties/{id}/cancel. Docs: docs/api/university-module/research.md. Needs tenant migration 20261210_024.
 */
class ResearchIpr extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_research_ipr';
    private ?UniversityResearchIprService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityResearchModel');
        $this->load->model('UniversityFinanceModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/rsh-iprs?status=&kind=&org_unit_id=&renewal_within_days= | POST */
    public function iprs()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createIpr($actor, $this->body()), 'IPR recorded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->iprs($actor, $this->query(['status', 'kind', 'org_unit_id', 'renewal_within_days'])), 'IPR register.', self::CONTEXT);
    }

    /** GET | PUT api/university/rsh-iprs/{id} */
    public function ipr(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateIpr($actor, (int) $id, $this->body()), 'IPR saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->ipr($actor, (int) $id), 'IPR.', self::CONTEXT);
    }

    /** POST api/university/rsh-iprs/{id}/(events|licences|royalties|documents) — documents is multipart */
    public function action(string $id, string $action)
    {
        $messages = ['events' => 'IPR event recorded.', 'licences' => 'Licence saved.', 'royalties' => 'Royalty posted.', 'documents' => 'Document uploaded.'];
        $docInput = $action === 'documents' ? ['doc_kind' => $this->input->post('doc_kind', true) ?: 'other', 'title' => $this->input->post('title', true)] : [];
        $this->handle('POST', function (array $actor) use ($id, $action, $docInput) {
            switch ($action) {
                case 'events':
                    return $this->service()->addEvent($actor, (int) $id, $this->body());
                case 'licences':
                    return $this->service()->saveLicence($actor, (int) $id, $this->body());
                case 'royalties':
                    return $this->service()->recordRoyalty($actor, (int) $id, $this->body());
                default:
                    return $this->service()->uploadDocument($actor, (int) $id, $docInput, $this->uploadedFile());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** POST api/university/rsh-royalties/{id}/cancel */
    public function cancelRoyalty(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->cancelRoyalty($actor, (int) $id), 'Royalty receipt cancelled.', self::CONTEXT);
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

    private function service(): UniversityResearchIprService
    {
        return $this->service ??= new UniversityResearchIprService($this->UniversityResearchModel, new UniversityScopeService($this->UniversityScopeModel), $this->UniversityFinanceModel,
            $this->voucherPoster(), $this->auditCallback(), null, null, FCPATH . 'secure/unirsh/');
    }
}
