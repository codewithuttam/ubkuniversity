<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityAwardSupport.php';

/**
 * U6 setup (U6-Q1, Q3, Q5, Q6, Q7): settings (university text, signatories,
 * degree print mode and stationery positions, fees and U7 fee types, guest
 * limit, NAD columns), the live switch behind the setup check, no-dues
 * sections, document number series, and the logo / seal / signature images
 * (secure/uniawd/). Exam office writes; the offices read.
 */
class UniversityAwardSetupService
{
    use UniversityAwardSupport;

    public const FEE_KINDS = ['transcript', 'migration', 'duplicate', 'correction', 'absentia_degree'];
    private const FEETYPE_COLUMN = ['transcript' => 'feetype_transcript_id', 'migration' => 'feetype_migration_id', 'duplicate' => 'feetype_duplicate_id',
        'correction' => 'feetype_correction_id', 'absentia_degree' => 'feetype_absentia_id'];
    private const FEE_COLUMN = ['transcript' => 'fee_transcript', 'migration' => 'fee_migration', 'duplicate' => 'fee_duplicate', 'correction' => 'fee_correction',
        'absentia_degree' => 'fee_absentia_degree'];
    public const STATIONERY_FIELDS = ['serial_no', 'name', 'award_name', 'specialization', 'division', 'cgpa', 'month_year', 'convocation', 'enrolment_no', 'qr'];
    public const NAD_FIELDS = ['enrolment_no', 'abc_id', 'apaar_id', 'name', 'father_name', 'mother_name', 'gender', 'dob', 'programme_name', 'programme_code', 'award_name',
        'award_level', 'specialization', 'cgpa', 'percentage', 'division', 'completed_on', 'awarded_on', 'notification_no', 'serial_no'];

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private $today;
    private $now;
    private ?string $fileRoot;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null, ?string $fileRoot = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->fileRoot = $fileRoot;
        $this->auditModule = 'UniversityAwards';
    }

    // ---------------------------------------------------------------- settings

    public function settings(array $actor): array
    {
        $this->assertAwdReady($actor);
        $this->assertOffice($actor);

        return $this->presentSettings($actor['branch_id']);
    }

    private function presentSettings(int $branchId): array
    {
        $s = $this->awdSettings($branchId);
        $fees = [];
        foreach (self::FEE_KINDS as $k) {
            $fees[$k] = ['amount' => $s[self::FEE_COLUMN[$k]], 'feetype_id' => self::intOrNull($s[self::FEETYPE_COLUMN[$k]])];
        }
        $header = $this->model->branchHeader($branchId);

        return ['is_live' => (int) $s['is_live'] === 1, 'university_name' => $s['university_name'], 'printed_name' => $s['university_name'] ?? $header['name'],
            'address_line' => $s['address_line'], 'tagline' => $s['tagline'], 'has_logo' => $s['logo_file'] !== null, 'has_seal' => $s['seal_file'] !== null,
            'signatories' => $s['signatories'] === null ? (object) [] : self::withoutFiles(json_decode((string) $s['signatories'], true)),
            'degree_print_mode' => $s['degree_print_mode'], 'stationery_layout' => $s['stationery_layout'] === null ? null : json_decode((string) $s['stationery_layout'], true),
            'name_confirmation' => (int) $s['name_confirmation'] === 1, 'fees' => $fees, 'feetype_convocation_id' => self::intOrNull($s['feetype_convocation_id']),
            'guest_limit' => (int) $s['guest_limit'], 'nad_columns' => $s['nad_columns'] === null ? null : json_decode((string) $s['nad_columns'], true),
            'prefixes' => ['list' => $s['list_prefix'], 'notification' => $s['notification_prefix'], 'request' => $s['request_prefix'], 'nad' => $s['nad_prefix']],
            'live_by' => self::intOrNull($s['live_by']), 'live_at' => $s['live_at']];
    }

    /** Signatories as shown: the stored image path is replaced by a has_signature flag. */
    private static function withoutFiles(?array $signatories): array
    {
        $out = [];
        foreach ((array) $signatories as $kind => $people) {
            $out[$kind] = array_map(static fn ($p) => ['name' => $p['name'], 'designation' => $p['designation'], 'has_signature' => !empty($p['signature_file'])], (array) $people);
        }

        return $out;
    }

    /**
     * {university_name?, address_line?, tagline?, signatories?: {kind: [{name, designation}]}, degree_print_mode?, stationery_layout?, name_confirmation?,
     *  fees?: {kind: {amount, feetype_id}}, feetype_convocation_id?, guest_limit?, nad_columns?, prefixes?: {list, notification, request, nad}, is_live?} — exam office.
     */
    public function saveSettings(array $actor, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $row = [];
        foreach (['university_name' => 200, 'address_line' => 300, 'tagline' => 300] as $k => $max) {
            if (array_key_exists($k, $input)) {
                $row[$k] = $this->text($input[$k], $max, $k, $errors, false, ucfirst(str_replace('_', ' ', $k)));
            }
        }
        $current = $this->awdSettings($b);
        if (array_key_exists('signatories', $input)) {
            $row['signatories'] = json_encode($this->signatoriesIn($input['signatories'], $current, $errors), JSON_UNESCAPED_UNICODE);
        }
        if (array_key_exists('degree_print_mode', $input)) {
            $row['degree_print_mode'] = $this->choice($input['degree_print_mode'], ['full', 'stationery'], 'degree_print_mode', $errors, 'full', 'Degree print mode');
        }
        if (array_key_exists('stationery_layout', $input)) {
            $row['stationery_layout'] = $input['stationery_layout'] === null ? null : json_encode($this->layoutIn($input['stationery_layout'], $errors));
        }
        if (array_key_exists('name_confirmation', $input)) {
            $row['name_confirmation'] = self::flag($input['name_confirmation']);
        }
        if (array_key_exists('fees', $input)) {
            if (!is_array($input['fees'])) {
                $errors['fees'] = 'Send {kind: {amount, feetype_id}}.';
            } else {
                foreach ($input['fees'] as $kind => $f) {
                    if (!in_array($kind, self::FEE_KINDS, true) || !is_array($f)) {
                        $errors['fees'] = 'Fee kinds: ' . implode(', ', self::FEE_KINDS) . '.';
                        continue;
                    }
                    $amount = $this->amountIn($f['amount'] ?? '0', 'fees.' . $kind . '.amount', $errors, 'Amount');
                    $type = $this->feetypeIn($b, $f['feetype_id'] ?? null, 'fees.' . $kind . '.feetype_id', $errors);
                    if ($amount !== null && $amount > 0 && $type === null && !isset($errors['fees.' . $kind . '.feetype_id'])) {
                        $errors['fees.' . $kind . '.feetype_id'] = 'A fee needs its U7 fee type.';
                    }
                    $row[self::FEE_COLUMN[$kind]] = $amount === null ? null : self::rupees($amount);
                    $row[self::FEETYPE_COLUMN[$kind]] = $type;
                }
            }
        }
        if (array_key_exists('feetype_convocation_id', $input)) {
            $row['feetype_convocation_id'] = $this->feetypeIn($b, $input['feetype_convocation_id'], 'feetype_convocation_id', $errors);
        }
        if (array_key_exists('guest_limit', $input)) {
            $row['guest_limit'] = $this->intIn($input['guest_limit'], 0, 10, 'guest_limit', $errors, 'Guest limit');
        }
        if (array_key_exists('nad_columns', $input)) {
            $row['nad_columns'] = $input['nad_columns'] === null ? null : json_encode($this->nadColumnsIn($input['nad_columns'], $errors), JSON_UNESCAPED_UNICODE);
        }
        if (array_key_exists('prefixes', $input)) {
            foreach ((array) $input['prefixes'] as $k => $v) {
                if (!in_array($k, ['list', 'notification', 'request', 'nad'], true) || !is_string($v) || !preg_match('/^[A-Z][A-Z0-9-]{0,9}$/', $v)) {
                    $errors['prefixes'] = 'Prefixes list, notification, request, nad: 1 to 10 capital letters, digits or -.';
                    continue;
                }
                $row[$k . '_prefix'] = $v;
            }
        }
        $live = array_key_exists('is_live', $input) ? self::flag($input['is_live']) : null;
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $b, $row, $live) {
            $old = $this->model->lockAwdSettings($b);
            if ($row !== []) {
                $this->model->update(UniversityAwardModel::AWD_SETTINGS, ['fk_branchID' => $b], $row + ['updated_by' => (int) $actor['id']]);
            }
            if ($live === 1 && (int) $old['is_live'] !== 1) {
                $check = $this->setupCheck($actor);
                if (!$check['ready']) {
                    throw new UniversityException(409, 'Finish the setup first: ' . implode(' ', array_column(array_filter($check['items'], static fn ($i) => $i['required'] && !$i['ok']), 'message')),
                        'SETUP_INCOMPLETE', ['items' => $check['items']]);
                }
                $this->model->update(UniversityAwardModel::AWD_SETTINGS, ['fk_branchID' => $b], ['is_live' => 1, 'live_by' => (int) $actor['id'], 'live_at' => ($this->now)()]);
            } elseif ($live === 0 && (int) $old['is_live'] === 1) {
                $this->model->update(UniversityAwardModel::AWD_SETTINGS, ['fk_branchID' => $b], ['is_live' => 0]);
            }
        });
        $this->log($actor, 'UPDATE', $b, [], $row + ($live === null ? [] : ['is_live' => $live]), 'Degree and convocation settings saved');

        return $this->presentSettings($b);
    }

    private function amountIn($value, string $field, array &$errors, string $label): ?int
    {
        $p = self::paise($value);
        if ($p === null || $p > 9999999999) {
            $errors[$field] = $label . ': 0 or more, with up to 2 decimals.';

            return null;
        }

        return $p;
    }

    private function feetypeIn(int $branchId, $value, string $field, array &$errors): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $id = self::id($value);
        if ($id === null || $this->model->feetype($branchId, $id) === null) {
            $errors[$field] = 'Choose a fee type of this institution.';

            return null;
        }

        return $id;
    }

    /** Keeps the stored signature images of people whose name and designation are unchanged. */
    private function signatoriesIn($value, array $current, array &$errors): array
    {
        $old = $current['signatories'] === null ? [] : (array) json_decode((string) $current['signatories'], true);
        if (!is_array($value)) {
            $errors['signatories'] = 'Send {document kind: [{name, designation}]}.';

            return [];
        }
        $out = [];
        foreach ($value as $kind => $people) {
            if (!in_array($kind, self::DOC_KINDS, true) || !is_array($people) || !array_is_list($people) || count($people) > 4) {
                $errors['signatories'] = 'Kinds: ' . implode(', ', self::DOC_KINDS) . '; up to 4 people each.';
                continue;
            }
            foreach ($people as $i => $p) {
                $name = $this->text($p['name'] ?? null, 100, "signatories.$kind.$i.name", $errors, true, 'Name');
                $designation = $this->text($p['designation'] ?? null, 100, "signatories.$kind.$i.designation", $errors, true, 'Designation');
                $keep = null;
                foreach ((array) ($old[$kind] ?? []) as $o) {
                    if (($o['name'] ?? null) === $name && ($o['designation'] ?? null) === $designation) {
                        $keep = $o['signature_file'] ?? null;
                    }
                }
                $out[$kind][] = ['name' => $name, 'designation' => $designation, 'signature_file' => $keep];
            }
        }

        return $out;
    }

    private function layoutIn($value, array &$errors): array
    {
        $out = [];
        if (!is_array($value)) {
            $errors['stationery_layout'] = 'Send {field: {x_mm, y_mm, font_pt?, width_mm?}}.';

            return [];
        }
        foreach ($value as $field => $pos) {
            if (!in_array($field, self::STATIONERY_FIELDS, true) || !is_array($pos)) {
                $errors['stationery_layout'] = 'Fields: ' . implode(', ', self::STATIONERY_FIELDS) . '.';
                continue;
            }
            $x = $this->decimal($pos['x_mm'] ?? null, 1, '300', "stationery_layout.$field.x_mm", $errors, true, 'x (mm)');
            $y = $this->decimal($pos['y_mm'] ?? null, 1, '420', "stationery_layout.$field.y_mm", $errors, true, 'y (mm)');
            $font = $this->decimal($pos['font_pt'] ?? '12', 1, '72', "stationery_layout.$field.font_pt", $errors, true, 'Font size');
            $width = $this->decimal($pos['width_mm'] ?? null, 1, '300', "stationery_layout.$field.width_mm", $errors, false, 'Width (mm)');
            $out[$field] = ['x_mm' => $x, 'y_mm' => $y, 'font_pt' => $font, 'width_mm' => $width];
        }

        return $out;
    }

    private function nadColumnsIn($value, array &$errors): array
    {
        if (!is_array($value) || $value === [] || array_is_list($value)) {
            $errors['nad_columns'] = 'Send {CSV column: field}, fields: ' . implode(', ', self::NAD_FIELDS) . '.';

            return [];
        }
        foreach ($value as $col => $field) {
            if (!is_string($col) || !preg_match('/^[A-Za-z0-9_ ]{1,40}$/', $col) || !in_array($field, self::NAD_FIELDS, true)) {
                $errors['nad_columns'] = 'Columns: letters, digits, _ and spaces (up to 40); fields: ' . implode(', ', self::NAD_FIELDS) . '.';
            }
        }

        return $value;
    }

    /** Logo, seal or a signatory's signature image (PNG / JPEG). {target: logo|seal|signature, kind?, index?} — exam office. */
    public function uploadImage(array $actor, array $input, ?array $file): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $target = $this->choice($input['target'] ?? null, ['logo', 'seal', 'signature'], 'target', $errors, null, 'Target');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $upload = $this->readUpload($file);
        if ($upload['mime'] === 'application/pdf') {
            throw UniversityException::validation(['file' => 'Upload a PNG or JPEG image.']);
        }
        $this->model->transaction(function () use ($actor, $b, $input, $target, $upload) {
            $s = $this->model->lockAwdSettings($b);
            $path = $this->storeFile($b, 'settings', $upload['content'], $upload['mime'] === 'image/png' ? 'png' : 'jpg');
            if ($target !== 'signature') {
                $this->model->update(UniversityAwardModel::AWD_SETTINGS, ['fk_branchID' => $b], [$target . '_file' => $path, 'updated_by' => (int) $actor['id']]);

                return;
            }
            $signatories = $s['signatories'] === null ? [] : (array) json_decode((string) $s['signatories'], true);
            $kind = (string) ($input['kind'] ?? '');
            $index = filter_var($input['index'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 3]]);
            if ($index === false || !isset($signatories[$kind][$index])) {
                throw UniversityException::validation(['index' => 'Save the signatory first (signatories.' . $kind . '), then upload the signature with kind and index (0-based).']);
            }
            $signatories[$kind][$index]['signature_file'] = $path;
            $this->model->update(UniversityAwardModel::AWD_SETTINGS, ['fk_branchID' => $b], ['signatories' => json_encode($signatories, JSON_UNESCAPED_UNICODE), 'updated_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'UPDATE', $b, [], ['target' => $target, 'kind' => $input['kind'] ?? null], 'Degree image uploaded');

        return $this->presentSettings($b);
    }

    public function setupCheck(array $actor): array
    {
        $this->assertAwdReady($actor);
        $b = $actor['branch_id'];
        $items = [];
        $add = static function (string $code, bool $ok, bool $required, string $message) use (&$items): void {
            $items[] = ['code' => $code, 'ok' => $ok, 'required' => $required, 'message' => $message];
        };
        $add('org_units', $this->model->rootUnitId($b) !== null, true, 'Create the university org unit (approvals are routed by unit).');
        $programmes = $this->model->db->where('fk_branchID', $b)->where('status', 'active')->count_all_results('uni_programmes');
        $add('programmes', $programmes > 0, true, 'Create the programmes in U2 (degree_name is printed on the degree).');
        $sections = array_filter($this->model->sections($b, true), static fn ($s) => (int) $s['for_award'] === 1);
        $add('clearance_sections', $sections !== [], true, 'Add the no-dues sections for the award (clearance-sections).');
        $s = $this->awdSettings($b);
        $sign = $s['signatories'] === null ? [] : (array) json_decode((string) $s['signatories'], true);
        $add('signatories', !empty($sign['degree']) && !empty($sign['transcript']), true, 'Name the signatories of the degree and the transcript (award-settings signatories).');
        $add('stationery', $s['degree_print_mode'] !== 'stationery' || $s['stationery_layout'] !== null, true, 'Stationery printing needs the field positions (stationery_layout).');
        $add('coe', $this->model->positionHolders($b, 'coe') > 0, false, 'Assign the Controller of Examinations (M3 position coe).');
        $add('registrar', $this->model->positionHolders($b, 'registrar') > 0, false, 'Assign the Registrar (M3 position registrar) for convocations and migration certificates.');
        $add('logo', $s['logo_file'] !== null, false, 'Upload the university logo (award-settings/images, target logo).');
        $add('fees', self::dbPaise($s['fee_transcript']) > 0 || self::dbPaise($s['fee_migration']) > 0, false, 'Set the transcript and migration fees with their U7 fee types, if they are charged.');
        $add('convocation_fee_type', $s['feetype_convocation_id'] !== null, false, 'Set the U7 fee type of the convocation fee (feetype_convocation_id), if it is charged.');
        $chains = $this->model->chainsFor($b, self::DOC_TYPES);
        foreach (self::DOC_TYPES as $t) {
            $add('chain_' . $t, isset($chains[$t]), $t === 'uni_award_list', 'Approval chain ' . $t . (isset($chains[$t]) ? ' is active.' : ' is missing.'));
        }

        return ['ready' => array_filter($items, static fn ($i) => $i['required'] && !$i['ok']) === [], 'is_live' => $this->isAwdLive($b), 'items' => $items];
    }

    public function options(array $actor): array
    {
        $this->assertAwdReady($actor);

        return ['document_kinds' => self::DOC_KINDS, 'request_kinds' => self::FEE_KINDS, 'document_types' => self::DOC_TYPES, 'award_levels' => ['certificate', 'diploma', 'degree',
            'honours', 'honours_research', 'phd'], 'list_kinds' => ['degree', 'exit', 'phd', 'historic'], 'clearance_kinds' => ['fees', 'library', 'manual'],
            'clearance_purposes' => ['award', 'migration'], 'stationery_fields' => self::STATIONERY_FIELDS, 'nad_fields' => self::NAD_FIELDS, 'gown_sizes' => ['S', 'M', 'L', 'XL', 'XXL'],
            'eligibility_checks' => UniversityAwardService::CHECKS, 'overridable_checks' => UniversityAwardService::OVERRIDABLE];
    }

    // ---------------------------------------------------------------- clearance sections

    public function sections(array $actor): array
    {
        $this->assertAwdReady($actor);
        $this->assertStaffLogin($actor);

        return array_map([$this, 'presentSection'], $this->model->sections($actor['branch_id']));
    }

    private function presentSection(array $s): array
    {
        return ['id' => (int) $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'check_kind' => $s['check_kind'], 'for_award' => (int) $s['for_award'] === 1,
            'for_migration' => (int) $s['for_migration'] === 1, 'unit_mode' => $s['unit_mode'], 'org_unit_id' => self::intOrNull($s['org_unit_id']), 'unit_name' => $s['unit_name'] ?? null,
            'position_code' => $s['position_code'], 'position_name' => $s['position_name'] ?? null, 'is_active' => (int) $s['is_active'] === 1, 'sort_order' => (int) $s['sort_order']];
    }

    /** {id?, code, name, check_kind, for_award?, for_migration?, unit_mode?, org_unit_id?, position_code?, is_active?, sort_order?} — exam office. */
    public function saveSection(array $actor, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $b = $actor['branch_id'];
        $id = isset($input['id']) ? self::id($input['id']) : null;
        $old = $id === null ? null : $this->model->row(UniversityAwardModel::SECTIONS, ['id' => $id, 'fk_branchID' => $b]);
        if ($id !== null && $old === null) {
            throw UniversityException::notFound('Clearance section not found.');
        }
        $errors = [];
        $code = strtoupper((string) $this->text($input['code'] ?? $old['code'] ?? null, 20, 'code', $errors, true, 'Code'));
        if (!isset($errors['code']) && !preg_match('/^[A-Z0-9_-]{1,20}$/', $code)) {
            $errors['code'] = 'Code: capital letters, digits, _ and -.';
        }
        $name = $this->text($input['name'] ?? $old['name'] ?? null, 150, 'name', $errors, true, 'Name');
        $kind = $this->choice($input['check_kind'] ?? $old['check_kind'] ?? null, ['fees', 'library', 'manual'], 'check_kind', $errors, null, 'Check');
        $forAward = self::flag($input['for_award'] ?? $old['for_award'] ?? 1);
        $forMigration = self::flag($input['for_migration'] ?? $old['for_migration'] ?? 1);
        if ($forAward === 0 && $forMigration === 0) {
            $errors['for_award'] = 'A section applies to the award, to the migration certificate, or both.';
        }
        $mode = 'fixed';
        $unit = null;
        $position = null;
        if ($kind === 'manual') {
            $mode = $this->choice($input['unit_mode'] ?? $old['unit_mode'] ?? null, ['fixed', 'student_department'], 'unit_mode', $errors, 'fixed', 'Unit');
            $position = $this->text($input['position_code'] ?? $old['position_code'] ?? null, 30, 'position_code', $errors, true, 'Position');
            if ($position !== null && !$this->model->positionExists($position)) {
                $errors['position_code'] = 'Choose an M3 position.';
            }
            if ($mode === 'fixed') {
                $unit = self::id($input['org_unit_id'] ?? $old['org_unit_id'] ?? null);
                if ($unit === null || $this->model->orgUnit($b, $unit) === null) {
                    $errors['org_unit_id'] = 'Choose the unit whose position holder signs (for example the library or the hostel).';
                }
            }
        } elseif ($kind !== null && $this->model->db->where('fk_branchID', $b)->where('check_kind', $kind)->where('id <>', (int) $id)->count_all_results(UniversityAwardModel::SECTIONS) > 0) {
            $errors['check_kind'] = 'There is already a ' . $kind . ' section.';
        }
        $sort = $this->intIn($input['sort_order'] ?? $old['sort_order'] ?? 0, 0, 999, 'sort_order', $errors, 'Order', 0);
        $active = self::flag($input['is_active'] ?? $old['is_active'] ?? 1);
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $row = ['code' => $code, 'name' => $name, 'check_kind' => $kind, 'for_award' => $forAward, 'for_migration' => $forMigration, 'unit_mode' => $mode, 'org_unit_id' => $unit,
            'position_code' => $position, 'is_active' => $active, 'sort_order' => $sort];
        $id = $this->model->transaction(function () use ($actor, $b, $id, $row) {
            $this->model->lockAwdSettings($b);
            if ($this->model->db->where('fk_branchID', $b)->where('code', $row['code'])->where('id <>', (int) $id)->count_all_results(UniversityAwardModel::SECTIONS) > 0) {
                throw UniversityException::validation(['code' => 'This code is taken.']);
            }
            if ($id === null) {
                return $this->model->insert(UniversityAwardModel::SECTIONS, $row + ['fk_branchID' => $b, 'created_by' => (int) $actor['id']]);
            }
            $this->model->update(UniversityAwardModel::SECTIONS, ['id' => $id], $row);

            return $id;
        });
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $id, $old ?? [], $row, 'Clearance section saved');
        foreach ($this->model->sections($b) as $s) {
            if ((int) $s['id'] === $id) {
                return $this->presentSection($s);
            }
        }

        return [];
    }

    // ---------------------------------------------------------------- number series

    public function series(array $actor): array
    {
        $this->assertAwdReady($actor);
        $this->assertOffice($actor);
        $out = [];
        foreach (self::DOC_KINDS as $k) {
            $row = $this->model->numberSeries($actor['branch_id'], $k);
            $out[] = ['kind' => $k, 'pattern' => $row['pattern'] ?? self::DEFAULT_PATTERNS[$k], 'seq_scope' => $row['seq_scope'] ?? 'year', 'is_default' => $row === null];
        }

        return ['series' => $out, 'tokens' => ['{YYYY}' => 'Year of issue', '{YY}' => 'Same, 2 digits', '{PROG}' => 'Programme code', '{SEQ3}..{SEQ6}' => 'Running number (exactly one)']];
    }

    /** {kind, pattern, seq_scope: branch|year} — exam office. */
    public function saveSeries(array $actor, array $input): array
    {
        $this->assertAwdReady($actor);
        $this->assertExamOffice($actor);
        $errors = [];
        $kind = $this->choice($input['kind'] ?? null, self::DOC_KINDS, 'kind', $errors, null, 'Document');
        $pattern = is_string($input['pattern'] ?? null) ? trim($input['pattern']) : '';
        if ($pattern === '' || strlen($pattern) > 100 || preg_match_all('/\{SEQ[3-6]\}/', $pattern) !== 1
            || preg_match('/^[A-Za-z0-9\/\-_.]*$/', (string) preg_replace('/\{(YYYY|YY|PROG|SEQ[3-6])\}/', '', $pattern)) !== 1) {
            $errors['pattern'] = 'Use letters, digits, - / _ . and the tokens {YYYY} {YY} {PROG}, with exactly one {SEQ3}..{SEQ6}; up to 100 characters.';
        }
        $scope = $this->choice($input['seq_scope'] ?? null, ['branch', 'year'], 'seq_scope', $errors, 'year', 'Restart');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $kind, $pattern, $scope) {
            $this->model->lockAwdSettings($actor['branch_id']);
            $this->model->saveNumberSeries($actor['branch_id'], $kind, ['pattern' => $pattern, 'seq_scope' => $scope, 'updated_by' => (int) $actor['id']]);
        });
        $this->log($actor, 'UPDATE', 0, [], ['kind' => $kind, 'pattern' => $pattern, 'seq_scope' => $scope], 'Document number pattern saved');

        return $this->series($actor);
    }
}
