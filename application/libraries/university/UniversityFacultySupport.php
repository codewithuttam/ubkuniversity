<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityException.php';
require_once __DIR__ . '/UniversityScopeService.php';

/**
 * Shared pieces of the U11a faculty career services (design
 * docs/university/E6_U11_Faculty_Career_Design.html). Expects $this->model
 * (UniversityFacultyModel), $this->scopes (?UniversityScopeService),
 * $this->audit (?callable), $this->today and $this->now (callables).
 *
 * Who: the HR office (administrator or M3 position hr_officer) keeps
 * profiles, the service book, pay and long leave; the IQAC (iqac_coordinator,
 * or HR) keeps proformas and verifies research outputs; staff whose M3 scope
 * covers a person's home unit (HoD, dean) read that person's record; every
 * staff member reads and fills their own (my-* routes).
 *
 * Pay (U11-Q3): once live, a pay change applied on its date is the only
 * writer of the profile pay and of staff_payroll.basic_pay, staff.payscale
 * and staff.designation. Money is integer paise.
 */
trait UniversityFacultySupport
{
    private string $auditModule = 'UniversityFaculty';

    private static array $FAC_DEFAULTS = ['is_live' => '0', 'matrix_version' => '7CPC', 'increment_rule' => 'cpc7', 'single_increment_md' => '07-01', 'min_qualifying_months' => '6',
        'superannuation_teaching' => '65', 'superannuation_other' => '60', 'cas_window_months' => '3', 'cas_reapply_months' => '12', 'sabbatical_min_years' => '7',
        'sabbatical_gap_years' => '5', 'nps_employee_percent' => '10.00', 'nps_employer_percent' => '14.00', 'gpf_min_percent' => '6.00', 'live_by' => null, 'live_at' => null];

    private const EVENT_OF_CHANGE = ['increment' => 'increment', 'promotion' => 'promotion', 'fixation' => 'pay_fixation', 'revision' => 'pay_revision', 'manual' => 'pay_change', 'stepping_up' => 'pay_change'];

    private function assertFacReady(array $actor): void
    {
        if (!$this->model->isAvailable()) {
            throw new UniversityException(503, 'University faculty career is not installed for this institution yet. Please contact support.', 'MODULE_NOT_INSTALLED');
        }
        if ($this->model->institutionType($actor['branch_id']) !== 'university') {
            throw UniversityException::conflict('University faculty career is only available when the institution type is University.', 'NOT_A_UNIVERSITY');
        }
    }

    private function facSettings(int $branchId): array
    {
        return array_intersect_key(($this->model->settings($branchId) ?? []) + self::$FAC_DEFAULTS, self::$FAC_DEFAULTS);
    }

    private function isFacLive(int $branchId): bool
    {
        return (int) $this->facSettings($branchId)['is_live'] === 1;
    }

    private function assertFacLive(int $branchId): void
    {
        if (!$this->isFacLive($branchId)) {
            throw UniversityException::conflict('Faculty career is not switched on yet. HR switches it on after the setup check (fac-setup-check).', 'FACULTY_NOT_LIVE');
        }
    }

    // ------------------------------------------------------------------ access

    private function isHr(array $actor): bool
    {
        return !empty($actor['is_admin']) || $this->model->holdsPosition($actor['branch_id'], (int) $actor['id'], 'hr_officer', ($this->today)());
    }

    private function assertHr(array $actor): void
    {
        if (!$this->isHr($actor)) {
            throw new UniversityException(403, 'Only the HR office (administrator or HR / Establishment Officer) can do this.', 'FORBIDDEN');
        }
    }

    private function isIqac(array $actor): bool
    {
        return $this->isHr($actor) || $this->model->holdsPosition($actor['branch_id'], (int) $actor['id'], 'iqac_coordinator', ($this->today)());
    }

    private function assertIqac(array $actor): void
    {
        if (!$this->isIqac($actor)) {
            throw new UniversityException(403, 'Only the IQAC or the HR office can do this.', 'FORBIDDEN');
        }
    }

    /** Unit ids in the actor's M3 scope. */
    private function scopeUnits(array $actor): array
    {
        return $this->scopes === null || !empty($actor['is_admin']) ? [] : $this->scopes->unitIdsFor($actor['branch_id'], (int) $actor['id']);
    }

    private function isSelf(array $actor, int $staffId): bool
    {
        return empty($actor['is_admin']) && (int) $actor['id'] === $staffId;
    }

    private function canSeeProfile(array $actor, array $profile): bool
    {
        return $this->isIqac($actor) || $this->isSelf($actor, (int) $profile['staff_id'])
            || ($profile['org_unit_id'] !== null && in_array((int) $profile['org_unit_id'], $this->scopeUnits($actor), true));
    }

    private function requireProfile(array $actor, $staffId, bool $lock = false, string $field = 'staff_id'): array
    {
        $id = self::id($staffId);
        $p = $id === null ? null : $this->model->profile($actor['branch_id'], $id, $lock);
        if ($p === null || !$this->canSeeProfile($actor, $p)) {
            throw UniversityException::notFound('Faculty profile not found.');
        }

        return $p;
    }

    /** The profile of the logged-in staff member (my-* routes). */
    private function ownProfile(array $actor, bool $lock = false): array
    {
        if (!empty($actor['is_admin'])) {
            throw UniversityException::conflict('This is for staff logins: an administrator has no faculty profile.', 'NOT_STAFF');
        }
        $p = $this->model->profile($actor['branch_id'], (int) $actor['id'], $lock);
        if ($p === null) {
            throw UniversityException::notFound('You have no faculty profile yet. The HR office creates it.');
        }

        return $p;
    }

    private function approverActor(int $branchId, int $instanceId): array
    {
        $a = $this->model->lastApprover($instanceId) ?? ['actor_id' => 0, 'actor_type' => 'admin'];

        return ['id' => (int) $a['actor_id'], 'branch_id' => $branchId, 'is_admin' => $a['actor_type'] === 'admin', 'ip' => null];
    }

    /** Unit used to route an approval: the person's home unit, else the university root. */
    private function approvalUnit(int $branchId, array $profile): int
    {
        $unit = $profile['org_unit_id'] !== null ? (int) $profile['org_unit_id'] : $this->model->rootUnitId($branchId);
        if ($unit === null) {
            throw UniversityException::conflict('Create the university org unit tree first (approvals need a unit).', 'NO_ORG_UNIT');
        }

        return $unit;
    }

    private function log(array $actor, string $action, int $id, array $old, array $new, string $remarks): void
    {
        if ($this->audit === null) {
            return;
        }
        try {
            ($this->audit)(['user_id' => $actor['id'], 'user_type' => !empty($actor['is_admin']) ? 'admin' : 'staff', 'module' => $this->auditModule, 'action_type' => $action,
                'record_id' => $id, 'old_data' => $old, 'new_data' => $new, 'remarks' => $remarks]);
        } catch (Throwable $e) {
            log_message('error', 'University faculty audit: ' . $e->getMessage());
        }
    }

    // ------------------------------------------------------------------ input

    private function text($value, int $max, string $field, array &$errors, bool $required, string $label): ?string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';
        if ($text === '') {
            if ($required) {
                $errors[$field] = $label . ' is required.';
            }

            return null;
        }
        if (mb_strlen($text) > $max) {
            $errors[$field] = $label . ' can be up to ' . $max . ' characters.';

            return null;
        }

        return $text;
    }

    private static function id($value): ?int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }

        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    private function date($value, string $field, array &$errors, bool $required = true, string $label = 'Date'): ?string
    {
        if ($value === null || $value === '') {
            if ($required) {
                $errors[$field] = $label . ' is required.';
            }

            return null;
        }
        $text = is_string($value) ? trim($value) : '';
        $parsed = DateTime::createFromFormat('!Y-m-d', $text);
        if (!$parsed || $parsed->format('Y-m-d') !== $text) {
            $errors[$field] = $label . ' must be a date (YYYY-MM-DD).';

            return null;
        }

        return $text;
    }

    private function choice($value, array $allowed, string $field, array &$errors, ?string $default, string $label): ?string
    {
        if ($value === null || $value === '') {
            if ($default === null) {
                $errors[$field] = $label . ' is required.';
            }

            return $default;
        }
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            $errors[$field] = $label . ': one of ' . implode(', ', $allowed) . '.';

            return null;
        }

        return $value;
    }

    private function intIn($value, int $min, int $max, string $field, array &$errors, string $label, ?int $default = null): ?int
    {
        if ($value === null || $value === '') {
            if ($default === null) {
                $errors[$field] = $label . ' is required.';
            }

            return $default;
        }
        $v = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($v === false) {
            $errors[$field] = $label . ': a whole number from ' . $min . ' to ' . $max . '.';

            return null;
        }

        return (int) $v;
    }

    /** A non-negative decimal with up to $scale places, as a canonical string; null when empty (and not required). */
    private function decimal($value, int $scale, string $max, string $field, array &$errors, bool $required, string $label): ?string
    {
        $text = is_string($value) ? trim($value) : (is_int($value) ? (string) $value : (is_float($value) ? rtrim(rtrim(sprintf('%.' . $scale . 'F', $value), '0'), '.') : ''));
        if ($text === '') {
            if ($required) {
                $errors[$field] = $label . ' is required.';
            }

            return null;
        }
        if (!preg_match('/^\d{1,12}(\.\d{1,' . $scale . '})?$/', $text) || self::scaled($text, $scale) > self::scaled($max, $scale)) {
            $errors[$field] = $label . ': a number from 0 to ' . $max . ' with up to ' . $scale . ' decimals.';

            return null;
        }
        $units = self::scaled($text, $scale);

        return $scale === 0 ? (string) $units : intdiv($units, 10 ** $scale) . '.' . str_pad((string) ($units % 10 ** $scale), $scale, '0', STR_PAD_LEFT);
    }

    /** "12.5" at scale 2 -> 1250 (non-negative decimals only). */
    private static function scaled(string $text, int $scale): int
    {
        [$int, $frac] = array_pad(explode('.', $text, 2), 2, '');

        return (int) $int * 10 ** $scale + (int) str_pad(substr($frac, 0, $scale), $scale, '0');
    }

    private static function flag($value): int
    {
        return in_array($value, [true, 1, '1', 'true', 'yes'], true) ? 1 : 0;
    }

    // ------------------------------------------------------------------ money

    private static function paise($value): ?int
    {
        $text = is_string($value) ? trim($value) : (is_int($value) ? (string) $value : (is_float($value) ? sprintf('%.2f', $value) : ''));
        if (!preg_match('/^(\d{1,15})(?:\.(\d{1,2}))?$/', $text, $m)) {
            return null;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    /** Paise from a DECIMAL column or a legacy text amount (bad text counts as 0). */
    private static function dbPaise($value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        $text = trim((string) $value);
        $negative = str_starts_with($text, '-');
        $amount = self::paise(ltrim($text, '-'));
        if ($amount === null && is_numeric($text)) {
            $amount = (int) round(abs((float) $text) * 100);
        }

        return $negative ? -($amount ?? 0) : ($amount ?? 0);
    }

    private static function rupees(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $paise = abs($paise);

        return $sign . intdiv($paise, 100) . '.' . str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Legacy basic_pay text: whole rupees without decimals, else 2 decimals. */
    private static function legacyAmount(int $paise): string
    {
        return $paise % 100 === 0 ? (string) intdiv($paise, 100) : self::rupees($paise);
    }

    /** Percent (DECIMAL text) of an amount, rounded to the paisa. */
    private static function percentOf(int $paise, string $percent): int
    {
        return (int) round($paise * (float) $percent / 100);
    }

    // ------------------------------------------------------------------ dates

    private static function addMonths(string $date, int $months): string
    {
        return (new DateTimeImmutable($date))->modify(($months >= 0 ? '+' : '') . $months . ' months')->format('Y-m-d');
    }

    private static function addDays(string $date, int $days): string
    {
        return (new DateTimeImmutable($date))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    private static function addYearsExact(string $date, int $years): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        $y += $years;
        $last = (int) date('t', mktime(0, 0, 0, $m, 1, $y));

        return sprintf('%04d-%02d-%02d', $y, $m, min($d, $last));
    }

    private static function daysBetween(string $from, string $to): int
    {
        return (int) round((strtotime($to . ' 00:00:00 UTC') - strtotime($from . ' 00:00:00 UTC')) / 86400);
    }

    /** Whole years (fractional, 1 decimal) between two dates. */
    private static function yearsBetween(string $from, string $to): float
    {
        return $to <= $from ? 0.0 : self::daysBetween($from, $to) / 365.25;
    }

    /**
     * First increment date after an appointment, promotion or upgrade on $base (U11-Q5).
     * cpc7: 2 Jan - 1 Jul -> next 1 January; 2 Jul - 1 Jan -> next 1 July. single: the set date, at least the qualifying months later.
     */
    private function firstIncrementDate(array $settings, string $base): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $base));
        $md = sprintf('%02d-%02d', $m, $d);
        if ($settings['increment_rule'] === 'cpc7') {
            if ($md === '01-01') {
                return sprintf('%04d-07-01', $y);
            }

            return $md <= '07-01' ? sprintf('%04d-01-01', $y + 1) : sprintf('%04d-07-01', $y + 1);
        }
        $candidate = sprintf('%04d-%s', $y, $settings['single_increment_md']);
        $min = self::addMonths($base, (int) $settings['min_qualifying_months']);
        while ($candidate <= $base || $candidate < $min) {
            $y++;
            $candidate = sprintf('%04d-%s', $y, $settings['single_increment_md']);
        }

        return $candidate;
    }

    /** Last day of the month in which the person reaches the age; born on the 1st -> last day of the month before. */
    private static function retirementDate(?string $dob, int $age): ?string
    {
        if ($dob === null || $dob === '' || str_starts_with($dob, '0000') || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
            return null;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $dob));
        $y += $age;
        if ($d === 1) {
            $m--;
            if ($m === 0) {
                $m = 12;
                $y--;
            }
        }

        return sprintf('%04d-%02d-%02d', $y, $m, (int) date('t', mktime(0, 0, 0, $m, 1, $y)));
    }

    // ------------------------------------------------------------- pay matrix

    private static function payscaleText(?string $levelCode, ?int $cellNo): ?string
    {
        if ($levelCode === null) {
            return null;
        }

        return 'Level ' . $levelCode . ($cellNo !== null ? ' · Cell ' . $cellNo : '');
    }

    private function levelRow(int $branchId, ?int $levelId): ?array
    {
        return $levelId === null ? null : $this->model->row(UniversityFacultyModel::LEVELS, ['id' => $levelId, 'fk_branchID' => $branchId]);
    }

    /** The cell above $cellId in its level, or null at the last cell. */
    private function nextCell(int $cellId, int $steps = 1): ?array
    {
        $c = $this->model->cell($cellId);

        return $c === null ? null : $this->model->cellByNo((int) $c['level_id'], (int) $c['cell_no'] + $steps);
    }

    /** First cell of a level whose amount is not lower than $paise (the last cell when all are lower: null). */
    private function cellAtLeast(int $levelId, int $paise): ?array
    {
        foreach ($this->model->cellsOf([$levelId])[$levelId] ?? [] as $c) {
            if (self::dbPaise($c['amount']) >= $paise) {
                return $c;
            }
        }

        return null;
    }

    // ------------------------------------------------------------ service book

    /** Appends a service book entry (the table is append-only). */
    private function addEvent(array $actor, array $profile, string $kind, string $date, array $fields = []): int
    {
        return $this->model->insert(UniversityFacultyModel::EVENTS, ['fk_branchID' => $actor['branch_id'], 'staff_id' => (int) $profile['staff_id'], 'event_kind' => $kind,
            'effective_date' => $date, 'created_by' => (int) $actor['id']] + $fields);
    }

    /**
     * Applies an approved pay change whose date has come (caller holds the settings lock). Returns null when applied, else why not.
     * Writes the profile, staff_payroll.basic_pay, staff.payscale, staff.designation and a service book entry (U11-Q3).
     */
    private function applyChange(array $actor, int $changeId): ?string
    {
        $c = $this->model->row(UniversityFacultyModel::PAY_CHANGES, ['id' => $changeId, 'fk_branchID' => $actor['branch_id']], true);
        if ($c === null || $c['status'] !== 'approved') {
            return 'not approved';
        }
        if ($c['effective_date'] > ($this->today)()) {
            return 'not due';
        }
        $p = $this->model->profile($actor['branch_id'], (int) $c['staff_id'], true);
        if ($p === null || $p['status'] !== 'active') {
            return 'profile not active';
        }
        if (self::dbPaise($p['basic_pay']) !== self::dbPaise($c['from_basic']) || (int) $p['cell_id'] !== (int) $c['from_cell_id']) {
            return 'pay changed since the change was made';
        }
        $staff = $this->model->staff($actor['branch_id'], (int) $c['staff_id'], true);
        $fromDesignation = $staff !== null && ctype_digit((string) $staff['designation']) && (int) $staff['designation'] > 0 ? (int) $staff['designation'] : null;
        $toLevel = $this->levelRow($actor['branch_id'], $c['to_level_id'] === null ? null : (int) $c['to_level_id']);
        $toCell = $c['to_cell_id'] === null ? null : $this->model->cell((int) $c['to_cell_id']);
        $fromCell = $c['from_cell_id'] === null ? null : $this->model->cell((int) $c['from_cell_id']);
        $levelChanged = (int) $c['to_level_id'] !== (int) $p['level_id'];
        $update = ['level_id' => $c['to_level_id'], 'cell_id' => $c['to_cell_id'], 'basic_pay' => $c['to_basic'], 'updated_by' => (int) $actor['id']];
        if ($levelChanged) {
            $update['level_since'] = $c['effective_date'];
        }
        if ($c['to_stage'] !== null) {
            $update['academic_stage'] = (int) $c['to_stage'];
        }
        if ($c['next_increment_date'] !== null) {
            $update['next_increment_date'] = $c['next_increment_date'];
        }
        $this->model->update(UniversityFacultyModel::PROFILES, ['staff_id' => (int) $p['staff_id']], $update);
        $toDesignation = $c['to_designation_id'] !== null && (int) $c['to_designation_id'] !== $fromDesignation ? (int) $c['to_designation_id'] : null;
        $this->model->writeLegacyPay((int) $p['staff_id'], self::legacyAmount(self::dbPaise($c['to_basic'])),
            self::payscaleText($toLevel['code'] ?? null, $toCell === null ? null : (int) $toCell['cell_no']), $toDesignation);
        $this->addEvent($actor, $p, self::EVENT_OF_CHANGE[$c['change_kind']], $c['effective_date'], [
            'order_no' => $c['order_no'], 'order_date' => $c['order_date'],
            'from_level_id' => $c['from_level_id'], 'from_cell_no' => $fromCell['cell_no'] ?? null, 'from_basic' => $c['from_basic'],
            'to_level_id' => $c['to_level_id'], 'to_cell_no' => $toCell['cell_no'] ?? null, 'to_basic' => $c['to_basic'],
            'from_designation_id' => $toDesignation !== null ? $fromDesignation : null, 'to_designation_id' => $toDesignation,
            'detail' => $c['reason'], 'pay_change_id' => $changeId, 'cas_application_id' => $c['cas_application_id']]);
        $this->model->update(UniversityFacultyModel::PAY_CHANGES, ['id' => $changeId], ['status' => 'applied', 'applied_at' => ($this->now)(), 'applied_by' => (int) $actor['id']]);
        $this->log($actor, 'UPDATE', $changeId, ['basic_pay' => $p['basic_pay']], ['basic_pay' => $c['to_basic'], 'kind' => $c['change_kind']], 'Pay change applied');

        return null;
    }

    /** Applies every approved change due today, oldest first (caller holds the settings lock). @return array{applied:int, skipped:list<array>} */
    private function applyDueChanges(array $actor): array
    {
        $applied = 0;
        $skipped = [];
        foreach ($this->model->dueChangeIds($actor['branch_id'], ($this->today)()) as $id) {
            $why = $this->applyChange($actor, $id);
            if ($why === null) {
                $applied++;
            } else {
                $skipped[] = ['pay_change_id' => $id, 'reason' => $why];
            }
        }

        return ['applied' => $applied, 'skipped' => $skipped];
    }

    // ---------------------------------------------------------------- research

    /** Research items (auto source research_outputs) of the active teaching proforma, in order. */
    private function researchItems(int $branchId): array
    {
        $form = $this->model->row(UniversityFacultyModel::FORMS, ['fk_branchID' => $branchId, 'cadre' => 'teaching', 'status' => 'active']);

        return $form === null ? [] : array_values(array_filter($this->model->rows(UniversityFacultyModel::ITEMS, ['form_id' => (int) $form['id']], 'sort_order ASC, id ASC'),
            static fn ($i) => $i['auto_source'] === 'research_outputs'));
    }

    /**
     * Research points (hundredths) of a person's verified outputs published in [from, to], scored by the first matching item.
     * Joint work (UGC 2018): one author 100%; two authors 70% each; more than two: 70% for the first / corresponding author, the other 30% shared by the rest.
     *
     * @return array{total:int, by_item:array<string,int>, outputs:list<array>}
     */
    private function researchScore(int $branchId, int $staffId, string $from, string $to, ?array $items = null): array
    {
        $items ??= $this->researchItems($branchId);
        $outputs = $this->model->outputs($branchId, ['staff_id' => $staffId, 'status' => 'verified', 'from' => $from, 'to' => $to]);
        $authors = $this->model->authorsOf(array_map(static fn ($o) => (int) $o['id'], $outputs));
        $byItem = [];
        $list = [];
        foreach ($outputs as $o) {
            $item = null;
            foreach ($items as $i) {
                $kinds = array_filter(array_map('trim', explode(',', (string) $i['output_kinds'])));
                $levels = array_filter(array_map('trim', explode(',', (string) $i['output_levels'])));
                if (in_array($o['output_kind'], $kinds, true) && ($levels === [] || in_array((string) $o['output_level'], $levels, true))) {
                    $item = $i;
                    break;
                }
            }
            $share = self::authorShare($o['output_kind'], $authors[(int) $o['id']] ?? [], $staffId);
            $points = $item === null || $item['unit_points'] === null ? 0 : intdiv(self::scaled((string) $item['unit_points'], 2) * $share + 5000, 10000);
            if ($item !== null) {
                $byItem[$item['code']] = ($byItem[$item['code']] ?? 0) + $points;
            }
            $list[] = ['id' => (int) $o['id'], 'output_kind' => $o['output_kind'], 'title' => $o['title'], 'published_on' => $o['published_on'], 'output_level' => $o['output_level'],
                'item_code' => $item['code'] ?? null, 'share_percent' => self::hundredths($share), 'points' => self::hundredths($points)];
        }
        $total = 0;
        foreach ($items as $i) {
            if (isset($byItem[$i['code']]) && $i['max_points'] !== null) {
                $byItem[$i['code']] = min($byItem[$i['code']], self::scaled((string) $i['max_points'], 2));
            }
            $total += $byItem[$i['code']] ?? 0;
        }

        return ['total' => $total, 'by_item' => $byItem, 'outputs' => $list];
    }

    /** Share of an output's points that counts for the staff member, in hundredths of a percent (10000 = 100%). */
    private static function authorShare(string $kind, array $authors, int $staffId): int
    {
        if (!in_array($kind, ['journal_paper', 'book', 'chapter', 'edited_book', 'conference_paper', 'patent', 'e_content'], true) || count($authors) <= 1) {
            return 10000;
        }
        if (count($authors) === 2) {
            return 7000;
        }
        $principal = static fn ($a) => (int) $a['author_order'] === 1 || in_array($a['author_role'], ['sole', 'first', 'corresponding'], true);
        $mine = null;
        $others = 0;
        foreach ($authors as $a) {
            if ((int) $a['staff_id'] === $staffId) {
                $mine = $a;
            }
            if (!$principal($a)) {
                $others++;
            }
        }
        if ($mine === null) {
            return 0;
        }

        return $principal($mine) ? 7000 : ($others > 0 ? intdiv(3000, $others) : 0);
    }

    private static function hundredths(int $units): string
    {
        return intdiv($units, 100) . '.' . str_pad((string) ($units % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function personName(array $row): string
    {
        return trim(($row['name'] ?? '') . ' ' . ($row['surname'] ?? ''));
    }
}
