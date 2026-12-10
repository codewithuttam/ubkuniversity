<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityExamHallService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityExamVault.php';

/**
 * Seating, invigilation and hall tickets API (module U5a, E5-Q7..Q9).
 * Routes: application/config/routes.php (api/university/exam-...).
 * Docs: docs/api/university-module/exams.md.
 * Exam office: everything. Staff: read seating, their own duties, and the
 * hall tickets of programmes in their scope.
 * Needs tenant migration 20261208_009.
 */
class ExamHalls extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_exam_halls';
    private ?UniversityExamHallService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityExamModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/exam-sessions/{id}/seating?slot_id=&room_id= */
    public function seating(string $id)
    {
        $filters = ['slot_id' => $this->input->get('slot_id', true), 'room_id' => $this->input->get('room_id', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->seating($actor, (int) $id, $filters), 'Seating.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/seating/generate */
    public function generateSeating(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->generateSeating($actor, (int) $id, $this->body()), 'Seating generated.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/seating/clear */
    public function clearSeating(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->clearSeating($actor, (int) $id, $this->body()), 'Seating cleared.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/seating/{seatId}/move */
    public function moveSeat(string $id, string $seatId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->moveSeat($actor, (int) $id, (int) $seatId, $this->body()), 'Seat moved.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/room-chart?slot_id=&room_id= */
    public function roomChart(string $id)
    {
        $filters = ['slot_id' => $this->input->get('slot_id', true), 'room_id' => $this->input->get('room_id', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->roomChart($actor, (int) $id, $filters), 'Room chart.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/door-list?slot_id= */
    public function doorList(string $id)
    {
        $filters = ['slot_id' => $this->input->get('slot_id', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->doorList($actor, (int) $id, $filters), 'Door list.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/invigilation?slot_id=&staff_id= | POST */
    public function duties(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->assignDuty($actor, (int) $id, $this->body()), 'Duty assigned.', self::CONTEXT);

            return;
        }
        $filters = ['slot_id' => $this->input->get('slot_id', true), 'staff_id' => $this->input->get('staff_id', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->duties($actor, (int) $id, $filters), 'Invigilation duties.', self::CONTEXT);
    }

    /** PUT | DELETE api/university/exam-sessions/{id}/invigilation/{dutyId} */
    public function duty(string $id, string $dutyId)
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteDuty($actor, (int) $id, (int) $dutyId), 'Duty removed.', self::CONTEXT);

            return;
        }
        $this->handle('PUT', fn (array $actor) => $this->service()->updateDuty($actor, (int) $id, (int) $dutyId, $this->body()), 'Duty updated.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/remuneration?format=csv */
    public function remuneration(string $id)
    {
        $filters = ['format' => $this->input->get('format', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->remuneration($actor, (int) $id, $filters), 'Invigilation remuneration.', self::CONTEXT);
    }

    /** GET api/university/my-exam-duties */
    public function myDuties()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->myDuties($actor), 'My exam duties.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/hall-tickets/issue */
    public function issue(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->issueTickets($actor, (int) $id, $this->body()), 'Hall tickets issued.', self::CONTEXT);
    }

    /** GET api/university/exam-forms/{id}/hall-ticket */
    public function ticket(string $formId)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->ticket($actor, (int) $formId), 'Hall ticket.', self::CONTEXT);
    }

    /** POST api/university/exam-forms/{id}/hall-ticket/(reissue|cancel) */
    public function ticketAction(string $formId, string $action)
    {
        $this->handle('POST', fn (array $actor) => $action === 'reissue'
            ? $this->service()->reissueTicket($actor, (int) $formId, $this->body())
            : $this->service()->cancelTicket($actor, (int) $formId, $this->body()), 'Hall ticket updated.', self::CONTEXT);
    }

    /** POST api/university/hall-tickets/pdf {form_ids} -> application/pdf */
    public function pdf()
    {
        @set_time_limit(300);
        $this->handle('POST', function (array $actor) {
            $file = $this->service()->ticketsPdf($actor, $this->body());
            http_response_code(200);
            header('Content-Type: application/pdf');
            header('Content-Length: ' . strlen($file['pdf']));
            header('Content-Disposition: attachment; filename="' . str_replace('"', '', $file['filename']) . '"');
            header('Cache-Control: private, no-store, max-age=0');
            header('X-Content-Type-Options: nosniff');
            echo $file['pdf'];
            exit;
        }, '', self::CONTEXT);
    }

    private function service(): UniversityExamHallService
    {
        if ($this->service === null) {
            $this->service = self::buildService($this);
        }

        return $this->service;
    }

    /** Shared with ExamVerify (public QR check). */
    public static function buildService($ci): UniversityExamHallService
    {
        require_once APPPATH . 'libraries/certificates/CertificatePdfService.php';
        require_once APPPATH . 'libraries/certificates/CertificateDataProvider.php';
        $ci->config->load('certificates', true);
        $config = (array) $ci->config->item('certificates');
        $pdf = new CertificatePdfService((string) ($config['certificate_storage_root'] ?? (APPPATH . 'cache/univexam')));
        $provider = new CertificateDataProvider($ci->db, (array) ($config['certificate_image_dirs'] ?? []), FCPATH);
        $photo = static fn (string $file): ?string => CertificateDataProvider::imageDataUri($provider->imagePath('student_photo', $file));
        $audit = static function (array $entry) use ($ci): void {
            $ci->activitylog->save($entry);
        };

        // QR key (E5b-Q2): the application encryption key when it is set (tickets already issued keep
        // printing the same QR), otherwise the exam key UNIVEXAM_SECRET_KEY from the environment.
        $secret = (string) $ci->config->item('encryption_key');
        if (strlen($secret) < 16) {
            $secret = UniversityExamVault::secretFromEnvironment();
        }

        return new UniversityExamHallService(
            $ci->UniversityExamModel,
            new UniversityScopeService($ci->UniversityScopeModel),
            $secret,
            rtrim((string) $ci->config->item('base_url'), '/') . '/api/university/exam-verify',
            $pdf,
            $photo,
            $audit
        );
    }
}
