<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'libraries/university/UniversityWelfareController.php';

/**
 * U12b mentoring: mentors and capacity, allocations (one by one or in bulk), meetings, concerns, "My mentees" (staff) and the mentoring report.
 * Routes: api/university/mentors*, mentor-allocations*, mentor-meetings, mentor-concerns*, my-mentees, mentoring-report.
 * Docs: docs/api/university-module/welfare-support.md. Needs tenant migration 20261212_030.
 */
class WelfareMentoring extends MY_Controller
{
    use UniversityApiTrait;
    use UniversityWelfareController;

    private const CONTEXT = 'university_welfare_mentoring';

    public function __construct()
    {
        parent::__construct();
        $this->loadWelfare();
    }

    /** GET (?active) | POST api/university/mentors */
    public function mentors()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->mentorService()->saveMentor($a, $this->body()), 'Mentor saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->mentorService()->mentors($a, $this->query(['active'])), 'Mentors.', self::CONTEXT);
    }

    /** POST api/university/mentors/{id} {max_mentees?, is_active?} */
    public function mentor(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->mentorService()->saveMentor($a, $this->body(), (int) $id), 'Mentor saved.', self::CONTEXT);
    }

    /** GET (?mentor_id, student_academic_id, open) | POST api/university/mentor-allocations */
    public function allocations()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->mentorService()->allocate($a, $this->body()), 'Mentor allocated.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->mentorService()->allocations($a, $this->query(['mentor_id', 'student_academic_id', 'open'])), 'Allocations.', self::CONTEXT);
    }

    /** POST api/university/mentor-allocations/bulk */
    public function bulk()
    {
        $this->handle('POST', fn (array $a) => $this->mentorService()->bulkAllocate($a, $this->body()), 'Mentors allocated.', self::CONTEXT);
    }

    /** POST api/university/mentor-allocations/{id}/end {reason, to_date?} */
    public function endAllocation(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->mentorService()->endAllocation($a, (int) $id, $this->body()), 'Allocation ended.', self::CONTEXT);
    }

    /** GET (?mentor_id, student_academic_id, from, to, mine) | POST api/university/mentor-meetings */
    public function meetings()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->mentorService()->addMeeting($a, $this->body()), 'Meeting recorded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->mentorService()->meetings($a, $this->query(['mentor_id', 'student_academic_id', 'from', 'to', 'mine'])), 'Meetings.', self::CONTEXT);
    }

    /** GET (?status, referral, mentor_id) | POST api/university/mentor-concerns */
    public function concerns()
    {
        if ($this->verb() === 'POST') {
            $this->handle('POST', fn (array $a) => $this->mentorService()->raiseConcern($a, $this->body()), 'Concern raised.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $a) => $this->mentorService()->concerns($a, $this->query(['status', 'referral', 'mentor_id'])), 'Concerns.', self::CONTEXT);
    }

    /** POST api/university/mentor-concerns/{id}/close {note} */
    public function closeConcern(string $id)
    {
        $this->handle('POST', fn (array $a) => $this->mentorService()->closeConcern($a, (int) $id, $this->body()), 'Concern closed.', self::CONTEXT);
    }

    /** GET api/university/my-mentees */
    public function mine()
    {
        $this->handle('GET', fn (array $a) => $this->mentorService()->myMentees($a), 'My mentees.', self::CONTEXT);
    }

    /** GET api/university/mentoring-report (?from, to) */
    public function report()
    {
        $this->handle('GET', fn (array $a) => $this->mentorService()->report($a, $this->query(['from', 'to'])), 'Mentoring report.', self::CONTEXT);
    }
}
