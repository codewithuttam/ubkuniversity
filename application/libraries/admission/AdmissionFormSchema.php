<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionException.php';

/**
 * The admission form definition (no database access here).
 *
 *   schema = { sections: [ { key, title, description, enabled, system,
 *                            fields: [ field, ... ] }, ... ] }
 *   field  = { key, type, label, required, enabled, system, map_to,
 *              placeholder, help_text, width, options, options_source,
 *              validation, show_for_class_ids, locked }
 *
 * SYSTEM fields come from the catalog below and map to existing `students`
 * columns (map_to) for the Phase 9 "Convert to Student" step. An admin can
 * relabel / reorder / hide / make optional a system field, but cannot
 * delete it, change its key/type/mapping, or make a MANDATORY one optional
 * (first_name, dob, gender, guardian_phone - what the existing student
 * creation and parent login need). CUSTOM fields are fully admin-defined
 * and are stored only in the application's form_data.
 *
 * normalize() is the single gatekeeper: everything saved as a draft or
 * published goes through it, so a stored schema is always valid.
 */
final class AdmissionFormSchema
{
    public const TYPES = ['text', 'textarea', 'number', 'email', 'phone', 'date', 'select', 'radio', 'checkbox', 'file'];
    public const PRESETS = [
        'name' => ['/^[\p{L}][\p{L} .\'-]*$/u', 'can contain only letters, spaces, dots, apostrophes and hyphens'],
        'alphanumeric' => ['/^[A-Za-z0-9 ]+$/', 'can contain only letters and numbers'],
        'mobile10' => ['/^[6-9][0-9]{9}$/', 'must be a valid 10-digit mobile number'],
        'pincode6' => ['/^[1-9][0-9]{5}$/', 'must be a valid 6-digit PIN code'],
        'aadhaar12' => ['/^[2-9][0-9]{11}$/', 'must be a valid 12-digit Aadhaar number'],
        'pan' => ['/^[A-Z]{5}[0-9]{4}[A-Z]$/', 'must be a valid PAN (e.g. ABCDE1234F)'],
    ];
    public const FILE_TYPES = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
    public const MAX_FILE_KB = 5120;
    public const OPTION_SOURCES = ['categories'];

    private const MANDATORY = ['first_name', 'dob', 'gender', 'guardian_phone'];
    private const MAX_SECTIONS = 15;
    private const MAX_FIELDS = 150;
    private const MAX_OPTIONS = 100;
    private const KEY_PATTERN = '/^[a-z][a-z0-9_]{1,49}$/';
    private const OPTION_TYPES = ['select', 'radio', 'checkbox'];

    // ----------------------------------------------------------------
    // Catalog: system sections and fields (the default template)
    // ----------------------------------------------------------------

    /** @return array<string, array{title:string, description:string}> */
    public static function systemSections(): array
    {
        return [
            'student' => ['title' => 'Student Details', 'description' => ''],
            'parents' => ['title' => 'Parent / Guardian Details', 'description' => ''],
            'address' => ['title' => 'Address', 'description' => ''],
            'academic' => ['title' => 'Previous Academic Details', 'description' => ''],
            'documents' => ['title' => 'Documents', 'description' => 'Upload clear photos or PDF scans.'],
        ];
    }

    /**
     * Every system field. 'section' is its default section; 'opt' marks
     * options the admin may edit; 'enabled' is the default visibility.
     */
    public static function systemFields(): array
    {
        $yesNo = self::opts(['Yes', 'No']);
        $img = ['accept' => ['jpg', 'jpeg', 'png', 'webp'], 'max_size_kb' => 1024];
        $doc = ['accept' => ['jpg', 'jpeg', 'png', 'pdf'], 'max_size_kb' => 2048];
        return [
            // student
            'first_name' => ['student', 'text', 'First name', true, 'firstname', ['preset' => 'name', 'max_length' => 100]],
            'last_name' => ['student', 'text', 'Last name', false, 'lastname', ['preset' => 'name', 'max_length' => 100]],
            'dob' => ['student', 'date', 'Date of birth', true, 'dob', ['not_future' => true]],
            'gender' => ['student', 'select', 'Gender', true, 'gender', [], self::opts(['Male', 'Female', 'Other'])],
            'blood_group' => ['student', 'select', 'Blood group', false, 'blood_group', [], self::opts(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'nationality' => ['student', 'text', 'Nationality', false, 'nationality', ['max_length' => 50], [], 'Indian'],
            'religion' => ['student', 'select', 'Religion', false, 'religion', [], self::opts(['Hindu', 'Muslim', 'Christian', 'Sikh', 'Buddhist', 'Jain', 'Other']), null, 'opt'],
            'caste' => ['student', 'text', 'Caste', false, 'caste', ['max_length' => 50], [], null, null, false],
            'category' => ['student', 'select', 'Category', false, 'category_id', [], [], null, 'source:categories', false],
            'aadhaar_number' => ['student', 'text', 'Aadhaar number', false, 'aadhaar_number', ['preset' => 'aadhaar12']],
            'student_mobile' => ['student', 'phone', 'Student mobile', false, 'mobileno', [], [], null, null, false],
            'student_email' => ['student', 'email', 'Student email', false, 'email', [], [], null, null, false],
            'single_girl' => ['student', 'radio', 'Single girl child', false, 'single_girl', [], $yesNo, null, null, false],
            'specially_abled' => ['student', 'radio', 'Specially abled', false, 'specially_abled', [], $yesNo, null, null, false],
            'ews' => ['student', 'radio', 'Belongs to EWS', false, 'EWS', [], $yesNo, null, null, false],
            // parents
            'father_name' => ['parents', 'text', "Father's name", true, 'father_name', ['preset' => 'name', 'max_length' => 100]],
            'father_phone' => ['parents', 'phone', "Father's mobile", false, 'father_phone', []],
            'father_email' => ['parents', 'email', "Father's email", false, 'father_email', []],
            'father_occupation' => ['parents', 'text', "Father's occupation", false, 'father_occupation', ['max_length' => 100]],
            'father_qualification' => ['parents', 'text', "Father's qualification", false, 'father_qualifaction', ['max_length' => 100], [], null, null, false],
            'mother_name' => ['parents', 'text', "Mother's name", true, 'mother_name', ['preset' => 'name', 'max_length' => 100]],
            'mother_phone' => ['parents', 'phone', "Mother's mobile", false, 'mother_phone', []],
            'mother_email' => ['parents', 'email', "Mother's email", false, 'mother_email', []],
            'mother_occupation' => ['parents', 'text', "Mother's occupation", false, 'mother_occupation', ['max_length' => 100]],
            'mother_qualification' => ['parents', 'text', "Mother's qualification", false, 'mother_qualification', ['max_length' => 100], [], null, null, false],
            'guardian_name' => ['parents', 'text', 'Guardian name', false, 'guardian_name', ['preset' => 'name', 'max_length' => 100]],
            'guardian_relation' => ['parents', 'text', 'Relation with student', false, null, ['max_length' => 50]],
            'guardian_phone' => ['parents', 'phone', 'Primary mobile (parent app login)', true, 'guardian_phone', [], [], null, null, true, 'The parent app login is sent to this number by SMS after admission.'],
            'annual_income' => ['parents', 'number', 'Annual family income', false, 'annual_income', ['min' => 0, 'max' => 999999999], [], null, null, false],
            // address
            'present_address' => ['address', 'textarea', 'Present address', true, 'address', ['max_length' => 500]],
            'permanent_address' => ['address', 'textarea', 'Permanent address', false, 'permanent_address', ['max_length' => 500]],
            'city' => ['address', 'text', 'City', false, 'city', ['max_length' => 100]],
            'state' => ['address', 'text', 'State', false, 'state', ['max_length' => 100]],
            'pincode' => ['address', 'text', 'PIN code', false, 'pincode', ['preset' => 'pincode6']],
            // academic
            'previous_school' => ['academic', 'text', 'Previous school', false, 'last_school_name', ['max_length' => 200]],
            'previous_school_address' => ['academic', 'textarea', 'Previous school address', false, 'last_school_address', ['max_length' => 500], [], null, null, false],
            'previous_class' => ['academic', 'text', 'Previous class', false, 'last_attend_class', ['max_length' => 50]],
            'previous_board' => ['academic', 'text', 'Board (CBSE / ICSE / State)', false, 'last_school_board', ['max_length' => 100], [], null, null, false],
            'previous_marks' => ['academic', 'number', 'Previous class marks (%)', false, null, ['min' => 0, 'max' => 100, 'decimals' => 2]],
            'tc_number' => ['academic', 'text', 'Transfer certificate number', false, 'transfer_certificate_no', ['max_length' => 50], [], null, null, false],
            'tc_date' => ['academic', 'date', 'Transfer certificate date', false, 'certificate_issue_date', ['not_future' => true], [], null, null, false],
            // documents
            'photo' => ['documents', 'file', 'Student photograph', true, 'image', $img],
            'birth_certificate' => ['documents', 'file', 'Birth certificate', true, null, $doc],
            'previous_marksheet' => ['documents', 'file', 'Previous school marksheet', false, null, $doc],
            'transfer_certificate' => ['documents', 'file', 'Transfer certificate', false, null, $doc],
            'address_proof' => ['documents', 'file', 'Address proof', false, null, $doc],
        ];
    }

    /** The default schema (every system field in catalog order). */
    public static function defaultSchema(): array
    {
        $sections = [];
        foreach (self::systemSections() as $key => $meta) {
            $sections[$key] = ['key' => $key, 'title' => $meta['title'], 'description' => $meta['description'], 'enabled' => true, 'fields' => []];
        }
        foreach (self::systemFields() as $key => $def) {
            $sections[$def[0]]['fields'][] = self::systemFieldFromCatalog($key);
        }
        return self::normalize(['sections' => array_values($sections)]);
    }

    // ----------------------------------------------------------------
    // Normalise + validate (draft save / publish)
    // ----------------------------------------------------------------

    /**
     * Returns the cleaned schema or throws AdmissionException(400) with a
     * message naming the bad section/field.
     */
    public static function normalize($input): array
    {
        if (!is_array($input) || !isset($input['sections']) || !is_array($input['sections'])) {
            throw new AdmissionException(400, 'schema.sections must be a list');
        }
        if (count($input['sections']) > self::MAX_SECTIONS) {
            throw new AdmissionException(400, 'A form can have at most ' . self::MAX_SECTIONS . ' sections');
        }

        $catalog = self::systemFields();
        $systemSections = self::systemSections();
        $usedSectionKeys = [];
        $usedFieldKeys = [];
        $sections = [];
        $fieldCount = 0;

        foreach (array_values($input['sections']) as $si => $rawSection) {
            if (!is_array($rawSection)) {
                throw new AdmissionException(400, 'Section ' . ($si + 1) . ' is invalid');
            }
            $title = self::str($rawSection['title'] ?? '', 100);
            $sectionKey = strtolower(trim((string) ($rawSection['key'] ?? '')));
            if ($sectionKey === '') {
                $sectionKey = self::slug($title !== '' ? $title : 'section_' . ($si + 1), $usedSectionKeys);
            }
            $where = 'Section "' . ($title !== '' ? $title : $sectionKey) . '"';
            if (!preg_match(self::KEY_PATTERN, $sectionKey)) {
                throw new AdmissionException(400, "{$where}: key must be lowercase letters, numbers and _ (2-50 chars)");
            }
            if (isset($usedSectionKeys[$sectionKey])) {
                throw new AdmissionException(400, "{$where}: duplicate section key \"{$sectionKey}\"");
            }
            $usedSectionKeys[$sectionKey] = true;
            $isSystemSection = isset($systemSections[$sectionKey]);
            if ($title === '') {
                $title = $isSystemSection ? $systemSections[$sectionKey]['title'] : '';
                if ($title === '') {
                    throw new AdmissionException(400, 'Section ' . ($si + 1) . ': title is required');
                }
            }

            $fields = [];
            foreach (array_values(is_array($rawSection['fields'] ?? null) ? $rawSection['fields'] : []) as $fi => $rawField) {
                if (!is_array($rawField)) {
                    throw new AdmissionException(400, "{$where}, field " . ($fi + 1) . ' is invalid');
                }
                $field = self::normalizeField($rawField, $catalog, $usedFieldKeys, "{$where}, field " . ($fi + 1));
                $usedFieldKeys[$field['key']] = true;
                $fields[] = $field;
                if (++$fieldCount > self::MAX_FIELDS) {
                    throw new AdmissionException(400, 'A form can have at most ' . self::MAX_FIELDS . ' fields');
                }
            }

            $sections[] = [
                'key' => $sectionKey,
                'title' => $title,
                'description' => self::str($rawSection['description'] ?? '', 500),
                'enabled' => array_key_exists('enabled', $rawSection) ? self::bool($rawSection['enabled']) : true,
                'system' => $isSystemSection,
                'fields' => $fields,
            ];
        }

        // System sections and fields can't be deleted: anything missing is
        // put back (hidden, unless it is mandatory).
        foreach ($systemSections as $key => $meta) {
            if (!isset($usedSectionKeys[$key])) {
                $sections[] = ['key' => $key, 'title' => $meta['title'], 'description' => $meta['description'], 'enabled' => false, 'system' => true, 'fields' => []];
            }
        }
        $index = array_flip(array_column($sections, 'key'));
        foreach ($catalog as $key => $def) {
            if (!isset($usedFieldKeys[$key])) {
                $field = self::systemFieldFromCatalog($key);
                $field['enabled'] = in_array($key, self::MANDATORY, true);
                $sections[$index[$def[0]]]['fields'][] = $field;
            }
        }

        // A section holding a mandatory field can't be hidden.
        foreach ($sections as &$section) {
            foreach ($section['fields'] as $field) {
                if (in_array($field['key'], self::MANDATORY, true) && !$section['enabled']) {
                    $section['enabled'] = true;
                }
            }
        }
        unset($section);

        return ['sections' => $sections];
    }

    private static function normalizeField(array $raw, array $catalog, array $usedKeys, string $where): array
    {
        $key = strtolower(trim((string) ($raw['key'] ?? '')));
        $label = self::str($raw['label'] ?? '', 150);

        if ($key !== '' && isset($catalog[$key])) {
            if (isset($usedKeys[$key])) {
                throw new AdmissionException(400, "{$where}: \"{$key}\" appears twice");
            }
            return self::mergeSystemField($key, $raw);
        }

        if ($label === '') {
            throw new AdmissionException(400, "{$where}: label is required");
        }
        $where = "{$where} (\"{$label}\")";
        if ($key === '') {
            $key = self::slug($label, $usedKeys + array_fill_keys(array_keys($catalog), true));
        }
        if (!preg_match(self::KEY_PATTERN, $key)) {
            throw new AdmissionException(400, "{$where}: key must be lowercase letters, numbers and _ (2-50 chars, starting with a letter)");
        }
        if (isset($usedKeys[$key])) {
            throw new AdmissionException(400, "{$where}: duplicate field key \"{$key}\"");
        }
        $type = (string) ($raw['type'] ?? '');
        if (!in_array($type, self::TYPES, true)) {
            throw new AdmissionException(400, "{$where}: type must be one of " . implode(', ', self::TYPES));
        }

        $field = [
            'key' => $key,
            'type' => $type,
            'label' => $label,
            'required' => self::bool($raw['required'] ?? false),
            'enabled' => array_key_exists('enabled', $raw) ? self::bool($raw['enabled']) : true,
            'system' => false,
            'map_to' => null,
            'placeholder' => self::str($raw['placeholder'] ?? '', 150),
            'help_text' => self::str($raw['help_text'] ?? '', 500),
            'width' => ($raw['width'] ?? 'half') === 'full' ? 'full' : 'half',
            'options' => [],
            'options_source' => null,
            'validation' => self::normalizeValidation($type, is_array($raw['validation'] ?? null) ? $raw['validation'] : [], $where),
            'show_for_class_ids' => self::classIds($raw['show_for_class_ids'] ?? []),
            'locked' => [],
        ];
        if (in_array($type, self::OPTION_TYPES, true)) {
            $field['options'] = self::normalizeOptions($raw['options'] ?? [], $where);
            if (count($field['options']) < 1) {
                throw new AdmissionException(400, "{$where}: add at least one option");
            }
        }
        return $field;
    }

    private static function mergeSystemField(string $key, array $raw): array
    {
        $field = self::systemFieldFromCatalog($key);
        $mandatory = in_array($key, self::MANDATORY, true);

        if (self::str($raw['label'] ?? '', 150) !== '') {
            $field['label'] = self::str($raw['label'], 150);
        }
        foreach (['placeholder' => 150, 'help_text' => 500] as $prop => $max) {
            if (array_key_exists($prop, $raw)) {
                $field[$prop] = self::str($raw[$prop], $max);
            }
        }
        if (isset($raw['width'])) {
            $field['width'] = $raw['width'] === 'full' ? 'full' : 'half';
        }
        if (!$mandatory) {
            if (array_key_exists('required', $raw)) {
                $field['required'] = self::bool($raw['required']);
            }
            if (array_key_exists('enabled', $raw)) {
                $field['enabled'] = self::bool($raw['enabled']);
            }
            $field['show_for_class_ids'] = self::classIds($raw['show_for_class_ids'] ?? []);
        }
        if (!in_array('options', $field['locked'], true) && isset($raw['options'])) {
            $field['options'] = self::normalizeOptions($raw['options'], 'Field "' . $field['label'] . '"');
        }
        // File limits can be tightened (smaller size / fewer types), never widened past the catalog.
        if ($field['type'] === 'file' && is_array($raw['validation'] ?? null)) {
            $v = self::normalizeValidation('file', $raw['validation'], 'Field "' . $field['label'] . '"');
            $field['validation']['accept'] = array_values(array_intersect($v['accept'], $field['validation']['accept'])) ?: $field['validation']['accept'];
            $field['validation']['max_size_kb'] = min($v['max_size_kb'], $field['validation']['max_size_kb']);
        }
        return $field;
    }

    private static function systemFieldFromCatalog(string $key): array
    {
        $def = self::systemFields()[$key];
        [$section, $type, $label, $required, $mapTo] = $def;
        $validation = $def[5] ?? [];
        $options = $def[6] ?? [];
        $placeholder = $def[7] ?? null;
        $flag = $def[8] ?? null;
        $enabled = $def[9] ?? true;
        $help = $def[10] ?? '';
        $mandatory = in_array($key, self::MANDATORY, true);

        $locked = ['key', 'type', 'map_to'];
        if ($mandatory) {
            array_push($locked, 'required', 'enabled', 'show_for_class_ids');
        }
        if ($flag !== 'opt') {
            $locked[] = 'options';
        }
        return [
            'key' => $key,
            'type' => $type,
            'label' => $label,
            'required' => $required,
            'enabled' => $enabled,
            'system' => true,
            'map_to' => $mapTo,
            'placeholder' => (string) ($placeholder ?? ''),
            'help_text' => $help,
            'width' => in_array($type, ['textarea', 'file'], true) ? 'full' : 'half',
            'options' => $options,
            'options_source' => $flag === 'source:categories' ? 'categories' : null,
            'validation' => self::normalizeValidation($type, $validation, $label),
            'show_for_class_ids' => [],
            'locked' => $locked,
        ];
    }

    private static function normalizeValidation(string $type, array $raw, string $where): array
    {
        $v = [];
        switch ($type) {
            case 'text':
            case 'textarea':
                $max = $type === 'textarea' ? 2000 : 255;
                $v['min_length'] = self::intBetween($raw['min_length'] ?? 0, 0, $max, "{$where}: min_length");
                $v['max_length'] = self::intBetween($raw['max_length'] ?? $max, 1, $max, "{$where}: max_length");
                if ($v['min_length'] > $v['max_length']) {
                    throw new AdmissionException(400, "{$where}: min_length cannot be more than max_length");
                }
                $preset = (string) ($raw['preset'] ?? '');
                if ($preset !== '' && !isset(self::PRESETS[$preset])) {
                    throw new AdmissionException(400, "{$where}: preset must be one of " . implode(', ', array_keys(self::PRESETS)));
                }
                $v['preset'] = $preset !== '' ? $preset : null;
                break;
            case 'number':
                $v['min'] = isset($raw['min']) && $raw['min'] !== '' ? self::num($raw['min'], "{$where}: min") : null;
                $v['max'] = isset($raw['max']) && $raw['max'] !== '' ? self::num($raw['max'], "{$where}: max") : null;
                if ($v['min'] !== null && $v['max'] !== null && $v['min'] > $v['max']) {
                    throw new AdmissionException(400, "{$where}: min cannot be more than max");
                }
                $v['decimals'] = self::intBetween($raw['decimals'] ?? 0, 0, 4, "{$where}: decimals");
                break;
            case 'date':
                foreach (['min_date', 'max_date'] as $prop) {
                    $d = trim((string) ($raw[$prop] ?? ''));
                    if ($d !== '' && !self::isDate($d)) {
                        throw new AdmissionException(400, "{$where}: {$prop} must be YYYY-MM-DD");
                    }
                    $v[$prop] = $d !== '' ? $d : null;
                }
                $v['not_future'] = self::bool($raw['not_future'] ?? false);
                break;
            case 'checkbox':
                $v['max_selections'] = isset($raw['max_selections']) && $raw['max_selections'] !== '' ? self::intBetween($raw['max_selections'], 1, self::MAX_OPTIONS, "{$where}: max_selections") : null;
                break;
            case 'file':
                $accept = array_values(array_unique(array_map('strtolower', array_filter((array) ($raw['accept'] ?? ['jpg', 'jpeg', 'png', 'pdf']), 'is_string'))));
                $bad = array_diff($accept, self::FILE_TYPES);
                if ($bad || !$accept) {
                    throw new AdmissionException(400, "{$where}: accept must be from " . implode(', ', self::FILE_TYPES));
                }
                $v['accept'] = $accept;
                $v['max_size_kb'] = self::intBetween($raw['max_size_kb'] ?? 2048, 50, self::MAX_FILE_KB, "{$where}: max_size_kb");
                break;
        }
        return $v;
    }

    private static function normalizeOptions($raw, string $where): array
    {
        if (!is_array($raw)) {
            throw new AdmissionException(400, "{$where}: options must be a list");
        }
        if (count($raw) > self::MAX_OPTIONS) {
            throw new AdmissionException(400, "{$where}: at most " . self::MAX_OPTIONS . ' options');
        }
        $out = [];
        $seen = [];
        foreach ($raw as $option) {
            $label = is_array($option) ? self::str($option['label'] ?? ($option['value'] ?? ''), 100) : self::str($option, 100);
            $value = is_array($option) ? self::str($option['value'] ?? $label, 100) : $label;
            if ($label === '' || $value === '') {
                throw new AdmissionException(400, "{$where}: option label cannot be empty");
            }
            if (isset($seen[strtolower($value)])) {
                throw new AdmissionException(400, "{$where}: option \"{$value}\" is listed twice");
            }
            $seen[strtolower($value)] = true;
            $out[] = ['value' => $value, 'label' => $label];
        }
        return $out;
    }

    // ----------------------------------------------------------------
    // Views
    // ----------------------------------------------------------------

    /** Sections/fields an applicant applying for $classID sees (enabled + class rule). */
    public static function forClass(array $schema, ?int $classID): array
    {
        $sections = [];
        foreach ($schema['sections'] as $section) {
            if (!$section['enabled']) {
                continue;
            }
            $fields = array_values(array_filter($section['fields'], static fn (array $f) => $f['enabled']
                && ($classID === null || !$f['show_for_class_ids'] || in_array($classID, $f['show_for_class_ids'], true))));
            if ($fields) {
                $section['fields'] = $fields;
                $sections[] = $section;
            }
        }
        return ['sections' => $sections];
    }

    /** Applicant-facing copy: no internal mapping / lock / admin flags. */
    public static function publicView(array $schema): array
    {
        $out = [];
        foreach ($schema['sections'] as $section) {
            $out[] = [
                'key' => $section['key'],
                'title' => $section['title'],
                'description' => $section['description'],
                'fields' => array_map(static fn (array $f) => [
                    'key' => $f['key'],
                    'type' => $f['type'],
                    'label' => $f['label'],
                    'required' => $f['required'],
                    'placeholder' => $f['placeholder'],
                    'help_text' => $f['help_text'],
                    'width' => $f['width'],
                    'options' => $f['options'],
                    // Always a JSON object for the frontend, even when empty.
                    'validation' => $f['validation'] ?: new stdClass(),
                ], $section['fields']),
            ];
        }
        return ['sections' => $out];
    }

    public static function checksum(array $schema): string
    {
        return hash('sha256', json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    // ----------------------------------------------------------------
    // Answers (used by the public application in Phase 4)
    // ----------------------------------------------------------------

    /**
     * Validates submitted answers against the class-filtered schema. File
     * fields are skipped (uploaded separately). Unknown keys are dropped.
     * With $partial (draft save) only the keys sent are checked and
     * "required" is not enforced.
     *
     * @return array{values: array<string,mixed>, errors: array<string,string>}
     */
    public static function validateValues(array $schema, array $input, ?int $classID, bool $partial = false): array
    {
        $values = [];
        $errors = [];
        foreach (self::forClass($schema, $classID)['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if ($field['type'] === 'file') {
                    continue;
                }
                $key = $field['key'];
                if ($partial && !array_key_exists($key, $input)) {
                    continue;
                }
                $raw = $input[$key] ?? null;
                $empty = $raw === null || $raw === '' || $raw === [] || (is_string($raw) && trim($raw) === '');
                if ($empty) {
                    if ($field['required'] && !$partial) {
                        $errors[$key] = $field['label'] . ' is required';
                    }
                    continue;
                }
                $error = null;
                $clean = self::cleanValue($field, $raw, $error);
                if ($error !== null) {
                    $errors[$key] = $field['label'] . ' ' . $error;
                } else {
                    $values[$key] = $clean;
                }
            }
        }
        return ['values' => $values, 'errors' => $errors];
    }

    /** File fields the applicant must / may upload for $classID. */
    public static function fileFields(array $schema, ?int $classID): array
    {
        $out = [];
        foreach (self::forClass($schema, $classID)['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if ($field['type'] === 'file') {
                    $out[] = ['key' => $field['key'], 'label' => $field['label'], 'required' => $field['required'], 'accept' => $field['validation']['accept'], 'max_size_kb' => $field['validation']['max_size_kb']];
                }
            }
        }
        return $out;
    }

    private static function cleanValue(array $field, $raw, ?string &$error)
    {
        $v = $field['validation'];
        $values = array_column($field['options'], 'value');
        switch ($field['type']) {
            case 'text':
            case 'textarea':
            case 'email':
            case 'phone':
                if (!is_scalar($raw)) {
                    $error = 'is invalid';
                    return null;
                }
                // Textareas keep their line breaks; other fields collapse whitespace.
                $s = $field['type'] === 'textarea'
                    ? trim(str_replace("\r", '', (string) $raw))
                    : trim(preg_replace('/\s+/u', ' ', (string) $raw));
                $s = strip_tags($s);
                if ($field['type'] === 'email') {
                    if (strlen($s) > 150 || !filter_var($s, FILTER_VALIDATE_EMAIL)) {
                        $error = 'must be a valid email address';
                    }
                    return strtolower($s);
                }
                if ($field['type'] === 'phone') {
                    $s = preg_replace('/^(\+91|91|0)(?=[6-9][0-9]{9}$)/', '', preg_replace('/[\s-]/', '', $s));
                    if (!preg_match(self::PRESETS['mobile10'][0], $s)) {
                        $error = self::PRESETS['mobile10'][1];
                    }
                    return $s;
                }
                $len = mb_strlen($s);
                if ($len < ($v['min_length'] ?? 0)) {
                    $error = 'must be at least ' . $v['min_length'] . ' characters';
                } elseif ($len > ($v['max_length'] ?? 255)) {
                    $error = 'must be at most ' . $v['max_length'] . ' characters';
                } elseif (!empty($v['preset'])) {
                    $check = $v['preset'] === 'pan' ? strtoupper($s) : $s;
                    if (!preg_match(self::PRESETS[$v['preset']][0], $check)) {
                        $error = self::PRESETS[$v['preset']][1];
                    }
                    return $check;
                }
                return $s;
            case 'number':
                if (!is_numeric($raw)) {
                    $error = 'must be a number';
                    return null;
                }
                $n = (float) $raw;
                if ($v['decimals'] === 0 && floor($n) != $n) {
                    $error = 'must be a whole number';
                } elseif ($v['min'] !== null && $n < $v['min']) {
                    $error = 'must be at least ' . $v['min'];
                } elseif ($v['max'] !== null && $n > $v['max']) {
                    $error = 'must be at most ' . $v['max'];
                }
                return round($n, $v['decimals']);
            case 'date':
                $d = is_string($raw) ? trim($raw) : '';
                if (!self::isDate($d)) {
                    $error = 'must be a valid date (YYYY-MM-DD)';
                } elseif ($v['not_future'] && $d > date('Y-m-d')) {
                    $error = 'cannot be in the future';
                } elseif ($v['min_date'] !== null && $d < $v['min_date']) {
                    $error = 'must be on or after ' . $v['min_date'];
                } elseif ($v['max_date'] !== null && $d > $v['max_date']) {
                    $error = 'must be on or before ' . $v['max_date'];
                }
                return $d;
            case 'select':
            case 'radio':
                $s = is_scalar($raw) ? (string) $raw : '';
                if (!in_array($s, $values, true)) {
                    $error = 'has an invalid choice';
                }
                return $s;
            case 'checkbox':
                $list = is_array($raw) ? array_values(array_unique(array_map('strval', array_filter($raw, 'is_scalar')))) : [];
                if (!$list || array_diff($list, $values)) {
                    $error = 'has an invalid choice';
                } elseif (!empty($v['max_selections']) && count($list) > $v['max_selections']) {
                    $error = 'allows at most ' . $v['max_selections'] . ' choices';
                }
                return $list;
        }
        $error = 'is invalid';
        return null;
    }

    // ----------------------------------------------------------------
    // Small helpers
    // ----------------------------------------------------------------

    private static function opts(array $labels): array
    {
        return array_map(static fn (string $l) => ['value' => $l, 'label' => $l], $labels);
    }

    private static function str($value, int $max): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        return mb_substr(trim(strip_tags((string) $value)), 0, $max);
    }

    private static function bool($value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'yes', 'on'], true);
    }

    private static function intBetween($value, int $min, int $max, string $label): int
    {
        if (!is_numeric($value) || (float) $value != (int) $value || (int) $value < $min || (int) $value > $max) {
            throw new AdmissionException(400, "{$label} must be a whole number between {$min} and {$max}");
        }
        return (int) $value;
    }

    private static function num($value, string $label): float
    {
        if (!is_numeric($value)) {
            throw new AdmissionException(400, "{$label} must be a number");
        }
        return (float) $value;
    }

    private static function classIds($value): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($value) ? $value : []), static fn (int $id) => $id > 0)));
        sort($ids);
        return $ids;
    }

    private static function slug(string $text, array $used): string
    {
        $base = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($text)), '_');
        if (strlen($base) < 2 || !preg_match('/^[a-z]/', $base)) {
            $base = 'field_' . $base;
        }
        $base = substr(rtrim($base, '_'), 0, 44);
        $key = $base;
        for ($i = 2; isset($used[$key]); $i++) {
            $key = $base . '_' . $i;
        }
        return $key;
    }

    private static function isDate(string $date): bool
    {
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
