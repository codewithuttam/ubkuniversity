<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExamMarksSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';
require_once __DIR__ . '/UniversityResultEngine.php';

/**
 * Result processing and publication (module U5c, E5c-Q1..Q7).
 *
 * - The exam office processes a batch (session x programme x form semester)
 *   once every approved form's marks are complete: drafts are written and
 *   the batch is "processed". Processing again replaces the drafts.
 * - Submission sends the batch through the M4 chain uni_result_publication;
 *   approval publishes every draft (new current versions, semester standing)
 *   unless the marks changed since processing (MARKS_CHANGED).
 * - A withheld result is released by re-grading the form once its case is
 *   decided. A published mark is corrected only through a result revision
 *   (M4 chain uni_result_revision), which makes a new version.
 * - HOD / dean read results of programmes in their scope.
 */
final class UniversityResultService
{
    use UniversityExamMarksSupport;

    private const LISTED_STATUSES = ['draft', 'published', 'superseded'];

    private $model;
    private UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    /** @var object|null with render(string $html): string */
    private $pdf;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, $pdf = null, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->pdf = $pdf;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    private function engine(): UniversityResultEngine
    {
        return new UniversityResultEngine($this->model, $this->now);
    }

    /**
     * Listeners for UniversityWorkflowService: publication of a batch and
     * correction of a published mark.
     *
     * @return array<string, callable>
     */
    public static function workflowListeners($model, ?callable $now = null): array
    {
        $now = $now ?? static fn (): string => date('Y-m-d H:i:s');

        return [
            'uni_result_publication' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $now): void {
                $batch = $model->batchForUpdate($branchId, $id);
                if ($batch === null) {
                    return;
                }
                if ($status !== 'approved') {
                    $model->updateRow('univexam_result_batches', $id, ['status' => $status === 'pending' ? 'in_approval' : 'processed', 'workflow_instance_id' => $instanceId]);

                    return;
                }
                $engine = new UniversityResultEngine($model, $now);
                $session = $model->findSession($branchId, (int) $batch['session_id']);
                $build = $engine->build($session, (int) $batch['programme_id'], (int) $batch['semester_no'], null, 'process');
                if ($build['issues'] !== [] || !hash_equals((string) $batch['marks_fingerprint'], $build['fingerprint'])) {
                    throw UniversityException::conflict('Marks, cases or results changed after this batch was processed. Return it, process it again and resubmit.', 'MARKS_CHANGED');
                }
                $engine->publish($model->drafts($id));
                $model->updateRow('univexam_result_batches', $id, ['status' => 'published', 'published_at' => $now(), 'workflow_instance_id' => $instanceId]);
            },
            'uni_result_revision' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $now): void {
                $revision = $model->revisionRow($branchId, $id);
                if ($revision === null) {
                    return;
                }
                if ($status === 'approved') {
                    $newIds = self::applyRevision($model, $now, $branchId, $revision);
                    $model->updateRow('univexam_result_revisions', $id, ['status' => 'applied', 'new_result_id' => $newIds[0], 'applied_at' => $now(), 'workflow_instance_id' => $instanceId]);

                    return;
                }
                $map = ['pending' => 'in_approval', 'rejected' => 'rejected', 'returned' => 'draft', 'cancelled' => 'cancelled'];
                $model->updateRow('univexam_result_revisions', $id, ['status' => $map[$status] ?? 'draft', 'workflow_instance_id' => $instanceId]);
            },
        ];
    }

    /** Writes the approved mark, rebuilds the marks row and re-grades the form; returns the new version ids. */
    private static function applyRevision($model, callable $now, int $branchId, array $rv): array
    {
        $fcId = (int) $rv['form_course_id'];
        $formId = $model->formsOfFormCourses([$fcId])[$fcId];
        $form = $model->findForm($branchId, $formId);
        $sessionId = (int) $form['session_id'];
        $by = (int) $rv['created_by'];
        $log = static function (string $entity, int $entityId, string $field, $old, $new) use ($model, $now, $sessionId, $fcId, $rv, $by): void {
            if ((string) $old !== (string) $new) {
                $model->logChange(['session_id' => $sessionId, 'entity' => $entity, 'entity_id' => $entityId, 'form_course_id' => $fcId, 'field' => $field,
                    'old_value' => $old === null ? null : mb_substr((string) $old, 0, 60), 'new_value' => $new === null ? null : mb_substr((string) $new, 0, 60),
                    'reason' => 'Result revision #' . $rv['id'] . ': ' . $rv['reason'], 'changed_by' => $by, 'changed_at' => $now()]);
            }
        };
        $new = (string) $rv['new_value'];
        if ($rv['field'] === 'external') {
            $paper = $model->paper($sessionId, (int) $rv['paper_id']);
            if ($paper['paper_type'] === 'theory') {
                $book = $model->bookOfFormCourse((int) $paper['id'], $fcId);
                $model->update('univexam_answer_books', (int) $book['id'], ['final_marks' => $new]);
                $log('valuation', (int) $book['id'], 'final_marks', $book['final_marks'], $new);
            } else {
                $row = $model->practicalMark((int) $paper['id'], $fcId);
                $model->update('univexam_practical_marks', (int) $row['id'], ['marks' => $new, 'entered_by' => $by, 'on_behalf' => 1]);
                $log('practical', (int) $row['id'], 'marks', $row['marks'], $new);
            }
        } else {
            $crId = (int) $model->formCourse($sessionId, $fcId)['course_registration_id'];
            $row = $model->internalMarkRow((int) $rv['component_id'], $crId);
            $model->upsertInternalMark((int) $row['sheet_id'], (int) $rv['component_id'], $crId, $new, 'marked', $by);
            $log('internal', (int) $row['id'], 'marks', $row['status'] === 'marked' ? $row['marks'] : $row['status'], $new);
        }
        foreach (UniversityExamMarksBuilder::rebuild($model, [$fcId]) as $change) {
            if ($change['old'] !== null) {
                foreach (['external_final', 'internal_marks', 'status'] as $field) {
                    $log('marks', (int) $change['old']['id'], $field, $change['old'][$field], $change['new'][$field]);
                }
            }
        }
        $ids = (new UniversityResultEngine($model, $now))->reprocessForm(['id' => $by, 'branch_id' => $branchId], $form, 'revision', mb_substr('Revision #' . $rv['id'] . ': ' . $rv['reason'], 0, 500));
        if ($ids === []) {
            throw UniversityException::conflict('The corrected mark does not change the result.', 'NO_CHANGE');
        }

        return $ids;
    }

    // --------------------------------------------------------------- batches

    private function presentBatch(array $b): array
    {
        return ['id' => (int) $b['id'], 'session_id' => (int) $b['session_id'], 'session_code' => $b['session_code'] ?? null, 'session_name' => $b['session_name'] ?? null,
            'programme_id' => (int) $b['programme_id'], 'programme_code' => $b['programme_code'] ?? null, 'programme_name' => $b['programme_name'] ?? null,
            'semester_no' => (int) $b['semester_no'], 'status' => $b['status'],
            'counts' => ['students' => (int) $b['students'], 'passed' => (int) $b['passed'], 'atkt' => (int) $b['atkt'], 'failed' => (int) $b['failed'],
                'withheld' => (int) $b['withheld'], 'absent' => (int) $b['absent'], 'pass_pct' => $b['pass_pct']],
            'processed_at' => $b['processed_at'], 'workflow_instance_id' => $b['workflow_instance_id'] === null ? null : (int) $b['workflow_instance_id'], 'published_at' => $b['published_at']];
    }

    private function requireBatch(array $actor, int $id): array
    {
        $batch = $id > 0 ? $this->model->findBatch($actor['branch_id'], $id) : null;
        if ($batch === null) {
            throw UniversityException::notFound('Result batch not found.');
        }
        $this->assertInScope($actor, (int) $batch['org_unit_id']);

        return $batch;
    }

    /** Programme semesters of the session with forms and their batch — exam office, or staff for their scope. */
    public function cohorts(array $actor, int $sessionId): array
    {
        $this->assertReady($actor);
        $this->requireSession($actor, $sessionId);

        return array_map(static fn ($c) => [
            'programme_id' => (int) $c['programme_id'], 'programme_code' => $c['programme_code'], 'programme_name' => $c['programme_name'], 'semester_no' => (int) $c['semester_no'],
            'forms' => (int) $c['forms'], 'approved_forms' => (int) $c['approved'],
            'batch' => $c['batch_id'] === null ? null : ['id' => (int) $c['batch_id'], 'status' => $c['batch_status'], 'students' => (int) $c['students'], 'passed' => (int) $c['passed'],
                'atkt' => (int) $c['atkt'], 'failed' => (int) $c['failed'], 'withheld' => (int) $c['withheld'], 'absent' => (int) $c['absent'], 'pass_pct' => $c['pass_pct'],
                'processed_at' => $c['processed_at'], 'published_at' => $c['published_at']],
        ], $this->model->cohorts($sessionId, $this->unitScope($actor)));
    }

    private function cohortInput(array $input): array
    {
        $errors = [];
        $programmeId = $this->idOf($input['programme_id'] ?? null);
        if ($programmeId === null) {
            $errors['programme_id'] = 'Choose the programme.';
        }
        $semester = $this->intIn($input['semester_no'] ?? null, 1, 20, 'semester_no', $errors, false, 'Semester');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return [$programmeId, (int) $semester];
    }

    /** Dry run: what processing would find — exam office. */
    public function check(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        [$programmeId, $semester] = $this->cohortInput($input);
        $build = $this->engine()->build($session, $programmeId, $semester, null, 'process');
        $batch = $this->model->batchOf($sessionId, $programmeId, $semester);

        return ['programme_id' => $programmeId, 'semester_no' => $semester, 'forms' => $build['forms'], 'versions' => count($build['versions']),
            'ready' => $build['issues'] === [] && $build['forms'] > 0, 'issues' => $build['issues'], 'warnings' => $build['warnings'], 'counts' => $build['counts'],
            'batch' => $batch === null ? null : ['id' => (int) $batch['id'], 'status' => $batch['status']]];
    }

    /** {programme_id, semester_no} — exam office. */
    public function process(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        [$programmeId, $semester] = $this->cohortInput($input);
        if ($this->model->programme($actor['branch_id'], $programmeId) === null) {
            throw UniversityException::validation(['programme_id' => 'Programme not found.']);
        }
        $batchId = $this->model->transaction(function () use ($actor, $session, $programmeId, $semester) {
            $existing = $this->model->batchOf((int) $session['id'], $programmeId, $semester);
            if ($existing !== null) {
                $existing = $this->model->batchForUpdate($actor['branch_id'], (int) $existing['id']);
                if ($existing['status'] !== 'processed') {
                    throw UniversityException::conflict($existing['status'] === 'published' ? 'This batch is published; use a release or a result revision.' : 'This batch is in approval.',
                        $existing['status'] === 'published' ? 'RESULTS_PUBLISHED' : 'RESULTS_IN_APPROVAL');
                }
            }
            $build = $this->engine()->build($session, $programmeId, $semester, null, 'process');
            if ($build['forms'] === 0) {
                throw UniversityException::conflict('No approved exam form for this programme semester.', 'NO_FORMS');
            }
            if ($build['issues'] !== []) {
                throw new UniversityException(409, 'Results cannot be processed yet: ' . implode(' ', array_slice($build['issues'], 0, 5)), 'RESULTS_BLOCKED', ['issues' => $build['issues']]);
            }
            $data = $build['counts'] + ['marks_fingerprint' => $build['fingerprint'], 'processed_by' => $actor['id'], 'processed_at' => ($this->now)()];
            if ($existing === null) {
                $id = $this->model->writeRow('univexam_result_batches', $data + ['fk_branchID' => $actor['branch_id'], 'session_id' => (int) $session['id'],
                    'programme_id' => $programmeId, 'semester_no' => $semester, 'status' => 'processed']);
            } else {
                $id = (int) $existing['id'];
                $this->model->deleteDrafts($id);
                $this->model->updateRow('univexam_result_batches', $id, $data);
            }
            $this->engine()->saveDrafts($actor['branch_id'], $id, $build['versions'], 'processing', null, $actor['id'], $build['warnings']);

            return $id;
        });
        $batch = $this->model->findBatch($actor['branch_id'], $batchId);
        $this->log($actor, 'UPDATE', $batchId, [], ['session_id' => (int) $session['id'], 'programme_id' => $programmeId, 'semester_no' => $semester, 'counts' => $this->presentBatch($batch)['counts']], 'Results processed');

        return $this->presentBatch($batch);
    }

    public function batchDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);

        return $this->presentBatch($this->requireBatch($actor, $id));
    }

    /** Sends a processed batch for publication (M4 uni_result_publication) — exam office. */
    public function submit(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $batch = $this->requireBatch($actor, $id);
        if ($batch['status'] !== 'processed') {
            throw UniversityException::conflict('Only a processed batch can be submitted.', 'INVALID_STATUS');
        }
        $session = $this->requireSession($actor, (int) $batch['session_id']);
        $build = $this->engine()->build($session, (int) $batch['programme_id'], (int) $batch['semester_no'], null, 'process');
        if ($build['issues'] !== [] || !hash_equals((string) $batch['marks_fingerprint'], $build['fingerprint'])) {
            throw UniversityException::conflict('Marks, cases or results changed after this batch was processed. Process it again first.', 'MARKS_CHANGED');
        }
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $this->workflow->submit($actor, ['document_type' => 'uni_result_publication', 'document_id' => $id, 'org_unit_id' => (int) $batch['org_unit_id'],
            'document_ref' => $batch['session_code'] . ' ' . $batch['programme_code'] . ' sem ' . $batch['semester_no']], true);
        $this->log($actor, 'UPDATE', $id, ['status' => 'processed'], ['status' => 'in_approval'], 'Results submitted for publication');

        return $this->presentBatch($this->model->findBatch($actor['branch_id'], $id));
    }

    // ------------------------------------------------------------- register

    /** Tabulation register: JSON rows, CSV or landscape PDF. */
    public function register(array $actor, int $id, string $format): array
    {
        $this->assertReady($actor);
        $batch = $this->requireBatch($actor, $id);
        $rows = $this->model->batchResults($id);
        $entries = $this->model->entries(array_map(static fn ($r) => (int) $r['id'], $rows));
        $lines = [];
        foreach ($rows as $r) {
            $lines[] = $this->presentResult($r) + ['courses' => array_values(array_map(fn ($e) => $this->presentEntry($e), $entries[(int) $r['id']] ?? []))];
        }
        $name = 'result-register-' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $batch['session_code'] . '-' . $batch['programme_code'] . '-sem' . $batch['semester_no']);
        if ($format === 'csv') {
            $csv = [['Seat no', 'Enrolment no', 'Name', 'Semester', 'Version', 'Status', 'Courses', 'Credits', 'Earned', 'SGPA', 'CGPA', 'Result', 'Backlogs', 'Grace']];
            foreach ($lines as $l) {
                $csv[] = [$l['seat_no'], $l['enrolment_no'], $l['name'], $l['semester_no'], $l['version'], $l['status'],
                    implode('; ', array_map(static fn ($c) => $c['course_code'] . ' ' . $c['grade'] . ' ' . ($c['total'] ?? '-') . '/' . $c['max_total'], $l['courses'])),
                    $l['credits_registered'], $l['credits_earned'], $l['sgpa'], $l['cgpa'], $l['result'], $l['backlogs'], $l['grace_used']];
            }

            return ['file' => self::csvLines($csv), 'filename' => $name . '.csv', 'mime' => 'text/csv'];
        }
        if ($format === 'pdf') {
            if ($this->pdf === null) {
                throw new RuntimeException('PDF rendering is not configured.');
            }
            $e = static fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
            $head = $this->model->branchHeader($actor['branch_id']);
            $body = '';
            foreach ($lines as $l) {
                $body .= '<tr><td>' . $e($l['seat_no']) . '</td><td>' . $e($l['enrolment_no']) . '<br>' . $e($l['name']) . '</td><td>' . $e($l['semester_no']) . '</td><td>'
                    . implode(' ', array_map(static fn ($c) => '<span class="c">' . $e($c['course_code']) . ' <b>' . $e($c['grade']) . '</b> ' . $e($c['total'] ?? '-') . '/' . $e($c['max_total']) . ($c['grace'] !== '0.00' ? ' +' . $e($c['grace']) . 'G' : '') . '</span>', $l['courses']))
                    . '</td><td>' . $e($l['credits_earned']) . '/' . $e($l['credits_registered']) . '</td><td>' . $e($l['sgpa'] ?? '-') . '</td><td>' . $e($l['cgpa'] ?? '-') . '</td><td>' . $e(strtoupper($l['result'])) . '</td></tr>';
            }
            $html = '<!doctype html><html><head><meta charset="utf-8"><style>@page{size:A4 landscape;margin:12mm}body{font-family:"DejaVu Sans",sans-serif;font-size:9px}h1{font-size:14px;margin:0}'
                . 'table{border-collapse:collapse;width:100%;margin-top:8px}th,td{border:1px solid #777;padding:3px;text-align:left;vertical-align:top}th{background:#eee}.c{display:inline-block;margin-right:6px}</style></head><body>'
                . '<h1>' . $e($head['name']) . '</h1><div>' . $e($head['address']) . '</div><div><b>Result register</b>: ' . $e($batch['session_name']) . ', ' . $e($batch['programme_name']) . ' (' . $e($batch['programme_code'])
                . '), semester ' . $e($batch['semester_no']) . ', status ' . $e($batch['status']) . '</div>'
                . '<table><tr><th>Seat</th><th>Student</th><th>Sem</th><th>Courses (grade total/max)</th><th>Credits</th><th>SGPA</th><th>CGPA</th><th>Result</th></tr>' . $body . '</table></body></html>';

            return ['file' => $this->pdf->render($html), 'filename' => $name . '.pdf', 'mime' => 'application/pdf'];
        }

        return ['batch' => $this->presentBatch($batch), 'rows' => $lines];
    }

    /** Grade distribution per course and result counts of the batch. */
    public function summary(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $batch = $this->requireBatch($actor, $id);
        $rows = $this->model->batchResults($id);
        $courses = [];
        foreach ($this->model->entries(array_map(static fn ($r) => (int) $r['id'], $rows)) as $list) {
            foreach ($list as $e) {
                $c = &$courses[$e['course_code']];
                $c['course_code'] = $e['course_code'];
                $c['students'] = ($c['students'] ?? 0) + 1;
                $c['passed'] = ($c['passed'] ?? 0) + (int) $e['passed'];
                $c['grades'][$e['grade']] = ($c['grades'][$e['grade']] ?? 0) + 1;
                unset($c);
            }
        }
        ksort($courses);

        return ['batch' => $this->presentBatch($batch), 'results' => array_count_values(array_map(static fn ($r) => $r['result'], $rows)), 'courses' => array_values($courses)];
    }

    // --------------------------------------------------------------- results

    private function presentResult(array $r): array
    {
        return ['id' => (int) $r['id'], 'batch_id' => (int) $r['batch_id'], 'form_id' => (int) $r['form_id'], 'student_academic_id' => (int) $r['student_academic_id'],
            'seat_no' => $r['seat_no'] ?? null, 'enrolment_no' => $r['enrolment_no'] ?? null, 'name' => isset($r['firstname']) ? $this->name($r) : null,
            'programme_code' => $r['programme_code'] ?? null, 'session_code' => $r['session_code'] ?? null, 'semester_no' => (int) $r['semester_no'],
            'version' => $r['version'] === null ? null : (int) $r['version'], 'status' => $r['status'], 'reason' => $r['reason'], 'reason_note' => $r['reason_note'],
            'credits_registered' => $r['credits_registered'], 'credits_earned' => $r['credits_earned'], 'credit_points' => $r['credit_points'],
            'sgpa' => $r['sgpa'], 'cgpa' => $r['cgpa'], 'percentage' => $r['percentage'], 'result' => $r['result'], 'promoted' => (int) $r['promoted'] === 1,
            'backlogs' => (int) $r['backlogs'], 'grace_used' => $r['grace_used'], 'division' => $r['division_name'] ?? null, 'warnings' => $r['warnings'],
            'published_at' => $r['published_at'], 'superseded_by' => $r['superseded_by'] === null ? null : (int) $r['superseded_by']];
    }

    private function presentEntry(array $e): array
    {
        return ['id' => (int) $e['id'], 'course_id' => (int) $e['course_id'], 'course_code' => $e['course_code'] ?? null, 'course_title' => $e['course_title'] ?? null,
            'form_course_id' => $e['form_course_id'] === null ? null : (int) $e['form_course_id'], 'attempt' => (int) $e['attempt'], 'kept_previous' => (int) $e['kept_previous'] === 1,
            'credits' => $e['credits'], 'credit_bearing' => (int) $e['is_credit_bearing'] === 1, 'internal' => $e['internal_marks'], 'internal_max' => $e['internal_max'],
            'external' => $e['external_marks'], 'external_max' => $e['external_max'], 'grace' => $e['grace'], 'total' => $e['total'], 'max_total' => $e['max_total'],
            'percentage' => $e['percentage'], 'grade' => $e['grade'], 'grade_point' => $e['grade_point'], 'credit_points' => $e['credit_points'], 'passed' => (int) $e['passed'] === 1];
    }

    private function requireResult(array $actor, int $id): array
    {
        $row = $id > 0 ? $this->model->findResult($actor['branch_id'], $id) : null;
        if ($row === null) {
            throw UniversityException::notFound('Result not found.');
        }
        $this->assertInScope($actor, (int) $row['org_unit_id']);

        return $row;
    }

    /** Filters: session_id, programme_id, semester_no, status (default published). */
    public function results(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = ['status' => in_array($filters['status'] ?? null, self::LISTED_STATUSES, true) ? $filters['status'] : 'published'];
        foreach (['session_id', 'programme_id', 'batch_id'] as $key) {
            if (($id = $this->idOf($filters[$key] ?? null)) !== null) {
                $clean[$key] = $id;
            }
        }
        if (($sem = $this->idOf($filters['semester_no'] ?? null)) !== null) {
            $clean['semester_no'] = $sem;
        }
        if (!isset($clean['session_id']) && !isset($clean['batch_id'])) {
            throw UniversityException::validation(['session_id' => 'Choose the exam session (or batch).']);
        }

        return array_map(fn ($r) => $this->presentResult($r), $this->model->results($actor['branch_id'], $clean, $this->unitScope($actor), 5000));
    }

    public function resultDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $r = $this->requireResult($actor, $id);
        $history = $this->model->results($actor['branch_id'], ['student_academic_id' => (int) $r['student_academic_id'], 'semester_no' => (int) $r['semester_no']], null, 100);

        return $this->presentResult($r) + [
            'courses' => array_values(array_map(fn ($e) => $this->presentEntry($e), $this->model->entries([$id])[$id] ?? [])),
            'versions' => array_map(static fn ($h) => ['id' => (int) $h['id'], 'version' => $h['version'] === null ? null : (int) $h['version'], 'status' => $h['status'], 'reason' => $h['reason'],
                'result' => $h['result'], 'sgpa' => $h['sgpa'], 'published_at' => $h['published_at']], $history),
        ];
    }

    /** Current results of a student, every semester. */
    public function studentResults(array $actor, int $academicId): array
    {
        $this->assertReady($actor);
        $academic = $academicId > 0 ? $this->model->academic($actor['branch_id'], $academicId) : null;
        if ($academic === null) {
            throw UniversityException::notFound('Student not found.');
        }
        $this->assertInScope($actor, (int) $academic['org_unit_id']);
        $rows = $this->model->results($actor['branch_id'], ['student_academic_id' => $academicId, 'status' => 'published'], null, 100);
        $entries = $this->model->entries(array_map(static fn ($r) => (int) $r['id'], $rows));

        return ['student_academic_id' => $academicId, 'enrolment_no' => $academic['enrolment_no'],
            'semesters' => array_map(fn ($r) => $this->presentResult($r) + ['courses' => array_values(array_map(fn ($e) => $this->presentEntry($e), $entries[(int) $r['id']] ?? []))], $rows)];
    }

    /** {reason} Re-grades a withheld result once its case is decided — exam office. */
    public function release(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $r = $this->requireResult($actor, $id);
        $reason = $this->reason($input);
        if ($r['status'] !== 'published' || $r['result'] !== 'withheld') {
            throw UniversityException::conflict('Only the current version of a withheld result can be released.', 'NOT_WITHHELD');
        }
        $fcIds = [];
        foreach ($this->model->entries([$id])[$id] ?? [] as $e) {
            if ($e['grade'] === 'WH' && $e['form_course_id'] !== null) {
                $fcIds[] = (int) $e['form_course_id'];
            }
        }
        $formIds = array_values(array_unique($this->model->formsOfFormCourses($fcIds)));
        $newIds = $this->model->transaction(function () use ($actor, $formIds, $reason) {
            $ids = [];
            foreach ($formIds as $formId) {
                $form = $this->model->findForm($actor['branch_id'], $formId);
                $this->rebuildMarks($actor, array_map(static fn ($fc) => (int) $fc['id'], $this->model->formCourses([$formId])), null);
                $ids = array_merge($ids, $this->engine()->reprocessForm($actor, $form, 'release', $reason));
            }

            return $ids;
        });
        $current = $this->model->currentResultOf((int) $r['student_academic_id'], (int) $r['semester_no']);
        if ($newIds === [] || $current === null || $current['result'] === 'withheld') {
            throw UniversityException::conflict('The result is still withheld: decide the open unfair-means case first.', 'STILL_WITHHELD');
        }
        $this->log($actor, 'UPDATE', $id, ['result' => 'withheld'], ['new_result_id' => (int) $current['id'], 'result' => $current['result'], 'reason' => $reason], 'Withheld result released');

        return $this->resultDetail($actor, (int) $current['id']);
    }

    // ------------------------------------------------------------- revisions

    private function presentRevision(array $rv): array
    {
        return ['id' => (int) $rv['id'], 'result_id' => (int) $rv['result_id'], 'form_course_id' => (int) $rv['form_course_id'], 'course_code' => $rv['course_code'],
            'enrolment_no' => $rv['enrolment_no'], 'name' => $this->name($rv), 'semester_no' => (int) $rv['semester_no'], 'field' => $rv['field'],
            'paper_id' => $rv['paper_id'] === null ? null : (int) $rv['paper_id'], 'component_id' => $rv['component_id'] === null ? null : (int) $rv['component_id'],
            'old_value' => $rv['old_value'], 'new_value' => $rv['new_value'], 'reason' => $rv['reason'], 'status' => $rv['status'],
            'workflow_instance_id' => $rv['workflow_instance_id'] === null ? null : (int) $rv['workflow_instance_id'],
            'new_result_id' => $rv['new_result_id'] === null ? null : (int) $rv['new_result_id'], 'applied_at' => $rv['applied_at'], 'created_at' => $rv['created_at']];
    }

    /** Filters: status, session_id — exam office. */
    public function revisions(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $clean = [];
        if (in_array($filters['status'] ?? null, ['draft', 'in_approval', 'applied', 'rejected', 'cancelled'], true)) {
            $clean['status'] = $filters['status'];
        }
        if (($id = $this->idOf($filters['session_id'] ?? null)) !== null) {
            $clean['session_id'] = $id;
        }

        return array_map(fn ($rv) => $this->presentRevision($rv), $this->model->revisions($actor['branch_id'], $clean));
    }

    /**
     * {result_id, form_course_id, field: external|internal, paper_id | component_id, new_value, reason}
     * — exam office; saved as a draft, then submitted.
     */
    public function createRevision(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $result = $this->requireResult($actor, (int) ($this->idOf($input['result_id'] ?? null) ?? 0));
        if ($result['status'] !== 'published' || $result['batch_status'] !== 'published') {
            throw UniversityException::conflict('Only the current version of a published result can be revised.', 'NOT_PUBLISHED');
        }
        $fcId = (int) ($this->idOf($input['form_course_id'] ?? null) ?? 0);
        $entry = null;
        foreach ($this->model->entries([(int) $result['id']])[(int) $result['id']] ?? [] as $e) {
            if ((int) $e['form_course_id'] === $fcId && $e['form_course_id'] !== null) {
                $entry = $e;
            }
        }
        if ($entry === null || $entry['marks_id'] === null) {
            throw UniversityException::validation(['form_course_id' => 'Choose an exam course of this result.']);
        }
        if ($this->model->openRevision($fcId) !== null) {
            throw UniversityException::conflict('This course already has a revision in progress.', 'REVISION_EXISTS');
        }
        $formId = $this->model->formsOfFormCourses([$fcId])[$fcId];
        $form = $this->model->findForm($actor['branch_id'], $formId);
        $fc = $this->model->formCourse((int) $form['session_id'], $fcId);
        $errors = [];
        $field = $this->choice($input['field'] ?? null, ['external', 'internal'], 'field', $errors);
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $target = [];
        if ($field === 'external') {
            $paper = $this->model->paper((int) $form['session_id'], (int) ($this->idOf($input['paper_id'] ?? null) ?? 0));
            if ($paper === null || (int) $paper['course_id'] !== (int) $fc['course_id'] || $paper['marks_status'] !== 'locked') {
                throw UniversityException::validation(['paper_id' => 'Choose a locked paper of this course in the student\'s exam session.']);
            }
            $attendance = $this->model->attendanceOf((int) $paper['id'], $fcId);
            if ($attendance === null || $attendance['status'] !== 'present') {
                throw UniversityException::validation(['paper_id' => 'The student was not present for this paper.']);
            }
            $old = $paper['paper_type'] === 'theory' ? ($this->model->bookOfFormCourse((int) $paper['id'], $fcId)['final_marks'] ?? null) : ($this->model->practicalMark((int) $paper['id'], $fcId)['marks'] ?? null);
            $value = $this->marksValue($input['new_value'] ?? null, (string) $paper['max_marks'], 'new_value', $errors, 'New value');
            $target = ['paper_id' => (int) $paper['id']];
        } else {
            $componentId = (int) ($this->idOf($input['component_id'] ?? null) ?? 0);
            $row = $componentId > 0 ? $this->model->internalMarkRow($componentId, (int) $fc['course_registration_id']) : null;
            if ($row === null || $row['sheet_status'] !== 'approved') {
                throw UniversityException::validation(['component_id' => 'Choose a component of the student\'s approved internal-marks sheet.']);
            }
            $old = $row['status'] === 'marked' ? $row['marks'] : $row['status'];
            $value = $this->marksValue($input['new_value'] ?? null, (string) $row['max_marks'], 'new_value', $errors, 'New value');
            $target = ['component_id' => $componentId];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ((string) $old === (string) $value) {
            throw UniversityException::validation(['new_value' => 'The new value is the same as the current one.']);
        }
        $id = $this->model->writeRow('univexam_result_revisions', $target + ['fk_branchID' => $actor['branch_id'], 'result_id' => (int) $result['id'], 'marks_id' => (int) $entry['marks_id'],
            'form_course_id' => $fcId, 'field' => $field, 'old_value' => $old === null ? null : mb_substr((string) $old, 0, 20), 'new_value' => $value, 'reason' => $reason, 'created_by' => $actor['id']]);
        $this->log($actor, 'CREATE', $id, [], ['result_id' => (int) $result['id'], 'form_course_id' => $fcId, 'field' => $field, 'old' => $old, 'new' => $value, 'reason' => $reason], 'Result revision created');

        return $this->presentRevision($this->model->findRevision($actor['branch_id'], $id));
    }

    /** Draft -> M4 uni_result_revision — exam office. */
    public function submitRevision(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $rv = $id > 0 ? $this->model->findRevision($actor['branch_id'], $id) : null;
        if ($rv === null) {
            throw UniversityException::notFound('Result revision not found.');
        }
        if ($rv['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft revision can be submitted.', 'INVALID_STATUS');
        }
        if ($rv['result_status'] !== 'published') {
            throw UniversityException::conflict('The result got a newer version; cancel this revision and create it again.', 'RESULTS_STALE');
        }
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $this->workflow->submit($actor, ['document_type' => 'uni_result_revision', 'document_id' => $id, 'org_unit_id' => (int) $rv['org_unit_id'],
            'document_ref' => $rv['enrolment_no'] . ' ' . $rv['course_code'] . ' ' . $rv['field']], true);
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'in_approval'], 'Result revision submitted');

        return $this->presentRevision($this->model->findRevision($actor['branch_id'], $id));
    }

    /** Cancels a draft revision — exam office. */
    public function cancelRevision(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $rv = $id > 0 ? $this->model->findRevision($actor['branch_id'], $id) : null;
        if ($rv === null) {
            throw UniversityException::notFound('Result revision not found.');
        }
        if ($rv['status'] !== 'draft') {
            throw UniversityException::conflict('Only a draft revision can be cancelled here; one in approval is withdrawn through the approval.', 'INVALID_STATUS');
        }
        $this->model->updateRow('univexam_result_revisions', $id, ['status' => 'cancelled']);
        $this->log($actor, 'UPDATE', $id, ['status' => 'draft'], ['status' => 'cancelled'], 'Result revision cancelled');

        return $this->presentRevision($this->model->findRevision($actor['branch_id'], $id));
    }
}
