<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityWelfareSupport.php';

/**
 * U12b PwD register and accommodations (U12-Q9). One profile per student: the
 * RPwD Act 2016 category, percentage, UDID number, certificate (copy and
 * validity) and notes. The welfare office records and verifies; the student
 * may submit their own details and certificate ("My welfare"). Any change goes
 * back to "submitted" for the office to verify again. Accommodations (scribe,
 * compensatory time, rooms, reader, devices) are approved by the office on a
 * verified profile; the exam office (coe) reads those valid during an exam
 * session for seating and invigilation. U5a is not changed.
 */
class UniversityPwdService
{
    use UniversityWelfareSupport;

    public const TYPES = ['blindness', 'low_vision', 'leprosy_cured', 'hearing_impairment', 'locomotor', 'dwarfism', 'intellectual', 'mental_illness', 'autism', 'cerebral_palsy',
        'muscular_dystrophy', 'chronic_neurological', 'specific_learning', 'multiple_sclerosis', 'speech_language', 'thalassemia', 'haemophilia', 'sickle_cell', 'multiple', 'acid_attack',
        'parkinsons'];
    public const KINDS = ['scribe', 'compensatory_time', 'separate_room', 'ground_floor', 'reader', 'assistive_device', 'other'];
    public const DEFAULT_MINUTES = 20;

    private $model;
    private $audit;
    private $today;
    private $now;
    private $vault = null;
    private ?string $fileRoot;
    private $workflow = null;
    private $pdf = null;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?string $fileRoot = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->fileRoot = $fileRoot;
        $this->auditModule = 'UniversityWelfare';
    }

    private function presentAccommodation(array $c): array
    {
        $today = ($this->today)();

        return ['id' => (int) $c['id'], 'profile_id' => (int) $c['profile_id'], 'kind' => $c['kind'], 'minutes_per_hour' => self::intOrNull($c['minutes_per_hour']),
            'details' => $c['details'], 'valid_from' => $c['valid_from'], 'valid_to' => $c['valid_to'], 'status' => $c['status'], 'withdrawn_reason' => $c['withdrawn_reason'],
            'current' => $c['status'] === 'approved' && $c['valid_from'] <= $today && ($c['valid_to'] === null || $c['valid_to'] >= $today)];
    }

    private function presentProfile(array $p, bool $withAccommodations = true): array
    {
        $out = ['id' => (int) $p['id'], 'student_id' => (int) $p['student_id'], 'student_name' => trim($p['firstname'] . ' ' . $p['lastname']), 'admission_no' => $p['admission_no'],
            'student_academic_id' => self::intOrNull($p['student_academic_id']), 'enrolment_no' => $p['enrolment_no'], 'programme_code' => $p['programme_code'],
            'disability_type' => $p['disability_type'], 'percentage' => self::intOrNull($p['percentage']), 'udid_no' => $p['udid_no'],
            'certificate_valid_until' => $p['certificate_valid_until'], 'certificate_expired' => $p['certificate_valid_until'] !== null && $p['certificate_valid_until'] < ($this->today)(),
            'has_certificate' => $p['file_path'] !== null, 'file_name' => $p['file_name'], 'notes' => $p['notes'], 'status' => $p['status'], 'verified_at' => $p['verified_at'],
            'reject_reason' => $p['reject_reason'], 'entered_by_type' => $p['entered_by_type']];
        if ($withAccommodations) {
            $out['accommodations'] = array_map([$this, 'presentAccommodation'], $this->model->accommodations((int) $p['id']));
        }

        return $out;
    }

    private function requireProfileFor(array $actor, int $id): array
    {
        $p = $this->model->pwdProfile($actor['branch_id'], $id);
        if ($p === null || (self::isStudent($actor) ? (int) $p['student_id'] !== (int) $actor['id'] : !$this->isWelfareOffice($actor))) {
            throw UniversityException::notFound('PwD record not found.');
        }

        return $p;
    }

    /** (?status, ?disability_type) — welfare office. */
    public function list(array $actor, array $f): array
    {
        $this->assertSupportReady($actor);
        $this->assertWelfareOffice($actor);
        $errors = [];
        $filters = [];
        if (!empty($f['status'])) {
            $filters['status'] = $this->choice($f['status'], ['submitted', 'verified', 'rejected'], 'status', $errors, null, 'Status');
        }
        if (!empty($f['disability_type'])) {
            $filters['disability_type'] = $this->choice($f['disability_type'], self::TYPES, 'disability_type', $errors, null, 'Disability');
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return array_map(fn ($p) => $this->presentProfile($p, false), $this->model->pwdProfiles($actor['branch_id'], $filters));
    }

    public function get(array $actor, int $id): array
    {
        $this->assertSupportReady($actor, true);

        return $this->presentProfile($this->requireProfileFor($actor, $id));
    }

    /** The student's own profile and accommodations (null when none). */
    public function mine(array $actor): ?array
    {
        $this->assertSupportReady($actor, true);
        $rows = $this->model->pwdProfiles($actor['branch_id'], ['student_id' => (int) $actor['id']]);

        return $rows === [] ? null : $this->presentProfile($rows[0]);
    }

    /** {student_id (office), disability_type, percentage?, udid_no?, certificate_valid_until?, notes?} — the office or the student. Saved as "submitted". */
    public function save(array $actor, array $input): array
    {
        $this->assertSupportReady($actor, true);
        $self = self::isStudent($actor);
        if (!$self) {
            $this->assertWelfareOffice($actor);
        }
        $b = $actor['branch_id'];
        $errors = [];
        $sid = $self ? (int) $actor['id'] : self::id($input['student_id'] ?? null);
        if ($sid === null || $this->model->studentRow($sid) === null) {
            $errors['student_id'] = 'Choose the student.';
        }
        $type = $this->choice($input['disability_type'] ?? null, self::TYPES, 'disability_type', $errors, null, 'Disability');
        $pct = $this->intIn($input['percentage'] ?? null, 1, 100, 'percentage', $errors, 'Percentage', 0);
        $udid = $this->text($input['udid_no'] ?? null, 40, 'udid_no', $errors, false, 'UDID number');
        if ($udid !== null && !preg_match('/^[A-Za-z0-9\/-]{6,40}$/', $udid)) {
            $errors['udid_no'] = 'UDID number: letters, digits, "/" and "-" only.';
        }
        $valid = $this->date($input['certificate_valid_until'] ?? null, 'certificate_valid_until', $errors, false, 'Certificate valid until');
        $notes = $this->text($input['notes'] ?? null, 1000, 'notes', $errors, false, 'Notes');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $self, $sid, $type, $pct, $udid, $valid, $notes) {
            $this->model->lockWelSettings($b);
            $cur = $this->model->row(UniversityWelfareModel::PWD, ['student_id' => $sid], true);
            if ($cur !== null && (int) $cur['fk_branchID'] !== $b) {
                throw UniversityException::validation(['student_id' => 'Choose the student.']);
            }
            if ($cur !== null && $cur['status'] === 'verified' && $self) {
                throw UniversityException::conflict('Your record is verified. Ask the welfare office to change it.', 'ALREADY_VERIFIED');
            }
            $row = ['disability_type' => $type, 'percentage' => $pct === 0 ? null : $pct, 'udid_no' => $udid, 'certificate_valid_until' => $valid, 'notes' => $notes,
                'status' => 'submitted', 'verified_by' => null, 'verified_at' => null, 'reject_reason' => null, 'entered_by' => (int) $actor['id'], 'entered_by_type' => self::actorType($actor)];
            if ($cur === null) {
                return $this->model->insert(UniversityWelfareModel::PWD, $row + ['fk_branchID' => $b, 'student_id' => $sid]);
            }
            $this->model->update(UniversityWelfareModel::PWD, ['id' => (int) $cur['id']], $row);

            return (int) $cur['id'];
        });
        $this->log($actor, 'UPDATE', $id, [], ['student_id' => $sid, 'disability_type' => $type], 'PwD record saved');

        return $this->presentProfile($this->model->pwdProfile($b, $id));
    }

    /** Certificate copy (PDF, JPEG or PNG up to 20 MB) — the office or the student; it goes back to "submitted". */
    public function upload(array $actor, int $id, ?array $file): array
    {
        $this->assertSupportReady($actor, true);
        $p = $this->requireProfileFor($actor, $id);
        if ($p['status'] === 'verified' && self::isStudent($actor)) {
            throw UniversityException::conflict('Your record is verified. Ask the welfare office to change it.', 'ALREADY_VERIFIED');
        }
        $up = $this->readUpload($file);
        $path = $this->storeFile((int) $p['fk_branchID'], 'pwd/' . (int) $p['student_id'], $up['content'], $up['ext']);
        $this->model->update(UniversityWelfareModel::PWD, ['id' => $id], ['file_path' => $path, 'file_name' => $up['name'], 'mime_type' => $up['mime'], 'size_bytes' => $up['size'],
            'sha256' => hash('sha256', $up['content']), 'status' => 'submitted', 'verified_by' => null, 'verified_at' => null, 'reject_reason' => null]);
        $this->log($actor, 'UPDATE', $id, [], ['file' => $up['name']], 'PwD certificate uploaded');

        return $this->presentProfile($this->model->pwdProfile($actor['branch_id'], $id));
    }

    public function file(array $actor, int $id): array
    {
        $this->assertSupportReady($actor, true);
        $p = $this->requireProfileFor($actor, $id);
        if ($p['file_path'] === null) {
            throw UniversityException::notFound('No certificate uploaded.');
        }

        return ['content' => $this->readStored((string) $p['file_path'], (string) $p['sha256']), 'name' => $p['file_name'], 'mime' => $p['mime_type']];
    }

    /** verify | reject {reason} — office. Verifying needs a certificate copy that has not expired. */
    public function decide(array $actor, int $id, string $action, array $input): array
    {
        $this->assertSupportReady($actor);
        $this->assertWelfareOffice($actor);
        $errors = [];
        $reason = $action === 'reject' ? $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason') : null;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $action, $reason) {
            $this->model->lockWelSettings($actor['branch_id']);
            $p = $this->requireProfileFor($actor, $id);
            if ($p['status'] !== 'submitted') {
                throw UniversityException::conflict('Only a submitted record can be ' . ($action === 'verify' ? 'verified' : 'rejected') . ' (it is ' . $p['status'] . ').', 'WRONG_STATUS');
            }
            if ($action === 'verify') {
                if ($p['file_path'] === null) {
                    throw UniversityException::conflict('Upload the disability certificate before verifying.', 'NO_CERTIFICATE');
                }
                if ($p['certificate_valid_until'] !== null && $p['certificate_valid_until'] < ($this->today)()) {
                    throw UniversityException::conflict('The certificate expired on ' . $p['certificate_valid_until'] . '.', 'CERTIFICATE_EXPIRED');
                }
            }
            $this->model->update(UniversityWelfareModel::PWD, ['id' => $id], $action === 'verify'
                ? ['status' => 'verified', 'verified_by' => (int) $actor['id'], 'verified_at' => ($this->now)()]
                : ['status' => 'rejected', 'reject_reason' => $reason]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => $action === 'verify' ? 'verified' : 'rejected'], 'PwD record ' . ($action === 'verify' ? 'verified' : 'rejected'));

        return $this->presentProfile($this->model->pwdProfile($actor['branch_id'], $id));
    }

    // ------------------------------------------------------------------ accommodations

    /** {kind, minutes_per_hour? (compensatory time, default 20), details?, valid_from, valid_to?} — office, on a verified record; not beyond the certificate. */
    public function addAccommodation(array $actor, int $profileId, array $input): array
    {
        $this->assertSupportReady($actor);
        $this->assertWelfareOffice($actor);
        $errors = [];
        $kind = $this->choice($input['kind'] ?? null, self::KINDS, 'kind', $errors, null, 'Accommodation');
        $minutes = null;
        if ($kind === 'compensatory_time') {
            $minutes = $this->intIn($input['minutes_per_hour'] ?? null, 1, 60, 'minutes_per_hour', $errors, 'Minutes per hour', self::DEFAULT_MINUTES);
        }
        $details = $this->text($input['details'] ?? null, 500, 'details', $errors, $kind === 'other', 'Details');
        $from = $this->date($input['valid_from'] ?? ($this->today)(), 'valid_from', $errors, true, 'Valid from');
        $to = $this->date($input['valid_to'] ?? null, 'valid_to', $errors, false, 'Valid to');
        if ($from !== null && $to !== null && $to < $from) {
            $errors['valid_to'] = 'Valid to cannot be before valid from.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $profileId, $kind, $minutes, $details, $from, $to) {
            $this->model->lockWelSettings($actor['branch_id']);
            $p = $this->requireProfileFor($actor, $profileId);
            if ($p['status'] !== 'verified') {
                throw UniversityException::conflict('Verify the PwD record before approving accommodations.', 'NOT_VERIFIED');
            }
            $until = $p['certificate_valid_until'];
            if ($until !== null && ($to === null || $to > $until)) {
                throw UniversityException::validation(['valid_to' => 'The certificate is valid until ' . $until . '; the accommodation cannot run beyond it.']);
            }

            return $this->model->insert(UniversityWelfareModel::ACCOMMODATIONS, ['profile_id' => $profileId, 'kind' => $kind, 'minutes_per_hour' => $minutes, 'details' => $details,
                'valid_from' => $from, 'valid_to' => $to, 'status' => 'approved', 'approved_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'CREATE', $id, [], ['profile_id' => $profileId, 'kind' => $kind], 'PwD accommodation approved');

        return $this->presentProfile($this->model->pwdProfile($actor['branch_id'], $profileId));
    }

    /** {reason} — office. */
    public function withdrawAccommodation(array $actor, int $id, array $input): array
    {
        $this->assertSupportReady($actor);
        $this->assertWelfareOffice($actor);
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $profileId = $this->model->transaction(function () use ($actor, $id, $reason) {
            $this->model->lockWelSettings($actor['branch_id']);
            $c = $this->model->row(UniversityWelfareModel::ACCOMMODATIONS, ['id' => $id], true);
            if ($c === null || $this->model->pwdProfile($actor['branch_id'], (int) $c['profile_id']) === null) {
                throw UniversityException::notFound('Accommodation not found.');
            }
            if ($c['status'] === 'withdrawn') {
                throw UniversityException::conflict('This accommodation is already withdrawn.', 'ALREADY_WITHDRAWN');
            }
            $this->model->update(UniversityWelfareModel::ACCOMMODATIONS, ['id' => $id], ['status' => 'withdrawn', 'withdrawn_reason' => $reason]);

            return (int) $c['profile_id'];
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => 'withdrawn'], 'PwD accommodation withdrawn');

        return $this->presentProfile($this->model->pwdProfile($actor['branch_id'], $profileId));
    }

    /** (session_id) — office or exam office (coe): approved accommodations of verified records valid on any day of the exam session, one row per student. */
    public function forSession(array $actor, array $f): array
    {
        $this->assertSupportReady($actor);
        if (!$this->isWelfareOffice($actor) && !$this->holds($actor, 'coe')) {
            throw new UniversityException(403, 'Only the welfare office or the Controller of Examinations can read the accommodations list.', 'FORBIDDEN');
        }
        $sid = self::id($f['session_id'] ?? null);
        $session = $sid === null ? null : $this->model->examSession($actor['branch_id'], $sid);
        if ($session === null) {
            throw UniversityException::validation(['session_id' => 'Choose the exam session.']);
        }
        if ($session['exam_start'] === null || $session['exam_end'] === null) {
            throw UniversityException::conflict('The exam session has no exam dates yet.', 'NO_EXAM_DATES');
        }
        $students = [];
        foreach ($this->model->accommodationsBetween($actor['branch_id'], (string) $session['exam_start'], (string) $session['exam_end']) as $c) {
            $k = (int) $c['student_id'];
            if (!isset($students[$k])) {
                $ac = $this->model->academicOfStudent($actor['branch_id'], $k);
                $students[$k] = ['student_id' => $k, 'student_name' => trim($c['firstname'] . ' ' . $c['lastname']), 'enrolment_no' => $ac['enrolment_no'] ?? null,
                    'programme_code' => $ac['programme_code'] ?? null, 'disability_type' => $c['disability_type'], 'accommodations' => []];
            }
            $students[$k]['accommodations'][] = ['kind' => $c['kind'], 'minutes_per_hour' => self::intOrNull($c['minutes_per_hour']), 'details' => $c['details'],
                'valid_from' => $c['valid_from'], 'valid_to' => $c['valid_to']];
        }

        return ['session' => ['id' => (int) $session['id'], 'name' => $session['name'], 'exam_start' => $session['exam_start'], 'exam_end' => $session['exam_end']],
            'students' => array_values($students)];
    }

    /** Office: verified PwD students by programme and type (AISHE / NIRF), pending records, and active students flagged specially abled without a record. */
    public function report(array $actor): array
    {
        $this->assertSupportReady($actor);
        $this->assertWelfareOffice($actor);
        $b = $actor['branch_id'];
        $byType = array_fill_keys(self::TYPES, 0);
        $byProgramme = [];
        $status = ['submitted' => 0, 'verified' => 0, 'rejected' => 0];
        $expired = 0;
        foreach ($this->model->pwdProfiles($b) as $p) {
            $status[$p['status']]++;
            if ($p['status'] !== 'verified') {
                continue;
            }
            $byType[$p['disability_type']]++;
            $code = $p['programme_code'] ?? '(no programme)';
            $byProgramme[$code][$p['disability_type']] = ($byProgramme[$code][$p['disability_type']] ?? 0) + 1;
            $byProgramme[$code]['total'] = ($byProgramme[$code]['total'] ?? 0) + 1;
            if ($p['certificate_valid_until'] !== null && $p['certificate_valid_until'] < ($this->today)()) {
                $expired++;
            }
        }
        ksort($byProgramme);

        return ['by_status' => $status, 'verified_by_type' => array_filter($byType), 'verified_by_programme' => $byProgramme, 'certificates_expired' => $expired,
            'flagged_without_record' => array_map(static fn ($s) => ['student_id' => (int) $s['id'], 'name' => trim($s['firstname'] . ' ' . $s['lastname']),
                'admission_no' => $s['admission_no']], $this->model->speciallyAbledWithoutProfile($b))];
    }
}
