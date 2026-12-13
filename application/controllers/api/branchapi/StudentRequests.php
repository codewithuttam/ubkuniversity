<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/student/StudentPanelAdminController.php';
require_once APPPATH . 'libraries/student/StudentRequestService.php';

/**
 * Staff screen for student requests from the student panel: list, read,
 * answer (status, reply, internal note, assignee), prepare the certificate
 * for a certificate request, open attachments, and choose which request
 * types and categories students see.
 * Routes: api/branchapi/StudentRequests/(index|detail|update|linkcertificate|file|settings|savetype|savecategory).
 * Docs: docs/api/student-panel-services.md section 11. Needs tenant migration 20261212_031.
 */
class StudentRequests extends StudentPanelAdminController
{
    private ?StudentRequestService $requests = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('StudentRequestModel');
    }

    /** GET ?type=&status=&search=&student_id=&from_date=&to_date=&page=&limit= */
    public function index()
    {
        $this->run('GET', function (array $user): array {
            [$page, $limit, $offset] = $this->paging();
            $filters = $this->queryFilters(['type', 'status', 'search', 'student_id', 'from_date', 'to_date']);

            return $this->page($this->requests()->listForStaff($user['branch_id'], $filters, $offset, $limit), $page, $limit);
        }, 'Student requests.');
    }

    /** GET ?id= */
    public function detail()
    {
        $this->run('GET', fn (array $user): array => $this->requests()->detailForStaff($user['branch_id'], $this->requiredId($this->input->get('id'))), 'Student request.');
    }

    /** POST {id, status?, reply?, internal_note?, assigned_to?, amount?, credited_on?} */
    public function update()
    {
        $this->run('POST', function (array $user): array {
            $body = $this->body();

            return $this->requests()->updateByStaff($user['branch_id'], ['id' => $user['id'], 'type' => $user['type']], $this->requiredId($body['id'] ?? null), $body);
        }, 'Student request updated.');
    }

    /**
     * POST {id, template_id?, request_data?, submit?}: creates the
     * Certificate Management request for a bonafide / transfer / character
     * request (certificate permission "generate").
     */
    public function linkcertificate()
    {
        $this->run('POST', function (array $user): array {
            $body = $this->body();
            $this->service()->assertInstalled($this->migrationDir());
            $this->authorizeAny($user, ['generate']);
            $this->service()->assertEnabled($user);

            return $this->requests()->linkCertificate(
                $user['branch_id'],
                $this->requiredId($body['id'] ?? null),
                $body,
                fn (array $input): array => $this->service()->generate($user, $input)
            );
        }, 'Certificate request created.');
    }

    /** GET ?id=&name= -> the attachment */
    public function file()
    {
        $this->run('GET', function (array $user) {
            $file = $this->requests()->fileForStaff($user['branch_id'], (string) $this->db->database, $this->requiredId($this->input->get('id')), (string) $this->input->get('name'));
            $this->sendFile($file['bytes'], $file['mime'], $file['name'], true);

            return null;
        }, '');
    }

    /** GET: request types (enabled, fee, note) and categories */
    public function settings()
    {
        $this->run('GET', fn (array $user): array => $this->requests()->settings($user['branch_id']), 'Student request settings.');
    }

    /** POST {type, enabled, fee?, note?} (branch administrator) */
    public function savetype()
    {
        $this->run('POST', function (array $user): array {
            $this->adminOnly($user);

            return $this->requests()->saveType($user['branch_id'], $user['id'], $this->body());
        }, 'Request type saved.');
    }

    /** POST {id?, type, name, sort_order?, status?} (branch administrator) */
    public function savecategory()
    {
        $this->run('POST', function (array $user): array {
            $this->adminOnly($user);

            return $this->requests()->saveCategory($user['branch_id'], $user['id'], $this->body());
        }, 'Category saved.');
    }

    private function adminOnly(array $user): void
    {
        if ($user['type'] !== 'admin') {
            throw CertificateException::forbidden('Only the branch administrator can change student request settings.');
        }
    }

    private function requests(): StudentRequestService
    {
        if ($this->requests === null) {
            $this->requests = new StudentRequestService($this->StudentRequestModel, $this->db, APPPATH . 'secure/student_requests/');
        }

        return $this->requests;
    }
}
