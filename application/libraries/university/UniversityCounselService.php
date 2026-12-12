<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityWelfareSupport.php';

/**
 * U12b counselling (U12-Q8). A student asks for an appointment ("My welfare");
 * a mentor (concern), the welfare office or a counselling penalty refers them.
 * Counsellors (position counsellor) see every request, urgent first, take one,
 * record sessions and close or decline it. A student's request text and every
 * session note are encrypted with the M18 case key (UNICASE_SECRET_KEY) and
 * read only by counsellors. The referrer sees status, "seen on" and the
 * closing note; the welfare office sees counts only; the student sees the
 * status of their own requests, never notes.
 */
class UniversityCounselService
{
    use UniversityWelfareSupport;

    public const CATEGORIES = ['academic', 'stress', 'family', 'relationship', 'health', 'career', 'other'];
    public const MODES = ['in_person', 'online', 'phone'];
    private const OPEN = ['requested', 'in_progress'];

    private $model;
    private $audit;
    private $today;
    private $now;
    private $vault;
    private ?string $fileRoot = null;
    private $workflow = null;
    private $pdf = null;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null, $vault = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->vault = $vault;
        $this->auditModule = 'UniversityWelfare';
    }

    private function assertKey(): void
    {
        if ($this->vault === null || !$this->vault->configured()) {
            throw UniversityException::conflict('Counselling notes need the case key (' . UniversityCaseVault::ENV_KEY . ') on the server. Please contact support.', 'NOT_CONFIGURED');
        }
    }

    private function assertCounsellor(array $actor): void
    {
        if (!$this->isCounsellor($actor)) {
            throw new UniversityException(403, 'Only a counsellor can do this.', 'FORBIDDEN');
        }
    }

    /** What a referrer or the student sees: no request text, no notes. */
    private function presentStatus(array $r): array
    {
        return ['id' => (int) $r['id'], 'student_id' => (int) $r['student_id'], 'source' => $r['source'], 'category' => $r['category'], 'urgent' => (int) $r['urgent'] === 1,
            'status' => $r['status'], 'last_seen_on' => $r['last_seen_on'], 'close_note' => $r['close_note'], 'closed_at' => $r['closed_at'], 'created_at' => $r['created_at']];
    }

    private function presentForCounsellor(array $r, bool $full): array
    {
        $out = $this->presentStatus($r) + ['student_name' => trim($r['firstname'] . ' ' . $r['lastname']), 'admission_no' => $r['admission_no'],
            'source_ref_id' => self::intOrNull($r['source_ref_id']), 'assigned_staff_id' => self::intOrNull($r['assigned_staff_id']),
            'referred_by_type' => $r['referred_by_type'], 'referred_by' => self::intOrNull($r['referred_by'])];
        $names = $this->model->staffNames(array_filter([(int) $r['assigned_staff_id'], $r['referred_by_type'] === 'student' ? 0 : (int) $r['referred_by']]));
        $out['assigned_to'] = $names[(int) $r['assigned_staff_id']] ?? null;
        $out['referred_by_name'] = $r['referred_by_type'] === 'student' ? null : ($names[(int) $r['referred_by']] ?? null);
        if ($full) {
            $out['request_text'] = $this->unseal($r['request_text'], $r['is_encrypted']);
            $sessions = $this->model->counselSessions((int) $r['id']);
            $staff = $this->model->staffNames(array_map(static fn ($s) => (int) $s['counsellor_staff_id'], $sessions));
            $out['sessions'] = array_map(fn ($s) => ['id' => (int) $s['id'], 'counsellor_staff_id' => (int) $s['counsellor_staff_id'],
                'counsellor' => $staff[(int) $s['counsellor_staff_id']] ?? null, 'session_date' => $s['session_date'], 'mode' => $s['mode'],
                'notes' => $this->unseal($s['notes'], $s['is_encrypted']), 'next_date' => $s['next_date']], $sessions);
        }

        return $out;
    }

    // ------------------------------------------------------------------ requests

    /** {category, text?, urgent?} — a student for themselves; one open request at a time. The text is encrypted. */
    public function request(array $actor, array $input): array
    {
        $this->assertSupportReady($actor, true);
        if (!self::isStudent($actor)) {
            throw new UniversityException(403, 'Only a student asks for an appointment; staff refer a student.', 'FORBIDDEN');
        }
        $b = $actor['branch_id'];
        $errors = [];
        $category = $this->choice($input['category'] ?? null, self::CATEGORIES, 'category', $errors, 'other', 'Category');
        $text = $this->longText($input['text'] ?? null, 5000, 'text', $errors, false, 'What you would like to talk about');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($text !== null) {
            $this->assertKey();
        }
        $sid = (int) $actor['id'];
        $id = $this->model->transaction(function () use ($b, $sid, $category, $text, $input) {
            $this->model->lockWelSettings($b);
            foreach ($this->model->counselRequests($b, ['student_id' => $sid, 'source' => 'self']) as $r) {
                if (in_array($r['status'], self::OPEN, true)) {
                    throw UniversityException::conflict('You already have an open counselling request.', 'ALREADY_OPEN');
                }
            }

            return $this->model->insert(UniversityWelfareModel::COUNSEL_REQUESTS, ['fk_branchID' => $b, 'student_id' => $sid, 'source' => 'self', 'category' => $category,
                'request_text' => $text === null ? null : $this->vault->encryptText($text), 'is_encrypted' => $text === null ? 0 : 1, 'urgent' => self::flag($input['urgent'] ?? 0),
                'status' => 'requested', 'referred_by' => $sid, 'referred_by_type' => 'student', 'created_at' => ($this->now)()]);
        });
        $this->log($actor, 'CREATE', $id, [], ['category' => $category], 'Counselling requested');

        return $this->presentStatus($this->model->counselRequest($b, $id));
    }

    /**
     * {student_id, category, urgent?, note?} — the welfare office, or the student's current mentor (a mentor usually refers through a concern). The note is
     * not confidential (the counsellor and the referrer see it); do not write personal details in it.
     */
    public function refer(array $actor, array $input): array
    {
        $this->assertSupportReady($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $sid = self::id($input['student_id'] ?? null);
        if ($sid === null || $this->model->studentRow($sid) === null) {
            $errors['student_id'] = 'Choose the student.';
        }
        $category = $this->choice($input['category'] ?? null, self::CATEGORIES, 'category', $errors, 'other', 'Category');
        $note = $this->text($input['note'] ?? null, 1000, 'note', $errors, false, 'Note');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $source = null;
        if ($this->isWelfareOffice($actor)) {
            $source = 'welfare_office';
        } else {
            $mine = $this->myMentor($actor);
            $ac = $this->model->academicOfStudent($b, $sid);
            $open = $ac === null ? null : $this->model->openAllocation((int) $ac['id']);
            if ($mine !== null && $open !== null && (int) $open['mentor_id'] === (int) $mine['id']) {
                $source = 'mentor';
            }
        }
        if ($source === null) {
            throw new UniversityException(403, 'Only the welfare office or the student\'s mentor can refer a student to counselling.', 'FORBIDDEN');
        }
        $id = $this->model->transaction(function () use ($actor, $b, $sid, $source, $category, $input, $note) {
            $this->model->lockWelSettings($b);

            return $this->openReferral($actor, $b, $sid, $source, null, $category, self::flag($input['urgent'] ?? 0) === 1, $note);
        });
        $this->log($actor, 'CREATE', $id, [], ['source' => $source, 'category' => $category], 'Student referred to counselling');

        return $this->presentStatus($this->model->counselRequest($b, $id));
    }

    /** (?status, ?mine=1) — counsellors: every request, urgent first. */
    public function list(array $actor, array $f): array
    {
        $this->assertSupportReady($actor);
        $this->assertCounsellor($actor);
        $errors = [];
        $filters = [];
        if (!empty($f['status'])) {
            $filters['status'] = $this->choice($f['status'], ['requested', 'in_progress', 'closed', 'declined'], 'status', $errors, null, 'Status');
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $rows = $this->model->counselRequests($actor['branch_id'], $filters);
        if (!empty($f['mine']) && $f['mine'] !== '0') {
            $rows = array_values(array_filter($rows, static fn ($r) => (int) $r['assigned_staff_id'] === (int) $actor['id']));
        }
        if (empty($filters['status'])) {
            usort($rows, static fn ($a, $b) => [in_array($a['status'], self::OPEN, true) ? 0 : 1, -(int) $a['urgent'], (int) $a['id']]
                <=> [in_array($b['status'], self::OPEN, true) ? 0 : 1, -(int) $b['urgent'], (int) $b['id']]);
        }

        return array_map(fn ($r) => $this->presentForCounsellor($r, false), $rows);
    }

    /** One request: a counsellor sees the text and the sessions; the referrer and the student see the status only; anyone else gets "not found". */
    public function get(array $actor, int $id): array
    {
        $this->assertSupportReady($actor, true);
        $r = $this->model->counselRequest($actor['branch_id'], $id);
        if ($r !== null && !self::isStudent($actor) && $this->isCounsellor($actor)) {
            $this->log($actor, 'VIEW', $id, [], [], 'Counselling record opened');

            return $this->presentForCounsellor($r, true);
        }
        if ($r !== null && (self::isStudent($actor) ? (int) $r['student_id'] === (int) $actor['id']
                : ($r['referred_by_type'] !== 'student' && $r['referred_by_type'] !== 'system' && (int) $r['referred_by'] === (int) $actor['id']))) {
            return $this->presentStatus($r);
        }
        throw UniversityException::notFound('Counselling request not found.');
    }

    private function requireOpen(array $actor, int $id): array
    {
        $r = $this->model->counselRequest($actor['branch_id'], $id, true);
        if ($r === null) {
            throw UniversityException::notFound('Counselling request not found.');
        }
        if (!in_array($r['status'], self::OPEN, true)) {
            throw UniversityException::conflict('This request is ' . $r['status'] . '.', 'WRONG_STATUS');
        }

        return $r;
    }

    /** A counsellor takes a request (or takes over one another counsellor holds). */
    public function take(array $actor, int $id): array
    {
        $this->assertSupportReady($actor);
        $this->assertCounsellor($actor);
        $this->model->transaction(function () use ($actor, $id) {
            $this->model->lockWelSettings($actor['branch_id']);
            $r = $this->requireOpen($actor, $id);
            if ((int) $r['assigned_staff_id'] === (int) $actor['id']) {
                throw UniversityException::conflict('You already hold this request.', 'ALREADY_HELD');
            }
            $this->model->update(UniversityWelfareModel::COUNSEL_REQUESTS, ['id' => $id], ['status' => 'in_progress', 'assigned_staff_id' => (int) $actor['id']]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['assigned_staff_id' => (int) $actor['id']], 'Counselling request taken');

        return $this->presentForCounsellor($this->model->counselRequest($actor['branch_id'], $id), true);
    }

    /** {session_date, mode, notes, next_date?} — the counsellor holding the request (a requested one is taken first). Notes are encrypted. */
    public function addSession(array $actor, int $id, array $input): array
    {
        $this->assertSupportReady($actor);
        $this->assertCounsellor($actor);
        $errors = [];
        $date = $this->date($input['session_date'] ?? ($this->today)(), 'session_date', $errors, true, 'Session date');
        if ($date !== null && $date > ($this->today)()) {
            $errors['session_date'] = 'A session is recorded after it is held.';
        }
        $mode = $this->choice($input['mode'] ?? null, self::MODES, 'mode', $errors, 'in_person', 'Mode');
        $notes = $this->longText($input['notes'] ?? null, 20000, 'notes', $errors, true, 'Notes');
        $next = $this->date($input['next_date'] ?? null, 'next_date', $errors, false, 'Next session');
        if ($next !== null && $date !== null && $next <= $date) {
            $errors['next_date'] = 'The next session must be after this one.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->assertKey();
        $this->model->transaction(function () use ($actor, $id, $date, $mode, $notes, $next) {
            $this->model->lockWelSettings($actor['branch_id']);
            $r = $this->requireOpen($actor, $id);
            if ($r['status'] === 'in_progress' && (int) $r['assigned_staff_id'] !== (int) $actor['id']) {
                throw UniversityException::conflict('Another counsellor holds this request; take it over first.', 'HELD_BY_OTHER');
            }
            $this->model->insert(UniversityWelfareModel::COUNSEL_SESSIONS, ['request_id' => $id, 'counsellor_staff_id' => (int) $actor['id'], 'session_date' => $date, 'mode' => $mode,
                'notes' => $this->vault->encryptText($notes), 'is_encrypted' => 1, 'next_date' => $next, 'created_at' => ($this->now)()]);
            $this->model->update(UniversityWelfareModel::COUNSEL_REQUESTS, ['id' => $id], ['status' => 'in_progress', 'assigned_staff_id' => (int) $actor['id'],
                'last_seen_on' => $r['last_seen_on'] === null || $r['last_seen_on'] < $date ? $date : $r['last_seen_on']]);

            return true;
        });
        $this->log($actor, 'CREATE', $id, [], ['session_date' => $date], 'Counselling session recorded');

        return $this->presentForCounsellor($this->model->counselRequest($actor['branch_id'], $id), true);
    }

    /** close | decline {note} — a counsellor. The note is not confidential (the referrer and the student see it). */
    public function finish(array $actor, int $id, string $action, array $input): array
    {
        $this->assertSupportReady($actor);
        $this->assertCounsellor($actor);
        $errors = [];
        $note = $this->text($input['note'] ?? null, 500, 'note', $errors, $action === 'decline', 'Note');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $action, $note) {
            $this->model->lockWelSettings($actor['branch_id']);
            $r = $this->requireOpen($actor, $id);
            if ($r['status'] === 'in_progress' && (int) $r['assigned_staff_id'] !== (int) $actor['id']) {
                throw UniversityException::conflict('Another counsellor holds this request; take it over first.', 'HELD_BY_OTHER');
            }
            $this->model->update(UniversityWelfareModel::COUNSEL_REQUESTS, ['id' => $id], ['status' => $action === 'close' ? 'closed' : 'declined',
                'assigned_staff_id' => (int) $actor['id'], 'close_note' => $note, 'closed_at' => ($this->now)()]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => $action === 'close' ? 'closed' : 'declined'], 'Counselling request ' . ($action === 'close' ? 'closed' : 'declined'));

        return $this->presentForCounsellor($this->model->counselRequest($actor['branch_id'], $id), false);
    }

    // ------------------------------------------------------------------ others

    /** The student's own requests (status only). */
    public function mine(array $actor): array
    {
        $this->assertSupportReady($actor, true);
        if (!self::isStudent($actor)) {
            throw new UniversityException(403, 'Only a student login has counselling requests of its own.', 'FORBIDDEN');
        }

        return array_map([$this, 'presentStatus'], $this->model->counselRequests($actor['branch_id'], ['student_id' => (int) $actor['id']]));
    }

    /** Requests the actor referred (status only), with the student's name. */
    public function referred(array $actor): array
    {
        $this->assertSupportReady($actor);

        return array_map(fn ($r) => $this->presentStatus($r) + ['student_name' => trim($r['firstname'] . ' ' . $r['lastname'])],
            $this->model->counselRequests($actor['branch_id'], ['referred_by' => (int) $actor['id'], 'referred_by_type' => self::actorType($actor)]));
    }

    /** (from?, to?) — welfare office or counsellors: counts by category, month, source and status; no names, no notes. */
    public function stats(array $actor, array $f): array
    {
        $this->assertSupportReady($actor);
        if (!$this->isWelfareOffice($actor) && !$this->isCounsellor($actor)) {
            throw new UniversityException(403, 'Only the welfare office or a counsellor can see counselling figures.', 'FORBIDDEN');
        }
        $errors = [];
        $to = $this->date($f['to'] ?? null, 'to', $errors, false, 'To') ?? ($this->today)();
        $from = $this->date($f['from'] ?? null, 'from', $errors, false, 'From') ?? self::addMonths($to, -12);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $out = ['from' => $from, 'to' => $to, 'requests' => 0, 'students' => 0, 'sessions' => 0, 'by_category' => array_fill_keys(self::CATEGORIES, 0),
            'by_source' => ['self' => 0, 'mentor' => 0, 'welfare_office' => 0, 'penalty' => 0], 'by_status' => ['requested' => 0, 'in_progress' => 0, 'closed' => 0, 'declined' => 0],
            'by_month' => []];
        $students = [];
        foreach ($this->model->counselRequests($actor['branch_id']) as $r) {
            $day = substr((string) $r['created_at'], 0, 10);
            if ($day < $from || $day > $to) {
                continue;
            }
            $out['requests']++;
            $students[(int) $r['student_id']] = true;
            $out['by_category'][$r['category']]++;
            $out['by_source'][$r['source']]++;
            $out['by_status'][$r['status']]++;
            $month = substr($day, 0, 7);
            $out['by_month'][$month] = ($out['by_month'][$month] ?? 0) + 1;
            $out['sessions'] += count($this->model->counselSessions((int) $r['id']));
        }
        ksort($out['by_month']);
        $out['students'] = count($students);

        return $out;
    }
}
