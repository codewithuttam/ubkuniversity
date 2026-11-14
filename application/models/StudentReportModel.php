<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Read-only queries for the Student Report page (Report > Student Report):
 * a filtered student list for one session, plus the values for its filter
 * dropdowns. Same base rules as the Student list screen - students of the
 * branch (students.created_by) with a student_session row for the session.
 *
 * Docs: docs/api/student-report.md
 */
class StudentReportModel extends CI_Model
{
    /**
     * Every column the report can show: key => [label, SQL expression].
     * Aadhaar, passwords, tokens and app keys are deliberately not here.
     */
    public const COLUMNS = [
        'admission_no'   => ['Admission No', 's.admission_no'],
        'roll_no'        => ['Roll No', 's.roll_no'],
        'student_name'   => ['Student Name', "TRIM(CONCAT(IFNULL(s.firstname, ''), ' ', IFNULL(s.lastname, '')))"],
        'class'          => ['Class', 'c.class'],
        'section'        => ['Section', 'sec.section'],
        'gender'         => ['Gender', 's.gender'],
        'dob'            => ['Date of Birth', 's.dob'],
        'category'       => ['Category', 's.caste'],
        'fee_category'   => ['Fees Category', 'cat.category'],
        'religion'       => ['Religion', 's.religion'],
        'blood_group'    => ['Blood Group', 's.blood_group'],
        'mobile'         => ['Mobile', 's.mobileno'],
        'email'          => ['Email', 's.email'],
        'father_name'    => ['Father Name', 's.father_name'],
        'father_phone'   => ['Father Phone', 's.father_phone'],
        'mother_name'    => ['Mother Name', 's.mother_name'],
        'mother_phone'   => ['Mother Phone', 's.mother_phone'],
        'guardian_name'  => ['Guardian Name', 's.guardian_name'],
        'guardian_phone' => ['Guardian Phone', 's.guardian_phone'],
        'address'        => ['Address', 's.address'],
        'city'           => ['City', 's.city'],
        'state'          => ['State', 's.state'],
        'pincode'        => ['Pincode', 's.pincode'],
        'admission_date' => ['Admission Date', 's.admission_date'],
        'status'         => ['Status', "CASE WHEN s.is_active = 'yes' THEN IFNULL(NULLIF(ss.current_status, ''), 'Active') ELSE 'Left' END"],
    ];

    public const DEFAULT_COLUMNS = [
        'admission_no', 'roll_no', 'student_name', 'class', 'section', 'gender',
        'dob', 'category', 'fee_category', 'father_name', 'mobile', 'status',
    ];

    public function getBranchName(int $branchID): string
    {
        $row = $this->db->select('branch_name')->where('branch_id', $branchID)->get('branch')->row_array();

        return (string) ($row['branch_name'] ?? '');
    }

    /**
     * @param array<int,string> $columns keys of COLUMNS, in output order
     * @param array<string,mixed> $filters validated by the controller
     * @return array<int,array<string,mixed>>
     */
    public function getStudents(int $branchID, int $sessionID, array $columns, array $filters, ?int $limit = null, int $offset = 0): array
    {
        $select = ['s.id AS student_id', 'ss.class_id', 'ss.section_id'];
        foreach ($columns as $key) {
            $select[] = self::COLUMNS[$key][1] . ' AS `' . $key . '`';
        }

        [$where, $binds] = $this->whereClause($branchID, $sessionID, $filters);
        $sql = 'SELECT ' . implode(', ', $select) . $this->fromClause() . $where
            . " ORDER BY ss.class_id IS NULL, ss.class_id, sec.section, s.roll_no, TRIM(CONCAT(IFNULL(s.firstname, ''), ' ', IFNULL(s.lastname, '')))";
        if ($limit !== null) {
            $sql .= ' LIMIT ' . max(0, $offset) . ', ' . max(1, $limit);
        }

        return $this->db->query($sql, $binds)->result_array();
    }

    /**
     * Total matching students plus a count per gender (for the summary chips).
     *
     * @return array{total:int,by_gender:array<string,int>}
     */
    public function getSummary(int $branchID, int $sessionID, array $filters): array
    {
        [$where, $binds] = $this->whereClause($branchID, $sessionID, $filters);
        $rows = $this->db->query(
            "SELECT IFNULL(NULLIF(s.gender, ''), 'Not set') AS gender, COUNT(*) AS n" . $this->fromClause() . $where . ' GROUP BY 1',
            $binds
        )->result_array();

        $byGender = [];
        foreach ($rows as $row) {
            $byGender[$row['gender']] = (int) $row['n'];
        }

        return ['total' => array_sum($byGender), 'by_gender' => $byGender];
    }

    /**
     * @return array<string,mixed>
     */
    public function getFilterOptions(int $branchID): array
    {
        $distinct = function (string $column) use ($branchID): array {
            $rows = $this->db->query(
                "SELECT DISTINCT TRIM($column) AS v FROM students WHERE created_by = ? AND TRIM(IFNULL($column, '')) <> '' ORDER BY v",
                [$branchID]
            )->result_array();

            return array_column($rows, 'v');
        };

        $toOptions = static function (array $rows, string $label): array {
            $out = [];
            foreach ($rows as $row) {
                $out[] = ['id' => (int) $row['id'], 'name' => trim((string) $row[$label])];
            }

            return $out;
        };

        return [
            'sessions'       => $toOptions($this->db->select('id, name')->order_by('id', 'ASC')->get('academy_years')->result_array(), 'name'),
            'classes'        => $toOptions($this->db->select('id, class')->where('fk_branchID', $branchID)->order_by('id', 'ASC')->get('classes')->result_array(), 'class'),
            'sections'       => $toOptions($this->db->select('id, section')->where('fk_branchID', $branchID)->order_by('id', 'ASC')->get('sections')->result_array(), 'section'),
            'fee_categories' => $toOptions($this->db->select('id, category')->where('fk_branchID', $branchID)->where('is_active', 'yes')->order_by('id', 'ASC')->get('categories')->result_array(), 'category'),
            'religions'      => $distinct('religion'),
            'blood_groups'   => $distinct('blood_group'),
        ];
    }

    private function fromClause(): string
    {
        return ' FROM students s
                JOIN student_session ss ON ss.id = (
                    SELECT MAX(ss2.id) FROM student_session ss2
                    WHERE ss2.student_id = s.id AND ss2.session_id = ?
                )
                LEFT JOIN classes c ON c.id = ss.class_id
                LEFT JOIN sections sec ON sec.id = ss.section_id
                LEFT JOIN categories cat ON cat.id = s.category_id';
    }

    /**
     * @return array{0:string,1:array<int,mixed>} WHERE sql (incl. keyword) and binds (session first, for fromClause)
     */
    private function whereClause(int $branchID, int $sessionID, array $filters): array
    {
        $sql = ' WHERE s.created_by = ?';
        $binds = [$sessionID, $branchID];

        if ($filters['status'] === 'active') {
            $sql .= " AND s.is_active = 'yes'";
        } elseif ($filters['status'] === 'left') {
            $sql .= " AND s.is_active <> 'yes'";
        }

        $exact = [
            'class_id'        => 'ss.class_id',
            'section_id'      => 'ss.section_id',
            'gender'          => 's.gender',
            'caste'           => 's.caste',
            'fee_category_id' => 's.category_id',
            'religion'        => 'TRIM(s.religion)',
            'blood_group'     => 'TRIM(s.blood_group)',
        ];
        foreach ($exact as $key => $column) {
            if ($filters[$key] !== null) {
                $sql .= " AND $column = ?";
                $binds[] = $filters[$key];
            }
        }

        if ($filters['admission_from'] !== null) {
            $sql .= ' AND s.admission_date >= ?';
            $binds[] = $filters['admission_from'];
        }
        if ($filters['admission_to'] !== null) {
            $sql .= ' AND s.admission_date <= ?';
            $binds[] = $filters['admission_to'];
        }

        if ($filters['search'] !== null) {
            $like = '%' . $this->db->escape_like_str($filters['search']) . '%';
            $sql .= " AND (CONCAT(IFNULL(s.firstname, ''), ' ', IFNULL(s.lastname, '')) LIKE ? ESCAPE '!'
                      OR s.admission_no LIKE ? ESCAPE '!' OR CAST(s.roll_no AS CHAR) LIKE ? ESCAPE '!'
                      OR s.mobileno LIKE ? ESCAPE '!' OR s.father_name LIKE ? ESCAPE '!' OR s.guardian_phone LIKE ? ESCAPE '!')";
            array_push($binds, $like, $like, $like, $like, $like, $like);
        }

        return [$sql, $binds];
    }
}
