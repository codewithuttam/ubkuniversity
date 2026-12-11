<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Small plumbing shared by the U8 controllers (api/university/Phd*): verb,
 * query filters, the PDF renderer, the file root and the scope service.
 * Used together with UniversityApiTrait.
 */
trait UniversityPhdController
{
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

    /** Multipart form fields (uploads) or the JSON body. */
    private function formOrBody(): array
    {
        $post = $this->input->post(null, true);

        return is_array($post) && $post !== [] ? $post : $this->body();
    }

    private function phdPdf()
    {
        require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
        $this->config->load('certificates', true);
        $config = (array) $this->config->item('certificates');

        return new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/uniphd')));
    }

    private function phdRoot(): string
    {
        return FCPATH . 'secure/uniphd/';
    }

    private function phdScopes(): UniversityScopeService
    {
        return new UniversityScopeService($this->UniversityScopeModel);
    }

    private function loadPhd(): void
    {
        $this->load->model('UniversityPhdModel');
        $this->load->model('UniversityScopeModel');
        $this->load->model('UniversityFinanceModel');
        $this->load->library('ActivityLog');
    }
}
