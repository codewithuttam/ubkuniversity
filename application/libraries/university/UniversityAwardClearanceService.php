<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityAwardSupport.php';

/**
 * No-dues clearance (U6-Q3). A clearance is opened per student and purpose
 * (award or migration) with one item per active section of that purpose.
 * Fees (U7 open due) and library (books not returned, fines due) are checked
 * automatically each time the clearance is read until it completes; manual
 * sections are cleared, or objected to with a note, by the holder of the
 * section's position in the item's unit (the fixed unit, or the student's
 * department). When every item is cleared the clearance completes and is
 * frozen.
 */
class UniversityAwardClearanceService
{
    use UniversityAwardSupport;

    private const MAX_BULK = 500;

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private $today;
    private $now;
    private array $signCache = [];

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityAwards';
    }

    /** {student_academic_ids: [...] (up to 500) | student_academic_id, purpose: award|migration} — exam office (award) or either office. Existing ones are kept. */
    public function open(array $actor, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertOffice($actor);
        $errors = [];
        $purpose = $this->choice($input['purpose'] ?? null, ['award', 'migration'], 'purpose', $errors, null, 'Purpose');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $ids = isset($input['student_academic_ids']) ? self::idList($input['student_academic_ids'], 'student_academic_ids', self::MAX_BULK)
            : self::idList([$input['student_academic_id'] ?? null], 'student_academic_id', 1);
        $sections = array_values(array_filter($this->model->sections($actor['branch_id'], true), static fn ($s) => (int) $s['for_' . $purpose] === 1));
        if ($sections === []) {
            throw UniversityException::conflict('There are no active clearance sections for the ' . $purpose . '. Add them first (clearance-sections).', 'NO_SECTIONS');
        }
        $academics = [];
        foreach ($ids as $id) {
            $academics[$id] = $this->requireAcademic($actor, $id);
        }
        $made = $this->model->transaction(function () use ($actor, $academics, $purpose, $sections) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $made = [];
            foreach ($academics as $id => $a) {
                if ($this->model->row(UniversityAwardModel::CLEARANCES, ['student_academic_id' => $id, 'purpose' => $purpose]) !== null) {
                    continue;
                }
                $made[] = $this->openOne($actor, $a, $purpose, $sections);
            }

            return $made;
        });
        foreach ($made as $cid) {
            $this->refresh($actor['branch_id'], $cid);
        }
        $this->log($actor, 'CREATE', 0, [], ['purpose' => $purpose, 'opened' => count($made)], 'No-dues clearances opened');

        return ['purpose' => $purpose, 'opened' => count($made), 'already_open' => count($academics) - count($made),
            'clearances' => array_map(fn ($a) => $this->summary($actor['branch_id'], (int) $a['id'], $purpose), array_values($academics))];
    }

    /** Opens one clearance with its items (inside the caller's transaction). @return int clearance id */
    private function openOne(array $actor, array $a, string $purpose, array $sections): int
    {
        $cid = $this->model->insert(UniversityAwardModel::CLEARANCES, ['fk_branchID' => (int) $a['fk_branchID'], 'student_academic_id' => (int) $a['id'], 'purpose' => $purpose,
            'opened_by' => (int) ($actor['id'] ?? 0), 'opened_at' => ($this->now)()]);
        foreach ($sections as $s) {
            $unit = $s['check_kind'] !== 'manual' ? null : ($s['unit_mode'] === 'student_department' ? (int) $a['org_unit_id'] : (int) $s['org_unit_id']);
            $this->model->insert(UniversityAwardModel::CLEARANCE_ITEMS, ['clearance_id' => $cid, 'section_id' => (int) $s['id'], 'org_unit_id' => $unit]);
        }
        $this->addAwdEvent($actor, (int) $a['fk_branchID'], (int) $a['id'], 'clearance_opened', UniversityAwardModel::CLEARANCES, $cid, ['purpose' => $purpose]);

        return $cid;
    }

    /** Opens the clearance when missing (used by U6 itself, e.g. a student's migration request). @return int clearance id */
    public function ensure(array $actor, array $a, string $purpose): int
    {
        $c = $this->model->row(UniversityAwardModel::CLEARANCES, ['student_academic_id' => (int) $a['id'], 'purpose' => $purpose]);
        if ($c !== null) {
            return (int) $c['id'];
        }
        $sections = array_values(array_filter($this->model->sections((int) $a['fk_branchID'], true), static fn ($s) => (int) $s['for_' . $purpose] === 1));
        if ($sections === []) {
            throw UniversityException::conflict('There are no active clearance sections for the ' . $purpose . '.', 'NO_SECTIONS');
        }

        return $this->openOne($actor, $a, $purpose, $sections);
    }

    /**
     * Re-checks the automatic items of an open clearance and completes it when every item is cleared.
     * Safe to call outside a transaction (it opens its own short one).
     */
    public function refresh(int $branchId, int $clearanceId): array
    {
        $c = $this->model->row(UniversityAwardModel::CLEARANCES, ['id' => $clearanceId]);
        if ($c === null || $c['status'] === 'complete') {
            return $c ?? [];
        }
        $a = $this->model->academic($branchId, (int) $c['student_academic_id']);
        $results = [];
        foreach ($this->model->clearanceItems($clearanceId) as $i) {
            if ($i['check_kind'] === 'manual' || $i['status'] === 'cleared') {
                continue;
            }
            $results[(int) $i['id']] = $i['check_kind'] === 'fees' ? $this->feeCheck($a) : $this->libraryCheck($a);
        }
        $now = ($this->now)();
        $this->model->transaction(function () use ($branchId, $clearanceId, $results, $now, $a) {
            $this->model->lockAwdSettings($branchId);
            $c = $this->model->row(UniversityAwardModel::CLEARANCES, ['id' => $clearanceId], true);
            if ($c['status'] === 'complete') {
                return;
            }
            foreach ($results as $itemId => [$clear, $note, $amount]) {
                $this->model->update(UniversityAwardModel::CLEARANCE_ITEMS, ['id' => $itemId], ['status' => $clear ? 'cleared' : 'objection', 'note' => $note,
                    'amount_due' => $amount, 'acted_by' => null, 'acted_by_type' => 'system', 'acted_at' => $now]);
            }
            if ($this->model->db->where('clearance_id', $clearanceId)->where('status <>', 'cleared')->count_all_results(UniversityAwardModel::CLEARANCE_ITEMS) === 0) {
                $this->model->update(UniversityAwardModel::CLEARANCES, ['id' => $clearanceId], ['status' => 'complete', 'completed_at' => $now]);
                $this->addAwdEvent([], $branchId, (int) $a['id'], 'clearance_complete', UniversityAwardModel::CLEARANCES, $clearanceId, ['purpose' => $c['purpose']]);
            }
        });

        return $this->model->row(UniversityAwardModel::CLEARANCES, ['id' => $clearanceId]);
    }

    /** @return array{0:bool,1:?string,2:?string} cleared, note, amount */
    private function feeCheck(array $a): array
    {
        if (!$this->model->db->table_exists('uni_fee_demands')) {
            return [true, 'Student finance (U7) is not installed: not checked.', null];
        }
        require_once __DIR__ . '/UniversityFeeDemandService.php';
        require_once APPPATH . 'models/UniversityFeeModel.php';
        $fm = new UniversityFeeModel();
        $fees = new UniversityFeeDemandService($fm, null, null, null, null, $this->today, $this->now);
        if (!$fees->feesLive((int) $a['fk_branchID'])) {
            return [true, 'Student finance (U7) is not live: not checked.', null];
        }
        $due = self::dbPaise($fees->accountOf((int) $a['fk_branchID'], $fm->academic((int) $a['fk_branchID'], (int) $a['id']))['summary']['due']);

        return $due > 0 ? [false, 'Fees due: ' . self::rupees($due) . ' (U7).', self::rupees($due)] : [true, 'No fees due (U7).', null];
    }

    private function libraryCheck(array $a): array
    {
        $l = $this->model->libraryDues((int) $a['student_id']);
        if (!$l['available']) {
            return [true, 'The library module is not installed: not checked.', null];
        }
        $fine = self::dbPaise($l['fine']);
        if ($l['books'] > 0 || $fine > 0) {
            return [false, trim(($l['books'] > 0 ? $l['books'] . ' book(s) not returned. ' : '') . ($fine > 0 ? 'Library fine due: ' . self::rupees($fine) . '.' : '')),
                $fine > 0 ? self::rupees($fine) : null];
        }

        return [true, 'No books out and no fine due.', null];
    }

    // ---------------------------------------------------------------- reads

    public function clearances(array $actor, array $filters): array
    {
        $this->assertAwdReady($actor);
        $this->assertStaffLogin($actor);
        $f = [];
        foreach (['purpose', 'status'] as $k) {
            if (isset($filters[$k]) && $filters[$k] !== '') {
                $f[$k] = (string) $filters[$k];
            }
        }
        if (isset($filters['programme_id']) && self::id($filters['programme_id']) !== null) {
            $f['programme_id'] = self::id($filters['programme_id']);
        }
        $units = $this->readUnits($actor);
        if ($units !== null) {
            $f['unit_ids'] = $units;
        }

        return array_map(static fn ($c) => ['id' => (int) $c['id'], 'student_academic_id' => (int) $c['student_academic_id'], 'student_name' => $c['student_name'],
            'enrolment_no' => $c['enrolment_no'], 'programme_code' => $c['programme_code'], 'purpose' => $c['purpose'], 'status' => $c['status'], 'open_items' => (int) $c['open_items'],
            'opened_at' => $c['opened_at'], 'completed_at' => $c['completed_at']], $this->model->clearances($actor['branch_id'], $f));
    }

    public function clearance(array $actor, int $id): array
    {
        $this->assertAwdReady($actor);
        $c = $this->model->row(UniversityAwardModel::CLEARANCES, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($c === null) {
            throw UniversityException::notFound('Clearance not found.');
        }
        $this->requireAcademic($actor, (int) $c['student_academic_id']);
        $this->refresh($actor['branch_id'], $id);

        return $this->present($actor, $id);
    }

    /** Clearance of a student for a purpose (refreshed), or null when not opened. */
    public function summary(int $branchId, int $academicId, string $purpose, ?array $actor = null): ?array
    {
        $c = $this->model->row(UniversityAwardModel::CLEARANCES, ['student_academic_id' => $academicId, 'purpose' => $purpose]);
        if ($c === null) {
            return null;
        }
        $this->refresh($branchId, (int) $c['id']);

        return $this->present($actor, (int) $c['id']);
    }

    public function isComplete(int $academicId, string $purpose): bool
    {
        $c = $this->model->row(UniversityAwardModel::CLEARANCES, ['student_academic_id' => $academicId, 'purpose' => $purpose]);

        return $c !== null && $c['status'] === 'complete';
    }

    private function present(?array $actor, int $id): array
    {
        $c = $this->model->row(UniversityAwardModel::CLEARANCES, ['id' => $id]);

        return ['id' => $id, 'student_academic_id' => (int) $c['student_academic_id'], 'purpose' => $c['purpose'], 'status' => $c['status'], 'opened_at' => $c['opened_at'],
            'completed_at' => $c['completed_at'], 'items' => array_map(fn ($i) => ['id' => (int) $i['id'], 'section_id' => (int) $i['section_id'], 'section_code' => $i['section_code'],
                'section_name' => $i['section_name'], 'check_kind' => $i['check_kind'], 'org_unit_id' => self::intOrNull($i['org_unit_id']), 'unit_name' => $i['unit_name'],
                'status' => $i['status'], 'note' => $i['note'], 'amount_due' => $i['amount_due'], 'acted_by_type' => $i['acted_by_type'], 'acted_at' => $i['acted_at'],
                'can_act' => $actor !== null && $c['status'] === 'open' && $i['check_kind'] === 'manual' && $this->canSign($actor, $i)], $this->model->clearanceItems($id))];
    }

    // ---------------------------------------------------------------- signing

    private function canSign(array $actor, array $item): bool
    {
        if (self::isStudent($actor) || $item['org_unit_id'] === null || $item['position_code'] === null) {
            return false;
        }
        if (!empty($actor['is_admin'])) {
            return true;
        }
        $key = $item['org_unit_id'] . ':' . $item['position_code'];
        $holders = $this->signCache[$key] ??= ($this->scopes === null ? [] : $this->scopes->holdersFor($actor['branch_id'], (int) $item['org_unit_id'], (string) $item['position_code'], true));

        return in_array((int) $actor['id'], $holders, true);
    }

    /** Pending (or objected) manual items the staff member may sign. {status?: pending|objection} */
    public function myItems(array $actor, array $filters): array
    {
        $this->assertAwdReady($actor);
        $this->assertStaffLogin($actor);
        $status = in_array($filters['status'] ?? 'pending', ['pending', 'objection'], true) ? (string) ($filters['status'] ?? 'pending') : 'pending';
        $pairs = [];
        foreach ($this->model->manualItemPairs($actor['branch_id'], $status) as $p) {
            if ($this->canSign($actor, $p)) {
                $pairs[] = [(int) $p['section_id'], (int) $p['org_unit_id']];
            }
        }

        return array_map(static fn ($i) => ['id' => (int) $i['id'], 'clearance_id' => (int) $i['clearance_id'], 'student_academic_id' => (int) $i['student_academic_id'],
            'student_name' => $i['student_name'], 'enrolment_no' => $i['enrolment_no'], 'programme_code' => $i['programme_code'], 'purpose' => $i['purpose'],
            'section_code' => $i['section_code'], 'section_name' => $i['section_name'], 'status' => $i['status'], 'note' => $i['note'], 'amount_due' => $i['amount_due']],
            $this->model->signerItems($actor['branch_id'], $pairs, $status));
    }

    /** {note?} — the section's signer. */
    public function clearItem(array $actor, int $itemId, array $input): array
    {
        return $this->act($actor, [$itemId], 'cleared', $input)[0];
    }

    /** {note, amount_due?} — the section's signer. */
    public function objectItem(array $actor, int $itemId, array $input): array
    {
        return $this->act($actor, [$itemId], 'objection', $input)[0];
    }

    /** {item_ids: [...] (up to 500), note?} — the section's signer. */
    public function bulkClear(array $actor, array $input): array
    {
        $ids = self::idList($input['item_ids'] ?? null, 'item_ids', self::MAX_BULK);
        $out = $this->act($actor, $ids, 'cleared', $input);

        return ['cleared' => count($out), 'clearances' => $out];
    }

    private function act(array $actor, array $itemIds, string $status, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertStaffLogin($actor);
        $errors = [];
        $note = $this->text($input['note'] ?? null, 500, 'note', $errors, $status === 'objection', 'Note');
        $amount = null;
        if ($status === 'objection' && ($input['amount_due'] ?? null) !== null && $input['amount_due'] !== '') {
            $p = self::paise($input['amount_due']);
            if ($p === null) {
                $errors['amount_due'] = 'Amount: 0 or more, with up to 2 decimals.';
            } else {
                $amount = self::rupees($p);
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $b = $actor['branch_id'];
        $touched = $this->model->transaction(function () use ($actor, $b, $itemIds, $status, $note, $amount) {
            $this->model->lockAwdSettings($b);
            $touched = [];
            foreach ($itemIds as $itemId) {
                $i = $this->model->row(UniversityAwardModel::CLEARANCE_ITEMS, ['id' => $itemId], true);
                $c = $i === null ? null : $this->model->row(UniversityAwardModel::CLEARANCES, ['id' => (int) $i['clearance_id'], 'fk_branchID' => $b], true);
                $s = $c === null ? null : $this->model->row(UniversityAwardModel::SECTIONS, ['id' => (int) $i['section_id']]);
                if ($s === null || !$this->canSign($actor, $i + ['position_code' => $s['position_code']])) {
                    throw UniversityException::notFound('Clearance item ' . $itemId . ' not found.');
                }
                if ($s['check_kind'] !== 'manual') {
                    throw UniversityException::conflict($s['name'] . ' is checked automatically.', 'AUTO_CHECKED');
                }
                if ($c['status'] === 'complete') {
                    throw UniversityException::conflict('The clearance is complete and frozen.', 'CLEARANCE_COMPLETE');
                }
                $this->model->update(UniversityAwardModel::CLEARANCE_ITEMS, ['id' => $itemId], ['status' => $status, 'note' => $note, 'amount_due' => $status === 'objection' ? $amount : null,
                    'acted_by' => (int) $actor['id'], 'acted_by_type' => !empty($actor['is_admin']) ? 'admin' : 'staff', 'acted_at' => ($this->now)()]);
                $this->addAwdEvent($actor, $b, (int) $c['student_academic_id'], 'clearance_' . $status, UniversityAwardModel::CLEARANCE_ITEMS, $itemId, ['section' => $s['code'], 'note' => $note]);
                $touched[(int) $c['id']] = true;
            }

            return array_keys($touched);
        });
        $this->log($actor, 'UPDATE', $itemIds[0], [], ['status' => $status, 'items' => $itemIds, 'note' => $note], 'Clearance items ' . $status);

        return array_map(function ($cid) use ($actor, $b) {
            $this->refresh($b, $cid);

            return $this->present($actor, $cid);
        }, $touched);
    }
}
