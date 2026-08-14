<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Raw read/write access to staff_attendance for the api/staff_attendance
 * module. Filtering and joins live here so the controller only
 * orchestrates request -> response.
 */
class StaffAttendanceModel extends CI_Model
{
    private const JOIN_ATTENDANCE_TYPE = 'attendence_type.id = staff_attendance.staff_attendance_type_id';
    private const JOIN_STAFF = 'staff.id = staff_attendance.staff_id';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * @param array<string,mixed> $filters staff_id, date, from_date, to_date, attendance_type, shift_id
     * @return array{items: array<int,array<string,mixed>>, total: int}
     */
    public function getPaginated(int $branchID, array $filters, int $limit, int $offset): array
    {
        $this->applyFilters($branchID, $filters);
        $total = $this->db->count_all_results('staff_attendance');

        $this->applyFilters($branchID, $filters);
        $this->db->select('staff_attendance.*, attendence_type.type AS attendance_type_label, staff.name, staff.surname,staff_designation.designation');
        $this->db->from('staff_attendance');

        $this->db->join('attendence_type', self::JOIN_ATTENDANCE_TYPE, 'left');
        $this->db->join('staff', self::JOIN_STAFF, 'left');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation');
        $this->db->order_by('staff_attendance.date', 'DESC');
        $this->db->limit($limit, $offset);
        $items = $this->db->get()->result_array();

        return ['items' => $items, 'total' => $total];
    }

    /**
     * All active staff for the branch, left-joined to their staff_attendance
     * row for a single date - so staff who never punched still appear
     * (id/date/intime/outtime/staff_attendance_type_id come back null) instead
     * of being silently dropped by the staff_attendance-anchored query above.
     * Caller (Attendance::list()) fills the null rows in via
     * AttendanceService::calculateAttendanceStatus() so leave/holiday/weekoff
     * are reported correctly and only genuinely unaccounted staff default to
     * Absent.
     *
     * attendance_type filtering isn't supported here: for staff with no row
     * the type is only known after calculateAttendanceStatus() runs per-row,
     * which can't happen before LIMIT/OFFSET without defeating pagination.
     *
     * @param array<string,mixed> $filters staff_id, shift_id
     * @return array{items: array<int,array<string,mixed>>, total: int}
     */
    public function getPaginatedByStaffForDate(int $branchID, string $date, array $filters, int $limit, int $offset): array
    {
        $this->applyStaffFilters($branchID, $filters);
        $total = $this->db->count_all_results('staff');

        $this->applyStaffFilters($branchID, $filters);
        $this->db->select('
            staff.id AS staff_id,
            staff.fk_branchID,
            staff.name,
            staff.surname,
            staff.employee_id,
            COALESCE(staff_attendance.shift_id, staff.shift_id) AS shift_id,
            staff_attendance.id AS id,
            staff_attendance.date,
            staff_attendance.intime,
            staff_attendance.outtime,
            staff_attendance.remark,
            staff_attendance.staff_attendance_type_id,
            attendence_type.type AS attendance_type_label,
            staff_designation.designation
        ', false);
        $this->db->from('staff');
        $this->db->join(
            'staff_attendance',
            'staff_attendance.staff_id = staff.id'
                . ' AND staff_attendance.fk_branchID = staff.fk_branchID'
                . ' AND staff_attendance.date = ' . $this->db->escape($date),
            'left'
        );
        $this->db->join('attendence_type', self::JOIN_ATTENDANCE_TYPE, 'left');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation');
        $this->db->order_by('staff.name', 'ASC');
        $this->db->limit($limit, $offset);
        $items = $this->db->get()->result_array();

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @param array<string,mixed> $filters staff_id, shift_id
     */
    private function applyStaffFilters(int $branchID, array $filters): void
    {
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('staff.status', 'active');
        $this->db->join('roles', 'roles.id = staff.fk_roleid', 'left');
        $this->db->where('roles.is_active', 1);

        if (!empty($filters['staff_id'])) {
            $this->db->where('staff.id', (int) $filters['staff_id']);
        }
        if (!empty($filters['shift_id'])) {
            $this->db->where('staff.shift_id', (int) $filters['shift_id']);
        }
    }

    /**
     * Active staff for the branch with no staff_attendance row at all for
     * the date - the candidate set for an Absent list. Whether each
     * candidate is actually Absent (vs Leave/Holiday/Week Off) still has
     * to be resolved by AttendanceService::calculateAttendanceStatus()
     * per row in the caller, same as getPaginatedByStaffForDate() - see
     * that method's docblock for why classification can't happen in SQL
     * before LIMIT/OFFSET.
     *
     * @param array<string,mixed> $filters staff_id, shift_id
     * @return array<int,array<string,mixed>>
     */
    public function getStaffWithoutAttendanceForDate(int $branchID, string $date, array $filters): array
    {
        $this->applyStaffFilters($branchID, $filters);
        $this->db->where(
            'NOT EXISTS (SELECT 1 FROM staff_attendance sa WHERE sa.staff_id = staff.id'
                . ' AND sa.fk_branchID = staff.fk_branchID AND sa.date = ' . $this->db->escape($date) . ')',
            null,
            false
        );
        $this->db->select('
            staff.id AS staff_id,
            staff.name,
            staff.surname,
            staff.employee_id,
            staff.shift_id,
            staff_designation.designation
        ', false);
        $this->db->from('staff');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation', 'left');
        $this->db->order_by('staff.name', 'ASC');

        return $this->db->get()->result_array();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getByDate(int $branchID, string $date): array
    {
        return $this->db
            ->select('staff_attendance.*, attendence_type.type AS attendance_type_label, staff.name, staff.surname')
            ->from('staff_attendance')
            ->join('attendence_type', self::JOIN_ATTENDANCE_TYPE, 'left')
            ->join('staff', self::JOIN_STAFF, 'left')
            ->where('staff_attendance.fk_branchID', $branchID)
            ->where('staff_attendance.date', $date)
            ->get()
            ->result_array();
    }

    /**
     * Staff-anchored daily report: every active staff member for the
     * branch appears for the date, left-joined to their
     * staff_attendance row (columns come back null when no row exists),
     * with department/designation names resolved. Caller classifies the
     * null rows (leave/week-off/holiday/absent) - mirrors the same
     * left-join + classify pattern as getPaginatedByStaffForDate().
     *
     * @return array<int,array<string,mixed>>
     */
    public function getStaffForDailyReport(int $branchID, string $date): array
    {
        $this->db->select('
            staff.id AS staff_id,
            staff.name,
            staff.surname,
            department.department_name AS department,
            staff_designation.designation AS designation,
            staff_attendance.id AS attendance_id,
            staff_attendance.intime,
            staff_attendance.outtime,
            staff_attendance.staff_attendance_type_id,
            attendence_type.type AS attendance_type_label
        ', false);
        $this->db->from('staff');
        $this->db->join('roles', 'roles.id = staff.fk_roleid', 'left');
        $this->db->join('department', 'department.id = staff.department', 'left');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation', 'left');
        $this->db->join(
            'staff_attendance',
            'staff_attendance.staff_id = staff.id'
                . ' AND staff_attendance.fk_branchID = staff.fk_branchID'
                . ' AND staff_attendance.date = ' . $this->db->escape($date),
            'left'
        );
        $this->db->join('attendence_type', self::JOIN_ATTENDANCE_TYPE, 'left');
        $this->db->where('staff.fk_branchID', $branchID);
        $this->db->where('staff.status', 'active');
        $this->db->where('roles.is_active', 1);
        $this->db->order_by('staff.name', 'ASC');

        return $this->db->get()->result_array();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function getByStaff(int $branchID, int $staffId, ?string $fromDate, ?string $toDate): array
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffId);
        if (!empty($fromDate)) {
            $this->db->where('date >=', $fromDate);
        }
        if (!empty($toDate)) {
            $this->db->where('date <=', $toDate);
        }
        $this->db->order_by('date', 'DESC');

        return $this->db->get('staff_attendance')->result_array();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findById(int $branchID, int $id): ?array
    {
        $row = $this->db
            ->select('staff_attendance.*, attendence_type.type AS attendance_type_label')
            ->from('staff_attendance')
            ->join('attendence_type', self::JOIN_ATTENDANCE_TYPE, 'left')
            ->where('staff_attendance.id', $id)
            ->where('staff_attendance.fk_branchID', $branchID)
            ->get()

            ->row_array();
        return $row !== [] && $row !== null ? $row : null;
    }

    /**
     * @param array<string,mixed> $data
     */
    public function updateRecord(int $id, array $data): void
    {
        if ($data === []) {
            return;
        }

        $this->db->where('id', $id);
        $this->db->update('staff_attendance', $data);
    }

    /**
     * @param array<string,mixed> $filters
     */
    private function applyFilters(int $branchID, array $filters): void
    {
        $this->db->where('staff_attendance.fk_branchID', $branchID);

        if (!empty($filters['staff_id'])) {
            $this->db->where('staff_attendance.staff_id', (int) $filters['staff_id']);
        }
        if (!empty($filters['date'])) {
            $this->db->where('staff_attendance.date', $filters['date']);
        }
        if (!empty($filters['from_date'])) {
            $this->db->where('staff_attendance.date >=', $filters['from_date']);
        }
        if (!empty($filters['to_date'])) {
            $this->db->where('staff_attendance.date <=', $filters['to_date']);
        }
        if (!empty($filters['attendance_type'])) {
            $this->db->where('staff_attendance.staff_attendance_type_id', (int) $filters['attendance_type']);
        }
        if (!empty($filters['shift_id'])) {
            $this->db->where('staff_attendance.shift_id', (int) $filters['shift_id']);
        }
    }
}
