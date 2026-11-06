<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelFeeReceiptModel extends CI_Model
{
    public const RECEIPT_PREFIX = 'HST/';

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    /**
     * Next per-branch receipt sequence. Must be called inside the caller's
     * transaction: FOR UPDATE locks the branch's latest receipt row so two
     * concurrent collections cannot take the same number (the unique key on
     * (fk_branchID, receipt_seq) is the backstop).
     */
    public function nextSequence(int $branchID): int
    {
        $row = $this->db
            ->query('SELECT receipt_seq FROM hostel_fee_receipts WHERE fk_branchID = ? ORDER BY receipt_seq DESC LIMIT 1 FOR UPDATE', [$branchID])
            ->row_array();
        return $row ? (int) $row['receipt_seq'] + 1 : 1;
    }

    /** hostel_fee_receipts.receipt_no column size */
    private const RECEIPT_NO_MAX_LENGTH = 30;

    /**
     * School prefix (fee_receipt_info.receipt_prefix) + HST/ + sequence,
     * e.g. UBK/2026/HST/000013. Without a school prefix: HST/000013.
     */
    public function formatReceiptNo(int $sequence, int $branchID): string
    {
        $hostelNo = self::RECEIPT_PREFIX . str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);

        $row = $this->db
            ->select('receipt_prefix')
            ->where('fk_branchID', $branchID)
            ->limit(1)
            ->get('fee_receipt_info')
            ->row_array();
        $schoolPrefix = rtrim(trim((string) ($row['receipt_prefix'] ?? '')), '/');
        if ($schoolPrefix === '') {
            return $hostelNo;
        }

        $receiptNo = $schoolPrefix . '/' . $hostelNo;
        if (mb_strlen($receiptNo) > self::RECEIPT_NO_MAX_LENGTH) {
            log_message('error', "HostelFeeReceiptModel: receipt prefix '{$schoolPrefix}' too long for receipt_no, using {$hostelNo}");
            return $hostelNo;
        }
        return $receiptNo;
    }

    public function insertReceipt(array $data): int
    {
        $this->db->insert('hostel_fee_receipts', $data);
        return (int) $this->db->insert_id();
    }

    public function countForFee(int $feeTransactionID): int
    {
        $this->db->select('id');
        $this->db->from('hostel_fee_receipts');
        $this->db->where('fee_transaction_id', $feeTransactionID);
        return $this->db->get()->num_rows();
    }

    public function setVoucher(int $receiptID, int $voucherID): void
    {
        $this->db->where('id', $receiptID);
        $this->db->update('hostel_fee_receipts', ['voucher_id' => $voucherID]);
    }

    /**
     * Full printable receipt: payment, fee charge, student, class/section
     * and hostel/room details. Looked up by id or receipt_no.
     */
    public function getReceipt(int $branchID, int $receiptID = 0, string $receiptNo = ''): ?array
    {
        $this->baseSelect($branchID);
        if ($receiptID > 0) {
            $this->db->where('hostel_fee_receipts.id', $receiptID);
        } else {
            $this->db->where('hostel_fee_receipts.receipt_no', $receiptNo);
        }
        $this->db->limit(1);
        $row = $this->db->get()->row_array();
        return $row ?: null;
    }

    public function search(int $branchID, array $filters, int $offset, int $perPage): array
    {
        $this->baseSelect($branchID);
        $this->applyFilters($filters);
        $this->db->order_by('hostel_fee_receipts.id', 'desc');
        $this->db->limit($perPage, $offset);
        return $this->db->get()->result_array();
    }

    public function countSearch(int $branchID, array $filters): int
    {
        $this->baseSelect($branchID);
        $this->applyFilters($filters);
        return $this->db->get()->num_rows();
    }

    private function baseSelect(int $branchID): void
    {
        $this->db->select('hostel_fee_receipts.*,
            hostel_fee_transactions.amount as fee_amount, hostel_fee_transactions.paid_amount as fee_paid_amount,
            hostel_fee_transactions.discount_amount as fee_discount_amount, hostel_fee_transactions.entry_type,
            hostel_fee_transactions.status as fee_status, hostel_fee_transactions.billing_period_start,
            hostel_fee_transactions.billing_period_end, hostel_fee_transactions.due_date,
            hostel_fee_types.name as fee_type_name, hostel_fee_types.category,
            students.firstname, students.lastname, CONCAT_WS(" ", students.firstname, students.lastname) as student_name,
            students.admission_no, students.roll_no, students.father_name, students.mobileno,
            student_session.class_id, classes.class as class_name, student_session.section_id, sections.section as section_name,
            hostels.name as hostel_name, hostel_buildings.name as building_name, hostel_floors.name as floor_name,
            hostel_rooms.room_number, hostel_beds.bed_number,
            IF(hostel_fee_receipts.received_by_type = "admin", "Admin", CONCAT_WS(" ", staff.name, staff.surname)) as received_by_name', false);
        $this->db->from('hostel_fee_receipts');
        $this->db->join('hostel_fee_transactions', 'hostel_fee_transactions.id = hostel_fee_receipts.fee_transaction_id', 'left');
        $this->db->join('hostel_fee_types', 'hostel_fee_types.id = hostel_fee_transactions.fee_type_id', 'left');
        $this->db->join('students', 'students.id = hostel_fee_receipts.student_id', 'left');
        $this->db->join(
            'student_session',
            'student_session.id = (SELECT MAX(ss.id) FROM student_session ss WHERE ss.student_id = hostel_fee_receipts.student_id AND ss.session_id = hostel_fee_receipts.session_id)',
            'left',
            false
        );
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('hostel_allocations', 'hostel_allocations.id = hostel_fee_receipts.allocation_id', 'left');
        $this->db->join('hostels', 'hostels.id = hostel_allocations.hostel_id', 'left');
        $this->db->join('hostel_buildings', 'hostel_buildings.id = hostel_allocations.building_id', 'left');
        $this->db->join('hostel_floors', 'hostel_floors.id = hostel_allocations.floor_id', 'left');
        $this->db->join('hostel_rooms', 'hostel_rooms.id = hostel_allocations.room_id', 'left');
        $this->db->join('hostel_beds', 'hostel_beds.id = hostel_allocations.bed_id', 'left');
        $this->db->join('staff', 'staff.id = hostel_fee_receipts.received_by AND hostel_fee_receipts.received_by_type = "staff"', 'left', false);
        $this->db->where('hostel_fee_receipts.fk_branchID', $branchID);
    }

    private function applyFilters(array $filters): void
    {
        if (!empty($filters['fee_transaction_id'])) {
            $this->db->where('hostel_fee_receipts.fee_transaction_id', (int) $filters['fee_transaction_id']);
        }
        if (!empty($filters['student_id'])) {
            $this->db->where('hostel_fee_receipts.student_id', (int) $filters['student_id']);
        }
        if (!empty($filters['session_id'])) {
            $this->db->where('hostel_fee_receipts.session_id', (int) $filters['session_id']);
        }
        if (!empty($filters['from_date'])) {
            $this->db->where('hostel_fee_receipts.payment_date >=', $filters['from_date']);
        }
        if (!empty($filters['to_date'])) {
            $this->db->where('hostel_fee_receipts.payment_date <=', $filters['to_date']);
        }
    }
}
