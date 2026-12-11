<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityAwardController.php';

/**
 * U6 student self-service (student login only; api_access: api/university/awardself => student). Always the token's student's own records:
 * awards, documents and clearances, name confirmation, document requests (with files), convocation registration, digital copies of
 * transcripts, provisional certificates and marksheets.
 * Routes: api/university/my-documents*. Docs: docs/api/university-module/awards.md. Needs tenant migration 20261211_026.
 */
class AwardSelf extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityAwardController;

    private const CONTEXT = 'university_award_self';

    public function __construct()
    {
        parent::__construct();
        $this->loadAwards();
    }

    /** GET api/university/my-documents */
    public function index()
    {
        $this->run('GET', fn (array $a) => $this->awardService()->myOverview($a), 'My degrees and documents.');
    }

    /** POST api/university/my-documents/awards/{id}/confirm-name */
    public function confirmName(string $id)
    {
        $this->run('POST', fn (array $a) => $this->awardService()->confirmName($a, (int) $id, []), 'Name confirmed.');
    }

    /** GET api/university/my-documents/convocations */
    public function convocations()
    {
        $this->run('GET', fn (array $a) => $this->convocationService()->myConvocations($a), 'Convocations.');
    }

    /** POST api/university/my-documents/convocations/{id}/register {award_id, mode, guests?, gown_size?} */
    public function register(string $id)
    {
        $this->run('POST', fn (array $a) => $this->convocationService()->register($a, (int) $id, $this->body()), 'Registered.');
    }

    /** POST api/university/my-documents/registrations/{id}/cancel {reason} */
    public function cancelRegistration(string $id)
    {
        $this->run('POST', fn (array $a) => $this->convocationService()->cancelRegistration($a, (int) $id, $this->body()), 'Registration cancelled.');
    }

    /** GET | POST api/university/my-documents/requests */
    public function requests()
    {
        if ($this->verb() === 'POST') {
            $this->run('POST', fn (array $a) => $this->documentService()->createRequest($a, $this->body()), 'Request created.');

            return;
        }
        $this->run('GET', fn (array $a) => $this->documentService()->requests($a, $this->query(['kind', 'status'])), 'My requests.');
    }

    /** GET api/university/my-documents/requests/{id} */
    public function request(string $id)
    {
        $this->run('GET', fn (array $a) => $this->documentService()->request($a, (int) $id), 'Request.');
    }

    /** POST api/university/my-documents/requests/{id}/files (multipart: file_kind, file) */
    public function addFile(string $id)
    {
        $this->run('POST', fn (array $a) => $this->documentService()->addFile($a, (int) $id, $this->formOrBody(), $this->uploadedFile()), 'File added.');
    }

    /** POST api/university/my-documents/requests/{id}/(submit|cancel) */
    public function requestAction(string $id, string $action)
    {
        $this->run('POST', fn (array $a) => $action === 'submit' ? $this->documentService()->submitRequest($a, (int) $id)
            : $this->documentService()->cancelRequest($a, (int) $id, $this->body()), 'Done.');
    }

    /** GET api/university/my-documents/documents/{id}/copy -> application/pdf (digital copy) */
    public function copy(string $id)
    {
        $this->run('GET', function (array $a) use ($id) {
            $f = $this->documentService()->digitalCopy($a, (int) $id);
            $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
        }, '');
    }

    /** Student login only: actor {id: student id, branch_id, role: student}. */
    private function run(string $method, callable $action, string $message): void
    {
        $this->handle($method, function () use ($action) {
            try {
                $jwt = (array) $this->getJwtData();
            } catch (Throwable $e) {
                throw new UniversityException(401, 'Unauthorized', 'UNAUTHORIZED');
            }
            $branchId = (int) ($jwt['branchID'] ?? 0);
            $studentId = (int) ($jwt['ID'] ?? 0);
            if (($jwt['role'] ?? '') !== 'student' || $branchId <= 0 || $studentId <= 0) {
                throw new UniversityException(403, 'Only a student login can use this.', 'FORBIDDEN');
            }

            return $action(['id' => $studentId, 'branch_id' => $branchId, 'is_admin' => false, 'role' => 'student',
                'ip' => isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null]);
        }, $message, self::CONTEXT);
    }

    /** handle() builds the staff actor first; for students the JWT role is checked in run(), so the staff actor() must not refuse them. */
    private function actor(): array
    {
        return [];
    }
}
