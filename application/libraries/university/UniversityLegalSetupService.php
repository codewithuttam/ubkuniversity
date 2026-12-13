<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityLegalSupport.php';

/**
 * U13a setup (U13-Q3, Q6): the legal settings (internal number pattern,
 * cause-list days, competent authority positions), the court list and the
 * advocate panel. The legal office keeps all three; any staff login reads the
 * options (lists for forms).
 */
class UniversityLegalSetupService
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

    private function presentCourt(array $c): array
    {
        return ['id' => (int) $c['id'], 'name' => $c['name'], 'bench' => $c['bench'] === '' ? null : $c['bench'], 'label' => self::courtLabel($c), 'level' => $c['level'],
            'place' => $c['place'], 'is_active' => (int) $c['is_active'] === 1, 'case_count' => (int) ($c['case_count'] ?? 0)];
    }

    private function presentAdvocate(array $a): array
    {
        $today = ($this->today)();

        return ['id' => (int) $a['id'], 'name' => $a['name'], 'enrolment_no' => $a['enrolment_no'], 'phone' => $a['phone'], 'email' => $a['email'], 'address' => $a['address'],
            'courts' => $a['courts'], 'vendor_id' => self::intOrNull($a['vendor_id']), 'vendor_name' => $a['vendor_name'], 'panel_from' => $a['panel_from'],
            'panel_to' => $a['panel_to'], 'on_panel' => (int) $a['is_active'] === 1 && ($a['panel_from'] === null || $a['panel_from'] <= $today) && ($a['panel_to'] === null || $a['panel_to'] >= $today),
            'is_active' => (int) $a['is_active'] === 1, 'open_engagements' => (int) $a['open_engagements']];
    }

    private function presentSettings(array $s): array
    {
        return ['number_pattern' => $s['number_pattern'], 'next_number' => self::formatNumber((string) $s['number_pattern'], '', null, null, substr(($this->today)(), 0, 4),
            (int) $s['seq_year'] === (int) substr(($this->today)(), 0, 4) ? (int) $s['seq_no'] + 1 : 1), 'cause_list_days' => (int) $s['cause_list_days'],
            'competent_position_code' => $s['competent_position_code'], 'alternate_position_code' => $s['alternate_position_code']];
    }

    /** Lists and choices for the legal screens — any staff login. */
    public function options(array $actor): array
    {
        $this->assertLegalReady($actor);
        $b = $actor['branch_id'];

        return ['levels' => self::LEVELS, 'university_roles' => self::ROLES_IN_CASE, 'subjects' => self::SUBJECTS, 'statuses' => self::CASE_STATUSES_L, 'results' => self::RESULTS,
            'relations' => self::RELATIONS, 'sides' => self::SIDES, 'party_kinds' => self::PARTY_KINDS, 'link_kinds' => self::LINK_KINDS, 'stages' => self::STAGES,
            'hearing_outcomes' => self::OUTCOMES_H, 'order_kinds' => self::ORDER_KINDS, 'task_kinds' => self::TASK_KINDS, 'engagement_roles' => self::ENGAGEMENT_ROLES,
            'fee_kinds' => self::FEE_KINDS, 'file_kinds' => self::FILE_KINDS,
            'courts' => array_map([$this, 'presentCourt'], $this->model->courts($b, ['active' => 1])),
            'advocates' => array_map([$this, 'presentAdvocate'], $this->model->advocates($b, ['active' => 1])),
            'settings' => $this->presentSettings($this->settingsOf($b)), 'is_legal_office' => $this->isLegalOffice($actor)];
    }

    public function settings(array $actor): array
    {
        $this->assertLegalReady($actor);
        $this->assertLegalOffice($actor);

        return $this->presentSettings($this->settingsOf($actor['branch_id']));
    }

    /** {number_pattern?, cause_list_days?, competent_position_code?, alternate_position_code?} — legal office. */
    public function saveSettings(array $actor, array $input): array
    {
        $this->assertLegalReady($actor);
        $this->assertLegalOffice($actor);
        $b = $actor['branch_id'];
        $cur = $this->settingsOf($b);
        $errors = [];
        $pattern = array_key_exists('number_pattern', $input) ? $this->text($input['number_pattern'], 60, 'number_pattern', $errors, true, 'Number pattern') : (string) $cur['number_pattern'];
        if ($pattern !== null && !isset($errors['number_pattern']) && ($e = self::legalPatternError($pattern)) !== null) {
            $errors['number_pattern'] = $e;
        }
        $days = $this->intIn($input['cause_list_days'] ?? null, 1, 60, 'cause_list_days', $errors, 'Cause-list days', (int) $cur['cause_list_days']);
        $codes = [];
        foreach (['competent_position_code' => 'Competent authority position', 'alternate_position_code' => 'Alternate position'] as $k => $label) {
            $codes[$k] = array_key_exists($k, $input) ? $this->text($input[$k], 30, $k, $errors, true, $label) : (string) $cur[$k];
            if ($codes[$k] !== null && !isset($errors[$k]) && $this->model->position($codes[$k]) === null) {
                $errors[$k] = $label . ': unknown position.';
            }
        }
        if (!isset($errors['competent_position_code']) && !isset($errors['alternate_position_code']) && $codes['competent_position_code'] === $codes['alternate_position_code']) {
            $errors['alternate_position_code'] = 'The alternate position must differ from the competent authority position.';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $b, $pattern, $days, $codes) {
            $this->model->lockLegalSettings($b);
            $this->model->update(UniversityLegalModel::L_SETTINGS, ['fk_branchID' => $b], ['number_pattern' => $pattern, 'cause_list_days' => $days,
                'competent_position_code' => $codes['competent_position_code'], 'alternate_position_code' => $codes['alternate_position_code'], 'updated_by' => (int) $actor['id']]);

            return true;
        });
        $this->legalSettingsCache = null;
        $this->log($actor, 'UPDATE', $b, [], ['number_pattern' => $pattern, 'cause_list_days' => $days] + $codes, 'Legal settings saved');

        return $this->settings($actor);
    }

    // ------------------------------------------------------------------ courts

    /** (?active, ?level) — any staff login. */
    public function courts(array $actor, array $f): array
    {
        $this->assertLegalReady($actor);
        $filters = [];
        if (isset($f['active']) && $f['active'] !== '') {
            $filters['active'] = self::flag($f['active']);
        }
        if (!empty($f['level'])) {
            $errors = [];
            $filters['level'] = $this->choice($f['level'], self::LEVELS, 'level', $errors, null, 'Level');
            if ($errors !== []) {
                throw UniversityException::validation($errors);
            }
        }

        return array_map([$this, 'presentCourt'], $this->model->courts($actor['branch_id'], $filters));
    }

    /** {name, level, bench?, place?, is_active?} — legal office; with $id updates. */
    public function saveCourt(array $actor, array $input, ?int $id = null): array
    {
        $this->assertLegalReady($actor);
        $this->assertLegalOffice($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $name = $this->text($input['name'] ?? null, 200, 'name', $errors, true, 'Court name');
        $level = $this->choice($input['level'] ?? null, self::LEVELS, 'level', $errors, null, 'Level');
        $bench = $this->text($input['bench'] ?? null, 100, 'bench', $errors, false, 'Bench') ?? '';
        $place = $this->text($input['place'] ?? null, 100, 'place', $errors, false, 'Place');
        $active = array_key_exists('is_active', $input) ? self::flag($input['is_active']) : 1;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $id, $name, $level, $bench, $place, $active) {
            $this->model->lockLegalSettings($b);
            $dup = $this->model->row(UniversityLegalModel::COURTS, ['fk_branchID' => $b, 'name' => $name, 'bench' => $bench]);
            if ($dup !== null && (int) $dup['id'] !== (int) $id) {
                throw UniversityException::validation(['name' => 'This court and bench is already in the list.']);
            }
            $row = ['name' => $name, 'level' => $level, 'bench' => $bench, 'place' => $place, 'is_active' => $active];
            if ($id === null) {
                return $this->model->insert(UniversityLegalModel::COURTS, $row + ['fk_branchID' => $b, 'created_by' => (int) $actor['id']]);
            }
            if ($this->model->court($b, $id) === null) {
                throw UniversityException::notFound('Court not found.');
            }
            $this->model->update(UniversityLegalModel::COURTS, ['id' => $id], $row);

            return $id;
        });
        $this->log($actor, 'UPDATE', $id, [], ['name' => $name, 'bench' => $bench, 'level' => $level], 'Court saved');

        return $this->presentCourt($this->model->court($b, $id));
    }

    // ------------------------------------------------------------------ advocates

    /** (?active, ?q) — legal office. */
    public function advocates(array $actor, array $f): array
    {
        $this->assertLegalReady($actor);
        $this->assertLegalOffice($actor);
        $filters = [];
        if (isset($f['active']) && $f['active'] !== '') {
            $filters['active'] = self::flag($f['active']);
        }
        if (isset($f['q']) && is_string($f['q'])) {
            $filters['q'] = mb_substr(trim($f['q']), 0, 60);
        }

        return array_map([$this, 'presentAdvocate'], $this->model->advocates($actor['branch_id'], $filters));
    }

    /** {name, enrolment_no, phone?, email?, address?, courts?, vendor_id?, panel_from?, panel_to?, is_active?} — legal office; with $id updates. */
    public function saveAdvocate(array $actor, array $input, ?int $id = null): array
    {
        $this->assertLegalReady($actor);
        $this->assertLegalOffice($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $name = $this->text($input['name'] ?? null, 150, 'name', $errors, true, 'Name');
        $enrol = $this->text($input['enrolment_no'] ?? null, 40, 'enrolment_no', $errors, true, 'Bar Council enrolment number');
        if ($enrol !== null && !preg_match('/^[A-Za-z0-9\/\-. ]{3,40}$/', $enrol)) {
            $errors['enrolment_no'] = 'Enrolment number: letters, digits, "/", "-", "." and spaces only.';
        }
        $phone = $this->text($input['phone'] ?? null, 20, 'phone', $errors, false, 'Phone');
        if ($phone !== null && !preg_match('/^[0-9+\- ]{6,20}$/', $phone)) {
            $errors['phone'] = 'Phone: digits, "+", "-" and spaces only.';
        }
        $email = $this->text($input['email'] ?? null, 150, 'email', $errors, false, 'Email');
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Enter a valid email address.';
        }
        $address = $this->text($input['address'] ?? null, 500, 'address', $errors, false, 'Address');
        $courts = $this->text($input['courts'] ?? null, 500, 'courts', $errors, false, 'Courts');
        $vendorId = null;
        if (($input['vendor_id'] ?? null) !== null && ($input['vendor_id'] ?? '') !== '') {
            $vendorId = self::id($input['vendor_id']);
            if ($vendorId === null || $this->model->vendorRow($b, $vendorId) === null) {
                $errors['vendor_id'] = 'Choose a vendor of this institution.';
            }
        }
        $from = $this->date($input['panel_from'] ?? null, 'panel_from', $errors, false, 'Panel from');
        $to = $this->date($input['panel_to'] ?? null, 'panel_to', $errors, false, 'Panel to');
        if ($from !== null && $to !== null && $to < $from) {
            $errors['panel_to'] = 'Panel to cannot be before panel from.';
        }
        $active = array_key_exists('is_active', $input) ? self::flag($input['is_active']) : 1;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $id = $this->model->transaction(function () use ($actor, $b, $id, $name, $enrol, $phone, $email, $address, $courts, $vendorId, $from, $to, $active) {
            $this->model->lockLegalSettings($b);
            $dup = $this->model->row(UniversityLegalModel::ADVOCATES, ['fk_branchID' => $b, 'enrolment_no' => $enrol]);
            if ($dup !== null && (int) $dup['id'] !== (int) $id) {
                throw UniversityException::validation(['enrolment_no' => 'An advocate with this enrolment number is already on the panel.']);
            }
            $row = ['name' => $name, 'enrolment_no' => $enrol, 'phone' => $phone, 'email' => $email, 'address' => $address, 'courts' => $courts, 'vendor_id' => $vendorId,
                'panel_from' => $from, 'panel_to' => $to, 'is_active' => $active];
            if ($id === null) {
                return $this->model->insert(UniversityLegalModel::ADVOCATES, $row + ['fk_branchID' => $b, 'created_by' => (int) $actor['id']]);
            }
            if ($this->model->advocate($b, $id) === null) {
                throw UniversityException::notFound('Advocate not found.');
            }
            $this->model->update(UniversityLegalModel::ADVOCATES, ['id' => $id], $row);

            return $id;
        });
        $this->log($actor, 'UPDATE', $id, [], ['name' => $name, 'enrolment_no' => $enrol, 'vendor_id' => $vendorId], 'Advocate saved');

        return $this->presentAdvocate($this->model->advocate($b, $id));
    }
}
