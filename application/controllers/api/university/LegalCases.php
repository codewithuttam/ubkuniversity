<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityLegalController.php';

/**
 * U13a case register (staff and administrator logins): list, register, details, update, dispose, appeal decision, withdraw / transfer, files,
 * summary PDF. Routes: api/university/legal-cases[/{id}[/(dispose|appeal-decision|close)|/files[/{fid}]|/summary]].
 * Docs: docs/api/university-module/legal-cases.md. Needs tenant migration 20261213_032.
 */
class LegalCases extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityLegalController;

    private const CONTEXT = 'university_legal_cases';

    public function __construct()
    {
        parent::__construct();
        $this->loadLegal();
    }

    /** GET (?status, court_id, subject, org_unit_id, nodal_staff_id, sensitive, q, contempt) | POST api/university/legal-cases */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->legalCaseService()->create($a, $this->body()), 'Legal case registered.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->legalCaseService()->list($a, $this->query(['status', 'court_id', 'subject', 'org_unit_id', 'nodal_staff_id', 'sensitive', 'q', 'contempt'])),
            'Legal cases.', self::CONTEXT);
    }

    /** GET | POST (update) api/university/legal-cases/{id} */
    public function show(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->legalCaseService()->update($a, (int) $id, $this->body()), 'Legal case updated.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->legalCaseService()->get($a, (int) $id), 'Legal case.', self::CONTEXT);
    }

    /** POST api/university/legal-cases/{id}/(dispose|appeal-decision|close) */
    public function action(string $id, string $action)
    {
        $this->handle('POST', function (array $a) use ($id, $action) {
            $s = $this->legalCaseService();
            switch ($action) {
                case 'dispose':
                    return $s->dispose($a, (int) $id, $this->body());
                case 'appeal-decision':
                    return $s->decideAppeal($a, (int) $id, $this->body());
                case 'close':
                    return $s->close($a, (int) $id, $this->body());
            }
            throw UniversityException::notFound('Unknown action.');
        }, 'Done.', self::CONTEXT);
    }

    /** POST (multipart: file, kind, title, order_id?, hearing_id?) api/university/legal-cases/{id}/files */
    public function upload(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->legalCaseService()->upload($a, (int) $id, $this->formOrBody(), $this->uploadedFile()), 'File uploaded.', self::CONTEXT);
    }

    /** GET (file) api/university/legal-cases/{id}/files/{fid} */
    public function file(string $id, string $fileId)
    {
        $this->handle('GET', function (array $a) use ($id, $fileId) {
            $f = $this->legalCaseService()->file($a, (int) $id, (int) $fileId);
            $this->sendFile($f['content'], $f['name'], $f['mime']);
        }, '', self::CONTEXT);
    }

    /** GET (PDF) api/university/legal-cases/{id}/summary */
    public function summary(string $id)
    {
        $this->handle('GET', function (array $a) use ($id) {
            $f = $this->legalCaseService(true)->summaryPdf($a, (int) $id);
            $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }
}
