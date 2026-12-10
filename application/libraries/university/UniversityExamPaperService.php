<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExamMarksSupport.php';
require_once __DIR__ . '/UniversityExamVault.php';
require_once __DIR__ . '/UniversityScopeService.php';

/**
 * Examiners, appointments and question papers (module U5b, E5b-Q3, Q4).
 *
 * - One examiner register (staff, or external people without a login).
 *   Examiners are appointed per paper as setter, moderator, evaluator or
 *   practical examiner with a rate (default: the session rate for the role).
 *   A setter cannot moderate the same paper; teaching the course is a warning.
 * - Question-paper sets (A, B, …) are PDFs, encrypted in the exam vault.
 *   Setters upload their own sets (the exam office uploads for external
 *   setters, marked on_behalf); a moderator approves or returns them; a
 *   returned set is replaced by a new version. The exam office chooses one
 *   approved set (or lets the system pick at random). From qp_release_minutes
 *   before the slot (or an early release) the chief superintendent of each
 *   centre seating the paper can download it. Every upload, download, choice
 *   and release is in univexam_qp_access_log.
 * - Only the exam office sees who set which set and which set was chosen.
 */
final class UniversityExamPaperService
{
    use UniversityExamMarksSupport;

    public const ROLES = ['setter', 'moderator', 'evaluator', 'practical_internal', 'practical_external'];
    private const THEORY_ROLES = ['setter', 'moderator', 'evaluator'];
    private const RATE_COLUMN = ['setter' => 'rate_setter', 'moderator' => 'rate_moderator', 'evaluator' => 'rate_evaluator', 'practical_internal' => 'rate_practical', 'practical_external' => 'rate_practical'];
    private const MAX_PAPER_BYTES = 20 * 1048576;

    private $model;
    private UniversityScopeService $scopes;
    private ?UniversityExamVault $vault;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, UniversityScopeService $scopes, ?UniversityExamVault $vault, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->vault = $vault;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    // ------------------------------------------------------------ examiners

    /** Filters: q, status, external (1 / 0). Exam office. */
    public function examiners(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $clean = [];
        if (in_array($filters['status'] ?? null, ['active', 'inactive'], true)) {
            $clean['status'] = $filters['status'];
        }
        if (in_array($filters['external'] ?? null, ['0', '1'], true)) {
            $clean['external'] = $filters['external'] === '1';
        }
        if (is_string($filters['q'] ?? null) && trim($filters['q']) !== '') {
            $clean['q'] = mb_substr(trim($filters['q']), 0, 60);
        }

        return array_map(fn ($e) => $this->presentExaminer($e), $this->model->examiners($actor['branch_id'], $clean));
    }

    private function presentExaminer(array $e): array
    {
        return [
            'id' => (int) $e['id'], 'staff_id' => $e['staff_id'] === null ? null : (int) $e['staff_id'], 'external' => $e['staff_id'] === null,
            'employee_id' => $e['employee_id'] ?? null, 'name' => $e['name'], 'institution' => $e['institution'], 'designation' => $e['designation'],
            'email' => $e['email'], 'mobile' => $e['mobile'], 'status' => $e['status'],
        ];
    }

    /** {staff_id} for staff, or {name, institution?, designation?, email?, mobile?} for an external person; status on update. */
    public function saveExaminer(array $actor, ?int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $current = null;
        if ($id !== null) {
            $current = $this->model->examiners($actor['branch_id'], ['id' => $id])[0] ?? null;
            if ($current === null) {
                throw UniversityException::notFound('Examiner not found.');
            }
        }
        $errors = [];
        $staff = null;
        $staffId = $current === null ? $this->idOf($input['staff_id'] ?? null) : ($current['staff_id'] === null ? null : (int) $current['staff_id']);
        if ($current === null && $staffId !== null) {
            $staff = $this->model->staffMember($actor['branch_id'], $staffId);
            if ($staff === null) {
                $errors['staff_id'] = 'Choose a staff member of this institution.';
            } elseif ($this->model->examinerOfStaff($actor['branch_id'], $staffId) !== null) {
                $errors['staff_id'] = 'This staff member is already in the examiner register.';
            }
        }
        $pick = fn (string $field) => array_key_exists($field, $input) ? $input[$field] : ($current[$field] ?? null);
        $name = $staff !== null ? trim($staff['name'] . ' ' . ($staff['surname'] ?? '')) : $this->text($pick('name'), 150, 'name', $errors, $staffId === null, 'Name');
        $data = [
            'name' => $name ?? ($current['name'] ?? ''),
            'institution' => $this->text($pick('institution'), 200, 'institution', $errors, false, 'Institution'),
            'designation' => $this->text($pick('designation'), 100, 'designation', $errors, false, 'Designation'),
            'email' => $this->text($pick('email'), 150, 'email', $errors, false, 'Email'),
            'mobile' => $this->text($pick('mobile'), 20, 'mobile', $errors, false, 'Mobile'),
            'status' => $this->choice($pick('status'), ['active', 'inactive'], 'status', $errors, 'active'),
        ];
        if ($data['email'] !== null && filter_var($data['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if ($data['mobile'] !== null && !preg_match('/^\+?[0-9 \-]{6,20}$/', $data['mobile'])) {
            $errors['mobile'] = 'Enter a valid mobile number.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($current === null) {
            $id = $this->model->insert('univexam_examiners', $data + ['fk_branchID' => $actor['branch_id'], 'staff_id' => $staffId, 'created_by' => $actor['id']]);
            $this->log($actor, 'CREATE', $id, [], $data + ['staff_id' => $staffId], 'Examiner added');
        } else {
            $this->model->update('univexam_examiners', $id, $data);
            $this->log($actor, 'UPDATE', $id, array_intersect_key($current, $data), $data, 'Examiner updated');
        }

        return $this->presentExaminer($this->model->examiners($actor['branch_id'], ['id' => $id])[0]);
    }

    // --------------------------------------------------------- appointments

    /** Filters: paper_id, role. Exam office. */
    public function appointments(array $actor, int $sessionId, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);
        $clean = [];
        if (($paperId = $this->idOf($filters['paper_id'] ?? null)) !== null) {
            $clean['paper_id'] = $paperId;
        }
        if (in_array($filters['role'] ?? null, self::ROLES, true)) {
            $clean['role'] = $filters['role'];
        }

        return array_map(fn ($a) => $this->presentAppointment($a), $this->model->appointments($sessionId, $clean));
    }

    private function presentAppointment(array $a): array
    {
        return [
            'id' => (int) $a['id'], 'paper_id' => (int) $a['paper_id'], 'course_code' => $a['course_code'], 'paper_type' => $a['paper_type'],
            'examiner_id' => (int) $a['examiner_id'], 'examiner_name' => $a['examiner_name'], 'institution' => $a['institution'], 'external' => $a['staff_id'] === null,
            'role' => $a['role'], 'rate' => $a['rate'], 'status' => $a['status'], 'confirmed_at' => $a['confirmed_at'], 'remarks' => $a['remarks'],
        ];
    }

    /** {paper_id, examiner_id, role, rate?, remarks?} — exam office. */
    public function appoint(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $errors = [];
        $paper = ($paperId = $this->idOf($input['paper_id'] ?? null)) === null ? null : $this->model->paper($sessionId, $paperId);
        if ($paper === null) {
            $errors['paper_id'] = 'Choose a paper of this session.';
        }
        $examiner = ($examinerId = $this->idOf($input['examiner_id'] ?? null)) === null ? null : ($this->model->examiners($actor['branch_id'], ['id' => $examinerId, 'status' => 'active'])[0] ?? null);
        if ($examiner === null) {
            $errors['examiner_id'] = 'Choose an active examiner.';
        }
        $role = $this->choice($input['role'] ?? null, self::ROLES, 'role', $errors);
        $remarks = $this->text($input['remarks'] ?? null, 255, 'remarks', $errors, false, 'Remarks');
        $rate = $this->money($input['rate'] ?? null, 'rate', $errors, true, 'Rate');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if (in_array($role, self::THEORY_ROLES, true) !== ($paper['paper_type'] === 'theory')) {
            throw UniversityException::validation(['role' => $paper['paper_type'] === 'theory' ? 'A theory paper takes setters, moderators and evaluators.' : 'A practical paper takes practical internal and external examiners.']);
        }
        $existing = $this->model->appointments($sessionId, ['paper_id' => $paperId, 'examiner_id' => $examinerId]);
        foreach ($existing as $e) {
            if ($e['role'] === $role) {
                throw UniversityException::validation(['examiner_id' => $examiner['name'] . ' is already appointed as ' . $role . ' for this paper.']);
            }
            if (in_array($e['role'], ['setter', 'moderator'], true) && in_array($role, ['setter', 'moderator'], true) && $e['status'] === 'active') {
                throw UniversityException::conflict($examiner['name'] . ' is the ' . $e['role'] . ' of this paper and cannot also be its ' . $role . '.', 'SETTER_IS_MODERATOR');
            }
        }
        $warnings = [];
        if ($examiner['staff_id'] !== null && in_array($role, ['moderator', 'evaluator'], true)
            && $this->model->teachesCourse((int) $examiner['staff_id'], (int) $paper['course_id'], $paper['subject_id'] === null ? null : (int) $paper['subject_id'], (int) $session['academy_year_id'], $session['term'])) {
            $warnings[] = ['code' => 'TEACHES_COURSE', 'message' => $examiner['name'] . ' teaches ' . $paper['course_code'] . ' this term.'];
        }
        $data = ['paper_id' => $paperId, 'examiner_id' => $examinerId, 'role' => $role, 'rate' => $rate ?? $session[self::RATE_COLUMN[$role]], 'remarks' => $remarks, 'created_by' => $actor['id']];
        $id = $this->model->insert('univexam_appointments', $data);
        $this->log($actor, 'CREATE', $id, [], $data, 'Examiner appointed');

        return $this->presentAppointment($this->model->findAppointment($sessionId, $id)) + ['warnings' => $warnings];
    }

    /** {rate?, status? (active | withdrawn), remarks?} — exam office. */
    public function updateAppointment(array $actor, int $sessionId, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);
        $current = $this->model->findAppointment($sessionId, $id);
        if ($current === null) {
            throw UniversityException::notFound('Appointment not found.');
        }
        $errors = [];
        $data = [
            'rate' => array_key_exists('rate', $input) ? $this->money($input['rate'], 'rate', $errors, false, 'Rate') : $current['rate'],
            'status' => $this->choice($input['status'] ?? $current['status'], ['active', 'withdrawn'], 'status', $errors),
            'remarks' => array_key_exists('remarks', $input) ? $this->text($input['remarks'], 255, 'remarks', $errors, false, 'Remarks') : $current['remarks'],
        ];
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($data['status'] === 'withdrawn' && $current['status'] === 'active'
            && array_filter($this->model->bundles((int) $current['paper_id']), static fn ($b) => (int) $b['appointment_id'] === $id && $b['status'] === 'assigned') !== []) {
            throw UniversityException::conflict('This evaluator still holds bundles. Move them to another evaluator first.', 'HAS_WORK');
        }
        $this->model->update('univexam_appointments', $id, $data);
        $this->log($actor, 'UPDATE', $id, array_intersect_key($current, $data), $data, 'Examiner appointment updated');

        return $this->presentAppointment($this->model->findAppointment($sessionId, $id));
    }

    public function deleteAppointment(array $actor, int $sessionId, int $id): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);
        $current = $this->model->findAppointment($sessionId, $id);
        if ($current === null) {
            throw UniversityException::notFound('Appointment not found.');
        }
        $moderated = array_filter($this->model->questionSets((int) $current['paper_id']), static fn ($s) => (int) $s['moderator_appointment_id'] === $id);
        if ($this->model->appointmentWork($id) > 0 || $moderated !== [] || array_filter($this->model->bundles((int) $current['paper_id']), static fn ($b) => (int) $b['appointment_id'] === $id) !== []) {
            throw UniversityException::conflict('This examiner has already worked on the paper. Withdraw the appointment instead.', 'IN_USE');
        }
        $this->model->delete('univexam_appointments', $id);
        $this->log($actor, 'DELETE', $id, $this->presentAppointment($current), [], 'Examiner appointment removed');

        return ['id' => $id, 'deleted' => true];
    }

    /** The signed-in staff member's active appointments (setter, moderator, evaluator, practical). */
    public function myAppointments(array $actor): array
    {
        $this->assertReady($actor);
        if (!empty($actor['is_admin'])) {
            return [];
        }

        return array_map(fn ($a) => ['session_id' => (int) $a['session_id'], 'session_name' => $a['session_name']] + $this->presentAppointment($a),
            $this->model->staffAppointments($actor['branch_id'], $actor['id']));
    }

    /** Statement: units x rate per appointment (sets, papers moderated, answer books valued, students marked). format=csv. */
    public function remuneration(array $actor, int $sessionId, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);
        $rows = [];
        $total = 0;
        foreach ($this->model->remunerationUnits($sessionId) as $r) {
            $units = (int) $r['units'];
            if ($units === 0) {
                continue;
            }
            $amount = UniversityExamMarksBuilder::toHundredths($r['rate']) * $units;
            $total += $amount;
            $rows[] = ['appointment_id' => (int) $r['id'], 'examiner_name' => $r['examiner_name'], 'institution' => $r['institution'], 'employee_id' => $r['employee_id'],
                'course_code' => $r['course_code'], 'role' => $r['role'], 'units' => $units, 'rate' => $r['rate'], 'amount' => UniversityExamMarksBuilder::fromHundredths($amount)];
        }
        $result = ['session_id' => $sessionId, 'rows' => $rows, 'total' => UniversityExamMarksBuilder::fromHundredths($total)];
        if (($filters['format'] ?? null) === 'csv') {
            $lines = [['Examiner', 'Institution', 'Employee ID', 'Course', 'Role', 'Units', 'Rate', 'Amount']];
            foreach ($rows as $r) {
                $lines[] = [$r['examiner_name'], $r['institution'], $r['employee_id'], $r['course_code'], $r['role'], $r['units'], $r['rate'], $r['amount']];
            }
            $lines[] = ['Total', '', '', '', '', '', '', $result['total']];
            $result['csv'] = self::csvLines($lines);
        }

        return $result;
    }

    // ------------------------------------------------------- question sets

    /** The actor's active appointments of a role on the paper (staff only). */
    private function ownAppointment(array $actor, int $paperId, string $role): ?array
    {
        if (!empty($actor['is_admin'])) {
            return null;
        }

        return $this->model->staffAppointments($actor['branch_id'], $actor['id'], $paperId, $role)[0] ?? null;
    }

    private function released(array $set, array $paper, array $session): bool
    {
        if (!empty($set['released_at'])) {
            return true;
        }
        if ($paper['exam_date'] === null || $paper['start_time'] === null) {
            return false;
        }
        $opens = strtotime($paper['exam_date'] . ' ' . $paper['start_time']) - 60 * (int) $session['qp_release_minutes'];

        return strtotime(($this->now)()) >= $opens;
    }

    /** Exam office: every set and version. Moderator: current sets without setters. Setter: their own sets. */
    public function questionSets(array $actor, int $sessionId, int $paperId): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $sessionId);
        $paper = $this->requirePaper($session, $paperId);
        $office = $this->isExamOffice($actor);
        $setter = $office ? null : $this->ownAppointment($actor, $paperId, 'setter');
        $moderator = $office ? null : $this->ownAppointment($actor, $paperId, 'moderator');
        if (!$office && $setter === null && $moderator === null) {
            throw new UniversityException(403, 'Only the exam office and the paper\'s setters and moderators can see its question sets.', 'FORBIDDEN');
        }
        $out = [];
        foreach ($this->model->questionSets($paperId) as $s) {
            $own = $setter !== null && (int) $s['setter_appointment_id'] === (int) $setter['id'];
            if (!$office && !$own && ($moderator === null || $s['status'] === 'superseded')) {
                continue;
            }
            $row = ['id' => (int) $s['id'], 'set_code' => $s['set_code'], 'version' => (int) $s['version'], 'status' => $s['status'], 'file_name' => $s['file_name'],
                'size_bytes' => (int) $s['size_bytes'], 'sha256' => $s['sha256'], 'moderator_notes' => $s['moderator_notes'], 'moderated_at' => $s['moderated_at'], 'uploaded_at' => $s['created_at']];
            if ($office) {
                $row += ['setter_name' => $s['setter_name'], 'moderator_name' => $s['moderator_name'], 'on_behalf' => (int) $s['on_behalf'] === 1, 'is_chosen' => (int) $s['is_chosen'] === 1,
                    'chosen_at' => $s['chosen_at'], 'released' => (int) $s['is_chosen'] === 1 && $this->released($s, $paper, $session), 'released_at' => $s['released_at']];
            }
            $out[] = $row;
        }

        return ['paper_id' => $paperId, 'course_code' => $paper['course_code'], 'sets' => $out];
    }

    /**
     * {set_code, appointment_id? (exam office, for the setter)} + file (PDF, 20 MB).
     * A new upload of a set that is uploaded or returned is its next version.
     */
    public function uploadSet(array $actor, int $sessionId, int $paperId, array $input, ?array $file): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $sessionId);
        $paper = $this->requirePaper($session, $paperId);
        if ($paper['paper_type'] !== 'theory') {
            throw UniversityException::conflict('Practical papers have no question-paper sets.', 'NOT_THEORY');
        }
        $office = $this->isExamOffice($actor);
        if ($office && $this->idOf($input['appointment_id'] ?? null) !== null) {
            $appointment = $this->model->findAppointment($sessionId, (int) $this->idOf($input['appointment_id']));
            if ($appointment === null || (int) $appointment['paper_id'] !== $paperId || $appointment['role'] !== 'setter' || $appointment['status'] !== 'active') {
                throw UniversityException::validation(['appointment_id' => 'Choose an active setter of this paper.']);
            }
        } else {
            $appointment = $this->ownAppointment($actor, $paperId, 'setter');
            if ($appointment === null) {
                throw $office ? UniversityException::validation(['appointment_id' => 'Choose the setter you are uploading for.'])
                    : new UniversityException(403, 'Only the setters of this paper can upload its question sets.', 'FORBIDDEN');
            }
        }
        $onBehalf = $office && (int) ($appointment['staff_id'] ?? 0) !== $actor['id'];
        $code = is_string($input['set_code'] ?? null) ? strtoupper(trim($input['set_code'])) : '';
        if (!preg_match('/^[A-Z]{1,2}$/', $code)) {
            throw UniversityException::validation(['set_code' => 'Set code: one or two letters (A, B, …).']);
        }
        if ($paper['exam_date'] !== null && ($this->now)() >= $paper['exam_date'] . ' ' . $paper['start_time']) {
            throw UniversityException::conflict('The paper has already been written; sets can no longer be uploaded.', 'PAPER_HELD');
        }
        $latest = $this->model->latestSet($paperId, $code);
        if ($latest !== null && (int) $latest['setter_appointment_id'] !== (int) $appointment['id']) {
            throw UniversityException::conflict('Set ' . $code . ' belongs to another setter. Choose another set code.', 'SET_OF_ANOTHER_SETTER');
        }
        if ($latest !== null && $latest['status'] === 'approved') {
            throw UniversityException::conflict('Set ' . $code . ' is already approved and cannot be replaced.', 'SET_APPROVED');
        }
        $upload = $this->uploadedFile($file, ['pdf'], self::MAX_PAPER_BYTES);
        $path = $this->vault()->put('qp/' . $paperId, $upload['content']);
        $now = ($this->now)();
        $id = (int) $this->model->transaction(function () use ($paperId, $code, $latest, $appointment, $path, $upload, $actor, $onBehalf, $now) {
            if ($latest !== null) {
                $this->model->update('univexam_question_sets', (int) $latest['id'], ['status' => 'superseded']);
            }
            $id = $this->model->insert('univexam_question_sets', [
                'paper_id' => $paperId, 'set_code' => $code, 'version' => $latest === null ? 1 : (int) $latest['version'] + 1, 'setter_appointment_id' => (int) $appointment['id'],
                'file_path' => $path, 'file_name' => $upload['name'], 'sha256' => hash('sha256', $upload['content']), 'size_bytes' => strlen($upload['content']),
                'uploaded_by' => $actor['id'], 'on_behalf' => $onBehalf ? 1 : 0, 'created_at' => $now,
            ]);
            $this->accessLog($actor, $id, 'upload', null);

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['paper_id' => $paperId, 'set_code' => $code, 'on_behalf' => $onBehalf], 'Question-paper set uploaded');

        return ['id' => $id, 'set_code' => $code, 'version' => $latest === null ? 1 : (int) $latest['version'] + 1, 'status' => 'uploaded', 'on_behalf' => $onBehalf];
    }

    private function accessLog(array $actor, int $setId, string $action, ?int $centreId): void
    {
        $this->model->logAccess(['question_set_id' => $setId, 'action' => $action, 'user_id' => $actor['id'], 'user_type' => $this->actorType($actor),
            'centre_id' => $centreId, 'ip' => $actor['ip'] ?? null, 'created_at' => ($this->now)()]);
    }

    private function requireSet(array $actor, int $sessionId, int $setId): array
    {
        $set = $setId > 0 ? $this->model->findSet($sessionId, $setId) : null;
        if ($set === null) {
            throw UniversityException::notFound('Question set not found.');
        }

        return $set;
    }

    /** {action: approve | return, notes? (required to return), appointment_id? (exam office, for the moderator)} */
    public function moderateSet(array $actor, int $sessionId, int $setId, array $input): array
    {
        $this->assertReady($actor);
        $this->requireSession($actor, $sessionId);
        $set = $this->requireSet($actor, $sessionId, $setId);
        $office = $this->isExamOffice($actor);
        $moderator = $this->ownAppointment($actor, (int) $set['paper_id'], 'moderator');
        if ($moderator === null && $office && ($mid = $this->idOf($input['appointment_id'] ?? null)) !== null) {
            $moderator = $this->model->findAppointment($sessionId, $mid);
            if ($moderator === null || (int) $moderator['paper_id'] !== (int) $set['paper_id'] || $moderator['role'] !== 'moderator') {
                throw UniversityException::validation(['appointment_id' => 'Choose a moderator of this paper.']);
            }
        }
        if ($moderator === null && !$office) {
            throw new UniversityException(403, 'Only the moderators of this paper can approve or return its sets.', 'FORBIDDEN');
        }
        if ($set['status'] !== 'uploaded') {
            throw UniversityException::conflict('This set is ' . $set['status'] . '.', 'INVALID_STATUS');
        }
        $errors = [];
        $action = $this->choice($input['action'] ?? null, ['approve', 'return'], 'action', $errors);
        $notes = $this->text($input['notes'] ?? null, 1000, 'notes', $errors, ($input['action'] ?? null) === 'return', 'Notes');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $data = ['status' => $action === 'approve' ? 'approved' : 'returned', 'moderator_appointment_id' => $moderator === null ? null : (int) $moderator['id'], 'moderator_notes' => $notes, 'moderated_at' => ($this->now)()];
        $this->model->transaction(function () use ($setId, $data, $actor, $action) {
            $this->model->update('univexam_question_sets', $setId, $data);
            $this->accessLog($actor, $setId, $action, null);

            return true;
        });
        $this->log($actor, 'UPDATE', $setId, ['status' => 'uploaded'], ['status' => $data['status']], 'Question-paper set ' . ($action === 'approve' ? 'approved' : 'returned'));

        return ['id' => $setId, 'status' => $data['status'], 'moderator_notes' => $notes];
    }

    /** {set_id} or {random: true} — exam office; one approved set becomes the paper's question paper. */
    public function chooseSet(array $actor, int $sessionId, int $paperId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $paper = $this->requirePaper($session, $paperId);
        $current = $this->model->chosenSet($paperId);
        if ($current !== null && $this->released($current, $paper, $session)) {
            throw UniversityException::conflict('The chosen set is already released to the centres and cannot be changed.', 'RELEASED');
        }
        $approved = array_values(array_filter($this->model->questionSets($paperId), static fn ($s) => $s['status'] === 'approved'));
        if ($approved === []) {
            throw UniversityException::conflict('No approved set to choose from.', 'NO_APPROVED_SET');
        }
        if (($input['random'] ?? null) === true) {
            $set = $approved[random_int(0, count($approved) - 1)];
        } else {
            $setId = $this->idOf($input['set_id'] ?? null);
            $matches = array_values(array_filter($approved, static fn ($s) => (int) $s['id'] === $setId));
            if ($matches === []) {
                throw UniversityException::validation(['set_id' => 'Choose an approved set of this paper, or send random: true.']);
            }
            $set = $matches[0];
        }
        $this->model->transaction(function () use ($paperId, $set, $actor) {
            $this->model->clearChosen($paperId);
            $this->model->update('univexam_question_sets', (int) $set['id'], ['is_chosen' => 1, 'chosen_by' => $actor['id'], 'chosen_at' => ($this->now)()]);
            $this->accessLog($actor, (int) $set['id'], 'choose', null);

            return true;
        });
        $this->log($actor, 'UPDATE', $paperId, ['chosen_set_id' => $current === null ? null : (int) $current['id']], ['chosen_set_id' => (int) $set['id'], 'random' => ($input['random'] ?? null) === true], 'Question-paper set chosen');

        return ['paper_id' => $paperId, 'set_id' => (int) $set['id'], 'set_code' => $set['set_code'], 'version' => (int) $set['version']];
    }

    /** Releases the chosen set to the centres now (before the automatic window) — exam office. */
    public function releaseSet(array $actor, int $sessionId, int $paperId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $this->requirePaper($session, $paperId);
        $set = $this->model->chosenSet($paperId);
        if ($set === null) {
            throw UniversityException::conflict('Choose a set first.', 'NO_CHOSEN_SET');
        }
        $now = ($this->now)();
        if ($set['released_at'] === null) {
            $this->model->transaction(function () use ($set, $now, $actor) {
                $this->model->update('univexam_question_sets', (int) $set['id'], ['released_at' => $now]);
                $this->accessLog($actor, (int) $set['id'], 'release', null);

                return true;
            });
            $this->log($actor, 'UPDATE', (int) $set['id'], [], ['released_at' => $now], 'Question paper released early');
        }

        return ['paper_id' => $paperId, 'set_id' => (int) $set['id'], 'released_at' => $set['released_at'] ?? $now];
    }

    /**
     * Decrypted PDF. Exam office: any set. Setter: their own sets. Moderator:
     * current sets of the paper. Chief superintendent: the chosen set once
     * released, for a centre where the paper is seated in their slot.
     *
     * @return array{content:string, filename:string}
     */
    public function downloadSet(array $actor, int $sessionId, int $setId): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $sessionId);
        $set = $this->requireSet($actor, $sessionId, $setId);
        $paper = $this->requirePaper($session, (int) $set['paper_id']);
        $centreId = null;
        $suffix = '';
        if (!$this->isExamOffice($actor)) {
            $setter = $this->ownAppointment($actor, (int) $paper['id'], 'setter');
            $moderator = $this->ownAppointment($actor, (int) $paper['id'], 'moderator');
            $ownSet = $setter !== null && (int) $setter['id'] === (int) $set['setter_appointment_id'];
            $moderatorView = $moderator !== null && $set['status'] !== 'superseded';
            if (!$ownSet && !$moderatorView) {
                $duty = $paper['slot_id'] === null ? null : $this->model->chiefDutyForPaper((int) $paper['slot_id'], $actor['id'], (int) $paper['id']);
                if ($duty === null || (int) $set['is_chosen'] !== 1) {
                    throw new UniversityException(403, 'You cannot open this question set.', 'FORBIDDEN');
                }
                if (!$this->released($set, $paper, $session)) {
                    throw UniversityException::conflict('The question paper opens ' . (int) $session['qp_release_minutes'] . ' minutes before the exam.', 'NOT_RELEASED');
                }
                $centreId = (int) $duty['centre_id'];
                $centre = $this->model->centres($actor['branch_id'], $centreId)[0] ?? null;
                $suffix = '-' . ($centre['code'] ?? $centreId) . '-' . date('YmdHi', strtotime(($this->now)()));
            }
        }
        $content = $this->vault()->get($set['file_path'], $set['sha256']);
        $this->accessLog($actor, $setId, 'download', $centreId);

        return ['content' => $content, 'filename' => preg_replace('/[^A-Za-z0-9._-]+/', '_', $paper['course_code'] . '-' . $set['set_code'] . '-v' . $set['version'] . $suffix) . '.pdf'];
    }

    /** Access log of a set — exam office. */
    public function setLog(array $actor, int $sessionId, int $setId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);
        $this->requireSet($actor, $sessionId, $setId);

        return array_map(static fn ($l) => ['action' => $l['action'], 'user_id' => (int) $l['user_id'], 'user_type' => $l['user_type'], 'centre_code' => $l['centre_code'], 'ip' => $l['ip'], 'at' => $l['created_at']],
            $this->model->accessLog($setId));
    }
}
