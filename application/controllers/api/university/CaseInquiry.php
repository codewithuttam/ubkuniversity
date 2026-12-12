<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityCaseController.php';

/**
 * M18 inquiry (staff and administrator logins): panel, recusal, conflict declaration, notices, statements and notes, hearings, files, interim relief.
 * Routes: api/university/cases/{id}/(panel|recuse|conflict|notices|statements|hearings|files|interim)*. Docs: docs/api/university-module/cases.md.
 * Needs tenant migration 20261212_028.
 */
class CaseInquiry extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityCaseController;

    private const CONTEXT = 'university_case_inquiry';

    public function __construct()
    {
        parent::__construct();
        $this->loadCases();
    }

    /** POST api/university/cases/{id}/(panel|recuse|conflict|notices|statements|hearings|interim) */
    public function action(string $id, string $action)
    {
        $this->handle('POST', function (array $a) use ($id, $action) {
            $s = $this->inquiryService();
            switch ($action) {
                case 'panel':
                    return $s->setPanel($a, (int) $id, $this->body());
                case 'recuse':
                    return $s->recuse($a, (int) $id, $this->body());
                case 'conflict':
                    return $s->declareConflict($a, (int) $id, $this->body());
                case 'notices':
                    return $s->notice($a, (int) $id, $this->body());
                case 'statements':
                    return $s->statement($a, (int) $id, $this->body());
                case 'hearings':
                    return $s->hearing($a, (int) $id, $this->body());
                default:
                    return $s->requestInterim($a, (int) $id, $this->body());
            }
        }, 'Done.', self::CONTEXT);
    }

    /** POST (multipart: file, kind?, party_visible?, statement_id?) api/university/cases/{id}/files */
    public function upload(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->inquiryService()->upload($a, (int) $id, $this->formOrBody(), $this->uploadedFile()), 'File added.', self::CONTEXT);
    }

    /** GET (file) api/university/cases/{id}/files/{fileId} */
    public function file(string $id, string $fileId)
    {
        $this->handle('GET', function (array $a) use ($id, $fileId) {
            $f = $this->inquiryService()->download($a, (int) $id, (int) $fileId);
            $this->sendFile($f['content'], $f['name'], $f['mime']);
        }, '', self::CONTEXT);
    }

    /** POST api/university/cases/{id}/files/{fileId}/visibility {party_visible} */
    public function visibility(string $id, string $fileId)
    {
        $this->handle('POST', fn (array $a) => $this->inquiryService()->fileVisibility($a, (int) $id, (int) $fileId, $this->body()), 'Saved.', self::CONTEXT);
    }

    /** POST api/university/cases/{id}/interim/{interimId}/(recommend|decide) */
    public function interim(string $id, string $interimId, string $action)
    {
        $this->handle('POST', fn (array $a) => $action === 'recommend'
            ? $this->inquiryService()->recommendInterim($a, (int) $id, (int) $interimId, $this->body())
            : $this->inquiryService()->decideInterim($a, (int) $id, (int) $interimId, $this->body()), 'Done.', self::CONTEXT);
    }
}
