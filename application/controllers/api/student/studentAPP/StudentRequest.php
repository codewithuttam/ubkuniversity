<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/student/StudentPanelController.php';
require_once APPPATH . 'libraries/student/StudentRequestService.php';

/**
 * Student requests (bonafide, transfer and character certificates,
 * feedback, grievance, scholarship applications, hostel leave).
 * Routes: api/student/studentAPP/StudentRequest[/options|submit|uploadfile|cancel|download].
 * Docs: docs/api/student-panel-services.md section 3. Needs tenant migration 20261212_031.
 */
class StudentRequest extends StudentPanelController
{
    private ?StudentRequestService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('StudentRequestModel');
    }

    /** GET StudentRequest?type=bonafide,transfer&page=1&per_page=10 */
    public function index()
    {
        $this->run('GET', function (array $s): array {
            [$page, $perPage, $offset] = $this->paging();
            $result = $this->service()->listForStudent($s, $this->input->get('type', true), $offset, $perPage);
            if ($result['total'] === 0) {
                throw StudentPanelException::notFound();
            }

            return [$result['rows'], 'Your requests.', $this->pagination($page, $perPage, $result['total'])];
        });
    }

    /** GET StudentRequest/options */
    public function options()
    {
        $this->run('GET', function (array $s): array {
            $options = $this->service()->options($s);
            if ($options === []) {
                throw StudentPanelException::notFound();
            }

            return [$options, 'Request options.'];
        });
    }

    /** POST StudentRequest/submit {type, category_id?, message, files?, rating?, ref_id?, from_date?, to_date?} */
    public function submit()
    {
        $this->run('POST', fn (array $s): array => [$this->service()->submit($s, $this->body()), 'Your request has been sent.']);
    }

    /** POST (multipart: file) StudentRequest/uploadfile */
    public function uploadfile()
    {
        $this->run('POST', fn (array $s): array => [
            $this->service()->storeUpload($s, (string) $this->db->database, $_FILES['file'] ?? null),
            'File uploaded.',
        ]);
    }

    /** POST StudentRequest/cancel {id} */
    public function cancel()
    {
        $this->run('POST', function (array $s): array {
            $id = $this->body()['id'] ?? null;
            if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
                throw StudentPanelException::invalid('id is required.');
            }

            return [$this->service()->cancel($s, (int) $id), 'Your request has been cancelled.'];
        });
    }

    /** GET StudentRequest/download?id=41 -> application/pdf */
    public function download()
    {
        $this->run('GET', function (array $s) {
            $id = (string) $this->input->get('id');
            if (!ctype_digit($id)) {
                throw StudentPanelException::invalid('id is required.');
            }
            $issuedId = $this->service()->downloadableCertificateId($s, (int) $id);
            try {
                $file = $this->certificateService()->download(
                    ['id' => $s['student_id'], 'type' => 'student', 'role_id' => null, 'branch_id' => $s['branch_id'], 'session_id' => $s['session_id'], 'ip' => $s['ip'], 'user_agent' => (string) $this->input->user_agent()],
                    $issuedId
                );
            } catch (CertificateException $exception) {
                throw StudentPanelException::invalid($exception->getMessage());
            }
            $this->sendFile($file['pdf'], 'application/pdf', $file['file_name']);

            return null;
        });
    }

    private function service(): StudentRequestService
    {
        if ($this->service === null) {
            $this->service = new StudentRequestService($this->StudentRequestModel, $this->db, APPPATH . 'secure/student_requests/');
        }

        return $this->service;
    }

    /**
     * The Certificate Management engine, built the same way as
     * CertificateBaseController::service() (download only; the student
     * check is done by StudentRequestService first).
     */
    private function certificateService(): CertificateService
    {
        require_once APPPATH . 'libraries/certificates/CertificateService.php';
        $this->load->model('CertificateModel');
        $this->config->load('certificates', true);
        $config = (array) $this->config->item('certificates');
        $config['api_base_url'] = (string) $this->config->item('base_url');
        $provider = new CertificateDataProvider($this->db, (array) $config['certificate_image_dirs'], FCPATH);
        $this->load->library('ImageUploadService');
        $pdf = new CertificatePdfService((string) $config['certificate_storage_root'], $this->imageuploadservice, (string) $this->config->item('image_base_url'));

        return new CertificateService($this->CertificateModel, $provider, $pdf, $config, (string) $this->db->database);
    }
}
