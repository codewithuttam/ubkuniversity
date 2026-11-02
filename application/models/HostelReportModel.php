<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Read-only aggregation queries backing section 39's report set. Reports
 * that are just a filtered listing of an existing table (Attendance,
 * Leave, Outpass, Complaint, Visitor, Inventory, Exit, Transfer) reuse
 * the *Model::search()/list* methods already built for those modules'
 * own controllers instead of being duplicated here - see docs/hostel/README.md.
 */
class HostelReportModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function occupancyReport(int $branchID, ?int $hostelID = null): array
    {
        $this->db->select('hostels.id as hostel_id, hostels.name as hostel_name, hostel_buildings.id as building_id, hostel_buildings.name as building_name, hostel_rooms.id as room_id, hostel_rooms.room_number, hostel_rooms.capacity, hostel_rooms.occupancy, (hostel_rooms.capacity - hostel_rooms.occupancy) as available, ROUND(hostel_rooms.occupancy / GREATEST(hostel_rooms.capacity, 1) * 100, 2) as occupancy_percent', false);
        $this->db->from('hostel_rooms');
        $this->db->join('hostels', 'hostels.id = hostel_rooms.hostel_id', 'left');
        $this->db->join('hostel_buildings', 'hostel_buildings.id = hostel_rooms.building_id', 'left');
        $this->db->where('hostel_rooms.fk_branchID', $branchID);
        if ($hostelID !== null) {
            $this->db->where('hostel_rooms.hostel_id', $hostelID);
        }
        $this->db->order_by('hostels.name, hostel_buildings.name, hostel_rooms.room_number');
        return $this->db->get()->result_array();
    }

    public function bedAvailabilityReport(int $branchID, ?int $hostelID = null): array
    {
        $this->db->select('hostel_beds.*, hostels.name as hostel_name, hostel_buildings.name as building_name, hostel_rooms.room_number');
        $this->db->from('hostel_beds');
        $this->db->join('hostels', 'hostels.id = hostel_beds.hostel_id', 'left');
        $this->db->join('hostel_buildings', 'hostel_buildings.id = hostel_beds.building_id', 'left');
        $this->db->join('hostel_rooms', 'hostel_rooms.id = hostel_beds.room_id', 'left');
        $this->db->where('hostel_beds.fk_branchID', $branchID);
        $this->db->where('hostel_beds.status', 'available');
        if ($hostelID !== null) {
            $this->db->where('hostel_beds.hostel_id', $hostelID);
        }
        return $this->db->get()->result_array();
    }

    public function studentHostelReport(int $branchID, array $filters): array
    {
        $this->db->select('students.id as student_id, students.firstname, students.lastname, students.admission_no, hostel_allocations.session_id, hostels.name as hostel_name, hostel_buildings.name as building_name, hostel_floors.name as floor_name, hostel_rooms.room_number, hostel_beds.bed_number, hostel_allocations.allocation_date as joining_date, hostel_allocations.actual_exit_date as exit_date, hostel_allocations.status');
        $this->db->from('hostel_allocations');
        $this->db->join('students', 'students.id = hostel_allocations.student_id', 'left');
        $this->db->join('hostels', 'hostels.id = hostel_allocations.hostel_id', 'left');
        $this->db->join('hostel_buildings', 'hostel_buildings.id = hostel_allocations.building_id', 'left');
        $this->db->join('hostel_floors', 'hostel_floors.id = hostel_allocations.floor_id', 'left');
        $this->db->join('hostel_rooms', 'hostel_rooms.id = hostel_allocations.room_id', 'left');
        $this->db->join('hostel_beds', 'hostel_beds.id = hostel_allocations.bed_id', 'left');
        $this->db->where('hostel_allocations.fk_branchID', $branchID);
        if (!empty($filters['session_id'])) {
            $this->db->where('hostel_allocations.session_id', (int) $filters['session_id']);
        }
        if (!empty($filters['hostel_id'])) {
            $this->db->where('hostel_allocations.hostel_id', (int) $filters['hostel_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('hostel_allocations.status', $filters['status']);
        }
        $this->db->order_by('hostel_allocations.id', 'desc');
        return $this->db->get()->result_array();
    }

    public function feeReport(int $branchID, string $category, array $filters): array
    {
        $this->db->select('hostel_fee_transactions.*, students.firstname, students.lastname, students.admission_no, hostel_fee_types.name as fee_type_name,
            (hostel_fee_transactions.amount - hostel_fee_transactions.paid_amount - hostel_fee_transactions.discount_amount) as due_amount,
            student_session.class_id, classes.class as class_name, student_session.section_id, sections.section as section_name,
            hostel_allocations.hostel_id, hostels.name as hostel_name, hostel_buildings.name as building_name,
            hostel_floors.name as floor_name, hostel_allocations.room_id, hostel_rooms.room_number,
            hostel_allocations.bed_id, hostel_beds.bed_number');
        $this->db->from('hostel_fee_transactions');
        $this->db->join('students', 'students.id = hostel_fee_transactions.student_id', 'left');
        $this->db->join('hostel_fee_types', 'hostel_fee_types.id = hostel_fee_transactions.fee_type_id', 'left');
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
        $this->db->where('hostel_fee_types.category', $category);
        if (!empty($filters['session_id'])) {
            $this->db->where('hostel_fee_transactions.session_id', (int) $filters['session_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('hostel_fee_transactions.status', $filters['status']);
        }
        $this->db->order_by('hostel_fee_transactions.due_date', 'desc');
        return $this->db->get()->result_array();
    }

    public function depositReport(int $branchID, array $filters): array
    {
        $this->db->select('hostel_security_deposits.*, students.firstname, students.lastname, students.admission_no, (hostel_security_deposits.original_amount - hostel_security_deposits.total_deducted - hostel_security_deposits.total_refunded) as refundable_amount', false);
        $this->db->from('hostel_security_deposits');
        $this->db->join('students', 'students.id = hostel_security_deposits.student_id', 'left');
        $this->db->where('hostel_security_deposits.fk_branchID', $branchID);
        if (!empty($filters['status'])) {
            $this->db->where('hostel_security_deposits.status', $filters['status']);
        }
        $this->db->order_by('hostel_security_deposits.id', 'desc');
        return $this->db->get()->result_array();
    }

    public function depositTransactionReport(int $branchID, string $type): array
    {
        $this->db->select('hostel_security_deposit_transactions.*, students.firstname, students.lastname');
        $this->db->from('hostel_security_deposit_transactions');
        $this->db->join('hostel_security_deposits', 'hostel_security_deposits.id = hostel_security_deposit_transactions.deposit_id', 'left');
        $this->db->join('students', 'students.id = hostel_security_deposits.student_id', 'left');
        $this->db->where('hostel_security_deposit_transactions.fk_branchID', $branchID);
        $this->db->where('hostel_security_deposit_transactions.type', $type);
        $this->db->order_by('hostel_security_deposit_transactions.id', 'desc');
        return $this->db->get()->result_array();
    }

    public function settlementReport(int $branchID, array $filters): array
    {
        $this->db->select('hostel_settlements.*, students.firstname, students.lastname, students.admission_no');
        $this->db->from('hostel_settlements');
        $this->db->join('students', 'students.id = hostel_settlements.student_id', 'left');
        $this->db->where('hostel_settlements.fk_branchID', $branchID);
        if (!empty($filters['status'])) {
            $this->db->where('hostel_settlements.status', $filters['status']);
        }
        $this->db->order_by('hostel_settlements.id', 'desc');
        return $this->db->get()->result_array();
    }
}
