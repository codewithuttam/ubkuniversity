<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExamMarksSupport.php';
require_once __DIR__ . '/UniversityScopeService.php';
require_once __DIR__ . '/UniversityExamAccounting.php';
require_once __DIR__ . '/UniversityResultEngine.php';

/**
 * Photocopy, re-totalling and revaluation (module U5c, E5c-Q8).
 *
 * - A student applies within recheck_window_days of the batch's
 *   publication, for theory papers with an answer book, on courses of their
 *   current result. One live re-totalling / revaluation per answer book.
 * - The fee (session fee per type and course) is paid like the exam fee:
 *   a Receipt voucher where accounting is installed; a cancelled payment
 *   posts a reversing voucher (the refund). The exam office may waive it.
 *   Nothing is worked on until the fee is paid or waived.
 * - Revaluation: the exam office assigns an evaluator appointed for the
 *   paper who has not valued the book before; the evaluator sees only the
 *   dummy number and enters marks. The mark replaces the original when it
 *   differs by more than revaluation_change_pct of the maximum.
 *   Re-totalling: the exam office records the corrected total, if any.
 *   Photocopy: marked issued.
 * - A changed mark is written to the answer book, the marks row is rebuilt
 *   and the form re-graded: a new result version (reason revaluation /
 *   retotal).
 */
final class UniversityRecheckService
{
    use UniversityExamMarksSupport;

    private const TYPES = ['photocopy', 'retotal', 'revaluation'];
    private const MODES = ['cash', 'bank', 'online', 'dd', 'other'];

    private $model;
    private UniversityScopeService $scopes;
    private ?UniversityExamAccounting $accounting;
    /** @var callable|null */
    private $audit;
    /** @var callable */
    private $today;
    /** @var callable */
    private $now;

    public function __construct($model, UniversityScopeService $scopes, ?UniversityExamAccounting $accounting, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->accounting = $accounting;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
    }

    private function presentItem(array $i, bool $key): array
    {
        return ['id' => (int) $i['id'], 'result_course_id' => (int) $i['result_course_id'], 'course_code' => $i['course_code'], 'course_title' => $i['course_title'],
            'type' => $i['type'], 'fee' => $i['fee'], 'status' => $i['status'], 'dummy_no' => $key ? $i['dummy_no'] : null, 'max_marks' => $i['max_marks'],
            'original_marks' => $i['original_marks'], 'appointment_id' => $i['appointment_id'] === null ? null : (int) $i['appointment_id'],
            'new_marks' => $i['new_marks'], 'on_behalf' => (int) $i['on_behalf'] === 1, 'entered_at' => $i['entered_at'], 'outcome' => $i['outcome'],
            'final_marks' => $i['final_marks'], 'new_result_id' => $i['new_result_id'] === null ? null : (int) $i['new_result_id'], 'remarks' => $i['remarks'], 'decided_at' => $i['decided_at']];
    }

    private function presentApplication(array $a, array $items, ?array $payments, bool $key): array
    {
        return ['id' => (int) $a['id'], 'form_id' => (int) $a['form_id'], 'session_id' => (int) $a['session_id'], 'session_code' => $a['session_code'],
            'seat_no' => $a['seat_no'], 'enrolment_no' => $a['enrolment_no'], 'name' => $this->name($a), 'programme_code' => $a['programme_code'],
            'fee' => ['total' => $a['fee_total'], 'paid' => $a['fee_paid'], 'status' => $a['fee_status'], 'waiver_reason' => $a['waiver_reason']],
            'items' => array_map(fn ($i) => $this->presentItem($i, $key), $items),
            'payments' => $payments === null ? null : array_map(static fn ($p) => ['id' => (int) $p['id'], 'amount' => $p['amount'], 'paid_on' => $p['paid_on'], 'mode' => $p['mode'],
                'reference' => $p['reference'], 'voucher_id' => $p['voucher_id'] === null ? null : (int) $p['voucher_id'], 'status' => $p['status'], 'cancel_reason' => $p['cancel_reason']], $payments),
            'created_at' => $a['created_at']];
    }

    private function requireApplication(array $actor, int $id): array
    {
        $row = $id > 0 ? $this->model->findApplication($actor['branch_id'], $id) : null;
        if ($row === null) {
            throw UniversityException::notFound('Recheck application not found.');
        }
        $this->assertInScope($actor, (int) $row['org_unit_id']);

        return $row;
    }

    private function requireItem(array $actor, int $id): array
    {
        $row = $id > 0 ? $this->model->findItem($actor['branch_id'], $id) : null;
        if ($row === null) {
            throw UniversityException::notFound('Recheck request not found.');
        }

        return $row;
    }

    /** Filters: session_id, fee_status — exam office, or staff for their scope. */
    public function applications(array $actor, array $filters): array
    {
        $this->assertReady($actor);
        $clean = [];
        if (($id = $this->idOf($filters['session_id'] ?? null)) !== null) {
            $clean['session_id'] = $id;
        }
        if (in_array($filters['fee_status'] ?? null, ['pending', 'paid', 'waived'], true)) {
            $clean['fee_status'] = $filters['fee_status'];
        }
        $rows = $this->model->applications($actor['branch_id'], $clean, $this->unitScope($actor));
        $items = [];
        foreach ($this->model->items(array_map(static fn ($a) => (int) $a['id'], $rows)) as $i) {
            $items[(int) $i['application_id']][] = $i;
        }
        $key = $this->isExamOffice($actor);

        return array_map(fn ($a) => $this->presentApplication($a, $items[(int) $a['id']] ?? [], null, $key), $rows);
    }

    public function applicationDetail(array $actor, int $id): array
    {
        $this->assertReady($actor);
        $a = $this->requireApplication($actor, $id);

        return $this->presentApplication($a, $this->model->items([$id]), $this->model->recheckPayments($id), $this->isExamOffice($actor));
    }

    /** {items: [{result_course_id, type}]} — exam office or scoped staff, for one exam form. */
    public function apply(array $actor, array $input): array
    {
        $this->assertReady($actor);
        $list = is_array($input['items'] ?? null) && array_is_list($input['items']) && count($input['items']) <= 30 ? $input['items'] : null;
        if ($list === null || $list === []) {
            throw UniversityException::validation(['items' => 'Send a list of up to 30 {result_course_id, type}.']);
        }
        $errors = [];
        $items = [];
        $formId = null;
        foreach ($list as $n => $raw) {
            $type = $this->choice(is_array($raw) ? ($raw['type'] ?? null) : null, self::TYPES, 'items.' . $n . '.type', $errors);
            $entry = $this->model->entryForRecheck($actor['branch_id'], (int) ($this->idOf(is_array($raw) ? ($raw['result_course_id'] ?? null) : null) ?? 0));
            if ($type === null) {
                continue;
            }
            if ($entry === null || $entry['result_status'] !== 'published' || $entry['form_course_id'] === null) {
                $errors['items.' . $n . '.result_course_id'] = 'Choose an exam course of the student\'s current result.';
                continue;
            }
            if ($formId !== null && (int) $entry['attempt_form_id'] !== $formId) {
                $errors['items.' . $n . '.result_course_id'] = 'Every course of one application must come from the same exam form.';
                continue;
            }
            $formId = (int) $entry['attempt_form_id'];
            $book = $this->model->theoryBook((int) $entry['form_course_id']);
            if ($book === null || $book['final_marks'] === null) {
                $errors['items.' . $n . '.result_course_id'] = $entry['course_code'] . ' has no valued answer book.';
                continue;
            }
            if (isset($items[$entry['id'] . ':' . $type]) || $this->model->liveItemOf((int) $entry['id'], $type) !== null
                || ($type !== 'photocopy' && ($this->model->liveBookRecheck((int) $book['id']) !== null || isset($items['book:' . $book['id']])))) {
                $errors['items.' . $n . '.type'] = $entry['course_code'] . ' already has a ' . ($type === 'photocopy' ? 'photocopy request' : 're-totalling or revaluation in progress') . '.';
                continue;
            }
            $items[$entry['id'] . ':' . $type] = ['entry' => $entry, 'book' => $book, 'type' => $type];
            if ($type !== 'photocopy') {
                $items['book:' . $book['id']] = true;
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $items = array_filter($items, 'is_array');
        $form = $this->requireForm($actor, (int) $formId);
        $session = $this->requireSession($actor, (int) $form['session_id']);
        $batch = $this->model->formBatch((int) $form['id']);
        if ($batch === null || $batch['status'] !== 'published') {
            throw UniversityException::conflict('The results of this exam form are not published.', 'NOT_PUBLISHED');
        }
        $closes = date('Y-m-d', strtotime(substr((string) $batch['published_at'], 0, 10) . ' +' . (int) $session['recheck_window_days'] . ' days'));
        if (($this->today)() > $closes) {
            throw UniversityException::conflict('Recheck applications closed on ' . $closes . '.', 'WINDOW_CLOSED');
        }
        $id = (int) $this->model->transaction(function () use ($actor, $form, $session, $items) {
            $total = 0;
            foreach ($items as $i) {
                $total += self::scaled((string) $session['fee_' . $i['type']], 2);
            }
            $id = $this->model->writeRow('univexam_recheck_applications', ['fk_branchID' => $actor['branch_id'], 'form_id' => (int) $form['id'], 'fee_total' => self::unscale($total, 2),
                'fee_status' => $total === 0 ? 'paid' : 'pending', 'created_by' => $actor['id']]);
            foreach ($items as $i) {
                $this->model->writeRow('univexam_recheck_items', ['application_id' => $id, 'result_course_id' => (int) $i['entry']['id'], 'answer_book_id' => (int) $i['book']['id'],
                    'type' => $i['type'], 'fee' => $session['fee_' . $i['type']], 'original_marks' => $i['book']['final_marks']]);
            }

            return $id;
        });
        $this->log($actor, 'CREATE', $id, [], ['form_id' => (int) $form['id'], 'items' => array_map(static fn ($i) => [$i['entry']['course_code'], $i['type']], array_values($items))], 'Recheck application created');

        return $this->applicationDetail($actor, $id);
    }

    // ------------------------------------------------------------------ fee

    private function updateFee(array $application): void
    {
        $paid = $this->model->recheckPaidPaise((int) $application['id']);
        $data = ['fee_paid' => self::unscale($paid, 2)];
        if ($application['fee_status'] !== 'waived') {
            $data['fee_status'] = $paid >= self::scaled((string) $application['fee_total'], 2) ? 'paid' : 'pending';
        }
        $this->model->updateRow('univexam_recheck_applications', (int) $application['id'], $data);
    }

    /** {amount, paid_on?, mode, reference?, payment_ledger_id?} — exam office or scoped staff. */
    public function recordPayment(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $a = $this->requireApplication($actor, $id);
        if ($a['fee_status'] !== 'pending') {
            throw UniversityException::conflict('Nothing is due on this application.', 'INVALID_STATUS');
        }
        $session = $this->requireSession($actor, (int) $a['session_id']);
        $errors = [];
        $amount = $this->money($input['amount'] ?? null, 'amount', $errors, false, 'Amount');
        $paidOn = $this->date($input['paid_on'] ?? null, 'paid_on', $errors, false, 'Paid on') ?? ($this->today)();
        $mode = $this->choice($input['mode'] ?? null, self::MODES, 'mode', $errors, 'cash');
        $reference = $this->text($input['reference'] ?? null, 100, 'reference', $errors, false, 'Reference');
        $ledgerId = $this->idOf($input['payment_ledger_id'] ?? null);
        if ($amount !== null && self::scaled($amount, 2) === 0) {
            $errors['amount'] = 'Amount must be more than 0.';
        }
        if ($paidOn > ($this->today)()) {
            $errors['paid_on'] = 'Paid on cannot be in the future.';
        }
        if ($this->accounting !== null) {
            if ($session['income_ledger_id'] === null) {
                throw UniversityException::conflict('Set the exam-fee income ledger on the session first.', 'LEDGER_NOT_SET');
            }
            if ($ledgerId === null) {
                $errors['payment_ledger_id'] = 'Choose the cash or bank ledger the money went to.';
            } elseif ($errors === []) {
                try {
                    $this->accounting->validateLedgers((int) $session['income_ledger_id'], $ledgerId, (string) $amount);
                } catch (InvalidArgumentException $e) {
                    $errors['payment_ledger_id'] = $e->getMessage();
                }
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $paymentId = (int) $this->model->transaction(function () use ($actor, $a, $session, $amount, $paidOn, $mode, $reference, $ledgerId) {
            $locked = $this->model->applicationForUpdate($actor['branch_id'], (int) $a['id']);
            $outstanding = self::scaled((string) $locked['fee_total'], 2) - $this->model->recheckPaidPaise((int) $a['id']);
            if (self::scaled($amount, 2) > $outstanding) {
                throw UniversityException::conflict('Only ' . self::unscale(max(0, $outstanding), 2) . ' is due on this application.', 'OVERPAYMENT');
            }
            $paymentId = $this->model->writeRow('univexam_recheck_payments', ['application_id' => (int) $a['id'], 'amount' => $amount, 'paid_on' => $paidOn, 'mode' => $mode, 'reference' => $reference,
                'payment_ledger_id' => $this->accounting === null ? null : $ledgerId, 'income_ledger_id' => $this->accounting === null ? null : (int) $session['income_ledger_id'],
                'status' => 'active', 'created_by' => $actor['id']]);
            if ($this->accounting !== null) {
                $narration = 'Recheck fee: ' . $a['enrolment_no'] . ' ' . $session['code'] . ($reference !== null ? ' (' . $reference . ')' : '');
                $voucherId = $this->accounting->postVoucher([
                    'voucher_type' => 'Receipt', 'date' => $paidOn, 'branch_id' => $actor['branch_id'], 'created_by' => $actor['id'],
                    'reference_module' => 'univexam_recheck_fee', 'reference_id' => $paymentId, 'narration' => $narration,
                    'entries' => [
                        ['ledger_id' => $ledgerId, 'amount' => (float) $amount, 'entry_type' => 'Dr', 'line_narration' => $narration],
                        ['ledger_id' => (int) $session['income_ledger_id'], 'amount' => (float) $amount, 'entry_type' => 'Cr', 'line_narration' => $narration],
                    ],
                ]);
                $this->model->updateRow('univexam_recheck_payments', $paymentId, ['voucher_id' => $voucherId]);
            }
            $this->updateFee($locked);

            return $paymentId;
        });
        $this->log($actor, 'CREATE', $paymentId, [], ['application_id' => (int) $a['id'], 'amount' => $amount, 'mode' => $mode, 'posted' => $this->accounting !== null], 'Recheck fee received');

        return $this->applicationDetail($actor, (int) $a['id']) + ['posted_to_accounts' => $this->accounting !== null];
    }

    /** {reason} — exam office; also the refund. Posts a reversing Payment voucher. */
    public function cancelPayment(array $actor, int $id, int $paymentId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $a = $this->requireApplication($actor, $id);
        $payment = null;
        foreach ($this->model->recheckPayments($id) as $p) {
            if ((int) $p['id'] === $paymentId && $p['status'] === 'active') {
                $payment = $p;
            }
        }
        if ($payment === null) {
            throw UniversityException::notFound('Active payment not found on this application.');
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 255, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $a, $payment, $reason) {
            $locked = $this->model->applicationForUpdate($actor['branch_id'], (int) $a['id']);
            $reversal = null;
            if ($payment['voucher_id'] !== null && $this->accounting !== null) {
                $narration = 'Recheck fee cancelled: ' . $a['enrolment_no'] . ' ' . $a['session_code'] . ' (' . $reason . ')';
                $reversal = $this->accounting->postVoucher([
                    'voucher_type' => 'Payment', 'date' => ($this->today)(), 'branch_id' => $actor['branch_id'], 'created_by' => $actor['id'],
                    'reference_module' => 'univexam_recheck_fee_reversal', 'reference_id' => (int) $payment['id'], 'narration' => $narration,
                    'entries' => [
                        ['ledger_id' => (int) $payment['income_ledger_id'], 'amount' => (float) $payment['amount'], 'entry_type' => 'Dr', 'line_narration' => $narration],
                        ['ledger_id' => (int) $payment['payment_ledger_id'], 'amount' => (float) $payment['amount'], 'entry_type' => 'Cr', 'line_narration' => $narration],
                    ],
                ]);
            }
            $this->model->updateRow('univexam_recheck_payments', (int) $payment['id'], ['status' => 'cancelled', 'cancel_reason' => $reason, 'reversal_voucher_id' => $reversal,
                'cancelled_by' => $actor['id'], 'cancelled_at' => ($this->now)()]);
            $this->updateFee($locked);

            return true;
        });
        $this->log($actor, 'UPDATE', $paymentId, ['status' => 'active', 'amount' => $payment['amount']], ['status' => 'cancelled', 'reason' => $reason], 'Recheck fee payment cancelled');

        return $this->applicationDetail($actor, $id);
    }

    /** {reason} — exam office. */
    public function waive(array $actor, int $id, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $a = $this->requireApplication($actor, $id);
        if ($a['fee_status'] !== 'pending') {
            throw UniversityException::conflict('Only a pending fee can be waived.', 'INVALID_STATUS');
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 255, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->updateRow('univexam_recheck_applications', $id, ['fee_status' => 'waived', 'waiver_reason' => $reason]);
        $this->log($actor, 'UPDATE', $id, ['fee_status' => 'pending', 'fee_total' => $a['fee_total']], ['fee_status' => 'waived', 'reason' => $reason], 'Recheck fee waived');

        return $this->applicationDetail($actor, $id);
    }

    // ----------------------------------------------------------------- work

    private function workable(array $item, string $type, array $statuses): void
    {
        if ($item['type'] !== $type) {
            throw UniversityException::conflict('This is a ' . $item['type'] . ' request.', 'INVALID_TYPE');
        }
        if (!in_array($item['status'], $statuses, true)) {
            throw UniversityException::conflict('This request is ' . $item['status'] . '.', 'INVALID_STATUS');
        }
        if ($item['fee_status'] === 'pending') {
            throw UniversityException::conflict('The recheck fee is not paid yet.', 'FEE_PENDING');
        }
    }

    /** {appointment_id} Revaluation evaluator — exam office. */
    public function assign(array $actor, int $itemId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $item = $this->requireItem($actor, $itemId);
        $this->workable($item, 'revaluation', ['pending', 'assigned']);
        $appointment = $this->model->findAppointment((int) $item['session_id'], (int) ($this->idOf($input['appointment_id'] ?? null) ?? 0));
        if ($appointment === null || (int) $appointment['paper_id'] !== (int) $item['paper_id'] || $appointment['role'] !== 'evaluator' || $appointment['status'] !== 'active') {
            throw UniversityException::validation(['appointment_id' => 'Choose an active evaluator appointed for this paper.']);
        }
        if (in_array((int) $appointment['examiner_id'], $this->model->bookExaminers((int) $item['answer_book_id']), true)) {
            throw UniversityException::validation(['appointment_id' => 'This examiner already valued the answer book; choose another.']);
        }
        $this->model->updateRow('univexam_recheck_items', $itemId, ['status' => 'assigned', 'appointment_id' => (int) $appointment['id']]);
        $this->log($actor, 'UPDATE', $itemId, ['appointment_id' => $item['appointment_id']], ['appointment_id' => (int) $appointment['id']], 'Revaluation assigned');

        return $this->presentItem($this->model->findItem($actor['branch_id'], $itemId), true);
    }

    /** Revaluations given to the calling evaluator: dummy number and maximum only. */
    public function myRevaluations(array $actor): array
    {
        $this->assertReady($actor);

        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'session_name' => $r['session_name'], 'course_code' => $r['course_code'], 'course_title' => $r['course_title'],
            'dummy_no' => $r['dummy_no'], 'max_marks' => $r['max_marks'], 'status' => $r['status'], 'marks' => $r['new_marks'], 'entered_at' => $r['entered_at']],
            $this->model->staffRevaluations($actor['branch_id'], $actor['id']));
    }

    /** {marks} The assigned evaluator, or the exam office on their behalf. */
    public function enterMarks(array $actor, int $itemId, array $input): array
    {
        $this->assertReady($actor);
        $item = $this->requireItem($actor, $itemId);
        $office = $this->isExamOffice($actor);
        $appointment = $item['appointment_id'] !== null ? $this->model->findAppointment((int) $item['session_id'], (int) $item['appointment_id']) : null;
        $mine = $appointment !== null && (int) $appointment['staff_id'] === (int) $actor['id'];
        if (!$office && !$mine) {
            throw new UniversityException(403, 'Only the assigned evaluator or the exam office can enter these marks.', 'FORBIDDEN');
        }
        $this->workable($item, 'revaluation', $office ? ['assigned', 'marked'] : ['assigned']);
        $errors = [];
        $marks = $this->marksValue($input['marks'] ?? null, (string) $item['max_marks'], 'marks', $errors);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->updateRow('univexam_recheck_items', $itemId, ['status' => 'marked', 'new_marks' => $marks, 'entered_by' => $actor['id'], 'on_behalf' => $mine ? 0 : 1, 'entered_at' => ($this->now)()]);
        $this->log($actor, 'UPDATE', $itemId, ['new_marks' => $item['new_marks']], ['new_marks' => $marks, 'on_behalf' => !$mine], 'Revaluation marks entered');
        $fresh = $this->model->findItem($actor['branch_id'], $itemId);

        return $office ? $this->presentItem($fresh, true) : ['id' => $itemId, 'dummy_no' => $fresh['dummy_no'], 'max_marks' => $fresh['max_marks'], 'status' => $fresh['status'], 'marks' => $fresh['new_marks']];
    }

    /**
     * {new_marks?, remarks?} — exam office. Re-totalling: the corrected total
     * (none = no change). Revaluation: decided on the evaluator's mark.
     */
    public function decide(array $actor, int $itemId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $item = $this->requireItem($actor, $itemId);
        $errors = [];
        $remarks = $this->text($input['remarks'] ?? null, 255, 'remarks', $errors, false, 'Remarks');
        $session = $this->requireSession($actor, (int) $item['session_id']);
        $original = UniversityExamMarksBuilder::toHundredths($item['original_marks']);
        $max = UniversityExamMarksBuilder::toHundredths($item['max_marks']);
        if ($item['type'] === 'retotal') {
            $this->workable($item, 'retotal', ['pending']);
            $new = ($input['new_marks'] ?? null) === null || ($input['new_marks'] ?? '') === '' ? null : $this->marksValue($input['new_marks'], (string) $item['max_marks'], 'new_marks', $errors, 'New marks');
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $final = $new === null ? $original : UniversityExamMarksBuilder::toHundredths($new);
        } else {
            $this->workable($item, 'revaluation', ['marked']);
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
            $new = $item['new_marks'];
            $revalued = UniversityExamMarksBuilder::toHundredths($new);
            $final = abs($revalued - $original) * 10000 > UniversityExamMarksBuilder::toHundredths($session['revaluation_change_pct']) * $max
                ? min($max, UniversityExamMarksBuilder::roundRatio($revalued, 1, $session['rounding'])) : $original;
        }
        $changed = $final !== $original;
        $finalText = UniversityExamMarksBuilder::fromHundredths($final);
        $newIds = $this->model->transaction(function () use ($actor, $item, $itemId, $changed, $finalText, $new, $remarks) {
            $locked = $this->model->itemForUpdate($itemId);
            if ($locked['status'] !== $item['status']) {
                throw UniversityException::conflict('This request changed meanwhile; reload it.', 'CONFLICT');
            }
            $ids = [];
            if ($changed) {
                $reason = ucfirst($item['type']) . ' #' . $itemId . ($remarks !== null ? ': ' . $remarks : '');
                $book = $this->model->bookOfFormCourse((int) $item['paper_id'], (int) $item['form_course_id']);
                $this->model->update('univexam_answer_books', (int) $book['id'], ['final_marks' => $finalText]);
                $this->logChange($actor, (int) $item['session_id'], 'valuation', (int) $book['id'], (int) $item['form_course_id'], 'final_marks', $book['final_marks'], $finalText, $reason);
                $this->rebuildMarks($actor, [(int) $item['form_course_id']], $reason);
                $ids = (new UniversityResultEngine($this->model, $this->now))->reprocessForm($actor, $this->model->findForm($actor['branch_id'], (int) $item['form_id']), $item['type'], mb_substr($reason, 0, 500));
                if ($ids === []) {
                    throw UniversityException::conflict('The new mark does not change the result.', 'NO_CHANGE');
                }
            }
            $this->model->updateRow('univexam_recheck_items', $itemId, ['status' => 'decided', 'outcome' => $changed ? 'changed' : 'no_change', 'new_marks' => $new,
                'final_marks' => $finalText, 'new_result_id' => $ids[0] ?? null, 'remarks' => $remarks, 'decided_by' => $actor['id'], 'decided_at' => ($this->now)()]);

            return $ids;
        });
        $this->log($actor, 'UPDATE', $itemId, ['marks' => $item['original_marks']], ['outcome' => $changed ? 'changed' : 'no_change', 'final_marks' => $finalText, 'new_result_id' => $newIds[0] ?? null], ucfirst($item['type']) . ' decided');

        return $this->presentItem($this->model->findItem($actor['branch_id'], $itemId), true);
    }

    /** Photocopy handed over — exam office. */
    public function issue(array $actor, int $itemId): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $item = $this->requireItem($actor, $itemId);
        $this->workable($item, 'photocopy', ['pending']);
        $this->model->updateRow('univexam_recheck_items', $itemId, ['status' => 'issued', 'decided_by' => $actor['id'], 'decided_at' => ($this->now)()]);
        $this->log($actor, 'UPDATE', $itemId, ['status' => 'pending'], ['status' => 'issued'], 'Answer-book photocopy issued');

        return $this->presentItem($this->model->findItem($actor['branch_id'], $itemId), true);
    }

    /** {reason} Withdraws a request not yet worked on while nothing is paid — exam office. */
    public function cancel(array $actor, int $itemId, array $input): array
    {
        $this->assertReady($actor);
        $this->assertExamOffice($actor);
        $item = $this->requireItem($actor, $itemId);
        if (!in_array($item['status'], ['pending', 'assigned'], true)) {
            throw UniversityException::conflict('This request is ' . $item['status'] . '.', 'INVALID_STATUS');
        }
        $errors = [];
        $reason = $this->text($input['reason'] ?? null, 255, 'reason', $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $item, $itemId, $reason) {
            $application = $this->model->applicationForUpdate($actor['branch_id'], (int) $item['application_id']);
            if ($this->model->recheckPaidPaise((int) $application['id']) > 0) {
                throw UniversityException::conflict('Cancel the fee payment (refund) first.', 'FEE_PAID');
            }
            $this->model->updateRow('univexam_recheck_items', $itemId, ['status' => 'cancelled', 'remarks' => $reason]);
            $application['fee_total'] = self::unscale(max(0, self::scaled((string) $application['fee_total'], 2) - self::scaled((string) $item['fee'], 2)), 2);
            $this->model->updateRow('univexam_recheck_applications', (int) $application['id'], ['fee_total' => $application['fee_total']]);
            $this->updateFee($application);

            return true;
        });
        $this->log($actor, 'UPDATE', $itemId, ['status' => $item['status']], ['status' => 'cancelled', 'reason' => $reason], 'Recheck request cancelled');

        return $this->presentItem($this->model->findItem($actor['branch_id'], $itemId), true);
    }
}
