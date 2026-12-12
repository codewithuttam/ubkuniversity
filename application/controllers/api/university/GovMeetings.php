<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityGovController.php';

/**
 * M15 meetings: register, schedule, agenda placement and order, notice, attendance and quorum, adjourned sittings, cancellation, notice and
 * attendance-sheet PDFs. Routes: api/university/gov-meetings*. Docs: docs/api/university-module/governance.md. Needs tenant migration 20261212_027.
 */
class GovMeetings extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityGovController;

    private const CONTEXT = 'university_gov_meetings';

    public function __construct()
    {
        parent::__construct();
        $this->loadGov();
    }

    /** GET (?body_id, status, from, to) | POST api/university/gov-meetings */
    public function index()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->meetingService()->createMeeting($a, $this->body()), 'Meeting scheduled.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->meetingService()->meetings($a, $this->query(['body_id', 'status', 'from', 'to'])), 'Meetings.', self::CONTEXT);
    }

    /** GET | PUT api/university/gov-meetings/{id} */
    public function show(string $id)
    {
        if ($this->verb() === 'PUT') {
            $this->handle('PUT', fn (array $a) => $this->meetingService()->updateMeeting($a, (int) $id, $this->body()), 'Meeting saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->meetingService()->meeting($a, (int) $id), 'Meeting.', self::CONTEXT);
    }

    /** POST {item_ids} api/university/gov-meetings/{id}/items */
    public function items(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->meetingService()->placeItems($a, (int) $id, $this->body()), 'Items placed.', self::CONTEXT);
    }

    /** DELETE api/university/gov-meetings/{id}/items/{itemId} */
    public function removeItem(string $id, string $itemId)
    {
        $this->handle('DELETE', fn (array $a) => $this->meetingService()->removeItem($a, (int) $id, (int) $itemId), 'Item taken off the agenda.', self::CONTEXT);
    }

    /** PUT {item_ids} api/university/gov-meetings/{id}/order */
    public function order(string $id)
    {
        $this->handle('PUT', fn (array $a) => $this->meetingService()->orderItems($a, (int) $id, $this->body()), 'Order saved.', self::CONTEXT);
    }

    /** POST {notice_date?, short_notice_reason?} api/university/gov-meetings/{id}/notice */
    public function notice(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->meetingService()->issueNotice($a, (int) $id, $this->body()), 'Notice issued.', self::CONTEXT);
    }

    /** PUT {attendance} api/university/gov-meetings/{id}/attendance */
    public function attendance(string $id)
    {
        $this->handle('PUT', fn (array $a) => $this->meetingService()->recordAttendance($a, (int) $id, $this->body()), 'Attendance saved.', self::CONTEXT);
    }

    /** POST api/university/gov-meetings/{id}/open */
    public function open(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->meetingService()->open($a, (int) $id), 'Meeting opened.', self::CONTEXT);
    }

    /** POST {meeting_date, start_time?, venue?, mode?, link?} api/university/gov-meetings/{id}/adjourned-sitting */
    public function adjourned(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->meetingService()->adjournedSitting($a, (int) $id, $this->body()), 'Adjourned sitting scheduled.', self::CONTEXT);
    }

    /** POST {reason} api/university/gov-meetings/{id}/cancel */
    public function cancel(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->meetingService()->cancel($a, (int) $id, $this->body()), 'Meeting cancelled.', self::CONTEXT);
    }

    /** GET api/university/gov-meetings/{id}/(notice-pdf|attendance-sheet) -> application/pdf */
    public function pdf(string $id, string $kind)
    {
        $this->handle('GET', function (array $a) use ($id, $kind) {
            $f = $kind === 'notice-pdf' ? $this->meetingService(true)->noticePdf($a, (int) $id) : $this->meetingService(true)->attendanceSheet($a, (int) $id);
            $this->sendFile($f['pdf'], $f['filename'], 'application/pdf');
        }, '', self::CONTEXT);
    }
}
