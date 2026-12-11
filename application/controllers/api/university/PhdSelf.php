<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityPhdScholarService.php';
require_once APPPATH . 'libraries/university/UniversityPhdProgressService.php';
require_once APPPATH . 'libraries/university/UniversityPhdThesisService.php';
require_once APPPATH . 'libraries/university/UniversityPhdFellowshipService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityPhdController.php';

/**
 * U8 scholar self-service (student login only; api_access: api/university/phdself => student). The record is always the token's student's own:
 * the scholar drafts and submits proposals, progress reports, requests and contingency claims (the supervisor forwards them into M4), uploads files,
 * submits the thesis, and downloads their provisional certificate. Examiners are never shown.
 * Routes: api/university/my-phd*. Docs: docs/api/university-module/phd.md. Needs tenant migration 20261211_025.
 */
class PhdSelf extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityPhdController;

    private const CONTEXT = 'university_phd_self';

    public function __construct()
    {
        parent::__construct();
        $this->loadPhd();
    }

    /** GET api/university/my-phd */
    public function index()
    {
        $this->run('GET', fn (array $a) => $this->scholars()->myPhd($a), 'My PhD.');
    }

    /** GET api/university/my-phd/(proposals|progress|requests|contingency|fellowships|theses) */
    public function lists(string $kind)
    {
        $this->run('GET', function (array $a) use ($kind) {
            switch ($kind) {
                case 'proposals':
                    return $this->progress()->proposals($a);
                case 'progress':
                    return $this->progress()->progressReports($a);
                case 'requests':
                    return $this->progress()->requests($a);
                case 'contingency':
                    return $this->fellowships()->claims($a);
                case 'fellowships':
                    return $this->fellowships()->fellowships($a);
                case 'theses':
                    return $this->thesis()->theses($a);
            }
            throw UniversityException::notFound('Unknown list.');
        }, 'List.');
    }

    /** POST api/university/my-phd/(proposals|progress|requests|contingency|theses) */
    public function create(string $kind)
    {
        $this->run('POST', function (array $a) use ($kind) {
            $sid = $this->ownScholarId($a);
            switch ($kind) {
                case 'proposals':
                    return $this->progress()->createProposal($a, $sid, $this->body());
                case 'progress':
                    return $this->progress()->createProgress($a, $sid, $this->body());
                case 'requests':
                    return $this->progress()->createRequest($a, $sid, $this->body());
                case 'contingency':
                    return $this->fellowships()->createClaim($a, $sid, $this->body());
                case 'theses':
                    return $this->thesis()->submitThesis($a, $sid, $this->body());
            }
            throw UniversityException::notFound('Unknown record.');
        }, 'Saved.');
    }

    /** PUT api/university/my-phd/(proposals|progress|requests|contingency)/{id} */
    public function update(string $kind, string $id)
    {
        $this->run('PUT', function (array $a) use ($kind, $id) {
            switch ($kind) {
                case 'proposals':
                    return $this->progress()->updateProposal($a, (int) $id, $this->body());
                case 'progress':
                    return $this->progress()->updateProgress($a, (int) $id, $this->body());
                case 'requests':
                    return $this->progress()->updateRequest($a, (int) $id, $this->body());
                case 'contingency':
                    return $this->fellowships()->updateClaim($a, (int) $id, $this->body());
            }
            throw UniversityException::notFound('Unknown record.');
        }, 'Saved.');
    }

    /** POST api/university/my-phd/(proposals|progress|requests|contingency)/{id}/(submit|withdraw|cancel) */
    public function action(string $kind, string $id, string $action)
    {
        $this->run('POST', function (array $a) use ($kind, $id, $action) {
            $map = ['proposals' => ['submit' => 'submitProposal', 'withdraw' => 'withdrawProposal'], 'progress' => ['submit' => 'submitProgress'],
                'requests' => ['submit' => 'submitRequest', 'cancel' => 'cancelRequest'], 'contingency' => ['submit' => 'submitClaim', 'cancel' => 'cancelClaim']];
            $method = $map[$kind][$action] ?? null;
            if ($method === null) {
                throw UniversityException::notFound('Unknown action.');
            }

            return $kind === 'contingency' ? $this->fellowships()->$method($a, (int) $id) : $this->progress()->$method($a, (int) $id);
        }, 'Done.');
    }

    /** POST api/university/my-phd/documents (multipart doc_kind, title?, file) */
    public function upload()
    {
        $this->run('POST', fn (array $a) => $this->scholars()->uploadScholarDocument($a, $this->ownScholarId($a), (array) $this->input->post(null, true), $this->uploadedFile()), 'Uploaded.');
    }

    /** GET api/university/my-phd/documents/{id} -> the file (own, never confidential) */
    public function document(string $id)
    {
        $this->run('GET', function (array $a) use ($id) {
            $f = $this->scholars()->document($a, (int) $id);
            $this->sendFile($f['content'], $f['name'], $f['mime']);
        }, '');
    }

    /** GET api/university/my-phd/certificate -> the provisional certificate (PDF) once awarded */
    public function certificate()
    {
        $this->run('GET', function (array $a) {
            $w = $this->UniversityPhdModel->row(UniversityPhdModel::AWARDS, ['scholar_id' => $this->ownScholarId($a)]);
            if ($w === null) {
                throw UniversityException::notFound('No award yet.');
            }
            $f = $this->thesis()->certificate($a, (int) $w['id'], $this->UniversityPhdModel->branchName($a['branch_id']));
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

    private function ownScholarId(array $a): int
    {
        $s = $this->UniversityPhdModel->scholarOfStudent($a['branch_id'], (int) $a['id']);
        if ($s === null) {
            throw UniversityException::notFound('You are not registered as a PhD scholar.');
        }

        return (int) $s['id'];
    }

    private function scholars(): UniversityPhdScholarService
    {
        return new UniversityPhdScholarService($this->UniversityPhdModel, $this->phdScopes(), $this->auditCallback(), null, null, null, $this->phdRoot());
    }

    private function progress(): UniversityPhdProgressService
    {
        return new UniversityPhdProgressService($this->UniversityPhdModel, $this->phdScopes(), $this->auditCallback());
    }

    private function thesis(): UniversityPhdThesisService
    {
        return new UniversityPhdThesisService($this->UniversityPhdModel, $this->phdScopes(), $this->auditCallback(), null, null, null, $this->phdRoot(), $this->phdPdf());
    }

    private function fellowships(): UniversityPhdFellowshipService
    {
        return new UniversityPhdFellowshipService($this->UniversityPhdModel, $this->phdScopes(), $this->UniversityFinanceModel, null, $this->auditCallback());
    }
}
