<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * The single list of placeholders a template may use. The template
 * validator rejects anything not listed here (or in the certificate type's
 * own field definitions), CertificateDataProvider fills exactly these keys,
 * and GET /api/certificates/placeholders serves this list to the editor.
 *
 * value types: text | date (Y-m-d) | number | money | image (image elements only)
 */
class CertificatePlaceholderCatalog
{
    /** Groups every certificate type may use regardless of data_sources. */
    public const ALWAYS_AVAILABLE = ['school', 'certificate'];

    private const GROUPS = [
        'school' => [
            'label' => 'School',
            'keys'  => [
                'name'             => ['Institution name', 'text', 'Springfield Public School'],
                'address'          => ['Address', 'text', '12 Park Street, Springfield'],
                'phone'            => ['Contact number', 'text', '9876543210'],
                'email'            => ['Email', 'text', 'office@school.example'],
                'affiliation_board' => ['Affiliation board', 'text', 'CBSE'],
                'logo'             => ['Logo', 'image', null],
            ],
        ],
        'certificate' => [
            'label' => 'Certificate',
            'keys'  => [
                'number'           => ['Certificate number', 'text', 'TC/2026-2027/0001'],
                'issue_date'       => ['Issue date', 'date', '2026-10-13'],
                'type_name'        => ['Certificate type', 'text', 'Transfer Certificate'],
                'type_code'        => ['Certificate type code', 'text', 'TC'],
                'verification_url' => ['Verification URL', 'text', 'https://erp.example/verify/22-AbC...'],
            ],
        ],
        'session' => [
            'label' => 'Academic session',
            'keys'  => [
                'name'       => ['Session', 'text', '2026-2027'],
                'start_date' => ['Session start', 'date', '2026-04-01'],
                'end_date'   => ['Session end', 'date', '2027-03-31'],
            ],
        ],
        'student' => [
            'label' => 'Student',
            'keys'  => [
                'full_name'        => ['Full name', 'text', 'Aarav Sharma'],
                'first_name'       => ['First name', 'text', 'Aarav'],
                'last_name'        => ['Last name', 'text', 'Sharma'],
                'admission_no'     => ['Admission number', 'text', 'ADM-1024'],
                'roll_no'          => ['Roll number', 'text', '17'],
                'admission_date'   => ['Admission date', 'date', '2019-04-02'],
                'dob'              => ['Date of birth', 'date', '2012-08-15'],
                'gender'           => ['Gender', 'text', 'Male'],
                'father_name'      => ['Father name', 'text', 'Rakesh Sharma'],
                'mother_name'      => ['Mother name', 'text', 'Sunita Sharma'],
                'guardian_name'    => ['Guardian name', 'text', 'Rakesh Sharma'],
                'religion'         => ['Religion', 'text', 'Hindu'],
                'caste'            => ['Caste category', 'text', 'GENERAL'],
                'address'          => ['Address', 'text', '45 Lake Road, Springfield'],
                'mobile'           => ['Mobile', 'text', '9876500000'],
                'blood_group'      => ['Blood group', 'text', 'B+'],
                'house'            => ['House', 'text', 'Blue'],
                'udise_no'         => ['UDISE / PEN number', 'text', '2012345678'],
                'aadhaar_masked'   => ['Aadhaar (masked)', 'text', 'XXXX-XXXX-1234'],
                'class'            => ['Class', 'text', 'VIII'],
                'section'          => ['Section', 'text', 'A'],
                'class_section'    => ['Class & section', 'text', 'VIII - A'],
                'last_school_name' => ['Previous school', 'text', 'City Primary School'],
                'status'           => ['Enrolment status', 'text', 'Active'],
                'photo'            => ['Photo', 'image', null],
            ],
        ],
        'attendance' => [
            'label' => 'Attendance (selected session)',
            'keys'  => [
                'total_working_days'    => ['Total working days', 'number', '210'],
                'total_present_days'    => ['Days present', 'number', '198'],
                'attendance_percentage' => ['Attendance %', 'number', '94.29'],
            ],
        ],
        'fees' => [
            'label' => 'Fees (selected session)',
            'keys'  => [
                'recorded_due_amount' => ['Due on latest receipt', 'money', '0.00'],
                'total_paid_session'  => ['Total paid in session', 'money', '45000.00'],
                'last_receipt_no'     => ['Latest receipt number', 'text', 'RCPT-664'],
                'last_receipt_date'   => ['Latest receipt date', 'date', '2026-09-30'],
                'status'              => ['Fee status (Clear/Due)', 'text', 'Clear'],
            ],
        ],
        'library' => [
            'label' => 'Library',
            'keys'  => [
                'unpaid_fine_amount' => ['Unpaid library fine', 'money', '0.00'],
                'books_not_returned' => ['Books not returned', 'number', '0'],
                'status'             => ['Library status (Clear/Due)', 'text', 'Clear'],
            ],
        ],
        'staff' => [
            'label' => 'Staff',
            'keys'  => [
                'full_name'        => ['Full name', 'text', 'Meera Iyer'],
                'first_name'       => ['First name', 'text', 'Meera'],
                'last_name'        => ['Last name', 'text', 'Iyer'],
                'employee_id'      => ['Employee ID', 'text', 'EMP-0042'],
                'designation'      => ['Designation', 'text', 'TGT'],
                'department'       => ['Department', 'text', 'Science'],
                'qualification'    => ['Qualification', 'text', 'M.Sc., B.Ed.'],
                'date_of_joining'  => ['Date of joining', 'date', '2018-06-01'],
                'date_of_leaving'  => ['Date of leaving', 'date', '2026-09-30'],
                'dob'              => ['Date of birth', 'date', '1988-02-11'],
                'gender'           => ['Gender', 'text', 'Female'],
                'father_name'      => ['Father name', 'text', 'S. Iyer'],
                'email'            => ['Email', 'text', 'meera@school.example'],
                'mobile'           => ['Mobile', 'text', '9876511111'],
                'address'          => ['Address', 'text', '9 Hill View, Springfield'],
                'experience_text'  => ['Service period (text)', 'text', '8 years 3 months'],
                'experience_years' => ['Service period (years)', 'number', '8.3'],
                'status'           => ['Employment status', 'text', 'Active'],
                'photo'            => ['Photo', 'image', null],
            ],
        ],
    ];

    /**
     * @return list<string>
     */
    public static function groupNames(): array
    {
        return array_keys(self::GROUPS);
    }

    /**
     * Groups usable by a certificate type: always-available + its data_sources
     * (restricted to the entity: a student type never sees staff.* and vice versa).
     *
     * @param list<string> $dataSources
     * @return list<string>
     */
    public static function allowedGroups(array $dataSources, string $entityType): array
    {
        $groups = array_values(array_unique(array_merge(self::ALWAYS_AVAILABLE, $dataSources)));
        $exclude = $entityType === 'staff' ? ['student', 'attendance', 'fees', 'library', 'session'] : ['staff'];
        if ($entityType === 'staff' && in_array('session', $dataSources, true)) {
            $exclude = array_diff($exclude, ['session']);
        }

        return array_values(array_filter($groups, static fn (string $group): bool => isset(self::GROUPS[$group]) && !in_array($group, $exclude, true)));
    }

    /**
     * @param list<string>              $groups
     * @param list<array<string,mixed>> $fieldDefinitions
     * @return array<string,string> "group.key" => value type
     */
    public static function placeholderTypes(array $groups, array $fieldDefinitions = []): array
    {
        $types = [];
        foreach ($groups as $group) {
            foreach (self::GROUPS[$group]['keys'] ?? [] as $key => $definition) {
                $types[$group . '.' . $key] = $definition[1];
            }
        }
        foreach ($fieldDefinitions as $field) {
            $types['fields.' . $field['key']] = ($field['type'] ?? 'text') === 'date' ? 'date' : (($field['type'] ?? '') === 'number' ? 'number' : 'text');
        }

        return $types;
    }

    /**
     * Catalog payload for the template editor.
     *
     * @param list<string>              $groups
     * @param list<array<string,mixed>> $fieldDefinitions
     * @return list<array<string,mixed>>
     */
    /**
     * $labels replaces display labels only (never keys or placeholders),
     * by group name or "group.key" - e.g. the institution's own words
     * ('school' => 'College', 'student.class' => 'Branch').
     *
     * @param array<string,string> $labels
     */
    public static function describe(array $groups, array $fieldDefinitions = [], array $labels = []): array
    {
        $out = [];
        foreach ($groups as $group) {
            if (!isset(self::GROUPS[$group])) {
                continue;
            }
            $items = [];
            foreach (self::GROUPS[$group]['keys'] as $key => [$label, $type, $sample]) {
                $items[] = ['placeholder' => '{{' . $group . '.' . $key . '}}', 'key' => $group . '.' . $key, 'label' => $labels[$group . '.' . $key] ?? $label, 'value_type' => $type, 'sample' => $sample];
            }
            $out[] = ['group' => $group, 'label' => $labels[$group] ?? self::GROUPS[$group]['label'], 'placeholders' => $items];
        }
        if ($fieldDefinitions !== []) {
            $items = [];
            foreach ($fieldDefinitions as $field) {
                $type = ($field['type'] ?? 'text') === 'date' ? 'date' : (($field['type'] ?? '') === 'number' ? 'number' : 'text');
                $items[] = ['placeholder' => '{{fields.' . $field['key'] . '}}', 'key' => 'fields.' . $field['key'], 'label' => $field['label'], 'value_type' => $type, 'sample' => $field['default'] ?? null];
            }
            $out[] = ['group' => 'fields', 'label' => 'Certificate fields', 'placeholders' => $items];
        }

        return $out;
    }

    /**
     * Sample data (for previewing a template without a real student/staff).
     *
     * @param list<string>              $groups
     * @param list<array<string,mixed>> $fieldDefinitions
     * @return array<string,array<string,mixed>>
     */
    public static function sampleData(array $groups, array $fieldDefinitions = []): array
    {
        $data = [];
        foreach ($groups as $group) {
            foreach (self::GROUPS[$group]['keys'] ?? [] as $key => $definition) {
                $data[$group][$key] = $definition[2];
            }
        }
        foreach ($fieldDefinitions as $field) {
            $sample = $field['default'] ?? null;
            if ($sample === null) {
                $sample = match ($field['type'] ?? 'text') {
                    'date'    => '2026-10-01',
                    'number'  => (string) ($field['min'] ?? 1),
                    'select'  => (string) (($field['options'] ?? ['Option'])[0]),
                    'boolean' => 'Yes',
                    default   => '[' . $field['label'] . ']',
                };
            }
            $data['fields'][$field['key']] = $sample;
        }

        return $data;
    }
}
