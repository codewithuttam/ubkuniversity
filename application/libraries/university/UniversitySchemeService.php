<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityWelfareSupport.php';

/**
 * U12b equal opportunity and welfare schemes (U12-Q10): schemes run by a cell
 * (an M15 body such as the Equal Opportunity Cell or the SC/ST Cell) for a
 * group and a year, and their beneficiaries (student, date, benefit and an
 * amount kept as a record only; money moves through U7 or M9 as today). The
 * welfare office manages schemes; the office and the chair, vice-chair, member
 * secretary or convener of the scheme's cell record beneficiaries.
 */
class UniversitySchemeService
{
    use UniversityWelfareSupport;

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
        $this->auditModule = 'UniversityWelfare';
    }

    private function presentScheme(array $s): array
    {
        return ['id' => (int) $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'body_id' => self::intOrNull($s['body_id']), 'body_code' => $s['body_code'],
            'body_name' => $s['body_name'], 'target_group' => $s['target_group'], 'academy_year_id' => self::intOrNull($s['academy_year_id']), 'year_name' => $s['year_name'],
            'description' => $s['description'], 'is_active' => (int) $s['is_active'] === 1, 'beneficiary_count' => (int) $s['beneficiary_count']];
    }

    private function presentBeneficiary(array $x): array
    {
        return ['id' => (int) $x['id'], 'scheme_id' => (int) $x['scheme_id'], 'scheme_code' => $x['scheme_code'], 'scheme_name' => $x['scheme_name'],
            'student_id' => (int) $x['student_id'], 'student_name' => trim($x['firstname'] . ' ' . $x['lastname']), 'admission_no' => $x['admission_no'],
            'benefit_date' => $x['benefit_date'], 'benefit' => $x['benefit'], 'amount' => $x['amount'], 'notes' => $x['notes']];
    }

    private function managesScheme(array $actor, array $scheme): bool
    {
        return $this->isWelfareOffice($actor) || ($scheme['body_id'] !== null && $this->hasRole($actor, (int) $scheme['body_id'], self::MANAGER_ROLES));
    }

    private function requireScheme(array $actor, int $id): array
    {
        $rows = $this->model->schemes($actor['branch_id'], ['ids' => [$id]]);
        if ($rows === [] || !$this->managesScheme($actor, $rows[0])) {
            throw UniversityException::notFound('Scheme not found.');
        }

        return $rows[0];
    }

    /** The office sees every scheme; a cell's chair / vice-chair / member secretary / convener sees the cell's schemes. */
    public function list(array $actor): array
    {
        $this->assertSupportReady($actor);

        return array_values(array_map([$this, 'presentScheme'], array_filter($this->model->schemes($actor['branch_id']), fn ($s) => $this->managesScheme($actor, $s))));
    }

    /** {code (new only), name, body_id?, target_group?, academy_year_id?, description?, is_active?} — welfare office. */
    public function save(array $actor, array $input, ?int $id = null): array
    {
        $this->assertSupportReady($actor);
        $this->assertWelfareOffice($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $code = null;
        if ($id === null) {
            $code = $this->text($input['code'] ?? null, 30, 'code', $errors, true, 'Code');
            if ($code !== null && !preg_match('/^[A-Za-z0-9_-]+$/', $code)) {
                $errors['code'] = 'Code: letters, digits, "_" and "-" only.';
            }
            $code = $code === null ? null : strtoupper($code);
        }
        $name = $this->text($input['name'] ?? null, 200, 'name', $errors, true, 'Name');
        $bodyId = self::id($input['body_id'] ?? null);
        if (!empty($input['body_id']) && ($bodyId === null || $this->model->body($b, $bodyId) === null)) {
            $errors['body_id'] = 'Choose the cell or committee.';
        }
        $yearId = self::id($input['academy_year_id'] ?? null);
        if (!empty($input['academy_year_id']) && ($yearId === null || $this->model->academyYear($yearId) === null)) {
            $errors['academy_year_id'] = 'Choose the academic year.';
        }
        $group = $this->text($input['target_group'] ?? null, 200, 'target_group', $errors, false, 'For whom');
        $desc = $this->text($input['description'] ?? null, 2000, 'description', $errors, false, 'Description');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $row = ['name' => $name, 'body_id' => $bodyId, 'target_group' => $group, 'academy_year_id' => $yearId, 'description' => $desc,
            'is_active' => array_key_exists('is_active', $input) ? self::flag($input['is_active']) : 1];
        $sid = $this->model->transaction(function () use ($actor, $b, $id, $code, $row) {
            $this->model->lockWelSettings($b);
            if ($id === null) {
                if ($this->model->row(UniversityWelfareModel::SCHEMES, ['fk_branchID' => $b, 'code' => $code]) !== null) {
                    throw UniversityException::validation(['code' => 'This code is already used.']);
                }

                return $this->model->insert(UniversityWelfareModel::SCHEMES, $row + ['fk_branchID' => $b, 'code' => $code, 'created_by' => (int) $actor['id']]);
            }
            if ($this->model->row(UniversityWelfareModel::SCHEMES, ['id' => $id, 'fk_branchID' => $b], true) === null) {
                throw UniversityException::notFound('Scheme not found.');
            }
            $this->model->update(UniversityWelfareModel::SCHEMES, ['id' => $id], $row);

            return $id;
        });
        $this->log($actor, $id === null ? 'CREATE' : 'UPDATE', $sid, [], $row, 'Welfare scheme saved');

        return $this->presentScheme($this->model->schemes($b, ['ids' => [$sid]])[0]);
    }

    /** (from?, to?) — office or the scheme's cell. */
    public function beneficiaries(array $actor, int $schemeId, array $f): array
    {
        $this->assertSupportReady($actor);
        $this->requireScheme($actor, $schemeId);
        $errors = [];
        $filters = ['scheme_id' => $schemeId];
        if (!empty($f['from'])) {
            $filters['from'] = $this->date($f['from'], 'from', $errors, false, 'From');
        }
        if (!empty($f['to'])) {
            $filters['to'] = $this->date($f['to'], 'to', $errors, false, 'To');
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return array_map([$this, 'presentBeneficiary'], $this->model->beneficiaries($filters));
    }

    /** {student_id, benefit_date, benefit, amount?, notes?} — office or the scheme's cell, on an active scheme. */
    public function addBeneficiary(array $actor, int $schemeId, array $input): array
    {
        $this->assertSupportReady($actor);
        $scheme = $this->requireScheme($actor, $schemeId);
        if ((int) $scheme['is_active'] !== 1) {
            throw UniversityException::conflict('This scheme is not active.', 'SCHEME_INACTIVE');
        }
        $errors = [];
        $sid = self::id($input['student_id'] ?? null);
        if ($sid === null || $this->model->studentRow($sid) === null || $this->model->academicOfStudent($actor['branch_id'], $sid) === null) {
            $errors['student_id'] = 'Choose the student.';
        }
        $date = $this->date($input['benefit_date'] ?? ($this->today)(), 'benefit_date', $errors, true, 'Date');
        if ($date !== null && $date > ($this->today)()) {
            $errors['benefit_date'] = 'Record a benefit once it is given.';
        }
        $benefit = $this->text($input['benefit'] ?? null, 300, 'benefit', $errors, true, 'Benefit');
        $amount = $this->decimal($input['amount'] ?? null, 2, '9999999999.99', 'amount', $errors, false, 'Amount');
        $notes = $this->text($input['notes'] ?? null, 500, 'notes', $errors, false, 'Notes');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->insert(UniversityWelfareModel::BENEFICIARIES, ['scheme_id' => $schemeId, 'student_id' => $sid, 'benefit_date' => $date, 'benefit' => $benefit,
            'amount' => $amount, 'notes' => $notes, 'created_by' => (int) $actor['id'], 'created_at' => ($this->now)()]);
        $this->log($actor, 'CREATE', $id, [], ['scheme_id' => $schemeId, 'student_id' => $sid, 'amount' => $amount], 'Scheme beneficiary recorded');
        $rows = array_values(array_filter($this->model->beneficiaries(['scheme_id' => $schemeId, 'student_id' => $sid]), static fn ($x) => (int) $x['id'] === $id));

        return $this->presentBeneficiary($rows[0]);
    }

    /** Removes a wrongly entered beneficiary — office or the scheme's cell (logged). */
    public function deleteBeneficiary(array $actor, int $id): array
    {
        $this->assertSupportReady($actor);
        $x = $this->model->row(UniversityWelfareModel::BENEFICIARIES, ['id' => $id]);
        if ($x === null) {
            throw UniversityException::notFound('Beneficiary not found.');
        }
        $this->requireScheme($actor, (int) $x['scheme_id']);
        $this->model->delete(UniversityWelfareModel::BENEFICIARIES, ['id' => $id]);
        $this->log($actor, 'DELETE', $id, $x, [], 'Scheme beneficiary removed');

        return ['id' => $id, 'deleted' => true];
    }

    /** (academy_year_id? or from/to) — office: beneficiaries and amounts per scheme (NAAC 5.1.1 / 5.1.2). */
    public function report(array $actor, array $f): array
    {
        $this->assertSupportReady($actor);
        $this->assertWelfareOffice($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $from = $this->date($f['from'] ?? null, 'from', $errors, false, 'From');
        $to = $this->date($f['to'] ?? null, 'to', $errors, false, 'To');
        if (!empty($f['academy_year_id'])) {
            $y = $this->model->academyYear((int) self::id($f['academy_year_id']));
            if ($y === null) {
                $errors['academy_year_id'] = 'Choose the academic year.';
            } else {
                [$from, $to] = [$y['start_date'], $y['end_date']];
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $per = [];
        foreach ($this->model->schemes($b) as $s) {
            $per[(int) $s['id']] = ['scheme_id' => (int) $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'body_code' => $s['body_code'], 'target_group' => $s['target_group'],
                'beneficiaries' => 0, 'students' => [], 'amount_paise' => 0];
        }
        $students = [];
        foreach ($this->model->beneficiaries(array_filter(['branch_id' => $b, 'from' => $from, 'to' => $to], static fn ($v) => $v !== null)) as $x) {
            $k = (int) $x['scheme_id'];
            $per[$k]['beneficiaries']++;
            $per[$k]['students'][(int) $x['student_id']] = true;
            $per[$k]['amount_paise'] += self::dbPaise($x['amount'] ?? 0);
            $students[(int) $x['student_id']] = true;
        }
        $rows = array_map(static fn ($r) => ['scheme_id' => $r['scheme_id'], 'code' => $r['code'], 'name' => $r['name'], 'body_code' => $r['body_code'],
            'target_group' => $r['target_group'], 'beneficiaries' => $r['beneficiaries'], 'students' => count($r['students']), 'amount' => self::rupees($r['amount_paise'])], array_values($per));

        return ['from' => $from, 'to' => $to, 'students_benefited' => count($students), 'schemes' => $rows];
    }

    /** The student's own benefits. */
    public function mine(array $actor): array
    {
        $this->assertSupportReady($actor, true);

        return array_map(static fn ($x) => ['scheme_code' => $x['scheme_code'], 'scheme_name' => $x['scheme_name'], 'benefit_date' => $x['benefit_date'], 'benefit' => $x['benefit'],
            'amount' => $x['amount']], $this->model->beneficiaries(['student_id' => (int) $actor['id'], 'branch_id' => $actor['branch_id']]));
    }
}
