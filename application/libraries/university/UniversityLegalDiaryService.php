<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityLegalSupport.php';

/**
 * U13a diary (U13-Q4, Q5, Q7): hearings (recording one with a next date lists
 * the next hearing), interim orders (a compliance date adds a compliance
 * task), pleading and compliance tasks, the cause list (PDF too) and the
 * attention list (no next date, hearings not recorded, overdue tasks,
 * contempt risk, judgments waiting for the appeal decision). The legal office
 * and the nodal officer keep hearings and orders; the legal office keeps
 * tasks; the person responsible marks a task done.
 */
class UniversityLegalDiaryService
{
    use UniversityLegalSupport;

    private $model;
    private $audit;
    private $today;
    private $now;
    private $vault = null;
    private ?string $fileRoot = null;
    private $workflow = null;
    private $pdf;

    public function __construct($model, ?callable $audit = null, ?callable $today = null, ?callable $now = null, $pdf = null)
    {
        $this->model = $model;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->pdf = $pdf;
    }

    private function presentHearing(array $h): array
    {
        return ['id' => (int) $h['id'], 'case_id' => (int) $h['case_id'], 'hearing_date' => $h['hearing_date'], 'stage' => $h['stage'], 'purpose' => $h['purpose'],
            'outcome' => $h['outcome'], 'proceedings' => $h['proceedings'], 'advocate_id' => self::intOrNull($h['advocate_id']), 'next_date' => $h['next_date'],
            'next_hearing_id' => self::intOrNull($h['next_hearing_id']), 'recorded_at' => $h['recorded_at']];
    }

    private function presentTask(array $t, bool $hideCase = false): array
    {
        $sensitive = (int) $t['is_sensitive'] === 1;

        return ['id' => (int) $t['id'], 'case_id' => (int) $t['case_id'], 'case_no' => $t['case_no'], 'case_title' => $hideCase && $sensitive ? null : $t['case_title'],
            'case_status' => $t['case_status'], 'kind' => $t['kind'], 'title' => $t['title'], 'due_on' => $t['due_on'], 'order_id' => self::intOrNull($t['order_id']),
            'order_date' => $t['order_date'], 'responsible_staff_id' => (int) $t['responsible_staff_id'], 'responsible_name' => trim($t['staff_first'] . ' ' . $t['staff_last']),
            'status' => $t['status'], 'closed_on' => $t['closed_on'], 'note' => $t['note'], 'overdue' => $t['status'] === 'open' && $t['due_on'] < ($this->today)(),
            'contempt_risk' => $t['status'] === 'open' && $t['kind'] === 'compliance' && $t['order_id'] !== null && $t['due_on'] < ($this->today)()];
    }

    // ------------------------------------------------------------------ hearings

    /** {hearing_date, stage, purpose?} — legal office or nodal officer, pending case. */
    public function schedule(array $actor, int $caseId, array $input): array
    {
        $this->assertLegalReady($actor);
        $errors = [];
        $date = $this->date($input['hearing_date'] ?? null, 'hearing_date', $errors, true, 'Hearing date');
        $stage = $this->choice($input['stage'] ?? null, self::STAGES, 'stage', $errors, null, 'Stage');
        $purpose = $this->text($input['purpose'] ?? null, 300, 'purpose', $errors, false, 'Listed for');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $hid = $this->model->transaction(function () use ($actor, $caseId, $date, $stage, $purpose) {
            $this->model->lockLegalSettings($actor['branch_id']);
            [$case] = $this->requireWriterCase($actor, $caseId);
            self::assertPending($case, 'list a hearing');
            if ($this->model->row(UniversityLegalModel::L_HEARINGS, ['case_id' => $caseId, 'hearing_date' => $date]) !== null) {
                throw UniversityException::conflict('A hearing on ' . $date . ' is already listed for this case.', 'HEARING_EXISTS');
            }
            $hid = $this->model->insert(UniversityLegalModel::L_HEARINGS, ['case_id' => $caseId, 'hearing_date' => $date, 'stage' => $stage, 'purpose' => $purpose,
                'created_by' => (int) $actor['id']]);
            $this->legalEvent($actor, $caseId, 'hearing_listed', $date . ' (' . $stage . ')');

            return $hid;
        });
        $this->log($actor, 'CREATE', $hid, [], ['case_id' => $caseId, 'hearing_date' => $date], 'Hearing listed');

        return $this->presentHearing($this->model->row(UniversityLegalModel::L_HEARINGS, ['id' => $hid]));
    }

    /**
     * {outcome: held|adjourned|not_taken_up, proceedings, advocate_id?, next_date?, next_stage?, next_purpose?} — legal office or nodal officer,
     * on or after the hearing date. A next date lists the next hearing (or links the one already listed on that date).
     */
    public function record(array $actor, int $hearingId, array $input): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $outcome = $this->choice($input['outcome'] ?? null, self::OUTCOMES_H, 'outcome', $errors, null, 'Outcome');
        $proc = self::longText($input['proceedings'] ?? null, 5000, 'proceedings', $errors, $outcome !== 'not_taken_up', 'What happened');
        $advocate = null;
        if (($input['advocate_id'] ?? null) !== null && ($input['advocate_id'] ?? '') !== '') {
            $advocate = self::id($input['advocate_id']);
            if ($advocate === null) {
                $errors['advocate_id'] = 'Choose the advocate who appeared.';
            }
        }
        $next = $this->date($input['next_date'] ?? null, 'next_date', $errors, false, 'Next date');
        $nextStage = $next === null ? null : $this->choice($input['next_stage'] ?? null, self::STAGES, 'next_stage', $errors, '', 'Next stage');
        $nextPurpose = $next === null ? null : $this->text($input['next_purpose'] ?? null, 300, 'next_purpose', $errors, false, 'Next listed for');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $caseId = $this->model->transaction(function () use ($actor, $b, $hearingId, $outcome, $proc, $advocate, $next, $nextStage, $nextPurpose) {
            $this->model->lockLegalSettings($b);
            $h = $this->model->row(UniversityLegalModel::L_HEARINGS, ['id' => $hearingId], true);
            if ($h === null) {
                throw UniversityException::notFound('Hearing not found.');
            }
            [$case] = $this->requireWriterCase($actor, (int) $h['case_id']);
            self::assertPending($case, 'record a hearing');
            if ($h['outcome'] !== null) {
                throw UniversityException::conflict('This hearing is already recorded.', 'ALREADY_RECORDED');
            }
            if ($h['hearing_date'] > ($this->today)()) {
                throw UniversityException::conflict('A hearing can be recorded on or after its date (' . $h['hearing_date'] . ').', 'NOT_YET');
            }
            $errors = [];
            if ($advocate !== null && !$this->model->engagedOn((int) $h['case_id'], $advocate, (string) $h['hearing_date'])) {
                $errors['advocate_id'] = 'This advocate was not engaged on the case on ' . $h['hearing_date'] . '.';
            }
            if ($next !== null && $next <= $h['hearing_date']) {
                $errors['next_date'] = 'The next date must be after the hearing date.';
            }
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $nextId = null;
            if ($next !== null) {
                $existing = $this->model->row(UniversityLegalModel::L_HEARINGS, ['case_id' => (int) $h['case_id'], 'hearing_date' => $next]);
                $nextId = $existing !== null ? (int) $existing['id'] : $this->model->insert(UniversityLegalModel::L_HEARINGS, ['case_id' => (int) $h['case_id'], 'hearing_date' => $next,
                    'stage' => $nextStage === '' ? $h['stage'] : $nextStage, 'purpose' => $nextPurpose, 'created_by' => (int) $actor['id']]);
            }
            $this->model->update(UniversityLegalModel::L_HEARINGS, ['id' => $hearingId], ['outcome' => $outcome, 'proceedings' => $proc, 'advocate_id' => $advocate,
                'next_date' => $next, 'next_hearing_id' => $nextId, 'recorded_by' => (int) $actor['id'], 'recorded_at' => ($this->now)()]);
            $this->legalEvent($actor, (int) $h['case_id'], 'hearing_recorded', $h['hearing_date'] . ': ' . $outcome . ($next !== null ? '; next ' . $next : ''));

            return (int) $h['case_id'];
        });
        $this->log($actor, 'UPDATE', $hearingId, [], ['outcome' => $outcome, 'next_date' => $next], 'Hearing recorded');

        return ['hearing' => $this->presentHearing($this->model->row(UniversityLegalModel::L_HEARINGS, ['id' => $hearingId])),
            'next_hearing' => $next === null ? null : $this->presentHearing($this->model->row(UniversityLegalModel::L_HEARINGS, ['case_id' => $caseId, 'hearing_date' => $next]))];
    }

    // ------------------------------------------------------------------ orders

    /**
     * {order_date, kind: interim|other, summary, hearing_id?, compliance_due?, responsible_staff_id?} — legal office or nodal officer, pending case.
     * The final order comes with the disposal. A compliance date adds a compliance task (responsible: given, else the nodal officer).
     */
    public function addOrder(array $actor, int $caseId, array $input): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $date = $this->date($input['order_date'] ?? null, 'order_date', $errors, true, 'Order date');
        if ($date !== null && $date > ($this->today)()) {
            $errors['order_date'] = 'Order date cannot be in the future.';
        }
        $kind = $this->choice($input['kind'] ?? null, ['interim', 'other'], 'kind', $errors, null, 'Kind (the final order is recorded with the judgment)');
        $summary = self::longText($input['summary'] ?? null, 5000, 'summary', $errors, true, 'Summary');
        $due = $this->date($input['compliance_due'] ?? null, 'compliance_due', $errors, false, 'Comply by');
        if ($due !== null && $date !== null && $due < $date) {
            $errors['compliance_due'] = 'Compliance cannot be due before the order.';
        }
        $resp = $due === null ? null : $this->activeStaff($b, $input['responsible_staff_id'] ?? null, 'responsible_staff_id', $errors, false, 'person responsible');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $oid = $this->model->transaction(function () use ($actor, $b, $caseId, $input, $date, $kind, $summary, $due, $resp) {
            $this->model->lockLegalSettings($b);
            [$case] = $this->requireWriterCase($actor, $caseId);
            self::assertPending($case, 'record an order');
            $hearingId = null;
            if (($input['hearing_id'] ?? null) !== null && ($input['hearing_id'] ?? '') !== '') {
                $hearingId = self::id($input['hearing_id']);
                if ($hearingId === null || $this->model->row(UniversityLegalModel::L_HEARINGS, ['id' => $hearingId, 'case_id' => $caseId]) === null) {
                    throw UniversityException::validation(['hearing_id' => 'Choose a hearing of this case.']);
                }
            }
            if ($due !== null) {
                $resp ??= self::intOrNull($case['nodal_staff_id']);
                if ($resp === null) {
                    throw UniversityException::validation(['responsible_staff_id' => 'Choose who will comply (the case has no nodal officer).']);
                }
            }
            $oid = $this->model->insert(UniversityLegalModel::ORDERS, ['case_id' => $caseId, 'hearing_id' => $hearingId, 'order_date' => $date, 'kind' => $kind, 'summary' => $summary,
                'compliance_due' => $due, 'created_by' => (int) $actor['id'], 'created_at' => ($this->now)()]);
            if ($due !== null) {
                $this->model->insert(UniversityLegalModel::TASKS, ['case_id' => $caseId, 'order_id' => $oid, 'kind' => 'compliance', 'title' => 'Comply with the order of ' . $date,
                    'due_on' => $due, 'responsible_staff_id' => $resp, 'status' => 'open', 'created_by' => (int) $actor['id'], 'created_by_type' => self::legalActorType($actor)]);
            }
            $this->legalEvent($actor, $caseId, 'order_recorded', $kind . ' order of ' . $date . ($due !== null ? '; comply by ' . $due : ''));

            return $oid;
        });
        $this->log($actor, 'CREATE', $oid, [], ['case_id' => $caseId, 'kind' => $kind, 'compliance_due' => $due], 'Court order recorded');
        $o = $this->model->row(UniversityLegalModel::ORDERS, ['id' => $oid]);

        return ['id' => $oid, 'case_id' => $caseId, 'order_date' => $o['order_date'], 'kind' => $o['kind'], 'summary' => $o['summary'], 'compliance_due' => $o['compliance_due'],
            'hearing_id' => self::intOrNull($o['hearing_id'])];
    }

    // ------------------------------------------------------------------ tasks

    /** {kind, title, due_on, responsible_staff_id, order_id? (compliance)} — legal office; pending or disposed case. */
    public function addTask(array $actor, int $caseId, array $input): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $kind = $this->choice($input['kind'] ?? null, self::TASK_KINDS, 'kind', $errors, null, 'Kind');
        $title = $this->text($input['title'] ?? null, 300, 'title', $errors, true, 'Task');
        $due = $this->date($input['due_on'] ?? null, 'due_on', $errors, true, 'Due on');
        $resp = $this->activeStaff($b, $input['responsible_staff_id'] ?? null, 'responsible_staff_id', $errors, true, 'person responsible');
        $orderId = null;
        if (($input['order_id'] ?? null) !== null && ($input['order_id'] ?? '') !== '') {
            $orderId = self::id($input['order_id']);
            if ($kind !== 'compliance') {
                $errors['order_id'] = 'Only a compliance task is linked to an order.';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $tid = $this->model->transaction(function () use ($actor, $b, $caseId, $kind, $title, $due, $resp, $orderId) {
            $this->model->lockLegalSettings($b);
            [$case] = $this->requireOfficeCase($actor, $caseId);
            self::assertNotClosed($case, 'add a task');
            if ($orderId !== null && $this->model->row(UniversityLegalModel::ORDERS, ['id' => $orderId, 'case_id' => $caseId]) === null) {
                throw UniversityException::validation(['order_id' => 'Choose an order of this case.']);
            }
            if (in_array($resp, $this->staffOnCase($caseId), true)) {
                throw UniversityException::validation(['responsible_staff_id' => 'A party to the case cannot be given its tasks.']);
            }
            $tid = $this->model->insert(UniversityLegalModel::TASKS, ['case_id' => $caseId, 'order_id' => $orderId, 'kind' => $kind, 'title' => $title, 'due_on' => $due,
                'responsible_staff_id' => $resp, 'status' => 'open', 'created_by' => (int) $actor['id'], 'created_by_type' => self::legalActorType($actor)]);
            $this->legalEvent($actor, $caseId, 'task_added', $title . ' (due ' . $due . ')');

            return $tid;
        });
        $this->log($actor, 'CREATE', $tid, [], ['case_id' => $caseId, 'kind' => $kind, 'due_on' => $due], 'Legal task added');

        return $this->presentTask($this->model->task($b, $tid));
    }

    /** {title?, due_on?, responsible_staff_id?} — legal office, open task. */
    public function updateTask(array $actor, int $taskId, array $input): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $row = [];
        if (array_key_exists('title', $input)) {
            $row['title'] = $this->text($input['title'], 300, 'title', $errors, true, 'Task');
        }
        if (array_key_exists('due_on', $input)) {
            $row['due_on'] = $this->date($input['due_on'], 'due_on', $errors, true, 'Due on');
        }
        if (array_key_exists('responsible_staff_id', $input)) {
            $row['responsible_staff_id'] = $this->activeStaff($b, $input['responsible_staff_id'], 'responsible_staff_id', $errors, true, 'person responsible');
        }
        if ($row === [] && $errors === []) {
            $errors['title'] = 'Nothing to change.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $b, $taskId, $row) {
            $this->model->lockLegalSettings($b);
            $t = $this->model->task($b, $taskId);
            if ($t === null) {
                throw UniversityException::notFound('Task not found.');
            }
            $this->requireOfficeCase($actor, (int) $t['case_id']);
            if ($t['status'] !== 'open') {
                throw UniversityException::conflict('This task is ' . $t['status'] . '.', 'WRONG_STATUS');
            }
            if (isset($row['responsible_staff_id']) && in_array($row['responsible_staff_id'], $this->staffOnCase((int) $t['case_id']), true)) {
                throw UniversityException::validation(['responsible_staff_id' => 'A party to the case cannot be given its tasks.']);
            }
            $this->model->update(UniversityLegalModel::TASKS, ['id' => $taskId], $row);
            $note = isset($row['due_on']) && $row['due_on'] !== $t['due_on'] ? 'due ' . $t['due_on'] . ' -> ' . $row['due_on'] : 'changed';
            $this->legalEvent($actor, (int) $t['case_id'], 'task_changed', $t['title'] . ': ' . $note);

            return true;
        });
        $this->log($actor, 'UPDATE', $taskId, [], $row, 'Legal task changed');

        return $this->presentTask($this->model->task($b, $taskId));
    }

    /** done {closed_on?, note?} — the person responsible or the legal office; drop {note} — legal office. */
    public function finishTask(array $actor, int $taskId, string $action, array $input): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $on = $this->date($input['closed_on'] ?? ($this->today)(), 'closed_on', $errors, true, 'Done on');
        if ($on !== null && $on > ($this->today)()) {
            $errors['closed_on'] = 'Done on cannot be in the future.';
        }
        $note = $this->text($input['note'] ?? null, 1000, 'note', $errors, $action === 'drop', 'Note');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $b, $taskId, $action, $on, $note) {
            $this->model->lockLegalSettings($b);
            $t = $this->model->task($b, $taskId);
            if ($t === null) {
                throw UniversityException::notFound('Task not found.');
            }
            $mine = empty($actor['is_admin']) && (int) $t['responsible_staff_id'] === (int) $actor['id'];
            $case = $this->model->legalCase($b, (int) $t['case_id']);
            $access = $this->legalAccess($actor, $case);
            if (!$mine && $access['level'] === 'none') {
                throw UniversityException::notFound('Task not found.');
            }
            if ($action === 'drop' ? !$access['office'] : (!$mine && !$access['office'])) {
                throw new UniversityException(403, $action === 'drop' ? 'Only the legal office can drop a task.' : 'Only the person responsible or the legal office can mark this task done.', 'FORBIDDEN');
            }
            if ($t['status'] !== 'open') {
                throw UniversityException::conflict('This task is already ' . $t['status'] . '.', 'WRONG_STATUS');
            }
            $this->model->update(UniversityLegalModel::TASKS, ['id' => $taskId], ['status' => $action === 'drop' ? 'dropped' : 'done', 'closed_on' => $on, 'note' => $note]);
            $this->legalEvent($actor, (int) $t['case_id'], $action === 'drop' ? 'task_dropped' : 'task_done', $t['title'] . ($note !== null ? ': ' . $note : ''));

            return true;
        });
        $this->log($actor, 'UPDATE', $taskId, [], ['status' => $action === 'drop' ? 'dropped' : 'done'], 'Legal task ' . ($action === 'drop' ? 'dropped' : 'done'));
        $t = $this->model->task($b, $taskId);

        return $this->presentTask($t, $this->legalAccess($actor, $this->model->legalCase($b, (int) $t['case_id']))['level'] === 'none');
    }

    /** (?status, ?responsible_staff_id, ?overdue=1) — legal office. */
    public function tasks(array $actor, array $f): array
    {
        $this->assertLegalReady($actor);
        $this->assertLegalOffice($actor);
        $errors = [];
        $filters = [];
        if (!empty($f['status'])) {
            $filters['status'] = $this->choice($f['status'], ['open', 'done', 'dropped'], 'status', $errors, null, 'Status');
        }
        if (isset($f['responsible_staff_id']) && $f['responsible_staff_id'] !== '') {
            $filters['responsible_staff_id'] = self::id($f['responsible_staff_id']) ?? 0;
        }
        if (!empty($f['overdue'])) {
            $filters['overdue_on'] = ($this->today)();
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $mine = empty($actor['is_admin']) ? array_flip($this->model->caseIdsWithStaff((int) $actor['id'])) : [];

        return array_values(array_map(fn ($t) => $this->presentTask($t), array_filter($this->model->tasks($actor['branch_id'], $filters),
            static fn ($t) => !isset($mine[(int) $t['case_id']]))));
    }

    // ------------------------------------------------------------------ cause list and attention

    /** (?days 1-60, default from settings; ?from; ?court_id) — legal office. Hearings listed, grouped by date and court. */
    public function causeList(array $actor, array $f): array
    {
        $this->assertLegalReady($actor);
        $this->assertLegalOffice($actor);
        $errors = [];
        $from = $this->date($f['from'] ?? null, 'from', $errors, false, 'From') ?? ($this->today)();
        $days = $this->intIn($f['days'] ?? null, 1, 60, 'days', $errors, 'Days', (int) $this->settingsOf($actor['branch_id'])['cause_list_days']);
        $court = isset($f['court_id']) && $f['court_id'] !== '' ? (self::id($f['court_id']) ?? 0) : null;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $to = self::addDays($from, $days - 1);
        $mine = empty($actor['is_admin']) ? array_flip($this->model->caseIdsWithStaff((int) $actor['id'])) : [];
        $rows = [];
        foreach ($this->model->causeList($actor['branch_id'], $from, $to, $court) as $r) {
            if (isset($mine[(int) $r['case_id']])) {
                continue;
            }
            $rows[] = ['hearing_id' => (int) $r['id'], 'case_id' => (int) $r['case_id'], 'hearing_date' => $r['hearing_date'], 'stage' => $r['stage'], 'purpose' => $r['purpose'],
                'case_no' => $r['case_no'], 'court_id' => (int) $r['court_id'], 'court' => self::courtLabel($r), 'court_number' => self::courtNumber($r), 'title' => $r['title'],
                'is_sensitive' => (int) $r['is_sensitive'] === 1, 'nodal_name' => $r['nodal_staff_id'] === null ? null : trim($r['nodal_first'] . ' ' . $r['nodal_last'])];
        }

        return ['from' => $from, 'to' => $to, 'hearings' => $rows];
    }

    public function causeListPdf(array $actor, array $f): array
    {
        $list = $this->causeList($actor, $f);
        $html = '<p>Hearings listed from ' . self::h($list['from']) . ' to ' . self::h($list['to']) . '.</p><table><tr><th>Date</th><th>Court</th><th>Case</th><th>Cause title</th>'
            . '<th>Stage / listed for</th><th>Nodal officer</th></tr>';
        foreach ($list['hearings'] as $r) {
            $html .= '<tr><td>' . self::h($r['hearing_date']) . '</td><td>' . self::h($r['court']) . '</td><td>' . self::h($r['case_no']) . '<br>' . self::h($r['court_number'] ?? '') . '</td><td>'
                . self::h($r['title']) . '</td><td>' . self::h($r['stage'] . ($r['purpose'] ? ': ' . $r['purpose'] : '')) . '</td><td>' . self::h($r['nodal_name'] ?? '-') . '</td></tr>';
        }
        if ($list['hearings'] === []) {
            $html .= '<tr><td colspan="6">No hearings listed.</td></tr>';
        }
        $html .= '</table><p class="muted">Generated on ' . self::h(($this->now)()) . '.</p>';

        return $this->renderPdf($actor['branch_id'], 'cause-list-' . $list['from'], 'Cause list', $html);
    }

    /** What needs the legal office now — legal office. */
    public function attention(array $actor): array
    {
        $this->assertLegalReady($actor);
        $this->assertLegalOffice($actor);
        $b = $actor['branch_id'];
        $today = ($this->today)();
        $mine = empty($actor['is_admin']) ? array_flip($this->model->caseIdsWithStaff((int) $actor['id'])) : [];
        $keep = static fn (array $rows, string $k = 'case_id') => array_values(array_filter($rows, static fn ($r) => !isset($mine[(int) $r[$k]])));
        $overdue = array_map(fn ($t) => $this->presentTask($t), $keep($this->model->tasks($b, ['overdue_on' => $today])));

        return [
            'no_next_date' => array_map(static fn ($c) => ['case_id' => (int) $c['id'], 'case_no' => $c['case_no'], 'title' => $c['title'], 'court' => self::courtLabel($c),
                'last_hearing' => $c['last_hearing']], $keep($this->model->noNextDate($b, $today), 'id')),
            'unrecorded_hearings' => array_map(static fn ($h) => ['hearing_id' => (int) $h['id'], 'case_id' => (int) $h['case_id'], 'case_no' => $h['case_no'], 'title' => $h['title'],
                'hearing_date' => $h['hearing_date'], 'stage' => $h['stage']], $keep($this->model->unrecordedHearings($b, $today))),
            'overdue_tasks' => $overdue,
            'contempt_risk' => array_values(array_filter($overdue, static fn ($t) => $t['contempt_risk'])),
            'awaiting_appeal_decision' => array_map(fn ($c) => $this->presentCaseLine($c) + ['limitation_date' => $c['limitation_date'],
                'competent_position' => $this->competentCode($c)], $keep($this->model->awaitingAppealDecision($b), 'id')),
        ];
    }
}
