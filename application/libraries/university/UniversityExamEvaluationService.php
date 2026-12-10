<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExamMarksSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityWorkflowService.php';

/**
 * Evaluation and marks (module U5b, E5b-Q7, Q8, Q10).
 *
 * - Coding: once a theory paper's attendance is locked, every present answer
 *   book gets a random 7-digit dummy number (unique in the session; the seat
 *   number when the session turns dummy numbers off) and books are shuffled
 *   into bundles of bundle_size, one bundle row per valuation round. Only the
 *   exam office sees the dummy-to-student key.
 * - Valuation: the exam office gives each bundle to an evaluator appointed
 *   for the paper (never the same evaluator for two rounds of a book). The
 *   evaluator (or the exam office on their behalf) enters total marks per
 *   dummy number and submits the bundle; submitted marks are final for the
 *   evaluator. UniversityExamMarksBuilder::bookResult decides each book; a
 *   third valuation goes to a round-3 bundle.
 * - Practical / viva: the paper's practical examiners mark present / absent
 *   and the marks per student (seat number, no coding) and confirm the sheet.
 * - Moderation: one paper-wide add / scale through the M4 chain
 *   uni_marks_moderation. Raw marks are kept.
 * - Lock: decodes and writes univexam_marks for every student course of the
 *   paper's course. Later changes are exam office only, with a reason, and
 *   go to univexam_mark_changes.
 */
final class UniversityExamEvaluationService
{
    use UniversityExamMarksSupport;

    private $model;
    private UniversityScopeService $scopes;
    private ?UniversityWorkflowService $workflow;
    private $vault = null;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, UniversityScopeService $scopes, ?UniversityWorkflowService $workflow, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->workflow = $workflow;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    /**
     * Listener for UniversityWorkflowService: a moderation follows its run.
     *
     * @return array<string, callable>
     */
    public static function workflowListeners($model, ?callable $now = null): array
    {
        $now = $now ?? static fn (): string => date('Y-m-d H:i:s');

        return [
            'uni_marks_moderation' => static function (int $branchId, int $id, string $status, int $instanceId) use ($model, $now): void {
                if ($model->moderationRow($branchId, $id) === null) {
                    return;
                }
                $map = ['pending' => ['status' => 'in_approval'], 'approved' => ['status' => 'approved', 'approved_at' => $now()], 'rejected' => ['status' => 'rejected'],
                    'returned' => ['status' => 'draft'], 'cancelled' => ['status' => 'cancelled']];
                $model->update('univexam_moderations', $id, ($map[$status] ?? ['status' => 'draft']) + ['workflow_instance_id' => $instanceId]);
            },
        ];
    }

    // --------------------------------------------------------------- settings

    public function marksSettings(array $actor, int $sessionId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $s = $this->requireSession($actor, $sessionId);

        return ['session_id' => $sessionId, 'valuation_mode' => $s['valuation_mode'], 'third_valuation_pct' => $s['third_valuation_pct'], 'rounding' => $s['rounding'],
            'dummy_numbers' => (int) $s['dummy_numbers'] === 1, 'bundle_size' => (int) $s['bundle_size'], 'qp_release_minutes' => (int) $s['qp_release_minutes'],
            'rates' => ['setter' => $s['rate_setter'], 'moderator' => $s['rate_moderator'], 'evaluator' => $s['rate_evaluator'], 'practical' => $s['rate_practical']]]
            + (array_key_exists('recheck_window_days', $s) ? ['recheck' => ['window_days' => (int) $s['recheck_window_days'], 'fee_photocopy' => $s['fee_photocopy'],
                'fee_retotal' => $s['fee_retotal'], 'fee_revaluation' => $s['fee_revaluation'], 'revaluation_change_pct' => $s['revaluation_change_pct']]] : []);
    }

    /**
     * {valuation_mode?, third_valuation_pct?, rounding?, dummy_numbers?, bundle_size?, qp_release_minutes?, rate_setter?, rate_moderator?,
     *  rate_evaluator?, rate_practical?, recheck_window_days?, fee_photocopy?, fee_retotal?, fee_revaluation?, revaluation_change_pct? (U5c)}
     * — exam office. Mode and dummy numbers are fixed once a paper is coded; the third-valuation
     * limit and rounding once an answer book has a final mark.
     */
    public function saveMarksSettings(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $current = $this->requireSession($actor, $sessionId);
        $errors = [];
        $pick = fn (string $f) => array_key_exists($f, $input) ? $input[$f] : $current[$f];
        $data = [
            'valuation_mode' => $this->choice($pick('valuation_mode'), ['single', 'double'], 'valuation_mode', $errors),
            'third_valuation_pct' => $this->decimal($pick('third_valuation_pct'), 2, 100, 'third_valuation_pct', $errors, false, 'Third-valuation limit'),
            'rounding' => $this->choice($pick('rounding'), ['up', 'nearest', 'none'], 'rounding', $errors),
            'dummy_numbers' => array_key_exists('dummy_numbers', $input) ? $this->flag($input['dummy_numbers'], true) : (int) $current['dummy_numbers'],
            'bundle_size' => $this->intIn($pick('bundle_size'), 1, 500, 'bundle_size', $errors, false, 'Bundle size'),
            'qp_release_minutes' => $this->intIn($pick('qp_release_minutes'), 0, 720, 'qp_release_minutes', $errors, false, 'Question-paper release (minutes)'),
        ];
        foreach (['rate_setter' => 'Setter rate', 'rate_moderator' => 'Moderator rate', 'rate_evaluator' => 'Evaluator rate', 'rate_practical' => 'Practical examiner rate'] as $f => $label) {
            $data[$f] = $this->money($pick($f), $f, $errors, false, $label);
        }
        if (array_key_exists('recheck_window_days', $current)) {
            // U5c (migration 011): recheck window, fees per course and the revaluation threshold.
            $data['recheck_window_days'] = $this->intIn($pick('recheck_window_days'), 0, 365, 'recheck_window_days', $errors, false, 'Recheck window (days)');
            foreach (['fee_photocopy' => 'Photocopy fee', 'fee_retotal' => 'Re-totalling fee', 'fee_revaluation' => 'Revaluation fee'] as $f => $label) {
                $data[$f] = $this->money($pick($f), $f, $errors, false, $label);
            }
            $data['revaluation_change_pct'] = $this->decimal($pick('revaluation_change_pct'), 2, 100, 'revaluation_change_pct', $errors, false, 'Revaluation threshold');
        }
        if ($errors === [] && UniversityExamMarksBuilder::toHundredths($data['third_valuation_pct']) === 0) {
            $errors['third_valuation_pct'] = 'Third-valuation limit must be more than 0.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $papers = $this->model->paperProgress($sessionId);
        $coded = array_filter($papers, static fn ($p) => $p['coded_at'] !== null) !== [];
        $final = array_filter($papers, static fn ($p) => (int) $p['books_final'] > 0) !== [];
        if ($coded && ($data['valuation_mode'] !== $current['valuation_mode'] || $data['dummy_numbers'] !== (int) $current['dummy_numbers'])) {
            throw UniversityException::conflict('Answer books are already coded; the valuation mode and dummy numbering can no longer change.', 'SETTINGS_LOCKED');
        }
        if ($final && ($data['rounding'] !== $current['rounding'] || $data['third_valuation_pct'] !== $current['third_valuation_pct'])) {
            throw UniversityException::conflict('Answer books already have final marks; rounding and the third-valuation limit can no longer change.', 'SETTINGS_LOCKED');
        }
        $this->model->update('univexam_sessions', $sessionId, $data + ['updated_by' => $actor['id']]);
        $this->log($actor, 'UPDATE', $sessionId, array_intersect_key($current, $data), $data, 'Exam marks settings updated');

        return $this->marksSettings($actor, $sessionId);
    }

    // ---------------------------------------------------------------- coding

    /** Gives every present answer book of a theory paper a dummy number and bundles — exam office. */
    public function codePaper(array $actor, int $sessionId, int $paperId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $paper = $this->requirePaper($session, $paperId);
        if ($paper['paper_type'] !== 'theory') {
            throw UniversityException::conflict('Practical papers are marked on the practical sheet, without answer books.', 'NOT_THEORY');
        }
        if ($paper['coded_at'] !== null) {
            throw UniversityException::conflict('The answer books of this paper are already coded.', 'ALREADY_CODED');
        }
        if ($paper['attendance_locked_at'] === null) {
            throw UniversityException::conflict('Lock the attendance of the slot first.', 'ATTENDANCE_NOT_LOCKED');
        }
        $present = $this->model->presentWithoutBook($paperId);
        shuffle($present);
        $size = (int) $session['bundle_size'];
        $rounds = $session['valuation_mode'] === 'double' ? [1, 2] : [1];
        $useDummy = (int) $session['dummy_numbers'] === 1;
        $bundles = (int) ceil(count($present) / $size);
        $this->model->transaction(function () use ($present, $size, $rounds, $useDummy, $bundles, $sessionId, $paperId) {
            $bundleIds = [];
            for ($n = 1; $n <= $bundles; $n++) {
                foreach ($rounds as $round) {
                    $bundleIds[$n][$round] = $this->model->insert('univexam_bundles', ['paper_id' => $paperId, 'bundle_no' => $n, 'round' => $round, 'created_at' => ($this->now)()]);
                }
            }
            $used = [];
            $valuations = [];
            foreach ($present as $i => $p) {
                $dummy = $useDummy ? $this->freshDummy($sessionId, $used) : $p['seat_no'] . '/' . $paperId;
                $n = intdiv($i, $size) + 1;
                $bookId = $this->model->insert('univexam_answer_books', ['session_id' => $sessionId, 'paper_id' => $paperId, 'attendance_id' => (int) $p['id'], 'dummy_no' => $dummy, 'bundle_no' => $n]);
                foreach ($rounds as $round) {
                    $valuations[] = ['answer_book_id' => $bookId, 'round' => $round, 'bundle_id' => $bundleIds[$n][$round]];
                }
            }
            $this->model->insertMany('univexam_valuations', $valuations);
            $this->model->update('univexam_papers', $paperId, ['coded_at' => ($this->now)(), 'marks_status' => 'evaluating']);

            return true;
        });
        $this->log($actor, 'UPDATE', $paperId, [], ['answer_books' => count($present), 'bundles' => $bundles, 'rounds' => count($rounds)], 'Answer books coded');

        return ['paper_id' => $paperId, 'answer_books' => count($present), 'bundles' => $bundles, 'rounds' => $rounds, 'dummy_numbers' => $useDummy];
    }

    private function freshDummy(int $sessionId, array &$used): string
    {
        for ($try = 0; $try < 50; $try++) {
            $dummy = (string) random_int(1000000, 9999999);
            if (!isset($used[$dummy]) && !$this->model->dummyTaken($sessionId, $dummy)) {
                $used[$dummy] = true;

                return $dummy;
            }
        }
        throw new RuntimeException('Could not find a free dummy number.');
    }

    /** {key: 1} adds the student behind each dummy number (logged) — exam office. */
    public function answerBooks(array $actor, int $sessionId, int $paperId, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $this->requirePaper($session, $paperId);
        $key = ($filters['key'] ?? null) === '1';
        if ($key) {
            $this->log($actor, 'UPDATE', $paperId, [], ['dummy_key_viewed' => true], 'Dummy-number key viewed');
        }

        return array_map(function ($b) use ($key) {
            $row = ['id' => (int) $b['id'], 'dummy_no' => $b['dummy_no'], 'bundle_no' => (int) $b['bundle_no'], 'final_marks' => $b['final_marks'], 'status' => $b['status']];

            return $key ? $row + ['answer_book_no' => $b['answer_book_no'], 'seat_no' => $b['seat_no'], 'enrolment_no' => $b['enrolment_no'], 'name' => $this->name($b), 'form_course_id' => (int) $b['form_course_id']] : $row;
        }, $this->model->books($paperId, $key));
    }

    /** Answer-book number -> dummy number -> bundle, for the confidential coding section (CSV) — exam office. */
    public function stickerList(array $actor, int $sessionId, int $paperId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $paper = $this->requirePaper($session, $paperId);
        $lines = [['Answer book', 'Dummy number', 'Bundle']];
        $books = $this->model->books($paperId, true);
        usort($books, static fn ($a, $b) => [$a['bundle_no'], $a['answer_book_no']] <=> [$b['bundle_no'], $b['answer_book_no']]);
        foreach ($books as $b) {
            $lines[] = [$b['answer_book_no'], $b['dummy_no'], $b['bundle_no']];
        }
        $this->log($actor, 'UPDATE', $paperId, [], ['sticker_list' => count($books)], 'Dummy-number sticker list printed');

        return ['paper_id' => $paperId, 'course_code' => $paper['course_code'], 'count' => count($books), 'csv' => self::csvLines($lines)];
    }

    // --------------------------------------------------------------- bundles

    private function presentBundle(array $b): array
    {
        return ['id' => (int) $b['id'], 'paper_id' => (int) $b['paper_id'], 'bundle_no' => (int) $b['bundle_no'], 'round' => (int) $b['round'], 'status' => $b['status'],
            'appointment_id' => $b['appointment_id'] === null ? null : (int) $b['appointment_id'], 'evaluator_name' => $b['evaluator_name'] ?? null,
            'books' => (int) ($b['books'] ?? 0), 'entered' => (int) ($b['entered'] ?? 0), 'assigned_at' => $b['assigned_at'], 'submitted_at' => $b['submitted_at']];
    }

    public function bundles(array $actor, int $sessionId, int $paperId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $this->requirePaper($session, $paperId);

        return array_map(fn ($b) => $this->presentBundle($b), $this->model->bundles($paperId));
    }

    private function requireBundle(array $actor, int $bundleId, bool $ownerAllowed): array
    {
        $bundle = $bundleId > 0 ? $this->model->findBundle($actor['branch_id'], $bundleId) : null;
        if ($bundle === null) {
            throw UniversityException::notFound('Bundle not found.');
        }
        $owner = empty($actor['is_admin']) && $bundle['evaluator_staff_id'] !== null && (int) $bundle['evaluator_staff_id'] === $actor['id'];
        if (!($ownerAllowed && $owner) && !$this->isExamOffice($actor)) {
            throw new UniversityException(403, 'Only the evaluator of this bundle (or the exam office) can open it.', 'FORBIDDEN');
        }
        $bundle['is_owner'] = $owner;

        return $bundle;
    }

    /** {appointment_id} — exam office. */
    public function assignBundle(array $actor, int $bundleId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $bundle = $this->requireBundle($actor, $bundleId, false);
        if ($bundle['status'] === 'submitted') {
            throw UniversityException::conflict('This bundle is already submitted.', 'INVALID_STATUS');
        }
        $appointment = ($aid = $this->idOf($input['appointment_id'] ?? null)) === null ? null : $this->model->findAppointment((int) $bundle['session_id'], $aid);
        if ($appointment === null || (int) $appointment['paper_id'] !== (int) $bundle['paper_id'] || $appointment['role'] !== 'evaluator' || $appointment['status'] !== 'active') {
            throw UniversityException::validation(['appointment_id' => 'Choose an active evaluator of this paper.']);
        }
        if (in_array($aid, $this->model->otherRoundEvaluators($this->model->bundleBooks($bundleId), (int) $bundle['round']), true)) {
            throw UniversityException::conflict($appointment['examiner_name'] . ' values another round of these answer books.', 'SAME_EVALUATOR');
        }
        $this->model->update('univexam_bundles', $bundleId, ['appointment_id' => $aid, 'status' => 'assigned', 'assigned_at' => ($this->now)()]);
        $this->log($actor, 'UPDATE', $bundleId, ['appointment_id' => $bundle['appointment_id']], ['appointment_id' => $aid], 'Answer-book bundle assigned');

        return $this->presentBundle(array_values(array_filter($this->model->bundles((int) $bundle['paper_id']), static fn ($b) => (int) $b['id'] === $bundleId))[0]);
    }

    /** Bundles of the signed-in evaluator. */
    public function myBundles(array $actor): array
    {
        $this->assertReady($actor);
        if (!empty($actor['is_admin'])) {
            return [];
        }

        return array_map(static fn ($b) => ['id' => (int) $b['id'], 'session_id' => (int) $b['session_id'], 'session_name' => $b['session_name'], 'course_code' => $b['course_code'],
            'bundle_no' => (int) $b['bundle_no'], 'round' => (int) $b['round'], 'status' => $b['status'], 'max_marks' => $b['max_marks'], 'books' => (int) $b['books'], 'entered' => (int) $b['entered']],
            $this->model->bundlesOfStaff($actor['branch_id'], $actor['id']));
    }

    /** Dummy numbers and this round's marks only — the evaluator or the exam office. */
    public function bundleSheet(array $actor, int $bundleId): array
    {
        $this->assertReady($actor);
        $bundle = $this->requireBundle($actor, $bundleId, true);

        return ['id' => $bundleId, 'course_code' => $bundle['course_code'], 'bundle_no' => (int) $bundle['bundle_no'], 'round' => (int) $bundle['round'], 'status' => $bundle['status'],
            'max_marks' => $bundle['max_marks'], 'rows' => array_map(static fn ($v) => ['valuation_id' => (int) $v['id'], 'dummy_no' => $v['dummy_no'], 'marks' => $v['marks']],
                $this->model->bundleValuations($bundleId))];
    }

    /** {marks: [{valuation_id, marks}]} — the evaluator, or the exam office on their behalf. */
    public function saveValuations(array $actor, int $bundleId, array $input): array
    {
        $this->assertReady($actor);
        $bundle = $this->requireBundle($actor, $bundleId, true);
        if ($bundle['status'] !== 'assigned') {
            throw UniversityException::conflict($bundle['status'] === 'submitted' ? 'This bundle is submitted; ask the exam office to reopen it.' : 'Assign the bundle to an evaluator first.', 'INVALID_STATUS');
        }
        $rows = $input['marks'] ?? null;
        if (!is_array($rows) || !array_is_list($rows) || $rows === [] || count($rows) > 500) {
            throw UniversityException::validation(['marks' => 'Send the marks per answer book.']);
        }
        $valuations = [];
        foreach ($this->model->bundleValuations($bundleId) as $v) {
            $valuations[(int) $v['id']] = $v;
        }
        $errors = [];
        $clean = [];
        foreach ($rows as $i => $row) {
            $vid = is_array($row) ? $this->idOf($row['valuation_id'] ?? null) : null;
            if ($vid === null || !isset($valuations[$vid])) {
                $errors["marks.$i.valuation_id"] = 'Choose an answer book of this bundle.';
                continue;
            }
            $marks = $this->marksValue($row['marks'] ?? null, (string) $bundle['max_marks'], "marks.$i.marks", $errors);
            $clean[$vid] = $marks;
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $onBehalf = !$bundle['is_owner'] ? 1 : 0;
        $now = ($this->now)();
        $this->model->transaction(function () use ($clean, $actor, $onBehalf, $now) {
            foreach ($clean as $vid => $marks) {
                $this->model->update('univexam_valuations', $vid, ['marks' => $marks, 'entered_by' => $actor['id'], 'on_behalf' => $onBehalf, 'entered_at' => $now]);
            }

            return true;
        });

        return $this->bundleSheet($actor, $bundleId);
    }

    /** Submits a fully marked bundle; decides each book (final, or a third valuation). */
    public function submitBundle(array $actor, int $bundleId): array
    {
        $this->assertReady($actor);
        $bundle = $this->requireBundle($actor, $bundleId, true);
        if ($bundle['status'] !== 'assigned') {
            throw UniversityException::conflict('Only an assigned bundle can be submitted.', 'INVALID_STATUS');
        }
        $missing = array_filter($this->model->bundleValuations($bundleId), static fn ($v) => $v['marks'] === null);
        if ($missing !== []) {
            throw UniversityException::conflict(count($missing) . ' answer book(s) in this bundle have no marks yet.', 'INCOMPLETE');
        }
        $counts = $this->model->transaction(function () use ($bundle, $bundleId) {
            $this->model->update('univexam_bundles', $bundleId, ['status' => 'submitted', 'submitted_at' => ($this->now)()]);

            return $this->decideBooks($bundle, $this->model->bundleBooks($bundleId));
        });
        $this->log($actor, 'UPDATE', $bundleId, ['status' => 'assigned'], ['status' => 'submitted'] + $counts, 'Answer-book bundle submitted');

        return ['id' => $bundleId, 'status' => 'submitted'] + $counts;
    }

    /** @return array{final:int, third_needed:int, pending:int} */
    private function decideBooks(array $bundle, array $bookIds): array
    {
        $counts = ['final' => 0, 'third_needed' => 0, 'pending' => 0];
        $max = UniversityExamMarksBuilder::toHundredths($bundle['max_marks']);
        $limit = UniversityExamMarksBuilder::toHundredths($bundle['third_valuation_pct']);
        foreach ($this->model->bookValuations($bookIds) as $bookId => $rounds) {
            $marks = [];
            foreach ($rounds as $round => $v) {
                if ($v['bundle_status'] === 'submitted' && $v['marks'] !== null) {
                    $marks[$round] = UniversityExamMarksBuilder::toHundredths($v['marks']);
                }
            }
            $result = UniversityExamMarksBuilder::bookResult($marks, $bundle['valuation_mode'], $limit, $max, $bundle['rounding']);
            if ($result['status'] === 'third_needed' && !isset($rounds[3])) {
                $third = $this->model->openThirdBundle((int) $bundle['paper_id'], (int) $bundle['bundle_size']);
                $thirdId = $third !== null ? (int) $third['id']
                    : $this->model->insert('univexam_bundles', ['paper_id' => (int) $bundle['paper_id'], 'bundle_no' => $this->model->maxBundleNo((int) $bundle['paper_id'], 3) + 1, 'round' => 3, 'created_at' => ($this->now)()]);
                $this->model->insert('univexam_valuations', ['answer_book_id' => $bookId, 'round' => 3, 'bundle_id' => $thirdId]);
            }
            $this->model->update('univexam_answer_books', $bookId, ['status' => $result['status'], 'final_marks' => $result['final'] === null ? null : UniversityExamMarksBuilder::fromHundredths($result['final'])]);
            $counts[$result['status']]++;
        }

        return $counts;
    }

    /** {reason} — exam office; the evaluator can correct and submit again. Not after the paper is locked. */
    public function reopenBundle(array $actor, int $bundleId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $bundle = $this->requireBundle($actor, $bundleId, false);
        $reason = $this->reason($input);
        if ($bundle['status'] !== 'submitted') {
            throw UniversityException::conflict('Only a submitted bundle can be reopened.', 'INVALID_STATUS');
        }
        if ($bundle['marks_status'] === 'locked') {
            throw UniversityException::conflict('The paper is locked; change a mark with a reason instead.', 'PAPER_LOCKED');
        }
        $bookIds = $this->model->bundleBooks($bundleId);
        $valuations = $this->model->bookValuations($bookIds);
        if ((int) $bundle['round'] < 3) {
            foreach ($valuations as $rounds) {
                if (isset($rounds[3]) && $rounds[3]['bundle_status'] === 'submitted') {
                    throw UniversityException::conflict('A third valuation of these books is already submitted; reopen that bundle first.', 'THIRD_DONE');
                }
            }
        }
        $this->model->transaction(function () use ($bundle, $bundleId, $valuations) {
            $this->model->update('univexam_bundles', $bundleId, ['status' => 'assigned', 'submitted_at' => null]);
            foreach ($valuations as $bookId => $rounds) {
                if ((int) $bundle['round'] < 3 && isset($rounds[3])) {
                    $this->model->deleteValuation((int) $rounds[3]['id']);
                }
                $this->model->update('univexam_answer_books', $bookId, ['status' => (int) $bundle['round'] === 3 ? 'third_needed' : 'pending', 'final_marks' => null]);
            }
            $this->model->deleteEmptyThirdBundles((int) $bundle['paper_id']);

            return true;
        });
        $this->log($actor, 'UPDATE', $bundleId, ['status' => 'submitted'], ['status' => 'assigned', 'reason' => $reason], 'Answer-book bundle reopened');

        return ['id' => $bundleId, 'status' => 'assigned'];
    }

    // -------------------------------------------------------------- practical

    private function assertPracticalAccess(array $actor, array $paper): void
    {
        if ($paper['paper_type'] !== 'practical') {
            throw UniversityException::conflict('This is a theory paper.', 'NOT_PRACTICAL');
        }
        if ($this->isExamOffice($actor)) {
            return;
        }
        if ($this->model->staffAppointments($actor['branch_id'], $actor['id'], (int) $paper['id'], 'practical_internal') === []
            && $this->model->staffAppointments($actor['branch_id'], $actor['id'], (int) $paper['id'], 'practical_external') === []) {
            throw new UniversityException(403, 'Only the practical examiners of this paper (or the exam office) can open its marks sheet.', 'FORBIDDEN');
        }
    }

    public function practicalSheet(array $actor, int $sessionId, int $paperId): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $sessionId);
        $paper = $this->requirePaper($session, $paperId);
        $this->assertPracticalAccess($actor, $paper);
        $examiners = array_values(array_filter($this->model->appointments($sessionId, ['paper_id' => $paperId, 'status' => 'active']), static fn ($a) => str_starts_with($a['role'], 'practical_')));

        return ['paper_id' => $paperId, 'course_code' => $paper['course_code'], 'max_marks' => $paper['max_marks'], 'marks_status' => $paper['marks_status'],
            'practical_from' => $paper['practical_from'], 'practical_to' => $paper['practical_to'],
            'examiners' => array_map(static fn ($a) => ['appointment_id' => (int) $a['id'], 'role' => $a['role'], 'name' => $a['examiner_name'], 'confirmed_at' => $a['confirmed_at']], $examiners),
            'rows' => array_map(fn ($r) => ['form_course_id' => (int) $r['form_course_id'], 'seat_no' => $r['seat_no'], 'enrolment_no' => $r['enrolment_no'], 'name' => $this->name($r),
                'status' => $r['status'], 'marks' => $r['marks']], $this->model->practicalRoster($sessionId, $paperId))];
    }

    /** {rows: [{form_course_id, status: present|absent, marks?}], reason? (exam office, after the lock)} */
    public function savePractical(array $actor, int $sessionId, int $paperId, array $input): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $sessionId);
        $paper = $this->requirePaper($session, $paperId);
        $this->assertPracticalAccess($actor, $paper);
        $from = $paper['practical_from'] ?? $paper['exam_date'];
        if ($from !== null && ($this->today)() < $from) {
            throw UniversityException::conflict('Practical marks can be entered from ' . $from . '.', 'NOT_YET');
        }
        $locked = $paper['marks_status'] === 'locked';
        if ($locked && !$this->isExamOffice($actor)) {
            throw UniversityException::conflict('The paper is locked. Ask the exam office to change a mark.', 'PAPER_LOCKED');
        }
        $reason = $locked ? $this->reason($input) : null;
        $rows = $input['rows'] ?? null;
        if (!is_array($rows) || !array_is_list($rows) || $rows === [] || count($rows) > 1000) {
            throw UniversityException::validation(['rows' => 'Send the students to mark.']);
        }
        $roster = [];
        foreach ($this->model->practicalRoster($sessionId, $paperId) as $r) {
            $roster[(int) $r['form_course_id']] = $r;
        }
        $errors = [];
        $clean = [];
        foreach ($rows as $i => $row) {
            $fc = is_array($row) ? $this->idOf($row['form_course_id'] ?? null) : null;
            if ($fc === null || !isset($roster[$fc])) {
                $errors["rows.$i.form_course_id"] = 'Choose a student of this practical.';
                continue;
            }
            $status = $this->choice($row['status'] ?? null, ['present', 'absent'], "rows.$i.status", $errors);
            $marks = $status === 'present' ? $this->marksValue($row['marks'] ?? null, (string) $paper['max_marks'], "rows.$i.marks", $errors) : null;
            if ($status === 'absent' && $this->model->openCase($fc, $paperId) !== null) {
                $errors["rows.$i.status"] = 'This student has an unfair-means case for the paper and cannot be marked absent.';
            }
            $clean[$fc] = [$status, $marks];
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $now = ($this->now)();
        $this->model->transaction(function () use ($clean, $roster, $sessionId, $paperId, $actor, $now, $reason, $locked) {
            $onBehalf = $this->isExamOffice($actor) ? 1 : 0;
            foreach ($clean as $fc => [$status, $marks]) {
                $old = $roster[$fc];
                if ($old['attendance_id'] === null) {
                    $this->model->insert('univexam_attendance', ['session_id' => $sessionId, 'paper_id' => $paperId, 'form_course_id' => $fc, 'status' => $status, 'marked_by' => $actor['id'], 'marked_at' => $now]);
                } elseif ($old['status'] !== $status) {
                    $this->model->update('univexam_attendance', (int) $old['attendance_id'], ['status' => $status, 'marked_by' => $actor['id'], 'marked_at' => $now]);
                }
                if ($marks === null) {
                    $this->model->deletePracticalMark($paperId, $fc);
                } elseif ($old['marks_id'] === null) {
                    $this->model->insert('univexam_practical_marks', ['paper_id' => $paperId, 'form_course_id' => $fc, 'marks' => $marks, 'entered_by' => $actor['id'], 'on_behalf' => $onBehalf]);
                } else {
                    $this->model->update('univexam_practical_marks', (int) $old['marks_id'], ['marks' => $marks, 'entered_by' => $actor['id'], 'on_behalf' => $onBehalf]);
                }
                if ($reason !== null) {
                    $this->logChange($actor, $sessionId, 'practical', (int) ($old['marks_id'] ?? $old['attendance_id'] ?? 0), $fc, 'marks', $old['status'] === 'absent' ? 'AB' : $old['marks'], $status === 'absent' ? 'AB' : $marks, $reason);
                }
            }
            $this->model->clearPracticalConfirmations($paperId);
            if ($locked) {
                $this->rebuildMarks($actor, array_keys($clean), $reason);
            }

            return true;
        });
        $this->log($actor, 'UPDATE', $paperId, [], ['students' => count($clean), 'reason' => $reason], 'Practical marks entered');

        return $this->practicalSheet($actor, $sessionId, $paperId);
    }

    /** Confirms the practical sheet as the signed-in examiner, or {appointment_id} by the exam office. */
    public function confirmPractical(array $actor, int $sessionId, int $paperId, array $input): array
    {
        $this->assertReady($actor);
        $session = $this->requireSession($actor, $sessionId);
        $paper = $this->requirePaper($session, $paperId);
        $this->assertPracticalAccess($actor, $paper);
        $mine = array_merge($this->model->staffAppointments($actor['branch_id'], $actor['id'], $paperId, 'practical_internal'),
            $this->model->staffAppointments($actor['branch_id'], $actor['id'], $paperId, 'practical_external'));
        if ($mine === [] && ($aid = $this->idOf($input['appointment_id'] ?? null)) !== null) {
            $one = $this->model->findAppointment($sessionId, $aid);
            if ($one === null || (int) $one['paper_id'] !== $paperId || !str_starts_with($one['role'], 'practical_')) {
                throw UniversityException::validation(['appointment_id' => 'Choose a practical examiner of this paper.']);
            }
            $mine = [$one];
        }
        if ($mine === []) {
            throw UniversityException::validation(['appointment_id' => 'Choose the practical examiner you confirm for.']);
        }
        $unmarked = array_filter($this->model->practicalRoster($sessionId, $paperId), static fn ($r) => $r['status'] === null);
        if ($unmarked !== []) {
            throw UniversityException::conflict(count($unmarked) . ' student(s) are not marked yet.', 'INCOMPLETE');
        }
        foreach ($mine as $a) {
            $this->model->update('univexam_appointments', (int) $a['id'], ['confirmed_at' => ($this->now)()]);
        }
        $this->log($actor, 'UPDATE', $paperId, [], ['confirmed' => array_map(static fn ($a) => $a['role'], $mine)], 'Practical marks confirmed');

        return $this->practicalSheet($actor, $sessionId, $paperId);
    }

    // ------------------------------------------------------------- moderation

    private function presentModeration(array $m): array
    {
        return ['id' => (int) $m['id'], 'paper_id' => (int) $m['paper_id'], 'course_code' => $m['course_code'], 'method' => $m['method'], 'value' => $m['value'],
            'reason' => $m['reason'], 'status' => $m['status'], 'workflow_instance_id' => $m['workflow_instance_id'] === null ? null : (int) $m['workflow_instance_id'],
            'approved_at' => $m['approved_at'], 'created_at' => $m['created_at']];
    }

    public function moderations(array $actor, int $sessionId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);

        return array_map(fn ($m) => $this->presentModeration($m), $this->model->moderations($sessionId));
    }

    /** Marks of the paper are complete: every book final (theory) or every student marked (practical). */
    private function evaluationComplete(array $paper, int $sessionId): bool
    {
        if ($paper['paper_type'] === 'practical') {
            return array_filter($this->model->practicalRoster($sessionId, (int) $paper['id']), static fn ($r) => $r['status'] === null) === [];
        }

        return $paper['coded_at'] !== null && $this->model->presentWithoutBook((int) $paper['id']) === []
            && array_filter($this->model->booksOfPaper((int) $paper['id']), static fn ($b) => $b['status'] !== 'final') === [];
    }

    /** {method: add | scale, value, reason} — exam office; goes straight to the approval chain uni_marks_moderation. */
    public function requestModeration(array $actor, int $sessionId, int $paperId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $paper = $this->requirePaper($session, $paperId);
        if ($paper['marks_status'] === 'locked') {
            throw UniversityException::conflict('The paper is locked.', 'PAPER_LOCKED');
        }
        if (!$this->evaluationComplete($paper, $sessionId)) {
            throw UniversityException::conflict('Finish the valuation of the paper before moderating it.', 'EVALUATION_INCOMPLETE');
        }
        if ($this->model->liveModeration($paperId) !== null) {
            throw UniversityException::conflict('This paper already has a moderation.', 'MODERATION_EXISTS');
        }
        $errors = [];
        $method = $this->choice($input['method'] ?? null, ['add', 'scale'], 'method', $errors);
        $value = $this->marksValue($input['value'] ?? null, (string) $paper['max_marks'], 'value', $errors, 'Value');
        $reason = $this->text($input['reason'] ?? null, 500, 'reason', $errors, true, 'Reason');
        if ($errors === [] && UniversityExamMarksBuilder::toHundredths($value) === 0) {
            $errors['value'] = 'Value must be more than 0.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $top = UniversityExamMarksBuilder::toHundredths($this->model->topMark($paperId, $paper['paper_type']) ?? '0');
        if ($method === 'scale' && $top === 0) {
            throw UniversityException::conflict('Nobody has marks on this paper, so there is nothing to scale.', 'NO_MARKS');
        }
        if ($this->workflow === null) {
            throw new RuntimeException('Approval engine not configured.');
        }
        $id = $this->model->insert('univexam_moderations', ['paper_id' => $paperId, 'method' => $method, 'value' => $value, 'reason' => $reason, 'created_by' => $actor['id']]);
        try {
            $this->workflow->submit($actor, ['document_type' => 'uni_marks_moderation', 'document_id' => $id, 'org_unit_id' => (int) $paper['org_unit_id'],
                'document_ref' => $paper['course_code'] . ' ' . $method . ' ' . $value], true);
        } catch (Throwable $e) {
            $this->model->delete('univexam_moderations', $id);
            throw $e;
        }
        $max = UniversityExamMarksBuilder::toHundredths($paper['max_marks']);
        $this->log($actor, 'CREATE', $id, [], ['paper_id' => $paperId, 'method' => $method, 'value' => $value, 'reason' => $reason], 'Marks moderation requested');

        return $this->presentModeration($this->model->moderations($sessionId, null, $id)[0]) + ['preview' => [
            'top_mark_before' => UniversityExamMarksBuilder::fromHundredths($top),
            'top_mark_after' => UniversityExamMarksBuilder::fromHundredths(UniversityExamMarksBuilder::moderate($top, $method, UniversityExamMarksBuilder::toHundredths($value), $top, $max, $session['rounding'])),
        ]];
    }

    // ------------------------------------------------------------------ lock

    /** Decodes the paper and writes the marks rows of its course — exam office. */
    public function lockPaper(array $actor, int $sessionId, int $paperId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $paper = $this->requirePaper($session, $paperId);
        if ($paper['marks_status'] === 'locked') {
            throw UniversityException::conflict('This paper is already locked.', 'ALREADY_LOCKED');
        }
        if ($paper['paper_type'] === 'theory' && $paper['attendance_locked_at'] === null) {
            throw UniversityException::conflict('Lock the attendance of the slot first.', 'ATTENDANCE_NOT_LOCKED');
        }
        if (!$this->evaluationComplete($paper, $sessionId)) {
            throw UniversityException::conflict($paper['paper_type'] === 'theory' ? 'Every answer book needs a final mark first.' : 'Every student needs attendance and marks first.', 'EVALUATION_INCOMPLETE');
        }
        if ($paper['paper_type'] === 'practical') {
            $unconfirmed = array_filter($this->model->appointments($sessionId, ['paper_id' => $paperId, 'status' => 'active']), static fn ($a) => str_starts_with($a['role'], 'practical_') && $a['confirmed_at'] === null);
            if ($unconfirmed !== []) {
                throw UniversityException::conflict('Every practical examiner must confirm the marks sheet first.', 'NOT_CONFIRMED');
            }
        }
        $moderation = $this->model->liveModeration($paperId);
        if ($moderation !== null && $moderation['status'] !== 'approved') {
            throw UniversityException::conflict('The moderation of this paper is not decided yet.', 'MODERATION_PENDING');
        }
        $formCourses = $this->model->formCoursesOfCourse($sessionId, (int) $paper['course_id']);
        $this->model->transaction(function () use ($paperId, $paper, $actor, $formCourses) {
            $this->model->update('univexam_papers', $paperId, ['marks_status' => 'locked', 'locked_at' => ($this->now)(), 'locked_by' => $actor['id']]);
            $this->model->freezeTopMark($paperId, $paper['paper_type']);
            $this->rebuildMarks($actor, $formCourses, null);

            return true;
        });
        $rows = $this->model->marksRows($formCourses);
        $counts = array_count_values(array_map(static fn ($r) => $r['status'], $rows));
        $this->log($actor, 'UPDATE', $paperId, ['marks_status' => $paper['marks_status']], ['marks_status' => 'locked', 'marks_rows' => $counts], 'Exam paper marks locked');

        return ['paper_id' => $paperId, 'marks_status' => 'locked', 'students' => count($rows), 'by_status' => $counts];
    }

    // ---------------------------------------------------------------- marks

    private function presentMarks(array $m): array
    {
        return ['form_course_id' => (int) $m['form_course_id'], 'seat_no' => $m['seat_no'] ?? null, 'enrolment_no' => $m['enrolment_no'] ?? null, 'name' => isset($m['firstname']) ? $this->name($m) : null,
            'programme_code' => $m['programme_code'] ?? null, 'course_code' => $m['course_code'] ?? null,
            'internal' => ['marks' => $m['internal_marks'], 'max' => $m['internal_max'], 'status' => $m['internal_status']],
            'external' => ['raw' => $m['external_raw'], 'moderation' => $m['moderation'], 'final' => $m['external_final'], 'max' => $m['external_max'], 'status' => $m['external_status']],
            'ufm_case_id' => $m['ufm_case_id'] === null ? null : (int) $m['ufm_case_id'], 'status' => $m['status']];
    }

    /** Filters: course_id, programme_id, status; page, per_page — exam office. */
    public function marks(array $actor, int $sessionId, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);
        $clean = [];
        foreach (['course_id', 'programme_id'] as $key) {
            if (($id = $this->idOf($filters[$key] ?? null)) !== null) {
                $clean[$key] = $id;
            }
        }
        if (in_array($filters['status'] ?? null, ['pending', 'complete', 'withheld', 'not_eligible'], true)) {
            $clean['status'] = $filters['status'];
        }
        $errors = [];
        $perPage = $this->intIn($filters['per_page'] ?? 100, 1, 500, 'per_page', $errors, false) ?? 100;
        $page = $this->intIn($filters['page'] ?? 1, 1, 100000, 'page', $errors, false) ?? 1;
        $result = $this->model->marks($sessionId, $clean, $perPage, ($page - 1) * $perPage);

        return ['total' => $result['total'], 'page' => $page, 'per_page' => $perPage, 'rows' => array_map(fn ($m) => $this->presentMarks($m), $result['rows'])];
    }

    /** {form_course_id, paper_id, marks, reason} — exam office, after the paper is locked (e.g. a totalling error). */
    public function changeMark(array $actor, int $sessionId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $session = $this->requireSession($actor, $sessionId);
        $paper = $this->requirePaper($session, (int) ($this->idOf($input['paper_id'] ?? null) ?? 0));
        $fcId = (int) ($this->idOf($input['form_course_id'] ?? null) ?? 0);
        if ($paper['marks_status'] !== 'locked') {
            throw UniversityException::conflict('The paper is not locked yet; correct the valuation instead.', 'NOT_LOCKED');
        }
        $attendance = $this->model->attendanceOf((int) $paper['id'], $fcId);
        if ($attendance === null || $attendance['status'] !== 'present') {
            throw UniversityException::validation(['form_course_id' => 'Choose a student who was present for this paper.']);
        }
        $errors = [];
        $marks = $this->marksValue($input['marks'] ?? null, (string) $paper['max_marks'], 'marks', $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $reason = $this->reason($input);
        $this->assertResultsOpen([$fcId]);
        $this->model->transaction(function () use ($paper, $fcId, $marks, $actor, $sessionId, $reason) {
            if ($paper['paper_type'] === 'theory') {
                $book = $this->model->bookOfFormCourse((int) $paper['id'], $fcId);
                $this->model->update('univexam_answer_books', (int) $book['id'], ['final_marks' => $marks]);
                $this->logChange($actor, $sessionId, 'valuation', (int) $book['id'], $fcId, 'final_marks', $book['final_marks'], $marks, $reason);
            } else {
                $row = $this->model->practicalMark((int) $paper['id'], $fcId);
                $this->model->update('univexam_practical_marks', (int) $row['id'], ['marks' => $marks, 'entered_by' => $actor['id'], 'on_behalf' => 1]);
                $this->logChange($actor, $sessionId, 'practical', (int) $row['id'], $fcId, 'marks', $row['marks'], $marks, $reason);
            }
            $this->rebuildMarks($actor, [$fcId], $reason);

            return true;
        });
        $this->log($actor, 'UPDATE', $fcId, [], ['paper_id' => (int) $paper['id'], 'marks' => $marks, 'reason' => $reason], 'Locked exam mark changed');

        return $this->presentMarks($this->model->marks($sessionId, ['form_course_id' => $fcId], 1, 0)['rows'][0]);
    }

    /** Filters: form_course_id — exam office. */
    public function changeLog(array $actor, int $sessionId, array $filters): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);
        $clean = ($id = $this->idOf($filters['form_course_id'] ?? null)) === null ? [] : ['form_course_id' => $id];

        return array_map(static fn ($c) => ['entity' => $c['entity'], 'entity_id' => (int) $c['entity_id'], 'form_course_id' => $c['form_course_id'] === null ? null : (int) $c['form_course_id'],
            'enrolment_no' => $c['enrolment_no'], 'course_code' => $c['course_code'], 'field' => $c['field'], 'old_value' => $c['old_value'], 'new_value' => $c['new_value'],
            'reason' => $c['reason'], 'changed_by' => (int) $c['changed_by'], 'changed_at' => $c['changed_at']], $this->model->changes($sessionId, $clean));
    }

    /** Per paper progress and "marks complete" — exam office. */
    public function progress(array $actor, int $sessionId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $this->requireSession($actor, $sessionId);
        $papers = array_map(static fn ($p) => ['paper_id' => (int) $p['id'], 'course_code' => $p['course_code'], 'paper_type' => $p['paper_type'], 'exam_date' => $p['exam_date'],
            'attendance_locked' => $p['attendance_locked_at'] !== null, 'coded' => $p['coded_at'] !== null, 'present' => (int) $p['present'], 'absent' => (int) $p['absent'],
            'answer_books' => (int) $p['books'], 'books_final' => (int) $p['books_final'], 'third_valuations_pending' => (int) $p['books_third'],
            'practical_marked' => (int) $p['practical_marked'], 'moderation' => $p['moderation_status'], 'marks_status' => $p['marks_status']], $this->model->paperProgress($sessionId));
        $sheets = [];
        foreach ($this->model->sheetCounts($sessionId) as $r) {
            $sheets[$r['status']] = (int) $r['n'];
        }
        $locked = count(array_filter($papers, static fn ($p) => $p['marks_status'] === 'locked'));
        $notApproved = ($sheets['draft'] ?? 0) + ($sheets['in_approval'] ?? 0);

        return ['session_id' => $sessionId, 'papers' => $papers, 'papers_locked' => $locked, 'internal_sheets' => $sheets,
            'marks_complete' => $papers !== [] && $locked === count($papers) && $notApproved === 0];
    }
}
