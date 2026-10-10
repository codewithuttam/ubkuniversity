<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * attendance_penalty_waivers: admin-removed late / half day / early leave
 * dates. AttendanceService::calculatePenalties() excludes these dates from
 * the matching rule type's occurrence count on every rebuild.
 */
class AttendancePenaltyWaiverModel extends CI_Model
{
    private const TABLE = 'attendance_penalty_waivers';

    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * Penalty calculation skips waivers on a tenant database where the
     * migration hasn't been run yet. Not cached for the same reason as
     * AttendanceSummaryDetailModel::isAvailable() (tenant switching).
     */
    public function isAvailable(): bool
    {
        return $this->db->query('SHOW TABLES LIKE ' . $this->db->escape(self::TABLE))->num_rows() > 0;
    }

    /**
     * @return array<string,array<string,array<string,mixed>>> rule_type => attendance_date => row
     */
    public function getByStaffMonth(int $branchID, int $staffID, int $month, int $year): array
    {
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $staffID);
        $this->db->where('attendance_month', $month);
        $this->db->where('attendance_year', $year);
        $this->db->order_by('attendance_date', 'ASC');

        $byType = [];
        foreach ($this->db->get(self::TABLE)->result_array() as $row) {
            $byType[$row['rule_type']][$row['attendance_date']] = $row;
        }

        return $byType;
    }

    /**
     * Inserts all rows or none.
     *
     * @param array<int,array<string,mixed>> $rows
     */
    public function insertMany(array $rows): bool
    {
        $this->db->trans_start();
        foreach ($rows as $row) {
            $this->db->insert(self::TABLE, $row);
        }
        $this->db->trans_complete();

        return $this->db->trans_status();
    }
}
