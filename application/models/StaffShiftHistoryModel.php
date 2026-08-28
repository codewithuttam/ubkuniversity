<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Effective-dated staff -> shift assignment history. staff.shift_id
 * always holds the *current* assignment (existing screens/exports stay
 * untouched); this table is the append-only record of every shift a
 * staff member has ever been assigned to, so AttendanceService can
 * resolve "which shift was this staff on, on date X" without ever
 * rewriting history when a staff member is moved to a different shift.
 */
class StaffShiftHistoryModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    /**
     * The assignment in force on $date.
     *
     * @return array<string,mixed>|null
     */
    public function resolveApplicable(int $branchID, int $staffID, string $date): ?array
    {
        $row = $this->db
            ->where('fk_branchID', $branchID)
            ->where('staff_id', $staffID)
            ->where('effective_from <=', $date)
            ->group_start()
                ->where('effective_to IS NULL', null, false)
                ->or_where('effective_to >=', $date)
            ->group_end()
            ->order_by('effective_from', 'DESC')
            ->limit(1)
            ->get('staff_shift_history')
            ->row_array();

        return $row !== null && $row !== [] ? $row : null;
    }

    /**
     * Earliest recorded assignment - fallback for attendance dates that
     * predate every recorded history row for this staff member.
     *
     * @return array<string,mixed>|null
     */
    public function getEarliest(int $branchID, int $staffID): ?array
    {
        $row = $this->db
            ->where('fk_branchID', $branchID)
            ->where('staff_id', $staffID)
            ->order_by('effective_from', 'ASC')
            ->limit(1)
            ->get('staff_shift_history')
            ->row_array();

        return $row !== null && $row !== [] ? $row : null;
    }

    /**
     * The currently open (effective_to IS NULL) assignment.
     *
     * @return array<string,mixed>|null
     */
    public function getCurrentOpen(int $branchID, int $staffID): ?array
    {
        $row = $this->db
            ->where('fk_branchID', $branchID)
            ->where('staff_id', $staffID)
            ->where('effective_to IS NULL', null, false)
            ->order_by('effective_from', 'DESC')
            ->limit(1)
            ->get('staff_shift_history')
            ->row_array();

        return $row !== null && $row !== [] ? $row : null;
    }

    /**
     * Closes whatever assignment is currently open (if any) and opens a
     * new one starting at $effectiveFrom. No-op (returns false, no
     * write) when the staff member is already on $newShiftID as of the
     * open assignment - editstaffbasicdetails() must not create
     * duplicate history when nothing actually changed.
     *
     * Only handles the well-defined case of extending/closing the
     * currently-open period: $effectiveFrom must not fall before the
     * open assignment's own effective_from, since splitting an
     * already-closed historical period is out of scope here.
     *
     * @return array{changed:bool,error?:string}
     */
    public function changeAssignment(int $branchID, int $staffID, int $newShiftID, string $effectiveFrom, ?int $createdBy): array
    {
        $current = $this->getCurrentOpen($branchID, $staffID);

        if ($current !== null && (int) $current['shift_id'] === $newShiftID) {
            return ['changed' => false];
        }

        if ($current !== null && $effectiveFrom < $current['effective_from']) {
            return ['changed' => false, 'error' => 'shift_effective_from cannot be earlier than the current assignment\'s effective_from (' . $current['effective_from'] . ').'];
        }

        $this->db->trans_start();

        if ($current !== null) {
            $newEffectiveTo = date('Y-m-d', strtotime($effectiveFrom . ' -1 day'));
            // Same-day change: close the just-started period on its own
            // start date instead of producing effective_to < effective_from.
            if ($newEffectiveTo < $current['effective_from']) {
                $newEffectiveTo = $current['effective_from'];
            }
            $this->closeAssignment((int) $current['id'], $newEffectiveTo);
        }

        $this->db->insert('staff_shift_history', [
            'fk_branchID'    => $branchID,
            'staff_id'       => $staffID,
            'shift_id'       => $newShiftID,
            'effective_from' => $effectiveFrom,
            'effective_to'   => null,
            'created_by'     => $createdBy
        ]);

        $this->db->trans_complete();

        return ['changed' => true];
    }

    public function closeAssignment(int $id, string $effectiveTo): void
    {
        $this->db->where('id', $id)->update('staff_shift_history', ['effective_to' => $effectiveTo]);
    }

    /**
     * @param array<string,mixed> $data
     */
    public function createAssignment(array $data): int
    {
        $this->db->insert('staff_shift_history', $data);

        return (int) $this->db->insert_id();
    }
}
