<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityWelfareSupport.php';

/**
 * U12 anti-ragging affidavits (U12-Q5): one row per student and academic year
 * with the student's and parent's antiragging.in reference numbers and an
 * optional copy. Students enter and upload their own ("My welfare"); the
 * welfare office enters for a student, verifies or rejects, and reads the
 * compliance list. When the office switches it on, U3 semester registration
 * refuses a student without a verified affidavit for the year (overridable).
 */
class UniversityAffidavitService
{
    use UniversityWelfareSupport;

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

    private function presentAffidavit(array $a): array
    {
        return ['id' => (int) $a['id'], 'student_id' => (int) $a['student_id'], 'student_name' => trim(($a['firstname'] ?? '') . ' ' . ($a['lastname'] ?? '')),
            'academy_year_id' => (int) $a['academy_year_id'], 'year_name' => $a['year_name'] ?? null, 'student_ref_no' => $a['student_ref_no'], 'parent_ref_no' => $a['parent_ref_no'],
            'submitted_on' => $a['submitted_on'], 'has_copy' => $a['file_path'] !== null, 'file_name' => $a['file_name'], 'status' => $a['status'], 'verified_at' => $a['verified_at'],
            'reject_reason' => $a['reject_reason'], 'entered_by_type' => $a['entered_by_type']];
    }

    /** (?academy_year_id, status, student_id) — welfare office. */
    public function list(array $actor, array $f): array
    {
        $this->assertWelReady($actor);
        $this->assertWelfareOffice($actor);
        $errors = [];
        $filters = [];
        if (!empty($f['academy_year_id'])) {
            $filters['academy_year_id'] = self::id($f['academy_year_id']);
        }
        if (!empty($f['student_id'])) {
            $filters['student_id'] = self::id($f['student_id']);
        }
        if (!empty($f['status'])) {
            $filters['status'] = $this->choice($f['status'], ['pending', 'submitted', 'verified', 'rejected'], 'status', $errors, null, 'Status');
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return array_map([$this, 'presentAffidavit'], $this->model->affidavits($actor['branch_id'], $filters));
    }

    /** A student's own affidavits. */
    public function mine(array $actor): array
    {
        $this->assertWelReady($actor, true);
        if (!self::isStudent($actor)) {
            throw new UniversityException(403, 'Only a student login has affidavits of its own.', 'FORBIDDEN');
        }

        return array_map([$this, 'presentAffidavit'], $this->model->affidavits($actor['branch_id'], ['student_id' => (int) $actor['id']]));
    }

    /**
     * {student_id (office), academy_year_id, student_ref_no, parent_ref_no, submitted_on?} — the student for themselves, or the office. Both numbers make it
     * "submitted"; a verified affidavit can be changed only by the office (it goes back to submitted).
     */
    public function save(array $actor, array $input): array
    {
        $this->assertWelReady($actor, true);
        $self = self::isStudent($actor);
        if (!$self) {
            $this->assertWelfareOffice($actor);
        }
        $b = $actor['branch_id'];
        $errors = [];
        $studentId = $self ? (int) $actor['id'] : self::id($input['student_id'] ?? null);
        if ($studentId === null || $this->model->studentRow($studentId) === null) {
            $errors['student_id'] = 'Choose the student.';
        }
        $yid = self::id($input['academy_year_id'] ?? null);
        $year = $yid === null ? null : $this->model->academyYear($yid);
        if ($year === null) {
            $errors['academy_year_id'] = 'Choose the academic year.';
        }
        $sref = $this->text($input['student_ref_no'] ?? null, 60, 'student_ref_no', $errors, false, 'Student affidavit number');
        $pref = $this->text($input['parent_ref_no'] ?? null, 60, 'parent_ref_no', $errors, false, 'Parent affidavit number');
        $on = $this->date($input['submitted_on'] ?? ($this->today)(), 'submitted_on', $errors, true, 'Submitted on');
        if ($on !== null && $on > ($this->today)()) {
            $errors['submitted_on'] = 'Submitted on cannot be in the future.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $self, $studentId, $yid, $sref, $pref, $on) {
            $this->model->lockWelSettings($b);
            $cur = $this->model->affidavitOf($studentId, $yid);
            if ($cur !== null && $cur['status'] === 'verified' && $self) {
                throw UniversityException::conflict('This affidavit is verified. Ask the welfare office to change it.', 'ALREADY_VERIFIED');
            }
            $complete = $sref !== null && $pref !== null;
            $row = ['student_ref_no' => $sref, 'parent_ref_no' => $pref, 'submitted_on' => $complete ? $on : null, 'status' => $complete ? 'submitted' : 'pending',
                'verified_by' => null, 'verified_at' => null, 'reject_reason' => null, 'entered_by' => (int) $actor['id'], 'entered_by_type' => self::actorType($actor)];
            if ($cur === null) {
                return $this->model->insert(UniversityWelfareModel::AFFIDAVITS, $row + ['fk_branchID' => $b, 'student_id' => $studentId, 'academy_year_id' => $yid]);
            }
            $this->model->update(UniversityWelfareModel::AFFIDAVITS, ['id' => (int) $cur['id']], $row);

            return (int) $cur['id'];
        });
        $this->log($actor, 'UPDATE', $id, [], ['student_id' => $studentId, 'academy_year_id' => $yid], 'Anti-ragging affidavit saved');

        return $this->presentAffidavit($this->model->affidavit($b, $id));
    }

    private function requireAffidavit(array $actor, int $id): array
    {
        $a = $this->model->affidavit($actor['branch_id'], $id);
        if ($a === null || (self::isStudent($actor) ? (int) $a['student_id'] !== (int) $actor['id'] : !$this->isWelfareOffice($actor))) {
            throw UniversityException::notFound('Affidavit not found.');
        }

        return $a;
    }

    /** Copy (PDF, JPEG or PNG up to 20 MB) — the student or the office. */
    public function upload(array $actor, int $id, ?array $file): array
    {
        $this->assertWelReady($actor, true);
        $a = $this->requireAffidavit($actor, $id);
        if ($a['status'] === 'verified' && self::isStudent($actor)) {
            throw UniversityException::conflict('This affidavit is verified. Ask the welfare office to change it.', 'ALREADY_VERIFIED');
        }
        $up = $this->readUpload($file);
        $path = $this->storeFile((int) $a['fk_branchID'], 'affidavits/' . (int) $a['student_id'], $up['content'], $up['ext']);
        $this->model->update(UniversityWelfareModel::AFFIDAVITS, ['id' => $id], ['file_path' => $path, 'file_name' => $up['name'], 'mime_type' => $up['mime'],
            'size_bytes' => $up['size'], 'sha256' => hash('sha256', $up['content'])]);
        $this->log($actor, 'UPDATE', $id, [], ['file' => $up['name']], 'Anti-ragging affidavit copy uploaded');

        return $this->presentAffidavit($this->model->affidavit($actor['branch_id'], $id));
    }

    public function file(array $actor, int $id): array
    {
        $this->assertWelReady($actor, true);
        $a = $this->requireAffidavit($actor, $id);
        if ($a['file_path'] === null) {
            throw UniversityException::notFound('No copy uploaded.');
        }

        return ['content' => $this->readStored((string) $a['file_path'], (string) $a['sha256']), 'name' => $a['file_name'], 'mime' => $a['mime_type']];
    }

    /** verify | reject {reason} — office. */
    public function decide(array $actor, int $id, string $action, array $input): array
    {
        $this->assertWelReady($actor);
        $this->assertWelfareOffice($actor);
        $errors = [];
        $reason = $action === 'reject' ? $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason') : null;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $action, $reason) {
            $this->model->lockWelSettings($actor['branch_id']);
            $a = $this->requireAffidavit($actor, $id);
            if ($a['status'] !== 'submitted') {
                throw UniversityException::conflict('Only a submitted affidavit can be ' . ($action === 'verify' ? 'verified' : 'rejected') . ' (it is ' . $a['status'] . ').', 'WRONG_STATUS');
            }
            $this->model->update(UniversityWelfareModel::AFFIDAVITS, ['id' => $id], $action === 'verify'
                ? ['status' => 'verified', 'verified_by' => (int) $actor['id'], 'verified_at' => ($this->now)()]
                : ['status' => 'rejected', 'reject_reason' => $reason]);

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['status' => $action === 'verify' ? 'verified' : 'rejected'], 'Anti-ragging affidavit ' . ($action === 'verify' ? 'verified' : 'rejected'));

        return $this->presentAffidavit($this->model->affidavit($actor['branch_id'], $id));
    }

    /** Compliance (academy_year_id, ?programme_id, missing=1) — office: active U3 students and their affidavit status. */
    public function compliance(array $actor, array $f): array
    {
        $this->assertWelReady($actor);
        $this->assertWelfareOffice($actor);
        $yid = self::id($f['academy_year_id'] ?? null);
        if ($yid === null || $this->model->academyYear($yid) === null) {
            throw UniversityException::validation(['academy_year_id' => 'Choose the academic year.']);
        }
        $rows = array_map(static fn ($r) => ['student_academic_id' => (int) $r['student_academic_id'], 'student_id' => (int) $r['student_id'], 'enrolment_no' => $r['enrolment_no'],
            'name' => trim($r['firstname'] . ' ' . $r['lastname']), 'programme_code' => $r['programme_code'], 'semester_no' => $r['current_semester_no'] === null ? null : (int) $r['current_semester_no'],
            'affidavit_id' => $r['affidavit_id'] === null ? null : (int) $r['affidavit_id'], 'status' => $r['affidavit_status'] ?? 'missing'],
            $this->model->affidavitCompliance($actor['branch_id'], $yid, !empty($f['programme_id']) ? self::id($f['programme_id']) : null));
        if (!empty($f['missing']) && $f['missing'] !== '0') {
            $rows = array_values(array_filter($rows, static fn ($r) => $r['status'] !== 'verified'));
        }
        $count = static fn (string $s) => count(array_filter($rows, static fn ($r) => $r['status'] === $s));

        return ['academy_year_id' => $yid, 'totals' => ['students' => count($rows), 'verified' => $count('verified'), 'submitted' => $count('submitted'), 'pending' => $count('pending'),
            'rejected' => $count('rejected'), 'missing' => $count('missing')], 'rows' => $rows];
    }
}
