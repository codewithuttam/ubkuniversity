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
        $this->db->select('staff_attendance.*, attendence_type.type AS attendance_type_label, staff.name, staff.surname');
        $this->db->from('staff_attendance');
        $this->db->join('attendence_type', self::JOIN_ATTENDANCE_TYPE, 'left');
        $this->db->join('staff', self::JOIN_STAFF, 'left');
        $this->db->order_by('staff_attendance.date', 'DESC');
        $this->db->limit($limit, $offset);
        $items = $this->db->get()->result_array();

        return ['items' => $items, 'total' => $total];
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
     * Same as getByDate() plus staff.department, for the daily report view.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getDailyReport(int $branchID, string $date): array
    {
        return $this->db
            ->select('staff_attendance.*, attendence_type.type AS attendance_type_label, staff.name, staff.surname, staff.department')
            ->from('staff_attendance')
            ->join('attendence_type', self::JOIN_ATTENDANCE_TYPE, 'left')
            ->join('staff', self::JOIN_STAFF, 'left')
            ->where('staff_attendance.fk_branchID', $branchID)
            ->where('staff_attendance.date', $date)
            ->get()
            ->result_array();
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
