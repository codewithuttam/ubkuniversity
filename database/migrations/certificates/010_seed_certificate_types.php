<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Certificate Management - 010
 *
 * Seeds the 10 system certificate types (fk_branchID = 0).
 *
 * Idempotent: INSERT ... ON DUPLICATE KEY UPDATE `code` = `code` is a no-op
 * when (fk_branchID, code) already exists, so re-running never duplicates a
 * type and never overwrites a type the school has already used/configured.
 * Branch-specific changes (enable/disable, approval, prefix) are stored in
 * certificate_settings and are therefore untouched by this seed.
 *
 * No default templates are seeded: a template is school-specific layout
 * (logo, wording, signatories) and is created and published by the school in
 * the template editor. docs/api/CERTIFICATE_MANAGEMENT_API.md contains
 * complete sample template configurations to start from.
 */

$select = static function (string $key, string $label, array $options, bool $required, ?string $default = null): array {
    return array_filter([
        'key'      => $key,
        'label'    => $label,
        'type'     => 'select',
        'required' => $required,
        'options'  => $options,
        'default'  => $default,
    ], static fn ($value) => $value !== null);
};
$field = static function (string $key, string $label, string $type, bool $required, array $extra = []): array {
    return array_merge(['key' => $key, 'label' => $label, 'type' => $type, 'required' => $required], $extra);
};

$conduct = ['Excellent', 'Very Good', 'Good', 'Satisfactory'];

$types = [
    [
        'code' => 'TC', 'name' => 'Transfer Certificate', 'category' => 'student', 'entity_type' => 'student', 'sort_order' => 10,
        'description' => 'Issued when a student leaves the school.',
        'data_sources' => ['school', 'certificate', 'session', 'student', 'attendance', 'fees'],
        'fields' => [
            $field('leaving_date', 'Date of leaving', 'date', true),
            $field('application_date', 'Date of application', 'date', false),
            $field('reason_for_leaving', 'Reason for leaving', 'text', true, ['max_length' => 200]),
            $select('conduct', 'General conduct', $conduct, true, 'Good'),
            $select('promotion_status', 'Whether qualified for promotion', ['Yes', 'No', 'Not Applicable'], true, 'Yes'),
            $field('promoted_to_class', 'Promoted to class', 'text', false, ['max_length' => 60]),
            $field('subjects_studied', 'Subjects studied', 'text', false, ['max_length' => 300]),
            $field('fee_paid_upto', 'Fees paid up to', 'text', false, ['max_length' => 60]),
            $field('nationality', 'Nationality', 'text', false, ['max_length' => 60, 'default' => 'Indian']),
            $field('extra_curricular', 'Games / extra-curricular activities', 'text', false, ['max_length' => 300]),
            $field('remarks', 'Other remarks', 'textarea', false, ['max_length' => 500]),
        ],
        'rules' => ['dues_check' => 'none', 'single_active_per_entity' => true],
        'prefix' => 'TC', 'requires_approval' => 1,
    ],
    [
        'code' => 'BONAFIDE', 'name' => 'Bonafide Certificate', 'category' => 'student', 'entity_type' => 'student', 'sort_order' => 20,
        'description' => 'Confirms that the student is a bonafide student of the school.',
        'data_sources' => ['school', 'certificate', 'session', 'student'],
        'fields' => [$field('purpose', 'Purpose', 'text', true, ['max_length' => 150])],
        'rules' => ['dues_check' => 'none', 'single_active_per_entity' => false],
        'prefix' => 'BON', 'requires_approval' => 1,
    ],
    [
        'code' => 'CHARACTER', 'name' => 'Character Certificate', 'category' => 'student', 'entity_type' => 'student', 'sort_order' => 30,
        'description' => 'Certifies the conduct and character of the student.',
        'data_sources' => ['school', 'certificate', 'session', 'student'],
        'fields' => [
            $select('conduct', 'Conduct', $conduct, true, 'Good'),
            $field('remarks', 'Remarks', 'textarea', false, ['max_length' => 500]),
        ],
        'rules' => ['dues_check' => 'none', 'single_active_per_entity' => false],
        'prefix' => 'CHR', 'requires_approval' => 1,
    ],
    [
        'code' => 'STUDY', 'name' => 'Study Certificate', 'category' => 'student', 'entity_type' => 'student', 'sort_order' => 40,
        'description' => 'Certifies the period and classes of study at the school.',
        'data_sources' => ['school', 'certificate', 'session', 'student'],
        'fields' => [
            $field('period_from', 'Studied from', 'date', false),
            $field('period_to', 'Studied up to', 'date', false),
            $field('purpose', 'Purpose', 'text', false, ['max_length' => 150]),
        ],
        'rules' => ['dues_check' => 'none', 'single_active_per_entity' => false],
        'prefix' => 'STD', 'requires_approval' => 1,
    ],
    [
        'code' => 'FEE_CLEARANCE', 'name' => 'Fee Clearance Certificate', 'category' => 'fee', 'entity_type' => 'student', 'sort_order' => 50,
        'description' => 'Confirms that the student has no outstanding recorded fee dues.',
        'data_sources' => ['school', 'certificate', 'session', 'student', 'fees'],
        'fields' => [$field('purpose', 'Purpose', 'text', false, ['max_length' => 150])],
        'rules' => ['dues_check' => 'fees', 'single_active_per_entity' => false],
        'prefix' => 'FCC', 'requires_approval' => 1,
    ],
    [
        'code' => 'NO_DUES', 'name' => 'No Dues Certificate', 'category' => 'fee', 'entity_type' => 'student', 'sort_order' => 60,
        'description' => 'Confirms no outstanding fee dues, library fines or unreturned library books.',
        'data_sources' => ['school', 'certificate', 'session', 'student', 'fees', 'library'],
        'fields' => [$field('purpose', 'Purpose', 'text', false, ['max_length' => 150])],
        'rules' => ['dues_check' => 'fees_and_library', 'single_active_per_entity' => false],
        'prefix' => 'NDC', 'requires_approval' => 1,
    ],
    [
        'code' => 'ACADEMIC_PERFORMANCE', 'name' => 'Academic Performance Certificate', 'category' => 'academic', 'entity_type' => 'student', 'sort_order' => 70,
        'description' => 'States the academic result of the student in an examination.',
        'data_sources' => ['school', 'certificate', 'session', 'student', 'attendance'],
        'fields' => [
            $field('exam_name', 'Examination', 'text', true, ['max_length' => 100]),
            $field('percentage', 'Percentage', 'number', false, ['min' => 0, 'max' => 100]),
            $field('grade', 'Grade', 'text', false, ['max_length' => 20]),
            $select('result', 'Result', ['Pass', 'Pass with Distinction', 'First Division', 'Second Division', 'Third Division', 'Fail'], false),
            $field('rank', 'Rank / Position', 'number', false, ['min' => 1, 'max' => 100000]),
            $field('remarks', 'Remarks', 'textarea', false, ['max_length' => 500]),
        ],
        'rules' => ['dues_check' => 'none', 'single_active_per_entity' => false],
        'prefix' => 'APC', 'requires_approval' => 1,
    ],
    [
        'code' => 'MERIT', 'name' => 'Merit Certificate', 'category' => 'academic', 'entity_type' => 'student', 'sort_order' => 80,
        'description' => 'Recognises an academic or co-curricular achievement.',
        'data_sources' => ['school', 'certificate', 'session', 'student'],
        'fields' => [
            $field('achievement', 'Achievement', 'text', true, ['max_length' => 200]),
            $field('event_name', 'Event / Examination', 'text', false, ['max_length' => 150]),
            $field('event_date', 'Event date', 'date', false),
            $field('position', 'Position / Award', 'text', false, ['max_length' => 60]),
        ],
        'rules' => ['dues_check' => 'none', 'single_active_per_entity' => false],
        'prefix' => 'MRT', 'requires_approval' => 0,
    ],
    [
        'code' => 'EMPLOYMENT', 'name' => 'Employment Certificate', 'category' => 'staff', 'entity_type' => 'staff', 'sort_order' => 90,
        'description' => 'Confirms the current employment of a staff member.',
        'data_sources' => ['school', 'certificate', 'staff'],
        'fields' => [$field('purpose', 'Purpose', 'text', false, ['max_length' => 150])],
        'rules' => ['dues_check' => 'none', 'single_active_per_entity' => false],
        'prefix' => 'EMP', 'requires_approval' => 1,
    ],
    [
        'code' => 'EXPERIENCE', 'name' => 'Experience Certificate', 'category' => 'staff', 'entity_type' => 'staff', 'sort_order' => 100,
        'description' => 'Certifies the period of service of a staff member.',
        'data_sources' => ['school', 'certificate', 'staff'],
        'fields' => [
            $field('relieving_date', 'Relieving date', 'date', false),
            $select('conduct', 'Conduct', $conduct, false, 'Good'),
            $field('remarks', 'Remarks', 'textarea', false, ['max_length' => 500]),
        ],
        'rules' => ['dues_check' => 'none', 'single_active_per_entity' => false],
        'prefix' => 'EXP', 'requires_approval' => 1,
    ],
];

$statements = [];
foreach ($types as $type) {
    $statements[] = [
        'sql'   => 'INSERT INTO `certificate_types`
                (`fk_branchID`, `code`, `name`, `category`, `entity_type`, `description`, `data_sources`, `field_definitions`,
                 `validation_rules`, `number_prefix`, `requires_approval`, `is_system`, `sort_order`, `status`)
            VALUES (0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, \'active\')
            ON DUPLICATE KEY UPDATE `code` = `code`',
        'binds' => [
            $type['code'],
            $type['name'],
            $type['category'],
            $type['entity_type'],
            $type['description'],
            json_encode($type['data_sources']),
            json_encode(array_values($type['fields'])),
            json_encode($type['rules']),
            $type['prefix'],
            $type['requires_approval'],
            $type['sort_order'],
        ],
    ];
}

return [
    'version'        => '010',
    'name'           => 'seed_certificate_types',
    'description'    => 'Seeds the 10 system certificate types (idempotent, never overwrites).',
    'transactional'  => true,
    'creates_tables' => [],
    'up'             => $statements,
    'verify'         => [
        'rows' => [
            [
                'label' => '10 system certificate types',
                'sql'   => "SELECT COUNT(*) AS c FROM `certificate_types` WHERE `fk_branchID` = 0 AND `code` IN
                    ('TC','BONAFIDE','CHARACTER','STUDY','FEE_CLEARANCE','NO_DUES','ACADEMIC_PERFORMANCE','MERIT','EMPLOYMENT','EXPERIENCE')",
                'min'   => 10,
            ],
        ],
    ],
    // Removing seed rows is only safe while nothing references them; the
    // runner checks that certificate_templates/requests are empty first.
    'down'           => [
        "DELETE FROM `certificate_types` WHERE `fk_branchID` = 0 AND `is_system` = 1 AND `code` IN
            ('TC','BONAFIDE','CHARACTER','STUDY','FEE_CLEARANCE','NO_DUES','ACADEMIC_PERFORMANCE','MERIT','EMPLOYMENT','EXPERIENCE')",
    ],
    'down_requires_empty' => ['certificate_templates', 'certificate_requests'],
];
