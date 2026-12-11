<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityResearchOutputService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * M13 publications on the U11a output register: index IDs and citations, student authors, links, research-cell verification, CSV import.
 * Routes: api/university/rsh-outputs*, rsh-imports. Docs: docs/api/university-module/research.md. Needs tenant migration 20261210_024.
 */
class ResearchOutputs extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_research_outputs';
    private ?UniversityResearchOutputService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityResearchModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/rsh-outputs?status=&output_kind=&staff_id=&from=&to= */
    public function outputs()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->outputs($actor, $this->query(['status', 'output_kind', 'staff_id', 'from', 'to'])), 'Research outputs.', self::CONTEXT);
    }

    /** GET api/university/rsh-outputs/{id} */
    public function output(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->output($actor, (int) $id), 'Research output.', self::CONTEXT);
    }

    /** PUT api/university/rsh-outputs/{id}/ids */
    public function ids(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveIds($actor, (int) $id, $this->body()), 'Output IDs saved.', self::CONTEXT);
    }

    /** POST api/university/rsh-outputs/{id}/(students|links|verify) */
    public function action(string $id, string $action)
    {
        $messages = ['students' => 'Student author saved.', 'links' => 'Link saved.', 'verify' => 'Output verified / rejected.'];
        $this->handle('POST', function (array $actor) use ($id, $action) {
            switch ($action) {
                case 'students':
                    return $this->service()->studentAuthor($actor, (int) $id, $this->body());
                case 'links':
                    return $this->service()->link($actor, (int) $id, $this->body());
                default:
                    return $this->service()->verify($actor, (int) $id, $this->body());
            }
        }, $messages[$action] ?? 'Done.', self::CONTEXT);
    }

    /** POST api/university/rsh-outputs/import (multipart: file, source) */
    public function import()
    {
        $input = ['source' => $this->input->post('source', true) ?: 'generic'];
        $this->handle('POST', fn (array $actor) => $this->service()->import($actor, $input, $this->uploadedFile()), 'Publications imported.', self::CONTEXT);
    }

    /** GET api/university/rsh-imports */
    public function imports()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->imports($actor), 'Imports.', self::CONTEXT);
    }

    private function query(array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = $this->input->get($k, true);
        }

        return $out;
    }

    private function service(): UniversityResearchOutputService
    {
        return $this->service ??= new UniversityResearchOutputService($this->UniversityResearchModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback());
    }
}
