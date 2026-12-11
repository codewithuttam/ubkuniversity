<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityResearchGrantService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M13 proposals (M4 uni_rsh_proposal), sponsored projects, co-investigators, clearances, documents and revisions (M4 uni_rsh_revision).
 * Routes: api/university/rsh-proposals*, rsh-projects (list, detail, people, clearances, documents, revisions), rsh-revisions*, rsh-documents/{id}/download,
 * rsh-centres/{id}/documents, my-projects. Docs: docs/api/university-module/research.md. Needs tenant migration 20261210_024.
 */
class ResearchGrants extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_research_grants';
    private ?UniversityResearchGrantService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityResearchModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/rsh-proposals?status=&agency_id=&org_unit_id= | POST */
    public function proposals()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createProposal($actor, $this->body()), 'Proposal drafted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->proposals($actor, $this->query(['status', 'agency_id', 'org_unit_id'])), 'Proposals.', self::CONTEXT);
    }

    /** GET | PUT api/university/rsh-proposals/{id} */
    public function proposal(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateProposal($actor, (int) $id, $this->body()), 'Proposal saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->proposal($actor, (int) $id), 'Proposal.', self::CONTEXT);
    }

    /** POST api/university/rsh-proposals/{id}/(submit|result) */
    public function proposalAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'submit' ? $this->service()->submitProposal($actor, (int) $id)
            : $this->service()->proposalResult($actor, (int) $id, $this->body()), $action === 'submit' ? 'Proposal sent for approval.' : 'Result recorded.', self::CONTEXT);
    }

    /** GET api/university/rsh-proposals/{id}/letter -> application/pdf */
    public function letter(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $f = $this->service()->forwardingLetter($actor, (int) $id, $this->UniversityResearchModel->branchName($actor['branch_id']));
            $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** POST api/university/rsh-(proposals|projects|centres)/{id}/documents (multipart: file, doc_kind?, title?) */
    public function documents(string $owner, string $id)
    {
        $input = ['doc_kind' => $this->input->post('doc_kind', true) ?: 'other', 'title' => $this->input->post('title', true)];
        $kind = ['proposals' => 'proposal', 'projects' => 'project', 'centres' => 'centre'][$owner] ?? 'project';
        $this->handle('POST', fn (array $actor) => $this->service()->uploadDocument($actor, $kind, (int) $id, $input, $this->uploadedFile()), 'Document uploaded.', self::CONTEXT);
    }

    /** GET api/university/rsh-documents/{id}/download */
    public function download(string $id)
    {
        $this->handle('GET', function (array $actor) use ($id) {
            $f = $this->service()->downloadDocument($actor, (int) $id);
            $this->sendFile($f['content'], $f['name'], $f['mime']);
        }, '', self::CONTEXT);
    }

    /** GET api/university/rsh-projects?status=&agency_id=&org_unit_id=&project_type=&q= | POST (register, or adopt an M5 project with fin_project_id) */
    public function projects()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->registerProject($actor, $this->body()), 'Project registered.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->projects($actor, $this->query(['status', 'agency_id', 'org_unit_id', 'project_type', 'q'])), 'Projects.', self::CONTEXT);
    }

    /** GET | PUT api/university/rsh-projects/{id} */
    public function project(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateProject($actor, (int) $id, $this->body()), 'Project saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->project($actor, (int) $id), 'Project.', self::CONTEXT);
    }

    /** POST api/university/rsh-projects/{id}/(people|clearances|revisions) */
    public function projectAction(string $id, string $action)
    {
        $messages = ['people' => 'Investigators saved.', 'clearances' => 'Clearance recorded.', 'revisions' => 'Revision drafted.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'people':
                    return $this->service()->savePerson($actor, (int) $id, $this->body());
                case 'clearances':
                    return $this->service()->addClearance($actor, (int) $id, $this->body());
                default:
                    return $this->service()->createRevision($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** GET api/university/my-projects */
    public function mine()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->myProjects($actor), 'My projects.', self::CONTEXT);
    }

    /** GET api/university/rsh-revisions/{id} */
    public function revision(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->revision($actor, (int) $id), 'Revision.', self::CONTEXT);
    }

    /** POST api/university/rsh-revisions/{id}/(submit|cancel) */
    public function revisionAction(string $id, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'submit' ? $this->service()->submitRevision($actor, (int) $id) : $this->service()->cancelRevision($actor, (int) $id),
            $action === 'submit' ? 'Revision sent for approval.' : 'Revision cancelled.', self::CONTEXT);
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

    private function service(): UniversityResearchGrantService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
            $this->config->load('certificates', true);
            $config = (array) $this->config->item('certificates');
            $pdf = new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/unirsh')));
            $this->service = new UniversityResearchGrantService($this->UniversityResearchModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(),
                $this->buildWorkflowService(), null, null, FCPATH . 'secure/unirsh/', $pdf);
        }

        return $this->service;
    }
}
