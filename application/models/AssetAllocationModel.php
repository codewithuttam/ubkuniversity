<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class AssetAllocationModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    /**
     * students has no fk_branchID column - branch ownership is
     * recorded via students.created_by (verified against the live
     * schema), unlike every other branch-scoped table in this ERP.
     */
    public function studentBelongsToBranch(int $branchID, int $studentID): bool
    {
        $this->db->select('id');
        $this->db->from('students');
        $this->db->where('created_by', $branchID);
        $this->db->where('id', $studentID);
        return $this->db->get()->num_rows() > 0;
    }

    public function activeAllocation(int $branchID, int $assetID): ?array
    {
        $this->db->select('*');
        $this->db->from('asset_allocations');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('asset_id', $assetID);
        $this->db->where('status', 'active');
        $this->db->order_by('id', 'desc');
        $row = $this->db->get()->row_array();
        return $row ?: null;
    }

    public function insertAllocation(array $data): int
    {
        $this->db->insert('asset_allocations', $data);
        return (int) $this->db->insert_id();
    }

    public function closeAllocation(int $allocationID, string $returnDate, ?string $conditionAtReturn, string $remarks): void
    {
        $this->db->where('id', $allocationID);
        $this->db->update('asset_allocations', [
            'status' => 'returned',
            'return_date' => $returnDate,
            'condition_at_return' => $conditionAtReturn,
            'remarks' => $remarks,
        ]);
    }

    public function historyForAsset(int $branchID, int $assetID): array
    {
        $this->db->select('*');
        $this->db->from('asset_allocations');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('asset_id', $assetID);
        $this->db->order_by('id', 'desc');
        return $this->db->get()->result_array();
    }

    public function report(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyReportFilters($branchID, $filters);
        $this->db->order_by('asset_allocations.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countReport(int $branchID, array $filters): int
    {
        $this->applyReportFilters($branchID, $filters);
        return $this->db->get()->num_rows();
    }

    private function applyReportFilters(int $branchID, array $filters): void
    {
        $this->db->select(
            'asset_allocations.*, assets.asset_code, assets.asset_name, ' .
            'department.department_name, asset_locations.name as location_name, ' .
            'CONCAT(staff.name, " ", staff.surname) as staff_name, staff.employee_id, ' .
            'staff.contact_no as staff_contact_no, staff.email as staff_email, ' .
            'staff_department.department_name as staff_department_name, ' .
            'staff_designation.designation as staff_designation, ' .
            'CONCAT(students.firstname, " ", students.lastname) as student_name, ' .
            'students.roll_no as student_roll_no, students.admission_no as student_admission_no, ' .
            'students.mobileno as student_mobile_no'
        );
        $this->db->from('asset_allocations');
        $this->db->join('assets', 'assets.id = asset_allocations.asset_id', 'left');
        $this->db->join('department', 'department.id = asset_allocations.department_id', 'left');
        $this->db->join('asset_locations', 'asset_locations.id = asset_allocations.location_id', 'left');
        $this->db->join('staff', 'staff.id = asset_allocations.staff_id', 'left');
        $this->db->join('department as staff_department', 'staff_department.id = staff.department', 'left');
        $this->db->join('staff_designation', 'staff_designation.id = staff.designation', 'left');
        $this->db->join('students', 'students.id = asset_allocations.student_id', 'left');
        $this->db->where('asset_allocations.fk_branchID', $branchID);

        if (!empty($filters['asset_id'])) {
            $this->db->where('asset_allocations.asset_id', (int) $filters['asset_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('asset_allocations.status', $filters['status']);
        }
        if (!empty($filters['from_date'])) {
            $this->db->where('asset_allocations.allocated_date >=', $filters['from_date']);
        }
        if (!empty($filters['to_date'])) {
            $this->db->where('asset_allocations.allocated_date <=', $filters['to_date']);
        }
    }
}
