<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityCaseController.php';

/**
 * M18 "My cases" for student and staff logins (api_access: api/university/caseself => admin, staff, student; the administrator login is refused in
 * the service): file a complaint, list my cases (complainant, or respondent once served), read one, add a reply / statement / file, ask to withdraw or
 * for conciliation, ask for interim relief, appeal, download shared files and decision letters; staff also see the cases on their panel.
 * Routes: api/university/my-cases*. Docs: docs/api/university-module/cases.md. Needs tenant migration 20261212_028.
 */
class CaseSelf extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityCaseController;

    private const CONTEXT = 'university_case_self';

    public function __construct()
    {
        parent::__construct();
        $this->loadCases();
    }

    /** GET | POST api/university/my-cases */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->run('POST', fn (array $a) => $this->caseService()->file($a, $this->body(), true), 'Complaint filed.');

            return;
        }
        $this->run('GET', fn (array $a) => $this->caseService()->mine($a), 'My cases.');
    }

    /** GET api/university/my-cases/options — case types I may file under, with categories */
    public function options()
    {
        $this->run('GET', fn (array $a) => $this->caseTypeService()->options($a), 'Options.');
    }

    /** GET api/university/my-cases/panel — staff: cases where I sit on the inquiry panel */
    public function panel()
    {
        $this->run('GET', fn (array $a) => $this->caseService()->panelCases($a), 'My panel cases.');
    }

    /** GET api/university/my-cases/{id} */
    public function show(string $id)
    {
        $this->run('GET', fn (array $a) => $this->caseService()->detail($a, (int) $id), 'Case.');
    }

    /** POST api/university/my-cases/{id}/(statements|requests|interim|appeal) */
    public function action(string $id, string $action)
    {
        $this->run('POST', function (array $a) use ($id, $action) {
            switch ($action) {
                case 'statements':
                    return $this->inquiryService()->statement($a, (int) $id, $this->body());
                case 'requests':
                    return $this->caseService()->request($a, (int) $id, $this->body());
                case 'interim':
                    return $this->inquiryService()->requestInterim($a, (int) $id, $this->body());
                default:
                    return $this->decisionService()->appeal($a, (int) $id, $this->body());
            }
        }, 'Done.');
    }

    /** POST (multipart: file, kind?) api/university/my-cases/{id}/files */
    public function upload(string $id)
    {
        $this->run('POST', fn (array $a) => $this->inquiryService()->upload($a, (int) $id, $this->formOrBody(), $this->uploadedFile()), 'File added.');
    }

    /** GET (file) api/university/my-cases/{id}/files/{fileId} */
    public function file(string $id, string $fileId)
    {
        $this->run('GET', function (array $a) use ($id, $fileId) {
            $f = $this->inquiryService()->download($a, (int) $id, (int) $fileId);
            $this->sendFile($f['content'], $f['name'], $f['mime']);
        }, '');
    }

    /** GET (PDF) api/university/my-cases/{id}/letter/(first|appeal) */
    public function letter(string $id, string $stage)
    {
        $this->run('GET', function (array $a) use ($id, $stage) {
            $f = $this->decisionService(true)->letter($a, (int) $id, $stage);
            $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
        }, '');
    }

    /** Student login: {id: student id, role: student}; staff login: the usual staff actor. */
    private function run(string $method, callable $action, string $message): void
    {
        $this->handle($method, function () use ($action) {
            try {
                $jwt = (array) $this->getJwtData();
            } catch (Throwable $e) {
                throw new UniversityException(401, 'Unauthorized', 'UNAUTHORIZED');
            }
            $branchId = (int) ($jwt['branchID'] ?? 0);
            $id = (int) ($jwt['ID'] ?? 0);
            if ($branchId <= 0 || $id <= 0) {
                throw new UniversityException(401, 'Unauthorized', 'UNAUTHORIZED');
            }
            $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null;
            $actor = ($jwt['role'] ?? '') === 'student'
                ? ['id' => $id, 'branch_id' => $branchId, 'is_admin' => false, 'role' => 'student', 'ip' => $ip]
                : ['id' => $id, 'branch_id' => $branchId, 'is_admin' => ($jwt['role'] ?? '') === 'school', 'ip' => $ip];

            return $action($actor);
        }, $message, self::CONTEXT);
    }

    /** handle() builds the staff actor first; run() builds it from the JWT itself, so the trait's actor() must not refuse students. */
    private function actor(): array
    {
        return [];
    }
}
