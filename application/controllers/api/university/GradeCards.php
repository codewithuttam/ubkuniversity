<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityGradeCardService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityExamVault.php';

/**
 * Grade cards API (module U5c, E5c-Q9).
 * Routes: application/config/routes.php (api/university/result-batches/{id}/grade-cards/issue, grade-cards..., grade-card-series).
 * Docs: docs/api/university-module/results.md.
 * Exam office: issue, print, cancel, number pattern. Scoped staff: read a
 * result's card. The QR check is public (ExamVerify).
 * Needs tenant migration 20261208_011.
 */
class GradeCards extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_grade_cards';
    private ?UniversityGradeCardService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityResultModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** POST api/university/result-batches/{id}/grade-cards/issue */
    public function issue(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->issueBatch($actor, (int) $id), 'Grade cards issued.', self::CONTEXT);
    }

    /** GET api/university/results/{id}/grade-card */
    public function card(string $resultId)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->card($actor, (int) $resultId), 'Grade card.', self::CONTEXT);
    }

    /** POST api/university/grade-cards/pdf {result_ids} -> application/pdf */
    public function pdf()
    {
        @set_time_limit(300);
        $this->handle('POST', function (array $actor) {
            $file = $this->service()->pdf($actor, $this->body());
            $this->sendFile($file['pdf'], $file['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }

    /** POST api/university/grade-cards/{id}/cancel {reason} */
    public function cancel(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->cancel($actor, (int) $id, $this->body()), 'Grade card cancelled.', self::CONTEXT);
    }

    /** GET | PUT api/university/grade-card-series */
    public function series()
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveSeries($actor, $this->body()), 'Grade card number pattern saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->series($actor), 'Grade card number pattern.', self::CONTEXT);
    }

    private function service(): UniversityGradeCardService
    {
        if ($this->service === null) {
            $this->service = self::buildService($this);
        }

        return $this->service;
    }

    /** Shared with ExamVerify (public QR check). Same key and verify URL as hall tickets. */
    public static function buildService($ci): UniversityGradeCardService
    {
        require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
        require_once APPPATH . 'libraries/certificates/CertificateDataProvider.php';
        $ci->config->load('certificates', true);
        $config = (array) $ci->config->item('certificates');
        $provider = new CertificateDataProvider($ci->db, (array) ($config['certificate_image_dirs'] ?? []), FCPATH);
        $secret = (string) $ci->config->item('encryption_key');
        if (strlen($secret) < 16) {
            $secret = UniversityExamVault::secretFromEnvironment();
        }

        return new UniversityGradeCardService(
            $ci->UniversityResultModel,
            new UniversityScopeService($ci->UniversityScopeModel),
            $secret,
            rtrim((string) $ci->config->item('base_url'), '/') . '/api/university/exam-verify',
            new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/univexam'))),
            static fn (string $file): ?string => CertificateDataProvider::imageDataUri($provider->imagePath('student_photo', $file)),
            static function (array $entry) use ($ci): void {
                $ci->activitylog->save($entry);
            }
        );
    }
}
