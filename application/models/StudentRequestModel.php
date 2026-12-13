<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Data access for student requests (tenant migration 20261212_031):
 * student_requests, student_request_types, student_request_categories, and
 * the rows they link to in other modules (certificate_requests /
 * certificate_issued, hostel_leaves, complaint_type, hostel_leave_types,
 * scholarship_openings). Business rules live in StudentRequestService.
 */
class StudentRequestModel extends CI_Model
{
    public const TYPES = ['bonafide', 'transfer', 'character', 'feedback', 'grievance', 'scholarship', 'hostel_leave'];
    public const CERTIFICATE_TYPES = ['bonafide', 'transfer', 'character'];

    /** @var array<string,bool> */
    private array $tableCache = [];

    public function hasTable(string $table): bool
    {
        if (!isset($this->tableCache[$table])) {
            $this->tableCache[$table] = $this->db->query('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1', [$table])->num_rows() > 0;
        }

        return $this->tableCache[$table];
    }

    // ------------------------------------------------------------------
    // Types and categories
    // ------------------------------------------------------------------

    /**
     * Per type settings for a branch: the branch row where one exists, else
     * the system row (fk_branchID 0).
     *
     * @return array<string,array{type:string,enabled:bool,fee:float,note:?string,branch_row:bool}>
     */
    public function typeSettings(int $branchId): array
    {
        $rows = $this->db->select('fk_branchID, type, enabled, fee, note')
            ->from('student_request_types')
            ->where_in('fk_branchID', [0, $branchId])
            ->order_by('fk_branchID', 'ASC')
            ->get()->result_array();
        $out = [];
        foreach (self::TYPES as $type) {
            $out[$type] = ['type' => $type, 'enabled' => true, 'fee' => 0.0, 'note' => null, 'branch_row' => false];
        }
        foreach ($rows as $row) {
            $out[$row['type']] = [
                'type'       => $row['type'],
                'enabled'    => (int) $row['enabled'] === 1,
                'fee'        => (float) $row['fee'],
                'note'       => $row['note'],
                'branch_row' => (int) $row['fk_branchID'] === $branchId,
            ];
        }

        return $out;
    }

    public function saveTypeSetting(int $branchId, string $type, bool $enabled, float $fee, ?string $note, int $userId): void
    {
        $this->db->query(
            'INSERT INTO student_request_types (fk_branchID, type, enabled, fee, note, updated_by) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), fee = VALUES(fee), note = VALUES(note), updated_by = VALUES(updated_by)',
            [$branchId, $type, $enabled ? 1 : 0, $fee, $note, $userId]
        );
    }

    /**
     * Categories a student picks from. Certificate and feedback types use
     * student_request_categories (the branch's own rows once it has any for
     * that type, else the system rows); grievance uses the Front Office
     * complaint types; hostel leave uses the hostel leave types.
     *
     * @return list<array{id:int,name:string}>
     */
    public function categories(int $branchId, string $type, bool $activeOnly = true): array
    {
        if ($type === 'grievance') {
            if (!$this->hasTable('complaint_type')) {
                return [];
            }
            $rows = $this->db->select('id, complaint_type AS name')->from('complaint_type')
                ->where('fk_branchID', $branchId)->order_by('complaint_type', 'ASC')->get()->result_array();

            return $this->idNames($rows);
        }
        if ($type === 'hostel_leave') {
            if (!$this->hasTable('hostel_leave_types')) {
                return [];
            }
            $this->db->select('id, name')->from('hostel_leave_types')->where('fk_branchID', $branchId);
            if ($activeOnly) {
                $this->db->where('status', 'active');
            }

            return $this->idNames($this->db->order_by('name', 'ASC')->get()->result_array());
        }
        if (!in_array($type, ['bonafide', 'transfer', 'character', 'feedback'], true)) {
            return [];
        }
        $owner = $this->db->select('id')->from('student_request_categories')
            ->where('fk_branchID', $branchId)->where('type', $type)->limit(1)->get()->num_rows() > 0 ? $branchId : 0;
        $this->db->select('id, name')->from('student_request_categories')->where('fk_branchID', $owner)->where('type', $type);
        if ($activeOnly) {
            $this->db->where('status', 'active');
        }

        return $this->idNames($this->db->order_by('sort_order', 'ASC')->order_by('name', 'ASC')->get()->result_array());
    }

    /**
     * Staff view of the editable categories (student_request_categories only).
     *
     * @return list<array<string,mixed>>
     */
    public function categoryRows(int $branchId): array
    {
        return $this->db->select('id, fk_branchID, type, name, sort_order, status')
            ->from('student_request_categories')
            ->where_in('fk_branchID', [0, $branchId])
            ->order_by('type', 'ASC')->order_by('fk_branchID', 'DESC')->order_by('sort_order', 'ASC')
            ->get()->result_array();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function categoryRow(int $branchId, int $id): ?array
    {
        $row = $this->db->from('student_request_categories')->where('id', $id)->where('fk_branchID', $branchId)->limit(1)->get()->row_array();

        return $row ?: null;
    }

    /**
     * A branch's first own category for a type replaces the system list, so
     * the system rows are copied first and the staff member edits from there.
     */
    public function copySystemCategories(int $branchId, string $type, int $userId): void
    {
        $this->db->query(
            'INSERT IGNORE INTO student_request_categories (fk_branchID, type, name, sort_order, status, created_by)
             SELECT ?, type, name, sort_order, status, ? FROM student_request_categories s
             WHERE s.fk_branchID = 0 AND s.type = ?
               AND NOT EXISTS (SELECT 1 FROM student_request_categories b WHERE b.fk_branchID = ? AND b.type = ?)',
            [$branchId, $userId, $type, $branchId, $type]
        );
    }

    public function branchHasCategories(int $branchId, string $type): bool
    {
        return $this->db->select('id')->from('student_request_categories')->where('fk_branchID', $branchId)->where('type', $type)->limit(1)->get()->num_rows() > 0;
    }

    /**
     * @param array<string,mixed> $row
     */
    public function insertCategory(array $row): int
    {
        $this->db->insert('student_request_categories', $row);

        return (int) $this->db->insert_id();
    }

    /**
     * @param array<string,mixed> $fields
     */
    public function updateCategory(int $branchId, int $id, array $fields): void
    {
        $this->db->where('id', $id)->where('fk_branchID', $branchId)->update('student_request_categories', $fields);
    }

    public function categoryNameTaken(int $branchId, string $type, string $name, int $exceptId): bool
    {
        return $this->db->select('id')->from('student_request_categories')
            ->where('fk_branchID', $branchId)->where('type', $type)->where('name', $name)->where('id !=', $exceptId)
            ->limit(1)->get()->num_rows() > 0;
    }

    // ------------------------------------------------------------------
    // Requests
    // ------------------------------------------------------------------

    /**
     * @param list<string> $types
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function listForStudent(int $branchId, int $studentId, array $types, int $offset, int $limit): array
    {
        $apply = function () use ($branchId, $studentId, $types): void {
            $this->db->from('student_requests')->where('fk_branchID', $branchId)->where('student_id', $studentId);
            if ($types !== []) {
                $this->db->where_in('type', $types);
            }
        };
        $apply();
        $total = (int) $this->db->count_all_results();
        $apply();
        $rows = $this->db->order_by('created_at', 'DESC')->order_by('id', 'DESC')->limit($limit, $offset)->get()->result_array();

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findForStudent(int $branchId, int $studentId, int $id): ?array
    {
        $row = $this->db->from('student_requests')->where('id', $id)->where('fk_branchID', $branchId)->where('student_id', $studentId)->limit(1)->get()->row_array();

        return $row ?: null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $branchId, int $id, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM student_requests WHERE id = ? AND fk_branchID = ? LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
        $row = $this->db->query($sql, [$id, $branchId])->row_array();

        return $row ?: null;
    }

    /**
     * @param array<string,mixed> $row
     */
    public function insert(array $row): int
    {
        if (!$this->db->insert('student_requests', $row)) {
            return 0;
        }
        $id = (int) $this->db->insert_id();
        $this->db->where('id', $id)->update('student_requests', ['request_no' => sprintf('REQ-%s-%04d', date('Y'), $id)]);

        return $id;
    }

    /**
     * @param array<string,mixed> $fields
     */
    public function update(int $branchId, int $id, array $fields): void
    {
        $this->db->where('id', $id)->where('fk_branchID', $branchId)->update('student_requests', $fields);
    }

    /**
     * Conditional update used for cancel: only succeeds while the row still
     * has the expected status, so a staff decision made a moment earlier wins.
     *
     * @param array<string,mixed> $fields
     */
    public function updateIfStatus(int $branchId, int $id, string $status, array $fields): bool
    {
        $this->db->where('id', $id)->where('fk_branchID', $branchId)->where('status', $status)->update('student_requests', $fields);

        return $this->db->affected_rows() > 0;
    }

    /**
     * Staff list with student name and class.
     *
     * @param array<string,string> $filters type, status, search, student_id, from_date, to_date
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function listForStaff(int $branchId, array $filters, int $offset, int $limit): array
    {
        $apply = function () use ($branchId, $filters): void {
            $this->db->from('student_requests r')
                ->join('students s', 's.id = r.student_id')
                ->join('student_session ss', 'ss.student_id = r.student_id AND ss.session_id = r.session_id', 'left')
                ->join('classes c', 'c.id = ss.class_id', 'left')
                ->join('sections sec', 'sec.id = ss.section_id', 'left')
                ->where('r.fk_branchID', $branchId);
            if (!empty($filters['type'])) {
                $this->db->where_in('r.type', explode(',', $filters['type']));
            }
            if (!empty($filters['status'])) {
                $this->db->where_in('r.status', explode(',', $filters['status']));
            }
            if (!empty($filters['student_id'])) {
                $this->db->where('r.student_id', (int) $filters['student_id']);
            }
            if (!empty($filters['from_date'])) {
                $this->db->where('r.created_at >=', $filters['from_date'] . ' 00:00:00');
            }
            if (!empty($filters['to_date'])) {
                $this->db->where('r.created_at <=', $filters['to_date'] . ' 23:59:59');
            }
            if (!empty($filters['search'])) {
                $this->db->group_start()
                    ->like('r.request_no', $filters['search'])
                    ->or_like('s.admission_no', $filters['search'])
                    ->or_like("CONCAT(s.firstname, ' ', s.lastname)", $filters['search'])
                    ->group_end();
            }
        };
        $apply();
        $total = (int) $this->db->count_all_results();
        $apply();
        $rows = $this->db->select("r.*, TRIM(CONCAT(s.firstname, ' ', IFNULL(s.lastname, ''))) AS student_name, s.admission_no, s.roll_no, c.class, sec.section", false)
            ->order_by('r.created_at', 'DESC')->order_by('r.id', 'DESC')->limit($limit, $offset)->get()->result_array();

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function studentSummary(int $branchId, int $studentId, int $sessionId): ?array
    {
        $row = $this->db->select("s.id, TRIM(CONCAT(s.firstname, ' ', IFNULL(s.lastname, ''))) AS name, s.admission_no, s.roll_no, s.mobileno, s.email, c.class, sec.section", false)
            ->from('students s')
            ->join('student_session ss', 'ss.student_id = s.id AND ss.session_id = ' . (int) $sessionId, 'left')
            ->join('classes c', 'c.id = ss.class_id', 'left')
            ->join('sections sec', 'sec.id = ss.section_id', 'left')
            ->where('s.id', $studentId)->where('s.created_by', $branchId)
            ->limit(1)->get()->row_array();

        return $row ?: null;
    }

    /**
     * The student's class in a session (for scholarship class limits).
     */
    public function studentClassId(int $studentId, int $sessionId): ?int
    {
        $row = $this->db->select('class_id')->from('student_session')->where('student_id', $studentId)->where('session_id', $sessionId)->limit(1)->get()->row_array();

        return $row ? (int) $row['class_id'] : null;
    }

    // ------------------------------------------------------------------
    // Linked records in other modules
    // ------------------------------------------------------------------

    /**
     * @param list<int> $ids
     * @return array<int,array{status:string,remarks:?string,issued_id:?int,issued_status:?string}>
     */
    public function certificateStates(int $branchId, array $ids): array
    {
        if ($ids === [] || !$this->hasTable('certificate_requests')) {
            return [];
        }
        $rows = $this->db->select('r.id, r.status, r.remarks, i.id AS issued_id, i.status AS issued_status')
            ->from('certificate_requests r')
            ->join('certificate_issued i', 'i.request_id = r.id', 'left')
            ->where('r.fk_branchID', $branchId)->where_in('r.id', $ids)
            ->get()->result_array();
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['id']] = [
                'status'        => (string) $row['status'],
                'remarks'       => $row['remarks'],
                'issued_id'     => $row['issued_id'] !== null ? (int) $row['issued_id'] : null,
                'issued_status' => $row['issued_status'],
            ];
        }

        return $out;
    }

    /**
     * @param list<int> $ids
     * @return array<int,array{status:string,remarks:?string}>
     */
    public function hostelLeaveStates(int $branchId, array $ids): array
    {
        if ($ids === [] || !$this->hasTable('hostel_leaves')) {
            return [];
        }
        $rows = $this->db->select('id, status, remarks')->from('hostel_leaves')->where('fk_branchID', $branchId)->where_in('id', $ids)->get()->result_array();
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['id']] = ['status' => (string) $row['status'], 'remarks' => $row['remarks']];
        }

        return $out;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function activeAllocation(int $branchId, int $studentId): ?array
    {
        if (!$this->hasTable('hostel_allocations')) {
            return null;
        }
        $row = $this->db->from('hostel_allocations')->where('fk_branchID', $branchId)->where('student_id', $studentId)
            ->where('status', 'active')->order_by('allocation_date', 'DESC')->limit(1)->get()->row_array();

        return $row ?: null;
    }

    /**
     * @param array<string,mixed> $row
     */
    public function insertHostelLeave(array $row): int
    {
        if (!$this->db->insert('hostel_leaves', $row)) {
            return 0;
        }

        return (int) $this->db->insert_id();
    }

    public function cancelHostelLeave(int $branchId, int $id): bool
    {
        $this->db->where('id', $id)->where('fk_branchID', $branchId)->where('status', 'pending')->update('hostel_leaves', ['status' => 'cancelled']);

        return $this->db->affected_rows() > 0;
    }

    public function hostelLeaveOverlaps(int $branchId, int $studentId, string $from, string $to): bool
    {
        return $this->db->select('id')->from('hostel_leaves')
            ->where('fk_branchID', $branchId)->where('student_id', $studentId)
            ->where_in('status', ['pending', 'approved'])
            ->where('from_date <=', $to)->where('to_date >=', $from)
            ->limit(1)->get()->num_rows() > 0;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function opening(int $branchId, int $id): ?array
    {
        $row = $this->db->from('scholarship_openings')->where('id', $id)->where('fk_branchID', $branchId)->limit(1)->get()->row_array();

        return $row ?: null;
    }

    public function scholarshipGranted(int $branchId, int $studentId, int $openingId): bool
    {
        return $this->db->select('id')->from('student_requests')
            ->where('fk_branchID', $branchId)->where('student_id', $studentId)->where('type', 'scholarship')
            ->where('ref_id', $openingId)->where('status', 'approved')
            ->limit(1)->get()->num_rows() > 0;
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return list<array{id:int,name:string}>
     */
    private function idNames(array $rows): array
    {
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name']], $rows);
    }
}
