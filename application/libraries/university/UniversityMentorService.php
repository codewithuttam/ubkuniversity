<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityWelfareSupport.php';

/**
 * U12b mentoring (U12-Q7): mentors with a capacity, allocation of U3 student
 * records (one by one or in bulk, shared evenly within capacity; one open
 * allocation per student, history kept), meetings (individual or group, a
 * private note only the mentor sees) and concerns raised by a mentor with an
 * optional referral to counselling or the welfare office. The welfare office
 * manages mentors and allocations and reads every meeting (never the private
 * note) and concern; a mentor works with their own mentees ("My mentees").
 */
class UniversityMentorService
{
    use UniversityWelfareSupport;

    public const MEETING_KINDS = ['individual', 'group'];
    public const MODES = ['in_person', 'online', 'phone'];
    public const CONCERN_CATEGORIES = ['academic', 'attendance', 'financial', 'health', 'behaviour', 'other'];
    public const REFERRALS = ['none', 'counselling', 'welfare_office'];
    /** Concern category => counselling category of the referral. */
    private const REFER_AS = ['academic' => 'academic', 'attendance' => 'academic', 'financial' => 'other', 'health' => 'health', 'behaviour' => 'other', 'other' => 'other'];

    private $model;
    private $audit;
    private $today;
    private $now;
    private $vault = null;
    private ?string $fileRoot = null;
    private $workflow = null;
    private $pdf = null;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityWelfare';
    }

    // ------------------------------------------------------------------ present

    private function presentMentor(array $m): array
    {
        return ['id' => (int) $m['id'], 'staff_id' => (int) $m['staff_id'], 'name' => trim($m['staff_first'] . ' ' . $m['staff_last']), 'max_mentees' => (int) $m['max_mentees'],
            'mentee_count' => (int) $m['mentee_count'], 'free' => max(0, (int) $m['max_mentees'] - (int) $m['mentee_count']), 'is_active' => (int) $m['is_active'] === 1];
    }

    private function presentAllocation(array $a): array
    {
        return ['id' => (int) $a['id'], 'mentor_id' => (int) $a['mentor_id'], 'student_academic_id' => (int) $a['student_academic_id'],
            'student_name' => trim($a['firstname'] . ' ' . $a['lastname']), 'enrolment_no' => $a['enrolment_no'], 'programme_code' => $a['programme_code'],
            'semester_no' => self::intOrNull($a['current_semester_no']), 'academic_status' => $a['academic_status'], 'from_date' => $a['from_date'], 'to_date' => $a['to_date'],
            'end_reason' => $a['end_reason']];
    }

    private function presentMeeting(array $m, bool $withPrivate): array
    {
        $out = ['id' => (int) $m['id'], 'mentor_id' => (int) $m['mentor_id'], 'meeting_date' => $m['meeting_date'], 'kind' => $m['kind'], 'mode' => $m['mode'],
            'points' => $m['points'], 'action_agreed' => $m['action_agreed'], 'student_academic_ids' => $this->model->meetingStudentIds((int) $m['id'])];
        if ($withPrivate) {
            $out['private_note'] = $m['private_note'];
        }

        return $out;
    }

    private function presentConcern(array $c): array
    {
        $req = $c['counsel_request_id'] === null ? null : $this->model->row(UniversityWelfareModel::COUNSEL_REQUESTS, ['id' => (int) $c['counsel_request_id']]);

        return ['id' => (int) $c['id'], 'mentor_id' => self::intOrNull($c['mentor_id']), 'student_academic_id' => (int) $c['student_academic_id'],
            'student_name' => trim($c['firstname'] . ' ' . $c['lastname']), 'enrolment_no' => $c['enrolment_no'], 'category' => $c['category'], 'details' => $c['details'],
            'referral' => $c['referral'], 'counselling' => $req === null ? null : ['request_id' => (int) $req['id'], 'status' => $req['status'], 'last_seen_on' => $req['last_seen_on'],
                'close_note' => $req['close_note']],
            'status' => $c['status'], 'close_note' => $c['close_note'], 'closed_at' => $c['closed_at'], 'created_at' => $c['created_at']];
    }

    // ------------------------------------------------------------------ mentors

    /** (?active) — welfare office. */
    public function mentors(array $actor, array $f): array
    {
        $this->assertSupportReady($actor);
        $this->assertWelfareOffice($actor);
        $filters = isset($f['active']) && $f['active'] !== '' && $f['active'] !== null ? ['active' => self::flag($f['active'])] : [];

        return array_map([$this, 'presentMentor'], $this->model->mentors($actor['branch_id'], $filters));
    }

    /** {staff_id (new only), max_mentees?, is_active?} — welfare office. */
    public function saveMentor(array $actor, array $input, ?int $id = null): array
    {
        $this->assertSupportReady($actor);
        $this->assertWelfareOffice($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $staffId = null;
        if ($id === null) {
            $staffId = self::id($input['staff_id'] ?? null);
            $staff = $staffId === null ? null : $this->model->staffRow($b, $staffId);
            if ($staff === null) {
                $errors['staff_id'] = 'Choose the staff member.';
            }
        }
        $max = $this->intIn($input['max_mentees'] ?? null, 1, 500, 'max_mentees', $errors, 'Maximum mentees', $id === null ? 20 : -1);
        $active = array_key_exists('is_active', $input) ? self::flag($input['is_active']) : null;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $mid = $this->model->transaction(function () use ($actor, $b, $id, $staffId, $max, $active) {
            $this->model->lockWelSettings($b);
            if ($id === null) {
                if ($this->model->mentorOfStaff($b, $staffId) !== null) {
                    throw UniversityException::conflict('This staff member is already a mentor.', 'ALREADY_MENTOR');
                }

                return $this->model->insert(UniversityWelfareModel::MENTORS, ['fk_branchID' => $b, 'staff_id' => $staffId, 'max_mentees' => $max, 'is_active' => $active ?? 1,
                    'created_by' => (int) $actor['id']]);
            }
            $m = $this->model->mentor($b, $id, true);
            if ($m === null) {
                throw UniversityException::notFound('Mentor not found.');
            }
            $row = [];
            if ($max !== -1) {
                if ($max < (int) $m['mentee_count']) {
                    throw UniversityException::conflict('The mentor has ' . (int) $m['mentee_count'] . ' mentees; end or move some before lowering the maximum.', 'CAPACITY_BELOW_MENTEES');
                }
                $row['max_mentees'] = $max;
            }
            if ($active !== null) {
                if ($active === 0 && (int) $m['mentee_count'] > 0) {
                    throw UniversityException::conflict('The mentor still has mentees; move them to another mentor first.', 'HAS_MENTEES');
                }
                $row['is_active'] = $active;
            }
            if ($row !== []) {
                $this->model->update(UniversityWelfareModel::MENTORS, ['id' => $id], $row);
            }

            return $id;
        });
        $this->log($actor, $id === null ? 'CREATE' : 'UPDATE', $mid, [], ['max_mentees' => $max, 'is_active' => $active], 'Mentor saved');

        return $this->presentMentor($this->model->mentor($b, $mid));
    }

    // ------------------------------------------------------------------ allocations

    /** (?mentor_id, ?student_academic_id, open=1) — welfare office. */
    public function allocations(array $actor, array $f): array
    {
        $this->assertSupportReady($actor);
        $this->assertWelfareOffice($actor);
        $filters = ['open' => !isset($f['open']) || $f['open'] === null || $f['open'] === '' || $f['open'] !== '0'];
        if (!empty($f['mentor_id'])) {
            $filters['mentor_id'] = self::id($f['mentor_id']);
        }
        if (!empty($f['student_academic_id'])) {
            $filters['academic_id'] = self::id($f['student_academic_id']);
        }

        return array_map([$this, 'presentAllocation'], $this->model->allocations($actor['branch_id'], $filters));
    }

    /** Locks the mentor and checks it can take $n more mentees. */
    private function mentorWithRoom(int $branchId, int $mentorId, int $n = 1): array
    {
        $m = $this->model->mentor($branchId, $mentorId, true);
        if ($m === null) {
            throw UniversityException::validation(['mentor_id' => 'Choose the mentor.']);
        }
        if ((int) $m['is_active'] !== 1) {
            throw UniversityException::conflict('This mentor is not active.', 'MENTOR_INACTIVE');
        }
        if ((int) $m['mentee_count'] + $n > (int) $m['max_mentees']) {
            throw UniversityException::conflict('The mentor already has ' . (int) $m['mentee_count'] . ' of ' . (int) $m['max_mentees'] . ' mentees.', 'MENTOR_FULL');
        }

        return $m;
    }

    private function endOpen(array $open, string $toDate, string $reason): void
    {
        $this->model->update(UniversityWelfareModel::ALLOCATIONS, ['id' => (int) $open['id']], ['to_date' => max($toDate, (string) $open['from_date']), 'end_reason' => mb_substr($reason, 0, 300)]);
    }

    /** {student_academic_id, mentor_id, from_date?, reason (when the student already has a mentor)} — welfare office. A current mentor is ended the same day. */
    public function allocate(array $actor, array $input): array
    {
        $this->assertSupportReady($actor);
        $this->assertWelfareOffice($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $aid = self::id($input['student_academic_id'] ?? null);
        $ac = $aid === null ? null : $this->model->row('uni_student_academic', ['id' => $aid, 'fk_branchID' => $b]);
        if ($ac === null) {
            $errors['student_academic_id'] = 'Choose the student.';
        } elseif ($ac['status'] !== 'active') {
            $errors['student_academic_id'] = 'Only an active student can be given a mentor (this one is ' . $ac['status'] . ').';
        }
        $mid = self::id($input['mentor_id'] ?? null);
        if ($mid === null) {
            $errors['mentor_id'] = 'Choose the mentor.';
        }
        $from = $this->date($input['from_date'] ?? ($this->today)(), 'from_date', $errors, true, 'From');
        $reason = $this->text($input['reason'] ?? null, 280, 'reason', $errors, false, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $aid, $mid, $from, $reason) {
            $this->model->lockWelSettings($b);
            $open = $this->model->openAllocation($aid);
            if ($open !== null && (int) $open['mentor_id'] === $mid) {
                throw UniversityException::conflict('The student already has this mentor.', 'ALREADY_ALLOCATED');
            }
            $this->mentorWithRoom($b, $mid);
            if ($open !== null) {
                if ($reason === null) {
                    throw UniversityException::validation(['reason' => 'The student has a mentor; give the reason for the change.']);
                }
                if ($from < $open['from_date']) {
                    throw UniversityException::validation(['from_date' => 'From cannot be before the current mentor\'s start (' . $open['from_date'] . ').']);
                }
                $this->endOpen($open, $from, 'Reassigned: ' . $reason);
            }

            return $this->model->insert(UniversityWelfareModel::ALLOCATIONS, ['fk_branchID' => $b, 'mentor_id' => $mid, 'student_academic_id' => $aid, 'from_date' => $from,
                'allocated_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], ['mentor_id' => $mid, 'student_academic_id' => $aid], 'Mentor allocated');

        return $this->presentAllocation($this->model->allocations($b, ['academic_id' => $aid, 'open' => true])[0]);
    }

    /**
     * {mentor_ids[], programme_id?, semester_no?, batch_academy_year_id?, from_date?} — welfare office. Active students without a mentor are shared among
     * the mentors, each next student going to the mentor with the fewest mentees who still has room; students beyond the total capacity are left over.
     */
    public function bulkAllocate(array $actor, array $input): array
    {
        $this->assertSupportReady($actor);
        $this->assertWelfareOffice($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $ids = array_values(array_unique(array_filter(array_map([self::class, 'id'], is_array($input['mentor_ids'] ?? null) ? $input['mentor_ids'] : []))));
        if ($ids === []) {
            $errors['mentor_ids'] = 'Choose at least one mentor.';
        }
        $filters = [];
        foreach (['programme_id', 'semester_no', 'batch_academy_year_id'] as $k) {
            if (isset($input[$k]) && $input[$k] !== '' && $input[$k] !== null) {
                $v = self::id(is_int($input[$k]) ? $input[$k] : (string) $input[$k]);
                if ($v === null) {
                    $errors[$k] = 'Must be a positive number.';
                }
                $filters[$k] = $v;
            }
        }
        if ($filters === []) {
            $errors['programme_id'] = 'Choose a programme, semester or batch.';
        }
        $from = $this->date($input['from_date'] ?? ($this->today)(), 'from_date', $errors, true, 'From');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $result = $this->model->transaction(function () use ($actor, $b, $ids, $filters, $from) {
            $this->model->lockWelSettings($b);
            $load = [];
            foreach ($ids as $mid) {
                $m = $this->model->mentor($b, $mid, true);
                if ($m === null || (int) $m['is_active'] !== 1) {
                    throw UniversityException::validation(['mentor_ids' => 'Mentor ' . $mid . ' is not an active mentor.']);
                }
                $load[$mid] = ['count' => (int) $m['mentee_count'], 'max' => (int) $m['max_mentees'], 'added' => 0];
            }
            $students = $this->model->unallocatedStudents($b, $filters);
            $left = 0;
            foreach ($students as $s) {
                $pick = null;
                foreach ($load as $mid => $l) {
                    if ($l['count'] < $l['max'] && ($pick === null || $l['count'] < $load[$pick]['count'])) {
                        $pick = $mid;
                    }
                }
                if ($pick === null) {
                    $left++;
                    continue;
                }
                $this->model->insert(UniversityWelfareModel::ALLOCATIONS, ['fk_branchID' => $b, 'mentor_id' => $pick, 'student_academic_id' => (int) $s['id'], 'from_date' => $from,
                    'allocated_by' => (int) $actor['id']]);
                $load[$pick]['count']++;
                $load[$pick]['added']++;
            }

            return ['students' => count($students), 'allocated' => count($students) - $left, 'left_over' => $left,
                'per_mentor' => array_map(static fn ($mid, $l) => ['mentor_id' => $mid, 'added' => $l['added'], 'mentee_count' => $l['count'], 'max_mentees' => $l['max']], array_keys($load), $load)];
        });
        $this->log($actor, 'CREATE', 0, [], $filters + ['allocated' => $result['allocated']], 'Mentors allocated in bulk');

        return $result;
    }

    /** {reason, to_date?} — welfare office. */
    public function endAllocation(array $actor, int $id, array $input): array
    {
        $this->assertSupportReady($actor);
        $this->assertWelfareOffice($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 300, 'reason', $errors, true, 'Reason');
        $to = $this->date($input['to_date'] ?? ($this->today)(), 'to_date', $errors, true, 'To');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $aid = $this->model->transaction(function () use ($actor, $id, $reason, $to) {
            $this->model->lockWelSettings($actor['branch_id']);
            $a = $this->model->row(UniversityWelfareModel::ALLOCATIONS, ['id' => $id, 'fk_branchID' => $actor['branch_id']], true);
            if ($a === null) {
                throw UniversityException::notFound('Allocation not found.');
            }
            if ($a['to_date'] !== null) {
                throw UniversityException::conflict('This allocation has already ended.', 'ALREADY_ENDED');
            }
            if ($to < $a['from_date']) {
                throw UniversityException::validation(['to_date' => 'To cannot be before the start (' . $a['from_date'] . ').']);
            }
            $this->model->update(UniversityWelfareModel::ALLOCATIONS, ['id' => $id], ['to_date' => $to, 'end_reason' => $reason]);

            return (int) $a['student_academic_id'];
        });
        $this->log($actor, 'UPDATE', $id, [], ['to_date' => $to], 'Mentor allocation ended');
        $rows = array_values(array_filter($this->model->allocations($actor['branch_id'], ['academic_id' => $aid]), static fn ($r) => (int) $r['id'] === $id));

        return $this->presentAllocation($rows[0]);
    }

    // ------------------------------------------------------------------ mentor's own work

    private function requireMentor(array $actor): array
    {
        $m = $this->myMentor($actor);
        if ($m === null) {
            throw new UniversityException(403, 'Only an active mentor can do this.', 'NOT_A_MENTOR');
        }

        return $m;
    }

    /** "My mentees": open allocations of the actor with attendance shortage, latest result, last meeting and open concerns. */
    public function myMentees(array $actor): array
    {
        $this->assertSupportReady($actor);
        $m = $this->requireMentor($actor);
        $b = $actor['branch_id'];
        $concerns = [];
        foreach ($this->model->concerns($b, ['mentor_id' => (int) $m['id'], 'status' => 'open']) as $c) {
            $concerns[(int) $c['student_academic_id']] = ($concerns[(int) $c['student_academic_id']] ?? 0) + 1;
        }
        $lastMet = [];
        foreach ($this->model->meetingsOf($b, ['mentor_id' => (int) $m['id']]) as $mt) {
            foreach ($this->model->meetingStudentIds((int) $mt['id']) as $sid) {
                $lastMet[$sid] ??= $mt['meeting_date'];
            }
        }
        $rows = [];
        foreach ($this->model->allocations($b, ['mentor_id' => (int) $m['id'], 'open' => true]) as $a) {
            $aid = (int) $a['student_academic_id'];
            $rows[] = $this->presentAllocation($a) + $this->model->menteeSnapshot($aid) + ['last_meeting' => $lastMet[$aid] ?? null, 'open_concerns' => $concerns[$aid] ?? 0];
        }

        return ['mentor' => $this->presentMentor($m), 'mentees' => $rows];
    }

    /** (?mentor_id office, ?student_academic_id, from, to) — the mentor's own meetings with the private note; the office sees all without it. */
    public function meetings(array $actor, array $f): array
    {
        $this->assertSupportReady($actor);
        $office = $this->isWelfareOffice($actor);
        $mine = $this->myMentor($actor);
        if (!$office && $mine === null) {
            throw new UniversityException(403, 'Only a mentor or the welfare office can see mentoring meetings.', 'FORBIDDEN');
        }
        $errors = [];
        $filters = [];
        if (!empty($f['from'])) {
            $filters['from'] = $this->date($f['from'], 'from', $errors, false, 'From');
        }
        if (!empty($f['to'])) {
            $filters['to'] = $this->date($f['to'], 'to', $errors, false, 'To');
        }
        if (!empty($f['student_academic_id'])) {
            $filters['academic_id'] = self::id($f['student_academic_id']);
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if (!$office || (empty($f['mentor_id']) && $mine !== null && !empty($f['mine']))) {
            $filters['mentor_id'] = (int) $mine['id'];
        } elseif (!empty($f['mentor_id'])) {
            $filters['mentor_id'] = self::id($f['mentor_id']);
        }
        $mineId = $mine === null ? 0 : (int) $mine['id'];

        return array_map(fn ($m) => $this->presentMeeting($m, (int) $m['mentor_id'] === $mineId), $this->model->meetingsOf($actor['branch_id'], $filters));
    }

    /** {meeting_date, kind, mode, points, action_agreed?, private_note?, student_academic_ids[]} — a mentor, for students allocated to them on that date. */
    public function addMeeting(array $actor, array $input): array
    {
        $this->assertSupportReady($actor);
        $m = $this->requireMentor($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $date = $this->date($input['meeting_date'] ?? ($this->today)(), 'meeting_date', $errors, true, 'Meeting date');
        if ($date !== null && $date > ($this->today)()) {
            $errors['meeting_date'] = 'A meeting is recorded after it is held.';
        }
        $kind = $this->choice($input['kind'] ?? null, self::MEETING_KINDS, 'kind', $errors, 'individual', 'Kind');
        $mode = $this->choice($input['mode'] ?? null, self::MODES, 'mode', $errors, 'in_person', 'Mode');
        $points = $this->longText($input['points'] ?? null, 5000, 'points', $errors, true, 'Points discussed');
        $agreed = $this->text($input['action_agreed'] ?? null, 1000, 'action_agreed', $errors, false, 'Action agreed');
        $private = $this->longText($input['private_note'] ?? null, 5000, 'private_note', $errors, false, 'Private note');
        $sids = array_values(array_unique(array_filter(array_map([self::class, 'id'], is_array($input['student_academic_ids'] ?? null) ? $input['student_academic_ids'] : []))));
        if ($sids === []) {
            $errors['student_academic_ids'] = 'Choose the students present.';
        } elseif ($kind === 'individual' && count($sids) !== 1) {
            $errors['student_academic_ids'] = 'An individual meeting has one student; record a group meeting for more.';
        }
        if ($errors === [] && $date !== null) {
            foreach ($sids as $sid) {
                if (!$this->wasMentee((int) $m['id'], $sid, $date)) {
                    $errors['student_academic_ids'] = 'Student record ' . $sid . ' was not your mentee on ' . $date . '.';
                    break;
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $m, $date, $kind, $mode, $points, $agreed, $private, $sids) {
            $id = $this->model->insert(UniversityWelfareModel::MEETINGS_W, ['fk_branchID' => $b, 'mentor_id' => (int) $m['id'], 'meeting_date' => $date, 'kind' => $kind,
                'mode' => $mode, 'points' => $points, 'action_agreed' => $agreed, 'private_note' => $private, 'recorded_by' => (int) $actor['id']]);
            foreach ($sids as $sid) {
                $this->model->insert(UniversityWelfareModel::MEETING_STUDENTS, ['meeting_id' => $id, 'student_academic_id' => $sid]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['students' => count($sids)], 'Mentoring meeting recorded');

        return $this->presentMeeting($this->model->row(UniversityWelfareModel::MEETINGS_W, ['id' => $id]), true);
    }

    private function wasMentee(int $mentorId, int $academicId, string $date): bool
    {
        foreach ($this->model->rows(UniversityWelfareModel::ALLOCATIONS, ['mentor_id' => $mentorId, 'student_academic_id' => $academicId]) as $a) {
            if ($a['from_date'] <= $date && ($a['to_date'] === null || $a['to_date'] >= $date)) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------ concerns

    /** (?status, ?referral, ?mentor_id office) — the mentor's own concerns; the office sees all. */
    public function concerns(array $actor, array $f): array
    {
        $this->assertSupportReady($actor);
        $office = $this->isWelfareOffice($actor);
        $mine = $this->myMentor($actor);
        if (!$office && $mine === null) {
            throw new UniversityException(403, 'Only a mentor or the welfare office can see concerns.', 'FORBIDDEN');
        }
        $errors = [];
        $filters = [];
        if (!empty($f['status'])) {
            $filters['status'] = $this->choice($f['status'], ['open', 'closed'], 'status', $errors, null, 'Status');
        }
        if (!empty($f['referral'])) {
            $filters['referral'] = $this->choice($f['referral'], self::REFERRALS, 'referral', $errors, null, 'Referral');
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if (!$office) {
            $filters['mentor_id'] = (int) $mine['id'];
        } elseif (!empty($f['mentor_id'])) {
            $filters['mentor_id'] = self::id($f['mentor_id']);
        }

        return array_map([$this, 'presentConcern'], $this->model->concerns($actor['branch_id'], $filters));
    }

    /**
     * {student_academic_id, category, details, referral?, urgent?} — the student's current mentor, or the welfare office. A counselling referral opens a
     * counselling request (the details stay with the concern; the counsellor sees only the category and who referred).
     */
    public function raiseConcern(array $actor, array $input): array
    {
        $this->assertSupportReady($actor);
        $b = $actor['branch_id'];
        $mine = $this->myMentor($actor);
        $office = $this->isWelfareOffice($actor);
        $errors = [];
        $aid = self::id($input['student_academic_id'] ?? null);
        $ac = $aid === null ? null : $this->model->row('uni_student_academic', ['id' => $aid, 'fk_branchID' => $b]);
        if ($ac === null) {
            $errors['student_academic_id'] = 'Choose the student.';
        }
        $category = $this->choice($input['category'] ?? null, self::CONCERN_CATEGORIES, 'category', $errors, null, 'Category');
        $details = $this->text($input['details'] ?? null, 2000, 'details', $errors, true, 'Details');
        $referral = $this->choice($input['referral'] ?? null, self::REFERRALS, 'referral', $errors, 'none', 'Referral');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $open = $this->model->openAllocation($aid);
        $asMentor = $mine !== null && $open !== null && (int) $open['mentor_id'] === (int) $mine['id'];
        if (!$asMentor && !$office) {
            throw new UniversityException(403, 'Only the student\'s mentor or the welfare office can raise a concern.', 'FORBIDDEN');
        }
        $id = $this->model->transaction(function () use ($actor, $b, $asMentor, $mine, $ac, $aid, $category, $details, $referral, $input) {
            $this->model->lockWelSettings($b);
            $req = null;
            if ($referral === 'counselling') {
                $req = $this->openReferral($actor, $b, (int) $ac['student_id'], $asMentor ? 'mentor' : 'welfare_office', null, self::REFER_AS[$category], self::flag($input['urgent'] ?? 0) === 1, null);
            }
            $id = $this->model->insert(UniversityWelfareModel::CONCERNS, ['fk_branchID' => $b, 'mentor_id' => $asMentor ? (int) $mine['id'] : null, 'student_academic_id' => $aid,
                'category' => $category, 'details' => $details, 'referral' => $referral, 'counsel_request_id' => $req, 'raised_by' => (int) $actor['id']]);
            if ($req !== null) {
                $this->model->update(UniversityWelfareModel::COUNSEL_REQUESTS, ['id' => $req], ['source_ref_id' => $id]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['category' => $category, 'referral' => $referral], 'Mentoring concern raised');

        return $this->presentConcern($this->model->concerns($b, ['ids' => [$id]])[0]);
    }

    /** {note} — the mentor who raised it, or the welfare office. */
    public function closeConcern(array $actor, int $id, array $input): array
    {
        $this->assertSupportReady($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $note = $this->text($input['note'] ?? null, 1000, 'note', $errors, true, 'Closing note');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $b, $id, $note) {
            $this->model->lockWelSettings($b);
            $c = $this->model->row(UniversityWelfareModel::CONCERNS, ['id' => $id, 'fk_branchID' => $b], true);
            $mine = $this->myMentor($actor);
            if ($c === null || (!$this->isWelfareOffice($actor) && ($mine === null || (int) $c['mentor_id'] !== (int) $mine['id']))) {
                throw UniversityException::notFound('Concern not found.');
            }
            if ($c['status'] === 'closed') {
                throw UniversityException::conflict('This concern is already closed.', 'ALREADY_CLOSED');
            }
            $this->model->update(UniversityWelfareModel::CONCERNS, ['id' => $id], ['status' => 'closed', 'close_note' => $note, 'closed_at' => ($this->now)()]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'closed'], 'Mentoring concern closed');

        return $this->presentConcern($this->model->concerns($b, ['ids' => [$id]])[0]);
    }

    // ------------------------------------------------------------------ student and report

    /** The student's current mentor and the meetings they were at (no private notes). */
    public function mine(array $actor): array
    {
        $this->assertSupportReady($actor, true);
        $ac = $this->model->academicOfStudent($actor['branch_id'], (int) $actor['id']);
        if ($ac === null) {
            return ['mentor' => null, 'meetings' => []];
        }
        $open = $this->model->openAllocation((int) $ac['id']);
        $meetings = array_map(static fn ($m) => ['meeting_date' => $m['meeting_date'], 'kind' => $m['kind'], 'mode' => $m['mode'], 'points' => $m['points'],
            'action_agreed' => $m['action_agreed']], $this->model->meetingsOf($actor['branch_id'], ['academic_id' => (int) $ac['id']]));

        return ['mentor' => $open === null ? null : ['name' => trim($open['staff_first'] . ' ' . $open['staff_last']), 'email' => $open['staff_email'], 'phone' => $open['staff_phone'],
            'from_date' => $open['from_date']], 'meetings' => $meetings];
    }

    /** (from?, to?) — welfare office: mentor:mentee ratio (NAAC 2.3.3), meetings per mentor in the period, open concerns by category. */
    public function report(array $actor, array $f): array
    {
        $this->assertSupportReady($actor);
        $this->assertWelfareOffice($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $to = $this->date($f['to'] ?? null, 'to', $errors, false, 'To') ?? ($this->today)();
        $from = $this->date($f['from'] ?? null, 'from', $errors, false, 'From') ?? self::addMonths($to, -12);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $mentors = $this->model->mentors($b, ['active' => 1]);
        $meetings = [];
        foreach ($this->model->meetingsOf($b, ['from' => $from, 'to' => $to]) as $m) {
            $meetings[(int) $m['mentor_id']] = ($meetings[(int) $m['mentor_id']] ?? 0) + 1;
        }
        $mentees = array_sum(array_map(static fn ($m) => (int) $m['mentee_count'], $mentors));
        $active = $this->model->count('uni_student_academic', ['fk_branchID' => $b, 'status' => 'active']);
        $byCat = array_fill_keys(self::CONCERN_CATEGORIES, 0);
        foreach ($this->model->concerns($b, ['status' => 'open']) as $c) {
            $byCat[$c['category']]++;
        }

        return ['from' => $from, 'to' => $to, 'active_mentors' => count($mentors), 'active_students' => $active, 'allocated_students' => $mentees,
            'unallocated_students' => $active - $mentees, 'ratio' => count($mentors) === 0 ? null : '1:' . round($active / count($mentors), 1),
            'mentors' => array_map(fn ($m) => $this->presentMentor($m) + ['meetings' => $meetings[(int) $m['id']] ?? 0], $mentors), 'open_concerns' => $byCat];
    }
}
