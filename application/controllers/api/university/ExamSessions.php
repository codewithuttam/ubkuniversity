<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityExamSessionService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * Exam sessions, timetable, centres and rooms API (module U5a, E5-Q2, Q3, Q7).
 * Routes: application/config/routes.php (api/university/exam-...).
 * Docs: docs/api/university-module/exams.md.
 * Exam office (administrator or coe position): everything. Other staff: read.
 * Needs tenant migration 20261208_009.
 */
class ExamSessions extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_exams';
    private ?UniversityExamSessionService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityExamModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/exam-options */
    public function options()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->options($actor), 'Exam options.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions?academy_year_id=&term=&exam_type=&status= | POST */
    public function sessions()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->createSession($actor, $this->body()), 'Exam session created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->sessions($actor, $this->query(['academy_year_id', 'term', 'exam_type', 'status'])), 'Exam sessions.', self::CONTEXT);
    }

    /** GET | PUT | DELETE api/university/exam-sessions/{id} */
    public function session(string $id)
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->updateSession($actor, (int) $id, $this->body()), 'Exam session updated.', self::CONTEXT);

            return;
        }
        if ($method === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteSession($actor, (int) $id), 'Exam session deleted.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->sessionDetail($actor, (int) $id), 'Exam session.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/status */
    public function status(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->setStatus($actor, (int) $id, $this->body()), 'Exam session status changed.', self::CONTEXT);
    }

    /** PUT api/university/exam-sessions/{id}/programmes */
    public function programmes(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->saveProgrammes($actor, (int) $id, $this->body()), 'Exam session programmes saved.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/timetable */
    public function timetable(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->timetable($actor, (int) $id), 'Exam timetable.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/slots */
    public function slots(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->createSlot($actor, (int) $id, $this->body()), 'Exam slot created.', self::CONTEXT);
    }

    /** PUT | DELETE api/university/exam-sessions/{id}/slots/{slotId} */
    public function slot(string $id, string $slotId)
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteSlot($actor, (int) $id, (int) $slotId), 'Exam slot deleted.', self::CONTEXT);

            return;
        }
        $this->handle('PUT', fn (array $actor) => $this->service()->updateSlot($actor, (int) $id, (int) $slotId, $this->body()), 'Exam slot updated.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/papers */
    public function papers(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->createPaper($actor, (int) $id, $this->body()), 'Exam paper created.', self::CONTEXT);
    }

    /** PUT | DELETE api/university/exam-sessions/{id}/papers/{paperId} */
    public function paper(string $id, string $paperId)
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deletePaper($actor, (int) $id, (int) $paperId), 'Exam paper deleted.', self::CONTEXT);

            return;
        }
        $this->handle('PUT', fn (array $actor) => $this->service()->updatePaper($actor, (int) $id, (int) $paperId, $this->body()), 'Exam paper updated.', self::CONTEXT);
    }

    /** GET api/university/exam-sessions/{id}/timetable-check */
    public function timetableCheck(string $id)
    {
        $this->handle('GET', fn (array $actor) => $this->service()->timetableCheck($actor, (int) $id), 'Exam timetable check.', self::CONTEXT);
    }

    /** POST api/university/exam-sessions/{id}/timetable/publish */
    public function publishTimetable(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->publishTimetable($actor, (int) $id), 'Exam timetable published.', self::CONTEXT);
    }

    /** GET api/university/exam-centres | POST */
    public function centres()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveCentre($actor, null, $this->body()), 'Exam centre created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->centres($actor), 'Exam centres.', self::CONTEXT);
    }

    /** PUT | DELETE api/university/exam-centres/{id} */
    public function centre(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteCentre($actor, (int) $id), 'Exam centre deleted.', self::CONTEXT);

            return;
        }
        $this->handle('PUT', fn (array $actor) => $this->service()->saveCentre($actor, (int) $id, $this->body()), 'Exam centre updated.', self::CONTEXT);
    }

    /** GET api/university/exam-rooms?centre_id=&status= | POST */
    public function rooms()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->saveRoom($actor, null, $this->body()), 'Exam room created.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->rooms($actor, $this->query(['centre_id', 'status'])), 'Exam rooms.', self::CONTEXT);
    }

    /** PUT | DELETE api/university/exam-rooms/{id} */
    public function room(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteRoom($actor, (int) $id), 'Exam room deleted.', self::CONTEXT);

            return;
        }
        $this->handle('PUT', fn (array $actor) => $this->service()->saveRoom($actor, (int) $id, $this->body()), 'Exam room updated.', self::CONTEXT);
    }

    private function query(array $keys): array
    {
        $filters = [];
        foreach ($keys as $key) {
            $filters[$key] = $this->input->get($key, true);
        }

        return $filters;
    }

    private function service(): UniversityExamSessionService
    {
        if ($this->service === null) {
            $ledgers = null;
            if ($this->UniversityExamModel->accountingInstalled()) {
                require_once APPPATH . 'libraries/university/UniversityExamAccounting.php';
                $accounting = new UniversityExamCiAccounting($this);
                $ledgers = static fn (): array => $accounting->ledgerOptions();
            }
            $this->service = new UniversityExamSessionService($this->UniversityExamModel, new UniversityScopeService($this->UniversityScopeModel), $this->auditCallback(), null, null, $ledgers);
        }

        return $this->service;
    }
}
