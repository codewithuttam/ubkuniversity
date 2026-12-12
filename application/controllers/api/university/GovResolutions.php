<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityGovController.php';

/**
 * M15 resolutions and minutes: decisions per item, proceedings, chair's approval (resolutions in force, follow-ups, M4 tasks acted on),
 * circulation for comments, comments, signed copy, minutes and certified extract PDFs, resolution register.
 * Routes: api/university/gov-items/{id}/decision, gov-meetings/{id}/proceedings, gov-meetings/{id}/minutes*, gov-resolutions*.
 * Docs: docs/api/university-module/governance.md. Needs tenant migration 20261212_027.
 */
class GovResolutions extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityGovController;

    private const CONTEXT = 'university_gov_resolutions';

    public function __construct()
    {
        parent::__construct();
        $this->loadGov();
    }

    /** PUT api/university/gov-items/{id}/decision */
    public function decision(string $id)
    {
        $this->handle('PUT', fn (array $a) => $this->resolutionService()->record($a, (int) $id, $this->body()), 'Decision recorded.', self::CONTEXT);
    }

    /** PUT {proceedings} api/university/gov-meetings/{id}/proceedings */
    public function proceedings(string $id)
    {
        $this->handle('PUT', fn (array $a) => $this->resolutionService()->saveProceedings($a, (int) $id, $this->body()), 'Saved.', self::CONTEXT);
    }

    /** POST api/university/gov-meetings/{id}/minutes/(approve|circulate) */
    public function minutes(string $id, string $action)
    {
        $this->handle('POST', fn (array $a) => $action === 'approve' ? $this->resolutionService(true)->approveMinutes($a, (int) $id)
            : $this->resolutionService()->circulateMinutes($a, (int) $id), $action === 'approve' ? 'Minutes approved.' : 'Minutes circulated.', self::CONTEXT);
    }

    /** POST {comment, resolution_id?, member_id?} api/university/gov-meetings/{id}/minutes/comments */
    public function comments(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->resolutionService()->comment($a, (int) $id, $this->body()), 'Comment saved.', self::CONTEXT);
    }

    /** GET (file) | POST (multipart: file) api/university/gov-meetings/{id}/minutes/signed */
    public function signed(string $id)
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->resolutionService()->uploadSigned($a, (int) $id, $this->uploadedFile()), 'Signed copy uploaded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', function (array $a) use ($id) {
            $f = $this->resolutionService()->signedFile($a, (int) $id);
            $this->sendFile($f['content'], $f['name'], str_ends_with(strtolower($f['name']), '.pdf') ? 'application/pdf' : 'application/octet-stream');
        }, '', self::CONTEXT);
    }

    /** GET api/university/gov-meetings/{id}/minutes-pdf -> application/pdf */
    public function minutesPdf(string $id)
    {
        $this->handle('GET', function (array $a) use ($id) {
            $f = $this->resolutionService(false, true)->minutesPdf($a, (int) $id);
            $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** GET api/university/gov-resolutions (?body_id, matter_type_id, decision, status, from, to, q) */
    public function index()
    {
        $this->handle('GET', fn (array $a) => $this->resolutionService()->resolutions($a, $this->query(['body_id', 'matter_type_id', 'decision', 'status', 'from', 'to', 'q'])),
            'Resolutions.', self::CONTEXT);
    }

    /** GET api/university/gov-resolutions/{id} */
    public function show(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->resolutionService()->resolution($a, (int) $id), 'Resolution.', self::CONTEXT);
    }

    /** GET api/university/gov-resolutions/{id}/extract -> application/pdf (certified extract) */
    public function extract(string $id)
    {
        $this->handle('GET', function (array $a) use ($id) {
            $f = $this->resolutionService(false, true)->extractPdf($a, (int) $id);
            $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }
}
