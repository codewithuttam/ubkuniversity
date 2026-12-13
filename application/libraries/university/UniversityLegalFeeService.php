<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityLegalSupport.php';

/**
 * U13a advocates on cases and their fees (U13-Q6). The legal office engages
 * panel advocates on a case and records fee entries. Money is paid only
 * through M9 vendor bills (approved through M4, paid through M8b): a fee is
 * linked to the bill of the advocate's vendor that pays it, and U13a shows the
 * bill's status. U13a posts nothing to the accounts.
 */
class UniversityLegalFeeService
{
    use UniversityLegalSupport;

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
    }

    private function presentFee(array $f): array
    {
        return ['id' => (int) $f['id'], 'case_id' => (int) $f['case_id'], 'case_no' => $f['case_no'], 'advocate_id' => (int) $f['advocate_id'], 'advocate_name' => $f['advocate_name'],
            'fee_date' => $f['fee_date'], 'kind' => $f['kind'], 'amount' => $f['amount'], 'hearing_id' => self::intOrNull($f['hearing_id']), 'note' => $f['note'],
            'bill_id' => self::intOrNull($f['bill_id']), 'bill_no' => $f['bill_no'], 'bill_status' => $f['bill_status'], 'payment_status' => $f['payment_status']];
    }

    /** {advocate_id, role?, from_date?} — legal office, pending case; the advocate must be active and on the panel on the date. */
    public function engage(array $actor, int $caseId, array $input): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $advId = self::id($input['advocate_id'] ?? null);
        $adv = $advId === null ? null : $this->model->advocate($b, $advId);
        if ($adv === null || (int) $adv['is_active'] !== 1) {
            $errors['advocate_id'] = 'Choose an active advocate from the panel.';
        }
        $role = $this->choice($input['role'] ?? null, self::ENGAGEMENT_ROLES, 'role', $errors, 'lead', 'Role');
        $from = $this->date($input['from_date'] ?? ($this->today)(), 'from_date', $errors, true, 'From');
        if ($adv !== null && $from !== null && (($adv['panel_from'] !== null && $from < $adv['panel_from']) || ($adv['panel_to'] !== null && $from > $adv['panel_to']))) {
            $errors['advocate_id'] = 'The advocate is not on the panel on ' . $from . ' (panel ' . ($adv['panel_from'] ?? '…') . ' to ' . ($adv['panel_to'] ?? '…') . ').';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $eid = $this->model->transaction(function () use ($actor, $b, $caseId, $advId, $role, $from) {
            $this->model->lockLegalSettings($b);
            [$case] = $this->requireOfficeCase($actor, $caseId);
            self::assertPending($case, 'engage an advocate');
            if ($this->model->row(UniversityLegalModel::ENGAGEMENTS, ['case_id' => $caseId, 'advocate_id' => $advId, 'to_date' => null]) !== null) {
                throw UniversityException::conflict('This advocate is already engaged on the case.', 'ALREADY_ENGAGED');
            }
            $eid = $this->model->insert(UniversityLegalModel::ENGAGEMENTS, ['case_id' => $caseId, 'advocate_id' => $advId, 'role' => $role, 'from_date' => $from,
                'created_by' => (int) $actor['id']]);
            $this->legalEvent($actor, $caseId, 'advocate_engaged', $this->model->advocate($b, $advId)['name'] . ' (' . $role . ') from ' . $from);

            return $eid;
        });
        $this->log($actor, 'CREATE', $eid, [], ['case_id' => $caseId, 'advocate_id' => $advId], 'Advocate engaged');

        return $this->engagementOut($eid);
    }

    private function engagementOut(int $id): array
    {
        $e = $this->model->row(UniversityLegalModel::ENGAGEMENTS, ['id' => $id]);

        return ['id' => $id, 'case_id' => (int) $e['case_id'], 'advocate_id' => (int) $e['advocate_id'], 'role' => $e['role'], 'from_date' => $e['from_date'], 'to_date' => $e['to_date'],
            'end_note' => $e['end_note']];
    }

    /** {to_date?, note?} — legal office. */
    public function endEngagement(array $actor, int $id, array $input): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $to = $this->date($input['to_date'] ?? ($this->today)(), 'to_date', $errors, true, 'To');
        $note = $this->text($input['note'] ?? null, 500, 'note', $errors, false, 'Note');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $b, $id, $to, $note) {
            $this->model->lockLegalSettings($b);
            $e = $this->model->row(UniversityLegalModel::ENGAGEMENTS, ['id' => $id], true);
            if ($e === null) {
                throw UniversityException::notFound('Engagement not found.');
            }
            $this->requireOfficeCase($actor, (int) $e['case_id']);
            if ($e['to_date'] !== null) {
                throw UniversityException::conflict('This engagement already ended on ' . $e['to_date'] . '.', 'ALREADY_ENDED');
            }
            if ($to < $e['from_date']) {
                throw UniversityException::validation(['to_date' => 'The engagement started on ' . $e['from_date'] . '.']);
            }
            $this->model->update(UniversityLegalModel::ENGAGEMENTS, ['id' => $id], ['to_date' => $to, 'end_note' => $note]);
            $this->legalEvent($actor, (int) $e['case_id'], 'advocate_released', 'Engagement ended on ' . $to . ($note !== null ? ': ' . $note : ''));

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['to_date' => $to], 'Advocate engagement ended');

        return $this->engagementOut($id);
    }

    /** {advocate_id, fee_date, kind, amount, hearing_id?, note?} — legal office; the advocate must have been engaged on the case on the fee date. */
    public function addFee(array $actor, int $caseId, array $input): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $advId = self::id($input['advocate_id'] ?? null);
        if ($advId === null) {
            $errors['advocate_id'] = 'Choose the advocate.';
        }
        $date = $this->date($input['fee_date'] ?? null, 'fee_date', $errors, true, 'Fee date');
        $kind = $this->choice($input['kind'] ?? null, self::FEE_KINDS, 'kind', $errors, null, 'Kind');
        $amount = $this->money($input['amount'] ?? null, 'amount', $errors, true, 'Amount', true);
        $note = $this->text($input['note'] ?? null, 500, 'note', $errors, false, 'Note');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $fid = $this->model->transaction(function () use ($actor, $b, $caseId, $input, $advId, $date, $kind, $amount, $note) {
            $this->model->lockLegalSettings($b);
            [$case] = $this->requireOfficeCase($actor, $caseId);
            self::assertNotClosed($case, 'add a fee');
            if (!$this->model->engagedOn($caseId, $advId, $date)) {
                throw UniversityException::validation(['advocate_id' => 'This advocate was not engaged on the case on ' . $date . '.']);
            }
            $hearingId = null;
            if (($input['hearing_id'] ?? null) !== null && ($input['hearing_id'] ?? '') !== '') {
                $hearingId = self::id($input['hearing_id']);
                if ($hearingId === null || $this->model->row(UniversityLegalModel::L_HEARINGS, ['id' => $hearingId, 'case_id' => $caseId]) === null) {
                    throw UniversityException::validation(['hearing_id' => 'Choose a hearing of this case.']);
                }
            }
            $fid = $this->model->insert(UniversityLegalModel::FEES, ['case_id' => $caseId, 'advocate_id' => $advId, 'fee_date' => $date, 'kind' => $kind, 'amount' => $amount,
                'hearing_id' => $hearingId, 'note' => $note, 'created_by' => (int) $actor['id']]);
            $this->legalEvent($actor, $caseId, 'fee_added', $kind . ' ' . $amount . ' on ' . $date);

            return $fid;
        });
        $this->log($actor, 'CREATE', $fid, [], ['case_id' => $caseId, 'amount' => $amount], 'Advocate fee recorded');

        return $this->presentFee($this->model->fee($b, $fid));
    }

    /** Removes a fee entry not yet on a bill — legal office. */
    public function deleteFee(array $actor, int $id): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $this->model->transaction(function () use ($actor, $b, $id) {
            $this->model->lockLegalSettings($b);
            $f = $this->model->fee($b, $id);
            if ($f === null) {
                throw UniversityException::notFound('Fee not found.');
            }
            $this->requireOfficeCase($actor, (int) $f['case_id']);
            if ($f['bill_id'] !== null) {
                throw UniversityException::conflict('This fee is on bill ' . $f['bill_no'] . '. Unlink it from the bill first.', 'ON_BILL');
            }
            $this->model->delete(UniversityLegalModel::FEES, ['id' => $id]);
            $this->legalEvent($actor, (int) $f['case_id'], 'fee_removed', $f['kind'] . ' ' . $f['amount'] . ' of ' . $f['fee_date']);

            return true;
        });
        $this->log($actor, 'DELETE', $id, [], [], 'Advocate fee removed');

        return ['id' => $id, 'deleted' => true];
    }

    /**
     * {bill_id | null} — legal office. The bill must be an M9 bill of the advocate's vendor that is not rejected or cancelled; the fees on one bill
     * cannot add up to more than its total once the bill has lines. Unlinking (null) is refused once the bill is paid.
     */
    public function linkBill(array $actor, int $id, array $input): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];
        $billId = null;
        if (($input['bill_id'] ?? null) !== null && ($input['bill_id'] ?? '') !== '') {
            $billId = self::id($input['bill_id']);
            if ($billId === null) {
                throw UniversityException::validation(['bill_id' => 'Choose the bill.']);
            }
        }
        $this->model->transaction(function () use ($actor, $b, $id, $billId) {
            $this->model->lockLegalSettings($b);
            $f = $this->model->fee($b, $id);
            if ($f === null) {
                throw UniversityException::notFound('Fee not found.');
            }
            $this->requireOfficeCase($actor, (int) $f['case_id']);
            if ($billId === null) {
                if ($f['bill_id'] !== null && in_array($f['payment_status'], ['part_paid', 'paid'], true)) {
                    throw UniversityException::conflict('Bill ' . $f['bill_no'] . ' is already ' . str_replace('_', ' ', (string) $f['payment_status']) . '; the fee stays on it.', 'BILL_PAID');
                }
            } else {
                $bill = $this->model->bill($b, $billId, true);
                if ($bill === null) {
                    throw UniversityException::validation(['bill_id' => 'Choose a vendor bill of this institution.']);
                }
                if ($f['vendor_id'] === null) {
                    throw UniversityException::conflict('Give the advocate a vendor record first (legal-advocates), so the bill can pay them.', 'NO_VENDOR');
                }
                if ((int) $bill['vendor_id'] !== (int) $f['vendor_id']) {
                    throw UniversityException::validation(['bill_id' => 'Bill ' . $bill['bill_no'] . ' is for another vendor.']);
                }
                if (in_array($bill['status'], ['rejected', 'cancelled'], true)) {
                    throw UniversityException::validation(['bill_id' => 'Bill ' . $bill['bill_no'] . ' is ' . $bill['status'] . '.']);
                }
                $total = self::dbPaise($bill['bill_total']);
                if ($total > 0 && $this->model->billedPaise($billId, $id) + self::dbPaise($f['amount']) > $total) {
                    throw UniversityException::conflict('The fees on bill ' . $bill['bill_no'] . ' would add up to more than its total (' . self::rupees($total) . ').', 'BILL_EXCEEDED');
                }
            }
            $this->model->update(UniversityLegalModel::FEES, ['id' => $id], ['bill_id' => $billId]);
            $this->legalEvent($actor, (int) $f['case_id'], $billId === null ? 'fee_unbilled' : 'fee_billed', $f['kind'] . ' ' . $f['amount'] . ($billId === null ? '' : ' on bill #' . $billId));

            return true;
        });
        $this->log($actor, 'UPDATE', $id, [], ['bill_id' => $billId], $billId === null ? 'Fee unlinked from bill' : 'Fee linked to bill');

        return $this->presentFee($this->model->fee($b, $id));
    }
}
