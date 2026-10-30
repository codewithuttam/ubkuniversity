<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Data access for the dynamic student Excel export (StudentExport
 * controller). The user picks which columns go into the sheet; this model
 * decides which columns are allowed and fetches only those.
 *
 * Exportable columns are read live from the students table (list_fields)
 * so new columns show up automatically, minus anything secret - passwords,
 * tokens and OTPs are never exportable. Class, Section and Category are
 * added from their lookup tables so the sheet shows names, not ids.
 */
class StudentExportModel extends CI_Model
{
    /** students columns matching this are never exported */
    private const SECRET_COLUMN_PATTERN = '/pass(word)?|token|otp|secret/i';

    /**
     * extra columns resolved through joins: key => SQL expression. Wrapped in
     * MIN() because the query groups by students.id (only_full_group_by).
     */
    private const JOINED_COLUMNS = [
        'class'    => 'MIN(classes.class)',
        'section'  => 'MIN(sections.section)',
        'category' => 'MIN(categories.category)',
    ];

    /** friendlier headings for column names that don't humanize well */
    private const LABELS = [
        'id'          => 'Student ID',
        'firstname'   => 'First Name',
        'lastname'    => 'Last Name',
        'mobileno'    => 'Mobile No',
        'dob'         => 'Date of Birth',
        'ec_no'       => 'EC No',
        'mc_no'       => 'MC No',
        'EWS'         => 'EWS',
        'UDISE'       => 'UDISE',
        'pan_no'      => 'PAN No',
        'otherDoc'    => 'Other Document',
        'category_id' => 'Category ID',
        'session_id'  => 'Session ID',
    ];

    /**
     * Every column the client may tick, in display order.
     *
     * $labelOverrides replaces headings by key, e.g. the institution's own
     * words for class / section ("Branch" / "Year" for a college).
     *
     * @param array<string,string> $labelOverrides
     * @return array<int,array{key:string,label:string}>
     */
    public function getExportableColumns(array $labelOverrides = []): array
    {
        $keys = array_values(array_filter(
            $this->db->list_fields('students'),
            static function (string $field): bool {
                return !preg_match(self::SECRET_COLUMN_PATTERN, $field);
            }
        ));
        $keys = array_merge($keys, array_keys(self::JOINED_COLUMNS));

        return array_map(function (string $key) use ($labelOverrides): array {
            return ['key' => $key, 'label' => $labelOverrides[$key] ?? $this->labelFor($key)];
        }, $keys);
    }

    public function labelFor(string $key): string
    {
        return self::LABELS[$key] ?? ucwords(str_replace('_', ' ', $key));
    }

    /**
     * Active students of this branch (student_session.current_status =
     * 'Active'), one row per student, holding only $columns. Callers must
     * pass keys already checked against getExportableColumns().
     *
     * @param string[] $columns
     * @return array<int,array<string,mixed>>
     */
    public function getStudentsForExport(int $branchID, array $columns, ?int $classID = null, ?int $sectionID = null): array
    {
        $select = [];
        foreach ($columns as $column) {
            $select[] = isset(self::JOINED_COLUMNS[$column])
                ? self::JOINED_COLUMNS[$column] . ' AS ' . $this->db->protect_identifiers($column)
                : $this->db->protect_identifiers('students.' . $column) . ' AS ' . $this->db->protect_identifiers($column);
        }

        $this->db->select(implode(', ', $select), false);
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('categories', 'categories.id = students.category_id', 'left');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('student_session.current_status', 'Active');
        if ($classID !== null) {
            $this->db->where('student_session.class_id', $classID);
            if ($sectionID !== null) {
                $this->db->where('student_session.section_id', $sectionID);
            }
        }
        $this->db->group_by('students.id');
        $this->db->order_by(self::JOINED_COLUMNS['class'], 'ASC', false);
        $this->db->order_by(self::JOINED_COLUMNS['section'], 'ASC', false);
        $this->db->order_by('students.firstname', 'ASC');

        return $this->db->get()->result_array();
    }
}
