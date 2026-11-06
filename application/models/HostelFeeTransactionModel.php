<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelFeeTransactionModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function periodExists(int $allocationID, int $feeTypeID, string $billingPeriodStart): bool
    {
        $this->db->select('id');
        $this->db->from('hostel_fee_transactions');
        $this->db->where('allocation_id', $allocationID);
        $this->db->where('fee_type_id', $feeTypeID);
        $this->db->where('billing_period_start', $billingPeriodStart);
        return $this->db->get()->num_rows() > 0;
    }

    public function insertTransaction(array $data): int
    {
        $this->db->insert('hostel_fee_transactions', $data);
        return (int) $this->db->insert_id();
    }

    public function updatePayment(int $id, float $paidAmount, string $status, array $extra = []): void
    {
        $this->db->where('id', $id);
        $this->db->update('hostel_fee_transactions', ['paid_amount' => $paidAmount, 'status' => $status] + $extra);
    }

    /** Regular (rate-card) fees already generated for an allocation, ignoring cancelled ones. */
    public function countGeneratedFees(int $branchID, int $allocationID): int
    {
        $this->db->select('id');
        $this->db->from('hostel_fee_transactions');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('allocation_id', $allocationID);
        $this->db->where('entry_type', 'fee');
        $this->db->where('status !=', 'cancelled');
        return $this->db->get()->num_rows();
    }

    /**
     * The allocation's opening-balance row, locked FOR UPDATE (call inside
     * a transaction).
     */
    public function openingBalanceForAllocation(int $branchID, int $allocationID): ?array
    {
        $row = $this->db
            ->query(
                "SELECT * FROM hostel_fee_transactions WHERE fk_branchID = ? AND allocation_id = ? AND entry_type = 'opening_balance' LIMIT 1 FOR UPDATE",
                [$branchID, $allocationID]
            )
            ->row_array();
        return $row ?: null;
    }

    /**
     * Sums outstanding (amount - paid_amount - discount_amount) for an allocation, grouped by
     * fee category ('recurring'/'mess'/'admission'/'other'), for
     * settlement computation.
     */
    public function outstandingByCategoryForAllocation(int $branchID, int $allocationID): array
    {
        $this->db->select('hostel_fee_types.category, SUM(hostel_fee_transactions.amount - hostel_fee_transactions.paid_amount - hostel_fee_transactions.discount_amount) as outstanding', false);
        $this->db->from('hostel_fee_transactions');
        $this->db->join('hostel_fee_types', 'hostel_fee_types.id = hostel_fee_transactions.fee_type_id', 'left');
        $this->db->where('hostel_fee_transactions.fk_branchID', $branchID);
        $this->db->where('hostel_fee_transactions.allocation_id', $allocationID);
        $this->db->where_in('hostel_fee_transactions.status', ['pending', 'partial']);
        $this->db->group_by('hostel_fee_types.category');
        $rows = $this->db->get()->result_array();

        $totals = ['admission' => 0.0, 'recurring' => 0.0, 'mess' => 0.0, 'other' => 0.0];
        foreach ($rows as $row) {
            $totals[$row['category']] = (float) $row['outstanding'];
        }
        return $totals;
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_fee_transactions.due_date', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, array $filters): int
    {
        $this->applyFilters($branchID, $filters);
        return $this->db->get()->num_rows();
    }

    private function applyFilters(int $branchID, array $filters): void
    {
        $this->db->select('hostel_fee_transactions.*, hostel_fee_types.name as fee_type_name, hostel_fee_types.category,
            (hostel_fee_transactions.amount - hostel_fee_transactions.paid_amount - hostel_fee_transactions.discount_amount) as due_amount,
            students.firstname, students.lastname, CONCAT_WS(" ", students.firstname, students.lastname) as student_name,
            students.admission_no, students.roll_no, students.ec_no, students.gender, students.father_name,
            students.mobileno, students.guardian_phone, students.image as student_image,
            student_session.id as student_session_id, student_session.class_id, classes.class as class_name, student_session.section_id, sections.section as section_name,
            hostel_allocations.hostel_id, hostels.name as hostel_name, hostel_buildings.name as building_name,
            hostel_floors.name as floor_name, hostel_allocations.room_id, hostel_rooms.room_number,
            hostel_allocations.bed_id, hostel_beds.bed_number', false);
        $this->db->from('hostel_fee_transactions');
        $this->db->join('hostel_fee_types', 'hostel_fee_types.id = hostel_fee_transactions.fee_type_id', 'left');
        $this->db->join('students', 'students.id = hostel_fee_transactions.student_id', 'left');
        // student_session can hold duplicate rows for a student/session; take the latest one so fee rows are not repeated.
        $this->db->join(
            'student_session',
            'student_session.id = (SELECT MAX(ss.id) FROM student_session ss WHERE ss.student_id = hostel_fee_transactions.student_id AND ss.session_id = hostel_fee_transactions.session_id)',
            'left',
            false
        );
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('hostel_allocations', 'hostel_allocations.id = hostel_fee_transactions.allocation_id', 'left');
        $this->db->join('hostels', 'hostels.id = hostel_allocations.hostel_id', 'left');
        $this->db->join('hostel_buildings', 'hostel_buildings.id = hostel_allocations.building_id', 'left');
        $this->db->join('hostel_floors', 'hostel_floors.id = hostel_allocations.floor_id', 'left');
        $this->db->join('hostel_rooms', 'hostel_rooms.id = hostel_allocations.room_id', 'left');
        $this->db->join('hostel_beds', 'hostel_beds.id = hostel_allocations.bed_id', 'left');
        $this->db->where('hostel_fee_transactions.fk_branchID', $branchID);
        if (!empty($filters['session_id'])) {
            $this->db->where('hostel_fee_transactions.session_id', (int) $filters['session_id']);
        }
        if (!empty($filters['fee_transaction_id'])) {
            $this->db->where('hostel_fee_transactions.id', (int) $filters['fee_transaction_id']);
        }
        if (!empty($filters['student_id'])) {
            $this->db->where('hostel_fee_transactions.student_id', (int) $filters['student_id']);
        }
        if (!empty($filters['allocation_id'])) {
            $this->db->where('hostel_fee_transactions.allocation_id', (int) $filters['allocation_id']);
        }
        if (!empty($filters['status'])) {
            // 'due' = everything still owed (pending + partial).
            if ($filters['status'] === 'due') {
                $this->db->where_in('hostel_fee_transactions.status', ['pending', 'partial']);
            } else {
                $this->db->where('hostel_fee_transactions.status', $filters['status']);
            }
        }
        if (!empty($filters['entry_type'])) {
            $this->db->where('hostel_fee_transactions.entry_type', $filters['entry_type']);
        }
        if (!empty($filters['fee_type_id'])) {
            $this->db->where('hostel_fee_transactions.fee_type_id', (int) $filters['fee_type_id']);
        }
        if (!empty($filters['category'])) {
            $this->db->where('hostel_fee_types.category', $filters['category']);
        }
        if (!empty($filters['hostel_id'])) {
            $this->db->where('hostel_allocations.hostel_id', (int) $filters['hostel_id']);
        }
        if (!empty($filters['room_id'])) {
            $this->db->where('hostel_allocations.room_id', (int) $filters['room_id']);
        }
        // Date range is on due_date (the fee's due date), not on payment date.
        if (!empty($filters['from_date'])) {
            $this->db->where('hostel_fee_transactions.due_date >=', $filters['from_date']);
        }
        if (!empty($filters['to_date'])) {
            $this->db->where('hostel_fee_transactions.due_date <=', $filters['to_date']);
        }
        if (!empty($filters['class_id'])) {
            $this->db->where('student_session.class_id', (int) $filters['class_id']);
        }
        if (!empty($filters['section_id'])) {
            $this->db->where('student_session.section_id', (int) $filters['section_id']);
        }
        if (!empty($filters['student_name'])) {
            $name = $this->db->escape_like_str(trim($filters['student_name']));
            $this->db->where(
                "(CONCAT_WS(' ', students.firstname, students.lastname) LIKE '%{$name}%' ESCAPE '!'"
                . " OR students.admission_no LIKE '%{$name}%' ESCAPE '!'"
                . " OR students.roll_no LIKE '%{$name}%' ESCAPE '!'"
                . " OR students.ec_no LIKE '%{$name}%' ESCAPE '!')",
                null,
                false
            );
        }
    }
}
