<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelInventoryModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function issuedQuantityForItem(int $branchID, int $itemID): int
    {
        $this->db->select_sum('quantity');
        $this->db->from('hostel_inventory_assignments');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('item_id', $itemID);
        $this->db->where('status', 'issued');
        $row = $this->db->get()->row_array();
        return (int) ($row['quantity'] ?? 0);
    }

    public function findAssignment(int $branchID, int $assignmentID): ?array
    {
        $this->db->select('a.*, i.name AS item_name, i.unit AS item_unit');
        $this->db->from('hostel_inventory_assignments a');
        $this->db->join('hostel_inventory_items i', 'i.id = a.item_id', 'left');
        $this->db->where('a.fk_branchID', $branchID);
        $this->db->where('a.id', $assignmentID);
        $row = $this->db->get()->row_array();
        return $row ?: null;
    }

    // Closes a whole issue. Only a row that is still 'issued' changes, so two quick returns
    // cannot both succeed; false means another request closed it first.
    public function closeIssue(int $branchID, int $assignmentID, array $set): bool
    {
        $this->db->where('id', $assignmentID);
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('status', 'issued');
        $this->db->update('hostel_inventory_assignments', $set);
        return $this->db->affected_rows() === 1;
    }

    // Partial return: the issue keeps the remaining units and the returned units become
    // their own closed row, so stock and history stay correct. Returns the new row id, or 0.
    public function splitReturn(int $branchID, array $issue, int $quantity, array $set): int
    {
        $this->db->trans_start();
        $this->db->set('quantity', 'quantity - ' . $quantity, false);
        $this->db->where('id', (int) $issue['id']);
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('status', 'issued');
        $this->db->where('quantity >', $quantity);
        $this->db->update('hostel_inventory_assignments');
        if ($this->db->affected_rows() !== 1) {
            $this->db->trans_complete();
            return 0;
        }

        $row = array_merge([
            'fk_branchID' => $branchID,
            'item_id' => $issue['item_id'],
            'room_id' => $issue['room_id'],
            'student_id' => $issue['student_id'],
            'allocation_id' => $issue['allocation_id'],
            'quantity' => $quantity,
            'issue_date' => $issue['issue_date'],
            'condition_at_issue' => $issue['condition_at_issue'],
            'created_by' => $issue['created_by'],
        ], $set);
        $this->db->insert('hostel_inventory_assignments', $row);
        $newID = (int) $this->db->insert_id();
        $this->db->trans_complete();

        return $this->db->trans_status() ? $newID : 0;
    }

    public function hasAssignments(int $branchID, int $itemID): bool
    {
        $this->db->from('hostel_inventory_assignments');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('item_id', $itemID);
        return $this->db->count_all_results() > 0;
    }

    // Item master with how many units are currently out (issued) and still available.
    public function itemList(int $branchID, int $hostelID = 0): array
    {
        $this->db->select('i.*, COALESCE(SUM(CASE WHEN a.status = \'issued\' THEN a.quantity ELSE 0 END), 0) AS issued_quantity', false);
        $this->db->from('hostel_inventory_items i');
        $this->db->join('hostel_inventory_assignments a', 'a.item_id = i.id AND a.fk_branchID = i.fk_branchID', 'left');
        $this->db->where('i.fk_branchID', $branchID);
        if ($hostelID > 0) {
            $this->db->where('i.hostel_id', $hostelID);
        }
        $this->db->group_by('i.id');
        $this->db->order_by('i.name', 'asc');
        $rows = $this->db->get()->result_array();
        foreach ($rows as &$row) {
            $row['issued_quantity'] = (int) $row['issued_quantity'];
            $row['available_quantity'] = max(0, (int) $row['total_quantity'] - $row['issued_quantity']);
        }
        return $rows;
    }

    public function pendingForAllocation(int $branchID, int $allocationID): array
    {
        $this->db->select('hostel_inventory_assignments.*, hostel_inventory_items.name as item_name');
        $this->db->from('hostel_inventory_assignments');
        $this->db->join('hostel_inventory_items', 'hostel_inventory_items.id = hostel_inventory_assignments.item_id', 'left');
        $this->db->where('hostel_inventory_assignments.fk_branchID', $branchID);
        $this->db->where('hostel_inventory_assignments.allocation_id', $allocationID);
        $this->db->where('hostel_inventory_assignments.status', 'issued');
        return $this->db->get()->result_array();
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->applyFilters($branchID, $filters);
        $this->db->order_by('hostel_inventory_assignments.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, array $filters): int
    {
        $this->applyFilters($branchID, $filters);
        return $this->db->get()->num_rows();
    }

    // An issue may carry only room_id, only allocation_id, or only student_id, so location and
    // student are resolved from the issue row first, then from the linked allocation, then the item.
    private function applyFilters(int $branchID, array $filters): void
    {
        $sessionID = (int) ($filters['session_id'] ?? 0);
        $sessionCond = $sessionID > 0 ? ' AND ss.session_id = ' . $sessionID : '';

        $this->db->select('hostel_inventory_assignments.*,
            hostel_inventory_items.name as item_name, hostel_inventory_items.category as item_category,
            hostel_inventory_items.unit as item_unit,
            COALESCE(hostel_inventory_assignments.student_id, hostel_allocations.student_id) as resolved_student_id,
            students.firstname, students.lastname, CONCAT_WS(" ", students.firstname, students.lastname) as student_name,
            students.admission_no, students.roll_no, students.father_name, students.mobileno,
            student_session.class_id, classes.class as class_name, student_session.section_id, sections.section as section_name,
            hostels.id as hostel_id, hostels.name as hostel_name,
            hostel_buildings.id as building_id, hostel_buildings.name as building_name,
            hostel_floors.id as floor_id, hostel_floors.name as floor_name,
            hostel_rooms.id as resolved_room_id, hostel_rooms.room_number,
            hostel_beds.id as bed_id, hostel_beds.bed_number,
            hostel_allocations.allocation_date, hostel_allocations.status as allocation_status', false);
        $this->db->from('hostel_inventory_assignments');
        $this->db->join('hostel_inventory_items', 'hostel_inventory_items.id = hostel_inventory_assignments.item_id', 'left');
        $this->db->join('hostel_allocations', 'hostel_allocations.id = hostel_inventory_assignments.allocation_id', 'left');
        $this->db->join('hostel_rooms', 'hostel_rooms.id = COALESCE(hostel_inventory_assignments.room_id, hostel_allocations.room_id)', 'left', false);
        $this->db->join('hostels', 'hostels.id = COALESCE(hostel_rooms.hostel_id, hostel_allocations.hostel_id, hostel_inventory_items.hostel_id)', 'left', false);
        $this->db->join('hostel_buildings', 'hostel_buildings.id = COALESCE(hostel_rooms.building_id, hostel_allocations.building_id)', 'left', false);
        $this->db->join('hostel_floors', 'hostel_floors.id = COALESCE(hostel_rooms.floor_id, hostel_allocations.floor_id)', 'left', false);
        $this->db->join('hostel_beds', 'hostel_beds.id = hostel_allocations.bed_id', 'left');
        $this->db->join('students', 'students.id = COALESCE(hostel_inventory_assignments.student_id, hostel_allocations.student_id)', 'left', false);
        $this->db->join(
            'student_session',
            'student_session.id = (SELECT MAX(ss.id) FROM student_session ss WHERE ss.student_id = students.id' . $sessionCond . ')',
            'left',
            false
        );
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->where('hostel_inventory_assignments.fk_branchID', $branchID);
        if (!empty($filters['room_id'])) {
            $this->db->where('hostel_rooms.id', (int) $filters['room_id']);
        }
        if (!empty($filters['student_id'])) {
            $this->db->where('students.id', (int) $filters['student_id']);
        }
        if (!empty($filters['hostel_id'])) {
            $this->db->where('hostels.id', (int) $filters['hostel_id']);
        }
        if (!empty($filters['building_id'])) {
            $this->db->where('hostel_buildings.id', (int) $filters['building_id']);
        }
        if (!empty($filters['item_id'])) {
            $this->db->where('hostel_inventory_assignments.item_id', (int) $filters['item_id']);
        }
        if (!empty($filters['status'])) {
            $this->db->where('hostel_inventory_assignments.status', $filters['status']);
        }
    }
}
