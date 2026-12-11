<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityAwardController.php';

/**
 * U6 documents (transcript, consolidated marksheet, provisional, degree, migration) and document requests (transcripts, migration, absentia
 * degree, duplicates and corrections through M4 uni_document_request). The QR check is public (ExamVerify, token "<branch>-D...").
 * Routes: api/university/documents*, students/{id}/transcript, document-requests*. Docs: docs/api/university-module/awards.md.
 */
class AwardDocuments extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityAwardController;

    private const CONTEXT = 'university_award_documents';

    public function __construct()
    {
        parent::__construct();
        $this->loadAwards();
    }

    /** Shared with ExamVerify (public QR check). */
    public static function buildService($ci): UniversityAwardDocumentService
    {
        return self::buildDocumentService($ci);
    }

    /** GET api/university/documents?kind&status&student_academic_id&award_id | POST {kind, award_id | student_academic_id, paper_serial?, copies?} */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->documentService()->issue($a, $this->body()), 'Document issued.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->documentService()->documents($a, $this->query(['kind', 'status', 'student_academic_id', 'award_id'])), 'Documents.', self::CONTEXT);
    }

    /** GET api/university/documents/{id} */
    public function show(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->documentService()->document($a, (int) $id), 'Document.', self::CONTEXT);
    }

    /** POST api/university/documents/{id}/cancel {reason} */
    public function cancel(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->documentService()->cancel($a, (int) $id, $this->body()), 'Document cancelled.', self::CONTEXT);
    }

    /** POST api/university/documents/pdf {document_ids} -> application/pdf */
    public function pdf()
    {
        @set_time_limit(300);
        $this->handle('POST', function (array $a) {
            $f = $this->documentService()->pdf($a, $this->body());
            $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** GET api/university/students/{id}/transcript (preview, not issued) */
    public function transcript(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->documentService()->transcriptPreview($a, (int) $id), 'Transcript preview.', self::CONTEXT);
    }

    /** GET api/university/document-requests?kind&status&student_academic_id | POST {kind, student_academic_id, ...} */
    public function requests()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->documentService()->createRequest($a, $this->body()), 'Request created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->documentService()->requests($a, $this->query(['kind', 'status', 'student_academic_id'])), 'Requests.', self::CONTEXT);
    }

    /** GET api/university/document-requests/{id} */
    public function request(string $id)
    {
        $this->handle('GET', fn (array $a) => $this->documentService()->request($a, (int) $id), 'Request.', self::CONTEXT);
    }

    /** POST api/university/document-requests/{id}/files (multipart: file_kind, file) */
    public function addFile(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->documentService()->addFile($a, (int) $id, $this->formOrBody(), $this->uploadedFile()), 'File added.', self::CONTEXT);
    }

    /** GET api/university/document-requests/{id}/files/{fileId} */
    public function file(string $id, string $fileId)
    {
        $this->handle('GET', function (array $a) use ($id, $fileId) {
            $f = $this->documentService()->file($a, (int) $id, (int) $fileId);
            $this->sendFile($f['content'], $f['name'], $f['mime']);
        }, '', self::CONTEXT);
    }

    /** POST api/university/document-requests/{id}/(submit|issue|dispatch|cancel) */
    public function requestAction(string $id, string $action)
    {
        $this->handle('POST', function (array $a) use ($id, $action) {
            switch ($action) {
                case 'submit':
                    return $this->documentService(true)->submitRequest($a, (int) $id);
                case 'issue':
                    return $this->documentService()->issueRequest($a, (int) $id, $this->body());
                case 'dispatch':
                    return $this->documentService()->dispatch($a, (int) $id, $this->body());
                case 'cancel':
                    return $this->documentService()->cancelRequest($a, (int) $id, $this->body());
            }
            throw UniversityException::notFound('Unknown action.');
        }, 'Done.', self::CONTEXT);
    }
}
